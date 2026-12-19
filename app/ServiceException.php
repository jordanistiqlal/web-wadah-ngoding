<?php
declare(strict_types=1);

/**
 * Error dari service admin (validasi, tidak ditemukan, konflik). Pesan SELALU aman ditampilkan ke pengguna.
 *
 * type: validation | notfound | server   (status: kode HTTP-ish, 422 validasi, 409 konflik, 404 tidak ditemukan)
 */
final class ServiceException extends RuntimeException
{
    public function __construct(
        public readonly string $type,
        string $message,
        public readonly int $status = 0,
        /** @var array<string,string> field => pesan (hanya untuk type=validation) */
        public readonly array $fields = [],
        public readonly ?string $apiCode = null,
    ) {
        parent::__construct($message, $status);
    }

    public function isValidation(): bool { return $this->type === 'validation'; }
}
