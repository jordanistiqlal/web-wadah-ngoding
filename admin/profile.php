<?php
/**
 * Profil & Hero: satu form (singleton). Tulis langsung ke DB (ProfileService). Statistik dari PublicApi (hanya baca).
 * Foto diunggah ke S3 (ACL public-read -> URL permanen) lalu URL-nya disimpan di DB. CV tidak diisi manual:
 * PDF dirakit dari data terbaru per bahasa (GET /cv). Headline satu field; versi EN diterjemahkan otomatis.
 */
require __DIR__ . '/../app/bootstrap.php';
Auth::require();
Csrf::enforce();

$svc = new ProfileService();
$canWrite = true;

$errors = [];
$item = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        if (!$svc) { throw new ServiceException('config', 'API belum dikonfigurasi.'); }
        if ((string) ($_POST['_action'] ?? '') !== 'save') { throw new ServiceException('notfound', 'Aksi tidak dikenal.', 404); }
        $current = $svc->get();   // foto aktif dibaca dari DB, bukan dari form (tidak bisa dipalsukan lewat POST)
        $item = ProfileService::fromPost($_POST);
        $item['photo_url'] = $current['photo_url'];
        $newPhoto = null;
        $file = $_FILES['photo'] ?? null;
        if (is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ($msg = S3Storage::validateImage((string) $file['tmp_name'], (string) $file['name'], (int) $file['size'], (int) $file['error'])) {
                throw new ServiceException('validation', $msg, 422, ['photo' => $msg]);
            }
            try {
                $newPhoto = S3Storage::putPublicImage((string) $file['tmp_name']);
            } catch (RuntimeException $e) {
                throw new ServiceException('validation', $e->getMessage(), 422, ['photo' => $e->getMessage()]);
            }
            $item['photo_url'] = $newPhoto;
        } elseif (!empty($_POST['remove_photo'])) {
            $item['photo_url'] = '';
        }
        try {
            $svc->save($item);
        } catch (ServiceException $e) {
            if ($newPhoto) { S3Storage::deletePublicUrl($newPhoto); }   // jangan tinggalkan objek yatim
            $item['photo_url'] = $current['photo_url'];
            throw $e;
        }
        if ($current['photo_url'] !== $item['photo_url']) { S3Storage::deletePublicUrl($current['photo_url']); }
        flash('success', 'Profil disimpan.');
        if ($svc->lastTranslation === 'failed') {
            flash('info', 'Headline Inggris belum bisa diterjemahkan otomatis (layanan terjemahan tidak merespons). Sementara situs memakai headline Indonesia; simpan ulang nanti untuk mencoba lagi.');
        }
        redirect('admin/profile');
    } catch (ServiceException $e) {
        $errors = FormErrors::fields($e);
        flash('error', FormErrors::summary($e));
        if ($e->type === 'notfound') { redirect('admin/profile'); }
    }
}

$loadError = null;
$stats = [];
if ($item === null) {
    $item = ProfileService::blank();
    if ($svc) {
        try { $item = $svc->get(); } catch (ServiceException $e) { $loadError = FormErrors::summary($e); }
    }
}
if ($svc) { $stats = $svc->stats(); }

$consumed = [];
$err = static function (string $key) use (&$errors, &$consumed): ?string {
    if (isset($errors[$key])) { $consumed[$key] = true; return $errors[$key]; }
    return null;
};

// platform baku dulu, lalu tautan lain yang sudah ada
$socialKeys = array_keys(ProfileService::SOCIALS);
foreach (array_keys($item['socials']) as $k) { if (!in_array($k, $socialKeys, true)) { $socialKeys[] = $k; } }

require __DIR__ . '/_layout.php';
layout_begin(['title' => 'Profil & Hero', 'subtitle' => 'Identitas dan bagian atas (hero) portfolio', 'active' => 'profile']);
if ($loadError): ?><div role="alert" class="mb-4 rounded-md border border-danger bg-danger-soft p-3.5 text-body-sm text-on-danger-soft"><?= e($loadError) ?></div><?php endif; ?>

