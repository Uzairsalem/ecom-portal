<?php
/**
 * Status timeline for one order (v2.1 redesign).
 * Driven by the status STAGE (lib/orders.php stages()), labelled with the status NAME and colour,
 * so custom statuses (Settings → statuses, e.g. "Call back" on stage Lead) work without changes.
 * Uses only existing order columns: created_at, confirmed_at, shipped_at, delivered_at, rto_at, returned_at, cancelled_at.
 */
function status_track(array $o): string
{
    $stage = (string)($o['stage'] ?? '');
    $name = (string)($o['status_name'] ?? '');
    $color = preg_match('/^#[0-9a-f]{3,8}$/i', (string)($o['status_color'] ?? '')) ? $o['status_color'] : '#64748b';
    $label = ['lead' => 'Lead', 'confirmed' => 'Confirmed', 'shipped' => 'Shipped', 'delivered' => 'Delivered',
        'rto' => 'Returning / RTO', 'returned' => 'RTO Received', 'cancelled' => 'Cancelled', 'discarded' => 'Discarded'];
    $col = ['lead' => 'created_at', 'confirmed' => 'confirmed_at', 'shipped' => 'shipped_at', 'delivered' => 'delivered_at',
        'rto' => 'rto_at', 'returned' => 'returned_at', 'cancelled' => 'cancelled_at', 'discarded' => 'cancelled_at'];
    $happy = ['lead', 'confirmed', 'shipped', 'delivered'];
    if (in_array($stage, ['rto', 'returned'], true)) { $steps = ['lead', 'confirmed', 'shipped', 'rto', 'returned']; $kind = 'branch'; }
    elseif (in_array($stage, ['cancelled', 'discarded'], true)) {
        $steps = array_values(array_filter($happy, fn($s) => $s === 'lead' || !empty($o[$col[$s]])));
        $steps[] = $stage; $kind = 'off';
    } elseif (in_array($stage, $happy, true)) { $steps = $happy; $kind = 'path'; }
    else { return ''; }
    $cur = (int)array_search($stage, $steps, true);
    $n = count($steps);
    $p = $n > 1 ? $cur / ($n - 1) : 1;
    $svg = fn(string $d) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
    $check = $svg('<path d="M5 12.5l4.2 4.2L19 7"/>'); $cross = $svg('<path d="M7 7l10 10M17 7L7 17"/>'); $ret = $svg('<path d="M9 14L4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/>');
    $li = '';
    foreach ($steps as $i => $s) {
        $cls = $i < $cur ? 'done' : ($i === $cur ? 'cur' : 'todo');
        if ($i === $cur && $stage === 'delivered') $cls .= ' end';
        if (in_array($s, ['rto', 'returned'], true)) $cls .= ' branch';
        if (in_array($s, ['cancelled', 'discarded'], true)) $cls .= ' off';
        $glyph = '';
        if ($i === $cur && in_array($s, ['cancelled', 'discarded'], true)) $glyph = $cross;
        elseif ($s === 'rto' && $i <= $cur) $glyph = $ret;
        elseif ($i < $cur || $stage === 'delivered') $glyph = $check;
        $when = !empty($o[$col[$s]]) && $i <= $cur ? date('d M, H:i', strtotime((string)$o[$col[$s]])) : '';
        if ($i === $cur && $name !== '' && mb_strtolower($name) !== mb_strtolower($label[$s])) { $title = e($name); $sub = e($label[$s]) . ' stage' . ($when ? ' · ' . e($when) : ''); }
        else { $title = e($label[$s]); $sub = e($when); }
        $d = ($cur && $i <= $cur) ? (int)round(200 + 900 * $i / $cur) : 200;
        $li .= '<li class="' . $cls . '" style="--d:' . $d . 'ms"' . ($i === $cur ? ' aria-current="step"' : '') . '><i>' . $glyph . '</i><b>' . $title . '</b>' . ($sub !== '' ? '<small>' . $sub . '</small>' : '') . '</li>';
    }
    $note = $kind === 'path' ? 'Step ' . ($cur + 1) . ' of ' . $n : ($kind === 'branch' ? 'Returned before delivery' : 'Closed');
    return '<div class="card ost ost-' . $kind . '" style="--ost-n:' . $n . ';--ost-p:' . number_format($p, 4, '.', '') . ';--ost-c:' . e($color) . '" role="group" aria-label="Order progress: ' . e($name) . ' (' . e($label[$stage]) . ' stage)">'
        . '<div class="ost-head"><h2>Progress</h2><span class="ost-note">' . e($note) . '</span></div><ol class="ost-track">' . $li . '</ol></div>';
}
