<?php
declare(strict_types=1);

/** @var SignalOps\Status\View\View $v */
$t = static fn (string $key, array $args = []): string => $v->t('ops.tunnels.' . $key, $args);
$url = static fn (string $mode, string $key): string => $v->e('/ops/tunnels?' . http_build_query(['view' => $mode, 'server' => $key]));
$icons = [
    'topology' => 'M9 2h6v5H9zM3 17h6v5H3zM15 17h6v5h-6zM12 7v5M6 17v-5h12v5',
    'incidents' => 'M12 3 2 21h20zM12 9v5m0 2v2',
    'uptime' => 'M3 19h18M5 16V9m5 7V4m5 12v-5m5 5V6',
    'server' => 'M3 4h18v6H3zM3 14h18v6H3zM6 7h1m-1 10h1',
    'cloud' => 'M6 19a5 5 0 1 1 1-10 7 7 0 0 1 13 3 3.6 3.6 0 0 1-1 7z',
    'wall' => 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
    'list' => 'M3 5h1m4 0h13M3 12h1m4 0h13M3 19h1m4 0h13',
    'monitor' => 'M3 4h18v13H3zM12 17v4m-5 0h10',
    'globe' => 'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0M2 12h20M12 2q-8 10 0 20 8-10 0-20',
    'check' => 'M4 12l5 5L20 6',
    'arrow' => 'M9 5l7 7-7 7',
];
$icon = static function (string $name) use ($icons): string {
    $svg = '<svg class="tn-icon tn-i-' . $name . '" viewBox="0 0 24 24" aria-hidden="true">';
    if ($name === 'ts') {
        foreach ([4, 12, 20] as $y) {
            foreach ([4, 12, 20] as $x) {
                $opacity = $y === 12 || ($x === 12 && $y === 20) ? '1' : '.32';
                $svg .= '<circle fill="currentColor" stroke="none" cx="'.$x.'" cy="'.$y.'" r="3" opacity="'.$opacity.'"/>';
            }
        }
    } else {
        $svg .= '<path d="' . $icons[$name] . '"/>';
    }
    return $svg . '</svg>';
};
$tone = static fn (string $state): string => match ($state) {
    'local', 'healthy', 'direct' => 'ok',
    'relay' => 'info',
    'offline', 'timeout' => 'bad',
    'stale', 'degraded', 'unknown' => 'warn',
    default => 'mute',
};
$badge = static fn (string $state): string => '<span class="tn-badge tn-' . $tone($state) . '">' . $t($state) . '</span>';
$bytes = static function (int $n): string {
    $unit = min(4, (int)floor(log(max(1, $n), 1024)));
    return number_format($n / (1024 ** $unit), 2) . ' ' . ['B', 'KiB', 'MiB', 'GiB', 'TiB'][$unit];
};
$totals = array_count_values(array_column($rows, 'state'));
$up = ($totals['direct'] ?? 0) + ($totals['relay'] ?? 0);
$lost = ($totals['offline'] ?? 0) + ($totals['timeout'] ?? 0);
$unknown = ($totals['unknown'] ?? 0) + ($totals['stale'] ?? 0);
$peers = count(array_filter($rows, static fn ($row) => !$row['connector']));
$connections = $fresh && isset($cf['count']) ? (int)$cf['count'] . '/4' : '—';
$errors522 = !empty($cf['samples']) ? (int)($cf['errors522'] ?? 0) : '—';
$sampled = $fresh && isset($cf['http']);
$http = $sampled ? (int)($cf['http'] ?? 0) : 0;
$ok = $http === 200 && (!$connector || !empty($cf['ray']));
$current = $rows[$selected] ?? null;
$overview = in_array($view, ['list', 'wall'], true);
$publicState = !$sampled || !$site ? 'unknown' : ($http !== 200 ? 'offline' : ($ok ? 'healthy' : 'unknown'));
$hostLabel = static function (array $row) use ($v): string {
    $city = $row['location'] === '' ? '' : '<span class="tn-location">' . $v->e($row['location']) . '</span>';
    return '<span class="tn-host">' . $v->e($row['label']) . $city . '</span>';
};
$sources = [];
if ($site) $sources['https'] = $t('public');
if ($connector) $sources['connector'] = $t('links');
foreach ($rows as $key => $row) {
    $sources['ts:' . $key] = $hostLabel($row);
}
$target = static fn (string $source): string => str_starts_with($source, 'ts:') ? substr($source, 3) : $origin;
?>
<div class="tn-root" data-tunnels data-view="<?= $view ?>" data-at="<?= $at ?>">
  <div class="tn-refresh-error" role="status" hidden><?= $t('fail') ?></div>
  <?php if (!$enabled || $origin === ''): ?>
    <section class="tn-details tn-empty"><?= $t($enabled ? 'noLocal' : 'disabled') ?></section>
