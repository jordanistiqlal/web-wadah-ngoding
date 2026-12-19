/* Galeri publik: hanya peningkatan. Tanpa JS, semua filter tetap jalan lewat form GET. */
(function () {
  'use strict';
  var search = document.getElementById('gallery-search');
  if (search && search.form) {
    var t;
    // Setelah halaman dimuat ulang oleh pencarian, kembalikan fokus ke kolom agar bisa lanjut mengetik
    if (/[?&]q=/.test(location.search)) { search.focus(); var n = search.value.length; search.setSelectionRange(n, n); }
    search.addEventListener('input', function () {
      clearTimeout(t);
      t = setTimeout(function () { search.form.submit(); }, 500);
    });
  }
  Array.prototype.forEach.call(document.querySelectorAll('[data-autosubmit]'), function (el) {
    el.addEventListener('change', function () { el.form.submit(); });
  });
  // Tutup menu teknologi saat klik di luar / Esc
  var menu = document.getElementById('tech-menu');
  if (menu) {
    document.addEventListener('click', function (e) { if (menu.open && !menu.contains(e.target)) { menu.open = false; } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary').focus(); } });
  }
})();
