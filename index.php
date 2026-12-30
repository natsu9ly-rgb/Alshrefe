<?php
require __DIR__ . '/includes/bootstrap.php';
send_security_headers();

$products = public_products();
$publicCoupons = array_map(fn($c) => [
    'code'         => $c['code'],
    'type'         => $c['type'],
    'value'        => (float)$c['value'],
    'min_order'    => (float)($c['min_order'] ?? 0),
    'max_discount' => (float)($c['max_discount'] ?? 0),
    'label'        => (string)($c['label'] ?? ''),
], active_coupons());

$boot = [
    'products'  => $products,
    'coupons'   => $publicCoupons,
    'reviews'   => reviews_grouped_by_product(),
    'currency'  => CURRENCY,
    'locale'    => NUMBER_LOCALE,
    'freeShip'  => FREE_SHIPPING_MIN,
    'shipFee'   => SHIPPING_FEE,
    'maxQty'    => MAX_ITEM_QTY,
    'lowStock'  => LOW_STOCK_LIMIT,
    'phone'     => SITE_PHONE,
    'whatsapp'  => WHATSAPP_PHONE,
    'aiEnabled' => gemini_key() !== '',
];
$topCoupon = $publicCoupons[0] ?? null;
?><!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= e(SITE_NAME . ' ' . SITE_TAGLINE) ?> | تسوق ذكي بالذكاء الاصطناعي</title>
  <meta name="description" content="متجر الشريف للمواد والأدوات المنزلية: مطبخ، أجهزة كهربائية، تنظيف، مفروشات وديكور مع مساعد تسوق ذكي وأكواد خصم وتوصيل سريع.">
  <meta name="theme-color" content="#1e352a">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Amiri:wght@700&family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css">
</head>
<body class="page-store">

<div class="topbar">
  <span>🚚 شحن مجاني للطلبات فوق <?= money(FREE_SHIPPING_MIN) ?> • الدفع عند الاستلام • استبدال خلال 14 يوماً</span>
  <?php if ($topCoupon): ?>
    <button type="button" class="topbar-coupon" data-copy-coupon="<?= e($topCoupon['code']) ?>" title="اضغط لنسخ كود الخصم">
      🎟️ استخدم كود <b><?= e($topCoupon['code']) ?></b> — <?= e($topCoupon['label']) ?>
    </button>
  <?php endif; ?>
</div>

<header class="header">
  <div class="container header-inner header-editorial">
    <form class="search" id="searchForm" role="search">
      <input id="searchInput" type="search" placeholder="ابحث بذكاء… خلاط تحت 200 د.ل أو طقم عروسة" autocomplete="off">
      <button type="button" class="search-clear" id="searchClear" hidden aria-label="مسح البحث">✕</button>
      <span class="ai-badge" title="بحث ذكي يفهم اللغة العربية والميزانية">✦ AI</span>
    </form>

    <a href="#top" class="logo logo-centered" id="logoHome" aria-label="<?= e(SITE_NAME) ?>">
      <span class="logo-ornament" aria-hidden="true">✦</span>
      <span class="logo-text"><strong><?= e(SITE_NAME) ?></strong><small><?= e(SITE_TAGLINE) ?></small></span>
      <span class="logo-ornament" aria-hidden="true">✦</span>
    </a>

    <div class="header-actions">
      <button type="button" class="hdr-btn" id="roomBuilderBtn" title="حاسبة تجهيز البيت والعروسة">
        🏠 <span>جهّز بيتك</span>
      </button>
      <button type="button" class="hdr-btn" id="trackBtn" title="تتبع طلبك" aria-label="تتبع الطلب">
        📦 <span>تتبع</span>
      </button>
      <button type="button" class="hdr-btn" id="wishBtn" title="المفضلة" aria-label="قائمة المفضلة">
        ❤️ <b id="wishCount">0</b>
      </button>
      <button type="button" class="hdr-btn hdr-icon" id="themeBtn" title="تبديل الوضع الليلي" aria-label="تبديل الوضع الليلي">
        🌙
      </button>
      <button type="button" class="cart-btn" id="cartBtn" aria-label="السلة">
        🛍️ <span>حقيبة التسوق</span> <b id="cartCount">0</b>
      </button>
    </div>
  </div>
  <nav class="container cats" id="cats" aria-label="الفئات"></nav>
</header>

