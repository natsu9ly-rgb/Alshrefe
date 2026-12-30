<?php
/** لوحة الإدارة والتقارير الحية (RBAC: admin / staff) + الأرباح اليومية والشهرية + التحويلات والانتظار + Excel/PDF + Gemini */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/stats.php';
require __DIR__ . '/includes/analytics.php';

send_security_headers();
start_secure_session();

$error = '';
$csrf  = csrf_token();

if (isset($_GET['logout']) && verify_csrf((string)($_GET['csrf'] ?? ''))) {
    $_SESSION = [];
    session_destroy();
    header('Location: report.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    $lock = login_attempts_status();
    if ($lock['locked']) {
        $error = 'محاولات دخول كثيرة فاشلة. يرجى المحاولة بعد ' . $lock['retry_after'] . ' ثانية.';
    } elseif (!verify_csrf((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'انتهت صلاحية الجلسة، أعد تحميل الصفحة وحاول مجدداً.';
    } else {
        $pass = (string)$_POST['password'];
        $matchedRole = '';
        if (hash_equals(admin_password(), $pass)) $matchedRole = 'admin';
        elseif (hash_equals(staff_password(), $pass)) $matchedRole = 'staff';

        if ($matchedRole !== '') {
            clear_login_failures();
            session_regenerate_id(true);
            $_SESSION['sharif_admin'] = ($matchedRole === 'admin');
            $_SESSION['sharif_role']  = $matchedRole;
            $_SESSION['sharif_csrf']  = bin2hex(random_bytes(32));
            header('Location: report.php');
            exit;
        }
        record_login_failure();
        $error = 'كلمة المرور غير صحيحة';
    }
}

$role    = current_panel_role();
$isLogged = ($role !== '');
$isAdmin  = ($role === 'admin');
$excludeSample = !empty($_GET['real']);
$days = (int)($_GET['days'] ?? 0);
if (!in_array($days, [0, 1, 7, 30], true)) $days = 0;

if ($isLogged) {
    $csrf     = csrf_token();
    $rawStats = build_stats($excludeSample, $days);
    $recs     = rule_recommendations($rawStats, $role);
    $s        = sanitize_stats_for_role($rawStats, $role);
    $feed     = build_live_feed($excludeSample, 15);
    $fp       = data_fingerprint($excludeSample, $days, $role);
    $orders   = array_reverse(load_orders());
    if (!$isAdmin) {
        $orders = array_map(function ($o) {
            unset($o['total_cost'], $o['gross_profit']);
            if (!empty($o['items'])) {
                $o['items'] = array_map(function ($it) { unset($it['cost_price']); return $it; }, $o['items']);
            }
            return $o;
        }, $orders);
    }
    $products    = $isAdmin ? load_products() : public_products();
    $coupons     = load_coupons();
    $reviews     = load_reviews();
    $handoffs     = load_handoffs();
    $stockAlerts  = load_stock_alerts();
    $webAnalytics = build_web_analytics($days, $excludeSample);
    $statuses     = order_statuses();

    $statsBoot = $s;
    unset($statsBoot['catalog']);
    $statsBoot['low_stock_count']    = count($s['low_stock']);
    $statsBoot['out_of_stock_count'] = count($s['out_of_stock']);
    $statsBoot['alert_stock_count']  = count($s['low_stock']) + count($s['out_of_stock']);

    $latestOrder = $orders[0] ?? null;
    $latestRev   = $reviews ? $reviews[count($reviews) - 1] : null;
    $aiInfo      = $isAdmin ? gemini_key_info(true) : ['key' => '', 'source' => 'none', 'masked' => ''];

    $adminBoot = [
        'csrf'            => $csrf,
        'role'            => $role,
        'isAdmin'         => $isAdmin,
        'currency'        => CURRENCY,
        'locale'          => NUMBER_LOCALE,
        'lowStock'        => LOW_STOCK_LIMIT,
        'whatsapp'        => WHATSAPP_PHONE,
        'excludeSample'   => $excludeSample,
        'days'            => $days,
        'fingerprint'     => $fp,
        'serverTime'      => date('H:i:s'),
        'serverDate'      => date('Y-m-d H:i:s'),
        'latestOrderId'   => $latestOrder['id'] ?? '',
        'latestRevId'     => $latestRev['id'] ?? '',
        'latestHandoffId' => $handoffs[0]['id'] ?? '',
        'stats'           => $statsBoot,
        'recommendations' => $recs,
        'feed'            => $feed,
        'orders'          => $orders,
        'products'        => $products,
        'coupons'         => $coupons,
        'handoffs'        => $handoffs,
        'stockAlerts'     => $stockAlerts,
        'webAnalytics'    => $webAnalytics,
        'statuses'        => $statuses,
        'aiEnabled'       => $aiInfo['key'] !== '',
        'ai'              => $isAdmin ? [
            'enabled' => $aiInfo['key'] !== '',
            'source'  => $aiInfo['source'],
            'masked'  => $aiInfo['masked'],
            'model'   => gemini_model(true),
        ] : null,
    ];
}
?><!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>لوحة الإدارة والتقارير الحية | <?= e(SITE_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Amiri:wght@700&family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css">
  <link rel="stylesheet" href="assets/report.css">
</head>
<body class="report-page">

<header class="header">
  <div class="container header-inner">
    <a href="index.php" class="logo">
      <span class="logo-mark">ش</span>
      <span class="logo-text"><strong><?= e(SITE_NAME) ?></strong><small>لوحة الإدارة والتقارير الحية</small></span>
    </a>
    <div class="no-print actions">
      <a class="btn btn-ghost btn-sm" href="index.php">🏠 المتجر</a>
      <button type="button" class="hdr-btn hdr-icon" id="adminThemeBtn" title="الوضع الليلي" aria-label="الوضع الليلي">🌙</button>
      <?php if ($isLogged): ?>
        <a class="btn btn-wa btn-sm" id="exportExcelLink" href="api/admin.php?action=export_excel&amp;csrf=<?= e($csrf) ?>&amp;exclude_sample=<?= $excludeSample ? '1' : '0' ?>&amp;days=<?= (int)$days ?>">📊 تصدير Excel</a>
        <a class="btn btn-navy btn-sm" id="exportCsvLink" href="api/admin.php?action=export_csv&amp;csrf=<?= e($csrf) ?>&amp;exclude_sample=<?= $excludeSample ? '1' : '0' ?>">📥 CSV</a>
        <button type="button" class="btn btn-gold btn-sm" onclick="window.print()">🖨️ PDF</button>
        <a class="btn btn-ghost btn-sm" href="?logout=1&amp;csrf=<?= e($csrf) ?>">خروج</a>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($isLogged): ?>
    <nav class="container admin-tabs no-print" id="adminTabs" aria-label="أقسام الإدارة">
      <button type="button" class="tab-btn active" data-tab="analytics">📡 التقارير الحية</button>
      <button type="button" class="tab-btn" data-tab="behavior">📈 تحليلات الويب والسلوك <b id="tabActiveNow"><?= (int)($webAnalytics['summary']['sessions'] ?? 0) ?></b></button>
      <button type="button" class="tab-btn" data-tab="orders">🧾 الطلبات <b id="tabOrdersCount"><?= count($orders) ?></b></button>
      <button type="button" class="tab-btn" data-tab="products">📦 المنتجات والمخزون <b id="tabProductsCount"><?= count($products) ?></b></button>
      <button type="button" class="tab-btn" data-tab="handoffs">🎧 التحويلات والانتظار <b id="tabHandoffsCount"><?= (int)$s['open_handoffs_count'] + (int)$s['pending_alerts_count'] ?></b></button>
      <?php if ($isAdmin): ?>
        <button type="button" class="tab-btn" data-tab="coupons">🎟️ الكوبونات <b id="tabCouponsCount"><?= count($coupons) ?></b></button>
        <button type="button" class="tab-btn" data-tab="settings">⚙️ الإعدادات و Gemini <span class="ai-dot <?= $aiInfo['key'] !== '' ? 'on' : '' ?>" id="tabAiDot"></span></button>
      <?php endif; ?>
    </nav>
  <?php endif; ?>
</header>

<main class="container">
<?php if (!$isLogged): ?>
  <form method="post" class="login form">
    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
    <h2>🔐 دخول لوحة التحكم (RBAC)</h2>
    <p class="muted">أدخل كلمة مرور <b>المدير</b> أو <b>الموظف</b> للوصول حسب الصلاحيات.</p>
    <label>كلمة المرور<input type="password" name="password" required autofocus autocomplete="current-password"></label>
    <?php if ($error): ?><p class="form-error"><?= e($error) ?></p><?php endif; ?>
    <button class="btn btn-gold btn-block" type="submit">دخول</button>
    <div class="role-hints">
      <small class="muted">👑 <b>المدير (Admin):</b> كل الصلاحيات + الأرباح + الإعدادات (<code>sharif@2026</code>)</small><br>
      <small class="muted">👤 <b>موظف (Staff):</b> الطلبات والمخزون والتحويلات بدون الأرباح (<code>staff@2026</code>)</small>
    </div>
  </form>
<?php else: ?>

  <!-- شريط البث المباشر الحي -->
  <section class="live-bar no-print" id="liveBar" aria-label="شريط التقارير الحية">
    <div class="live-state">
      <span class="live-dot" id="liveDot"></span>
      <strong id="liveStatusText">بث مباشر نشط</strong>
      <span class="role-badge <?= $isAdmin ? 'role-admin' : 'role-staff' ?>"><?= $isAdmin ? '👑 مدير (Admin)' : '👤 موظف (Staff)' ?></span>
      <small class="muted" id="liveClock">آخر تحديث: <?= e(date('H:i:s')) ?></small>
    </div>

    <div class="live-today">
      <span class="live-pill">🔥 مبيعات اليوم: <b id="liveTodayRev"><?= money($s['today_revenue']) ?></b></span>
      <?php if ($isAdmin): ?>
        <span class="live-pill live-pill-profit">📈 ربح اليوم: <b id="liveTodayProfit"><?= money($s['today_profit']) ?></b></span>
      <?php endif; ?>
      <span class="live-pill">🧾 طلبات اليوم: <b id="liveTodayOrders"><?= (int)$s['today_orders'] ?></b></span>
      <span class="live-pill live-pill-warn">⏳ جديد: <b id="livePendingOrders"><?= (int)($s['by_status']['new'] ?? 0) ?></b></span>
    </div>

    <div class="live-controls">
      <select id="liveInterval" class="select select-xs" aria-label="معدل التحديث الحي">
        <option value="3000" selected>كل 3 ثوانٍ</option>
        <option value="5000">كل 5 ثوانٍ</option>
        <option value="10000">كل 10 ثوانٍ</option>
      </select>
      <button type="button" class="btn btn-ghost btn-sm" id="liveToggleBtn">⏸️ إيقاف</button>
      <button type="button" class="btn btn-navy btn-sm" id="liveRefreshBtn">🔄 تحديث</button>
      <button type="button" class="btn btn-ghost btn-sm" id="liveSoundBtn">🔔 صوت</button>
    </div>
  </section>

  <?php if (!$isAdmin): ?>
    <div class="rbac-banner no-print">🔒 أنت مسجل بدور <b>موظف (Staff)</b>: صافي الأرباح والتكاليف وتوصيات Gemini والإعدادات والكوبونات محجوبة بصلاحيات المدير.</div>
  <?php endif; ?>

  <!-- ==================== تبويب 1: التقارير الحية والأرباح ==================== -->
  <div class="tab-pane" id="tab-analytics">
    <section class="report-head">
      <div>
        <h1>📡 تقرير أداء المتجر والأرباح الحي</h1>
        <p class="muted" id="reportMeta">آخر مزامنة: <?= e(date('Y-m-d H:i:s')) ?> — يشمل <?= (int)$s['orders'] ?> طلباً نشطاً</p>
      </div>
      <div class="no-print head-tools">
        <div class="period-pills" id="periodPills" role="group" aria-label="الفترة الزمنية">
          <button type="button" class="fchip <?= $days === 0 ? 'active' : '' ?>" data-days="0">الكل</button>
          <button type="button" class="fchip <?= $days === 1 ? 'active' : '' ?>" data-days="1">اليوم</button>
          <button type="button" class="fchip <?= $days === 7 ? 'active' : '' ?>" data-days="7">7 أيام</button>
          <button type="button" class="fchip <?= $days === 30 ? 'active' : '' ?>" data-days="30">30 يوماً</button>
        </div>
        <button type="button" class="btn btn-ghost btn-sm" id="toggleSampleBtn" <?= $s['sample_count'] < 1 ? 'hidden' : '' ?>>
          <?= $excludeSample ? '📋 عرض الكل' : '✅ إخفاء التجريبية (' . (int)$s['sample_count'] . ')' ?>
        </button>
        <?php if ($isAdmin): ?>
          <button type="button" class="btn btn-danger btn-sm" id="clearSampleBtn" <?= $s['sample_count'] < 1 ? 'hidden' : '' ?>>🗑️ حذف التجريبية</button>
        <?php endif; ?>
      </div>
    </section>

    <section class="kpis" id="kpiGrid">
      <div class="kpi" data-kpi-card="revenue"><span>💰 صافي المبيعات</span><b data-kpi="revenue"><?= money($s['revenue']) ?></b></div>
      <?php if ($isAdmin): ?>
        <div class="kpi kpi-profit" data-kpi-card="profit"><span>📈 إجمالي الأرباح (<i id="profitMarginTxt"><?= $s['profit_margin_pct'] ?>%</i>)</span><b data-kpi="profit"><?= money($s['profit']) ?></b></div>
      <?php endif; ?>
      <div class="kpi" data-kpi-card="orders"><span>🧾 الطلبات النشطة</span><b data-kpi="orders"><?= (int)$s['orders'] ?></b></div>
      <div class="kpi" data-kpi-card="aov"><span>📊 متوسط الطلب</span><b data-kpi="aov"><?= money($s['aov']) ?></b></div>
      <div class="kpi" data-kpi-card="units"><span>📦 القطع المباعة</span><b data-kpi="units"><?= (int)$s['units'] ?></b></div>
      <div class="kpi" data-kpi-card="stock_value"><span>🏬 قيمة المخزون</span><b data-kpi="stock_value"><?= money($s['stock_value']) ?></b></div>
      <div class="kpi <?= ($s['low_stock'] || $s['out_of_stock']) ? 'kpi-alert' : '' ?>" data-kpi-card="alert_stock">
        <span>⚠️ تنبيهات المخزون</span><b data-kpi="alert_stock"><?= count($s['low_stock']) + count($s['out_of_stock']) ?> منتج</b>
      </div>
      <div class="kpi" data-kpi-card="discounts"><span>🎟️ خصومات الكوبونات</span><b data-kpi="discounts"><?= money($s['discounts_total']) ?></b></div>
    </section>

    <section class="status-strip" id="statusStrip">
      <?php foreach ($statuses as $stKey => $stLabel): ?>
        <div class="st-pill st-<?= e($stKey) ?>">
          <span><?= e($stLabel) ?></span>
          <b data-st-count="<?= e($stKey) ?>"><?= (int)($s['by_status'][$stKey] ?? 0) ?></b>
        </div>
      <?php endforeach; ?>
    </section>

    <div class="two-col">
      <section class="panel">
        <div class="panel-mini-head">
          <h3>📈 منحنى المبيعات الحي</h3>
          <small class="muted" id="trendSummary">تحديث فوري مع كل طلب</small>
        </div>
        <div id="liveTrendWrap" class="trend-wrap"></div>
      </section>

      <section class="panel">
        <div class="panel-mini-head">
          <h3>⚡ بث الأحداث المباشر</h3>
          <small class="muted">الطلبات، التحويلات، التقييمات والمخزون</small>
        </div>
        <div id="liveFeed" class="live-feed"></div>
      </section>
    </div>

    <div class="two-col">
      <section class="panel">
        <h3>المبيعات حسب الفئة</h3>
        <div id="catBarsWrap"></div>
      </section>

      <section class="panel">
        <div class="panel-mini-head">
          <h3>المبيعات <?= $isAdmin ? 'والأرباح ' : '' ?>(يومي / شهري)</h3>
          <div class="no-print period-pills" id="chartModePills">
            <button type="button" class="fchip active" data-cmode="daily">يومي</button>
            <button type="button" class="fchip" data-cmode="monthly">شهري</button>
          </div>
        </div>
        <div id="dayBarsWrap"></div>
      </section>
    </div>

    <div class="two-col">
      <section class="panel">
        <h3>🏆 المنتجات الأكثر مبيعاً</h3>
        <div class="table-wrap">
        <table>
          <thead><tr><th>#</th><th>المنتج</th><th>الكمية</th><th>الإيراد</th><?php if ($isAdmin): ?><th>الربح</th><?php endif; ?><th>المخزون</th><th class="no-print">تزويد</th></tr></thead>
          <tbody id="topProductsBody"></tbody>
        </table>
        </div>
      </section>

      <section class="panel">
        <h3>📉 المنتجات الأقل مبيعاً (تحتاج ترويج)</h3>
        <div class="table-wrap">
        <table>
          <thead><tr><th>المنتج</th><th>الفئة</th><th>المبيعات</th><th>المخزون</th></tr></thead>
          <tbody id="leastProductsBody"></tbody>
        </table>
        </div>
      </section>
    </div>

    <section class="panel">
      <h3>💡 التوصيات الذكية (تحليل حي تلقائي)</h3>
      <div class="recs" id="recsContainer"></div>
    </section>

    <?php if ($isAdmin): ?>
    <section class="panel ai-panel">
      <div class="ai-head">
        <h3>🤖 تقرير وتوصيات الذكاء الاصطناعي (Gemini)</h3>
        <div class="no-print" style="display:flex;gap:.45rem;flex-wrap:wrap">
          <button type="button" class="btn btn-ghost btn-sm" id="gotoAiSettingsBtn">⚙️ إعداد المفتاح</button>
          <button type="button" class="btn btn-navy btn-sm" id="aiBtn" <?= $aiInfo['key'] === '' ? 'disabled title="أضف مفتاح Gemini من تبويب الإعدادات"' : '' ?>>✨ توليد التقرير</button>
        </div>
      </div>
      <div id="aiOut" class="ai-out">
        <?= $aiInfo['key'] === ''
            ? '<p class="muted">لتفعيل هذه الميزة اضغط <b>«⚙️ إعداد المفتاح»</b> أعلاه وأدخل مفتاح Google Gemini الخاص بك. التوصيات أعلاه تعمل دائماً بدون مفتاح.</p>'
            : '<p class="muted">اضغط «توليد التقرير» ليقوم الذكاء الاصطناعي (<code>' . e(gemini_model(true)) . '</code>) بتحليل المبيعات والأرباح المحسوبة بالكود وكتابة ملخص تنفيذي وتوصيات عملية.</p>' ?>
      </div>
    </section>
    <?php endif; ?>
  </div>

  <!-- ==================== تبويب 1.5: تحليلات الويب وسلوك المستخدمين ==================== -->
  <div class="tab-pane" id="tab-behavior" hidden>
    <section class="report-head">
      <div>
        <h1>📈 تحليلات الويب وتتبع سلوك المستخدمين</h1>
        <p class="muted">تتبع فوري (First-Party) للزيارات، قمع التحويل، الأجهزة، عبارات البحث، وعمق التصفح — بدون أي أطراف ثالثة</p>
      </div>
      <div class="no-print head-tools">
        <span class="live-pill live-pill-profit">🟢 نشطون الآن (15 دقيقة): <b id="waActiveNow">0</b></span>
        <?php if ($isAdmin): ?>
          <button type="button" class="btn btn-danger btn-sm" id="clearSampleAnalyticsBtn" hidden>🗑️ حذف أحداث التجربة</button>
        <?php endif; ?>
      </div>
    </section>

    <section class="kpis" id="waKpis">
      <div class="kpi"><span>👁️ مشاهدات الصفحات</span><b id="waPageViews">0</b></div>
      <div class="kpi"><span>👥 الزوار الفريدون</span><b id="waVisitors">0</b></div>
      <div class="kpi"><span>🧭 عدد الجلسات</span><b id="waSessions">0</b></div>
      <div class="kpi kpi-profit"><span>🎯 معدل التحويل</span><b id="waConvRate">0%</b></div>
      <div class="kpi kpi-alert"><span>🛒 معدل ترك السلة</span><b id="waAbandonRate">0%</b></div>
      <div class="kpi"><span>⏱️ متوسط مدة الجلسة</span><b id="waAvgDur">0 ث</b></div>
      <div class="kpi"><span>📜 متوسط عمق التمرير</span><b id="waAvgScroll">0%</b></div>
      <div class="kpi"><span>🤖 تفاعلات المساعد الذكي</span><b id="waChatCount">0</b></div>
    </section>

    <div class="two-col">
      <section class="panel">
        <div class="panel-mini-head">
          <h3>🔻 قمع التحويل (Conversion Funnel)</h3>
          <small class="muted">من الزيارة حتى إتمام الطلب</small>
        </div>
        <div id="waFunnelWrap" class="funnel-wrap"></div>
      </section>

      <section class="panel">
        <h3>📱 توزيع الأجهزة ومصادر الزيارات</h3>
        <div id="waDevicesWrap" class="devices-wrap"></div>
        <h4 style="margin:1rem 0 .5rem;font-size:.92rem;color:var(--muted)">🌐 مصادر الزيارات (Referrers)</h4>
        <div id="waReferrersWrap"></div>
      </section>
    </div>

    <div class="two-col">
      <section class="panel">
        <h3>📅 حركة الزيارات اليومية</h3>
        <div id="waDailyWrap"></div>
      </section>

      <section class="panel">
        <div class="panel-mini-head">
          <h3>🕒 ساعات الذروة (خريطة النشاط خلال 24 ساعة)</h3>
          <small class="muted">الأكثر تفاعلاً بالأصفر الذهبي</small>
        </div>
        <div id="waHourlyWrap" class="hourly-grid"></div>
      </section>
    </div>

    <div class="two-col">
      <section class="panel">
        <h3>🔥 أكثر المنتجات مشاهدةً وتحويلها للسلة</h3>
        <div class="table-wrap">
          <table>
            <thead><tr><th>المنتج</th><th>المشاهدات</th><th>إضافة للسلة</th><th>نسبة التحويل</th></tr></thead>
            <tbody id="waTopProductsBody"></tbody>
          </table>
        </div>
      </section>

      <section class="panel">
        <h3>🔎 عبارات البحث وفرص الطلب غير المتوفر</h3>
        <div class="table-wrap">
          <table>
            <thead><tr><th>عبارة البحث</th><th>التكرار</th><th>متوسط النتائج</th></tr></thead>
            <tbody id="waSearchesBody"></tbody>
          </table>
        </div>
        <div id="waZeroSearchBox" class="zero-search-box" hidden></div>
      </section>
    </div>

    <div class="two-col">
      <section class="panel">
        <h3>🏷️ أكثر الأقسام تصفّحاً</h3>
        <div id="waTopCatsWrap"></div>
      </section>

      <section class="panel">
        <div class="panel-mini-head">
          <h3>⚡ سجل سلوك الزوار المباشر</h3>
          <small class="muted">يتحدّث تلقائياً مع كل تفاعل في المتجر</small>
        </div>
        <div id="waRecentEvents" class="live-feed"></div>
      </section>
    </div>
  </div>

  <!-- ==================== تبويب 2: إدارة الطلبات ==================== -->
  <div class="tab-pane" id="tab-orders" hidden>
    <section class="panel">
      <div class="panel-toolbar">
        <h3>🧾 إدارة الطلبات (تتحدّث تلقائياً)</h3>
        <div class="toolbar-controls">
          <input type="search" id="orderSearch" class="input-sm" placeholder="بحث برقم الطلب، العميل، الهاتف…">
          <select id="orderStatusFilter" class="select">
            <option value="all">جميع الحالات</option>
            <?php foreach ($statuses as $k => $lbl): ?>
              <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>رقم الطلب</th><th>التاريخ</th><th>العميل</th><th>المنتجات</th><th>الإجمالي</th><th>الحالة</th><th>إجراءات</th></tr></thead>
          <tbody id="ordersTableBody"></tbody>
        </table>
      </div>
    </section>
  </div>

  <!-- ==================== تبويب 3: المنتجات والمخزون ==================== -->
  <div class="tab-pane" id="tab-products" hidden>
    <section class="panel">
      <div class="panel-toolbar">
        <h3>📦 إدارة المنتجات والمخزون</h3>
        <div class="toolbar-controls">
          <input type="search" id="prodSearch" class="input-sm" placeholder="بحث باسم المنتج أو الفئة…">
          <label class="inline-check"><input type="checkbox" id="prodLowOnly"> مخزون منخفض فقط</label>
          <?php if ($isAdmin): ?>
            <button type="button" class="btn btn-gold btn-sm" id="addProductBtn">➕ إضافة منتج</button>
          <?php endif; ?>
        </div>
      </div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>المنتج</th><th>الفئة</th><th>السعر</th><?php if ($isAdmin): ?><th>التكلفة</th><?php endif; ?><th>المخزون</th><th>التقييم</th><th>تزويد</th><?php if ($isAdmin): ?><th>إجراءات</th><?php endif; ?></tr></thead>
          <tbody id="productsTableBody"></tbody>
        </table>
      </div>
    </section>
  </div>

  <!-- ==================== تبويب 4: التحويلات وقائمة انتظار المخزون ==================== -->
  <div class="tab-pane" id="tab-handoffs" hidden>
    <div class="two-col">
      <section class="panel">
        <h3>🎧 تذاكر التحويل من الشات بوت للموظفين</h3>
        <div id="handoffsList" class="handoffs-list"></div>
      </section>
      <section class="panel">
        <h3>🔔 قائمة انتظار «أخبرني عند التوفر»</h3>
        <div id="stockAlertsList" class="handoffs-list"></div>
      </section>
    </div>
  </div>

  <?php if ($isAdmin): ?>
  <!-- ==================== تبويب 5: الكوبونات (للمدير فقط) ==================== -->
  <div class="tab-pane" id="tab-coupons" hidden>
    <div class="two-col">
      <section class="panel">
        <h3>➕ إضافة / تحديث كود خصم</h3>
        <form id="couponAdminForm" class="form">
          <div class="form-row">
            <label>كود الخصم (إنجليزي)<input name="code" required pattern="[A-Za-z0-9_\-]{3,20}" placeholder="مثال: EID20" dir="ltr"></label>
            <label>نوع الخصم
              <select name="type">
                <option value="percent">نسبة مئوية (%)</option>
                <option value="fixed">مبلغ ثابت (<?= e(CURRENCY) ?>)</option>
              </select>
            </label>
          </div>
          <div class="form-row">
            <label>قيمة الخصم<input name="value" type="number" step="0.5" min="1" required placeholder="10"></label>
            <label>الحد الأدنى للطلب (<?= e(CURRENCY) ?>)<input name="min_order" type="number" step="1" min="0" value="0"></label>
          </div>
          <div class="form-row">
            <label>أقصى خصم (0 = بدون حد)<input name="max_discount" type="number" step="1" min="0" value="0"></label>
            <label>وصف مختصر<input name="label" maxlength="100" placeholder="خصم العيد للطلبات فوق 100 د.ل"></label>
          </div>
          <button type="submit" class="btn btn-gold">💾 حفظ كود الخصم</button>
        </form>
      </section>

      <section class="panel">
        <h3>🎟️ الأكواد الحالية</h3>
        <div class="table-wrap">
          <table>
            <thead><tr><th>الكود</th><th>الخصم</th><th>الاستخدام</th><th>الحالة</th><th>حذف</th></tr></thead>
            <tbody id="couponsTableBody"></tbody>
          </table>
        </div>
      </section>
    </div>
  </div>

  <!-- ==================== تبويب 6: الإعدادات و Gemini (للمدير فقط) ==================== -->
  <div class="tab-pane" id="tab-settings" hidden>
    <div class="two-col">
      <section class="panel ai-panel">
        <div class="panel-mini-head">
          <h3>🤖 إعدادات Google Gemini</h3>
          <span class="status" id="aiStatusBadge"></span>
        </div>
        <p class="muted" id="aiSourceNote" style="margin-bottom:.9rem"></p>

        <form id="aiSettingsForm" class="form">
          <label>مفتاح Gemini API
            <div class="secret-wrap">
              <input type="password" name="api_key" id="geminiKeyInput" autocomplete="off" dir="ltr" placeholder="AIzaSy... (اتركه فارغاً للإبقاء على المفتاح المحفوظ)">
              <button type="button" class="btn btn-ghost btn-sm" id="toggleKeyVis" title="إظهار / إخفاء">👁️</button>
            </div>
          </label>
          <label>نموذج الذكاء الاصطناعي (Model)
            <select name="model" id="geminiModelSelect">
              <option value="gemini-2.5-flash">gemini-2.5-flash (مُوصى به — سريع وذكي)</option>
              <option value="gemini-2.5-flash-lite">gemini-2.5-flash-lite (الأسرع والأخف)</option>
              <option value="gemini-2.5-pro">gemini-2.5-pro (تحليل أعمق)</option>
              <option value="gemini-2.0-flash">gemini-2.0-flash (بديل مستقر)</option>
            </select>
          </label>
          <div class="settings-actions">
            <button type="submit" class="btn btn-gold">💾 حفظ المفتاح والنموذج</button>
            <button type="button" class="btn btn-navy" id="testGeminiBtn">🧪 اختبار الاتصال الآن</button>
            <button type="button" class="btn btn-danger btn-sm" id="clearGeminiBtn" hidden>🗑️ إزالة المفتاح</button>
          </div>
          <div id="aiTestResult" class="ai-test-box" hidden></div>
        </form>

        <div class="ai-help-box">
          <b>كيف أحصل على مفتاح مجاني؟</b>
          <p class="muted">1) افتح <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">Google AI Studio</a> وسجّل الدخول بحساب Google.<br>2) اضغط <b>Create API key</b> وانسخه ثم الصقه هنا واضغط <b>حفظ</b>.</p>
          <small class="muted">🔒 يُحفظ المفتاح بأمان داخل <code>data/.settings.json</code> المحمي عن المتصفح ولا يُرسل أبداً لزوار المتجر.</small>
        </div>
      </section>

      <section class="panel">
        <h3>🏪 إعدادات المتجر والواتساب</h3>
        <p class="muted" style="margin-bottom:.9rem">تعديل رقم التواصل، واتساب الطلبات، رسوم الشحن، وحد تنبيه المخزون فورياً.</p>
        <form id="storeSettingsForm" class="form">
          <div class="form-row">
            <label>هاتف خدمة العملاء<input name="site_phone" required pattern="\+?[0-9\s\-]{8,20}" dir="ltr" value="<?= e(SITE_PHONE) ?>"></label>
            <label>رقم واتساب (بالمفتاح بدون +)<input name="whatsapp_phone" required pattern="[0-9]{8,16}" dir="ltr" value="<?= e(WHATSAPP_PHONE) ?>"></label>
          </div>
          <div class="form-row">
            <label>حد الشحن المجاني (<?= e(CURRENCY) ?>)<input name="free_shipping_min" type="number" step="1" min="0" max="50000" required value="<?= (float)FREE_SHIPPING_MIN ?>"></label>
            <label>رسوم الشحن (<?= e(CURRENCY) ?>)<input name="shipping_fee" type="number" step="1" min="0" max="1000" required value="<?= (float)SHIPPING_FEE ?>"></label>
          </div>
          <label>حد التنبيه بانخفاض المخزون (عدد القطع)<input name="low_stock_limit" type="number" step="1" min="1" max="500" required value="<?= (int)LOW_STOCK_LIMIT ?>"></label>
          <button type="submit" class="btn btn-gold">💾 حفظ إعدادات المتجر</button>
        </form>
      </section>
    </div>
  </div>
  <?php endif; ?>

  <!-- نافذة تفاصيل الطلب -->
  <div class="modal" id="orderDetailModal" hidden role="dialog" aria-modal="true">
    <div class="modal-box">
      <button type="button" class="icon-btn modal-close" data-admin-close>✕</button>
      <h3>🧾 تفاصيل الطلب</h3>
      <div id="orderDetailBody"></div>
    </div>
  </div>

  <?php if ($isAdmin): ?>
  <!-- نافذة إضافة / تعديل منتج -->
  <div class="modal" id="adminProductModal" hidden role="dialog" aria-modal="true">
    <div class="modal-box">
      <button type="button" class="icon-btn modal-close" data-admin-close>✕</button>
      <h3 id="prodModalTitle">➕ منتج جديد</h3>
      <form id="adminProductForm" class="form">
        <input type="hidden" name="id" value="0">
        <div class="form-row">
          <label>اسم المنتج<input name="name" required minlength="2" maxlength="120"></label>
          <label>الأيقونة (Emoji)<input name="emoji" value="📦" maxlength="6"></label>
        </div>
        <div class="form-row">
          <label>الفئة
            <input name="category" list="catSuggestions" required maxlength="60">
            <datalist id="catSuggestions">
              <option value="مطبخ"></option><option value="أجهزة كهربائية"></option><option value="تنظيف"></option>
              <option value="مفروشات"></option><option value="إضاءة"></option><option value="ديكور"></option><option value="تنظيم وتخزين"></option>
            </datalist>
          </label>
          <label>المخزون<input name="stock" type="number" min="0" max="9999" required value="10"></label>
        </div>
        <div class="form-row">
          <label>سعر البيع (<?= e(CURRENCY) ?>)<input name="price" type="number" step="0.5" min="1" required></label>
          <label>سعر التكلفة (للأرباح)<input name="cost_price" type="number" step="0.5" min="0" placeholder="لحساب صافي الربح"></label>
        </div>
        <div class="form-row">
          <label>السعر قبل الخصم (اختياري)<input name="old_price" type="number" step="0.5" min="0" placeholder="اتركه فارغاً بدون خصم"></label>
          <label>الوسوم (افصل بفاصلة)<input name="tags" placeholder="طبخ، هدية، تجهيز عروسة"></label>
        </div>
        <div class="img-upload-box">
          <div class="img-preview" id="prodImgPreview"><span>📦</span></div>
          <div class="img-upload-fields">
            <label>رفع صورة واقعية للمنتج (JPG / PNG / WebP)
              <input type="file" id="prodImgFile" accept="image/jpeg,image/png,image/webp">
            </label>
            <label>مسار أو رابط الصورة
              <input name="image" id="prodImgUrl" dir="ltr" maxlength="255" placeholder="assets/img/products/p1.jpg">
            </label>
            <small class="muted" id="prodImgStatus">اختر صورة من جهازك لرفعها تلقائياً على الخادم</small>
          </div>
        </div>
        <label>الوصف<textarea name="description" required minlength="5" maxlength="500" rows="3"></textarea></label>
        <p class="form-error" id="prodFormError" hidden></p>
        <button type="submit" class="btn btn-gold btn-block">💾 حفظ المنتج</button>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <div class="toast" id="toast" role="status" aria-live="polite"></div>

<?php endif; ?>
</main>

<?php if ($isLogged): ?>
<script>window.SHARIF_ADMIN = <?= json_encode($adminBoot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="assets/admin.js"></script>
<script src="assets/ux-mobile.js"></script>
<?php else: ?>
<script>
(() => {
  const saved = (() => { try { return JSON.parse(localStorage.getItem('sharif_theme')); } catch { return null; } })();
  if (saved === 'dark') document.documentElement.dataset.theme = 'dark';
  const btn = document.getElementById('adminThemeBtn');
  if (btn) {
    btn.textContent = document.documentElement.dataset.theme === 'dark' ? '☀️' : '🌙';
    btn.addEventListener('click', () => {
      const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
      document.documentElement.dataset.theme = next;
      btn.textContent = next === 'dark' ? '☀️' : '🌙';
      try { localStorage.setItem('sharif_theme', JSON.stringify(next)); } catch {}
    });
  }
})();
</script>
<?php endif; ?>
</body>
</html>
