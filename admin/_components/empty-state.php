<?php /** @var string $title  @var ?string $text  @var string $icon  @var ?string $actionLabel  @var ?string $actionHref  @var ?string $actionIcon */ ?>
<div class="card flex flex-col items-center gap-2 px-6 py-12 text-center">
  <span class="flex h-10 w-10 items-center justify-center rounded-full border border-border bg-surface text-text-secondary"><?= icon($icon ?? 'folder-kanban', 'w-5 h-5') ?></span>
  <h2 class="font-headline text-title-md text-text-primary"><?= e($title) ?></h2>
  <?php if (!empty($text)): ?><p class="max-w-md text-body-sm text-text-secondary"><?= e($text) ?></p><?php endif; ?>
  <?php if (!empty($actionLabel) && !empty($actionHref)): ?>
    <div class="mt-2"><?php component('button', ['label' => $actionLabel, 'variant' => 'primary', 'href' => $actionHref, 'icon' => $actionIcon ?? 'plus']); ?></div>
  <?php endif; ?>
</div>