<main id="top">
  <section class="hero">
    <div class="container hero-inner">
      <div class="hero-copy">
        <span class="pill">✦ دار الشريف للأثاث والمستلزمات المنزلية — إصدار 2026</span>
        <h1>دفء البيت العربي… <span>بتفاصيل منتقاة</span></h1>
        <p>تشكيلة منزلية مختارة بعناية من أواني المطبخ، المفروشات القطنية، الإضاءة الهادئة والديكور، مع مستشار ذكي يجهّز منزلك بأعلى ذوق وبميزانيتك.</p>
        <div class="hero-actions">
          <a href="#shop" class="btn btn-gold">استكشف التشكيلة (42)</a>
          <button type="button" class="btn btn-navy" data-open-builder>🏠 صمّم باقة بيتك</button>
          <button type="button" class="btn btn-ghost" data-open-chat>✦ مستشار الديكور الذكي</button>
        </div>
        <div class="hero-prompts">
          <small>اسأل مستشار الدار:</small>
          <button type="button" data-quick-ask="جهّز لي مطبخ بميزانية 500 دينار">تجهيز مطبخ بـ 500 د.ل</button>
          <button type="button" data-quick-ask="اقترح هدية لعروسة">هدايا العروسة</button>
          <button type="button" data-quick-ask="عندكم كود خصم؟">أكواد التوفير</button>
        </div>
      </div>
      <div class="hero-collage" aria-hidden="true">
        <figure class="collage-arch">
          <img src="assets/img/products/p13.jpg" alt="أباجورة خشبية كلاسيك" loading="eager">
          <figcaption>إضاءة وديكور هادئ</figcaption>
        </figure>
        <div class="collage-stack">
          <figure class="collage-card">
            <img src="assets/img/products/p1.jpg" alt="طقم حلل جرانيت" loading="eager">
            <figcaption>مطبخ فاخر</figcaption>
          </figure>
          <figure class="collage-card">
            <img src="assets/img/products/p10.jpg" alt="مفروشات قطن مصري" loading="eager">
            <figcaption>قطن مصري 100%</figcaption>
          </figure>
        </div>
      </div>
    </div>
    <div class="container features">
      <div><b>✦</b><span>مستشار ديكور وتسوق ذكي</span></div>
      <div><b>🚚</b><span>توصيل لكل المدن خلال 2–5 أيام</span></div>
      <div><b>💵</b><span>دفع نقدي عند الاستلام</span></div>
      <div><b>🛡️</b><span>ضمان استبدال خلال 14 يوماً</span></div>
    </div>
  </section>

  <section class="container section" id="flashDeals">
    <div class="flash-box">
      <div class="flash-head">
        <div>
          <h2>🔥 عروض الفلاش اليومية</h2>
          <p class="muted">خصومات حقيقية لفترة محدودة على أبرز الأدوات المنزلية والأجهزة</p>
        </div>
        <div class="flash-timer" id="flashClock" dir="ltr">00:00:00</div>
      </div>
      <div class="flash-grid" id="flashGrid"></div>
    </div>
  </section>

  <section class="container section" id="recommended">
    <div class="section-head">
      <div>
        <h2>✨ مقترح لك</h2>
        <p class="muted" id="recoReason">توصيات بالذكاء الاصطناعي</p>
      </div>
    </div>
    <div class="grid grid-4" id="recoGrid"></div>
  </section>

  <section class="container section" id="bundles">
    <div class="section-head">
      <div>
        <h2>🎁 باقات موفّرة «يُشترى معاً»</h2>
        <p class="muted">مجموعات منزلية جاهزة تم اختيارها بذكاء لتكمل احتياجات بيتك في ضغطة واحدة</p>
      </div>
    </div>
    <div class="bundles-grid" id="bundlesGrid"></div>
  </section>

  <section class="container section" id="shop">
    <div class="section-head">
      <div>
        <h2 id="shopTitle">جميع المنتجات</h2>
        <p class="muted" id="resultCount"></p>
      </div>
      <div class="shop-controls">
        <select id="sortSelect" class="select" aria-label="ترتيب المنتجات">
          <option value="featured">الأكثر صلة</option>
          <option value="price-asc">السعر: من الأقل</option>
          <option value="price-desc">السعر: من الأعلى</option>
          <option value="rating">الأعلى تقييماً</option>
          <option value="discount">أكبر خصم</option>
        </select>
      </div>
    </div>

    <div class="filter-bar" id="filterBar">
      <div class="filter-pills">
        <button type="button" class="fchip" data-filter="sale">🔥 عروض وخصومات</button>
        <button type="button" class="fchip" data-filter="inStock">✅ متوفر فقط</button>
        <button type="button" class="fchip" data-filter="topRated">⭐ تقييم +4.5</button>
        <button type="button" class="fchip" data-filter="wishOnly">❤️ المفضلة</button>
      </div>
      <div class="price-filter">
        <label>السعر:
          <input type="number" id="minPrice" min="0" step="5" placeholder="من" aria-label="السعر من">
          <span>–</span>
          <input type="number" id="maxPrice" min="0" step="5" placeholder="إلى" aria-label="السعر إلى">
        </label>
        <button type="button" class="btn btn-ghost btn-sm" id="resetFilters" hidden>↺ إعادة ضبط</button>
      </div>
    </div>

    <div class="grid" id="productGrid"></div>
    <div class="empty" id="emptyState" hidden>
      <p>😕 لم نجد منتجات مطابقة لخيارات البحث الحالية.</p>
      <div class="empty-actions">
        <button type="button" class="btn btn-navy" id="emptyReset">عرض جميع المنتجات</button>
        <button type="button" class="btn btn-ghost" data-open-chat>🤖 اسأل المساعد الذكي</button>
      </div>
    </div>
  </section>
