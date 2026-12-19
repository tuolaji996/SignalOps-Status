# Network Center

Open **More → Network Center** on a phone or **Operations → Network Center** on a desktop. The default demo at [`/ops/tunnels`](http://127.0.0.1:8080/ops/tunnels) uses six fictional machines and a recovered HTTP 522 incident. No network probes or accounts are needed to try it.

![Topology in the demo](network-center.png)

## Connect your own machines

The optional collector runs on the dashboard host. It reads local Tailscale status, pings known peers and can check a public HTTPS endpoint and an existing local cloudflared connector. It never changes routes, enrolls devices or starts tunnels.

1. Complete the [production setup](../README.md#production-install). Serve only `public/`. Set `app.demo` to false, enable `auth.enabled` and set a password hash. Exclude `/ops/*` and `/alerts` from CDN caching. Without login configured, private pages return 503 in production.
2. In `machines`, give every machine a unique, stable string key and a label. Use exactly one `kind = local` machine for the dashboard host. Set each remote machine's `tailscale_ip` to its numeric Tailscale IP if its `host` is not already that IP. Optional `location` text is displayed as entered. Unknown peers stay unknown. Fresh `tailscale0` counters come from the [cache warmer](../README.md#cache-warmer).
3. Edit this block in `/etc/signalops-status/config.php`. Replace the example URL with a public endpoint you control that returns 200. Leave it empty to skip HTTPS. Use an existing loopback metrics port for cloudflared or leave it at 0. Never expose the metrics listener to the internet.

```php
'network' => [
    'enabled' => true,
    'state_dir' => '/var/lib/signalops-status/network',
    'public_url' => 'https://status.example.org/overview',
    'cloudflared_port' => 0,
],
```

Use a URL without credentials, query parameters, fragments or sensitive path segments. Redirects are not followed. The page displays only the hostname. Use a new state directory if you change the monitored endpoint or reuse machine keys.

## Run once, then schedule

These examples assume Linux, Python 3.9+, PHP CLI, curl 7.84+ for the optional Ray header check, and the Tailscale CLI with access to your existing daemon. Use the same account as PHP. Check that it can read Tailscale status and ping the intended peers. No API tokens are required. Running the collector in demo mode or with monitoring disabled exits without probing.

```bash
cd /var/www/signalops-status
sudo install -d -m 0700 -o www-data -g www-data /var/lib/signalops-status/network
sudo -u www-data /usr/bin/python3 -I scripts/network_probe.py
sudo -u www-data test -s /var/lib/signalops-status/network/snapshot.json
```

Sign in and check the sample time and server locations. The supplied service runs only the collector. Adjust the account, install path and writable directory in the service if necessary.

```bash
sudo install -m 0644 deploy/systemd/signalops-network.{service,timer} /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now signalops-network.timer
systemctl list-timers signalops-network.timer
```

To stop collection, run `sudo systemctl disable --now signalops-network.timer` and set `network.enabled` to false. Keep the private state directory outside the document root. It contains the rolling samples, the latest snapshot and a lock file.

## Reading the dashboard

- **Overview** shows a list or status wall. Select a server for recent latency, traffic counters and hourly history. A relay path counts as reachable.
- **Topology** shows the path from the dashboard host. The HTTPS result, Cloudflare Ray header and local connector readiness are separate observations. The connector target is four ready connections. One to three indicates reduced redundancy. Zero indicates offline. Unavailable metrics stay unknown.
- **Incidents** groups consecutive failures by source. A missing check or a gap over three minutes leaves recovery unconfirmed. The panel shows up to 50 incidents.
- **Uptime** covers the most recent 24 hours of samples. Rates use observed passes and failures only. Missing checks and time between samples provide no evidence of availability. The 522 count covers sampled responses only. After three minutes without a new snapshot the UI marks data stale.

Browser requests only read the snapshot. A visible Network Center checks for updates every 30 seconds. The timer samples once per minute, independently of the number of visitors.
