<?php
/** توليد تقرير وتوصيات تجارية بالذكاء الاصطناعي (للمدير فقط) */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/stats.php';

start_secure_session();
if (!is_super_admin()) json_out(['ok' => false, 'error' => 'التقرير المالي وتوصيات الذكاء الاصطناعي للمدير فقط'], 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);
if (!verify_csrf()) json_out(['ok' => false, 'error' => 'csrf'], 403);

$body = read_json_body();
$excludeSample = !empty($body['exclude_sample']);
$days = (int)($body['days'] ?? 0);
if (!in_array($days, [0, 1, 7, 30], true)) $days = 0;
$s = build_stats($excludeSample, $days);

$summary = [
    'عدد الطلبات النشطة'  => $s['orders'],
    'الطلبات الملغاة'     => $s['cancelled_orders'],
    'إجمالي المبيعات'     => money($s['revenue']),
    'إجمالي صافي الربح'   => money($s['profit']),
    'هامش الربح'          => $s['profit_margin_pct'] . '%',
    'إيراد الشحن'         => money($s['shipping_revenue']),
    'إجمالي الخصومات'     => money($s['discounts_total']),
    'متوسط قيمة الطلب'    => money($s['aov']),
    'القطع المباعة'       => $s['units'],
    'قيمة المخزون'        => money($s['stock_value']),
    'حد الشحن المجاني'    => money(FREE_SHIPPING_MIN),
];
$txt = "ملخص:\n";
foreach ($summary as $k => $v) $txt .= "- $k: $v\n";
$txt .= "\nالمبيعات حسب الفئة:\n";
foreach ($s['by_category'] as $k => $v) $txt .= "- $k: " . money($v) . "\n";
$txt .= "\nأعلى المنتجات (الاسم | الكمية | الإيراد | المخزون المتبقي):\n";
foreach (array_slice($s['top'], 0, 8) as $t) $txt .= "- {$t['name']} | {$t['qty']} | " . money($t['revenue']) . " | {$t['stock']}\n";
$txt .= "\nمنتجات نفد مخزونها: " . ($s['out_of_stock'] ? implode('، ', array_map(fn($p) => $p['name'], $s['out_of_stock'])) : 'لا يوجد') . "\n";
$txt .= "منتجات لم تُبع: " . implode('، ', array_map(fn($p) => $p['name'] . ' (مخزون ' . $p['stock'] . ')', $s['unsold'])) . "\n";
$txt .= "\nالمبيعات اليومية:\n";
foreach ($s['by_day'] as $d => $v) $txt .= "- $d: " . money($v) . "\n";

$system = 'أنت مستشار تجارة إلكترونية خبير في متاجر الأدوات المنزلية في السوق العربي. '
        . 'حلّل بيانات متجر "' . SITE_NAME . '" وقدّم تقريراً عربياً احترافياً بتنسيق Markdown يتضمن: '
        . '1) ملخص تنفيذي في 3 أسطر، 2) أهم 3 ملاحظات من البيانات بالأرقام، '
        . '3) خمس توصيات عملية مرتبة حسب الأولوية مع الأثر المتوقع لكل منها، 4) مؤشر واحد يجب متابعته الأسبوع القادم. '
        . 'كن محدداً واستخدم أسماء المنتجات والأرقام الفعلية ولا تخترع بيانات.';

$r = gemini_generate($system, [['role' => 'user', 'parts' => [['text' => $txt]]]], 0.4);
if (!$r['ok']) json_out(['ok' => false, 'error' => $r['detail'] ?? $r['error']]);

json_out(['ok' => true, 'report' => $r['text'], 'model' => $r['model'] ?? gemini_model()]);
