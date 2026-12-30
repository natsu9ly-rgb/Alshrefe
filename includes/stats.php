<?php
/** حساب إحصائيات المتجر الحية والأرباح (محسوبة بالكود 100%) + التوصيات + بث الأحداث */

function build_stats(bool $excludeSample = false, int $days = 0): array
{
    $products    = products_by_id();
    $allOrders   = load_orders();
    $reviews     = load_reviews();
    $handoffs    = load_handoffs();
    $stockAlerts = load_stock_alerts();

    $todayStr = date('Y-m-d');
    $cutoffTs = $days > 0 ? strtotime($days === 1 ? $todayStr . ' 00:00:00' : '-' . ($days - 1) . ' days 00:00:00') : 0;

    $sampleCount  = 0;
    $todayOrders  = 0;
    $todayRevenue = 0.0;
    $todayProfit  = 0.0;

    $calcOrderCost = function (array $o) use ($products): float {
        if (isset($o['total_cost'])) return (float)$o['total_cost'];
        $c = 0.0;
        foreach ((array)($o['items'] ?? []) as $it) {
            $id = (int)($it['id'] ?? 0);
            $qty = (int)($it['qty'] ?? 0);
            $unitCost = isset($it['cost_price'])
                ? (float)$it['cost_price']
                : (float)($products[$id]['cost_price'] ?? round(((float)($it['price'] ?? 0)) * 0.72, 2));
            $c += $unitCost * $qty;
        }
        return round($c, 2);
    };

    foreach ($allOrders as $o) {
        $isSample = !empty($o['sample']);
        if ($isSample) $sampleCount++;
        if ($excludeSample && $isSample) continue;
        $st = (string)($o['status'] ?? 'new');
        if ($st !== 'cancelled' && substr((string)($o['date'] ?? ''), 0, 10) === $todayStr) {
            $todayOrders++;
            $net = max(0.0, (float)($o['subtotal'] ?? 0) - (float)($o['discount'] ?? 0));
            $todayRevenue += $net;
            $todayProfit  += ($net - $calcOrderCost($o));
        }
    }

    $orders = array_values(array_filter($allOrders, function ($o) use ($excludeSample, $cutoffTs) {
        if ($excludeSample && !empty($o['sample'])) return false;
        if ($cutoffTs > 0) {
            $ts = strtotime((string)($o['date'] ?? ''));
            if ($ts === false || $ts < $cutoffTs) return false;
        }
        return true;
    }));

    $revenue = 0.0;
    $totalCost = 0.0;
    $shippingRev = 0.0;
    $discountsTotal = 0.0;
    $units = 0;
    $activeOrders = 0;
    $byStatus = ['new' => 0, 'processing' => 0, 'shipped' => 0, 'delivered' => 0, 'cancelled' => 0];
    $byProduct = [];
    $byCat = [];
    $byDay = [];
    $byDayProfit = [];
    $byMonth = [];
    $pairs = [];

    foreach ($products as $p) $byCat[$p['category']] = 0.0;

    foreach ($orders as $o) {
        $st = (string)($o['status'] ?? 'new');
        if (!isset($byStatus[$st])) $byStatus[$st] = 0;
        $byStatus[$st]++;

        if ($st === 'cancelled') continue;

        $activeOrders++;
        $disc = (float)($o['discount'] ?? 0);
        $netSub = max(0.0, (float)($o['subtotal'] ?? 0) - $disc);
        $orderCost = $calcOrderCost($o);
        $orderProfit = round($netSub - $orderCost, 2);

        $revenue += $netSub;
        $totalCost += $orderCost;
        $shippingRev += (float)($o['shipping'] ?? 0);
        $discountsTotal += $disc;

        $day = substr((string)($o['date'] ?? ''), 0, 10);
        $month = substr((string)($o['date'] ?? ''), 0, 7);
        if ($day !== '') {
            $byDay[$day] = round(($byDay[$day] ?? 0.0) + $netSub, 2);
            $byDayProfit[$day] = round(($byDayProfit[$day] ?? 0.0) + $orderProfit, 2);
        }
        if ($month !== '') {
            if (!isset($byMonth[$month])) $byMonth[$month] = ['revenue' => 0.0, 'profit' => 0.0, 'orders' => 0];
            $byMonth[$month]['revenue'] = round($byMonth[$month]['revenue'] + $netSub, 2);
            $byMonth[$month]['profit']  = round($byMonth[$month]['profit'] + $orderProfit, 2);
            $byMonth[$month]['orders'] += 1;
        }

        $ids = [];
        foreach ((array)($o['items'] ?? []) as $it) {
            $id = (int)($it['id'] ?? 0);
            if ($id <= 0) continue;
            $ids[] = $id;
            $qty = (int)($it['qty'] ?? 0);
            $lineTotal = (float)($it['total'] ?? 0);
            $unitCost = isset($it['cost_price'])
                ? (float)$it['cost_price']
                : (float)($products[$id]['cost_price'] ?? round(((float)($it['price'] ?? 0)) * 0.72, 2));
            $lineProfit = round($lineTotal - ($unitCost * $qty), 2);

            $units += $qty;
            $byProduct[$id]['qty']     = ($byProduct[$id]['qty'] ?? 0) + $qty;
            $byProduct[$id]['revenue'] = ($byProduct[$id]['revenue'] ?? 0.0) + $lineTotal;
            $byProduct[$id]['profit']  = ($byProduct[$id]['profit'] ?? 0.0) + $lineProfit;
            $cat = $products[$id]['category'] ?? 'أخرى';
            $byCat[$cat] = ($byCat[$cat] ?? 0.0) + $lineTotal;
        }

        $ids = array_values(array_unique($ids));
        sort($ids);
        $nIds = count($ids);
        for ($i = 0; $i < $nIds; $i++) {
            for ($j = $i + 1; $j < $nIds; $j++) {
                $k = $ids[$i] . '-' . $ids[$j];
                $pairs[$k] = ($pairs[$k] ?? 0) + 1;
            }
        }
    }

    $top = [];
    foreach ($byProduct as $id => $v) {
        if (!isset($products[$id])) continue;
        $top[] = [
            'id'       => $id,
            'name'     => $products[$id]['name'],
            'category' => $products[$id]['category'],
            'qty'      => $v['qty'],
            'revenue'  => round($v['revenue'], 2),
            'profit'   => round($v['profit'], 2),
            'stock'    => (int)$products[$id]['stock'],
        ];
    }
    usort($top, fn($a, $b) => $b['revenue'] <=> $a['revenue']);

    $allPerf = [];
    foreach ($products as $id => $p) {
        $v = $byProduct[$id] ?? ['qty' => 0, 'revenue' => 0.0];
        $allPerf[] = [
            'id'       => $id,
            'name'     => $p['name'],
            'category' => $p['category'],
            'qty'      => (int)$v['qty'],
            'revenue'  => round((float)$v['revenue'], 2),
            'stock'    => (int)$p['stock'],
        ];
    }
    usort($allPerf, fn($a, $b) => ($a['qty'] <=> $b['qty']) ?: ($a['revenue'] <=> $b['revenue']));
    $least = array_slice($allPerf, 0, 6);

    $low = array_values(array_filter($products, fn($p) => (int)$p['stock'] > 0 && (int)$p['stock'] <= LOW_STOCK_LIMIT));
    $out = array_values(array_filter($products, fn($p) => (int)$p['stock'] <= 0));
    $unsold = array_values(array_filter($products, fn($p) => !isset($byProduct[(int)$p['id']])));

    arsort($byCat);
    ksort($byDay);
    ksort($byDayProfit);
    ksort($byMonth);
    arsort($pairs);

    $profit = round($revenue - $totalCost, 2);
    $margin = $revenue > 0 ? round(($profit / $revenue) * 100, 1) : 0.0;
    $stockCostVal = round(array_sum(array_map(fn($p) => (float)($p['cost_price'] ?? round((float)$p['price'] * 0.72, 2)) * (int)$p['stock'], $products)), 2);

    $openHandoffs = count(array_filter($handoffs, fn($h) => ($h['status'] ?? 'open') !== 'resolved'));
    $pendingAlerts = count(array_filter($stockAlerts, fn($a) => empty($a['notified'])));

    return [
        'orders'               => $activeOrders,
        'total_orders'         => count($orders),
        'cancelled_orders'     => (int)($byStatus['cancelled'] ?? 0),
        'sample_count'         => $sampleCount,
        'exclude_sample'       => $excludeSample,
        'days'                 => $days,
        'today_orders'         => $todayOrders,
        'today_revenue'        => round($todayRevenue, 2),
        'today_profit'         => round($todayProfit, 2),
        'by_status'            => $byStatus,
        'revenue'              => round($revenue, 2),
        'total_cost'           => round($totalCost, 2),
        'profit'               => $profit,
        'profit_margin_pct'    => $margin,
        'shipping_revenue'     => round($shippingRev, 2),
        'discounts_total'      => round($discountsTotal, 2),
        'gross_total'          => round($revenue + $shippingRev, 2),
        'units'                => $units,
        'aov'                  => $activeOrders ? round($revenue / $activeOrders, 2) : 0.0,
        'products'             => count($products),
        'stock_value'          => round(array_sum(array_map(fn($p) => (float)$p['price'] * (int)$p['stock'], $products)), 2),
        'stock_cost_value'     => $stockCostVal,
        'reviews_count'        => count($reviews),
        'open_handoffs_count'  => $openHandoffs,
        'pending_alerts_count' => $pendingAlerts,
        'by_category'          => $byCat,
        'by_day'               => $byDay,
        'by_day_profit'        => $byDayProfit,
        'by_month'             => $byMonth,
        'top'                  => $top,
        'least'                => $least,
        'low_stock'            => $low,
        'out_of_stock'         => $out,
        'unsold'               => $unsold,
        'pairs'                => $pairs,
        'catalog'              => $products,
    ];
}

