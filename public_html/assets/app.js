/* ECOM PORTAL – vanilla JS (no framework) */
(function () {
  'use strict';
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const setCookie = (k, v) => { document.cookie = k + '=' + encodeURIComponent(v) + ';path=/;max-age=31536000;samesite=lax'; };
  const fmt = (n, dec) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: dec == null ? 2 : dec, maximumFractionDigits: dec == null ? 2 : dec });
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  /* ---------- global UI ---------- */
  document.addEventListener('click', function (e) {
    const t = e.target.closest('[data-action]');
    if (!t) return;
    const a = t.dataset.action;
    if (a === 'theme') {
      const html = document.documentElement;
      const next = html.dataset.theme === 'light' ? 'dark' : 'light';
      html.dataset.theme = next; setCookie('theme', next);
      const m = $('meta[name=theme-color]');
      if (m) m.content = ((html.dataset.accent && html.dataset.accent !== 'teal') || html.dataset.siteLabel) ? (getComputedStyle(html).getPropertyValue('--primary-bg').trim() || m.content) : (next === 'light' ? '#f1f5f9' : '#0f172a');
      $$('img[data-logo-dark]').forEach(i => { i.src = next === 'light' ? i.dataset.logoLight : i.dataset.logoDark; });
    } else if (a === 'menu') { $('.app').classList.toggle('nav-open'); }
    else if (a === 'collapse') { const app = $('.app'); app.classList.toggle('collapsed'); setCookie('sb', app.classList.contains('collapsed') ? 'c' : 'o'); }
    else if (a === 'close-menu') { $('.app').classList.remove('nav-open'); }
    else if (a === 'print') { e.preventDefault(); window.print(); }
    else if (a === 'toggle') { e.preventDefault(); const el = $(t.dataset.target); if (el) el.classList.toggle('show'); }
    else if (a === 'custom-range') { e.preventDefault(); const el = t.closest('.filterbar').querySelector('.range-custom'); if (el) el.classList.toggle('show'); }
    else if (a === 'add-item') { e.preventDefault(); addItemRow(); }
    else if (a === 'remove-item') { e.preventDefault(); const rows = $$('#items-body tr'); if (rows.length > 1) t.closest('tr').remove(); else { t.closest('tr').querySelectorAll('input').forEach(i => i.value = ''); } recalc(); }
    else if (a === 'fill-price') { /* noop */ }
  });

  document.addEventListener('submit', function (e) {
    const f = e.target;
    if (f.dataset.confirm && !window.confirm(f.dataset.confirm)) { e.preventDefault(); return; }
    if (f.matches('form[data-pjax]') && (f.method || 'get').toLowerCase() === 'get') {
      e.preventDefault();
      const params = new URLSearchParams(new FormData(f));
      for (const [k, v] of Array.from(params.entries())) if (v === '') params.delete(k);
      pjax((f.getAttribute('action') || location.pathname).split('?')[0] + '?' + params.toString());
    }
  });
  document.addEventListener('click', function (e) {
    const b = e.target.closest('[data-confirm]');
    if (b && b.tagName !== 'FORM' && !window.confirm(b.dataset.confirm)) { e.preventDefault(); e.stopPropagation(); }
  }, true);

  /* ---------- PJAX (fast navigation for filters, pagination, date presets) ---------- */
  function pjax(url, push) {
    const main = $('#main-content');
    if (!main || !window.fetch) { location.href = url; return; }
    main.classList.add('loading');
    fetch(url, { headers: { 'X-PJAX': '1' }, credentials: 'same-origin' }).then(r => {
      if (r.redirected && !r.url.startsWith(location.origin)) { location.href = r.url; return null; }
      return r.text().then(t => ({ t, url: r.url }));
    }).then(res => {
      if (!res) return;
      const doc = new DOMParser().parseFromString(res.t, 'text/html');
      const nm = doc.querySelector('#main-content');
      if (!nm) { location.href = url; return; }
      main.replaceWith(nm);
      const tt = doc.querySelector('.topbar .title'); if (tt && $('.topbar .title')) $('.topbar .title').textContent = tt.textContent;
      document.title = doc.title;
      if (push !== false) history.pushState({ pjax: 1 }, '', res.url || url);
      init(nm);
    }).catch(() => { location.href = url; });
  }
  window.addEventListener('popstate', () => pjax(location.href, false));
  document.addEventListener('click', function (e) {
    const a = e.target.closest('a[data-pjax], [data-pjax-scope] a:not([data-no-pjax]):not([target]):not([download])');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
    const href = a.getAttribute('href');
    if (!href || href.startsWith('#') || a.origin !== location.origin) return;
    e.preventDefault();
    pjax(a.href);
  });

  /* ---------- auto-submit filter forms ---------- */
  let debounce;
  document.addEventListener('change', function (e) {
    const f = e.target.closest('form[data-autosubmit]');
    if (f && !e.target.matches('[data-no-auto]')) { if (f.requestSubmit) f.requestSubmit(); else f.submit(); }
  });
  document.addEventListener('input', function (e) {
    if (!e.target.matches('form[data-autosubmit] input[type=search]')) return;
    clearTimeout(debounce);
    const f = e.target.form;
    debounce = setTimeout(() => { if (f.requestSubmit) f.requestSubmit(); else f.submit(); }, 450);
  });

  /* ---------- bulk selection ---------- */
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-check-all]')) { const tb = e.target.closest('table'); $$('tbody input[type=checkbox]', tb || document).forEach(c => { c.checked = e.target.checked; }); }
    if (e.target.matches('[data-check-all], input[name="ids[]"]')) updateBulk();
  });
  function updateBulk() {
    const bar = $('.bulkbar'); if (!bar) return;
    const n = $$('input[name="ids[]"]:checked').length;
    bar.classList.toggle('show', n > 0);
    const c = $('.bulk-count', bar); if (c) c.textContent = n;
  }
  document.addEventListener('submit', function (e) {
    const f = e.target;
    if (!f.matches('form[data-bulk]')) return;
    $$('input[data-bulk-id]', f).forEach(i => i.remove());
    const ids = $$('input[name="ids[]"]:checked').map(c => c.value);
    if (!ids.length) { e.preventDefault(); alert('Select at least one row.'); return; }
    ids.forEach(id => { const h = document.createElement('input'); h.type = 'hidden'; h.name = 'ids[]'; h.value = id; h.dataset.bulkId = 1; f.appendChild(h); });
  });

  /* ---------- order form ---------- */
  function productsData() { const el = $('#products-json'); return el ? JSON.parse(el.textContent) : []; }
  function addItemRow() {
    const body = $('#items-body'); if (!body) return;
    const tpl = $('#item-row-tpl');
    const idx = Date.now();
    body.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__i__/g, idx));
    const row = body.lastElementChild; const sel = row.querySelector('select'); if (sel) sel.focus();
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches('.item-product')) {
      const p = productsData().find(x => String(x.id) === e.target.value);
      const row = e.target.closest('tr');
      if (p && row) {
        const pr = row.querySelector('.price'); if (pr) pr.value = p.price;
        const q = row.querySelector('.qty'); if (q && !q.value) q.value = 1;
        const st = row.querySelector('.stock-note'); if (st) st.textContent = 'Stock: ' + p.stock;
      }
      recalc();
    }
    if (e.target.matches('#f-country')) loadRegions(e.target.value);
    if (e.target.matches('#f-store')) {
      const opt = e.target.selectedOptions[0];
      if (opt && opt.dataset.country && $('#f-country') && $('#f-country').value !== opt.dataset.country) { $('#f-country').value = opt.dataset.country; loadRegions(opt.dataset.country); }
      if (opt && opt.dataset.currency) $$('.cur-label').forEach(x => x.textContent = opt.dataset.currency);
    }
    if (e.target.matches('#f-region')) recalc();
    if (e.target.matches('#f-courier')) { const o = e.target.selectedOptions[0]; const f = $('#f-courier-fee'); if (f && o) f.value = o.dataset.fee || ''; }
  });
  document.addEventListener('input', function (e) { if (e.target.closest('#order-form') && e.target.matches('.qty,.price,#f-discount,#f-delivery')) recalc(); });

  function recalc() {
    const form = $('#order-form'); if (!form) return;
    let sub = 0;
    $$('#items-body tr').forEach(r => {
      const q = parseFloat((r.querySelector('.qty') || {}).value) || 0;
      const p = parseFloat((r.querySelector('.price') || {}).value) || 0;
      const lt = Math.round(q * p * 100) / 100; sub += lt;
      const c = r.querySelector('.line-total'); if (c) c.textContent = fmt(lt);
    });
    const disc = parseFloat($('#f-discount').value) || 0, del = parseFloat($('#f-delivery').value) || 0;
    const base = Math.max(0, sub - disc + del);
    let rate = parseFloat(form.dataset.taxRate || 0);
    const reg = $('#f-region'); const ro = reg && reg.selectedOptions[0];
    if (ro && ro.dataset.tax !== undefined && ro.dataset.tax !== '' && form.dataset.taxEnabled === '1') rate = parseFloat(ro.dataset.tax);
    if (form.dataset.taxEnabled !== '1') rate = 0;
    const incl = form.dataset.taxInclusive === '1';
    let tax = 0, total = base;
    if (rate > 0) { if (incl) tax = base * rate / (100 + rate); else { tax = base * rate / 100; total = base + tax; } }
    $('#t-sub').textContent = fmt(sub); $('#t-tax').textContent = fmt(tax); $('#t-total').textContent = fmt(total);
    $$('.tax-el').forEach(el => { el.style.display = rate > 0 ? '' : 'none'; });
    const tl = $('#t-tax-label'); if (tl) tl.textContent = (form.dataset.taxName || 'Tax') + ' ' + rate + '%' + (incl ? ' (incl.)' : '');
  }

  function loadRegions(countryId) {
    const base = document.body.dataset.base;
    fetch(base + '/api/regions?country=' + encodeURIComponent(countryId), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(r => r.json()).then(d => {
        const sel = $('#f-region'); if (!sel) return;
        sel.innerHTML = '<option value="">— select —</option>' + d.regions.map(r => '<option value="' + r.id + '" data-tax="' + (r.tax_rate == null ? '' : r.tax_rate) + '">' + esc(r.name) + '</option>').join('');
        const c = d.country || {};
        const lbl = $('#l-region'); if (lbl) lbl.textContent = c.region_label || 'Region';
        const cl = $('#l-area'); if (cl) cl.textContent = c.city_label || 'City / Area';
        const pw = $('#w-postal'); if (pw) pw.style.display = c.postal_enabled == 1 ? '' : 'none';
        const pl = $('#l-postal'); if (pl) { pl.textContent = c.postal_label || 'Postal code'; pl.classList.toggle('req', c.postal_required == 1); }
        const ph = $('#f-phone'); if (ph && c.phone_example) ph.placeholder = c.phone_example;
        const form = $('#order-form');
        if (form) { form.dataset.taxRate = c.tax_rate || 0; form.dataset.taxEnabled = c.tax_enabled == 1 ? '1' : '0'; form.dataset.taxInclusive = c.tax_inclusive == 1 ? '1' : '0'; form.dataset.taxName = c.tax_name || 'Tax'; }
        const dl = $('#areas-list'); if (dl) dl.innerHTML = '';
        recalc();
      });
  }
  document.addEventListener('change', function (e) {
    if (!e.target.matches('#f-region')) return;
    const base = document.body.dataset.base;
    fetch(base + '/api/regions?region=' + encodeURIComponent(e.target.value), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(r => r.json()).then(d => { const dl = $('#areas-list'); if (dl) dl.innerHTML = (d.areas || []).map(a => '<option value="' + esc(a) + '">').join(''); });
  });

  // phone check
  let phoneTimer;
  document.addEventListener('input', function (e) { if (e.target.matches('#f-phone')) { clearTimeout(phoneTimer); phoneTimer = setTimeout(checkPhone, 600); } });
  document.addEventListener('focusout', function (e) { if (e.target.matches('#f-phone')) { clearTimeout(phoneTimer); checkPhone(); } });
  function checkPhone() {
    const inp = $('#f-phone'), box = $('#phone-info'); if (!inp || !box) return;
    const v = inp.value.trim(); if (v.length < 6) { box.innerHTML = ''; return; }
    const base = document.body.dataset.base;
    const country = ($('#f-country') || {}).value || '';
    const ex = inp.dataset.exclude || '';
    fetch(base + '/api/phone-check?phone=' + encodeURIComponent(v) + '&country=' + encodeURIComponent(country) + '&exclude=' + ex, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(r => r.json()).then(d => {
        let h = '';
        if (d.phone && d.phone !== v) h += '<div class="muted">Normalised: <b>' + esc(d.phone) + '</b>' + (d.valid ? '' : ' <span class="neg">– doesn\'t look like a valid number</span>') + '</div>';
        if (d.blacklisted) h += '<div class="bad-box">⛔ <b>Blacklisted</b>' + (d.reason ? ': ' + esc(d.reason) : '') + '</div>';
        if (d.count) {
          h += '<div class="warn-box">⚠ <b>' + d.count + ' previous order(s)</b> – ' + d.delivered + ' delivered, ' + d.returns + ' returned, ' + d.cancelled + ' cancelled/discarded<br>' +
            d.orders.slice(0, 5).map(o => '<a href="' + base + '/orders/view?id=' + o.id + '" target="_blank">' + esc(o.order_no) + '</a> ' + esc(o.status) + ' · ' + esc(o.created_at.substring(0, 10))).join('<br>') + '</div>';
        }
        box.innerHTML = h;
      }).catch(() => {});
  }

  /* ---------- init ---------- */
  function init(root) {
    root = root || document;
    if ($('#order-form', root) || $('#order-form')) recalc();
    updateBulk();
    $$('[data-autofocus]', root).forEach(el => el.focus());
    // collapsible sections remember open/closed per user device
    $$('details[data-remember]', root).forEach(d => {
      const k = 'ecd:' + d.dataset.remember;
      try { const v = localStorage.getItem(k); if (v === '1') d.open = true; else if (v === '0') d.open = false; } catch (e) { }
      if (!d.dataset.bound) { d.dataset.bound = 1; d.addEventListener('toggle', () => { try { localStorage.setItem(k, d.open ? '1' : '0'); } catch (e) { } }); }
    });
    // optional table columns (orders list)
    $$('[data-extra-cols]', root).forEach(cb => {
      const k = 'ecd:' + cb.dataset.extraCols; const box = document.querySelector(cb.dataset.target);
      try { cb.checked = localStorage.getItem(k) === '1'; } catch (e) { }
      if (box) box.classList.toggle('show-extra', cb.checked);
    });
  }
  document.addEventListener('DOMContentLoaded', () => init(document));
  if ('serviceWorker' in navigator === false) { /* no SW: keeps deployment simple */ }
})();

/* close country switcher / dropdown menus on outside click / Esc */
document.addEventListener('click', e => { document.querySelectorAll('details[data-ws-switch][open], details.menu[open]').forEach(d => { if (!d.contains(e.target)) d.removeAttribute('open'); }); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') document.querySelectorAll('details[data-ws-switch][open], details.menu[open]').forEach(d => d.removeAttribute('open')); });
document.addEventListener('change', e => {
  const cb = e.target.closest('[data-extra-cols]'); if (!cb) return;
  try { localStorage.setItem('ecd:' + cb.dataset.extraCols, cb.checked ? '1' : '0'); } catch (x) { }
  const box = document.querySelector(cb.dataset.target); if (box) box.classList.toggle('show-extra', cb.checked);
}, true);

/* settlement: live per-line net + reconciliation against "Amount received" */
(function () {
  const fmt = n => (Math.round(n * 100) / 100).toFixed(2);
  function recalc(form) {
    let n = 0, cod = 0, fee = 0;
    form.querySelectorAll('tr[data-line]').forEach(tr => {
      const c = parseFloat(tr.querySelector('[data-cod]')?.value || 0) || 0, f = parseFloat(tr.querySelector('[data-fee]')?.value || 0) || 0;
      const cell = tr.querySelector('[data-net]'); if (cell && tr.querySelector('[data-cod]')) cell.textContent = fmt(c - f);
      if (tr.querySelector('.settle-cb')?.checked) { n++; cod += c; fee += f; }
    });
    const set = (s, v) => { const el = form.querySelector(s); if (el) el.textContent = v; };
    set('[data-sel-n]', n); set('[data-sel-cod]', fmt(cod)); set('[data-sel-fee]', fmt(fee)); set('[data-sel-net]', fmt(cod - fee));
    const r = form.querySelector('[data-received]'), msg = form.querySelector('[data-recon-msg]');
    if (!r || !msg) return;
    if (r.value === '') { msg.textContent = ''; msg.className = ''; return; }
    const d = Math.round(((parseFloat(r.value) || 0) - (cod - fee)) * 100) / 100;
    msg.textContent = Math.abs(d) <= 0.01 ? '✓ matches amount received' : 'difference ' + fmt(d);
    msg.className = Math.abs(d) <= 0.01 ? 'ok' : 'bad';
  }
  document.addEventListener('input', e => { const f = e.target.closest('form[data-settle]'); if (f) recalc(f); });
  document.addEventListener('change', e => { const f = e.target.closest('form[data-settle]'); if (f) setTimeout(() => recalc(f), 0); });
  const init = () => document.querySelectorAll('form[data-settle]').forEach(recalc);
  document.addEventListener('DOMContentLoaded', init); document.addEventListener('pjax:done', init); init();
})();

/* =====================================================================
   v2.1 redesign – additive only. Nothing above was changed.
   - section enter on pjax (CSS does the animation; this only marks same-section refreshes as "soft")
   - KPI count-up once per section
   - show-password + Caps Lock hint on the sign-in form
   - ⌘K / Ctrl+K palette built from the sidebar the server already rendered (so can() permissions are respected)
   ===================================================================== */
(function () {
  'use strict';
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const reduced = () => window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  const isMac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent || '');
  const SVG = d => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>';
  const EYE = SVG('<path d="M2.5 12S6 5 12 5s9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7z"/><circle cx="12" cy="12" r="3"/>');
  const EYE_OFF = SVG('<path d="M3 3l18 18M10.6 5.1A9.7 9.7 0 0 1 12 5c6 0 9.5 7 9.5 7a17 17 0 0 1-3 3.8M6.6 6.6A17 17 0 0 0 2.5 12S6 19 12 19a9.6 9.6 0 0 0 4.4-1.1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>');
  const SEARCH = SVG('<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>');

  /* ---- count-up: first number inside each hero KPI value, once ---- */
  function countUp(root) {
    if (reduced()) return;
    $$('.hero-kpis .k-val', root || document).forEach(el => {
      const tn = Array.from(el.childNodes).find(n => n.nodeType === 3 && /\d/.test(n.nodeValue));
      if (!tn) return;
      const m = tn.nodeValue.match(/^(\D*?)(-?[\d,]+(?:\.\d+)?)(.*)$/s); if (!m) return;
      const target = parseFloat(m[2].replace(/,/g, '')); if (!isFinite(target) || target === 0) return;
      const dec = (m[2].split('.')[1] || '').length, grp = m[2].includes(',');
      const fmt = v => m[1] + v.toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec, useGrouping: grp }) + m[3];
      const t0 = performance.now(), dur = 900;
      (function step(t) { const p = Math.min(1, (t - t0) / dur); tn.nodeValue = fmt(target * (1 - Math.pow(1 - p, 3))); if (p < 1) requestAnimationFrame(step); else tn.nodeValue = fmt(target); })(t0);
    });
  }

  /* ---- pjax: app.js replaces #main-content then pushes state; this observer runs right after ---- */
  let lastPath = location.pathname + (new URLSearchParams(location.search).get('r') || '');
  const main = $('.main');
  if (main && window.MutationObserver) new MutationObserver(muts => {
    muts.forEach(m => m.addedNodes.forEach(n => {
      if (n.id !== 'main-content') return;
      const p = location.pathname + (new URLSearchParams(location.search).get('r') || '');
      const same = p === lastPath; lastPath = p;
      n.classList.toggle('ecd-soft', same);
      if (!same) { countUp(n); window.scrollTo(0, 0); }
    }));
  }).observe(main, { childList: true });

  /* ---- sign-in: show password + Caps Lock hint ---- */
  function enhanceLogin() {
    const pw = $('.auth-card input[type=password]'); if (!pw || pw.dataset.enhanced) return;
    pw.dataset.enhanced = 1;
    const field = pw.closest('.field') || pw.parentElement; field.classList.add('pw-field');
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'pw-toggle'; b.setAttribute('aria-label', 'Show password'); b.setAttribute('aria-pressed', 'false'); b.setAttribute('aria-controls', pw.id || ''); b.innerHTML = EYE;
    b.addEventListener('click', () => { const show = pw.type === 'password'; pw.type = show ? 'text' : 'password'; b.setAttribute('aria-pressed', show); b.setAttribute('aria-label', show ? 'Hide password' : 'Show password'); b.innerHTML = show ? EYE_OFF : EYE; pw.focus(); });
    field.appendChild(b);
    const caps = document.createElement('p'); caps.className = 'caps-hint'; caps.setAttribute('role', 'status'); caps.textContent = 'Caps Lock is on'; field.after(caps);
    ['keydown', 'keyup'].forEach(ev => pw.addEventListener(ev, e => { if (e.getModifierState) caps.classList.toggle('show', e.getModifierState('CapsLock')); }));
    const form = pw.form; if (form) form.addEventListener('submit', () => { const s = $('button:not([type=button])', form); if (s) setTimeout(() => { s.disabled = true; s.textContent = 'Signing in…'; }, 0); });
  }

  /* ---- ⌘K / Ctrl+K palette ---- */
  let k, scrim, list, input, idx = 0;
  function items() { return $$('.ecd-k-item', list).filter(i => !i.hidden); }
  function hl() { const it = items(); it.forEach((x, n) => { x.classList.toggle('on', n === idx); x.setAttribute('aria-selected', n === idx); }); if (it[idx]) it[idx].scrollIntoView({ block: 'nearest' }); }
  function filter() {
    const v = input.value.trim().toLowerCase(); idx = 0;
    $$('.ecd-k-item', list).forEach(i => { if (i.dataset.q) { i.hidden = !v; const s = $('span', i); if (s) s.textContent = 'Search orders for “' + input.value.trim() + '”'; return; } i.hidden = v && !i.textContent.toLowerCase().includes(v); });
    $$('.ecd-k-grp', list).forEach(g => { let n = g.nextElementSibling, any = false; while (n && !n.classList.contains('ecd-k-grp')) { if (!n.hidden) any = true; n = n.nextElementSibling; } g.hidden = !any; });
    hl();
  }
  function build() {
    if (k) return true;
    const nav = $$('.sidebar .nav a'); if (!nav.length) return false;
    const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const ordersLink = nav.find(a => /(^|\/|=)orders$/.test(a.getAttribute('href').split('?')[0]) || /[?&]r=orders(&|$)/.test(a.getAttribute('href')));
    let h = '';
    if (ordersLink) h += '<div class="ecd-k-grp">Orders</div><a class="ecd-k-item" data-q="1" role="option" hidden href="#">' + SEARCH + '<span>Search orders</span><small>q</small></a>';
    h += '<div class="ecd-k-grp">Actions</div>';
    const newBtn = nav.find(a => /orders\/new/.test(a.getAttribute('href')));
    if (newBtn) h += '<a class="ecd-k-item" role="option" href="' + esc(newBtn.href) + '">' + newBtn.querySelector('svg').outerHTML + 'New order</a>';
    h += '<a class="ecd-k-item" role="option" href="#" data-theme-run="1">' + SVG('<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>') + 'Toggle light / dark appearance</a>';
    h += '<div class="ecd-k-grp">Go to</div>';
    nav.forEach(a => { const sv = a.querySelector('svg'); h += '<a class="ecd-k-item" role="option" href="' + esc(a.href) + '">' + (sv ? sv.outerHTML : '') + esc(a.textContent.trim()) + '</a>'; });
    $$('.ws-menu a.ws-all').forEach(a => { h += '<a class="ecd-k-item" role="option" href="' + esc(a.href) + '">' + SVG('<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>') + esc(a.textContent.trim()) + '</a>'; });
    scrim = document.createElement('div'); scrim.className = 'ecd-k-scrim';
    k = document.createElement('div'); k.className = 'ecd-k'; k.setAttribute('role', 'dialog'); k.setAttribute('aria-modal', 'true'); k.setAttribute('aria-label', 'Search and go to');
    k.innerHTML = '<div class="ecd-k-in">' + SEARCH + '<input type="text" placeholder="Search pages, orders and actions…" aria-label="Search pages, orders and actions" autocomplete="off" role="combobox" aria-expanded="true" aria-controls="ecd-k-list"><kbd>esc</kbd></div>'
      + '<div class="ecd-k-list" id="ecd-k-list" role="listbox">' + h + '</div>'
      + '<div class="ecd-k-foot"><span>↑ ↓ to move</span><span>↵ to open</span><span style="margin-left:auto">' + (isMac ? '⌘' : 'Ctrl') + ' K opens this anywhere</span></div>';
    document.body.append(scrim, k);
    list = $('.ecd-k-list', k); input = $('input', k);
    input.addEventListener('input', filter);
    scrim.addEventListener('click', close);
    list.addEventListener('click', e => {
      const it = e.target.closest('.ecd-k-item'); if (!it) return;
      if (it.dataset.themeRun) { e.preventDefault(); close(); const t = $('[data-action="theme"]'); if (t) t.click(); }
      else if (it.dataset.q && ordersLink) { e.preventDefault(); const u = ordersLink.href; location.href = u + (u.includes('?') ? '&' : '?') + 'q=' + encodeURIComponent(input.value.trim()); }
    });
    return true;
  }
  function open() { if (!build()) return; scrim.classList.add('show'); k.classList.add('show'); input.value = ''; filter(); setTimeout(() => input.focus(), 10); }
  function close() { if (!k) return; scrim.classList.remove('show'); k.classList.remove('show'); }
  document.addEventListener('keydown', e => {
    if ((e.metaKey || e.ctrlKey) && !e.altKey && (e.key || '').toLowerCase() === 'k' && $('.sidebar .nav')) { e.preventDefault(); (k && k.classList.contains('show')) ? close() : open(); return; }
    if (!k || !k.classList.contains('show')) return;
    const it = items();
    if (e.key === 'Escape') { e.preventDefault(); close(); }
    else if (e.key === 'ArrowDown') { e.preventDefault(); idx = Math.min(it.length - 1, idx + 1); hl(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); idx = Math.max(0, idx - 1); hl(); }
    else if (e.key === 'Enter') { e.preventDefault(); if (it[idx]) it[idx].click(); }
  });
  function addSearchButton() {
    const title = $('.topbar .title'); if (!title || $('.ecd-search')) return;
    const b = document.createElement('button'); b.type = 'button'; b.className = 'ecd-search'; b.setAttribute('aria-label', 'Search and go to'); b.setAttribute('aria-keyshortcuts', 'Control+K Meta+K');
    b.innerHTML = SEARCH + '<span class="lbl">Search or jump to…</span><kbd>' + (isMac ? '⌘' : 'Ctrl') + ' K</kbd>';
    b.addEventListener('click', open);
    title.after(b);
  }

  function ready() { countUp(document); enhanceLogin(); addSearchButton(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();
