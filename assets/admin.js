/* ==========================================================
   لوحة إدارة متجر الشريف — التقارير الحية + الطلبات + المنتجات + الكوبونات
   ========================================================== */
(() => {
  'use strict';

  const A = window.SHARIF_ADMIN;
  if (!A) return;

  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = n => Number(n || 0).toLocaleString(A.locale || 'ar-LY', { maximumFractionDigits: 2 }) + ' ' + (A.currency || 'د.ل');

  const REC_ICONS = { danger: '🚨', warning: '⚠️', success: '✅', info: '💡' };
  const PERIOD_LABELS = { 0: 'كل الفترات', 1: 'اليوم فقط', 7: 'آخر 7 أيام', 30: 'آخر 30 يوماً' };

  const isAdmin = Boolean(A.isAdmin);
  let stats = A.stats || {};
  let recommendations = Array.isArray(A.recommendations) ? A.recommendations : [];
  let feed = Array.isArray(A.feed) ? A.feed : [];
  let orders = Array.isArray(A.orders) ? A.orders : [];
  let products = Array.isArray(A.products) ? A.products : [];
  let coupons = Array.isArray(A.coupons) ? A.coupons : [];
  let handoffs = Array.isArray(A.handoffs) ? A.handoffs : [];
  let stockAlerts = Array.isArray(A.stockAlerts) ? A.stockAlerts : [];
  let webAnalytics = A.webAnalytics || null;
  let chartMode = 'daily';

  const live = {
    active: true,
    intervalMs: 3000,
    timer: null,
    inFlight: false,
    fingerprint: String(A.fingerprint || ''),
    excludeSample: Boolean(A.excludeSample),
    days: Number(A.days || 0),
    latestOrderId: String(A.latestOrderId || ''),
    latestRevId: String(A.latestRevId || ''),
    sound: (() => { try { return JSON.parse(localStorage.getItem('sharif_live_sound') || 'false'); } catch { return false; } })(),
    prevKpis: {},
  };

  /* ============ الوضع الليلي ============ */
  function setTheme(theme) {
    const isDark = theme === 'dark';
    document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
    const btn = $('#adminThemeBtn');
    if (btn) btn.textContent = isDark ? '☀️' : '🌙';
    try { localStorage.setItem('sharif_theme', JSON.stringify(isDark ? 'dark' : 'light')); } catch { /* ignore */ }
  }
  const savedTheme = (() => { try { return JSON.parse(localStorage.getItem('sharif_theme')); } catch { return null; } })();
  if (savedTheme) setTheme(savedTheme);
  $('#adminThemeBtn')?.addEventListener('click', () => {
    setTheme(document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark');
  });

  /* ============ صوت تنبيه خفيف (Web Audio API بدون ملفات) ============ */
  function playChime() {
    if (!live.sound) return;
    try {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return;
      const ctx = new Ctx();
      const notes = [659.25, 880]; // E5 -> A5
      notes.forEach((freq, idx) => {
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.value = freq;
        const t0 = ctx.currentTime + idx * 0.13;
        gain.gain.setValueAtTime(0.001, t0);
        gain.gain.exponentialRampToValueAtTime(0.12, t0 + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.001, t0 + 0.28);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(t0);
        osc.stop(t0 + 0.3);
      });
    } catch { /* ignore audio block */ }
  }

  function updateSoundBtn() {
    const b = $('#liveSoundBtn');
    if (!b) return;
    b.classList.toggle('sound-on', live.sound);
    b.textContent = live.sound ? '🔔 الصوت: مفعّل' : '🔕 صامت';
  }

  /* ============ أدوات مساعدة ============ */
  let toastT;
  function toast(msg) {
    const t = $('#toast');
    if (!t) return;
    t.textContent = msg;
    t.classList.add('show');
    clearTimeout(toastT);
    toastT = setTimeout(() => t.classList.remove('show'), 2800);
  }

  async function apiPost(url, payload) {
    const res = await fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': A.csrf },
      body: JSON.stringify(payload),
    });
    const txt = await res.text();
    let data = null;
    try { data = JSON.parse(txt); } catch { /* non-json */ }
    if (!data) throw new Error('استجابة غير متوقعة من الخادم (' + res.status + ')');
    if (!data.ok) throw new Error(data.error || 'فشلت العملية');
    return data;
  }

  function md(t) {
    let h = esc(t)
      .replace(/^###?\s*(.+)$/gm, '<h4>$1</h4>').replace(/^#\s*(.+)$/gm, '<h3>$1</h3>')
      .replace(/\*\*(.+?)\*\*/g, '<b>$1</b>')
      .replace(/^\s*(?:[-*•]|\d+[.)])\s+(.+)$/gm, '<li>$1</li>');
    h = h.replace(/(<li>.*<\/li>\n?)+/g, m => '<ul>' + m.replace(/\n/g, '') + '</ul>');
    return h.replace(/\n{2,}/g, '<br><br>').replace(/\n/g, '<br>');
  }

  /* ============ عرض التقارير الحية (KPIs + SVG + Feed + Charts) ============ */
  function setKpi(key, rawValue, formatted, animate) {
    const el = $(`[data-kpi="${key}"]`);
    if (!el) return;
    el.textContent = formatted;
    if (animate && live.prevKpis[key] !== undefined && live.prevKpis[key] !== rawValue) {
      const card = $(`[data-kpi-card="${key}"]`);
      if (card) {
        card.classList.remove('kpi-flash');
        void card.offsetWidth;
        card.classList.add('kpi-flash');
      }
    }
    live.prevKpis[key] = rawValue;
  }

  function renderTrendSVG(byDay) {
    const wrap = $('#liveTrendWrap');
    if (!wrap) return;
    const entries = Object.entries(byDay || {});
    if (!entries.length) {
      wrap.innerHTML = '<p class="muted">لا توجد مبيعات في الفترة المحددة لعرض المنحنى.</p>';
      $('#trendSummary').textContent = '0 نقطة بيانات';
      return;
    }

    const values = entries.map(([, v]) => Number(v || 0));
    const maxVal = Math.max(1, ...values);
    const totalVal = values.reduce((a, b) => a + b, 0);
    $('#trendSummary').textContent = `${entries.length} يوم • الإجمالي ${fmt(totalVal)}`;

    const W = 540, H = 200, padL = 44, padR = 16, padT = 18, padB = 28;
    const plotW = W - padL - padR;
    const plotH = H - padT - padB;
    const count = entries.length;

    const pts = entries.map(([d, v], idx) => {
      const x = count === 1 ? padL + plotW / 2 : padL + (idx / (count - 1)) * plotW;
      const y = padT + plotH - (Number(v) / maxVal) * plotH;
      return { x: Math.round(x * 10) / 10, y: Math.round(y * 10) / 10, d, v: Number(v) };
    });

    const lineD = pts.map((p, i) => `${i === 0 ? 'M' : 'L'}${p.x},${p.y}`).join(' ');
    const areaD = count === 1
      ? `M${pts[0].x - 24},${padT + plotH} L${pts[0].x - 24},${pts[0].y} L${pts[0].x + 24},${pts[0].y} L${pts[0].x + 24},${padT + plotH} Z`
      : `${lineD} L${pts[pts.length - 1].x},${padT + plotH} L${pts[0].x},${padT + plotH} Z`;

    const gridLines = [0, 0.5, 1].map(ratio => {
      const y = Math.round((padT + plotH - ratio * plotH) * 10) / 10;
      const valLbl = Math.round(maxVal * ratio);
      return `<line class="trend-grid" x1="${padL}" y1="${y}" x2="${W - padR}" y2="${y}"></line>
              <text class="trend-lbl" x="${padL - 6}" y="${y + 4}" text-anchor="end">${valLbl}</text>`;
    }).join('');

    const step = Math.max(1, Math.ceil(count / 7));
    const xLabels = pts.filter((_, i) => i % step === 0 || i === count - 1)
      .map(p => `<text class="trend-lbl" x="${p.x}" y="${H - 6}" text-anchor="middle">${esc(p.d.slice(8, 10) + '/' + p.d.slice(5, 7))}</text>`).join('');

    const dots = pts.map(p => `
      <circle class="trend-dot" cx="${p.x}" cy="${p.y}" r="4.5">
        <title>${esc(p.d + ': ' + fmt(p.v))}</title>
      </circle>`).join('');

    wrap.innerHTML = `
      <svg class="trend-svg" viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" role="img" aria-label="منحنى المبيعات الحي">
        <defs>
          <linearGradient id="trendGrad" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="#c9a227" stop-opacity="0.42"></stop>
            <stop offset="100%" stop-color="#c9a227" stop-opacity="0.02"></stop>
          </linearGradient>
        </defs>
        ${gridLines}
        <path class="trend-area" d="${areaD}"></path>
        ${count > 1 ? `<path class="trend-line" d="${lineD}"></path>` : ''}
        ${dots}
        ${xLabels}
      </svg>`;
  }

  function renderLiveFeed(highlightNew = false) {
    const el = $('#liveFeed');
    if (!el) return;
    if (!feed.length) {
      el.innerHTML = '<p class="muted">لا توجد أحداث مسجّلة حتى الآن.</p>';
      return;
    }
    const kindIcon = { order: '🧾', review: '⭐', handoff: '🎧', stock_low: '⚠️', stock_out: '🚨' };
    el.innerHTML = feed.map((ev, idx) => {
      const clickable = ev.kind === 'order' ? `data-order-view="${esc(ev.id)}"` : '';
      const restockBtn = (ev.kind === 'stock_low' || ev.kind === 'stock_out') && ev.product_id
        ? `<button type="button" class="btn btn-gold btn-sm" data-restock="${Number(ev.product_id)}" data-delta="10">+10</button>`
        : `<div class="feed-meta">${esc(String(ev.date || '').slice(5, 16))}</div>`;
      return `
        <div class="feed-item kind-${esc(ev.kind)} ${clickable ? 'clickable' : ''} ${highlightNew && idx === 0 ? 'feed-new' : ''}" ${clickable}>
          <span class="feed-icon">${kindIcon[ev.kind] || '📌'}</span>
          <div class="feed-body">
            <b>${esc(ev.title)}${ev.sample ? ' <span class="sample-tag">تجريبي</span>' : ''}</b>
            <small>${esc(ev.detail)}</small>
          </div>
          ${restockBtn}
        </div>`;
    }).join('');
  }

  function renderAnalytics(animate = false, serverDate = '') {
    const s = stats || {};
    const alertCount = Number(s.alert_stock_count ?? ((s.low_stock?.length || 0) + (s.out_of_stock?.length || 0)));

    setKpi('revenue', s.revenue, fmt(s.revenue), animate);
    if (isAdmin) {
      setKpi('profit', s.profit, fmt(s.profit), animate);
      const pm = $('#profitMarginTxt');
      if (pm) pm.textContent = `${Number(s.profit_margin_pct || 0)}%`;
      const tp = $('#liveTodayProfit');
      if (tp) tp.textContent = fmt(s.today_profit || 0);
    }
    setKpi('orders', s.orders, String(Number(s.orders || 0)), animate);
    setKpi('aov', s.aov, fmt(s.aov), animate);
    setKpi('units', s.units, String(Number(s.units || 0)), animate);
    setKpi('stock_value', s.stock_value, fmt(s.stock_value), animate);
    setKpi('alert_stock', alertCount, `${alertCount} منتج`, animate);
    setKpi('discounts', s.discounts_total, fmt(s.discounts_total), animate);

    const alertCard = $('[data-kpi-card="alert_stock"]');
    if (alertCard) alertCard.classList.toggle('kpi-alert', alertCount > 0);

    // شريط ملخص اليوم الحي
    $('#liveTodayRev').textContent = fmt(s.today_revenue || 0);
    $('#liveTodayOrders').textContent = String(Number(s.today_orders || 0));
    $('#livePendingOrders').textContent = String(Number(s.by_status?.new || 0));

    // عنوان الفترة وآخر مزامنة
    const periodTxt = PERIOD_LABELS[live.days] || 'كل الفترات';
    const tsTxt = serverDate || A.serverDate || '';
    const cancelTxt = s.cancelled_orders ? ` (+ ${s.cancelled_orders} ملغي)` : '';
    $('#reportMeta').textContent = `آخر مزامنة: ${tsTxt} — الفترة: ${periodTxt} — ${Number(s.orders || 0)} طلباً نشطاً${cancelTxt}`;

    // أزرار البيانات التجريبية ورابط CSV
    const sampleCount = Number(s.sample_count || 0);
    const toggleBtn = $('#toggleSampleBtn');
    const clearBtn = $('#clearSampleBtn');
    if (toggleBtn) {
      toggleBtn.hidden = sampleCount < 1;
      toggleBtn.textContent = live.excludeSample ? '📋 عرض الكل (مع التجريبية)' : `✅ إخفاء التجريبية (${sampleCount})`;
    }
    if (clearBtn) clearBtn.hidden = sampleCount < 1;
    const csvLink = $('#exportCsvLink');
    if (csvLink) {
      csvLink.href = `api/admin.php?action=export_csv&csrf=${encodeURIComponent(A.csrf)}&exclude_sample=${live.excludeSample ? '1' : '0'}`;
    }
    const xlsLink = $('#exportExcelLink');
    if (xlsLink) {
      xlsLink.href = `api/admin.php?action=export_excel&csrf=${encodeURIComponent(A.csrf)}&exclude_sample=${live.excludeSample ? '1' : '0'}&days=${live.days}`;
    }

    // أزرار الفترة الزمنية
    $$('#periodPills [data-days]').forEach(b => b.classList.toggle('active', Number(b.dataset.days) === live.days));

    // توزيع حالات الطلبات
    Object.keys(A.statuses || {}).forEach(k => {
      const el = $(`[data-st-count="${k}"]`);
      if (el) el.textContent = String(Number(s.by_status?.[k] || 0));
    });

    // المنحنى الحي
    renderTrendSVG(s.by_day || {});

    // بث الأحداث
    renderLiveFeed(animate);

    // المبيعات حسب الفئة
    const catEntries = Object.entries(s.by_category || {});
    const maxCat = Math.max(1, ...catEntries.map(([, v]) => Number(v || 0)));
    $('#catBarsWrap').innerHTML = catEntries.map(([cat, v]) => `
      <div class="hbar">
        <span class="hbar-label">${esc(cat)}</span>
        <span class="hbar-track"><i style="width:${Math.round((Number(v) / maxCat) * 1000) / 10}%"></i></span>
        <span class="hbar-val">${fmt(v)}</span>
      </div>`).join('');

    // المبيعات والأرباح (يومي أو شهري)
    renderPeriodBars(s);

    // الأكثر مبيعاً
    const top = Array.isArray(s.top) ? s.top.slice(0, 8) : [];
    $('#topProductsBody').innerHTML = top.length
      ? top.map((t, i) => `
          <tr>
            <td>${i + 1}</td>
            <td>${esc(t.name)}</td>
            <td>${Number(t.qty)}</td>
            <td>${fmt(t.revenue)}</td>
            ${isAdmin ? `<td style="color:var(--green);font-weight:700">${fmt(t.profit || 0)}</td>` : ''}
            <td class="${Number(t.stock) <= A.lowStock ? 'neg' : ''}" data-stock-cell="${Number(t.id)}">${Number(t.stock)}</td>
            <td class="no-print">
              <button type="button" class="btn btn-navy btn-sm" data-restock="${Number(t.id)}" data-delta="10">+10</button>
            </td>
          </tr>`).join('')
      : `<tr><td colspan="${isAdmin ? 7 : 6}" class="muted" style="text-align:center">لا توجد مبيعات في هذه الفترة.</td></tr>`;

    // الأقل مبيعاً
    const least = Array.isArray(s.least) ? s.least : [];
    const leastBody = $('#leastProductsBody');
    if (leastBody) {
      leastBody.innerHTML = least.length
        ? least.map(p => `<tr><td>${esc(p.name)}</td><td>${esc(p.category)}</td><td><b>${Number(p.qty)}</b> قطعة</td><td class="${Number(p.stock) <= A.lowStock ? 'neg' : ''}">${Number(p.stock)}</td></tr>`).join('')
        : '<tr><td colspan="4" class="muted" style="text-align:center">—</td></tr>';
    }

    // التوصيات الذكية
    $('#recsContainer').innerHTML = recommendations.map(r => `
      <div class="rec rec-${esc(r.type)}">
        <b>${REC_ICONS[r.type] || '•'} ${esc(r.title)}</b>
        <p>${esc(r.text)}</p>
      </div>`).join('');
  }

  function renderPeriodBars(s) {
    const wrap = $('#dayBarsWrap');
    if (!wrap) return;
    const rows = chartMode === 'monthly'
      ? Object.entries(s.by_month || {}).map(([m, v]) => ({ lbl: m, rev: Number(v.revenue || 0), prof: Number(v.profit || 0) }))
      : Object.entries(s.by_day || {}).map(([d, v]) => ({ lbl: d.slice(8, 10) + '/' + d.slice(5, 7), full: d, rev: Number(v || 0), prof: Number((s.by_day_profit || {})[d] || 0) }));
    if (!rows.length) {
      wrap.innerHTML = '<p class="muted">لا توجد مبيعات ضمن الفترة المحددة.</p>';
      return;
    }
    const maxV = Math.max(1, ...rows.map(r => r.rev));
    wrap.innerHTML = `<div class="vbars">${rows.map(r => `
      <div class="vbar" title="${esc((r.full || r.lbl) + ' — مبيعات: ' + fmt(r.rev) + (isAdmin ? ' | ربح: ' + fmt(r.prof) : ''))}">
        <div class="vbar-pair">
          <i class="bar-rev" style="height:${Math.max(4, Math.round((r.rev / maxV) * 100))}%"></i>
          ${isAdmin ? `<i class="bar-prof" style="height:${Math.max(3, Math.round((Math.max(0, r.prof) / maxV) * 100))}%"></i>` : ''}
        </div>
        <small>${esc(r.lbl)}</small>
      </div>`).join('')}</div>`;
  }

  $('#chartModePills')?.addEventListener('click', e => {
    const b = e.target.closest('[data-cmode]');
    if (!b) return;
    chartMode = b.dataset.cmode;
    $$('#chartModePills [data-cmode]').forEach(btn => btn.classList.toggle('active', btn.dataset.cmode === chartMode));
    renderPeriodBars(stats);
  });

  /* ============ محرك البث المباشر الحي (Smart Fingerprint Polling) ============ */
  function setLiveUIState(mode, text) {
    const bar = $('#liveBar');
    if (!bar) return;
    bar.classList.remove('paused', 'offline');
    if (mode === 'paused') bar.classList.add('paused');
    if (mode === 'offline') bar.classList.add('offline');
    $('#liveStatusText').textContent = text;
    const tBtn = $('#liveToggleBtn');
    if (tBtn) tBtn.textContent = live.active ? '⏸️ إيقاف' : '▶️ استئناف';
  }

  async function pollLive(forceFull = false) {
    if (live.inFlight) return;
    live.inFlight = true;
    const refBtn = $('#liveRefreshBtn');
    if (forceFull && refBtn) refBtn.disabled = true;

    try {
      const qs = new URLSearchParams({
        exclude_sample: live.excludeSample ? '1' : '0',
        days: String(live.days),
        since: forceFull ? '' : live.fingerprint,
        full: forceFull ? '1' : '0',
      });
      const res = await fetch('api/live.php?' + qs.toString(), { cache: 'no-store' });
      if (res.status === 401) {
        stopLive();
        setLiveUIState('offline', 'انتهت الجلسة — أعد تسجيل الدخول');
        return;
      }
      const data = await res.json();
      if (!data || !data.ok) throw new Error(data?.error || 'live_error');

      $('#liveClock').textContent = 'آخر تحديث: ' + data.server_time;
      if (live.active) setLiveUIState('live', 'بث مباشر نشط');

      if (data.changed) {
        const hadOrder = live.latestOrderId !== '';
        const newOrderArrived = hadOrder && data.latest_order_id && data.latest_order_id !== live.latestOrderId;
        const newRevArrived = live.latestRevId !== '' && data.latest_rev_id && data.latest_rev_id !== live.latestRevId;

        live.fingerprint = data.fingerprint;
        live.latestOrderId = data.latest_order_id || '';
        live.latestRevId = data.latest_rev_id || '';

        stats = data.stats || {};
        recommendations = data.recommendations || [];
        feed = data.feed || [];
        orders = data.orders || [];
        products = data.products || [];
        coupons = data.coupons || [];
        handoffs = data.handoffs || [];
        stockAlerts = data.stock_alerts || [];
        if (data.web_analytics) webAnalytics = data.web_analytics;

        renderAnalytics(true, data.server_date);
        renderWebAnalytics();
        renderOrders();
        renderProducts();
        renderHandoffsAndAlerts();
        if (isAdmin) renderCoupons();

        if (newOrderArrived) {
          const newest = orders[0];
          playChime();
          toast(`🔔 طلب جديد وصل الآن! ${newest ? newest.id + ' — ' + fmt(newest.total) : ''}`);
        } else if (newRevArrived) {
          playChime();
          toast('⭐ تقييم جديد من أحد العملاء!');
        }
      }
    } catch {
      setLiveUIState('offline', 'انقطع الاتصال — جاري إعادة المحاولة…');
    } finally {
      live.inFlight = false;
      if (refBtn) refBtn.disabled = false;
    }
  }

  function startLive() {
    stopLive();
    live.active = true;
    setLiveUIState('live', 'بث مباشر نشط');
    live.timer = setInterval(() => {
      if (document.visibilityState === 'visible') pollLive(false);
    }, live.intervalMs);
  }

  function stopLive() {
    if (live.timer) { clearInterval(live.timer); live.timer = null; }
  }

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && live.active) {
      pollLive(false);
    }
  });

  $('#liveToggleBtn')?.addEventListener('click', () => {
    if (live.active) {
      live.active = false;
      stopLive();
      setLiveUIState('paused', 'البث متوقف مؤقتاً');
    } else {
      startLive();
      pollLive(true);
    }
  });

  $('#liveRefreshBtn')?.addEventListener('click', () => pollLive(true));

  $('#liveInterval')?.addEventListener('change', e => {
    live.intervalMs = Math.max(2000, Number(e.target.value) || 3000);
    if (live.active) startLive();
  });

  $('#liveSoundBtn')?.addEventListener('click', () => {
    live.sound = !live.sound;
    try { localStorage.setItem('sharif_live_sound', JSON.stringify(live.sound)); } catch { /* ignore */ }
    updateSoundBtn();
    if (live.sound) playChime();
  });

  $('#periodPills')?.addEventListener('click', e => {
    const btn = e.target.closest('[data-days]');
    if (!btn) return;
    live.days = Number(btn.dataset.days);
    pollLive(true);
  });

  $('#toggleSampleBtn')?.addEventListener('click', () => {
    live.excludeSample = !live.excludeSample;
    pollLive(true);
  });

  /* ============ التبويبات ============ */
  function switchTab(name) {
    $$('.tab-btn').forEach(b => b.classList.toggle('active', b.dataset.tab === name));
    $$('.tab-pane').forEach(p => { p.hidden = p.id !== 'tab-' + name; });
    try { sessionStorage.setItem('sharif_admin_tab', name); } catch { /* ignore */ }
  }
  $('#adminTabs')?.addEventListener('click', e => {
    const btn = e.target.closest('.tab-btn');
    if (btn) switchTab(btn.dataset.tab);
  });
  const savedTab = (() => { try { return sessionStorage.getItem('sharif_admin_tab'); } catch { return null; } })();
  if (savedTab && $('#tab-' + savedTab)) switchTab(savedTab);

  /* ============ تقرير Gemini ============ */
  const aiBtn = $('#aiBtn');
  const aiOut = $('#aiOut');
  aiBtn?.addEventListener('click', async () => {
    aiBtn.disabled = true;
    aiBtn.textContent = '⏳ جاري التحليل…';
    aiOut.innerHTML = '<p class="muted">يقوم الذكاء الاصطناعي بتحليل البيانات الحية…</p>';
    try {
      const d = await apiPost('api/insights.php', { exclude_sample: live.excludeSample, days: live.days });
      aiOut.innerHTML = md(d.report);
    } catch (e) {
      aiOut.innerHTML = '<p class="form-error">تعذر توليد التقرير (' + esc(String(e.message)) + '). تحقق من مفتاح API والاتصال بالإنترنت.</p>';
    } finally {
      aiBtn.disabled = false;
      aiBtn.textContent = '✨ إعادة التوليد';
    }
  });

  /* ============ حذف البيانات التجريبية ============ */
  $('#clearSampleBtn')?.addEventListener('click', async () => {
    if (!confirm('هل تريد حذف جميع الطلبات التجريبية (sample) نهائياً؟')) return;
    try {
      const d = await apiPost('api/admin.php', { action: 'clear_sample_orders' });
      toast(`✔ تم حذف ${d.removed} طلباً تجريبياً`);
      pollLive(true);
    } catch (e) {
      toast('⚠ ' + e.message);
    }
  });

  /* ============ جدول إدارة الطلبات ============ */
  function renderOrders() {
    const q = ($('#orderSearch')?.value || '').trim().toLowerCase();
    const stFilter = $('#orderStatusFilter')?.value || 'all';
    const list = orders.filter(o => {
      if (stFilter !== 'all' && o.status !== stFilter) return false;
      if (!q) return true;
      const hay = `${o.id} ${o.customer?.name || ''} ${o.customer?.phone || ''} ${o.customer?.address || ''}`.toLowerCase();
      return hay.includes(q);
    });
    $('#tabOrdersCount').textContent = orders.length;
    const tbody = $('#ordersTableBody');
    if (!list.length) {
      tbody.innerHTML = '<tr><td colspan="7" class="muted" style="text-align:center;padding:1.5rem">لا توجد طلبات مطابقة.</td></tr>';
      return;
    }
    tbody.innerHTML = list.map(o => {
      const itemsSummary = (o.items || []).map(i => `${i.name} ×${i.qty}`).join('، ');
      const opts = Object.entries(A.statuses).map(([k, lbl]) =>
        `<option value="${esc(k)}" ${o.status === k ? 'selected' : ''}>${esc(lbl)}</option>`
      ).join('');
      return `<tr>
        <td dir="ltr"><b>${esc(o.id)}</b>${o.sample ? '<span class="sample-tag">تجريبي</span>' : ''}</td>
        <td class="nowrap">${esc(String(o.date || '').slice(0, 16))}</td>
        <td>${esc(o.customer?.name || '')}<br><small class="muted" dir="ltr">${esc(o.customer?.phone || '')}</small></td>
        <td>${esc(itemsSummary)}</td>
        <td class="nowrap"><b>${fmt(o.total)}</b>${o.coupon ? `<br><span class="coupon-tag">🎟️ ${esc(o.coupon)}</span>` : ''}</td>
        <td>
          <select class="status-select st-${esc(o.status)}" data-order-status="${esc(o.id)}" aria-label="حالة الطلب">
            ${opts}
          </select>
        </td>
        <td class="nowrap">
          <div class="row-actions">
            <button type="button" class="btn btn-ghost btn-sm" data-order-view="${esc(o.id)}">👁️</button>
            <a class="btn btn-navy btn-sm" href="invoice.php?order=${encodeURIComponent(o.id)}" target="_blank" title="فاتورة رسمية">🧾</a>
          </div>
        </td>
      </tr>`;
    }).join('');
  }

  function openOrderDetail(orderId) {
    const o = orders.find(x => x.id === orderId);
    if (!o) return;
    $('#orderDetailBody').innerHTML = `
      <div class="summary" style="margin-bottom:.8rem">
        <div class="row"><span>رقم الطلب</span><b dir="ltr">${esc(o.id)}</b></div>
        <div class="row"><span>التاريخ</span><span>${esc(o.date)}</span></div>
        <div class="row"><span>الحالة</span><span class="status st-${esc(o.status)}">${esc(A.statuses[o.status] || o.status)}</span></div>
      </div>
      <div class="summary" style="margin-bottom:.8rem">
        <div class="row"><span>العميل</span><b>${esc(o.customer?.name || '')}</b></div>
        <div class="row"><span>الهاتف</span><a href="tel:${esc(o.customer?.phone || '')}" dir="ltr">${esc(o.customer?.phone || '')}</a></div>
        <div class="row"><span>العنوان</span><span>${esc(o.customer?.address || '')}</span></div>
        ${o.customer?.notes ? `<div class="row"><span>ملاحظات</span><span>${esc(o.customer.notes)}</span></div>` : ''}
      </div>
      <div class="summary">
        ${(o.items || []).map(i => `<div class="row"><span>${esc(i.name)} × ${i.qty}</span><span>${fmt(i.total)}</span></div>`).join('')}
        <div class="row"><span>المجموع الفرعي</span><span>${fmt(o.subtotal)}</span></div>
        ${o.discount > 0 ? `<div class="row discount-row"><span>خصم (${esc(o.coupon || '')})</span><span>− ${fmt(o.discount)}</span></div>` : ''}
        <div class="row"><span>الشحن</span><span>${o.shipping ? fmt(o.shipping) : 'مجاني'}</span></div>
        <div class="row total" style="margin:0"><span>الإجمالي</span><span>${fmt(o.total)}</span></div>
      </div>
      <div style="display:flex;gap:.5rem;margin-top:.8rem;flex-wrap:wrap">
        <a class="btn btn-navy btn-sm" href="invoice.php?order=${encodeURIComponent(o.id)}" target="_blank">🧾 طباعة الفاتورة</a>
        <a class="btn btn-wa btn-sm" target="_blank" rel="noopener" href="https://wa.me/${esc(String(o.customer?.phone || '').replace(/\D/g, '').replace(/^0/, '218'))}?text=${encodeURIComponent(`مرحباً ${o.customer?.name || ''}، نؤكد لكم استلام طلبكم رقم ${o.id} من متجر الشريف.`)}">💬 واتساب العميل</a>
      </div>`;
    $('#orderDetailModal').hidden = false;
  }

  /* ============ جدول المنتجات والمخزون ============ */
  function renderProducts() {
    const q = ($('#prodSearch')?.value || '').trim().toLowerCase();
    const lowOnly = Boolean($('#prodLowOnly')?.checked);
    const list = products.filter(p => {
      if (lowOnly && Number(p.stock) > A.lowStock) return false;
      if (!q) return true;
      return `${p.name} ${p.category} ${(p.tags || []).join(' ')}`.toLowerCase().includes(q);
    });
    $('#tabProductsCount').textContent = products.length;
    const tbody = $('#productsTableBody');
    if (!list.length) {
      tbody.innerHTML = '<tr><td colspan="7" class="muted" style="text-align:center;padding:1.5rem">لا توجد منتجات مطابقة.</td></tr>';
      return;
    }
    tbody.innerHTML = list.map(p => `<tr>
      <td>
        <div class="admin-prod-cell">
          <span class="admin-prod-thumb">${p.image ? `<img src="${esc(p.image)}" alt="${esc(p.name)}" loading="lazy" onerror="this.remove()">` : ''}<span>${esc(p.emoji)}</span></span>
          <b>${esc(p.name)}</b>
        </div>
      </td>
      <td>${esc(p.category)}</td>
      <td class="nowrap"><b>${fmt(p.price)}</b>${p.old_price ? `<br><del>${fmt(p.old_price)}</del>` : ''}</td>
      ${isAdmin ? `<td class="nowrap muted">${fmt(p.cost_price || 0)}</td>` : ''}
      <td class="${p.stock <= A.lowStock ? 'neg' : ''}" data-stock-cell="${p.id}">${Number(p.stock)}</td>
      <td class="nowrap">★ ${Number(p.rating).toFixed(1)} <small class="muted">(${Number(p.reviews)})</small></td>
      <td class="nowrap">
        <button type="button" class="btn btn-ghost btn-sm" data-restock="${p.id}" data-delta="5">+5</button>
        <button type="button" class="btn btn-navy btn-sm" data-restock="${p.id}" data-delta="10">+10</button>
      </td>
      ${isAdmin ? `<td>
        <div class="row-actions">
          <button type="button" class="btn btn-ghost btn-sm" data-edit-prod="${p.id}">✏️</button>
          <button type="button" class="btn btn-danger btn-sm" data-del-prod="${p.id}">🗑️</button>
        </div>
      </td>` : ''}
    </tr>`).join('');
  }

  function renderHandoffsAndAlerts() {
    const openHf = handoffs.filter(h => h.status !== 'resolved').length;
    const pendAl = stockAlerts.filter(a => !a.notified).length;
    const cnt = $('#tabHandoffsCount');
    if (cnt) cnt.textContent = openHf + pendAl;

    const hfEl = $('#handoffsList');
    if (hfEl) {
      hfEl.innerHTML = handoffs.length
        ? handoffs.map(h => {
            const waNum = String(h.customer_phone || '').replace(/\D/g, '').replace(/^0/, '218');
            return `<div class="hf-card">
              <div class="hf-head">
                <span><b dir="ltr">${esc(h.id)}</b> — <b>${esc(h.customer_name)}</b> (<span dir="ltr">${esc(h.customer_phone)}</span>)</span>
                <select class="status-select" data-hf-status="${esc(h.id)}">
                  <option value="open" ${h.status === 'open' ? 'selected' : ''}>مفتوحة</option>
                  <option value="in_progress" ${h.status === 'in_progress' ? 'selected' : ''}>قيد المعالجة</option>
                  <option value="resolved" ${h.status === 'resolved' ? 'selected' : ''}>تم الحل</option>
                </select>
              </div>
              <div><b>${esc(h.reason)}</b></div>
              <small class="muted">${esc(h.summary || '')}</small>
              <div class="hf-actions">
                <a class="btn btn-wa btn-sm" target="_blank" rel="noopener" href="https://wa.me/${esc(waNum)}?text=${encodeURIComponent(`مرحباً ${h.customer_name}، معك موظف خدمة العملاء في متجر الشريف بخصوص: ${h.reason}`)}">💬 رد عبر واتساب</a>
                <small class="muted">${esc(String(h.date || '').slice(0, 16))}</small>
              </div>
            </div>`;
          }).join('')
        : '<p class="muted">لا توجد تذاكر تحويل حالياً.</p>';
    }

    const saEl = $('#stockAlertsList');
    if (saEl) {
      saEl.innerHTML = stockAlerts.length
        ? stockAlerts.map(a => {
            const waNum = String(a.customer_phone || '').replace(/\D/g, '').replace(/^0/, '218');
            return `<div class="hf-card">
              <div class="hf-head">
                <b>${esc(a.product_name)}</b>
                <span dir="ltr"><b>${esc(a.customer_phone)}</b></span>
              </div>
              <div class="hf-actions">
                <a class="btn btn-wa btn-sm" target="_blank" rel="noopener" href="https://wa.me/${esc(waNum)}?text=${encodeURIComponent(`مرحباً من متجر الشريف! توفّر الآن منتج «${a.product_name}» الذي طلبت التنبيه عنه.`)}">💬 إبلاغ واتساب</a>
                <button type="button" class="btn btn-sm ${a.notified ? 'btn-gold' : 'btn-ghost'}" data-toggle-sa="${esc(a.id)}">${a.notified ? 'تم الإبلاغ ✔' : 'تعليم كمُبلَّغ'}</button>
              </div>
            </div>`;
          }).join('')
        : '<p class="muted">لا توجد طلبات انتظار مخزون حالياً.</p>';
    }
  }

  function updateProdImgPreview(src, emoji = '📦') {
    const box = $('#prodImgPreview');
    if (!box) return;
    const clean = String(src || '').trim();
    box.innerHTML = (clean ? `<img src="${esc(clean)}" alt="معاينة" onerror="this.remove()">` : '') + `<span>${esc(emoji || '📦')}</span>`;
  }

  function openProductModal(prod = null) {
    const f = $('#adminProductForm');
    f.reset();
    $('#prodFormError').hidden = true;
    $('#prodModalTitle').textContent = prod ? '✏️ تعديل منتج' : '➕ إضافة منتج جديد';
    f.elements.id.value = prod ? prod.id : 0;
    f.elements.name.value = prod ? prod.name : '';
    f.elements.emoji.value = prod ? prod.emoji : '📦';
    f.elements.category.value = prod ? prod.category : 'مطبخ';
    f.elements.stock.value = prod ? prod.stock : 10;
    f.elements.price.value = prod ? prod.price : '';
    if (f.elements.cost_price) f.elements.cost_price.value = (prod && prod.cost_price != null) ? prod.cost_price : '';
    f.elements.old_price.value = (prod && prod.old_price) ? prod.old_price : '';
    f.elements.tags.value = prod ? (prod.tags || []).join('، ') : '';
    if (f.elements.image) f.elements.image.value = (prod && prod.image) ? prod.image : '';
    f.elements.description.value = prod ? prod.description : '';
    const st = $('#prodImgStatus');
    if (st) st.textContent = (prod && prod.image) ? 'الصورة الحالية محمّلة — يمكنك رفع صورة جديدة لاستبدالها' : 'اختر صورة من جهازك لرفعها تلقائياً على الخادم';
    updateProdImgPreview(prod ? prod.image : '', prod ? prod.emoji : '📦');
    $('#adminProductModal').hidden = false;
  }

  $('#prodImgUrl')?.addEventListener('input', e => {
    const em = $('#adminProductForm')?.elements.emoji?.value || '📦';
    updateProdImgPreview(e.target.value, em);
  });

  $('#prodImgFile')?.addEventListener('change', async e => {
    const file = e.target.files?.[0];
    if (!file) return;
    const st = $('#prodImgStatus');
    if (st) st.textContent = '⏳ جاري رفع الصورة…';
    try {
      const fd = new FormData();
      fd.append('image', file);
      const res = await fetch('api/upload.php', {
        method: 'POST',
        headers: { 'X-CSRF-Token': A.csrf },
        body: fd,
      });
      const d = await res.json();
      if (!d.ok) throw new Error(d.error || 'تعذر رفع الصورة');
      const urlInp = $('#prodImgUrl');
      if (urlInp) urlInp.value = d.image;
      const em = $('#adminProductForm')?.elements.emoji?.value || '📦';
      updateProdImgPreview(d.image, em);
      if (st) st.textContent = '✅ تم رفع الصورة بنجاح — اضغط «حفظ المنتج» لتأكيدها';
      toast('✅ تم رفع صورة المنتج بنجاح');
    } catch (err) {
      if (st) st.textContent = '⚠ ' + err.message;
      toast('⚠ ' + err.message);
    } finally {
      e.target.value = '';
    }
  });

  /* ============ جدول أكواد الخصم ============ */
  function renderCoupons() {
    if (!isAdmin) return;
    const cnt = $('#tabCouponsCount');
    if (cnt) cnt.textContent = coupons.length;
    const tbody = $('#couponsTableBody');
    if (!tbody) return;
    if (!coupons.length) {
      tbody.innerHTML = '<tr><td colspan="5" class="muted" style="text-align:center;padding:1.5rem">لا توجد أكواد خصم بعد.</td></tr>';
      return;
    }
    tbody.innerHTML = coupons.map(c => `<tr>
      <td dir="ltr"><b>${esc(c.code)}</b><br><small class="muted">${esc(c.label || '')}</small></td>
      <td class="nowrap">${c.type === 'percent' ? `${c.value}%` : fmt(c.value)}${c.min_order > 0 ? `<br><small class="muted">حد أدنى ${fmt(c.min_order)}</small>` : ''}</td>
      <td>${Number(c.uses || 0)} مرة</td>
      <td>
        <button type="button" class="btn btn-sm ${c.active ? 'btn-gold' : 'btn-ghost'}" data-toggle-coupon="${esc(c.code)}">
          ${c.active ? '✅ فعّال' : '⏸️ متوقف'}
        </button>
      </td>
      <td><button type="button" class="btn btn-danger btn-sm" data-del-coupon="${esc(c.code)}">🗑️</button></td>
    </tr>`).join('');
  }

  /* ============ تفويض الأحداث ============ */
  document.addEventListener('click', async e => {
    const t = e.target.closest('[data-restock],[data-order-view],[data-edit-prod],[data-del-prod],[data-toggle-coupon],[data-del-coupon],[data-toggle-sa],[data-admin-close],#addProductBtn');
    if (!t) { if (e.target.classList.contains('modal')) e.target.hidden = true; return; }
    const d = t.dataset;

    if ('adminClose' in d) {
      $$('.modal').forEach(m => { m.hidden = true; });
    } else if (t.id === 'addProductBtn') {
      openProductModal(null);
    } else if (d.orderView) {
      openOrderDetail(d.orderView);
    } else if (d.editProd) {
      const p = products.find(x => Number(x.id) === Number(d.editProd));
      if (p) openProductModal(p);
    } else if (d.restock) {
      e.stopPropagation();
      t.disabled = true;
      try {
        const res = await apiPost('api/admin.php', { action: 'restock_product', id: +d.restock, delta: +d.delta });
        toast(`✔ تم تحديث المخزون إلى ${res.stock} قطعة`);
        pollLive(true);
      } catch (err) {
        toast('⚠ ' + err.message);
      } finally {
        t.disabled = false;
      }
    } else if (d.delProd) {
      if (!confirm('هل أنت متأكد من حذف هذا المنتج؟')) return;
      try {
        await apiPost('api/admin.php', { action: 'delete_product', id: +d.delProd });
        toast('✔ تم حذف المنتج');
        pollLive(true);
      } catch (err) {
        toast('⚠ ' + err.message);
      }
    } else if (d.toggleCoupon) {
      try {
        const res = await apiPost('api/admin.php', { action: 'toggle_coupon', code: d.toggleCoupon });
        toast(res.active ? `✅ تم تفعيل ${d.toggleCoupon}` : `⏸️ تم إيقاف ${d.toggleCoupon}`);
        pollLive(true);
      } catch (err) {
        toast('⚠ ' + err.message);
      }
    } else if (d.toggleSa) {
      try {
        await apiPost('api/admin.php', { action: 'toggle_stock_alert', id: d.toggleSa });
        toast('✔ تم تحديث حالة تنبيه العميل');
        pollLive(true);
      } catch (err) { toast('⚠ ' + err.message); }
    } else if (d.delCoupon) {
      if (!confirm(`هل تريد حذف كود الخصم ${d.delCoupon}؟`)) return;
      try {
        await apiPost('api/admin.php', { action: 'delete_coupon', code: d.delCoupon });
        toast('✔ تم حذف كود الخصم');
        pollLive(true);
      } catch (err) {
        toast('⚠ ' + err.message);
      }
    }
  });

  document.addEventListener('change', async e => {
    const hfSel = e.target.closest('[data-hf-status]');
    if (hfSel) {
      try {
        await apiPost('api/admin.php', { action: 'update_handoff_status', id: hfSel.dataset.hfStatus, status: hfSel.value });
        toast('✔ تم تحديث حالة تذكرة التحويل');
        pollLive(true);
      } catch (err) { toast('⚠ ' + err.message); }
      return;
    }
    const sel = e.target.closest('[data-order-status]');
    if (!sel) return;
    const orderId = sel.dataset.orderStatus;
    const newStatus = sel.value;
    const ord = orders.find(o => o.id === orderId);
    const prev = ord ? ord.status : 'new';
    sel.disabled = true;
    try {
      const res = await apiPost('api/admin.php', { action: 'update_order_status', order_id: orderId, status: newStatus });
      toast(`✔ تم تحديث حالة الطلب ${orderId} إلى «${A.statuses[res.status] || res.status}»` + (res.stock_changed ? ' (تم تحديث المخزون)' : ''));
      pollLive(true);
    } catch (err) {
      sel.value = prev;
      toast('⚠ ' + err.message);
    } finally {
      sel.disabled = false;
    }
  });

  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') $$('.modal').forEach(m => { m.hidden = true; });
  });

  $('#orderSearch')?.addEventListener('input', renderOrders);
  $('#orderStatusFilter')?.addEventListener('change', renderOrders);
  $('#prodSearch')?.addEventListener('input', renderProducts);
  $('#prodLowOnly')?.addEventListener('change', renderProducts);

  $('#adminProductForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const f = e.target;
    const errEl = $('#prodFormError');
    const btn = f.querySelector('button[type=submit]');
    const data = Object.fromEntries(new FormData(f));
    errEl.hidden = true;
    btn.disabled = true;
    btn.textContent = 'جاري الحفظ…';
    try {
      const res = await apiPost('api/admin.php', { action: 'save_product', product: data });
      $('#adminProductModal').hidden = true;
      toast(`✔ تم حفظ المنتج «${res.product.name}» بنجاح`);
      pollLive(true);
    } catch (err) {
      errEl.textContent = '⚠ ' + err.message;
      errEl.hidden = false;
    } finally {
      btn.disabled = false;
      btn.textContent = '💾 حفظ المنتج';
    }
  });

  $('#couponAdminForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const f = e.target;
    const btn = f.querySelector('button[type=submit]');
    const data = Object.fromEntries(new FormData(f));
    btn.disabled = true;
    try {
      const res = await apiPost('api/admin.php', { action: 'save_coupon', coupon: data });
      f.reset();
      toast(`✔ تم حفظ كود الخصم ${res.coupon.code}`);
      pollLive(true);
    } catch (err) {
      toast('⚠ ' + err.message);
    } finally {
      btn.disabled = false;
    }
  });

  /* ============ إعدادات Google Gemini والمتجر ============ */
  let aiState = A.ai || { enabled: Boolean(A.aiEnabled), source: 'none', masked: '', model: 'gemini-2.5-flash' };

  function renderAiSettings() {
    const badge = $('#aiStatusBadge');
    const note = $('#aiSourceNote');
    const dot = $('#tabAiDot');
    const clearBtn = $('#clearGeminiBtn');
    const modelSel = $('#geminiModelSelect');
    const srcLabels = { env: 'متغير البيئة GEMINI_API_KEY', settings: 'لوحة الإدارة (data/.settings.json)', config: 'ملف config.php', none: 'غير مفعّل' };

    if (badge) {
      badge.className = 'status ' + (aiState.enabled ? 'st-delivered' : 'st-cancelled');
      badge.textContent = aiState.enabled ? '✅ مفعّل وجاهز' : '⚪ غير مفعّل';
    }
    if (dot) dot.classList.toggle('on', Boolean(aiState.enabled));
    if (note) {
      note.innerHTML = aiState.enabled
        ? `المفتاح النشط: <code dir="ltr">${esc(aiState.masked)}</code> • المصدر: <b>${esc(srcLabels[aiState.source] || aiState.source)}</b> • النموذج: <code dir="ltr">${esc(aiState.model)}</code>`
        : 'أدخل مفتاح Google Gemini أدناه لتفعيل التقرير التنفيذي بالذكاء الاصطناعي ومساعد التسوق الذكي (Gemini) في المتجر.';
    }
    if (clearBtn) clearBtn.hidden = aiState.source !== 'settings';
    if (modelSel && aiState.model) {
      if (![...modelSel.options].some(o => o.value === aiState.model)) {
        const opt = document.createElement('option');
        opt.value = aiState.model;
        opt.textContent = aiState.model;
        modelSel.appendChild(opt);
      }
      modelSel.value = aiState.model;
    }

    // تحديث زر التقرير في تبويب التقارير الحية مباشرةً
    if (aiBtn) {
      aiBtn.disabled = !aiState.enabled;
      aiBtn.title = aiState.enabled ? '' : 'أضف مفتاح Gemini من تبويب الإعدادات';
    }
  }

  $('#gotoAiSettingsBtn')?.addEventListener('click', () => switchTab('settings'));

  $('#toggleKeyVis')?.addEventListener('click', () => {
    const inp = $('#geminiKeyInput');
    if (!inp) return;
    inp.type = inp.type === 'password' ? 'text' : 'password';
  });

  $('#aiSettingsForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const f = e.target;
    const btn = f.querySelector('button[type=submit]');
    const apiKey = $('#geminiKeyInput').value.trim();
    const model = $('#geminiModelSelect').value;
    btn.disabled = true;
    try {
      const res = await apiPost('api/admin.php', { action: 'save_ai_settings', api_key: apiKey, model });
      aiState = res.ai;
      $('#geminiKeyInput').value = '';
      renderAiSettings();
      if (aiState.enabled && aiOut) {
        aiOut.innerHTML = `<p class="muted">تم تفعيل Gemini (<code>${esc(aiState.model)}</code>) بنجاح! اضغط «✨ توليد التقرير» الآن.</p>`;
      }
      toast('✅ تم حفظ إعدادات Google Gemini بنجاح');
    } catch (err) {
      toast('⚠ ' + err.message);
    } finally {
      btn.disabled = false;
    }
  });

  $('#testGeminiBtn')?.addEventListener('click', async () => {
    const btn = $('#testGeminiBtn');
    const box = $('#aiTestResult');
    const apiKey = $('#geminiKeyInput').value.trim();
    const model = $('#geminiModelSelect').value;
    btn.disabled = true;
    btn.textContent = '⏳ جاري الاختبار…';
    box.hidden = false;
    box.className = 'ai-test-box';
    box.textContent = 'جاري إرسال طلب اختبار إلى Google Gemini…';
    try {
      const res = await fetch('api/admin.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': A.csrf },
        body: JSON.stringify({ action: 'test_gemini', api_key: apiKey, model }),
      });
      const d = await res.json();
      if (d.ok) {
        box.className = 'ai-test-box ok';
        box.innerHTML = `✅ <b>الاتصال ناجح!</b><br>النموذج: <code dir="ltr">${esc(d.model)}</code> • زمن الاستجابة: <b>${Number(d.ms)} مللي ثانية</b> • رد النموذج: «${esc(d.reply)}»`;
      } else {
        box.className = 'ai-test-box err';
        box.innerHTML = `❌ <b>فشل الاتصال</b>${d.status ? ` (HTTP ${Number(d.status)})` : ''}:<br>${esc(d.error || 'خطأ غير معروف')}`;
      }
    } catch (err) {
      box.className = 'ai-test-box err';
      box.textContent = '❌ تعذر تنفيذ الاختبار: ' + err.message;
    } finally {
      btn.disabled = false;
      btn.textContent = '🧪 اختبار الاتصال الآن';
    }
  });

  $('#clearGeminiBtn')?.addEventListener('click', async () => {
    if (!confirm('هل تريد إزالة مفتاح Google Gemini المحفوظ؟ سيعود الموقع للعمل بالمساعد المحلي تلقائياً.')) return;
    try {
      const res = await apiPost('api/admin.php', { action: 'clear_ai_key' });
      aiState = res.ai;
      renderAiSettings();
      $('#aiTestResult').hidden = true;
      toast('🗑️ تمت إزالة مفتاح Gemini المحفوظ');
    } catch (err) {
      toast('⚠ ' + err.message);
    }
  });

  $('#storeSettingsForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const f = e.target;
    const btn = f.querySelector('button[type=submit]');
    const data = Object.fromEntries(new FormData(f));
    btn.disabled = true;
    try {
      const res = await apiPost('api/admin.php', { action: 'save_store_settings', ...data });
      A.lowStock = Number(res.store.low_stock_limit);
      toast('✅ تم حفظ إعدادات المتجر بنجاح');
      pollLive(true);
    } catch (err) {
      toast('⚠ ' + err.message);
    } finally {
      btn.disabled = false;
    }
  });

  /* ============ تحليلات الويب وتتبع سلوك المستخدمين ============ */
  function fmtDur(sec) {
    sec = Number(sec || 0);
    if (sec < 60) return `${sec} ث`;
    const m = Math.floor(sec / 60);
    const s = sec % 60;
    return `${m} د ${s} ث`;
  }

  function renderWebAnalytics() {
    const wa = webAnalytics;
    if (!wa || !wa.summary) return;
    const sm = wa.summary;

    const setTxt = (id, v) => { const el = $(id); if (el) el.textContent = v; };
    setTxt('#tabActiveNow', String(sm.sessions || 0));
    setTxt('#waActiveNow', String(sm.active_now || 0));
    setTxt('#waPageViews', Number(sm.page_views || 0).toLocaleString(A.locale || 'ar-LY'));
    setTxt('#waVisitors', Number(sm.unique_visitors || 0).toLocaleString(A.locale || 'ar-LY'));
    setTxt('#waSessions', Number(sm.sessions || 0).toLocaleString(A.locale || 'ar-LY'));
    setTxt('#waConvRate', `${Number(sm.conversion_rate_pct || 0)}%`);
    setTxt('#waAbandonRate', `${Number(sm.cart_abandonment_pct || 0)}%`);
    setTxt('#waAvgDur', fmtDur(sm.avg_session_sec));
    setTxt('#waAvgScroll', `${Number(sm.avg_scroll_pct || 0)}%`);
    setTxt('#waChatCount', Number(sm.chat_interactions || 0).toLocaleString(A.locale || 'ar-LY'));

    const clrBtn = $('#clearSampleAnalyticsBtn');
    if (clrBtn) clrBtn.hidden = !(sm.sample_events_count > 0);

    // قمع التحويل
    const fWrap = $('#waFunnelWrap');
    if (fWrap) {
      const funnel = Array.isArray(wa.funnel) ? wa.funnel : [];
      fWrap.innerHTML = funnel.map(st => `
        <div class="funnel-step">
          <div class="funnel-meta">
            <span>${esc(st.step)}</span>
            <span>${Number(st.count)} جلسة (${Number(st.pct)}%)</span>
          </div>
          <div class="funnel-track"><i style="width:${Math.max(st.count > 0 ? 4 : 0, Number(st.pct))}%"></i></div>
        </div>`).join('');
    }

    // الأجهزة ومصادر الزيارات
    const dWrap = $('#waDevicesWrap');
    if (dWrap && wa.devices) {
      const mob = wa.devices.mobile || { count: 0, pct: 0 };
      const dsk = wa.devices.desktop || { count: 0, pct: 0 };
      const tab = wa.devices.tablet || { count: 0, pct: 0 };
      dWrap.innerHTML = `
        <div class="dev-bar">
          <div class="dev-seg-mobile" style="width:${mob.pct}%" title="جوال ${mob.pct}%"></div>
          <div class="dev-seg-desktop" style="width:${dsk.pct}%" title="كمبيوتر ${dsk.pct}%"></div>
          <div class="dev-seg-tablet" style="width:${tab.pct}%" title="تابلت ${tab.pct}%"></div>
        </div>
        <div class="dev-legend">
          <span><i style="background:#2563eb"></i> 📱 جوال: ${mob.count} (${mob.pct}%)</span>
          <span><i style="background:var(--gold)"></i> 💻 كمبيوتر: ${dsk.count} (${dsk.pct}%)</span>
          <span><i style="background:#16a34a"></i> 📲 تابلت: ${tab.count} (${tab.pct}%)</span>
        </div>`;
    }

    const rWrap = $('#waReferrersWrap');
    if (rWrap) {
      const refs = Array.isArray(wa.referrers) ? wa.referrers : [];
      rWrap.innerHTML = refs.length
        ? refs.map(r => `
            <div class="hbar">
              <span class="hbar-label">${esc(r.source)}</span>
              <span class="hbar-track"><i style="width:${Math.max(4, Number(r.pct))}%"></i></span>
              <span class="hbar-val">${Number(r.sessions)} (${Number(r.pct)}%)</span>
            </div>`).join('')
        : '<p class="muted">لا توجد بيانات مصادر بعد.</p>';
    }

    // حركة الزيارات اليومية
    const dayWrap = $('#waDailyWrap');
    if (dayWrap) {
      const daily = Array.isArray(wa.daily) ? wa.daily : [];
      if (!daily.length) {
        dayWrap.innerHTML = '<p class="muted">لا توجد زيارات في هذه الفترة.</p>';
      } else {
        const mx = Math.max(1, ...daily.map(d => Number(d.views || 0)));
        dayWrap.innerHTML = `<div class="vbars">${daily.map(d => `
          <div class="vbar" title="${esc(d.date + ' — مشاهدات: ' + d.views + ' | جلسات: ' + d.sessions)}">
            <i style="height:${Math.max(6, Math.round((Number(d.views) / mx) * 100))}%"></i>
            <small>${esc(String(d.date).slice(5))}</small>
          </div>`).join('')}</div>`;
      }
    }

    // خريطة ساعات الذروة (24 ساعة)
    const hrWrap = $('#waHourlyWrap');
    if (hrWrap) {
      const hrs = Array.isArray(wa.hourly) ? wa.hourly : [];
      const mx = Math.max(1, ...hrs.map(Number));
      hrWrap.innerHTML = hrs.map((cnt, h) => {
        const ratio = Number(cnt) / mx;
        const alpha = cnt > 0 ? (0.12 + ratio * 0.72).toFixed(2) : '0';
        const bg = cnt > 0 ? `rgba(201, 162, 39, ${alpha})` : 'var(--surface)';
        return `<div class="hr-cell" style="background:${bg}" title="الساعة ${String(h).padStart(2, '0')}:00 — ${cnt} تفاعل">
          <small>${String(h).padStart(2, '0')}:00</small><b>${cnt}</b>
        </div>`;
      }).join('');
    }

    // أكثر المنتجات مشاهدة
    const tpBody = $('#waTopProductsBody');
    if (tpBody) {
      const tp = Array.isArray(wa.top_products) ? wa.top_products : [];
      tpBody.innerHTML = tp.length
        ? tp.map(p => `<tr>
            <td><b>${esc(p.name)}</b></td>
            <td>${Number(p.views)}</td>
            <td>${Number(p.carts)}</td>
            <td style="color:${p.view_to_cart_pct >= 25 ? 'var(--green)' : 'var(--muted)'};font-weight:700">${Number(p.view_to_cart_pct)}%</td>
          </tr>`).join('')
        : '<tr><td colspan="4" class="muted" style="text-align:center">لا توجد مشاهدات منتجات مسجلة بعد.</td></tr>';
    }

    // عبارات البحث + البحث بدون نتائج
    const sBody = $('#waSearchesBody');
    if (sBody) {
      const sq = Array.isArray(wa.top_searches) ? wa.top_searches : [];
      sBody.innerHTML = sq.length
        ? sq.map(s => `<tr>
            <td><b>«${esc(s.query)}»</b></td>
            <td>${Number(s.count)}</td>
            <td class="${s.avg_results === 0 ? 'neg' : ''}">${Number(s.avg_results)}</td>
          </tr>`).join('')
        : '<tr><td colspan="3" class="muted" style="text-align:center">لا توجد عمليات بحث مسجلة بعد.</td></tr>';
    }
    const zBox = $('#waZeroSearchBox');
    if (zBox) {
      const z = Array.isArray(wa.zero_result_searches) ? wa.zero_result_searches : [];
      if (z.length) {
        zBox.hidden = false;
        zBox.innerHTML = `<b>⚠️ فرص مبيعات ضائعة (بحث العملاء عنها ولم يجدوا نتائج):</b>
          <div class="zero-tags">${z.map(x => `<span>«${esc(x.query)}» (${x.zero_count}×)</span>`).join('')}</div>`;
      } else {
        zBox.hidden = true;
      }
    }

    // أكثر الأقسام تصفحاً
    const cWrap = $('#waTopCatsWrap');
    if (cWrap) {
      const cats = Array.isArray(wa.top_categories) ? wa.top_categories : [];
      const mx = Math.max(1, ...cats.map(c => Number(c.count || 0)));
      cWrap.innerHTML = cats.length
        ? cats.map(c => `
            <div class="hbar">
              <span class="hbar-label">${esc(c.category)}</span>
              <span class="hbar-track"><i style="width:${Math.max(6, Math.round((Number(c.count) / mx) * 100))}%"></i></span>
              <span class="hbar-val">${Number(c.count)} تصفح</span>
            </div>`).join('')
        : '<p class="muted">لا توجد تصفحات أقسام مسجلة بعد.</p>';
    }

    // سجل السلوك المباشر
    const recWrap = $('#waRecentEvents');
    if (recWrap) {
      const evs = Array.isArray(wa.recent_events) ? wa.recent_events : [];
      const devIcon = { mobile: '📱', desktop: '💻', tablet: '📲' };
      recWrap.innerHTML = evs.length
        ? evs.map(ev => `
            <div class="feed-item">
              <span class="feed-icon">${esc(ev.icon)}</span>
              <div class="feed-body">
                <b>${esc(ev.label)}${ev.sample ? ' <span class="sample-tag">تجريبي</span>' : ''}</b>
                <small>${esc(ev.detail || '—')}</small>
              </div>
              <div class="feed-meta">${devIcon[ev.device] || '💻'} ${esc(String(ev.date || '').slice(11, 16))}</div>
            </div>`).join('')
        : '<p class="muted">بانتظار تفاعل الزوار…</p>';
    }
  }

  $('#clearSampleAnalyticsBtn')?.addEventListener('click', async () => {
    if (!confirm('هل تريد حذف أحداث التحليلات التجريبية والإبقاء على زيارات المستخدمين الحقيقية فقط؟')) return;
    try {
      const d = await apiPost('api/admin.php', { action: 'clear_sample_analytics' });
      toast(`✔ تم حذف ${d.removed} حدثاً تجريبياً`);
      pollLive(true);
    } catch (e) { toast('⚠ ' + e.message); }
  });

  // التشغيل الأولي + بدء البث الحي
  updateSoundBtn();
  if (isAdmin) renderAiSettings();
  renderAnalytics(false, A.serverDate);
  renderWebAnalytics();
  renderOrders();
  renderProducts();
  renderHandoffsAndAlerts();
  if (isAdmin) renderCoupons();
  startLive();
})();
