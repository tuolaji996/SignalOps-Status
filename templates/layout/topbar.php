<?php
/** @var SignalOps\Status\View\View $v @var SignalOps\Status\App $app @var array $page @var string $appName */
$prefs = $app->prefs;
$request = $app->request;
$now = time();
?>
    <header class="topbar">
      <a class="brand topbar-brand" href="/"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 22 22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="1" y="1" width="20" height="20" rx="5"/><path d="M5 12h3l2-5 3 9 2-4h2"/></svg><?= $v->e($appName ?? $app->t('common.app.name')) ?></a>
      <button type="button" class="phone-settings" hidden aria-controls="display-tools" aria-expanded="false" aria-label="<?= $v->t('common.nav.settings') ?>">
        <svg aria-hidden="true" viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M3 7h4m6 0h8M3 17h9m6 0h3"/><circle cx="10" cy="7" r="3"/><circle cx="15" cy="17" r="3"/></svg>
      </button>
      <div class="topbar-status">
<?= $v->partial('layout/status-strip', ['page' => $page]) ?>
      </div>
      <div class="topbar-tools" id="display-tools">
        <time class="topbar-clock" data-clock data-clock-tz="<?= $v->e($app->i18n->timezone) ?>" datetime="<?= gmdate('Y-m-d\TH:i:s\Z', $now) ?>" title="<?= $v->e($app->i18n->timezone) ?>"><span class="topbar-clock-date" data-clock-date><?= $v->e($app->i18n->datetime($now, 'date')) ?></span> <span data-clock-time><?= $v->e($app->i18n->datetime($now, 'clock')) ?></span></time>
        <a class="btn btn-quiet" href="<?= $v->e($request->uriWith(['lang' => $prefs->otherLocale()])) ?>" hreflang="<?= $v->e($prefs->otherLocale()) ?>" lang="<?= $v->e($prefs->otherLocale()) ?>" data-lang-switch="<?= $v->e($prefs->otherLocale()) ?>"><?= $v->t('common.lang.switch_to') ?></a>
        <a class="btn btn-quiet" href="<?= $v->e($request->uriWith(['theme' => $prefs->nextTheme()])) ?>" data-theme-toggle
           data-label-system="<?= $v->t('common.theme.system') ?>" data-label-light="<?= $v->t('common.theme.light') ?>" data-label-dark="<?= $v->t('common.theme.dark') ?>"><?= $v->t('common.theme.' . $prefs->theme) ?></a>
<?php if ($app->authenticated): ?>
        <form class="topbar-logout" method="post" action="/logout">
          <input type="hidden" name="csrf" value="<?= $v->e($app->csrf) ?>">
          <input type="hidden" name="return" value="<?= $v->e($request->path) ?>">
          <button type="submit" class="btn btn-quiet"><?= $v->t('common.login.logout') ?></button>
        </form>
<?php endif; ?>
      </div>
    </header>
