<?php
/** فاتورة مبيعات وضمان رسمية قابلة للطباعة PDF — محمية بالتحقق من الهاتف أو جلسة الإدارة/الموظف */
require __DIR__ . '/includes/bootstrap.php';
send_security_headers();

$orderId = strtoupper(trim((string)($_GET['order'] ?? '')));
$phoneIn = normalize_phone((string)($_GET['phone'] ?? ''));

$found = null;
foreach (load_orders() as $o) {
    if (strtoupper((string)($o['id'] ?? '')) === $orderId) {
        $found = $o;
        break;
    }
}

$panelAccess = is_panel_logged_in();
$phoneOk = false;
if ($found && strlen($phoneIn) >= 4) {
    $savedPhone = normalize_phone((string)($found['customer']['phone'] ?? ''));
    $phoneOk = ($savedPhone === $phoneIn) || (substr($savedPhone, -strlen($phoneIn)) === $phoneIn);
}

$authorized = $found && ($panelAccess || $phoneOk);
$statuses = order_statuses();
$payLabels = ['cod' => 'الدفع نقداً عند الاستلام', 'online' => 'دفع إلكتروني مشفّر', 'installment' => 'طلب تقسيط ميسّر'];
?><!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>فاتورة الطلب <?= e($orderId) ?> | <?= e(SITE_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Amiri:wght@700&family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css">
  <style>
    /* تنسيق فريد لصفحة الفاتورة والضمان (Official Royal Stationery & Certificate) */
    body.page-invoice {
      background: repeating-linear-gradient(-45deg, #f3ede0, #f3ede0 14px, #ede5d5 14px, #ede5d5 28px);
      min-height: 100vh;
    }
    .inv-wrap { max-width: 820px; margin: 2.2rem auto; padding: 0 1rem 3rem; }
    .inv-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.1rem; gap: .6rem; }
    .inv-card {
      position: relative; overflow: hidden;
      background: #fffdf8; color: #1b2430;
      border: 2px solid #13263b;
      outline: 3px double #c9a227; outline-offset: -10px;
      border-radius: 6px; padding: 2.6rem 2.4rem;
      box-shadow: 0 24px 60px rgba(19, 38, 59, .18);
    }
    .inv-card::before {
      content: 'الشريف — فاتورة وضمان أصلي';
      position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%) rotate(-24deg);
      font-size: 3.1rem; font-weight: 800; color: rgba(201, 162, 39, .07);
      white-space: nowrap; pointer-events: none; letter-spacing: 2px;
    }
    .inv-ribbon {
      position: relative; z-index: 1;
      background: linear-gradient(90deg, #13263b, #1f3b5c);
      color: #f3e1a1; padding: .45rem 1rem; margin: -1.2rem -1rem 1.4rem;
      display: flex; justify-content: space-between; align-items: center; font-size: .82rem; font-weight: 700;
      border-bottom: 2px solid #c9a227;
    }
    .inv-head { position: relative; z-index: 1; display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; padding-bottom: 1.2rem; border-bottom: 2px double #c9a227; flex-wrap: wrap; }
    .inv-meta { text-align: left; font-size: .92rem; }
    .inv-meta code { font-size: 1.15rem; font-weight: 800; color: #13263b; background: #faf3dc; padding: .2rem .55rem; border-radius: 6px; border: 1px solid #e5c55a; }
    .inv-info { position: relative; z-index: 1; display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin: 1.3rem 0; background: #faf7ef; border: 1px solid #e7dec8; padding: 1.05rem; border-radius: 8px; font-size: .92rem; }
    .inv-table { position: relative; z-index: 1; width: 100%; border-collapse: collapse; margin: 1.3rem 0; font-size: .94rem; }
    .inv-table th, .inv-table td { padding: .75rem .85rem; border-bottom: 1px solid #e7dec8; text-align: right; }
    .inv-table th { background: #13263b; color: #f6e7b2; font-weight: 700; }
    .inv-table tbody tr:nth-child(even) { background: rgba(201, 162, 39, .05); }
    .inv-foot { position: relative; z-index: 1; display: flex; justify-content: space-between; align-items: flex-end; gap: 1.5rem; flex-wrap: wrap; padding-top: 1.2rem; border-top: 2px double #c9a227; }
    .inv-totals { width: min(300px, 100%); background: #faf7ef; border: 1px solid #e5c55a; padding: .85rem 1rem; border-radius: 8px; }
    .inv-seal-wrap { display: flex; align-items: center; gap: 1rem; max-width: 410px; }
    .inv-seal {
      width: 76px; height: 76px; border-radius: 50%; flex-shrink: 0;
      border: 3px double #c9a227; background: radial-gradient(circle, #fff9e6, #f3e2a7);
      color: #13263b; display: grid; place-items: center; text-align: center;
      font-size: .72rem; font-weight: 800; line-height: 1.25; transform: rotate(-8deg);
      box-shadow: inset 0 0 0 2px rgba(19, 38, 59, .2);
    }
    .inv-note { font-size: .85rem; color: #4b5563; }
    @media (max-width: 640px) { .inv-info { grid-template-columns: 1fr; } .inv-card { padding: 1.4rem 1.2rem; } }
    @media print { .no-print { display: none !important; } body.page-invoice { background: #fff !important; } .inv-card { box-shadow: none; } }
  </style>
</head>
<body class="page-invoice">
<main class="inv-wrap">
  <div class="inv-bar no-print">
    <a href="index.php" class="btn btn-ghost btn-sm">← العودة للمتجر</a>
    <?php if ($authorized): ?>
      <button type="button" class="btn btn-gold btn-sm" onclick="window.print()">🖨️ طباعة / حفظ الفاتورة PDF</button>
    <?php endif; ?>
  </div>

  <?php if (!$found): ?>
    <div class="inv-card" style="text-align:center">
      <h2>❌ الطلب غير موجود</h2>
      <p class="muted">تأكد من رقم الطلب وحاول مجدداً من نافذة «تتبع طلبي».</p>
    </div>
  <?php elseif (!$authorized): ?>
    <div class="inv-card" style="text-align:center">
      <h2>🔐 التحقق مطلوب لعرض الفاتورة</h2>
      <p class="muted">لحماية خصوصية العميل، أدخل رقم الطلب وآخر 4 أرقام من هاتفك لفتح الفاتورة:</p>
      <form method="get" class="form" style="max-width:340px;margin:1rem auto 0">
        <input type="hidden" name="order" value="<?= e($orderId) ?>">
        <label>آخر 4 أرقام من رقم الهاتف<input name="phone" required dir="ltr" placeholder="مثال: 9999"></label>
        <button type="submit" class="btn btn-gold">عرض الفاتورة</button>
      </form>
    </div>
  <?php else: ?>
    <article class="inv-card">
      <div class="inv-ribbon">
        <span>📜 شهادة فاتورة مبيعات وضمان رسمية</span>
        <span>النسخة الإلكترونية المعتمدة</span>
      </div>
      <header class="inv-head">
        <div class="logo">
          <span class="logo-mark">ش</span>
          <span class="logo-text"><strong><?= e(SITE_NAME) ?></strong><small><?= e(SITE_TAGLINE) ?> — فاتورة وضمان</small></span>
        </div>
        <div class="inv-meta">
          <div dir="ltr"><code><?= e($found['id']) ?></code></div>
          <div>التاريخ: <?= e(substr((string)$found['date'], 0, 16)) ?></div>
          <div>الحالة: <b><?= e($statuses[$found['status'] ?? 'new'] ?? ($found['status'] ?? 'new')) ?></b></div>
        </div>
      </header>

      <section class="inv-info">
        <div>
          <small class="muted">بيانات العميل</small><br>
          <b><?= e($found['customer']['name'] ?? '') ?></b><br>
          <span dir="ltr"><?= e($found['customer']['phone'] ?? '') ?></span>
        </div>
        <div>
          <small class="muted">عنوان التوصيل وطريقة الدفع</small><br>
          <b><?= e($found['customer']['address'] ?? '') ?></b><br>
          <span><?= e($payLabels[$found['payment_method'] ?? 'cod'] ?? 'الدفع عند الاستلام') ?></span>
        </div>
      </section>

      <table class="inv-table">
        <thead>
          <tr><th>#</th><th>المنتج</th><th>الكمية</th><th>السعر</th><th>الإجمالي</th></tr>
        </thead>
        <tbody>
          <?php foreach ((array)($found['items'] ?? []) as $i => $it): ?>
            <tr>
              <td><?= $i + 1 ?></td>
              <td><b><?= e($it['name']) ?></b></td>
              <td><?= (int)$it['qty'] ?></td>
              <td><?= money($it['price']) ?></td>
              <td><b><?= money($it['total']) ?></b></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <footer class="inv-foot">
        <div class="inv-seal-wrap">
          <div class="inv-seal">✓ معتمد<br>ضمان<br>14 يوماً</div>
          <div class="inv-note">
            <b>🛡️ ضمان الجودة والاستبدال</b>
            <p>يحق للعميل الاستبدال أو الاسترجاع خلال 14 يوماً من تاريخ الفاتورة بحالته الأصلية. خدمة العملاء: <span dir="ltr"><?= e(SITE_PHONE) ?></span></p>
          </div>
        </div>
        <div class="inv-totals">
          <div class="row"><span>المجموع الفرعي</span><b><?= money($found['subtotal'] ?? 0) ?></b></div>
          <?php if (!empty($found['discount'])): ?>
            <div class="row discount-row"><span>خصم <?= !empty($found['coupon']) ? '(' . e($found['coupon']) . ')' : '' ?></span><b>− <?= money($found['discount']) ?></b></div>
          <?php endif; ?>
          <div class="row"><span>الشحن</span><b><?= !empty($found['shipping']) ? money($found['shipping']) : 'مجاني' ?></b></div>
          <div class="row total"><span>الإجمالي النهائي</span><b><?= money($found['total'] ?? 0) ?></b></div>
        </div>
      </footer>
    </article>
  <?php endif; ?>
</main>
</body>
</html>
