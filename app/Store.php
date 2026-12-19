<?php
declare(strict_types=1);

/**
 * Akses DB bersama untuk service admin dan API publik (pengganti jalur tulis lewat API Node).
 * Prepared statement saja; parameter berupa array diperluas untuk `IN (?)`.
 */
final class Store
{
    /** @return array[] */
    public static function rows(string $sql, array $params = []): array
    {
        $st = self::run($sql, $params);
        return $st->fetchAll();
    }

    public static function row(string $sql, array $params = []): ?array
    {
        return self::rows($sql, $params)[0] ?? null;
    }

    /** Menjalankan INSERT/UPDATE/DELETE; mengembalikan jumlah baris terpengaruh. */
    public static function exec(string $sql, array $params = []): int
    {
        return self::run($sql, $params)->rowCount();
    }

    /** Transaksi: commit bila $fn selesai, rollback bila melempar. Bersarang diabaikan (ikut transaksi luar). */
    public static function tx(callable $fn): mixed
    {
        $pdo = db();
        if ($pdo->inTransaction()) {
            return $fn();
        }
        $pdo->beginTransaction();
        try {
            $r = $fn();
            $pdo->commit();
            return $r;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Catatan tulis admin (tanpa body). */
    public static function audit(string $resource, int|string|null $id, string $action): void
    {
        self::exec('INSERT INTO admin_audit_log (resource, resource_id, action) VALUES (?, ?, ?)', [$resource, $id === null ? null : (string) $id, $action]);
    }

    /** Slug ASCII kecil-bertanda-hubung (port dari API Node: scripts/lib/slug.js). */
    public static function slugify(string $text, int $max = 80): string
    {
        $s = class_exists('Normalizer') ? (string) Normalizer::normalize($text, Normalizer::FORM_KD) : $text;
        $s = (string) preg_replace('/[\x{0300}-\x{036f}]/u', '', $s);
        $s = (string) preg_replace('/\([^)]*private[^)]*\)/i', ' ', $s);
        $s = strtolower(str_replace('&', ' and ', $s));
        $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
        if (strlen($s) > $max) {
            $s = substr($s, 0, $max);
            $cut = strrpos($s, '-');
            if ($cut !== false && $cut > 20) {
                $s = substr($s, 0, $cut);
            }
            $s = rtrim($s, '-');
        }
        return $s;
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    public static function isUuid(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v) === 1;
    }

    public static function filled(mixed $v): bool
    {
        return $v !== null && !(is_string($v) && trim($v) === '');
    }

    /**
     * Ubah urutan (sort_order) sekumpulan baris. $resource dipetakan ke tabel di dalam kode (bukan dari input).
     * @param list<string|int> $ids urutan baru; sort_order = indeks
     * @throws ServiceException validasi bila ada id tak valid/tidak ditemukan
     */
    public static function reorder(string $resource, array $ids): void
    {
        $cfg = ['experiences' => ['companies', 'uuid'], 'languages' => ['language_skills', 'uuid'], 'certifications' => ['certifications', 'uuid'],
            'technologies' => ['technologies', 'int'], 'projects' => ['datawebsite', 'int']][$resource] ?? null;
        if (!$cfg || !$ids || count($ids) > 500) {
            throw new ServiceException('validation', 'Daftar urutan tidak valid.', 422, ['_body' => 'harus array id (1-500 item)']);
        }
        [$table, $kind] = $cfg;
        $errors = [];
        $seen = [];
        foreach (array_values($ids) as $i => $id) {
            $ok = $kind === 'uuid' ? self::isUuid($id) : (is_int($id) ? $id > 0 : (is_string($id) && ctype_digit($id) && (int) $id > 0));
            if (!$ok) {
                $errors["$i.id"] = 'id tidak valid';
            } elseif (isset($seen[(string) $id])) {
                $errors["$i.id"] = 'duplikat';
            } else {
                $seen[(string) $id] = $kind === 'int' ? (int) $id : (string) $id;
            }
        }
        if (!$errors) {
            $found = array_flip(array_map('strval', array_column(self::rows("SELECT id FROM `$table` WHERE id IN (?)", [array_values($seen)]), 'id')));
            foreach (array_values($ids) as $i => $id) {
                if (!isset($found[(string) $id])) {
                    $errors["$i.id"] = 'tidak ditemukan';
                }
            }
        }
        if ($errors) {
            throw new ServiceException('validation', 'Daftar urutan tidak valid.', 422, $errors);
        }
        self::tx(function () use ($table, $ids, $resource): void {
            foreach (array_values($ids) as $order => $id) {
                self::exec("UPDATE `$table` SET sort_order = ? WHERE id = ?", [$order, $id]);
            }
            self::audit($resource, null, 'reorder');
        });
    }

    private static function run(string $sql, array $params): PDOStatement
    {
        $flat = [];
        $i = 0;
        $sql = (string) preg_replace_callback('/\?/', static function () use (&$i, &$flat, $params): string {
            $p = $params[$i++];
            if (is_array($p)) {
                foreach ($p as $x) {
                    $flat[] = $x;
                }
                return implode(',', array_fill(0, count($p), '?'));
            }
            $flat[] = $p;
            return '?';
        }, $sql);
        $st = db()->prepare($sql);
        foreach ($flat as $n => $v) {
            $st->bindValue($n + 1, is_bool($v) ? (int) $v : $v, is_int($v) || is_bool($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
        }
        $st->execute();
        return $st;
    }
}
