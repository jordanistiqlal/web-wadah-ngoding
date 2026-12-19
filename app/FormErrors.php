<?php
declare(strict_types=1);

/** Menerjemahkan ServiceException ke bentuk yang dipakai form: error per field + pesan ringkas. */
final class FormErrors
{
    /** @return array<string,string> field => pesan, siap dioper ke component('field', ['error' => $errors['name'] ?? null]) */
    public static function fields(ServiceException $e): array
    {
        return $e->isValidation() ? $e->fields : [];
    }

    /** Pesan ringkas berbahasa Indonesia untuk toast. */
    public static function summary(ServiceException $e): string
    {
        return match ($e->type) {
            'validation' => 'Periksa kembali field yang ditandai.',
            'notfound'   => 'Data tidak ditemukan.',
            default      => 'Terjadi kesalahan. Coba lagi nanti.',
        };
    }

}
