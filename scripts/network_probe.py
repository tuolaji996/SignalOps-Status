"""Opt-in SignalOps network checks. Only the scheduled CLI process runs probes."""
import argparse
import concurrent.futures
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

ROOT = Path(__file__).resolve().parent.parent
TS = shutil.which('tailscale') or '/usr/bin/tailscale'


def read_json(path):
    try:
        return json.loads(path.read_text())
    except (OSError, ValueError):
        return {}


def write_json(path, data):
    with tempfile.NamedTemporaryFile(dir=path.parent, mode='w', delete=False) as f:
        json.dump(data, f, separators=(',', ':'), allow_nan=False)
    os.replace(f.name, path)


def parse_ping(output):
    match = re.search(r' via (.+?) in ([0-9.]+)(ms|µs|us|s)\b', output)
    if not match:
        return None
    route, delay, unit = match.groups()
    ms = float(delay) * {'ms': 1, 'µs': .001, 'us': .001, 's': 1000}[unit]
    return ['relay' if 'DERP' in route or 'relay' in route.lower() else 'direct', round(ms, 2)]


def probe_peer(machine, status):
    if status.get('BackendState') != 'Running':
        return ['unknown', None]
    if machine['local']:
        online = (status.get('Self') or {}).get('Online')
        return [{True: 'local', False: 'offline'}.get(online, 'unknown'), None]
    # Only ping an IP actually present in the local tailnet peer set.
    peer = next((p for p in (status.get('Peer') or {}).values()
                 if machine['host'] in (p.get('TailscaleIPs') or [])), None)
    if not peer:
        return ['unknown', None]
    try:
        result = subprocess.run([TS, 'ping', '--c=2', '--timeout=2s', machine['host']],
                                timeout=6, capture_output=True, text=True)
        replies = [parse_ping(line) for line in result.stdout.splitlines() if line.startswith('pong from ')]
        if replies:
            return replies[-1] or ['unknown', None]
        if peer.get('Online') is False:
            return ['offline', None]
        if 'timeout' in (result.stdout + result.stderr).lower() or 'timed out' in result.stdout.lower():
            return ['timeout', None]
    except subprocess.TimeoutExpired:
        return ['timeout', None]
    except OSError:
        pass
    return ['unknown', None]


def connector(port):
    if not port:
        return {'count': None}
    metrics_url = f'http://127.0.0.1:{port}'
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))

    def get(path):
        with opener.open(metrics_url + path, timeout=2) as response:
            return response.read(1_000_000).decode()

    cf = {'count': None, 'edges': [], 'protocols': []}
    try:
        ready = json.loads(get('/ready'))
        cf['count'] = int(ready['readyConnections'])
    except urllib.error.HTTPError as error:
        if error.code == 503:
            cf['count'] = 0
    except (OSError, ValueError, KeyError, TypeError):
        pass
    try:
        metrics = get('/metrics')
        cf['edges'] = sorted(re.findall(
            r'^cloudflared_tunnel_server_locations\{[^}]*edge_location="([a-zA-Z0-9-]+)"[^}]*\} 1$', metrics, re.M))
        # cloudflared connection/protocol.go defines HTTP2=0, QUIC=1.
        connections = json.loads(get('/diag/tunnel'))['connections']
        protocols = {0: 'HTTP/2', 1: 'QUIC'}
        cf['protocols'] = sorted({protocols.get(c.get('protocol'), '?')
                                  for c in connections if c.get('isConnected')})
    except (OSError, ValueError, KeyError, TypeError):
        pass
    return cf


def website(url):
    if not url:
        return [None, None, False]
    # One real TLS request through public DNS. Keep the Ray check distinct from HTTP success.
    try:
        result = subprocess.run(['curl', '-q', '-sS', '--max-time', '25', '-o', '/dev/null',
                                 '-w', '%{http_code} %{time_total} %header{cf-ray}', url],
                                timeout=27, text=True, capture_output=True)
        fields = result.stdout.split()
        if result.returncode == 0 and len(fields) >= 2:
            return [int(fields[0]), round(1000 * float(fields[1])), len(fields) == 3]
    except (OSError, ValueError):
        return [None, None, False]
    except subprocess.TimeoutExpired:
        pass
    return [0, None, False]


