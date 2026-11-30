<?php
require_perm('orders.export');
$dr = date_range();
$ids = array_filter(array_map('intval', (array)($_GET['ids'] ?? [])));
$f = $ids ? ['ids' => $ids, 'store' => 0] : [
    'q' => str_in('q'), 'status' => int_in('status') ?: null, 'stage' => str_in('stage'), 'ever' => str_in('ever'), 'courier' => str_in('courier'),
    'source' => str_in('source'), 'country' => str_in('country'), 'region' => str_in('region'), 'agent' => str_in('agent'), 'product' => int_in('product') ?: null,
    'payment' => str_in('payment'), 'currency' => str_in('currency'), 'cod' => str_in('cod'), 'dfield' => str_in('dfield', 'created'),
    'from' => valid_date(str_in('dfrom')) ? str_in('dfrom') : $dr['from'], 'to' => valid_date(str_in('dto')) ? str_in('dto') : $dr['to'],
    'store' => isset($_GET['fstore']) ? (int)$_GET['fstore'] : selected_store(),
];
$res = orders_search($f, 20000, 0, 'old');
$format = str_in('format', 'csv');
log_activity('orders.export', 'order', null, ['count' => count($res['rows']), 'format' => $format]);
$name = 'orders-' . ($ids ? 'selected' : $f['from'] . '_' . $f['to']);
if ($format === 'courier') send_table(export_rows_courier($res['rows']), 'courier-' . $name, 'csv');
send_table(export_rows_full($res['rows']), $name, $format === 'xlsx' ? 'xlsx' : 'csv');
