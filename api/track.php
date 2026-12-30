<?php
/** تتبع حالة الطلب للعميل باستخدام رقم الطلب + رقم الهاتف (أو آخر 4 أرقام منه) */
require __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);

$rl = rate_limit('track', 20, 300);
if (!$rl['allowed']) {
    json_out(['ok' => false, 'error' => 'محاولات كثيرة، يرجى الانتظار ' . $rl['retry_after'] . ' ثانية'], 429);
}

$body = read_json_body();
$orderId = strtoupper(trim((string)($body['order_id'] ?? '')));
$phoneIn = normalize_phone((string)($body['phone'] ?? ''));

if (!preg_match('/^SH-\d{6}-[A-Z0-9]{4,8}$/', $orderId)) {
    json_out(['ok' => false, 'error' => 'صيغة رقم الطلب غير صحيحة (مثال: SH-261224-Z7A8B)'], 422);
}
if (strlen($phoneIn) < 4) {
    json_out(['ok' => false, 'error' => 'أدخل رقم الهاتف أو آخر 4 أرقام منه للتحقق'], 422);
}

$found = null;
foreach (load_orders() as $o) {
    if (strtoupper((string)($o['id'] ?? '')) !== $orderId) continue;
    $savedPhone = normalize_phone((string)($o['customer']['phone'] ?? ''));
    $matches = ($savedPhone === $phoneIn)
        || (strlen($phoneIn) >= 4 && substr($savedPhone, -strlen($phoneIn)) === $phoneIn);
    if ($matches) {
        $found = $o;
    }
    break;
}

if (!$found) {
    json_out(['ok' => false, 'error' => 'لم نجد طلباً مطابقاً لرقم الطلب ورقم الهاتف المدخلين'], 404);
}

$statuses = order_statuses();
$st = (string)($found['status'] ?? 'new');
$customerName = (string)($found['customer']['name'] ?? '');
$nameParts = preg_split('/\s+/u', trim($customerName)) ?: [''];
$maskedName = $nameParts[0] . (count($nameParts) > 1 ? ' ***' : '');

json_out([
    'ok'    => true,
    'order' => [
        'id'           => $found['id'],
        'date'         => $found['date'],
        'status'       => $st,
        'status_label' => $statuses[$st] ?? $st,
        'customer'     => $maskedName,
        'city'         => (string)($found['customer']['city'] ?? ''),
        'items'        => array_map(fn($it) => [
            'id'    => (int)$it['id'],
            'name'  => (string)$it['name'],
            'qty'   => (int)$it['qty'],
            'price' => (float)$it['price'],
            'total' => (float)$it['total'],
        ], (array)($found['items'] ?? [])),
        'subtotal'     => (float)($found['subtotal'] ?? 0),
        'discount'     => (float)($found['discount'] ?? 0),
        'coupon'       => $found['coupon'] ?? null,
        'shipping'     => (float)($found['shipping'] ?? 0),
        'total'        => (float)($found['total'] ?? 0),
    ],
]);