/** حجب بيانات الأرباح والتكاليف عن الموظف (RBAC: مخصصة للمدير admin فقط) */
function sanitize_stats_for_role(array $s, string $role): array
{
    if ($role === 'admin') return $s;
    $s['profit'] = 0.0;
    $s['total_cost'] = 0.0;
    $s['profit_margin_pct'] = 0.0;
    $s['today_profit'] = 0.0;
    $s['stock_cost_value'] = 0.0;
    $s['by_day_profit'] = array_map(fn($v) => 0.0, $s['by_day_profit'] ?? []);
    foreach ($s['by_month'] as $m => $row) {
        $s['by_month'][$m]['profit'] = 0.0;
    }
    foreach ($s['top'] as $i => $row) {
        $s['top'][$i]['profit'] = 0.0;
    }
    return $s;
}

/** بناء سجل الأحداث المباشر (الطلبات + التقييمات + تحويلات الموظفين + تنبيهات المخزون) */
function build_live_feed(bool $excludeSample = false, int $limit = 15): array
{
    $products = products_by_id();
    $statuses = order_statuses();
    $events   = [];

    foreach (load_orders() as $o) {
        if ($excludeSample && !empty($o['sample'])) continue;
        $st = (string)($o['status'] ?? 'new');
        $itemCount = array_sum(array_map(fn($i) => (int)($i['qty'] ?? 0), (array)($o['items'] ?? [])));
        $events[] = [
            'kind'   => 'order',
            'id'     => (string)($o['id'] ?? ''),
            'date'   => (string)($o['date'] ?? ''),
            'status' => $st,
            'title'  => 'طلب ' . ($statuses[$st] ?? $st) . ' — ' . (string)($o['customer']['name'] ?? 'عميل'),
            'detail' => sprintf('%s • %d قطعة • %s%s',
                (string)($o['id'] ?? ''),
                $itemCount,
                money((float)($o['total'] ?? 0)),
                !empty($o['coupon']) ? ' • كود ' . $o['coupon'] : ''
            ),
            'sample' => !empty($o['sample']),
        ];
    }

    foreach (load_handoffs() as $h) {
        if (($h['status'] ?? 'open') === 'resolved') continue;
        $events[] = [
            'kind'   => 'handoff',
            'id'     => (string)($h['id'] ?? ''),
            'date'   => (string)($h['date'] ?? ''),
            'status' => (string)($h['status'] ?? 'open'),
            'title'  => 'تحويل لموظف — ' . (string)($h['customer_name'] ?? 'عميل'),
            'detail' => (string)($h['reason'] ?? ''),
            'sample' => false,
        ];
    }

    foreach (load_reviews() as $r) {
        $pid = (int)($r['product_id'] ?? 0);
        $pName = $products[$pid]['name'] ?? ('منتج #' . $pid);
        $stars = str_repeat('★', max(1, min(5, (int)($r['rating'] ?? 5))));
        $events[] = [
            'kind'   => 'review',
            'id'     => (string)($r['id'] ?? ''),
            'date'   => (string)($r['date'] ?? ''),
            'status' => 'review',
            'title'  => 'تقييم ' . $stars . ' من ' . (string)($r['author'] ?? 'عميل'),
            'detail' => $pName . ' — «' . u_sub((string)($r['comment'] ?? ''), 75) . '»',
            'sample' => false,
        ];
    }

    usort($events, fn($a, $b) => strcmp($b['date'], $a['date']));
    $events = array_slice($events, 0, $limit);

    $stockAlerts = [];
    foreach ($products as $p) {
        $st = (int)$p['stock'];
        if ($st <= 0) {
            $stockAlerts[] = [
                'kind'       => 'stock_out',
                'id'         => 'STK-' . $p['id'],
                'date'       => date('Y-m-d H:i:s'),
                'status'     => 'danger',
                'title'      => 'نفد المخزون: ' . $p['name'],
                'detail'     => 'المتبقي 0 قطعة — يحتاج إعادة تزويد فورية',
                'product_id' => (int)$p['id'],
            ];
        } elseif ($st <= LOW_STOCK_LIMIT) {
            $stockAlerts[] = [
                'kind'       => 'stock_low',
                'id'         => 'STK-' . $p['id'],
                'date'       => date('Y-m-d H:i:s'),
                'status'     => 'warning',
                'title'      => 'مخزون منخفض: ' . $p['name'],
                'detail'     => 'المتبقي ' . $st . ' قطع فقط',
                'product_id' => (int)$p['id'],
            ];
        }
    }

    return array_slice(array_merge(array_slice($stockAlerts, 0, 4), $events), 0, $limit);
}

