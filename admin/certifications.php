<?php
/**
 * Sertifikasi: daftar + editor. Tulis langsung ke DB (CertificationService). Tanpa JS (selain dialog hapus).
 * File sertifikat: untuk sementara berupa URL (unggah langsung menunggu URL publik permanen, keputusan A4).
 */
require __DIR__ . '/../app/bootstrap.php';
Auth::require();
Csrf::enforce();

$CATS = CertificationService::CATEGORIES;
$isUuid = static fn ($v): bool => is_string($v) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v) === 1;
$self = static fn (array $q = []): string => url('admin/certifications') . ($q ? '?' . http_build_query($q) : '');

$svc = new CertificationService();
$langSvc = new LanguageService();
$canWrite = true;

$errors = [];
$item = null;
$selectedId = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['_action'] ?? '');
    $id = $isUuid($_POST['id'] ?? null) ? (string) $_POST['id'] : null;
    $selectedId = $id;
    try {
        if (!$svc) { throw new ServiceException('config', 'API belum dikonfigurasi.'); }
        $all = $svc->all();
        $byId = array_column($all, null, 'id');
        if ($action === 'save') {
            if ($id !== null && !isset($byId[$id])) { throw new ServiceException('notfound', 'Data tidak ditemukan.', 404); }
            $item = CertificationService::fromPost($_POST, $id !== null ? $byId[$id] : null);
            if ($id === null) { $item['sort_order'] = count($all); }
            $saved = $svc->save($id, $item);
            flash('success', $id ? 'Perubahan disimpan.' : 'Sertifikasi ditambahkan.');
            redirect('admin/certifications?id=' . rawurlencode((string) ($saved['id'] ?? $id)));
        } elseif ($action === 'delete' && $id !== null) {
            $svc->delete($id);
            flash('success', 'Sertifikasi dihapus.');
            redirect('admin/certifications');
        } elseif ($action === 'move' && $id !== null && isset($byId[$id])) {
            $ids = array_column($all, 'id');
            $pos = array_search($id, $ids, true);
            $to = $pos + (($_POST['dir'] ?? '') === 'up' ? -1 : 1);
            if (isset($ids[$to])) {
                [$ids[$pos], $ids[$to]] = [$ids[$to], $ids[$pos]];
                $svc->reorder($ids);
            }
            redirect('admin/certifications?id=' . rawurlencode($id));
        } else {
            flash('error', 'Aksi tidak dikenal.');
            redirect('admin/certifications');
        }
    } catch (ServiceException $e) {
        $errors = FormErrors::fields($e);
        flash('error', FormErrors::summary($e));
        if ($e->type === 'notfound') { redirect('admin/certifications'); }
    }
}

$rows = [];
$loadError = null;
if ($svc) {
    try { $rows = $svc->all(); } catch (ServiceException $e) { $loadError = FormErrors::summary($e); }
}
$langs = [];
if ($langSvc) {
    try { $langs = $langSvc->all(); } catch (ServiceException $e) { /* picker bahasa kosong; tidak fatal */ }
}

$isNew = isset($_GET['new']) && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST';
if ($item === null) {
    $want = $isUuid($_GET['id'] ?? null) ? (string) $_GET['id'] : null;
    foreach ($rows as $r) {
        if ($want !== null && $r['id'] === $want) { $item = $r; $selectedId = $want; }
    }
    if ($want !== null && $item === null && $rows) { flash('error', 'Sertifikasi tidak ditemukan.'); redirect('admin/certifications'); }
    if ($item === null && !$isNew && $want === null && $rows) { $item = $rows[0]; $selectedId = $rows[0]['id']; }
    if ($item === null) { $item = CertificationService::blank(); $selectedId = null; }
}
$editing = $selectedId !== null;
// Mobile: daftar dan editor bergantian (master-detail), bukan bertumpuk
$mobileEditor = isset($_GET['new']) || isset($_GET['id']) || ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

$consumed = [];
$err = static function (string $key) use (&$errors, &$consumed): ?string {
    if (isset($errors[$key])) { $consumed[$key] = true; return $errors[$key]; }
    return null;
};

