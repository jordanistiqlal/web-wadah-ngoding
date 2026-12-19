<?php
/**
 * Sinkronisasi massal project lama ke tabel yang dibaca API publik: slug, terjemahan id, kategori, teknologi.
 * Pengganti generate-slugs / seed-translations / migrate-tags-to-technologies milik API Node (pakai ProjectRepository::sync).
 * Idempoten; slug yang sudah ada tidak diubah.
 *
 *   php scripts/sync-projects.php             -> dry-run (semua dikerjakan dalam transaksi lalu dibatalkan)
 *   php scripts/sync-projects.php --apply     -> tulis ke DB
 *   (DB selain localhost juga butuh --i-know-this-is-prod)
 *
 * Prasyarat: migrasi skema sudah diterapkan dan master Teknologi sudah terisi (tag yang tak dikenal hanya dilaporkan).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(1); }
define('NO_SESSION', true);
chdir(dirname(__DIR__));
require 'app/bootstrap.php';

$apply = in_array('--apply', $argv, true);
$host = (string) ($_ENV['DB_HOST'] ?? 'localhost');
$local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
echo 'Target: ' . $host . '/' . ($_ENV['DB_NAME'] ?? '') . "\n";
if ($apply && !$local && !in_array('--i-know-this-is-prod', $argv, true)) {
    fwrite(STDERR, "Menulis ke host non-lokal butuh --i-know-this-is-prod.\n");
    exit(1);
}
if (!ProjectRepository::migrated()) {
    fwrite(STDERR, "Skema belum dimigrasi (slug / project_translations / project_categories / technologies). Jalankan migrasi dulu.\n");
    exit(1);
}

$pdo = db();
$rows = $pdo->query('SELECT id, slug FROM datawebsite ORDER BY id')->fetchAll();
$newSlugs = 0; $unmapped = [];
$pdo->beginTransaction();
try {
    foreach ($rows as $r) {
        $res = ProjectRepository::sync((int) $r['id']);
        if (($r['slug'] ?? null) === null || $r['slug'] === '') { $newSlugs++; echo sprintf("  %4d  slug baru: %s\n", $r['id'], $res['slug']); }
        foreach ($res['created'] ?? [] as $tag) { $unmapped[mb_strtolower($tag)][] = (int) $r['id']; }
    }
    $apply ? $pdo->commit() : $pdo->rollBack();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, 'Gagal: ' . $e->getMessage() . "\n");
    exit(1);
}
echo 'Mode: ' . ($apply ? 'APPLY' : 'DRY-RUN (dibatalkan)') . "\n";
echo 'Project: ' . count($rows) . " · slug baru: $newSlugs\n";
echo 'Teknologi baru dibuat otomatis: ' . count($unmapped) . "\n";
foreach ($unmapped as $tag => $ids) { echo "  - \"$tag\" (project id " . implode(',', $ids) . ")\n"; }
if ($unmapped) { echo "Cek kategorinya di menu Teknologi & Skill.\n"; }
