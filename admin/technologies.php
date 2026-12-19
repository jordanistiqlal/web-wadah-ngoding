<?php
/**
 * Teknologi & Skill: master per kategori, "Dipakai di" (read-only), tampil di Skills, gabung duplikat.
 * Tulis langsung ke DB (TechnologyService). Tiap baris = satu <form> POST (tanpa JS).
 */
require __DIR__ . '/../app/bootstrap.php';
Auth::require();
Csrf::enforce();

$svc = new TechnologyService();
$catSvc = new TechnologyCategoryService();
$CATS = TechnologyService::categories();
$canWrite = true;

$rowErrors = [];   // rowKey (id|'new') => [field => pesan]
$rowDraft = [];
$mergeErrors = [];
$catError = null;
$catDraft = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['_action'] ?? '');
    $id = ctype_digit((string) ($_POST['id'] ?? '')) && (int) $_POST['id'] > 0 ? (int) $_POST['id'] : null;
    $key = $id !== null ? (string) $id : 'new';
    try {
        if (!$svc) { throw new ServiceException('config', 'API belum dikonfigurasi.'); }
        $all = $svc->all();
        $byId = array_column($all, null, 'id');
        if ($action === 'save') {
            if ($id !== null && !isset($byId[$id])) { throw new ServiceException('notfound', 'Data tidak ditemukan.', 404); }
            $item = TechnologyService::fromPost($_POST, $id !== null ? $byId[$id] : null);
            $rowDraft[$key] = $item;
            if ($id === null) { $item['sort_order'] = count($all); }
            $svc->save($id, $item);
            flash('success', $id ? 'Perubahan disimpan.' : 'Teknologi ditambahkan.');
            redirect('admin/technologies');
        } elseif ($action === 'delete' && $id !== null) {
            $svc->delete($id);
            flash('success', 'Teknologi dihapus.');
            redirect('admin/technologies');
        } elseif ($action === 'cat-add') {
            $r = $catSvc->add((string) ($_POST['label'] ?? ''));
            flash('success', 'Kategori “' . $r['label'] . '” ditambahkan di urutan paling bawah.');
            redirect('admin/technologies#cat-' . $r['slug']);
        } elseif ($action === 'cat-rename') {
            $catSvc->rename((string) ($_POST['slug'] ?? ''), (string) ($_POST['label'] ?? ''));
            flash('success', 'Nama kategori diubah.');
            redirect('admin/technologies');
        } elseif ($action === 'cat-visible') {
            $catSvc->setVisible((string) ($_POST['slug'] ?? ''), ($_POST['visible'] ?? '') === '1');
            redirect('admin/technologies');
        } elseif ($action === 'cat-move') {
            $catSvc->move((string) ($_POST['slug'] ?? ''), ($_POST['dir'] ?? '') === 'up' ? 'up' : 'down');
            redirect('admin/technologies');
        } elseif ($action === 'cat-delete') {
            $n = $catSvc->delete((string) ($_POST['slug'] ?? ''));
            flash('success', 'Kategori dihapus.' . ($n ? " $n teknologi dipindah ke Belum dikategorikan." : ''));
            redirect('admin/technologies');
        } elseif ($action === 'merge') {
            $from = (int) ($_POST['from_id'] ?? 0);
            $into = (int) ($_POST['into_id'] ?? 0);
            if (!isset($byId[$from])) { throw new ServiceException('notfound', 'Data tidak ditemukan.', 404); }
            try {
                $r = $svc->merge($from, $into);
            } catch (ServiceException $e) {
                $mergeErrors = FormErrors::fields($e);
                flash('error', FormErrors::summary($e));
                $_GET['merge'] = (string) $from;   // tetap tampilkan panel gabung
                throw new RuntimeException('merge-failed');
            }
            flash('success', sprintf('“%s” digabung ke “%s”. Dipindah: %d project, %d perjalanan.', $byId[$from]['name'], $byId[$into]['name'] ?? '?', $r['moved']['projects'], $r['moved']['experiences']));
            redirect('admin/technologies');
        } else {
            flash('error', 'Aksi tidak dikenal.');
            redirect('admin/technologies');
        }
    } catch (ServiceException $e) {
        if (str_starts_with($action, 'cat-')) {
            $catError = $e->getMessage();
            $catDraft = (string) ($_POST['label'] ?? '');
            flash('error', $catError);
            if ($e->type === 'notfound') { redirect('admin/technologies'); }
        } else {
            $rowErrors[$key] = FormErrors::fields($e);
            flash('error', FormErrors::summary($e));
            if ($e->type === 'notfound') { redirect('admin/technologies'); }
        }
    } catch (RuntimeException $e) {
        // sudah ditangani (gagal gabung): render ulang
    }
}

