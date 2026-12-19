<?php
/**
 * Ringkasan angka. Item pertama memimpin (lebih besar, hitungan utama); sisanya adalah rincian atau pelengkap.
 * @var list<array{label:string,value:mixed,id?:string}> $items  @var string $label (nama region)
 */
?>
<section aria-label="<?= e($label ?? 'Ringkasan') ?>" class="card mb-6 flex flex-wrap items-end gap-x-10 gap-y-4 px-6 py-5">
  <dl class="contents">
    <?php foreach ($items as $i => $s): ?>
      <div class="<?= $i === 0 ? 'flex flex-col-reverse sm:border-r sm:border-border sm:pr-10' : 'flex flex-col-reverse' ?>">
        <dt class="text-body-sm text-text-secondary"><?= e($s['label']) ?></dt>
        <dd class="<?= $i === 0 ? 'font-metric text-metric-lg' : 'font-metric text-headline-md text-text-secondary' ?> tabular-nums<?= $i === 0 ? ' text-text-primary' : '' ?>"<?= !empty($s['id']) ? ' id="' . e($s['id']) . '"' : '' ?>><?= e($s['value']) ?></dd>
      </div>
    <?php endforeach; ?>
  </dl>
</section>
