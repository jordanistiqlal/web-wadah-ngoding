<?php
declare(strict_types=1);

/** Layar Bahasa: langsung ke DB lewat Store (tabel language_skills + terjemahan). */
final class LanguageService
{
    public const LEVELS = ['native' => 'Penutur asli', 'professional' => 'Profesional', 'intermediate' => 'Menengah', 'basic' => 'Dasar'];
    public const CEFR = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'];
    private const LOCALES = ['id', 'en'];

    /** @return list<array> */
    public function all(): array
    {
        return array_map([self::class, 'hydrate'], $this->load());
    }

    /** Bentuk kanonik dari DB (sama dengan respons admin API lama). @param list<string>|null $ids */
    private function load(?array $ids = null): array
    {
        $rows = Store::rows('SELECT * FROM language_skills ' . ($ids ? 'WHERE id IN (?) ' : '') . 'ORDER BY sort_order, code', $ids ? [$ids] : []);
        if (!$rows) {
            return [];
        }
        $trs = [];
        foreach (Store::rows('SELECT language_skill_id, locale, name FROM language_skill_translations WHERE language_skill_id IN (?)', [array_column($rows, 'id')]) as $t) {
            $trs[$t['language_skill_id']][$t['locale']] = ['name' => $t['name']];
        }
        return array_map(static function (array $r) use ($trs): array {
            $translations = ['id' => $trs[$r['id']]['id'] ?? null, 'en' => $trs[$r['id']]['en'] ?? null];
            $status = [];
            foreach (self::LOCALES as $l) {
                $status[$l] = $translations[$l] !== null && Store::filled($translations[$l]['name']);
            }
            return [
                'id' => $r['id'], 'code' => $r['code'], 'level' => $r['level'], 'cefr' => $r['cefr'] ?: null,
                'score_1_5' => $r['score_1_5'] === null ? null : 0 + $r['score_1_5'],
                'visible' => (bool) $r['visible'], 'sort_order' => (int) $r['sort_order'],
                'translations' => $translations, 'translation_status' => $status,
            ];
        }, $rows);
    }

    private static function shape(): array
    {
        $name = Validate::object(['name' => Validate::string(['max' => 100])]);
        return [
            'code' => Validate::string(['required' => true, 'pattern' => '/^[a-z]{2,8}$/', 'patternMessage' => 'huruf kecil 2-8 karakter']),
            'level' => Validate::enum(['native', 'professional', 'intermediate', 'basic'], ['required' => true]),
            'cefr' => Validate::enum(self::CEFR),
            'score_1_5' => Validate::int(['min' => 1, 'max' => 5]),
            'visible' => Validate::bool(),
            'sort_order' => Validate::int(['min' => 0]),
            'translations' => Validate::object(['id' => $name, 'en' => $name]),
        ];
    }

