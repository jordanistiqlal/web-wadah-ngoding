/* Daftar project: toggle visibilitas (AJAX), pilih massal, auto-submit filter. Tanpa dependensi. */
(function () {
  'use strict';

  // Filter: submit otomatis saat dropdown berubah; pencarian ditunda 400 ms
  // requestSubmit (bukan submit) supaya event 'submit' terpicu dan keadaan "memuat" tampil
  document.querySelectorAll('select[data-autosubmit]').forEach(function (s) {
    s.addEventListener('change', function () { s.form.requestSubmit(); });
  });
  var filterForm = document.querySelector('form[role="search"]');
  var busyEl = document.getElementById('filter-busy');
  var results = document.querySelector('[data-results]');
  function setBusy(on) {
    if (busyEl) { busyEl.hidden = !on; }
    if (results) { results.classList.toggle('opacity-50', on); results.setAttribute('aria-busy', on ? 'true' : 'false'); }
  }
  if (filterForm) { filterForm.addEventListener('submit', function () { setBusy(true); }); }
  window.addEventListener('pageshow', function () { setBusy(false); });
  var search = document.querySelector('form[role="search"] input[type="search"]');
  if (search) {
    var t;
    search.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { search.form.requestSubmit(); }, 400); });
    if (search.value) { var l = search.value.length; search.focus(); search.setSelectionRange(l, l); }
  }

  // Thumbnail yang gagal dimuat (URL kedaluwarsa/hilang): sembunyikan, ikon placeholder tetap terlihat
  document.querySelectorAll('img[data-thumb]').forEach(function (img) {
    img.addEventListener('error', function () { img.remove(); });
  });

  // Pilih massal
  var bar = document.getElementById('bulk-bar');
  var countEl = document.getElementById('bulk-count');
  var all = document.getElementById('select-all');
  var checks = Array.prototype.slice.call(document.querySelectorAll('.row-check'));
  function syncBulk() {
    var n = checks.filter(function (c) { return c.checked; }).length;
    if (bar) { bar.hidden = n === 0; }
    if (countEl) { countEl.textContent = n; }
    if (all) { all.checked = n > 0 && n === checks.length; all.indeterminate = n > 0 && n < checks.length; }
  }
  checks.forEach(function (c) { c.addEventListener('change', syncBulk); });
  if (all) { all.addEventListener('change', function () { checks.forEach(function (c) { c.checked = all.checked; }); syncBulk(); }); }

  var form = document.getElementById('form-bulk');
  var actionInput = document.getElementById('bulk-action');
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-bulk-action]');
    if (!b || !form) { return; }
    actionInput.value = b.getAttribute('data-bulk-action');
    // hapus massal: dialog konfirmasi (admin.js) yang mengirim form; yang lain langsung kirim
    if (!b.hasAttribute('data-confirm-delete')) { form.submit(); }
  });

  // Toggle visibilitas satu project
  function setStat(id, v) { var el = document.getElementById(id); if (el && v !== undefined) { el.textContent = v; } }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-toggle-visibility]');
    if (!btn || btn.disabled) { return; }
    var id = parseInt(btn.getAttribute('data-toggle-visibility'), 10);
    var wasPublic = btn.getAttribute('aria-checked') === 'true';
    var apply = function (isPublic) {
      btn.setAttribute('aria-checked', isPublic ? 'true' : 'false');
      var lbl = btn.querySelector('[data-vis-label]'); if (lbl) { lbl.textContent = isPublic ? 'Publik' : 'Privat'; }
    };
    apply(!wasPublic);       // optimistis; dikembalikan jika gagal
    btn.disabled = true;
    window.apiFetch(btn.closest('table').getAttribute('data-toggle-url'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: id, visibility: wasPublic ? 'private' : 'public' })
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, d: d }; });
    }).then(function (res) {
      if (!res.ok) { throw new Error(res.d.error || 'Gagal menyimpan perubahan.'); }
      if (res.d.counts) { setStat('stat-total', res.d.counts.total); setStat('stat-public', res.d.counts.public); setStat('stat-private', res.d.counts.private); }
      window.Toast.show('success', wasPublic ? 'Project dijadikan privat.' : 'Project dijadikan publik.');
    }).catch(function (err) {
      apply(wasPublic);
      window.Toast.show('error', err.message || 'Gagal menyimpan perubahan.');
    }).then(function () { btn.disabled = false; });
  });
})();
