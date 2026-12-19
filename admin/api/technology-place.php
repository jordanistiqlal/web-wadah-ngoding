<?php
/** POST JSON {id:int, category:string|"" , order:int[]} -> pindahkan teknologi ke kategori (""=belum dikategorikan) pada urutan itu. Wajib sesi + CSRF (X-CSRF-Token). */
require __DIR__ . '/../../app/bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(['error' => 'Method tidak diizinkan.'], 405);
}
Auth::require(true);
Csrf::enforce();

$in = json_decode((string) file_get_contents('php://input'), true);
$id = is_array($in) ? (int) ($in['id'] ?? 0) : 0;
$cat = is_array($in) && is_string($in['category'] ?? null) ? $in['category'] : null;
$order = is_array($in) && is_array($in['order'] ?? null) ? array_map('intval', $in['order']) : [];
if ($id <= 0 || $cat === null || count($order) > 500) {
    json_response(['error' => 'Permintaan tidak valid.'], 422);
}
try {
    (new TechnologyService())->place($id, $cat, $order);
    json_response(['ok' => true]);
} catch (ServiceException $e) {
    json_response(['error' => FormErrors::summary($e)], $e->type === 'notfound' ? 404 : 422);
} catch (Throwable $e) {
    error_log('technology-place: ' . $e->getMessage());
    json_response(['error' => 'Gagal menyimpan perubahan.'], 500);
}
