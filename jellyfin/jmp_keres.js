/* JELLYNAS: in a plain browser, ask friends and family to watch in the Jellyfin Media Player (JS Injector, a script of its own).
   Owner's request (2026-11-29): browser playback can load the server (transcoding); the text is his personal ask, signed Zoli.
   - Shown only in a plain browser: not in JMP (user agent QtWebEngine / JellyfinMediaPlayer), not in any app that sets
     window.NativeShell (Jellyfin Desktop, Android app), not on TVs (LG webOS, Samsung Tizen, Fire TV...), not for administrators.
   - A click on any play/resume button is stopped and the request opens; „Most az egyszer mégis böngészőben nézem” lets that
     one playback through (the same click is replayed). A playback that starts some other way (autoplay, keyboard) is
     caught when its <video> appears: paused, the request opens; „once” resumes it, „Bezárás” stops it and goes back.
   - From the 5th use of the loophole on (counted per user in this browser, localStorage) the title turns personal:
     „Ó a picsába <név>! Hányszor kértelek…” (owner's text, 2026-11-29). <név> = NICK[user name] or the user name capitalised.
   - A request, not a lock: another client or a disabled script gets round it. The real lock is the per-user transcoding switch.
   ES5 only (the old Chromium of JMP and older TVs), no `inset`, no `:has`. */
