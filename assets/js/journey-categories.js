/* Kategori Journey: slug baru terisi otomatis dari label Indonesia sampai disunting manual. */
(function () {
  'use strict';
  var form = document.querySelector('[data-new-category]');
  if (!form) { return; }
  var slug = form.querySelector('[data-slug]');
  var label = form.querySelector('[data-label-id]');
  var touched = slug.value !== '';
  function slugify(s) {
    return s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
  }
  slug.addEventListener('input', function () { touched = slug.value !== ''; });
  label.addEventListener('input', function () { if (!touched) { slug.value = slugify(label.value); } });
})();
