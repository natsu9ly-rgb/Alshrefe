<?php
/** مساعد الشريف الذكي - يستخدم Google Gemini مع معرفة كاملة بالكتالوج والعروض */
require __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);

$rl = rate_limit('chat', 25, 300);
if (!$rl['allowed']) {
    json_out(['ok' => false, 'error' => 'rate_limit', 'retry_after' => $rl['retry_after']], 429);
}

$body = read_json_body();
$msg  = trim((string)($body['message'] ?? ''));
if ($msg === '' || u_len($msg) > 1000) json_out(['ok' => false, 'error' => 'invalid'], 422);

if (gemini_key() === '') json_out(['ok' => false, 'error' => 'no_key']); // الواجهة تتحول للمساعد المحلي

$lines = [];
foreach (load_products() as $p) {
    $lines[] = sprintf('#%d | %s | %s | %s %s%s | تقييم %.1f | المخزون %d | %s',
        $p['id'], $p['name'], $p['category'], $p['price'], CURRENCY,
        !empty($p['old_price']) ? ' (بدلاً من ' . $p['old_price'] . ')' : '',
        (float)$p['rating'], (int)$p['stock'], implode('، ', (array)($p['tags'] ?? [])));
}

$cart = [];
if (!empty($body['cart']) && is_array($body['cart'])) {
    $all = products_by_id();
    foreach ($body['cart'] as $id => $qty) {
        if (isset($all[(int)$id])) $cart[] = $all[(int)$id]['name'] . ' × ' . (int)$qty;
    }
}

$couponLines = [];
foreach (active_coupons() as $cp) {
    $couponLines[] = $cp['code'] . ': ' . ($cp['label'] ?? '');
}

$system = "أنت \"مساعد الشريف\"، مساعد تسوق ذكي ثنائي اللغة (العربية والإنجليزية) لمتجر \"" . SITE_NAME . ' ' . SITE_TAGLINE . "\".\n"
  . "قواعد:\n"
  . "- أجب بنفس لغة العميل (العربية أو الإنجليزية) بأسلوب ودود ومختصر (3-6 أسطر غالباً).\n"
  . "- رشّح فقط منتجات من الكتالوج التالي، ولا تخترع منتجات أو أسعاراً.\n"
  . "- عند ذكر منتج اكتب رقمه بالصيغة [[رقم]] مثل [[5]] ليظهر للعميل ككارت قابل للشراء.\n"
  . "- راعِ ميزانية العميل والمخزون (لا ترشح منتجاً مخزونه 0).\n"
  . "- إذا طلب العميل تجهيز غرفة أو مطبخ بميزانية محددة، اقترح مجموعة منتجات متكاملة يكون مجموعها ضمن الميزانية واذكر المجموع.\n"
  . "- معلومات المتجر: الدفع عند الاستلام أو دفع إلكتروني مشفّر أو تقسيط، الشحن " . SHIPPING_FEE . ' ' . CURRENCY . " ومجاني للطلبات فوق " . FREE_SHIPPING_MIN . ' ' . CURRENCY
  . "، التوصيل خلال 2-5 أيام عمل، الاستبدال والاسترجاع خلال 14 يوماً، هاتف خدمة العملاء " . SITE_PHONE . ".\n"
  . ($couponLines ? "- أكواد الخصم الفعّالة حالياً: " . implode(' | ', $couponLines) . ".\n" : '')
  . "- إذا طلب العميل التحدث مع موظف بشري أو لديه شكوى، وجّهه لاستخدام زر «🎧 موظف» في أعلى نافذة المحادثة.\n"
  . "- يمكن للعميل تتبع طلبه من زر «تتبع طلبي» برقم الطلب وآخر 4 أرقام من هاتفه.\n"
  . "- إذا كان السؤال خارج نطاق المتجر والمنزل فاعتذر بلطف ووجّه العميل للتسوق.\n\n"
  . "الكتالوج (رقم | الاسم | الفئة | السعر | التقييم | المخزون | وسوم):\n" . implode("\n", $lines)
  . ($cart ? "\n\nسلة العميل الحالية: " . implode('، ', $cart) : '');

// سجل المحادثة (آخر 10 رسائل) — يجب أن يبدأ بالمستخدم
$contents = [];
$history = is_array($body['history'] ?? null) ? array_slice($body['history'], -10) : [];
foreach ($history as $h) {
    $role = ($h['role'] ?? '') === 'model' ? 'model' : 'user';
    $text = trim((string)($h['text'] ?? ''));
    if ($text === '' || (!$contents && $role === 'model')) continue;
    $contents[] = ['role' => $role, 'parts' => [['text' => u_sub($text, 1500)]]];
}
$contents[] = ['role' => 'user', 'parts' => [['text' => $msg]]];

$r = gemini_generate($system, $contents);
if (!$r['ok']) json_out(['ok' => false, 'error' => $r['error']]);

json_out(['ok' => true, 'reply' => $r['text'], 'engine' => 'gemini']);
