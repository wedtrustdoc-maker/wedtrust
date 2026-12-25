/* WedTrust.lk - promo popups
 * One random popup per browser session, shown after a short delay.
 * - A popup the visitor closed is not shown again for 7 days.
 * - Phones get a bottom sheet instead of a full-screen box.
 * - Not shown on login, account, dashboard, admin, join, invite or guest list pages, or on the page it links to.
 * - Shows and clicks are counted (no personal data) and listed on the admin page.
 * To add, change or remove a popup, edit the POPS list below.
 */
(function () {
  var DELAY = 9000;                // ms before the popup appears
  var SNOOZE = 7 * 24 * 3600 * 1000; // a closed popup stays away this long
  var FB = 'https://www.facebook.com/profile.php?id=61597188080623';

  function now() { return new Date(); }
  function role() { return (window.ME && ME.role) || ''; }
  function isVendor() { return role() === 'vendor' || !!window.MV; }

  // who: 'all' | 'notvendor' | 'vendor'
  var POPS = [
    { id: 'join', who: 'notvendor', badge: 'For vendors', big: 'Free', sub: 'No commission, ever',
      title: 'Are you a wedding photographer or videographer?',
      points: ['Your own vendor page with photos and packages', 'Couples contact you straight on WhatsApp', 'Real reviews from couples build your name'],
      note: 'Registration is 100% free.',
      cta: 'Join WedTrust free', href: '#join', img: 'stairL' },
    { id: 'review', who: 'notvendor', badge: 'Just married?', big: '1 min', sub: 'to help another couple',
      title: 'Write a review for your wedding vendor',
      points: ['Tell other couples what went well', 'Your honest words help vendors grow', 'One review per vendor, from a confirmed email'],
      note: 'Good or bad, every review is published.',
      cta: 'Write a review', href: '#review', img: 'redc' },
    { id: 'tools', who: 'notvendor', badge: 'Free tools', big: 'Plan', sub: 'your wedding with WedTrust',
      title: 'Plan your wedding for free',
      points: ['Budget planner: split your budget across every part', 'Pre-shoot locations guide for all of Sri Lanka', 'Compare verified vendors in your district'],
      note: 'No account needed.',
      cta: 'Open budget planner', href: '#planner', cta2: 'Shoot locations', href2: '#locations', img: 'lehe' },
    { id: 'season', who: 'all', badge: 'Season’s greetings', big: '2027', sub: 'Your wedding year?', when: seasonal,
      title: function () { return now().getMonth() === 11 ? 'Merry Christmas and a Happy New Year!' : 'Happy New Year 2027!'; },
      points: ['Planning your wedding this year?', 'Find photographers and videographers near you', 'Read what real couples say before you book'],
      note: 'From all of us at the WedTrust.lk Team.',
      cta: 'Browse vendors', href: '#vendors', img: 'ring' },
    { id: 'ads', who: 'vendor', badge: 'For vendors', big: 'Free', sub: 'banner ads for your offers',
      title: 'Show your offer to couples on WedTrust',
      points: ['Add a banner ad with your own photo', 'Shown to couples browsing the site', 'Add or change it any time from your dashboard'],
      note: 'Ads are checked by WedTrust before they go live.',
      cta: 'Open my dashboard', href: '#dashboard', img: 'veil' },
    { id: 'fb', who: 'all', badge: 'Stay in touch', big: 'Follow', sub: 'WedTrust on Facebook',
      title: 'Follow WedTrust.lk on Facebook',
      points: ['Wedding planning tips', 'New vendors as they join', 'Offers from Sri Lankan wedding vendors'],
      note: '',
      cta: 'Follow on Facebook', href: FB, ext: true, img: 'fire' }
  ];

  // Christmas week and January only
  function seasonal() {
    var d = now(), m = d.getMonth();
    return (m === 11 && d.getDate() >= 24) || m === 0;
  }

  function store(k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) {} }
  function sess(k, v) { try { if (v === undefined) return sessionStorage.getItem(k); sessionStorage.setItem(k, v); } catch (e) {} }

  function page() { return (location.hash.slice(1) || location.pathname.replace(/^\/|\/$/g, '') || 'home').split('-')[0]; }
  var SKIP = { invite: 1, guests: 1, account: 1, dashboard: 1, admin: 1, join: 1, reset: 1, verify: 1 };

  function eligible() {
    var v = isVendor(), pg = page();
    return POPS.filter(function (p) {
      if (p.who === 'vendor' && !v) return false;
      if (p.who === 'notvendor' && v) return false;
      if (p.when && !p.when()) return false;
      if (p.href && p.href.charAt(0) === '#' && p.href.slice(1) === pg) return false;
      var t = +store('wtpop_' + p.id) || 0;
      return Date.now() - t > SNOOZE;
    });
  }

  function count(ev, id) {
    if (role() === 'admin' || navigator.webdriver) return;
    try {
      fetch('/api/?a=track', { method: 'POST', credentials: 'same-origin', keepalive: true,
        headers: { 'Content-Type': 'application/json', 'X-WedTrust': '1' },
        body: JSON.stringify({ ev: ev, page: id }) });
    } catch (e) {}
  }

  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  var CSS =
    '.wtp-bg{position:fixed;inset:0;z-index:10000;background:rgba(20,8,12,.55);display:flex;align-items:center;justify-content:center;padding:16px;opacity:0;transition:opacity .25s}' +
    '.wtp-bg.on{opacity:1}' +
    '.wtp{position:relative;display:grid;grid-template-columns:5fr 6fr;width:min(860px,100%);max-height:calc(100vh - 32px);overflow:auto;border-radius:22px;background:var(--surface,#fffdf9);color:var(--ink,#2b0f15);box-shadow:0 30px 80px rgba(0,0,0,.35);transform:translateY(14px) scale(.98);transition:transform .25s;font-family:Jost,system-ui,sans-serif}' +
    '.wtp-bg.on .wtp{transform:none}' +
    '.wtp-l{position:relative;padding:30px 28px;color:#f6efe6;background:linear-gradient(160deg,#6d1424,#560e1b 55%,#3d0913);overflow:hidden;display:flex;flex-direction:column;justify-content:space-between;min-height:340px}' +
    '.wtp-l img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:.28;mix-blend-mode:luminosity}' +
    '.wtp-l>*{position:relative}' +
    '.wtp-badge{align-self:flex-start;background:#e3bd6a;color:#3d0913;font-weight:600;font-size:14px;padding:5px 13px;border-radius:999px}' +
    '.wtp-big{font-family:"Cormorant Garamond",Georgia,serif;font-size:78px;line-height:1;color:#e3bd6a;font-weight:600;margin:0}' +
    '.wtp-sub{font-size:17px;font-weight:500;margin:6px 0 0}' +
    '.wtp-r{padding:30px 30px 22px;display:flex;flex-direction:column;gap:14px}' +
    '.wtp-r h3{font-family:"Cormorant Garamond",Georgia,serif;font-size:30px;line-height:1.15;margin:0 34px 0 0;color:var(--ink,#2b0f15)}' +
    '.wtp-r ul{list-style:none;margin:0;padding:0;display:grid;gap:10px}' +
    '.wtp-r li{display:flex;gap:10px;align-items:flex-start;font-size:16px;line-height:1.4}' +
    '.wtp-r li:before{content:"✓";flex:0 0 22px;height:22px;border-radius:50%;background:#2d7655;color:#fff;font-size:13px;display:flex;align-items:center;justify-content:center;margin-top:1px}' +
    '.wtp-note{color:var(--mute,#74605f);font-size:14px;margin:0}' +
    '.wtp-btns{display:flex;flex-wrap:wrap;gap:10px;margin-top:4px}' +
    '.wtp-btns a{flex:1 1 180px;text-align:center;text-decoration:none;font-weight:600;font-size:16px;padding:13px 16px;border-radius:12px;background:#560e1b;color:#f6efe6;border:2px solid #560e1b}' +
    '.wtp-btns a.alt{background:transparent;color:var(--ink,#560e1b);border-color:currentColor}' +
    '.wtp-later{align-self:center;background:none;border:0;color:var(--mute,#74605f);font:inherit;font-size:14px;cursor:pointer;padding:6px}' +
    '.wtp-x{position:absolute;top:14px;right:14px;z-index:2;width:38px;height:38px;border-radius:50%;border:0;background:var(--surface,#fff);color:var(--ink,#2b0f15);font-size:22px;line-height:1;cursor:pointer;box-shadow:0 2px 10px rgba(0,0,0,.18)}' +
    '[data-theme="dark"] .wtp-btns a{background:#e3bd6a;border-color:#e3bd6a;color:#2b0f15}' +
    '[data-theme="dark"] .wtp-btns a.alt{background:transparent;color:#e3bd6a}' +
    '@media (prefers-color-scheme:dark){:root:not([data-theme="light"]) .wtp-btns a{background:#e3bd6a;border-color:#e3bd6a;color:#2b0f15}:root:not([data-theme="light"]) .wtp-btns a.alt{background:transparent;color:#e3bd6a}}' +
    // Phones: bottom sheet
    '@media (max-width:640px){.wtp-bg{align-items:flex-end;padding:0}' +
    '.wtp{grid-template-columns:1fr;border-radius:20px 20px 0 0;max-height:85vh;transform:translateY(40px);padding-bottom:env(safe-area-inset-bottom,0px)}' +
    '.wtp-l{min-height:0;padding:18px 20px;flex-direction:row;align-items:center;gap:12px;flex-wrap:wrap}' +
    '.wtp-big{font-size:44px}.wtp-sub{font-size:15px;margin:0;flex:1 1 140px}' +
    '.wtp-r{padding:18px 20px 14px;gap:11px}.wtp-r h3{font-size:24px}.wtp-r li{font-size:15px}' +
    '.wtp-x{top:12px;right:12px;width:34px;height:34px;font-size:20px}}' +
    '@media (prefers-reduced-motion:reduce){.wtp-bg,.wtp{transition:none}}';

  function show(p) {
    var st = document.createElement('style'); st.textContent = CSS; document.head.appendChild(st);
    var title = typeof p.title === 'function' ? p.title() : p.title;
    var img = window.P && P[p.img] ? '<img src="' + esc(P[p.img]) + '" alt="">' : '';
    var a = function (href, text, cls) {
      var ext = href.charAt(0) !== '#';
      return '<a class="' + (cls || '') + '" href="' + esc(href) + '"' + (ext ? ' target="_blank" rel="noopener"' : '') + '>' + esc(text) + '</a>';
    };
    var bg = document.createElement('div');
    bg.className = 'wtp-bg';
    bg.innerHTML =
      '<div class="wtp" role="dialog" aria-modal="true" aria-labelledby="wtp-t">' +
        '<button class="wtp-x" type="button" aria-label="Close">×</button>' +
        '<div class="wtp-l">' + img + '<span class="wtp-badge">' + esc(p.badge) + '</span>' +
          '<div><p class="wtp-big">' + esc(p.big) + '</p><p class="wtp-sub">' + esc(p.sub) + '</p></div></div>' +
        '<div class="wtp-r"><h3 id="wtp-t">' + esc(title) + '</h3>' +
          '<ul>' + p.points.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') + '</ul>' +
          (p.note ? '<p class="wtp-note">' + esc(p.note) + '</p>' : '') +
          '<div class="wtp-btns">' + a(p.href, p.cta) + (p.cta2 ? a(p.href2, p.cta2, 'alt') : '') + '</div>' +
          '<button class="wtp-later" type="button">Maybe later</button></div>' +
      '</div>';
    document.body.appendChild(bg);
    var last = document.activeElement;
    requestAnimationFrame(function () { bg.classList.add('on'); });
    bg.querySelector('.wtp-x').focus();
    count('pop', p.id);

    function close(snooze) {
      if (snooze) store('wtpop_' + p.id, String(Date.now()));
      document.removeEventListener('keydown', key);
      bg.classList.remove('on');
      setTimeout(function () { bg.remove(); st.remove(); }, 260);
      if (last && last.focus) try { last.focus(); } catch (e) {}
    }
    function key(e) { if (e.key === 'Escape') close(true); }
    document.addEventListener('keydown', key);
    bg.addEventListener('click', function (e) {
      if (e.target === bg || e.target.closest('.wtp-x') || e.target.closest('.wtp-later')) { close(true); return; }
      if (e.target.closest('.wtp-btns a')) { count('popc', p.id); store('wtpop_' + p.id, String(Date.now())); close(false); }
    });
  }

  function start() {
    if (sess('wtpop_done')) return;
    setTimeout(function () {
      if (sess('wtpop_done') || SKIP[page()] || document.querySelector('.wtp-bg')) return;
      if (document.hidden) { document.addEventListener('visibilitychange', function f() { if (!document.hidden) { document.removeEventListener('visibilitychange', f); start(); } }); return; }
      var list = eligible();
      if (!list.length) return;
      sess('wtpop_done', '1');
      show(list[Math.floor(Math.random() * list.length)]);
    }, DELAY);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
