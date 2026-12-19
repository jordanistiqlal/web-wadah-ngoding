/* Infinite scroll galeri: memuat kartu halaman berikutnya saat mendekati dasar. Tanpa JS, paginasi biasa tetap ada. */
(function () {
  'use strict';
  var grid = document.getElementById('project-grid');
  var sentinel = document.getElementById('scroll-sentinel');
  if (!grid || !sentinel || !('IntersectionObserver' in window)) { return; }
  var next = sentinel.getAttribute('data-next');
  var nav = document.querySelector('[data-pagination]');
  if (nav) { nav.hidden = true; }
  sentinel.hidden = false;
  if (!next) { sentinel.textContent = 'Semua project sudah ditampilkan.'; return; }

  var loading = false;
  var io = new IntersectionObserver(function (entries) { if (entries[0].isIntersecting) { more(); } }, { rootMargin: '800px 0px' });

  function more() {
    if (loading || !next) { return; }
    loading = true;
    sentinel.textContent = 'Memuat…';
    fetch(next, { credentials: 'same-origin' }).then(function (r) {
      if (!r.ok) { throw new Error('http'); }
      return r.text();
    }).then(function (html) {
      var t = document.createElement('template');
      t.innerHTML = html;
      var m = /([?&]page=)(\d+)/.exec(next);
      if (!t.content.children.length || !m) { next = ''; } else { next = next.replace(/([?&]page=)\d+/, '$1' + (parseInt(m[2], 10) + 1)); }
      grid.appendChild(t.content);
      loading = false;
      if (!next) { sentinel.textContent = 'Semua project sudah ditampilkan.'; io.disconnect(); } else { sentinel.textContent = ''; io.unobserve(sentinel); io.observe(sentinel); }
    }).catch(function () {
      loading = false;
      sentinel.innerHTML = '<button type="button" class="btn-secondary btn-sm">Gagal memuat. Coba lagi</button>';
      sentinel.firstChild.addEventListener('click', more);
    });
  }
  io.observe(sentinel);
})();
