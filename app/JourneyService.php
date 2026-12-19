<?php
declare(strict_types=1);

/**
 * Layar Perjalanan (experiences): langsung ke DB lewat Store (companies, positions, experience_*).
 * Validasi memakai skema yang sama dengan API Node lama (Validate).
 *
 * Bentuk "item" = bentuk GET admin API:
 *   id, type, organization, logo_url, location, website_url, start_date, end_date, is_current, visible, sort_order,
 *   positions[{id,start_date,end_date,sort,title{id,en}}], translations{id,en}, technology_ids[], project_ids[]
 */
final class JourneyService
{
    public const TYPES = ['work' => 'Kerja', 'education' => 'Pendidikan', 'others' => 'Lainnya'];
    public const LOCALES = ['id' => 'Indonesia', 'en' => 'English'];
    private const UUID_RE = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /** @return list<array> */
    public function all(?string $type = null): array
    {
        $list = $this->load();
        if ($type !== null && isset(self::TYPES[$type])) {
            $list = array_values(array_filter($list, static fn ($e) => $e['type'] === $type));
        }
        return $list;
    }

    public function find(string $id): array
    {
        $this->assertUuid($id);
        $item = $this->load([$id])[0] ?? null;
        if (!$item) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
        return $item;
    }

    // ------------------------------------------------------------------ baca (bentuk kanonik admin)

    /** @param list<string>|null $ids */
    private function load(?array $ids = null): array
    {
        if ($ids !== null && !$ids) {
            return [];
        }
        $companies = Store::rows(
            "SELECT * FROM companies c " . ($ids ? 'WHERE c.id IN (?) ' : '') . "ORDER BY c.sort_order ASC, COALESCE(c.end_date, '9999-12-31') DESC, c.start_date DESC, c.created_at DESC",
            $ids ? [$ids] : []
        );
        if (!$companies) {
            return [];
        }
        $cids = array_column($companies, 'id');
        $by = static fn (array $rows, string $k): array => array_reduce($rows, static function (array $c, array $r) use ($k) { $c[(string) $r[$k]][] = $r; return $c; }, []);
        $positions = $by(Store::rows('SELECT id, induk_id, position, position_begin, position_end, `sort` FROM positions WHERE induk_id IN (?)', [$cids]), 'induk_id');
        $posTr = $by(Store::rows('SELECT pt.position_id, pt.locale, pt.title FROM position_translations pt JOIN positions p ON p.id = pt.position_id WHERE p.induk_id IN (?)', [$cids]), 'position_id');
        $expTr = $by(Store::rows('SELECT experience_id, locale, summary, highlights, degree_or_major FROM experience_translations WHERE experience_id IN (?)', [$cids]), 'experience_id');
        $techs = $by(Store::rows('SELECT experience_id, technology_id FROM experience_technologies WHERE experience_id IN (?) ORDER BY technology_id', [$cids]), 'experience_id');
        $projs = $by(Store::rows('SELECT experience_id, project_id FROM experience_projects WHERE experience_id IN (?) ORDER BY project_id', [$cids]), 'experience_id');

        $out = [];
        foreach ($companies as $c) {
            $cid = (string) $c['id'];
            $eff = PublicApi::effectivePositions($c, $positions[$cid] ?? []);
            $range = PublicApi::companyRange($c, $eff);
            $translations = [];
            foreach (array_keys(self::LOCALES) as $loc) {
                $row = null;
                foreach ($expTr[$cid] ?? [] as $r) {
                    if ($r['locale'] === $loc) { $row = $r; }
                }
                $translations[$loc] = $row ? ['summary' => $row['summary'] ?: null, 'highlights' => PublicApi::jsonList($row['highlights']), 'degree_or_major' => $row['degree_or_major'] ?: null] : null;
            }
            $outPositions = [];
            foreach ($eff as $p) {
                $title = ['id' => $p['legacy_title'] ?: null, 'en' => null];
                foreach ($posTr[(string) $p['id']] ?? [] as $tr) {
                    $title[$tr['locale']] = $tr['title'];
                }
                $outPositions[] = ['id' => $p['id'], 'start_date' => $p['start_date'], 'end_date' => $p['end_date'], 'sort' => $p['sort'], 'title' => $title];
            }
            $status = [];
            foreach (array_keys(self::LOCALES) as $loc) {
                $tr = $translations[$loc];
                $status[$loc] = ($tr && (Store::filled($tr['summary']) || $tr['highlights'] || Store::filled($tr['degree_or_major'])))
                    || (bool) array_filter($outPositions, static fn ($p) => Store::filled($p['title'][$loc] ?? null));
            }
            $out[] = [
                'id' => $c['id'], 'type' => $c['type'] ?: null, 'category' => $c['category'] ?: null, 'organization' => $c['company'],
                'logo_url' => $c['logo_url'] ?: null, 'location' => $c['location'] ?: null, 'website_url' => $c['company_link'] ?: null,
                'start_date' => $range['start_date'], 'end_date' => $range['end_date'],
                'is_current' => (bool) $c['is_current'], 'visible' => (bool) $c['visible'], 'sort_order' => (int) $c['sort_order'],
                'positions' => $outPositions, 'translations' => $translations,
                'technology_ids' => array_map(static fn ($x) => (int) $x['technology_id'], $techs[$cid] ?? []),
                'project_ids' => array_map(static fn ($x) => (int) $x['project_id'], $projs[$cid] ?? []),
                'translation_status' => $status,
            ];
        }
        return $out;
    }