require __DIR__ . '/_layout.php';
layout_begin([
    'title' => 'Sertifikasi',
    'subtitle' => 'Sertifikat bahasa, teknis, dan kursus di portfolio',
    'active' => 'certifications',
    'fab' => $mobileEditor ? ['label' => 'Simpan', 'icon' => 'check', 'form' => 'cert-form'] : ['label' => 'Tambah', 'icon' => 'plus', 'href' => $self(['new' => 1])],
    'actions' => function () use ($self) { component('button', ['label' => 'Tambah sertifikasi', 'variant' => 'primary', 'icon' => 'plus', 'href' => $self(['new' => 1])]); },
]);
if ($loadError): ?><div role="alert" class="mb-4 rounded-md border border-danger bg-danger-soft p-3.5 text-body-sm text-on-danger-soft"><?= e($loadError) ?></div><?php endif; ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
  <section class="<?= e(cx('lg:col-span-5', $mobileEditor ? 'max-lg:hidden' : '')) ?>" aria-label="Daftar sertifikasi">
    <?php if (!$rows): ?>
      <?php component('empty-state', ['title' => 'Belum ada sertifikasi', 'text' => $canWrite ? 'Tambahkan lewat tombol “Tambah sertifikasi”.' : 'Daftar akan muncul setelah API tersambung.', 'icon' => 'award']); ?>
    <?php else: ?>
      <ul class="flex flex-col gap-2">
        <?php foreach ($rows as $i => $r): $sel = $editing && $selectedId === $r['id']; ?>
          <li class="<?= e(cx('card flex items-start gap-3 p-3', $sel ? 'border-primary bg-primary-soft' : '')) ?>">
            <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-background text-text-secondary"><?= icon('award') ?></span>
            <a href="<?= e($self(['id' => $r['id']])) ?>" class="min-w-0 flex-1" <?= $sel ? 'aria-current="true"' : '' ?>>
              <span class="flex items-center gap-2">
                <span class="truncate text-label-lg font-label text-text-primary"><?= e($r['name']) ?></span>
                <?php if (!$r['visible']): ?><span class="badge-neutral">Disembunyikan</span><?php endif; ?>
              </span>
              <span class="block truncate text-body-sm text-text-secondary"><?= e($r['issuer'] ?: 'Penerbit belum diisi') ?></span>
              <span class="mt-1 flex flex-wrap items-center gap-2 text-label-sm text-text-secondary">
                <span class="badge-neutral"><?= e($CATS[$r['category']] ?? $r['category']) ?></span>
                <?php if ($r['score'] !== ''): ?><span class="tabular-nums"><?= e($r['score']) ?><?= $r['score_max'] !== '' ? ' / ' . e($r['score_max']) : '' ?></span><?php endif; ?>
                <?php if ($r['issued_at'] !== ''): ?><span><?= e(substr($r['issued_at'], 0, 4)) ?></span><?php endif; ?>
              </span>
            </a>
            <?php if ($canWrite): ?>
              <div class="flex shrink-0 gap-0.5">
                <button type="submit" form="mv-up-<?= e($r['id']) ?>" class="btn-ghost btn-sm" aria-label="Naikkan <?= e($r['name']) ?>"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button>
                <button type="submit" form="mv-down-<?= e($r['id']) ?>" class="btn-ghost btn-sm" aria-label="Turunkan <?= e($r['name']) ?>"<?= $i === count($rows) - 1 ? ' disabled' : '' ?>><?= icon('chevron-down') ?></button>
              </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php foreach ($rows as $r): foreach (['up', 'down'] as $d): ?>
        <form method="post" action="<?= e($self()) ?>" id="mv-<?= $d ?>-<?= e($r['id']) ?>" class="hidden"><?= csrf_field() ?><input type="hidden" name="_action" value="move"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><input type="hidden" name="dir" value="<?= $d ?>"></form>
      <?php endforeach; endforeach; ?>
    <?php endif; ?>
  </section>

  <section class="<?= e(cx('lg:col-span-7', $mobileEditor ? '' : 'max-lg:hidden')) ?>" aria-label="Editor sertifikasi">
    <a href="<?= e($self()) ?>" class="btn-ghost btn-sm -ml-2 mb-3 lg:hidden"><?= icon('chevron-left') ?><span>Kembali ke daftar</span></a>
    <form id="cert-form" method="post" action="<?= e($editing ? $self(['id' => $selectedId]) : $self(['new' => 1])) ?>" class="card flex flex-col gap-5 p-5" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="_action" value="save">
      <input type="hidden" name="id" value="<?= e($selectedId ?? '') ?>">
      <?php if (!$canWrite): ?><p class="rounded-md border border-border bg-surface p-3 text-body-sm text-text-secondary">Penyimpanan dinonaktifkan sampai API tersambung.</p><?php endif; ?>
      <h2 class="font-headline text-title-md text-text-primary"><?= $editing ? 'Ubah sertifikasi' : 'Sertifikasi baru' ?></h2>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?php component('field', ['name' => 'category', 'label' => 'Kategori', 'type' => 'select', 'required' => true, 'options' => $CATS, 'value' => $item['category'], 'error' => $err('category')]); ?>
        <?php
        $langOptions = ['' => 'Tidak terkait'];
        foreach ($langs as $l) { $langOptions[(string) $l['id']] = ($l['name_id'] ?: ($l['name_en'] ?: $l['code'])) . ' (' . $l['code'] . ')'; }
        component('field', ['name' => 'language_skill_id', 'label' => 'Bahasa terkait', 'type' => 'select', 'options' => $langOptions, 'value' => $item['language_skill_id'], 'error' => $err('language_skill_id'), 'hint' => 'Hanya dipakai untuk kategori Bahasa.']); ?>
        <div class="sm:col-span-2"><?php component('field', ['name' => 'name', 'label' => 'Nama sertifikasi', 'value' => $item['name'], 'required' => true, 'error' => $err('name'), 'attrs' => ['maxlength' => '255']]); ?></div>
        <div class="sm:col-span-2"><?php component('field', ['name' => 'issuer', 'label' => 'Penerbit', 'value' => $item['issuer'], 'error' => $err('issuer'), 'attrs' => ['maxlength' => '255']]); ?></div>
        <?php component('field', ['name' => 'score', 'label' => 'Skor', 'type' => 'text', 'value' => $item['score'], 'error' => $err('score'), 'attrs' => ['inputmode' => 'decimal']]); ?>
        <?php component('field', ['name' => 'score_max', 'label' => 'Skor maksimal', 'type' => 'text', 'value' => $item['score_max'], 'error' => $err('score_max'), 'attrs' => ['inputmode' => 'decimal']]); ?>
        <?php component('field', ['name' => 'issued_at', 'label' => 'Tanggal terbit', 'type' => 'date', 'value' => $item['issued_at'], 'error' => $err('issued_at')]); ?>
        <?php component('field', ['name' => 'expires_at', 'label' => 'Berlaku hingga', 'type' => 'date', 'value' => $item['expires_at'], 'error' => $err('expires_at'), 'hint' => 'Kosongkan jika tidak kedaluwarsa.']); ?>
        <div class="sm:col-span-2"><?php component('field', ['name' => 'credential_id', 'label' => 'ID kredensial', 'value' => $item['credential_id'], 'error' => $err('credential_id'), 'attrs' => ['maxlength' => '128']]); ?></div>
        <div class="sm:col-span-2"><?php component('field', ['name' => 'verify_url', 'label' => 'Link verifikasi', 'type' => 'url', 'value' => $item['verify_url'], 'error' => $err('verify_url'), 'placeholder' => 'https://', 'attrs' => ['maxlength' => '500']]); ?></div>
        <div class="sm:col-span-2"><?php component('field', ['name' => 'file_url', 'label' => 'URL file sertifikat', 'type' => 'url', 'value' => $item['file_url'], 'error' => $err('file_url'), 'placeholder' => 'https://…', 'hint' => 'Tempel URL PDF/gambar yang stabil. Unggah langsung menunggu URL publik permanen.', 'attrs' => ['maxlength' => '500']]); ?></div>
      </div>

      <label class="flex items-center gap-2 text-body-sm"><input type="checkbox" name="visible" value="1"<?= $item['visible'] ? ' checked' : '' ?>><span>Tampilkan di portfolio</span></label>

      <?php if ($left = array_diff_key($errors, $consumed)): ?>
        <div role="alert" class="rounded-md border border-danger bg-danger-soft p-3 text-body-sm text-on-danger-soft">
          <p class="font-label">Periksa kembali:</p>
          <ul class="list-disc pl-5"><?php foreach ($left as $k => $m): ?><li><code><?= e($k) ?></code>: <?= e($m) ?></li><?php endforeach; ?></ul>
        </div>
      <?php endif; ?>

      <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
        <?php if ($editing && $canWrite): ?>
          <button type="button" class="btn-danger" data-confirm-delete data-name="<?= e($item['name']) ?>" data-form="form-hapus"><?= icon('trash-2') ?><span>Hapus</span></button>
        <?php else: ?><span></span><?php endif; ?>
        <div class="flex gap-2">
          <a href="<?= e($self()) ?>" class="btn-ghost">Batal</a>
          <button type="submit" class="btn-primary"<?= $canWrite ? '' : ' disabled' ?>><?= icon('save') ?><span>Simpan</span></button>
        </div>
      </div>
    </form>
    <?php if ($editing): ?>
      <form method="post" action="<?= e($self()) ?>" id="form-hapus" class="hidden"><?= csrf_field() ?><input type="hidden" name="_action" value="delete"><input type="hidden" name="id" value="<?= e($selectedId) ?>"></form>
    <?php endif; ?>
  </section>
</div>

<?php component('confirm-delete'); ?>
<?php layout_end();
