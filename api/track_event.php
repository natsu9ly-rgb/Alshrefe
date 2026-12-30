<?php
/** نقطة استقبال أحداث تحليلات الويب وسلوك المستخدمين (First-Party) */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/analytics.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);
rate_limit('analytics', 180, 60);

$body = read_json_body();
if (!$body) json_out(['ok' => false, 'error' => 'empty'], 400);

try {
    $ev = record_analytics_event($body);
    json_out(['ok' => true, 'id' => $ev['id']]);
} catch (InvalidArgumentException $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    json_out(['ok' => false, 'error' => 'server_error'], 500);
}
