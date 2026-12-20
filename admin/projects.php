<?php
require __DIR__ . '/../app/bootstrap.php';
Auth::require();
Csrf::enforce();

// ---- Aksi POST (bulk + hapus satu): PRG -> flash -> redirect, query filter dipertahankan
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['_action'] ?? '');
    $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
    $back = 'admin/projects' . (($qs = (string) ($_POST['_qs'] ?? '')) !== '' && preg_match('/^[A-Za-z0-9_=&%+.\-]*$/', $qs) ? '?' . $qs : '');
    try {
        if (!$ids) {
            flash('error', 'Pilih minimal satu project.');
        } elseif ($action === 'public' || $action === 'private') {
            $n = ProjectRepository::setVisibility($ids, $action === 'public');
            flash('success', $n . ' project diubah menjadi ' . ($action === 'public' ? 'publik' : 'privat') . '.');
        } elseif ($action === 'delete') {
            $n = ProjectRepository::delete($ids);
            flash('success', $n . ' project dihapus.');
        } else {
            flash('error', 'Aksi tidak dikenal.');
        }
    } catch (Throwable $e) {
        error_log('projects.php: ' . $e->getMessage());
        flash('error', 'Gagal memproses permintaan. Tidak ada perubahan yang disimpan.');
    }
    redirect($back);
}

// ---- Filter dari query string
$f = [
    'q'           => trim((string) ($_GET['q'] ?? '')),
    'kategori'    => (string) ($_GET['kategori'] ?? ''),
    'visibilitas' => (string) ($_GET['visibilitas'] ?? ''),
    'tahun'       => (int) ($_GET['tahun'] ?? 0),
    'sort'        => (string) ($_GET['sort'] ?? 'terbaru'),
    'per'         => (int) ($_GET['per'] ?? 10),
    'page'        => (int) ($_GET['page'] ?? 1),
];
$dbError = null;
try {
    $counts = ProjectRepository::counts();
    $years  = ProjectRepository::years();
    $res    = ProjectRepository::list($f);
} catch (Throwable $e) {
    error_log('projects.php: ' . $e->getMessage());
    $dbError = 'Database tidak dapat dibaca.';
    $counts = ['total' => 0, 'public' => 0, 'private' => 0]; $years = []; $res = ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'per' => 10];
}
$filtered = $f['q'] !== '' || $f['kategori'] !== '' || $f['visibilitas'] !== '' || $f['tahun'] > 0;

/** Bangun URL halaman ini dengan parameter filter saat ini + override. */
function pj_url(array $override = []): string
{
    global $f;
    $p = array_merge(['q' => $f['q'], 'kategori' => $f['kategori'], 'visibilitas' => $f['visibilitas'], 'tahun' => $f['tahun'] ?: '', 'sort' => $f['sort'], 'per' => $f['per'], 'page' => $f['page']], $override);
    $p = array_filter($p, static fn ($v) => $v !== '' && $v !== null && $v !== 0);
    if (($p['sort'] ?? '') === 'terbaru') { unset($p['sort']); }
    if (($p['per'] ?? 0) === 10) { unset($p['per']); }
    if (($p['page'] ?? 0) === 1) { unset($p['page']); }
    return url('admin/projects') . ($p ? '?' . http_build_query($p) : '');
}

require __DIR__ . '/_layout.php';
layout_begin([
    'title'    => 'Project',
    'subtitle' => 'Kelola semua project di Ideghonam',
    'active'   => 'projects',
    'fab'      => ['label' => 'Tambah', 'icon' => 'plus', 'href' => url('admin/project-form')],
    'actions'  => function () {
        component('button', ['label' => 'Lihat galeri publik', 'variant' => 'secondary', 'href' => url(''), 'attrs' => ['target' => '_blank', 'rel' => 'noopener']]);
        component('button', ['label' => 'Tambah project', 'variant' => 'primary', 'icon' => 'plus', 'href' => url('admin/project-form')]);
    },
]);

$none = '<span class="text-text-secondary">-<span class="sr-only">Kosong</span></span>';
$qs = http_build_query(array_filter(['q' => $f['q'], 'kategori' => $f['kategori'], 'visibilitas' => $f['visibilitas'], 'tahun' => $f['tahun'] ?: '', 'sort' => $f['sort'] !== 'terbaru' ? $f['sort'] : '', 'per' => $f['per'] !== 10 ? $f['per'] : '', 'page' => $f['page'] > 1 ? $f['page'] : ''], static fn ($v) => $v !== ''));
?>
<?php if ($dbError): ?>
  <div role="alert" class="mb-4 rounded-md border border-danger bg-danger-soft p-3.5 text-body-sm text-on-danger-soft"><?= e($dbError) ?></div>
<?php endif; ?>

