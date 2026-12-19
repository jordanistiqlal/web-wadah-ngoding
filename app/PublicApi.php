<?php
declare(strict_types=1);

/**
 * API publik (baca saja) untuk portofolio. Pengganti `/v1/*` milik API Node: tanpa versi, langsung
 *   GET /profile  /stats  /experiences  /languages  /certifications  /technologies  /projects  /projects/featured  /projects/{slug}
 * Bentuk respons sama dengan kontrak lama: sukses `{data, meta}`, gagal `{error:{code, fields?}}`.
 * Hanya MEMBACA DB (lewat db()); semua tulis tetap lewat service admin.
 */
final class ApiFail extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $apiCode, public readonly ?array $fields = null)
    {
        parent::__construct($apiCode);
    }

    public static function query(array $fields): self { return new self(400, 'VALIDATION', $fields); }
    public static function notFound(): self { return new self(404, 'NOT_FOUND'); }
}

/** Metadata terjemahan satu respons: bahasa diminta, apakah jatuh ke `id`, dan locale yang kosong. */
final class PublicMeta
{
    public bool $fallback = false;
    /** @var array<string,true> */
    private array $missing = [];

    public function __construct(public readonly string $lang)
    {
    }

    public static function filled(mixed $v): bool
    {
        return $v !== null && !(is_string($v) && trim($v) === '');
    }

    /** @param array<string,array<string,mixed>>|null $trs { id: {field}, en: {field} } */
    public function pick(?array $trs, string $field): mixed
    {
        $want = $trs[$this->lang][$field] ?? null;
        if (self::filled($want)) {
            return $want;
        }
        if ($this->lang !== 'id') {
            $fb = $trs['id'][$field] ?? null;
            if (self::filled($fb)) {
                $this->fallback = true;
                $this->missing[$this->lang] = true;
                return $fb;
            }
        }
        return null;
    }

    public function toArray(): array
    {
        return ['lang' => $this->lang, 'fallback_used' => $this->fallback, 'missing_locales' => array_keys($this->missing)];
    }
}

final class PublicApi
{
    public const LOCALES = ['id', 'en'];
    private const TYPES = ['work', 'education', 'others'];
    private const CERT_CATEGORIES = ['language', 'technical', 'course'];
    private const CATEGORY_ORDER = ['website', 'android', 'ai', 'research', 'decision_system', 'data_analyst'];
    private const JENIS_KEYWORD = [
        'website' => 'Website', 'android' => 'Android', 'ai' => 'Artificial Intelligence',
        'research' => 'Research', 'decision_system' => 'Decision System', 'data_analyst' => 'Data Analyst',
    ];
    /** SATU-SATUNYA definisi "project publik". Alias tabel wajib `d`. */
    private const PUBLIC_PROJECT = "d.deleted_at IS NULL AND d.status = '1' AND COALESCE(d.visibility, 'public') = 'public' AND d.slug IS NOT NULL";
    private const PERIOD_KEY = 'COALESCE(d.period_start, DATE(d.tanggal))';
    private const PROJECT_COLUMNS = 'd.id, d.slug, d.app, d.gambar, d.tanggal, d.period_start, d.period_end, d.project_status, d.is_featured, d.sort_order, '
        . 'd.link, d.github_url, d.paper_url, d.jenis, d.author, d.deskripsi, d.flow';

    private string $lang = 'en';
    private string $prefix = '';
    /** Waktu sekarang; dapat diganti saat tes. */
    public static ?string $today = null;

    // ------------------------------------------------------------------ titik masuk

