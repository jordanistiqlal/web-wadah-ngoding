/* Form project: pratinjau kartu, checklist kelengkapan, cek ukuran/tipe file di sisi klien.
   Validasi sebenarnya tetap di server. Semua teks dimasukkan lewat textContent (aman XSS). */
(function () {
  'use strict';
  var form = document.getElementById('project-form');
  if (!form) { return; }
  var maxBytes = parseInt(form.getAttribute('data-max-bytes'), 10) || 2097152;
  var hasOldCover = document.currentScript && document.currentScript.getAttribute('data-has-cover') === '1';
  var $ = function (id) { return document.getElementById(id); };
  var val = function (name) { var el = form.elements[name]; return el ? String(el.value || '').trim() : ''; };
  var coverObjectUrl = null;

  function checkedCats() {
    return Array.prototype.map.call(form.querySelectorAll('input[name="jenis[]"]:checked'), function (c) { return c.value; });
  }
  function toolList() {
    var seen = {}, out = [];
    val('tools').split(',').forEach(function (t) {
      t = t.trim().replace(/\s+/g, ' ');
      if (t && !seen[t.toLowerCase()]) { seen[t.toLowerCase()] = 1; out.push(t); }
    });
    return out;
  }
  function validUrl(u) { return /^https?:\/\/\S+\.\S+/i.test(u); }

  function render() {
    $('pv-title').textContent = val('app') || 'Nama project';
    $('pv-author').textContent = val('author');
    $('pv-summary').textContent = val('summary');
    var tools = $('pv-tools'); tools.textContent = '';
    toolList().slice(0, 6).forEach(function (t) {
      var s = document.createElement('span');
      s.className = 'px-2 py-0.5 rounded-full bg-surface border border-border text-label-sm font-label text-text-secondary';
      s.textContent = t; tools.appendChild(s);
    });
    $('pv-cats').textContent = checkedCats().join(', ');
    var priv = (form.querySelector('input[name="visibility"]:checked') || {}).value === 'private';
    var vis = $('pv-vis'); vis.textContent = priv ? 'Privat' : 'Publik'; vis.className = 'absolute left-2.5 top-2.5 ' + (priv ? 'badge-neutral' : 'badge-success');

    var coverInput = form.elements['cover'];
    var hasCover = hasOldCover || (coverInput && coverInput.files && coverInput.files.length > 0);
    var items = [
      ['Nama project', !!val('app')], ['Kolaborator', !!val('author')], ['Link valid', validUrl(val('link'))],
      ['Ringkasan / pendekatan', !!(val('summary') || val('solution'))], ['Kategori', checkedCats().length > 0], ['Cover', !!hasCover],
      ['Teknologi', toolList().length > 0]
    ];
    var ul = $('ck-list'); ul.textContent = '';
    var done = 0;
    items.forEach(function (it) {
      if (it[1]) { done++; }
      var li = document.createElement('li');
      li.className = 'flex items-center gap-2 ' + (it[1] ? 'text-text-primary' : 'text-text-secondary');
      var mark = document.createElement('span');
      mark.className = 'w-4 text-center font-label ' + (it[1] ? 'text-success' : 'text-danger');
      mark.textContent = it[1] ? '✓' : '✕'; mark.setAttribute('aria-hidden', 'true');
      var txt = document.createElement('span'); txt.textContent = it[0] + (it[1] ? '' : ' (belum)');
      li.appendChild(mark); li.appendChild(txt); ul.appendChild(li);
    });
    var pct = Math.round(done / items.length * 100);
    $('ck-pct').textContent = pct + '% lengkap'; $('ck-bar').style.width = pct + '%';
  }

  function fileProblem(file) {
    if (file.size > maxBytes) { return 'File "' + file.name + '" lebih dari 2 MB.'; }
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { return 'File "' + file.name + '" bukan JPG/PNG/WebP.'; }
    return '';
  }
  function guardInput(input) {
    input.addEventListener('change', function () {
      var bad = '';
      if (!input.dataset.dzReady) {   // kotak seret-lepas (dropzone.js) sudah memvalidasi sendiri
        Array.prototype.forEach.call(input.files, function (f) { bad = bad || fileProblem(f); });
        if (bad) { input.value = ''; if (window.Toast) { window.Toast.show('error', bad); } }
      }
      if (input.name === 'cover') {
        if (coverObjectUrl) { URL.revokeObjectURL(coverObjectUrl); coverObjectUrl = null; }
        if (input.files && input.files[0]) {
          coverObjectUrl = URL.createObjectURL(input.files[0]);
          $('pv-cover').src = coverObjectUrl; $('pv-cover').classList.remove('hidden'); $('pv-cover-empty').classList.add('hidden');
        }
      }
      render();
    });
  }
  guardInput(form.elements['cover']);
  guardInput(form.elements['galleries[]']);

  form.addEventListener('input', render);
  form.addEventListener('change', render);
  // Hindari kirim ganda
  form.addEventListener('submit', function () {
    Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"]'), function (b) { b.disabled = true; });
    var other = document.querySelector('button[form="project-form"]'); if (other) { other.disabled = true; }
  });
  render();
})();
