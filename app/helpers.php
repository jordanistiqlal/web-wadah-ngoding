<?php
declare(strict_types=1);

/** Escape output HTML (semua teks dinamis wajib lewat sini). */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** Path dasar aplikasi (mis. "" di root, atau "/projects" jika di subfolder), tanpa trailing slash. */
function base_path(): string
{
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = preg_replace('#/(admin|public)(/.*)?$#', '', $dir);
    return rtrim($dir === '/' ? '' : $dir, '/');
}

function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

/** URL aset dengan cache-busting berdasarkan waktu ubah file. */
function asset(string $path): string
{
    $file = APP_ROOT . '/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : 0;
    return url($path) . ($v ? '?v=' . $v : '');
}

/**
 * Ikon Lucide inline dari assets/icons/*.svg (tanpa JS/CDN).
 * Nama dibatasi huruf/angka/strip agar tidak bisa traversal.
 */
function icon(string $name, string $class = 'w-4 h-4'): string
{
    static $cache = [];
    if (!preg_match('/^[a-z0-9-]+$/', $name)) {
        return '';
    }
    if (!isset($cache[$name])) {
        $file = APP_ROOT . '/assets/icons/' . $name . '.svg';
        $svg = is_file($file) ? (string) file_get_contents($file) : '';
        $svg = preg_replace('/<!--.*?-->/s', '', $svg);
        // Hanya tag <svg> akar yang dibersihkan (jangan sentuh width/height pada <rect> dll.)
        $svg = (string) preg_replace_callback('/^<svg\b[^>]*>/s', static function (array $m): string {
            return preg_replace('/\s+(class|width|height)="[^"]*"/', '', $m[0]);
        }, trim((string) $svg));
        $cache[$name] = trim($svg);
    }
    if ($cache[$name] === '') {
        return '';
    }
    return preg_replace('/^<svg/', '<svg class="icon ' . e($class) . '" aria-hidden="true" focusable="false"', $cache[$name], 1);
}

/** Render komponen dari admin/_components/{nama}.php. Variabel di $vars tersedia di komponen. */
function component(string $__component, array $__vars = []): void
{
    // Nama parameter sengaja tidak umum: variabel komponen (mis. $name, $label) tidak boleh bentrok.
    if (!preg_match('/^[a-z0-9-]+$/', $__component)) {
        return;
    }
    extract($__vars, EXTR_SKIP);
    include APP_ROOT . '/admin/_components/' . $__component . '.php';
}

/** Gabungkan nama kelas, abaikan yang kosong. */
function cx(string ...$classes): string
{
    return trim(implode(' ', array_filter($classes, static fn ($c) => $c !== '')));
}

/** Flash message: tampil sekali sebagai toast di request berikutnya. */
function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => in_array($type, ['success', 'error', 'info'], true) ? $type : 'info', 'message' => $message];
}

function flash_pull(): array
{
    $items = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $items;
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    exit;
}

/**
 * Teks lama di datawebsite tersimpan dalam bentuk ter-escape HTML (htmlspecialchars saat simpan).
 * Decode SEKALI sebelum ditampilkan lewat e(), agar tidak muncul "&amp;amp;".
 */
function stored_text(mixed $value): string
{
    return html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** Pecah string tag/kategori lama ("a, b,c") menjadi array bersih. */
function split_list(mixed $value): array
{
    $parts = array_map(static fn ($p) => trim(stored_text($p)), explode(',', (string) $value));
    return array_values(array_filter($parts, static fn ($p) => $p !== ''));
}