    /** Menangani satu request lalu keluar. */
    public static function serve(): never
    {
        $api = new self();
        try {
            [$status, $body, $headers] = $api->dispatch((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), (string) ($_SERVER['REQUEST_URI'] ?? '/'), (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        } catch (Throwable $e) {
            error_log('[public-api] ' . $e);
            [$status, $body, $headers] = [500, ['error' => ['code' => 'INTERNAL']], ['Cache-Control' => 'no-store']];
        }
        http_response_code($status);
        if (!isset($headers['Content-Type'])) {
            header('Content-Type: application/json; charset=utf-8');
        }
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Expose-Headers: ETag');
        foreach ($headers as $k => $v) {
            header("$k: $v");
        }
        if (is_string($body) && isset($headers['Content-Type'])) {
            echo $body;   // respons mentah (PDF)
        } elseif ($status !== 204) {
            $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
            if ($status === 200 && ($headers['Cache-Control'] ?? '') === 'no-cache') {
                $etag = '"' . md5($json) . '"';
                header('ETag: ' . $etag);
                if (self::etagMatches((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''), $etag)) {
                    http_response_code(304);
                    exit;
                }
            }
            echo $json;
        }
        exit;
    }

    /** If-None-Match bisa berisi beberapa ETag, `*`, atau awalan W/ (proxy sering menjadikannya weak). */
    private static function etagMatches(string $header, string $etag): bool
    {
        foreach (explode(',', $header) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '*' || preg_replace('#^W/#', '', $candidate) === $etag) {
                return true;
            }
        }
        return false;
    }

    /** @return array{0:int,1:mixed,2:array<string,string>} status, body, headers */
    public function dispatch(string $method, string $uri, string $acceptLanguage = ''): array
    {
        if ($method === 'OPTIONS') {
            return [204, null, ['Access-Control-Allow-Methods' => 'GET,HEAD,OPTIONS', 'Access-Control-Allow-Headers' => 'Content-Type, Accept-Language', 'Access-Control-Max-Age' => '86400']];
        }
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $queryString = (string) (parse_url($uri, PHP_URL_QUERY) ?? '');
        if (!preg_match('#^(.*?)/(profile|cv|stats|experiences|languages|certifications|technologies|projects)(?:/([^/]*))?/?$#', $path, $m)) {
            return $this->fail(ApiFail::notFound());
        }
        $this->prefix = $m[1];
        $route = $m[2];
        $arg = $m[3] ?? null;
        $q = self::parseQuery($queryString);
        try {
            $this->lang = $this->resolveLang($q, $acceptLanguage);
            if (!in_array($method, ['GET', 'HEAD'], true) || ($arg !== null && $route !== 'projects')) {
                throw ApiFail::notFound();
            }
            if ($route === 'cv') {
                return $this->cv();
            }
            $result = match ($route) {
                'profile' => $this->profile(),
                'stats' => $this->stats(),
                'experiences' => $this->experiences($q),
                'languages' => $this->languages(),
                'certifications' => $this->certifications($q),
                'technologies' => $this->technologies($q),
                'projects' => match (true) {
                    $arg === null || $arg === '' => $this->projects($q),
                    $arg === 'featured' => $this->featured(),
                    default => $this->project(rawurldecode($arg)),
                },
            };
        } catch (ApiFail $e) {
            return $this->fail($e);
        }
        // no-cache = boleh disimpan tapi wajib divalidasi ulang (ETag di serve()): perubahan data langsung terlihat, 304 tetap hemat.
        return [200, $result, ['Cache-Control' => 'no-cache', 'Vary' => 'Accept-Language']];
    }

    private function fail(ApiFail $e): array
    {
        $err = ['code' => $e->apiCode];
        if ($e->fields) {
            $err['fields'] = $e->fields;
        }
        return [$e->status, ['error' => $err], ['Cache-Control' => 'no-store']];
    }

    /** Query string -> array; kunci berulang atau `k[]` menjadi array (seperti Express). */
    public static function parseQuery(string $qs): array
    {
        $out = [];
        foreach (explode('&', $qs) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
            $k = urldecode($k);
            $v = urldecode($v);
            $isList = str_ends_with($k, '[]');
            if ($isList) {
                $k = substr($k, 0, -2);
            }
            if (!array_key_exists($k, $out)) {
                $out[$k] = $isList ? [$v] : $v;
            } else {
                $out[$k] = [...(array) $out[$k], $v];
            }
        }
        return $out;
    }

    private function resolveLang(array $q, string $acceptLanguage): string
    {
        if (array_key_exists('lang', $q)) {
            if (!is_string($q['lang']) || !in_array($q['lang'], self::LOCALES, true)) {
                throw ApiFail::query(['lang' => 'harus en atau id']);
            }
            return $q['lang'];
        }
        foreach (explode(',', $acceptLanguage) as $part) {
            $primary = explode('-', strtolower(trim(explode(';', $part)[0])))[0];
            if (in_array($primary, self::LOCALES, true)) {
                return $primary;
            }
        }
        return ($_ENV['DEFAULT_LANG'] ?? '') === 'id' ? 'id' : 'en';
    }

    // ------------------------------------------------------------------ DB

    /** Query dengan placeholder `?`; parameter berupa array diperluas untuk `IN (?)`. */
    private static function q(string $sql, array $params = []): array
    {
        return Store::rows($sql, $params);
    }

    /** @param array[] $rows */
    private static function groupBy(array $rows, string $key): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r[$key]][] = $r;
        }
        return $out;
    }

    /** Bagian case study selalu berupa HTML: data lama yang teks biasa dibungkus <p>. */
    private static function rich(mixed $v): ?string
    {
        $h = HtmlSanitizer::ensureHtml(PublicMeta::filled($v) ? (string) $v : null);
        return $h === '' ? null : $h;
    }

    /** Poin peran: HTML; data lama berupa daftar JSON diubah menjadi <ul>. */
    private static function richPoints(mixed $v): ?string
    {
        $list = self::jsonList($v);
        if ($list) {
            return '<ul>' . implode('', array_map(static fn ($x) => '<li>' . htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8') . '</li>', $list)) . '</ul>';
        }
        return self::rich($v);
    }

    public static function jsonList(mixed $v): array
    {
        if (!PublicMeta::filled($v)) {
            return [];
        }
        $d = json_decode((string) $v, true);
        return is_array($d) && array_is_list($d) ? $d : [];
    }

    private static function jsonObject(mixed $v): array|stdClass
    {
        if (!PublicMeta::filled($v)) {
            return new stdClass();
        }
        $d = json_decode((string) $v, true);
        return is_array($d) && $d !== [] && !array_is_list($d) ? $d : new stdClass();
    }

    /** Entitas HTML sekali jalan (data lama disimpan lewat htmlspecialchars): amp, lt, gt, quot, apos, nbsp + numerik. */
    private static function decode(?string $s): ?string
    {
        if ($s === null) {
            return null;
        }
        return (string) preg_replace_callback('/&(#x[0-9a-f]+|#\d+|[a-z]+);/i', static function (array $m): string {
            $e = $m[1];
            if ($e[0] === '#') {
                $code = strtolower($e[1]) === 'x' ? hexdec(substr($e, 2)) : (int) substr($e, 1);
                return $code > 0 && $code <= 0x10FFFF ? mb_chr((int) $code, 'UTF-8') : $m[0];
            }
            return ['amp' => '&', 'lt' => '<', 'gt' => '>', 'quot' => '"', 'apos' => "'", 'nbsp' => ' '][strtolower($e)] ?? $m[0];
        }, $s);
    }

    private static function blank(mixed $v): ?string
    {
        return $v === null || trim((string) $v) === '' ? null : (string) $v;
    }

    private static function date10(mixed $v): ?string
    {
        return $v ? substr((string) $v, 0, 10) : null;
    }

    /** URL gambar: sudah absolut -> apa adanya; ASSET_BASE_URL -> publik tetap; selain itu presigned S3 (TTL SIGNED_URL_TTL, bawaan 3600 dtk). */
    private static function assetUrl(mixed $name): ?string
    {
        $name = (string) $name;
        if ($name === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $name)) {
            return $name;
        }
        $key = 'projects/' . ltrim($name, '/');
        $base = rtrim((string) ($_ENV['ASSET_BASE_URL'] ?? ''), '/');
        if ($base !== '') {
            return "$base/$key";
        }
        $ttl = (int) ($_ENV['SIGNED_URL_TTL'] ?? 0) > 0 ? (int) $_ENV['SIGNED_URL_TTL'] : 3600;
        $url = S3Storage::presignedUrl(ltrim($name, '/'), 'projects', "+$ttl seconds");
        return $url === '' ? null : $url;
    }

    // ------------------------------------------------------------------ tanggal

    private static function today(): string
    {
        return self::$today ?? gmdate('Y-m-d');
    }

    private static function day(string $ymd): int
    {
        return intdiv((int) strtotime(substr($ymd, 0, 10) . ' 00:00:00 UTC'), 86400);
    }

    private static function ymd(int $day): string
    {
        return gmdate('Y-m-d', $day * 86400);
    }

    /** Bulan penuh antara a dan b (b eksklusif). */
    private static function monthsBetween(string $a, string $b): int
    {
        [$ya, $ma, $da] = array_map('intval', explode('-', substr($a, 0, 10)));
        [$yb, $mb, $db] = array_map('intval', explode('-', substr($b, 0, 10)));
        $months = ($yb - $ya) * 12 + ($mb - $ma);
        if ($db < $da) {
            $months--;
        }
        return max($months, 0);
    }

    /** @param array<array{start:string,end:string}> $intervals */
    private static function durationMonths(array $intervals): int
    {
        $list = [];
        foreach ($intervals as $i) {
            if ($i['start'] && $i['end'] && self::day($i['end']) >= self::day($i['start'])) {
                $list[] = [self::day($i['start']), self::day($i['end'])];
            }
        }
        usort($list, static fn ($a, $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($list as $cur) {
            $n = count($merged);
            if ($n && $cur[0] <= $merged[$n - 1][1] + 1) {
                $merged[$n - 1][1] = max($merged[$n - 1][1], $cur[1]);
            } else {
                $merged[] = $cur;
            }
        }
        $sum = 0;
        foreach ($merged as [$s, $e]) {
            $sum += self::monthsBetween(self::ymd($s), self::ymd($e + 1));
        }
        return $sum;
    }

    // ------------------------------------------------------------------ pengalaman (bersama experiences + stats)

    /** Posisi terbaru dulu. Perusahaan `is_current`: posisi terbaru dianggap berjalan. */
    public static function effectivePositions(array $company, array $positions): array
    {
        $list = array_map(static fn ($p) => [
            'id' => $p['id'], 'sort' => (int) ($p['sort'] ?? 0), 'legacy_title' => $p['position'],
            'start_date' => self::date10($p['position_begin']), 'end_date' => self::date10($p['position_end']),
        ], $positions);
        usort($list, static fn ($a, $b) => strcmp((string) $b['start_date'], (string) $a['start_date']) ?: $a['sort'] <=> $b['sort']);
        if (!empty($company['is_current']) && $list) {
            $list[0]['end_date'] = null;
        }
        return $list;
    }

    public static function companyRange(array $company, array $positions): array
    {
        $starts = array_values(array_filter(array_column($positions, 'start_date')));
        $ends = array_values(array_filter(array_column($positions, 'end_date')));
        sort($starts);
        sort($ends);
        $open = (bool) array_filter($positions, static fn ($p) => !$p['end_date']);
        return [
            'start_date' => self::date10($company['start_date']) ?? ($starts[0] ?? null),
            'end_date' => !empty($company['is_current']) || $open ? null : (self::date10($company['end_date']) ?? ($ends ? $ends[count($ends) - 1] : null)),
        ];
    }

    private static function intervals(array $company, array $positions, string $today): array
    {
        $list = [];
        foreach ($positions as $p) {
            if ($p['start_date']) {
                $list[] = ['start' => $p['start_date'], 'end' => $p['end_date'] ?: $today];
            }
        }
        if ($list) {
            return $list;
        }
        $r = self::companyRange($company, $positions);
        return $r['start_date'] ? [['start' => $r['start_date'], 'end' => $r['end_date'] ?: $today]] : [];
    }

    // ------------------------------------------------------------------ endpoint sederhana

    private function profile(): array
    {
        $p = self::q('SELECT * FROM profile WHERE id = 1')[0] ?? null;
        if (!$p) {
            throw ApiFail::notFound();
        }
        $trs = [];
        foreach (self::q('SELECT locale, headline, summary FROM profile_translations') as $r) {
            $trs[$r['locale']] = ['headline' => $r['headline'], 'summary' => $r['summary']];
        }
        $meta = new PublicMeta($this->lang);
        $base = rtrim((string) (($_ENV['PUBLIC_API_URL'] ?? '') ?: self::origin() . $this->prefix), '/');
        return [
            'data' => [
                'full_name' => $p['full_name'] ?: null,
                'headline' => $meta->pick($trs, 'headline'),
                'summary' => $meta->pick($trs, 'summary'),
                'availability' => $p['availability'] ?: null,
                'photo_url' => $p['photo_url'] ?: null,
                'email' => $p['email'] ?: null,
                'socials' => self::jsonObject($p['socials']),
                'cv_url' => "$base/cv?lang={$this->lang}",
            ],
            'meta' => $meta->toArray(),
        ];
    }

    private static function origin(): string
    {
        return (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    /** GET /cv?lang=id|en -> CV PDF, dirakit saat diminta dari data terbaru (tidak ada berkas CV statis). */
    private function cv(): array
    {
        $p = self::q('SELECT * FROM profile WHERE id = 1')[0] ?? null;
        if (!$p) {
            throw ApiFail::notFound();
        }
        $meta = new PublicMeta($this->lang);
        $trs = [];
        foreach (self::q('SELECT locale, headline, summary FROM profile_translations') as $r) {
            $trs[$r['locale']] = ['headline' => $r['headline'], 'summary' => $r['summary']];
        }
        [$exp] = $this->loadExperiences(self::TYPES);
        $skillRows = self::q('SELECT name, category FROM technologies WHERE show_in_skills = 1 AND category IS NOT NULL ORDER BY sort_order, name');
        $skills = [];
        foreach (self::techCategories(true) as $c => $label) {
            $names = array_column(array_filter($skillRows, static fn ($t) => $t['category'] === $c), 'name');
            if ($names) {
                $skills[] = ['category' => $c, 'label' => $label, 'names' => array_values($names)];
            }
        }
        $langRows = self::q('SELECT id, code, level, cefr FROM language_skills WHERE visible = 1 ORDER BY sort_order, code');
        $langTr = $langRows ? self::groupBy(self::q('SELECT language_skill_id, locale, name FROM language_skill_translations WHERE language_skill_id IN (?)', [array_column($langRows, 'id')]), 'language_skill_id') : [];
        $languages = [];
        foreach ($langRows as $r) {
            $map = [];
            foreach ($langTr[(string) $r['id']] ?? [] as $t) {
                $map[$t['locale']] = ['name' => $t['name']];
            }
            $languages[] = ['name' => $meta->pick($map, 'name') ?: $r['code'], 'level' => $r['level'], 'cefr' => $r['cefr']];
        }
        $data = [
            'name' => (string) ($p['full_name'] ?? ''),
            'headline' => $meta->pick($trs, 'headline'),
            'summary' => $meta->pick($trs, 'summary'),
            'email' => $p['email'] ?: null,
            'socials' => array_values((array) self::jsonObject($p['socials'])),
            'work' => array_values(array_filter($exp, static fn ($e) => $e['type'] !== 'education')),
            'education' => array_values(array_filter($exp, static fn ($e) => $e['type'] === 'education')),
            'skills' => $skills,
            'languages' => $languages,
            'certs' => array_map([self::class, 'certData'], self::q('SELECT * FROM certifications WHERE visible = 1 ORDER BY sort_order, issued_at DESC, name')),
        ];
        return [200, CvPdf::render($data, $this->lang), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . CvPdf::filename($data['name'], $this->lang) . '"',
            'Cache-Control' => 'no-cache',   // CV selalu dirakit ulang dari DB
        ]];
    }

    private function stats(): array
    {
        return ['data' => self::statsData(), 'meta' => (new PublicMeta($this->lang))->toArray()];
    }

    /** Kartu statistik (juga dipakai layar admin Profil). */
    public static function statsData(): array
    {
        $research = self::categoryPredicate(['research']);
        $projects = (int) self::q('SELECT COUNT(*) AS n FROM datawebsite d WHERE ' . self::PUBLIC_PROJECT)[0]['n'];
        $techs = (int) self::q('SELECT COUNT(*) AS n FROM technologies')[0]['n'];
        $researchCount = (int) self::q('SELECT COUNT(*) AS n FROM datawebsite d WHERE ' . self::PUBLIC_PROJECT . ' AND ' . $research['sql'], $research['params'])[0]['n'];
        $companies = self::q("SELECT * FROM companies WHERE visible = 1 AND `type` IN ('work', 'others')");
        $positions = self::groupBy(self::q("SELECT p.id, p.induk_id, p.position, p.position_begin, p.position_end, p.`sort` FROM positions p JOIN companies c ON c.id = p.induk_id WHERE c.visible = 1 AND c.`type` IN ('work', 'others')"), 'induk_id');
        $today = self::today();
        $all = [];
        foreach ($companies as $c) {
            array_push($all, ...self::intervals($c, self::effectivePositions($c, $positions[(string) $c['id']] ?? []), $today));
        }
        $months = self::durationMonths($all);
        return [
            'years_experience' => floor($months / 12 * 10) / 10,
            'total_projects' => $projects,
            'total_technologies' => $techs,
            'research_count' => $researchCount,
        ];
    }

    private function languages(): array
    {
        $rows = self::q('SELECT id, code, level, cefr, score_1_5 FROM language_skills WHERE visible = 1 ORDER BY sort_order, code');
        $trs = $rows ? self::groupBy(self::q('SELECT language_skill_id, locale, name FROM language_skill_translations WHERE language_skill_id IN (?)', [array_column($rows, 'id')]), 'language_skill_id') : [];
        $meta = new PublicMeta($this->lang);
        $data = [];
        foreach ($rows as $r) {
            $map = [];
            foreach ($trs[(string) $r['id']] ?? [] as $t) {
                $map[$t['locale']] = ['name' => $t['name']];
            }
            $data[] = [
                'code' => $r['code'],
                'name' => $meta->pick($map, 'name') ?: $r['code'],
                'level' => $r['level'],
                'cefr' => $r['cefr'] ?: null,
                'score_1_5' => $r['score_1_5'] === null ? null : 0 + $r['score_1_5'],
            ];
        }
        return ['data' => $data, 'meta' => $meta->toArray()];
    }

    private function certifications(array $q): array
    {
        $category = $q['category'] ?? null;
        if ($category !== null && (!is_string($category) || !in_array($category, self::CERT_CATEGORIES, true))) {
            throw ApiFail::query(['category' => 'harus salah satu dari: ' . implode(', ', self::CERT_CATEGORIES)]);
        }
        $rows = self::q(
            'SELECT * FROM certifications WHERE visible = 1 ' . ($category ? 'AND category = ? ' : '') . 'ORDER BY sort_order, issued_at DESC, name',
            $category ? [$category] : []
        );
        return ['data' => array_map([self::class, 'certData'], $rows), 'meta' => (new PublicMeta($this->lang))->toArray()];
    }

    public static function certData(array $r): array
    {
        $num = static fn ($v) => $v === null ? null : 0 + $v;
        $score = $num($r['score']);
        $max = $num($r['score_max']);
        return [
            'id' => $r['id'],
            'category' => $r['category'],
            'name' => $r['name'],
            'issuer' => $r['issuer'] ?: null,
            'score' => $score,
            'score_max' => $max,
            'score_percent' => $score === null || $max === null || !($max > 0) ? null : round($score / $max * 1000) / 10,
            'issued_at' => self::date10($r['issued_at']),
            'expires_at' => self::date10($r['expires_at']),
            'credential_id' => $r['credential_id'] ?: null,
            'verify_url' => $r['verify_url'] ?: null,
            'file_url' => $r['file_url'] ?: null,
            'language_skill_id' => $r['language_skill_id'] ?: null,
        ];
    }

    /** @return array<string,string> slug => label, urut sesuai admin (tabel technology_categories) */
    private static function techCategories(bool $onlyVisible = false): array
    {
        return array_column(self::q('SELECT slug, label FROM technology_categories ' . ($onlyVisible ? 'WHERE visible = 1 ' : '') . 'ORDER BY sort_order, label'), 'label', 'slug');
    }

    private function technologies(array $q): array
    {
        $group = $q['group'] ?? null;
        $inSkills = $q['in_skills'] ?? null;
        $fields = [];
        if ($group !== null && $group !== 'category') {
            $fields['group'] = 'harus category';
        }
        if ($inSkills !== null && !in_array($inSkills, ['0', '1'], true)) {
            $fields['in_skills'] = 'harus 0 atau 1';
        }
        if ($fields) {
            throw ApiFail::query($fields);
        }
        $rows = self::q(
            'SELECT t.id, t.name, t.slug, t.category, t.icon, t.show_in_skills, t.sort_order, COUNT(d.id) AS project_count
             FROM technologies t
             LEFT JOIN project_technologies pt ON pt.technology_id = t.id
             LEFT JOIN datawebsite d ON d.id = pt.project_id AND ' . self::PUBLIC_PROJECT . '
             ' . ($inSkills === '1' ? 'WHERE t.show_in_skills = 1' : '') . '
             GROUP BY t.id, t.name, t.slug, t.category, t.icon, t.show_in_skills, t.sort_order
             ORDER BY t.sort_order, t.name'
        );
        $items = array_map(static fn ($r) => ['name' => $r['name'], 'slug' => $r['slug'], 'category' => $r['category'], 'icon' => $r['icon'] ?: null, 'project_count' => (int) $r['project_count']], $rows);
        if ($group === 'category') {
            $data = [];
            foreach (self::techCategories($inSkills === '1') as $c => $label) {   // in_skills=1 (bagian Keahlian): kategori tersembunyi dilewati
                $list = [];
                foreach ($items as $i) {
                    if ($i['category'] === $c) {
                        unset($i['category']);
                        $list[] = $i;
                    }
                }
                if ($list) {
                    $data[] = ['category' => $c, 'label' => $label, 'technologies' => $list];
                }
            }
        } else {
            $data = $items;
        }
        return ['data' => $data, 'meta' => (new PublicMeta($this->lang))->toArray()];
    }

    // ------------------------------------------------------------------ pengalaman

    private function experiences(array $q): array
    {
        $types = self::TYPES;
        if (array_key_exists('type', $q)) {
            $types = array_values(array_filter(array_map('trim', explode(',', implode(',', (array) $q['type']))), static fn ($s) => $s !== ''));
            if (!$types || array_diff($types, self::TYPES)) {
                throw ApiFail::query(['type' => 'harus salah satu dari: ' . implode(', ', self::TYPES)]);
            }
        }
        [$data, $meta] = $this->loadExperiences($types);
        if (array_key_exists('category', $q)) {
            $wanted = array_values(array_filter(array_map('trim', explode(',', implode(',', (array) $q['category']))), static fn ($s) => $s !== ''));
            $data = array_values(array_filter($data, static fn ($e) => $e['category'] && in_array($e['category']['slug'], $wanted, true)));
        }
        return ['data' => $data, 'meta' => $meta->toArray()];
    }

    /** @return array{0:array,1:PublicMeta} */
    private function loadExperiences(array $types): array
    {
        $lang = $this->lang;
        $meta = new PublicMeta($lang);
        $companies = self::q(
            "SELECT * FROM companies WHERE visible = 1 AND `type` IN (?) ORDER BY sort_order ASC, COALESCE(end_date, '9999-12-31') DESC, start_date DESC, created_at DESC",
            [$types]
        );
        $cats = [];
        foreach (self::q('SELECT * FROM experience_categories') as $k) {
            $cats[$k['slug']] = $k;
        }
        $label = static fn ($k) => $lang === 'en' ? ($k['label_en'] ?: $k['label_id']) : ($k['label_id'] ?: $k['label_en']);
        $categoryOf = static function (array $c) use ($cats, $label): ?array {
            $k = $cats[$c['category'] ?: 'others'] ?? null;
            if ($k) {
                return ['slug' => $k['slug'], 'label' => $label($k), 'color' => $k['color'] ?: null, 'sort_order' => $k['sort_order'], 'default_on' => (bool) $k['default_on']];
            }
            return $c['category'] ? ['slug' => $c['category'], 'label' => $c['category'], 'color' => null, 'sort_order' => 9999, 'default_on' => true] : null;
        };
        $companies = array_values(array_filter($companies, static function ($c) use ($cats) {
            $k = $cats[$c['category'] ?: 'others'] ?? null;
            return !($k && !$k['visible']);
        }));
        $ids = array_column($companies, 'id');
        if (!$ids) {
            return [[], $meta];
        }

        $positions = self::groupBy(self::q('SELECT id, induk_id, position, position_begin, position_end, `sort` FROM positions WHERE induk_id IN (?)', [$ids]), 'induk_id');
        $posTr = self::groupBy(self::q('SELECT pt.position_id, pt.locale, pt.title FROM position_translations pt JOIN positions p ON p.id = pt.position_id WHERE p.induk_id IN (?)', [$ids]), 'position_id');
        $expTr = self::groupBy(self::q('SELECT experience_id, locale, summary, highlights, degree_or_major FROM experience_translations WHERE experience_id IN (?)', [$ids]), 'experience_id');
        $techs = self::groupBy(self::q(
            'SELECT et.experience_id, t.name, t.slug FROM experience_technologies et JOIN technologies t ON t.id = et.technology_id
             WHERE et.experience_id IN (?) ORDER BY t.sort_order, t.name',
            [$ids]
        ), 'experience_id');
        $projRows = self::q(
            'SELECT ep.experience_id, d.id, d.slug, d.app, d.deskripsi, d.flow FROM experience_projects ep JOIN datawebsite d ON d.id = ep.project_id
             WHERE ep.experience_id IN (?) AND ' . self::PUBLIC_PROJECT . ' ORDER BY COALESCE(d.period_start, DATE(d.tanggal)) DESC, d.id DESC',
            [$ids]
        );
        $unique = [];
        foreach ($projRows as $p) {
            $unique[$p['id']] = $p;
        }
        $projTr = $this->loadTranslations(array_values($unique));
        $projs = self::groupBy($projRows, 'experience_id');
        $today = self::today();

        $data = [];
        foreach ($companies as $c) {
            $eff = self::effectivePositions($c, $positions[(string) $c['id']] ?? []);
            $range = self::companyRange($c, $eff);
            $trs = [];
            foreach ($expTr[(string) $c['id']] ?? [] as $t) {
                $trs[$t['locale']] = ['summary' => $t['summary'], 'highlights' => $t['highlights'], 'degree_or_major' => $t['degree_or_major']];
            }
            $outPositions = [];
            foreach ($eff as $p) {
                $ptr = [];
                foreach ($posTr[(string) $p['id']] ?? [] as $t) {
                    $ptr[$t['locale']] = ['title' => $t['title']];
                }
                if (!isset($ptr['id'])) {
                    $ptr['id'] = ['title' => $p['legacy_title']];
                }
                $outPositions[] = ['title' => $meta->pick($ptr, 'title'), 'start_date' => $p['start_date'], 'end_date' => $p['end_date']];
            }
            $data[] = [
                'id' => $c['id'],
                'type' => $c['type'],
                'category' => $categoryOf($c),
                'organization' => $c['company'],
                'logo_url' => $c['logo_url'] ?: null,
                'location' => $c['location'] ?: null,
                'website_url' => $c['company_link'] ?: null,
                'start_date' => $range['start_date'],
                'end_date' => $range['end_date'],
                'is_current' => (bool) $c['is_current'] || (bool) array_filter($eff, static fn ($p) => !$p['end_date']),
                'duration_months' => self::durationMonths(self::intervals($c, $eff, $today)),
                'summary' => $meta->pick($trs, 'summary'),
                'degree_or_major' => $meta->pick($trs, 'degree_or_major'),
                'highlights' => self::jsonList($meta->pick($trs, 'highlights')),
                'positions' => $outPositions,
                'technologies' => array_map(static fn ($t) => ['name' => $t['name'], 'slug' => $t['slug']], $techs[(string) $c['id']] ?? []),
                'related_projects' => array_map(fn ($p) => ['slug' => $p['slug'], 'title' => $meta->pick($projTr[$p['id']] ?? null, 'title')], $projs[(string) $c['id']] ?? []),
            ];
        }
        return [$data, $meta];
    }

    // ------------------------------------------------------------------ project

    /** @return array{sql:string,params:array} */
    private static function categoryPredicate(array $categories): array
    {
        $likes = implode(' OR ', array_fill(0, count($categories), 'd.jenis LIKE ?'));
        return [
            'sql' => '(EXISTS (SELECT 1 FROM project_categories pc WHERE pc.project_id = d.id AND pc.category IN (?)) '
                . "OR (NOT EXISTS (SELECT 1 FROM project_categories pc2 WHERE pc2.project_id = d.id) AND ($likes)))",
            'params' => [$categories, ...array_map(static fn ($c) => '%' . self::JENIS_KEYWORD[$c] . '%', $categories)],
        ];
    }

    private static function categoriesFromJenis(mixed $jenis): array
    {
        $text = mb_strtolower((string) $jenis);
        return array_values(array_filter(self::CATEGORY_ORDER, static fn ($c) => str_contains($text, mb_strtolower(self::JENIS_KEYWORD[$c]))));
    }

    /** @return array<int|string,array<string,array<string,mixed>>> { projectId: { id: {...}, en: {...} } } */
    private function loadTranslations(array $rows): array
    {
        $map = [];
        foreach ($rows as $r) {
            $map[$r['id']] = ['id' => [
                'title' => self::decode(self::blank($r['app'])),
                'solution' => self::decode(self::blank($r['deskripsi'])),   // teks biasa; dibungkus HTML saat diserialisasi (rich())
                'flow_html' => self::decode(self::blank($r['flow'])),
            ]];
        }
        if (!$rows) {
            return $map;
        }
        $trs = self::q('SELECT project_id, locale, title, summary, role, problem, solution, flow_html, lessons, role_points FROM project_translations WHERE project_id IN (?)', [array_column($rows, 'id')]);
        foreach ($trs as $tr) {
            if (!isset($map[$tr['project_id']])) {
                continue;
            }
            $fields = $tr;
            unset($fields['project_id'], $fields['locale']);
            if ($tr['locale'] === 'id') {
                foreach (['title', 'solution', 'flow_html'] as $k) {
                    if (self::blank($fields[$k]) === null) {
                        $fields[$k] = $map[$tr['project_id']]['id'][$k];
                    }
                }
            }
            $map[$tr['project_id']][$tr['locale']] = $fields;
        }
        return $map;
    }

    /** @return array{categories:array,technologies:array,members:array} */
    private function loadRelations(array $rows, bool $withTechCategory = false): array
    {
        $rel = ['categories' => [], 'technologies' => [], 'members' => []];
        foreach ($rows as $r) {
            $rel['categories'][$r['id']] = [];
            $rel['technologies'][$r['id']] = [];
            $rel['members'][$r['id']] = [];
        }
        if (!$rows) {
            return $rel;
        }
        $ids = array_column($rows, 'id');
        $cats = self::q('SELECT project_id, category FROM project_categories WHERE project_id IN (?)', [$ids]);
        $techs = self::q('SELECT pt.project_id, t.name, t.slug, t.category FROM project_technologies pt JOIN technologies t ON t.id = pt.technology_id WHERE pt.project_id IN (?) ORDER BY t.sort_order, t.name', [$ids]);
        $members = self::q('SELECT project_id, name, url, role, is_owner FROM project_members WHERE project_id IN (?) ORDER BY `sort`, id', [$ids]);
        foreach ($cats as $c) {
            $rel['categories'][$c['project_id']][] = $c['category'];
        }
        foreach ($techs as $t) {
            $rel['technologies'][$t['project_id']][] = $withTechCategory ? ['name' => $t['name'], 'slug' => $t['slug'], 'category' => $t['category']] : ['name' => $t['name'], 'slug' => $t['slug']];
        }
        foreach ($members as $m) {
            $rel['members'][$m['project_id']][] = $m;
        }
        foreach ($rows as $r) {
            $c2 = $rel['categories'][$r['id']];
            $rel['categories'][$r['id']] = $c2 ? array_values(array_filter(self::CATEGORY_ORDER, static fn ($c) => in_array($c, $c2, true))) : self::categoriesFromJenis($r['jenis']);
            if (!$rel['members'][$r['id']]) {
                $i = 0;
                foreach (explode(',', (string) $r['author']) as $name) {
                    $name = trim((string) self::decode($name));
                    if ($name !== '') {
                        $rel['members'][$r['id']][] = ['name' => $name, 'url' => null, 'role' => null, 'is_owner' => $i++ === 0 ? 1 : 0];
                    }
                }
            }
        }
        return $rel;
    }

    private function buildCard(array $row, array $trs, array $rel, PublicMeta $meta): array
    {
        $t = $trs[$row['id']] ?? null;
        return [
            'slug' => $row['slug'],
            'title' => $meta->pick($t, 'title'),
            'summary' => $meta->pick($t, 'summary'),
            'role' => $meta->pick($t, 'role'),
            'category' => $rel['categories'][$row['id']],
            'status' => $row['project_status'] ?: 'live',
            'period' => ['start' => self::date10($row['period_start']) ?? self::date10($row['tanggal']), 'end' => self::date10($row['period_end'])],
            'cover' => self::assetUrl($row['gambar']),
            'technologies' => $rel['technologies'][$row['id']],
            'members' => array_map(static fn ($m) => ['name' => $m['name']], $rel['members'][$row['id']]),
            'is_featured' => (bool) $row['is_featured'],
        ];
    }

    private function loadCards(array $rows, PublicMeta $meta): array
    {
        $trs = $this->loadTranslations($rows);
        $rel = $this->loadRelations($rows);
        return array_map(fn ($r) => $this->buildCard($r, $trs, $rel, $meta), $rows);
    }

    private function projects(array $q): array
    {
        $fields = [];
        $intIn = static function (string $name, int $min, ?int $max, ?int $def) use ($q, &$fields): ?int {
            if (!array_key_exists($name, $q)) {
                return $def;
            }
            $v = $q[$name];
            if (!is_string($v) || !is_numeric($v) || (float) $v != floor((float) $v) || (float) $v < $min) {
                $fields[$name] = "harus bilangan bulat >= $min";
                return $def;
            }
            return $max ? (int) min((float) $v, $max) : (int) $v;
        };
        $asList = static fn ($v) => array_values(array_filter(array_map('trim', explode(',', implode(',', (array) $v))), static fn ($s) => $s !== ''));

        $page = $intIn('page', 1, null, 1);
        $perPage = $intIn('per_page', 1, 50, 12);
        $year = array_key_exists('year', $q) ? $intIn('year', 1900, 2200, null) : null;
        $categories = $asList($q['category'] ?? []);
        foreach ($categories as $c) {
            if (!in_array($c, self::CATEGORY_ORDER, true)) {
                $fields['category'] = 'harus salah satu dari: ' . implode(', ', self::CATEGORY_ORDER);
            }
        }
        $tech = array_values(array_unique(array_map('strtolower', $asList($q['tech'] ?? []))));
        $featured = null;
        if (array_key_exists('featured', $q)) {
            if (!is_string($q['featured']) || !in_array($q['featured'], ['1', 'true', '0', 'false'], true)) {
                $fields['featured'] = 'harus 1 atau 0';
            } else {
                $featured = in_array($q['featured'], ['1', 'true'], true);
            }
        }
        $sort = array_key_exists('sort', $q) ? (is_string($q['sort']) ? $q['sort'] : '') : 'newest';
        if (!in_array($sort, ['newest', 'oldest', 'title'], true)) {
            $fields['sort'] = 'harus newest, oldest, atau title';
        }
        $text = '';
        if (array_key_exists('q', $q)) {
            if (!is_string($q['q']) || mb_strlen($q['q']) > 100) {
                $fields['q'] = 'maksimal 100 karakter';
            } else {
                $text = trim($q['q']);
            }
        }
        if ($fields) {
            throw ApiFail::query($fields);
        }

        $where = [self::PUBLIC_PROJECT];
        $params = [];
        if ($tech) {
            $where[] = 'd.id IN (SELECT pt.project_id FROM project_technologies pt JOIN technologies t ON t.id = pt.technology_id WHERE t.slug IN (?) GROUP BY pt.project_id HAVING COUNT(DISTINCT t.id) = ?)';
            array_push($params, $tech, count($tech));
        }
        if ($year !== null) {
            $where[] = 'YEAR(' . self::PERIOD_KEY . ') = ?';
            $params[] = $year;
        }
        if ($featured !== null) {
            $where[] = $featured ? 'd.is_featured = 1' : 'd.is_featured = 0';
        }
        if ($text !== '') {
            $like = '%' . preg_replace('/[|%_]/', '|$0', $text) . '%';
            $where[] = "(d.app LIKE ? ESCAPE '|' OR EXISTS (SELECT 1 FROM project_translations qt WHERE qt.project_id = d.id AND (qt.title LIKE ? ESCAPE '|' OR qt.summary LIKE ? ESCAPE '|')))";
            array_push($params, $like, $like, $like);
        }
        // Jumlah per jenis: mengikuti filter lain (teknologi, tahun, cari) tetapi bukan filter jenis itu sendiri,
        // sehingga angka di tab tidak berubah saat sebuah tab dipilih.
        $baseSql = implode(' AND ', $where);
        $counts = [];
        foreach (self::CATEGORY_ORDER as $c) {
            $cp = self::categoryPredicate([$c]);
            $counts[$c] = (int) self::q("SELECT COUNT(*) AS n FROM datawebsite d WHERE $baseSql AND " . $cp['sql'], [...$params, ...$cp['params']])[0]['n'];
        }
        if ($categories) {
            $p = self::categoryPredicate($categories);
            $where[] = $p['sql'];
            array_push($params, ...$p['params']);
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) self::q("SELECT COUNT(*) AS total FROM datawebsite d WHERE $whereSql", $params)[0]['total'];

        $join = '';
        $orderParams = [];
        $order = $sort === 'oldest' ? self::PERIOD_KEY . ' ASC, d.id ASC' : self::PERIOD_KEY . ' DESC, d.id DESC';
        if ($sort === 'title') {
            $join = "LEFT JOIN project_translations tl ON tl.project_id = d.id AND tl.locale = ? LEFT JOIN project_translations ti ON ti.project_id = d.id AND ti.locale = 'id'";
            $orderParams[] = $this->lang;
            $order = "LOWER(COALESCE(NULLIF(tl.title, ''), NULLIF(ti.title, ''), d.app)) ASC, d.id ASC";
        }
        $rows = self::q(
            'SELECT ' . self::PROJECT_COLUMNS . " FROM datawebsite d $join WHERE $whereSql ORDER BY $order LIMIT ? OFFSET ?",
            [...$orderParams, ...$params, $perPage, ($page - 1) * $perPage]
        );
        $meta = new PublicMeta($this->lang);
        $data = $this->loadCards($rows, $meta);
        return [
            'data' => $data,
            'meta' => [...$meta->toArray(), 'page' => $page, 'per_page' => $perPage, 'total' => $total, 'total_pages' => (int) ceil($total / $perPage), 'category_counts' => $counts],
        ];
    }

    private function featured(): array
    {
        $rows = self::q('SELECT ' . self::PROJECT_COLUMNS . ' FROM datawebsite d WHERE ' . self::PUBLIC_PROJECT . ' AND d.is_featured = 1 ORDER BY d.sort_order ASC, d.id ASC LIMIT 4');
        $meta = new PublicMeta($this->lang);
        return ['data' => $this->loadCards($rows, $meta), 'meta' => $meta->toArray()];
    }

    private function project(string $slug): array
    {
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 160) {
            throw ApiFail::notFound();
        }
        $row = self::q('SELECT ' . self::PROJECT_COLUMNS . ' FROM datawebsite d WHERE ' . self::PUBLIC_PROJECT . ' AND d.slug = ?', [$slug])[0] ?? null;
        if (!$row) {
            throw ApiFail::notFound();
        }
        $meta = new PublicMeta($this->lang);
        $trs = $this->loadTranslations([$row]);
        $rel = $this->loadRelations([$row], true);
        $t = $trs[$row['id']] ?? null;
        $card = $this->buildCard($row, $trs, $rel, $meta);

        $metrics = self::q(
            'SELECT m.id, m.value, tr.locale, tr.label FROM project_metrics m LEFT JOIN project_metric_translations tr ON tr.metric_id = m.id WHERE m.project_id = ? ORDER BY m.sort, m.id',
            [$row['id']]
        );
        $galleries = self::q('SELECT id, galleries_img, `type`, caption_id, caption_en FROM galleries WHERE induk_id = ? ORDER BY `sort`, id', [$row['id']]);
        $ordered = self::q('SELECT d.id, d.slug, d.app, d.deskripsi, d.flow FROM datawebsite d WHERE ' . self::PUBLIC_PROJECT . ' ORDER BY ' . self::PERIOD_KEY . ' DESC, d.id DESC');
        $relatedRows = self::q(
            'SELECT d.id, COUNT(*) AS shared
             FROM project_technologies a JOIN project_technologies b ON b.technology_id = a.technology_id AND b.project_id <> a.project_id
             JOIN datawebsite d ON d.id = b.project_id
             WHERE a.project_id = ? AND ' . self::PUBLIC_PROJECT . '
             GROUP BY d.id, d.period_start, d.tanggal
             ORDER BY shared DESC, ' . self::PERIOD_KEY . ' DESC, d.id DESC LIMIT 3',
            [$row['id']]
        );

        $byMetric = [];
        foreach ($metrics as $m) {
            $byMetric[$m['id']] ??= ['value' => $m['value'], 'trs' => []];
            if ($m['locale']) {
                $byMetric[$m['id']]['trs'][$m['locale']] = ['label' => $m['label']];
            }
        }
        $media = [];
        if ($row['gambar']) {
            $media[] = ['type' => 'cover', 'url' => self::assetUrl($row['gambar']), 'caption' => null];
        }
        foreach ($galleries as $g) {
            $media[] = [
                'type' => $g['type'] ?: 'screenshot',
                'url' => self::assetUrl($g['galleries_img']),
                'caption' => $meta->pick(['id' => ['c' => $g['caption_id']], 'en' => ['c' => $g['caption_en']]], 'c'),
            ];
        }

        $idx = 0;
        foreach ($ordered as $i => $o) {
            if ($o['id'] === $row['id']) {
                $idx = $i;
                break;
            }
        }
        $neighbours = [$ordered[$idx - 1] ?? null, $ordered[$idx + 1] ?? null];
        if ($idx === 0) {
            $neighbours[0] = null;
        }
        $nTrs = $this->loadTranslations(array_values(array_filter($neighbours)));
        $nav = fn (?array $n) => $n ? ['slug' => $n['slug'], 'title' => $meta->pick($nTrs[$n['id']] ?? null, 'title')] : null;

        $related = [];
        if ($relatedRows) {
            $relIds = array_column($relatedRows, 'id');
            $relData = [];
            foreach (self::q('SELECT ' . self::PROJECT_COLUMNS . ' FROM datawebsite d WHERE d.id IN (?)', [$relIds]) as $r) {
                $relData[$r['id']] = $r;
            }
            $related = $this->loadCards(array_values(array_filter(array_map(static fn ($id) => $relData[$id] ?? null, $relIds))), $meta);
        }

        return [
            'data' => [
                ...$card,
                'problem' => self::rich($meta->pick($t, 'problem')),
                'solution' => self::rich($meta->pick($t, 'solution')),
                'flow_html' => $meta->pick($t, 'flow_html'),
                'lessons' => self::rich($meta->pick($t, 'lessons')),
                'role_points' => self::richPoints($meta->pick($t, 'role_points')),
                'metrics' => array_values(array_map(fn ($m) => ['value' => $m['value'], 'label' => $meta->pick($m['trs'], 'label')], $byMetric)),
                'media' => $media,
                'members' => array_map(static fn ($m) => ['name' => $m['name'], 'url' => $m['url'] ?: null, 'role' => $m['role'] ?: null, 'is_owner' => (bool) $m['is_owner']], $rel['members'][$row['id']]),
                'technologies' => $rel['technologies'][$row['id']],
                'links' => ['demo' => self::blank($row['link']), 'repo' => self::blank($row['github_url']), 'paper' => self::blank($row['paper_url'])],
                'prev' => $nav($neighbours[0]),
                'next' => $nav($neighbours[1]),
                'related' => $related,
            ],
            'meta' => $meta->toArray(),
        ];
    }
}
