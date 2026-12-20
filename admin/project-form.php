<?php
/**
 * Form tambah/ubah project (sub-fase 3d, versi terbatas: kolom lama datawebsite).
 * Tambah: project-form.php   Ubah: project-form.php?id=ID
 * Setiap simpan juga menyinkronkan slug, terjemahan id, kategori, dan teknologi untuk API publik (ProjectRepository::sync).
 */
require __DIR__ . '/../app/bootstrap.php';
Auth::require();
Csrf::enforce();
require __DIR__ . '/_layout.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
if ($id !== null && $id < 1) { admin_fail(404, 'Project tidak ditemukan', 'Alamat project ini tidak valid.'); }

$project = null;
try {
    if ($id !== null) {
        $project = ProjectRepository::find($id);
        if (!$project) { admin_fail(404, 'Project tidak ditemukan', 'Project ini tidak ada atau sudah dihapus.'); }
    }
} catch (Throwable $e) {
    error_log('project-form.php: ' . $e->getMessage());
    admin_fail(500, 'Database tidak dapat dibaca', 'Muat ulang halaman. Jika masih gagal, periksa koneksi database.');
}

// Nilai awal form
$form = $project ? [
    'app' => stored_text($project['app']), 'author' => split_list($project['author']),
    'link' => stored_text($project['link']), 'github_url' => stored_text($project['github_url']),
    'flow' => stored_text($project['flow']),
    'jenis' => split_list($project['jenis']), 'tools' => split_list($project['tools']),
    'visibility' => $project['status'] === '1' ? 'public' : 'private',
] : [
    'app' => '', 'author' => [], 'link' => '', 'github_url' => '', 'flow' => '',
    'jenis' => [], 'tools' => [], 'visibility' => 'public',
];
// Isi case study (terjemahan id): ringkasan, peran, latar belakang, pendekatan, poin peran, pelajaran, metrik
$form += $project ? ProjectRepository::content($id) : ['summary' => '', 'role' => '', 'problem' => '', 'solution' => '', 'role_points' => '', 'lessons' => '', 'metrics' => []];
$errors = [];
$removeIds = [];

/** Normalisasi $_FILES['galleries'] (multi) menjadi daftar entri tunggal; abaikan slot kosong. */
function pf_files(string $key): array
{
    $f = $_FILES[$key] ?? null;
    if (!$f || !is_array($f['name'])) { return []; }
    $out = [];
    foreach ($f['name'] as $i => $name) {
        if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { continue; }
        $out[] = ['name' => (string) $name, 'tmp_name' => (string) $f['tmp_name'][$i], 'size' => (int) $f['size'][$i], 'error' => (int) $f['error'][$i]];
    }
    return $out;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $in = $_POST;
    [$errors, $clean] = ProjectValidator::validate($in);
    $form = array_merge($form, [
        'app' => (string) ($in['app'] ?? ''), 'author' => split_list($clean['author']), 'link' => (string) ($in['link'] ?? ''),
        'github_url' => (string) ($in['github_url'] ?? ''), 'flow' => (string) ($in['flow'] ?? ''),
        'summary' => $clean['content']['summary'], 'role' => $clean['content']['role'], 'problem' => (string) ($in['problem'] ?? ''), 'solution' => (string) ($in['solution'] ?? ($in['deskripsi'] ?? '')),
        'role_points' => (string) ($in['role_points'] ?? ''), 'lessons' => (string) ($in['lessons'] ?? ''), 'metrics' => $clean['content']['metrics'],
        'jenis' => array_values(array_filter((array) ($in['jenis'] ?? []), 'is_string')), 'tools' => split_list($clean['tools']),
        'visibility' => ($in['visibility'] ?? 'public') === 'private' ? 'private' : 'public',
    ]);
    $removeIds = array_map('intval', (array) ($in['remove_gallery'] ?? []));

    $cover = null;
    if (isset($_FILES['cover']) && !is_array($_FILES['cover']['name']) && $_FILES['cover']['error'] !== UPLOAD_ERR_NO_FILE) {
        $cover = ['name' => (string) $_FILES['cover']['name'], 'tmp_name' => (string) $_FILES['cover']['tmp_name'], 'size' => (int) $_FILES['cover']['size'], 'error' => (int) $_FILES['cover']['error']];
        if ($msg = S3Storage::validateImage($cover['tmp_name'], $cover['name'], $cover['size'], $cover['error'])) {
            $errors['cover'] = $msg; $cover = null;
        }
    }
    if (!$project && !$cover && !isset($errors['cover'])) { $errors['cover'] = 'Cover wajib diunggah.'; }

    $galleries = pf_files('galleries');
    if (count($galleries) > 10) { $errors['galleries'] = 'Maksimal 10 gambar galeri per simpan.'; }
    else {
        foreach ($galleries as $gf) {
            if ($msg = S3Storage::validateImage($gf['tmp_name'], $gf['name'], $gf['size'], $gf['error'])) { $errors['galleries'] = $msg; break; }
        }
    }

    if (!$errors) {
        try {
            $res = ProjectRepository::save($id, $clean, $cover, $galleries, $removeIds, (int) ($_SESSION['id'] ?? 0));
            flash($res['changed'] || !$project ? 'success' : 'info', !$project ? 'Project ditambahkan.' : ($res['changed'] ? 'Perubahan disimpan.' : 'Tidak ada perubahan.'));
            if (!empty($res['created'])) {
                flash('info', 'Teknologi baru otomatis ditambahkan ke menu Teknologi & Skill: ' . implode(', ', $res['created']) . '. Letakkan ke kategorinya di sana (seret-dan-lepas) agar tampil di Skills.');
            }
            redirect('admin/projects');
        } catch (Throwable $e) {
            error_log('project-form.php save: ' . $e->getMessage());
            $errors['_form'] = 'Gagal menyimpan. Tidak ada perubahan yang tersimpan. Coba lagi.';
        }
    }
}

