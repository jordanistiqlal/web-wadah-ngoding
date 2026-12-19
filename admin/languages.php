<?php
/**
 * Bahasa: tabel inline-edit (level, CEFR, skor 1–5, tampil). Tulis langsung ke DB (LanguageService).
 * Tiap baris = satu <form> POST (tanpa JS). Urutan: tombol naik/turun (POST).
 */
require __DIR__ . '/../app/bootstrap.php';
Auth::require();
Csrf::enforce();

$LEVELS = LanguageService::LEVELS;
$isUuid = static fn ($v): bool => is_string($v) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v) === 1;

$svc = new LanguageService();
$canWrite = true;

$rowErrors = [];   // rowKey (uuid|'new') => [field => pesan]
$rowDraft = [];    // rowKey => item isian pengguna (render ulang saat gagal)

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['_action'] ?? '');
    $id = $isUuid($_POST['id'] ?? null) ? (string) $_POST['id'] : null;
    $key = $id ?? 'new';
    try {
        if (!$svc) { throw new ServiceException('config', 'API belum dikonfigurasi.'); }
        $all = $svc->all();
        $byId = array_column($all, null, 'id');
        if ($action === 'save') {
            if ($id !== null && !isset($byId[$id])) { throw new ServiceException('notfound', 'Data tidak ditemukan.', 404); }
            $item = LanguageService::fromPost($_POST, $id !== null ? $byId[$id] : null);
            $rowDraft[$key] = $item;
            if ($id === null) { $item['sort_order'] = count($all); }
            $svc->save($id, $item);
            flash('success', $id ? 'Perubahan disimpan.' : 'Bahasa ditambahkan.');
            redirect('admin/languages');
        } elseif ($action === 'delete' && $id !== null) {
            $svc->delete($id);
            flash('success', 'Bahasa dihapus.');
            redirect('admin/languages');
        } elseif ($action === 'move' && $id !== null && isset($byId[$id])) {
            $ids = array_column($all, 'id');
            $pos = array_search($id, $ids, true);
            $to = $pos + (($_POST['dir'] ?? '') === 'up' ? -1 : 1);
            if (isset($ids[$to])) {
                [$ids[$pos], $ids[$to]] = [$ids[$to], $ids[$pos]];
                $svc->reorder($ids);
            }
            redirect('admin/languages');
        } else {
            flash('error', 'Aksi tidak dikenal.');
            redirect('admin/languages');
        }
    } catch (ServiceException $e) {
        $rowErrors[$key] = FormErrors::fields($e);
        flash('error', FormErrors::summary($e));
        if ($e->type === 'notfound') { redirect('admin/languages'); }
    }
}

$rows = [];
$loadError = null;
if ($svc) {
    try { $rows = $svc->all(); } catch (ServiceException $e) { $loadError = FormErrors::summary($e); }
}

