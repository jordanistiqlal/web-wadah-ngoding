<?php
/** POST JSON {id:int, visibility:"public"|"private"} -> ubah visibilitas satu project. Wajib sesi + CSRF (header X-CSRF-Token). */
require __DIR__ . '/../../app/bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(['error' => 'Method tidak diizinkan.'], 405);
}
Auth::require(true);
Csrf::enforce();

$in = json_decode((string) file_get_contents('php://input'), true);
$id = is_array($in) ? (int) ($in['id'] ?? 0) : 0;
$vis = is_array($in) ? ($in['visibility'] ?? '') : '';
if ($id <= 0 || !in_array($vis, ['public', 'private'], true)) {
    json_response(['error' => 'Permintaan tidak valid.'], 422);
}
try {
    ProjectRepository::setVisibility([$id], $vis === 'public');
    json_response(['ok' => true, 'id' => $id, 'visibility' => $vis, 'counts' => ProjectRepository::counts()]);
} catch (Throwable $e) {
    error_log('project-toggle: ' . $e->getMessage());
    json_response(['error' => 'Gagal menyimpan perubahan.'], 500);
}
