<?php
/** @var string $label  @var string $variant primary|secondary|ghost|danger @var ?string $href @var ?string $icon @var string $type @var string $class @var array $attrs */
$variant = $variant ?? 'secondary';
$map = ['primary' => 'btn-primary', 'secondary' => 'btn-secondary', 'ghost' => 'btn-ghost', 'danger' => 'btn-danger', 'danger-solid' => 'btn-danger-solid'];
$cls = cx($map[$variant] ?? 'btn-secondary', $class ?? '');
$attrHtml = '';
foreach (($attrs ?? []) as $k => $v) {
    if (!preg_match('/^[a-z][a-z0-9-]*$/', (string) $k)) { continue; }
    $attrHtml .= ' ' . $k . '="' . e($v) . '"';
}
$content = (!empty($icon) ? icon($icon) : '') . '<span>' . e($label) . '</span>';
if (!empty($href)): ?>
  <a href="<?= e($href) ?>" class="<?= e($cls) ?>"<?= $attrHtml ?>><?= $content ?></a>
<?php else: ?>
  <button type="<?= e($type ?? 'button') ?>" class="<?= e($cls) ?>"<?= $attrHtml ?>><?= $content ?></button>
<?php endif;
