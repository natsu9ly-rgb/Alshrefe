<?php
/** تسجيل تنبيه «أخبرني عند التوفر» للمنتجات التي نفد مخزونها */
require __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);

$rl = rate_limit('stock_alert', 10, 300);
if (!$rl['allowed']) {
    json_out(['ok' => false, 'error' => 'تم تجاوز الحد المسموح مؤقتاً'], 429);
}

$body      = read_json_body();
$productId = (int)($body['product_id'] ?? 0);
$phone     = trim((string)($body['customer_phone'] ?? ''));

if ($productId <= 0) json_out(['ok' => false, 'error' => 'المنتج غير صحيح'], 422);
if (!preg_match('/^\+?[0-9\s-]{8,20}$/', $phone)) {
    json_out(['ok' => false, 'error' => 'أدخل رقم هاتف صحيح لتصلك رسالة فور توفر المنتج'], 422);
}

$catalog = products_by_id();
if (!isset($catalog[$productId])) json_out(['ok' => false, 'error' => 'المنتج غير موجود'], 404);

$alert = [
    'id'             => 'SA-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)),
    'product_id'     => $productId,
    'product_name'   => (string)$catalog[$productId]['name'],
    'customer_phone' => $phone,
    'notified'       => false,
    'date'           => date('Y-m-d H:i:s'),
];

update_json_file('stock_alerts.json', function (array &$list) use ($alert) {
    array_unshift($list, $alert);
});

json_out(['ok' => true, 'alert' => $alert]);
