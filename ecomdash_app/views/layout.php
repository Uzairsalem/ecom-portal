<?php

$u = current_user();
$route = $GLOBALS['__route'] ?? '';
$title = $title ?? '';
$nav = [
    ['', 'home', 'Dashboard', 'orders.view'],
    ['orders', 'orders', 'Orders', 'orders.view'],
    ['orders/new', 'plus', 'New order', 'orders.create'],
    ['products', 'box', 'Products & stock', 'products.view'],
    ['@Finance'],
    ['settlements', 'truck', 'Courier COD', 'settlements.view'],
    ['expenses', 'receipt', 'Expenses', 'expenses.view|expenses.create'],
    ['accounts', 'wallet', 'Accounts', 'accounts.view'],
    ['receivables', 'clock', 'Receivables', 'accounts.view'],
    ['reports', 'chart', 'Reports', 'reports.view'],
    ['@Admin'],
    ['overview', 'globe', 'All countries', 'overview.view'],
    ['couriers', 'truck', 'Couriers', 'settings.manage'],
    ['users', 'users', 'Users', 'users.manage'],
    ['blacklist', 'ban', 'Blacklist', 'blacklist.manage'],
    ['activity', 'clock', 'Activity log', 'activity.view'],
    ['settings', 'settings', 'Settings', 'settings.manage'],
];
$active = function (string $r) use ($route) {
    if ($r === '') return $route === '';
    if ($r === 'orders') return $route === 'orders' || in_array($route, ['orders/view', 'orders/edit', 'orders/import', 'orders/print'], true);
    return $route === $r || str_starts_with($route, $r . '/');
};
$canAny = fn(string $perms) => (bool)array_filter(explode('|', $perms), fn($p) => can($p));
$collapsed = ($_COOKIE['sb'] ?? 'c') === 'c'; // redesign: sidebar starts folded (icon rail) until the user expands it (cookie sb=o)
?><!doctype html>
<html lang="en" data-theme="<?= theme() ?>"<?= ' data-accent="' . e(site_accent()) . '"' ?>>
<head><?= head_tags($title) ?></head>
<body data-base="<?= e(base_url()) ?>">
<div class="app<?= $collapsed ? ' collapsed' : '' ?>">
  <aside class="sidebar" aria-label="Main navigation">
    <a class="brand" href="<?= e(url('')) ?>">
      <?= logo_img() ?>
      <?php if (setting('logo_path')): ?><img class="icon-only" style="display:none" src="<?= e(site_icon_url()) ?>" alt="" width="34" height="34"><?php else: ?><?= wordmark() ?><?php endif; ?>
    </a>
    <nav class="nav">
      <?php $pendingSec = null; foreach ($nav as $n):
        if (str_starts_with($n[0], "@")) { $pendingSec = substr($n[0], 1); continue; }
        if (!$canAny($n[3])) continue;
        if ($pendingSec) { echo '<div class="sec">' . e($pendingSec) . '</div>'; $pendingSec = null; } ?>
        <a href="<?= e(url($n[0])) ?>" class="<?= $active($n[0]) ? 'active' : '' ?>" title="<?= e($n[2]) ?>"><?= icon($n[1]) ?><span><?= e($n[2]) ?></span></a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot"><?= e(business_name()) ?> · v<?= APP_VERSION ?></div>
  </aside>
  <div class="backdrop" data-action="close-menu"></div>
  <div class="main">
    <header class="topbar">
      <button class="icon-btn menu-toggle" data-action="menu" aria-label="Open menu"><?= icon('menu') ?></button>
      <button class="icon-btn collapse-toggle" data-action="collapse" aria-label="Collapse sidebar" title="Collapse sidebar"><?= icon('sidebar') ?></button>
      <?php $wsc = ws(); $wsList = allowed_countries(); ?>
      <details class="ws-switch" data-ws-switch>
        <summary title="Switch country workspace"><span class="ws-flag"><?= e($wsc['flag'] ?: $wsc['iso2'] ?? '') ?></span><span class="ws-name"><?= e($wsc['name'] ?? '') ?></span><span class="ws-cur"><?= e($wsc['currency_code'] ?? '') ?></span><?= count($wsList) > 1 ? icon('chevron') : '' ?></summary>
        <?php if (count($wsList) > 1 || can('overview.view')): ?><div class="ws-menu" role="menu">
          <?php foreach ($wsList as $c): ?><a role="menuitem" href="<?= e(url($route, ['ws' => $c['id']])) ?>" data-nopjax class="<?= (int)$c['id'] === current_country_id() ? 'on' : '' ?>"><span class="ws-flag"><?= e($c['flag'] ?: $c['iso2']) ?></span><span><?= e($c['name']) ?></span><small><?= e($c['currency_code']) ?></small></a><?php endforeach; ?>
          <?php if (can('overview.view')): ?><a role="menuitem" href="<?= e(url('overview')) ?>" data-nopjax class="ws-all"><span class="ws-flag">🌐</span><span>All countries overview</span></a><?php endif; ?>
          <?php if (can('settings.manage')): ?><a role="menuitem" href="<?= e(url('settings', ['tab' => 'countries', 'new' => 1])) ?>" data-nopjax class="ws-all"><span class="ws-flag">＋</span><span>Add country…</span></a><?php endif; ?>
        </div><?php endif; ?>
      </details>
      <div class="title"><?= e($title) ?></div>
      <?php if (can('orders.create') && $route !== 'orders/new'): ?><a class="btn btn-primary btn-sm hide-sm" href="<?= e(url('orders/new')) ?>"><?= icon('plus') ?>New order</a><?php endif; ?>
      <button class="icon-btn" data-action="theme" aria-label="Toggle light/dark mode" title="Toggle light/dark"><?= theme() === 'light' ? icon('moon') : icon('sun') ?></button>
      <a class="user-chip" href="<?= e(url('profile')) ?>" title="My profile"><span class="avatar"><?= e(mb_strtoupper(mb_substr($u['name'] ?? '?', 0, 1))) ?></span><span class="uname"><?= e($u['name'] ?? '') ?><br><small><?= e(roles()[$u['role']] ?? '') ?></small></span></a>
      <form method="post" action="<?= e(url('logout')) ?>" class="inline-form"><?= csrf_field() ?><button class="icon-btn" aria-label="Sign out" title="Sign out"><?= icon('logout') ?></button></form>
    </header>
    <main class="content" id="main-content">
      <?php foreach (flashes() as [$t, $m]): ?><div class="alert alert-<?= e($t) ?>"><?= e($m) ?></div><?php endforeach; ?>
      <?= $content ?>
    </main>
  </div>
</div>
</body>
</html>
