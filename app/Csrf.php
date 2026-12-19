<?php
declare(strict_types=1);

/** Token CSRF per sesi. Dipakai di semua form POST dan request AJAX (header X-CSRF-Token). */
final class Csrf
{
    private const KEY = '_csrf';

    public static function token(): string
    {
        if (empty($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::KEY];
    }

    public static function valid(?string $token): bool
    {
        return is_string($token) && $token !== ''
            && isset($_SESSION[self::KEY])
            && hash_equals($_SESSION[self::KEY], $token);
    }

    /** Hentikan request (403) jika method tulis tanpa token valid. */
    public static function enforce(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!self::valid($token)) {
            http_response_code(403);
            if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') || isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Token keamanan tidak valid. Muat ulang halaman.']);
            } else {
                echo 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
            }
            exit;
        }
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }
}

function csrf_field(): string
{
    return Csrf::field();
}
