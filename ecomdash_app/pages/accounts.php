<?php
require_perm('accounts.view');
if (is_post()) {
    try {
        $a = str_in('action');
        if ($a === 'transfer') {
            transfer_create(int_in('from'), int_in('to'), num_in('amount'), str_in('date', today()), str_in('note'), num_in('to_amount') ?: null);
            flash('success', 'Transfer recorded.');
        } elseif ($a === 'manual') {
            $amt = num_in('amount') * (str_in('dir') === 'out' ? -1 : 1);
            if (!$amt) throw new ValidationError(['Enter an amount.']);
            if ((int)(account(int_in('account_id'))['country_id'] ?? 0) !== current_country_id()) throw new ValidationError(['Account not in this workspace.']);
            if (!valid_date(str_in('date'))) throw new ValidationError(['Invalid date.']);
            $lid = ledger_add(int_in('account_id'), $amt, 'manual', str_in('description') ?: 'Manual entry', 'manual', null, str_in('date'));
            log_activity('ledger.manual', 'account', int_in('account_id'), ['amount' => $amt, 'desc' => str_in('description')]);
            flash('success', 'Entry added.');
        }
    } catch (ValidationError $e) { flash('error', implode(' ', $e->errors)); }
    redirect('accounts');
}
$accs = accounts_with_balances(false);
$active = array_filter($accs, fn($a) => $a['active']);
$transfers = all('SELECT t.*, a.name AS from_name, a.currency AS from_cur, b.name AS to_name, b.currency AS to_cur FROM transfers t JOIN accounts a ON a.id = t.from_account_id JOIN accounts b ON b.id = t.to_account_id WHERE a.country_id = ? ORDER BY t.transfer_date DESC, t.id DESC LIMIT 20', [current_country_id()]);
ob_start(); ?>
<div class="page-head"><h1>Funds &amp; accounts</h1><a class="btn" href="<?= e(url('settings', ['tab' => 'accounts'])) ?>">Manage accounts</a></div>
<div class="kpis">
  <?php $tot = 0; foreach ($active as $a): $tot += convert_amount((float)$a['balance'], $a['currency'], ws_currency()); ?>
  <a class="kpi" href="<?= e(url('accounts/ledger', ['id' => $a['id']])) ?>"><div class="k-label"><?= e($a['name']) ?></div><div class="k-val <?= $a['balance'] < 0 ? 'neg' : '' ?>"><?= money($a['balance'], $a['currency']) ?></div><div class="k-sub"><?= e(account_types()[$a['type']] ?? $a['type']) ?></div></a>
  <?php endforeach; ?>
  <div class="kpi" style="border-color:var(--accent)"><div class="k-label">Total (<?= e(ws_currency()) ?>)</div><div class="k-val"><?= money($tot, ws_currency()) ?></div><div class="k-sub">incl. COD held by couriers</div></div>
</div>
<div class="grid g2">
  <form class="card" method="post" action="<?= e(url('accounts')) ?>"><h2>Transfer between accounts</h2><?= csrf_field() ?><input type="hidden" name="action" value="transfer">
    <div class="form-grid">
      <div class="field"><label>From</label><select name="from" required><?php foreach ($active as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['name']) ?> (<?= e($a['currency']) ?>)</option><?php endforeach; ?></select></div>
      <div class="field"><label>To</label><select name="to" required><?php foreach ($active as $i => $a): ?><option value="<?= $a['id'] ?>" <?= $a['type'] === 'cash' ? 'selected' : '' ?>><?= e($a['name']) ?> (<?= e($a['currency']) ?>)</option><?php endforeach; ?></select></div>
      <div class="field"><label class="req">Amount (<?= e(ws_currency()) ?>)</label><input type="number" step="0.01" min="0.01" name="amount" required></div>
      <div class="field"><label>Date</label><input type="date" name="date" value="<?= e(today()) ?>"></div>
      <div class="field"><label>Note</label><input type="text" name="note" maxlength="255"></div>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Record transfer</button></div>
  </form>
  <form class="card" method="post" action="<?= e(url('accounts')) ?>"><h2>Manual entry</h2><?= csrf_field() ?><input type="hidden" name="action" value="manual">
    <div class="form-grid">
      <div class="field"><label>Account</label><select name="account_id"><?php foreach ($active as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Direction</label><select name="dir"><option value="in">Money in (+)</option><option value="out">Money out (−)</option></select></div>
      <div class="field"><label class="req">Amount</label><input type="number" step="0.01" min="0.01" name="amount" required></div>
      <div class="field"><label>Date</label><input type="date" name="date" value="<?= e(today()) ?>"></div>
      <div class="field span2"><label>Description</label><input type="text" name="description" maxlength="255" placeholder="e.g. Owner capital, bank charges, refund"></div>
    </div>
    <div class="form-actions"><button class="btn">Add entry</button></div>
  </form>
</div>
<div class="card"><h2>Recent transfers</h2><div class="table-wrap"><table class="t cards"><thead><tr><th>Date</th><th>From</th><th>To</th><th class="num">Amount</th><th>Note</th></tr></thead><tbody>
<?php foreach ($transfers as $t): ?><tr><td data-label="Date"><?= e(fmt_d($t['transfer_date'])) ?></td><td data-label="From"><?= e($t['from_name']) ?></td><td data-label="To"><?= e($t['to_name']) ?></td><td class="num" data-label="Amount"><?= money($t['amount'], $t['from_cur']) ?><?= $t['from_cur'] !== $t['to_cur'] ? ' → ' . money($t['to_amount'], $t['to_cur']) : '' ?></td><td data-label="Note"><?= e($t['note'] ?? '') ?></td></tr><?php endforeach; ?>
<?php if (!$transfers): ?><tr><td colspan="5" class="empty">No transfers yet.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Accounts']);