$rows = [];
$loadError = null;
if ($svc) {
    try { $rows = $svc->all(); } catch (ServiceException $e) { $loadError = FormErrors::summary($e); }
}
$byId = array_column($rows, null, 'id');
$mergeId = ctype_digit((string) ($_GET['merge'] ?? '')) ? (int) $_GET['merge'] : 0;
$mergeFrom = $mergeId && $canWrite ? ($byId[$mergeId] ?? null) : null;

$grouped = ['' => []];
foreach ($CATS as $ck => $_) { $grouped[$ck] = []; }
foreach ($rows as $r) { $grouped[isset($CATS[$r['category']]) ? $r['category'] : ''][] = $r; }
$cats = TechnologyCategoryService::all();
$editId = ctype_digit((string) ($_GET['edit'] ?? '')) ? (int) $_GET['edit'] : 0;
$editRow = $editId ? ($byId[$editId] ?? null) : null;
foreach ($rowDraft as $dk => $_d) { if ($dk !== 'new' && isset($byId[(int) $dk])) { $editRow = $byId[(int) $dk]; $editId = (int) $dk; } }   // galat simpan: panel ubah tetap terbuka

$renderRow = static function (array $it, string $k) use ($CATS, $rowErrors, $canWrite): void {
    $errs = $rowErrors[$k] ?? [];
    $isNew = $k === 'new';
    $msgs = [];
    foreach ($errs as $f => $m) { $msgs[] = $f . ': ' . $m; }
    $bad = static fn (string ...$keys): string => array_intersect($keys, array_keys($errs)) ? ' input-error' : '';
    $used = $it['project_count'] + $it['experience_count'];
    ?>
    <form method="post" action="<?= e(url('admin/technologies')) ?>" class="<?= e(cx('card grid grid-cols-2 items-end gap-3 p-3 md:grid-cols-12', $isNew ? 'border-dashed' : '')) ?>" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="_action" value="save">
      <input type="hidden" name="id" value="<?= e($isNew ? '' : $k) ?>">
      <label class="col-span-2 flex flex-col gap-1 md:col-span-3"><span class="field-hint">Nama</span>
        <input name="name" value="<?= e($it['name']) ?>" maxlength="80" class="input<?= $bad('name') ?>" aria-label="Nama teknologi" placeholder="Laravel"></label>
      <label class="flex flex-col gap-1 md:col-span-2"><span class="field-hint">Slug</span>
        <input name="slug" value="<?= e($it['slug']) ?>" maxlength="80" class="input<?= $bad('slug') ?>" aria-label="Slug" placeholder="otomatis" autocomplete="off"></label>
      <label class="flex flex-col gap-1 md:col-span-2"><span class="field-hint">Kategori</span>
        <select name="category" class="input<?= $bad('category') ?>" aria-label="Kategori">
          <option value=""<?= $it['category'] === '' ? ' selected' : '' ?>>Belum dikategorikan</option>
          <?php foreach ($CATS as $ck => $cl): ?><option value="<?= e($ck) ?>"<?= $it['category'] === $ck ? ' selected' : '' ?>><?= e($cl) ?></option><?php endforeach; ?>
        </select></label>
      <label class="flex flex-col gap-1 md:col-span-2"><span class="field-hint">Ikon</span>
        <input name="icon" value="<?= e($it['icon']) ?>" maxlength="255" class="input<?= $bad('icon') ?>" aria-label="Ikon" placeholder="devicon-php-plain"></label>
      <label class="flex items-center gap-2 pb-2 text-body-sm md:col-span-1"><input type="checkbox" name="show_in_skills" value="1"<?= $it['show_in_skills'] ? ' checked' : '' ?>><span>Skills</span></label>
      <div class="col-span-2 flex flex-wrap items-center justify-end gap-1 md:col-span-2">
        <?php if (!$isNew): ?>
          <a href="<?= e(url('admin/technologies?merge=' . $k)) ?>" class="btn-ghost btn-sm" aria-label="Gabungkan <?= e($it['name']) ?> ke teknologi lain" title="Gabungkan ke teknologi lain"><?= icon('git-merge') ?></a>
          <button type="button" class="btn-danger btn-sm" data-confirm-delete data-name="<?= e($it['name']) ?>" data-form="del-<?= e($k) ?>" aria-label="Hapus <?= e($it['name']) ?>"<?= $canWrite && $used === 0 ? '' : ' disabled' ?> title="<?= $used > 0 ? 'Masih dipakai: gunakan Gabungkan' : 'Hapus' ?>"><?= icon('trash-2') ?></button>
        <?php endif; ?>
        <button type="submit" class="btn-primary btn-sm"<?= $canWrite ? '' : ' disabled' ?>><?= icon($isNew ? 'plus' : 'save') ?><span><?= $isNew ? 'Tambah' : 'Simpan' ?></span></button>
      </div>
      <label class="col-span-2 flex flex-col gap-1 md:col-span-9"><span class="field-hint">Alias (pisahkan koma), dipakai agar tag lama seperti “Vuejs” dikenali</span>
        <input name="aliases" value="<?= e(implode(', ', $it['aliases'])) ?>" class="input<?= $bad('aliases') ?>" aria-label="Alias" placeholder="vue, vuejs"></label>
      <p class="col-span-2 pb-2 text-label-sm text-text-secondary md:col-span-3">
        <?php if ($isNew): ?>&nbsp;<?php else: ?>Dipakai di: <strong class="tabular-nums text-text-primary"><?= e($it['project_count']) ?></strong> project, <strong class="tabular-nums text-text-primary"><?= e($it['experience_count']) ?></strong> perjalanan<?php endif; ?>
      </p>
      <?php if ($msgs): ?>
        <ul role="alert" class="col-span-2 text-label-sm text-danger md:col-span-12"><?php foreach ($msgs as $m): ?><li><?= icon('alert-circle', 'w-3.5 h-3.5 inline') ?> <?= e($m) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </form>
    <?php if (!$isNew): ?>
      <form method="post" action="<?= e(url('admin/technologies')) ?>" id="del-<?= e($k) ?>" class="hidden"><?= csrf_field() ?><input type="hidden" name="_action" value="delete"><input type="hidden" name="id" value="<?= e($k) ?>"></form>
    <?php endif;
};

