<!doctype html>
<html lang="en" data-theme="<?= theme() ?>"<?= ' data-accent="' . e(site_accent()) . '"' ?>>
<head><?= head_tags($title ?? '') ?></head>
<body data-base="<?= e(base_url()) ?>">
<button class="icon-btn theme-float" data-action="theme" aria-label="Toggle light/dark mode"><?= theme() === 'light' ? icon('moon') : icon('sun') ?></button>
<div class="auth-wrap"><div class="auth-card">
  <div class="auth-logo">
    <?php if (setting('logo_path')): ?>
      <img class="brand-logo-custom" style="height:56px;max-width:240px;object-fit:contain" src="<?= e(url('media', ['f' => 'logo'])) ?>" alt="<?= e(business_name()) ?>">
    <?php else: ?>
      <img class="mark" src="<?= e(site_icon_url()) ?>" alt="" width="64" height="64">
      <?= wordmark() ?>
    <?php endif; ?>
    <div class="tagline"><?= e($tagline ?? 'E-commerce operations, orders & COD') ?></div>
  </div>
  <?php foreach (flashes() as [$t, $m]): ?><div class="alert alert-<?= e($t) ?>"><?= e($m) ?></div><?php endforeach; ?>
  <?= $content ?>
</div></div>
</body>
</html>