/** بصمة سريعة لملفات البيانات لاكتشاف أي تغيير فوري */
function data_fingerprint(bool $excludeSample = false, int $days = 0, string $role = 'admin'): string
{
    $parts = [$excludeSample ? '1' : '0', (string)$days, $role, date('Y-m-d')];
    foreach (['orders.json', 'products.json', 'coupons.json', 'reviews.json', 'handoffs.json', 'stock_alerts.json', 'analytics_events.json'] as $f) {
        $path = DATA_DIR . '/' . $f;
        clearstatcache(true, $path);
        $parts[] = is_file($path) ? ($f . ':' . filemtime($path) . ':' . filesize($path)) : ($f . ':0:0');
    }
    return substr(hash('sha256', implode('|', $parts)), 0, 16);
}

/** توصيات ذكية مبنية على قواعد تحليل البيانات */
function rule_recommendations(array $s, string $role = 'admin'): array
{
    $rec = [];
    $cat = $s['catalog'];

    if (!empty($s['open_handoffs_count'])) {
        $rec[] = [
            'type'  => 'warning',
            'title' => 'توجد ' . (int)$s['open_handoffs_count'] . ' تذاكر تحويل من الشات بوت',
            'text'  => 'انتقل إلى تبويب «التحويلات والانتظار» للرد على العملاء المحوّلين من المساعد الذكي.',
        ];
    }

    $newCount = (int)($s['by_status']['new'] ?? 0);
    if ($newCount > 0) {
        $rec[] = [
            'type'  => 'warning',
            'title' => "يوجد {$newCount} طلبات جديدة بانتظار التأكيد",
            'text'  => 'انتقل إلى تبويب «إدارة الطلبات» للتواصل مع العملاء وتحديث حالة التجهيز والشحن سريعاً.',
        ];
    }

    if ($s['orders'] === 0) {
        $rec[] = [
            'type'  => 'info',
            'title' => 'لا توجد مبيعات في هذه الفترة',
            'text'  => 'جرّب التبديل إلى «الكل» أو شارك كود الخصم SHARIF10 لتحفيز الطلبات.',
        ];
        return $rec;
    }

    if (!empty($s['out_of_stock'])) {
        $names = array_map(fn($p) => $p['name'], $s['out_of_stock']);
        $rec[] = [
            'type'  => 'danger',
            'title' => 'منتجات نفد مخزونها بالكامل (' . count($names) . ')',
            'text'  => implode('، ', $names) . '. أعد تزويدها فوراً وأبلغ العملاء في قائمة الانتظار.',
        ];
    }

    foreach (array_slice($s['top'], 0, 4) as $t) {
        if ($t['stock'] > 0 && $t['stock'] <= LOW_STOCK_LIMIT * 2) {
            $rec[] = [
                'type'  => 'danger',
                'title' => 'إعادة طلب عاجلة: ' . $t['name'],
                'text'  => "من أعلى المنتجات مبيعاً ({$t['qty']} قطعة بإيراد " . money($t['revenue']) . ") والمتبقي {$t['stock']} فقط.",
            ];
        }
    }

    if ($role === 'admin' && $s['revenue'] > 0) {
        $rec[] = [
            'type'  => $s['profit_margin_pct'] >= 25 ? 'success' : 'info',
            'title' => "هامش الربح الإجمالي {$s['profit_margin_pct']}%",
            'text'  => 'صافي الربح المحسوب بالكود هو ' . money($s['profit']) . ' من إجمالي مبيعات ' . money($s['revenue']) . '.',
        ];
    }

    if ($s['unsold']) {
        $names = array_map(fn($p) => $p['name'], array_slice($s['unsold'], 0, 5));
        $rec[] = [
            'type'  => 'info',
            'title' => 'منتجات أقل مبيعاً / راكدة (' . count($s['unsold']) . ')',
            'text'  => 'مثل: ' . implode('، ', $names) . '. ادمجها في عروض الفلاش أو باقات تجهيز البيت.',
        ];
    }

    $pairKey = array_key_first($s['pairs']);
    if ($pairKey !== null && $s['pairs'][$pairKey] >= 2) {
        [$a, $b] = array_map('intval', explode('-', $pairKey));
        if (isset($cat[$a], $cat[$b])) {
            $sum = $cat[$a]['price'] + $cat[$b]['price'];
            $rec[] = [
                'type'  => 'success',
                'title' => 'فرصة باقة "يُشترى معاً"',
                'text'  => "\"{$cat[$a]['name']}\" و\"{$cat[$b]['name']}\" اشتُريا معاً {$s['pairs'][$pairKey]} مرات. اعرضهما بسعر " . money(round($sum * 0.93)) . ' (خصم 7%).',
            ];
        }
    }

    return $rec;
}
