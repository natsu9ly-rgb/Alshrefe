<?php
/** واجهة إدارة متجر الشريف (RBAC: admin / staff + CSRF + تصدير CSV و Excel متعدد الأوراق) */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/stats.php';

start_secure_session();
$role = current_panel_role();
if ($role === '') json_out(['ok' => false, 'error' => 'unauthorized'], 401);
$isAdmin = ($role === 'admin');

// 1) تصدير CSV
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'export_csv') {
    if (!verify_csrf((string)($_GET['csrf'] ?? ''))) {
        http_response_code(403);
        exit('403 Forbidden');
    }
    $excludeSample = !empty($_GET['exclude_sample']);
    $orders = load_orders();
    if ($excludeSample) $orders = array_values(array_filter($orders, fn($o) => empty($o['sample'])));
    $statuses = order_statuses();

    send_security_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sharif-orders-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $cols = ['رقم الطلب', 'التاريخ', 'الحالة', 'العميل', 'الهاتف', 'العنوان', 'المنتجات', 'المجموع الفرعي', 'كود الخصم', 'الخصم', 'الشحن', 'الإجمالي'];
    if ($isAdmin) $cols[] = 'صافي الربح';
    $cols[] = 'تجريبي';
    fputcsv($out, $cols);
    foreach (array_reverse($orders) as $o) {
        $itemsTxt = implode(' | ', array_map(fn($i) => $i['name'] . ' ×' . $i['qty'], (array)($o['items'] ?? [])));
        $st = (string)($o['status'] ?? 'new');
        $row = [
            $o['id'] ?? '',
            $o['date'] ?? '',
            $statuses[$st] ?? $st,
            $o['customer']['name'] ?? '',
            $o['customer']['phone'] ?? '',
            $o['customer']['address'] ?? '',
            $itemsTxt,
            $o['subtotal'] ?? 0,
            $o['coupon'] ?? '',
            $o['discount'] ?? 0,
            $o['shipping'] ?? 0,
            $o['total'] ?? 0,
        ];
        if ($isAdmin) $row[] = ($st === 'cancelled') ? 0 : ($o['gross_profit'] ?? '');
        $row[] = !empty($o['sample']) ? 'نعم' : 'لا';
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// 2) تصدير Excel متعدد الأوراق (.xls SpreadsheetML عربي RTL أصيل يفتح مباشرة في Excel)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'export_excel') {
    if (!verify_csrf((string)($_GET['csrf'] ?? ''))) {
        http_response_code(403);
        exit('403 Forbidden');
    }
    $excludeSample = !empty($_GET['exclude_sample']);
    $days = (int)($_GET['days'] ?? 0);
    if (!in_array($days, [0, 1, 7, 30], true)) $days = 0;

    $s = sanitize_stats_for_role(build_stats($excludeSample, $days), $role);
    $orders = load_orders();
    if ($excludeSample) $orders = array_values(array_filter($orders, fn($o) => empty($o['sample'])));
    $products = $isAdmin ? load_products() : public_products();
    $statuses = order_statuses();

    $xEsc = fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $xRow = function (array $cells, bool $header = false) use ($xEsc): string {
        $xml = '<Row>';
        foreach ($cells as $c) {
            $isNum = !$header && (is_int($c) || is_float($c));
            $type  = $isNum ? 'Number' : 'String';
            $style = $header ? ' ss:StyleID="hdr"' : '';
            $xml .= '<Cell' . $style . '><Data ss:Type="' . $type . '">' . $xEsc($c) . '</Data></Cell>';
        }
        return $xml . "</Row>\n";
    };

    $sheetSummary = '<Worksheet ss:Name="ملخص الأداء"><Table>'
        . $xRow(['المؤشر', 'القيمة'], true)
        . $xRow(['تاريخ التقرير', date('Y-m-d H:i')])
        . $xRow(['إجمالي المبيعات (' . CURRENCY . ')', (float)$s['revenue']])
        . ($isAdmin ? $xRow(['إجمالي صافي الربح (' . CURRENCY . ')', (float)$s['profit']]) : '')
        . ($isAdmin ? $xRow(['هامش الربح %', $s['profit_margin_pct'] . '%']) : '')
        . $xRow(['عدد الطلبات النشطة', (int)$s['orders']])
        . $xRow(['القطع المباعة', (int)$s['units']])
        . $xRow(['متوسط قيمة الطلب (' . CURRENCY . ')', (float)$s['aov']])
        . $xRow(['قيمة المخزون (' . CURRENCY . ')', (float)$s['stock_value']])
        . '</Table><WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel"><DisplayRightToLeft/></WorksheetOptions></Worksheet>';

    $sheetTimeRows = $xRow($isAdmin ? ['الفترة', 'النوع', 'المبيعات', 'الربح'] : ['الفترة', 'النوع', 'المبيعات'], true);
    foreach ($s['by_month'] as $m => $mv) {
        $sheetTimeRows .= $xRow($isAdmin ? [$m, 'شهري', (float)$mv['revenue'], (float)$mv['profit']] : [$m, 'شهري', (float)$mv['revenue']]);
    }
    foreach ($s['by_day'] as $d => $dv) {
        $dp = (float)($s['by_day_profit'][$d] ?? 0);
        $sheetTimeRows .= $xRow($isAdmin ? [$d, 'يومي', (float)$dv, $dp] : [$d, 'يومي', (float)$dv]);
    }
    $sheetTime = '<Worksheet ss:Name="المبيعات والأرباح"><Table>' . $sheetTimeRows . '</Table><WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel"><DisplayRightToLeft/></WorksheetOptions></Worksheet>';

    $ordHead = ['رقم الطلب', 'التاريخ', 'العميل', 'الهاتف', 'الحالة', 'المجموع الفرعي', 'الخصم', 'الشحن', 'الإجمالي'];
    $ordRows = $xRow($ordHead, true);
    foreach (array_reverse($orders) as $o) {
        $st = (string)($o['status'] ?? 'new');
        $ordRows .= $xRow([
            $o['id'] ?? '', substr((string)($o['date'] ?? ''), 0, 16), $o['customer']['name'] ?? '',
            $o['customer']['phone'] ?? '', $statuses[$st] ?? $st,
            (float)($o['subtotal'] ?? 0), (float)($o['discount'] ?? 0), (float)($o['shipping'] ?? 0), (float)($o['total'] ?? 0),
        ]);
    }
    $sheetOrders = '<Worksheet ss:Name="الطلبات"><Table>' . $ordRows . '</Table><WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel"><DisplayRightToLeft/></WorksheetOptions></Worksheet>';

    $prodHead = $isAdmin ? ['المنتج', 'الفئة', 'السعر', 'التكلفة', 'المخزون'] : ['المنتج', 'الفئة', 'السعر', 'المخزون'];
    $prodRows = $xRow($prodHead, true);
    foreach ($products as $p) {
        $prodRows .= $xRow($isAdmin
            ? [$p['name'], $p['category'], (float)$p['price'], (float)($p['cost_price'] ?? 0), (int)$p['stock']]
            : [$p['name'], $p['category'], (float)$p['price'], (int)$p['stock']]
        );
    }
    $sheetStock = '<Worksheet ss:Name="المخزون"><Table>' . $prodRows . '</Table><WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel"><DisplayRightToLeft/></WorksheetOptions></Worksheet>';

    send_security_headers();
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="sharif-report-' . date('Ymd-His') . '.xls"');
    echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
       . "<?mso-application progid=\"Excel.Sheet\"?>\n"
       . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'
       . '<Styles><Style ss:ID="hdr"><Font ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#13263B" ss:Pattern="Solid"/></Style></Styles>'
       . $sheetSummary . $sheetTime . $sheetOrders . $sheetStock
       . '</Workbook>';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);
if (!verify_csrf()) json_out(['ok' => false, 'error' => 'csrf'], 403);

$body   = read_json_body();
$action = (string)($body['action'] ?? '');

// قائمة العمليات المخصصة للمدير (admin) فقط
$adminOnly = [
    'clear_sample_orders', 'clear_sample_analytics', 'save_product', 'delete_product',
    'save_coupon', 'toggle_coupon', 'delete_coupon',
    'save_ai_settings', 'clear_ai_key', 'test_gemini', 'save_store_settings',
];
if (in_array($action, $adminOnly, true) && !$isAdmin) {
    json_out(['ok' => false, 'error' => 'هذه الصلاحية مخصصة للمدير (Admin) فقط'], 403);
}

switch ($action) {
    case 'update_order_status': {
        $orderId   = trim((string)($body['order_id'] ?? ''));
        $newStatus = trim((string)($body['status'] ?? ''));
        $valid     = array_keys(order_statuses());
        if ($orderId === '' || !in_array($newStatus, $valid, true)) {
            json_out(['ok' => false, 'error' => 'بيانات الحالة غير صالحة'], 422);
        }

        $targetOrder = null;
        foreach (load_orders() as $o) {
            if (($o['id'] ?? '') === $orderId) { $targetOrder = $o; break; }
        }
        if (!$targetOrder) json_out(['ok' => false, 'error' => 'الطلب غير موجود'], 404);

        $oldStatus = (string)($targetOrder['status'] ?? 'new');
        if ($oldStatus === $newStatus) {
            json_out(['ok' => true, 'status' => $newStatus, 'stock_changed' => false]);
        }

        $stockChanged = false;
        if ($oldStatus !== 'cancelled' && $newStatus === 'cancelled' && empty($targetOrder['sample'])) {
            $items = (array)($targetOrder['items'] ?? []);
            update_json_file('products.json', function (array &$products) use ($items) {
                $add = [];
                foreach ($items as $it) {
                    $pid = (int)($it['id'] ?? 0);
                    $add[$pid] = ($add[$pid] ?? 0) + (int)($it['qty'] ?? 0);
                }
                foreach ($products as &$p) {
                    $pid = (int)$p['id'];
                    if (isset($add[$pid])) $p['stock'] = (int)$p['stock'] + $add[$pid];
                }
                unset($p);
            });
            $stockChanged = true;
        } elseif ($oldStatus === 'cancelled' && $newStatus !== 'cancelled' && empty($targetOrder['sample'])) {
            $items = (array)($targetOrder['items'] ?? []);
            try {
                update_json_file('products.json', function (array &$products) use ($items) {
                    $need = [];
                    foreach ($items as $it) {
                        $pid = (int)($it['id'] ?? 0);
                        $need[$pid] = ($need[$pid] ?? 0) + (int)($it['qty'] ?? 0);
                    }
                    foreach ($products as &$p) {
                        $pid = (int)$p['id'];
                        if (!isset($need[$pid])) continue;
                        if ((int)$p['stock'] < $need[$pid]) {
                            throw new RuntimeException('المخزون غير كافٍ لإعادة تفعيل الطلب لمنتج "' . $p['name'] . '"');
                        }
                        $p['stock'] = (int)$p['stock'] - $need[$pid];
                    }
                    unset($p);
                });
                $stockChanged = true;
            } catch (RuntimeException $ex) {
                json_out(['ok' => false, 'error' => $ex->getMessage()], 409);
            }
        }

        update_json_file('orders.json', function (array &$orders) use ($orderId, $newStatus) {
            foreach ($orders as &$o) {
                if (($o['id'] ?? '') === $orderId) { $o['status'] = $newStatus; break; }
            }
            unset($o);
        });

        json_out(['ok' => true, 'status' => $newStatus, 'stock_changed' => $stockChanged]);
    }

    case 'update_handoff_status': {
        $id = trim((string)($body['id'] ?? ''));
        $st = trim((string)($body['status'] ?? ''));
        if ($id === '' || !in_array($st, ['open', 'in_progress', 'resolved'], true)) {
            json_out(['ok' => false, 'error' => 'حالة التذكرة غير صالحة'], 422);
        }
        $updated = update_json_file('handoffs.json', function (array &$list) use ($id, $st) {
            foreach ($list as &$h) {
                if (($h['id'] ?? '') === $id) { $h['status'] = $st; return true; }
            }
            unset($h);
            return false;
        });
        if (!$updated) json_out(['ok' => false, 'error' => 'التذكرة غير موجودة'], 404);
        json_out(['ok' => true, 'id' => $id, 'status' => $st]);
    }

    case 'toggle_stock_alert': {
        $id = trim((string)($body['id'] ?? ''));
        $val = update_json_file('stock_alerts.json', function (array &$list) use ($id) {
            foreach ($list as &$a) {
                if (($a['id'] ?? '') === $id) {
                    $a['notified'] = empty($a['notified']);
                    return $a['notified'];
                }
            }
            unset($a);
            return null;
        });
        if ($val === null) json_out(['ok' => false, 'error' => 'التنبيه غير موجود'], 404);
        json_out(['ok' => true, 'id' => $id, 'notified' => $val]);
    }

    case 'clear_sample_orders': {
        $removed = update_json_file('orders.json', function (array &$orders) {
            $before = count($orders);
            $orders = array_values(array_filter($orders, fn($o) => empty($o['sample'])));
            return $before - count($orders);
        });
        json_out(['ok' => true, 'removed' => $removed]);
    }

    case 'clear_sample_analytics': {
        $removed = update_json_file('analytics_events.json', function (array &$events) {
            $before = count($events);
            $events = array_values(array_filter($events, fn($e) => empty($e['sample'])));
            return $before - count($events);
        });
        json_out(['ok' => true, 'removed' => $removed]);
    }

    case 'restock_product': {
        $id    = (int)($body['id'] ?? 0);
        $delta = isset($body['delta']) ? (int)$body['delta'] : null;
        $exact = isset($body['stock']) ? (int)$body['stock'] : null;
        if ($id <= 0 || ($delta === null && $exact === null)) {
            json_out(['ok' => false, 'error' => 'بيانات المخزون غير صحيحة'], 422);
        }
        try {
            $newStock = update_json_file('products.json', function (array &$products) use ($id, $delta, $exact) {
                foreach ($products as &$p) {
                    if ((int)$p['id'] !== $id) continue;
                    $cur = (int)$p['stock'];
                    $next = $exact !== null ? $exact : ($cur + (int)$delta);
                    $p['stock'] = max(0, min(9999, $next));
                    return $p['stock'];
                }
                unset($p);
                throw new RuntimeException('المنتج غير موجود');
            });
            json_out(['ok' => true, 'id' => $id, 'stock' => $newStock]);
        } catch (RuntimeException $ex) {
            json_out(['ok' => false, 'error' => $ex->getMessage()], 404);
        }
    }

    case 'save_product': {
        $pIn = is_array($body['product'] ?? null) ? $body['product'] : [];
        $id       = (int)($pIn['id'] ?? 0);
        $name     = trim((string)($pIn['name'] ?? ''));
        $category = trim((string)($pIn['category'] ?? ''));
        $price    = round((float)($pIn['price'] ?? 0), 2);
        $oldRaw   = $pIn['old_price'] ?? null;
        $oldPrice = ($oldRaw !== '' && $oldRaw !== null && (float)$oldRaw > $price) ? round((float)$oldRaw, 2) : null;
        $costRaw  = $pIn['cost_price'] ?? null;
        $costPrice = ($costRaw !== '' && $costRaw !== null && (float)$costRaw >= 0) ? round((float)$costRaw, 2) : round($price * 0.72, 2);
        $stock    = max(0, min(9999, (int)($pIn['stock'] ?? 0)));
        $emoji    = trim((string)($pIn['emoji'] ?? '📦'));
        $imageRaw = trim((string)($pIn['image'] ?? ''));
        $image    = ($imageRaw !== '' && preg_match('#^(?:assets/img/products/[A-Za-z0-9._-]+|https?://[^\s"\'<>]+)$#', $imageRaw)) ? $imageRaw : '';
        $desc     = trim((string)($pIn['description'] ?? ''));

        $tagsRaw  = $pIn['tags'] ?? [];
        if (is_string($tagsRaw)) {
            $tags = array_values(array_filter(array_map('trim', preg_split('/[,،]+/u', $tagsRaw) ?: [])));
        } else {
            $tags = array_values(array_filter(array_map(fn($t) => trim((string)$t), (array)$tagsRaw)));
        }

        if (u_len($name) < 2 || u_len($name) > 120)     json_out(['ok' => false, 'error' => 'اسم المنتج مطلوب (2-120 حرفاً)'], 422);
        if (u_len($category) < 2 || u_len($category) > 60) json_out(['ok' => false, 'error' => 'فئة المنتج مطلوبة'], 422);
        if ($price <= 0 || $price > 100000)             json_out(['ok' => false, 'error' => 'السعر يجب أن يكون أكبر من صفر'], 422);
        if (u_len($desc) < 5 || u_len($desc) > 500)     json_out(['ok' => false, 'error' => 'وصف المنتج يجب أن يكون بين 5 و 500 حرف'], 422);
        if ($emoji === '' || u_len($emoji) > 6)         $emoji = '📦';

        $saved = update_json_file('products.json', function (array &$products) use ($id, $name, $category, $price, $oldPrice, $costPrice, $stock, $emoji, $image, $desc, $tags) {
            if ($id > 0) {
                foreach ($products as &$p) {
                    if ((int)$p['id'] !== $id) continue;
                    $p['name']        = $name;
                    $p['category']    = $category;
                    $p['price']       = $price;
                    $p['old_price']   = $oldPrice;
                    $p['cost_price']  = $costPrice;
                    $p['stock']       = $stock;
                    $p['emoji']       = $emoji;
                    if ($image !== '') $p['image'] = $image;
                    $p['description'] = $desc;
                    $p['tags']        = $tags;
                    return $p;
                }
                unset($p);
            }
            $maxId = 0;
            foreach ($products as $p) $maxId = max($maxId, (int)$p['id']);
            $newP = [
                'id'          => $maxId + 1,
                'name'        => $name,
                'category'    => $category,
                'price'       => $price,
                'old_price'   => $oldPrice,
                'cost_price'  => $costPrice,
                'rating'      => 0,
                'reviews'     => 0,
                'stock'       => $stock,
                'emoji'       => $emoji,
                'image'       => $image,
                'tags'        => $tags,
                'pairs'       => [],
                'description' => $desc,
            ];
            $products[] = $newP;
            return $newP;
        });

        json_out(['ok' => true, 'product' => $saved]);
    }

    case 'delete_product': {
        $id = (int)($body['id'] ?? 0);
        if ($id <= 0) json_out(['ok' => false, 'error' => 'معرّف غير صالح'], 422);
        $deleted = update_json_file('products.json', function (array &$products) use ($id) {
            $before = count($products);
            $products = array_values(array_filter($products, fn($p) => (int)$p['id'] !== $id));
            return count($products) < $before;
        });
        if (!$deleted) json_out(['ok' => false, 'error' => 'المنتج غير موجود'], 404);
        json_out(['ok' => true, 'id' => $id]);
    }

    case 'save_coupon': {
        $cIn   = is_array($body['coupon'] ?? null) ? $body['coupon'] : [];
        $code  = strtoupper(trim((string)($cIn['code'] ?? '')));
        $type  = ($cIn['type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
        $value = round((float)($cIn['value'] ?? 0), 2);
        $minOrder = max(0.0, round((float)($cIn['min_order'] ?? 0), 2));
        $maxDisc  = max(0.0, round((float)($cIn['max_discount'] ?? 0), 2));
        $label    = trim((string)($cIn['label'] ?? ''));

        if (!preg_match('/^[A-Z0-9_-]{3,20}$/', $code)) json_out(['ok' => false, 'error' => 'الكود يجب أن يكون 3-20 حرفاً إنجليزياً أو أرقاماً'], 422);
        if ($value <= 0 || ($type === 'percent' && $value > 80)) json_out(['ok' => false, 'error' => 'قيمة الخصم غير صالحة'], 422);
        if ($label === '') {
            $label = ($type === 'percent' ? "خصم {$value}%" : 'خصم ' . money($value))
                   . ($minOrder > 0 ? ' للطلبات فوق ' . money($minOrder) : '');
        }

        $saved = update_json_file('coupons.json', function (array &$coupons) use ($code, $type, $value, $minOrder, $maxDisc, $label) {
            foreach ($coupons as &$cp) {
                if (strtoupper((string)($cp['code'] ?? '')) === $code) {
                    $cp['type'] = $type; $cp['value'] = $value; $cp['min_order'] = $minOrder;
                    $cp['max_discount'] = $maxDisc; $cp['label'] = $label; $cp['active'] = true;
                    return $cp;
                }
            }
            unset($cp);
            $newCp = ['code' => $code, 'type' => $type, 'value' => $value, 'min_order' => $minOrder, 'max_discount' => $maxDisc, 'active' => true, 'label' => $label, 'uses' => 0];
            $coupons[] = $newCp;
            return $newCp;
        });
        json_out(['ok' => true, 'coupon' => $saved]);
    }

    case 'toggle_coupon': {
        $code = strtoupper(trim((string)($body['code'] ?? '')));
        $state = update_json_file('coupons.json', function (array &$coupons) use ($code) {
            foreach ($coupons as &$cp) {
                if (strtoupper((string)($cp['code'] ?? '')) === $code) { $cp['active'] = empty($cp['active']); return $cp['active']; }
            }
            unset($cp);
            return null;
        });
        if ($state === null) json_out(['ok' => false, 'error' => 'الكود غير موجود'], 404);
        json_out(['ok' => true, 'active' => $state]);
    }

    case 'delete_coupon': {
        $code = strtoupper(trim((string)($body['code'] ?? '')));
        $deleted = update_json_file('coupons.json', function (array &$coupons) use ($code) {
            $before = count($coupons);
            $coupons = array_values(array_filter($coupons, fn($cp) => strtoupper((string)($cp['code'] ?? '')) !== $code));
            return count($coupons) < $before;
        });
        if (!$deleted) json_out(['ok' => false, 'error' => 'الكود غير موجود'], 404);
        json_out(['ok' => true, 'code' => $code]);
    }

    case 'save_ai_settings': {
        $apiKey = trim((string)($body['api_key'] ?? ''));
        $model  = trim((string)($body['model'] ?? 'gemini-2.5-flash'));
        if (!preg_match('/^[a-zA-Z0-9._-]{3,64}$/', $model)) json_out(['ok' => false, 'error' => 'اسم نموذج Gemini غير صالح'], 422);
        if ($apiKey !== '' && (strlen($apiKey) < 15 || strlen($apiKey) > 200 || preg_match('/\s/', $apiKey))) {
            json_out(['ok' => false, 'error' => 'صيغة مفتاح Gemini API غير صحيحة'], 422);
        }
        update_json_file('.settings.json', function (array &$cfg) use ($apiKey, $model) {
            $cfg['gemini_model'] = $model;
            if ($apiKey !== '') $cfg['gemini_api_key'] = $apiKey;
        });
        $info = gemini_key_info(true);
        json_out(['ok' => true, 'ai' => ['enabled' => $info['key'] !== '', 'source' => $info['source'], 'masked' => $info['masked'], 'model' => gemini_model(true)]]);
    }

    case 'clear_ai_key': {
        update_json_file('.settings.json', function (array &$cfg) { unset($cfg['gemini_api_key']); });
        $info = gemini_key_info(true);
        json_out(['ok' => true, 'ai' => ['enabled' => $info['key'] !== '', 'source' => $info['source'], 'masked' => $info['masked'], 'model' => gemini_model(true)]]);
    }

    case 'test_gemini': {
        $typedKey = trim((string)($body['api_key'] ?? ''));
        $model    = trim((string)($body['model'] ?? gemini_model()));
        if (!preg_match('/^[a-zA-Z0-9._-]{3,64}$/', $model)) json_out(['ok' => false, 'error' => 'اسم النموذج غير صالح'], 422);
        $keyToTest = $typedKey !== '' ? $typedKey : gemini_key();
        if ($keyToTest === '') json_out(['ok' => false, 'error' => 'أدخل مفتاح Google Gemini أولاً'], 422);

        $t0 = microtime(true);
        $r = gemini_generate('أجب بكلمة واحدة بالعربية فقط: متصل', [['role' => 'user', 'parts' => [['text' => 'اختبار اتصال']]]], 0.1, $keyToTest, $model);
        $ms = (int)round((microtime(true) - $t0) * 1000);
        if (!$r['ok']) json_out(['ok' => false, 'error' => $r['detail'] ?? $r['error'], 'status' => $r['status'] ?? 0, 'ms' => $ms], 200);
        json_out(['ok' => true, 'reply' => u_sub($r['text'], 120), 'model' => $r['model'] ?? $model, 'ms' => $ms]);
    }

    case 'save_store_settings': {
        $phone = trim((string)($body['site_phone'] ?? ''));
        $waPhone = preg_replace('/[^0-9]/', '', (string)($body['whatsapp_phone'] ?? WHATSAPP_PHONE)) ?? '';
        $freeMin = round((float)($body['free_shipping_min'] ?? FREE_SHIPPING_MIN), 2);
        $shipFee = round((float)($body['shipping_fee'] ?? SHIPPING_FEE), 2);
        $lowLim  = (int)($body['low_stock_limit'] ?? LOW_STOCK_LIMIT);

        if (!preg_match('/^\+?[0-9\s-]{8,20}$/', $phone)) json_out(['ok' => false, 'error' => 'رقم هاتف المتجر غير صحيح'], 422);
        if (strlen($waPhone) < 8 || strlen($waPhone) > 16) json_out(['ok' => false, 'error' => 'رقم واتساب غير صحيح (أدخله بالمفتاح الدولي بدون +)'], 422);
        if ($freeMin < 0 || $freeMin > 50000) json_out(['ok' => false, 'error' => 'حد الشحن المجاني غير صالح'], 422);
        if ($shipFee < 0 || $shipFee > 1000)  json_out(['ok' => false, 'error' => 'رسوم الشحن غير صالحة'], 422);
        if ($lowLim < 1 || $lowLim > 500)     json_out(['ok' => false, 'error' => 'حد انخفاض المخزون غير صالح'], 422);

        update_json_file('.settings.json', function (array &$cfg) use ($phone, $waPhone, $freeMin, $shipFee, $lowLim) {
            $cfg['site_phone'] = $phone;
            $cfg['whatsapp_phone'] = $waPhone;
            $cfg['free_shipping_min'] = $freeMin;
            $cfg['shipping_fee'] = $shipFee;
            $cfg['low_stock_limit'] = $lowLim;
        });

        json_out(['ok' => true, 'store' => ['site_phone' => $phone, 'whatsapp_phone' => $waPhone, 'free_shipping_min' => $freeMin, 'shipping_fee' => $shipFee, 'low_stock_limit' => $lowLim]]);
    }

    default:
        json_out(['ok' => false, 'error' => 'unknown_action'], 400);
}
