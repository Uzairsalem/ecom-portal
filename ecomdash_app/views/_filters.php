<?php
/** Global date range + store filter bar. Vars: $dr (date_range()), $showStore, $showCompare, $extra (html), $keep (array of extra query params) */
$route = $GLOBALS['__route'] ?? '';
$keep = $keep ?? [];
$showStore = $showStore ?? true;
$showCompare = $showCompare ?? false;
$stores = allowed_stores();
$sel = selected_store();
?>
<div class="filterbar no-print" data-pjax-scope>
  <div class="chips" role="group" aria-label="Date range">
    <?php foreach (date_presets() as $k => $label): if ($k === 'custom') continue; ?>
      <a class="chip<?= $dr['preset'] === $k ? ' on' : '' ?>" href="<?= e(url($route, array_merge($keep, ['preset' => $k]))) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    <button type="button" class="chip<?= $dr['preset'] === 'custom' ? ' on' : '' ?>" data-action="custom-range"><?= $dr['preset'] === 'custom' ? e($dr['label']) : 'Custom' ?></button>
  </div>
  <form class="range-custom<?= $dr['preset'] === 'custom' ? '' : '' ?>" method="get" action="<?= e(url($route)) ?>" data-pjax>
    <?php foreach ($keep as $k => $v) if ($v !== '' && $v !== null && !is_array($v)): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endif; ?>
    <?php if (!cfg('pretty_urls', true)): ?><input type="hidden" name="r" value="<?= e($route) ?>"><?php endif; ?>
    <input type="date" name="from" value="<?= e($dr['from']) ?>" max="<?= e(today()) ?>" aria-label="From">
    <span class="muted">→</span>
    <input type="date" name="to" value="<?= e($dr['to']) ?>" max="<?= e(today()) ?>" aria-label="To">
    <button class="btn btn-sm btn-primary">Apply</button>
  </form>
  <?php if ($showStore && count($stores) > 1): ?>
    <form method="get" action="<?= e(url($route)) ?>" data-pjax data-autosubmit>
      <?php foreach ($keep as $k => $v) if ($v !== '' && $v !== null && !is_array($v) && $k !== 'store'): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endif; ?>
      <?php if (!cfg('pretty_urls', true)): ?><input type="hidden" name="r" value="<?= e($route) ?>"><?php endif; ?>
      <select name="store" aria-label="Store">
        <option value="0"><?= user_store_ids() === null ? 'All stores' : 'All my stores' ?></option>
        <?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $sel === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?> (<?= e($s['currency_code']) ?>)</option><?php endforeach; ?>
      </select>
    </form>
  <?php endif; ?>
  <?php if ($showCompare): ?>
    <a class="chip<?= $dr['compare'] ? ' on' : '' ?>" style="border:1px solid var(--line)" href="<?= e(url($route, array_merge($keep, ['compare' => $dr['compare'] ? 0 : 1]))) ?>" title="Compare with the previous period (<?= e(fmt_d($dr['prev_from'])) ?> – <?= e(fmt_d($dr['prev_to'])) ?>)">⇄ Compare</a>
  <?php endif; ?>
  <?= $extra ?? '' ?>
  <span class="muted" style="margin-left:auto;font-size:.8rem"><?= e(fmt_d($dr['from'])) ?> – <?= e(fmt_d($dr['to'])) ?></span>
</div>
