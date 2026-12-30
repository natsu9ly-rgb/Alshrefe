<?php
/** استقبال الطلبات والتحقق منها وحفظها مع خصم المخزون ودعم أكواد الخصم */
require __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);

$rl = rate_limit('order', 10, 300);
if (!$rl['allowed']) {
    json_out(['ok' => false, 'error' => 'تم تجاوز الحد المسموح للطلبات مؤقتاً، حاول بعد ' . $rl['retry_after'] . ' ثانية'], 429);
}

$body = read_json_body();
$c = is_array($body['customer'] ?? null) ? $body['customer'] : [];
$name    = trim((string)($c['name'] ?? ''));
$phone   = trim((string)($c['phone'] ?? ''));
$city    = trim((string)($c['city'] ?? ''));
$address = trim((string)($c['address'] ?? ''));
$notes   = trim((string)($c['notes'] ?? ''));
$couponCode = strtoupper(trim((string)($body['coupon'] ?? '')));
$payMethod = (string)($body['payment_method'] ?? 'cod');
if (!in_array($payMethod, ['cod', 'online', 'installment'], true)) $payMethod = 'cod';

$errors = [];
if (u_len($name) < 3 || u_len($name) > 80)        $errors[] = 'الاسم يجب أن يكون بين 3 و 80 حرفاً';
if (!preg_match('/^\+?[0-9\s-]{8,20}$/', $phone)) $errors[] = 'رقم الهاتف غير صحيح';
if ($city !== '' && u_len($city) > 60)            $errors[] = 'اسم المدينة طويل جداً';
if (u_len($address) < 5 || u_len($address) > 300) $errors[] = 'العنوان قصير جداً أو طويل جداً';
if (u_len($notes) > 500)                          $errors[] = 'الملاحظات طويلة جداً';

$req = [];
foreach ((array)($body['items'] ?? []) as $it) {
    $id = (int)($it['id'] ?? 0);
    $qty = (int)($it['qty'] ?? 0);
    if ($id <= 0 || $qty <= 0) continue;
    $newQty = ($req[$id] ?? 0) + $qty;
    if ($newQty > MAX_ITEM_QTY) {
        $errors[] = 'الحد الأقصى للقطعة الواحدة هو ' . MAX_ITEM_QTY . ' في الطلب';
        break;
    }
    $req[$id] = $newQty;
}
if (!$req) $errors[] = 'السلة فارغة';
if ($errors) json_out(['ok' => false, 'error' => implode('، ', $errors)], 422);

// التحقق المسبق من كود الخصم قبل خصم المخزون
$catalog = products_by_id();
$previewSubtotal = 0.0;
foreach ($req as $id => $qty) {
    if (!isset($catalog[$id])) {
        json_out(['ok' => false, 'error' => 'بعض المنتجات في السلة غير موجودة'], 409);
    }
    $previewSubtotal += (float)$catalog[$id]['price'] * $qty;
}

$discount = 0.0;
$appliedCoupon = null;
if ($couponCode !== '') {
    $check = validate_coupon($couponCode, $previewSubtotal);
    if (!$check['valid']) {
        json_out(['ok' => false, 'error' => $check['error']], 422);
    }
    $discount = $check['discount'];
    $appliedCoupon = $couponCode;
}

try {
    // خصم المخزون بشكل ذري واحتساب الأسعار من الخادم (لا نثق بأسعار المتصفح)
    $lines = update_json_file('products.json', function (array &$products) use ($req) {
        $lines = [];
        foreach ($products as &$p) {
            $id = (int)$p['id'];
            if (!isset($req[$id])) continue;
            if ((int)$p['stock'] < $req[$id]) {
                throw new RuntimeException('الكمية المتاحة من "' . $p['name'] . '" هي ' . (int)$p['stock'] . ' فقط');
            }
            $p['stock'] = (int)$p['stock'] - $req[$id];
            $unitCost = (float)($p['cost_price'] ?? round((float)$p['price'] * 0.72, 2));
            $lines[] = [
                'id'         => $id,
                'name'       => $p['name'],
                'price'      => (float)$p['price'],
                'cost_price' => $unitCost,
                'qty'        => $req[$id],
                'total'      => round((float)$p['price'] * $req[$id], 2),
            ];
        }
        unset($p);
        if (count($lines) !== count($req)) {
            throw new RuntimeException('بعض المنتجات غير موجودة');
        }
        return $lines;
    });
} catch (RuntimeException $ex) {
    json_out(['ok' => false, 'error' => $ex->getMessage()], 409);
}

