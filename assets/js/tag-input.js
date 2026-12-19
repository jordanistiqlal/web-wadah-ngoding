/* Input multi-tag + saran. Enter/koma/Tab menambah, Backspace menghapus tag terakhir, panah memilih saran.
   Nilai disimpan di input tersembunyi "a, b, c". Semua teks lewat textContent (aman XSS). */
(function () {
  'use strict';
  function init(root) {
    var box = root.querySelector('[data-tags-box]'), hidden = box.querySelector('input[type="hidden"]');
    var list = root.querySelector('[data-tags-list]'), text = box.querySelector('.tags-input');
    var menu = root.querySelector('[data-tags-menu]'), counter = root.querySelector('[data-tags-count]');
    var max = parseInt(root.getAttribute('data-max-chars'), 10) || 0;
    var opts = [];
    try { opts = JSON.parse(root.querySelector('[data-tags-options]').textContent) || []; } catch (e) {}
    var tags = [], active = -1, shown = [];
    var norm = function (s) { return String(s).replace(/,/g, ' ').replace(/\s+/g, ' ').trim(); };
    var has = function (s) { return tags.some(function (t) { return t.toLowerCase() === s.toLowerCase(); }); };
    var esc = function (s) { return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;'); };

    Array.prototype.forEach.call(list.querySelectorAll('[data-tag]'), function (c) { tags.push(c.getAttribute('data-tag')); });

    function sync() {
      hidden.value = tags.join(', ');
      hidden.dispatchEvent(new Event('input', { bubbles: true }));
      if (counter) {
        var n = esc(tags.join(', ')).length;
        counter.textContent = n + '/' + max;
        counter.className = 'tabular-nums' + (n > max ? ' font-label text-danger' : '');
      }
    }
    function renderChips() {
      list.textContent = '';
      tags.forEach(function (t, i) {
        var chip = document.createElement('span'); chip.className = 'tag-chip'; chip.setAttribute('data-tag', t);
        var label = document.createElement('span'); label.textContent = t;
        var b = document.createElement('button'); b.type = 'button'; b.textContent = '×'; b.setAttribute('aria-label', 'Hapus ' + t);
        b.addEventListener('click', function () { tags.splice(i, 1); renderChips(); sync(); text.focus(); });
        chip.appendChild(label); chip.appendChild(b); list.appendChild(chip);
      });
    }
    function add(raw) {
      var t = norm(raw);
      if (!t || has(t)) { text.value = ''; closeMenu(); return; }
      // pakai ejaan resmi dari saran bila cocok (tanpa beda huruf besar/kecil)
      for (var i = 0; i < opts.length; i++) { if (opts[i].name.toLowerCase() === t.toLowerCase()) { t = opts[i].name; break; } }
      tags.push(t); text.value = ''; renderChips(); sync(); closeMenu();
    }
    function closeMenu() { menu.classList.add('hidden'); text.setAttribute('aria-expanded', 'false'); active = -1; }
    function openMenu() {
      var q = norm(text.value).toLowerCase();
      shown = opts.filter(function (o) { return !has(o.name) && (!q || o.name.toLowerCase().indexOf(q) !== -1); }).slice(0, 30);
      menu.textContent = '';
      var exact = opts.some(function (o) { return o.name.toLowerCase() === q; });
      if (q && !exact && !has(q)) { shown.push({ name: norm(text.value), hint: 'tambah baru', create: true }); }
      if (!shown.length) { closeMenu(); return; }
      shown.forEach(function (o, i) {
        var li = document.createElement('div'); li.className = 'tags-opt'; li.setAttribute('role', 'option'); li.setAttribute('aria-selected', i === active ? 'true' : 'false');
        var n = document.createElement('span'); n.textContent = o.create ? 'Tambah "' + o.name + '"' : o.name; li.appendChild(n);
        if (o.hint) { var h = document.createElement('small'); h.textContent = o.hint; li.appendChild(h); }
        li.addEventListener('mousedown', function (e) { e.preventDefault(); add(o.name); text.focus(); });
        menu.appendChild(li);
      });
      menu.classList.remove('hidden'); text.setAttribute('aria-expanded', 'true');
    }

    text.addEventListener('input', function () { active = -1; openMenu(); });
    text.addEventListener('focus', openMenu);
    text.addEventListener('blur', function () { if (norm(text.value)) { add(text.value); } closeMenu(); });
    text.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        if (menu.classList.contains('hidden')) { openMenu(); }
        if (!shown.length) { return; }
        e.preventDefault();
        active = (active + (e.key === 'ArrowDown' ? 1 : -1) + shown.length) % shown.length;
        Array.prototype.forEach.call(menu.children, function (c, i) { c.setAttribute('aria-selected', i === active ? 'true' : 'false'); if (i === active) { c.scrollIntoView({ block: 'nearest' }); } });
      } else if (e.key === 'Enter' || e.key === ',') {
        e.preventDefault();   // Enter tidak boleh mengirim form
        add(active >= 0 && shown[active] ? shown[active].name : text.value);
      } else if (e.key === 'Tab' && norm(text.value)) {
        add(active >= 0 && shown[active] ? shown[active].name : text.value);
      } else if (e.key === 'Backspace' && !text.value && tags.length) {
        tags.pop(); renderChips(); sync();
      } else if (e.key === 'Escape') { closeMenu(); }
    });
    text.addEventListener('paste', function (e) {
      var d = (e.clipboardData || window.clipboardData).getData('text');
      if (/[,\n]/.test(d)) { e.preventDefault(); d.split(/[,\n]+/).forEach(add); }
    });
    box.addEventListener('click', function (e) { if (e.target === box) { text.focus(); } });
    Array.prototype.forEach.call(list.querySelectorAll('.tag-chip'), function (chip) {
      chip.querySelector('button').addEventListener('click', function () { tags = tags.filter(function (t) { return t !== chip.getAttribute('data-tag'); }); renderChips(); sync(); text.focus(); });
    });
    sync();
  }
  Array.prototype.forEach.call(document.querySelectorAll('[data-tags]'), init);
})();
