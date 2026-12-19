<?php
/** Isi modal detail project. @var array $d baris datawebsite  @var array $gallery daftar nama file galeri */
$title   = trim(stored_text($d['app']));
$cover   = S3Storage::presignedUrl($d['gambar']);
$authors = split_list($d['author']);
$cats    = split_list($d['jenis']);
$techs   = split_list($d['tools']);
$desc    = trim(stored_text($d['deskripsi']));
$date    = $d['tanggal'] ? date('d M Y', strtotime((string) $d['tanggal'])) : '';
$link    = preg_match('~^https?://~i', (string) $d['link']) ? (string) $d['link'] : '';
$gh      = preg_match('~^https?://~i', (string) ($d['github_url'] ?? '')) ? (string) $d['github_url'] : '';
$pills   = 'rounded-full border border-border bg-surface px-2.5 py-0.5 text-label-sm font-label text-text-secondary';
$shots   = $cover ? [$cover] : [];
foreach ($gallery as $g) { if ($u = S3Storage::presignedUrl($g)) { $shots[] = $u; } }
?>
<div class="grid gap-gutter-lg md:grid-cols-5">
  <div class="md:col-span-3">
    <div class="aspect-[16/10] overflow-hidden rounded-md border border-border bg-surface">
      <?php if ($shots): ?><img src="<?= e($shots[0]) ?>" alt="<?= e($title) ?>" width="960" height="600" class="h-full w-full object-cover" data-detail-main>
      <?php else: ?><span class="flex h-full w-full items-center justify-center text-text-secondary"><?= icon('image', 'h-8 w-8') ?></span><?php endif; ?>
    </div>
    <?php if (count($shots) > 1): ?>
      <ul class="mt-3 flex gap-2 overflow-x-auto pb-1" aria-label="Galeri">
        <?php foreach ($shots as $i => $u): ?>
          <li><button type="button" data-detail-thumb="<?= e($u) ?>" class="block h-16 w-24 overflow-hidden rounded border <?= $i === 0 ? 'border-accent' : 'border-border' ?> bg-surface focus:outline-none focus:ring-2 focus:ring-accent" aria-label="Gambar <?= $i + 1 ?>"><img src="<?= e($u) ?>" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover"></button></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
  <div class="flex flex-col gap-3 md:col-span-2">
    <h2 id="detail-title" class="font-headline text-headline-sm text-text-primary"><?= e($title) ?></h2>
    <?php if ($authors): ?><p class="text-body-sm text-text-secondary"><?= e(implode(', ', $authors)) ?></p><?php endif; ?>
    <?php if ($cats || $date): ?>
      <div class="flex flex-wrap items-center gap-1.5">
        <?php foreach ($cats as $c): ?><span class="<?= e($pills) ?>"><?= e($c) ?></span><?php endforeach; ?>
        <?php if ($date): ?><span class="text-label-sm font-label tabular-nums text-text-secondary"><?= e($date) ?></span><?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($link || $gh): ?>
      <div class="flex flex-wrap gap-2 pt-1">
        <?php if ($link): ?><a href="<?= e($link) ?>" target="_blank" rel="noopener noreferrer" class="btn-primary btn-sm"><?= icon('external-link') ?><span>Kunjungi</span></a><?php endif; ?>
        <?php if ($gh): ?><a href="<?= e($gh) ?>" target="_blank" rel="noopener noreferrer" class="btn-secondary btn-sm"><?= icon('folder-git-2') ?><span>Kode</span></a><?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($techs): ?>
      <div><p class="mb-1.5 text-label-sm font-label text-text-secondary">Teknologi</p>
        <div class="flex flex-wrap gap-1.5"><?php foreach ($techs as $t): ?><span class="<?= e($pills) ?>"><?= e($t) ?></span><?php endforeach; ?></div></div>
    <?php endif; ?>
  </div>
</div>
<?php if ($desc !== ''): ?>
  <section class="mt-gutter-lg"><h3 class="mb-1.5 font-title text-title-sm text-text-primary">Deskripsi</h3><p class="whitespace-pre-line text-body-md text-text-secondary"><?= e($desc) ?></p></section>
<?php endif; ?>
<?php if (!empty($d['flow'])): ?>
  <section class="mt-gutter-lg"><h3 class="mb-1.5 font-title text-title-sm text-text-primary">Flow / Dokumentasi</h3><div class="prose max-w-none text-body-md text-text-secondary"><?= HtmlSanitizer::clean(htmlspecialchars_decode((string) $d['flow'])) ?></div></section>
<?php endif; ?>
