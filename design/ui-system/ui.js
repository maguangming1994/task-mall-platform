/* ============================================================
   校圈 UI System · icon + 轻交互
   - <i class="ic" data-icon="home"></i> 自动注入线性图标
   - 组件总览页与页面的演示交互（chip 切换 / Toast）
   ============================================================ */

(function () {
  var ICONS = {
    home: '<path d="M3.5 10.7 12 3.6l8.5 7.1"/><path d="M5.6 9.8V20a.9.9 0 0 0 .9.9h11a.9.9 0 0 0 .9-.9V9.8"/><path d="M9.6 20.9v-5.4h4.8v5.4"/>',
    task: '<rect x="4.6" y="4.2" width="14.8" height="16.6" rx="3.2"/><path d="M9 4.2v-.6a1.3 1.3 0 0 1 1.3-1.3h3.4A1.3 1.3 0 0 1 15 3.6v.6"/><path d="M8.6 9.6h6.8M8.6 13.2h4.2"/><path d="m8.6 16.8 1.7 1.7 3.4-3.4"/>',
    shop: '<path d="M5.8 8h12.4l-.9 11.2a1.6 1.6 0 0 1-1.6 1.5H8.3a1.6 1.6 0 0 1-1.6-1.5L5.8 8Z"/><path d="M9 8V6.2a3 3 0 0 1 6 0V8"/>',
    chat: '<path d="M20 13.6a3.4 3.4 0 0 1-3.4 3.4H9.2L5 20v-3.4A3.4 3.4 0 0 1 4 13.6V7.4A3.4 3.4 0 0 1 7.4 4h9.2A3.4 3.4 0 0 1 20 7.4v6.2Z"/><path d="M8.4 9.4h7.2M8.4 12.8h4.4"/>',
    comment: '<path d="M20 12.6a7.4 7.4 0 0 1-7.4 7.4H8l-4 3v-4.3a7.4 7.4 0 0 1-1-3.7V9.6A7.4 7.4 0 0 1 10.4 2h2.2A7.4 7.4 0 0 1 20 9.4v3.2Z"/><path d="M8 8.6h8M8 12h5"/>',
    user: '<circle cx="12" cy="8" r="3.5"/><path d="M4.8 20.2a7.2 7.2 0 0 1 14.4 0"/>',
    search: '<circle cx="11" cy="11" r="6.6"/><path d="m20 20-3.6-3.6"/>',
    bell: '<path d="M18 9.2a6 6 0 1 0-12 0c0 5.2-2.2 6.6-2.2 6.6h16.4S18 14.4 18 9.2Z"/><path d="M10.2 19.2a2 2 0 0 0 3.6 0"/>',
    chevron: '<path d="m9 5 7 7-7 7"/>',
    chevronLeft: '<path d="m15 5-7 7 7 7"/>',
    chevronDown: '<path d="m6 9 6 6 6-6"/>',
    arrowRight: '<path d="M4 12h15"/><path d="m13 6 6 6-6 6"/>',
    arrowUp: '<path d="M12 20V5"/><path d="m6 11 6-6 6 6"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    minus: '<path d="M5 12h14"/>',
    check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
    close: '<path d="M6 6l12 12M18 6 6 18"/>',
    star: '<path d="m12 3.6 2.5 5.2 5.7.8-4.1 4 1 5.7-5.1-2.7-5.1 2.7 1-5.7-4.1-4 5.7-.8L12 3.6Z"/>',
    clock: '<circle cx="12" cy="12" r="8.2"/><path d="M12 7.4V12l3 1.8"/>',
    pin: '<path d="M12 21.2s6.8-5.4 6.8-10.4a6.8 6.8 0 1 0-13.6 0c0 5 6.8 10.4 6.8 10.4Z"/><circle cx="12" cy="10.4" r="2.4"/>',
    heart: '<path d="M12 20s-7.4-4.6-7.4-9.6A4.4 4.4 0 0 1 12 7.4a4.4 4.4 0 0 1 7.4 3c0 5-7.4 9.6-7.4 9.6Z"/>',
    share: '<circle cx="6" cy="12" r="2.4"/><circle cx="17.5" cy="6" r="2.4"/><circle cx="17.5" cy="18" r="2.4"/><path d="m8.2 10.8 7.1-3.6M8.2 13.2l7.1 3.6"/>',
    edit: '<path d="M4.5 19.5h4l10-10a2.1 2.1 0 0 0-3-3l-10 10v3Z"/><path d="m13.8 7.2 3 3"/>',
    camera: '<path d="M4.5 8.5h3l1.4-2.2h6.2l1.4 2.2h3A1.5 1.5 0 0 1 21 10v8a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18v-8a1.5 1.5 0 0 1 1.5-1.5Z"/><circle cx="12" cy="13.6" r="3.4"/>',
    more: '<circle cx="5" cy="12" r="1.5" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.5" fill="currentColor" stroke="none"/><circle cx="19" cy="12" r="1.5" fill="currentColor" stroke="none"/>',
    filter: '<path d="M4 5.5h16l-6.2 7.3v5.6l-3.6 1.8v-7.4L4 5.5Z"/>',
    gift: '<rect x="3.8" y="8.6" width="16.4" height="4" rx="1.2"/><path d="M5.4 12.6V20a.9.9 0 0 0 .9.9h11.4a.9.9 0 0 0 .9-.9v-7.4"/><path d="M12 8.6V21"/><path d="M12 8.6S10.6 4 8.2 4a2.3 2.3 0 0 0 0 4.6H12ZM12 8.6S13.4 4 15.8 4a2.3 2.3 0 0 1 0 4.6H12Z"/>',
    wallet: '<rect x="3.5" y="6" width="17" height="13.5" rx="3"/><path d="M3.5 9.2h17"/><path d="M16.2 14.4h1.6"/>',
    settings: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.9.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.9V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/>',
    shield: '<path d="M12 3.5 19 6v5.4c0 4.4-3 7.4-7 9.1-4-1.7-7-4.7-7-9.1V6l7-2.5Z"/><path d="m9 12 2.1 2.1L15.4 10"/>',
    help: '<circle cx="12" cy="12" r="8.4"/><path d="M9.6 9.4a2.5 2.5 0 0 1 4.9.6c0 1.7-2.5 2-2.5 3.6"/><circle cx="12" cy="17.1" r=".9" fill="currentColor" stroke="none"/>',
    logout: '<path d="M14.5 8V5.5a1.5 1.5 0 0 0-1.5-1.5H6.5A1.5 1.5 0 0 0 5 5.5v13A1.5 1.5 0 0 0 6.5 20H13a1.5 1.5 0 0 0 1.5-1.5V16"/><path d="M10 12h10m-3.4-3.4L20 12l-3.4 3.4"/>',
    image: '<rect x="3.8" y="4.5" width="16.4" height="15" rx="3"/><circle cx="9" cy="9.6" r="1.6"/><path d="m5.5 17 4.4-4.2 3.1 2.8 2.6-2.3 3.4 3.2"/>',
    send: '<path d="m20.5 3.5-7.2 17-3.1-7-7-3.1 17.3-6.9Z"/><path d="m10.2 13.5 4.4-4.4"/>',
    scan: '<path d="M4 8V5.6A1.6 1.6 0 0 1 5.6 4H8M16 4h2.4A1.6 1.6 0 0 1 20 5.6V8M20 16v2.4a1.6 1.6 0 0 1-1.6 1.6H16M8 20H5.6A1.6 1.6 0 0 1 4 18.4V16"/><path d="M4 12h16"/>',
    calendar: '<rect x="3.8" y="5.5" width="16.4" height="15" rx="3"/><path d="M8 3.5v4M16 3.5v4M3.8 10h16.4"/>',
    fire: '<path d="M12 21c3.9 0 6.5-2.5 6.5-6 0-4.4-4.7-6.4-4.2-11.5-2.6 1.3-4.4 4-4.4 6.3 0 1.5-.8 2-1.6 1.4-.7-.5-1.1-1.4-1.1-1.4C6.6 11 5.5 12.9 5.5 15c0 3.5 2.6 6 6.5 6Z"/>',
    crown: '<path d="m3.8 7.5 4.2 3.2L12 4.5l4 6.2 4.2-3.2-1.7 11H5.5l-1.7-11Z"/><path d="M5.5 18.5h13"/>',
    sparkle: '<path d="m12 3 1.8 4.9L18.7 9.7l-4.9 1.8L12 16.4l-1.8-4.9L5.3 9.7l4.9-1.8L12 3Z"/><path d="m18.5 15 .8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8.8-2.2Z"/>',
    trophy: '<path d="M7 4h10v5.5a5 5 0 0 1-10 0V4Z"/><path d="M7 6H4.5v1.5A3 3 0 0 0 7 10.4M17 6h2.5v1.5a3 3 0 0 1-2.5 2.9"/><path d="M12 14.5V18M8.5 20h7"/>',
    refresh: '<path d="M20 11a8 8 0 1 0-2.3 6.4"/><path d="M20 4.5V11h-6.4"/>',
    copy: '<rect x="8.5" y="8.5" width="11" height="11" rx="2.4"/><path d="M15.5 5.5v-.6a1.4 1.4 0 0 0-1.4-1.4H5.9a1.4 1.4 0 0 0-1.4 1.4v8.2a1.4 1.4 0 0 0 1.4 1.4h.6"/>',
    cart: '<circle cx="9" cy="19.5" r="1.4"/><circle cx="17" cy="19.5" r="1.4"/><path d="M3.5 4.5H6l2.2 10.2h10.4L21 7.5H7"/>',
    trash: '<path d="M4.5 6.5h15M9 6.5V5a1.5 1.5 0 0 1 1.5-1.5h3A1.5 1.5 0 0 1 15 5v1.5"/><path d="M6.5 6.5 7.4 20a1.5 1.5 0 0 0 1.5 1.4h6.2a1.5 1.5 0 0 0 1.5-1.4l.9-13.5"/><path d="M10.2 10.5v6.8M13.8 10.5v6.8"/>',
    lock: '<rect x="4.5" y="10" width="15" height="10.5" rx="3"/><path d="M8 10V7.5a4 4 0 0 1 8 0V10"/><circle cx="12" cy="15" r="1.2" fill="currentColor" stroke="none"/>',
    phone: '<path d="M8.2 3.8H5.6A1.7 1.7 0 0 0 4 5.7c0 8 6.3 14.3 14.3 14.3a1.7 1.7 0 0 0 1.7-1.7v-2.6l-3.8-1.5-1.9 2.2a12.2 12.2 0 0 1-5.2-5.2l2.2-1.9-1.1-3.6Z"/>',
    mail: '<rect x="3.5" y="5" width="17" height="14" rx="3"/><path d="m4.5 7 7.5 5.6L19.5 7"/>',
    grid: '<rect x="4" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.8"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.8"/>',
    list: '<path d="M8.5 6.5h11M8.5 12h11M8.5 17.5h11"/><circle cx="4.6" cy="6.5" r="1" fill="currentColor" stroke="none"/><circle cx="4.6" cy="12" r="1" fill="currentColor" stroke="none"/><circle cx="4.6" cy="17.5" r="1" fill="currentColor" stroke="none"/>',
    map: '<path d="m9 4.5-5.5 2v13l5.5-2 6 2 5.5-2v-13l-5.5 2-6-2Z"/><path d="M9 4.5v13M15 6.5v13"/>',
    play: '<circle cx="12" cy="12" r="8.6"/><path d="m10 8.8 5.2 3.2L10 15.2V8.8Z"/>',
    eye: '<path d="M2.8 12S6.4 5.8 12 5.8 21.2 12 21.2 12 17.6 18.2 12 18.2 2.8 12 2.8 12Z"/><circle cx="12" cy="12" r="3"/>',
    thumb: '<path d="M7.5 10.5v9.2H5a1.5 1.5 0 0 1-1.5-1.5v-6.2A1.5 1.5 0 0 1 5 10.5h2.5Z"/><path d="M7.5 10.5 11 4.4a1.6 1.6 0 0 1 2.9.8v3.9h4.4a2 2 0 0 1 2 2.4l-1.2 6.4a2 2 0 0 1-2 1.7H7.5"/>',
    location: '<circle cx="12" cy="12" r="3"/><path d="M12 2.8v3M12 18.2v3M2.8 12h3M18.2 12h3"/><circle cx="12" cy="12" r="8.2"/>',
    school: '<path d="M3.5 20.5h17"/><path d="M5.5 20.5V9.5L12 5l6.5 4.5v11"/><path d="M9.2 20.5v-5.2h5.6v5.2"/><path d="M9.5 11h5"/>',
    qr: '<rect x="4" y="4" width="6" height="6" rx="1.4"/><rect x="14" y="4" width="6" height="6" rx="1.4"/><rect x="4" y="14" width="6" height="6" rx="1.4"/><path d="M14 14h2.5v2.5H14zM18 18h2v2h-2zM14 20h2M20 14h.5"/>',
    box: '<path d="m4 8 8-4 8 4v8l-8 4-8-4V8Z"/><path d="m4 8 8 4 8-4M12 12v8"/>',
    warning: '<path d="M12 3.6 21 19.5H3L12 3.6Z"/><path d="M12 9v4.6"/><circle cx="12" cy="16.8" r=".9" fill="currentColor" stroke="none"/>',
    info: '<circle cx="12" cy="12" r="8.4"/><path d="M12 10.6v5.6"/><circle cx="12" cy="7.9" r=".9" fill="currentColor" stroke="none"/>',
    moon: '<path d="M20 14.2A8.4 8.4 0 0 1 9.8 4a8.5 8.5 0 1 0 10.2 10.2Z"/>',
    volume: '<path d="M4 9.5h3.4L12 5.8v12.4L7.4 14.5H4v-5Z"/><path d="M15.5 9a4.4 4.4 0 0 1 0 6M18 6.5a8 8 0 0 1 0 11"/>',
    userPlus: '<circle cx="9.5" cy="8" r="3.4"/><path d="M3.5 20a6 6 0 0 1 12 0"/><path d="M17 8v6M14 11h6"/>',
    checkCircle: '<circle cx="12" cy="12" r="8.4"/><path d="m8.4 12.2 2.3 2.3 4.9-5"/>',
    book: '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15.5H6.5A2.5 2.5 0 0 0 4 21V5.5Z"/><path d="M4 18.5A2.5 2.5 0 0 1 6.5 16H20"/><path d="M8 7h8M8 10.5h5"/>',
    food: '<path d="M6 3v8a2 2 0 0 0 4 0V3M8 11v10M17 3c-1.5 1.7-2.2 3.8-2.2 5.6 0 1.6.8 2.4 2.2 2.4s2.2-.8 2.2-2.4C19.2 6.8 18.5 4.7 17 3Z"/><path d="M17 11v10"/>',
    run: '<circle cx="15.5" cy="5" r="2.2"/><path d="m13.5 9-3.2 3.6 2.7 2.7-1.8 4.2M13.5 9l3.2 2.2 3 1M10.3 12.6 6 13.8"/>',
    medal: '<circle cx="12" cy="14.5" r="5"/><path d="m8 4 2 4M16 4l-2 4M12 12v5M10 14.5h4"/>'
  };

  function hydrate() {
    document.querySelectorAll('[data-icon]').forEach(function (el) {
      var name = el.getAttribute('data-icon');
      var body = ICONS[name];
      if (!body) return;
      el.innerHTML =
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" ' +
        'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + body + '</svg>';
    });
  }

  function toast(msg, iconName) {
    var app = document.querySelector('.app') || document.body;
    var el = document.createElement('div');
    el.className = 'toast';
    el.innerHTML = '<i class="ic" data-icon="' + (iconName || 'checkCircle') + '"></i><span></span>';
    el.querySelector('span').textContent = msg;
    app.appendChild(el);
    hydrate();
    requestAnimationFrame(function () { el.classList.add('is-show'); });
    setTimeout(function () {
      el.classList.remove('is-show');
      setTimeout(function () { el.remove(); }, 260);
    }, 1800);
  }

  function bindGroups() {
    document.querySelectorAll('[data-group]').forEach(function (group) {
      group.addEventListener('click', function (e) {
        var item = e.target.closest('.chip, .segmented button, .type-opt, .topic-pill, .sort-row span');
        if (!item) return;
        group.querySelectorAll('.chip, .segmented button, .type-opt, .topic-pill, .sort-row span')
          .forEach(function (n) { n.classList.remove('is-active'); });
        item.classList.add('is-active');
      });
    });
  }

  function bindToasts() {
    document.addEventListener('click', function (e) {
      var el = e.target.closest('[data-toast]');
      if (!el) return;
      e.preventDefault();
      toast(el.getAttribute('data-toast'), el.getAttribute('data-toast-icon') || 'checkCircle');
    });
  }

  function bindSwitches() {
    document.querySelectorAll('.switch').forEach(function (sw) {
      sw.addEventListener('click', function () { sw.classList.toggle('is-on'); });
    });
    document.querySelectorAll('.checkbox').forEach(function (cb) {
      cb.addEventListener('click', function () { cb.classList.toggle('is-checked'); });
    });
    document.querySelectorAll('.radio').forEach(function (rd) {
      rd.addEventListener('click', function () {
        var group = rd.closest('[data-radio-group]');
        if (group) group.querySelectorAll('.radio').forEach(function (n) { n.classList.remove('is-checked'); });
        rd.classList.add('is-checked');
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    hydrate();
    bindGroups();
    bindToasts();
    bindSwitches();
  });

  window.showToast = toast;
})();