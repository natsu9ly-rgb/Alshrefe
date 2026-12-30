<?php
/** أدوات الأمان: رؤوس HTTP، الجلسات الآمنة، حماية CSRF، وتحديد معدل الطلبات */

function send_security_headers(): void
{
    if (headers_sent()) return;
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_start();
}

function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['sharif_csrf']) || !is_string($_SESSION['sharif_csrf'])) {
        $_SESSION['sharif_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['sharif_csrf'];
}

function verify_csrf(?string $token = null): bool
{
    start_secure_session();
    $expected = (string)($_SESSION['sharif_csrf'] ?? '');
    if ($expected === '') return false;
    if ($token === null) {
        $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''));
    }
    return $token !== '' && hash_equals($expected, $token);
}

function client_ip(): string
{
    $xff = trim((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
    if ($xff !== '') {
        $first = trim(explode(',', $xff)[0]);
        if ($first !== '' && filter_var($first, FILTER_VALIDATE_IP)) {
            return $first;
        }
    }
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/**
 * تحديد معدل الطلبات (Rate Limiting) مع نافذة زمنية مستقلة لكل فئة.
 * @return array ['allowed' => bool, 'retry_after' => int, 'remaining' => int]
 */
function rate_limit(string $bucket, int $maxHits, int $windowSec): array
{
    $now = time();
    $key = $bucket . ':' . hash('sha256', client_ip());
    try {
        return update_json_file('.ratelimit.json', function (array &$store) use ($key, $now, $maxHits, $windowSec) {
            foreach ($store as $k => $entry) {
                if (!is_array($entry) || !isset($entry['hits']) || !is_array($entry['hits'])) {
                    unset($store[$k]);
                    continue;
                }
                $win = max(1, (int)($entry['window'] ?? $windowSec));
                $fresh = array_values(array_filter($entry['hits'], fn($t) => is_int($t) && ($now - $t) < $win));
                if ($fresh) {
                    $store[$k] = ['hits' => $fresh, 'window' => $win];
                } else {
                    unset($store[$k]);
                }
            }
            $list = $store[$key]['hits'] ?? [];
            if (count($list) >= $maxHits) {
                $oldest = min($list);
                return [
                    'allowed'     => false,
                    'retry_after' => max(1, $windowSec - ($now - $oldest)),
                    'remaining'   => 0,
                ];
            }
            $list[] = $now;
            $store[$key] = ['hits' => $list, 'window' => $windowSec];
            return [
                'allowed'     => true,
                'retry_after' => 0,
                'remaining'   => max(0, $maxHits - count($list)),
            ];
        });
    } catch (Throwable $ex) {
        return ['allowed' => true, 'retry_after' => 0, 'remaining' => $maxHits];
    }
}

/** التحقق من قفل تسجيل الدخول بدون تسجيل محاولة جديدة */
function login_attempts_status(int $maxFails = 5, int $windowSec = 600): array
{
    $now = time();
    $key = 'login_fail:' . hash('sha256', client_ip());
    $store = read_json_file('.ratelimit.json');
    $hits = $store[$key]['hits'] ?? [];
    $list = array_values(array_filter((array)$hits, fn($t) => is_int($t) && ($now - $t) < $windowSec));
    if (count($list) >= $maxFails) {
        return ['locked' => true, 'retry_after' => max(1, $windowSec - ($now - min($list)))];
    }
    return ['locked' => false, 'retry_after' => 0];
}

function record_login_failure(int $windowSec = 600): void
{
    $now = time();
    $key = 'login_fail:' . hash('sha256', client_ip());
    try {
        update_json_file('.ratelimit.json', function (array &$store) use ($key, $now, $windowSec) {
            $hits = $store[$key]['hits'] ?? [];
            $list = array_values(array_filter((array)$hits, fn($t) => is_int($t) && ($now - $t) < $windowSec));
            $list[] = $now;
            $store[$key] = ['hits' => $list, 'window' => $windowSec];
        });
    } catch (Throwable $ex) {
        // تجاهل الخطأ غير الحرج
    }
}

function clear_login_failures(): void
{
    $key = 'login_fail:' . hash('sha256', client_ip());
    try {
        update_json_file('.ratelimit.json', function (array &$store) use ($key) {
            unset($store[$key]);
        });
    } catch (Throwable $ex) {
        // تجاهل
    }
}