</main>

<footer class="footer">
  <div class="container footer-inner">
    <div>
      <div class="logo"><span class="logo-mark">ش</span><span class="logo-text"><strong><?= e(SITE_NAME) ?></strong><small><?= e(SITE_TAGLINE) ?></small></span></div>
      <p>جودة تليق ببيتك منذ اليوم الأول — تجربة تسوق ذكية وموثوقة في كل أنحاء ليبيا.</p>
    </div>
    <div>
      <h4>تواصل معنا</h4>
      <p>📞 <a href="tel:<?= e(SITE_PHONE) ?>"><?= e(SITE_PHONE) ?></a></p>
      <p>🕘 يومياً 9 ص – 11 م</p>
      <p>🚚 شحن مجاني فوق <?= money(FREE_SHIPPING_MIN) ?></p>
    </div>
    <div>
      <h4>روابط سريعة</h4>
      <p><a href="#shop">المتجر</a></p>
      <p><a href="#bundles">الباقات الموفّرة</a></p>
      <p><a href="#track" id="footerTrack">تتبع طلبك</a></p>
      <p><a href="report.php">لوحة الإدارة والتقارير</a></p>
    </div>
  </div>
  <p class="copy">© <?= date('Y') ?> <?= e(SITE_NAME) ?> — جميع الحقوق محفوظة</p>
</footer>

<!-- شريط المقارنة العائم -->
<div class="compare-bar" id="compareBar" hidden>
  <div class="compare-items" id="compareBarItems"></div>
  <div class="compare-actions">
    <button type="button" class="btn btn-gold btn-sm" id="openCompareBtn">⚖️ قارن الآن (<span id="compareCount">0</span>)</button>
    <button type="button" class="icon-btn" id="clearCompareBtn" title="إلغاء المقارنة">✕</button>
  </div>
</div>

<!-- الغطاء الخلفي -->
<div class="overlay" id="overlay" hidden></div>

<!-- درج السلة -->
<aside class="drawer" id="cartDrawer" aria-label="سلة التسوق" aria-hidden="true">
  <div class="drawer-head">
    <h3>🛒 سلة التسوق</h3>
    <button type="button" class="icon-btn" data-close aria-label="إغلاق">✕</button>
  </div>
  <div class="ship-progress" id="shipProgress"></div>
  <div class="drawer-body" id="cartItems"></div>
  <div class="drawer-coupon" id="cartCouponBox" hidden>
    <form id="couponForm" class="coupon-row">
      <input id="couponInput" placeholder="أدخل كود الخصم (مثال: SHARIF10)" maxlength="20" autocomplete="off">
      <button type="submit" class="btn btn-navy btn-sm">تطبيق</button>
    </form>
    <div id="couponFeedback" class="coupon-feedback"></div>
  </div>
  <div class="drawer-upsell" id="cartUpsell"></div>
  <div class="drawer-foot" id="cartFoot"></div>
</aside>

