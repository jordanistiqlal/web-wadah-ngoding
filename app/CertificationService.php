<?php
declare(strict_types=1);

/** Layar Sertifikasi: langsung ke DB lewat Store (+ reorder). */
final class CertificationService
{
    public const CATEGORIES = ['language' => 'Bahasa', 'technical' => 'Teknis', 'course' => 'Kursus'];
    private const COLS = ['category', 'language_skill_id', 'name', 'issuer', 'score', 'score_max', 'issued_at', 'expires_at', 'credential_id', 'verify_url', 'file_url'];

    /** @return list<array> */
    public function all(): array
    {
        return array_map([self::class, 'hydrate'], array_map([self::class, 'present'], Store::rows('SELECT * FROM certifications ORDER BY sort_order, issued_at DESC, name')));
    }

    /** Bentuk kanonik (sama dengan respons admin API lama). */
    private static function present(array $r): array
    {
        return PublicApi::certData($r) + ['visible' => (bool) $r['visible'], 'sort_order' => (int) $r['sort_order']];
    }

    private static function shape(): array
    {
        return [
            'category' => Validate::enum(array_keys(self::CATEGORIES), ['required' => true]),
            'language_skill_id' => Validate::string(['pattern' => '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', 'patternMessage' => 'harus UUID']),
            'name' => Validate::string(['required' => true, 'max' => 255]),
            'issuer' => Validate::string(['max' => 255]),
            'score' => Validate::number(['min' => 0]),
            'score_max' => Validate::number(['min' => 0]),
            'issued_at' => Validate::date(),
            'expires_at' => Validate::date(),
            'credential_id' => Validate::string(['max' => 128]),
            'verify_url' => Validate::url(['max' => 500]),
            'file_url' => Validate::url(['max' => 500]),
            'visible' => Validate::bool(),
            'sort_order' => Validate::int(['min' => 0]),
        ];
    }

    /** @throws ServiceException validasi gagal / tidak ditemukan */
    public function save(?string $id, array $item): array
    {
        if ($id !== null) {
            $this->assertUuid($id);
            if (!Store::row('SELECT id FROM certifications WHERE id = ?', [$id])) {
                throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
            }
        }
        $v = Validate::run(self::shape(), self::toBody($item), static function (array $val, array &$errors): void {
            if (isset($val['score'], $val['score_max']) && $val['score'] > $val['score_max']) {
                $errors['score'] = 'tidak boleh lebih besar dari score_max';
            }
            if (!empty($val['issued_at']) && !empty($val['expires_at']) && $val['expires_at'] < $val['issued_at']) {
                $errors['expires_at'] = 'tidak boleh sebelum issued_at';
            }
        });
        if (!empty($v['language_skill_id']) && !Store::row('SELECT id FROM language_skills WHERE id = ?', [$v['language_skill_id']])) {
            throw new ServiceException('validation', 'Validasi gagal.', 422, ['language_skill_id' => 'tidak ditemukan']);
        }
        $vals = [...array_map(static fn ($c) => $v[$c] ?? null, self::COLS), array_key_exists('visible', $v) ? (int) (bool) $v['visible'] : 1, $v['sort_order'] ?? 0];
        $new = $id === null;
        $id ??= Store::uuid();
        Store::tx(function () use ($new, $id, $vals): void {
            if ($new) {
                Store::exec('INSERT INTO certifications (' . implode(', ', self::COLS) . ', visible, sort_order, id) VALUES (' . implode(', ', array_fill(0, count(self::COLS) + 3, '?')) . ')', [...$vals, $id]);
            } else {
                Store::exec('UPDATE certifications SET ' . implode(', ', array_map(static fn ($c) => "$c = ?", self::COLS)) . ', visible = ?, sort_order = ? WHERE id = ?', [...$vals, $id]);
            }
            Store::audit('certifications', $id, $new ? 'create' : 'update');
        });
        return self::present(Store::row('SELECT * FROM certifications WHERE id = ?', [$id]));
    }

    public function delete(string $id): void
    {
        $this->assertUuid($id);
        if (!Store::row('SELECT id FROM certifications WHERE id = ?', [$id])) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
        Store::tx(function () use ($id): void {
            Store::exec('DELETE FROM certifications WHERE id = ?', [$id]);
            Store::audit('certifications', $id, 'delete');
        });
    }

    /** @param list<string> $ids */
    public function reorder(array $ids): void
    {
        foreach ($ids as $id) {
            $this->assertUuid((string) $id);
        }
        if ($ids) {
            Store::reorder('certifications', array_map('strval', array_values($ids)));
        }
    }

    public static function blank(): array
    {
        return ['id' => null, 'category' => 'technical', 'language_skill_id' => '', 'name' => '', 'issuer' => '', 'score' => '', 'score_max' => '',
            'issued_at' => '', 'expires_at' => '', 'credential_id' => '', 'verify_url' => '', 'file_url' => '', 'visible' => true, 'sort_order' => null];
    }

    public static function hydrate(array $x): array
    {
        $b = self::blank();
        $o = [];
        foreach ($b as $k => $_) {
            $v = $x[$k] ?? $b[$k];
            $o[$k] = is_bool($b[$k]) ? (!array_key_exists($k, $x) ? $b[$k] : !empty($v)) : (is_int($b[$k] ?? null) ? (int) $v : (is_scalar($v) ? (string) $v : ''));
        }
        $o['id'] = $x['id'] ?? null;
        $o['sort_order'] = isset($x['sort_order']) ? (int) $x['sort_order'] : null;
        return $o;
    }

    public static function fromPost(array $p, ?array $existing = null): array
    {
        $s = static fn ($v): string => is_string($v) ? trim($v) : '';
        $it = self::blank();
        $it['id'] = $existing['id'] ?? null;
        $it['sort_order'] = $existing['sort_order'] ?? null;
        foreach (['category', 'language_skill_id', 'name', 'issuer', 'score', 'score_max', 'issued_at', 'expires_at', 'credential_id', 'verify_url', 'file_url'] as $k) {
            $it[$k] = $s($p[$k] ?? '');
        }
        $it['score'] = str_replace(',', '.', $it['score']);
        $it['score_max'] = str_replace(',', '.', $it['score_max']);
        // pilihan bahasa hanya bermakna untuk kategori Bahasa
        if ($it['category'] !== 'language') {
            $it['language_skill_id'] = '';
        }
        $it['visible'] = !empty($p['visible']);
        return $it;
    }

    public static function toBody(array $it): array
    {
        $n = static fn ($v) => ($v === null || $v === '') ? null : $v;
        $num = static fn ($v) => ($v === null || $v === '') ? null : (is_numeric($v) ? $v + 0 : $v);
        return [
            'category' => $n($it['category'] ?? null),
            'language_skill_id' => $n($it['language_skill_id'] ?? null),
            'name' => $n($it['name'] ?? null),
            'issuer' => $n($it['issuer'] ?? null),
            'score' => $num($it['score'] ?? null),
            'score_max' => $num($it['score_max'] ?? null),
            'issued_at' => $n($it['issued_at'] ?? null),
            'expires_at' => $n($it['expires_at'] ?? null),
            'credential_id' => $n($it['credential_id'] ?? null),
            'verify_url' => $n($it['verify_url'] ?? null),
            'file_url' => $n($it['file_url'] ?? null),
            'visible' => !empty($it['visible']),
            'sort_order' => (int) ($it['sort_order'] ?? 0),
        ];
    }

    private function assertUuid(string $id): void
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
    }
}
