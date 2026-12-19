<?php
declare(strict_types=1);

// Included inside the authenticated tunnel panel. All views share the same snapshot.
if ($view === 'topology'): ?>
  <section class="tn-details nc-map">
    <h2><?= $icon('globe') ?><?= $t('path') ?></h2>
    <div class="nc-map-public">
      <div><?= $icon('globe') ?><strong><?= $site ? $v->e($site) : $t('none') ?></strong>
        <small class="tn-<?= $tone($publicState) ?>"><?= $http ? 'HTTPS ' . $http : (!$site ? $t('none') : ($sampled ? $t('unreachable') : '—')) ?><?= $fresh && isset($cf['ms']) ? ' · ' . (int)$cf['ms'] . ' ms' : '' ?></small>
      </div>
      <i class="tn-<?= $tone($publicState) ?>"></i>
      <div><?= $icon('cloud') ?><strong>Cloudflare Tunnel</strong>
        <small><?= $connections ?> <?= $fresh ? $v->e(implode(' / ', $cf['protocols'] ?? [])) : '' ?></small>
        <?= $badge($cf['state']) ?>
      </div>
      <i class="tn-<?= $tone($cf['state']) ?>"></i>
      <a href="<?= $url('list', $origin) ?>" data-tn-nav="gateway"><?= $icon('server') ?><strong><?= $sources['ts:' . $origin] ?></strong>
        <small><?= $t('details') ?> <?= $icon('arrow') ?></small>
      </a>
    </div>
    <?php if ($fresh && $http === 200 && !$ok): ?><p class="tn-warn"><?= $t('noRay') ?></p><?php endif; ?>
    <h2><?= $icon('ts') ?>Tailscale</h2>
    <div class="nc-tree">
      <a href="<?= $url('list', $origin) ?>" data-tn-nav="origin">
        <?= $icon('server') ?><strong><?= $sources['ts:' . $origin] ?></strong>
        <?= $badge($rows[$origin]['state'] ?? 'unknown') ?>
      </a>
      <div class="nc-branches">
        <?php foreach ($rows as $key => $row): if ($row['connector']) continue; ?>
          <a href="<?= $url('list', (string)$key) ?>" class="nc-peer" data-tn-nav="peer-<?= $v->e($key) ?>">
            <i class="tn-<?= $tone($row['state']) ?>"></i>
            <strong><?= $icon('server') ?><?= $hostLabel($row) ?></strong>
            <?= $badge($row['state']) ?>
            <small><?= $row['ping'] !== null ? (float)$row['ping'] . ' ms' : '—' ?></small>
            <?= $icon('arrow') ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php elseif (empty($network['series'])): ?>
  <div class="tn-details tn-empty"><?= $t('reportWait') ?></div>
<?php elseif ($view === 'incidents'): ?>
  <section class="tn-details">
    <div class="tn-toolbar">
      <h2><?= $t('eventTitle', ['n' => (int)$network['total']]) ?></h2>
      <small><?= $t('sampled522') ?> · <?= $errors522 ?></small>
    </div>
    <?php if (!$network['events']): ?>
      <div class="nc-clear">
        <?php if ($fresh && (!$connector || $cf['state'] === 'healthy') && (!$site || $ok) && !$unknown): ?>
          <?= $icon('check') ?><strong><?= $t('noEvents') ?></strong>
        <?php else: ?><strong><?= $t('unknown') ?></strong><?php endif; ?>
        <small><?= $t('noEventsDetail') ?></small>
      </div>
    <?php endif; ?>
    <?php if ($network['total'] > 50): ?><small><?= $t('eventLimit') ?></small><?php endif; ?>
    <?php foreach ($network['events'] as $i => $event):
        $source = $event['source'];
        if (!isset($sources[$source])) continue;
        $status = !$fresh && $event['status'] === 'active' ? 'unconfirmed' : $event['status'];
        $color = match ($status) { 'recovered' => 'ok', 'active' => 'bad', default => 'warn' };
        ?>
      <a class="nc-event" data-tn-nav="event-<?= (int)$i ?>" href="<?= $url('list', $target($source)) ?>">
        <span class="tn-badge tn-<?= $color ?>"><?= $t($status) ?></span>
        <div>
          <strong><?= $sources[$source] ?></strong>
          <?php foreach ($event['reasons'] as $reason): ?>
            <span class="tn-bad"><?= str_starts_with($reason, 'HTTP ') ? $v->e($reason) : $t($reason) ?></span>
          <?php endforeach; ?>
          <small><?= $t('checks', ['n' => (int)$event['checks']]) ?></small>
        </div>
        <small><?= gmdate('m-d H:i:s', $event['start']) ?> → <?= isset($event['end']) ? '' : $t('lastFailure') . ' ' ?><?= gmdate('m-d H:i:s', $event['end'] ?? $event['last']) ?> UTC</small>
        <?= $icon('arrow') ?>
      </a>
    <?php endforeach; ?>
  </section>
<?php else: ?>
  <section class="tn-fleet nc-history">
    <div class="nc-hour-row nc-caption">
      <strong><?= $t('server') ?></strong>
      <span><?= $t('hoursAgo') ?><span><?= $t('latest') ?></span></span>
      <strong><?= $t('rate') ?></strong>
    </div>
    <?php foreach ($sources as $source => $label):
        $series = $network['series'][$source] ?? null;
        if (!$series) continue;
        [$passed, $failed, $missing] = $series['totals'];
        $observed = $passed + $failed;
        ?>
      <a class="nc-hour-row" href="<?= $url('list', $target($source)) ?>" data-tn-nav="history-<?= $v->e($source) ?>">
        <div><strong><?= $label ?></strong>
          <small><?= $t('observed', ['n' => $observed, 'ok' => $passed]) ?><?= $missing ? ' · ' . $t('untested', ['n' => $missing]) : '' ?></small>
        </div>
        <span class="tn-bars">
          <?php foreach ($series['hours'] as $j => [$good, $bad, $unknownCount]):
              $color = $bad ? ($good ? 'warn' : 'bad') : ($good ? 'ok' : 'mute');
              $hint = $t('age', ['n' => 23 - $j, 'm' => 24 - $j]) . ' · ' .
                  $t('observed', ['ok' => $good, 'n' => $good + $bad]) . ' · ' . $t('untested', ['n' => $unknownCount]);
              ?>
            <i class="tn-<?= $color ?>" title="<?= $hint ?>"></i>
          <?php endforeach; ?>
        </span>
        <b class="<?= $failed ? 'tn-warn' : '' ?>"><?= $observed ? number_format(100 * $passed / $observed, 2) . '%' : '—' ?></b>
      </a>
    <?php endforeach; ?>
  </section>
  <div class="tn-key">
    <?php foreach (['ok' => 'good', 'warn' => 'partial', 'bad' => 'bad', 'mute' => 'empty'] as $color => $key): ?>
      <span class="tn-badge tn-<?= $color ?>"><?= $t($key) ?></span>
    <?php endforeach; ?>
  </div>
  <small><?= $t('method') ?></small>
<?php endif; ?>