/** Satu baris form. $it = item (atau draf), $k = uuid|'new'. */
$renderRow = static function (array $it, string $k, int $idx, int $total) use ($LEVELS, $rowErrors, $canWrite): void {
    $errs = $rowErrors[$k] ?? [];
    $isNew = $k === 'new';
    $fid = 'f-' . ($isNew ? 'new' : $k);
    $msgs = [];
    foreach ($errs as $f => $m) { $msgs[] = $f . ': ' . $m; }
    $bad = static fn (string ...$keys): string => array_intersect($keys, array_keys($errs)) ? ' input-error' : '';
    ?>
    <form method="post" action="<?= e(url('admin/languages')) ?>" id="<?= e($fid) ?>" class="<?= e(cx('card grid grid-cols-2 items-end gap-3 p-3 md:grid-cols-12', $isNew ? 'border-dashed' : '')) ?>" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="_action" value="save">
      <input type="hidden" name="id" value="<?= e($isNew ? '' : $k) ?>">
      <label class="flex flex-col gap-1 md:col-span-1"><span class="field-hint">Kode</span>
        <input name="code" value="<?= e($it['code']) ?>" maxlength="8" class="input<?= $bad('code') ?>" placeholder="id" aria-label="Kode bahasa" autocomplete="off"></label>
      <label class="flex flex-col gap-1 md:col-span-2"><span class="field-hint">Nama (Indonesia)</span>
        <input name="name_id" value="<?= e($it['name_id']) ?>" maxlength="100" class="input<?= $bad('translations', 'translations.id.name') ?>" placeholder="Bahasa Indonesia" aria-label="Nama dalam bahasa Indonesia"></label>
      <label class="flex flex-col gap-1 md:col-span-2"><span class="field-hint">Nama (English)</span>
        <input name="name_en" value="<?= e($it['name_en']) ?>" maxlength="100" class="input<?= $bad('translations', 'translations.en.name') ?>" placeholder="Indonesian" aria-label="Nama dalam bahasa Inggris"></label>
      <label class="flex flex-col gap-1 md:col-span-2"><span class="field-hint">Level</span>
        <select name="level" class="input<?= $bad('level') ?>" aria-label="Level">
          <?php foreach ($LEVELS as $lv => $ll): ?><option value="<?= e($lv) ?>"<?= $it['level'] === $lv ? ' selected' : '' ?>><?= e($ll) ?></option><?php endforeach; ?>
        </select></label>
      <label class="flex flex-col gap-1 md:col-span-1"><span class="field-hint">CEFR</span>
        <select name="cefr" class="input<?= $bad('cefr') ?>" aria-label="Tingkat CEFR">
          <option value="">Tanpa</option>
          <?php foreach (LanguageService::CEFR as $c): ?><option<?= $it['cefr'] === $c ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
        </select></label>
      <label class="flex flex-col gap-1 md:col-span-1"><span class="field-hint">Skor</span>
        <select name="score_1_5" class="input<?= $bad('score_1_5') ?>" aria-label="Skor 1 sampai 5">
          <option value="">Tanpa</option>
          <?php for ($n = 1; $n <= 5; $n++): ?><option<?= $it['score_1_5'] === (string) $n ? ' selected' : '' ?>><?= $n ?></option><?php endfor; ?>
        </select></label>
      <div class="flex flex-col gap-1 pb-1 md:col-span-1">
        <label class="flex items-center gap-2 text-body-sm"><input type="checkbox" name="visible" value="1"<?= $it['visible'] ? ' checked' : '' ?>><span>Tampil</span></label>
        <?php if (!$isNew): ?>
          <span class="flex gap-1" aria-label="Kelengkapan terjemahan">
            <?php foreach (['id', 'en'] as $loc): ?><span class="<?= e(!empty($it['status'][$loc]) ? 'badge-success' : 'badge-neutral') ?>"><?= e(strtoupper($loc)) ?></span><?php endforeach; ?>
          </span>
        <?php endif; ?>
      </div>
      <div class="col-span-2 flex flex-wrap items-center justify-end gap-1 md:col-span-2">
        <?php if (!$isNew): ?>
          <button type="submit" form="mv-up-<?= e($k) ?>" class="btn-ghost btn-sm" aria-label="Naikkan <?= e($it['code']) ?>"<?= $idx === 0 || !$canWrite ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button>
          <button type="submit" form="mv-down-<?= e($k) ?>" class="btn-ghost btn-sm" aria-label="Turunkan <?= e($it['code']) ?>"<?= $idx === $total - 1 || !$canWrite ? ' disabled' : '' ?>><?= icon('chevron-down') ?></button>
          <button type="button" class="btn-danger btn-sm" data-confirm-delete data-name="<?= e($it['code']) ?>" data-form="del-<?= e($k) ?>" aria-label="Hapus <?= e($it['code']) ?>"<?= $canWrite ? '' : ' disabled' ?>><?= icon('trash-2') ?></button>
        <?php endif; ?>
        <button type="submit" class="btn-primary btn-sm"<?= $canWrite ? '' : ' disabled' ?>><?= icon($isNew ? 'plus' : 'save') ?><span><?= $isNew ? 'Tambah' : 'Simpan' ?></span></button>
      </div>
      <?php if ($msgs): ?>
        <ul role="alert" class="col-span-2 text-label-sm text-danger md:col-span-12"><?php foreach ($msgs as $m): ?><li><?= icon('alert-circle', 'w-3.5 h-3.5 inline') ?> <?= e($m) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </form>
    <?php if (!$isNew): foreach (['up', 'down'] as $d): ?>
      <form method="post" action="<?= e(url('admin/languages')) ?>" id="mv-<?= $d ?>-<?= e($k) ?>" class="hidden"><?= csrf_field() ?><input type="hidden" name="_action" value="move"><input type="hidden" name="id" value="<?= e($k) ?>"><input type="hidden" name="dir" value="<?= $d ?>"></form>
    <?php endforeach; ?>
      <form method="post" action="<?= e(url('admin/languages')) ?>" id="del-<?= e($k) ?>" class="hidden"><?= csrf_field() ?><input type="hidden" name="_action" value="delete"><input type="hidden" name="id" value="<?= e($k) ?>"></form>
    <?php endif;
};

require __DIR__ . '/_layout.php';
layout_begin(['title' => 'Bahasa', 'subtitle' => 'Kemampuan bahasa yang tampil di portfolio', 'active' => 'languages']);
if ($loadError): ?><div role="alert" class="mb-4 rounded-md border border-danger bg-danger-soft p-3.5 text-body-sm text-on-danger-soft"><?= e($loadError) ?></div><?php endif; ?>

<div class="flex flex-col gap-3">
  <?php foreach ($rows as $i => $r) {
      $k = (string) $r['id'];
      $renderRow(isset($rowDraft[$k]) ? $rowDraft[$k] + $r : $r, $k, $i, count($rows));
  } ?>
  <?php if (!$rows && !$loadError): ?>
    <?php component('empty-state', ['title' => 'Belum ada bahasa', 'text' => $canWrite ? 'Tambahkan bahasa pertama pada baris di bawah.' : 'Daftar akan muncul setelah API tersambung.', 'icon' => 'languages']); ?>
  <?php endif; ?>

  <h2 class="mt-3 font-headline text-title-md text-text-primary">Tambah bahasa</h2>
  <?php $renderRow($rowDraft['new'] ?? LanguageService::blank(), 'new', 0, 0); ?>
</div>

<?php component('confirm-delete'); ?>
<?php layout_end();
