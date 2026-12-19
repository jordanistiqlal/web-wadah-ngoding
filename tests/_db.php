<?php
/**
 * Harness uji service yang menulis ke DB. WAJIB DB uji (nama berakhiran _test) lewat variabel lingkungan, mis.:
 *   DB_HOST=127.0.0.1 DB_USER=root DB_PASS= DB_NAME=portofolio_php_test php -d variables_order=EGPCS tests/profile_test.php
 * Skema + data contoh: skrip setup di repo portofolio/api (legacy-schema + migrasi 000-012). Tidak pernah memakai .env.
 */
declare(strict_types=1);

$dbName = (string) getenv('DB_NAME');
if (!str_ends_with($dbName, '_test') || !in_array((string) getenv('DB_HOST'), ['127.0.0.1', 'localhost'], true)) {
    fwrite(STDERR, "Tolak: DB_NAME harus berakhiran _test dan DB_HOST lokal (sekarang: '$dbName').\n");
    exit(2);
}
define('NO_SESSION', true);
chdir(dirname(__DIR__));
require 'app/bootstrap.php';

$pass = 0; $fail = 0;
function t(string $n, bool $ok, string $d = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; printf("%s %s%s\n", $ok ? 'PASS' : 'FAIL', $n, $ok || $d === '' ? '' : "  <- $d"); }
function ex(callable $f): ?ServiceException { try { $f(); } catch (ServiceException $e) { return $e; } return null; }
function done(): never { global $pass, $fail; echo "\n$pass lulus, $fail gagal\n"; exit($fail ? 1 : 0); }

/** Kategori bawaan Journey (di produksi diisi sekali; di DB uji dipastikan ada). */
function seed_categories(): void
{
    Store::exec("INSERT IGNORE INTO experience_categories (slug, label_id, label_en, sort_order) VALUES ('software-developer', 'Pengembang Perangkat Lunak', 'Software Developer', 0), ('education', 'Pendidikan', 'Education', 1), ('others', 'Lainnya', 'Others', 2)");
}
