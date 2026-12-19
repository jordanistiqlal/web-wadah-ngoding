/* Baris metrik dinamis (nilai + keterangan). Semua lewat DOM API; indeks name dihitung ulang saat tambah/hapus. */
(function () {
  'use strict';
  var box = document.getElementById('metrics-box'), rows = document.getElementById('metrics-rows'), add = document.getElementById('metric-add');
  if (!box || !rows || !add) { return; }
  var max = parseInt(box.getAttribute('data-max'), 10) || 6;

  function renumber() {
    Array.prototype.forEach.call(rows.querySelectorAll('[data-metric]'), function (row, i) {
      row.querySelector('input[name$="[value]"]').name = 'metrics[' + i + '][value]';
      row.querySelector('input[name$="[label]"]').name = 'metrics[' + i + '][label]';
    });
    add.disabled = rows.querySelectorAll('[data-metric]').length >= max;
  }
  function input(cls, ph, label, maxlen) {
    var el = document.createElement('input');
    el.type = 'text'; el.className = 'input ' + cls; el.placeholder = ph; el.maxLength = maxlen; el.setAttribute('aria-label', label);
    return el;
  }
  add.addEventListener('click', function () {
    if (rows.querySelectorAll('[data-metric]').length >= max) { return; }
    var row = document.createElement('div'); row.className = 'flex gap-2'; row.setAttribute('data-metric', '');
    var v = input('w-32', 'Nilai (40%)', 'Nilai metrik', 50), l = input('flex-1', 'Keterangan', 'Keterangan metrik', 255);
    v.name = 'metrics[x][value]'; l.name = 'metrics[x][label]';
    var del = document.createElement('button'); del.type = 'button'; del.className = 'btn-ghost btn-sm'; del.setAttribute('data-metric-remove', ''); del.setAttribute('aria-label', 'Hapus metrik'); del.textContent = 'Hapus';
    row.appendChild(v); row.appendChild(l); row.appendChild(del); rows.appendChild(row);
    renumber(); v.focus();
  });
  rows.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-metric-remove]') : null;
    if (b) { b.parentNode.parentNode.removeChild(b.parentNode); renumber(); }
  });
  renumber();
})();
