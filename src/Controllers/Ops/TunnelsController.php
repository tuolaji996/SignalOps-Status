<?php
declare(strict_types=1);

namespace SignalOps\Status\Controllers\Ops;

use SignalOps\Status\Controllers\Controller;
use SignalOps\Status\Http\Response;
use SignalOps\Status\Network\DemoNetwork;

final class TunnelsController extends Controller
{
    private const STATES = ['direct', 'relay', 'local', 'unknown', 'timeout', 'offline'];

    public function index(array $params = []): Response
    {
        $now = time();
        $demo = $this->app->demo();
        $config = $this->app->config;
        $enabled = $demo || $config->get('network.enabled', false) === true;
        $machines = $demo ? demo_machines($now) : $config->get('machines', []);
        $origin = '';
        foreach ($machines as $machine) {
            if ($demo ? $machine['key'] === 'web' : ($machine['kind'] ?? '') === 'local') {
                $origin = (string)$machine['key'];
                break;
            }
        }
        $site = $demo ? 'status.example.org' : (string)parse_url((string)$config->get('network.public_url', ''), PHP_URL_HOST);
        $connector = $demo || (int)$config->get('network.cloudflared_port', 0) > 0;
        $snapshot = [];
        if ($demo) {
            $snapshot = DemoNetwork::snapshot($machines, $now);
        } elseif ($enabled) {
            $path = (string)$config->get('network.state_dir', '/var/lib/signalops-status/network') . '/snapshot.json';
            $snapshot = json_decode((string)@file_get_contents($path), true) ?: [];
        }
        $at = (int)($snapshot['at'] ?? 0);
        $fresh = $at > 0 && $at <= $now && $now - $at <= 180;
        $cf = (array)($snapshot['cf'] ?? []);
        if (!$connector) {
            unset($cf['count'], $cf['protocols'], $cf['edges']);
        }
        if (!$site) {
            unset($cf['http'], $cf['ms'], $cf['ray'], $cf['samples'], $cf['errors522']);
        }
        $count = $cf['count'] ?? null;
        $cf['state'] = match (true) {
            !$connector => 'none',
            !$fresh => $at ? 'stale' : 'unknown',
            !is_int($count) => 'unknown',
            $count === 0 => 'offline',
            $count < 4 => 'degraded',
            default => 'healthy',
        };
        $rows = [];
        foreach ($machines as $machine) {
            $key = (string)$machine['key'];
            $host = $snapshot['hosts'][$key] ?? [];
            $state = in_array($host['state'] ?? '', self::STATES, true) ? $host['state'] : 'unknown';
            $traffic = $host['traffic'] ?? null;
            $rows[$key] = [
                'label' => (string)($machine['label'] ?? $key),
                'location' => trim((string)($machine['location'] ?? '')),
                'state' => $fresh ? $state : ($at ? 'stale' : 'unknown'),
                'ping' => $fresh && in_array($state, ['direct', 'relay'], true) ? ($host['ping'] ?? null) : null,
                'traffic' => $fresh && ($traffic[2] ?? 0) >= $now - 300 ? $traffic : null,
                'recent' => $fresh && is_array($host['recent'] ?? null) ? $host['recent'] : [],
                'history' => is_array($host['history'] ?? null) ? $host['history'] : [],
                'connector' => $key === $origin,
            ];
        }
        // Settings can change between collector runs. Hide removed sources immediately.
        $network = (array)($snapshot['network'] ?? []);
        if (isset($network['events'])) {
            $events = array_filter($network['events'], static fn ($event) => match ($event['source']) {
                'https' => $site !== '',
                'connector' => $connector,
                default => isset($rows[substr($event['source'], 3)]),
            });
            if (count($events) !== count($network['events'])) {
                $network['events'] = array_values($events);
                $network['total'] = count($events);
                $network['active'] = count(array_filter($events, static fn ($e) => $e['status'] === 'active'));
            }
        }
        $server = $this->request->query('server');
        $view = $this->request->query('view');
        $data = [
            'site' => $site, 'connector' => $connector, 'origin' => $origin, 'enabled' => $enabled,
            'network' => $network,
            'rows' => $rows, 'at' => $at, 'fresh' => $fresh, 'cf' => $cf,
            'selected' => isset($rows[$server]) ? $server : array_key_first($rows),
            'view' => in_array($view, ['wall', 'topology', 'incidents', 'uptime'], true) ? $view : 'list',
        ];
        if ($this->request->query('panel') === '1') {
            // The JS client replaces only the panel. Label a directly opened demo fragment too.
            $label = $demo ? htmlspecialchars($this->t('common.demo.title'), ENT_QUOTES, 'UTF-8') : '';
            return (new Response($label . $this->app->view->render('ops/tunnels', $data)))->private();
        }
        return $this->page('ops/tunnels', $data, ['subtitle' => $this->t('ops.tunnels.subtitle')]);
    }
}