<!-- Ringkasan: total memimpin, publik + privat adalah rinciannya -->
<?php component('stat-strip', ['label' => 'Ringkasan project', 'items' => [
    ['label' => 'Total project', 'value' => $counts['total'],   'id' => 'stat-total'],
    ['label' => 'Publik',        'value' => $counts['public'],  'id' => 'stat-public'],
    ['label' => 'Privat',        'value' => $counts['private'], 'id' => 'stat-private'],
]]); ?>

<!-- Toolbar pencarian + filter -->
<form method="get" action="<?= e(url('admin/projects')) ?>" class="card mb-4 flex flex-wrap items-end gap-3 p-4" role="search" aria-label="Cari dan filter project">
  <label class="relative min-w-[220px] flex-1">
    <span class="sr-only">Cari nama, kolaborator, atau teknologi</span>
    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"><?= icon('search') ?></span>
    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Cari nama, kolaborator, atau teknologi…" class="input pl-10" autocomplete="off">
  </label>
  <label class="flex flex-col gap-1"><span class="field-hint">Kategori</span>
    <select name="kategori" class="input w-auto" data-autosubmit>
      <option value="">Semua</option>
      <?php foreach (ProjectRepository::CATEGORIES as $c): ?><option value="<?= e($c) ?>"<?= $f['kategori'] === $c ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
    </select></label>
  <label class="flex flex-col gap-1"><span class="field-hint">Visibilitas</span>
    <select name="visibilitas" class="input w-auto" data-autosubmit>
      <option value="">Semua</option>
      <option value="public"<?= $f['visibilitas'] === 'public' ? ' selected' : '' ?>>Publik</option>
      <option value="private"<?= $f['visibilitas'] === 'private' ? ' selected' : '' ?>>Privat</option>
    </select></label>
  <label class="flex flex-col gap-1"><span class="field-hint">Tahun</span>
    <select name="tahun" class="input w-auto" data-autosubmit>
      <option value="">Semua</option>
      <?php foreach ($years as $y): ?><option value="<?= e($y) ?>"<?= $f['tahun'] === $y ? ' selected' : '' ?>><?= e($y) ?></option><?php endforeach; ?>
    </select></label>
  <label class="flex flex-col gap-1"><span class="field-hint">Urutkan</span>
    <select name="sort" class="input w-auto" data-autosubmit>
      <option value="terbaru"<?= $f['sort'] === 'terbaru' ? ' selected' : '' ?>>Terbaru</option>
      <option value="terlama"<?= $f['sort'] === 'terlama' ? ' selected' : '' ?>>Terlama</option>
      <option value="nama"<?= $f['sort'] === 'nama' ? ' selected' : '' ?>>Nama A–Z</option>
    </select></label>
  <label class="flex flex-col gap-1"><span class="field-hint">Tampilkan</span>
    <select name="per" class="input w-auto" data-autosubmit>
      <?php foreach (ProjectRepository::PER_PAGE as $n): ?><option value="<?= $n ?>"<?= $res['per'] === $n ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
    </select></label>
  <div class="flex items-center gap-2">
    <button type="submit" class="btn-secondary">Terapkan</button>
    <span id="filter-busy" hidden role="status" class="text-label-md text-text-secondary">Memuat…</span>
    <?php if ($filtered): ?><a href="<?= e(url('admin/projects')) ?>" class="btn-ghost">Reset</a><?php endif; ?>
  </div>
</form>

<!-- Bulk aksi (muncul saat ada yang dipilih) -->
<form id="form-bulk" method="post" action="<?= e(url('admin/projects')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="_qs" value="<?= e($qs) ?>">
  <input type="hidden" name="_action" id="bulk-action" value="">
  <div id="bulk-bar" hidden class="mb-4 flex flex-wrap items-center gap-3 rounded-md border border-border bg-primary-soft px-4 py-2.5">
    <span class="text-label-md font-label text-on-primary-soft"><span id="bulk-count">0</span> dipilih</span>
    <button type="button" class="btn-secondary btn-sm" data-bulk-action="public"><?= icon('eye') ?><span>Jadikan publik</span></button>
    <button type="button" class="btn-secondary btn-sm" data-bulk-action="private"><?= icon('lock') ?><span>Jadikan privat</span></button>
    <button type="button" class="btn-danger btn-sm" data-bulk-action="delete" data-confirm-delete data-name="HAPUS" data-form="form-bulk"><?= icon('trash-2') ?><span>Hapus</span></button>
  </div>
</form>

<?php if (!$res['rows']): ?>
  <?php component('empty-state', $filtered
      ? ['title' => 'Tidak ada project yang cocok', 'text' => 'Ubah kata kunci atau reset filter.', 'icon' => 'search', 'actionLabel' => null]
      : ['title' => 'Belum ada project', 'text' => 'Tambahkan project pertama untuk mulai mengisi Ideghonam.', 'icon' => 'folder-kanban', 'actionLabel' => 'Tambah project', 'actionHref' => url('admin/project-form')]); ?>
