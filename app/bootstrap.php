<?php
/**
 * Bootstrap bersama semua halaman (admin/*, index.php, API publik).
 * Akses DB lewat db() (PDO, prepared statement). Tulis konten portfolio lewat service (Store) agar tervalidasi dan tercatat di audit log.
 */
declare(strict_types=1);

if (defined('APP_BOOTED')) {
    return;
}
define('APP_BOOTED', true);
define('APP_ROOT', dirname(__DIR__));

require_once APP_ROOT . '/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(APP_ROOT)->safeLoad();

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/Csrf.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/ServiceException.php';
require_once __DIR__ . '/FormErrors.php';
require_once __DIR__ . '/S3Storage.php';
require_once __DIR__ . '/HtmlSanitizer.php';
require_once __DIR__ . '/ProjectValidator.php';
require_once __DIR__ . '/Store.php';
require_once __DIR__ . '/Validate.php';
require_once __DIR__ . '/Translator.php';
require_once __DIR__ . '/PublicProjectQuery.php';
require_once __DIR__ . '/CvPdf.php';
require_once __DIR__ . '/PublicApi.php';
require_once __DIR__ . '/ProjectRepository.php';
require_once __DIR__ . '/JourneyService.php';
require_once __DIR__ . '/ExperienceCategoryService.php';
require_once __DIR__ . '/LanguageService.php';
require_once __DIR__ . '/TechnologyCategoryService.php';
require_once __DIR__ . '/TechnologyService.php';
require_once __DIR__ . '/CertificationService.php';
require_once __DIR__ . '/ProfileService.php';

// Halaman publik (define('NO_SESSION', true) sebelum require) tidak membuat cookie sesi.
if (!defined('NO_SESSION') && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Koneksi PDO (lazy, prepared statement saja). Melempar PDOException jika gagal. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . ($_ENV['DB_HOST'] ?? 'localhost') . ';dbname=' . ($_ENV['DB_NAME'] ?? '') . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $_ENV['DB_USER'] ?? '', $_ENV['DB_PASS'] ?? '', [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}
