/* Editor teks kaya ringan untuk <textarea data-rte>. Tanpa pustaka/CDN: contenteditable + toolbar.
   Textarea tetap jadi sumber yang dikirim (HTML); tanpa JS ia tetap bisa diisi manual.
   Keluaran dibersihkan allowlist yang SAMA dengan server (HtmlSanitizer); server tetap penjaga utama. */
(function () {
  'use strict';
  var ALLOWED = { P: 1, BR: 1, STRONG: 1, EM: 1, U: 1, UL: 1, OL: 1, LI: 1, A: 1, BLOCKQUOTE: 1, H2: 1, H3: 1, H4: 1, CODE: 1, PRE: 1 };
  var RENAME = { B: 'STRONG', I: 'EM', DIV: 'P', H1: 'H2', H5: 'H4', H6: 'H4' };
  var DROP = { SCRIPT: 1, STYLE: 1, IFRAME: 1, OBJECT: 1, EMBED: 1, NOSCRIPT: 1, TEMPLATE: 1, SVG: 1, MATH: 1, FORM: 1, TEXTAREA: 1, SELECT: 1, BUTTON: 1, HEAD: 1, TITLE: 1, LINK: 1, META: 1 };

  function safeUrl(u) { u = (u || '').trim(); return /^(https?:\/\/|mailto:)/i.test(u) && !/[\x00-\x20]/.test(u) ? u : ''; }

  /** Salin node ke fragmen baru hanya dengan tag/atribut yang diizinkan. */
  function clean(src, dst) {
    Array.prototype.forEach.call(src.childNodes, function (n) {
      if (n.nodeType === 3) { dst.appendChild(document.createTextNode(n.nodeValue)); return; }
      if (n.nodeType !== 1 || DROP[n.tagName]) { return; }
      var tag = RENAME[n.tagName] || n.tagName;
      if (!ALLOWED[tag]) { clean(n, dst); return; }
      var el = document.createElement(tag);
      if (tag === 'A') {
        var h = safeUrl(n.getAttribute('href'));
        if (!h) { clean(n, dst); return; }
        el.setAttribute('href', h);
      }
      clean(n, el); dst.appendChild(el);
    });
  }
  function cleanHtml(html) {
    var doc = new DOMParser().parseFromString('<body>' + html + '</body>', 'text/html');
    var box = document.createElement('div'); clean(doc.body, box);
    // teks lepas di akar dibungkus <p> agar struktur konsisten
    var out = document.createElement('div'), p = null;
    Array.prototype.slice.call(box.childNodes).forEach(function (n) {
      var block = n.nodeType === 1 && /^(P|UL|OL|BLOCKQUOTE|H2|H3|H4|PRE)$/.test(n.tagName);
      if (block) { p = null; out.appendChild(n); return; }
      if (n.nodeType === 3 && !n.nodeValue.trim() && !p) { return; }
      if (!p) { p = document.createElement('p'); out.appendChild(p); }
      p.appendChild(n);
    });
    Array.prototype.forEach.call(out.querySelectorAll('p'), function (x) { if (!x.textContent.trim() && !x.querySelector('br')) { x.remove(); } });
    return out.innerHTML;
  }
  function escapeHtml(s) { return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
  /** Data lama berupa teks polos (tanpa tag): paragraf dari baris kosong, baris tunggal jadi <br>. */
  function legacyToHtml(v) {
    if (!v.trim() || /<[a-z][\s\S]*>/i.test(v)) { return v; }
    return v.trim().split(/\n{2,}/).map(function (para) { return '<p>' + escapeHtml(para).replace(/\n/g, '<br>') + '</p>'; }).join('');
  }

  var BUTTONS = [
    ['bold', 'B', 'Tebal (Ctrl+B)', 'font-bold'], ['italic', 'I', 'Miring (Ctrl+I)', 'italic'], ['underline', 'U', 'Garis bawah (Ctrl+U)', 'underline'], '|',
    ['h2', 'H2', 'Judul'], ['h3', 'H3', 'Sub-judul'], ['p', '¶', 'Paragraf biasa'], '|',
    ['ul', '• Daftar', 'Daftar poin'], ['ol', '1. Daftar', 'Daftar bernomor'], ['quote', '❝', 'Kutipan'], ['code', '</>', 'Kode'], '|',
    ['link', 'Tautan', 'Sisipkan tautan'], ['unlink', 'Lepas', 'Hapus tautan'], ['clear', 'Bersihkan', 'Hapus format'], '|',
    ['undo', '↶', 'Urungkan (Ctrl+Z)'], ['redo', '↷', 'Ulangi']
  ];

  function enhance(ta) {
    var wrap = document.createElement('div'); wrap.className = 'rte';
    var bar = document.createElement('div'); bar.className = 'rte-bar'; bar.setAttribute('role', 'toolbar'); bar.setAttribute('aria-label', 'Format teks');
    var ed = document.createElement('div'); ed.className = 'rte-content'; ed.contentEditable = 'true'; ed.setAttribute('role', 'textbox'); ed.setAttribute('aria-multiline', 'true');
    var label = document.querySelector('label[for="' + ta.id + '"]');
    if (label) { label.id = label.id || ta.id + '-label'; ed.setAttribute('aria-labelledby', label.id); label.addEventListener('click', function () { ed.focus(); }); }
    ed.setAttribute('data-placeholder', 'Tulis alur / detail project…');
    var linkRow = document.createElement('div'); linkRow.className = 'rte-link hidden';
    var linkIn = document.createElement('input'); linkIn.type = 'url'; linkIn.className = 'input'; linkIn.placeholder = 'https://…'; linkIn.setAttribute('aria-label', 'Alamat tautan');
    var linkOk = document.createElement('button'); linkOk.type = 'button'; linkOk.className = 'btn-primary btn-sm'; linkOk.textContent = 'Pasang';
    var linkNo = document.createElement('button'); linkNo.type = 'button'; linkNo.className = 'btn-ghost btn-sm'; linkNo.textContent = 'Batal';
    linkRow.appendChild(linkIn); linkRow.appendChild(linkOk); linkRow.appendChild(linkNo);

    ed.innerHTML = cleanHtml(legacyToHtml(ta.value));
    var saved = null, btns = {};

    function sync() { var h = cleanHtml(ed.innerHTML); ta.value = ed.textContent.trim() || ed.querySelector('li') ? h : ''; ta.dispatchEvent(new Event('input', { bubbles: true })); }
    function saveSel() { var s = getSelection(); if (s.rangeCount && ed.contains(s.anchorNode)) { saved = s.getRangeAt(0).cloneRange(); } }
    function restoreSel() { ed.focus(); if (saved) { var s = getSelection(); s.removeAllRanges(); s.addRange(saved); } }
    function block(tag) { document.execCommand('formatBlock', false, tag); }
    function inTag(re) { var s = getSelection(), n = s.anchorNode; while (n && n !== ed) { if (n.nodeType === 1 && re.test(n.tagName)) { return true; } n = n.parentNode; } return false; }

    var ACTIONS = {
      bold: function () { document.execCommand('bold'); }, italic: function () { document.execCommand('italic'); }, underline: function () { document.execCommand('underline'); },
      h2: function () { block(inTag(/^H2$/) ? 'p' : 'h2'); }, h3: function () { block(inTag(/^H3$/) ? 'p' : 'h3'); }, p: function () { block('p'); },
      ul: function () { document.execCommand('insertUnorderedList'); }, ol: function () { document.execCommand('insertOrderedList'); },
      quote: function () { block(inTag(/^BLOCKQUOTE$/) ? 'p' : 'blockquote'); },
      code: function () { block(inTag(/^PRE$/) ? 'p' : 'pre'); },
      unlink: function () { document.execCommand('unlink'); },
      clear: function () { document.execCommand('removeFormat'); block('p'); },
      undo: function () { document.execCommand('undo'); }, redo: function () { document.execCommand('redo'); },
      link: function () {
        saveSel();
        var a = null, s = getSelection(), n = s.anchorNode; while (n && n !== ed) { if (n.nodeType === 1 && n.tagName === 'A') { a = n; break; } n = n.parentNode; }
        linkIn.value = a ? a.getAttribute('href') : '';
        linkRow.classList.remove('hidden'); linkIn.focus();
      }
    };
    function applyLink() {
      var u = linkIn.value.trim(); if (u && !/^[a-z][a-z0-9+.-]*:/i.test(u)) { u = 'https://' + u; }
      u = safeUrl(u); linkRow.classList.add('hidden'); restoreSel();
      if (!u) { if (window.Toast && linkIn.value.trim()) { window.Toast.show('error', 'Tautan harus berupa http://, https://, atau mailto:.'); } return; }
      var s = getSelection();
      if (s.isCollapsed) { document.execCommand('insertHTML', false, '<a href="' + u.replace(/"/g, '&quot;') + '">' + escapeHtml(u) + '</a>'); }
      else { document.execCommand('createLink', false, u); }
      sync();
    }
    linkOk.addEventListener('click', applyLink);
    linkNo.addEventListener('click', function () { linkRow.classList.add('hidden'); restoreSel(); });
    linkIn.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); applyLink(); } else if (e.key === 'Escape') { linkNo.click(); } });

    BUTTONS.forEach(function (b) {
      if (b === '|') { var sp = document.createElement('span'); sp.className = 'rte-sep'; sp.setAttribute('aria-hidden', 'true'); bar.appendChild(sp); return; }
      var el = document.createElement('button'); el.type = 'button'; el.className = 'rte-btn ' + (b[3] || ''); el.textContent = b[1]; el.title = b[2]; el.setAttribute('aria-label', b[2]);
      el.addEventListener('mousedown', function (e) { e.preventDefault(); });   // jangan hilangkan seleksi editor
      el.addEventListener('click', function () { if (b[0] !== 'link') { ed.focus(); } ACTIONS[b[0]](); if (b[0] !== 'link') { sync(); state(); } });
      btns[b[0]] = el; bar.appendChild(el);
    });

    function state() {
      var on = function (k, v) { if (btns[k]) { btns[k].setAttribute('aria-pressed', v ? 'true' : 'false'); } };
      if (document.activeElement !== ed) { return; }
      on('bold', document.queryCommandState('bold')); on('italic', document.queryCommandState('italic')); on('underline', document.queryCommandState('underline'));
      on('ul', document.queryCommandState('insertUnorderedList')); on('ol', document.queryCommandState('insertOrderedList'));
      on('h2', inTag(/^H2$/)); on('h3', inTag(/^H3$/)); on('quote', inTag(/^BLOCKQUOTE$/)); on('code', inTag(/^PRE$/)); on('link', inTag(/^A$/));
    }
    document.addEventListener('selectionchange', state);

    ed.addEventListener('input', sync);
    ed.addEventListener('blur', function () { ed.innerHTML = cleanHtml(ed.innerHTML); sync(); });
    ed.addEventListener('paste', function (e) {
      e.preventDefault();
      var cd = e.clipboardData || window.clipboardData, html = cd.getData('text/html'), txt = cd.getData('text/plain');
      document.execCommand('insertHTML', false, html ? cleanHtml(html) : legacyToHtml(txt) || escapeHtml(txt));
    });
    ed.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); ACTIONS.link(); }
    });
    try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (x) { /* abaikan */ }

    ta.classList.add('hidden'); ta.parentNode.insertBefore(wrap, ta);
    wrap.appendChild(bar); wrap.appendChild(linkRow); wrap.appendChild(ed); wrap.appendChild(ta);
    if (ta.form) { ta.form.addEventListener('submit', function () { ed.innerHTML = cleanHtml(ed.innerHTML); sync(); }); }
    sync();
  }
  Array.prototype.forEach.call(document.querySelectorAll('textarea[data-rte]'), enhance);
})();
