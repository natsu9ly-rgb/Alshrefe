<?php
/** رفع صورة منتج جديدة بأمان (للمدير فقط + CSRF + فحص نوع وحجم الملف) */
require __DIR__ . '/../includes/bootstrap.php';

start_secure_session();
if (!is_super_admin()) json_out(['ok' => false, 'error' => 'رفع الصور مخصص للمدير فقط'], 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);
if (!verify_csrf()) json_out(['ok' => false, 'error' => 'csrf'], 403);

if (empty($_FILES['image']) || !is_uploaded_file($_FILES['image']['tmp_name'])) {
    json_out(['ok' => false, 'error' => 'لم يتم اختيار صورة صالحة'], 422);
}

$file = $_FILES['image'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    json_out(['ok' => false, 'error' => 'حدث خطأ أثناء رفع الصورة'], 400);
}
if ($file['size'] > 5 * 1024 * 1024) {
    json_out(['ok' => false, 'error' => 'حجم الصورة يجب ألا يتجاوز 5 ميجابايت'], 422);
}

$imgInfo = @getimagesize($file['tmp_name']);
if ($imgInfo === false) {
    json_out(['ok' => false, 'error' => 'الملف المختار ليس صورة صالحة'], 422);
}

$allowedMimes = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];
$mime = (string)($imgInfo['mime'] ?? '');
if (!isset($allowedMimes[$mime])) {
    json_out(['ok' => false, 'error' => 'يُسمح فقط بصور JPG أو PNG أو WebP'], 422);
}

$targetDir = __DIR__ . '/../assets/img/products';
if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
    json_out(['ok' => false, 'error' => 'تعذر إنشاء مجلد الصور'], 500);
}

$name = 'prod-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $allowedMimes[$mime];
$dest = $targetDir . '/' . $name;
if (!move_uploaded_file($file['tmp_name'], $dest)) {
    json_out(['ok' => false, 'error' => 'تعذر حفظ الصورة على الخادم'], 500);
}

json_out(['ok' => true, 'image' => 'assets/img/products/' . $name]);
