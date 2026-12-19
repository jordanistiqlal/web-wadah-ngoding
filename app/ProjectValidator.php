<?php
declare(strict_types=1);

/**
 * Validasi sisi server untuk form project (skema lama). Batas panjang mengikuti kolom DB
 * (disimpan ter-escape HTML, jadi panjang dihitung SETELAH escape agar tidak terpotong).
 * Mengembalikan [field => pesan] dan data bersih (teks mentah, belum di-escape).
 */
final class ProjectValidator
{
    public const MAX_METRICS = 6;
    private const RICH_TEXT_MAX = 60000;   // problem/lessons: kolom TEXT (64 KB)
    private const LIMITS = ['app' => 100, 'author' => 100, 'link' => 250, 'github_url' => 255, 'jenis' => 50, 'tools' => 100];

    /** @return array{0:array<string,string>,1:array<string,mixed>} [errors, clean] */
    public static function validate(array $in): array
    {
        $err = [];
        $t = static fn (string $k): string => trim(preg_replace('/\s+/u', ' ', (string) ($in[$k] ?? '')) ?? '');

        $c = [
            'app'        => $t('app'),
            'author'     => $t('author'),
            'link'       => trim((string) ($in['link'] ?? '')),
            'github_url' => trim((string) ($in['github_url'] ?? '')),
            'flow'       => HtmlSanitizer::clean((string) ($in['flow'] ?? '')),
            'public'     => ($in['visibility'] ?? 'public') !== 'private',
        ];

        // Isi case study (terjemahan id). `deskripsi` lama dipakai hanya sebagai cadangan pendekatan bila field baru kosong.
        $rich = static fn (string $k): string => HtmlSanitizer::clean((string) ($in[$k] ?? ''));
        $solution = $rich('solution');
        if (HtmlSanitizer::toPlain($solution) === '' && trim((string) ($in['deskripsi'] ?? '')) !== '') {
            $solution = HtmlSanitizer::fromPlain((string) $in['deskripsi']);
        }
        $content = [
            'summary' => $t('summary'), 'role' => $t('role'),
            'problem' => $rich('problem'), 'solution' => $solution, 'role_points' => $rich('role_points'), 'lessons' => $rich('lessons'),
            'metrics' => [],
        ];
        foreach ((array) ($in['metrics'] ?? []) as $m) {
            $m = is_array($m) ? $m : [];
            $v = trim(preg_replace('/\s+/u', ' ', (string) ($m['value'] ?? '')) ?? '');
            $l = trim(preg_replace('/\s+/u', ' ', (string) ($m['label'] ?? '')) ?? '');
            if ($v !== '' || $l !== '') { $content['metrics'][] = ['value' => $v, 'label' => $l]; }
        }
        $c['content'] = $content;
        // kolom lama `deskripsi` (halaman lama): teks biasa dari pendekatan, atau ringkasan
        $c['deskripsi'] = HtmlSanitizer::toPlain($solution) !== '' ? HtmlSanitizer::toPlain($solution) : $content['summary'];

        // kategori: hanya dari daftar
        $cats = array_values(array_unique(array_filter((array) ($in['jenis'] ?? []), 'is_string')));
        $cats = array_values(array_intersect(ProjectRepository::CATEGORIES, $cats));
        $c['jenis'] = implode(', ', $cats);

        // kolaborator & teknologi: pisah koma, dedupe tanpa memandang huruf besar/kecil
        foreach (['author', 'tools'] as $f) {
            $seen = []; $items = [];
            foreach (explode(',', (string) ($in[$f] ?? '')) as $item) {
                $item = trim(preg_replace('/\s+/u', ' ', $item) ?? '');
                if ($item !== '' && !isset($seen[mb_strtolower($item)])) {
                    $seen[mb_strtolower($item)] = true;
                    $items[] = $item;
                }
            }
            $c[$f] = implode(', ', $items);
        }

        if ($c['app'] === '')       { $err['app'] = 'Nama project wajib diisi.'; }
        if ($c['author'] === '')    { $err['author'] = 'Kolaborator/pembuat wajib diisi.'; }
        if ($c['deskripsi'] === '') { $err['summary'] = 'Isi minimal ringkasan atau pendekatan project.'; }
        if (mb_strlen($content['summary']) > 160) { $err['summary'] = 'Ringkasan maks 160 karakter.'; }
        if (mb_strlen($content['role']) > 255) { $err['role'] = 'Peran maks 255 karakter.'; }
        foreach (['problem' => 'Latar belakang', 'lessons' => 'Pelajaran'] as $f => $label) {
            if (strlen($content[$f]) > self::RICH_TEXT_MAX) { $err[$f] = "$label terlalu panjang."; }
        }
        if (count($content['metrics']) > self::MAX_METRICS) { $err['metrics'] = 'Maksimal ' . self::MAX_METRICS . ' metrik.'; }
        foreach ($content['metrics'] as $m) {
            if ($m['value'] === '' || $m['label'] === '') { $err['metrics'] = 'Setiap metrik perlu angka/nilai dan keterangan.'; break; }
            if (mb_strlen($m['value']) > 50 || mb_strlen($m['label']) > 255) { $err['metrics'] = 'Nilai metrik maks 50 karakter, keterangan maks 255.'; break; }
        }
        if (!$cats)                 { $err['jenis'] = 'Pilih minimal satu kategori.'; }
        if ($c['link'] === '')      { $err['link'] = 'Link wajib diisi.'; }
        elseif (!self::url($c['link'])) { $err['link'] = 'Link harus berupa URL http:// atau https:// yang valid.'; }
        if ($c['github_url'] !== '' && !self::url($c['github_url'])) { $err['github_url'] = 'URL GitHub harus berupa http:// atau https:// yang valid.'; }

        foreach (self::LIMITS as $field => $max) {
            if (!isset($err[$field]) && isset($c[$field]) && mb_strlen(htmlspecialchars((string) $c[$field], ENT_QUOTES, 'UTF-8')) > $max) {
                $err[$field] = in_array($field, ['tools', 'jenis', 'author'], true)
                    ? "Terlalu panjang (maks $max karakter tersimpan). Kurangi jumlah " . ['tools' => 'teknologi', 'jenis' => 'kategori', 'author' => 'kolaborator'][$field] . '.'
                    : "Terlalu panjang (maks $max karakter).";
            }
        }
        return [$err, $c];
    }

    private static function url(string $u): bool
    {
        return (bool) filter_var($u, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $u) === 1;
    }
}