<?php if ($stats): ?>
  <section aria-label="Statistik portfolio" class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
    <?php foreach ([
        ['years_experience', 'Tahun pengalaman', 'milestone'],
        ['total_projects', 'Project publik', 'folder-kanban'],
        ['total_technologies', 'Teknologi', 'cpu'],
        ['research_count', 'Riset', 'sparkles'],
    ] as [$sk, $sl, $si]): if (!array_key_exists($sk, $stats)) { continue; } ?>
      <article class="card flex items-center justify-between px-5 py-4">
        <div>
          <p class="font-metric text-headline-md tabular-nums text-text-primary"><?= e($stats[$sk]) ?></p>
          <p class="text-body-sm text-text-secondary"><?= e($sl) ?></p>
        </div>
        <span class="flex h-9 w-9 items-center justify-center rounded-full border border-border bg-amber-soft text-on-amber-soft"><?= icon($si) ?></span>
      </article>
    <?php endforeach; ?>
  </section>
  <p class="-mt-3 mb-6 text-label-sm text-text-secondary">Dihitung otomatis dari project, perjalanan, dan teknologi. Tidak dapat diubah di sini.</p>
<?php endif; ?>

<form method="post" action="<?= e(url('admin/profile')) ?>" class="flex flex-col gap-6" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="_action" value="save">
  <?php if (!$canWrite): ?><p class="rounded-md border border-border bg-surface p-3 text-body-sm text-text-secondary">Penyimpanan dinonaktifkan sampai API tersambung.</p><?php endif; ?>

  <section class="card p-5" aria-labelledby="h-identitas">
    <h2 id="h-identitas" class="mb-4 font-headline text-title-md text-text-primary">Identitas</h2>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <?php component('field', ['name' => 'full_name', 'label' => 'Nama lengkap', 'value' => $item['full_name'], 'error' => $err('full_name'), 'attrs' => ['maxlength' => '150']]); ?>
      <?php component('field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $item['email'], 'error' => $err('email'), 'attrs' => ['maxlength' => '150']]); ?>
      <?php component('field', ['name' => 'availability', 'label' => 'Ketersediaan', 'type' => 'select', 'options' => ProfileService::AVAILABILITY, 'value' => $item['availability'], 'error' => $err('availability')]); ?>
      <div class="sm:col-span-2 flex items-start gap-4">
        <?php if (preg_match('#^https?://#i', $item['photo_url'])): ?>
          <img src="<?= e($item['photo_url']) ?>" alt="Foto profil saat ini" referrerpolicy="no-referrer" loading="lazy" class="h-16 w-16 shrink-0 rounded-full border border-border bg-surface object-cover">
        <?php endif; ?>
        <div class="flex min-w-0 flex-1 flex-col gap-1">
          <label for="f-photo" class="field-label">Foto profil</label>
          <input id="f-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-max-bytes="<?= (int) S3Storage::MAX_BYTES ?>" class="input"<?= $err('photo') ? ' aria-invalid="true"' : '' ?>>
          <?php if (isset($errors['photo'])): ?><p role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($errors['photo']) ?></span></p>
          <?php else: ?><p class="field-hint">JPG, PNG, atau WebP, maksimal 2 MB. Disimpan di S3 dengan URL permanen.</p><?php endif; ?>
          <?php if ($item['photo_url'] !== ''): ?>
            <label class="mt-1 flex items-center gap-2 text-body-sm text-text-secondary"><input type="checkbox" name="remove_photo" value="1"> Hapus foto</label>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <p class="field-hint mt-2">CV tidak perlu diunggah: tombol "Unduh CV" di portfolio merakit PDF dari data terbaru (profil, perjalanan, keahlian, bahasa, sertifikat) sesuai bahasa pengunjung.</p>
  </section>

  <section class="card flex flex-col gap-4 p-5" aria-labelledby="h-headline">
    <h2 id="h-headline" class="font-headline text-title-md text-text-primary">Headline</h2>
    <?php component('field', ['name' => 'headline', 'label' => 'Headline (Indonesia)', 'value' => $item['headline'], 'error' => $err('headline') ?? $err('translations.id.headline'), 'hint' => 'Maksimal 160 karakter. Versi Inggris diterjemahkan otomatis saat disimpan.', 'attrs' => ['maxlength' => '160']]); ?>
    <div class="flex flex-col gap-1">
      <span class="field-label">Terjemahan Inggris (otomatis)</span>
      <p class="rounded-md border border-border bg-surface px-3 py-2 text-body-md text-text-secondary"><?= $item['headline_en'] !== '' ? e($item['headline_en']) : '<span class="italic">Belum ada. Muncul setelah disimpan.</span>' ?></p>
    </div>
  </section>

  <section class="grid grid-cols-1 gap-6 lg:grid-cols-2" aria-label="Ringkasan dua bahasa">
    <?php foreach (['id' => 'Indonesia', 'en' => 'English'] as $loc => $ll): ?>
      <div class="card flex flex-col gap-4 p-5">
        <div class="flex items-center justify-between">
          <h2 class="font-headline text-title-md text-text-primary">Ringkasan <?= e($ll) ?></h2>
          <span class="<?= e($item["summary_$loc"] !== '' ? 'badge-success' : 'badge-neutral') ?>"><?= e(strtoupper($loc)) ?> <?= $item["summary_$loc"] !== '' ? '✓' : '—' ?></span>
        </div>
        <?php component('field', ['name' => "summary_$loc", 'label' => 'Ringkasan', 'type' => 'textarea', 'rows' => 6, 'value' => $item["summary_$loc"], 'error' => $err("translations.$loc.summary"), 'hint' => 'Maksimal 1000 karakter.', 'attrs' => ['maxlength' => '1000']]); ?>
      </div>
    <?php endforeach; ?>
  </section>

  <section class="card p-5" aria-labelledby="h-sosial">
    <h2 id="h-sosial" class="mb-4 font-headline text-title-md text-text-primary">Tautan sosial</h2>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <?php foreach ($socialKeys as $k): ?>
        <?php component('field', ['name' => "socials[$k]", 'label' => ProfileService::SOCIALS[$k] ?? $k, 'type' => 'url', 'value' => $item['socials'][$k] ?? '', 'error' => $err("socials.$k"), 'placeholder' => 'https://', 'attrs' => ['maxlength' => '500']]); ?>
      <?php endforeach; ?>
    </div>
    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
      <?php component('field', ['name' => 'social_extra_key', 'label' => 'Tautan lain: nama', 'placeholder' => 'mis. medium', 'hint' => 'Huruf kecil, angka, - atau _.', 'attrs' => ['maxlength' => '30']]); ?>
      <div class="sm:col-span-2"><?php component('field', ['name' => 'social_extra_url', 'label' => 'Tautan lain: URL', 'type' => 'url', 'placeholder' => 'https://', 'attrs' => ['maxlength' => '500']]); ?></div>
    </div>
    <p class="field-hint mt-2">Kosongkan kolom untuk menghapus tautan.</p>
  </section>

  <?php if ($left = array_diff_key($errors, $consumed)): ?>
    <div role="alert" class="rounded-md border border-danger bg-danger-soft p-3 text-body-sm text-on-danger-soft">
      <p class="font-label">Periksa kembali:</p>
      <ul class="list-disc pl-5"><?php foreach ($left as $k => $m): ?><li><code><?= e($k) ?></code>: <?= e($m) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <div class="flex justify-end gap-2">
    <a href="<?= e(url('admin/profile')) ?>" class="btn-ghost">Batal</a>
    <button type="submit" class="btn-primary"<?= $canWrite ? '' : ' disabled' ?>><?= icon('save') ?><span>Simpan</span></button>
  </div>
</form>
<?php layout_end();
