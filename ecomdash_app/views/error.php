<div class="card" style="max-width:560px;margin:2rem auto;text-align:center">
  <h1 style="font-size:2.2rem;margin-bottom:.25rem"><?= (int)$code ?></h1>
  <h2><?= e($title) ?></h2>
  <p class="muted"><?= e($message) ?></p>
  <p><a class="btn" href="<?= e(url('')) ?>">Back to dashboard</a></p>
</div>
