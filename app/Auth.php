<?php
declare(strict_types=1);

/** Guard sesi admin. Memakai flag sesi yang sama dengan login.php lama ($_SESSION['login']). */
final class Auth
{
    public static function check(): bool
    {
        return !empty($_SESSION['login']);
    }

    /** Wajib login. $json=true untuk endpoint AJAX (balas 401, bukan redirect). */
    public static function require(bool $json = false): void
    {
        if (self::check()) {
            return;
        }
        if ($json) {
            json_response(['error' => 'Sesi berakhir. Silakan login lagi.'], 401);
        }
        redirect('login');
    }

    /** Data user untuk sidebar (hanya BACA, prepared statement). Gagal DB tidak menjatuhkan halaman. */
    public static function user(): array
    {
        static $user = null;
        if ($user !== null) {
            return $user;
        }
        $user = ['name' => (string) ($_SESSION['username'] ?? 'Admin'), 'avatar' => null];
        if (!empty($_SESSION['id'])) {
            try {
                $st = db()->prepare('SELECT username, profil FROM user WHERE id = ? LIMIT 1');
                $st->execute([(int) $_SESSION['id']]);
                if ($row = $st->fetch()) {
                    $user['name'] = (string) $row['username'];
                    $user['avatar'] = $row['profil'] ? url('img/' . ltrim((string) $row['profil'], '/')) : null;
                }
            } catch (Throwable $e) {
                error_log('Auth::user: ' . $e->getMessage());
            }
        }
        return $user;
    }
}
