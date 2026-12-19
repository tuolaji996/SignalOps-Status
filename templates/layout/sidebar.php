<?php
/** @var SignalOps\Status\View\View $v @var SignalOps\Status\View\Ui $ui @var SignalOps\Status\App $app @var array $page */
use SignalOps\Status\I18n\I18n;

$otherLocale = $app->i18n->locale === 'en' ? 'zh-CN' : 'en';
$otherLabels = I18n::loadLocale($app->root . '/lang', $otherLocale);
$active = (string)($page['nav'] ?? '');
?>
  <nav id="nav" class="app-nav" aria-label="<?= $v->t('common.nav.label') ?>">
    <div class="nav-tools">
      <div class="app-nav-head">
        <a class="brand" href="/">
          <svg aria-hidden="true" width="22" height="22" viewBox="0 0 22 22"><rect x="1" y="1" width="20" height="20" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M5 12h3l2-5 3 9 2-4h2" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/></svg>
          <span><?= $v->e($appName ?? $app->t('common.app.name')) ?></span>
        </a>
        <button type="button" class="nav-search-toggle" hidden aria-expanded="false" aria-controls="nav-search"
                aria-label="<?= $v->t('common.nav.search') ?>" data-open-label="<?= $v->t('common.nav.search') ?>"
                data-close-label="<?= $v->t('common.nav.search_close') ?>">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
            <g><circle cx="10.5" cy="10.5" r="6.75"/><path d="m16 16 5 5"/></g>
            <path d="m6 15 6-6 6 6"/>
          </svg>
        </button>
        <a class="app-nav-close" href="#main"><span class="ui-sr-only"><?= $v->t('common.nav.close') ?></span><svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16"><path d="M4 4l8 8M12 4l-8 8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></a>
      </div>
      <div id="nav-search" role="search" hidden>
        <input type="search" autocomplete="off" spellcheck="false" aria-label="<?= $v->t('common.nav.search') ?>"
               placeholder="<?= $v->t('common.nav.search') ?>">
        <div role="status" class="nav-empty" hidden><?= $v->t('common.nav.no_matches') ?></div>
      </div>
    </div>
<?php foreach ($app->nav->groups() as $group): ?>
    <details class="nav-group" data-area="<?= $v->e($group['area']) ?>" open>
      <summary class="nav-group-label" data-alt="<?= $v->e($otherLabels[$group['label']] ?? '') ?>">
        <?= $v->t((string)$group['label']) ?>
        <svg aria-hidden="true" width="14" height="14" viewBox="0 0 16 16"><path d="m5.5 3.5 4.5 4.5-4.5 4.5" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </summary>
      <div class="nav-items">
<?php foreach ($group['items'] as $item):
    $isActive = ($item['key'] ?? '') === $active;
    // Login and error pages also have an active nav item. Only a successful view counts.
    $viewed = $isActive && !empty($item['new']) && ($page['status_code'] ?? 200) === 200
        && (empty($item['private']) || $app->authenticated || $app->demo()); ?>
      <a class="nav-item<?= $isActive ? ' is-active' : '' ?>" href="<?= $v->e($item['href']) ?>" data-alt="<?= $v->e($otherLabels[$item['label']] ?? '') ?>"<?= $isActive ? ' aria-current="page"' : '' ?><?= $viewed ? ' data-viewed' : '' ?>>
        <span><?= $v->t((string)$item['label']) ?></span>
        <span class="nav-item-marks"><?php if (!empty($item['new'])): ?><?= $ui->newBadge($item['key']) ?><?php endif; ?><?php if (!empty($item['private'])): ?><?= $ui->lockIcon() ?><?php endif; ?></span>
      </a>
<?php endforeach; ?>
      </div>
    </details>
<?php endforeach; ?>
  </nav>
