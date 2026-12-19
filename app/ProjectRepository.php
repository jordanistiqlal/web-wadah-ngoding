<?php
declare(strict_types=1);

/**
 * Satu-satunya pintu baca/tulis tabel project (datawebsite, galleries) untuk halaman baru (PRD-overview §5, A6).
 * Sumber isian admin tetap kolom lama (status '1' = publik, app/deskripsi/flow/jenis/tools). Setelah migrasi skema,
 * tiap simpan juga menyinkronkan turunannya yang dibaca API publik (sync()): slug, terjemahan `id`,
 * kategori (project_categories) dan teknologi (project_technologies). Sebelum migrasi, sync() dilewati.
 */
final class ProjectRepository
{
    public const CATEGORIES = ['Website', 'Android', 'Data Analyst', 'Artificial Intelligence', 'Decision System', 'Game Dev', 'Research', 'Novel', 'Light Novel', 'Komik', 'Lainnya..'];
    public const PER_PAGE   = [10, 25, 50];
    private const SORTS = [
        'terbaru' => 'created_at DESC, id DESC',
        'terlama' => 'created_at ASC, id ASC',
        'nama'    => 'app ASC, id ASC',
    ];

    /** @return array{total:int,public:int,private:int} */
    public static function counts(): array
    {
        $r = db()->query("SELECT COUNT(*) t, SUM(status = '1') p FROM datawebsite")->fetch();
        $total = (int) $r['t']; $public = (int) $r['p'];
        return ['total' => $total, 'public' => $public, 'private' => $total - $public];
    }

