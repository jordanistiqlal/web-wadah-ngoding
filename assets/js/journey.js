/* Layar Perjalanan: repeater posisi/pencapaian, tab bahasa, filter picker, urut & tampil/sembunyi. */
(function () {
  'use strict';
  var form = document.getElementById('journey-form');
  if (!form) { return; }

  // ---- Tab bahasa (ARIA tabs, panah kiri/kanan)
  var tabs = [].slice.call(form.querySelectorAll('[data-lang-tab]'));
  function selectTab(tab) {
    tabs.forEach(function (t) {
      var on = t === tab;
      t.setAttribute('aria-selected', on ? 'true' : 'false');
      t.tabIndex = on ? 0 : -1;
      var p = form.querySelector('[data-lang-panel="' + t.getAttribute('data-lang-tab') + '"]');
      if (p) { p.classList.toggle('hidden', !on); }
    });
  }
  tabs.forEach(function (t, i) {
    t.addEventListener('click', function () { selectTab(t); });
    t.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') { return; }
      var n = tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
      selectTab(n); n.focus();
    });
  });
  // Jika ada error di panel tersembunyi, buka panel itu
  var bad = form.querySelector('[data-lang-panel].hidden [role="alert"]');
  if (bad) { var pn = bad.closest('[data-lang-panel]').getAttribute('data-lang-panel'); selectTab(form.querySelector('[data-lang-tab="' + pn + '"]')); }

  // ---- Repeater: tambah posisi / pencapaian, hapus baris
  var positions = document.getElementById('positions');
  var tplPos = document.getElementById('tpl-position');
  document.getElementById('add-position').addEventListener('click', function () {
    var n = parseInt(positions.getAttribute('data-next') || '0', 10);
    positions.insertAdjacentHTML('beforeend', tplPos.innerHTML.replace(/__i__/g, String(n)));
    positions.setAttribute('data-next', String(n + 1));
    if (window.journeyApplyType) { window.journeyApplyType(); }
    var last = positions.lastElementChild; var inp = last && last.querySelector('input[type="text"]'); if (inp) { inp.focus(); }
  });
  form.querySelectorAll('[data-add-highlight]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var loc = btn.getAttribute('data-add-highlight');
      var box = form.querySelector('[data-highlights="' + loc + '"]');
      var tpl = form.querySelector('[data-tpl-highlight="' + loc + '"]');
      box.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__i__/g, String(box.children.length)));
      var inp = box.lastElementChild.querySelector('input'); if (inp) { inp.focus(); }
    });
  });
  form.addEventListener('click', function (e) {
    var rm = e.target.closest('[data-repeater-remove]');
    if (!rm) { return; }
    var row = rm.closest('[data-repeater-row]');
    var host = row.parentNode;
    var isPos = host === positions;
    if (isPos && positions.children.length <= 1) { window.Toast && Toast.show('error', 'Minimal satu posisi.'); return; }
    row.remove();
  });

  // ---- "Masih di sini": radio yang bisa dilepas; tanggal selesai dinonaktifkan untuk posisi berjalan
  function syncCurrent() {
    positions.querySelectorAll('[data-repeater-row]').forEach(function (row) {
      var r = row.querySelector('[data-current-radio]');
      var end = row.querySelector('[data-end-date]');
      if (end) { end.disabled = !!(r && r.checked); if (end.disabled) { end.value = ''; } }
    });
  }
  var wasChecked = null;
  positions.addEventListener('mousedown', function (e) { wasChecked = e.target.matches('[data-current-radio]') ? e.target.checked : null; });
  positions.addEventListener('click', function (e) {
    if (e.target.matches('[data-current-radio]') && wasChecked) { e.target.checked = false; }
    wasChecked = null;
    syncCurrent();
  });
  positions.addEventListener('keydown', function (e) {
    if (e.target.matches('[data-current-radio]') && e.key === ' ' && e.target.checked) { e.preventDefault(); e.target.checked = false; syncCurrent(); }
  });
  syncCurrent();

  // ---- Filter picker (teknologi / project)
  form.querySelectorAll('[data-pick-filter]').forEach(function (inp) {
    inp.addEventListener('input', function () {
      var q = inp.value.trim().toLowerCase();
      form.querySelectorAll('[data-pick-list="' + inp.getAttribute('data-pick-filter') + '"] [data-pick-item]').forEach(function (it) {
        it.classList.toggle('hidden', q !== '' && it.getAttribute('data-pick-item').indexOf(q) === -1);
      });
    });
  });

  // ---- Anti kirim ganda
  form.addEventListener('submit', function () {
    var b = document.getElementById('journey-save');
    if (b) { setTimeout(function () { b.disabled = true; }, 0); }
  });
  window.addEventListener('pageshow', function () { var b = document.getElementById('journey-save'); if (b) { b.disabled = false; } });
})();

