<?php
/**
 * إعدادات موقع "الشريف" للمواد المنزلية
 * ------------------------------------------------------------
 * الصلاحيات (RBAC):
 *   - المدير (admin): كلمة المرور الافتراضية sharif@2026 (أو SHARIF_ADMIN_PASSWORD)
 *   - الموظف (staff): كلمة المرور الافتراضية staff@2026  (أو SHARIF_STAFF_PASSWORD)
 */

const SITE_NAME     = 'الشريف';
const SITE_TAGLINE  = 'للمواد والأدوات المنزلية';
const CURRENCY      = 'د.ل';        // الدينار الليبي
const NUMBER_LOCALE = 'ar-LY';      // تنسيق الأرقام في الواجهة
const MAX_ITEM_QTY  = 20;           // الحد الأقصى لكمية المنتج الواحد في الطلب

const GEMINI_API_KEY = '';                 // أو أدخله من لوحة الإدارة أو متغير البيئة
const ADMIN_PASSWORD = 'sharif@2026';      // ⚠️ غيّرها قبل النشر
const STAFF_PASSWORD = 'staff@2026';       // ⚠️ كلمة مرور الموظف (بدون الأرباح والإعدادات)

date_default_timezone_set('Africa/Tripoli');

/** قراءة الإعدادات المحفوظة من لوحة الإدارة (data/.settings.json) */
function saved_settings(bool $refresh = false): array
{
    static $cache = null;
    if (!$refresh && $cache !== null) return $cache;
    $path = __DIR__ . '/data/.settings.json';
    if (!is_file($path)) {
        $cache = [];
        return $cache;
    }
    $data = json_decode((string)file_get_contents($path), true);
    $cache = is_array($data) ? $data : [];
    return $cache;
}

$_cfg = saved_settings();
define('SITE_PHONE',        (string)($_cfg['site_phone'] ?? (getenv('SHARIF_SITE_PHONE') ?: '0910000000')));
define('WHATSAPP_PHONE',    (string)($_cfg['whatsapp_phone'] ?? (getenv('SHARIF_WHATSAPP_PHONE') ?: '218910000000')));
define('FREE_SHIPPING_MIN', (float)($_cfg['free_shipping_min'] ?? 150));
define('SHIPPING_FEE',      (float)($_cfg['shipping_fee'] ?? 10));
define('LOW_STOCK_LIMIT',   (int)($_cfg['low_stock_limit'] ?? 5));
define('GEMINI_MODEL',      (string)($_cfg['gemini_model'] ?? 'gemini-2.5-flash'));
unset($_cfg);

function mask_secret(string $secret): string
{
    $len = strlen($secret);
    if ($len <= 8) return str_repeat('•', max(4, $len));
    return substr($secret, 0, 4) . '••••••••' . substr($secret, -4);
}

function gemini_key_info(bool $refresh = false): array
{
    $env = getenv('GEMINI_API_KEY');
    if ($env !== false && trim($env) !== '') {
        $k = trim($env);
        return ['key' => $k, 'source' => 'env', 'masked' => mask_secret($k)];
    }
    $saved = saved_settings($refresh);
    if (!empty($saved['gemini_api_key']) && is_string($saved['gemini_api_key']) && trim($saved['gemini_api_key']) !== '') {
        $k = trim($saved['gemini_api_key']);
        return ['key' => $k, 'source' => 'settings', 'masked' => mask_secret($k)];
    }
    if (trim(GEMINI_API_KEY) !== '') {
        $k = trim(GEMINI_API_KEY);
        return ['key' => $k, 'source' => 'config', 'masked' => mask_secret($k)];
    }
    return ['key' => '', 'source' => 'none', 'masked' => ''];
}

function gemini_key(): string
{
    return gemini_key_info()['key'];
}

function gemini_model(bool $refresh = false): string
{
    $saved = saved_settings($refresh);
    $m = trim((string)($saved['gemini_model'] ?? GEMINI_MODEL));
    return $m !== '' ? $m : 'gemini-2.5-flash';
}

function admin_password(): string
{
    $env = getenv('SHARIF_ADMIN_PASSWORD');
    return ($env !== false && trim($env) !== '') ? trim($env) : ADMIN_PASSWORD;
}

function staff_password(): string
{
    $env = getenv('SHARIF_STAFF_PASSWORD');
    return ($env !== false && trim($env) !== '') ? trim($env) : STAFF_PASSWORD;
}
