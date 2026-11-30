<?php
declare(strict_types=1);
/* Lightweight server-rendered SVG charts (theme-aware via CSS classes, clickable). */

function nice_max(float $v): float
{
    if ($v <= 0) return 1;
    $e = 10 ** floor(log10($v));
    foreach ([1, 2, 2.5, 5, 10] as $m) if ($v <= $m * $e) return $m * $e;
    return 10 * $e;
}

/**
 * Combo chart: bars (left axis) + optional line (right axis).
 * $points: [['label'=>..,'bar'=>n,'line'=>n,'href'=>url,'title'=>..], ...]
 */
function svg_combo(array $points, string $barName, string $lineName = '', string $lineCur = ''): string
{
    $n = count($points);
    if (!$n) return '<p class="muted">No data.</p>';
    $W = 900; $H = 260; $pl = 40; $pr = $lineName ? 56 : 12; $pt = 14; $pb = 30;
    $cw = $W - $pl - $pr; $ch = $H - $pt - $pb;
    $bmax = nice_max((float)max(array_map(fn($p) => (float)$p['bar'], $points)));
    $lmax = $lineName ? nice_max((float)max(array_map(fn($p) => (float)($p['line'] ?? 0), $points))) : 1;
    $step = $cw / $n;
    $bw = max(2, min(34, $step * 0.62));
    $s = '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" preserveAspectRatio="xMidYMid meet" role="img" aria-label="' . e($barName) . ' chart">';
    for ($i = 0; $i <= 4; $i++) {
        $y = $pt + $ch - $ch * $i / 4;
        $s .= '<line class="grid" x1="' . $pl . '" x2="' . ($W - $pr) . '" y1="' . $y . '" y2="' . $y . '"/>';
        $s .= '<text class="axis" x="' . ($pl - 6) . '" y="' . ($y + 4) . '" text-anchor="end">' . e(short_num($bmax * $i / 4)) . '</text>';
        if ($lineName) $s .= '<text class="axis line-axis" x="' . ($W - $pr + 6) . '" y="' . ($y + 4) . '">' . e(short_num($lmax * $i / 4)) . '</text>';
    }
    $labelEvery = max(1, (int)ceil($n / 12));
    $path = '';
    foreach ($points as $i => $p) {
        $cx = $pl + $step * $i + $step / 2;
        $bh = $ch * (float)$p['bar'] / $bmax;
        $title = e($p['title'] ?? ($p['label'] . ': ' . $p['bar']));
        $bar = '<rect class="bar" x="' . round($cx - $bw / 2, 1) . '" y="' . round($pt + $ch - $bh, 1) . '" width="' . round($bw, 1) . '" height="' . round(max($bh, 0), 1) . '" rx="2"><title>' . $title . '</title></rect>';
        $hit = '<rect class="hit" x="' . round($cx - $step / 2, 1) . '" y="' . $pt . '" width="' . round($step, 1) . '" height="' . $ch . '"><title>' . $title . '</title></rect>';
        $s .= !empty($p['href']) ? '<a href="' . e($p['href']) . '">' . $hit . $bar . '</a>' : $hit . $bar;
        if ($i % $labelEvery === 0) $s .= '<text class="axis" x="' . round($cx, 1) . '" y="' . ($H - 10) . '" text-anchor="middle">' . e($p['label']) . '</text>';
        if ($lineName) {
            $ly = $pt + $ch - $ch * (float)($p['line'] ?? 0) / $lmax;
            $path .= ($i ? 'L' : 'M') . round($cx, 1) . ',' . round($ly, 1);
        }
    }
    if ($lineName) $s .= '<path class="line" d="' . $path . '" fill="none"/>';
    $s .= '</svg>';
    $legend = '<div class="legend"><span class="lg-bar"></span>' . e($barName) . ($lineName ? ' <span class="lg-line"></span>' . e($lineName) . ($lineCur ? ' (' . e($lineCur) . ')' : '') : '') . '</div>';
    return '<div class="chart-wrap">' . $s . $legend . '</div>';
}

function short_num(float $v): string
{
    if (abs($v) >= 1e6) return rtrim(rtrim(number_format($v / 1e6, 1), '0'), '.') . 'M';
    if (abs($v) >= 1e3) return rtrim(rtrim(number_format($v / 1e3, 1), '0'), '.') . 'k';
    return rtrim(rtrim(number_format($v, 1), '0'), '.');
}

/** Horizontal bars (funnel / breakdown). $rows: [['label','value','color'?,'href'?,'note'?]] */
function svg_hbars(array $rows, string $fmt = 'int'): string
{
    if (!$rows) return '<p class="muted">No data.</p>';
    $max = max(1, max(array_map(fn($r) => (float)$r['value'], $rows)));
    $h = '<div class="hbars">';
    foreach ($rows as $r) {
        $w = round((float)$r['value'] / $max * 100, 1);
        $val = $fmt === 'money' ? money($r['value']) : number_format((float)$r['value']);
        $style = !empty($r['color']) && preg_match('/^#[0-9a-f]{6}$/i', $r['color']) ? ' style="--hb:' . $r['color'] . '"' : '';
        $inner = '<span class="hb-label">' . e($r['label']) . '</span><span class="hb-track"><span class="hb-fill" style="width:' . $w . '%"' . '></span></span><span class="hb-val">' . e($val) . (!empty($r['note']) ? ' <small>' . e($r['note']) . '</small>' : '') . '</span>';
        $h .= !empty($r['href']) ? '<a class="hb-row"' . $style . ' href="' . e($r['href']) . '">' . $inner . '</a>' : '<div class="hb-row"' . $style . '>' . $inner . '</div>';
    }
    return $h . '</div>';
}

function sparkline(array $vals): string
{
    $n = count($vals);
    if ($n < 2) return '';
    $max = max(1, max($vals)); $W = 100; $H = 28;
    $d = '';
    foreach (array_values($vals) as $i => $v) $d .= ($i ? 'L' : 'M') . round($i * $W / ($n - 1), 1) . ',' . round($H - 2 - ($H - 4) * $v / $max, 1);
    return '<svg class="spark" viewBox="0 0 100 28" preserveAspectRatio="none"><path d="' . $d . '"/></svg>';
}
