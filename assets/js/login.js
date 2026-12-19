/* Login: tombol tampilkan password + cegah kirim ganda. Halaman tetap berfungsi tanpa JS. */
(function () {
  'use strict';
  var pw = document.getElementById('f-password');
  var btn = document.getElementById('toggle-pw');
  if (pw && btn) {
    btn.addEventListener('click', function () {
      var show = pw.type === 'password';
      pw.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Sembunyikan' : 'Tampilkan';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    });
  }
  var form = document.getElementById('login-form');
  var submit = document.getElementById('login-submit');
  if (form && submit) {
    form.addEventListener('submit', function () { submit.disabled = true; });
    window.addEventListener('pageshow', function () { submit.disabled = false; });
  }
})();
