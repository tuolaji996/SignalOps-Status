<?php
/** Phone bottom tab bar (≤ 760px). Tabs come from 'mobile_tabs' in src/Nav/<area>.php. */
/** @var SignalOps\Status\View\View $v @var SignalOps\Status\App $app @var array $page */
$active = (string)($page['nav'] ?? '');
$activeItem = $active !== '' ? $app->nav->item($active) : null;
$tabs = $app->nav->mobileTabs();
// Active tab: exact nav key; otherwise the area's tab when the area has exactly one; otherwise "More".
$activeIndex = null;
foreach ($tabs as $i => $tab) {
    if ($tab['key'] === $active) {
        $activeIndex = $i;
    }
}
if ($activeIndex === null && $activeItem !== null) {
    $sameArea = array_keys(array_filter($tabs, static fn (array $tab): bool => $tab['area'] === $activeItem['area']));
    $activeIndex = count($sameArea) === 1 ? $sameArea[0] : null;
}
$tabIcon = static function (string $key): string {
    $paths = [
        'home.overview' => 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
        'home.servers' => 'M3 4h18v6H3zM3 14h18v6H3zM6 7h1m-1 10h1',
        'more' => 'M3 6h18M3 12h18M3 18h18',
        'home.alerts' => 'M4 17h16l-2-3V9a6 6 0 0 0-12 0v5zM10 20q2 3 4 0',
        'home.latency' => 'M2 12h5l3-8 4 16 3-8h5',
    ];
    $d = $paths[$key] ?? $paths['more'];
    return '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="'.$d.'"/></svg>';
};
?>
<nav class="mobile-tabs" aria-label="<?= $v->t('common.nav.tabs') ?>">
<?php foreach ($tabs as $i => $tab): $isActive = $i === $activeIndex; ?>
  <a class="mobile-tab<?= $isActive ? ' is-active' : '' ?>" href="<?= $v->e($tab['href']) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>><?= $tabIcon($tab['key']) ?><?= $v->t((string)$tab['label']) ?></a>
<?php endforeach; ?>
  <a class="mobile-tab<?= $activeIndex === null && $active !== '' ? ' is-active' : '' ?>" href="#nav" aria-controls="nav"><?= $tabIcon('more') ?><?= $v->t('common.nav.more') ?></a>
</nav>
