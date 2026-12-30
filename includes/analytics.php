<?php
/** محرك تحليلات الويب وتتبع سلوك المستخدمين (First-Party Privacy-First Analytics) */

function analytics_allowed_events(): array
{
    return [
        'page_view', 'product_view', 'search', 'category_filter',
        'add_to_cart', 'remove_from_cart', 'wishlist_add', 'compare_add',
        'checkout_start', 'purchase', 'chat_open', 'chat_message',
        'bundle_add', 'builder_open', 'scroll_depth', 'page_leave',
    ];
}

function detect_device_type(string $ua, int $width = 0): string
{
    $u = strtolower($ua);
    if (preg_match('/ipad|tablet|playbook|silk/i', $u) || ($width >= 640 && $width <= 1024 && preg_match('/mobile|android|touch/i', $u))) {
        return 'tablet';
    }
    if (preg_match('/mobi|android|iphone|ipod|blackberry|opera mini/i', $u) || ($width > 0 && $width < 640)) {
        return 'mobile';
    }
    return 'desktop';
}

function classify_referrer(string $ref): string
{
    $r = strtolower(trim($ref));
    if ($r === '' || strpos($r, 'localhost') !== false || strpos($r, '127.0.0.1') !== false) return 'زيارة مباشرة';
    if (strpos($r, 'google.') !== false) return 'بحث Google';
    if (strpos($r, 'facebook.') !== false || strpos($r, 'fb.') !== false) return 'Facebook';
    if (strpos($r, 'instagram.') !== false) return 'Instagram';
    if (strpos($r, 'tiktok.') !== false) return 'TikTok';
    if (strpos($r, 'whatsapp') !== false || strpos($r, 'wa.me') !== false) return 'WhatsApp';
    $host = parse_url($r, PHP_URL_HOST);
    return $host ? (string)$host : 'إحالة خارجية';
}

function seed_analytics_events(): array
{
    $products = products_by_id();
    $sampleProds = array_values(array_slice($products, 0, 14));
    $devices = ['mobile', 'mobile', 'mobile', 'desktop', 'desktop', 'tablet'];
    $refs = ['زيارة مباشرة', 'بحث Google', 'Facebook', 'Instagram', 'WhatsApp'];
    $searches = [
        ['q' => 'قلاية هوائية', 'cnt' => 1],
        ['q' => 'طقم حلل جرانيت', 'cnt' => 1],
        ['q' => 'مفارش سرير قطن', 'cnt' => 3],
        ['q' => 'تجهيز عروسة', 'cnt' => 6],
        ['q' => 'خلاط كهربائي', 'cnt' => 1],
        ['q' => 'سجادة صالون', 'cnt' => 1],
        ['q' => 'مصباح ذكي', 'cnt' => 2],
        ['q' => 'ماكينة قهوة', 'cnt' => 1],
        ['q' => 'غسالة صحون', 'cnt' => 0],
        ['q' => 'مكيف صحراوي', 'cnt' => 0],
        ['q' => 'فلتر مياه 7 مراحل', 'cnt' => 0],
    ];
    $cats = ['مطبخ', 'أجهزة كهربائية', 'مفروشات', 'ديكور', 'تنظيف', 'إضاءة', 'تنظيم وتخزين'];

    $events = [];
    $now = time();
    for ($s = 0; $s < 38; $s++) {
        $daysAgo = $s < 10 ? 0 : (($s % 6) + 1);
        $hourOff = ($s * 3 + 9) % 24;
        $baseTs = strtotime("-{$daysAgo} days 00:00:00") + ($hourOff * 3600) + (($s * 137) % 3400);
        if ($baseTs > $now - 120) $baseTs = $now - 180 - ($s * 45);
        $vid = 'v_seed_' . str_pad((string)(($s % 24) + 1), 2, '0', STR_PAD_LEFT);
        $sid = 's_seed_' . str_pad((string)($s + 1), 3, '0', STR_PAD_LEFT);
        $dev = $devices[$s % count($devices)];
        $ref = $refs[$s % count($refs)];

        $push = function (string $ev, int $offsetSec, array $meta = []) use (&$events, $baseTs, $vid, $sid, $dev, $ref) {
            $t = $baseTs + $offsetSec;
            $events[] = [
                'id'       => 'ev-' . substr(md5($sid . $ev . $offsetSec . count($events)), 0, 10),
                'event'    => $ev,
                'vid'      => $vid,
                'sid'      => $sid,
                'path'     => '/',
                'referrer' => $ref,
                'device'   => $dev,
                'ts'       => $t,
                'date'     => date('Y-m-d H:i:s', $t),
                'meta'     => $meta,
                'sample'   => true,
            ];
        };

        $push('page_view', 0, ['title' => 'الرئيسية']);
        if ($s % 2 === 0) {
            $sq = $searches[$s % count($searches)];
            $push('search', 18, ['query' => $sq['q'], 'results_count' => $sq['cnt']]);
        }
        if ($s % 3 === 0) {
            $push('category_filter', 25, ['category' => $cats[$s % count($cats)]]);
        }
        if ($s < 31 && !empty($sampleProds)) {
            $p1 = $sampleProds[$s % count($sampleProds)];
            $push('product_view', 40, ['product_id' => (int)$p1['id'], 'product_name' => $p1['name'], 'category' => $p1['category'], 'price' => (float)$p1['price']]);
            if ($s % 4 === 0 && count($sampleProds) > 1) {
                $p2 = $sampleProds[($s + 5) % count($sampleProds)];
                $push('product_view', 70, ['product_id' => (int)$p2['id'], 'product_name' => $p2['name'], 'category' => $p2['category'], 'price' => (float)$p2['price']]);
            }
            if ($s % 5 === 0) $push('chat_open', 55, []);
            if ($s % 5 === 0) $push('chat_message', 68, ['topic' => 'استشارة شراء']);
            if ($s < 18) {
                $push('add_to_cart', 95, ['product_id' => (int)$p1['id'], 'product_name' => $p1['name'], 'qty' => 1, 'value' => (float)$p1['price']]);
                if ($s < 11) {
                    $push('checkout_start', 140, ['cart_total' => (float)$p1['price'], 'items_count' => 1]);
                    if ($s < 7) {
                        $push('purchase', 210, ['order_id' => 'SH-SEED-' . ($s + 1), 'total' => (float)$p1['price'], 'items_count' => 1]);
                    }
                }
            }
        }
        $scroll = [25, 50, 75, 100][$s % 4];
        $dur = 45 + (($s * 29) % 240);
        $push('page_leave', $dur, ['duration_sec' => $dur, 'scroll_pct' => $scroll]);
    }
    usort($events, fn($a, $b) => ($a['ts'] ?? 0) <=> ($b['ts'] ?? 0));
    return $events;
}