    /** @throws ServiceException validasi gagal / tidak ditemukan */
    public function save(?string $id, array $item): array
    {
        if ($id !== null) {
            $this->assertUuid($id);
            if (!Store::row('SELECT id FROM language_skills WHERE id = ?', [$id])) {
                throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
            }
        }
        $v = Validate::run(self::shape(), self::toBody($item), static function (array $val, array &$errors) use ($id): void {
            if ($id === null) {   // saat membuat, minimal satu nama
                $names = array_filter((array) ($val['translations'] ?? []), static fn ($x) => is_array($x) && Store::filled($x['name'] ?? null));
                if (!$names) {
                    $errors['translations'] = 'isi nama minimal satu bahasa (id atau en)';
                }
            }
        });
        $taken = Store::rows('SELECT id FROM language_skills WHERE code = ?', [$v['code']]);
        if (array_filter($taken, static fn ($r) => $r['id'] !== $id)) {
            throw new ServiceException('validation', 'Validasi gagal.', 422, ['code' => 'sudah dipakai']);
        }
        $new = $id === null;
        $id ??= Store::uuid();
        $vals = [$v['code'], $v['level'], $v['cefr'] ?? null, $v['score_1_5'] ?? null, array_key_exists('visible', $v) ? (int) (bool) $v['visible'] : 1, $v['sort_order'] ?? 0];
        Store::tx(function () use ($new, $id, $vals, $v): void {
            if ($new) {
                Store::exec('INSERT INTO language_skills (code, level, cefr, score_1_5, visible, sort_order, id) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$vals, $id]);
            } else {
                Store::exec('UPDATE language_skills SET code = ?, level = ?, cefr = ?, score_1_5 = ?, visible = ?, sort_order = ? WHERE id = ?', [...$vals, $id]);
            }
            foreach (self::LOCALES as $loc) {
                if (!array_key_exists($loc, (array) ($v['translations'] ?? []))) {
                    continue;
                }
                $tr = $v['translations'][$loc];
                if ($tr === null || !Store::filled($tr['name'] ?? null)) {
                    Store::exec('DELETE FROM language_skill_translations WHERE language_skill_id = ? AND locale = ?', [$id, $loc]);
                } else {
                    Store::exec('INSERT INTO language_skill_translations (language_skill_id, locale, name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name)', [$id, $loc, $tr['name']]);
                }
            }
            Store::audit('languages', $id, $new ? 'create' : 'update');
        });
        return $this->load([$id])[0];
    }

    public function delete(string $id): void
    {
        $this->assertUuid($id);
        if (!Store::row('SELECT id FROM language_skills WHERE id = ?', [$id])) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
        Store::tx(function () use ($id): void {
            Store::exec('DELETE FROM language_skills WHERE id = ?', [$id]);
            Store::audit('languages', $id, 'delete');
        });
    }

    /** @param list<string> $ids urutan baru */
    public function reorder(array $ids): void
    {
        foreach ($ids as $id) {
            $this->assertUuid((string) $id);
        }
        if ($ids) {
            Store::reorder('languages', array_map('strval', array_values($ids)));
        }
    }

    public static function blank(): array
    {
        return ['id' => null, 'code' => '', 'level' => 'professional', 'cefr' => '', 'score_1_5' => '', 'visible' => true, 'sort_order' => null, 'name_id' => '', 'name_en' => '', 'status' => ['id' => false, 'en' => false]];
    }

    public static function hydrate(array $x): array
    {
        return [
            'id' => $x['id'] ?? null,
            'code' => (string) ($x['code'] ?? ''),
            'level' => (string) ($x['level'] ?? ''),
            'cefr' => (string) ($x['cefr'] ?? ''),
            'score_1_5' => isset($x['score_1_5']) ? (string) $x['score_1_5'] : '',
            'visible' => !empty($x['visible']),
            'sort_order' => (int) ($x['sort_order'] ?? 0),
            'name_id' => (string) ($x['translations']['id']['name'] ?? ''),
            'name_en' => (string) ($x['translations']['en']['name'] ?? ''),
            'status' => ['id' => !empty($x['translation_status']['id']), 'en' => !empty($x['translation_status']['en'])],
        ];
    }

    public static function fromPost(array $p, ?array $existing = null): array
    {
        $s = static fn ($v): string => is_string($v) ? trim($v) : '';
        $it = self::blank();
        $it['id'] = $existing['id'] ?? null;
        $it['sort_order'] = $existing['sort_order'] ?? null;
        $it['code'] = strtolower($s($p['code'] ?? ''));
        $it['level'] = $s($p['level'] ?? '');
        $it['cefr'] = $s($p['cefr'] ?? '');
        $it['score_1_5'] = $s($p['score_1_5'] ?? '');
        $it['visible'] = !empty($p['visible']);
        $it['name_id'] = $s($p['name_id'] ?? '');
        $it['name_en'] = $s($p['name_en'] ?? '');
        return $it;
    }

    public static function toBody(array $it): array
    {
        $n = static fn ($v) => ($v === null || $v === '') ? null : $v;
        $score = (string) ($it['score_1_5'] ?? '');
        return [
            'code' => $n($it['code'] ?? null),
            'level' => $n($it['level'] ?? null),
            'cefr' => $n($it['cefr'] ?? null),
            // bukan angka -> kirim apa adanya agar API menolak di field yang tepat
            'score_1_5' => $score === '' ? null : (ctype_digit($score) ? (int) $score : $score),
            'visible' => !empty($it['visible']),
            'sort_order' => (int) ($it['sort_order'] ?? 0),
            'translations' => [
                'id' => ($it['name_id'] ?? '') === '' ? null : ['name' => $it['name_id']],
                'en' => ($it['name_en'] ?? '') === '' ? null : ['name' => $it['name_en']],
            ],
        ];
    }

    private function assertUuid(string $id): void
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
    }
}
