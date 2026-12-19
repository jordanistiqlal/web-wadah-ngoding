<?php
declare(strict_types=1);

/**
 * Layar Profil & Hero (singleton), langsung ke DB lewat Store. Statistik dari PublicApi (baca saja).
 * Headline satu field (bahasa Indonesia); versi Inggris diterjemahkan otomatis (Translator). CV dirakit dinamis di /cv.
 */
final class ProfileService
{
    public const AVAILABILITY = ['' => '— Tidak ditampilkan —', 'open_to_work' => 'Terbuka untuk bekerja', 'freelance' => 'Menerima freelance', 'unavailable' => 'Tidak tersedia'];
    /** Platform baku; tautan lain yang sudah ada di API tetap dipertahankan sebagai baris tambahan. */
    public const SOCIALS = ['github' => 'GitHub', 'linkedin' => 'LinkedIn', 'instagram' => 'Instagram', 'x' => 'X / Twitter', 'youtube' => 'YouTube', 'website' => 'Website'];
    private const KEY_RE = '/^[a-z0-9_-]{1,30}$/';

    /** Hasil terjemahan headline pada save() terakhir: translated|unchanged|failed|cleared (null bila belum save). */
    public ?string $lastTranslation = null;

    private const LOCALES = ['id', 'en'];
    private const COLS = ['full_name', 'photo_url', 'email', 'availability', 'cv_url_id', 'cv_url_en'];

    public function get(): array
    {
        return self::hydrate($this->load());
    }

    /** Bentuk kanonik dari DB (sama dengan respons admin API lama), lalu di-hydrate untuk form. */
    private function load(): array
    {
        $p = Store::row('SELECT * FROM profile WHERE id = 1');
        $translations = ['id' => null, 'en' => null];
        foreach (Store::rows('SELECT locale, headline, summary FROM profile_translations') as $r) {
            $translations[$r['locale']] = ['headline' => $r['headline'] ?: null, 'summary' => $r['summary'] ?: null];
        }
        $socials = $p ? json_decode((string) $p['socials'], true) : null;
        $status = [];
        foreach (self::LOCALES as $l) {
            $status[$l] = $translations[$l] !== null && (Store::filled($translations[$l]['headline']) || Store::filled($translations[$l]['summary']));
        }
        return [
            'full_name' => $p['full_name'] ?? null ?: null,
            'photo_url' => $p['photo_url'] ?? null ?: null,
            'email' => $p['email'] ?? null ?: null,
            'availability' => $p['availability'] ?? null ?: null,
            'socials' => is_array($socials) ? $socials : [],
            'cv_url_id' => $p['cv_url_id'] ?? null ?: null,
            'cv_url_en' => $p['cv_url_en'] ?? null ?: null,
            'headline' => $translations['id']['headline'] ?? null,
            'translations' => $translations,
            'translation_status' => $status,
        ];
    }

    private static function shape(): array
    {
        $tr = Validate::object(['headline' => Validate::string(['max' => 160]), 'summary' => Validate::string(['max' => 1000])]);
        return [
            'full_name' => Validate::string(['max' => 150]),
            'photo_url' => Validate::url(['max' => 500]),
            'email' => Validate::email(['max' => 150]),
            'availability' => Validate::enum(['open_to_work', 'freelance', 'unavailable']),
            'socials' => Validate::map(Validate::url(['max' => 500])),
            'cv_url_id' => Validate::url(['max' => 500]),
            'cv_url_en' => Validate::url(['max' => 500]),
            // headline tunggal (bahasa Indonesia); versi Inggris diterjemahkan otomatis saat disimpan
            'headline' => Validate::string(['max' => 160]),
            'translations' => Validate::object(['id' => $tr, 'en' => $tr]),
        ];
    }

