<?php
declare(strict_types=1);

use Aws\S3\S3Client;

/**
 * Akses S3-compatible (is3.cloudhost.id): URL presigned, upload, dan hapus objek.
 * Sub-fase 3c: URL thumbnail + hapus objek. Upload (MIME finfo, 2 MB, WebP) menyusul di 3d.
 */
final class S3Storage
{
    private static ?S3Client $client = null;

    public const MAX_BYTES = 2 * 1024 * 1024;
    private const MIME_EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** Validasi upload (kode error, ukuran, ekstensi, MIME sungguhan via finfo). Pesan error atau null jika valid. */
    public static function validateImage(string $tmp, string $name, int $size, int $error): ?string
    {
        $label = '"' . mb_substr(preg_replace('/[^\\p{L}\\p{N}._ -]/u', '', $name) ?? '', 0, 60) . '"';
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return "File $label terlalu besar. Maksimal 2 MB.";
        }
        if ($error !== UPLOAD_ERR_OK) {
            return "File $label gagal diunggah (kode $error).";
        }
        if ($size > self::MAX_BYTES || (is_file($tmp) && filesize($tmp) > self::MAX_BYTES)) {
            return "File $label terlalu besar. Maksimal 2 MB.";
        }
        if (!is_uploaded_file($tmp) && !(defined('APP_TESTING') && APP_TESTING)) {
            return "File $label tidak valid.";
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'jfif', 'png', 'webp'], true)) {
            return "File $label bukan gambar yang diizinkan. Gunakan JPG, PNG, atau WebP.";
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!isset(self::MIME_EXT[$mime])) {
            return "File $label bukan gambar yang valid (isi file bukan JPG/PNG/WebP).";
        }
        return null;
    }

    /**
     * Unggah gambar yang SUDAH divalidasi. Nama acak, ekstensi dari MIME terdeteksi (bukan dari nama asli).
     * @throws RuntimeException jika gagal
     */
    public static function putImage(string $tmp, string $folder = 'projects'): string
    {
        return self::upload($tmp, $folder, false);
    }

    /** Folder objek yang dibaca publik tanpa tanda tangan (foto profil). */
    public const PUBLIC_FOLDER = 'profile';

    /**
     * Unggah gambar yang SUDAH divalidasi dengan ACL public-read; mengembalikan URL publik permanen (tidak kedaluwarsa).
     * @throws RuntimeException jika gagal
     */
    public static function putPublicImage(string $tmp): string
    {
        return self::publicUrl(self::PUBLIC_FOLDER . '/' . self::upload($tmp, self::PUBLIC_FOLDER, true));
    }

    /** URL publik objek: AWS_URL (atau AWS_ENDPOINT) + bucket (path-style) atau bucket sebagai subdomain. */
    public static function publicUrl(string $key): string
    {
        $base = rtrim((string) (($_ENV['AWS_URL'] ?? '') !== '' ? $_ENV['AWS_URL'] : ($_ENV['AWS_ENDPOINT'] ?? '')), '/');
        $bucket = (string) ($_ENV['AWS_BUCKET'] ?? '');
        if ($base === '' || $bucket === '') {
            throw new RuntimeException('AWS_URL/AWS_ENDPOINT atau AWS_BUCKET belum dikonfigurasi.');
        }
        $key = implode('/', array_map('rawurlencode', explode('/', $key)));
        if (filter_var($_ENV['AWS_USE_PATH_STYLE_ENDPOINT'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
            return "$base/$bucket/$key";
        }
        return preg_replace('#^(https?://)#i', '$1' . $bucket . '.', $base) . '/' . $key;
    }

    /** Hapus objek publik milik kita berdasarkan URL-nya. URL luar (bukan dari bucket ini) diabaikan. */
    public static function deletePublicUrl(?string $url): bool
    {
        if (!$url) {
            return false;
        }
        try {
            $prefix = self::publicUrl(self::PUBLIC_FOLDER . '/');
        } catch (RuntimeException $e) {
            return false;
        }
        if (!str_starts_with($url, $prefix)) {
            return false;
        }
        $name = rawurldecode(substr($url, strlen($prefix)));
        return preg_match('/^[A-Za-z0-9._-]+$/', $name) === 1 && self::delete($name, self::PUBLIC_FOLDER);
    }

    private static function upload(string $tmp, string $folder, bool $public): string
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!isset(self::MIME_EXT[$mime]) || empty($_ENV['AWS_BUCKET'])) {
            throw new RuntimeException('Gambar tidak valid atau bucket belum dikonfigurasi.');
        }
        $name = bin2hex(random_bytes(10)) . '_' . time() . '.' . self::MIME_EXT[$mime];
        try {
            self::client()->putObject([
                'Bucket' => $_ENV['AWS_BUCKET'], 'Key' => $folder . '/' . $name,
                'SourceFile' => $tmp, 'ContentType' => $mime,
            ] + ($public ? ['ACL' => 'public-read'] : []));
        } catch (Throwable $e) {
            error_log('S3Storage::upload: ' . $e->getMessage());
            throw new RuntimeException('Gagal mengunggah gambar ke penyimpanan.');
        }
        return $name;
    }

    private static function client(): S3Client
    {
        return self::$client ??= new S3Client([
            'version'                 => 'latest',
            'region'                  => $_ENV['AWS_DEFAULT_REGION'] ?? 'SouthJkt-a',
            'endpoint'                => rtrim((string) ($_ENV['AWS_ENDPOINT'] ?? ''), '/'),
            'use_path_style_endpoint' => filter_var($_ENV['AWS_USE_PATH_STYLE_ENDPOINT'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'signature_version'       => 'v4',
            'credentials'             => ['key' => $_ENV['AWS_ACCESS_KEY_ID'] ?? '', 'secret' => $_ENV['AWS_SECRET_ACCESS_KEY'] ?? ''],
        ]);
    }

    /** URL bertanda tangan sementara (penandatanganan lokal, tanpa request jaringan). '' jika gagal/kosong. */
    public static function presignedUrl(?string $filename, string $folder = 'projects', string $ttl = '+15 minutes'): string
    {
        if (!$filename || empty($_ENV['AWS_BUCKET'])) {
            return '';
        }
        try {
            $cmd = self::client()->getCommand('GetObject', ['Bucket' => $_ENV['AWS_BUCKET'], 'Key' => $folder . '/' . $filename]);
            return (string) self::client()->createPresignedRequest($cmd, $ttl)->getUri();
        } catch (Throwable $e) {
            error_log('S3Storage::presignedUrl: ' . $e->getMessage());
            return '';
        }
    }

    public static function delete(?string $filename, string $folder = 'projects'): bool
    {
        if (!$filename || empty($_ENV['AWS_BUCKET'])) {
            return false;
        }
        try {
            self::client()->deleteObject(['Bucket' => $_ENV['AWS_BUCKET'], 'Key' => $folder . '/' . $filename]);
            return true;
        } catch (Throwable $e) {
            error_log('S3Storage::delete: ' . $e->getMessage());
            return false;
        }
    }
}
