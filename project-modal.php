<?php
// Isi modal detail project untuk galeri: /project-modal.php?id=N (cepat, tanpa session). Tautan lama detail.php / galeri.php / dashboard.php dialihkan di .htaccess.
define('NO_SESSION', true);
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/HtmlSanitizer.php';

$pid = (int) ($_GET['id'] ?? 0);
$st = db()->prepare("SELECT id, app, author, link, gambar, tanggal, jenis, tools, deskripsi, github_url, flow FROM datawebsite WHERE id = ? AND status = '1' LIMIT 1");
$st->execute([$pid]);
$d = $st->fetch();
if (!$d) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Project tidak ditemukan.';
    exit;
}
$gs = db()->prepare('SELECT galleries_img FROM galleries WHERE induk_id = ? ORDER BY id');
$gs->execute([$pid]);
$gallery = array_column($gs->fetchAll(), 'galleries_img');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, max-age=60');   // URL gambar presigned berlaku 15 menit
include __DIR__ . '/public/_components/project-detail.php';