    /** @throws ServiceException validasi gagal */
    public function save(array $item): array
    {
        $v = Validate::run(self::shape(), self::toBody($item));
        $current = $this->load();

        // trs[loc]: tidak ada = jangan diubah; null = hapus baris; array = tulis
        $trs = [];
        foreach (self::LOCALES as $loc) {
            if (isset($v['translations']) && is_array($v['translations']) && array_key_exists($loc, $v['translations'])) {
                $trs[$loc] = $v['translations'][$loc];
            }
        }
        $this->lastTranslation = 'unchanged';
        if (array_key_exists('headline', $v)) {
            $base = static fn (string $loc) => array_key_exists($loc, $trs) ? $trs[$loc] : $current['translations'][$loc];
            $withHeadline = static function (string $loc, ?string $headline) use ($base): ?array {
                $b = $base($loc) ?? [];
                return !$headline && !Store::filled($b['summary'] ?? null) ? null : ['headline' => $headline ?: null, 'summary' => ($b['summary'] ?? null) ?: null];
            };
            $src = $v['headline'];   // null = dikosongkan
            $en = null;
            if ($src) {
                $same = $src === ($current['headline'] ?? '') && Store::filled($current['translations']['en']['headline'] ?? null);
                if ($same) {
                    $en = $current['translations']['en']['headline'];
                } else {
                    $out = Translator::translate($src, 'id', 'en');   // di luar transaksi DB (jaringan)
                    $this->lastTranslation = $out ? 'translated' : 'failed';
                    $en = $out ? mb_substr($out, 0, 160) : null;
                }
            } else {
                $this->lastTranslation = 'cleared';
            }
            $trs['id'] = $withHeadline('id', $src);
            $trs['en'] = $withHeadline('en', $en);
        }

        Store::tx(function () use ($v, $current, $trs): void {
            $m = $v + $current;
            $cols = self::COLS;
            Store::exec(
                'INSERT INTO profile (id, ' . implode(', ', $cols) . ', socials) VALUES (1, ' . implode(', ', array_fill(0, count($cols), '?')) . ', ?) ON DUPLICATE KEY UPDATE '
                . implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", $cols)) . ', socials = VALUES(socials)',
                [...array_map(static fn ($c) => $m[$c] ?? null, $cols), json_encode((object) ($m['socials'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]
            );
            foreach (self::LOCALES as $loc) {
                if (!array_key_exists($loc, $trs)) {
                    continue;
                }
                if ($trs[$loc] === null) {
                    Store::exec('DELETE FROM profile_translations WHERE locale = ?', [$loc]);
                } else {
                    Store::exec('INSERT INTO profile_translations (locale, headline, summary) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE headline = VALUES(headline), summary = VALUES(summary)',
                        [$loc, $trs[$loc]['headline'] ?: null, $trs[$loc]['summary'] ?: null]);
                }
            }
            Store::audit('profile', 1, 'update');
        });
        return self::hydrate($this->load());
    }

    /** @return array<string,mixed> kartu statistik (kosong jika gagal; tidak fatal) */
    public function stats(): array
    {
        try {
            return PublicApi::statsData();
        } catch (Throwable $e) {
            return [];
        }
    }

    public static function blank(): array
    {
        return ['full_name' => '', 'photo_url' => '', 'email' => '', 'availability' => '', 'socials' => [],
            'headline' => '', 'headline_en' => '', 'summary_id' => '', 'summary_en' => '', 'status' => ['id' => false, 'en' => false]];
    }

    public static function hydrate(array $x): array
    {
        $o = self::blank();
        foreach (['full_name', 'photo_url', 'email', 'availability'] as $k) {
            $o[$k] = isset($x[$k]) && is_scalar($x[$k]) ? (string) $x[$k] : '';
        }
        foreach ((array) ($x['socials'] ?? []) as $k => $v) {
            if (is_string($k) && is_scalar($v)) {
                $o['socials'][$k] = (string) $v;
            }
        }
        $o['headline'] = (string) ($x['translations']['id']['headline'] ?? '');
        $o['headline_en'] = (string) ($x['translations']['en']['headline'] ?? '');   // hasil terjemahan otomatis (hanya tampil)
        foreach (['id', 'en'] as $loc) {
            $o['summary_' . $loc] = (string) ($x['translations'][$loc]['summary'] ?? '');
            $o['status'][$loc] = !empty($x['translation_status'][$loc]);
        }
        return $o;
    }

    public static function fromPost(array $p): array
    {
        $s = static fn ($v): string => is_string($v) ? trim($v) : '';
        $it = self::blank();
        foreach (['full_name', 'photo_url', 'email', 'availability', 'headline', 'summary_id', 'summary_en'] as $k) {
            $it[$k] = $s($p[$k] ?? '');
        }
        if (!isset(self::AVAILABILITY[$it['availability']])) {
            $it['availability'] = $s($p['availability'] ?? '');   // nilai asing tetap dikirim agar API yang menolak
        }
        foreach ((array) ($p['socials'] ?? []) as $k => $v) {
            $k = is_string($k) ? strtolower(trim($k)) : '';
            $v = $s($v);
            if ($k !== '' && $v !== '' && preg_match(self::KEY_RE, $k)) {
                $it['socials'][$k] = $v;
            }
        }
        // tautan tambahan (nama + URL)
        $xk = strtolower($s($p['social_extra_key'] ?? ''));
        $xv = $s($p['social_extra_url'] ?? '');
        if ($xv !== '' && $xk !== '' && preg_match(self::KEY_RE, $xk)) {
            $it['socials'][$xk] = $xv;
        }
        return $it;
    }

    public static function toBody(array $it): array
    {
        $n = static fn ($v) => ($v === null || $v === '') ? null : $v;
        // headline dikirim terpisah (API menerjemahkannya); translations hanya membawa ringkasan
        $tr = static fn (string $loc) => ($it["summary_$loc"] ?? '') === '' ? null : ['summary' => $it["summary_$loc"]];
        return [
            'full_name' => $n($it['full_name'] ?? null),
            'photo_url' => $n($it['photo_url'] ?? null),
            'email' => $n($it['email'] ?? null),
            'availability' => $n($it['availability'] ?? null),
            'headline' => $n($it['headline'] ?? null),
            'socials' => (object) ($it['socials'] ?? []),   // {} (bukan []) agar menjadi objek JSON
            'translations' => ['id' => $tr('id'), 'en' => $tr('en')],
        ];
    }
}
