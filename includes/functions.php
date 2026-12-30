<?php
/** دوال مساعدة عامة لموقع الشريف */

define('DATA_DIR', __DIR__ . '/../data');

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function money($n): string
{
    $val = (float)$n;
    $dec = abs($val - round($val)) > 0.001 ? 2 : 0;
    return number_format($val, $dec, '.', ',') . ' ' . CURRENCY;
}

function u_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : (int)preg_match_all('/./us', $s);
}

function u_sub(string $s, int $len): string
{
    if (function_exists('mb_substr')) return mb_substr($s, 0, $len, 'UTF-8');
    preg_match('/^.{0,' . $len . '}/us', $s, $m);
    return $m[0] ?? '';
}

function normalize_phone(string $phone): string
{
    return preg_replace('/[^0-9]/', '', $phone) ?? '';
}

function order_statuses(): array
{
    return [
        'new'        => 'جديد',
        'processing' => 'قيد التجهيز',
        'shipped'    => 'تم الشحن',
        'delivered'  => 'تم التسليم',
        'cancelled'  => 'ملغي',
    ];
}

/* ---------------- ملفات JSON (قاعدة بيانات خفيفة) ---------------- */

function read_json_file(string $file, array $default = []): array
{
    $path = DATA_DIR . '/' . $file;
    if (!is_file($path)) return $default;
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : $default;
}

/**
 * تعديل ملف JSON بشكل آمن مع قفل الملف (يمنع تعارض الطلبات المتزامنة).
 * الدالة $fn تستقبل البيانات بالمرجع: function (array &$data) { ... }
 */
