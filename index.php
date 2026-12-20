<?php
/**
 * Galeri publik (Fase 5, versi terbatas: kolom lama, tautan ?id=). Menggantikan index.php + cari.php lama.
 * Filter = form GET biasa (jalan tanpa JS);
 * assets/js/gallery.js hanya menambah auto-submit. Hanya menampilkan project publik.
 */
define('NO_SESSION', true);
require __DIR__ . '/app/bootstrap.php';

$dbError = false;
try {
    $all = PublicProjectQuery::all();
} catch (Throwable $e) {
    error_log('index.php: ' . $e->getMessage());
    $all = []; $dbError = true;
}
$summary = PublicProjectQuery::summary($all);
$techCounts = PublicProjectQuery::techCounts($all);
$years = PublicProjectQuery::years($all);
$cats = [];
foreach (ProjectRepository::CATEGORIES as $c) {
    foreach ($all as $r) { if (in_array(mb_strtolower($c), array_map('mb_strtolower', $r['cats']), true)) { $cats[] = $c; break; } }
}

// Parameter: semua nilai di-whitelist terhadap data publik yang ada
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$kategori = in_array($_GET['kategori'] ?? '', $cats, true) ? (string) $_GET['kategori'] : '';
$techSel = array_values(array_intersect(array_keys($techCounts), array_filter((array) ($_GET['tech'] ?? []), 'is_string')));
$tahun = in_array((int) ($_GET['tahun'] ?? 0), $years, true) ? (int) $_GET['tahun'] : 0;
$sort = array_key_exists($_GET['sort'] ?? '', PublicProjectQuery::SORTS) ? (string) $_GET['sort'] : 'terbaru';
$view = ($_GET['view'] ?? '') === 'list' ? 'list' : 'grid';
$page = max(1, (int) ($_GET['page'] ?? 1));

$res = PublicProjectQuery::filter($all, ['q' => $q, 'kategori' => $kategori, 'tech' => $techSel, 'tahun' => $tahun, 'sort' => $sort, 'page' => $page]);
$filtered = $q !== '' || $kategori !== '' || $techSel || $tahun;

// ?cards=1&page=N: hanya kartu halaman itu (untuk infinite scroll). Halaman di luar jangkauan = kosong.
if (isset($_GET['cards'])) {
    header('Content-Type: text/html; charset=utf-8');
    if ($page <= $res['pages']) {
        $list = $view === 'list';
        foreach ($res['rows'] as $r) { include __DIR__ . '/public/_components/project-card.php'; }
    }
    exit;
}

/** URL halaman ini dengan state saat ini + override (nilai kosong dibuang; page reset kecuali diberikan). */
function gl_url(array $o = []): string
{
    global $q, $kategori, $techSel, $tahun, $sort, $view;
    $p = array_merge(['q' => $q, 'kategori' => $kategori, 'tech' => $techSel, 'tahun' => $tahun ?: '', 'sort' => $sort, 'view' => $view, 'page' => ''], $o);
    if (($p['sort'] ?? '') === 'terbaru') { unset($p['sort']); }
    if (($p['view'] ?? '') === 'grid') { unset($p['view']); }
    if (($p['page'] ?? '') === 1 || ($p['page'] ?? '') === '1') { unset($p['page']); }
    $p = array_filter($p, static fn ($v) => $v !== '' && $v !== null && $v !== []);
    $qs = http_build_query($p);
    return url('') . ($qs !== '' ? '?' . $qs : '');
}