<!-- درج المفضلة -->
<aside class="drawer" id="wishDrawer" aria-label="قائمة المفضلة" aria-hidden="true">
  <div class="drawer-head">
    <h3>❤️ المنتجات المفضلة</h3>
    <button type="button" class="icon-btn" data-close aria-label="إغلاق">✕</button>
  </div>
  <div class="drawer-body" id="wishItems"></div>
  <div class="drawer-foot" id="wishFoot"></div>
</aside>

<!-- نافذة تفاصيل المنتج -->
<div class="modal" id="productModal" hidden role="dialog" aria-modal="true" aria-label="تفاصيل المنتج">
  <div class="modal-box modal-lg">
    <button type="button" class="icon-btn modal-close" data-close aria-label="إغلاق">✕</button>
    <div id="productModalBody"></div>
  </div>
</div>

<!-- نافذة مقارنة المنتجات -->
<div class="modal" id="compareModal" hidden role="dialog" aria-modal="true" aria-label="مقارنة المنتجات">
  <div class="modal-box modal-lg">
    <button type="button" class="icon-btn modal-close" data-close aria-label="إغلاق">✕</button>
    <h3>⚖️ مقارنة المنتجات</h3>
    <div id="compareModalBody" class="table-wrap"></div>
  </div>
</div>

<!-- نافذة تتبع الطلب -->
<div class="modal" id="trackModal" hidden role="dialog" aria-modal="true" aria-label="تتبع الطلب">
  <div class="modal-box">
    <button type="button" class="icon-btn modal-close" data-close aria-label="إغلاق">✕</button>
    <h3>📦 تتبع حالة طلبك</h3>
    <p class="muted">أدخل رقم الطلب ورقم الهاتف (أو آخر 4 أرقام منه) لمعرفة حالة التوصيل.</p>
    <div id="recentOrdersBox" class="recent-orders" hidden></div>
    <form id="trackForm" class="form" style="margin-top:.8rem">
      <label>رقم الطلب<input name="order_id" id="trackOrderId" required placeholder="مثال: SH-261224-Z7A8B" dir="ltr"></label>
      <label>رقم الهاتف (أو آخر 4 أرقام)<input name="phone" id="trackPhone" required inputmode="tel" placeholder="مثال: 0910000000 أو 0000" dir="ltr"></label>
      <p class="form-error" id="trackError" hidden></p>
      <button type="submit" class="btn btn-gold btn-block">🔍 عرض حالة الطلب</button>
    </form>
    <div id="trackResult" class="track-result" hidden></div>
  </div>
</div>

<!-- نافذة إتمام الطلب -->
<div class="modal" id="checkoutModal" hidden role="dialog" aria-modal="true" aria-label="إتمام الطلب">
  <div class="modal-box">
    <button type="button" class="icon-btn modal-close" data-close aria-label="إغلاق">✕</button>
    <div id="checkoutFormView">
      <h3>إتمام الطلب</h3>
      <form id="checkoutForm" class="form">
        <label>الاسم بالكامل<input name="name" required minlength="3" maxlength="80" autocomplete="name"></label>
        <div class="form-row">
          <label>رقم الهاتف<input name="phone" required inputmode="tel" pattern="\+?[0-9\s\-]{8,20}" autocomplete="tel" placeholder="09XXXXXXXX" dir="ltr"></label>
          <label>المدينة
            <input name="city" list="libyaCities" maxlength="60" placeholder="مثال: طرابلس" required>
            <datalist id="libyaCities">
              <option value="طرابلس"></option><option value="بنغازي"></option><option value="مصراتة"></option>
              <option value="الزاوية"></option><option value="البيضاء"></option><option value="سبها"></option>
              <option value="الخمس"></option><option value="زليتن"></option><option value="طبرق"></option>
              <option value="سرت"></option><option value="درنة"></option><option value="غريان"></option>
            </datalist>
          </label>
        </div>
        <label>العنوان بالتفصيل<textarea name="address" required minlength="5" maxlength="300" rows="2" placeholder="الحي، الشارع، أقرب نقطة دالة"></textarea></label>
        <label>ملاحظات (اختياري)<input name="notes" maxlength="500" placeholder="وقت التوصيل المفضل أو أي ملاحظة"></label>
        <div class="pay-methods" role="radiogroup" aria-label="طريقة الدفع">
          <label class="pay-opt"><input type="radio" name="payment_method" value="cod" checked><span>💵 نقداً عند الاستلام</span></label>
          <label class="pay-opt"><input type="radio" name="payment_method" value="online"><span>💳 دفع إلكتروني مشفّر</span></label>
          <label class="pay-opt"><input type="radio" name="payment_method" value="installment"><span>📅 طلب تقسيط</span></label>
        </div>
        <div class="pay-note" id="paySecurityNote">💵 الدفع نقداً عند الاستلام • ضمان استبدال 14 يوماً • لا نخزّن بيانات البطاقات</div>
        <div id="checkoutSummary" class="summary"></div>
        <p class="form-error" id="checkoutError" hidden></p>
        <button class="btn btn-gold btn-block" type="submit">تأكيد الطلب</button>
      </form>
    </div>
    <div id="checkoutSuccessView" hidden></div>
  </div>
