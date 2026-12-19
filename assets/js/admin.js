/* JS admin dasar: toast, drawer sidebar, konfirmasi hapus. Tanpa dependensi. */
(function () {
  'use strict';

  // ---- Toast --------------------------------------------------------------
  var ICONS = {
    success: '<svg class="icon h-4 w-4 text-success" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.801 10A10 10 0 1 1 17 3.335"/><path d="m9 11 3 3L22 4"/></svg>',
    error: '<svg class="icon h-4 w-4 text-danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>',
    info: '<svg class="icon h-4 w-4 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>'
  };
  var BORDER = { success: 'border-success', error: 'border-danger', info: 'border-primary' };

  var Toast = {
    show: function (type, message, ms) {
      var region = document.getElementById('toast-region');
      if (!region || !message) { return; }
      type = ICONS[type] ? type : 'info';
      var el = document.createElement('div');
      el.className = 'toast ' + BORDER[type];
      el.setAttribute('role', type === 'error' ? 'alert' : 'status');
      el.innerHTML = ICONS[type] + '<p class="flex-1 text-body-sm text-text-primary"></p>' +
        '<button type="button" class="toast-close" aria-label="Tutup notifikasi">✕</button>';
      el.querySelector('p').textContent = message; // textContent: aman dari XSS
      var close = function () { if (el.parentNode) { el.parentNode.removeChild(el); } };
      el.querySelector('button').addEventListener('click', close);
      region.appendChild(el);
      setTimeout(close, ms || (type === 'error' ? 8000 : 4000));
    }
  };
  window.Toast = Toast;

  // ---- CSRF untuk fetch ---------------------------------------------------
  window.csrfToken = function () {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  };
  /** fetch JSON dengan header CSRF otomatis. */
  window.apiFetch = function (url, options) {
    options = options || {};
    options.credentials = 'same-origin';
    options.headers = Object.assign({ 'Accept': 'application/json', 'X-CSRF-Token': window.csrfToken() }, options.headers || {});
    return fetch(url, options);
  };

  // ---- Flash dari PHP -> toast -------------------------------------------
  var flashEl = document.getElementById('flash-data');
  if (flashEl) {
    try { JSON.parse(flashEl.textContent || '[]').forEach(function (f) { Toast.show(f.type, f.message); }); } catch (e) { /* abaikan */ }
  }

  // ---- Drawer sidebar (< lg) ---------------------------------------------
  var sidebar = document.getElementById('sidebar');
  var overlay = document.getElementById('sidebar-overlay');
  // Tertutup di layar sempit: sidebar `inert` (tidak bisa difokus/dibaca). Terbuka: fokus masuk, Tab terkunci di dalam, fokus kembali saat tutup.
  var wide = window.matchMedia('(min-width: 1024px)');
  var opener = null;
  function drawerOpen() { return !!sidebar && !sidebar.classList.contains('-translate-x-full'); }
  function syncInert() { if (sidebar) { sidebar.inert = !wide.matches && !drawerOpen(); } }
  function setDrawer(open) {
    if (!sidebar) { return; }
    sidebar.classList.toggle('-translate-x-full', !open);
    if (overlay) { overlay.classList.toggle('hidden', !open); }
    document.body.classList.toggle('overflow-hidden', open && !wide.matches);
    syncInert();
    if (open && !wide.matches) {
      var first = sidebar.querySelector('nav a[href], nav button');
      if (first) { first.focus(); }
    } else if (!open && opener) {
      opener.focus();
      opener = null;
    }
  }
  syncInert();
  document.addEventListener('click', function (e) {
    var o = e.target.closest('[data-sidebar-open]');
    if (o) { opener = o; setDrawer(true); }
    else if (e.target.closest('[data-sidebar-close]')) { setDrawer(false); }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && drawerOpen()) { setDrawer(false); return; }
    if (e.key !== 'Tab' || !drawerOpen() || wide.matches) { return; }
    var f = sidebar.querySelectorAll('a[href], button:not(:disabled)');
    if (!f.length) { return; }
    var a = f[0], z = f[f.length - 1];
    if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); }
    else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
    else if (!sidebar.contains(document.activeElement)) { e.preventDefault(); a.focus(); }
  });
  var onWide = function () { if (wide.matches) { opener = null; setDrawer(false); } else { syncInert(); } };
  if (wide.addEventListener) { wide.addEventListener('change', onWide); } else { wide.addListener(onWide); }

  // ---- Konfirmasi hapus: ketik nama item ---------------------------------
  var dlg = document.getElementById('confirm-delete');
  if (dlg) {
    var input = document.getElementById('cd-input');
    var submit = document.getElementById('cd-submit');
    var nameEl = document.getElementById('cd-name');
    var target = null, expected = '';
    var sync = function () { submit.disabled = input.value.trim() !== expected; };
    document.addEventListener('click', function (e) {
      var t = e.target.closest('[data-confirm-delete]');
      if (!t) { return; }
      e.preventDefault();
      expected = (t.getAttribute('data-name') || '').trim();
      target = document.getElementById(t.getAttribute('data-form') || '');
      nameEl.textContent = expected;
      input.value = '';
      submit.disabled = true;
      dlg.showModal();
      input.focus();
    });
    input.addEventListener('input', sync);
    dlg.querySelector('[data-cd-cancel]').addEventListener('click', function () { dlg.close(); });
    submit.addEventListener('click', function () {
      if (submit.disabled || !target) { return; }
      dlg.close();
      target.submit();
    });
  }
})();
