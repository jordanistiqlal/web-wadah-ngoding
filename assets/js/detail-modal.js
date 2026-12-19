/* Detail project sebagai modal: tanpa pindah URL. Tanpa JS, tautan tetap membuka project-modal.php. */
(function () {
  'use strict';
  var dlg = document.getElementById('detail-modal');
  if (!dlg || typeof dlg.showModal !== 'function') { return; }
  var body = dlg.querySelector('[data-detail-body]');
  var heading = dlg.querySelector('[data-detail-heading]');
  var cache = {};      // id -> Promise<html>
  var current = null;  // id yang sedang ditampilkan (cegah respons lama menimpa yang baru)

  function idOf(a) { var m = /[?&]project=(\d+)/.exec(a.getAttribute('href') || ''); return m ? m[1] : null; }
  var base = (dlg.getAttribute('data-endpoint') || 'project-modal');
  function endpoint(id) { return base + '?id=' + id; }

  function load(id) {
    if (!cache[id]) {
      cache[id] = fetch(endpoint(id), { credentials: 'same-origin' }).then(function (r) {
        if (!r.ok) { throw new Error(r.status === 404 ? 'Project tidak ditemukan.' : 'Gagal memuat detail.'); }
        return r.text();
      });
      cache[id].catch(function () { delete cache[id]; });   // boleh dicoba lagi
    }
    return cache[id];
  }

  function skeleton(card, title) {
    var img = card && card.querySelector('img');
    var cover = img ? '<img src="' + img.src.replace(/"/g, '&quot;') + '" alt="" class="h-full w-full object-cover">' : '';
    body.innerHTML = '<div class="grid gap-6 md:grid-cols-5"><div class="md:col-span-3"><div class="aspect-[16/10] animate-pulse overflow-hidden rounded-md border border-border bg-surface">' + cover + '</div></div>' +
      '<div class="flex flex-col gap-3 md:col-span-2"><div class="h-6 w-3/4 animate-pulse rounded bg-surface"></div><div class="h-4 w-1/2 animate-pulse rounded bg-surface"></div><div class="h-4 w-2/3 animate-pulse rounded bg-surface"></div></div></div>';
    heading.textContent = title || 'Detail project';
  }

  function open(a, forcedId) {
    var id = forcedId || idOf(a);
    if (!id) { return false; }
    var card = a && a.closest ? a.closest('article') : null;
    var h = card && card.querySelector('h2');
    current = id;
    skeleton(card, h ? h.textContent.trim() : '');
    if (!dlg.open) { dlg.showModal(); document.documentElement.classList.add('overflow-hidden'); }
    body.scrollTop = 0;
    load(id).then(function (html) {
      if (current !== id) { return; }
      body.innerHTML = html;
      var t = body.querySelector('#detail-title'); if (t) { heading.textContent = t.textContent; }
    }).catch(function (err) {
      if (current !== id) { return; }
      body.innerHTML = '<p class="text-body-md text-text-secondary"></p><button type="button" class="btn-secondary btn-sm mt-3" data-detail-close>Tutup</button>';
      body.firstChild.textContent = err.message;
    });
    return true;
  }

  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-detail]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
    if (open(a)) { e.preventDefault(); }
  });

  // Prefetch saat hover/fokus/sentuh: modal terisi seketika saat diklik
  var timer;
  function warm(e) { var a = e.target.closest && e.target.closest('a[data-detail]'); var id = a && idOf(a); if (id) { clearTimeout(timer); timer = setTimeout(function () { load(id).catch(function () {}); }, 60); } }
  document.addEventListener('mouseover', warm);
  document.addEventListener('focusin', warm);
  document.addEventListener('touchstart', warm, { passive: true });

  // Galeri: klik thumbnail menukar gambar utama
  body.addEventListener('click', function (e) {
    var t = e.target.closest('[data-detail-thumb]'); if (!t) { return; }
    var main = body.querySelector('[data-detail-main]'); if (main) { main.src = t.getAttribute('data-detail-thumb'); }
    [].forEach.call(body.querySelectorAll('[data-detail-thumb]'), function (b) { b.classList.toggle('border-accent', b === t); b.classList.toggle('border-border', b !== t); });
  });

  // Tautan langsung ?project=ID (mis. dibagikan): buka modalnya, lalu bersihkan URL
  var want = /[?&]project=(\d+)/.exec(location.search);
  if (want) {
    open(null, want[1]);
    try { var u = new URL(location.href); u.searchParams.delete('project'); history.replaceState(null, '', u.pathname + u.search + u.hash); } catch (e) { /* abaikan */ }
  }

  dlg.addEventListener('click', function (e) { if (e.target === dlg || e.target.closest('[data-detail-close]')) { dlg.close(); } });   // klik backdrop / X
  dlg.addEventListener('close', function () { current = null; document.documentElement.classList.remove('overflow-hidden'); });
})();
