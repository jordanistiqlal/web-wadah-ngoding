<?php
declare(strict_types=1);

/**
 * Satu-satunya pintu BACA untuk halaman publik. SELALU hanya project publik (status = '1', A2).
 * Skala data kecil (puluhan project), jadi seluruh set publik dibaca sekali lalu disaring di PHP:
 * pencocokan teknologi/kategori memakai token persis (bukan LIKE), tanpa string SQL dinamis.
 */
final class PublicProjectQuery
{
    public const PER_PAGE = 12;
    public const SORTS = ['terbaru' => 'Terbaru', 'terlama' => 'Terlama', 'nama' => 'Nama A–Z'];

    /** @return array[] semua project publik (teks sudah di-decode), terbaru dulu */
    public static function all(): array
    {
        $rows = db()->query("SELECT id, app, author, link, gambar, tanggal, jenis, tools, deskripsi, created_at FROM datawebsite WHERE status = '1' ORDER BY created_at DESC, id DESC")->fetchAll();
        foreach ($rows as &$r) {
            $r['id']     = (int) $r['id'];
            $r['title']  = trim(stored_text($r['app']));
            $r['authors'] = split_list($r['author']);
            $r['cats']   = split_list($r['jenis']);
            $r['techs']  = split_list($r['tools']);
            $r['summary'] = trim(preg_replace('/\s+/u', ' ', stored_text($r['deskripsi'])) ?? '');
            $r['year']   = $r['tanggal'] ? (int) substr((string) $r['tanggal'], 0, 4) : 0;
        }
        return $rows;
    }

    /** Ringkasan dihitung dari data PUBLIK saja. */
    public static function summary(array $rows): array
    {
        $uniq = static function (string $key) use ($rows): array {
            $m = [];
            foreach ($rows as $r) { foreach ($r[$key] as $v) { $m[mb_strtolower($v)] = $v; } }
            return $m;
        };
        return ['projects' => count($rows), 'categories' => count($uniq('cats')), 'technologies' => count($uniq('techs')), 'collaborators' => count($uniq('authors'))];
    }

    /** @return array<string,int> nama => jumlah project (terbanyak dulu) */
    public static function techCounts(array $rows): array
    {
        $c = [];
        foreach ($rows as $r) {
            $seen = [];
            foreach ($r['techs'] as $t) {
                $k = mb_strtolower($t);
                if (isset($seen[$k])) { continue; }
                $seen[$k] = true;
                $c[$k] = ['name' => $t, 'n' => ($c[$k]['n'] ?? 0) + 1];
            }
        }
        uasort($c, static fn ($a, $b) => [$b['n'], $a['name']] <=> [$a['n'], $b['name']]);
        $out = [];
        foreach ($c as $v) { $out[$v['name']] = $v['n']; }
        return $out;
    }

    /** @return int[] tahun yang ada (terbaru dulu) */
    public static function years(array $rows): array
    {
        $y = array_values(array_unique(array_filter(array_column($rows, 'year'))));
        rsort($y);
        return $y;
    }

    /**
     * @param array{q?:string,kategori?:string,tech?:string[],tahun?:int,sort?:string,page?:int} $f
     * @return array{rows:array,total:int,page:int,pages:int}
     */
    public static function filter(array $rows, array $f): array
    {
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $kat = (string) ($f['kategori'] ?? '');
        $techs = array_map('mb_strtolower', (array) ($f['tech'] ?? []));
        $tahun = (int) ($f['tahun'] ?? 0);

        $rows = array_values(array_filter($rows, static function ($r) use ($q, $kat, $techs, $tahun) {
            if ($kat !== '' && !in_array(mb_strtolower($kat), array_map('mb_strtolower', $r['cats']), true)) { return false; }
            if ($tahun && $r['year'] !== $tahun) { return false; }
            if ($techs) {
                $have = array_map('mb_strtolower', $r['techs']);
                foreach ($techs as $t) { if (!in_array($t, $have, true)) { return false; } } // semua teknologi terpilih harus ada
            }
            if ($q !== '') {
                $hay = mb_strtolower($r['title'] . ' ' . implode(' ', $r['authors']) . ' ' . implode(' ', $r['techs']) . ' ' . implode(' ', $r['cats']) . ' ' . $r['summary']);
                if (!str_contains($hay, $q)) { return false; }
            }
            return true;
        }));

        $sort = (string) ($f['sort'] ?? 'terbaru');
        if ($sort === 'terlama') { $rows = array_reverse($rows); }
        elseif ($sort === 'nama') { usort($rows, static fn ($a, $b) => strcasecmp($a['title'], $b['title'])); }

        $total = count($rows);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, (int) ($f['page'] ?? 1)), $pages);
        return ['rows' => array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }
}
