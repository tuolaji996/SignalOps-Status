import unittest
from unittest.mock import patch
from types import SimpleNamespace

import network_probe as probe


class Tunnels(unittest.TestCase):
    def test_ping(self):
        self.assertEqual(probe.parse_ping('pong from host via DERP(tor) in 88ms'), ['relay', 88])
        self.assertEqual(probe.parse_ping('pong from host via ip:41641 in 913µs'), ['direct', .91])
        self.assertIsNone(probe.parse_ping('timeout'))

    @patch('network_probe.subprocess.run')
    def test_only_inventory_peers(self, run):
        info = {'BackendState': 'Running', 'Self': {'Online': True}, 'Peer': {}}
        self.assertEqual(probe.probe_peer({'local': True}, info), ['local', None])
        host = {'local': False, 'host': '192.0.2.10'}
        self.assertEqual(probe.probe_peer(host, info), ['unknown', None])
        run.assert_not_called()
        info['Peer']['test'] = {'TailscaleIPs': [host['host']], 'Online': True}
        run.return_value = SimpleNamespace(stdout='pong from host via DERP(tor) in 92ms\npong from host via ip in 72ms', stderr='')
        self.assertEqual(probe.probe_peer(host, info), ['direct', 72])
        run.return_value = SimpleNamespace(stdout='timeout', stderr='')
        self.assertEqual(probe.probe_peer(host, info), ['timeout', None])
        info['Peer']['test']['Online'] = False
        self.assertEqual(probe.probe_peer(host, info), ['offline', None])

    @patch('network_probe.subprocess.run')
    def test_optional_checks(self, run):
        self.assertEqual(probe.website(''), [None, None, False])
        self.assertIsNone(probe.connector(0)['count'])
        run.assert_not_called()
        run.return_value = SimpleNamespace(stdout='200 0.123 fake-ray', returncode=0)
        self.assertEqual(probe.website('https://example.org'), [200, 123, True])
        run.return_value = SimpleNamespace(stdout='522 1.234', returncode=0)
        self.assertEqual(probe.website('https://example.org'), [522, 1234, False])
        run.side_effect = FileNotFoundError()
        self.assertEqual(probe.website('https://example.org'), [None, None, False])
        missing = probe.network_report({'300': {'http': None, 'links': None}}, [], 300)
        self.assertEqual(missing['series']['https']['totals'], [0, 0, 1])
        self.assertEqual(missing['events'], [])

    @patch('network_probe.urllib.request.build_opener')
    def test_connector(self, build):
        from io import BytesIO
        build.return_value.open.side_effect = [
            BytesIO(b'{"readyConnections":4}'),
            BytesIO(b'cloudflared_tunnel_server_locations{edge_location="abc"} 1'),
            BytesIO(b'{"connections":[{"protocol":1,"isConnected":true}]}')]
        self.assertEqual(probe.connector(20241), {'count': 4, 'edges': ['abc'], 'protocols': ['QUIC']})
        for call in build.return_value.open.call_args_list:
            self.assertTrue(call.args[0].startswith('http://127.0.0.1:20241/'))

    def test_disabled_sources_drop_old_incidents(self):
        peers = {'db': ['direct', 17]}
        url = 'https://example.org'
        samples = probe.update_samples({}, 60, url, 20241, 522, 0, peers)
        samples = probe.update_samples(samples, 120, url, 20241, 200, 4, peers)
        self.assertEqual(probe.network_report(samples, peers, 120)['total'], 2)
        samples = probe.update_samples(samples, 180, '', 0, None, None, peers)
        report = probe.network_report(samples, peers, 180)
        self.assertEqual(report['events'], [])
        self.assertEqual(report['series']['ts:db']['totals'], [3, 0, 0])
        self.assertEqual(probe.summarize(samples, {'db': {}}, 180)['samples'], 0)

    def test_windows(self):
        def sample(state, ms, http):
            return {'ts': {'web': [state, ms]}, 'http': http}
        rows = {'web': {}}
        stats = probe.summarize({
            '10': sample('offline', None, 522),
            '89900': sample('timeout', None, 522),
            '89940': sample('direct', 33, 200),
            '90000': sample('direct', 21, 200),
        }, rows, 90000)
        self.assertEqual(stats, {'samples': 3, 'ok': 2, 'errors522': 1})
        self.assertEqual(rows['web']['history'][-1], ['timeout', 27])
        self.assertEqual(rows['web']['history'][-2], ['empty', None])
        self.assertEqual(rows['web']['recent'][-2:], [33, 21])

    def test_incidents_and_coverage(self):
        rows = {
            '99500': {'http': 522, 'ts': {'a': ['timeout', None]}},
            '99560': {'http': 522, 'links': 2, 'ts': {'a': ['unknown', None]}},
            '99620': {'http': 200, 'links': 4, 'ts': {'a': ['relay', 10]}},
            '99940': {'http': 0, 'links': 4, 'ts': {'a': ['direct', 5]}},
            '100000': {'http': 503, 'links': 0, 'ts': {'a': ['local', None]}},
            '13600': {'http': 500, 'links': 0, 'ts': {}},
        }
        report = probe.network_report(rows, ['a'], 100000)
        self.assertEqual(report['series']['connector']['totals'], [2, 2, 1])
        self.assertEqual(report['series']['ts:a']['hours'][-1], [3, 1, 1])
        self.assertEqual(report['series']['https']['totals'], [1, 4, 0])
        self.assertEqual((report['active'], report['total']), (2, 5))
        events = report['events']
        self.assertEqual([e['status'] for e in events[:2]], ['active', 'active'])
        by_start = {e['start']: e for e in events if e['source'] == 'https'}
        self.assertEqual(by_start[99500]['checks'], 2)
        self.assertEqual(by_start[99500]['end'], 99620)
        self.assertEqual(by_start[99940]['reasons'], ['unreachable', 'HTTP 503'])
        self.assertEqual(events[-1]['status'], 'unconfirmed')

    def test_gaps_and_limit(self):
        rows = {str(i * 60): {'http': 522 if i % 2 else 200} for i in range(120)}
        rows['8000'] = {'http': 200}
        report = probe.network_report(rows, [], 8000)
        self.assertEqual(report['events'][0]['status'], 'unconfirmed')
        self.assertEqual(report['total'], 60)
        self.assertEqual(len(report['events']), 50)


if __name__ == '__main__':
    unittest.main()
