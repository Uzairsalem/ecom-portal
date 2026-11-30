<?php
/** Render one KPI tile. $k: label, value(formatted), raw, prev(raw|null), href, sub, invert(bool), spark(array) */
function kpi_tile(string $label, string $value, $raw = null, $prev = null, ?string $href = null, string $sub = '', bool $invert = false, array $spark = []): string
{
    $d = '';
    if ($prev !== null && $raw !== null) {
        $ch = delta($raw, $prev);
        if ($ch === null) $d = '<span class="delta flat">new</span>';
        else {
            $cls = $ch > 0.05 ? 'up' : ($ch < -0.05 ? 'down' : 'flat');
            $d = '<span class="delta ' . $cls . ($invert ? ' inv' : '') . '" title="Previous: ' . e(is_float($prev) ? number_format($prev, 2) : (string)$prev) . '">' . ($ch > 0 ? '▲' : ($ch < 0 ? '▼' : '•')) . ' ' . e(number_format(abs($ch), 1)) . '%</span>';
        }
    }
    $tag = $href ? 'a' : 'div';
    return '<' . $tag . ' class="kpi"' . ($href ? ' href="' . e($href) . '"' : '') . '><div class="k-label">' . e($label) . '</div><div class="k-val">' . $value . $d . '</div>'
        . ($sub !== '' ? '<div class="k-sub">' . $sub . '</div>' : '') . ($spark ? sparkline($spark) : '') . '</' . $tag . '>';
}
