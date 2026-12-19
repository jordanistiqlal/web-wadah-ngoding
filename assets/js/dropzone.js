/* Semua <input type="file"> di admin jadi kotak seret-dan-lepas (border putus-putus) + pratinjau file terpilih.
   Input asli tetap ada (tersembunyi) sehingga form, nama field, dan validasi server tidak berubah.
   Atribut opsional pada input: multiple, accept, data-max-bytes (default dari form), data-max-files, data-no-dropzone (lewati).
   File berganda bertambah (bukan menimpa) tiap pilih/seret; tiap file bisa dihapus dari daftar. Teks lewat textContent (aman XSS). */
(function () {
  'use strict';
  var MIME_EXT = { 'image/jpeg': 'JPG', 'image/png': 'PNG', 'image/webp': 'WebP', 'image/gif': 'GIF', 'application/pdf': 'PDF' };
  var toast = function (t, m) { if (window.Toast) { window.Toast.show(t, m); } };
  var key = function (f) { return f.name + '|' + f.size + '|' + f.lastModified; };
  function fmtSize(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text != null) { n.textContent = text; } return n; }

  function enhance(input) {
    if (input.hasAttribute('data-no-dropzone') || input.dataset.dzReady) { return; }
    input.dataset.dzReady = '1';
    var multiple = input.multiple;
    var accept = (input.getAttribute('accept') || '').split(',').map(function (s) { return s.trim().toLowerCase(); }).filter(Boolean);
    var form = input.form;
    var maxBytes = parseInt(input.getAttribute('data-max-bytes') || (form && form.getAttribute('data-max-bytes')) || '0', 10) || 0;
    var maxFiles = parseInt(input.getAttribute('data-max-files'), 10) || (multiple ? 0 : 1);
    var files = [], urls = [], syncing = false;

    var wrap = el('div', 'dz-wrap');
    var zone = el('label', 'dz');
    var iconBox = el('span', 'dz-icon'); iconBox.setAttribute('aria-hidden', 'true'); iconBox.textContent = '⬆';
    var title = el('span', 'dz-title'); title.appendChild(el('strong', null, 'Seret file ke sini'));
    title.appendChild(document.createTextNode(' atau klik untuk memilih' + (multiple ? ' (bisa banyak file)' : '')));
    var types = accept.map(function (a) { return MIME_EXT[a] || a.replace(/^\./, '').toUpperCase(); }).filter(function (v, i, a) { return a.indexOf(v) === i; });
    var rules = [types.length ? types.join(', ') : '', maxBytes ? 'maks ' + fmtSize(maxBytes) + (multiple ? ' per file' : '') : '', multiple && maxFiles ? 'maks ' + maxFiles + ' file' : ''].filter(Boolean).join(' · ');
    var sub = el('span', 'dz-sub', rules);
    var list = el('ul', 'dz-list'); list.setAttribute('aria-live', 'polite');

    input.parentNode.insertBefore(wrap, input);
    input.classList.remove('input'); input.classList.add('sr-only');
    if (input.getAttribute('aria-invalid') === 'true') { zone.classList.add('dz-error'); }
    zone.appendChild(iconBox); zone.appendChild(title); if (rules) { zone.appendChild(sub); } zone.appendChild(input);
    wrap.appendChild(zone); wrap.appendChild(list);

    function problem(f) {
      var ok = !accept.length || accept.some(function (a) {
        return a.charAt(0) === '.' ? f.name.toLowerCase().slice(-a.length) === a : a.slice(-2) === '/*' ? f.type.indexOf(a.slice(0, -1)) === 0 : f.type.toLowerCase() === a;
      });
      if (!ok) { return '“' + f.name + '” bukan tipe file yang diizinkan' + (types.length ? ' (' + types.join(', ') + ')' : '') + '.'; }
      if (maxBytes && f.size > maxBytes) { return '“' + f.name + '” lebih dari ' + fmtSize(maxBytes) + '.'; }
      return '';
    }
    function commit() {
      var dt = new DataTransfer(); files.forEach(function (f) { dt.items.add(f); });
      syncing = true; input.files = dt.files; input.dispatchEvent(new Event('change', { bubbles: true })); syncing = false;
      render();
    }
    function add(incoming) {
      if (!incoming.length) { return; }
      var next = multiple ? files.slice() : [], seen = {}, bad = [];
      next.forEach(function (f) { seen[key(f)] = 1; });
      Array.prototype.forEach.call(incoming, function (f) {
        var p = problem(f);
        if (p) { bad.push(p); return; }
        if (seen[key(f)]) { return; }
        if (!multiple && next.length) { bad.push('Hanya satu file; memakai yang pertama.'); return; }
        if (multiple && maxFiles && next.length >= maxFiles) { bad.push('Maksimal ' + maxFiles + ' file.'); return; }
        seen[key(f)] = 1; next.push(f);
      });
      bad.filter(function (v, i, a) { return a.indexOf(v) === i; }).slice(0, 3).forEach(function (m) { toast('error', m); });
      if (!multiple && !next.length) { return; }   // semua ditolak: pertahankan file sebelumnya
      files = next; commit();
    }
    function render() {
      urls.forEach(function (u) { URL.revokeObjectURL(u); }); urls = [];
      list.textContent = '';
      zone.classList.toggle('dz-has', files.length > 0);
      files.forEach(function (f, i) {
        var li = el('li', 'dz-item');
        var thumb = el('span', 'dz-thumb');
        if (/^image\//.test(f.type)) {
          var img = document.createElement('img'); var u = URL.createObjectURL(f); urls.push(u); img.src = u; img.alt = ''; thumb.appendChild(img);
        } else { thumb.textContent = (f.name.split('.').pop() || 'file').slice(0, 4).toUpperCase(); }
        var meta = el('span', 'dz-meta'); meta.appendChild(el('span', 'dz-name', f.name)); meta.appendChild(el('span', 'dz-size', fmtSize(f.size)));
        var rm = el('button', 'dz-remove', '×'); rm.type = 'button'; rm.setAttribute('aria-label', 'Hapus ' + f.name);
        rm.addEventListener('click', function () { files.splice(i, 1); commit(); input.focus(); });
        li.appendChild(thumb); li.appendChild(meta); li.appendChild(rm); list.appendChild(li);
      });
    }

    input.addEventListener('change', function () { if (!syncing) { add(input.files); } });
    ['dragenter', 'dragover'].forEach(function (t) { zone.addEventListener(t, function (e) { e.preventDefault(); zone.classList.add('dz-over'); }); });
    ['dragleave', 'dragend'].forEach(function (t) { zone.addEventListener(t, function () { zone.classList.remove('dz-over'); }); });
    zone.addEventListener('drop', function (e) {
      e.preventDefault(); zone.classList.remove('dz-over');
      if (e.dataTransfer && e.dataTransfer.files.length) { add(e.dataTransfer.files); }
    });
    if (form) { form.addEventListener('reset', function () { files = []; setTimeout(render, 0); }); }
    if (input.files && input.files.length) { files = Array.prototype.slice.call(input.files); render(); }   // mis. sisa isian setelah kembali ke halaman
  }

  // Cegah browser membuka file bila dilepas di luar kotak
  ['dragover', 'drop'].forEach(function (t) { window.addEventListener(t, function (e) { if (!e.target.closest || !e.target.closest('.dz')) { e.preventDefault(); } }); });
  Array.prototype.forEach.call(document.querySelectorAll('input[type="file"]'), enhance);
})();
