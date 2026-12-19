<?php
declare(strict_types=1);

namespace SignalOps\Status\Network;

/** Built-in examples only. Never read the collector output in demo mode. */
final class DemoNetwork
{
    public static function snapshot(array $machines, int $now): array
    {
        $at = $now - $now % 60;
        $hosts = [];
        $series = [];
        $hours = array_fill(0, 24, [60, 0, 0]);
        $healthy = ['hours' => $hours, 'totals' => [1440, 0, 0]];
        $series['connector'] = $healthy;
        $series['https'] = $healthy;
        $series['https']['hours'][21] = [58, 2, 0];
        $series['https']['totals'] = [1438, 2, 0];
        foreach ($machines as $machine) {
            $key = $machine['key'];
            $ping = $machine['probe']['latencies']['web']['latency_ms'] ?? null;
            $state = match ($key) { 'web' => 'local', 'api' => 'relay', default => 'direct' };
            $samples = [];
            for ($minute = 0; $minute < 60; $minute++) {
                $samples[] = $ping === null ? null : $ping + ($minute * 7 % 11) - 6;
            }
            $hosts[$key] = [
                'state' => $state, 'ping' => $ping,
                'recent' => $samples, 'history' => array_fill(0, 24, [$state, $ping]),
                'traffic' => [$machine['probe']['network']['rx_bytes'], $machine['probe']['network']['tx_bytes'], $at],
            ];
            $series['ts:' . $key] = $healthy;
        }
        $event = [
            'source' => 'https', 'start' => $at - 7800, 'last' => $at - 7740, 'end' => $at - 7680,
            'checks' => 2, 'reasons' => ['HTTP 522'], 'status' => 'recovered',
        ];
        return [
            'at' => $at, 'hosts' => $hosts,
            'cf' => ['count' => 4, 'http' => 200, 'ray' => true, 'ms' => 128, 'protocols' => ['QUIC'],
                'samples' => 1440, 'ok' => 1438, 'errors522' => 2],
            'network' => ['series' => $series, 'events' => [$event], 'active' => 0, 'total' => 1],
        ];
    }
}
