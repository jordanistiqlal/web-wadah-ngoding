<?php
/**
 * Input multi-tag dengan saran. Nilai dikirim sebagai SATU input tersembunyi "a, b, c" (sama seperti sebelumnya),
 * jadi validator/penyimpanan lama tidak berubah. JS: assets/js/tag-input.js.
 * @var string $name  @var string $label  @var array $values (tag terpilih)  @var array $suggestions list<['name'=>string,'hint'=>?string]>
 * @var ?string $error  @var ?string $hint  @var bool $required  @var string $placeholder  @var int $maxChars (batas karakter tersimpan)  @var string $preview
 */
$id = 'f-' . preg_replace('/[^a-z0-9]+/i', '-', $name);
$error = $error ?? null;
$values = array_values($values ?? []);
$maxChars = (int) ($maxChars ?? 0);
?>
<div class="flex flex-col gap-1" data-tags data-max-chars="<?= $maxChars ?>">
  <label for="<?= e($id) ?>-text" class="field-label"><?= e($label) ?><?php if (!empty($required)): ?> <span class="text-danger" aria-hidden="true">*</span><?php endif; ?></label>
  <div class="<?= e(cx('tags', $error ? 'tags-error' : '')) ?>" data-tags-box>
    <input type="hidden" name="<?= e($name) ?>" value="<?= e(implode(', ', $values)) ?>"<?= !empty($preview) ? ' data-preview="' . e($preview) . '"' : '' ?>>
    <span class="contents" data-tags-list>
      <?php foreach ($values as $v): ?>
        <span class="tag-chip" data-tag="<?= e($v) ?>"><span><?= e($v) ?></span><button type="button" aria-label="Hapus <?= e($v) ?>">×</button></span>
      <?php endforeach; ?>
    </span>
    <input id="<?= e($id) ?>-text" type="text" class="tags-input" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="<?= e($id) ?>-menu" aria-autocomplete="list"
           placeholder="<?= e($placeholder ?? '') ?>"<?= $error ? ' aria-invalid="true"' : '' ?>>
    <div id="<?= e($id) ?>-menu" class="tags-menu hidden" role="listbox" data-tags-menu></div>
  </div>
  <script type="application/json" data-tags-options><?= json_encode(array_values($suggestions ?? []), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <p class="field-hint flex justify-between gap-2"><span id="<?= e($id) ?>-hint"><?= e($hint ?? '') ?></span><?php if ($maxChars): ?><span class="tabular-nums" data-tags-count></span><?php endif; ?></p>
  <?php if ($error): ?><p id="<?= e($id) ?>-error" role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($error) ?></span></p><?php endif; ?>
</div>
