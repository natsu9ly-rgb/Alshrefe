<?php
/** واجهة التقارير الحية مع صلاحيات RBAC (المدير admin يرى الأرباح، الموظف staff لا يراها) */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/stats.php';
require __DIR__ . '/../includes/analytics.php';

start_secure_session();
$role = current_panel_role();
if ($role === '') json_out(['ok' => false, 'error' => 'unauthorized'], 401);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_out(['ok' => false, 'error' => 'method'], 405);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$excludeSample = !empty($_GET['exclude_sample']);
$allowedDays   = [0, 1, 7, 30];
$days          = (int)($_GET['days'] ?? 0);
if (!in_array($days, $allowedDays, true)) $days = 0;

$since = trim((string)($_GET['since'] ?? ''));
$force = !empty($_GET['full']);
$fp    = data_fingerprint($excludeSample, $days, $role);

if (!$force && $since !== '' && hash_equals($fp, $since)) {
    json_out([
        'ok'          => true,
        'changed'     => false,
        'fingerprint' => $fp,
        'server_time' => date('H:i:s'),
        'server_date' => date('Y-m-d H:i:s'),
    ]);
}

$rawStats = build_stats($excludeSample, $days);
$recs     = rule_recommendations($rawStats, $role);
$stats    = sanitize_stats_for_role($rawStats, $role);
$feed     = build_live_feed($excludeSample, 15);

$statsPublic = $stats;
unset($statsPublic['catalog']);
$statsPublic['low_stock_count']    = count($stats['low_stock']);
$statsPublic['out_of_stock_count'] = count($stats['out_of_stock']);
$statsPublic['alert_stock_count']  = count($stats['low_stock']) + count($stats['out_of_stock']);
$statsPublic['low_stock']          = array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name'], 'stock' => (int)$p['stock']], $stats['low_stock']);
$statsPublic['out_of_stock']       = array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name'], 'stock' => (int)$p['stock']], $stats['out_of_stock']);
$statsPublic['unsold']             = array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name'], 'stock' => (int)$p['stock']], $stats['unsold']);

$orders = array_reverse(load_orders());
if ($role !== 'admin') {
    $orders = array_map(function ($o) {
        unset($o['total_cost'], $o['gross_profit']);
        if (!empty($o['items'])) {
            $o['items'] = array_map(function ($it) { unset($it['cost_price']); return $it; }, $o['items']);
        }
        return $o;
    }, $orders);
}

$products    = $role === 'admin' ? load_products() : public_products();
$coupons     = load_coupons();
$reviews     = load_reviews();
$handoffs    = load_handoffs();
$stockAlerts = load_stock_alerts();

$latestOrder = $orders[0] ?? null;
$latestRev   = $reviews ? $reviews[count($reviews) - 1] : null;
$latestHf    = $handoffs[0] ?? null;

json_out([
    'ok'                => true,
    'changed'           => true,
    'role'              => $role,
    'fingerprint'       => $fp,
    'server_time'       => date('H:i:s'),
    'server_date'       => date('Y-m-d H:i:s'),
    'latest_order_id'   => $latestOrder['id'] ?? '',
    'latest_rev_id'     => $latestRev['id'] ?? '',
    'latest_handoff_id' => $latestHf['id'] ?? '',
    'stats'             => $statsPublic,
    'recommendations'   => $recs,
    'feed'              => $feed,
    'orders'            => $orders,
    'products'          => $products,
    'coupons'           => $coupons,
    'handoffs'          => $handoffs,
    'stock_alerts'      => $stockAlerts,
    'web_analytics'     => build_web_analytics($days, $excludeSample),
]);