require __DIR__ . '/_layout.php';
layout_begin(['title' => 'Teknologi & Skill', 'subtitle' => 'Master teknologi untuk project, perjalanan, dan bagian Skills portfolio', 'active' => 'technologies']);
if ($loadError): ?><div role="alert" class="mb-4 rounded-md border border-danger bg-danger-soft p-3.5 text-body-sm text-on-danger-soft"><?= e($loadError) ?></div><?php endif; ?>

<?php if ($mergeFrom): $targets = array_filter($rows, static fn ($r) => $r['id'] !== $mergeFrom['id']); ?>
  <section class="card mb-6 border-accent bg-amber-soft p-5" aria-labelledby="merge-title">
    <h2 id="merge-title" class="font-headline text-title-md text-text-primary">Gabungkan “<?= e($mergeFrom['name']) ?>”</h2>
    <p class="mt-1 text-body-sm text-text-secondary">Semua project dan perjalanan yang memakai “<?= e($mergeFrom['name']) ?>” dipindah ke teknologi tujuan, nama dan slug-nya disimpan sebagai alias tujuan, lalu “<?= e($mergeFrom['name']) ?>” <strong>dihapus</strong>. Tindakan ini tidak dapat dibatalkan.</p>
    <p class="mt-2 text-body-sm text-text-primary">Dampak: <strong class="tabular-nums"><?= e($mergeFrom['project_count']) ?></strong> project dan <strong class="tabular-nums"><?= e($mergeFrom['experience_count']) ?></strong> perjalanan dipindah (yang sudah memakai tujuan tidak digandakan).</p>
    <form method="post" action="<?= e(url('admin/technologies')) ?>" class="mt-3 flex flex-wrap items-end gap-3">
      <?= csrf_field() ?>
      <input type="hidden" name="_action" value="merge">
      <input type="hidden" name="from_id" value="<?= e($mergeFrom['id']) ?>">
      <label class="flex flex-col gap-1"><span class="field-label">Gabungkan ke</span>
        <select name="into_id" class="input w-auto min-w-[220px]" required>
          <option value="">Pilih teknologi tujuan…</option>
          <?php foreach ($targets as $t): ?><option value="<?= e($t['id']) ?>"><?= e($t['name']) ?> (<?= e($CATS[$t['category']] ?? $t['category']) ?>)</option><?php endforeach; ?>
        </select></label>
      <button type="submit" class="btn-danger-solid"><?= icon('git-merge') ?><span>Gabungkan dan hapus “<?= e($mergeFrom['name']) ?>”</span></button>
      <a href="<?= e(url('admin/technologies')) ?>" class="btn-ghost">Batal</a>
      <?php foreach ($mergeErrors as $f => $m): ?><p role="alert" class="field-error w-full"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($f . ': ' . $m) ?></span></p><?php endforeach; ?>
    </form>
  </section>
