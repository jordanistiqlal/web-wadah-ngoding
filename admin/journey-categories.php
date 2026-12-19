<?php
/**
 * Kategori Journey: filter checkbox di situs publik. Tabel inline-edit; tiap baris = satu <form> POST.
 * Tulis langsung ke DB (ExperienceCategoryService).
 */
require __DIR__ . '/../app/bootstrap.php';
Auth::require();
Csrf::enforce();

$svc = new ExperienceCategoryService();
$canWrite = true;
$slugOk = static fn ($v): bool => is_string($v) && strlen($v) <= 64 && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $v) === 1;

$rowErrors = [];   // rowKey (slug|'new') => [field => pesan]
$rowDraft = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['_action'] ?? '');
    $slug = $slugOk($_POST['orig_slug'] ?? null) ? (string) $_POST['orig_slug'] : null;
    $key = $slug ?? 'new';
    try {
        if (!$svc) { throw new ServiceException('config', 'API belum dikonfigurasi.'); }
        if ($action === 'save') {
            $item = ExperienceCategoryService::fromPost($_POST, $slug);
            $rowDraft[$key] = $item;
            $svc->save($slug, $item);
            flash('success', ($slug ? 'Perubahan disimpan.' : 'Kategori ditambahkan.') . ' Tampil di situs publik dalam ≤ 5 menit.');
            redirect('admin/journey-categories');
        } elseif ($action === 'delete' && $slug !== null) {
            $svc->delete($slug);
            flash('success', 'Kategori dihapus.');
            redirect('admin/journey-categories');
        } else {
            flash('error', 'Aksi tidak dikenal.');
            redirect('admin/journey-categories');
        }
    } catch (ServiceException $e) {
        $rowErrors[$key] = FormErrors::fields($e);
        // 409 (masih dipakai / cadangan): tampilkan pesan API apa adanya
        flash('error', $e->isValidation() && isset($e->fields['slug']) && $action === 'delete' ? 'Tidak bisa dihapus: ' . $e->fields['slug'] : FormErrors::summary($e));
        if ($e->type === 'notfound') { redirect('admin/journey-categories'); }
    }
}

$rows = [];
$loadError = null;
if ($svc) {
    try { $rows = $svc->all(); } catch (ServiceException $e) { $loadError = FormErrors::summary($e); }
}

