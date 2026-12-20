<?php
/**
 * Layout admin bersama (sidebar putih + top bar), diturunkan dari designs/ideghonam_admin_perjalanan.
 *
 * Pemakaian di halaman:
 *   require __DIR__ . '/../app/bootstrap.php';
 *   Auth::require(); Csrf::enforce();
 *   require __DIR__ . '/_layout.php';
 *   layout_begin(['title' => 'Judul', 'subtitle' => '...', 'active' => 'projects', 'actions' => fn() => ...]);
 *   ... konten ...
 *   layout_end();
 */
if (!defined('APP_BOOTED')) {
    http_response_code(404);
    exit;
}

/** Struktur menu. 'href' null = halaman belum tersedia (tampil "Segera", tidak bisa diklik). */
function admin_menu(): array
{
    return [
        [
            'title' => 'Konten Project',
            'items' => [
                ['key' => 'dashboard',  'label' => 'Dashboard',  'icon' => 'layout-dashboard', 'href' => null],
                ['key' => 'projects',   'label' => 'Project',    'icon' => 'folder-kanban',    'href' => 'admin/projects', 'count' => 'projects'],
                ['key' => 'technologies', 'label' => 'Teknologi & Skill', 'icon' => 'cpu',        'href' => 'admin/technologies'],
                ['key' => 'collaborators', 'label' => 'Kolaborator', 'icon' => 'users',          'href' => null],
            ],
        ],
        [
            'title' => 'Konten Portfolio',
            'items' => [
                ['key' => 'profile',        'label' => 'Profil & Hero', 'icon' => 'user-cog',      'href' => 'admin/profile'],
                ['key' => 'journey',        'label' => 'Perjalanan',    'icon' => 'milestone',     'href' => 'admin/journey'],
                ['key' => 'journey-categories', 'label' => 'Kategori Journey', 'icon' => 'tag',    'href' => 'admin/journey-categories'],
                ['key' => 'languages',      'label' => 'Bahasa',        'icon' => 'languages',     'href' => 'admin/languages'],
                ['key' => 'certifications', 'label' => 'Sertifikasi',  'icon' => 'award',         'href' => 'admin/certifications'],
            ],
        ],
        [
            'title' => 'Sistem',
            'items' => [
                ['key' => 'public', 'label' => 'Lihat galeri publik', 'icon' => 'external-link', 'href' => '', 'external' => true],
                ['key' => 'logout', 'label' => 'Keluar',              'icon' => 'log-out',       'href' => 'logout'],
            ],
        ],
    ];
}

/** Halaman galat berlayout penuh (menggantikan exit() teks polos). Mengakhiri request. */
function admin_fail(int $code, string $title, string $text, string $backLabel = 'Kembali ke daftar project', string $backHref = 'admin/projects'): void
{
    http_response_code($code);
    layout_begin(['title' => $title, 'active' => 'projects']);
    echo '<div role="alert">';
    component('empty-state', ['title' => $title, 'text' => $text, 'icon' => 'alert-circle', 'actionLabel' => $backLabel, 'actionHref' => url($backHref), 'actionIcon' => 'chevron-left']);
    echo '</div>';
    layout_end();
    exit;
}

/** Jumlah project (BACA, dari DB). null jika DB tidak tersedia, badge disembunyikan. */
function admin_project_count(): ?int
{
    try {
        return (int) db()->query('SELECT COUNT(*) FROM datawebsite')->fetchColumn();
    } catch (Throwable $e) {
        error_log('admin_project_count: ' . $e->getMessage());
        return null;
    }
}