<?php endif; ?>

<?php if ($editRow): ?>
  <section class="mb-6" aria-label="Ubah <?= e($editRow['name']) ?>">
    <div class="mb-2 flex items-center justify-between">
      <h2 class="font-headline text-title-md text-text-primary">Ubah “<?= e($editRow['name']) ?>”</h2>
      <a href="<?= e(url('admin/technologies')) ?>" class="btn-ghost btn-sm"><?= icon('x') ?><span>Tutup</span></a>
    </div>
    <?php $renderRow(isset($rowDraft[(string) $editId]) ? $rowDraft[(string) $editId] + $editRow : $editRow, (string) $editId); ?>
  </section>
<?php endif; ?>

<?php if (!$rows && !$loadError): ?>
  <?php component('empty-state', ['title' => 'Belum ada teknologi', 'text' => 'Teknologi muncul otomatis dari isian “Teknologi” saat menyimpan project, atau tambahkan manual di bawah.', 'icon' => 'cpu']); ?>
<?php endif; ?>

<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
  <p class="max-w-xl text-body-sm text-text-secondary">Seret teknologi ke kategori untuk mengaturnya. Ikon mata menampilkan/menyembunyikan kategori di bagian Keahlian portfolio, panah mengatur urutannya.</p>
  <div class="flex flex-wrap items-start gap-2">
    <form method="post" action="<?= e(url('admin/technologies')) ?>" class="flex flex-col gap-1" novalidate>
      <?= csrf_field() ?><input type="hidden" name="_action" value="cat-add">
      <div class="flex items-center gap-2">
        <input name="label" value="<?= e($catDraft) ?>" maxlength="80" class="input w-52<?= $catError ? ' input-error' : '' ?>" placeholder="Nama kategori, mis. Database" aria-label="Nama kategori baru" aria-describedby="cat-add-err" required<?= $catError ? ' autofocus' : '' ?>>
        <button type="submit" class="btn-primary btn-sm"><?= icon('plus') ?><span>Tambah kategori</span></button>
      </div>
      <?php if ($catError): ?><p id="cat-add-err" role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($catError) ?></span></p><?php endif; ?>
    </form>
    <button type="button" class="btn-secondary btn-sm" data-open-dialog="tech-new"><?= icon('cpu') ?><span>Tambah teknologi</span></button>
  </div>
