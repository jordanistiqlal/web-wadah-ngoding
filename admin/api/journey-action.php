<?php
/**
 * POST JSON, wajib sesi + CSRF (header X-CSRF-Token). Tipis: memanggil JourneyService (langsung ke DB).
 *   {action:"visible", id:uuid, visible:bool}
 *   {action:"reorder", ids:[uuid,...]}   urutan baru, indeks = sort_order
 */
require __DIR__ . '/../../app/bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(['error' => 'Method tidak diizinkan.'], 405);
}
Auth::require(true);
Csrf::enforce();

$in = json_decode((string) file_get_contents('php://input'), true);
$in = is_array($in) ? $in : [];
$action = (string) ($in['action'] ?? '');
$uuid = static fn ($v): bool => is_string($v) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v) === 1;

try {
    $svc = new JourneyService();
    if ($action === 'visible' && $uuid($in['id'] ?? null) && is_bool($in['visible'] ?? null)) {
        $svc->setVisible($in['id'], $in['visible']);
        json_response(['ok' => true, 'id' => $in['id'], 'visible' => $in['visible']]);
    }
    if ($action === 'reorder' && is_array($in['ids'] ?? null) && $in['ids'] && count($in['ids']) <= 500 && count(array_filter($in['ids'], $uuid)) === count($in['ids'])) {
        $svc->reorder($in['ids']);
        json_response(['ok' => true]);
    }
    json_response(['error' => 'Permintaan tidak valid.'], 422);
} catch (ServiceException $e) {
    json_response(['error' => FormErrors::summary($e)], $e->isValidation() ? 422 : ($e->type === 'notfound' ? 404 : 502));
} catch (Throwable $e) {
    error_log('journey-action: ' . $e->getMessage());
    json_response(['error' => 'Gagal menyimpan perubahan.'], 500);
}
