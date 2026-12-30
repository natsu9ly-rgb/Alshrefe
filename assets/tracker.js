/* ==========================================================
   متجر الشريف — متتبع تحليلات الويب وسلوك المستخدمين (First-Party)
   - زيارات الصفحات، عمق التمرير، مدة الجلسة، تفاعلات الشراء والبحث
   - خفيف وآمن: معرفات مجهولة الهوية فقط وبدون أي تتبع لطرف ثالث
   ========================================================== */
(() => {
  'use strict';

  const ENDPOINT = 'api/track_event.php';
  const randId = p => p + '_' + Math.random().toString(36).slice(2, 10) + Date.now().toString(36).slice(-4);

  function getVid() {
    try {
      let v = localStorage.getItem('sharif_vid');
      if (!v) { v = randId('v'); localStorage.setItem('sharif_vid', v); }
      return v;
    } catch { return randId('v'); }
  }

  function getSid() {
    try {
      let s = sessionStorage.getItem('sharif_sid');
      if (!s) { s = randId('s'); sessionStorage.setItem('sharif_sid', s); }
      return s;
    } catch { return randId('s'); }
  }

  const vid = getVid();
  const sid = getSid();
  const startedAt = Date.now();
  let maxScroll = 0;
  let leaveSent = false;
  const hitMilestones = new Set();

  function send(event, meta = {}, useBeacon = false) {
    const payload = JSON.stringify({
      event,
      vid,
      sid,
      path: location.pathname || '/',
      referrer: document.referrer || '',
      screen_w: window.innerWidth || 0,
      meta,
    });
    if (useBeacon && navigator.sendBeacon) {
      try {
        const blob = new Blob([payload], { type: 'application/json' });
        if (navigator.sendBeacon(ENDPOINT, blob)) return;
      } catch { /* fallback */ }
    }
    try {
      fetch(ENDPOINT, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: payload,
        keepalive: true,
      }).catch(() => {});
    } catch { /* ignore */ }
  }

  window.SHARIF_TRACK = (event, meta = {}) => send(event, meta, false);

  // 1) تتبع زيارة الصفحة فوراً
  send('page_view', { title: document.title || 'الشريف' });

  // 2) تتبع عمق التمرير (25% / 50% / 75% / 100%)
  function checkScroll() {
    const doc = document.documentElement;
    const h = Math.max(1, doc.scrollHeight - window.innerHeight);
    const pct = Math.min(100, Math.round((window.scrollY / h) * 100));
    if (pct > maxScroll) maxScroll = pct;
    for (const m of [25, 50, 75, 100]) {
      if (pct >= m && !hitMilestones.has(m)) {
        hitMilestones.add(m);
        send('scroll_depth', { scroll_pct: m });
      }
    }
  }
  let scrollTimer;
  window.addEventListener('scroll', () => {
    clearTimeout(scrollTimer);
    scrollTimer = setTimeout(checkScroll, 300);
  }, { passive: true });

  // 3) تتبع مدة الجلسة عند المغادرة عبر sendBeacon
  function sendLeave() {
    if (leaveSent) return;
    leaveSent = true;
    const dur = Math.max(1, Math.round((Date.now() - startedAt) / 1000));
    send('page_leave', { duration_sec: dur, scroll_pct: maxScroll }, true);
  }
  window.addEventListener('pagehide', sendLeave);
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') sendLeave();
  });
})();
