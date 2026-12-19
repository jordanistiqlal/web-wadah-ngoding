<?php
/**
 * Dialog konfirmasi hapus: pengguna harus mengetik nama item (PRD-admin §4.1).
 * Satu dialog per halaman (render sekali). Pemicu:
 *   <button type="button" data-confirm-delete data-name="Nama item" data-form="id-form-hapus">Hapus</button>
 * Form target (method POST, memuat csrf_field()) dikirim setelah nama cocok.
 */
?>
<dialog id="confirm-delete" class="w-full max-w-md rounded-md border border-border bg-background p-0 shadow-md backdrop:bg-text-primary/40" aria-labelledby="cd-title">
  <form method="dialog" class="flex flex-col gap-4 p-6" id="cd-form">
    <div class="flex items-start gap-3">
      <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-danger-soft text-danger"><?= icon('trash-2') ?></span>
      <div>
        <h2 id="cd-title" class="font-headline text-title-md text-text-primary">Hapus item ini?</h2>
        <p class="text-body-sm text-text-secondary">Tindakan ini tidak dapat dibatalkan. Ketik <strong class="font-semibold text-text-primary" id="cd-name"></strong> untuk melanjutkan.</p>
      </div>
    </div>
    <input id="cd-input" type="text" class="input" autocomplete="off" aria-label="Ketik nama item untuk konfirmasi">
    <div class="flex justify-end gap-2">
      <button type="button" class="btn-ghost" data-cd-cancel>Batal</button>
      <button type="button" class="btn-danger-solid" id="cd-submit" disabled>Hapus</button>
    </div>
  </form>
</dialog>
