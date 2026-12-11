/* Cabinet → My listings: "Voľné / Prenajaté" switch with an optional "available from" date. */
(function () {
  'use strict';
  var cfg = window.tbfRented; if (!cfg) return;
  var T = cfg.i18n;
  function post(data) {
    var body = new URLSearchParams(data); body.set('action', 'tbf_rented'); body.set('nonce', cfg.nonce);
    return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
  }
  function build(row, id, st) {
    var box = document.createElement('div');
    box.className = 'tbf-rent-switch' + (st.rented ? ' is-rented' : '');
    box.innerHTML =
      '<div class="tbf-rent-switch__seg" role="radiogroup">' +
        '<button type="button" data-v="0" role="radio"></button>' +
        '<button type="button" data-v="1" role="radio"></button>' +
      '</div>' +
      '<label class="tbf-rent-switch__from"><span></span><input type="date"></label>' +
      '<span class="tbf-rent-switch__msg" role="status" aria-live="polite"></span>';
    var b = box.querySelectorAll('button'), input = box.querySelector('input'), msg = box.querySelector('.tbf-rent-switch__msg');
    b[0].textContent = T.free; b[1].textContent = T.rented;
    box.querySelector('.tbf-rent-switch__from span').textContent = T.from;
    input.value = st.from || '';
    function paint(r) {
      box.classList.toggle('is-rented', r);
      b[0].setAttribute('aria-checked', String(!r)); b[1].setAttribute('aria-checked', String(r));
    }
    function save(r) {
      msg.textContent = ''; box.classList.add('is-busy');
      post({ post_id: id, rented: r ? '1' : '', from: r ? input.value : '' }).then(function (j) {
        box.classList.remove('is-busy');
        if (j && j.success) { st.rented = r; paint(r); if (!r) input.value = ''; msg.textContent = T.saved; setTimeout(function () { msg.textContent = ''; }, 2500); }
        else { paint(st.rented); msg.textContent = (j && j.data && j.data.message) || T.error; }
      }).catch(function () { box.classList.remove('is-busy'); paint(st.rented); msg.textContent = T.error; });
    }
    b[0].addEventListener('click', function () { if (st.rented) save(false); });
    b[1].addEventListener('click', function () { if (!st.rented) save(true); });
    input.addEventListener('change', function () { if (st.rented) save(true); });
    paint(!!st.rented);
    var host = row.querySelector('.tb-listing-row__info') || row;
    host.appendChild(box);
  }
  function run() {
    document.querySelectorAll('.tb-listing-row[id^="listing-"]').forEach(function (row) {
      if (row.querySelector('.tbf-rent-switch')) return;
      var id = parseInt(row.id.replace('listing-', ''), 10);
      var st = cfg.states[id]; if (!st) return;
      var badge = row.querySelector('.tb-listing-row__badge');
      /* Only for published listings (status badge colour #02f797 = "Zverejnené"). */
      if (badge && !/02f797|rgb\(2, 247, 151\)/i.test(badge.getAttribute('style') || '')) return;
      build(row, id, st);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
  new MutationObserver(run).observe(document.body, { childList: true, subtree: true });
})();
