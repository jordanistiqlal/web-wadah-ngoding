<?php
/**
 * Halaman login admin. Gaya mengikuti admin baru (Tailwind lokal, tanpa Bootstrap/jQuery/CDN).
 * Keamanan: query berparameter, password_verify, token CSRF, session_regenerate_id saat sukses,
 * pesan error seragam (tidak membocorkan apakah username ada), pembatasan percobaan per sesi.
 * Catatan: login lewat cookie "remember me" sengaja tidak ada (lihat docs/audit.md S2).
 */
require __DIR__ . '/app/bootstrap.php';

const LOGIN_MAX_FAILS = 5;     // percobaan gagal
const LOGIN_WINDOW    = 600;   // detik: jendela hitung
const LOGIN_LOCK      = 60;    // detik: kunci setelah melewati batas

// Hapus sisa cookie login lama (id/key) jika masih ada di browser
foreach (['id', 'key'] as $c) {
    if (isset($_COOKIE[$c])) { setcookie($c, '', time() - 3600, '/'); }
}

if (Auth::check()) {
    redirect('admin/projects');
}

$error = null;
$username = '';
$now = time();
$fails = array_values(array_filter((array) ($_SESSION['_login_fails'] ?? []), static fn ($t) => $now - (int) $t < LOGIN_WINDOW));

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $username = mb_substr(trim((string) ($_POST['username'] ?? '')), 0, 64);
    $password = (string) ($_POST['password'] ?? '');
    $locked = count($fails) >= LOGIN_MAX_FAILS && ($now - (int) end($fails)) < LOGIN_LOCK;

    if (!Csrf::valid($_POST['_csrf'] ?? null)) {
        $error = 'Sesi halaman kedaluwarsa. Silakan coba lagi.';
    } elseif ($locked) {
        $error = 'Terlalu banyak percobaan. Tunggu ' . max(1, LOGIN_LOCK - ($now - (int) end($fails))) . ' detik lalu coba lagi.';
    } else {
        $ok = false;
        $row = null;
        try {
            $st = db()->prepare('SELECT id, username, password FROM user WHERE username = ? LIMIT 1');
            $st->execute([$username]);
            $row = $st->fetch() ?: null;
        } catch (Throwable $e) {
            error_log('login.php: ' . $e->getMessage());
            $error = 'Layanan sedang bermasalah. Coba lagi sebentar lagi.';
        }
        if ($error === null) {
            // password_verify tetap dijalankan walau user tidak ada (waktu respons seragam)
            $hash = $row['password'] ?? '$2y$10$usesomesillystringforsaltuYk1rCQ1m3vDdWbH6bB5nq0b7GkG5y';
            $ok = password_verify($password, $hash) && $row !== null;
            if ($ok) {
                session_regenerate_id(true);
                unset($_SESSION['_login_fails']);
                $_SESSION['login'] = true;
                $_SESSION['id'] = $row['id'];
                $_SESSION['username'] = $row['username'];
                redirect('admin/projects');
            }
            $fails[] = $now;
            $_SESSION['_login_fails'] = $fails;
            $error = 'Username atau password salah.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex,nofollow">
  <title>Masuk — Ideghonam Admin</title>
  <link rel="icon" type="image/png" href="<?= e(url('img/ngo2.png')) ?>">
  <link rel="preload" href="<?= e(url('assets/fonts/inter-latin-400-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body class="flex min-h-screen flex-col bg-surface font-body text-[14px] text-text-primary antialiased">
  <main class="flex flex-1 items-center justify-center px-4 py-10">
    <div class="w-full max-w-sm">
      <div class="mb-6 flex flex-col items-center gap-3 text-center">
        <span class="flex h-12 w-12 items-center justify-center rounded-full bg-accent text-on-accent" aria-hidden="true"><?= icon('lightbulb', 'h-6 w-6') ?></span>
        <div>
          <h1 class="font-headline text-headline-sm text-text-primary">Masuk ke Ideghonam</h1>
          <p class="text-body-sm text-text-secondary">Panel admin · kelola project dan konten</p>
        </div>
      </div>

      <form method="post" action="<?= e(url('login')) ?>" class="card flex flex-col gap-4 p-6" novalidate id="login-form">
        <?= csrf_field() ?>
        <?php if ($error): ?>
          <div role="alert" class="flex items-start gap-2 rounded border border-danger bg-danger-soft p-3 text-body-sm text-on-danger-soft">
            <?= icon('alert-circle', 'mt-0.5 h-4 w-4 shrink-0') ?><span><?= e($error) ?></span>
          </div>
        <?php endif; ?>

        <?php component('field', ['name' => 'username', 'label' => 'Username', 'value' => $username, 'required' => true, 'attrs' => ['autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'maxlength' => 64, 'autofocus' => 'autofocus']]); ?>

        <div class="flex flex-col gap-1">
          <label for="f-password" class="field-label">Password <span class="text-danger" aria-hidden="true">*</span></label>
          <div class="relative">
            <input id="f-password" name="password" type="password" required autocomplete="current-password" class="input pr-16" maxlength="200">
            <button type="button" id="toggle-pw" class="absolute inset-y-0 right-0 px-3 text-label-md font-label text-primary hover:underline" aria-controls="f-password" aria-pressed="false">Tampilkan</button>
          </div>
        </div>

        <button type="submit" class="btn-primary w-full justify-center" id="login-submit"><?= icon('log-in') ?><span>Masuk</span></button>
      </form>

      <p class="mt-5 text-center text-body-sm text-text-secondary"><a href="<?= e(url('')) ?>" class="text-primary hover:underline">← Kembali ke galeri</a></p>
    </div>
  </main>
  <script src="<?= e(asset('assets/js/login.js')) ?>" defer></script>
</body>
</html>