(function () {
  if (window.__jellynasJmpAsk) return;
  window.__jellynasJmpAsk = true;
  var ua = navigator.userAgent || '';
  // Apps and TVs are never asked (owner, 2026-11-30: it showed in the LG webOS Jellyfin app, which is a web page too).
  // The UA test runs at load; the window objects are tested again at every click, because a TV app may set them late.
  var APP_UA = /QtWebEngine|JellyfinMediaPlayer|JellyfinDesktop|Web0S|webOS|NetCast|SmartTV|SMART-TV|Tizen|HbbTV|BRAVIA|VIDAA|AFT[A-Z]|CrKey|Xbox|PlayStation|Roku/i;
  function inApp() { return !!(window.NativeShell || window.webOS || window.PalmSystem || window.tizen || window.webapis); }
  if (APP_UA.test(ua) || inApp()) return;

  var SERVER = 'https://media.leone007.net';
  var DL = 'https://github.com/jellyfin/jellyfin-media-player/releases';
  var isAdmin = null, passUntil = 0, open = false, userId = '', userName = '';
  // optional nicknames: Jellyfin user name (lower case) -> how Zoli calls him or her
  var NICK = {
    'baloghmate': 'Máté', 'kisgyorgyisti': 'Isti', 'kmilan': 'Milcsike', 'martonede': 'Ede', 'nagyzsuzsi': 'Zsuzsi',
    'nazsolti': 'Zsolti', 'olaszgery': 'Geryke', 'ploszjano': 'Janókám', 'zsófi': 'Zsófika', 'bazsotom': 'Tamáskám'
  };
  var NEVER = { 'leone007': 1 }; // Zoli himself: never asked, even if not an administrator
  var ANGRY_FROM = 4; // loophole uses before the personal title shows (the 5th time)

  function checkAdmin() {
    try {
      var api = window.ApiClient;
      if (!api || !api.getCurrentUser) return;
      api.getCurrentUser().then(function (u) {
        isAdmin = !!(u && u.Policy && u.Policy.IsAdministrator);
        userId = (u && u.Id) || ''; userName = (u && u.Name) || '';
      }, function () {});
    } catch (e) {}
  }
  checkAdmin();
  document.addEventListener('viewshow', checkAdmin);

  function osName() {
    if (/Mac/i.test(ua) && !/iPhone|iPad/i.test(ua)) return 'Mac';
    if (/Linux/i.test(ua) && !/Android/i.test(ua)) return 'Linux';
    if (/Android|iPhone|iPad/i.test(ua)) return '';
    return 'Windows';
  }

  function onceKey() { return 'jellynas_jmp_once_' + (userId || 'x'); }
  function onceCount() { try { return parseInt(localStorage.getItem(onceKey()) || '0', 10) || 0; } catch (e) { return 0; } }
  function onceAdd() { try { localStorage.setItem(onceKey(), String(onceCount() + 1)); } catch (e) {} }
  function realName() {
    var n = NICK[(userName || '').toLowerCase()];
    if (n) return n;
    var first = (userName || '').split(/[ ._\-]+/)[0] || '';
    return first ? first.charAt(0).toUpperCase() + first.slice(1) : '';
  }
  function esc(t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

  function css() {
    if (document.getElementById('jellynas-jmp-css')) return;
    var s = document.createElement('style');
    s.id = 'jellynas-jmp-css';
    s.textContent = [
      '#jellynas-jmp{position:fixed;top:0;right:0;bottom:0;left:0;z-index:2147483000;background:rgba(4,6,9,.72);display:-webkit-box;display:flex;-webkit-box-align:center;align-items:center;-webkit-box-pack:center;justify-content:center;padding:16px;font-family:inherit}',
      '#jellynas-jmp .jd{background:#161a20;color:#eef1f4;border:1px solid #2a3038;border-radius:8px;max-width:520px;width:100%;padding:22px 22px 16px;box-shadow:0 24px 60px rgba(0,0,0,.6);line-height:1.5}',
      '#jellynas-jmp h2{margin:0 0 12px;font-size:1.25em}',
      '#jellynas-jmp p{margin:0 0 12px;font-size:1.02em}',
      '#jellynas-jmp .sig{font-style:italic;color:#a8b0ba}',
      '#jellynas-jmp .row{margin:4px 0 10px}',
      '#jellynas-jmp a.pri{display:inline-block;background:#00a4dc;color:#fff;border-radius:6px;padding:10px 16px;font-weight:700;text-decoration:none;margin:0 8px 8px 0}',
      '#jellynas-jmp button.sec{background:none;border:1px solid #2a3038;color:#eef1f4;border-radius:6px;padding:9px 14px;font:inherit;cursor:pointer;margin:0 0 8px}',
      '#jellynas-jmp .sm{color:#a8b0ba;font-size:.85em;margin:0 0 8px}',
      '#jellynas-jmp .sm a{color:#a8b0ba}',
      '#jellynas-jmp .srv{border-top:1px solid #2a3038;padding-top:10px;color:#a8b0ba;font-size:.85em}',
      '#jellynas-jmp .srv b{color:#eef1f4}'
    ].join('\n');
    (document.head || document.documentElement).appendChild(s);
  }

  function ask(onOnce, onClose) {
    if (open) return;
    open = true;
    css();
    var os = osName();
    var d = document.createElement('div');
    d.id = 'jellynas-jmp';
    d.setAttribute('role', 'dialog');
    d.setAttribute('aria-modal', 'true');
    d.innerHTML = '<div class="jd">' +
      (onceCount() >= ANGRY_FROM
        ? '<h2>Ó a picsába' + (realName() ? ' ' + esc(realName()) : '') + '! Hányszor kértelek, hogy töltsd le azt a rohadt Jellyfin Media Playert! \uD83D\uDE03</h2>'
        : '<h2>Kérlek, ne böngészőből nézd</h2>') +
      '<p>Ha minden felhasználó böngészőből nézi a Jellyfint, az megterhelheti a szervert. Kérlek, a lejátszáshoz telepítsd a Jellyfin Media Playert.</p>' +
      '<p class="sig">– Zoli</p>' +
      '<div class="row"><a class="pri" href="' + DL + '" target="_blank" rel="noopener">Jellyfin Media Player letöltése' + (os ? ' (' + os + ')' : '') + '</a>' +
      '<button class="sec" type="button" data-x="close">Bezárás</button></div>' +
      '<div class="sm">Más gépre: <a href="' + DL + '" target="_blank" rel="noopener">Windows · Mac · Linux</a></div>' +
      '<div class="sm"><a href="#" data-x="once">Most az egyszer mégis böngészőben nézem</a></div>' +
      '<div class="srv">Telepítés után a szerver címe: <b>' + SERVER + '</b> (a <b>https://</b> is kell!), a belépés ugyanaz, mint itt.</div>' +
      '</div>';
    function done(fn) { open = false; if (d.parentNode) d.parentNode.removeChild(d); document.removeEventListener('keydown', key, true); if (fn) fn(); }
    function key(e) { if (e.key === 'Escape' || e.keyCode === 27) { e.stopPropagation(); e.preventDefault(); done(onClose); } }
    d.addEventListener('click', function (e) {
      var t = e.target, x = t && t.getAttribute && t.getAttribute('data-x');
      if (x === 'close') { e.preventDefault(); done(onClose); }
      else if (x === 'once') { e.preventDefault(); passUntil = Date.now() + 20000; onceAdd(); done(onOnce); }
      else if (t === d) { done(onClose); }
    });
    document.addEventListener('keydown', key, true);
    document.body.appendChild(d);
    var b = d.querySelector('button.sec'); if (b) try { b.focus(); } catch (e) {}
  }

  function active() { return !inApp() && isAdmin === false && !NEVER[(userName || '').toLowerCase()] && Date.now() > passUntil; }

  // play / resume buttons on detail pages, cards and the mini player
  var SEL = '.btnPlay,.btnResume,.btnReplay,.detailButton-primary,[data-action="play"],[data-action="resume"],[data-action="playallfromhere"],.cardOverlayPlayButton,.playButton';
  function closestSel(el) {
    while (el && el !== document) {
      if (el.matches ? el.matches(SEL) : (el.webkitMatchesSelector && el.webkitMatchesSelector(SEL))) return el;
      el = el.parentNode;
    }
    return null;
  }
  document.addEventListener('click', function (e) {
    if (!active() || open) return;
    var btn = closestSel(e.target);
    if (!btn) return;
    e.preventDefault(); e.stopPropagation(); if (e.stopImmediatePropagation) e.stopImmediatePropagation();
    ask(function () { try { btn.click(); } catch (x) {} }, null);
  }, true);

  // anything else that starts a video (autoplay of the next episode, keyboard, cast-like paths)
  function watchVideo(v) {
    if (v.__jellynasAsk) return;
    v.__jellynasAsk = true;
    v.addEventListener('play', function () {
      if (!active() || open) return;
      try { v.pause(); } catch (x) {}
      ask(function () { try { v.play(); } catch (x) {} }, function () { try { history.back(); } catch (x) {} });
    });
  }
  var mo = new MutationObserver(function () {
    var vs = document.getElementsByTagName('video');
    for (var i = 0; i < vs.length; i++) watchVideo(vs[i]);
  });
  mo.observe(document.documentElement, { childList: true, subtree: true });
})();