$portfolio = (string) ($_ENV['PORTFOLIO_URL'] ?? '');
$portfolio = preg_match('~^https?://~i', $portfolio) ? $portfolio : '';
$canon = (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('');
$stats = [
    ['n' => $summary['projects'], 'label' => 'Project', 'icon' => 'folder-git-2', 'tone' => 'bg-amber-soft text-on-amber-soft'],
    ['n' => $summary['categories'], 'label' => 'Kategori', 'icon' => 'layers', 'tone' => 'bg-primary-soft text-on-primary-soft'],
    ['n' => $summary['technologies'], 'label' => 'Teknologi', 'icon' => 'cpu', 'tone' => 'bg-success-soft text-on-success-soft'],
    ['n' => $summary['collaborators'], 'label' => 'Kolaborator', 'icon' => 'users', 'tone' => 'bg-amber-soft text-on-amber-soft'],
];
$chip = 'shrink-0 whitespace-nowrap rounded-full px-3.5 py-1.5 text-label-md font-label transition-colors duration-state-change';
$ctl  = 'rounded border border-border bg-background px-3 py-1.5 text-label-md font-label text-text-primary focus:border-accent focus:outline-none focus:ring-1 focus:ring-accent';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Ideghonam — kumpulan ide-ide</title>
  <meta name="description" content="Kumpulan project Ideghonam: <?= (int) $summary['projects'] ?> project, <?= (int) $summary['technologies'] ?> teknologi.">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="Ideghonam">
  <meta property="og:title" content="Ideghonam — kumpulan ide-ide">
  <meta property="og:description" content="<?= (int) $summary['projects'] ?> project dalam <?= (int) $summary['categories'] ?> kategori.">
  <meta property="og:url" content="<?= e($canon) ?>">
  <link rel="canonical" href="<?= e($canon) ?>">
  <?php if ($filtered || $page > 1): ?><meta name="robots" content="noindex,follow"><?php endif; ?>
  <link rel="icon" type="image/png" href="<?= e(url('img/ngo2.png')) ?>">
  <link rel="preload" href="<?= e(url('assets/fonts/inter-latin-400-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body class="flex min-h-screen flex-col bg-background font-body text-[14px] text-text-primary antialiased">
  <a href="#hasil" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-[60] focus:rounded focus:bg-accent focus:px-3 focus:py-2 focus:text-on-accent">Lewati ke daftar project</a>

  <header class="sticky top-0 z-50 border-b border-border bg-background">
    <form method="get" action="<?= e(url('')) ?>" role="search" class="mx-auto flex h-16 max-w-[1280px] items-center justify-between gap-gutter-lg px-container-x">
      <a href="<?= e(url('')) ?>" class="flex shrink-0 items-center gap-gutter-sm">
        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-accent text-on-accent" aria-hidden="true"><?= icon('lightbulb', 'h-4 w-4') ?></span>
        <span class="flex items-baseline gap-2"><span class="font-headline text-headline-sm text-text-primary">Ideghonam</span><span class="hidden text-body-sm text-text-secondary sm:inline">~kumpulan ide-ide</span></span>
      </a>
      <label class="relative flex w-full max-w-xl flex-1 items-center">
        <span class="sr-only">Cari project, teknologi, atau kolaborator</span>
        <span aria-hidden="true" class="pointer-events-none absolute left-3.5 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
        <input id="gallery-search" type="search" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Cari project, teknologi, atau kolaborator…" class="w-full rounded border border-border bg-surface py-2 pl-10 pr-4 text-body-md text-text-primary placeholder:text-text-secondary focus:border-accent focus:bg-background focus:outline-none focus:ring-1 focus:ring-accent">
      </label>
      <?php foreach (['kategori' => $kategori, 'tahun' => $tahun ?: '', 'sort' => $sort === 'terbaru' ? '' : $sort, 'view' => $view === 'grid' ? '' : $view] as $k => $v): if ($v !== ''): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endif; endforeach; ?>
      <?php foreach ($techSel as $t): ?><input type="hidden" name="tech[]" value="<?= e($t) ?>"><?php endforeach; ?>
      <div class="flex shrink-0 items-center gap-gutter-md">
        <?php if ($portfolio): ?><a href="<?= e($portfolio) ?>" class="hidden items-center gap-1 text-label-lg font-label text-primary hover:underline md:inline-flex">Portfolio Jordan →</a><?php endif; ?>
        <a href="<?= e(url('login')) ?>" class="btn-secondary btn-sm" style="display: none;"><?= icon('log-in') ?><span>Masuk</span></a>
      </div>
    </form>
  </header>

  <section aria-label="Ringkasan katalog" class="border-b border-border bg-surface py-6">
    <div class="mx-auto max-w-[1280px] px-container-x">
      <div class="grid grid-cols-2 items-stretch gap-gutter-md lg:grid-cols-4">
        <?php foreach ($stats as $s): ?>
          <article class="flex items-center justify-between rounded-md border border-border bg-background px-5 py-4">
            <div><p class="font-metric text-headline-md tabular-nums text-text-primary"><?= (int) $s['n'] ?></p><p class="text-body-sm text-text-secondary"><?= e($s['label']) ?></p></div>
            <span class="flex h-9 w-9 items-center justify-center rounded-full border border-border <?= e($s['tone']) ?>"><?= icon($s['icon'], 'h-4 w-4') ?></span>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section aria-label="Filter katalog project" class="z-40 border-b border-border bg-background py-3 md:sticky md:top-16 md:py-4">
    <div class="mx-auto flex max-w-[1280px] flex-col gap-3 px-container-x">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <nav aria-label="Kategori project" class="-mx-container-x flex flex-nowrap items-center gap-1.5 overflow-x-auto px-container-x pb-1 [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden md:mx-0 md:flex-wrap md:overflow-visible md:px-0 md:pb-0">
          <a href="<?= e(gl_url(['kategori' => ''])) ?>" class="<?= e($chip) ?> <?= $kategori === '' ? 'bg-accent text-on-accent' : 'border border-border bg-surface text-text-secondary hover:border-accent hover:text-text-primary' ?>"<?= $kategori === '' ? ' aria-current="true"' : '' ?>>Semua</a>
          <?php foreach ($cats as $c): $on = $kategori === $c; ?>
            <a href="<?= e(gl_url(['kategori' => $c])) ?>" class="<?= e($chip) ?> <?= $on ? 'bg-accent text-on-accent' : 'border border-border bg-surface text-text-secondary hover:border-accent hover:text-text-primary' ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= e($c) ?></a>
          <?php endforeach; ?>
        </nav>

        <form method="get" action="<?= e(url('')) ?>" id="filter-form" class="flex flex-wrap items-center gap-2">
          <?php foreach (['q' => $q, 'kategori' => $kategori, 'view' => $view === 'grid' ? '' : $view] as $k => $v): if ($v !== ''): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endif; endforeach; ?>
          <details class="relative" id="tech-menu">
            <summary class="<?= e($ctl) ?> flex cursor-pointer list-none items-center gap-2">
              <span>Teknologi</span>
              <?php if ($techSel): ?><span class="rounded-full bg-amber-soft px-1.5 py-0.5 text-label-sm tabular-nums text-on-amber-soft"><?= count($techSel) ?></span><?php endif; ?>
              <?= icon('chevron-down', 'h-4 w-4 text-text-secondary') ?>
            </summary>
            <div class="absolute right-0 z-50 mt-2 flex max-h-80 w-64 flex-col gap-1 overflow-y-auto rounded-md border border-border bg-background p-3 shadow-md">
              <p class="border-b border-border pb-1 text-label-sm font-label text-text-secondary">Pilih teknologi (semua harus cocok)</p>
              <?php foreach ($techCounts as $name => $n): ?>
                <label class="flex cursor-pointer items-center justify-between py-1 text-body-sm text-text-primary">
                  <span class="flex items-center gap-2"><input type="checkbox" name="tech[]" value="<?= e($name) ?>" class="rounded border-border text-accent focus:ring-accent"<?= in_array($name, $techSel, true) ? ' checked' : '' ?>><?= e($name) ?></span>
                  <span class="tabular-nums text-text-secondary"><?= (int) $n ?></span>
                </label>
              <?php endforeach; ?>
              <button type="submit" class="btn-primary btn-sm mt-2 justify-center">Terapkan</button>
            </div>
          </details>
          <label class="sr-only" for="year-select">Tahun</label>
          <select id="year-select" name="tahun" class="<?= e($ctl) ?>" data-autosubmit>
            <option value="">Semua tahun</option>
            <?php foreach ($years as $y): ?><option value="<?= (int) $y ?>"<?= $tahun === $y ? ' selected' : '' ?>><?= (int) $y ?></option><?php endforeach; ?>
          </select>
          <label class="sr-only" for="sort-select">Urutkan</label>
          <select id="sort-select" name="sort" class="<?= e($ctl) ?>" data-autosubmit>
            <?php foreach (PublicProjectQuery::SORTS as $k => $l): ?><option value="<?= e($k) ?>"<?= $sort === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
          </select>
          <noscript><button type="submit" class="btn-secondary btn-sm">Terapkan</button></noscript>
          <div role="group" aria-label="Tampilan" class="inline-flex items-center rounded border border-border bg-surface p-0.5">
            <a href="<?= e(gl_url(['view' => 'grid', 'page' => $res['page']])) ?>" class="rounded px-2 py-1 <?= $view === 'grid' ? 'border border-border bg-background text-text-primary' : 'text-text-secondary' ?>" aria-label="Tampilan grid"<?= $view === 'grid' ? ' aria-current="true"' : '' ?>><?= icon('layout-grid', 'h-4 w-4') ?></a>
            <a href="<?= e(gl_url(['view' => 'list', 'page' => $res['page']])) ?>" class="rounded px-2 py-1 <?= $view === 'list' ? 'border border-border bg-background text-text-primary' : 'text-text-secondary' ?>" aria-label="Tampilan daftar"<?= $view === 'list' ? ' aria-current="true"' : '' ?>><?= icon('list', 'h-4 w-4') ?></a>
          </div>
        </form>
      </div>

      <?php if ($filtered): ?>
        <div class="-mx-container-x flex flex-nowrap items-center gap-2 overflow-x-auto whitespace-nowrap px-container-x [scrollbar-width:none] [&::-webkit-scrollbar]:hidden md:mx-0 md:flex-wrap md:overflow-visible md:whitespace-normal md:px-0" aria-label="Filter aktif">
          <?php if ($q !== ''): ?><a class="badge-neutral" href="<?= e(gl_url(['q' => ''])) ?>">“<?= e($q) ?>” <?= icon('x', 'h-3 w-3') ?><span class="sr-only">hapus filter</span></a><?php endif; ?>
          <?php if ($kategori !== ''): ?><a class="badge-neutral" href="<?= e(gl_url(['kategori' => ''])) ?>"><?= e($kategori) ?> <?= icon('x', 'h-3 w-3') ?><span class="sr-only">hapus filter</span></a><?php endif; ?>
          <?php foreach ($techSel as $t): ?><a class="badge-neutral" href="<?= e(gl_url(['tech' => array_values(array_diff($techSel, [$t]))])) ?>"><?= e($t) ?> <?= icon('x', 'h-3 w-3') ?><span class="sr-only">hapus filter</span></a><?php endforeach; ?>
          <?php if ($tahun): ?><a class="badge-neutral" href="<?= e(gl_url(['tahun' => ''])) ?>"><?= (int) $tahun ?> <?= icon('x', 'h-3 w-3') ?><span class="sr-only">hapus filter</span></a><?php endif; ?>
          <a href="<?= e(url('')) ?>" class="text-label-md font-label text-primary hover:underline">Reset semua</a>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <main id="hasil" class="flex-1 bg-background py-10">
    <div class="mx-auto max-w-[1280px] px-container-x">
      <p class="mb-5 text-body-sm text-text-secondary" aria-live="polite"><?= (int) $res['total'] ?> project<?= $filtered ? ' cocok dengan filter' : '' ?></p>
      <?php if ($dbError): ?>
        <div role="alert" class="rounded-md border border-border bg-surface p-8 text-center text-text-secondary">Daftar project sedang tidak dapat dimuat. Coba lagi sebentar lagi.</div>
      <?php elseif (!$res['rows']): ?>
        <div class="rounded-md border border-border bg-surface p-10 text-center">
          <p class="font-title text-title-md text-text-primary"><?= $filtered ? 'Tidak ada project yang cocok' : 'Belum ada project' ?></p>
          <?php if ($filtered): ?><p class="mt-1 text-body-sm text-text-secondary">Coba kata kunci lain atau hapus beberapa filter.</p><a href="<?= e(url('')) ?>" class="btn-secondary mt-4 inline-flex">Reset filter</a><?php endif; ?>
        </div>
      <?php else: ?>
        <div id="project-grid" class="grid items-stretch gap-gutter-lg <?= $view === 'list' ? 'grid-cols-1' : 'grid-cols-1 md:grid-cols-2 lg:grid-cols-3' ?>">
          <?php foreach ($res['rows'] as $r): $list = $view === 'list'; include __DIR__ . '/public/_components/project-card.php'; endforeach; ?>
        </div>
        <?php if ($res['pages'] > 1): ?>
          <div id="scroll-sentinel" hidden data-next="<?= $res['page'] < $res['pages'] ? e(gl_url(['page' => $res['page'] + 1, 'cards' => 1])) : '' ?>" class="mt-10 text-center text-body-sm text-text-secondary" aria-live="polite"></div>
          <nav data-pagination aria-label="Navigasi halaman" class="mt-10 flex items-center justify-center gap-1.5">
            <?php if ($res['page'] > 1): ?><a class="btn-secondary btn-sm" href="<?= e(gl_url(['page' => $res['page'] - 1])) ?>" rel="prev"><?= icon('chevron-left') ?><span>Sebelumnya</span></a><?php endif; ?>
            <?php for ($i = 1; $i <= $res['pages']; $i++): ?>
              <a href="<?= e(gl_url(['page' => $i])) ?>" class="rounded px-3 py-1.5 text-label-md font-label tabular-nums <?= $i === $res['page'] ? 'bg-accent text-on-accent' : 'border border-border text-text-secondary hover:border-accent' ?>"<?= $i === $res['page'] ? ' aria-current="page"' : '' ?>><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($res['page'] < $res['pages']): ?><a class="btn-secondary btn-sm" href="<?= e(gl_url(['page' => $res['page'] + 1])) ?>" rel="next"><span>Berikutnya</span><?= icon('chevron-right') ?></a><?php endif; ?>
          </nav>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </main>

  <footer class="border-t border-border bg-background py-6">
    <div class="mx-auto flex max-w-[1280px] items-center justify-between px-container-x">
      <p class="text-body-sm text-text-secondary">© <?= date('Y') ?> Ideghonam</p>
      <?php if ($portfolio): ?><a href="<?= e($portfolio) ?>" class="text-label-sm font-label text-primary hover:underline">Portfolio Jordan →</a><?php endif; ?>
    </div>
  </footer>
  <dialog id="detail-modal" data-endpoint="<?= e(url('project-modal')) ?>" aria-labelledby="detail-title" class="m-auto max-h-[92vh] w-[min(960px,calc(100vw-1.5rem))] overflow-hidden rounded-md border border-border bg-background p-0 text-text-primary shadow-lg backdrop:bg-slate-900/60">
    <div class="flex max-h-[92vh] flex-col">
      <div class="flex items-center justify-between gap-3 border-b border-border px-5 py-3">
        <p class="truncate font-title text-title-sm text-text-primary" data-detail-heading>Detail project</p>
        <button type="button" data-detail-close class="btn-ghost btn-sm" aria-label="Tutup"><?= icon('x') ?></button>
      </div>
      <div class="overflow-y-auto p-5" data-detail-body aria-live="polite"></div>
    </div>
  </dialog>
  <script src="<?= e(asset('assets/js/gallery.js')) ?>" defer></script>
  <script src="<?= e(asset('assets/js/detail-modal.js')) ?>" defer></script>
  <script src="<?= e(asset('assets/js/infinite-scroll.js')) ?>" defer></script>
</body>
</html>
