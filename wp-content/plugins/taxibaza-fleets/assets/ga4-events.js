/* TaxiBaza — GA4 events (G-82EESDNFQV). Sent only once the visitor has allowed statistics cookies (Complianz);
   until then they are kept in this browser (localStorage, up to 7 days) and sent on a later page.
   No names, e-mails, phones or message texts — only IDs, types and places. */
(function () {
  'use strict';
  var KEY = 'tbf_ga_q', MAX_AGE = 7 * 864e5, timer = null;
  function lang(){ return (document.documentElement.lang || 'sk').slice(0,2).toLowerCase(); }
  function load(){ try { return JSON.parse(localStorage.getItem(KEY) || '[]') || []; } catch (e) { return mem; } }
  var mem = [];
  function save(q){ mem = q; try { localStorage.setItem(KEY, JSON.stringify(q)); } catch (e) {} }
  function cookie(name){ var m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)')); return m ? m[1] : null; }
  /* Complianz: statistics allowed? (no Complianz on the page -> gtag alone decides) */
  function allowed(){
    if (typeof window.gtag !== 'function') return false;
    var st = cookie('cmplz_statistics'), mk = cookie('cmplz_marketing');
    if (st === null && mk === null) return !document.querySelector('#cmplz-cookiebanner-container, .cmplz-cookiebanner');
    return st === 'allow' || mk === 'allow';
  }
  function flush(){
    var q = load(); if (!q.length) { stop(); return; }
    var now = Date.now();
    q = q.filter(function (e) { return now - (e.t || now) < MAX_AGE; });
    if (!allowed()) { save(q); return; }
    while (q.length) { var e = q.shift(); window.gtag('event', e.name, e.params); }
    save([]); stop();
  }
  function stop(){ if (timer) { clearInterval(timer); timer = null; } }
  function start(){ if (!timer) { timer = setInterval(flush, 1500); } setTimeout(flush, 300); }
  window.tbTrack = function (name, params) {
    params = params || {}; params.site_lang = params.site_lang || lang();
    var q = load(); q.push({ name: name, params: params, t: Date.now() }); save(q); start();
  };
  /* Events handed over by the server before a redirect (sign_up, listing_submit). */
  (function take(){
    var raw = cookie('tbf_ga'); if (!raw) return;
    document.cookie = 'tbf_ga=; Max-Age=0; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
    try { (JSON.parse(decodeURIComponent(raw)) || []).forEach(function (e) { if (e && (e[0] === 'sign_up' || e[0] === 'listing_submit')) window.tbTrack(e[0], e[1] || {}); }); } catch (err) {}
  })();
  if (load().length) start();
  ['cmplz_status_change', 'cmplz_enable_category', 'cmplz_fire_categories'].forEach(function (ev) { document.addEventListener(ev, function () { setTimeout(flush, 500); }); });
  function listingId(el){
    var f = document.querySelector('#tb-owner-form input[name="listing_id"]');
    if (f && f.value) return f.value;
    var c = el && el.closest('[data-listing-id]'); return c ? c.getAttribute('data-listing-id') : undefined;
  }
  function where(el){
    if (el.closest('.tb-owner-box')) return 'listing_owner_box';
    if (el.closest('.tb-lightbox')) return 'listing_gallery';
    if (el.closest('.tb-cta-tg')) return 'cta_block';
    if (el.closest('footer')) return 'footer';
    if (el.closest('header')) return 'header';
    return 'other';
  }
  document.addEventListener('click', function (ev) {
    var el = ev.target.closest('a, button'); if (!el) return;
    if (el.matches('.tb-owner-box__cta, .tb-lightbox__mobile-cta') ||
        /Kontaktovať vlastníka|Зв.язатися з власником|Связаться с владельцем|Contact (the )?owner/i.test(el.textContent)) {
      window.tbTrack('contact_owner_click', { listing_id: listingId(el), location: where(el) }); return;
    }
    var href = el.getAttribute('href') || '';
    if (/^https?:\/\/(www\.)?t\.me\//i.test(href)) {
      window.tbTrack('telegram_click', { link_url: href, location: where(el) });
    }
  }, true);
})();

/* generate_lead — only when the rental request (#tb-owner-form, AJAX taxi_rental_owner_message) really succeeded. */
(function () {
  'use strict';
  if (!window.fetch) { return; }
  var orig = window.fetch;
  window.fetch = function (input, init) {
    var body = init && init.body, action = '', listing = '';
    if (body && typeof FormData !== 'undefined' && body instanceof FormData) {
      action = String(body.get('action') || '');
      listing = String(body.get('listing_id') || '');
    }
    var p = orig.apply(this, arguments);
    if (action !== 'taxi_rental_owner_message') { return p; }
    return p.then(function (res) {
      try {
        res.clone().json().then(function (j) {
          if (j && j.success === true && window.tbTrack) { window.tbTrack('generate_lead', { form: 'rental_request', listing_id: listing || undefined }); }
        }).catch(function () {});
      } catch (e) { /* not JSON */ }
      return res;
    });
  };
})();
