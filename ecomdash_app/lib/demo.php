<?php
declare(strict_types=1);

function demo_loaded(): bool { return (int)val('SELECT COUNT(*) FROM orders WHERE is_demo = 1') > 0 || setting('demo_loaded') === '1'; }

/** Demo configuration for the two seeded country workspaces. */
function demo_countries(): array
{
    return [
        'AE' => [
            'orders' => 150, 'currency' => 'AED',
            'stores' => [['GadgetHub UAE (demo)', 'Shopify', 'https://gadgethub.example']], 'main_share' => 70,
            'couriers' => [['TFM Express', 15, 10], ['C3 Express', 14, 10], ['Pack&Track', 16, 12]],
            'products' => [['DM-SMW-01', 'Smart Watch Ultra 9', 48, 149], ['DM-EBD-02', 'Wireless Earbuds Pro', 22, 89], ['DM-MSG-03', 'Neck & Shoulder Massager', 55, 179],
                ['DM-HDR-04', 'Hair Dryer Brush 3-in-1', 38, 129], ['DM-PRJ-05', 'Mini Projector HD', 120, 299], ['DM-CAR-06', 'Car Vacuum Cleaner', 30, 99],
                ['DM-LMP-07', 'Sunset Projection Lamp', 12, 59], ['DM-KNF-08', 'Kitchen Knife Set 6pc', 26, 119]],
            'regions' => ['Dubai' => 38, 'Sharjah' => 22, 'Abu Dhabi' => 18, 'Ajman' => 10, 'Ras Al Khaimah' => 5, 'Fujairah' => 4, 'Umm Al Quwain' => 3],
            'phone' => fn() => '05' . [0, 2, 4, 5, 6, 8][mt_rand(0, 5)] . ' ' . mt_rand(100, 999) . ' ' . mt_rand(1000, 9999),
            'ads' => ['Facebook' => [15, 45], 'TikTok' => [10, 30], 'Snapchat' => [0, 15]], 'salaries' => 900, 'rent' => 450, 'rent_note' => 'Sharjah warehouse rent',
            'capital' => 25000, 'cash' => 2000, 'delivery_charge' => 10, 'discount' => 10,
            'names' => [['Ahmed', 'Mohammed', 'Fatima', 'Aisha', 'Ali', 'Omar', 'Sara', 'Rahul', 'Priya', 'John', 'Maria', 'Hassan', 'Noor', 'Khalid', 'Mariam', 'Arjun', 'Ravi', 'Zainab', 'Yousef', 'Layla'],
                ['Khan', 'Al Mansoori', 'Sharma', 'Hussain', 'Nair', 'Al Hashimi', 'Fernandes', 'Ahmed', 'Siddiqui', 'Das', 'Rahman', 'Al Suwaidi', 'Pillai', 'Qureshi', 'Mathew']],
            'landmarks' => ['Near Carrefour', 'Opp. Masjid', 'Behind Lulu', 'Near Metro station', 'Next to ADNOC'],
            'receivable' => ['Refund from supplier (damaged lamps)', 'Yiwu Trading LLC', 640],
        ],
        'SA' => [
            'orders' => 80, 'currency' => 'SAR',
            'stores' => [['KSA Store (demo)', 'Shopify', 'https://ksa-store.example'], ['Riyadh Deals (demo)', 'Salla', 'https://riyadhdeals.example']], 'main_share' => 75,
            'couriers' => [['SMSA Express', 18, 12], ['Aramex', 20, 15], ['J&T Express', 15, 10]],
            'products' => [['KS-SMW-01', 'Smart Watch Ultra 9', 50, 159], ['KS-EBD-02', 'Wireless Earbuds Pro', 24, 95], ['KS-OUD-03', 'Electric Bakhoor Burner', 35, 129],
                ['KS-MSG-04', 'Neck & Shoulder Massager', 58, 189], ['KS-ABY-05', 'Abaya Steamer Iron', 40, 139], ['KS-LMP-06', 'Sunset Projection Lamp', 13, 65]],
            'regions' => ['Riyadh' => 40, 'Makkah' => 28, 'Eastern Province' => 18, 'Madinah' => 6, 'Qassim' => 4, 'Asir' => 4],
            'phone' => fn() => '05' . [0, 3, 4, 5, 6, 9][mt_rand(0, 5)] . ' ' . mt_rand(100, 999) . ' ' . mt_rand(1000, 9999),
            'ads' => ['Snapchat' => [8, 22], 'TikTok' => [5, 16], 'Facebook' => [0, 10]], 'salaries' => 500, 'rent' => 250, 'rent_note' => 'Riyadh warehouse rent',
            'capital' => 15000, 'cash' => 1500, 'delivery_charge' => 15, 'discount' => 10,
            'names' => [['Abdullah', 'Faisal', 'Nora', 'Reem', 'Saud', 'Turki', 'Hessa', 'Majed', 'Lama', 'Nasser', 'Sultan', 'Dana', 'Fahad', 'Maha', 'Bandar'],
                ['Al Qahtani', 'Al Otaibi', 'Al Harbi', 'Al Ghamdi', 'Al Zahrani', 'Al Shehri', 'Al Dosari', 'Al Mutairi', 'Al Anazi', 'Al Shammari']],
            'landmarks' => ['Near Panda', 'Opp. Masjid', 'Behind Othaim Mall', 'Near Tamimi Markets', 'Next to Aldrees station'],
            'receivable' => ['Aramex claim – lost parcel', 'Aramex KSA', 159],
        ],
    ];
}

