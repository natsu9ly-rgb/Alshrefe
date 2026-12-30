/* ==========================================================
   الشريف للمواد المنزلية — منطق الواجهة والذكاء الاصطناعي
   - بحث ذكي يفهم العربية والميزانية والنطاق السعري
   - محرك توصيات شخصي + باقات موفّرة + مقارنة + مفضلة + تقييمات
   - أكواد خصم + تتبع طلبات + وضع ليلي
   - مساعد محادثة: Gemini عبر الخادم، ومساعد محلي ذكي احتياطي
   ========================================================== */
(() => {
  'use strict';

  const S = window.SHARIF || {};
  const PRODUCTS = Array.isArray(S.products) ? S.products : [];
  const COUPONS = Array.isArray(S.coupons) ? S.coupons : [];
  const REVIEWS = (S.reviews && typeof S.reviews === 'object') ? S.reviews : {};
  const MAX_QTY = Number(S.maxQty) || 20;
  const LOW_STOCK = Number(S.lowStock) || 5;
  const byId = Object.fromEntries(PRODUCTS.map(p => [Number(p.id), p]));

  const CAT_ICONS = {
    'مطبخ': '🍳', 'أجهزة كهربائية': '🔌', 'تنظيف': '🧽',
    'مفروشات': '🛏️', 'إضاءة': '💡', 'ديكور': '🖼️', 'تنظيم وتخزين': '📦',
  };
  const CAT_HUES = {
    'مطبخ': 25, 'أجهزة كهربائية': 210, 'تنظيف': 170,
    'مفروشات': 330, 'إضاءة': 48, 'ديكور': 280, 'تنظيم وتخزين': 120,
  };

  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const track = (ev, meta = {}) => { try { if (typeof window.SHARIF_TRACK === 'function') window.SHARIF_TRACK(ev, meta); } catch { /* ignore */ } };
  const fmt = n => Number(n || 0).toLocaleString(S.locale || 'ar-LY', { maximumFractionDigits: 2 }) + ' ' + (S.currency || 'د.ل');
  const hue = p => CAT_HUES[p.category] ?? 40;
  function mediaHTML(p, cls = '') {
    const em = `<span class="emoji">${esc((p && p.emoji) || '📦')}</span>`;
    if (!p || !p.image) return em;
    return `<img src="${esc(p.image)}" alt="${esc(p.name)}" loading="lazy" decoding="async" class="prod-img ${cls}" onerror="this.remove()">${em}`;
  }

  const store = {
    get(k, d) { try { const v = localStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch { return d; } },
    set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch { /* ignore */ } },
  };
  const sStore = {
    get(k, d) { try { const v = sessionStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch { return d; } },
    set(k, v) { try { sessionStorage.setItem(k, JSON.stringify(v)); } catch { /* ignore */ } },
  };

  async function safeFetchJson(url, opts = {}) {
    const res = await fetch(url, opts);
    const txt = await res.text();
    let data = null;
    try { data = JSON.parse(txt); } catch { /* non-json */ }
    if (!data || typeof data !== 'object') {
      throw new Error('استجابة غير متوقعة من الخادم (' + res.status + ')');
    }
    return { status: res.status, data };
  }

  /* ============ الحالة وتنظيف البيانات المخزنة ============ */
  let cart = store.get('sharif_cart', {});
  if (!cart || typeof cart !== 'object' || Array.isArray(cart)) cart = {};
  Object.keys(cart).forEach(id => {
    const p = byId[id];
    const q = parseInt(cart[id], 10);
    if (!p || !q || q < 1 || p.stock < 1) delete cart[id];
    else cart[id] = Math.min(q, p.stock, MAX_QTY);
  });

  let views = (Array.isArray(store.get('sharif_views', [])) ? store.get('sharif_views', []) : [])
    .map(Number).filter(id => Boolean(byId[id])).slice(-12);

  let wishlist = [...new Set((Array.isArray(store.get('sharif_wish', [])) ? store.get('sharif_wish', []) : [])
    .map(Number).filter(id => Boolean(byId[id])))];

  let compareIds = [...new Set((Array.isArray(store.get('sharif_cmp', [])) ? store.get('sharif_cmp', []) : [])
    .map(Number).filter(id => Boolean(byId[id])))].slice(0, 3);

  let recentOrders = Array.isArray(store.get('sharif_orders', [])) ? store.get('sharif_orders', []).slice(0, 5) : [];
  let appliedCouponCode = String(store.get('sharif_coupon', '') || '').toUpperCase();

  const state = {
    cat: 'all',
    q: '',
    sort: 'featured',
    sale: false,
    inStock: false,
    topRated: false,
    wishOnly: false,
    minPrice: null,
    maxPrice: null,
  };

  /* ============ الوضع الليلي ============ */
  function applyTheme(theme) {
    const isDark = theme === 'dark';
    document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
    const btn = $('#themeBtn');
    if (btn) {
      btn.textContent = isDark ? '☀️' : '🌙';
      btn.title = isDark ? 'الوضع النهاري' : 'الوضع الليلي';
    }
    store.set('sharif_theme', isDark ? 'dark' : 'light');
  }
  const savedTheme = store.get('sharif_theme', null);
  applyTheme(savedTheme || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));

  /* ============ معالجة اللغة العربية والبحث الذكي ============ */
  const normalize = s => String(s || '').toLowerCase()
    .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
    .replace(/[أإآٱ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/ؤ/g, 'و').replace(/ئ/g, 'ي')
    .replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
    .replace(/[^\p{L}\p{N}\s]/gu, ' ').replace(/\s+/g, ' ').trim();

  const stem = w => {
    if (w.length > 4 && /^(وال|بال|كال|فال)/.test(w)) return w.slice(3);
    if (w.length > 3 && /^(ال|لل)/.test(w)) return w.slice(2);
    return w;
  };

  const STOP = new Set([
    'اريد', 'عايز', 'عاوز', 'ابغي', 'ابي', 'نبي', 'محتاج', 'عندكم', 'عندك', 'هل', 'في', 'من', 'عن', 'الي', 'علي', 'لي',
    'ممكن', 'اقترح', 'انصح', 'انصحني', 'رشح', 'افضل', 'احسن', 'ارخص', 'اقل', 'تحت', 'حتي', 'سعر', 'جنيه', 'دينار',
    'دنانير', 'ليبي', 'دل', 'منتج', 'منتجات', 'شي', 'شيء', 'حاجه', 'ابحث', 'بكم', 'كم', 'اغلي', 'ما', 'هو', 'هي', 'لو',
    'سمحت', 'مناسب', 'جيد', 'رخيص', 'غالي', 'جميل', 'بيت', 'منزل', 'للبيت', 'او', 'و', 'مع', 'اي', 'ايش', 'شو', 'شنو',
    'اعطني', 'وريني', 'ابغى', 'يا', 'لك', 'كل', 'عندي', 'ميزانيه', 'ميزانيتي', 'بحدود', 'حدود', 'اكثر', 'فوق', 'يزيد',
    'لا', 'جهاز', 'اجهزه', 'ادوات', 'اداه', 'بين', 'جهز', 'جهزلي', 'تجهيز', 'باقه', 'مجموعه', 'طقم', 'ب', 'ل',
  ]);

  const SYN = {
    'طبخ': ['مطبخ', 'حلل', 'طبخ'], 'طنجره': ['مطبخ', 'حلل'], 'طناجر': ['مطبخ', 'حلل'], 'اكل': ['مطبخ', 'تخزين'],
    'نظافه': ['تنظيف'], 'تنظيف': ['تنظيف'], 'غسيل': ['غسيل', 'تنظيف'], 'مسح': ['تنظيف', 'ممسحه'],
    'نوم': ['مفروشات', 'سرير', 'نوم'], 'سرير': ['مفروشات', 'سرير'], 'مفرش': ['مفروشات', 'سرير'], 'بطانيه': ['مفروشات'],
    'نور': ['اضاءه'], 'لمبه': ['اضاءه', 'لمبه'], 'اضاءه': ['اضاءه'], 'مصباح': ['اضاءه', 'لمبه'],
    'زينه': ['ديكور'], 'ديكور': ['ديكور'], 'هديه': ['هديه'], 'تخزين': ['تخزين', 'تنظيم'], 'ترتيب': ['تنظيم', 'تخزين'],
    'كهربا': ['كهرباء'], 'كهربائي': ['كهرباء'], 'كهربائيه': ['كهرباء'],
    'قلي': ['قلايه', 'قلي'], 'قلايه': ['قلايه', 'قلي'], 'شاي': ['غلايه'], 'قهوه': ['غلايه'], 'سخان': ['غلايه'],
    'عصير': ['خلاط', 'عصير'], 'حمام': ['حمام', 'فوط', 'صابون'], 'منشفه': ['فوط', 'حمام'], 'مناشف': ['فوط', 'حمام'],
    'ارضيات': ['ارضيات'], 'ارضيه': ['ارضيات'], 'ملابس': ['ملابس', 'غسيل'], 'كي': ['مكواه'], 'كوي': ['مكواه'], 'مكوي': ['مكواه'],
    'عروسه': ['تجهيز عروسه', 'هديه'], 'عرايس': ['تجهيز عروسه', 'هديه'], 'عرس': ['تجهيز عروسه', 'هديه'],
    'صالون': ['صالون'], 'سجاد': ['سجاد'], 'زربيه': ['سجاد'], 'صحي': ['صحي'], 'ضيوف': ['ضيافه'], 'مطبخ': ['مطبخ'],
    'اسبريسو': ['قهوه', 'اسبريسو'], 'اطباق': ['اطباق', 'سفره', 'مطبخ'], 'صحون': ['اطباق', 'سفره'], 'ميكروويف': ['ميكروويف', 'فرن'],
    'مخده': ['وساده', 'مخده', 'نوم'], 'مخدات': ['وساده', 'مخده', 'نوم'], 'ستاره': ['ستائر', 'مفروشات'], 'ستائر': ['ستائر', 'مفروشات'],
    'مرايه': ['مراه', 'ديكور'], 'مراه': ['مراه', 'ديكور'], 'شموع': ['شموع', 'ديكور'], 'شمعه': ['شموع', 'ديكور'],
    'لوحات': ['لوحات', 'ديكور'], 'لوحه': ['لوحات', 'ديكور'], 'ثريا': ['ثريا', 'اضاءه'], 'نجفه': ['ثريا', 'اضاءه'],
    'بهارات': ['بهارات', 'تنظيم'], 'مكياج': ['مكياج', 'تنظيم'], 'نبات': ['نبات', 'ديكور'], 'زرع': ['نبات', 'ديكور'],
  };

  PRODUCTS.forEach(p => {
    p._n = {
      name: normalize(p.name),
      cat: normalize(p.category),
      tags: normalize((p.tags || []).join(' ')),
      desc: normalize(p.description),
    };
  });

  function parseIntent(q) {
    let n = normalize(q);
    let max = null, min = null;

    // نطاق سعري: "بين 50 و 150" أو "من 50 الى 150"
    const mRange = n.match(/(?:بين|من)\s*(\d{2,6})(?!\d)\s*(?:و|الي|حتي)\s*(\d{2,6})(?!\d|\s*(?:وات|سم|لتر|مل|قطع|قطعه|ادوار))/);
    if (mRange) {
      const a = +mRange[1], b = +mRange[2];
      min = Math.min(a, b);
      max = Math.max(a, b);
      n = n.replace(mRange[0], ' ');
    } else {
      const mMax = n.match(/(?:^|\s)(?:اقل من|تحت|حتي|لا يزيد عن|ما يزيد عن|بحدود|في حدود|ميزانيتي|ميزانيه|بميزانيه|بحد اقصي|ب)\s*(\d{2,6})(?!\d|\s*(?:وات|سم|لتر|مل|قطع|قطعه|ادوار|لون))/);
      if (mMax) { max = +mMax[1]; n = n.replace(mMax[0], ' '); }
      const mMin = n.match(/(?:اكثر من|فوق|اعلي من|يبدا من)\s*(\d{2,6})(?!\d|\s*(?:وات|سم|لتر|مل|قطع|قطعه|ادوار|لون))/);
      if (mMin) { min = +mMin[1]; n = n.replace(mMin[0], ' '); }
    }

    n = n.replace(/\d+/g, ' ');
    const tokens = n.split(' ').map(stem).filter(t => t.length > 1 && !STOP.has(t));
    const terms = new Set(tokens);
    tokens.forEach(t => (SYN[t] || []).forEach(s => terms.add(s)));
    const fullNorm = normalize(q);
    return {
      tokens,
      terms: [...terms],
      max,
      min,
      cheap: /(رخيص|ارخص|اقتصادي|توفير|سعر قليل)/.test(fullNorm),
      premium: /(فاخر|اغلي|ممتاز|بريميوم|افخم)/.test(fullNorm),
    };
  }

  function scoreProduct(p, it) {
    if (it.max != null && p.price > it.max) return 0;
    if (it.min != null && p.price < it.min) return 0;
    if (!it.tokens.length) return (it.max != null || it.min != null || it.cheap || it.premium) ? 1 : 0;
    let s = 0;
    for (const t of it.terms) {
      if (p._n.name.includes(t)) s += 3;
      if (p._n.cat.includes(t)) s += 4;
      if (p._n.tags.includes(t)) s += 2;
      if (p._n.desc.includes(t)) s += 0.5;
    }
    return s;
  }

  function keepRelevant(list) {
    const top = Math.max(0, ...list.map(x => x.s));
    return top >= 2 ? list.filter(x => x.s >= top * 0.4) : list;
  }

  /* ============ محرك التوصيات ============ */
  function similarity(a, b) {
    let s = 0;
    if (a.category === b.category) s += 3;
    const ta = new Set(a.tags || []);
    s += (b.tags || []).filter(t => ta.has(t)).length * 1.5;
    if ((a.pairs || []).includes(b.id) || (b.pairs || []).includes(a.id)) s += 4;
    s += Math.min(a.price, b.price) / Math.max(1, a.price, b.price);
    return s;
  }

  function recommend(seedIdsList, n = 4, exclude = []) {
    const seeds = seedIdsList.map(id => byId[id]).filter(Boolean);
    const ex = new Set([...seedIdsList, ...exclude].map(Number));
    const pool = PRODUCTS.filter(p => !ex.has(p.id) && p.stock > 0);
    if (!seeds.length) {
      return pool.slice().sort((a, b) =>
        (b.rating * Math.log(Math.max(1, b.reviews) + 1)) - (a.rating * Math.log(Math.max(1, a.reviews) + 1))
      ).slice(0, n);
    }
    return pool.map(p => ({
      p,
      s: seeds.reduce((acc, sd, i) => acc + similarity(sd, p) / (1 + i * 0.35), 0) + (p.rating || 4) * 0.2,
    })).sort((a, b) => b.s - a.s).slice(0, n).map(x => x.p);
  }

  function seedIds() {
    const c = Object.keys(cart).map(Number).filter(id => byId[id]);
    return [...new Set([...c, ...wishlist.slice().reverse(), ...views.slice().reverse()])].slice(0, 6);
  }

  function renderRecommendations() {
    const seeds = seedIds();
    const items = recommend(seeds, 4);
    const cartIds = Object.keys(cart).map(Number).filter(id => byId[id]);
    let reason = '⭐ الأعلى تقييماً من عملائنا — تصفّح المنتجات لنتعرف على ذوقك';
    if (cartIds.length && byId[cartIds[0]]) {
      reason = `🛒 لأن في سلتك «${byId[cartIds[0]].name}»`;
    } else if (wishlist.length && byId[wishlist[wishlist.length - 1]]) {
      reason = `❤️ بناءً على مفضلتك «${byId[wishlist[wishlist.length - 1]].name}»`;
    } else if (views.length && byId[views[views.length - 1]]) {
      reason = `👀 بناءً على اهتمامك بـ «${byId[views[views.length - 1]].name}»`;
    }
    $('#recoReason').textContent = reason;
    $('#recoGrid').innerHTML = items.map(p => cardHTML(p, true)).join('');
  }

  /* ============ عروض الفلاش وحاسبة تجهيز البيت ============ */
  function renderFlashDeals() {
    const deals = PRODUCTS.filter(p => p.stock > 0 && p.old_price && p.old_price > p.price)
      .sort((a, b) => (1 - b.price / b.old_price) - (1 - a.price / a.old_price)).slice(0, 4);
    const sec = $('#flashDeals');
    if (!deals.length) { if (sec) sec.hidden = true; return; }
    sec.hidden = false;
    $('#flashGrid').innerHTML = deals.map(p => {
      const off = Math.round((1 - p.price / p.old_price) * 100);
      return `
        <div class="flash-item" data-view="${Number(p.id)}">
          <div class="line-emoji" style="--hue:${hue(p)}">${mediaHTML(p)}</div>
          <div style="flex:1;min-width:0">
            <span class="flash-off">وفّر ${off}%</span>
            <strong style="display:block;font-size:.94rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(p.name)}</strong>
            <div style="display:flex;align-items:baseline;gap:.45rem">
              <b style="color:var(--red)">${fmt(p.price)}</b>
              <del>${fmt(p.old_price)}</del>
            </div>
          </div>
          <button type="button" class="btn btn-gold btn-sm" data-add="${Number(p.id)}">+</button>
        </div>`;
    }).join('');
  }

  function startFlashClock() {
    const el = $('#flashClock');
    if (!el) return;
    const tick = () => {
      const now = new Date();
      const end = new Date(now);
      end.setHours(23, 59, 59, 999);
      const diff = Math.max(0, Math.floor((end.getTime() - now.getTime()) / 1000));
      const h = String(Math.floor(diff / 3600)).padStart(2, '0');
      const m = String(Math.floor((diff % 3600) / 60)).padStart(2, '0');
      const s = String(diff % 60).padStart(2, '0');
      el.textContent = `${h}:${m}:${s}`;
    };
    tick();
    setInterval(tick, 1000);
  }

  let builderCats = new Set(['مطبخ', 'أجهزة كهربائية', 'مفروشات']);
  function openRoomBuilder() {
    closeAll();
    track('builder_open');
    const allCats = [...new Set(PRODUCTS.map(p => p.category))];
    $('#builderCats').innerHTML = allCats.map(c =>
      `<button type="button" class="fchip ${builderCats.has(c) ? 'active' : ''}" data-bcat="${esc(c)}">${CAT_ICONS[c] || '🏷️'} ${esc(c)}</button>`
    ).join('');
    renderRoomBuilder();
    openModal('#roomBuilderModal');
  }

  function renderRoomBuilder() {
    const budget = Number($('#builderBudget')?.value || 600);
    $('#builderBudgetVal').textContent = fmt(budget);
    const chosenCats = builderCats.size ? [...builderCats] : [...new Set(PRODUCTS.map(p => p.category))];
    const pool = PRODUCTS.filter(p => p.stock > 0 && chosenCats.includes(p.category) && p.price <= budget)
      .sort((a, b) => (b.rating - a.rating) || (b.reviews - a.reviews));

    const picked = [];
    const seenCats = new Set();
    let sum = 0;
    // نأخذ منتجاً مميزاً من كل فئة مختارة أولاً لتحقيق التنوع
    for (const p of pool) {
      if (!seenCats.has(p.category) && sum + p.price <= budget) {
        picked.push(p);
        seenCats.add(p.category);
        sum += p.price;
      }
    }
    for (const p of pool) {
      if (picked.length >= 6) break;
      if (!picked.includes(p) && sum + p.price <= budget) {
        picked.push(p);
        sum += p.price;
      }
    }

    const resEl = $('#builderResult');
    if (!picked.length) {
      resEl.innerHTML = '<p class="muted">ارفع الميزانية قليلاً أو اختر أقساماً إضافية لبناء باقة متكاملة.</p>';
      return;
    }
    const ids = picked.map(p => p.id).join(',');
    const bestCp = COUPONS.filter(c => sum >= Number(c.min_order || 0))
      .map(c => ({ c, ev: evaluateCoupon(c.code, sum) }))
      .filter(x => x.ev.valid)
      .sort((a, b) => b.ev.discount - a.ev.discount)[0];

    resEl.innerHTML = picked.map(p => `
      <div class="mini" style="background:var(--surface);border:1px solid var(--line);border-radius:12px;padding:.5rem .7rem">
        <div class="line-emoji" style="--hue:${hue(p)}">${mediaHTML(p)}</div>
        <div><b>${esc(p.name)}</b><br><small class="muted">${esc(p.category)} • ★ ${p.rating}</small></div>
        <b>${fmt(p.price)}</b>
      </div>`).join('') + `
      <div class="builder-summary">
        <div>
          <strong>إجمالي الباقة (${picked.length} منتجات): ${fmt(sum)}</strong>
          <div class="muted" style="font-size:.84rem">
            المتبقي من الميزانية: ${fmt(budget - sum)}${sum >= S.freeShip ? ' • 🚚 شحن مجاني' : ''}${bestCp ? ` • 🎟️ كود ${bestCp.c.code} يوفّر لك ${fmt(bestCp.ev.discount)} إضافية!` : ''}
          </div>
        </div>
        <button type="button" class="btn btn-gold" data-add-bundle="${ids}">🛒 أضف الباقة كاملة للسلة</button>
      </div>`;
  }

  /* ============ الباقات الموفّرة (يُشترى معاً) ============ */
  function buildBundles() {
    const defs = [
      { id: 'kitchen', title: '🍳 باقة المطبخ المتكامل', ids: [1, 2, 28], badge: 'الأكثر طلباً' },
      { id: 'coffee',  title: '☕ باقة ركن القهوة والضيافة', ids: [21, 22, 16], badge: 'ضيافة فاخرة' },
      { id: 'clean',   title: '✨ باقة النظافة الشاملة', ids: [5, 6, 25], badge: 'توفير رائع' },
      { id: 'salon',   title: '🛋️ باقة أناقة الصالون', ids: [20, 35, 42], badge: 'تجديد ديكور' },
      { id: 'bride',   title: '🎁 باقة تجهيز العروسة', ids: [10, 32, 41], badge: 'هدية مثالية' },
    ];
    return defs.map(b => {
      const items = b.ids.map(id => byId[id]).filter(p => p && p.stock > 0);
      if (items.length < 2) return null;
      const total = items.reduce((a, p) => a + Number(p.price), 0);
      const oldTotal = items.reduce((a, p) => a + Number(p.old_price || p.price), 0);
      const saved = Math.max(0, oldTotal - total);
      return { ...b, items, total, oldTotal, saved };
    }).filter(Boolean);
  }

  function renderBundles() {
    const list = buildBundles();
    const sec = $('#bundles');
    if (!list.length) { if (sec) sec.hidden = true; return; }
    sec.hidden = false;
    $('#bundlesGrid').innerHTML = list.map(b => {
      const idsAttr = b.items.map(p => p.id).join(',');
      const saveText = b.saved > 0 ? `وفّر ${fmt(b.saved)}` : b.badge;
      return `
        <article class="bundle-card">
          <div class="bundle-head">
            <h3>${esc(b.title)}</h3>
            <span class="bundle-save">${esc(saveText)}</span>
          </div>
          <div class="bundle-items">
            ${b.items.map(p => `
              <div class="bundle-item" data-view="${Number(p.id)}">
                <span class="be" style="--hue:${hue(p)}">${mediaHTML(p)}</span>
                <span>${esc(p.name)}</span>
                <b>${fmt(p.price)}</b>
              </div>`).join('')}
          </div>
          <div class="bundle-foot">
            <div>
              <div class="price">${fmt(b.total)}</div>
              ${b.saved > 0 ? `<del>${fmt(b.oldTotal)}</del>` : `<small class="muted">${b.total >= S.freeShip ? '🚚 شحن مجاني' : ''}</small>`}
            </div>
            <button type="button" class="btn btn-gold btn-sm" data-add-bundle="${idsAttr}">🛒 أضف الباقة كاملة</button>
          </div>
        </article>`;
    }).join('');
  }

  /* ============ عرض المنتجات والفلترة ============ */
  function ratingHTML(p) {
    if (!p.reviews || Number(p.reviews) < 1) return `<div class="rating">★ جديد <small>(بدون تقييمات بعد)</small></div>`;
    return `<div class="rating">★ ${Number(p.rating).toFixed(1)} <small>(${Number(p.reviews)} تقييم)</small></div>`;
  }

  function cardHTML(p, reco = false) {
    const id = Number(p.id);
    const off = p.old_price && p.old_price > p.price ? Math.round((1 - p.price / p.old_price) * 100) : 0;
    const isWish = wishlist.includes(id);
    const isCmp = compareIds.includes(id);
    let cornerBadge = '';
    if (p.stock < 1) cornerBadge = '<span class="badge badge-out">نفدت الكمية</span>';
    else if (reco) cornerBadge = '<span class="badge badge-reco">✨ مقترح</span>';
    else if (p.stock <= LOW_STOCK) cornerBadge = `<span class="badge badge-low">متبقي ${Number(p.stock)}</span>`;

    return `
      <article class="card" data-id="${id}">
        <div class="card-media" style="--hue:${hue(p)}" data-view="${id}">
          ${mediaHTML(p)}
          ${off ? `<span class="badge badge-sale">خصم ${off}%</span>` : ''}
          ${cornerBadge}
          <div class="card-tools">
            <button type="button" class="tool-pill ${isWish ? 'active-wish' : ''}" data-wish="${id}" title="${isWish ? 'إزالة من المفضلة' : 'أضف للمفضلة'}" aria-label="المفضلة">${isWish ? '❤️' : '🤍'}</button>
            <button type="button" class="tool-pill ${isCmp ? 'active-cmp' : ''}" data-cmp="${id}" title="مقارنة المنتج" aria-label="مقارنة">⚖️</button>
          </div>
        </div>
        <div class="card-body">
          <span class="card-cat">${CAT_ICONS[p.category] || '🏷️'} ${esc(p.category)}</span>
          <h3 data-view="${id}">${esc(p.name)}</h3>
          ${ratingHTML(p)}
          <div class="price-row"><span class="price">${fmt(p.price)}</span>${p.old_price ? `<del>${fmt(p.old_price)}</del>` : ''}</div>
          <button type="button" class="btn btn-navy btn-sm" data-add="${id}" ${p.stock < 1 ? 'disabled' : ''}>${p.stock < 1 ? 'نفدت الكمية' : '🛒 أضف للسلة'}</button>
        </div>
      </article>`;
  }

  function hasActiveFilters() {
    return state.cat !== 'all' || state.q.trim() !== '' || state.sale || state.inStock || state.topRated || state.wishOnly
      || state.minPrice !== null || state.maxPrice !== null;
  }

  function filtered() {
    let list = PRODUCTS.map(p => ({ p, s: 1 }));
    if (state.cat !== 'all') list = list.filter(x => x.p.category === state.cat);
    if (state.sale) list = list.filter(x => x.p.old_price && x.p.old_price > x.p.price);
    if (state.inStock) list = list.filter(x => x.p.stock > 0);
    if (state.topRated) list = list.filter(x => Number(x.p.rating) >= 4.5);
    if (state.wishOnly) list = list.filter(x => wishlist.includes(Number(x.p.id)));
    if (state.minPrice !== null) list = list.filter(x => Number(x.p.price) >= state.minPrice);
    if (state.maxPrice !== null) list = list.filter(x => Number(x.p.price) <= state.maxPrice);

    const it = state.q.trim() ? parseIntent(state.q) : null;
    if (it) list = keepRelevant(list.map(x => ({ p: x.p, s: scoreProduct(x.p, it) })).filter(x => x.s > 0));

    const sorters = {
      'featured': (a, b) => (b.s - a.s) || (it && it.cheap ? a.p.price - b.p.price : 0) || (b.p.rating - a.p.rating),
      'price-asc': (a, b) => a.p.price - b.p.price,
      'price-desc': (a, b) => b.p.price - a.p.price,
      'rating': (a, b) => (b.p.rating - a.p.rating) || (b.p.reviews - a.p.reviews),
      'discount': (a, b) => ((b.p.old_price ? 1 - b.p.price / b.p.old_price : 0) - (a.p.old_price ? 1 - a.p.price / a.p.old_price : 0)),
    };
    return list.sort(sorters[state.sort] || sorters.featured).map(x => x.p);
  }

  function renderProducts() {
    const list = filtered();
    $('#productGrid').innerHTML = list.map(p => cardHTML(p)).join('');
    $('#emptyState').hidden = list.length > 0;
    $('#resultCount').textContent = `${list.length} منتج${hasActiveFilters() ? ' (مصفّى)' : ''}`;
    $('#shopTitle').textContent = state.q.trim()
      ? `نتائج البحث عن «${state.q.trim()}»`
      : state.wishOnly ? '❤️ المنتجات المفضلة'
      : (state.cat === 'all' ? 'جميع المنتجات' : `${CAT_ICONS[state.cat] || ''} ${state.cat}`);
    $('#resetFilters').hidden = !hasActiveFilters();
    $('#searchClear').hidden = !state.q.trim();

    $$('.fchip').forEach(btn => {
      const k = btn.dataset.filter;
      btn.classList.toggle('active', Boolean(state[k]));
    });
  }

  function renderCats() {
    const counts = {};
    PRODUCTS.forEach(p => { counts[p.category] = (counts[p.category] || 0) + 1; });
    const cats = Object.keys(counts);
    $('#cats').innerHTML = [`<button type="button" class="chip ${state.cat === 'all' ? 'active' : ''}" data-cat="all">🏠 الكل <small>(${PRODUCTS.length})</small></button>`]
      .concat(cats.map(c => `<button type="button" class="chip ${state.cat === c ? 'active' : ''}" data-cat="${esc(c)}">${CAT_ICONS[c] || '🏷️'} ${esc(c)} <small>(${counts[c]})</small></button>`)).join('');
  }

  function resetAllFilters() {
    state.cat = 'all';
    state.q = '';
    state.sale = false;
    state.inStock = false;
    state.topRated = false;
    state.wishOnly = false;
    state.minPrice = null;
    state.maxPrice = null;
    $('#searchInput').value = '';
    $('#minPrice').value = '';
    $('#maxPrice').value = '';
    renderCats();
    renderProducts();
  }

  /* ============ المفضلة والمقارنة ============ */
  function toggleWishlist(id) {
    id = Number(id);
    const p = byId[id]; if (!p) return;
    const idx = wishlist.indexOf(id);
    if (idx >= 0) {
      wishlist.splice(idx, 1);
      toast(`تمت إزالة «${p.name}» من المفضلة`);
    } else {
      wishlist.push(id);
      track('wishlist_add', { product_id: id, product_name: p.name });
      toast(`❤️ تمت إضافة «${p.name}» إلى المفضلة`);
    }
    store.set('sharif_wish', wishlist);
    renderWishlist();
    renderProducts();
    renderRecommendations();
  }

  function renderWishlist() {
    $('#wishCount').textContent = wishlist.length;
    if (!wishlist.length) {
      $('#wishItems').innerHTML = '<div class="cart-empty"><span>🤍</span>قائمة المفضلة فارغة<br><small>اضغط على قلب أي منتج لحفظه هنا</small></div>';
      $('#wishFoot').innerHTML = '';
      return;
    }
    $('#wishItems').innerHTML = wishlist.map(id => {
      const p = byId[id]; if (!p) return '';
      return `<div class="line">
        <div class="line-emoji" style="--hue:${hue(p)}" data-view="${id}">${mediaHTML(p)}</div>
        <div><h4 data-view="${id}" style="cursor:pointer">${esc(p.name)}</h4><small class="muted">${fmt(p.price)}</small></div>
        <div style="text-align:left">
          <button type="button" class="btn btn-gold btn-sm" data-add="${id}" ${p.stock < 1 ? 'disabled' : ''}>+ سلة</button><br>
          <button type="button" class="remove" data-wish="${id}">إزالة</button>
        </div>
      </div>`;
    }).join('');
    const availIds = wishlist.filter(id => byId[id] && byId[id].stock > 0);
    $('#wishFoot').innerHTML = availIds.length
      ? `<button type="button" class="btn btn-gold btn-block" data-add-bundle="${availIds.join(',')}">🛒 أضف كل المفضلة للسلة (${availIds.length})</button>`
      : '';
  }

  function toggleCompare(id) {
    id = Number(id);
    const p = byId[id]; if (!p) return;
    const idx = compareIds.indexOf(id);
    if (idx >= 0) {
      compareIds.splice(idx, 1);
    } else {
      if (compareIds.length >= 3) return toast('يمكنك مقارنة 3 منتجات كحد أقصى في نفس الوقت');
      compareIds.push(id);
      track('compare_add', { product_id: id, product_name: p.name });
      toast(`⚖️ تمت إضافة «${p.name}» للمقارنة`);
    }
    store.set('sharif_cmp', compareIds);
    renderCompareBar();
    renderProducts();
  }

  function renderCompareBar() {
    const bar = $('#compareBar');
    if (!compareIds.length) { bar.hidden = true; return; }
    bar.hidden = false;
    $('#compareCount').textContent = compareIds.length;
    $('#compareBarItems').innerHTML = compareIds.map(id => {
      const p = byId[id]; if (!p) return '';
      return `<span class="cmp-pill">${esc(p.emoji)} ${esc(p.name)} <button type="button" data-cmp="${id}" aria-label="إزالة">✕</button></span>`;
    }).join('');
  }

  function openCompareModal(customIds = null) {
    const ids = (customIds || compareIds).filter(id => byId[id]);
    if (ids.length < 2) return toast('اختر منتجين على الأقل للمقارنة');
    const items = ids.map(id => byId[id]);
    const minPrice = Math.min(...items.map(p => Number(p.price)));
    const maxRating = Math.max(...items.map(p => Number(p.rating)));
    $('#compareModalBody').innerHTML = `
      <table class="compare-table">
        <thead>
          <tr>
            <th>المقارنة</th>
            ${items.map(p => `<td><div class="cmp-thumb" style="--hue:${hue(p)}">${mediaHTML(p)}</div><b>${esc(p.name)}</b></td>`).join('')}
          </tr>
        </thead>
        <tbody>
          <tr><th>الفئة</th>${items.map(p => `<td>${esc(p.category)}</td>`).join('')}</tr>
          <tr><th>السعر</th>${items.map(p => `<td class="${Number(p.price) === minPrice ? 'cmp-best' : ''}">${fmt(p.price)}${p.old_price ? `<br><del>${fmt(p.old_price)}</del>` : ''}</td>`).join('')}</tr>
          <tr><th>التقييم</th>${items.map(p => `<td class="${Number(p.rating) === maxRating ? 'cmp-best' : ''}">★ ${Number(p.rating).toFixed(1)} (${Number(p.reviews)})</td>`).join('')}</tr>
          <tr><th>التوفر</th>${items.map(p => `<td>${p.stock > 0 ? `متوفر (${p.stock})` : 'نفدت الكمية'}</td>`).join('')}</tr>
          <tr><th>الوصف</th>${items.map(p => `<td style="text-align:right;font-size:.86rem">${esc(p.description)}</td>`).join('')}</tr>
          <tr><th>الشراء</th>${items.map(p => `<td><button type="button" class="btn btn-gold btn-sm" data-add="${p.id}" ${p.stock < 1 ? 'disabled' : ''}>🛒 أضف للسلة</button></td>`).join('')}</tr>
        </tbody>
      </table>`;
    closeAll();
    openModal('#compareModal');
  }

  /* ============ نافذة المنتج والتقييمات ============ */
  function trackView(id) {
    views = views.filter(v => v !== id).concat(id).slice(-12);
    store.set('sharif_views', views);
  }

  function renderProductReviewsHTML(productId) {
    const list = REVIEWS[productId] || [];
    const itemsHTML = list.length
      ? list.map(r => `
          <div class="review-item">
            <div class="review-head">
              <b>${esc(r.author)}</b>
              <span class="review-stars">${'★'.repeat(Math.min(5, Math.max(1, Number(r.rating))))}</span>
            </div>
            <p>${esc(r.comment)}</p>
            <small class="muted">${esc(String(r.date || '').slice(0, 10))}</small>
          </div>`).join('')
      : '<p class="muted" style="margin-bottom:.7rem">كن أول من يقيّم هذا المنتج!</p>';

    return `
      <div class="reviews-sec">
        <h4>💬 آراء العملاء (${list.length})</h4>
        <div class="reviews-list" id="reviewsList">${itemsHTML}</div>
        <form class="review-form form" id="reviewForm" data-pid="${productId}">
          <strong style="font-size:.95rem">✍️ أضف تقييمك</strong>
          <div class="star-picker" id="starPicker" data-rating="5">
            ${[1, 2, 3, 4, 5].map(n => `<button type="button" class="on" data-star="${n}" aria-label="${n} نجوم">★</button>`).join('')}
            <small class="muted" id="starLabel" style="margin-inline-start:.4rem">5 / 5</small>
          </div>
          <div class="form-row">
            <input name="author" required minlength="2" maxlength="50" placeholder="اسمك">
            <input name="comment" required minlength="5" maxlength="400" placeholder="اكتب تجربتك مع المنتج باختصار…">
          </div>
          <p class="form-error" id="reviewError" hidden></p>
          <button type="submit" class="btn btn-navy btn-sm" style="align-self:flex-start">نشر التقييم</button>
        </form>
      </div>`;
  }

  function openProduct(id) {
    id = Number(id);
    const p = byId[id]; if (!p) return;
    trackView(id);
    track('product_view', { product_id: id, product_name: p.name, category: p.category, price: Number(p.price) });
    const sim = recommend([id], 4);
    const isWish = wishlist.includes(id);
    const isCmp = compareIds.includes(id);
    const maxBuy = Math.min(Number(p.stock), MAX_QTY);

    $('#productModalBody').innerHTML = `
      <div class="pd">
        <div class="pd-media" style="--hue:${hue(p)}">${mediaHTML(p)}</div>
        <div>
          <span class="card-cat">${CAT_ICONS[p.category] || '🏷️'} ${esc(p.category)}</span>
          <h2>${esc(p.name)}</h2>
          ${ratingHTML(p)}
          <p>${esc(p.description)}</p>
          ${(p.tags && p.tags.length) ? `<div class="pd-tags">${p.tags.map(t => `<button type="button" data-tag-search="${esc(t)}">#${esc(t)}</button>`).join('')}</div>` : ''}
          <div class="price-row"><span class="price">${fmt(p.price)}</span>${p.old_price ? `<del>${fmt(p.old_price)}</del>` : ''}</div>
          <p class="${p.stock > LOW_STOCK ? 'stock-ok' : p.stock > 0 ? 'stock-low' : 'stock-out'}">
            ${p.stock > LOW_STOCK ? `✔ متوفر (${p.stock} قطعة)` : p.stock > 0 ? `⚠ متبقي ${p.stock} قطع فقط` : '✖ نفدت الكمية حالياً'}
          </p>
          <div class="pd-actions">
            ${p.stock > 0 ? `
              <span class="qty" style="margin:0">
                <button type="button" id="pdQtyPlus">+</button>
                <span id="pdQtyVal" data-max="${maxBuy}">1</span>
                <button type="button" id="pdQtyMinus">−</button>
              </span>` : ''}
            <button type="button" class="btn btn-gold" id="pdAddBtn" data-pd-add="${id}" ${p.stock < 1 ? 'disabled' : ''}>🛒 أضف للسلة</button>
            <a class="btn btn-wa btn-sm" target="_blank" rel="noopener noreferrer" href="https://wa.me/${esc(S.whatsapp || '218910000000')}?text=${encodeURIComponent(`مرحباً متجر الشريف، أرغب بطلب «${p.name}» بسعر ${fmt(p.price)}.`)}">💬 اطلب عبر واتساب</a>
            <button type="button" class="btn btn-ghost btn-sm" data-wish="${id}">${isWish ? '❤️ بالمفضلة' : '🤍 مفضلة'}</button>
            <button type="button" class="btn btn-ghost btn-sm" data-cmp="${id}">${isCmp ? '⚖️ مضاف للمقارنة' : '⚖️ قارن'}</button>
            <button type="button" class="btn btn-ghost btn-sm" data-share="${id}">🔗 مشاركة</button>
            <button type="button" class="btn btn-ghost btn-sm" data-ask="${id}">🤖 اسأل المساعد</button>
          </div>
          ${p.stock < 1 ? `
            <form class="stock-alert-box" id="stockAlertForm" data-pid="${id}">
              <strong>🔔 أخبرني فور توفر هذا المنتج</strong>
              <div class="stock-alert-row">
                <input name="customer_phone" required dir="ltr" placeholder="رقم هاتفك (09XXXXXXXX)">
                <button type="submit" class="btn btn-navy btn-sm">نبهني</button>
              </div>
            </form>` : ''}
        </div>
      </div>
      <div class="similar">
        <h4>✨ منتجات مشابهة ومكمّلة (ذكاء اصطناعي)</h4>
        <div class="similar-grid">${sim.map(s => `<div class="sim" data-view="${s.id}"><div class="sim-media" style="--hue:${hue(s)}">${mediaHTML(s)}</div><div class="sim-name">${esc(s.name)}</div><b>${fmt(s.price)}</b></div>`).join('')}</div>
      </div>
      ${renderProductReviewsHTML(id)}`;

    openModal('#productModal');
    renderRecommendations();
  }

  async function submitReview(form) {
    const pid = Number(form.dataset.pid);
    const errEl = $('#reviewError', form);
    const btn = form.querySelector('button[type=submit]');
    const rating = Number($('#starPicker', form)?.dataset.rating || 5);
    const fd = new FormData(form);
    errEl.hidden = true;
    btn.disabled = true;
    btn.textContent = 'جاري النشر…';
    try {
      const { data } = await safeFetchJson('api/review.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          product_id: pid,
          author: String(fd.get('author') || '').trim(),
          rating,
          comment: String(fd.get('comment') || '').trim(),
        }),
      });
      if (!data.ok) throw new Error(data.error || 'تعذر حفظ التقييم');
      if (!REVIEWS[pid]) REVIEWS[pid] = [];
      REVIEWS[pid].unshift(data.review);
      if (byId[pid] && data.product) {
        byId[pid].rating = data.product.rating;
        byId[pid].reviews = data.product.reviews;
      }
      toast('✔ شكراً لتقييمك! تم نشره بنجاح');
      renderProducts();
      renderRecommendations();
      openProduct(pid);
    } catch (ex) {
      errEl.textContent = '⚠ ' + ex.message;
      errEl.hidden = false;
    } finally {
      btn.disabled = false;
      btn.textContent = 'نشر التقييم';
    }
  }

  /* ============ السلة وأكواد الخصم ============ */
  const cartCount = () => Object.values(cart).reduce((a, b) => a + b, 0);
  const cartSubtotal = () => Object.entries(cart).reduce((a, [id, q]) => a + (byId[id]?.price || 0) * q, 0);

  function evaluateCoupon(code, subtotal) {
    const clean = String(code || '').trim().toUpperCase();
    if (!clean) return { valid: false, discount: 0, coupon: null, error: '' };
    const cp = COUPONS.find(c => String(c.code).toUpperCase() === clean);
    if (!cp) return { valid: false, discount: 0, coupon: null, error: 'كود الخصم غير صحيح أو منتهي' };
    if (subtotal < Number(cp.min_order || 0)) {
      return { valid: false, discount: 0, coupon: cp, error: `يتطلب حد أدنى ${fmt(cp.min_order)} لتفعيل ${cp.code}` };
    }
    let disc = cp.type === 'percent' ? Math.round(subtotal * (Number(cp.value) / 100) * 100) / 100 : Number(cp.value);
    if (cp.max_discount > 0 && disc > cp.max_discount) disc = cp.max_discount;
    disc = Math.min(disc, subtotal);
    return { valid: true, discount: Math.round(disc * 100) / 100, coupon: cp, error: '' };
  }

  function cartTotals() {
    const sub = Math.round(cartSubtotal() * 100) / 100;
    const cpEval = appliedCouponCode ? evaluateCoupon(appliedCouponCode, sub) : { valid: false, discount: 0, coupon: null, error: '' };
    const disc = cpEval.valid ? cpEval.discount : 0;
    const net = Math.max(0, Math.round((sub - disc) * 100) / 100);
    const ship = (net >= S.freeShip || sub === 0) ? 0 : Number(S.shipFee);
    const total = Math.round((net + ship) * 100) / 100;
    return { sub, disc, net, ship, total, cpEval };
  }

  function saveCart() {
    Object.keys(cart).forEach(id => {
      const p = byId[id];
      if (!p || cart[id] < 1 || p.stock < 1) delete cart[id];
      else cart[id] = Math.min(cart[id], p.stock, MAX_QTY);
    });
    store.set('sharif_cart', cart);
    renderCart();
    renderRecommendations();
  }

  function addToCart(id, qty = 1, silent = false) {
    id = Number(id);
    const p = byId[id]; if (!p) return false;
    const cur = cart[id] || 0;
    const limit = Math.min(Number(p.stock), MAX_QTY);
    if (limit < 1) { if (!silent) toast('عذراً، نفدت كمية هذا المنتج'); return false; }
    if (cur + qty > limit) {
      const msg = p.stock < MAX_QTY ? `الكمية المتاحة من «${p.name}» هي ${p.stock} فقط` : `الحد الأقصى للقطعة الواحدة هو ${MAX_QTY}`;
      if (!silent) toast(msg);
      return false;
    }
    cart[id] = cur + qty;
    saveCart();
    if (!silent) {
      track('add_to_cart', { product_id: id, product_name: p.name, qty, value: Number(p.price) * qty });
      toast(`✔ تمت إضافة «${p.name}» إلى السلة`);
      const b = $('#cartBtn'); b.classList.remove('bump'); void b.offsetWidth; b.classList.add('bump');
    }
    return true;
  }

  function addBundleToCart(ids) {
    let added = 0;
    ids.forEach(id => { if (addToCart(id, 1, true)) added++; });
    if (added > 0) {
      track('bundle_add', { items_count: added });
      toast(`🎁 تمت إضافة ${added} منتجات إلى السلة`);
      openCart();
    } else {
      toast('جميع منتجات هذه الباقة موجودة بالسلة بالحد الأقصى أو غير متوفرة');
    }
  }

  function renderCart() {
    $('#cartCount').textContent = cartCount();
    const ids = Object.keys(cart).filter(id => byId[id]);
    const t = cartTotals();

    const remain = S.freeShip - t.net;
    $('#shipProgress').innerHTML = t.sub === 0
      ? '🚚 الشحن مجاني للطلبات فوق ' + fmt(S.freeShip)
      : remain > 0
        ? `أضف <b>${fmt(remain)}</b> لتحصل على شحن مجاني 🚚<div class="bar"><i style="width:${Math.min(100, (t.net / S.freeShip) * 100)}%"></i></div>`
        : '🎉 مبروك! طلبك مؤهل للشحن المجاني<div class="bar"><i style="width:100%"></i></div>';

    if (!ids.length) {
      $('#cartItems').innerHTML = '<div class="cart-empty"><span>🛒</span>سلتك فارغة<br><small>ابدأ التسوق أو اسأل المساعد الذكي</small></div>';
      $('#cartCouponBox').hidden = true;
      $('#cartUpsell').innerHTML = '';
      $('#cartFoot').innerHTML = '';
      return;
    }

    $('#cartItems').innerHTML = ids.map(id => {
      const p = byId[id];
      return `<div class="line">
        <div class="line-emoji" style="--hue:${hue(p)}">${mediaHTML(p)}</div>
        <div><h4>${esc(p.name)}</h4><small class="muted">${fmt(p.price)}</small><br>
          <span class="qty"><button type="button" data-inc="${id}">+</button><span>${cart[id]}</span><button type="button" data-dec="${id}">−</button></span></div>
        <div style="text-align:left"><b>${fmt(p.price * cart[id])}</b><br><button type="button" class="remove" data-remove="${id}">حذف</button></div>
      </div>`;
    }).join('');

    // صندوق الكوبونات
    $('#cartCouponBox').hidden = false;
    const cpInput = $('#couponInput');
    if (appliedCouponCode && cpInput.value !== appliedCouponCode) cpInput.value = appliedCouponCode;
    const fb = $('#couponFeedback');
    if (appliedCouponCode) {
      if (t.cpEval.valid) {
        fb.innerHTML = `<div class="coupon-ok"><span>✅ كود ${esc(appliedCouponCode)}: خصم ${fmt(t.disc)}</span><button type="button" class="remove" id="clearCouponBtn">إلغاء</button></div>`;
      } else {
        fb.innerHTML = `<div class="coupon-err">⚠ ${esc(t.cpEval.error)} <button type="button" class="remove" id="clearCouponBtn">إزالة</button></div>`;
      }
    } else if (COUPONS.length) {
      fb.innerHTML = `<div class="coupon-hint">${COUPONS.slice(0, 3).map(c =>
        `<button type="button" data-use-coupon="${esc(c.code)}">🎟️ ${esc(c.code)}</button>`).join('')}</div>`;
    } else {
      fb.innerHTML = '';
    }

    const ups = recommend(ids.map(Number), 2);
    $('#cartUpsell').innerHTML = ups.length
      ? '<h5>✨ يُكمل طلبك (اقتراح ذكي)</h5>' + ups.map(p => `
          <div class="mini"><div class="line-emoji" style="--hue:${hue(p)}">${mediaHTML(p)}</div>
          <div>${esc(p.name)}<br><b>${fmt(p.price)}</b></div><button type="button" class="btn btn-gold btn-sm" data-add="${p.id}">+ أضف</button></div>`).join('')
      : '';

    const waLines = ids.map(id => `- ${byId[id].name} × ${cart[id]} = ${fmt(byId[id].price * cart[id])}`).join('\n');
    const waText = encodeURIComponent(`مرحباً متجر الشريف، أرغب بطلب السلة:\n${waLines}\n${t.disc > 0 ? `كود الخصم: ${appliedCouponCode} (−${fmt(t.disc)})\n` : ''}الإجمالي: ${fmt(t.total)}`);

    $('#cartFoot').innerHTML = `
      <div class="row"><span>المجموع الفرعي</span><span>${fmt(t.sub)}</span></div>
      ${t.disc > 0 ? `<div class="row discount-row"><span>🎟️ خصم (${esc(appliedCouponCode)})</span><span>− ${fmt(t.disc)}</span></div>` : ''}
      <div class="row"><span>الشحن</span><span>${t.ship ? fmt(t.ship) : 'مجاني'}</span></div>
      <div class="row total"><span>الإجمالي</span><span>${fmt(t.total)}</span></div>
      <button type="button" class="btn btn-gold btn-block" id="checkoutBtn">إتمام الطلب ←</button>
      <a class="btn btn-wa btn-block btn-sm" style="margin-top:.45rem" target="_blank" rel="noopener noreferrer" href="https://wa.me/${esc(S.whatsapp || '218910000000')}?text=${waText}">💬 إرسال الطلب عبر واتساب</a>`;
  }

  /* ============ إتمام الطلب ============ */
  function openCheckout() {
    if (!cartCount()) return toast('السلة فارغة');
    const t = cartTotals();
    track('checkout_start', { cart_total: t.total, items_count: cartCount() });
    $('#checkoutFormView').hidden = false;
    $('#checkoutSuccessView').hidden = true;
    $('#checkoutSummary').innerHTML = `
      <div class="row"><span>عدد القطع</span><span>${cartCount()}</span></div>
      <div class="row"><span>المجموع الفرعي</span><span>${fmt(t.sub)}</span></div>
      ${t.disc > 0 ? `<div class="row discount-row"><span>🎟️ خصم (${esc(appliedCouponCode)})</span><span>− ${fmt(t.disc)}</span></div>` : ''}
      <div class="row"><span>الشحن</span><span>${t.ship ? fmt(t.ship) : 'مجاني'}</span></div>
      <div class="row total" style="margin:0"><span>الإجمالي</span><span>${fmt(t.total)}</span></div>`;
    $('#checkoutError').hidden = true;
    closeAll();
    openModal('#checkoutModal');
  }

  async function submitOrder(e) {
    e.preventDefault();
    const f = e.target;
    const btn = f.querySelector('button[type=submit]');
    const data = Object.fromEntries(new FormData(f));
    const t = cartTotals();
    const validCoupon = t.cpEval.valid ? appliedCouponCode : '';

    btn.disabled = true;
    btn.textContent = 'جاري تأكيد الطلب…';
    $('#checkoutError').hidden = true;
    try {
      const { data: out } = await safeFetchJson('api/order.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          customer: data,
          coupon: validCoupon,
          payment_method: data.payment_method || 'cod',
          items: Object.entries(cart).map(([id, qty]) => ({ id: +id, qty })),
        }),
      });
      if (!out.ok) throw new Error(out.error || 'حدث خطأ أثناء إرسال الطلب');

      track('purchase', { order_id: out.order.id, total: Number(out.order.total), items_count: cartCount() });

      // تحديث المخزون محلياً وحفظ الطلب في سجل العميل لتسهيل التتبع
      Object.entries(cart).forEach(([id, q]) => { if (byId[id]) byId[id].stock = Math.max(0, byId[id].stock - q); });
      const digits = String(data.phone || '').replace(/\D/g, '');
      recentOrders.unshift({ id: out.order.id, phone: digits.slice(-4), total: out.order.total, date: out.order.date });
      recentOrders = recentOrders.slice(0, 5);
      store.set('sharif_orders', recentOrders);

      cart = {};
      appliedCouponCode = '';
      store.set('sharif_coupon', '');
      $('#couponInput').value = '';
      saveCart();
      renderProducts();
      renderBundles();
      f.reset();

      $('#checkoutFormView').hidden = true;
      $('#checkoutSuccessView').hidden = false;
      $('#checkoutSuccessView').innerHTML = `
        <div class="success">
          <div class="big">🎉</div>
          <h3>تم استلام طلبك بنجاح!</h3>
          <p>رقم الطلب: <code id="newOrderCode">${esc(out.order.id)}</code></p>
          ${out.order.discount > 0 ? `<p class="muted">تم تطبيق خصم ${fmt(out.order.discount)} بكود ${esc(out.order.coupon)}</p>` : ''}
          <p>الإجمالي: <b>${fmt(out.order.total)}</b> — الدفع عند الاستلام</p>
          <p class="muted">سيتواصل معك فريق الشريف خلال 24 ساعة لتأكيد التوصيل.</p>
          <div class="success-actions">
            <a class="btn btn-wa btn-sm" href="invoice.php?order=${encodeURIComponent(out.order.id)}&phone=${encodeURIComponent(digits.slice(-4))}" target="_blank">🧾 طباعة الفاتورة والضمان</a>
            <button type="button" class="btn btn-navy btn-sm" data-copy-text="${esc(out.order.id)}">📋 نسخ رقم الطلب</button>
            <button type="button" class="btn btn-ghost btn-sm" data-track-now="${esc(out.order.id)}" data-track-phone="${esc(digits.slice(-4))}">📦 تتبع الطلب</button>
            <button type="button" class="btn btn-gold btn-sm" data-close>متابعة التسوق</button>
          </div>
        </div>`;
    } catch (err) {
      $('#checkoutError').textContent = '⚠ ' + (err.message === 'Failed to fetch' ? 'تعذر الاتصال بالخادم' : err.message);
      $('#checkoutError').hidden = false;
    } finally {
      btn.disabled = false;
      btn.textContent = 'تأكيد الطلب';
    }
  }

  /* ============ تتبع الطلب ============ */
  function openTrackModal(prefillId = '', prefillPhone = '') {
    closeAll();
    $('#trackError').hidden = true;
    $('#trackResult').hidden = true;
    if (prefillId) $('#trackOrderId').value = prefillId;
    if (prefillPhone) $('#trackPhone').value = prefillPhone;

    const box = $('#recentOrdersBox');
    if (recentOrders.length) {
      box.hidden = false;
      box.innerHTML = '<small>طلباتك الأخيرة على هذا الجهاز:</small>' + recentOrders.map(o =>
        `<button type="button" data-fill-track="${esc(o.id)}" data-fill-phone="${esc(o.phone || '')}">${esc(o.id)}</button>`
      ).join('');
    } else {
      box.hidden = true;
    }
    openModal('#trackModal');
    if (prefillId && prefillPhone) submitTrack({ preventDefault() {}, target: $('#trackForm') });
  }

  async function submitTrack(e) {
    e.preventDefault();
    const orderId = $('#trackOrderId').value.trim();
    const phone = $('#trackPhone').value.trim();
    const errEl = $('#trackError');
    const resEl = $('#trackResult');
    const btn = e.target.querySelector('button[type=submit]');
    errEl.hidden = true;
    resEl.hidden = true;
    btn.disabled = true;
    btn.textContent = 'جاري البحث…';
    try {
      const { data } = await safeFetchJson('api/track.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ order_id: orderId, phone }),
      });
      if (!data.ok) throw new Error(data.error || 'لم يتم العثور على الطلب');
      const o = data.order;
      const steps = [
        { k: 'new', icon: '🧾', label: 'تم الاستلام' },
        { k: 'processing', icon: '📦', label: 'قيد التجهيز' },
        { k: 'shipped', icon: '🚚', label: 'تم الشحن' },
        { k: 'delivered', icon: '✅', label: 'تم التسليم' },
      ];
      const curIdx = steps.findIndex(st => st.k === o.status);
      const statusVisual = o.status === 'cancelled'
        ? '<div class="track-cancelled">❌ تم إلغاء هذا الطلب — للتواصل: ' + esc(S.phone) + '</div>'
        : `<div class="stepper">${steps.map((st, idx) => {
            const cls = idx < curIdx ? 'done' : idx === curIdx ? 'current' : '';
            return `<div class="step ${cls}"><b>${st.icon}</b>${st.label}</div>`;
          }).join('')}</div>`;

      resEl.innerHTML = `
        <div class="row"><span>رقم الطلب</span><b dir="ltr">${esc(o.id)}</b></div>
        <div class="row"><span>التاريخ</span><span>${esc(String(o.date || '').slice(0, 16))}</span></div>
        <div class="row"><span>العميل</span><span>${esc(o.customer)}${o.city ? ' — ' + esc(o.city) : ''}</span></div>
        ${statusVisual}
        <div class="summary">
          ${o.items.map(it => `<div class="row"><span>${esc(it.name)} × ${it.qty}</span><span>${fmt(it.total)}</span></div>`).join('')}
          ${o.discount > 0 ? `<div class="row discount-row"><span>خصم (${esc(o.coupon || '')})</span><span>− ${fmt(o.discount)}</span></div>` : ''}
          <div class="row"><span>الشحن</span><span>${o.shipping ? fmt(o.shipping) : 'مجاني'}</span></div>
          <div class="row total" style="margin:0"><span>الإجمالي</span><span>${fmt(o.total)}</span></div>
        </div>
        <div style="margin-top:.75rem;text-align:center">
          <a class="btn btn-navy btn-sm" href="invoice.php?order=${encodeURIComponent(o.id)}&phone=${encodeURIComponent(phone.replace(/\D/g, '').slice(-4))}" target="_blank">🧾 عرض وطباعة الفاتورة الرسمية (PDF)</a>
        </div>`;
      resEl.hidden = false;
    } catch (ex) {
      errEl.textContent = '⚠ ' + (ex.message === 'Failed to fetch' ? 'تعذر الاتصال بالخادم' : ex.message);
      errEl.hidden = false;
    } finally {
      btn.disabled = false;
      btn.textContent = '🔍 عرض حالة الطلب';
    }
  }

  /* ============ المساعد الذكي (Gemini + محلي متطور) ============ */
  let chatHistory = sStore.get('sharif_chat_v2', []);
  if (!Array.isArray(chatHistory)) chatHistory = [];
  let geminiAvailable = Boolean(S.aiEnabled);

  function setAiMode() {
    $('#aiMode').textContent = geminiAvailable ? '● متصل — مدعوم بـ Google Gemini' : '● متصل — المساعد الذكي المحلي';
  }

  function mdLite(t) {
    let h = esc(t)
      .replace(/\*\*(.+?)\*\*/g, '<b>$1</b>')
      .replace(/^#{1,4}\s*(.+)$/gm, '<b>$1</b>')
      .replace(/^\s*[-*•]\s+(.+)$/gm, '<li>$1</li>');
    h = h.replace(/(<li>.*<\/li>\n?)+/g, m => `<ul>${m.replace(/\n/g, '')}</ul>`);
    return h.replace(/\n/g, '<br>');
  }

  function miniHTML(p) {
    return `<div class="mini" data-view="${p.id}"><div class="line-emoji" style="--hue:${hue(p)}">${mediaHTML(p)}</div>
      <div>${esc(p.name)}<br><b>${fmt(p.price)}</b> <small class="muted">★ ${Number(p.rating).toFixed(1)}</small></div>
      <button type="button" class="btn btn-gold btn-sm" data-add="${p.id}" ${p.stock < 1 ? 'disabled' : ''}>+ أضف</button></div>`;
  }

  function addMsg(role, text, ids = [], extraAction = '') {
    const div = document.createElement('div');
    div.className = 'msg ' + role;
    if (role === 'user') {
      div.textContent = text;
    } else {
      const prods = [...new Set(ids)].map(id => byId[id]).filter(Boolean).slice(0, 5);
      div.innerHTML = mdLite(text)
        + (prods.length ? `<div class="msg-products">${prods.map(miniHTML).join('')}</div>` : '')
        + extraAction;
    }
    $('#chatLog').appendChild(div);
    $('#chatLog').scrollTop = $('#chatLog').scrollHeight;
    return div;
  }

  function extractIds(text) {
    const ids = [];
    const clean = text.replace(/\[\[(\d+)\]\]/g, (_, id) => { ids.push(+id); return byId[id] ? `«${byId[id].name}»` : ''; })
      .replace(/««/g, '«').replace(/»»/g, '»');
    return { clean, ids };
  }

  function localAssistant(msg) {
    const n = normalize(msg);
    const it = parseIntent(msg);
    const has = re => re.test(n);
    const isEn = (msg.match(/[A-Za-z]/g) || []).length > (msg.match(/[\u0600-\u06FF]/g) || []).length;

    // 0) طلب التحويل لموظف بشري
    if (/(موظف|بشري|شكوي|شكوى|اكلم|تواصل مع شخص|human|agent|support|complaint)/i.test(msg)) {
      return {
        text: isEn
          ? 'I can transfer you to a human specialist right now! Click **"Transfer to Staff"** below and enter your phone number.'
          : 'بكل سرور! يمكنني تحويلك فوراً إلى أحد موظفي المبيعات لدينا مع ملخص محادثتنا. اضغط الزر أدناه وأدخل رقم هاتفك:',
        extra: '<div style="margin-top:.5rem"><button type="button" class="btn btn-gold btn-sm" id="chatOpenHandoffBtn">🎧 تحويل لموظف الآن</button></div>',
      };
    }

    // 1) تحية (عربي / إنجليزي)
    if (isEn && /^(hi|hello|hey|good)/i.test(msg.trim())) {
      return { text: 'Welcome to **Al-Sharif Home Store** 🌟\nTell me what you need for your home and your budget (e.g., "kitchen items under 200") and I will recommend the best in-stock products!' };
    }
    if (has(/^(السلام|سلام|مرحبا|اهلا|هاي|هلا|صباح|مساء)/) && it.tokens.length <= 2) {
      return { text: 'أهلاً وسهلاً بك في **الشريف** 🌟\nأقدر أرشّح لك منتجات حسب احتياجك، أجهّز لك باقة بميزانيتك، أو أقارن بين منتجين. جرّب مثلاً: «جهّز لي مطبخ بـ 500 دينار» أو «عندكم كود خصم؟».' };
    }

    // 2) أكواد الخصم والعروض
    if (has(/(كوبون|كود|خصم|تخفيض|عروض|عرض)/) && !it.max && !it.min && it.tokens.length <= 3) {
      const sales = PRODUCTS.filter(p => p.stock > 0 && p.old_price && p.old_price > p.price)
        .sort((a, b) => (1 - b.price / b.old_price) - (1 - a.price / a.old_price)).slice(0, 3);
      const cpTxt = COUPONS.length
        ? '🎟️ **أكواد الخصم الفعّالة حالياً:**\n' + COUPONS.map(c => `- **${c.code}**: ${c.label}`).join('\n')
        : 'لا توجد أكواد خصم نشطة حالياً، لكن لدينا خصومات مباشرة على المنتجات!';
      return {
        text: cpTxt + (sales.length ? '\n\n🔥 ومن أقوى العروض الحالية:' : ''),
        ids: sales.map(p => p.id),
      };
    }

    // 3) تتبع الطلب
    if (has(/(تتبع|طلبي|وين وصل|حاله الطلب|رقم الطلب)/)) {
      return {
        text: '📦 يمكنك متابعة حالة طلبك في أي وقت عبر زر **«تتبع طلبي»** في أعلى الصفحة باستخدام رقم الطلب وآخر 4 أرقام من هاتفك.',
        extra: '<div style="margin-top:.5rem"><button type="button" class="btn btn-gold btn-sm" id="chatTrackShortcut">📦 فتح تتبع الطلب</button></div>',
      };
    }

    // 4) الدفع والشحن والاسترجاع والتواصل
    if (has(/(دفع|فيزا|كاش|كارت|استلام|تقسيط)/)) {
      return { text: `💵 الدفع **نقداً عند الاستلام**.\n🚚 الشحن ${fmt(S.shipFee)} ومجاني للطلبات فوق ${fmt(S.freeShip)}، والتوصيل خلال 2-5 أيام عمل.` };
    }
    if (has(/(شحن|توصيل|يوصل|مده|كم يوم)/)) {
      return { text: `🚚 نوصل لجميع المدن الليبية خلال 2-5 أيام عمل.\nرسوم الشحن ${fmt(S.shipFee)} — **مجاناً** للطلبات فوق ${fmt(S.freeShip)}.` };
    }
    if (has(/(استرجاع|استبدال|ضمان|ارجاع|مرتجع)/)) {
      return { text: '🛡️ يمكنك **الاستبدال أو الاسترجاع خلال 14 يوماً** من الاستلام بشرط أن يكون المنتج بحالته الأصلية. الأجهزة الكهربائية عليها ضمان الجودة.' };
    }
    if (has(/(رقم|تواصل|اتصال|خدمه العملاء|واتس)/)) {
      return { text: `📞 خدمة العملاء: **${S.phone}** يومياً من 9 صباحاً حتى 11 مساءً.` };
    }

    // 5) مقارنة بين منتجين
    if (has(/(قارن|مقارنه|الفرق بين|افضل .* ام |او )/) && has(/(قارن|مقارنه|الفرق)/)) {
      const scored = PRODUCTS.map(p => {
        let s = 0;
        for (const t of it.terms) {
          if (p._n.name.includes(t)) s += 4;
          if (p._n.tags.includes(t)) s += 2;
        }
        return { p, s };
      }).filter(x => x.s > 0).sort((a, b) => b.s - a.s);
      if (scored.length >= 2) {
        const [a, b] = [scored[0].p, scored[1].p];
        const cheaper = a.price < b.price ? a : b;
        const higher = a.rating >= b.rating ? a : b;
        return {
          text: `⚖️ **مقارنة سريعة:**\n- **${a.name}**: ${fmt(a.price)} • تقييم ${a.rating}★ • متوفر (${a.stock})\n- **${b.name}**: ${fmt(b.price)} • تقييم ${b.rating}★ • متوفر (${b.stock})\n💡 الأوفر سعراً: **${cheaper.name}**، والأعلى تقييماً: **${higher.name}**.`,
          ids: [a.id, b.id],
          extra: `<div style="margin-top:.5rem"><button type="button" class="btn btn-navy btn-sm" data-open-cmp="${a.id},${b.id}">⚖️ فتح جدول المقارنة الكامل</button></div>`,
        };
      }
    }

    // 6) تجهيز غرفة / مطبخ / عروسة بميزانية محددة (بناء باقة ذكية)
    if (has(/(جهز|تجهيز|باقه|مجموعه)/) && it.max && it.max >= 60) {
      let pool = PRODUCTS.filter(p => p.stock > 0 && p.price <= it.max);
      if (it.tokens.length) {
        const scoped = pool.map(p => ({ p, s: scoreProduct(p, { ...it, max: null, min: null }) })).filter(x => x.s > 0);
        if (scoped.length >= 2) pool = scoped.sort((a, b) => (b.s - a.s) || (b.p.rating - a.p.rating)).map(x => x.p);
      } else {
        pool.sort((a, b) => b.rating - a.rating);
      }
      const picked = [];
      let sum = 0;
      for (const p of pool) {
        if (picked.length >= 4) break;
        if (sum + p.price <= it.max) {
          picked.push(p);
          sum += p.price;
        }
      }
      if (picked.length >= 2) {
        const ids = picked.map(p => p.id);
        return {
          text: `🎁 جهّزت لك باقة متكاملة ضمن ميزانية **${fmt(it.max)}**:\nالإجمالي: **${fmt(sum)}** (يتبقى ${fmt(it.max - sum)}${sum >= S.freeShip ? ' + 🚚 شحن مجاني!' : ''})`,
          ids,
          extra: `<div style="margin-top:.5rem"><button type="button" class="btn btn-gold btn-sm" data-add-bundle="${ids.join(',')}">🛒 أضف الباقة كاملة للسلة</button></div>`,
        };
      }
    }

    // 7) مكملات السلة
    const cartIds = Object.keys(cart).map(Number).filter(id => byId[id]);
    if (has(/(سلتي|السله|يكمل|مكمل|ايضا|كمان)/) && cartIds.length) {
      const r = recommend(cartIds, 3);
      return { text: 'بناءً على سلتك 🛒، هذه منتجات تُشترى عادةً معها:', ids: r.map(p => p.id) };
    }

    // 8) هدايا وتجهيز عروسة
    if (has(/(هديه|هدايا|عروس|عرايس|تجهيز|جهاز العروسه|بيت جديد|شقه جديده)/)) {
      const giftPool = PRODUCTS.filter(p => p.stock > 0 && ((p.tags || []).includes('هدية') || (p.tags || []).includes('تجهيز عروسة')));
      let g = it.max ? giftPool.filter(p => p.price <= it.max) : giftPool.slice();
      g.sort((a, b) => b.rating - a.rating);
      if (g.length) {
        return {
          text: `🎁 اختيارات مثالية للهدايا${it.max ? ` في حدود ${fmt(it.max)}` : ''}:\nترشيحي الأول **${g[0].name}** بتقييم ${g[0].rating}★.`,
          ids: g.slice(0, 4).map(p => p.id),
        };
      }
      if (giftPool.length) {
        const cheapestGift = Math.min(...giftPool.map(p => p.price));
        return { text: `للأسف لا توجد هدايا في هذه الميزانية حالياً. أقل هدية متاحة تبدأ من ${fmt(cheapestGift)}.` };
      }
    }

    // 9) بحث عام بالنية والميزانية
    let results = keepRelevant(PRODUCTS.map(p => ({ p, s: scoreProduct(p, it) })).filter(x => x.s > 0 && x.p.stock > 0));
    const wantsBest = has(/(افضل|احسن|اقترح|انصح|رشح|الاكثر|تقييم)/);

    if (!results.length && wantsBest && it.max == null && it.min == null) {
      results = PRODUCTS.filter(p => p.stock > 0).map(p => ({ p, s: 1 }));
    }

    if (it.cheap) results.sort((a, b) => a.p.price - b.p.price);
    else if (it.premium) results.sort((a, b) => b.p.price - a.p.price);
    else results.sort((a, b) => (b.s - a.s) || (b.p.rating - a.p.rating));

    if (results.length) {
      const top = results.slice(0, 4).map(x => x.p);
      const best = wantsBest ? top.slice().sort((a, b) => b.rating - a.rating)[0] : top[0];
      const budget = (it.min != null && it.max != null) ? ` بين ${fmt(it.min)} و ${fmt(it.max)}`
        : it.max != null ? ` بسعر لا يتجاوز ${fmt(it.max)}`
        : it.min != null ? ` بسعر أعلى من ${fmt(it.min)}` : '';
      const saving = best.old_price ? ` (وفّر ${fmt(best.old_price - best.price)})` : '';
      return {
        text: `وجدت لك ${results.length > 4 ? 'أفضل 4 من ' + results.length : results.length} منتجات مناسبة${budget} ✨\nترشيحي: **${best.name}** — ${fmt(best.price)}${saving}، تقييمه ${best.rating}★.`,
        ids: [best.id, ...top.filter(p => p.id !== best.id)].map(p => p.id),
      };
    }

    if (it.max != null) {
      const cheapest = PRODUCTS.filter(p => p.stock > 0).sort((a, b) => a.price - b.price).slice(0, 3);
      return { text: `لم أجد منتجاً مطابقاً تماماً في حدود ${fmt(it.max)} 🤔 هذه أقل الأسعار المتاحة لدينا:`, ids: cheapest.map(p => p.id) };
    }
    return { text: 'لم أفهم طلبك تماماً 🙏 جرّب أن تكتب نوع المنتج أو الغرفة وميزانيتك، مثل:\n- «جهّز لي مطبخ بـ 500 دينار»\n- «قارن بين الخلاط والقلاية»\n- «أدوات تنظيف أقل من 60 دينار»' };
  }

  async function sendChat(text) {
    text = String(text || '').trim();
    if (!text) return;
    track('chat_message', { topic: text.slice(0, 60) });
    addMsg('user', text);
    $('#chatInput').value = '';
    const typing = addMsg('bot', '');
    typing.innerHTML = '<span class="typing"><span></span><span></span><span></span></span>';

    let reply = null;
    if (geminiAvailable) {
      try {
        const { data: out } = await safeFetchJson('api/chat.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ message: text, history: chatHistory.slice(-10), cart }),
        });
        if (out.ok) reply = { ...extractIds(out.reply), extra: '' };
        else if (out.error === 'no_key') { geminiAvailable = false; setAiMode(); }
      } catch { /* الرجوع للمساعد المحلي */ }
    }
    if (!reply) {
      await new Promise(r => setTimeout(r, 380));
      const l = localAssistant(text);
      reply = { clean: l.text, ids: l.ids || [], extra: l.extra || '' };
    }
    typing.remove();
    addMsg('bot', reply.clean, reply.ids, reply.extra);
    chatHistory.push({ role: 'user', text }, { role: 'model', text: reply.clean, ids: reply.ids });
    chatHistory = chatHistory.slice(-20);
    sStore.set('sharif_chat_v2', chatHistory);
  }

  function hydrateChat() {
    const log = $('#chatLog');
    if (log.children.length) return;
    if (chatHistory.length) {
      chatHistory.forEach(m => addMsg(m.role === 'user' ? 'user' : 'bot', m.text, m.ids || []));
    } else {
      addMsg('bot', 'مرحباً بك في **الشريف** 👋\nأنا مساعد التسوق الذكي. أخبرني ماذا تحتاج لبيتك وما ميزانيتك، وسأرشّح لك الأنسب أو أجهّز لك باقة كاملة.');
    }
  }

  function openChat() {
    closeAll();
    $('#chat').hidden = false;
    $('#chatFab').hidden = true;
    track('chat_open');
    hydrateChat();
    setTimeout(() => $('#chatInput').focus(), 50);
  }

  /* ============ إدارة النوافذ والأدراج ============ */
  function openModal(sel) { $(sel).hidden = false; document.body.style.overflow = 'hidden'; }
  function closeAll() {
    $$('.modal').forEach(m => { m.hidden = true; });
    $$('.drawer').forEach(dr => {
      dr.classList.remove('open');
      dr.setAttribute('aria-hidden', 'true');
    });
    $('#overlay').hidden = true;
    document.body.style.overflow = '';
  }
  function openDrawer(sel) {
    closeAll();
    const dr = $(sel);
    dr.classList.add('open');
    dr.setAttribute('aria-hidden', 'false');
    $('#overlay').hidden = false;
  }
  const openCart = () => openDrawer('#cartDrawer');
  const openWish = () => openDrawer('#wishDrawer');

  let toastT;
  function toast(msg) {
    const t = $('#toast');
    t.textContent = msg;
    t.classList.add('show');
    clearTimeout(toastT);
    toastT = setTimeout(() => t.classList.remove('show'), 2400);
  }

  function copyText(txt, okMsg) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(txt).then(() => toast(okMsg)).catch(() => toast(okMsg));
    } else {
      toast(okMsg);
    }
  }

  /* ============ تفويض الأحداث ============ */
  document.addEventListener('click', e => {
    const t = e.target.closest(
      '[data-add],[data-pd-add],[data-add-bundle],[data-view],[data-cat],[data-filter],[data-wish],[data-cmp],' +
      '[data-inc],[data-dec],[data-remove],[data-close],[data-open-chat],[data-ask],[data-quick-ask],' +
      '[data-copy-coupon],[data-use-coupon],[data-copy-text],[data-share],[data-tag-search],[data-star],' +
      '[data-fill-track],[data-track-now],[data-open-cmp],[data-open-builder],[data-bcat],' +
      '#checkoutBtn,#cartBtn,#wishBtn,#trackBtn,#footerTrack,#themeBtn,#overlay,#chatClose,#chatClear,' +
      '#chatHandoffToggle,#chatHandoffCancel,#chatOpenHandoffBtn,#roomBuilderBtn,' +
      '#openCompareBtn,#clearCompareBtn,#clearCouponBtn,#resetFilters,#emptyReset,#searchClear,#logoHome,' +
      '#pdQtyPlus,#pdQtyMinus,#scrollTopBtn,#chatTrackShortcut,.chat-suggest button'
    );
    if (!t) { if (e.target.classList.contains('modal')) closeAll(); return; }
    const d = t.dataset;

    if (d.add) { e.stopPropagation(); addToCart(+d.add); }
    else if (d.pdAdd) {
      const qty = Math.max(1, parseInt($('#pdQtyVal')?.textContent || '1', 10));
      if (addToCart(+d.pdAdd, qty)) closeAll();
    }
    else if (t.id === 'pdQtyPlus' || t.id === 'pdQtyMinus') {
      const el = $('#pdQtyVal'); if (!el) return;
      const max = parseInt(el.dataset.max || '1', 10);
      let v = parseInt(el.textContent || '1', 10);
      v = t.id === 'pdQtyPlus' ? Math.min(max, v + 1) : Math.max(1, v - 1);
      el.textContent = v;
    }
    else if (d.addBundle) {
      e.stopPropagation();
      addBundleToCart(d.addBundle.split(',').map(Number).filter(Boolean));
    }
    else if (d.wish) {
      e.stopPropagation();
      toggleWishlist(+d.wish);
      if (!$('#productModal').hidden && $('#pdAddBtn')?.dataset.pdAdd === d.wish) openProduct(+d.wish);
    }
    else if (d.cmp) {
      e.stopPropagation();
      toggleCompare(+d.cmp);
      if (!$('#productModal').hidden && $('#pdAddBtn')?.dataset.pdAdd === d.cmp) openProduct(+d.cmp);
    }
    else if (d.openCmp) {
      openCompareModal(d.openCmp.split(',').map(Number).filter(Boolean));
    }
    else if (d.share) {
      const url = new URL(location.href);
      url.searchParams.set('product', d.share);
      copyText(url.toString(), '🔗 تم نسخ رابط المنتج لمشاركته');
    }
    else if (d.tagSearch) {
      closeAll();
      state.q = d.tagSearch;
      state.cat = 'all';
      $('#searchInput').value = d.tagSearch;
      renderCats();
      renderProducts();
      $('#shop').scrollIntoView({ behavior: 'smooth' });
    }
    else if (d.star) {
      const n = Number(d.star);
      const picker = $('#starPicker');
      if (picker) {
        picker.dataset.rating = n;
        $$('button[data-star]', picker).forEach(b => b.classList.toggle('on', Number(b.dataset.star) <= n));
        const lbl = $('#starLabel'); if (lbl) lbl.textContent = `${n} / 5`;
      }
    }
    else if (d.view) openProduct(+d.view);
    else if (d.cat) {
      state.cat = d.cat; state.q = ''; state.wishOnly = false;
      $('#searchInput').value = '';
      renderCats(); renderProducts();
      if (d.cat !== 'all') track('category_filter', { category: d.cat });
      $('#shop').scrollIntoView({ behavior: 'smooth' });
    }
    else if (d.filter) {
      state[d.filter] = !state[d.filter];
      renderProducts();
    }
    else if (d.inc) addToCart(+d.inc, 1, false);
    else if (d.dec) { cart[d.dec]--; saveCart(); }
    else if (d.remove) { const rp = byId[d.remove]; if (rp) track('remove_from_cart', { product_id: Number(d.remove), product_name: rp.name }); delete cart[d.remove]; saveCart(); }
    else if (d.copyCoupon) {
      appliedCouponCode = d.copyCoupon.toUpperCase();
      store.set('sharif_coupon', appliedCouponCode);
      renderCart();
      copyText(appliedCouponCode, `🎟️ تم نسخ وتفعيل كود الخصم ${appliedCouponCode}`);
    }
    else if (d.useCoupon) {
      appliedCouponCode = d.useCoupon.toUpperCase();
      store.set('sharif_coupon', appliedCouponCode);
      $('#couponInput').value = appliedCouponCode;
      renderCart();
    }
    else if (t.id === 'clearCouponBtn') {
      appliedCouponCode = '';
      store.set('sharif_coupon', '');
      $('#couponInput').value = '';
      renderCart();
    }
    else if (d.copyText) copyText(d.copyText, '📋 تم النسخ بنجاح');
    else if (d.fillTrack) {
      $('#trackOrderId').value = d.fillTrack;
      if (d.fillPhone) $('#trackPhone').value = d.fillPhone;
      submitTrack({ preventDefault() {}, target: $('#trackForm') });
    }
    else if (d.trackNow) openTrackModal(d.trackNow, d.trackPhone || '');
    else if (d.ask) {
      const p = byId[d.ask];
      if (p) { openChat(); sendChat(`حدثني عن ${p.name} وهل يستحق الشراء؟ وما المنتجات التي تكمله؟`); }
    }
    else if (d.quickAsk) { openChat(); sendChat(d.quickAsk); }
    else if ('openChat' in d) openChat();
    else if ('close' in d || t.id === 'overlay') closeAll();
    else if (t.id === 'checkoutBtn') openCheckout();
    else if (t.id === 'cartBtn') openCart();
    else if (t.id === 'wishBtn') openWish();
    else if (t.id === 'trackBtn' || t.id === 'footerTrack' || t.id === 'chatTrackShortcut') {
      if (t.id === 'footerTrack') e.preventDefault();
      openTrackModal();
    }
    else if (t.id === 'themeBtn') applyTheme(document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark');
    else if (t.id === 'openCompareBtn') openCompareModal();
    else if (t.id === 'clearCompareBtn') { compareIds = []; store.set('sharif_cmp', []); renderCompareBar(); renderProducts(); }
    else if (t.id === 'chatClose') { $('#chat').hidden = true; $('#chatFab').hidden = false; }
    else if (t.id === 'chatHandoffToggle' || t.id === 'chatOpenHandoffBtn') {
      const f = $('#chatHandoffForm');
      if (f) f.hidden = !f.hidden;
    }
    else if (t.id === 'chatHandoffCancel') { $('#chatHandoffForm').hidden = true; }
    else if (t.id === 'roomBuilderBtn' || 'openBuilder' in d) openRoomBuilder();
    else if (d.bcat) {
      if (builderCats.has(d.bcat)) builderCats.delete(d.bcat); else builderCats.add(d.bcat);
      t.classList.toggle('active', builderCats.has(d.bcat));
      renderRoomBuilder();
    }
    else if (t.id === 'chatClear') {
      chatHistory = [];
      sStore.set('sharif_chat_v2', []);
      $('#chatLog').innerHTML = '';
      hydrateChat();
    }
    else if (t.id === 'resetFilters' || t.id === 'emptyReset') resetAllFilters();
    else if (t.id === 'searchClear') { state.q = ''; $('#searchInput').value = ''; renderProducts(); $('#searchInput').focus(); }
    else if (t.id === 'logoHome') { e.preventDefault(); resetAllFilters(); window.scrollTo({ top: 0, behavior: 'smooth' }); }
    else if (t.id === 'scrollTopBtn') window.scrollTo({ top: 0, behavior: 'smooth' });
    else if (t.matches('.chat-suggest button')) sendChat(t.textContent);
  });

  document.addEventListener('submit', async e => {
    if (e.target.id === 'reviewForm') {
      e.preventDefault();
      submitReview(e.target);
    } else if (e.target.id === 'stockAlertForm') {
      e.preventDefault();
      const f = e.target;
      const pid = Number(f.dataset.pid);
      const phone = String(new FormData(f).get('customer_phone') || '').trim();
      try {
        const { data } = await safeFetchJson('api/stock_alert.php', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ product_id: pid, customer_phone: phone }),
        });
        if (!data.ok) throw new Error(data.error);
        f.innerHTML = '<strong style="color:var(--green)">✔ تم تسجيل رقمك وسنبلغك فور توفر المنتج!</strong>';
        toast('🔔 تم تسجيل تنبيه توفر المنتج بنجاح');
      } catch (err) { toast('⚠ ' + err.message); }
    } else if (e.target.id === 'chatHandoffForm') {
      e.preventDefault();
      const f = e.target;
      const fd = Object.fromEntries(new FormData(f));
      const summary = chatHistory.slice(-6).map(m => `${m.role === 'user' ? 'العميل' : 'المساعد'}: ${m.text.slice(0, 100)}`).join(' | ');
      try {
        const { data } = await safeFetchJson('api/handoff.php', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ ...fd, summary }),
        });
        if (!data.ok) throw new Error(data.error);
        f.reset();
        f.hidden = true;
        addMsg('bot', `✅ تم فتح تذكرة تحويل رقم **${data.handoff.id}** وتبليغ موظف المبيعات فوراً على لوحة الإدارة. سيتواصل معك قريباً.`);
        toast('🎧 تم تحويل المحادثة لموظف المبيعات');
      } catch (err) { toast('⚠ ' + err.message); }
    }
  });

  $('#builderBudget')?.addEventListener('input', renderRoomBuilder);
  $('#checkoutForm')?.addEventListener('change', e => {
    if (e.target.name === 'payment_method') {
      const note = $('#paySecurityNote');
      if (!note) return;
      if (e.target.value === 'online') note.textContent = '🔒 دفع إلكتروني عبر بوابة مشفّرة — لا نخزّن أو نطلع على بيانات بطاقتك إطلاقاً';
      else if (e.target.value === 'installment') note.textContent = '📅 طلب تقسيط ميسّر — سيتواصل معك الموظف لتأكيد خطة الأقساط';
      else note.textContent = '💵 الدفع نقداً عند الاستلام • ضمان استبدال 14 يوماً';
    }
  });

  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
      closeAll();
      if (!$('#chat').hidden) { $('#chat').hidden = true; $('#chatFab').hidden = false; }
    }
  });

  let searchT, searchTrackT;
  $('#searchInput').addEventListener('input', e => {
    clearTimeout(searchT);
    searchT = setTimeout(() => {
      state.q = e.target.value;
      if (state.q.trim()) state.cat = 'all';
      renderCats();
      renderProducts();
      clearTimeout(searchTrackT);
      const cleanQ = state.q.trim();
      if (cleanQ.length >= 2) {
        searchTrackT = setTimeout(() => track('search', { query: cleanQ, results_count: filtered().length }), 900);
      }
    }, 180);
  });
  $('#searchForm').addEventListener('submit', e => {
    e.preventDefault();
    state.q = $('#searchInput').value;
    renderProducts();
    if (state.q.trim()) track('search', { query: state.q.trim(), results_count: filtered().length });
    $('#shop').scrollIntoView({ behavior: 'smooth' });
  });
  $('#sortSelect').addEventListener('change', e => { state.sort = e.target.value; renderProducts(); });

  const onPriceChange = () => {
    const mn = $('#minPrice').value.trim();
    const mx = $('#maxPrice').value.trim();
    state.minPrice = mn !== '' && !isNaN(mn) ? Number(mn) : null;
    state.maxPrice = mx !== '' && !isNaN(mx) ? Number(mx) : null;
    renderProducts();
  };
  $('#minPrice').addEventListener('input', onPriceChange);
  $('#maxPrice').addEventListener('input', onPriceChange);

  $('#couponForm').addEventListener('submit', e => {
    e.preventDefault();
    const code = $('#couponInput').value.trim().toUpperCase();
    if (!code) return;
    appliedCouponCode = code;
    store.set('sharif_coupon', code);
    renderCart();
  });

  $('#chatForm').addEventListener('submit', e => { e.preventDefault(); sendChat($('#chatInput').value); });
  $('#checkoutForm').addEventListener('submit', submitOrder);
  $('#trackForm').addEventListener('submit', submitTrack);

  window.addEventListener('scroll', () => {
    $('#scrollTopBtn').hidden = window.scrollY < 450;
  }, { passive: true });

  /* ============ التشغيل الأولي + الروابط المباشرة ============ */
  setAiMode();
  renderCats();
  renderFlashDeals();
  startFlashClock();
  renderBundles();
  renderProducts();
  renderRecommendations();
  renderCart();
  renderWishlist();
  renderCompareBar();

  const params = new URLSearchParams(location.search);
  if (params.get('cat')) {
    state.cat = params.get('cat');
    renderCats();
    renderProducts();
  }
  if (params.get('product') && byId[+params.get('product')]) {
    openProduct(+params.get('product'));
  }

  window.SharifAI = { parseIntent, scoreProduct, recommend, localAssistant, normalize, evaluateCoupon };
})();
