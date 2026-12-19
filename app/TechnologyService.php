<?php
declare(strict_types=1);

/** Layar Teknologi & Skill: langsung ke DB lewat Store (+ merge, reorder). */
final class TechnologyService
{
    /** Kategori dari tabel technology_categories (dinamis), urut sesuai sort_order. @return array<string,string> slug => label */
    public static function categories(): array
    {
        return TechnologyCategoryService::map();
    }

    /** @return list<array> */
    public function all(): array
    {
        return array_map([self::class, 'hydrate'], $this->load());
    }

    /** Bentuk kanonik dari DB (sama dengan respons admin API lama). */
    private function load(?int $id = null): array
    {
        $rows = Store::rows(
            'SELECT t.*, (SELECT COUNT(*) FROM project_technologies pt JOIN datawebsite d ON d.id = pt.project_id WHERE pt.technology_id = t.id AND d.deleted_at IS NULL) AS project_count,
                    (SELECT COUNT(*) FROM experience_technologies et WHERE et.technology_id = t.id) AS experience_count
             FROM technologies t ' . ($id ? 'WHERE t.id = ? ' : '') . 'ORDER BY t.sort_order, t.name',
            $id ? [$id] : []
        );
        if (!$rows) {
            return [];
        }
        $aliases = [];
        foreach (Store::rows('SELECT alias, technology_id FROM technology_aliases WHERE technology_id IN (?) ORDER BY alias', [array_column($rows, 'id')]) as $a) {
            $aliases[$a['technology_id']][] = $a['alias'];
        }
        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'], 'name' => $r['name'], 'slug' => $r['slug'], 'category' => $r['category'], 'icon' => $r['icon'] ?: null,
            'show_in_skills' => (bool) $r['show_in_skills'], 'sort_order' => (int) $r['sort_order'],
            'aliases' => $aliases[$r['id']] ?? [],
            'project_count' => (int) $r['project_count'], 'experience_count' => (int) $r['experience_count'],
        ], $rows);
    }

    private static function shape(): array
    {
        return [
            'name' => Validate::string(['required' => true, 'max' => 80]),
            'slug' => Validate::string(['max' => 80, 'pattern' => '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'patternMessage' => 'huruf kecil, angka, dan tanda hubung']),
            'category' => Validate::string(['max' => 64]),   // kosong = belum dikategorikan; keanggotaan dicek di save()
            'icon' => Validate::string(['max' => 255]),
            'show_in_skills' => Validate::bool(),
            'sort_order' => Validate::int(['min' => 0]),
            'aliases' => Validate::array(Validate::string(['min' => 1, 'max' => 100]), ['max' => 30]),
        ];
    }

    /** @throws ServiceException validasi gagal / tidak ditemukan */
    public function save(?int $id, array $item): array
    {
        if ($id !== null && !Store::row('SELECT id FROM technologies WHERE id = ?', [$this->id($id)])) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
        $v = Validate::run(self::shape(), self::toBody($item));
        $v['slug'] = ($v['slug'] ?? null) ?: Store::slugify($v['name']);
        if ($v['slug'] === '') {
            throw new ServiceException('validation', 'Validasi gagal.', 422, ['name' => 'tidak bisa dibuat slug']);
        }
        $errors = [];
        if (($v['category'] ?? null) !== null && !isset(self::categories()[$v['category']])) {
            $errors['category'] = 'kategori tidak dikenal';
        }
        foreach (['name', 'slug'] as $f) {
            if (array_filter(Store::rows("SELECT id FROM technologies WHERE $f = ?", [$v[$f]]), static fn ($r) => (int) $r['id'] !== $id)) {
                $errors[$f] = 'sudah dipakai';
            }
        }
        if ($errors) {
            throw new ServiceException('validation', 'Validasi gagal.', 422, $errors);
        }
        $new = $id === null;
        $show = array_key_exists('show_in_skills', $v) ? (int) (bool) $v['show_in_skills'] : ($new && ($v['category'] ?? null) === 'method' ? 0 : 1);
        $vals = [$v['name'], $v['slug'], ($v['category'] ?? null) ?: null, ($v['icon'] ?? null) ?: null, $show, $v['sort_order'] ?? 0];
        return Store::tx(function () use ($new, &$id, $vals, $v): array {
            if ($new) {
                Store::exec('INSERT INTO technologies (name, slug, category, icon, show_in_skills, sort_order) VALUES (?, ?, ?, ?, ?, ?)', $vals);
                $id = (int) db()->lastInsertId();
            } else {
                Store::exec('UPDATE technologies SET name = ?, slug = ?, category = ?, icon = ?, show_in_skills = ?, sort_order = ? WHERE id = ?', [...$vals, $id]);
            }
            foreach (array_unique([$v['name'], $v['slug'], ...($v['aliases'] ?? [])]) as $alias) {
                Store::exec('INSERT IGNORE INTO technology_aliases (alias, technology_id) VALUES (?, ?)', [$alias, $id]);
            }
            Store::audit('technologies', $id, $new ? 'create' : 'update');
            return $this->load($id)[0];
        });
    }

    /** Ditolak (field "technology") jika teknologi masih dipakai: gabungkan dulu. */
    public function delete(int $id): void
    {
        $item = $this->load($this->id($id))[0] ?? null;
        if (!$item) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
        $rel = (int) Store::row('SELECT (SELECT COUNT(*) FROM project_technologies WHERE technology_id = ?) + (SELECT COUNT(*) FROM experience_technologies WHERE technology_id = ?) AS n', [$id, $id])['n'];
        if ($item['project_count'] + $item['experience_count'] > 0 || $rel > 0) {
            throw new ServiceException('validation', 'Teknologi masih dipakai.', 409, ['technology' => 'masih dipakai; gunakan Gabungkan']);
        }
        Store::tx(function () use ($id): void {
            Store::exec('DELETE FROM technologies WHERE id = ?', [$id]);
            Store::audit('technologies', $id, 'delete');
        });
    }

    /** @return array{moved:array{projects:int,experiences:int}} */
    public function merge(int $from, int $into): array
    {
        $errors = [];
        if ($from > 0 && $from === $into) {
            $errors['into_id'] = 'tidak boleh sama dengan from_id';
        }
        if ($from < 1) { $errors['from_id'] = 'minimal 1'; }
        if ($into < 1) { $errors['into_id'] ??= 'minimal 1'; }
        if ($errors) {
            throw new ServiceException('validation', 'Validasi gagal.', 422, $errors);
        }
        $rows = array_column(Store::rows('SELECT id, name, slug FROM technologies WHERE id IN (?)', [[$from, $into]]), null, 'id');
        if (!isset($rows[$from])) { $errors['from_id'] = 'tidak ditemukan'; }
        if (!isset($rows[$into])) { $errors['into_id'] = 'tidak ditemukan'; }
        if ($errors) {
            throw new ServiceException('validation', 'Validasi gagal.', 422, $errors);
        }
        $src = $rows[$from];
        return Store::tx(function () use ($from, $into, $src): array {
            $p = (int) Store::row('SELECT COUNT(*) AS n FROM project_technologies WHERE technology_id = ?', [$from])['n'];
            $e = (int) Store::row('SELECT COUNT(*) AS n FROM experience_technologies WHERE technology_id = ?', [$from])['n'];
            Store::exec('INSERT IGNORE INTO project_technologies (project_id, technology_id) SELECT project_id, ? FROM project_technologies WHERE technology_id = ?', [$into, $from]);
            Store::exec('DELETE FROM project_technologies WHERE technology_id = ?', [$from]);
            Store::exec('INSERT IGNORE INTO experience_technologies (experience_id, technology_id) SELECT experience_id, ? FROM experience_technologies WHERE technology_id = ?', [$into, $from]);
            Store::exec('DELETE FROM experience_technologies WHERE technology_id = ?', [$from]);
            Store::exec('UPDATE technology_aliases SET technology_id = ? WHERE technology_id = ?', [$into, $from]);
            foreach ([$src['name'], $src['slug']] as $alias) {
                Store::exec('INSERT IGNORE INTO technology_aliases (alias, technology_id) VALUES (?, ?)', [$alias, $into]);
            }
            Store::exec('DELETE FROM technologies WHERE id = ?', [$from]);
            Store::audit('technologies', $from, 'merge');
            return ['moved' => ['projects' => $p, 'experiences' => $e]];
        });
    }

    /** @param list<int> $ids */
    public function reorder(array $ids): void
    {
        foreach ($ids as $id) {
            $this->id((int) $id);
        }
        if ($ids) {
            Store::reorder('technologies', array_map('intval', array_values($ids)));
        }
    }

    /**
     * Seret-dan-lepas: pindahkan teknologi ke kategori ($category null/'' = belum dikategorikan) pada urutan $orderedIds
     * (id penghuni kategori itu setelah dilepas, termasuk $id). Urutan global dibentuk ulang: kategori mengikuti
     * urutan kategori, belum-dikategorikan di akhir.
     * @param list<int> $orderedIds
     */
    public function place(int $id, ?string $category, array $orderedIds): void
    {
        $category = ($category === null || $category === '') ? null : $category;
        if ($category !== null && !isset(self::categories()[$category])) {
            throw new ServiceException('validation', 'Kategori tidak dikenal.', 422, ['category' => 'kategori tidak dikenal']);
        }
        $this->id($id);
        Store::tx(function () use ($id, $category, $orderedIds): void {
            if (!Store::row('SELECT id FROM technologies WHERE id = ?', [$id])) {
                throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
            }
            Store::exec('UPDATE technologies SET category = ? WHERE id = ?', [$category, $id]);
            $orderedIds = array_values(array_unique(array_map('intval', $orderedIds)));
            $rows = Store::rows('SELECT id, category FROM technologies ORDER BY sort_order, name');
            $by = [];
            foreach ($rows as $r) { $by[(string) ($r['category'] ?? '')][] = (int) $r['id']; }
            $key = (string) ($category ?? '');
            $mine = array_values(array_intersect($orderedIds, $by[$key] ?? []));
            $by[$key] = array_merge($mine, array_values(array_diff($by[$key] ?? [], $mine)));
            $all = [];
            foreach ([...array_keys(self::categories()), ''] as $ck) { array_push($all, ...($by[(string) $ck] ?? [])); }
            Store::reorder('technologies', $all);
            Store::audit('technologies', $id, 'update');
        });
    }

    public static function blank(): array
    {
        return ['id' => null, 'name' => '', 'slug' => '', 'category' => '', 'icon' => '', 'show_in_skills' => true, 'sort_order' => null, 'aliases' => [], 'project_count' => 0, 'experience_count' => 0];
    }

    public static function hydrate(array $x): array
    {
        return [
            'id' => isset($x['id']) ? (int) $x['id'] : null,
            'name' => (string) ($x['name'] ?? ''),
            'slug' => (string) ($x['slug'] ?? ''),
            'category' => (string) ($x['category'] ?? ''),
            'icon' => (string) ($x['icon'] ?? ''),
            'show_in_skills' => !empty($x['show_in_skills']),
            'sort_order' => (int) ($x['sort_order'] ?? 0),
            'aliases' => array_values(array_map('strval', (array) ($x['aliases'] ?? []))),
            'project_count' => (int) ($x['project_count'] ?? 0),
            'experience_count' => (int) ($x['experience_count'] ?? 0),
        ];
    }

    public static function fromPost(array $p, ?array $existing = null): array
    {
        $s = static fn ($v): string => is_string($v) ? trim($v) : '';
        $it = self::blank();
        $it['id'] = $existing['id'] ?? null;
        $it['sort_order'] = $existing['sort_order'] ?? null;
        $it['project_count'] = $existing['project_count'] ?? 0;
        $it['experience_count'] = $existing['experience_count'] ?? 0;
        $it['name'] = $s($p['name'] ?? '');
        $it['slug'] = strtolower($s($p['slug'] ?? ''));
        $it['category'] = $s($p['category'] ?? '');
        $it['icon'] = $s($p['icon'] ?? '');
        $it['show_in_skills'] = !empty($p['show_in_skills']);
        $aliases = [];
        foreach (preg_split('/[,\n]+/', (string) ($p['aliases'] ?? '')) ?: [] as $a) {
            $a = trim($a);
            if ($a !== '' && !in_array(mb_strtolower($a), array_map('mb_strtolower', $aliases), true)) {
                $aliases[] = $a;
            }
        }
        $it['aliases'] = $aliases;
        return $it;
    }

    public static function toBody(array $it): array
    {
        $n = static fn ($v) => ($v === null || $v === '') ? null : $v;
        return [
            'name' => $n($it['name'] ?? null),
            'slug' => $n($it['slug'] ?? null),   // kosong -> API membuat dari nama
            'category' => $n($it['category'] ?? null),
            'icon' => $n($it['icon'] ?? null),
            'show_in_skills' => !empty($it['show_in_skills']),
            'sort_order' => (int) ($it['sort_order'] ?? 0),
            'aliases' => array_values($it['aliases'] ?? []),
        ];
    }

    private function id(int $id): int
    {
        if ($id <= 0) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
        return $id;
    }
}