<?php else: ?>
<div class="card overflow-x-auto max-md:overflow-visible max-md:border-0 max-md:bg-transparent max-md:shadow-none" data-results>
  <table class="w-full min-w-[760px] text-left max-md:block max-md:min-w-0" data-toggle-url="<?= e(url('admin/api/project-toggle')) ?>">
    <caption class="sr-only">Daftar project</caption>
    <thead class="border-b border-border bg-surface text-label-md font-label text-text-secondary max-md:mb-3 max-md:block max-md:rounded-md max-md:border">
      <tr class="max-md:flex max-md:items-center">
        <th scope="col" class="w-10 px-4 py-3 max-md:flex max-md:w-auto max-md:items-center max-md:gap-3"><label class="check-hit"><input type="checkbox" id="select-all" class="rounded border-border text-primary focus:ring-primary" aria-label="Pilih semua di halaman ini"></label><span class="hidden font-label max-md:inline">Pilih semua di halaman ini</span></th>
        <th scope="col" class="px-2 py-3 max-md:hidden">Project</th>
        <th scope="col" class="px-3 py-3 max-md:hidden">Kategori</th>
        <th scope="col" class="px-3 py-3 max-md:hidden">Teknologi</th>
        <th scope="col" class="px-3 py-3 max-md:hidden">Dibuat</th>
                <th scope="col" class="px-3 py-3 max-md:hidden">Visibilitas</th>
        <th scope="col" class="px-3 py-3 text-right max-md:hidden">Aksi</th>
      </tr>
    </thead>
    <tbody class="divide-y divide-border max-md:flex max-md:flex-col max-md:gap-3 max-md:divide-y-0">
    <?php foreach ($res['rows'] as $r):
        $id = (int) $r['id']; $isPublic = (string) $r['status'] === '1';
        $name = stored_text($r['app']); $cats = split_list($r['jenis']); $tools = split_list($r['tools']);
        $thumb = S3Storage::presignedUrl($r['gambar']);
        $ts = $r['tanggal'] ? strtotime((string) $r['tanggal']) : false;
    ?>
      <tr class="hover:bg-surface/60 max-md:relative max-md:block max-md:rounded-md max-md:border max-md:border-border max-md:bg-background max-md:p-4 max-md:shadow-sm" data-row-id="<?= $id ?>">
        <td class="px-4 py-3 max-md:absolute max-md:right-1 max-md:top-1 max-md:p-0"><label class="check-hit"><input type="checkbox" form="form-bulk" name="ids[]" value="<?= $id ?>" class="row-check rounded border-border text-primary focus:ring-primary" aria-label="Pilih <?= e($name) ?>"></label></td>
        <td class="px-2 py-3 max-md:block max-md:p-0 max-md:pr-9">
          <div class="flex items-center gap-3">
            <span class="relative flex h-10 w-14 shrink-0 max-md:h-14 max-md:w-20 items-center justify-center overflow-hidden rounded border border-border bg-surface text-muted">
              <?= icon('image') ?>
              <?php if ($thumb): ?><img src="<?= e($thumb) ?>" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover" data-thumb><?php endif; ?>
            </span>
            <div class="min-w-0">
              <p class="max-w-[260px] truncate max-md:max-w-none font-title text-title-sm text-text-primary" title="<?= e($name) ?>"><?= e($name) ?></p>
              <p class="max-w-[260px] truncate max-md:max-w-none text-body-sm text-text-secondary"><?= e(stored_text($r['author'])) ?></p>
            </div>
          </div>
        </td>
        <td class="px-3 py-3 max-md:mt-3 max-md:block max-md:p-0"><span class="field-hint mb-1 block md:hidden">Kategori</span><div class="flex flex-wrap gap-1">
          <?php foreach (array_slice($cats, 0, 2) as $c): component('badge', ['label' => $c, 'variant' => 'primary']); endforeach; ?>
          <?php if (count($cats) > 2): component('badge', ['label' => '+' . (count($cats) - 2), 'variant' => 'neutral']); endif; ?>
          <?php if (!$cats): ?><?= $none ?><?php endif; ?>
        </div></td>
        <td class="px-3 py-3 max-md:mt-2 max-md:block max-md:p-0"><span class="field-hint mb-1 block md:hidden">Teknologi</span><div class="flex flex-wrap gap-1">
          <?php foreach (array_slice($tools, 0, 3) as $t): component('badge', ['label' => $t, 'variant' => 'neutral']); endforeach; ?>
          <?php if (count($tools) > 3): component('badge', ['label' => '+' . (count($tools) - 3), 'variant' => 'neutral']); endif; ?>
          <?php if (!$tools): ?><?= $none ?><?php endif; ?>
        </div></td>
        <td class="whitespace-nowrap px-3 py-3 text-body-sm tabular-nums text-text-secondary max-md:mt-3 max-md:flex max-md:items-center max-md:justify-between max-md:border-t max-md:border-border max-md:p-0 max-md:pt-3"><span class="field-hint md:hidden">Dibuat</span><span><?= $ts ? e(date('d M Y', $ts)) : $none ?></span></td>
        <td class="px-3 py-3 max-md:mt-3 max-md:flex max-md:items-center max-md:justify-between max-md:p-0">
          <span class="field-hint md:hidden">Visibilitas</span>
          <button type="button" role="switch" aria-checked="<?= $isPublic ? 'true' : 'false' ?>" aria-label="Publik: <?= e($name) ?>" data-toggle-visibility="<?= $id ?>"
                  class="group inline-flex items-center gap-2">
            <span class="relative h-5 w-9 rounded-full bg-border transition-colors duration-state-change group-aria-checked:bg-success">
              <span class="absolute left-0.5 top-0.5 h-4 w-4 rounded-full bg-background shadow transition-transform duration-state-change group-aria-checked:translate-x-4"></span>
            </span>
            <span class="text-label-sm font-label text-text-secondary" data-vis-label><?= $isPublic ? 'Publik' : 'Privat' ?></span>
          </button>
        </td>
        <td class="px-3 py-3 max-md:mt-4 max-md:block max-md:border-t max-md:border-border max-md:p-0 max-md:pt-3">
          <div class="flex items-center justify-end gap-1 max-md:gap-2">
            <?php if ($isPublic): ?>
              <a href="<?= e(url('?project=' . $id)) ?>" target="_blank" rel="noopener" class="btn-ghost btn-sm max-md:flex-1 max-md:justify-center max-md:border max-md:border-border" title="Lihat di publik" aria-label="Lihat <?= e($name) ?> di publik"><?= icon('external-link') ?><span class="md:hidden">Lihat</span></a>
            <?php endif; ?>
            <a href="<?= e(url('admin/project-form?id=' . $id)) ?>" class="btn-ghost btn-sm max-md:flex-1 max-md:justify-center max-md:border max-md:border-border" title="Edit" aria-label="Edit <?= e($name) ?>"><?= icon('pencil') ?><span class="md:hidden">Edit</span></a>
            <form id="del-<?= $id ?>" method="post" action="<?= e(url('admin/projects')) ?>" class="inline max-md:flex max-md:flex-1">
              <?= csrf_field() ?><input type="hidden" name="_qs" value="<?= e($qs) ?>"><input type="hidden" name="_action" value="delete"><input type="hidden" name="ids[]" value="<?= $id ?>">
              <button type="button" class="btn-danger btn-sm max-md:flex-1 max-md:justify-center" data-confirm-delete data-name="<?= e($name) ?>" data-form="del-<?= $id ?>" aria-label="Hapus <?= e($name) ?>"><?= icon('trash-2') ?><span class="md:hidden">Hapus</span></button>
            </form>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<!-- Paginasi -->