function update_json_file(string $file, callable $fn)
{
    $path = DATA_DIR . '/' . $file;
    $fp = fopen($path, 'c+');
    if (!$fp) throw new RuntimeException('تعذر فتح الملف ' . $file);
    $locked = false;
    try {
        $locked = flock($fp, LOCK_EX);
        $raw  = stream_get_contents($fp);
        $data = json_decode($raw !== '' ? $raw : '[]', true);
        if (!is_array($data)) $data = [];
        $result = $fn($data);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        fflush($fp);
        return $result;
    } finally {
        if ($locked) flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function load_products(): array
{
    return read_json_file('products.json');
}

/** منتجات للعرض العام والموظف بدون سعر التكلفة السري cost_price */
function public_products(): array
{
    return array_map(function ($p) {
        unset($p['cost_price']);
        return $p;
    }, load_products());
}

function products_by_id(): array
{
    $out = [];
    foreach (load_products() as $p) $out[(int)$p['id']] = $p;
    return $out;
}

function load_orders(): array
{
    return read_json_file('orders.json');
}

function load_coupons(): array
{
    return read_json_file('coupons.json');
}

function active_coupons(): array
{
    return array_values(array_filter(load_coupons(), fn($c) => !empty($c['active'])));
}

function load_reviews(): array
{
    return read_json_file('reviews.json');
}

function load_handoffs(): array
{
    return read_json_file('handoffs.json');
}

function load_stock_alerts(): array
{
    return read_json_file('stock_alerts.json');
}

/** دور المستخدم الإداري الحالي: 'admin' | 'staff' | '' */
function current_panel_role(): string
{
    start_secure_session();
    if (!empty($_SESSION['sharif_role']) && in_array($_SESSION['sharif_role'], ['admin', 'staff'], true)) {
        return (string)$_SESSION['sharif_role'];
    }
    if (!empty($_SESSION['sharif_admin'])) {
        return 'admin';
    }
    return '';
}

function is_panel_logged_in(): bool
{
    return current_panel_role() !== '';
}

function is_super_admin(): bool
{
    return current_panel_role() === 'admin';
}

/**
 * التحقق من كود الخصم وحساب قيمة الخصم من جهة الخادم.
 * @return array ['valid'=>bool, 'discount'=>float, 'coupon'=>?array, 'error'=>string]
 */
function validate_coupon(string $rawCode, float $subtotal): array
{
    $code = strtoupper(trim($rawCode));
    if ($code === '') {
        return ['valid' => false, 'discount' => 0.0, 'coupon' => null, 'error' => 'أدخل كود الخصم'];
    }
    foreach (load_coupons() as $c) {
        if (strtoupper((string)($c['code'] ?? '')) !== $code) continue;
        if (empty($c['active'])) {
            return ['valid' => false, 'discount' => 0.0, 'coupon' => null, 'error' => 'كود الخصم غير مفعّل حالياً'];
        }
        $minOrder = (float)($c['min_order'] ?? 0);
        if ($subtotal < $minOrder) {
            return ['valid' => false, 'discount' => 0.0, 'coupon' => null, 'error' => 'الحد الأدنى لهذا الكود هو ' . money($minOrder)];
        }
        $type = (string)($c['type'] ?? 'fixed');
        $val  = max(0.0, (float)($c['value'] ?? 0));
        $disc = $type === 'percent' ? round($subtotal * ($val / 100), 2) : $val;
        $cap  = (float)($c['max_discount'] ?? 0);
        if ($cap > 0 && $disc > $cap) $disc = $cap;
        if ($disc > $subtotal) $disc = $subtotal;
        return ['valid' => true, 'discount' => round($disc, 2), 'coupon' => $c, 'error' => ''];
    }
    return ['valid' => false, 'discount' => 0.0, 'coupon' => null, 'error' => 'كود الخصم غير صحيح'];
}

/** تجميع التقييمات حسب رقم المنتج (أحدث التقييمات أولاً) */
function reviews_grouped_by_product(): array
{
    $grouped = [];
    foreach (array_reverse(load_reviews()) as $r) {
        $pid = (int)($r['product_id'] ?? 0);
        if ($pid <= 0) continue;
        $grouped[$pid][] = $r;
    }
    return $grouped;
}

/* ---------------- استجابات API ---------------- */

function json_out(array $data, int $code = 200): void
{
    send_security_headers();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_body(): array
{
    $data = json_decode((string)file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

/* ---------------- Google Gemini ---------------- */

/**
 * استدعاء نموذج Gemini (مع دعم تمرير مفتاح أو نموذج مخصص للاختبار).
 * @param string      $system  تعليمات النظام
 * @param array       $contents [['role'=>'user'|'model','parts'=>[['text'=>'...']]], ...]
 * @param float       $temperature
 * @param string|null $overrideKey
 * @param string|null $overrideModel
 * @return array ['ok'=>bool, 'text'=>string, 'error'=>string, 'detail'=>string]
 */
function gemini_generate(
    string $system,
    array $contents,
    float $temperature = 0.6,
    ?string $overrideKey = null,
    ?string $overrideModel = null
): array {
    $key   = $overrideKey !== null ? trim($overrideKey) : gemini_key();
    $model = ($overrideModel !== null && trim($overrideModel) !== '') ? trim($overrideModel) : gemini_model();
    if ($key === '') return ['ok' => false, 'error' => 'no_key', 'detail' => 'لم يتم إدخال مفتاح Gemini API'];

    $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
         . rawurlencode($model) . ':generateContent';

    $payload = json_encode([
        'systemInstruction' => ['parts' => [['text' => $system]]],
        'contents'          => $contents,
        'generationConfig'  => ['temperature' => $temperature, 'maxOutputTokens' => 2048],
    ], JSON_UNESCAPED_UNICODE);

    $headers = ['Content-Type: application/json', 'x-goog-api-key: ' . $key];
    $code = 0;
    $netErr = '';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
        ]);
        $res    = curl_exec($ch);
        $code   = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $netErr = $res === false ? (string)curl_error($ch) : '';
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => implode("\r\n", $headers),
            'content' => $payload, 'timeout' => 30, 'ignore_errors' => true,
        ]]);
        $res = @file_get_contents($url, false, $ctx);
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s?/', $http_response_header[0], $m)) {
            $code = (int)$m[1];
        }
        if ($res === false) $netErr = 'تعذر الاتصال بخوادم Google';
    }

    if ($res === false) {
        return ['ok' => false, 'error' => 'network_error', 'status' => 0, 'detail' => $netErr !== '' ? $netErr : 'خطأ في الاتصال بالشبكة'];
    }

    $data = json_decode((string)$res, true);
    if ($code !== 200) {
        $apiMsg = (string)($data['error']['message'] ?? ('HTTP ' . $code));
        return ['ok' => false, 'error' => 'api_error', 'status' => $code, 'detail' => $apiMsg];
    }

    $text = '';
    foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
        if (empty($part['thought'])) $text .= $part['text'] ?? '';
    }
    return $text === ''
        ? ['ok' => false, 'error' => 'empty', 'detail' => 'عاد النموذج بإجابة فارغة']
        : ['ok' => true, 'text' => trim($text), 'model' => $model];
}
