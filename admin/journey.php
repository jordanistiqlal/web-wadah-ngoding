<?php
/**
 * Perjalanan (kerja / pendidikan / lainnya). Master–detail 40/60.
 * Semua tulis lewat JourneyService (langsung ke DB via Store). Halaman ini sendiri tidak punya query.
 */
require __DIR__ . '/../app/bootstrap.php';
Auth::require();
Csrf::enforce();

$TYPES = JourneyService::TYPES;
$LOCALES = JourneyService::LOCALES;
$typeFilter = isset($TYPES[$_GET['type'] ?? '']) ? (string) $_GET['type'] : '';
$catFilter = is_string($_GET['cat'] ?? null) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $_GET['cat']) === 1 ? (string) $_GET['cat'] : '';
$isUuid = static fn ($v): bool => is_string($v) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v) === 1;
$listUrl = static fn (array $q = []): string => url('admin/journey') . ($q ? '?' . http_build_query($q) : '');

$svc = new JourneyService();
$catSvc = new ExperienceCategoryService();

$errors = [];        // field => pesan (dari API)
$item = null;        // item yang sedang dirender di editor
$selectedId = null;

// ---------------------------------------------------------------- POST
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['_action'] ?? '');
    $postId = (string) ($_POST['id'] ?? '');
    $selectedId = $isUuid($postId) ? $postId : null;
    try {
        if (!$svc) {
            throw new ServiceException('config', 'API belum dikonfigurasi.');
        }
        if ($action === 'delete') {
            if (!$selectedId) {
                throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
            }
            $svc->delete($selectedId);
            flash('success', 'Entri perjalanan dihapus.');
            redirect('admin/journey');
        } elseif ($action === 'save') {
            $existing = $selectedId ? $svc->find($selectedId) : null;
            $item = JourneyService::fromPost($_POST, $existing ?: null);
            if ($existing === null && $item['sort_order'] === null) {
                $item['sort_order'] = count($svc->all());   // entri baru di urutan terakhir
            }
            $saved = $svc->save($selectedId, $item);
            flash('success', $selectedId ? 'Perubahan disimpan.' : 'Entri perjalanan ditambahkan.');
            $q = ['id' => (string) ($saved['id'] ?? $selectedId)];
            // filter dipertahankan hanya bila entri hasil simpan masih cocok (mis. jenis diganti -> filter dilepas, entri tidak "hilang")
            if ($typeFilter !== '' && ($saved['type'] ?? '') === $typeFilter) { $q['type'] = $typeFilter; }
            if ($catFilter !== '' && (($saved['category'] ?? '') !== '' ? $saved['category'] : 'others') === $catFilter) { $q['cat'] = $catFilter; }
            redirect('admin/journey?' . http_build_query($q));
        } else {
            flash('error', 'Aksi tidak dikenal.');
            redirect('admin/journey');
        }
    } catch (ServiceException $e) {
        $errors = FormErrors::fields($e);
        flash('error', FormErrors::summary($e));
        if ($e->type === 'notfound') {
            redirect('admin/journey');
        }
        // validasi / jaringan: render ulang form dengan isian pengguna (tidak redirect)
    }
}

// ---------------------------------------------------------------- data tampilan
$all = [];
$loadError = null;
if ($svc) {
    try {
        $all = $svc->all();
    } catch (ServiceException $e) {
        $loadError = FormErrors::summary($e);
    }
}
$cats = [];
$catError = null;
if ($catSvc && $loadError === null) {
    try { $cats = $catSvc->all(); } catch (ServiceException $e) { $catError = 'Daftar kategori tidak dapat dimuat.'; }
}
$catMap = ExperienceCategoryService::bySlug($cats);
$catOf = static fn (array $x): string => ($x['category'] ?? '') !== '' ? (string) $x['category'] : 'others';   // tanpa kategori = others (sama dengan situs)
$list = array_values(array_filter($all, static fn ($x) => ($typeFilter === '' || ($x['type'] ?? '') === $typeFilter) && ($catFilter === '' || $catOf($x) === $catFilter)));

