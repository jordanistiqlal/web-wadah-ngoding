<?php
/** @var string $label  @var string $variant neutral|success|amber|primary|danger  @var ?string $icon */
$map = ['neutral' => 'badge-neutral', 'success' => 'badge-success', 'amber' => 'badge-amber', 'primary' => 'badge-primary', 'danger' => 'badge-danger'];
?>
<span class="<?= e($map[$variant ?? 'neutral'] ?? 'badge-neutral') ?>"><?= !empty($icon) ? icon($icon, 'w-3 h-3') : '' ?><?= e($label) ?></span>