    // ------------------------------------------------------------------ tulis

    private static function shape(): array
    {
        $tr = Validate::object([
            'summary' => Validate::string(['max' => 160]),
            'highlights' => Validate::array(Validate::string(['max' => 500]), ['max' => 20]),
            'degree_or_major' => Validate::string(['max' => 255]),
        ]);
        $position = Validate::object([
            'id' => Validate::string(['pattern' => self::UUID_RE, 'patternMessage' => 'harus UUID']),
            'start_date' => Validate::date(['required' => true]),
            'end_date' => Validate::date(),
            'sort' => Validate::int(['min' => 0]),
            'title' => Validate::object(['id' => Validate::string(['max' => 255]), 'en' => Validate::string(['max' => 255])], ['required' => true]),
        ]);
        return [
            'category' => Validate::string(['max' => 64, 'pattern' => '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'patternMessage' => 'slug huruf kecil/angka/strip']),
            'type' => Validate::enum(array_keys(self::TYPES), ['required' => true]),
            'organization' => Validate::string(['required' => true, 'max' => 128]),
            'logo_url' => Validate::url(['max' => 255]),
            'location' => Validate::string(['max' => 128]),
            'website_url' => Validate::url(['max' => 128]),
            'start_date' => Validate::date(),
            'end_date' => Validate::date(),
            'is_current' => Validate::bool(),
            'visible' => Validate::bool(),
            'sort_order' => Validate::int(['min' => 0]),
            'positions' => Validate::array($position, ['required' => true, 'min' => 1, 'max' => 20]),
            'translations' => Validate::object(['id' => $tr, 'en' => $tr]),
            'technology_ids' => Validate::array(Validate::int(['min' => 1]), ['max' => 100]),
            'project_ids' => Validate::array(Validate::int(['min' => 1]), ['max' => 200]),
        ];
    }

    private static function cross(array $v, array &$errors): void
    {
        if (!empty($v['start_date']) && !empty($v['end_date']) && $v['end_date'] < $v['start_date']) {
            $errors['end_date'] = 'tidak boleh sebelum start_date';
        }
        if (!empty($v['is_current']) && !empty($v['end_date'])) {
            $errors['end_date'] = 'harus kosong jika is_current';
        }
        $list = (array) ($v['positions'] ?? []);
        $latest = -1;
        foreach ($list as $i => $p) {
            if (is_array($p) && !empty($p['start_date']) && ($latest < 0 || $p['start_date'] > $list[$latest]['start_date'])) {
                $latest = $i;
            }
        }
        $seen = [];
        foreach ($list as $i => $p) {
            if (!is_array($p)) {
                continue;
            }
            if (!empty($p['id'])) {
                if (isset($seen[$p['id']])) {
                    $errors["positions.$i.id"] = 'duplikat';
                }
                $seen[$p['id']] = true;
            }
            if (!empty($p['start_date']) && !empty($p['end_date']) && $p['end_date'] < $p['start_date']) {
                $errors["positions.$i.end_date"] = 'tidak boleh sebelum start_date';
            }
            if (empty($p['end_date']) && !(!empty($v['is_current']) && $i === $latest)) {
                $errors["positions.$i.end_date"] = 'wajib diisi kecuali posisi terbaru pada experience yang is_current';
            }
            if (is_array($p['title'] ?? null) && !Store::filled($p['title']['id'] ?? null) && !Store::filled($p['title']['en'] ?? null)) {
                $errors["positions.$i.title"] = 'isi minimal satu bahasa (id atau en)';
            }
        }
    }

    /** @param list<string> $ownPositionIds */
    private static function checkRefs(array $v, array $ownPositionIds): void
    {
        $errors = [];
        foreach (['technology_ids' => 'technologies', 'project_ids' => 'datawebsite'] as $key => $table) {
            if (!empty($v[$key])) {
                $found = array_flip(array_map('intval', array_column(Store::rows("SELECT id FROM `$table` WHERE id IN (?)", [$v[$key]]), 'id')));
                $missing = array_values(array_unique(array_filter($v[$key], static fn ($id) => !isset($found[$id]))));
                if ($missing) {
                    $errors[$key] = 'id tidak ditemukan: ' . implode(', ', $missing);
                }
            }
        }
        if (!empty($v['category']) && !Store::row('SELECT slug FROM experience_categories WHERE slug = ?', [$v['category']])) {
            $errors['category'] = 'kategori tidak ditemukan';
        }
        foreach ((array) ($v['positions'] ?? []) as $i => $p) {
            if (!empty($p['id']) && !in_array($p['id'], $ownPositionIds, true)) {
                $errors["positions.$i.id"] = 'bukan posisi milik experience ini';
            }
        }
        if ($errors) {
            throw new ServiceException('validation', 'Validasi gagal.', 422, $errors);
        }
    }

    /** Simpan (buat jika $id null, ganti penuh jika ada). Mengembalikan item hasil. */
    public function save(?string $id, array $item): array
    {
        if ($id !== null) {
            $this->assertUuid($id);
            if (!Store::row('SELECT id FROM companies WHERE id = ?', [$id])) {
                throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
            }
        }
        $v = Validate::run(self::shape(), self::toBody($item), static function (array $val, array &$errors): void { self::cross($val, $errors); });
        $own = $id === null ? [] : array_column(Store::rows('SELECT id FROM positions WHERE induk_id = ?', [$id]), 'id');
        self::checkRefs($v, $own);
        $new = $id === null;
        $id ??= Store::uuid();
        Store::tx(function () use ($id, $v, $new): void {
            $this->write($id, $v, $new);
            Store::audit('experiences', $id, $new ? 'create' : 'update');
        });
        return $this->load([$id])[0];
    }

    private function write(string $id, array $v, bool $new): void
    {
        $today = gmdate('Y-m-d');
        $vis = array_key_exists('visible', $v) ? (int) (bool) $v['visible'] : 1;
        $cur = (int) (bool) ($v['is_current'] ?? false);
        // Kolom lama company_type: 'education' dikecualikan dari timeline lama.
        $legacyType = $v['type'] === 'education' ? 'education' : ((($v['category'] ?? null) ?: 'software-developer') === 'software-developer' ? 'software-developer' : 'others');
        // category tidak dikirim: baru -> turunan dari type; ubah -> dipertahankan.
        $categoryGiven = array_key_exists('category', $v);
        $category = $categoryGiven ? $v['category'] : ($new ? self::defaultCategory($v['type']) : null);
        $common = [$v['organization'], ($v['website_url'] ?? null) ?: null, $legacyType, $v['type'], ($v['logo_url'] ?? null) ?: null, ($v['location'] ?? null) ?: null,
            ($v['start_date'] ?? null) ?: null, ($v['end_date'] ?? null) ?: null, $cur, $vis, $v['sort_order'] ?? 0];
        if ($new) {
            Store::exec(
                'INSERT INTO companies (company, company_link, company_type, `type`, logo_url, location, start_date, end_date, is_current, visible, sort_order, category, id, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                [...$common, $category, $id]
            );
        } else {
            Store::exec(
                'UPDATE companies SET company = ?, company_link = ?, company_type = ?, `type` = ?, logo_url = ?, location = ?, start_date = ?, end_date = ?, is_current = ?, visible = ?, sort_order = ?, updated_at = NOW() WHERE id = ?',
                [...$common, $id]
            );
            if ($categoryGiven) {
                Store::exec('UPDATE companies SET category = ? WHERE id = ?', [$category, $id]);
            }
        }

        $keep = [];
        foreach (array_values($v['positions']) as $i => $p) {
            $pid = ($p['id'] ?? null) ?: Store::uuid();
            $keep[] = $pid;
            $legacyTitle = ($p['title']['id'] ?? null) ?: ($p['title']['en'] ?? null);
            $legacyEnd = ($p['end_date'] ?? null) ?: $today;   // position_end NOT NULL di kolom lama
            $sort = $p['sort'] ?? $i;
            if (!empty($p['id'])) {
                Store::exec('UPDATE positions SET position = ?, position_begin = ?, position_end = ?, `sort` = ?, updated_at = NOW() WHERE id = ? AND induk_id = ?', [$legacyTitle, $p['start_date'], $legacyEnd, $sort, $pid, $id]);
            } else {
                Store::exec('INSERT INTO positions (id, induk_id, position, position_begin, position_end, `sort`, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())', [$pid, $id, $legacyTitle, $p['start_date'], $legacyEnd, $sort]);
            }
            foreach (array_keys(self::LOCALES) as $loc) {
                if (!array_key_exists($loc, $p['title'])) {
                    continue;
                }
                if ($p['title'][$loc] === null) {
                    Store::exec('DELETE FROM position_translations WHERE position_id = ? AND locale = ?', [$pid, $loc]);
                } else {
                    Store::exec('INSERT INTO position_translations (position_id, locale, title) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE title = VALUES(title)', [$pid, $loc, $p['title'][$loc]]);
                }
            }
        }
        if ($keep) {
            Store::exec('DELETE FROM positions WHERE induk_id = ? AND id NOT IN (?)', [$id, $keep]);
        }
        foreach (array_keys(self::LOCALES) as $loc) {
            if (!isset($v['translations']) || !array_key_exists($loc, $v['translations'])) {
                continue;
            }
            $tr = $v['translations'][$loc];
            if ($tr === null) {
                Store::exec('DELETE FROM experience_translations WHERE experience_id = ? AND locale = ?', [$id, $loc]);
                continue;
            }
            Store::exec(
                'INSERT INTO experience_translations (experience_id, locale, summary, highlights, degree_or_major) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE summary = VALUES(summary), highlights = VALUES(highlights), degree_or_major = VALUES(degree_or_major)',
                [$id, $loc, ($tr['summary'] ?? null) ?: null, !empty($tr['highlights']) ? json_encode(array_values($tr['highlights']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, ($tr['degree_or_major'] ?? null) ?: null]
            );
        }
        if (isset($v['technology_ids'])) {
            Store::exec('DELETE FROM experience_technologies WHERE experience_id = ?', [$id]);
            foreach (array_unique($v['technology_ids']) as $tid) {
                Store::exec('INSERT INTO experience_technologies (experience_id, technology_id) VALUES (?, ?)', [$id, $tid]);
            }
        }
        if (isset($v['project_ids'])) {
            Store::exec('DELETE FROM experience_projects WHERE experience_id = ?', [$id]);
            foreach (array_unique($v['project_ids']) as $pid) {
                Store::exec('INSERT INTO experience_projects (experience_id, project_id) VALUES (?, ?)', [$id, $pid]);
            }
        }
    }

    private static function defaultCategory(string $type): string
    {
        return $type === 'education' ? 'education' : 'software-developer';
    }

    public function delete(string $id): void
    {
        $this->assertUuid($id);
        if (!Store::row('SELECT id FROM companies WHERE id = ?', [$id])) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
        Store::tx(function () use ($id): void {
            Store::exec('DELETE FROM positions WHERE induk_id = ?', [$id]);
            Store::exec('DELETE FROM companies WHERE id = ?', [$id]);
            Store::audit('experiences', $id, 'delete');
        });
    }

    /** Tampil/sembunyi: hanya menyentuh kolom visible (tidak menulis ulang posisi/terjemahan). */
    public function setVisible(string $id, bool $visible): array
    {
        $this->assertUuid($id);
        if (!Store::row('SELECT id FROM companies WHERE id = ?', [$id])) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
        Store::tx(function () use ($id, $visible): void {
            Store::exec('UPDATE companies SET visible = ?, updated_at = NOW() WHERE id = ?', [(int) $visible, $id]);
            Store::audit('experiences', $id, 'update');
        });
        return $this->find($id);
    }

    /** @param list<string> $ids urutan baru (indeks = sort_order) */
    public function reorder(array $ids): void
    {
        foreach ($ids as $id) {
            $this->assertUuid((string) $id);
        }
        if ($ids) {
            Store::reorder('experiences', array_map('strval', array_values($ids)));
        }
    }

    /** Daftar teknologi untuk picker: [{id,name,category}] */
    public function technologies(): array
    {
        return array_map(static fn ($t) => ['id' => (int) $t['id'], 'name' => (string) $t['name'], 'category' => (string) $t['category']],
            Store::rows('SELECT id, name, category FROM technologies ORDER BY sort_order, name'));
    }

    // ------------------------------------------------------------------ bentuk data

    /** Item kosong untuk form "Tambah". */
    public static function blank(): array
    {
        return [
            'id' => null, 'type' => 'work', 'category' => '', 'organization' => '', 'logo_url' => '', 'location' => '', 'website_url' => '',
            'start_date' => null, 'end_date' => null, 'is_current' => false, 'visible' => true, 'sort_order' => null,
            'positions' => [self::blankPosition()],
            'translations' => ['id' => self::blankTr(), 'en' => self::blankTr()],
            'technology_ids' => [], 'project_ids' => [],
        ];
    }

    public static function blankPosition(): array
    {
        return ['id' => null, 'start_date' => '', 'end_date' => '', 'sort' => 0, 'title' => ['id' => '', 'en' => '']];
    }

    public static function blankTr(): array
    {
        return ['summary' => '', 'highlights' => [], 'degree_or_major' => ''];
    }

    /** Samakan item dari API agar aman dirender (tidak ada null di tempat yang diharapkan string/array). */
    public static function hydrate(array $item): array
    {
        $b = self::blank();
        $out = array_merge($b, array_intersect_key($item, $b));
        foreach (['logo_url', 'location', 'website_url', 'organization'] as $k) {
            $out[$k] = (string) ($out[$k] ?? '');
        }
        $out['category'] = (string) ($item['category'] ?? '');   // slug; kosong = API menurunkan dari jenis
        $out['is_current'] = !empty($out['is_current']);
        $out['visible'] = !isset($item['visible']) || !empty($item['visible']);
        $out['positions'] = [];
        foreach ((array) ($item['positions'] ?? []) as $p) {
            $out['positions'][] = [
                'id' => $p['id'] ?? null,
                'start_date' => (string) ($p['start_date'] ?? ''),
                'end_date' => (string) ($p['end_date'] ?? ''),
                'sort' => (int) ($p['sort'] ?? 0),
                'title' => ['id' => (string) ($p['title']['id'] ?? ''), 'en' => (string) ($p['title']['en'] ?? '')],
            ];
        }
        if (!$out['positions']) {
            $out['positions'][] = self::blankPosition();
            // entri tanpa baris posisi (mis. pendidikan hasil impor): pakai periode perusahaannya
            if (!empty($item['start_date'])) {
                $out['positions'][0]['start_date'] = (string) $item['start_date'];
                $out['positions'][0]['end_date'] = !empty($item['is_current']) ? '' : (string) ($item['end_date'] ?? '');
            }
        }
        foreach (array_keys(self::LOCALES) as $loc) {
            $tr = is_array($item['translations'][$loc] ?? null) ? $item['translations'][$loc] : [];
            $out['translations'][$loc] = [
                'summary' => (string) ($tr['summary'] ?? ''),
                'highlights' => array_values(array_map('strval', (array) ($tr['highlights'] ?? []))),
                'degree_or_major' => (string) ($tr['degree_or_major'] ?? ''),
            ];
        }
        $out['technology_ids'] = array_values(array_map('intval', (array) ($item['technology_ids'] ?? [])));
        $out['project_ids'] = array_values(array_map('intval', (array) ($item['project_ids'] ?? [])));
        return $out;
    }

    /**
     * Baca $_POST menjadi item. Hanya merapikan (trim, buang baris kosong); validasi aturan bisnis ada di save()
     * (Validate), kesalahannya dipetakan ke field lewat ServiceException::fields.
     */
    public static function fromPost(array $post, ?array $existing = null): array
    {
        $s = static fn ($v): string => is_string($v) ? trim($v) : '';
        $item = self::blank();
        $item['id'] = $existing['id'] ?? null;
        $item['sort_order'] = $existing['sort_order'] ?? null;
        $item['type'] = $s($post['type'] ?? '');
        $item['category'] = $s($post['category'] ?? '');
        foreach (['organization', 'logo_url', 'location', 'website_url'] as $k) {
            $item[$k] = $s($post[$k] ?? '');
        }
        $item['visible'] = !empty($post['visible']);

        $item['positions'] = [];
        $rows = is_array($post['positions'] ?? null) ? $post['positions'] : [];
        $currentKey = isset($post['current_pos']) && is_scalar($post['current_pos']) ? (string) $post['current_pos'] : null;
        $ownPositionIds = array_column((array) ($existing['positions'] ?? []), 'id');
        foreach ($rows as $i => $r) {
            if (!is_array($r)) {
                continue;
            }
            $pid = $s($r['id'] ?? '');
            $p = [
                // id posisi hanya diterima jika milik experience ini; selain itu dianggap posisi baru
                'id' => $pid !== '' && in_array($pid, $ownPositionIds, true) ? $pid : null,
                'start_date' => $s($r['start_date'] ?? ''),
                'end_date' => $s($r['end_date'] ?? ''),
                'sort' => count($item['positions']),
                'title' => ['id' => $s($r['title_id'] ?? ''), 'en' => $s($r['title_en'] ?? '')],
            ];
            if ($currentKey !== null && (string) $i === $currentKey) {
                $p['end_date'] = '';
                $item['is_current'] = true;
            }
            // baris yang sama sekali kosong diabaikan
            if ($p['start_date'] === '' && $p['end_date'] === '' && $p['title']['id'] === '' && $p['title']['en'] === '') {
                continue;
            }
            $item['positions'][] = $p;
        }

        foreach (array_keys(self::LOCALES) as $loc) {
            $t = is_array($post['tr'][$loc] ?? null) ? $post['tr'][$loc] : [];
            $hl = [];
            foreach ((array) ($t['highlights'] ?? []) as $h) {
                $h = $s($h);
                if ($h !== '') {
                    $hl[] = $h;
                }
            }
            $item['translations'][$loc] = [
                'summary' => $s($t['summary'] ?? ''),
                'highlights' => $hl,
                'degree_or_major' => $s($t['degree_or_major'] ?? ''),
            ];
        }
        // Pendidikan tidak punya jabatan: judul posisi diisi dari jurusan/gelar (fallback nama institusi).
        if ($item['type'] === 'education') {
            foreach ($item['positions'] as &$p) {
                foreach (array_keys(self::LOCALES) as $loc) {
                    $p['title'][$loc] = $item['translations'][$loc]['degree_or_major'] ?: $item['translations']['id']['degree_or_major'] ?: $item['organization'];
                }
            }
            unset($p);
        }
        $ints = static fn ($v): array => array_values(array_unique(array_filter(array_map('intval', is_array($v) ? $v : []), static fn ($n) => $n > 0)));
        $item['technology_ids'] = $ints($post['technology_ids'] ?? []);
        $item['project_ids'] = $ints($post['project_ids'] ?? []);
        return $item;
    }

    /** Item -> body PUT/POST. Nilai kosong dikirim null agar API mengosongkannya (PUT = ganti penuh). */
    public static function toBody(array $item): array
    {
        $n = static fn ($v) => ($v === null || $v === '') ? null : $v;
        $positions = [];
        foreach ((array) ($item['positions'] ?? []) as $i => $p) {
            $pos = [
                'start_date' => $n($p['start_date'] ?? null),
                'end_date' => $n($p['end_date'] ?? null),
                'sort' => $i,
                'title' => ['id' => $n($p['title']['id'] ?? null), 'en' => $n($p['title']['en'] ?? null)],
            ];
            if (!empty($p['id'])) {
                $pos['id'] = $p['id'];
            }
            $positions[] = $pos;
        }
        $translations = [];
        foreach (array_keys(self::LOCALES) as $loc) {
            $t = $item['translations'][$loc] ?? null;
            $empty = !$t || ((string) ($t['summary'] ?? '') === '' && empty($t['highlights']) && (string) ($t['degree_or_major'] ?? '') === '');
            $translations[$loc] = $empty ? null : [
                'summary' => $n($t['summary']),
                'highlights' => array_values($t['highlights'] ?? []),
                'degree_or_major' => $n($t['degree_or_major']),
            ];
        }
        $isCurrent = !empty($item['is_current']);
        return array_filter([
            // kosong -> tidak dikirim: API menurunkan dari jenis (baru) atau mempertahankan (ubah). null akan MENGOSONGKAN.
            'category' => $n($item['category'] ?? null),
        ], static fn ($v) => $v !== null) + [
            'type' => $n($item['type'] ?? null),
            'organization' => $n($item['organization'] ?? null),
            'logo_url' => $n($item['logo_url'] ?? null),
            'location' => $n($item['location'] ?? null),
            'website_url' => $n($item['website_url'] ?? null),
            // start/end perusahaan tidak dikirim: API menurunkannya dari posisi
            'is_current' => $isCurrent,
            'visible' => !empty($item['visible']),
            'sort_order' => (int) ($item['sort_order'] ?? 0),
            'positions' => $positions,
            'translations' => $translations,
            'technology_ids' => array_values(array_map('intval', $item['technology_ids'] ?? [])),
            'project_ids' => array_values(array_map('intval', $item['project_ids'] ?? [])),
        ];
    }

    // ------------------------------------------------------------------ tampilan

    /** "Mei 2022 – Agu 2023" / "2023 – sekarang". */
    public static function rangeLabel(array $item): string
    {
        $fmt = static function (?string $d): string {
            if (!$d || !preg_match('/^(\d{4})-(\d{2})/', $d, $m)) {
                return '';
            }
            $bulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            return ($bulan[(int) $m[2]] ?? '') . ' ' . $m[1];
        };
        $a = $fmt($item['start_date'] ?? null);
        $b = !empty($item['is_current']) ? 'sekarang' : $fmt($item['end_date'] ?? null);
        return trim($a . ($a !== '' && $b !== '' ? ' – ' : '') . $b);
    }

    private function assertUuid(string $id): void
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
    }
}