$isNew = isset($_GET['new']) && $_GET['new'] !== '0' && $_SERVER['REQUEST_METHOD'] !== 'POST';
if ($item === null) {
    $want = $isUuid($_GET['id'] ?? null) ? (string) $_GET['id'] : null;
    if ($want) {
        foreach ($all as $x) {
            if (($x['id'] ?? null) === $want) { $item = JourneyService::hydrate($x); $selectedId = $want; break; }
        }
        if ($item === null && $all) { flash('error', 'Entri tidak ditemukan.'); redirect('admin/journey'); }
    } elseif (!$isNew && $list) {
        $item = JourneyService::hydrate($list[0]);
        $selectedId = (string) $list[0]['id'];
    }
    if ($item === null) {
        $item = JourneyService::blank(); $selectedId = null;
        if ($typeFilter !== '') { $item['type'] = $typeFilter; }   // "Tambah" dari filter Pendidikan -> jenis Pendidikan
    }
} else {
    $item = JourneyService::hydrate($item);
}
$editing = $selectedId !== null;
// Mobile: daftar dan editor bergantian (master-detail), bukan bertumpuk
$mobileEditor = isset($_GET['new']) || isset($_GET['id']) || ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

$techs = [];
$projects = [];
$pickerError = null;
if ($svc && $loadError === null) {
    try { $techs = $svc->technologies(); } catch (ServiceException $e) { $pickerError = 'Daftar teknologi tidak dapat dimuat.'; }
}
try { $projects = ProjectRepository::options(); } catch (Throwable $e) { error_log('journey: ' . $e->getMessage()); }

// ---------------------------------------------------------------- helper render
$consumed = [];
$err = static function (string $key) use (&$errors, &$consumed): ?string {
    if (isset($errors[$key])) { $consumed[$key] = true; return $errors[$key]; }
    return null;
};
$typeIcon = ['work' => 'building-2', 'education' => 'graduation-cap', 'others' => 'briefcase'];

/** Satu baris posisi. $i boleh '__i__' untuk template JS. */
$renderPosition = static function ($i, array $p, bool $current) use ($err, $item): void {
    $k = "positions.$i";
    $isEdu = ($item['type'] ?? '') === 'education';
    ?>
    <div class="rounded-md border border-border bg-surface p-3" data-repeater-row>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <input type="hidden" name="positions[<?= e($i) ?>][id]" value="<?= e($p['id'] ?? '') ?>">
        <div class="sm:col-span-2 grid grid-cols-1 gap-3 sm:grid-cols-2<?= $isEdu ? ' hidden' : '' ?>" data-edu-hide>
          <?php component('field', ['name' => "positions[$i][title_id]", 'label' => 'Jabatan (Indonesia)', 'value' => $p['title']['id'], 'error' => $err("$k.title") ?? $err("$k.title.id")]); ?>
          <?php component('field', ['name' => "positions[$i][title_en]", 'label' => 'Jabatan (English)', 'value' => $p['title']['en'], 'error' => $err("$k.title.en")]); ?>
        </div>
        <?php component('field', ['name' => "positions[$i][start_date]", 'label' => 'Tanggal mulai', 'type' => 'date', 'value' => $p['start_date'], 'error' => $err("$k.start_date")]); ?>
        <div class="flex flex-col gap-1">
          <?php component('field', ['name' => "positions[$i][end_date]", 'label' => 'Tanggal selesai', 'type' => 'date', 'value' => $current ? '' : $p['end_date'], 'error' => $err("$k.end_date"), 'attrs' => $current ? ['disabled' => 'disabled', 'data-end-date' => '1'] : ['data-end-date' => '1']]); ?>
        </div>
      </div>
      <div class="mt-3 flex items-center justify-between">
        <label class="flex items-center gap-2 text-body-sm text-text-secondary">
          <input type="radio" name="current_pos" value="<?= e($i) ?>" data-current-radio<?= $current ? ' checked' : '' ?>>
          <span>Masih di sini</span>
        </label>
        <button type="button" class="btn-danger btn-sm" data-repeater-remove aria-label="Hapus posisi"><?= icon('trash-2') ?><span>Hapus posisi</span></button>
      </div>
    </div>
    <?php
};

/** Satu baris pencapaian. */
$renderHighlight = static function (string $loc, $i, string $value, ?string $error): void {
    ?>
    <div class="flex items-start gap-2" data-repeater-row>
      <div class="flex-1">
        <input type="text" name="tr[<?= e($loc) ?>][highlights][]" value="<?= e($value) ?>" maxlength="500" class="<?= e(cx('input', $error ? 'input-error' : '')) ?>" aria-label="Pencapaian" placeholder="Mulai dengan kata kerja, sertakan angka bila ada">
        <?php if ($error): ?><p role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($error) ?></span></p><?php endif; ?>
      </div>
      <button type="button" class="btn-ghost btn-sm" data-repeater-remove aria-label="Hapus pencapaian"><?= icon('x') ?></button>
    </div>
    <?php
};

