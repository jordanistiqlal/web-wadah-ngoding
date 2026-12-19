/* Papan Teknologi & Skill: seret chip antar kategori / urutkan di dalam kategori. Disimpan lewat API; gagal -> kembali ke posisi semula.
   Tanpa JS, klik chip membuka form ubah (pilih kategori di sana). */
(function () {
  'use strict';
  var board = document.getElementById('tech-board');
  if (!board) { return; }
  var url = board.getAttribute('data-place-url');
  var dragging = null, origin = null, originNext = null;

  function chips(zone) { return Array.prototype.slice.call(zone.querySelectorAll('[data-chip]')); }
  function refresh(zone) {
    var n = chips(zone).length;
    var pill = zone.parentNode.querySelector('[data-zone-count]'); if (pill) { pill.textContent = n; }
    var empty = zone.querySelector('[data-zone-empty]'); if (empty) { empty.classList.toggle('hidden', n > 0); }
  }
  function after(zone, x, y) {
    // chip pertama (selain yang diseret) yang titik tengahnya berada setelah kursor, baca per baris
    var list = chips(zone).filter(function (c) { return c !== dragging; });
    for (var i = 0; i < list.length; i++) {
      var r = list[i].getBoundingClientRect();
      if (y < r.top) { return list[i]; }
      if (y <= r.bottom && x < r.left + r.width / 2) { return list[i]; }
    }
    return null;
  }

  board.addEventListener('dragstart', function (e) {
    var c = e.target.closest && e.target.closest('[data-chip]'); if (!c) { return; }
    dragging = c; origin = c.parentNode; originNext = c.nextSibling;
    e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', c.getAttribute('data-id'));
    setTimeout(function () { c.classList.add('opacity-40'); }, 0);
    board.classList.add('is-dragging');
  });
  board.addEventListener('dragend', function () {
    if (dragging) { dragging.classList.remove('opacity-40'); }
    board.classList.remove('is-dragging');
    Array.prototype.forEach.call(board.querySelectorAll('[data-zone]'), function (z) { z.classList.remove('ring-2', 'ring-primary'); });
    dragging = null;
  });
  board.addEventListener('dragover', function (e) {
    var zone = e.target.closest && e.target.closest('[data-zone]');
    if (!dragging || !zone) { return; }
    e.preventDefault(); e.dataTransfer.dropEffect = 'move';
    Array.prototype.forEach.call(board.querySelectorAll('[data-zone]'), function (z) { z.classList.toggle('ring-2', z === zone); z.classList.toggle('ring-primary', z === zone); });
    var ref = after(zone, e.clientX, e.clientY);
    var list = zone.querySelector('[data-chips]');
    if (ref) { if (dragging.nextSibling !== ref) { list.insertBefore(dragging, ref); } } else if (list.lastElementChild !== dragging) { list.appendChild(dragging); }
  });
  board.addEventListener('drop', function (e) {
    var zoneEl = e.target.closest && e.target.closest('[data-zone]');
    if (!dragging || !zoneEl) { return; }
    e.preventDefault();
    var zone = zoneEl, el = dragging, from = origin, next = originNext;
    var ids = chips(zone).map(function (c) { return parseInt(c.getAttribute('data-id'), 10); });
    refresh(zone); if (from) { refresh(from.closest('[data-zone]')); }
    window.apiFetch(url, {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: parseInt(el.getAttribute('data-id'), 10), category: zone.getAttribute('data-cat'), order: ids })
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (d) { if (!r.ok) { throw new Error(d.error || 'Gagal menyimpan perubahan.'); } });
    }).then(function () {
      var label = zone.getAttribute('data-label');
      if (from !== zone.querySelector('[data-chips]')) { window.Toast.show('success', '“' + el.getAttribute('data-name') + '” → ' + label + '.'); }
    }).catch(function (err) {
      if (from) { from.insertBefore(el, next && next.parentNode === from ? next : null); refresh(from.closest('[data-zone]')); }
      refresh(zone);
      window.Toast.show('error', err.message || 'Gagal menyimpan perubahan.');
    });
  });
})();

/* Dialog "Tambah teknologi": buka lewat tombol, tutup lewat X / Esc / klik latar; terbuka otomatis bila form gagal disimpan. */
(function () {
  'use strict';
  Array.prototype.forEach.call(document.querySelectorAll('[data-open-dialog]'), function (b) {
    b.addEventListener('click', function () {
      var d = document.getElementById(b.getAttribute('data-open-dialog'));
      if (d && !d.open) { d.showModal(); var i = d.querySelector('input[name=name]'); if (i) { i.focus(); } }
    });
  });
  Array.prototype.forEach.call(document.querySelectorAll('dialog[data-open]'), function (d) { d.showModal(); });
  Array.prototype.forEach.call(document.querySelectorAll('[data-close-dialog]'), function (b) {
    b.addEventListener('click', function () { b.closest('dialog').close(); });
  });
  Array.prototype.forEach.call(document.querySelectorAll('dialog'), function (d) {
    d.addEventListener('click', function (e) { if (e.target === d) { d.close(); } });
  });
})();