</div>

<?php
$chip = static function (array $r): void { ?>
  <a href="<?= e(url('admin/technologies?edit=' . $r['id'])) ?>" draggable="true" data-chip data-id="<?= (int) $r['id'] ?>" data-name="<?= e($r['name']) ?>"
     class="inline-flex cursor-grab items-center gap-1.5 rounded-full border border-border bg-background px-3 py-1 text-body-sm text-text-primary hover:border-muted active:cursor-grabbing<?= $r['show_in_skills'] ? '' : ' opacity-70' ?>"
     title="<?= e($r['project_count'] . ' project, ' . $r['experience_count'] . ' perjalanan' . ($r['show_in_skills'] ? '' : ' · disembunyikan dari Skills')) ?>">
    <span><?= e($r['name']) ?></span>
    <?php if ($r['project_count'] + $r['experience_count'] > 0): ?><span class="count-pill"><?= (int) ($r['project_count'] + $r['experience_count']) ?></span><?php endif; ?>
  </a>
<?php };
$zone = static function (string $slug, string $label, array $list, string $extraCls = '') use ($chip): void { ?>
  <div data-zone data-cat="<?= e($slug) ?>" data-label="<?= e($label) ?>" class="rounded-md transition-shadow <?= e($extraCls) ?>">
    <div data-chips class="flex min-h-[3.25rem] flex-wrap content-start gap-2 p-3">
      <?php foreach ($list as $r) { $chip($r); } ?>
      <p data-zone-empty class="w-full self-center text-center text-label-sm text-text-secondary<?= $list ? ' hidden' : '' ?>">Kosong. Seret teknologi ke sini</p>
    </div>
  </div>
<?php }; ?>