function load_analytics_events(): array
{
    $path = DATA_DIR . '/analytics_events.json';
    if (!is_file($path)) {
        $seeded = seed_analytics_events();
        update_json_file('analytics_events.json', function (array &$list) use ($seeded) {
            if (empty($list)) $list = $seeded;
            return true;
        });
        return read_json_file('analytics_events.json', $seeded);
    }
    return read_json_file('analytics_events.json', []);
}

function record_analytics_event(array $in): array
{
    $evName = trim((string)($in['event'] ?? ''));
    if (!in_array($evName, analytics_allowed_events(), true)) {
        throw new InvalidArgumentException('invalid_event');
    }

    $vid = preg_replace('/[^A-Za-z0-9_\-]/', '', substr((string)($in['vid'] ?? ''), 0, 40));
    $sid = preg_replace('/[^A-Za-z0-9_\-]/', '', substr((string)($in['sid'] ?? ''), 0, 40));
    if ($vid === '') $vid = 'v_' . bin2hex(random_bytes(5));
    if ($sid === '') $sid = 's_' . bin2hex(random_bytes(5));

    $pathStr = substr(trim((string)($in['path'] ?? '/')), 0, 120);
    if ($pathStr === '') $pathStr = '/';
    $ref     = classify_referrer((string)($in['referrer'] ?? ''));
    $width   = (int)($in['screen_w'] ?? 0);
    $device  = detect_device_type((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), $width);

    $rawMeta = is_array($in['meta'] ?? null) ? $in['meta'] : [];
    $meta    = [];
    $allowMeta = ['product_id', 'product_name', 'category', 'price', 'query', 'results_count', 'qty', 'value', 'cart_total', 'items_count', 'order_id', 'total', 'duration_sec', 'scroll_pct', 'title', 'topic'];
    foreach ($allowMeta as $k) {
        if (!array_key_exists($k, $rawMeta)) continue;
        $v = $rawMeta[$k];
        if (is_numeric($v)) {
            $meta[$k] = is_float($v + 0) ? round((float)$v, 2) : (int)$v;
        } elseif (is_string($v)) {
            $meta[$k] = u_sub(trim($v), 120);
        }
    }

    $now = time();
    $entry = [
        'id'       => 'ev-' . bin2hex(random_bytes(5)),
        'event'    => $evName,
        'vid'      => $vid,
        'sid'      => $sid,
        'path'     => $pathStr,
        'referrer' => $ref,
        'device'   => $device,
        'ts'       => $now,
        'date'     => date('Y-m-d H:i:s', $now),
        'meta'     => $meta,
        'sample'   => false,
    ];

    // ضمان التهيئة الأولية قبل الإضافة
    load_analytics_events();

    update_json_file('analytics_events.json', function (array &$list) use ($entry) {
        $list[] = $entry;
        if (count($list) > 5000) {
            $list = array_slice($list, -5000);
        }
        return true;
    });

    return $entry;
}

