<?php
declare(strict_types=1);

// A narrow configuration export for the local collector. Never export login or SSH credentials.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
require $root . '/src/autoload.php';
$config = SignalOps\Status\Config\Config::load($root);
if ($config->demo() || $config->get('network.enabled') !== true) {
    fwrite(STDERR, "Network collection requires app.demo=false and network.enabled=true.\n");
    exit(1);
}
$hosts = [];
$local = 0;
$path = (string)$config->get('cache.path', '');
$cache = read_status_cache_payload($path, 300);
$traffic = [];
foreach ($cache['status']['machines'] ?? [] as $sample) {
    $net = $sample['probe']['network'] ?? [];
    if (($net['iface'] ?? '') === 'tailscale0' && is_numeric($net['rx_bytes'] ?? null) && is_numeric($net['tx_bytes'] ?? null)) {
        $traffic[$sample['key']] = [(int)$net['rx_bytes'], (int)$net['tx_bytes'], (int)($cache['created_at'] ?? 0)];
    }
}
foreach ($config->get('machines', []) as $machine) {
    $key = (string)$machine['key'];
    if ($key === '' || isset($hosts[$key])) {
        throw new RuntimeException('Machine keys must be unique and nonempty.');
    }
    $isLocal = ($machine['kind'] ?? '') === 'local';
    $local += (int)$isLocal;
    $ip = $machine['tailscale_ip'] ?? $machine['host'] ?? '';
    $hosts[$key] = ['local' => $isLocal, 'host' => filter_var($ip, FILTER_VALIDATE_IP) ?: '', 'traffic' => $traffic[$key] ?? null];
}
if ($local !== 1) {
    throw new RuntimeException('Set exactly one machine to kind=local.');
}
$url = trim((string)$config->get('network.public_url', ''));
if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
    || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_QUERY) !== null || parse_url($url, PHP_URL_FRAGMENT) !== null)) {
    throw new RuntimeException('Use an HTTPS URL without credentials, query or fragment.');
}
$port = (int)$config->get('network.cloudflared_port', 0);
if ($port < 0 || $port > 65535) {
    throw new RuntimeException('Use 0 or a valid local metrics port.');
}
echo json_encode([
    'hosts' => (object)$hosts,
    'directory' => $config->get('network.state_dir', '/var/lib/signalops-status/network'),
    'site' => $url,
    'port' => $port,
], JSON_THROW_ON_ERROR);