<div id="tech-board" data-place-url="<?= e(url('admin/api/technology-place')) ?>" class="flex flex-col gap-5">
  <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 xl:grid-cols-3">
    <?php foreach ($cats as $ci => $c): ?>
      <section id="cat-<?= e($c['slug']) ?>" class="card flex flex-col scroll-mt-4 target:ring-2 target:ring-primary<?= $c['visible'] ? '' : ' opacity-70' ?>" aria-label="<?= e($c['label']) ?>">
        <header class="flex items-center justify-between gap-2 border-b border-border px-3 py-2">
          <h2 class="flex min-w-0 items-center gap-2 font-headline text-title-sm text-text-primary"><span class="truncate"><?= e($c['label']) ?></span> <span class="count-pill" data-zone-count><?= count($grouped[$c['slug']] ?? []) ?></span><?php if (!$c['visible']): ?><span class="text-label-sm font-normal text-text-secondary">Disembunyikan</span><?php endif; ?></h2>
          <div class="flex shrink-0 items-center">
            <?php foreach (['up' => 'chevron-up', 'down' => 'chevron-down'] as $d => $ic): ?>
              <form method="post" action="<?= e(url('admin/technologies')) ?>" class="contents"><?= csrf_field() ?><input type="hidden" name="_action" value="cat-move"><input type="hidden" name="slug" value="<?= e($c['slug']) ?>"><input type="hidden" name="dir" value="<?= $d ?>">
                <button type="submit" class="btn-ghost btn-sm" aria-label="<?= $d === 'up' ? 'Naikkan' : 'Turunkan' ?> kategori <?= e($c['label']) ?>"<?= ($d === 'up' && $ci === 0) || ($d === 'down' && $ci === count($cats) - 1) ? ' disabled' : '' ?>><?= icon($ic) ?></button></form>
            <?php endforeach; ?>
            <form method="post" action="<?= e(url('admin/technologies')) ?>" class="contents"><?= csrf_field() ?><input type="hidden" name="_action" value="cat-visible"><input type="hidden" name="slug" value="<?= e($c['slug']) ?>"><input type="hidden" name="visible" value="<?= $c['visible'] ? '0' : '1' ?>">
              <button type="submit" class="btn-ghost btn-sm<?= $c['visible'] ? '' : ' text-text-secondary' ?>" aria-pressed="<?= $c['visible'] ? 'true' : 'false' ?>" aria-label="<?= $c['visible'] ? 'Sembunyikan' : 'Tampilkan' ?> kategori <?= e($c['label']) ?> di Keahlian" title="<?= $c['visible'] ? 'Tampil di Keahlian. Klik untuk menyembunyikan' : 'Disembunyikan dari Keahlian. Klik untuk menampilkan' ?>"><?= icon($c['visible'] ? 'eye' : 'eye-off') ?></button></form>
            <details class="relative">
              <summary class="btn-ghost btn-sm cursor-pointer list-none" aria-label="Ubah nama kategori <?= e($c['label']) ?>" title="Ubah nama"><?= icon('pencil') ?></summary>
              <form method="post" action="<?= e(url('admin/technologies')) ?>" class="absolute right-0 z-10 mt-1 flex w-60 gap-2 rounded-md border border-border bg-background p-2 shadow-md" novalidate>
                <?= csrf_field() ?><input type="hidden" name="_action" value="cat-rename"><input type="hidden" name="slug" value="<?= e($c['slug']) ?>">
                <input name="label" value="<?= e($c['label']) ?>" maxlength="80" class="input" aria-label="Nama kategori" required>
                <button type="submit" class="btn-primary btn-sm" aria-label="Simpan nama"><?= icon('check') ?></button>
              </form>
            </details>
            <button type="button" class="btn-ghost btn-sm text-danger" data-confirm-delete data-name="<?= e($c['label']) ?>" data-form="catdel-<?= e($c['slug']) ?>" aria-label="Hapus kategori <?= e($c['label']) ?>" title="Hapus kategori (teknologinya jadi belum dikategorikan)"><?= icon('trash-2') ?></button>
            <form method="post" action="<?= e(url('admin/technologies')) ?>" id="catdel-<?= e($c['slug']) ?>" class="hidden"><?= csrf_field() ?><input type="hidden" name="_action" value="cat-delete"><input type="hidden" name="slug" value="<?= e($c['slug']) ?>"></form>
          </div>
        </header>
        <?php $zone($c['slug'], $c['label'], $grouped[$c['slug']] ?? []); ?>
      </section>
    <?php endforeach; ?>
  </div>

  <section class="card border-2 border-dashed border-border bg-surface" aria-label="Belum dikategorikan">
    <header class="flex items-center gap-2 border-b border-border px-3 py-2">
      <h2 class="flex items-center gap-2 font-headline text-title-sm text-text-primary">Belum dikategorikan <span class="count-pill" data-zone-count><?= count($grouped['']) ?></span></h2>
      <p class="text-label-sm text-text-secondary">Teknologi baru dari form project masuk ke sini dan belum tampil di Skills sampai diseret ke kategori.</p>
    </header>
    <?php $zone('', 'Belum dikategorikan', $grouped['']); ?>
  </section>
</div>

<dialog id="tech-new" class="w-full max-w-4xl rounded-md border border-border bg-background p-0 shadow-md backdrop:bg-text-primary/40" aria-labelledby="tech-new-title"<?= isset($rowDraft['new']) ? ' data-open' : '' ?>>
  <div class="flex flex-col gap-3 p-5">
    <div class="flex items-center justify-between">
      <h2 id="tech-new-title" class="font-headline text-title-md text-text-primary">Tambah teknologi</h2>
      <button type="button" class="btn-ghost btn-sm" data-close-dialog aria-label="Tutup"><?= icon('x') ?></button>
    </div>
    <?php $renderRow($rowDraft['new'] ?? TechnologyService::blank(), 'new'); ?>
  </div>
</dialog>

<?php component('confirm-delete'); ?>
<script src="<?= e(asset('assets/js/technologies.js')) ?>" defer></script>
<?php layout_end();