function build_web_analytics(int $days = 0, bool $excludeSample = false): array
{
    $all = load_analytics_events();
    $now = time();
    $todayStr = date('Y-m-d');
    $cutoffTs = $days > 0 ? strtotime($days === 1 ? $todayStr . ' 00:00:00' : '-' . ($days - 1) . ' days 00:00:00') : 0;

    $sampleCount = 0;
    $events = [];
    foreach ($all as $e) {
        if (!empty($e['sample'])) $sampleCount++;
        if ($excludeSample && !empty($e['sample'])) continue;
        $ts = (int)($e['ts'] ?? strtotime((string)($e['date'] ?? '')));
        if ($cutoffTs > 0 && $ts < $cutoffTs) continue;
        $events[] = $e;
    }

    $pageViews = 0;
    $visitors  = [];
    $sessions  = [];
    $activeNow = [];
    $devicesBySess = [];
    $refBySess = [];
    $byDay     = [];
    $byHour    = array_fill(0, 24, 0);

    $funnelSess = [
        'sessions'       => [],
        'product_views'  => [],
        'add_to_cart'    => [],
        'checkout_start' => [],
        'purchase'       => [],
    ];

    $prodStats   = [];
    $searchStats = [];
    $catStats    = [];
    $durations   = [];
    $scrolls     = [];
    $chatCount   = 0;

    foreach ($events as $e) {
        $ev  = (string)($e['event'] ?? '');
        $vid = (string)($e['vid'] ?? '');
        $sid = (string)($e['sid'] ?? '');
        $ts  = (int)($e['ts'] ?? 0);
        $dev = (string)($e['device'] ?? 'desktop');
        $ref = (string)($e['referrer'] ?? 'زيارة مباشرة');
        $m   = is_array($e['meta'] ?? null) ? $e['meta'] : [];

        if ($vid !== '') $visitors[$vid] = true;
        if ($sid !== '') {
            $sessions[$sid] = true;
            $funnelSess['sessions'][$sid] = true;
            if (!isset($devicesBySess[$sid])) $devicesBySess[$sid] = $dev;
            if (!isset($refBySess[$sid])) $refBySess[$sid] = $ref;
            if ($ts >= ($now - 900)) $activeNow[$sid] = true;
        }

        $day = substr((string)($e['date'] ?? ''), 0, 10);
        $hr  = (int)substr((string)($e['date'] ?? ''), 11, 2);
        if ($hr >= 0 && $hr <= 23) $byHour[$hr]++;

        if ($ev === 'page_view') {
            $pageViews++;
            if ($day !== '') {
                if (!isset($byDay[$day])) $byDay[$day] = ['views' => 0, 'sids' => []];
                $byDay[$day]['views']++;
                if ($sid !== '') $byDay[$day]['sids'][$sid] = true;
            }
        } elseif ($ev === 'product_view') {
            if ($sid !== '') $funnelSess['product_views'][$sid] = true;
            $pid = (int)($m['product_id'] ?? 0);
            if ($pid > 0) {
                if (!isset($prodStats[$pid])) {
                    $prodStats[$pid] = ['id' => $pid, 'name' => (string)($m['product_name'] ?? ('منتج #' . $pid)), 'category' => (string)($m['category'] ?? ''), 'views' => 0, 'carts' => 0];
                }
                $prodStats[$pid]['views']++;
            }
        } elseif ($ev === 'add_to_cart') {
            if ($sid !== '') $funnelSess['add_to_cart'][$sid] = true;
            $pid = (int)($m['product_id'] ?? 0);
            if ($pid > 0) {
                if (!isset($prodStats[$pid])) {
                    $prodStats[$pid] = ['id' => $pid, 'name' => (string)($m['product_name'] ?? ('منتج #' . $pid)), 'category' => '', 'views' => 0, 'carts' => 0];
                }
                $prodStats[$pid]['carts']++;
            }
        } elseif ($ev === 'checkout_start') {
            if ($sid !== '') $funnelSess['checkout_start'][$sid] = true;
        } elseif ($ev === 'purchase') {
            if ($sid !== '') $funnelSess['purchase'][$sid] = true;
        } elseif ($ev === 'search') {
            $q = trim((string)($m['query'] ?? ''));
            if ($q !== '') {
                $key = mb_strtolower($q, 'UTF-8');
                if (!isset($searchStats[$key])) $searchStats[$key] = ['query' => $q, 'count' => 0, 'total_results' => 0, 'zero_count' => 0];
                $rc = (int)($m['results_count'] ?? 0);
                $searchStats[$key]['count']++;
                $searchStats[$key]['total_results'] += $rc;
                if ($rc === 0) $searchStats[$key]['zero_count']++;
            }
        } elseif ($ev === 'category_filter') {
            $c = trim((string)($m['category'] ?? ''));
            if ($c !== '' && $c !== 'all') $catStats[$c] = ($catStats[$c] ?? 0) + 1;
        } elseif ($ev === 'chat_open' || $ev === 'chat_message') {
            $chatCount++;
        } elseif ($ev === 'page_leave') {
            $d = (int)($m['duration_sec'] ?? 0);
            if ($d > 0 && $d <= 3600) $durations[] = $d;
            $sc = (int)($m['scroll_pct'] ?? 0);
            if ($sc > 0 && $sc <= 100) $scrolls[] = $sc;
        } elseif ($ev === 'scroll_depth') {
            $sc = (int)($m['scroll_pct'] ?? 0);
            if ($sc > 0 && $sc <= 100) $scrolls[] = $sc;
        }
    }

    $sessCnt = count($sessions);
    $pvSess  = count($funnelSess['product_views']);
    $atcSess = count($funnelSess['add_to_cart']);
    $chkSess = count($funnelSess['checkout_start']);
    $buySess = count($funnelSess['purchase']);

    $convRate    = $sessCnt > 0 ? round(($buySess / $sessCnt) * 100, 1) : 0.0;
    $abandonRate = $atcSess > 0 ? round((max(0, $atcSess - $buySess) / $atcSess) * 100, 1) : 0.0;
    $avgDur      = count($durations) ? (int)round(array_sum($durations) / count($durations)) : 0;
    $avgScroll   = count($scrolls) ? (int)round(array_sum($scrolls) / count($scrolls)) : 0;

    $devCounts = ['mobile' => 0, 'desktop' => 0, 'tablet' => 0];
    foreach ($devicesBySess as $d) {
        if (!isset($devCounts[$d])) $devCounts['desktop']++;
        else $devCounts[$d]++;
    }
    $devTotal = max(1, array_sum($devCounts));
    $devices = [];
    foreach ($devCounts as $k => $v) {
        $devices[$k] = ['count' => $v, 'pct' => round(($v / $devTotal) * 100, 1)];
    }

    $refCounts = [];
    foreach ($refBySess as $r) $refCounts[$r] = ($refCounts[$r] ?? 0) + 1;
    arsort($refCounts);
    $topRefs = [];
    foreach (array_slice($refCounts, 0, 6, true) as $src => $cnt) {
        $topRefs[] = ['source' => $src, 'sessions' => $cnt, 'pct' => $sessCnt ? round(($cnt / $sessCnt) * 100, 1) : 0];
    }

    ksort($byDay);
    $daily = [];
    foreach ($byDay as $d => $row) {
        $daily[] = ['date' => $d, 'views' => $row['views'], 'sessions' => count($row['sids'])];
    }

    $topProducts = array_values($prodStats);
    foreach ($topProducts as &$tp) {
        $tp['view_to_cart_pct'] = $tp['views'] > 0 ? round(($tp['carts'] / $tp['views']) * 100, 1) : 0.0;
    }
    unset($tp);
    usort($topProducts, fn($a, $b) => ($b['views'] <=> $a['views']) ?: ($b['carts'] <=> $a['carts']));
    $topProducts = array_slice($topProducts, 0, 8);

    $topSearches = array_values($searchStats);
    foreach ($topSearches as &$tsRow) {
        $tsRow['avg_results'] = $tsRow['count'] > 0 ? round($tsRow['total_results'] / $tsRow['count'], 1) : 0;
    }
    unset($tsRow);
    usort($topSearches, fn($a, $b) => $b['count'] <=> $a['count']);
    $zeroSearches = array_values(array_filter($topSearches, fn($x) => $x['zero_count'] > 0));

    arsort($catStats);
    $topCats = [];
    foreach (array_slice($catStats, 0, 7, true) as $cn => $cc) {
        $topCats[] = ['category' => $cn, 'count' => $cc];
    }

    $evLabels = [
        'page_view'        => ['👁️', 'زيارة صفحة'],
        'product_view'     => ['🔍', 'مشاهدة منتج'],
        'search'           => ['🔎', 'بحث في المتجر'],
        'category_filter'  => ['🏷️', 'تصفح قسم'],
        'add_to_cart'      => ['🛒', 'إضافة للسلة'],
        'remove_from_cart' => ['🗑️', 'إزالة من السلة'],
        'wishlist_add'     => ['❤️', 'إضافة للمفضلة'],
        'compare_add'      => ['⚖️', 'إضافة للمقارنة'],
        'checkout_start'   => ['💳', 'بدء إتمام الطلب'],
        'purchase'         => ['🎉', 'إتمام شراء'],
        'chat_open'        => ['🤖', 'فتح المساعد الذكي'],
        'chat_message'     => ['💬', 'سؤال للمساعد الذكي'],
        'bundle_add'       => ['🎁', 'إضافة باقة كاملة'],
        'builder_open'     => ['🏠', 'حاسبة تجهيز البيت'],
        'scroll_depth'     => ['📜', 'تمرير الصفحة'],
        'page_leave'       => ['⏱️', 'إنهاء جلسة'],
    ];
    $recentRaw = array_slice(array_reverse($events), 0, 18);
    $recent = [];
    foreach ($recentRaw as $re) {
        $k = (string)($re['event'] ?? '');
        $m = is_array($re['meta'] ?? null) ? $re['meta'] : [];
        [$ico, $lbl] = $evLabels[$k] ?? ['📌', $k];
        $detail = '';
        if (!empty($m['product_name'])) $detail = (string)$m['product_name'];
        elseif (!empty($m['query'])) $detail = '«' . $m['query'] . '» (' . (int)($m['results_count'] ?? 0) . ' نتيجة)';
        elseif (!empty($m['category'])) $detail = 'قسم ' . $m['category'];
        elseif (!empty($m['order_id'])) $detail = 'طلب ' . $m['order_id'];
        elseif (isset($m['duration_sec'])) $detail = $m['duration_sec'] . ' ثانية • تمرير ' . (int)($m['scroll_pct'] ?? 0) . '%';
        elseif (isset($m['scroll_pct'])) $detail = 'وصل ' . $m['scroll_pct'] . '% من الصفحة';
        else $detail = (string)($re['referrer'] ?? '');

        $recent[] = [
            'id'     => (string)($re['id'] ?? ''),
            'event'  => $k,
            'icon'   => $ico,
            'label'  => $lbl,
            'detail' => $detail,
            'device' => (string)($re['device'] ?? 'desktop'),
            'date'   => (string)($re['date'] ?? ''),
            'sample' => !empty($re['sample']),
        ];
    }

    return [
        'summary' => [
            'page_views'           => $pageViews,
            'unique_visitors'      => count($visitors),
            'sessions'             => $sessCnt,
            'active_now'           => count($activeNow),
            'conversion_rate_pct'  => $convRate,
            'cart_abandonment_pct' => $abandonRate,
            'avg_session_sec'      => $avgDur,
            'avg_scroll_pct'       => $avgScroll,
            'chat_interactions'    => $chatCount,
            'total_events'         => count($events),
            'sample_events_count'  => $sampleCount,
        ],
        'funnel' => [
            ['step' => 'الزيارات (جلسات)', 'count' => $sessCnt, 'pct' => 100.0],
            ['step' => 'مشاهدة منتج', 'count' => $pvSess, 'pct' => $sessCnt ? round(($pvSess / $sessCnt) * 100, 1) : 0.0],
            ['step' => 'إضافة للسلة', 'count' => $atcSess, 'pct' => $sessCnt ? round(($atcSess / $sessCnt) * 100, 1) : 0.0],
            ['step' => 'بدء إتمام الطلب', 'count' => $chkSess, 'pct' => $sessCnt ? round(($chkSess / $sessCnt) * 100, 1) : 0.0],
            ['step' => 'إتمام الشراء', 'count' => $buySess, 'pct' => $sessCnt ? round(($buySess / $sessCnt) * 100, 1) : 0.0],
        ],
        'devices'              => $devices,
        'referrers'            => $topRefs,
        'daily'                => $daily,
        'hourly'               => $byHour,
        'top_products'         => $topProducts,
        'top_searches'         => array_slice($topSearches, 0, 8),
        'zero_result_searches' => array_slice($zeroSearches, 0, 6),
        'top_categories'       => $topCats,
        'recent_events'        => $recent,
    ];
}