def summarize(samples, hosts, now):
    # Trailing one-hour windows. Preserve outages even if the most recent sample recovered.
    ranks = ['empty', 'local', 'direct', 'relay', 'unknown', 'timeout', 'offline']
    buckets = {k: [['empty', []] for _ in range(24)] for k in hosts}
    recent = {k: [None] * 60 for k in hosts}
    codes = []
    for stamp, data in samples.items():
        age = now - int(stamp)
        if not 0 <= age < 86400:
            continue
        if data.get('http') is not None:
            codes.append(data['http'])
        for key, (state, ping) in data['ts'].items():
            if key not in buckets:
                continue
            slot = buckets[key][23 - age // 3600]
            if ranks.index(state) > ranks.index(slot[0]):
                slot[0] = state
            if ping is not None:
                slot[1].append(ping)
                if age < 3600:
                    recent[key][59 - age // 60] = ping
    for key, hours in buckets.items():
        hosts[key]['recent'] = recent[key]
        hosts[key]['history'] = [[state, round(sum(pings) / len(pings), 1) if pings else None]
                                 for state, pings in hours]
    return {'samples': len(codes), 'ok': codes.count(200), 'errors522': codes.count(522)}


def network_report(samples, hosts, now):
    """Summarize observed checks only. Unknown checks and gaps never prove recovery."""
    series = {name: {'hours': [[0, 0, 0] for _ in range(24)]}
              for name in ['https', 'connector', *('ts:' + key for key in hosts)]}
    events = []
    pending = {}
    for stamp in sorted(samples, key=int):
        at = int(stamp)
        age = now - at
        if not 0 <= age < 86400:
            continue
        data = samples[stamp]
        code = data.get('http')
        links = data.get('links')
        checks = {
            'https': None if code is None else ('' if code == 200 else f'HTTP {code}' if code else 'unreachable'),
            'connector': None if links is None else ('' if links >= 4 else 'degraded' if links else 'offline'),
        }
        for key in hosts:
            state = data.get('ts', {}).get(key, ['unknown'])[0]
            checks['ts:' + key] = ('' if state in ('direct', 'relay', 'local')
                                   else state if state in ('timeout', 'offline') else None)
        for name, failure in checks.items():
            hour = series[name]['hours'][23 - age // 3600]
            hour[2 if failure is None else int(bool(failure))] += 1
            event = pending.get(name)
            if event and (failure is None or at - event['last'] > 180):
                event['status'] = 'unconfirmed'
                pending.pop(name)
                event = None
            if failure:
                if not event:
                    event = {'source': name, 'start': at, 'status': 'active', 'checks': 0, 'reasons': []}
                    events.append(event)
                    pending[name] = event
                event['last'] = at
                event['checks'] += 1
                if failure not in event['reasons']:
                    event['reasons'].append(failure)
            elif event:
                event.update(status='recovered', end=at)
                pending.pop(name)
    for row in series.values():
        row['totals'] = [sum(column) for column in zip(*row['hours'])]
    events.sort(key=lambda e: (e['status'] == 'active', e.get('end', e['last'])), reverse=True)
    return {'series': series, 'events': events[:50], 'total': len(events), 'active': len(pending)}


def update_samples(previous, now, url, port, http, links, ts):
    # Changing one check must not relabel the previous endpoint's history.
    site_id = hashlib.sha256(url.encode()).hexdigest() if url else None
    samples = {}
    for stamp, sample in previous.items():
        if not 0 <= now - int(stamp) < 86400:
            continue
        if not site_id or sample.get('site_id') != site_id:
            sample['http'] = None
        if not port or sample.get('port') != port:
            sample['links'] = None
        samples[stamp] = sample
    samples[str(now)] = {'http': http, 'site_id': site_id, 'links': links, 'port': port, 'ts': ts}
    return samples


def collect(inventory, directory, url, port):
    try:
        status = json.loads(subprocess.check_output([TS, 'status', '--json'], timeout=4))
    except (OSError, subprocess.SubprocessError, ValueError):
        status = {}
    with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:
        site = pool.submit(website, url)
        tunnel = pool.submit(connector, port)
        jobs = {key: pool.submit(probe_peer, host, status) for key, host in inventory.items()}
        ts = {key: job.result() for key, job in jobs.items()}
        cf = tunnel.result()
        cf['http'], cf['ms'], cf['ray'] = site.result()
    now = int(time.time())
    samples = update_samples(read_json(directory / 'samples.json'), now, url, port, cf['http'], cf['count'], ts)
    hosts = {k: {'state': v[0], 'ping': v[1], 'traffic': inventory[k]['traffic']} for k, v in ts.items()}
    cf.update(summarize(samples, hosts, now))
    write_json(directory / 'samples.json', samples)
    report = network_report(samples, hosts, now)
    write_json(directory / 'snapshot.json', {'at': now, 'hosts': hosts, 'cf': cf, 'network': report})


def main():
    parser = argparse.ArgumentParser(description='Write one private Network Center snapshot.')
    parser.add_argument('--php', default='php', help='PHP CLI executable')
    args = parser.parse_args()
    result = subprocess.run([args.php, str(ROOT / 'scripts/network-inventory.php')], stdout=subprocess.PIPE,
                            timeout=10, text=True)
    if result.returncode:
        raise SystemExit(result.returncode)
    config = json.loads(result.stdout)
    directory = Path(config['directory']).resolve()
    if directory == ROOT / 'public' or ROOT / 'public' in directory.parents:
        raise SystemExit('State directory must be outside public/.')
    directory.mkdir(mode=0o700, parents=True, exist_ok=True)
    with (directory / 'collect.lock').open('a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            return
        collect(config['hosts'], directory, config['site'], config['port'])


if __name__ == '__main__':
    main()