<nav class="mt-4 flex flex-wrap items-center justify-between gap-3" aria-label="Paginasi">
  <p class="text-body-sm text-text-secondary tabular-nums">
    Menampilkan <?= e(($res['page'] - 1) * $res['per'] + 1) ?>–<?= e(min($res['total'], $res['page'] * $res['per'])) ?> dari <?= e($res['total']) ?> project
  </p>
  <?php if ($res['pages'] > 1): ?>
  <div class="flex items-center gap-1">
    <?php if ($res['page'] > 1): ?><a class="btn-secondary btn-sm" href="<?= e(pj_url(['page' => $res['page'] - 1])) ?>" aria-label="Halaman sebelumnya"><?= icon('chevron-left') ?></a><?php endif; ?>
    <?php for ($p = max(1, $res['page'] - 2); $p <= min($res['pages'], $res['page'] + 2); $p++): ?>
      <a href="<?= e(pj_url(['page' => $p])) ?>" class="<?= $p === $res['page'] ? 'btn-primary' : 'btn-secondary' ?> btn-sm tabular-nums" <?= $p === $res['page'] ? 'aria-current="page"' : '' ?>><?= $p ?></a>
    <?php endfor; ?>
    <?php if ($res['page'] < $res['pages']): ?><a class="btn-secondary btn-sm" href="<?= e(pj_url(['page' => $res['page'] + 1])) ?>" aria-label="Halaman berikutnya"><?= icon('chevron-right') ?></a><?php endif; ?>
  </div>
  <?php endif; ?>
</nav>
<?php endif; ?>

<?php component('confirm-delete'); ?>
<script src="<?= e(asset('assets/js/projects.js')) ?>" defer></script>
<?php layout_end();