$coverUrl = $project ? S3Storage::presignedUrl($project['gambar']) : '';
$isEdit = $project !== null;
$title = $isEdit ? 'Ubah project' : 'Tambah project';

layout_begin([
    'title'       => $title,
    'subtitle'    => $isEdit ? stored_text($project['app']) : 'Isi data project lalu simpan',
    'active'      => 'projects',
    'fab'         => ['label' => 'Simpan', 'icon' => 'check', 'form' => 'project-form'],
    'breadcrumbs' => [['label' => 'Project', 'href' => url('admin/projects')], ['label' => $title]],
    'actions'     => function () {
        component('button', ['label' => 'Batal', 'variant' => 'secondary', 'href' => url('admin/projects')]);
        component('button', ['label' => 'Simpan', 'variant' => 'primary', 'icon' => 'check', 'type' => 'submit', 'attrs' => ['form' => 'project-form']]);
    },
]);
?>
<?php if (!empty($errors)): ?>
  <div role="alert" class="mb-5 rounded-md border border-danger bg-danger-soft p-4 text-body-sm text-on-danger-soft">
    <p class="font-label"><?= e($errors['_form'] ?? 'Periksa kembali isian yang ditandai.') ?></p>
    <?php if (count(array_diff_key($errors, ['_form' => 1])) > 0): ?>
      <ul class="mt-1 list-disc pl-5"><?php foreach (array_diff_key($errors, ['_form' => 1]) as $k => $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
  </div>
<?php endif; ?>

<form id="project-form" method="post" enctype="multipart/form-data" novalidate class="grid grid-cols-1 gap-5 xl:grid-cols-12"
      data-max-bytes="<?= (int) S3Storage::MAX_BYTES ?>">
  <?= csrf_field() ?>

  <div class="flex flex-col gap-5 xl:col-span-8">

    <section class="card flex flex-col gap-4 p-5" aria-labelledby="s-basic">
      <h2 id="s-basic" class="font-headline text-title-md text-text-primary">1. Info dasar</h2>
      <?php component('field', ['name' => 'app', 'label' => 'Nama project', 'value' => $form['app'], 'required' => true, 'error' => $errors['app'] ?? null, 'attrs' => ['maxlength' => 100, 'data-preview' => 'title']]); ?>
      <?php component('tag-input', ['name' => 'author', 'label' => 'Kolaborator / pembuat', 'values' => $form['author'], 'suggestions' => ProjectRepository::collaboratorOptions(), 'required' => true, 'maxChars' => 100, 'preview' => 'author', 'placeholder' => 'Ketik nama lalu Enter, atau pilih dari daftar', 'hint' => 'Pilih dari kolaborator sebelumnya atau ketik nama baru, lalu Enter.', 'error' => $errors['author'] ?? null]); ?>
      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <?php component('field', ['name' => 'link', 'label' => 'Link demo / project', 'type' => 'url', 'value' => $form['link'], 'required' => true, 'placeholder' => 'https://', 'error' => $errors['link'] ?? null, 'attrs' => ['maxlength' => 250, 'data-check' => 'link']]); ?>
        <?php component('field', ['name' => 'github_url', 'label' => 'GitHub (opsional)', 'type' => 'url', 'value' => $form['github_url'], 'placeholder' => 'https://github.com/…', 'error' => $errors['github_url'] ?? null, 'attrs' => ['maxlength' => 255]]); ?>
      </div>
      <fieldset class="flex flex-col gap-2">
        <legend class="field-label">Kategori <span class="text-danger" aria-hidden="true">*</span></legend>
        <div class="flex flex-wrap gap-2" id="cat-group">
          <?php foreach (ProjectRepository::CATEGORIES as $cat): $on = in_array($cat, $form['jenis'], true); ?>
            <label class="inline-flex cursor-pointer items-center gap-2 rounded-full border border-border bg-background px-3 py-1 text-body-sm text-text-primary has-[:checked]:border-primary has-[:checked]:bg-primary-soft">
              <input type="checkbox" name="jenis[]" value="<?= e($cat) ?>" class="rounded border-border text-primary focus:ring-primary"<?= $on ? ' checked' : '' ?>>
              <span><?= e($cat) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <?php if (!empty($errors['jenis'])): ?><p role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($errors['jenis']) ?></span></p><?php endif; ?>
      </fieldset>
    </section>

    <section class="card flex flex-col gap-4 p-5" aria-labelledby="s-desc">
      <div>
        <h2 id="s-desc" class="font-headline text-title-md text-text-primary">2. Cerita project</h2>
        <p class="mt-1 text-body-sm text-text-secondary">Bagian ini tampil di halaman case study. Semua opsional kecuali ringkasan <em>atau</em> pendekatan. Teks Inggris diterjemahkan otomatis saat disimpan; bila gagal, pengunjung melihat versi Indonesia.</p>
      </div>
      <?php component('field', ['name' => 'summary', 'label' => 'Ringkasan (1–2 kalimat)', 'value' => $form['summary'], 'hint' => 'Tampil di kartu project. Maks 160 karakter.', 'error' => $errors['summary'] ?? null, 'attrs' => ['maxlength' => 160, 'data-preview' => 'summary']]); ?>
      <?php component('field', ['name' => 'role', 'label' => 'Peran saya', 'value' => $form['role'], 'placeholder' => 'mis. Full-stack developer, pemimpin tim', 'error' => $errors['role'] ?? null, 'attrs' => ['maxlength' => 255]]); ?>
      <?php component('field', ['name' => 'problem', 'label' => 'Latar belakang / masalah', 'type' => 'textarea', 'rows' => 6, 'value' => $form['problem'], 'hint' => 'Kenapa project ini ada? Apa masalah atau kebutuhan awalnya?', 'error' => $errors['problem'] ?? null, 'attrs' => ['data-rte' => '1']]); ?>
      <?php component('field', ['name' => 'solution', 'label' => 'Pendekatan & struktur', 'type' => 'textarea', 'rows' => 8, 'value' => $form['solution'], 'hint' => 'Bagaimana disusun dan kenapa begitu. Keputusan desain penting dan alasannya.', 'error' => $errors['solution'] ?? null, 'attrs' => ['data-rte' => '1']]); ?>
      <?php component('field', ['name' => 'flow', 'label' => 'Alur / arsitektur', 'type' => 'textarea', 'rows' => 6, 'value' => $form['flow'], 'hint' => 'Alur kerja atau arsitektur sistem. Toolbar: tebal, miring, daftar, judul, tautan. Format lain dan atribut berbahaya dibuang otomatis saat disimpan.', 'error' => $errors['flow'] ?? null, 'attrs' => ['data-rte' => '1']]); ?>
      <?php component('field', ['name' => 'role_points', 'label' => 'Peran & kontribusi', 'type' => 'textarea', 'rows' => 6, 'value' => $form['role_points'], 'hint' => 'Poin-poin yang kamu kerjakan sendiri.', 'error' => $errors['role_points'] ?? null, 'attrs' => ['data-rte' => '1']]); ?>
      <?php component('field', ['name' => 'lessons', 'label' => 'Pelajaran', 'type' => 'textarea', 'rows' => 6, 'value' => $form['lessons'], 'hint' => 'Apa yang dipelajari, apa yang akan dilakukan berbeda.', 'error' => $errors['lessons'] ?? null, 'attrs' => ['data-rte' => '1']]); ?>

      <fieldset class="flex flex-col gap-2" id="metrics-box" data-max="<?= (int) ProjectValidator::MAX_METRICS ?>">
        <legend class="field-label">Hasil / metrik (opsional)</legend>
        <p class="field-hint">Angka yang menunjukkan hasil, mis. <em>40%</em> untuk waktu input data turun. Maks <?= (int) ProjectValidator::MAX_METRICS ?>.</p>
        <div id="metrics-rows" class="flex flex-col gap-2">
          <?php foreach ($form['metrics'] as $i => $m): ?>
            <div class="flex gap-2" data-metric>
              <input type="text" name="metrics[<?= (int) $i ?>][value]" value="<?= e($m['value']) ?>" maxlength="50" placeholder="Nilai (40%)" aria-label="Nilai metrik" class="input w-32">
              <input type="text" name="metrics[<?= (int) $i ?>][label]" value="<?= e($m['label']) ?>" maxlength="255" placeholder="Keterangan" aria-label="Keterangan metrik" class="input flex-1">
              <button type="button" class="btn-ghost btn-sm" data-metric-remove aria-label="Hapus metrik">Hapus</button>
            </div>
          <?php endforeach; ?>
        </div>
        <div><button type="button" id="metric-add" class="btn-secondary btn-sm">Tambah metrik</button></div>
        <?php if (!empty($errors['metrics'])): ?><p role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($errors['metrics']) ?></span></p><?php endif; ?>
      </fieldset>
    </section>

    <section class="card flex flex-col gap-4 p-5" aria-labelledby="s-media">
      <h2 id="s-media" class="font-headline text-title-md text-text-primary">3. Media</h2>
      <div class="flex flex-col gap-1">
        <label for="f-cover" class="field-label">Cover<?= $isEdit ? '' : ' <span class="text-danger" aria-hidden="true">*</span>' ?></label>
        <input id="f-cover" type="file" name="cover" accept="image/jpeg,image/png,image/webp" class="input" data-preview="cover"<?= !empty($errors['cover']) ? ' aria-invalid="true"' : '' ?>>
        <?php if (!empty($errors['cover'])): ?><p role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($errors['cover']) ?></span></p>
        <?php else: ?><p class="field-hint">JPG, PNG, atau WebP. Maks 2 MB.<?= $isEdit ? ' Kosongkan untuk mempertahankan cover saat ini.' : '' ?></p><?php endif; ?>
      </div>

      <div class="flex flex-col gap-1">
        <label for="f-galleries" class="field-label">Tambah screenshot / galeri</label>
        <input id="f-galleries" type="file" name="galleries[]" multiple data-max-files="10" accept="image/jpeg,image/png,image/webp" class="input"<?= !empty($errors['galleries']) ? ' aria-invalid="true"' : '' ?>>
        <?php if (!empty($errors['galleries'])): ?><p role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($errors['galleries']) ?></span></p>
        <?php else: ?><p class="field-hint">Maks 10 gambar sekali simpan, masing-masing maks 2 MB.</p><?php endif; ?>
      </div>

      <?php if ($isEdit && $project['galleries']): ?>
        <fieldset class="flex flex-col gap-2">
          <legend class="field-label">Galeri saat ini <span class="text-label-sm font-normal text-text-secondary">(centang untuk menghapus saat disimpan)</span></legend>
          <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <?php foreach ($project['galleries'] as $g): $gu = S3Storage::presignedUrl($g['file']); ?>
              <label class="relative block cursor-pointer overflow-hidden rounded border border-border has-[:checked]:border-danger has-[:checked]:opacity-50">
                <?php if ($gu): ?><img src="<?= e($gu) ?>" alt="Galeri <?= (int) $g['id'] ?>" loading="lazy" class="aspect-[4/3] w-full object-cover"><?php else: ?><span class="flex aspect-[4/3] items-center justify-center bg-surface text-label-sm text-text-secondary">Tidak tersedia</span><?php endif; ?>
                <input type="checkbox" name="remove_gallery[]" value="<?= (int) $g['id'] ?>" class="absolute left-2 top-2 rounded border-border text-danger focus:ring-danger"<?= in_array((int) $g['id'], $removeIds, true) ? ' checked' : '' ?>>
                <span class="sr-only">Hapus galeri <?= (int) $g['id'] ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </fieldset>
      <?php endif; ?>
    </section>

    <section class="card flex flex-col gap-4 p-5" aria-labelledby="s-tech">
      <h2 id="s-tech" class="font-headline text-title-md text-text-primary">4. Teknologi</h2>
      <?php component('tag-input', ['name' => 'tools', 'label' => 'Teknologi', 'values' => $form['tools'], 'suggestions' => ProjectRepository::technologyOptions(), 'maxChars' => 100, 'preview' => 'tools', 'placeholder' => 'Ketik teknologi lalu Enter, atau pilih dari daftar', 'hint' => 'Teknologi baru otomatis masuk ke menu Teknologi & Skill saat project disimpan.', 'error' => $errors['tools'] ?? null]); ?>
    </section>

    <section class="card flex flex-col gap-3 p-5" aria-labelledby="s-pub">
      <h2 id="s-pub" class="font-headline text-title-md text-text-primary">5. Publikasi</h2>
      <fieldset class="flex flex-col gap-2">
        <legend class="sr-only">Visibilitas</legend>
        <label class="flex items-start gap-2 text-body-sm"><input type="radio" name="visibility" value="public" class="mt-0.5 text-primary focus:ring-primary"<?= $form['visibility'] === 'public' ? ' checked' : '' ?> data-preview="visibility"><span><strong class="font-label">Publik</strong>: tampil di Ideghonam dan API.</span></label>
        <label class="flex items-start gap-2 text-body-sm"><input type="radio" name="visibility" value="private" class="mt-0.5 text-primary focus:ring-primary"<?= $form['visibility'] === 'private' ? ' checked' : '' ?> data-preview="visibility"><span><strong class="font-label">Privat</strong>: hanya terlihat di admin.</span></label>
      </fieldset>
      <div class="flex justify-end gap-2.5 pt-2">
        <?php component('button', ['label' => 'Batal', 'variant' => 'secondary', 'href' => url('admin/projects')]); ?>
        <?php component('button', ['label' => $isEdit ? 'Simpan perubahan' : 'Simpan project', 'variant' => 'primary', 'icon' => 'check', 'type' => 'submit']); ?>
      </div>
    </section>
  </div>

  <aside class="flex flex-col gap-5 xl:sticky xl:top-20 xl:col-span-4 xl:self-start" aria-label="Pratinjau dan kelengkapan">
    <section class="card flex flex-col gap-4 p-5">
      <h2 class="font-headline text-title-md text-text-primary">Pratinjau</h2>
      <article class="flex flex-col overflow-hidden rounded-md border border-border bg-background">
        <div class="relative aspect-[16/10] overflow-hidden border-b border-border bg-surface">
          <img id="pv-cover" src="<?= e($coverUrl) ?>" alt="" class="h-full w-full object-cover<?= $coverUrl ? '' : ' hidden' ?>">
          <span id="pv-cover-empty" class="absolute inset-0 flex items-center justify-center text-label-sm text-text-secondary<?= $coverUrl ? ' hidden' : '' ?>">Belum ada cover</span>
          <span id="pv-vis" class="absolute left-2.5 top-2.5 badge-success">Publik</span>
        </div>
        <div class="flex flex-col gap-2 p-4">
          <h3 id="pv-title" class="font-title text-title-sm text-text-primary">Nama project</h3>
          <p id="pv-author" class="text-body-sm text-text-secondary"></p>
          <p id="pv-summary" class="line-clamp-3 text-body-sm text-text-secondary"></p>
          <div id="pv-tools" class="flex flex-wrap gap-1 pt-1"></div>
          <div class="mt-1 border-t border-border pt-2.5 text-label-sm text-text-secondary" id="pv-cats"></div>
        </div>
      </article>
    </section>

    <section class="card flex flex-col gap-3 p-5">
      <div class="flex items-center justify-between">
        <h2 class="font-headline text-title-sm text-text-primary">Kelengkapan</h2>
        <span id="ck-pct" class="text-label-sm font-label tabular-nums text-text-primary">0% lengkap</span>
      </div>
      <div class="h-2 w-full overflow-hidden rounded-full border border-border bg-surface"><div id="ck-bar" class="h-full rounded-full bg-primary" style="width:0%"></div></div>
      <ul id="ck-list" class="flex flex-col gap-2 pt-1 text-body-sm"></ul>
    </section>
  </aside>
</form>
<script src="<?= e(asset('assets/js/tag-input.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/rich-text.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/project-metrics.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/project-form.js')) ?>" defer data-has-cover="<?= $coverUrl ? '1' : '0' ?>"></script>
<?php layout_end();