/** Seed realistic demo data for two country workspaces (UAE + Saudi Arabia). All rows flagged is_demo = 1. */
function demo_seed(?int $orderCount = null, int $days = 60): array
{
    if (demo_loaded()) throw new RuntimeException('Demo data is already loaded. Remove it first.');
    mt_srand(20260930);
    $admin = one("SELECT * FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1");
    $prevUser = current_user();
    $prevWs = $_SESSION['ws'] ?? null;
    if ($admin) current_user($admin);
    $GLOBALS['__demo_mode'] = true;
    $start = strtotime(date('Y-m-d 09:00:00', strtotime('-' . ($days - 1) . ' days')));
    $at = fn(int $ts) => date('Y-m-d H:i:s', min($ts, time() - 60));
    $GLOBALS['__now_override'] = $at($start - 86400 * 3);
    $stats = ['orders' => 0, 'products' => 0, 'expenses' => 0, 'settlements' => 0, 'countries' => []];
    db()->beginTransaction();
    try {
        // demo users (login disabled; for assignment only)
        $agents = [];
        foreach ([['Sana (demo)', 'agent'], ['Imran (demo)', 'agent'], ['Joy (demo)', 'agent'], ['Omar (demo manager)', 'manager']] as $i => $u) {
            $agents[] = insert('users', ['name' => $u[0], 'email' => 'demo' . ($i + 1) . '@demo.invalid', 'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                'role' => $u[1], 'can_add_expenses' => 0, 'active' => 0, 'session_version' => 1, 'created_at' => now()]);
        }
        $agentRows = array_map(fn($id) => one('SELECT * FROM users WHERE id = ?', [$id]), array_slice($agents, 0, 3));
        foreach ($agentRows as &$ar) $ar['active'] = 1;
        unset($ar);
        foreach (demo_countries() as $iso => $cfg) {
            if ($orderCount !== null) $cfg['orders'] = $iso === 'AE' ? $orderCount : (int)max(1, round($orderCount * 0.55));
            $GLOBALS['__now_override'] = $at($start - 86400 * 3);
            $cid = $iso === 'AE' ? add_uae_preset() : (int)(val("SELECT id FROM countries WHERE iso2 = 'SA'") ?: add_ksa_preset());
            current_country_id($cid);
            $s = demo_seed_country($cid, $cfg, $start, $days, $agentRows, $admin, $at);
            foreach (['orders', 'products'] as $k) $stats[$k] += $s[$k];
            $stats['countries'][$iso] = $s['orders'];
            current_user($admin);
        }
        insert('blacklist', ['phone' => '+971500000001', 'reason' => 'Refused 3 deliveries (demo)', 'user_id' => $admin['id'] ?? null, 'created_at' => now()]);
        set_setting('demo_loaded', '1');
        $stats['expenses'] = (int)val('SELECT COUNT(*) FROM expenses WHERE is_demo = 1');
        $stats['settlements'] = (int)val('SELECT COUNT(*) FROM settlement_batches WHERE is_demo = 1');
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    } finally {
        unset($GLOBALS['__now_override'], $GLOBALS['__demo_mode']);
        current_user(null, true);
        if ($prevUser) current_user($prevUser);
        lookup('__reset'); country(-1); current_country_id(-1);
        if (session_status() === PHP_SESSION_ACTIVE) { if ($prevWs) $_SESSION['ws'] = $prevWs; else unset($_SESSION['ws']); }
    }
    log_activity('demo.seed', 'system', null, $stats);
    return $stats;
}

function demo_seed_country(int $cid, array $cfg, int $start, int $days, array $agentRows, ?array $admin, callable $at): array
{
    $cur = $cfg['currency'];
    $country = country($cid);
    // stores: keep an existing real store as "main", add the demo stores
    $stores = array_column(all('SELECT id FROM stores WHERE country_id = ? AND is_demo = 0 AND active = 1 ORDER BY sort_order, id', [$cid]), 'id');
    foreach ($cfg['stores'] as $i => $st) {
        $stores[] = insert('stores', ['name' => $st[0], 'platform' => $st[1], 'url' => $st[2], 'country_id' => $cid, 'currency_code' => $cur,
            'timezone' => $country['timezone'], 'sort_order' => 20 + $i * 10, 'active' => 1, 'created_at' => now()]);
    }
    $main = $stores[0];
    $others = array_slice($stores, 1) ?: [$main];
    // couriers: reuse existing ones with the same name, otherwise create demo couriers
    $couriers = [];
    foreach ($cfg['couriers'] as [$name, $fee, $ret]) {
        $id = (int)val('SELECT id FROM couriers WHERE country_id = ? AND name = ?', [$cid, $name]);
        $couriers[] = $id ?: create_courier($name, $fee, 0, ['return_fee' => $ret, 'country_id' => $cid]);
    }
    lookup('__reset');
    // products
    $pids = [];
    foreach ($cfg['products'] as $i => $p) {
        $id = product_save(['sku' => $p[0], 'name' => $p[1], 'cost_price' => $p[2], 'sale_price' => $p[3], 'low_stock_at' => 10, 'opening_stock' => mt_rand(80, 160),
            'country_id' => $cid, 'store_ids' => $i === count($cfg['products']) - 1 && count($stores) > 1 ? [$others[0]] : []]);
        $pids[] = ['id' => $id, 'cost' => $p[2], 'price' => $p[3], 'sku' => $p[0], 'only_other' => $i === count($cfg['products']) - 1 && count($stores) > 1];
    }
    q('UPDATE products SET is_demo = 1 WHERE id IN (' . implode(',', array_column($pids, 'id')) . ')');
    $sources = array_column(all('SELECT id, name FROM sources WHERE active = 1'), 'id', 'name');
    $regions = array_column(regions_for($cid), 'id', 'name');
    $regW = array_filter($cfg['regions'], fn($k) => isset($regions[$k]), ARRAY_FILTER_USE_KEY);
    $areas = [];
    foreach (all('SELECT a.name, r.name AS rname FROM areas a JOIN regions r ON r.id = a.region_id WHERE r.country_id = ?', [$cid]) as $a) $areas[$a['rname']][] = $a['name'];
    [$first, $last] = $cfg['names'];
    $srcW = ['Facebook' => 30, 'TikTok' => 26, 'Instagram' => 12, 'Snapchat' => 12, 'WhatsApp' => 8, 'Website/Store' => 7, 'Google' => 4, 'Other' => 1];
    $campaigns = ['Facebook' => ['FB – Watch UGC v2', 'FB – Massager Reels'], 'TikTok' => ['TT – Spark Ads Lamp', 'TT – Earbuds unboxing'], 'Snapchat' => ['SC – Story Ads'], 'Instagram' => ['IG – Reels promo'], 'Google' => ['Google PMax']];
    $pick = function (array $w) { $t = array_sum($w); $r = mt_rand(1, $t); foreach ($w as $k => $v) { $r -= $v; if ($r <= 0) return $k; } return array_key_first($w); };
    $st = fn($stage) => status_id_for_stage($stage, $cid);
    $phones = [];
    $orderIds = [];
    for ($i = 0; $i < $cfg['orders']; $i++) {
        $dayOff = (int)floor(pow(mt_rand(0, 1000) / 1000, 0.85) * ($days - 1));
        $ts = $start + ($days - 1 - $dayOff) * 86400 + mt_rand(0, 12 * 3600);
        if ($ts > time() - 1800) $ts = time() - mt_rand(1800, 7200);
        $GLOBALS['__now_override'] = $at($ts);
        $agent = $agentRows[mt_rand(0, 2)];
        current_user($agent);
        if ($phones && mt_rand(1, 100) <= 8) $phone = $phones[array_rand($phones)];
        else { $phone = ($cfg['phone'])(); $phones[] = $phone; }
        $src = $pick($srcW);
        $store = mt_rand(1, 100) <= $cfg['main_share'] ? $main : $others[array_rand($others)];
        $lines = [];
        $n = mt_rand(1, 100) <= 80 ? 1 : 2;
        for ($k = 0; $k < $n; $k++) {
            $p = $pids[array_rand($pids)];
            if ($p['only_other'] && $store === $main) $p = $pids[0];
            $qty = mt_rand(1, 100) <= 85 ? 1 : 2;
            $lines[] = ['product_id' => $p['id'], 'qty' => $qty, 'unit_price' => $qty > 1 ? $p['price'] - 20 : $p['price']];
        }
        $reg = $pick($regW);
        $in = [
            'store_id' => $store,
            'customer_name' => $first[array_rand($first)] . ' ' . $last[array_rand($last)],
            'phone' => $phone, 'alt_phone' => '',
            'region_id' => $regions[$reg], 'area' => isset($areas[$reg]) ? $areas[$reg][array_rand($areas[$reg])] : '',
            'postal_code' => $country['postal_enabled'] && mt_rand(1, 100) <= 50 ? (string)mt_rand(11000, 34999) : '',
            'address' => ['Villa ', 'Flat ', 'Apt '][mt_rand(0, 2)] . mt_rand(1, 999) . ', ' . ['Building ', 'Tower ', 'Street '][mt_rand(0, 2)] . mt_rand(1, 40),
            'landmark' => mt_rand(1, 100) <= 40 ? $cfg['landmarks'][array_rand($cfg['landmarks'])] : '',
            'items' => $lines, 'discount' => mt_rand(1, 100) <= 15 ? $cfg['discount'] : 0, 'delivery_charge' => mt_rand(1, 100) <= 30 ? $cfg['delivery_charge'] : 0,
            'payment_type' => mt_rand(1, 100) <= 88 ? 'cod' : (mt_rand(0, 1) ? 'online' : 'bank'),
            'source_id' => $sources[$src] ?? null, 'campaign' => isset($campaigns[$src]) ? $campaigns[$src][array_rand($campaigns[$src])] : '',
            'agent_id' => $agent['id'], 'created_at' => $at($ts), 'notes' => mt_rand(1, 100) <= 10 ? 'Customer asked for evening delivery' : '',
        ];
        $oid = order_create($in);
        $orderIds[] = $oid;
        $ageDays = (time() - $ts) / 86400;
        $t = $ts + mt_rand(600, 5 * 3600);
        $calls = mt_rand(1, 3);
        $roll = mt_rand(1, 100);
        $fate = $roll <= 9 ? 'discarded' : ($roll <= 18 ? 'cancelled' : 'confirmed');
        if ($ageDays < 1.2 && mt_rand(1, 100) <= 60) $fate = 'lead';
        for ($c = 1; $c <= $calls; $c++) {
            if ($t > time()) break;
            $GLOBALS['__now_override'] = $at($t);
            $isLast = $c === $calls;
            $outcome = !$isLast ? ['no_answer', 'busy', 'switched_off', 'call_back'][mt_rand(0, 3)]
                : ($fate === 'confirmed' ? 'confirmed' : ($fate === 'cancelled' ? 'refused' : ($fate === 'discarded' ? 'wrong_number' : 'no_answer')));
            order_add_call($oid, $outcome, $outcome === 'confirmed' ? 'Confirmed address & time' : '');
            $t += mt_rand(1800, 6 * 3600);
        }
        if ($fate === 'lead') continue;
        $GLOBALS['__now_override'] = $at(min($t, time() - 120));
        if ($fate !== 'confirmed') { order_change_status($oid, $st($fate), $fate === 'cancelled' ? 'Customer cancelled on call' : 'Fake / wrong number'); continue; }
        order_change_status($oid, $st('confirmed'));
        if ($ageDays < 1) continue;
        $t += mt_rand(4, 20) * 3600;
        if ($t > time()) continue;
        $GLOBALS['__now_override'] = $at($t);
        update('orders', ['courier_id' => $couriers[array_rand($couriers)], 'tracking_no' => strtoupper(substr(md5((string)$oid), 0, 3)) . mt_rand(1000000, 9999999)], 'id = ?', [$oid]);
        order_change_status($oid, $st('shipped'));
        $t += mt_rand(20, 72) * 3600;
        if ($t > time() - 3600) continue;
        $GLOBALS['__now_override'] = $at($t);
        $r2 = mt_rand(1, 100);
        if ($r2 <= 80) order_change_status($oid, $st('delivered'), 'Delivered by courier');
        elseif ($r2 <= 93) {
            $note = ['Customer refused', 'Not reachable', 'Wrong address'][mt_rand(0, 2)];
            order_change_status($oid, $st('rto'), $note);
            if (mt_rand(1, 100) <= 70 && ($t + 24 * 3600) < time()) {
                $GLOBALS['__now_override'] = $at($t + mt_rand(12, 48) * 3600);
                order_change_status($oid, $st('returned'), 'Received at warehouse');
            }
        }
    }
    current_user($admin);
    // expenses, ledger, settlements
    $cats = array_column(expense_categories(false, $cid), 'id', 'code');
    $acc = fn($type) => (int)val('SELECT id FROM accounts WHERE country_id = ? AND type = ? ORDER BY is_demo, id LIMIT 1', [$cid, $type]);
    [$bank, $card, $cash] = [$acc('bank'), $acc('card'), $acc('cash')];
    $GLOBALS['__now_override'] = $at($start - 86400);
    ledger_add($bank, $cfg['capital'], 'manual', 'Demo opening capital', 'demo', null, date('Y-m-d', $start - 86400));
    ledger_add($cash, $cfg['cash'], 'manual', 'Demo opening cash', 'demo', null, date('Y-m-d', $start - 86400));
    $scale = $cfg['orders'] / 150;
    for ($d = 0; $d < $days; $d++) {
        $day = date('Y-m-d', $start + $d * 86400);
        $GLOBALS['__now_override'] = $day . ' 20:00:00';
        foreach ($cfg['ads'] as $plat => [$lo, $hi]) {
            $amt = mt_rand($lo, $hi);
            if ($amt < 12) continue;
            $p = $pids[mt_rand(0, count($pids) - 2)];
            expense_save(['category_id' => $cats['ads'], 'amount' => $amt, 'expense_date' => $day, 'account_id' => $card, 'currency' => $cur, 'country_id' => $cid,
                'source_id' => $sources[$plat] ?? null, 'product_id' => $p['id'], 'store_id' => mt_rand(1, 100) <= $cfg['main_share'] ? $main : $others[0],
                'campaign' => $campaigns[$plat][0] ?? '', 'note' => "$plat daily spend"]);
        }
        $base = ['currency' => $cur, 'country_id' => $cid, 'expense_date' => $day];
        if ($d % 10 === 2) expense_save($base + ['category_id' => $cats['packaging'], 'amount' => (int)round(mt_rand(60, 160) * max(.5, $scale)), 'account_id' => $cash, 'note' => 'Boxes, bubble wrap, tape']);
        if ($d % 14 === 5) expense_save($base + ['category_id' => $cats['delivery'], 'amount' => mt_rand(60, 180), 'account_id' => $cash, 'note' => 'Warehouse pickup / fuel']);
        if (date('d', strtotime($day)) === '01' || $d === 1) {
            expense_save($base + ['category_id' => $cats['salaries'], 'amount' => $cfg['salaries'], 'account_id' => $bank, 'note' => 'Monthly salaries (part-time agents)']);
            expense_save($base + ['category_id' => $cats['rent'], 'amount' => $cfg['rent'], 'account_id' => $bank, 'note' => $cfg['rent_note']]);
        }
        if ($d % 9 === 4) expense_save($base + ['category_id' => $cats['misc'], 'amount' => mt_rand(30, 250), 'account_id' => $cash, 'note' => ['SIM recharge', 'Printer ink', 'Tea & water', 'Software subscription'][mt_rand(0, 3)]]);
        if (date('N', strtotime($day)) === '1') {
            foreach ($couriers as $cr) {
                $pending = all("SELECT cc.id FROM cod_collections cc WHERE cc.courier_id = ? AND cc.status = 'pending' AND cc.delivered_date <= ?", [$cr, date('Y-m-d', strtotime($day . ' -4 days'))]);
                if (count($pending) >= 2) settlement_create($cr, array_column($pending, 'id'), $day, 'STL-' . date('ymd', strtotime($day)) . '-' . $cr, $bank, 'Weekly COD remittance');
            }
        }
    }
    $GLOBALS['__now_override'] = $at(time() - 86400 * 5);
    transfer_create($bank, $cash, round($cfg['cash'] * .75), date('Y-m-d', time() - 86400 * 5), 'Petty cash top-up');
    [$rt, $rc, $ra] = $cfg['receivable'];
    receivable_save(['title' => $rt, 'counterparty' => $rc, 'amount' => $ra, 'currency' => $cur, 'due_date' => date('Y-m-d', time() + 86400 * 6)]);
    return ['orders' => count($orderIds), 'products' => count($pids)];
}

/** Demo vs real row counts per table (read-only; shown before removal). */
function demo_counts(): array
{
    $out = [];
    foreach (demo_tables() as $t) {
        try { $out[$t] = ['demo' => (int)val("SELECT COUNT(*) FROM $t WHERE is_demo = 1"), 'real' => (int)val("SELECT COUNT(*) FROM $t WHERE is_demo = 0")]; } catch (Throwable $e) { }
    }
    // rows created for demo orders after the seed (e.g. by the v1.1 receivable backfill) are not flagged but are demo too
    try { $out['cod_collections']['of_demo_orders'] = (int)val('SELECT COUNT(*) FROM cod_collections WHERE is_demo = 0 AND order_id IN (SELECT id FROM orders WHERE is_demo = 1)'); } catch (Throwable $e) { }
    try { $out['settlement_batches']['real_with_demo_orders'] = (int)val('SELECT COUNT(DISTINCT b.id) FROM settlement_batches b JOIN cod_collections cc ON cc.batch_id = b.id JOIN orders o ON o.id = cc.order_id WHERE b.is_demo = 0 AND o.is_demo = 1'); } catch (Throwable $e) { }
    return $out;
}

/** Demo rows that real data depends on – these are kept (un-flagged) instead of deleted. Couriers, countries and the
 *  couriers' balance accounts are always kept (they are configuration the user works with). */
function demo_keep_plan(): array
{
    $ids = fn(string $sql) => array_map('intval', array_column(all($sql), 'id'));
    return [
        'couriers' => $ids('SELECT id FROM couriers WHERE is_demo = 1'),
        'countries' => $ids('SELECT id FROM countries WHERE is_demo = 1'),
        'accounts' => $ids("SELECT id FROM accounts WHERE is_demo = 1 AND (type = 'courier'
            OR id IN (SELECT account_id FROM ledger_entries WHERE is_demo = 0 AND account_id IS NOT NULL) OR id IN (SELECT account_id FROM expenses WHERE is_demo = 0 AND account_id IS NOT NULL)
            OR id IN (SELECT from_account_id FROM transfers WHERE is_demo = 0) OR id IN (SELECT to_account_id FROM transfers WHERE is_demo = 0)
            OR id IN (SELECT account_id FROM settlement_batches WHERE is_demo = 0 AND account_id IS NOT NULL))"),
        'stores' => $ids('SELECT id FROM stores WHERE is_demo = 1 AND (id IN (SELECT store_id FROM orders WHERE is_demo = 0 AND store_id IS NOT NULL)
            OR id IN (SELECT store_id FROM expenses WHERE is_demo = 0 AND store_id IS NOT NULL)
            OR id IN (SELECT ps.store_id FROM product_stores ps JOIN products p ON p.id = ps.product_id WHERE p.is_demo = 0))'),
        'products' => $ids('SELECT id FROM products WHERE is_demo = 1 AND (id IN (SELECT oi.product_id FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.is_demo = 0)
            OR id IN (SELECT product_id FROM stock_movements WHERE is_demo = 0) OR id IN (SELECT product_id FROM expenses WHERE is_demo = 0 AND product_id IS NOT NULL))'),
        'users' => $ids('SELECT id FROM users WHERE is_demo = 1 AND (id IN (SELECT agent_id FROM orders WHERE is_demo = 0 AND agent_id IS NOT NULL)
            OR id IN (SELECT created_by FROM orders WHERE is_demo = 0 AND created_by IS NOT NULL))'),
    ];
}

function demo_remove(): array
{
    $counts = []; $kept = [];
    tx(function () use (&$counts, &$kept) {
        $kept = demo_keep_plan();
        foreach ($kept as $t => $list) if ($list) q("UPDATE $t SET is_demo = 0 WHERE id IN (" . implode(',', $list) . ')');
        $ids = fn($t) => array_map('intval', array_column(all("SELECT id FROM $t WHERE is_demo = 1"), 'id'));
        $demoProducts = $ids('products'); $demoUsers = $ids('users'); $demoStores = $ids('stores');
        if ($demoProducts) q('DELETE FROM product_stores WHERE product_id IN (' . implode(',', $demoProducts) . ')');
        if ($demoUsers) { q('DELETE FROM user_stores WHERE user_id IN (' . implode(',', $demoUsers) . ')'); q('DELETE FROM user_countries WHERE user_id IN (' . implode(',', $demoUsers) . ')'); }
        if ($demoStores) q('DELETE FROM user_stores WHERE store_id IN (' . implode(',', $demoStores) . ')');
        // stock movements of demo orders on real products: restore stock
        foreach (all('SELECT product_id, SUM(qty) AS q FROM stock_movements WHERE is_demo = 1 GROUP BY product_id') as $m) {
            if (!in_array((int)$m['product_id'], $demoProducts, true)) q('UPDATE products SET stock = stock - ? WHERE id = ?', [(int)$m['q'], $m['product_id']]);
        }
        // children of demo orders that were created later without the flag (receivable backfill, edits): remove with their order
        $counts['cod ledger of demo orders'] = q("DELETE FROM ledger_entries WHERE ref_type = 'cod' AND is_demo = 0 AND ref_id IN (SELECT id FROM cod_collections WHERE order_id IN (SELECT id FROM orders WHERE is_demo = 1))")->rowCount();
        foreach (['cod_collections', 'order_items', 'order_status_history', 'call_attempts'] as $t)
            $counts["$t of demo orders"] = q("DELETE FROM $t WHERE is_demo = 0 AND order_id IN (SELECT id FROM orders WHERE is_demo = 1)")->rowCount();
        foreach (array_reverse(demo_tables()) as $t) {
            if ($t === 'activity_log' || $t === 'countries') continue;
            $counts[$t] = q("DELETE FROM $t WHERE is_demo = 1")->rowCount();
        }
        set_setting('demo_loaded', '0');
    });
    lookup('__reset');
    country(-1);
    current_country_id(-1);
    // keep receivables consistent for whatever real orders remain
    try { cod_backfill(); } catch (Throwable $e) { error_log('[ecomdash] backfill after demo removal: ' . $e->getMessage()); }
    $summary = array_filter($counts) + ['kept' => array_map('count', array_filter($kept))];
    log_activity('demo.remove', 'system', null, $summary);
    set_setting('demo_remove_last', json_encode($summary + ['at' => now()]));
    return array_filter($counts);
}
