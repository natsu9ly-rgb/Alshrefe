<?php
/** إضافة تقييم عميل لمنتج وتحديث متوسط التقييم تلقائياً */
require __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);

$rl = rate_limit('review', 8, 600);
if (!$rl['allowed']) {
    json_out(['ok' => false, 'error' => 'يرجى الانتظار قبل إضافة تقييم آخر'], 429);
}

$body = read_json_body();
$productId = (int)($body['product_id'] ?? 0);
$author    = trim((string)($body['author'] ?? ''));
$rating    = (int)($body['rating'] ?? 0);
$comment   = trim((string)($body['comment'] ?? ''));

$errors = [];
if ($productId <= 0)                                $errors[] = 'المنتج غير صحيح';
if (u_len($author) < 2 || u_len($author) > 50)      $errors[] = 'الاسم يجب أن يكون بين حرفين و50 حرفاً';
if ($rating < 1 || $rating > 5)                     $errors[] = 'التقييم يجب أن يكون بين 1 و 5 نجوم';
if (u_len($comment) < 5 || u_len($comment) > 400)   $errors[] = 'التعليق يجب أن يكون بين 5 و 400 حرف';

if ($errors) json_out(['ok' => false, 'error' => implode('، ', $errors)], 422);

try {
    $updated = update_json_file('products.json', function (array &$products) use ($productId, $rating) {
        foreach ($products as &$p) {
            if ((int)$p['id'] !== $productId) continue;
            $oldCount = max(0, (int)($p['reviews'] ?? 0));
            $oldAvg   = (float)($p['rating'] ?? 0);
            $newCount = $oldCount + 1;
            $newAvg   = round((($oldAvg * $oldCount) + $rating) / $newCount, 1);
            $p['reviews'] = $newCount;
            $p['rating']  = $newAvg;
            return ['rating' => $newAvg, 'reviews' => $newCount];
        }
        unset($p);
        throw new RuntimeException('المنتج غير موجود');
    });
} catch (RuntimeException $ex) {
    json_out(['ok' => false, 'error' => $ex->getMessage()], 404);
}

$review = [
    'id'         => 'REV-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
    'product_id' => $productId,
    'author'     => $author,
    'rating'     => $rating,
    'comment'    => $comment,
    'date'       => date('Y-m-d H:i:s'),
];

update_json_file('reviews.json', function (array &$reviews) use ($review) {
    $reviews[] = $review;
});

json_out([
    'ok'      => true,
    'review'  => $review,
    'product' => $updated,
]);
