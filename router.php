<?php
/**
 * موجّه خادم PHP المدمج (للتطوير فقط): php -S localhost:8000 router.php
 * يمنع الوصول المباشر لمجلدي data و includes والملفات الحساسة (على Apache تقوم ملفات .htaccess بذلك).
 */
$path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$decoded = rawurldecode($path);

if (
    preg_match('#^/(data|includes)(/|$)#i', $decoded) ||
    preg_match('#^/(config|router)\.php$#i', $decoded) ||
    preg_match('#/\.(?:htaccess|htpasswd|env|git|gitignore|dockerignore)#i', $decoded) ||
    preg_match('#^/(README\.md|Dockerfile\.vercel|.*\.bat)$#i', $decoded) ||
    strpos($decoded, '..') !== false
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('403 Forbidden');
}

return false; // تقديم الملف المطلوب كالمعتاد
