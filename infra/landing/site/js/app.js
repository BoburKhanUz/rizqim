/* rizqim.uz: til (uz/ru), menyu, sozlama (site.config.js), ekranlar qatori va FAQ javoblari. Kutubxonasiz, build qadamisiz. */
(function () {
  'use strict';
  var DEFAULT = 'uz';
  var CFG = window.RZ_SITE || {};
  var LANGS = ['uz', 'ru'];
  var listeners = [];
  var lang = DEFAULT;

  function store(k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { /* private mode */ } return null; }
  function pick() {
    var q = null;
    try { q = new URLSearchParams(location.search).get('lang'); } catch (e) { /* old browser */ }
    if (LANGS.indexOf(q) >= 0) return q;
    var s = store('rz_lang');
    return LANGS.indexOf(s) >= 0 ? s : DEFAULT;
  }
  function dict(l) { return (window.RZ_I18N && window.RZ_I18N[l]) || {}; }
  // {plans.start.month} in a text: the value from prices of site.config.js, thousands apart ("149 000")
  function money(v) { return String(v).replace(/\B(?=(\d{3})+$)/g, '\u00a0'); }
  function price(path) { var v = get('prices.' + path); return v == null ? '' : money(v); }
  function t(key) {
    var d = dict(lang), u = dict(DEFAULT);
    var s = d[key] != null ? d[key] : (u[key] != null ? u[key] : key);
    return s.indexOf('{') < 0 ? s : s.replace(/\{([\w.]+)\}/g, function (m, path) { return price(path); });
  }
  function get(path) { return path.split('.').reduce(function (o, k) { return o == null ? o : o[k]; }, CFG); }
  function localised(v) { return v && typeof v === 'object' ? (v[lang] || v[DEFAULT] || '') : (v || ''); }

  // Campaign attribution (docs/ANALYTICS_PLAN.md 4.2): the page's own utm_* parameters, read from the address bar only.
  // Nothing is stored: no cookie, no localStorage; the values live in this page's links and in one visit beacon.
  function clean(v, max) { return String(v == null ? '' : v).toLowerCase().replace(/[^a-z0-9_.-]+/g, '').slice(0, max || 32); }
  var UTM = (function () {
    var out = {};
    try {
      var q = new URLSearchParams(location.search);
      ['utm_source', 'utm_medium', 'utm_campaign'].forEach(function (k) { var v = clean(q.get(k)); if (v) out[k] = v; });
    } catch (e) { /* old browser */ }
    return out;
  })();
  var CODE = /^[a-z0-9_]{3,32}$/.test(UTM.utm_campaign || '') ? UTM.utm_campaign : '';

  function withQuery(url, params) {
    var hash = '', i = url.indexOf('#');
    if (i >= 0) { hash = url.slice(i); url = url.slice(0, i); }
    var parts = Object.keys(params).map(function (k) { return k + '=' + encodeURIComponent(params[k]); });
    return url + (url.indexOf('?') >= 0 ? '&' : '?') + parts.join('&') + hash;
  }

  // The bot buttons open the bot with ?start=c_<code> when the visit came by a campaign link, and links to our own
  // other pages keep the utm_* (so "/" -> "/hamkor" is still the same campaign). Run after every config pass (applyConfig
  // resets the bot hrefs) and idempotent.
  function decorateLinks() {
    if (CODE) {
      document.querySelectorAll('a[data-cfg-href="botUrl"]').forEach(function (el) {
        var base = get('botUrl');
        if (base) el.setAttribute('href', withQuery(String(base), { start: 'c_' + CODE }));
      });
    }
    if (!Object.keys(UTM).length) return;
    document.querySelectorAll('a[href^="/"]:not([href^="//"])').forEach(function (el) {
      var base = el.getAttribute('data-href0');
      if (base == null) { base = el.getAttribute('href'); el.setAttribute('data-href0', base); }
      var path = base.split('#')[0].split('?')[0];
      if (base.indexOf('#') >= 0 && path.replace(/\/$/, '') === location.pathname.replace(/\/$/, '')) { el.setAttribute('href', base); return; }
      if (base.indexOf('?') >= 0) { el.setAttribute('href', base); return; }
      el.setAttribute('href', withQuery(base, UTM));
    });
  }

  // One visit beacon per page load (POST /api/v1/landing/visits): the page, the utm_*, the referrer's host and the
  // language. The server only raises a daily counter. Off unless site.config.js says visits: true.
  function sendVisit() {
    if (CFG.visits !== true) return;
    try {
      var body = { path: location.pathname, lang: lang };
      Object.keys(UTM).forEach(function (k) { body[k] = UTM[k]; });
      try { if (document.referrer) body.ref = new URL(document.referrer).hostname; } catch (e) { /* no referrer */ }
      var url = (CFG.apiBase || '/api/v1').replace(/\/$/, '') + '/landing/visits';
      var json = JSON.stringify(body);
      try { if (navigator.sendBeacon && navigator.sendBeacon(url, new Blob([json], { type: 'application/json' }))) return; } catch (e) { /* fall back to fetch */ }
      if (typeof fetch === 'function') fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: json, keepalive: true }).catch(function () { /* lost: fine */ });
    } catch (e) { /* the beacon never breaks the page */ }
  }

  function applyI18n() {
    document.documentElement.lang = lang;
    document.querySelectorAll('[data-i18n]').forEach(function (el) { el.textContent = t(el.getAttribute('data-i18n')); });
    document.querySelectorAll('[data-i18n-html]').forEach(function (el) { el.innerHTML = t(el.getAttribute('data-i18n-html')); });
    document.querySelectorAll('[data-i18n-attr]').forEach(function (el) {
      el.getAttribute('data-i18n-attr').split(',').forEach(function (pair) {
        var i = pair.indexOf(':');
        el.setAttribute(pair.slice(0, i).trim(), t(pair.slice(i + 1).trim()));
      });
    });
    var title = document.querySelector('title[data-i18n]');
    if (title) document.title = t(title.getAttribute('data-i18n'));
    document.querySelectorAll('[data-lang]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-lang') === lang)); });
    var og = document.querySelector('meta[property="og:locale"]');
    if (og) og.setAttribute('content', lang === 'ru' ? 'ru_RU' : 'uz_UZ');
    applyConfig();
  }

  function applyConfig() {
    document.querySelectorAll('[data-cfg]').forEach(function (el) { var v = get(el.getAttribute('data-cfg')); if (v) el.textContent = v; });
    document.querySelectorAll('[data-cfg-i18n]').forEach(function (el) { var v = localised(get(el.getAttribute('data-cfg-i18n'))); if (v) el.textContent = v; });
    document.querySelectorAll('[data-cfg-href]').forEach(function (el) { var v = get(el.getAttribute('data-cfg-href')); if (v) el.setAttribute('href', v); });
    decorateLinks();
    document.querySelectorAll('[data-cfg-mailto]').forEach(function (el) { var v = get(el.getAttribute('data-cfg-mailto')); if (v) el.setAttribute('href', 'mailto:' + v); });
    document.querySelectorAll('[data-cfg-host]').forEach(function (el) { var v = get(el.getAttribute('data-cfg-host')); if (v) el.textContent = String(v).replace(/^https?:\/\//, '').replace(/\/$/, ''); });
    document.querySelectorAll('[data-cfg-show]').forEach(function (el) { el.hidden = !localised(get(el.getAttribute('data-cfg-show'))); });
    document.querySelectorAll('a[data-cfg-href^="social."]').forEach(function (el) { el.hidden = !get(el.getAttribute('data-cfg-href')); });
    var any = document.querySelectorAll('.social a:not([hidden])').length > 0;
    document.querySelectorAll('.social').forEach(function (s) { s.hidden = !any; });
    // footer: hide the empty contacts list and let the CSS close the gap
    document.querySelectorAll('.contacts').forEach(function (ul) {
      var has = ul.querySelectorAll('li:not([hidden])').length > 0;
      ul.hidden = !has;
      var foot = ul.closest('.site-footer');
      if (foot) foot.classList.toggle('no-contacts', !has);
    });
    // Prices: every number of the table; without prices in the config the block, the questions and the tags about them are hidden
    document.querySelectorAll('[data-price]').forEach(function (el) { el.textContent = price(el.getAttribute('data-price')).replace(/^0$/, '—'); });
    document.querySelectorAll('[data-needs-prices]').forEach(function (el) { el.hidden = !CFG.prices; });
    // FAQ: an answer in the config wins over the text of the dictionary (data-i18n-html, already applied)
    document.querySelectorAll('[data-faq-ans]').forEach(function (el) {
      var a = localised(get('faq.' + el.getAttribute('data-faq-ans')));
      if (a) { el.textContent = a; el.parentNode.hidden = false; }
    });
  }

  function setLang(l) {
    if (LANGS.indexOf(l) < 0) return;
    lang = l;
    store('rz_lang', l);
    applyI18n();
    listeners.forEach(function (fn) { fn(l); });
  }

  function initMenu() {
    var btn = document.getElementById('menuBtn');
    var nav = document.getElementById('mobileNav');
    if (!btn || !nav) return;
    function set(open) { nav.classList.toggle('open', open); btn.setAttribute('aria-expanded', String(open)); btn.setAttribute('aria-label', t(open ? 'nav.close' : 'nav.menu')); }
    btn.addEventListener('click', function () { set(!nav.classList.contains('open')); });
    nav.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('a')) set(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && nav.classList.contains('open')) { set(false); btn.focus(); } });
  }

  // The row of POS screens: a plain scroll row with anchor links, so it works without this script. Here a link moves only the
  // row (the page keeps its place), and the link of the screen in view is marked while the row is scrolled by hand.
  function initSlides() {
    var shows = document.querySelector('.shows');
    if (shows && shows.scrollWidth > shows.clientWidth) shows.tabIndex = 0; // keyboard scrolling on a narrow screen
    var row = document.getElementById('slides');
    if (!row) return;
    var slides = [].slice.call(row.querySelectorAll('.slide'));
    var tabs = [].slice.call(document.querySelectorAll('.tabs a'));
    var bar = tabs[0] && tabs[0].parentNode;
    var current = 0, waiting = false;
    function left(s) { return s.offsetLeft - slides[0].offsetLeft; }
    function mark(i) {
      if (i === current) return;
      current = i;
      tabs.forEach(function (a, n) { if (n === i) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
      bar.scrollLeft = tabs[i].offsetLeft - bar.offsetLeft - (bar.clientWidth - tabs[i].offsetWidth) / 2;
    }
    tabs.forEach(function (a, i) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        row.scrollLeft = left(slides[i]);
        slides[i].focus({ preventScroll: true });
      });
    });
    row.addEventListener('scroll', function () {
      if (waiting) return;
      waiting = true;
      requestAnimationFrame(function () {
        waiting = false;
        var x = row.scrollLeft, best = 0;
        slides.forEach(function (s, i) { if (Math.abs(left(s) - x) < Math.abs(left(slides[best]) - x)) best = i; });
        if (x + row.clientWidth >= row.scrollWidth - 2) best = slides.length - 1;
        mark(best);
      });
    }, { passive: true });
  }

  // Photo slots: <img src="/img/x.svg" data-photo="name">. When photos.name is true in site.config.js, the owner's files
  // /img/photos/name-1x.webp and name.webp (2x) replace the SVG drawing; if they fail to load, the drawing comes back.
  // No inline handlers (CSP).
  function initPhotos() {
    var on = CFG.photos || {};
    document.querySelectorAll('img[data-photo]').forEach(function (img) {
      var name = img.getAttribute('data-photo');
      if (on[name] !== true) return;
      var fallback = img.getAttribute('src');
      var base = '/img/photos/' + name;
      img.addEventListener('error', function () { img.classList.remove('is-photo'); img.removeAttribute('srcset'); img.src = fallback; }, { once: true });
      img.classList.add('is-photo');
      img.srcset = base + '-1x.webp 1x, ' + base + '.webp 2x';
      img.src = base + '.webp';
    });
  }

  window.RZ = {
    t: t,
    cfg: CFG,
    utm: UTM,
    get lang() { return lang; },
    setLang: setLang,
    onLang: function (fn) { listeners.push(fn); },
  };

  function init() {
    lang = pick();
    document.querySelectorAll('[data-lang]').forEach(function (b) { b.addEventListener('click', function () { setLang(b.getAttribute('data-lang')); }); });
    initMenu();
    initPhotos();
    initSlides();
    applyI18n();
    document.documentElement.setAttribute('data-ready', '1');
    sendVisit();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
