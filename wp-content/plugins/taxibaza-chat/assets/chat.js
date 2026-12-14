/* TaxiBaza Chat — cabinet "Správy". Plain JS, no build step. */
(function () {
  'use strict';
  var C = window.tbcChat, root = document.getElementById('tbc-app');
  if (!C || !root) return;
  var T = C.i18n;
  var ICON = {
    search: '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M15.5 14h-.79l-.28-.27A6.471 6.471 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/></svg>',
    tick: '<svg class="tbc__tick" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M18 7l-1.41-1.41-6.34 6.34 1.41 1.41L18 7zm4.24-1.41L11.66 16.17 7.48 12l-1.41 1.41L11.66 19l12-12-1.42-1.41zM.41 13.41L6 19l1.41-1.41L1.83 12 .41 13.41z"/></svg>',
    block: '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zM4 12c0-4.42 3.58-8 8-8 1.85 0 3.55.63 4.9 1.69L5.69 16.9A7.902 7.902 0 0 1 4 12zm8 8c-1.85 0-3.55-.63-4.9-1.69L18.31 7.1A7.902 7.902 0 0 1 20 12c0 4.42-3.58 8-8 8z"/></svg>',
    flag: '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M14.4 6 14 4H5v17h2v-7h5.6l.4 2h7V6h-5.6zm3.6 8h-3.36l-.4-2H7V6h5.36l.4 2H18v6z"/></svg>',
    trash: '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M16 9v10H8V9h8m-1.5-6h-5l-1 1H5v2h14V4h-3.5l-1-1zM18 7H6v12c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7z"/></svg>',
    send: '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 4l-1.41 1.41L16.17 11H4v2h12.17l-5.58 5.59L12 20l8-8z"/></svg>',
    back: '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M15.41 7.41 14 6l-6 6 6 6 1.41-1.41L10.83 12z"/></svg>',
    chat: '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm0 14H6l-2 2V4h16v12zM7 9h2v2H7zm4 0h2v2h-2zm4 0h2v2h-2z"/></svg>',
    warn: '<svg width="32" height="32" viewBox="0 0 24 24" aria-hidden="true"><path fill="#f5b400" d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>'
  };
  var S = { threads: [], q: '', open: 0, thread: null, msgs: [], last: 0, listVersion: '', start: 0, startCard: null, busy: false, more: false };
  var params = new URLSearchParams(location.search);
  S.open = parseInt(params.get('thread') || C.open || 0, 10) || 0;
  S.start = parseInt(params.get('listing') || 0, 10) || 0;

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function api(path, opt) {
    opt = opt || {};
    var url = C.rest + path + (path.indexOf('?') > -1 ? '&' : '?') + 'lang=' + encodeURIComponent(C.lang);
    var init = { method: opt.method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce } };
    if (opt.body) { init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(opt.body); }
    return fetch(url, init).then(function (r) { return r.json().then(function (j) { if (!r.ok) { var e = new Error((j && j.message) || T.err_generic); e.data = j; throw e; } return j; }); });
  }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function time(iso) { var d = new Date(iso); return pad(d.getHours()) + ':' + pad(d.getMinutes()); }
  function date(iso) { var d = new Date(iso); return pad(d.getDate()) + '.' + pad(d.getMonth() + 1) + '.' + d.getFullYear(); }
  function sameDay(a, b) { a = new Date(a); b = new Date(b); return a.toDateString() === b.toDateString(); }
  function listDate(iso) { return sameDay(iso, new Date()) ? time(iso) : date(iso); }
  function toast(msg) { var t = document.createElement('div'); t.className = 'tbc__toast'; t.setAttribute('role', 'status'); t.textContent = msg; document.body.appendChild(t); setTimeout(function () { t.remove(); }, 2600); }
  function setUrl() {
    var p = new URLSearchParams(location.search); p.set('tab', 'messages');
    if (S.open) { p.set('thread', S.open); p.delete('listing'); } else { p.delete('thread'); }
    history.replaceState(null, '', location.pathname + '?' + p.toString());
  }

  /* ---------- layout ---------- */
  root.innerHTML =
    '<aside class="tbc__side">' +
      '<div class="tbc__search"><label>' + ICON.search + '<input type="search" placeholder="' + esc(T.search) + '" aria-label="' + esc(T.search) + '"></label></div>' +
      '<ul class="tbc__list" role="list"></ul>' +
      '<div class="tbc__side-foot"><label><input type="checkbox" class="tbc__mailpref"' + (C.mail ? ' checked' : '') + '> ' + esc(T.notify_pref) + '</label></div>' +
    '</aside>' +
    '<section class="tbc__main" aria-live="polite"></section>';
  var listEl = root.querySelector('.tbc__list'), mainEl = root.querySelector('.tbc__main'), searchEl = root.querySelector('input[type=search]');
  root.setAttribute('data-state', 'ready');

  root.querySelector('.tbc__mailpref').addEventListener('change', function (e) {
    api('prefs', { method: 'POST', body: { mail: e.target.checked ? 1 : 0 } }).then(function () { toast(T.rent_saved || '✓'); }).catch(function () {});
  });

  var sTimer;
  searchEl.addEventListener('input', function () { clearTimeout(sTimer); sTimer = setTimeout(function () { S.q = searchEl.value.trim(); loadList(); }, 300); });

  /* ---------- list ---------- */
  function renderList() {
    if (!S.threads.length) {
      listEl.innerHTML = '<li class="tbc__empty" style="padding:32px 16px">' + esc(S.q ? '—' : T.empty) + '</li>';
      return;
    }
    listEl.innerHTML = S.threads.map(function (t) {
      var last = t.last, text = last ? (last.hidden ? T.hidden_msg : last.text.split('\n').pop()) : '';
      var side = t.unread ? '<span class="tbc__badge">' + t.unread + '</span>' : (last && last.mine ? ICON.tick.replace('tbc__tick', 'tbc__tick' + (last.read ? ' is-read' : '')) : '');
      return '<li><button type="button" class="tbc__item' + (t.id === S.open ? ' is-active' : '') + (t.unread ? ' is-unread' : '') + '" data-id="' + t.id + '">' +
        '<span class="tbc__item-top"><span class="tbc__item-name">' + esc(t.other.name) + '</span><span class="tbc__item-date">' + esc(last ? listDate(last.time) : '') + '</span></span>' +
        '<span class="tbc__item-car">' + esc(t.listing.title || T.deleted_listing) + '</span>' +
        '<span class="tbc__item-bottom"><span class="tbc__item-text">' + esc(text) + '</span>' + side + '</span>' +
      '</button></li>';
    }).join('');
  }
  listEl.addEventListener('click', function (e) { var b = e.target.closest('.tbc__item'); if (b) openThread(parseInt(b.getAttribute('data-id'), 10)); });

  var BOOT = C.boot || null, BOOT_THREAD = BOOT && BOOT.thread || null, BOOT_LISTING = BOOT && BOOT.listing || null;
  function loadList() {
    if (BOOT && !S.q) {
      var b = BOOT; BOOT = null; S.listVersion = b.list_version || '';
      S.threads = b.threads || []; renderList(); badge(b.unread);
      return Promise.resolve();
    }
    return api('threads' + (S.q ? '?q=' + encodeURIComponent(S.q) : '')).then(function (j) {
      S.threads = j.threads || []; renderList(); badge(j.unread);
    });
  }

  function badge(n) {
    document.querySelectorAll('[data-tbc-tab-badge]').forEach(function (b) { b.textContent = n; b.hidden = !n; });
  }

  /* ---------- thread ---------- */
  function emptyMain() {
    root.setAttribute('data-view', 'list');
    mainEl.innerHTML = '<div class="tbc__empty"><span class="tbc__empty-icon">' + ICON.chat + '</span><p>' + esc(S.threads.length ? T.pick : T.empty + ' ' + T.empty_hint) + '</p></div>';
  }

  function carHtml(l) {
    if (!l || !l.title) return '';
    var img = l.image ? '<img src="' + esc(l.image) + '" alt="" width="64" height="48" loading="lazy">' : '<span class="tbc__car-ph"></span>';
    var price = l.price ? '<div class="tbc__car-price">' + esc(T.per_week.replace('%s', l.price)) + '</div>' : '';
    var inner = img + '<div><div class="tbc__car-title">' + esc(l.title) + '</div>' + price + '</div>';
    return l.url ? '<a class="tbc__car" href="' + esc(l.url) + '">' + inner + '</a>' : '<div class="tbc__car">' + inner + '</div>';
  }

  function statusText(o) {
    if (o.online) return '<div class="tbc__status is-online">' + esc(T.online) + '</div>';
    if (o.seen) return '<div class="tbc__status">' + esc(T.seen.replace('%s', listDate(o.seen) + (sameDay(o.seen, new Date()) ? '' : ' ' + time(o.seen)))) + '</div>';
    return '';
  }

  function renderThreadShell(th) {
    root.setAttribute('data-view', 'thread');
    var tools = th ? '<div class="tbc__tools">' +
      '<button type="button" class="tbc__tool" data-act="block" title="' + esc(th.state === 'you_blocked' ? T.unblock : T.block) + '" aria-label="' + esc(th.state === 'you_blocked' ? T.unblock : T.block) + '">' + ICON.block + '</button>' +
      '<button type="button" class="tbc__tool" data-act="report" title="' + esc(T.report) + '" aria-label="' + esc(T.report) + '">' + ICON.flag + '</button>' +
      '<button type="button" class="tbc__tool" data-act="delete" title="' + esc(T.delete) + '" aria-label="' + esc(T.delete) + '">' + ICON.trash + '</button></div>' : '';
    var who = th ? '<div><div class="tbc__name">' + esc(th.other.name) + '</div>' + statusText(th.other) + '</div>' : (S.startOwner ? '<div><div class="tbc__name">' + esc(S.startOwner.name) + '</div>' + statusText(S.startOwner) + '</div>' : '<div></div>');
    mainEl.innerHTML =
      '<header class="tbc__head"><div class="tbc__head-who"><button type="button" class="tbc__back" aria-label="' + esc(T.back) + '">' + ICON.back + '</button>' + who + '</div>' + tools + '</header>' +
      carHtml(th ? th.listing : S.startCard) +
      '<div class="tbc__msgs" role="log" aria-live="polite"></div>' +
      '<p class="tbc__error" hidden></p>' +
      '<form class="tbc__compose"><textarea rows="1" maxlength="2000" placeholder="' + esc(T.placeholder) + '" aria-label="' + esc(T.placeholder) + '"></textarea><button type="submit" class="tbc__send" aria-label="' + esc(T.send) + '">' + ICON.send + '</button></form>';
    var ta = mainEl.querySelector('textarea');
    ta.addEventListener('input', function () { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 160) + 'px'; });
    ta.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.matchMedia('(pointer:fine)').matches) { e.preventDefault(); mainEl.querySelector('form').requestSubmit(); } });
    mainEl.querySelector('form').addEventListener('submit', function (e) { e.preventDefault(); send(ta); });
    mainEl.querySelector('.tbc__back').addEventListener('click', function () { S.open = 0; S.thread = null; setUrl(); renderList(); emptyMain(); });
    mainEl.querySelectorAll('[data-act]').forEach(function (b) { b.addEventListener('click', function () { tool(b.getAttribute('data-act')); }); });
    var box = mainEl.querySelector('.tbc__msgs');
    box.addEventListener('scroll', function () { if (box.scrollTop < 40 && S.more && !S.busy) older(); });
    applyState(th ? th.state : '');
  }

  function applyState(state) {
    var form = mainEl.querySelector('.tbc__compose'), box = mainEl.querySelector('.tbc__msgs');
    if (!form || !box) return;
    var old = box.querySelector('.tbc__notice'); if (old) old.remove();
    form.classList.toggle('is-disabled', !!state);
    form.querySelector('textarea').disabled = !!state;
    if (!state) return;
    var n = document.createElement('div'); n.className = 'tbc__notice';
    n.innerHTML = '<span class="tbc__notice-icon">' + ICON.warn + '</span><p>' + esc(T[state] || T.err_generic) + '</p>' + (state === 'you_blocked' ? '<button type="button" class="tbc__btn-outline">' + esc(T.unblock) + '</button>' : '');
    box.appendChild(n);
    var u = n.querySelector('button'); if (u) u.addEventListener('click', function () { setBlock(false); });
    box.scrollTop = box.scrollHeight;
  }

  function msgHtml(m, prev) {
    var day = (!prev || !sameDay(prev.time, m.time)) ? '<div class="tbc__day">' + esc(sameDay(m.time, new Date()) ? T.today : date(m.time)) + '</div>' : '';
    var tick = m.mine ? ICON.tick.replace('tbc__tick', 'tbc__tick' + (m.read ? ' is-read' : '')) : '';
    return day + '<div class="tbc__msg' + (m.mine ? ' is-mine' : '') + (m.hidden ? ' is-hidden' : '') + (m.pending ? ' is-pending' : '') + (m.failed ? ' is-failed' : '') + '" data-id="' + (m.id || '') + '">' +
      '<div class="tbc__bubble">' + esc(m.hidden ? T.hidden_msg : m.text) + '</div>' +
      '<div class="tbc__time">' + esc(time(m.time)) + tick + '</div></div>';
  }

  function renderMsgs(keepBottom) {
    var box = mainEl.querySelector('.tbc__msgs'); if (!box) return;
    var atBottom = keepBottom || box.scrollHeight - box.scrollTop - box.clientHeight < 80;
    var notice = box.querySelector('.tbc__notice');
    box.innerHTML = S.msgs.map(function (m, i) { return msgHtml(m, S.msgs[i - 1]); }).join('');
    if (notice) box.appendChild(notice);
    if (atBottom) box.scrollTop = box.scrollHeight;
  }

  function openThread(id) {
    wake();
    S.open = id; S.start = 0; S.startCard = null; setUrl();
    S.msgs = []; S.last = 0; S.thread = null;
    var t = S.threads.find(function (x) { return x.id === id; });
    if (t) { t.unread = 0; }
    renderList();
    renderThreadShell(t ? { other: t.other, listing: t.listing, state: '' } : null);
    var pre = BOOT_THREAD && BOOT_THREAD.thread && BOOT_THREAD.thread.id === id ? Promise.resolve(BOOT_THREAD) : api('threads/' + id);
    BOOT_THREAD = null;
    return pre.then(function (j) {
      if (S.open !== id) return;
      S.thread = j.thread; S.msgs = j.messages || []; S.more = !!j.more;
      S.last = S.msgs.length ? S.msgs[S.msgs.length - 1].id : 0;
      renderThreadShell(S.thread); renderMsgs(true);
      if (t) { t.unread = 0; renderList(); }
    }).catch(function () { S.open = 0; setUrl(); emptyMain(); });
  }

  function older() {
    if (!S.msgs.length) return;
    S.busy = true;
    var box = mainEl.querySelector('.tbc__msgs'), h = box.scrollHeight;
    api('threads/' + S.open + '?before=' + S.msgs[0].id).then(function (j) {
      S.more = !!j.more; S.msgs = (j.messages || []).concat(S.msgs); renderMsgs(false);
      box.scrollTop = box.scrollHeight - h;
    }).finally(function () { S.busy = false; });
  }

  function showError(msg) { var p = mainEl.querySelector('.tbc__error'); if (!p) return; p.textContent = msg || ''; p.hidden = !msg; }

  function send(ta) {
    wake();
    var text = ta.value.trim(); if (!text) return;
    showError('');
    if (!S.open && S.start) { return startThread(ta, text); }
    var tmp = { id: 0, mine: true, text: text, time: new Date().toISOString(), pending: true };
    S.msgs.push(tmp); renderMsgs(true); ta.value = ''; ta.style.height = '';
    api('threads/' + S.open + '/messages', { method: 'POST', body: { text: text } }).then(function (j) {
      var m = (j.messages || [])[0];
      var i = S.msgs.indexOf(tmp);
      if (m) { if (S.msgs.some(function (x) { return x.id === m.id; })) S.msgs.splice(i, 1); else S.msgs[i] = m; S.last = Math.max(S.last, m.id); }
      renderMsgs(true); loadList();
    }).catch(function (e) {
      S.msgs.splice(S.msgs.indexOf(tmp), 1); renderMsgs(true); ta.value = text;
      showError(e.message);
      var key = e.data && e.data.data && e.data.data.key; if (key === 'blocked_you' || key === 'banned' || key === 'you_blocked') applyState(key);
    });
  }

  function startThread(ta, text) {
    var btn = mainEl.querySelector('.tbc__send'); btn.disabled = true;
    api('start', { method: 'POST', body: { listing: S.start, text: text } }).then(function (j) {
      ta.value = ''; S.start = 0; return loadList().then(function () { return openThread(j.thread); });
    }).catch(function (e) { showError(e.message); }).finally(function () { btn.disabled = false; });
  }

  /* ---------- tools ---------- */
  function dialog(title, body, okLabel) {
    return new Promise(function (resolve) {
      var d = document.createElement('div'); d.className = 'tbc__dialog'; d.setAttribute('role', 'dialog'); d.setAttribute('aria-modal', 'true');
      d.innerHTML = '<div class="tbc__dialog-box">' + (title ? '<h3>' + esc(title) + '</h3>' : '') + body +
        '<div class="tbc__dialog-actions"><button type="button" class="tbc__btn tbc__btn--ghost" data-x="0">' + esc(T.cancel) + '</button><button type="button" class="tbc__btn" data-x="1">' + esc(okLabel || T.confirm) + '</button></div></div>';
      document.body.appendChild(d);
      var ok = d.querySelector('[data-x="1"]'); ok.focus();
      function close(v) { var data = v ? d : null; resolve(data); setTimeout(function () { d.remove(); }, 0); }
      d.addEventListener('click', function (e) { if (e.target === d) close(false); var b = e.target.closest('[data-x]'); if (b) close(b.getAttribute('data-x') === '1'); });
      d.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(false); });
    });
  }
  function setBlock(on) {
    return api('threads/' + S.open + '/block', { method: 'POST', body: { on: on ? 1 : 0 } }).then(function (j) { S.thread = j.thread; renderThreadShell(S.thread); renderMsgs(true); });
  }
  function tool(act) {
    if (!S.open || !S.thread) return;
    if (act === 'block') {
      if (S.thread.state === 'you_blocked') { setBlock(false); return; }
      dialog('', '<p>' + esc(T.confirm_block) + '</p>', T.block).then(function (d) { if (d) setBlock(true); });
    } else if (act === 'delete') {
      dialog('', '<p>' + esc(T.confirm_delete) + '</p>', T.delete).then(function (d) {
        if (!d) return; var id = S.open;
        api('threads/' + id, { method: 'DELETE' }).then(function () { S.open = 0; S.thread = null; setUrl(); return loadList(); }).then(emptyMain);
      });
    } else if (act === 'report') {
      var r = ['spam', 'fraud', 'abuse', 'other'].map(function (k, i) { return '<label><input type="radio" name="tbc-reason" value="' + k + '"' + (i ? '' : ' checked') + '> ' + esc(T['reason_' + k]) + '</label>'; }).join('');
      dialog(T.report_title, '<fieldset style="border:0;margin:0;padding:0;display:grid;gap:10px"><legend style="margin-bottom:8px">' + esc(T.report_reason) + '</legend>' + r + '</fieldset>', T.report).then(function (d) {
        if (!d) return; var reason = d.querySelector('input[name=tbc-reason]:checked').value;
        var lastOther = S.msgs.slice().reverse().find(function (m) { return !m.mine && m.id; });
        api('threads/' + S.open + '/report', { method: 'POST', body: { reason: reason, message: lastOther ? lastOther.id : 0 } }).then(function (j) { toast(j.message || T.report_sent); });
      });
    }
  }

  /* ---------- polling ---------- */
  // Every request boots the whole site (~3 s on this hosting), so poll calmly:
  // 5 s in an active conversation, slower while nothing happens, 60 s in a background tab.
  var pollTimer;
  S.idle = 0;
  function nextDelay() {
    if (document.hidden) return 60000;
    S.idle++;
    var base = S.open ? C.poll : C.poll * 3;
    return Math.min(base * (1 + Math.floor(S.idle / 6)), 20000);
  }
  function wake() { S.idle = 0; }
  function poll() {
    clearTimeout(pollTimer);
    var q = 'sync' + (S.open ? '?thread=' + S.open + '&after=' + S.last : '');
    api(q).then(function (j) {
      badge(j.unread);
      if (j.list_version !== S.listVersion) { S.listVersion = j.list_version; loadList(); }
      if (S.open && j.thread && j.thread.id === S.open) {
        var changed = false;
        (j.messages || []).forEach(function (m) { if (!S.msgs.some(function (x) { return x.id === m.id; })) { S.msgs.push(m); changed = true; } S.last = Math.max(S.last, m.id); });
        if (typeof j.read_upto === 'number') S.msgs.forEach(function (m) { if (m.mine && m.id && m.id <= j.read_upto && !m.read) { m.read = true; changed = true; } });
        var stateChanged = !S.thread || S.thread.state !== j.thread.state || S.thread.other.online !== j.thread.other.online;
        S.thread = j.thread;
        if (stateChanged) { renderThreadShell(S.thread); renderMsgs(true); } else if (changed) renderMsgs(false);
        if (changed || stateChanged) S.idle = 0;
      }
    }).catch(function () {}).finally(function () { pollTimer = setTimeout(poll, nextDelay()); });
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { wake(); poll(); } });
  ['keydown', 'pointerdown'].forEach(function (ev) { root.addEventListener(ev, wake, { passive: true }); });


  /* ---------- fit the chat into the window ---------- */
  function headerBottom() {
    var max = 0;
    document.querySelectorAll('body *').forEach(function (el) {
      if (el.offsetHeight < 30 || el.offsetHeight > 220) return;
      var cs = getComputedStyle(el);
      if (cs.position !== 'fixed' && cs.position !== 'sticky') return;
      var r = el.getBoundingClientRect();
      if (r.top <= 1 && r.bottom > max && r.width > window.innerWidth / 2) max = r.bottom;
    });
    return Math.round(max);
  }
  function fit(scroll) {
    var top = headerBottom(), gap = 12;
    var h = Math.max(window.innerWidth < 1024 ? 420 : 480, window.innerHeight - top - gap * 2);
    root.style.setProperty('--tbc-h', Math.min(h, 900) + 'px');
    if (scroll) {
      var y = root.getBoundingClientRect().top + window.pageYOffset - top - gap;
      window.scrollTo({ top: Math.max(0, y), behavior: 'auto' });
    }
  }
  var fitT;
  window.addEventListener('resize', function () { clearTimeout(fitT); fitT = setTimeout(function () { fit(false); }, 150); });
  fit(true);

  /* ---------- start ---------- */
  loadList().then(function () {
    if (S.open) return openThread(S.open);
    if (S.start) {
      var existing = S.threads.find(function (t) { return t.listing && t.listing.id === S.start; });
      if (existing) return openThread(existing.id);
      S.startCard = null; S.startOwner = null;
      var lp = BOOT_LISTING && BOOT_LISTING.for === S.start ? Promise.resolve(BOOT_LISTING) : api('listing/' + S.start);
      BOOT_LISTING = null;
      return lp
        .then(function (r) { S.startCard = r.listing; S.startOwner = r.owner; return r; }, function () { return null; })
        .then(function (r) {
          renderThreadShell(null); fit(true);
          if (r && r.own) { showError(T.err_own); mainEl.querySelector('.tbc__compose').hidden = true; return; }
          mainEl.querySelector('textarea').focus({ preventScroll: true });
        });
    }
    emptyMain();
  }).finally(function () { pollTimer = setTimeout(poll, C.poll); });
})();