    /** @return list<array{id:int,name:string}> untuk picker project terkait (BACA saja). */
    public static function options(): array
    {
        $rows = db()->query("SELECT id, app FROM datawebsite WHERE deleted_at IS NULL ORDER BY app ASC, id ASC")->fetchAll();
        return array_map(static fn ($r) => ["id" => (int) $r["id"], "name" => stored_text($r["app"])], $rows);
    }
    /** @return int[] tahun yang ada (terbaru dulu) */
    public static function years(): array
    {
        return array_map('intval', db()->query('SELECT DISTINCT YEAR(tanggal) y FROM datawebsite WHERE tanggal IS NOT NULL ORDER BY y DESC')->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @param array{q?:string,kategori?:string,visibilitas?:string,tahun?:int,sort?:string,per?:int,page?:int} $f
     * @return array{rows:array,total:int,page:int,pages:int,per:int}
     */
    public static function list(array $f): array
    {
        $where = []; $params = [];

        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            // data lama tersimpan ter-escape HTML, jadi cari bentuk asli DAN bentuk ter-escape
            $variants = array_unique([$q, htmlspecialchars($q, ENT_QUOTES)]);
            $or = []; $i = 0;
            foreach ($variants as $v) {
                $like = '%' . addcslashes($v, '%_\\') . '%';
                foreach (['app', 'author', 'tools', 'jenis'] as $col) {
                    $k = 'q' . $i++;
                    $or[] = "$col LIKE :$k ESCAPE '\\\\'";
                    $params[$k] = $like;
                }
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        $kat = (string) ($f['kategori'] ?? '');
        if ($kat !== '' && in_array($kat, self::CATEGORIES, true)) {
            $where[] = "jenis LIKE :kat ESCAPE '\\\\'";
            $params['kat'] = '%' . addcslashes(htmlspecialchars($kat, ENT_QUOTES), '%_\\') . '%';
        }
        $vis = (string) ($f['visibilitas'] ?? '');
        if ($vis === 'public')  { $where[] = "status = '1'"; }
        if ($vis === 'private') { $where[] = "(status IS NULL OR status <> '1')"; }
        $tahun = (int) ($f['tahun'] ?? 0);
        if ($tahun > 0) { $where[] = 'YEAR(tanggal) = :tahun'; $params['tahun'] = $tahun; }

        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $order = self::SORTS[$f['sort'] ?? ''] ?? self::SORTS['terbaru'];
        $per = in_array((int) ($f['per'] ?? 10), self::PER_PAGE, true) ? (int) $f['per'] : 10;

        $st = db()->prepare("SELECT COUNT(*) FROM datawebsite $w");
        $st->execute($params);
        $total = (int) $st->fetchColumn();
        $pages = max(1, (int) ceil($total / $per));
        $page = min(max(1, (int) ($f['page'] ?? 1)), $pages);
        $offset = ($page - 1) * $per;

        $st = db()->prepare("SELECT id, app, author, gambar, jenis, tools, tanggal, status FROM datawebsite $w ORDER BY $order LIMIT $per OFFSET $offset");
        $st->execute($params);
        return ['rows' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per' => $per];
    }

    /** Ubah visibilitas. @param int[] $ids @return int jumlah baris yang berubah */
    public static function setVisibility(array $ids, bool $public): int
    {
        $ids = self::cleanIds($ids);
        if (!$ids) { return 0; }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = db()->prepare("UPDATE datawebsite SET status = ?, updated_at = NOW() WHERE id IN ($in)");
        $st->execute([$public ? '1' : '0', ...$ids]);
        $n = $st->rowCount();
        if ($public) {
            foreach ($ids as $pid) { self::sync($pid); }   // project publik wajib punya slug agar tampil di API
        }
        return $n;
    }

    /**
     * Hapus project + galeri. Urutan: DB dulu (transaksi), baru objek S3. Kegagalan S3 dicatat, tidak membatalkan.
     * @param int[] $ids @return int jumlah project terhapus
     */
    public static function delete(array $ids): int
    {
        $ids = self::cleanIds($ids);
        if (!$ids) { return 0; }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $pdo = db();

        $st = $pdo->prepare("SELECT gambar FROM datawebsite WHERE id IN ($in)");
        $st->execute($ids);
        $files = array_column($st->fetchAll(), 'gambar');
        $st = $pdo->prepare("SELECT galleries_img FROM galleries WHERE induk_id IN ($in)");
        $st->execute($ids);
        $files = array_merge($files, array_column($st->fetchAll(), 'galleries_img'));

        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM galleries WHERE induk_id IN ($in)")->execute($ids);
            $del = $pdo->prepare("DELETE FROM datawebsite WHERE id IN ($in)");
            $del->execute($ids);
            $n = $del->rowCount();
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        foreach (array_filter($files) as $f) {
            S3Storage::delete($f);
        }
        return $n;
    }


    /** Saran kolaborator: semua nama yang pernah dipakai di kolom author, paling sering dulu. @return list<array{name:string,hint:string}> */
    public static function collaboratorOptions(): array
    {
        return self::tagCounts('author');
    }

    /** Saran teknologi: master Teknologi + tag yang pernah dipakai di kolom tools (tanpa duplikat). @return list<array{name:string,hint:string}> */
    public static function technologyOptions(): array
    {
        $out = []; $seen = [];
        foreach (self::tagCounts('tools') as $o) { $out[] = $o; $seen[mb_strtolower($o['name'])] = true; }
        if (self::migrated()) {
            foreach (Store::rows('SELECT name FROM technologies ORDER BY name') as $r) {
                if (!isset($seen[mb_strtolower($r['name'])])) { $out[] = ['name' => $r['name'], 'hint' => '']; }
            }
        }
        return $out;
    }

    /** @return list<array{name:string,hint:string}> */
    private static function tagCounts(string $col): array
    {
        $col = $col === 'author' ? 'author' : 'tools';
        $n = []; $label = [];
        foreach (db()->query("SELECT $col FROM datawebsite WHERE deleted_at IS NULL")->fetchAll(PDO::FETCH_COLUMN) as $v) {
            foreach (split_list($v) as $t) {
                $k = mb_strtolower($t);
                $n[$k] = ($n[$k] ?? 0) + 1;
                $label[$k] ??= $t;
            }
        }
        arsort($n);
        $out = [];
        foreach ($n as $k => $c) { $out[] = ['name' => $label[$k], 'hint' => $c . ' project']; }
        return $out;
    }

    /** @return ?array baris project (teks sudah di-decode) + 'galleries' => [['id','file'],...] */
    public static function find(int $id): ?array
    {
        $st = db()->prepare('SELECT * FROM datawebsite WHERE id = ?');
        $st->execute([$id]);
        $r = $st->fetch();
        if (!$r) { return null; }
        $g = db()->prepare('SELECT id, galleries_img AS file FROM galleries WHERE induk_id = ? ORDER BY id');
        $g->execute([$id]);
        $r['galleries'] = $g->fetchAll();
        return $r;
    }

    /**
     * Tambah (id null) atau ubah project dalam SATU transaksi.
     * Urutan aman untuk file: unggah baru dulu -> transaksi DB -> (setelah commit) hapus file lama.
     * Jika DB gagal, file yang baru diunggah dibersihkan dan cover/galeri lama tetap utuh.
     *
     * @param array $c data bersih dari ProjectValidator (teks mentah)
     * @param ?array $cover satu entri file ['tmp_name','name',...] atau null
     * @param array $newGalleries daftar entri file
     * @param int[] $removeGalleryIds id galeri yang dihapus (hanya milik project ini)
     * @return array{id:int,changed:bool,created?:list<string>} created = teknologi baru yang otomatis dibuat di master Teknologi
     */
    public static function save(?int $id, array $c, ?array $cover, array $newGalleries, array $removeGalleryIds, int $userId): array
    {
        $old = $id !== null ? self::find($id) : null;
        if ($id !== null && !$old) {
            throw new RuntimeException('Project tidak ditemukan.');
        }
        $before = null;   // isi case study sebelum simpan (untuk menerjemahkan hanya bagian yang berubah)
        $h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $vals = [
            'app' => $h($c['app']), 'author' => $h($c['author']), 'link' => $h($c['link']),
            'github_url' => $c['github_url'] === '' ? null : $h($c['github_url']),
            'deskripsi' => $h($c['deskripsi']), 'flow' => $c['flow'] === '' ? null : $h($c['flow']),
            'jenis' => $h($c['jenis']), 'tools' => $h($c['tools']), 'status' => $c['public'] ? '1' : '0',
        ];
        $removeIds = [];
        if ($old) {
            $own = array_column($old['galleries'], 'file', 'id');
            foreach (self::cleanIds($removeGalleryIds) as $gid) {
                if (isset($own[$gid])) { $removeIds[$gid] = $own[$gid]; }
            }
            $dirty = $cover || $newGalleries || $removeIds;
            $before = self::content((int) $id);
            if (isset($c['content']) && self::contentKey($before) !== self::contentKey($c['content'])) { $dirty = true; }
            foreach ($vals as $k => $v) {
                if ((string) ($old[$k] ?? '') !== (string) ($v ?? '')) { $dirty = true; }
            }
            if (!$dirty) {
                return ['id' => (int) $id, 'changed' => false, 'created' => []];
            }
        }

        $uploaded = []; $newCover = null; $newGalNames = [];
        try {
            if ($cover) { $uploaded[] = $newCover = S3Storage::putImage($cover['tmp_name']); }
            foreach ($newGalleries as $gf) { $uploaded[] = $newGalNames[] = S3Storage::putImage($gf['tmp_name']); }

            $pdo = db();
            $now = date('Y-m-d H:i:s');
            $pdo->beginTransaction();
            try {
                if ($old) {
                    $st = $pdo->prepare('UPDATE datawebsite SET app=?, author=?, link=?, gambar=?, github_url=?, deskripsi=?, flow=?, jenis=?, tools=?, status=?, updated_at=? WHERE id=?');
                    $st->execute([$vals['app'], $vals['author'], $vals['link'], $newCover ?? $old['gambar'], $vals['github_url'], $vals['deskripsi'], $vals['flow'], $vals['jenis'], $vals['tools'], $vals['status'], $now, $id]);
                    $pid = (int) $id;
                } else {
                    $st = $pdo->prepare("INSERT INTO datawebsite (app, author, link, gambar, tanggal, jenis, tools, user_id, jumlah_rating, user_rating, github_url, deskripsi, flow, status, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,0,0,?,?,?,?,?,?)");
                    $st->execute([$vals['app'], $vals['author'], $vals['link'], $newCover, $now, $vals['jenis'], $vals['tools'], $userId ?: null, $vals['github_url'], $vals['deskripsi'], $vals['flow'], $vals['status'], $now, $now]);
                    $pid = (int) $pdo->lastInsertId();
                }
                if ($removeIds) {
                    $in = implode(',', array_fill(0, count($removeIds), '?'));
                    $pdo->prepare("DELETE FROM galleries WHERE induk_id = ? AND id IN ($in)")->execute(array_merge([$pid], array_keys($removeIds)));
                }
                $gi = $pdo->prepare('INSERT INTO galleries (induk_id, galleries_img, created_at, updated_at) VALUES (?,?,?,?)');
                foreach ($newGalNames as $n) { $gi->execute([$pid, $n, $now, $now]); }
                $sync = self::sync($pid, $c['content'] ?? null);
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        } catch (Throwable $e) {
            foreach ($uploaded as $f) { S3Storage::delete($f); }
            throw $e;
        }
        // Setelah commit: baru hapus file lama
        if ($old && $newCover && $old['gambar']) { S3Storage::delete($old['gambar']); }
        foreach ($removeIds as $f) { S3Storage::delete($f); }
        if (isset($c['content'])) { self::translateEn($pid, $before); }
        return ['id' => $pid, 'changed' => true, 'created' => $sync['created'] ?? []];
    }


    // ------------------------------------------------------------------ sinkronisasi ke tabel yang dibaca API publik

    private const CATEGORY_ENUM = ['Website' => 'website', 'Android' => 'android', 'Artificial Intelligence' => 'ai', 'Research' => 'research', 'Decision System' => 'decision_system', 'Data Analyst' => 'data_analyst'];

    /** Apakah skema baru (slug, project_translations, kategori, teknologi) sudah ada? Hasil di-cache per request. */
    public static function migrated(): bool
    {
        static $ok = null;
        if ($ok === null) {
            $need = ['project_translations', 'project_categories', 'project_technologies', 'technologies', 'technology_aliases'];
            $have = array_column(Store::rows('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN (?)', [$need]), 't');
            $slug = Store::row("SHOW COLUMNS FROM datawebsite LIKE 'slug'");
            $ok = $slug !== null && count($have) === count($need);
        }
        return $ok;
    }

    /**
     * Menurunkan data yang dibaca API publik dari kolom lama project, idempoten:
     *  - slug (hanya jika masih kosong; slug yang sudah ada tidak pernah berubah),
     *  - terjemahan `id` (title/solution/flow_html) dari app/deskripsi/flow; terjemahan lain tidak disentuh,
     *  - project_categories dari `jenis` (hanya kategori yang punya padanan enum),
     *  - project_technologies dari `tools` lewat alias teknologi; tag yang belum ada otomatis dibuat di master Teknologi tanpa kategori (diatur di menu Teknologi & Skill).
     * $content (dari form: summary, role, problem, solution, role_points, lessons, metrics) menimpa isi case study bahasa id;
     * tanpa $content (backfill massal) field itu tidak disentuh, kecuali pendekatan yang masih kosong diisi dari `deskripsi`.
     * Dipanggil di dalam transaksi pemanggil. Dilewati bila skema belum dimigrasi.
     * @return array{slug:?string,unmapped:list<string>,created?:list<string>,skipped?:bool}
     */
    public static function sync(int $pid, ?array $content = null): array
    {
        if (!self::migrated()) {
            return ['slug' => null, 'unmapped' => [], 'skipped' => true];
        }
        $r = Store::row('SELECT id, app, deskripsi, flow, jenis, tools, slug FROM datawebsite WHERE id = ?', [$pid]);
        if (!$r) {
            return ['slug' => null, 'unmapped' => []];
        }
        $nz = static fn ($v) => trim((string) $v) === '' ? null : stored_text($v);

        // 1. slug stabil
        $slug = $r['slug'];
        if ($slug === null || $slug === '') {
            $base = Store::slugify((string) stored_text($r['app'])) ?: "project-$pid";
            $used = array_flip(array_column(Store::rows('SELECT slug FROM datawebsite WHERE slug IS NOT NULL AND slug LIKE ?', [addcslashes($base, '%_\\') . '%']), 'slug'));
            $slug = $base;
            for ($n = 2; isset($used[$slug]); $n++) {
                $suffix = "-$n";
                $slug = substr($base, 0, 160 - strlen($suffix)) . $suffix;
            }
            Store::exec('UPDATE datawebsite SET slug = ? WHERE id = ? AND slug IS NULL', [$slug, $pid]);
        }

        // 2. terjemahan id
        $plainSolution = HtmlSanitizer::ensureHtml((string) $nz($r['deskripsi']));
        if ($content === null) {
            Store::exec(
                "INSERT INTO project_translations (project_id, locale, title, solution, flow_html) VALUES (?, 'id', ?, ?, ?)
                 ON DUPLICATE KEY UPDATE title = VALUES(title), flow_html = VALUES(flow_html),
                   solution = IF(solution IS NULL OR solution = '', VALUES(solution), solution)",
                [$pid, $nz($r['app']), $plainSolution ?: null, $nz($r['flow'])]
            );
        } else {
            $n = static fn ($v) => trim((string) $v) === '' ? null : (string) $v;
            Store::exec(
                "INSERT INTO project_translations (project_id, locale, title, summary, role, problem, solution, flow_html, lessons, role_points) VALUES (?, 'id', ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE title = VALUES(title), summary = VALUES(summary), role = VALUES(role), problem = VALUES(problem), solution = VALUES(solution),
                   flow_html = VALUES(flow_html), lessons = VALUES(lessons), role_points = VALUES(role_points)",
                [$pid, $nz($r['app']), $n($content['summary'] ?? ''), $n($content['role'] ?? ''), $n($content['problem'] ?? ''), $n($content['solution'] ?? '') ?? ($plainSolution ?: null),
                 $nz($r['flow']), $n($content['lessons'] ?? ''), $n($content['role_points'] ?? '')]
            );
            self::replaceMetrics($pid, (array) ($content['metrics'] ?? []));
        }

        // 3. kategori
        $jenis = mb_strtolower((string) stored_text($r['jenis']));
        $cats = [];
        foreach (self::CATEGORY_ENUM as $label => $enum) {
            if (str_contains($jenis, mb_strtolower($label))) { $cats[] = $enum; }
        }
        Store::exec('DELETE FROM project_categories WHERE project_id = ?', [$pid]);
        foreach ($cats as $c) {
            Store::exec('INSERT INTO project_categories (project_id, category) VALUES (?, ?)', [$pid, $c]);
        }

        // 4. teknologi
        $resolve = self::techResolver(); $created = [];
        $ids = [];
        foreach (split_list($r['tools']) as $tag) {
            $tid = $resolve($tag);
            if ($tid === null) { $tid = self::createTechnology($tag); $created[] = $tag; }
            $ids[$tid] = true;
        }
        Store::exec('DELETE FROM project_technologies WHERE project_id = ?', [$pid]);
        foreach (array_keys($ids) as $tid) {
            Store::exec('INSERT INTO project_technologies (project_id, technology_id) VALUES (?, ?)', [$pid, $tid]);
        }
        return ['slug' => $slug, 'unmapped' => [], 'created' => $created];
    }

    /** Kunci pembanding isi case study (tanpa flow_html, yang berasal dari kolom lama). */
    private static function contentKey(array $c): array
    {
        $o = [];
        foreach (['summary', 'role', 'problem', 'solution', 'role_points', 'lessons'] as $k) { $o[$k] = trim((string) ($c[$k] ?? '')); }
        $o['metrics'] = array_map(static fn ($m) => [trim((string) ($m['value'] ?? '')), trim((string) ($m['label'] ?? ''))], array_values((array) ($c['metrics'] ?? [])));
        return $o;
    }

    /**
     * Isi case study bahasa id untuk form. Pendekatan yang belum pernah diisi diambil dari kolom lama `deskripsi` (sebagai HTML).
     * @return array{summary:string,role:string,problem:string,solution:string,flow_html:string,role_points:string,lessons:string,metrics:list<array{value:string,label:string}>}
     */
    public static function content(int $pid): array
    {
        $out = ['summary' => '', 'role' => '', 'problem' => '', 'solution' => '', 'flow_html' => '', 'role_points' => '', 'lessons' => '', 'metrics' => []];
        $d = Store::row('SELECT deskripsi FROM datawebsite WHERE id = ?', [$pid]);
        $out['solution'] = HtmlSanitizer::ensureHtml(stored_text($d['deskripsi'] ?? ''));
        if (!self::migrated()) {
            return $out;
        }
        $tr = Store::row("SELECT summary, role, problem, solution, flow_html, lessons, role_points FROM project_translations WHERE project_id = ? AND locale = 'id'", [$pid]);
        foreach ($tr ?? [] as $k => $v) {
            if (trim((string) $v) !== '') { $out[$k] = $k === 'summary' || $k === 'role' || $k === 'flow_html' ? (string) $v : HtmlSanitizer::ensureHtml((string) $v); }
        }
        foreach (Store::rows("SELECT m.value, t.label FROM project_metrics m LEFT JOIN project_metric_translations t ON t.metric_id = m.id AND t.locale = 'id' WHERE m.project_id = ? ORDER BY m.sort, m.id", [$pid]) as $m) {
            $out['metrics'][] = ['value' => (string) $m['value'], 'label' => (string) ($m['label'] ?? '')];
        }
        return $out;
    }

    /** Ganti metrik project; label bahasa Inggris yang sudah ada dipertahankan bila label Indonesia-nya tidak berubah. */
    private static function replaceMetrics(int $pid, array $metrics): void
    {
        $keep = [];
        foreach (Store::rows("SELECT i.label AS id_label, e.label AS en_label FROM project_metrics m JOIN project_metric_translations i ON i.metric_id = m.id AND i.locale = 'id'
                              JOIN project_metric_translations e ON e.metric_id = m.id AND e.locale = 'en' WHERE m.project_id = ?", [$pid]) as $r) {
            $keep[(string) $r['id_label']] = (string) $r['en_label'];
        }
        Store::exec('DELETE FROM project_metrics WHERE project_id = ?', [$pid]);
        foreach (array_values($metrics) as $i => $m) {
            Store::exec('INSERT INTO project_metrics (project_id, sort, value) VALUES (?, ?, ?)', [$pid, $i, (string) $m['value']]);
            $mid = (int) db()->lastInsertId();
            Store::exec("INSERT INTO project_metric_translations (metric_id, locale, label) VALUES (?, 'id', ?)", [$mid, (string) $m['label']]);
            if (isset($keep[(string) $m['label']])) {
                Store::exec("INSERT INTO project_metric_translations (metric_id, locale, label) VALUES (?, 'en', ?)", [$mid, $keep[(string) $m['label']]]);
            }
        }
    }

    /**
     * Terjemahan otomatis ke bahasa Inggris untuk bagian yang BERUBAH (setelah commit, kegagalan tidak pernah melempar:
     * API publik jatuh ke bahasa Indonesia). Bagian yang dikosongkan ikut dikosongkan; metrik tanpa label EN diterjemahkan.
     * @param ?array $before hasil content() sebelum simpan (null = project baru)
     */
    private static function translateEn(int $pid, ?array $before): void
    {
        if (!self::migrated()) {
            return;
        }
        try {
            $now = self::content($pid);
            foreach (['summary' => false, 'role' => false, 'problem' => true, 'solution' => true, 'flow_html' => true, 'role_points' => true, 'lessons' => true] as $f => $html) {
                if (trim((string) ($before[$f] ?? '')) === trim($now[$f])) { continue; }
                $en = $now[$f] === '' ? null : Translator::translate($now[$f], 'id', 'en', $html);
                if ($now[$f] !== '' && $en === null) { continue; }   // gagal: biarkan nilai EN lama
                if ($f === 'summary' && $en !== null) { $en = mb_substr($en, 0, 160); }
                Store::exec("INSERT INTO project_translations (project_id, locale, $f) VALUES (?, 'en', ?) ON DUPLICATE KEY UPDATE $f = VALUES($f)", [$pid, $en]);
            }
            foreach (Store::rows("SELECT m.id, i.label FROM project_metrics m JOIN project_metric_translations i ON i.metric_id = m.id AND i.locale = 'id'
                                  LEFT JOIN project_metric_translations e ON e.metric_id = m.id AND e.locale = 'en' WHERE m.project_id = ? AND e.metric_id IS NULL", [$pid]) as $m) {
                if ($en = Translator::translate((string) $m['label'], 'id', 'en')) {
                    Store::exec("INSERT INTO project_metric_translations (metric_id, locale, label) VALUES (?, 'en', ?)", [$m['id'], mb_substr($en, 0, 255)]);
                }
            }
        } catch (Throwable $e) {
            error_log('[projects] terjemahan EN: ' . $e->getMessage());
        }
    }

    /** Buat teknologi baru dari tag project. Dipanggil dalam transaksi sync(). @return int id */
    private static function createTechnology(string $name): int
    {
        $base = Store::slugify($name) ?: 'tech';
        $slug = $base;
        for ($i = 2; Store::row('SELECT id FROM technologies WHERE slug = ?', [$slug]); $i++) { $slug = substr($base, 0, 76) . "-$i"; }
        $max = (int) (Store::row('SELECT COALESCE(MAX(sort_order), 0) m FROM technologies')['m'] ?? 0);
        Store::exec('INSERT INTO technologies (name, slug, category, show_in_skills, sort_order) VALUES (?, ?, NULL, 1, ?)', [mb_substr($name, 0, 80), $slug, $max + 1]);   // kategori kosong: diatur lewat seret-dan-lepas di Teknologi & Skill
        $id = (int) db()->lastInsertId();
        Store::exec('INSERT IGNORE INTO technology_aliases (alias, technology_id) VALUES (?, ?)', [mb_substr($name, 0, 100), $id]);
        Store::audit('technologies', $id, 'create');
        return $id;
    }

    /** Pencocok tag -> id teknologi: persis (tanpa beda huruf) dulu, lalu "longgar" (huruf+angka) bila tidak ambigu. */
    private static function techResolver(): \Closure
    {
        $norm = static fn (string $s): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $s)));
        $loose = static fn (string $s): string => (string) preg_replace('/[^a-z0-9]/', '', $norm($s));
        $exact = []; $loo = [];
        $rows = Store::rows('SELECT alias AS a, technology_id AS id FROM technology_aliases UNION SELECT name, id FROM technologies UNION SELECT slug, id FROM technologies');
        foreach ($rows as $row) {
            $k = $norm((string) $row['a']);
            if (!isset($exact[$k])) { $exact[$k] = (int) $row['id']; }
            $l = $loose((string) $row['a']);
            if ($l !== '') { $loo[$l] = array_key_exists($l, $loo) && $loo[$l] !== (int) $row['id'] ? null : (int) $row['id']; }
        }
        return static fn (string $tag): ?int => $exact[$norm($tag)] ?? ($loo[$loose($tag)] ?? null);
    }

    /** @return int[] */
    private static function cleanIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($i) => $i > 0)));
    }
}
