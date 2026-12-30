<?php
/** تحويل محادثة من المساعد الذكي إلى موظف بشري */
require __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);

$rl = rate_limit('handoff', 8, 300);
if (!$rl['allowed']) {
    json_out(['ok' => false, 'error' => 'يرجى الانتظار قليلاً قبل إرسال طلب تحويل آخر'], 429);
}

$body = read_json_body();
$name    = trim((string)($body['customer_name'] ?? 'عميل عبر الشات'));
$phone   = trim((string)($body['customer_phone'] ?? ''));
$reason  = trim((string)($body['reason'] ?? 'طلب التحدث مع موظف مبيعات'));
$summary = trim((string)($body['summary'] ?? $reason));

if (!preg_match('/^\+?[0-9\s-]{8,20}$/', $phone)) {
    json_out(['ok' => false, 'error' => 'يرجى إدخال رقم هاتف صحيح ليتواصل معك الموظف'], 422);
}
if (u_len($name) < 2) $name = 'عميل عبر الشات';

$handoff = [
    'id'             => 'HF-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)),
    'customer_name'  => u_sub($name, 80),
    'customer_phone' => $phone,
    'reason'         => u_sub($reason !== '' ? $reason : 'طلب مساعدة من موظف', 240),
    'summary'        => u_sub($summary, 600),
    'status'         => 'open',
    'date'           => date('Y-m-d H:i:s'),
];

update_json_file('handoffs.json', function (array &$list) use ($handoff) {
    array_unshift($list, $handoff);
});

json_out(['ok' => true, 'handoff' => $handoff]);