require __DIR__ . '/_layout.php';
layout_begin([
    'title'    => 'Perjalanan',
    'subtitle' => 'Pengalaman kerja, pendidikan, dan lainnya yang tampil di portfolio',
    'active'   => 'journey',
    'fab'      => $mobileEditor ? ['label' => 'Simpan', 'icon' => 'check', 'form' => 'journey-form'] : ['label' => 'Tambah', 'icon' => 'plus', 'href' => $listUrl(array_filter(['new' => 1, 'type' => $typeFilter, 'cat' => $catFilter]))],
    'actions'  => function () use ($listUrl, $typeFilter, $catFilter) {
        component('button', ['label' => 'Tambah entri', 'variant' => 'primary', 'icon' => 'plus', 'href' => $listUrl(array_filter(['new' => 1, 'type' => $typeFilter, 'cat' => $catFilter]))]);
    },
]);

if ($loadError): ?>
  <div role="alert" class="mb-4 rounded-md border border-danger bg-danger-soft p-3.5 text-body-sm text-on-danger-soft"><?= e($loadError) ?></div>
<?php endif;

$canWrite = true;
$hasReorder = $typeFilter === '' && $catFilter === '' && count($all) > 1 && $canWrite;
?>
<div class="grid grid-cols-1 gap-6 lg:grid-cols-12">

  <!-- DAFTAR (40%) -->
  <section class="<?= e(cx('lg:col-span-5', $mobileEditor ? 'max-lg:hidden' : '')) ?>" aria-label="Daftar entri perjalanan">
    <div role="group" aria-label="Filter jenis" class="mb-3 flex flex-wrap gap-2">
      <?php foreach (['' => 'Semua'] + $TYPES as $tk => $tl): $on = $typeFilter === $tk; ?>
        <a href="<?= e($listUrl(array_filter(['type' => $tk, 'cat' => $catFilter]))) ?>" class="<?= e($on ? 'badge-primary' : 'badge-neutral hover:border-muted') ?> px-3 py-1" <?= $on ? 'aria-current="true"' : '' ?>><?= e($tl) ?></a>
      <?php endforeach; ?>
    </div>
    <?php if ($cats): ?>
      <div role="group" aria-label="Filter kategori" class="mb-3 flex flex-wrap gap-2">
        <?php foreach (['' => ['label_id' => 'Semua kategori', 'color' => '']] + $catMap as $ck => $c): $on = $catFilter === $ck; ?>
          <a href="<?= e($listUrl(array_filter(['type' => $typeFilter, 'cat' => $ck]))) ?>" class="<?= e($on ? 'badge-primary' : 'badge-neutral hover:border-muted') ?> inline-flex items-center gap-1.5 px-3 py-1" <?= $on ? 'aria-current="true"' : '' ?>>
            <?php if ($ck !== ''): ?><span class="inline-block h-2 w-2 rounded-full" style="background:<?= e(ExperienceCategoryService::validColor($c['color']) ?? ExperienceCategoryService::DEFAULT_COLOR) ?>"></span><?php endif; ?><?= e($c['label_id']) ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (!$list): ?>
      <?php component('empty-state', ['title' => $all ? 'Tidak ada entri pada filter ini' : 'Belum ada entri perjalanan', 'text' => $canWrite ? 'Tambahkan entri pertama lewat tombol “Tambah entri”.' : 'Daftar akan muncul setelah API tersambung.', 'icon' => 'milestone']); ?>
    <?php else: ?>
      <ul class="flex flex-col gap-2" id="journey-list" data-reorder-url="<?= e(url('admin/api/journey-action')) ?>" data-can-reorder="<?= $hasReorder ? '1' : '0' ?>">
        <?php foreach ($list as $idx => $x):
            $h = JourneyService::hydrate($x);
            $sel = $editing && $selectedId === $x['id'];
            $titles = array_values(array_filter(array_map(static fn ($p) => $p['title']['id'] ?: $p['title']['en'], $h['positions'])));
            $st = $x['translation_status'] ?? [];
            ?>
          <li data-id="<?= e($x['id']) ?>" class="<?= e(cx('card flex items-start gap-3 p-3', $sel ? 'border-primary bg-primary-soft' : '')) ?>">
            <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-background text-text-secondary" title="<?= e($TYPES[$x['type'] ?? ''] ?? '') ?>"><?= icon($typeIcon[$x['type'] ?? ''] ?? 'building-2') ?></span>
            <a href="<?= e($listUrl(array_filter(['id' => $x['id'], 'type' => $typeFilter, 'cat' => $catFilter]))) ?>" class="min-w-0 flex-1" <?= $sel ? 'aria-current="true"' : '' ?>>
              <span class="flex items-center gap-2">
                <span class="truncate text-label-lg font-label text-text-primary"><?= e($x['organization'] ?? '') ?></span>
                <?php if (empty($x['visible'])): ?><span class="badge-neutral">Disembunyikan</span><?php endif; ?>
              </span>
              <?php $xc = $catMap[$catOf($x)] ?? null; ?>
              <span class="mt-0.5 inline-flex items-center gap-1.5 text-label-sm text-text-secondary">
                <span class="inline-block h-2 w-2 rounded-full" style="background:<?= e(ExperienceCategoryService::validColor($xc['color'] ?? null) ?? ExperienceCategoryService::DEFAULT_COLOR) ?>"></span><?= e($xc['label_id'] ?? $catOf($x)) ?><?= $xc && !$xc['visible'] ? ' (disembunyikan)' : '' ?>
              </span>
              <span class="block truncate text-body-sm text-text-secondary"><?= e($titles ? implode(', ', $titles) : 'Posisi belum diisi') ?></span>
              <span class="mt-1 flex flex-wrap items-center gap-2 text-label-sm text-text-secondary">
                <span><?= e(JourneyService::rangeLabel($x)) ?></span>
                <?php foreach (array_keys($LOCALES) as $loc): $ok = !empty($st[$loc]); ?>
                  <span class="<?= e($ok ? 'badge-success' : 'badge-neutral') ?>"><?= e(strtoupper($loc)) ?> <?= $ok ? '✓' : 'belum' ?></span>
                <?php endforeach; ?>
              </span>
            </a>
            <?php if ($canWrite): ?>
              <div class="flex shrink-0 flex-col items-center gap-1">
                <button type="button" class="btn-ghost btn-sm" data-visible-toggle data-visible="<?= !empty($x['visible']) ? '1' : '0' ?>" aria-pressed="<?= !empty($x['visible']) ? 'true' : 'false' ?>" aria-label="<?= !empty($x['visible']) ? 'Sembunyikan dari portfolio' : 'Tampilkan di portfolio' ?>: <?= e($x['organization'] ?? '') ?>"><?= icon(!empty($x['visible']) ? 'eye' : 'eye-off') ?></button>
                <?php if ($hasReorder): ?>
                  <div class="flex gap-0.5">
                    <button type="button" class="btn-ghost btn-sm" data-move="-1" aria-label="Naikkan: <?= e($x['organization'] ?? '') ?>"<?= $idx === 0 ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button>
                    <button type="button" class="btn-ghost btn-sm" data-move="1" aria-label="Turunkan: <?= e($x['organization'] ?? '') ?>"<?= $idx === count($list) - 1 ? ' disabled' : '' ?>><?= icon('chevron-down') ?></button>
                  </div>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($typeFilter !== '' || $catFilter !== ''): ?><p class="mt-3 text-label-sm text-text-secondary">Pengurutan dinonaktifkan saat filter aktif. Pilih “Semua” (jenis dan kategori) untuk mengubah urutan.</p><?php endif; ?>
    <?php endif; ?>
  </section>

  <!-- EDITOR (60%) -->
  <section class="<?= e(cx('lg:col-span-7', $mobileEditor ? '' : 'max-lg:hidden')) ?>" aria-label="Editor entri perjalanan">
    <a href="<?= e($listUrl(array_filter(['type' => $typeFilter, 'cat' => $catFilter]))) ?>" class="btn-ghost btn-sm -ml-2 mb-3 lg:hidden"><?= icon('chevron-left') ?><span>Kembali ke daftar</span></a>
    <?php $isEdu = ($item['type'] ?? '') === 'education'; ?>
    <form method="post" action="<?= e($listUrl(array_filter(($editing ? ['id' => $selectedId] : ['new' => 1]) + ['type' => $typeFilter, 'cat' => $catFilter]))) ?>" id="journey-form" class="card flex flex-col gap-6 p-5" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="_action" value="save">
      <input type="hidden" name="id" value="<?= e($selectedId ?? '') ?>">
      <?php if (!$canWrite): ?>
        <p class="rounded-md border border-border bg-surface p-3 text-body-sm text-text-secondary">Penyimpanan dinonaktifkan sampai API tersambung.</p>
      <?php endif; ?>

      <div class="flex items-center justify-between">
        <h2 class="font-headline text-title-md text-text-primary"><?= $editing ? 'Ubah entri' : 'Entri baru' ?></h2>
        <?php if ($editing): ?><?php component('badge', ['label' => $TYPES[$item['type']] ?? 'Entri', 'variant' => 'primary']); ?><?php endif; ?>
      </div>

      <fieldset class="flex flex-col gap-1">
        <legend class="field-label mb-1">Jenis <span class="text-danger" aria-hidden="true">*</span></legend>
        <div class="inline-flex w-fit overflow-hidden rounded border border-border" role="radiogroup">
          <?php foreach ($TYPES as $tk => $tl): ?>
            <label class="cursor-pointer px-4 py-2 text-label-md font-label text-text-secondary has-[:checked]:bg-primary has-[:checked]:text-on-primary has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary">
              <input type="radio" name="type" value="<?= e($tk) ?>" data-type-radio class="sr-only"<?= $item['type'] === $tk ? ' checked' : '' ?>><?= e($tl) ?>
            </label>
          <?php endforeach; ?>
        </div>
        <?php if ($m = $err('type')): ?><p role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($m) ?></span></p><?php endif; ?>
      </fieldset>

      <?php
      $catValue = $item['category'] !== '' ? $item['category'] : ExperienceCategoryService::defaultForType($item['type']);
      $catOptions = [];
      foreach ($cats as $c) { $catOptions[$c['slug']] = $c['label_id'] . ($c['visible'] ? '' : ' (disembunyikan)'); }
      if ($catOptions && !isset($catOptions[$catValue])) { $catValue = isset($catOptions['others']) ? 'others' : (string) array_key_first($catOptions); }
      ?>
      <div data-category-field>
        <?php if ($catOptions): ?>
          <?php component('field', ['name' => 'category', 'label' => 'Kategori (filter di situs)', 'type' => 'select', 'options' => $catOptions, 'value' => $catValue, 'error' => $err('category'), 'hint' => 'Menentukan checkbox filter Journey di situs. Awalnya mengikuti jenis. Tampil di situs ≤ 5 menit setelah disimpan. Kelola di Kategori Journey.']); ?>
        <?php else: ?>
          <p class="field-label">Kategori</p>
          <p class="field-hint"><?= e($catError ?? 'Belum ada kategori.') ?> Bila kosong, API memilih otomatis dari jenis.</p>
          <?php if ($m = $err('category')): ?><p role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($m) ?></span></p><?php endif; ?>
        <?php endif; ?>
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2"><?php component('field', ['name' => 'organization', 'label' => 'Organisasi / institusi', 'hint' => 'Pendidikan: isi nama kampus / sekolah.', 'value' => $item['organization'], 'required' => true, 'error' => $err('organization'), 'attrs' => ['maxlength' => '128']]); ?></div>
        <?php component('field', ['name' => 'location', 'label' => 'Lokasi', 'value' => $item['location'], 'error' => $err('location'), 'attrs' => ['maxlength' => '128']]); ?>
        <?php component('field', ['name' => 'website_url', 'label' => 'Link website', 'type' => 'url', 'value' => $item['website_url'], 'error' => $err('website_url'), 'placeholder' => 'https://', 'attrs' => ['maxlength' => '128']]); ?>
        <div class="sm:col-span-2"><?php component('field', ['name' => 'logo_url', 'label' => 'URL logo', 'type' => 'url', 'value' => $item['logo_url'], 'error' => $err('logo_url'), 'placeholder' => 'https://…', 'hint' => 'Tempel URL gambar logo yang stabil. Unggah langsung menunggu URL publik permanen.', 'attrs' => ['maxlength' => '255']]); ?></div>
      </div>

      <!-- Posisi -->
      <div>
        <div class="mb-2 flex items-center justify-between">
          <div>
            <p class="field-label"><span data-edu-hide<?= $isEdu ? ' class="hidden"' : '' ?>>Posisi</span><span data-edu-only<?= $isEdu ? '' : ' class="hidden"' ?>>Periode studi</span> <span class="text-danger" aria-hidden="true">*</span></p>
            <p class="field-hint"><span data-edu-hide<?= $isEdu ? ' class="hidden"' : '' ?>>Satu organisasi dapat memuat beberapa posisi (promosi).</span><span data-edu-only<?= $isEdu ? '' : ' class="hidden"' ?>>Tanggal mulai dan selesai studi. Tidak perlu jabatan.</span></p>
          </div>
          <button type="button" class="btn-secondary btn-sm<?= $isEdu ? ' hidden' : '' ?>" data-edu-hide id="add-position"><?= icon('plus') ?><span>Tambah posisi</span></button>
        </div>
        <?php if ($m = $err('positions')): ?><p role="alert" class="field-error mb-2"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($m) ?></span></p><?php endif; ?>
        <div class="flex flex-col gap-3" id="positions" data-next="<?= count($item['positions']) ?>">
          <?php
          $lastStart = ''; $latestIdx = -1;
          foreach ($item['positions'] as $i => $p) { if ($p['start_date'] !== '' && $p['start_date'] >= $lastStart) { $lastStart = $p['start_date']; $latestIdx = $i; } }
          foreach ($item['positions'] as $i => $p) { $renderPosition($i, $p, $item['is_current'] && $i === $latestIdx); }
          ?>
        </div>
        <template id="tpl-position"><?php $renderPosition('__i__', JourneyService::blankPosition(), false); ?></template>
      </div>

      <!-- Konten dua bahasa -->
      <div>
        <div class="mb-3 flex items-center justify-between">
          <div role="tablist" aria-label="Bahasa konten" class="inline-flex overflow-hidden rounded border border-border">
            <?php $first = true; foreach ($LOCALES as $lk => $ll): ?>
              <button type="button" role="tab" id="tab-<?= e($lk) ?>" aria-controls="panel-<?= e($lk) ?>" aria-selected="<?= $first ? 'true' : 'false' ?>" tabindex="<?= $first ? '0' : '-1' ?>" data-lang-tab="<?= e($lk) ?>" class="px-4 py-2 text-label-md font-label text-text-secondary aria-selected:bg-primary aria-selected:text-on-primary"><?= e($ll) ?></button>
            <?php $first = false; endforeach; ?>
          </div>
        </div>
        <?php $first = true; foreach ($LOCALES as $lk => $ll):
            $tr = $item['translations'][$lk]; ?>
          <div role="tabpanel" id="panel-<?= e($lk) ?>" aria-labelledby="tab-<?= e($lk) ?>" data-lang-panel="<?= e($lk) ?>" class="<?= $first ? '' : 'hidden' ?> flex flex-col gap-4">
            <div data-edu-only<?= $isEdu ? '' : ' class="hidden"' ?>><?php component('field', ['name' => "tr[$lk][degree_or_major]", 'label' => 'Jurusan / gelar', 'value' => $tr['degree_or_major'], 'error' => $err("translations.$lk.degree_or_major"), 'hint' => 'Mis. Teknik Informatika, S.Kom, IPK 3.49/4.00', 'attrs' => ['maxlength' => '255']]); ?></div>
            <?php component('field', ['name' => "tr[$lk][summary]", 'label' => 'Deskripsi singkat', 'type' => 'textarea', 'rows' => 3, 'value' => $tr['summary'], 'error' => $err("translations.$lk.summary"), 'hint' => 'Maksimal 160 karakter.', 'attrs' => ['maxlength' => '160']]); ?>
            <div>
              <div class="mb-2 flex items-center justify-between">
                <div><p class="field-label">Pencapaian</p><p class="field-hint">Mulai dengan kata kerja, sertakan angka bila ada.</p></div>
                <button type="button" class="btn-secondary btn-sm" data-add-highlight="<?= e($lk) ?>"><?= icon('plus') ?><span>Tambah pencapaian</span></button>
              </div>
              <?php if ($m = $err("translations.$lk.highlights")): ?><p role="alert" class="field-error mb-2"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($m) ?></span></p><?php endif; ?>
              <div class="flex flex-col gap-2" data-highlights="<?= e($lk) ?>">
                <?php foreach ($tr['highlights'] as $hi => $hv) { $renderHighlight($lk, $hi, $hv, $err("translations.$lk.highlights.$hi")); } ?>
              </div>
              <template data-tpl-highlight="<?= e($lk) ?>"><?php $renderHighlight($lk, '__i__', '', null); ?></template>
            </div>
          </div>
        <?php $first = false; endforeach; ?>
      </div>

      <!-- Teknologi -->
      <div data-edu-hide<?= $isEdu ? ' class="hidden"' : '' ?>>
        <p class="field-label">Teknologi</p>
        <?php if ($pickerError): ?><p class="field-hint"><?= e($pickerError) ?></p>
        <?php elseif (!$techs): ?><p class="field-hint">Belum ada teknologi. Teknologi dikelola di layar Teknologi.</p>
        <?php else: ?>
          <input type="search" class="input mb-2" placeholder="Cari teknologi…" aria-label="Cari teknologi" data-pick-filter="tech" autocomplete="off">
          <div class="max-h-44 overflow-y-auto rounded border border-border p-2" data-pick-list="tech">
            <?php foreach ($techs as $t): ?>
              <label class="flex items-center gap-2 px-1 py-1 text-body-sm" data-pick-item="<?= e(mb_strtolower($t['name'])) ?>">
                <input type="checkbox" name="technology_ids[]" value="<?= e($t['id']) ?>"<?= in_array($t['id'], $item['technology_ids'], true) ? ' checked' : '' ?>>
                <span><?= e($t['name']) ?></span><span class="text-label-sm text-text-secondary"><?= e($t['category']) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if ($m = $err('technology_ids')): ?><p role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($m) ?></span></p><?php endif; ?>
      </div>

      <!-- Project terkait -->
      <div data-edu-hide<?= $isEdu ? ' class="hidden"' : '' ?>>
        <p class="field-label">Project terkait</p>
        <?php if (!$projects): ?><p class="field-hint">Belum ada project.</p>
        <?php else: ?>
          <input type="search" class="input mb-2" placeholder="Cari project…" aria-label="Cari project" data-pick-filter="proj" autocomplete="off">
          <div class="max-h-44 overflow-y-auto rounded border border-border p-2" data-pick-list="proj">
            <?php foreach ($projects as $pr): ?>
              <label class="flex items-center gap-2 px-1 py-1 text-body-sm" data-pick-item="<?= e(mb_strtolower($pr['name'])) ?>">
                <input type="checkbox" name="project_ids[]" value="<?= e($pr['id']) ?>"<?= in_array($pr['id'], $item['project_ids'], true) ? ' checked' : '' ?>>
                <span><?= e($pr['name']) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if ($m = $err('project_ids')): ?><p role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($m) ?></span></p><?php endif; ?>
      </div>

      <label class="flex items-center gap-2 text-body-sm">
        <input type="checkbox" name="visible" value="1"<?= $item['visible'] ? ' checked' : '' ?>>
        <span>Tampilkan di portfolio</span>
      </label>

      <?php
      // Kesalahan API yang tidak punya field di form ini tetap harus terlihat.
      $leftover = array_diff_key($errors, $consumed);
      if ($leftover): ?>
        <div role="alert" class="rounded-md border border-danger bg-danger-soft p-3 text-body-sm text-on-danger-soft">
          <p class="font-label">Periksa kembali:</p>
          <ul class="list-disc pl-5"><?php foreach ($leftover as $k => $m): ?><li><code><?= e($k) ?></code>: <?= e($m) ?></li><?php endforeach; ?></ul>
        </div>
      <?php endif; ?>

      <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
        <?php if ($editing && $canWrite): ?>
          <button type="button" class="btn-danger" data-confirm-delete data-name="<?= e($item['organization']) ?>" data-form="form-hapus"><?= icon('trash-2') ?><span>Hapus entri</span></button>
        <?php else: ?><span></span><?php endif; ?>
        <div class="flex gap-2">
          <a href="<?= e($listUrl()) ?>" class="btn-ghost">Batal</a>
          <button type="submit" class="btn-primary" id="journey-save"<?= $canWrite ? '' : ' disabled' ?>><?= icon('save') ?><span>Simpan</span></button>
        </div>
      </div>
    </form>

    <?php if ($editing): ?>
      <form method="post" action="<?= e($listUrl()) ?>" id="form-hapus" class="hidden">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="delete">
        <input type="hidden" name="id" value="<?= e($selectedId) ?>">
      </form>
    <?php endif; ?>
  </section>
</div>

<?php component('confirm-delete'); ?>
<script src="<?= e(asset('assets/js/journey.js')) ?>" defer></script>
<?php layout_end();