$subtotal = round(array_sum(array_column($lines, 'total')), 2);
if ($appliedCoupon !== null) {
    $recheck = validate_coupon($appliedCoupon, $subtotal);
    $discount = $recheck['valid'] ? $recheck['discount'] : 0.0;
    if (!$recheck['valid']) $appliedCoupon = null;
}
$netSubtotal = max(0.0, round($subtotal - $discount, 2));
$totalCost   = round(array_sum(array_map(fn($l) => (float)$l['cost_price'] * (int)$l['qty'], $lines)), 2);
$grossProfit = round($netSubtotal - $totalCost, 2);
$shipping    = $netSubtotal >= FREE_SHIPPING_MIN ? 0.0 : (float)SHIPPING_FEE;
$fullAddress = $city !== '' ? ($city . ' - ' . $address) : $address;

$order = [
    'id'                => 'SH-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)),
    'date'              => date('Y-m-d H:i:s'),
    'status'            => 'new',
    'payment_method'    => $payMethod,
    'payment_status'    => $payMethod === 'online' ? 'paid' : 'pending',
    'payment_reference' => $payMethod === 'online' ? ('PG-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8))) : null,
    'customer'          => [
        'name'    => $name,
        'phone'   => $phone,
        'city'    => $city,
        'address' => $fullAddress,
        'notes'   => $notes,
    ],
    'items'        => $lines,
    'subtotal'     => $subtotal,
    'coupon'       => $appliedCoupon,
    'discount'     => $discount,
    'shipping'     => $shipping,
    'total'        => round($netSubtotal + $shipping, 2),
    'total_cost'   => $totalCost,
    'gross_profit' => $grossProfit,
];

try {
    update_json_file('orders.json', function (array &$orders) use ($order) {
        $orders[] = $order;
    });
} catch (Throwable $ex) {
    // استرجاع المخزون تلقائياً في حال فشل حفظ الطلب
    try {
        update_json_file('products.json', function (array &$products) use ($req) {
            foreach ($products as &$p) {
                $id = (int)$p['id'];
                if (isset($req[$id])) $p['stock'] = (int)$p['stock'] + $req[$id];
            }
            unset($p);
        });
    } catch (Throwable $ignore) {
        // تجاهل
    }
    json_out(['ok' => false, 'error' => 'تعذر حفظ الطلب مؤقتاً، يرجى المحاولة مرة أخرى'], 500);
}

// زيادة عداد استخدام الكوبون
if ($appliedCoupon !== null) {
    try {
        update_json_file('coupons.json', function (array &$coupons) use ($appliedCoupon) {
            foreach ($coupons as &$cp) {
                if (strtoupper((string)($cp['code'] ?? '')) === $appliedCoupon) {
                    $cp['uses'] = (int)($cp['uses'] ?? 0) + 1;
                    break;
                }
            }
            unset($cp);
        });
    } catch (Throwable $ignore) {
        // تجاهل
    }
}

json_out([
    'ok'    => true,
    'order' => [
        'id'       => $order['id'],
        'subtotal' => $order['subtotal'],
        'discount' => $order['discount'],
        'coupon'   => $order['coupon'],
        'shipping' => $order['shipping'],
        'total'    => $order['total'],
        'date'     => $order['date'],
        'status'   => $order['status'],
    ],
]);