function layout_begin(array $o): void
{
    $GLOBALS['__layout'] = $o;
    $title    = (string) ($o['title'] ?? 'Admin');
    $subtitle = $o['subtitle'] ?? null;
    $active   = (string) ($o['active'] ?? '');
    $crumbs   = $o['breadcrumbs'] ?? [];
    $user     = Auth::user();
    $counts   = ['projects' => admin_project_count()];
    ?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex,nofollow">
  <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
  <title><?= e($title) ?> | Ideghonam Admin</title>
  <link rel="icon" type="image/png" href="<?= e(url('img/ngo2.png')) ?>">
  <link rel="preload" href="<?= e(url('assets/fonts/inter-latin-400-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="<?= e(url('assets/fonts/barlow-latin-700-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body class="bg-surface font-body text-[14px] text-text-primary antialiased">
<div class="flex min-h-screen">

  <div id="sidebar-overlay" class="fixed inset-0 z-40 hidden bg-text-primary/40 lg:hidden" data-sidebar-close></div>

  <!-- SIDEBAR -->
  <aside id="sidebar" aria-label="Navigasi admin"
         class="fixed inset-y-0 left-0 z-50 flex w-60 shrink-0 -translate-x-full flex-col border-r border-border bg-background transition-transform duration-surface-enter ease-surface-enter lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:translate-x-0">
    <div class="flex h-16 items-center gap-2.5 border-b border-border px-5">
      <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-accent text-on-accent" aria-hidden="true"><?= icon('lightbulb') ?></span>
      <div class="min-w-0">
        <p class="font-headline text-title-sm leading-tight text-text-primary">Ideghonam</p>
        <p class="text-label-sm leading-tight text-text-secondary">Admin Panel</p>
      </div>
      <button type="button" class="btn-ghost btn-sm ml-auto lg:hidden" aria-label="Tutup menu" data-sidebar-close><?= icon('x') ?></button>
    </div>

    <nav aria-label="Menu admin" class="flex flex-1 flex-col gap-4 overflow-y-auto p-3">
      <?php foreach (admin_menu() as $group): ?>
        <div class="flex flex-col gap-1">
          <p class="nav-group-title"><?= e($group['title']) ?></p>
          <?php foreach ($group['items'] as $item):
              $isActive = $item['key'] === $active;
              $count = isset($item['count']) ? ($counts[$item['count']] ?? null) : null;
              $inner = '<span class="flex items-center gap-2.5">' . icon($item['icon']) . '<span>' . e($item['label']) . '</span></span>';
              if ($item['href'] === null) { ?>
                <span class="nav-link nav-link-disabled" aria-disabled="true" title="Segera hadir">
                  <?= $inner ?><span class="text-label-sm text-muted">Segera</span>
                </span>
              <?php } else { ?>
                <a href="<?= e(url($item['href'])) ?>"
                   class="<?= e(cx('nav-link', $isActive ? 'nav-link-active' : '')) ?>"
                   <?= $isActive ? 'aria-current="page"' : '' ?>
                   <?= !empty($item['external']) ? 'target="_blank" rel="noopener"' : '' ?>>
                  <?= $inner ?>
                  <?php if ($count !== null): ?><span class="count-pill <?= $isActive ? 'bg-background text-text-primary' : '' ?>"><?= e($count) ?></span><?php endif; ?>
                </a>
              <?php }
          endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>

    <div class="flex items-center gap-2.5 border-t border-border p-3">
      <?php if ($user['avatar']): ?>
        <img src="<?= e($user['avatar']) ?>" alt="" class="h-8 w-8 shrink-0 rounded-full border border-border bg-surface object-cover">
      <?php else: ?>
        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary-soft text-label-md font-label text-on-primary-soft" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></span>
      <?php endif; ?>
      <div class="min-w-0">
        <p class="truncate text-label-md font-label text-text-primary"><?= e($user['name']) ?></p>
        <p class="truncate text-label-sm text-text-secondary">Admin</p>
      </div>
    </div>
  </aside>

  <!-- AREA KERJA -->
  <div class="flex min-w-0 flex-1 flex-col">
    <header class="sticky top-0 z-30 border-b border-border bg-background px-6 py-4">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex min-w-0 items-center gap-3">
          <button type="button" class="btn-secondary btn-sm lg:hidden" aria-label="Buka menu" aria-controls="sidebar" data-sidebar-open><?= icon('menu') ?></button>
          <div class="min-w-0">
            <?php if ($crumbs): ?>
              <nav aria-label="Breadcrumb" class="flex items-center gap-1.5 text-label-sm text-text-secondary">
                <?php foreach ($crumbs as $i => $c): ?>
                  <?php if ($i > 0): ?><span aria-hidden="true">/</span><?php endif; ?>
                  <?php if (!empty($c['href'])): ?><a href="<?= e(url($c['href'])) ?>" class="text-primary hover:underline"><?= e($c['label']) ?></a>
                  <?php else: ?><span><?= e($c['label']) ?></span><?php endif; ?>
                <?php endforeach; ?>
              </nav>
            <?php endif; ?>
            <h1 class="font-headline text-headline-md text-text-primary"><?= e($title) ?></h1>
            <?php if ($subtitle): ?><p class="text-body-sm text-text-secondary"><?= e($subtitle) ?></p><?php endif; ?>
          </div>
        </div>
        <?php if (!empty($o['actions']) && is_callable($o['actions'])): ?>
          <div class="flex items-center gap-2.5<?= !empty($o['fab']) ? ' max-md:hidden' : '' ?>"><?php ($o['actions'])(); ?></div>
        <?php endif; ?>
      </div>
    </header>

    <main class="flex-1 p-6<?= !empty($o['fab']) ? ' max-md:pb-24' : '' ?>">
<?php
}

function layout_end(): void
{
    $flash = flash_pull();
    $o = $GLOBALS['__layout'] ?? [];
    ?>
    </main>
  </div>
</div>

<?php if (!empty($o['fab'])): $fab = $o['fab']; $fabCls = 'btn-primary fixed bottom-[max(1rem,env(safe-area-inset-bottom))] right-4 z-30 h-14 gap-2 rounded-full px-5 shadow-lg md:hidden'; ?>
  <!-- FAB mobile: aksi utama header dipindah ke sini agar header ringkas -->
  <?php if (!empty($fab['href'])): ?>
    <a href="<?= e($fab['href']) ?>" class="<?= e($fabCls) ?>"><?= icon($fab['icon'] ?? 'plus') ?><span><?= e($fab['label']) ?></span></a>
  <?php else: ?>
    <button type="submit" form="<?= e($fab['form'] ?? '') ?>" class="<?= e($fabCls) ?>"><?= icon($fab['icon'] ?? 'check') ?><span><?= e($fab['label']) ?></span></button>
  <?php endif; ?>
<?php endif; ?>

<!-- Area toast (aria-live) -->
<div id="toast-region" class="pointer-events-none fixed bottom-4 right-4 z-[60] flex flex-col gap-2" role="region" aria-live="polite" aria-label="Notifikasi"></div>
<script type="application/json" id="flash-data"><?= json_encode($flash, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="<?= e(asset('assets/js/admin.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/dropzone.js')) ?>" defer></script>
</body>
</html>
<?php
}