(function () {
  'use strict';
  var list = document.getElementById('journey-list');
  if (!list) { return; }
  var url = list.getAttribute('data-reorder-url');
  function post(body) {
    return window.apiFetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw new Error(j.error || 'Gagal menyimpan.'); } return j; }); });
  }

  // Tampil / sembunyikan
  list.addEventListener('click', function (e) {
    var t = e.target.closest('[data-visible-toggle]');
    if (!t) { return; }
    var li = t.closest('li');
    var next = t.getAttribute('data-visible') !== '1';
    t.disabled = true;
    post({ action: 'visible', id: li.getAttribute('data-id'), visible: next }).then(function () {
      Toast.show('success', next ? 'Ditampilkan di portfolio.' : 'Disembunyikan dari portfolio.');
      window.location.reload();   // render ulang agar lencana & ikon konsisten
    }).catch(function (err) { t.disabled = false; Toast.show('error', err.message); });
  });

  // Naik / turun (hanya saat filter "Semua")
  if (list.getAttribute('data-can-reorder') !== '1') { return; }
  list.addEventListener('click', function (e) {
    var b = e.target.closest('[data-move]');
    if (!b) { return; }
    var li = b.closest('li');
    var dir = parseInt(b.getAttribute('data-move'), 10);
    var other = dir < 0 ? li.previousElementSibling : li.nextElementSibling;
    if (!other) { return; }
    var prev = list.innerHTML;
    if (dir < 0) { list.insertBefore(li, other); } else { list.insertBefore(other, li); }
    var ids = [].map.call(list.children, function (x) { return x.getAttribute('data-id'); });
    [].forEach.call(list.children, function (x, i) {
      x.querySelectorAll('[data-move="-1"]').forEach(function (m) { m.disabled = i === 0; });
      x.querySelectorAll('[data-move="1"]').forEach(function (m) { m.disabled = i === list.children.length - 1; });
    });
    post({ action: 'reorder', ids: ids }).then(function () { Toast.show('success', 'Urutan disimpan.'); })
      .catch(function (err) { list.innerHTML = prev; Toast.show('error', err.message + ' Urutan dikembalikan.'); });
  });
})();


/* Kategori mengikuti Jenis sampai dipilih manual (education -> education, selain itu -> software-developer). */
(function () {
  'use strict';
  var form = document.getElementById('journey-form');
  var sel = form && form.querySelector('select[name="category"]');
  if (!sel) { return; }
  var manual = false;
  sel.addEventListener('change', function () { manual = true; });
  [].forEach.call(form.querySelectorAll('input[name="type"]'), function (r) {
    r.addEventListener('change', function () {
      if (manual || !r.checked) { return; }
      var want = r.value === 'education' ? 'education' : 'software-developer';
      if ([].some.call(sel.options, function (o) { return o.value === want; })) { sel.value = want; }
    });
  });
})();

/* Form mengikuti Jenis: Pendidikan = institusi + jurusan + periode (tanpa jabatan, teknologi, project). */
(function () {
  'use strict';
  var form = document.getElementById('journey-form');
  if (!form) { return; }
  function apply() {
    var r = form.querySelector('input[name="type"]:checked');
    var edu = !!r && r.value === 'education';
    [].forEach.call(form.querySelectorAll('[data-edu-hide]'), function (el) { el.classList.toggle('hidden', edu); });
    [].forEach.call(form.querySelectorAll('[data-edu-only]'), function (el) { el.classList.toggle('hidden', !edu); });
  }
  window.journeyApplyType = apply;
  [].forEach.call(form.querySelectorAll('[data-type-radio]'), function (r) { r.addEventListener('change', apply); });
  apply();
})();
