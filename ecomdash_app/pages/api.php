<?php
require_login();
$r = $GLOBALS['__route'];
if ($r === 'api/phone-check') {
    require_perm('orders.view');
    $d = phone_check(str_in('phone'), int_in('exclude') ?: null, int_in('country') ?: current_country_id());
    $d['orders'] = array_map(fn($o) => ['id' => (int)$o['id'], 'order_no' => $o['order_no'], 'status' => $o['status'], 'stage' => $o['stage'], 'created_at' => $o['created_at']], $d['orders']);
    json_out($d);
}
if ($r === 'api/regions') {
    if (int_in('region')) {
        json_out(['areas' => array_column(all('SELECT name FROM areas WHERE region_id = ? AND active = 1 ORDER BY sort_order, name', [int_in('region')]), 'name')]);
    }
    $c = country(int_in('country') ?: current_country_id());
    json_out(['country' => $c ? array_intersect_key($c, array_flip(['id', 'name', 'region_label', 'city_label', 'postal_enabled', 'postal_required', 'postal_label', 'phone_example', 'tax_enabled', 'tax_rate', 'tax_inclusive', 'tax_name', 'currency_code'])) : null,
        'regions' => $c ? array_map(fn($x) => ['id' => (int)$x['id'], 'name' => $x['name'], 'tax_rate' => $x['tax_rate']], regions_for((int)$c['id'])) : []]);
}
if ($r === 'api/products') {
    require_perm('products.view');
    json_out(array_map(fn($p) => ['id' => (int)$p['id'], 'sku' => $p['sku'], 'name' => $p['name'], 'price' => (float)$p['sale_price'], 'stock' => (int)$p['stock']], products_for_store(int_in('store') ?: null)));
}
json_out(['error' => 'Unknown endpoint'], 404);