</div>

<!-- نافذة حاسبة تجهيز البيت / العروسة -->
<div class="modal" id="roomBuilderModal" hidden role="dialog" aria-modal="true" aria-label="جهز بيتك بميزانيتك">
  <div class="modal-box modal-lg">
    <button type="button" class="icon-btn modal-close" data-close aria-label="إغلاق">✕</button>
    <h3>🏠 حاسبة تجهيز البيت / العروسة بميزانيتك</h3>
    <p class="muted">اختر الأقسام التي تحتاجها وحدد ميزانيتك، وسيقوم الذكاء الاصطناعي بتجميع أفضل باقة متوفرة في المخزون تلقائياً.</p>
    <div class="builder-controls">
      <div class="builder-cats" id="builderCats"></div>
      <label class="builder-slider">
        <span>الميزانية المستهدفة: <b id="builderBudgetVal">600 د.ل</b></span>
        <input type="range" id="builderBudget" min="150" max="2000" step="50" value="600">
      </label>
    </div>
    <div id="builderResult" class="builder-result"></div>
  </div>
</div>

<!-- المساعد الذكي -->
<button type="button" class="chat-fab" id="chatFab" data-open-chat>🤖 <span>مساعد الشريف</span></button>
<section class="chat" id="chat" hidden aria-label="مساعد الشريف الذكي">
  <header class="chat-head">
    <div><strong>🤖 مساعد الشريف الذكي</strong><small id="aiMode"></small></div>
    <div class="chat-head-btns">
      <button type="button" class="icon-btn chat-head-btn" id="chatHandoffToggle" title="تحويل لموظف بشري" aria-label="تحويل لموظف">🎧</button>
      <button type="button" class="icon-btn chat-head-btn" id="chatClear" title="محادثة جديدة" aria-label="محادثة جديدة">🗑️</button>
      <button type="button" class="icon-btn chat-head-btn" id="chatClose" title="إغلاق" aria-label="إغلاق">✕</button>
    </div>
  </header>
  <div class="chat-log" id="chatLog" aria-live="polite"></div>
  <form class="chat-handoff" id="chatHandoffForm" hidden>
    <strong>🎧 تحويل المحادثة إلى موظف مبيعات</strong>
    <input name="customer_name" placeholder="اسمك" required minlength="2" maxlength="60">
    <input name="customer_phone" placeholder="رقم هاتفك (09XXXXXXXX)" required dir="ltr">
    <input name="reason" placeholder="سبب التحويل أو استفسارك باختصار" maxlength="200">
    <div class="chat-handoff-actions">
      <button type="submit" class="btn btn-gold btn-sm">تأكيد التحويل</button>
      <button type="button" class="btn btn-ghost btn-sm" id="chatHandoffCancel">إلغاء</button>
    </div>
  </form>
  <div class="chat-suggest" id="chatSuggest">
    <button type="button">جهّز لي مطبخ بـ 500 دينار</button>
    <button type="button">اقترح هدية لعروسة</button>
    <button type="button">قارن بين الخلاط والقلاية</button>
    <button type="button">عندكم كود خصم؟</button>
  </div>
  <form class="chat-form" id="chatForm">
    <input id="chatInput" placeholder="اكتب سؤالك أو ميزانيتك…" autocomplete="off" maxlength="1000">
    <button class="btn btn-gold" type="submit">إرسال</button>
  </form>
</section>

<button type="button" class="scroll-top" id="scrollTopBtn" hidden aria-label="العودة للأعلى">↑</button>
<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script>window.SHARIF = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="assets/tracker.js"></script>
<script src="assets/app.js"></script>
<script src="assets/ux-mobile.js"></script>
</body>
</html>