$renderRow = static function (array $it, string $k) use ($rowErrors, $canWrite): void {
    $errs = $rowErrors[$k] ?? [];
    $isNew = $k === 'new';
    $fid = 'f-' . $k;
    $bad = static fn (string ...$keys): string => array_intersect($keys, array_keys($errs)) ? ' input-error' : '';
    $color = ExperienceCategoryService::validColor($it['color']) ?? ExperienceCategoryService::DEFAULT_COLOR;
    $reserved = in_array($it['slug'], ExperienceCategoryService::RESERVED, true);
    ?>
    <form method="post" action="<?= e(url('admin/journey-categories')) ?>" id="<?= e($fid) ?>" class="<?= e(cx('card grid grid-cols-2 items-end gap-3 p-3 md:grid-cols-12', $isNew ? 'border-dashed' : '')) ?>" novalidate<?= $isNew ? ' data-new-category' : '' ?>>
      <?= csrf_field() ?>
      <input type="hidden" name="_action" value="save">
      <input type="hidden" name="orig_slug" value="<?= e($isNew ? '' : $k) ?>">
      <label class="flex flex-col gap-1 md:col-span-2"><span class="field-hint">Slug</span>
        <?php if ($isNew): ?>
          <input name="slug" value="<?= e($it['slug']) ?>" maxlength="64" class="input<?= $bad('slug') ?>" placeholder="otomatis dari label" aria-label="Slug" autocomplete="off" data-slug>
        <?php else: ?>
          <code class="input flex items-center bg-surface text-text-secondary" title="Slug tidak bisa diubah"><?= e($it['slug']) ?></code>
        <?php endif; ?></label>
      <label class="flex flex-col gap-1 md:col-span-2"><span class="field-hint">Label (Indonesia)</span>
        <input name="label_id" value="<?= e($it['label_id']) ?>" maxlength="80" class="input<?= $bad('label.id', 'label') ?>" placeholder="Pendidikan" aria-label="Label Indonesia" data-label-id></label>
      <label class="flex flex-col gap-1 md:col-span-2"><span class="field-hint">Label (English)</span>
        <input name="label_en" value="<?= e($it['label_en']) ?>" maxlength="80" class="input<?= $bad('label.en', 'label') ?>" placeholder="Education" aria-label="Label English"></label>
      <label class="flex flex-col gap-1 md:col-span-2"><span class="field-hint">Warna</span>
        <span class="flex items-center gap-2">
          <span class="inline-block h-6 w-6 shrink-0 rounded-full border border-border" style="background:<?= e($color) ?>" title="<?= e($it['color'] === '' ? 'Warna bawaan (biru)' : $color) ?>"></span>
          <input name="color" value="<?= e($it['color']) ?>" maxlength="7" class="input<?= $bad('color') ?>" placeholder="#3b82f6" aria-label="Warna #RRGGBB (kosong = bawaan biru)" autocomplete="off">
        </span></label>
      <label class="flex flex-col gap-1 md:col-span-1"><span class="field-hint">Urutan</span>
        <input name="sort_order" type="number" min="0" value="<?= e((string) $it['sort_order']) ?>" class="input<?= $bad('sort_order') ?>" aria-label="Urutan (kecil tampil lebih dulu)"></label>
      <div class="flex flex-col gap-1 pb-1 md:col-span-1">
        <label class="flex items-center gap-2 text-body-sm"><input type="checkbox" name="visible" value="1"<?= $it['visible'] ? ' checked' : '' ?>><span>Tampil</span></label>
        <?php if (!$isNew): ?><span class="text-label-sm text-text-secondary"><?= e((string) $it['entry_count']) ?> entri</span><?php endif; ?>
      </div>
      <div class="col-span-2 flex flex-wrap items-center justify-end gap-1 md:col-span-2">
        <?php if (!$isNew): ?>
          <button type="button" class="btn-danger btn-sm" data-confirm-delete data-name="<?= e($it['label_id'] ?: $it['slug']) ?>" data-form="del-<?= e($k) ?>" aria-label="Hapus <?= e($it['slug']) ?>"<?= $canWrite && !$reserved ? '' : ' disabled' ?><?= $reserved ? ' title="Kategori cadangan tidak bisa dihapus"' : '' ?>><?= icon('trash-2') ?></button>
        <?php endif; ?>
        <button type="submit" class="btn-primary btn-sm"<?= $canWrite ? '' : ' disabled' ?>><?= icon($isNew ? 'plus' : 'save') ?><span><?= $isNew ? 'Tambah' : 'Simpan' ?></span></button>
      </div>
      <div class="col-span-2 border-t border-border pt-3 md:col-span-12">
        <label class="flex items-start gap-2.5">
          <input type="checkbox" name="default_on" value="1" class="mt-0.5 shrink-0"<?= $it['default_on'] ? ' checked' : '' ?>>
          <span class="flex flex-col gap-0.5">
            <span class="text-body-sm text-text-primary">Tercentang di awal</span>
            <span class="text-label-sm text-text-secondary">Kalau dimatikan, kategori ini masuk sebagai sub di bawah &ldquo;Lainnya&rdquo;, bukan checkbox sendiri.</span>
          </span>
        </label>
      </div>
      <?php if ($errs): ?>
        <ul role="alert" class="col-span-2 text-label-sm text-danger md:col-span-12"><?php foreach ($errs as $f => $m): ?><li><?= icon('alert-circle', 'w-3.5 h-3.5 inline') ?> <?= e($f . ': ' . $m) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </form>
    <?php if (!$isNew): ?>
      <form method="post" action="<?= e(url('admin/journey-categories')) ?>" id="del-<?= e($k) ?>" class="hidden"><?= csrf_field() ?><input type="hidden" name="_action" value="delete"><input type="hidden" name="orig_slug" value="<?= e($k) ?>"></form>
    <?php endif;
};

require __DIR__ . '/_layout.php';
layout_begin(['title' => 'Kategori Journey', 'subtitle' => 'Filter checkbox pada timeline pengalaman di portfolio', 'active' => 'journey-categories']);
if ($loadError): ?><div role="alert" class="mb-4 rounded-md border border-danger bg-danger-soft p-3.5 text-body-sm text-on-danger-soft"><?= e($loadError) ?></div><?php endif; ?>

<p class="mb-4 text-body-sm text-text-secondary">Perubahan tampil di situs publik dalam ≤ 5 menit (cache 300 detik). Menyembunyikan kategori ikut menyembunyikan semua entrinya dari situs. Kategori yang tidak &ldquo;tercentang di awal&rdquo; dikelompokkan sebagai sub dari &ldquo;Lainnya&rdquo; pada filter situs. Urutan: angka kecil tampil lebih dulu. Kategori <code>others</code> adalah cadangan dan tidak bisa dihapus.</p>

<div class="flex flex-col gap-3">
  <?php foreach ($rows as $r) {
      $k = $r['slug'];
      $renderRow(isset($rowDraft[$k]) ? $rowDraft[$k] + $r : $r, $k);
  } ?>
  <?php if (!$rows && !$loadError): ?>
    <?php component('empty-state', ['title' => 'Belum ada kategori', 'text' => $canWrite ? 'Tambahkan kategori pertama pada baris di bawah.' : 'Daftar akan muncul setelah API tersambung.', 'icon' => 'tag']); ?>
  <?php endif; ?>

  <h2 class="mt-3 font-headline text-title-md text-text-primary">Tambah kategori</h2>
  <?php $renderRow($rowDraft['new'] ?? ExperienceCategoryService::blank(), 'new'); ?>
</div>

<?php component('confirm-delete'); ?>
<script src="<?= e(asset('assets/js/journey-categories.js')) ?>" defer></script>
<?php layout_end();
