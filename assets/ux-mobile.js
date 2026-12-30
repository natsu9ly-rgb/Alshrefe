/* ============================================================================
   دار الشريف — محرك السلاسة وتجربة الهاتف النقال (60fps Touch & Mobile UX)
   - شريط تقدم التمرير المسرّع بالعتاد (GPU scaleX)
   - هيدر ذكي يتقلّص بسلاسة أثناء التمرير للأسفل
   - شريط تنقل سفلي أصيل للهواتف متزامن لحظياً مع السلة والمفضلة
   - إيماءات السحب باللمس (Swipe-to-Close) للأدراج والنوافذ المنبثقة (Bottom Sheets)
   - تكيّف تلقائي مع لوحة مفاتيح الجوال (visualViewport) لمحادثة المساعد الذكي
   - كشف سلس للبطاقات (IntersectionObserver) + اهتزاز لمسي خفيف (Haptics)
   ============================================================================ */
(() => {
  'use strict';

  const prefersReducedMotion = () =>
    window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const isMobile = () => window.innerWidth <= 768;

  function haptic(ms = 10) {
    try {
      if (navigator.vibrate && !prefersReducedMotion()) navigator.vibrate(ms);
    } catch { /* ignore */ }
  }

  /* 1) متغير ارتفاع العرض الحقيقي عند فتح لوحة مفاتيح الهاتف (visualViewport) */
  function syncViewportHeight() {
    const h = window.visualViewport ? window.visualViewport.height : window.innerHeight;
    document.documentElement.style.setProperty('--vvh', `${Math.round(h)}px`);
  }
  syncViewportHeight();
  window.addEventListener('resize', syncViewportHeight, { passive: true });
  if (window.visualViewport) {
    window.visualViewport.addEventListener('resize', syncViewportHeight, { passive: true });
    window.visualViewport.addEventListener('scroll', syncViewportHeight, { passive: true });
  }

  /* 2) شريط تقدم التمرير + هيدر ذكي متجاوب (rAF بدون تقطيع) */
  const progressBar = document.createElement('div');
  progressBar.id = 'scrollProgressBar';
  progressBar.className = 'scroll-progress-bar';
  progressBar.setAttribute('aria-hidden', 'true');
  document.body.prepend(progressBar);

  const header = document.querySelector('.header');
  let lastY = window.scrollY;
  let ticking = false;

  function onScrollFrame() {
    ticking = false;
    const y = window.scrollY;
    const maxScroll = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
    const pct = Math.min(1, Math.max(0, y / maxScroll));
    progressBar.style.transform = `scaleX(${pct.toFixed(4)})`;

    if (header) {
      header.classList.toggle('is-scrolled', y > 18);
      if (isMobile()) {
        const delta = y - lastY;
        if (y > 130 && delta > 12) {
          header.classList.add('is-compact-mobile');
        } else if (delta < -10 || y < 60) {
          header.classList.remove('is-compact-mobile');
        }
      } else {
        header.classList.remove('is-compact-mobile');
      }
    }
    lastY = y;
  }

  window.addEventListener('scroll', () => {
    if (!ticking) {
      ticking = true;
      window.requestAnimationFrame(onScrollFrame);
    }
  }, { passive: true });
  onScrollFrame();

  /* 3) شريط التنقل السفلي الأصيل لصفحة المتجر (متزامن مع السلة والمفضلة) */
  const isStorePage = document.body.classList.contains('page-store');
  if (isStorePage) {
    const dock = document.createElement('nav');
    dock.id = 'mobileDock';
    dock.className = 'mobile-dock';
    dock.setAttribute('aria-label', 'التنقل السريع للجوال');
    dock.innerHTML = `
      <button type="button" class="mdock-btn is-active" data-mdock="home" aria-label="الرئيسية">
        <span class="mdock-ico">🏛️</span><small>الدار</small>
      </button>
      <button type="button" class="mdock-btn" data-mdock="search" aria-label="بحث">
        <span class="mdock-ico">🔎</span><small>بحث</small>
      </button>
      <button type="button" class="mdock-btn" data-mdock="cart" aria-label="السلة">
        <span class="mdock-ico">🛍️</span><b class="mdock-badge" id="mdockCartCount" hidden>0</b><small>السلة</small>
      </button>
      <button type="button" class="mdock-btn" data-mdock="wish" aria-label="المفضلة">
        <span class="mdock-ico">❤️</span><b class="mdock-badge" id="mdockWishCount" hidden>0</b><small>المفضلة</small>
      </button>
      <button type="button" class="mdock-btn mdock-ai" data-mdock="chat" aria-label="مستشار الدار">
        <span class="mdock-ico">✦</span><small>المستشار</small>
      </button>
    `;
    document.body.appendChild(dock);

    const syncBadge = (srcId, dstId) => {
      const src = document.getElementById(srcId);
      const dst = document.getElementById(dstId);
      if (!src || !dst) return;
      const update = () => {
        const val = parseInt((src.textContent || '0').replace(/[^\d]/g, ''), 10) || 0;
        dst.textContent = String(val);
        dst.hidden = val <= 0;
      };
      update();
      new MutationObserver(update).observe(src, { childList: true, characterData: true, subtree: true });
    };
    syncBadge('cartCount', 'mdockCartCount');
    syncBadge('wishCount', 'mdockWishCount');

    dock.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-mdock]');
      if (!btn) return;
      haptic(12);
      dock.querySelectorAll('.mdock-btn').forEach((b) => b.classList.remove('is-active'));
      btn.classList.add('is-active');
      const act = btn.dataset.mdock;
      if (act === 'home') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
      } else if (act === 'search') {
        const input = document.getElementById('searchInput');
        if (header) header.classList.remove('is-compact-mobile');
        if (input) {
          input.scrollIntoView({ behavior: 'smooth', block: 'center' });
          setTimeout(() => input.focus(), 220);
        }
      } else if (act === 'cart') {
        document.getElementById('cartBtn')?.click();
      } else if (act === 'wish') {
        document.getElementById('wishBtn')?.click();
      } else if (act === 'chat') {
        document.getElementById('chatFab')?.click();
      }
    });
  }

  /* 4) إيماءة السحب باللمس لإغلاق الأدراج الجانبية (#cartDrawer و #wishDrawer) */
  function enableDrawerSwipe(drawerEl) {
    if (!drawerEl) return;
    let startX = 0;
    let startY = 0;
    let startT = 0;
    let dx = 0;
    let dragging = false;
    let lockedAxis = null;

    drawerEl.addEventListener('touchstart', (e) => {
      if (!drawerEl.classList.contains('open') || e.touches.length !== 1) return;
      startX = e.touches[0].clientX;
      startY = e.touches[0].clientY;
      startT = Date.now();
      dx = 0;
      dragging = true;
      lockedAxis = null;
    }, { passive: true });

    drawerEl.addEventListener('touchmove', (e) => {
      if (!dragging || e.touches.length !== 1) return;
      const moveX = e.touches[0].clientX - startX;
      const moveY = e.touches[0].clientY - startY;
      if (!lockedAxis) {
        if (Math.abs(moveX) < 10 && Math.abs(moveY) < 10) return;
        lockedAxis = Math.abs(moveX) > Math.abs(moveY) * 1.25 ? 'x' : 'y';
      }
      if (lockedAxis !== 'x') return;
      // الدرج يفتح من اليسار (left: 0)، لذا السحب لليسار (moveX < 0) يغلقه بسلاسة
      if (moveX < 0) {
        dx = moveX;
        drawerEl.style.transition = 'none';
        drawerEl.style.transform = `translateX(${dx}px)`;
      }
    }, { passive: true });

    const finish = () => {
      if (!dragging) return;
      dragging = false;
      drawerEl.style.transition = '';
      drawerEl.style.transform = '';
      const dt = Math.max(1, Date.now() - startT);
      const velocity = Math.abs(dx) / dt;
      if (dx < -78 || (dx < -35 && velocity > 0.45)) {
        haptic(8);
        drawerEl.querySelector('[data-close]')?.click();
      }
      dx = 0;
      lockedAxis = null;
    };
    drawerEl.addEventListener('touchend', finish, { passive: true });
    drawerEl.addEventListener('touchcancel', finish, { passive: true });
  }
  enableDrawerSwipe(document.getElementById('cartDrawer'));
  enableDrawerSwipe(document.getElementById('wishDrawer'));

  /* 5) تحويل النوافذ المنبثقة إلى Bottom Sheets قابلة للسحب للأسفل على الجوال */
  document.querySelectorAll('.modal').forEach((modalEl) => {
    const box = modalEl.querySelector('.modal-box');
    if (!box) return;
    if (!box.querySelector('.sheet-handle')) {
      const handle = document.createElement('div');
      handle.className = 'sheet-handle';
      handle.setAttribute('aria-hidden', 'true');
      box.prepend(handle);
    }

    let startY = 0;
    let startT = 0;
    let dy = 0;
    let tracking = false;

    box.addEventListener('touchstart', (e) => {
      if (window.innerWidth > 640 || e.touches.length !== 1) return;
      if (box.scrollTop > 2) return;
      startY = e.touches[0].clientY;
      startT = Date.now();
      dy = 0;
      tracking = true;
    }, { passive: true });

    box.addEventListener('touchmove', (e) => {
      if (!tracking || e.touches.length !== 1) return;
      const moveY = e.touches[0].clientY - startY;
      if (moveY > 8 && box.scrollTop <= 0) {
        dy = moveY;
        box.style.transition = 'none';
        box.style.transform = `translateY(${Math.min(dy, 260)}px)`;
      } else if (moveY < -8) {
        tracking = false;
      }
    }, { passive: true });

    const endSheet = () => {
      if (!tracking) return;
      tracking = false;
      box.style.transition = '';
      box.style.transform = '';
      const dt = Math.max(1, Date.now() - startT);
      const velocity = dy / dt;
      if (dy > 90 || (dy > 42 && velocity > 0.5)) {
        haptic(8);
        modalEl.querySelector('[data-close]')?.click();
      }
      dy = 0;
    };
    box.addEventListener('touchend', endSheet, { passive: true });
    box.addEventListener('touchcancel', endSheet, { passive: true });
  });

  /* 6) توسيط شريحة القسم النشطة تلقائياً عند التمرير الأفقي على الجوال */
  const centerActiveChip = (containerSel, itemSel) => {
    const wrap = document.querySelector(containerSel);
    if (!wrap) return;
    wrap.addEventListener('click', (e) => {
      const chip = e.target.closest(itemSel);
      if (!chip) return;
      haptic(8);
      try {
        chip.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
      } catch { /* ignore */ }
    });
  };
  centerActiveChip('#cats', '.chip');
  centerActiveChip('#adminTabs', '.tab-btn');

  /* 7) كشف سلس للبطاقات (IntersectionObserver) + تلاشي الصور عند اكتمال التحميل */
  if (!prefersReducedMotion() && 'IntersectionObserver' in window) {
    const io = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          io.unobserve(entry.target);
        }
      });
    }, { rootMargin: '0px 0px -30px 0px', threshold: 0.04 });

    const observeCards = (root = document) => {
      root.querySelectorAll('.card, .flash-item, .bundle-card').forEach((el, idx) => {
        if (el.dataset.revealBound) return;
        el.dataset.revealBound = '1';
        el.classList.add('reveal-card');
        el.style.setProperty('--stagger', `${Math.min(idx % 6, 5) * 40}ms`);
        io.observe(el);
      });
      root.querySelectorAll('img.prod-img').forEach((img) => {
        if (img.dataset.fadeBound) return;
        img.dataset.fadeBound = '1';
        if (img.complete && img.naturalWidth > 0) {
          img.classList.add('is-loaded');
        } else {
          img.addEventListener('load', () => img.classList.add('is-loaded'), { once: true });
        }
      });
    };

    observeCards();
    const gridTargets = ['productGrid', 'recoGrid', 'flashGrid', 'bundlesGrid']
      .map((id) => document.getElementById(id))
      .filter(Boolean);
    gridTargets.forEach((target) => {
      new MutationObserver(() => observeCards(target)).observe(target, { childList: true, subtree: true });
    });
  }

  /* 8) اهتزاز لمسي لطيف عند الإضافة للسلة أو المفضلة أو المقارنة */
  document.addEventListener('click', (e) => {
    const hit = e.target.closest('[data-add], [data-add-bundle], [data-wish], [data-cmp], .btn-gold');
    if (hit) haptic(12);
  }, { passive: true });
})();
