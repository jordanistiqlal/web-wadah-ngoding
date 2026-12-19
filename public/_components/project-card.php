<?php
/** @var array $r  baris dari PublicProjectQuery (teks sudah di-decode)  @var bool $list  tampilan daftar */
$cover = S3Storage::presignedUrl($r['gambar']);
$shown = array_slice($r['techs'], 0, 4);
$more  = count($r['techs']) - count($shown);
$date  = $r['tanggal'] ? date('d M Y', strtotime((string) $r['tanggal'])) : '';
$href  = url('?project=' . $r['id']);   // JS membuka modal; tanpa JS jatuh ke galeri
?>
<article class="group flex h-full flex-col overflow-hidden rounded-md border border-border bg-background transition-all duration-state-change hover:border-accent hover:shadow-md<?= !empty($list) ? ' sm:flex-row' : '' ?>">
  <a href="<?= e($href) ?>" data-detail class="relative block aspect-[16/10] shrink-0 overflow-hidden border-b border-border bg-surface<?= !empty($list) ? ' sm:aspect-auto sm:w-64 sm:border-b-0 sm:border-r' : '' ?>" tabindex="-1" aria-hidden="true">
    <?php if ($cover): ?>
      <img src="<?= e($cover) ?>" alt="" loading="lazy" decoding="async" width="640" height="400" class="h-full w-full object-cover">
    <?php else: ?>
      <span class="flex h-full w-full items-center justify-center text-text-secondary"><?= icon('image', 'h-8 w-8') ?></span>
    <?php endif; ?>
  </a>
  <div class="flex flex-1 flex-col gap-2.5 p-card-pad">
    <h2 class="font-title text-title-md text-text-primary line-clamp-2"><a href="<?= e($href) ?>" data-detail class="hover:underline focus:underline"><?= e($r['title']) ?></a></h2>
    <p class="text-body-sm text-text-secondary"><?= e(implode(', ', $r['authors'])) ?></p>
    <?php if ($r['summary'] !== ''): ?><p class="line-clamp-2 text-body-md text-text-secondary"><?= e($r['summary']) ?></p><?php endif; ?>
    <?php if ($shown): ?>
      <div class="flex flex-wrap gap-1.5 pt-1">
        <?php foreach ($shown as $t): ?><span class="rounded-full border border-border bg-surface px-2.5 py-0.5 text-label-sm font-label text-text-secondary"><?= e($t) ?></span><?php endforeach; ?>
        <?php if ($more > 0): ?><span class="rounded-full border border-border bg-surface px-2.5 py-0.5 text-label-sm font-label tabular-nums text-text-secondary">+<?= (int) $more ?></span><?php endif; ?>
      </div>
    <?php endif; ?>
    <footer class="mt-auto flex items-center justify-between gap-2 border-t border-border pt-3">
      <span class="text-label-sm font-label text-text-secondary"><?= e(implode(', ', array_slice($r['cats'], 0, 2))) ?></span>
      <div class="flex items-center gap-3">
        <span class="text-label-sm font-label tabular-nums text-text-secondary"><?= e($date) ?></span>
        <a href="<?= e($href) ?>" data-detail class="text-label-sm font-label text-primary hover:underline focus:underline">Lihat detail →</a>
      </div>
    </footer>
  </div>
</article>
