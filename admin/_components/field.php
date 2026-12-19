<?php
/**
 * Field form: label + input/textarea/select + hint + error inline.
 * @var string $name  @var string $label  @var string $type text|email|url|number|date|textarea|select
 * @var mixed $value  @var ?string $error  @var ?string $hint  @var bool $required  @var string $placeholder
 * @var array $options (untuk select: [nilai => label])  @var array $attrs
 */
$id = 'f-' . preg_replace('/[^a-z0-9]+/i', '-', $name);
$type = $type ?? 'text';
$error = $error ?? null;
$cls = cx('input', $error ? 'input-error' : '');
$attrHtml = '';
foreach (($attrs ?? []) as $k => $v) {
    if (!preg_match('/^[a-z][a-z0-9-]*$/', (string) $k)) { continue; }
    $attrHtml .= ' ' . $k . '="' . e($v) . '"';
}
$common = 'id="' . e($id) . '" name="' . e($name) . '" class="' . e($cls) . '"'
    . (!empty($required) ? ' required' : '')
    . ' placeholder="' . e($placeholder ?? '') . '"'
    . ($error ? ' aria-invalid="true" aria-describedby="' . e($id) . '-error"' : (!empty($hint) ? ' aria-describedby="' . e($id) . '-hint"' : ''))
    . $attrHtml;
?>
<div class="flex flex-col gap-1">
  <label for="<?= e($id) ?>" class="field-label"><?= e($label) ?><?php if (!empty($required)): ?> <span class="text-danger" aria-hidden="true">*</span><?php endif; ?></label>
  <?php if ($type === 'textarea'): ?>
    <textarea <?= $common ?> rows="<?= e($rows ?? 4) ?>"><?= e($value ?? '') ?></textarea>
  <?php elseif ($type === 'select'): ?>
    <select <?= $common ?>>
      <?php foreach (($options ?? []) as $ov => $ol): ?>
        <option value="<?= e($ov) ?>"<?= (string) ($value ?? '') === (string) $ov ? ' selected' : '' ?>><?= e($ol) ?></option>
      <?php endforeach; ?>
    </select>
  <?php else: ?>
    <input type="<?= e($type) ?>" <?= $common ?> value="<?= e($value ?? '') ?>">
  <?php endif; ?>
  <?php if ($error): ?>
    <p id="<?= e($id) ?>-error" role="alert" class="field-error"><?= icon('alert-circle', 'w-3.5 h-3.5') ?><span><?= e($error) ?></span></p>
  <?php elseif (!empty($hint)): ?>
    <p id="<?= e($id) ?>-hint" class="field-hint"><?= e($hint) ?></p>
  <?php endif; ?>
</div>