</div>
<?php return; endif; ?>
  <?php if (!$fresh): ?><div class="tn-warn"><?= $t($at ? 'old' : 'missing') ?></div><?php endif; ?>
  <nav class="nc-tabs" aria-label="<?= $v->t('ops.nav.tunnels') ?>">
    <?php foreach (['list' => 'overview', 'topology' => 'topology', 'incidents' => 'incidents', 'uptime' => 'uptime'] as $mode => $tab): ?>
      <a href="<?= $url($mode, (string)$selected) ?>" data-tn-nav="tab-<?= $tab ?>" <?= ($mode === 'list' ? $overview : $view === $mode) ? 'aria-current="page"' : '' ?>>
        <?= $icon($mode) ?><span><?= $t($tab) ?></span><span class="nc-short"><?= $t('short.' . $tab) ?></span>
        <?php if ($tab === 'incidents' && $fresh && !empty($network['active'])): ?><b class="tn-bad"><?= (int)$network['active'] ?></b><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </nav>
  <div class="tn-toolbar nc-tools">
    <div class="tn-summary">
      <strong><?= $overview ? $t(count($rows) === 1 ? 'single' : 'summary', ['total' => count($rows)]) : $t($view === 'topology' ? 'trace' : 'period') ?></strong>
      <?php if ($at): ?><small><?= $t('updated') ?> <span class="nc-date"><?= gmdate('Y-m-d', $at) ?> </span><?= gmdate('H:i:s', $at) ?> UTC</small><?php endif; ?>
    </div>
    <?php if ($overview): ?>
      <div class="tn-switch">
        <?php foreach (['list', 'wall'] as $mode): ?>
          <a href="<?= $url($mode, (string)$selected) ?>" data-tn-nav="<?= $mode ?>" <?= $view === $mode ? 'aria-current="true"' : '' ?>><?= $icon($mode) ?><?= $t($mode) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <?php if (!$overview): ?>
    <?php require __DIR__ . '/network.php'; ?>
  <?php else: ?>
  <div class="nc-summary">
    <div><strong><?= $icon('globe') ?><?= $t('public') ?></strong>
      <b class="tn-<?= $tone($publicState) ?>"><?= $http ? 'HTTP ' . $http : (!$site ? $t('none') : ($sampled ? $t('unreachable') : '—')) ?></b>
      <small><span class="nc-long"><?= $t('sampled522') ?></span><span class="nc-short">522 · 24h</span> · <?= $errors522 ?></small>
      <?php if ($fresh && $http === 200 && !$ok): ?><small class="tn-warn"><?= $t('noRay') ?></small><?php endif; ?>
    </div>
    <div><strong><?= $icon('cloud') ?>Cloudflare<span class="nc-long"> Tunnel</span></strong>
      <b><?= $connections ?></b><?= $badge($cf['state']) ?>
    </div>
    <div><strong><?= $icon('ts') ?>Tailscale</strong>
      <b><?= $fresh ? $up . '/' . $peers : '—' ?></b>
      <small><?= $t('direct') ?> <?= $totals['direct'] ?? 0 ?> · <?= $t('relay') ?> <?= $totals['relay'] ?? 0 ?></small>
      <?php if ($lost): ?><strong class="tn-bad"><?= $t('failed', ['n' => $lost]) ?></strong><?php endif; ?>
      <?php if ($unknown): ?><strong class="tn-warn"><?= $t('uncertain', ['n' => $unknown]) ?></strong><?php endif; ?>
    </div>
  </div>
  <div class="tn-fleet">
    <div class="tn-head"><span><?= $t('server') ?></span><span><?= $icon('cloud') ?> Cloudflare</span><span><?= $icon('ts') ?> Tailscale</span><span><?= $t('history') ?></span></div>
    <?php foreach ($rows as $key => $row): $picked = $selected === $key; ?>
      <a href="<?= $url($view, (string)$key) ?>" class="tn-row" data-tn-nav="row-<?= $v->e($key) ?>" <?= $picked ? 'aria-current="true"' : '' ?>>
        <strong><?= $icon('server') ?><?= $hostLabel($row) ?></strong>
        <span class="tn-metric<?= $row['connector'] ? '' : ' tn-unused' ?>">
          <span class="tn-mini"><?= $icon('cloud') ?> Cloudflare</span>
          <?php if ($row['connector'] && $connector): ?><?= $badge($cf['state']) ?> <small><?= $connections ?></small>
          <?php else: ?><small><?= $t('none') ?></small><?php endif; ?>
        </span>
        <span class="tn-metric">
          <span class="tn-mini"><?= $icon('ts') ?> Tailscale</span>
          <?= $badge($row['state']) ?>
          <?php if ($row['ping'] !== null): ?><small><?= (float)$row['ping'] ?> ms</small><?php endif; ?>
        </span>
        <span class="tn-bars" aria-label="<?= $t('historyTitle') ?>">
          <?php for ($j = 0; $j < 24; $j++):
              [$status, $mean] = $row['history'][$j] ?? ['empty', null];
              $label = $t('age', ['n' => 23 - $j, 'm' => 24 - $j]) . ' · ' . $t($status) . ($mean !== null ? ' · ' . (float)$mean . ' ms' : '');
              ?>
            <i class="tn-<?= $tone($status) ?>" title="<?= $label ?>"></i>
          <?php endfor; ?>
        </span>
        <span class="tn-arrow"><?= $icon($picked ? 'check' : 'arrow') ?></span>
      </a>
    <?php endforeach; ?>
  </div>
  <div class="tn-key">
    <span><?= $t('historyTitle') ?></span>
    <?php foreach (['direct', 'relay', 'offline', 'unknown', 'empty'] as $state): ?><?= $badge($state) ?><?php endforeach; ?>
  </div>
  <?php if ($current):
      $state = $current['state'];
      $traffic = $current['traffic'];
      ?>
    <section class="tn-details" id="tn-details" aria-label="<?= $t('more') ?>">
      <div class="tn-toolbar">
        <h2><?= $icon('server') ?> <?= $hostLabel($current) ?></h2>
        <?php if ($at): ?><small><?= $t('updated') ?> <span class="nc-date"><?= gmdate('Y-m-d', $at) ?> </span><?= gmdate('H:i:s', $at) ?> UTC</small><?php endif; ?>
      </div>
      <div class="tn-paths">
        <div class="tn-panel">
          <strong><?= $icon('cloud') ?> <?= $current['connector'] ? ($site ? $v->e($site) : $t('none')) : 'Cloudflare Tunnel' ?></strong>
          <?php if (!$current['connector']): ?>
            <div class="tn-empty"><?= $t('noCf') ?></div>
          <?php else: ?>
            <div class="tn-path tn-<?= $sampled && !$ok ? 'bad' : $tone($cf['state']) ?>">
              <span><?= $icon('globe') ?><?= $t('probe') ?></span><i></i>
              <span><?= $icon('cloud') ?><?= $connector ? $connections : $t('none') ?> <?= $fresh ? $v->e(implode(' / ', $cf['protocols'] ?? [])) : '' ?></span><i></i>
              <span><?= $icon('server') ?><?= $http ? 'HTTPS ' . $http : '—' ?><?= $fresh && isset($cf['ms']) ? ' · ' . (int)$cf['ms'] . ' ms' : '' ?></span>
            </div>
            <?php if ($sampled && !$ok): ?><div class="tn-bad"><?= $t($http === 200 ? 'noRay' : 'publicFail') ?></div><?php endif; ?>
            <?php if ($fresh && !empty($cf['edges'])): ?><small><?= $v->e(strtoupper(implode(' · ', $cf['edges']))) ?></small><?php endif; ?>
            <?php if (!empty($cf['samples'])): ?>
              <div class="tn-foot"><?= $t('sampleRate', ['n' => (int)$cf['samples']]) ?>
                <b><?= number_format(100 * (int)$cf['ok'] / $cf['samples'], 2) ?>%</b>
                <b class="<?= $cf['errors522'] ? 'tn-bad' : '' ?>">522 × <?= (int)$cf['errors522'] ?></b>
              </div>
            <?php endif; ?>
          <?php endif; ?>
        </div>
        <div class="tn-panel">
          <strong><?= $icon('ts') ?> Tailscale</strong>
          <div class="tn-path tn-<?= $tone($state) ?>">
            <span><?= $icon('monitor') ?><?= $current['connector'] ? 'tailscaled' : $v->e($rows[$origin]['label']) ?></span><i></i>
            <span><?= $icon('ts') ?><?= $t($state) ?></span><i></i>
            <span><?= $icon('server') ?><?= $current['ping'] !== null ? (float)$current['ping'] . ' ms' : ($current['connector'] ? 'tailscale0' : $v->e($current['label'])) ?></span>
          </div>
          <small><?= $t(match ($state) {
              'local' => 'noPing', 'stale', 'unknown' => 'unknownInfo', default => $state . 'Info',
          }) ?></small>
          <?php
          $times = array_filter($current['recent'], 'is_numeric');
          if ($times):
              $max = max(1, max($times));
              ?>
            <div class="tn-trend">
              <span><?= $t('latency') ?> · <?= (float)min($times) ?>–<?= (float)max($times) ?> ms</span>
              <svg viewBox="0 0 360 27" preserveAspectRatio="none" aria-label="<?= $t('latency') ?>" role="img">
                <?php foreach ($times as $minute => $ms): ?>
                  <rect x="<?= 6 * (int)$minute ?>" y="<?= 26 - round(25 * $ms / $max) ?>" width="4" height="<?= 1 + round(25 * $ms / $max) ?>" rx="1">
                    <title><?= $t('minutes', ['n' => 59 - (int)$minute]) ?> · <?= (float)$ms ?> ms</title>
                  </rect>
                <?php endforeach; ?>
              </svg>
            </div>
          <?php endif; ?>
          <div class="tn-foot">
            <?php if ($traffic): ?>
              <?= $t('traffic') ?>
              <b>↓ <?= $t('rx') ?> <?= $bytes($traffic[0]) ?></b>
              <b>↑ <?= $t('tx') ?> <?= $bytes($traffic[1]) ?></b>
            <?php else: ?><?= $t('noTraffic') ?><?php endif; ?>
          </div>
        </div>
      </div>
    </section>
  <?php endif; ?>
  <?php endif; ?>
</div>
