<?php
declare(strict_types=1);

/**
 * Kategori Journey (filter checkbox di situs publik): langsung ke DB lewat Store (tabel experience_categories).
 * Item: slug, label_id, label_en, color (#RRGGBB|''), sort_order, visible, default_on (tercentang di awal pada filter publik), entry_count.
 */
final class ExperienceCategoryService
{
    public const RESERVED = ['others'];          // tidak bisa dihapus (cadangan untuk experience tanpa kategori)
    public const DEFAULT_COLOR = '#3b82f6';      // biru bawaan situs bila color kosong
    private const SLUG_RE = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** @return list<array> */
    public function all(): array
    {
        return array_map([self::class, 'hydrate'], $this->load());
    }

    /** Bentuk kanonik dari DB (sama dengan respons admin API lama). */
    private function load(?string $slug = null): array
    {
        $rows = Store::rows('SELECT * FROM experience_categories ' . ($slug !== null ? 'WHERE slug = ? ' : '') . 'ORDER BY sort_order, slug', $slug !== null ? [$slug] : []);
        $counts = array_column(Store::rows("SELECT COALESCE(category, 'others') AS slug, COUNT(*) AS n FROM companies GROUP BY 1"), 'n', 'slug');
        return array_map(static fn (array $r) => [
            'slug' => $r['slug'], 'label' => ['id' => $r['label_id'], 'en' => $r['label_en']], 'color' => $r['color'] ?: null,
            'sort_order' => (int) $r['sort_order'], 'visible' => (bool) $r['visible'], 'default_on' => (bool) $r['default_on'], 'entry_count' => (int) ($counts[$r['slug']] ?? 0),
        ], $rows);
    }

    private static function shape(bool $update): array
    {
        return [
            'slug' => $update ? Validate::string(['max' => 64]) : Validate::string(['required' => true, 'max' => 64, 'pattern' => self::SLUG_RE, 'patternMessage' => 'huruf kecil/angka dipisah strip, mis. software-developer']),
            'label' => Validate::object(['id' => Validate::string(['required' => true, 'max' => 80]), 'en' => Validate::string(['required' => true, 'max' => 80])], ['required' => true]),
            'color' => Validate::string(['pattern' => '/^#[0-9a-fA-F]{6}$/', 'patternMessage' => 'format #RRGGBB']),
            'sort_order' => Validate::int(['min' => 0]),
            'visible' => Validate::bool(),
            'default_on' => Validate::bool(),
        ];
    }

    /** Simpan: buat bila $slug null, selain itu ubah (slug tidak berubah). @throws ServiceException */
    public function save(?string $slug, array $item): array
    {
        $body = self::toBody($item);
        if ($slug !== null) {
            $this->assertSlug($slug);
            if (!Store::row('SELECT slug FROM experience_categories WHERE slug = ?', [$slug])) {
                throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
            }
            $body['slug'] = $slug;
        }
        $v = Validate::run(self::shape($slug !== null), $body);
        $vals = [$v['label']['id'], $v['label']['en'], ($v['color'] ?? null) ?: null, $v['sort_order'] ?? 0, array_key_exists('visible', $v) ? (int) (bool) $v['visible'] : 1, array_key_exists('default_on', $v) ? (int) (bool) $v['default_on'] : 1];
        if ($slug === null) {
            if (Store::row('SELECT slug FROM experience_categories WHERE slug = ?', [$v['slug']])) {
                throw new ServiceException('validation', 'Slug sudah dipakai.', 409, ['slug' => 'sudah dipakai']);
            }
            Store::tx(function () use ($v, $vals): void {
                Store::exec('INSERT INTO experience_categories (label_id, label_en, color, sort_order, visible, default_on, slug) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$vals, $v['slug']]);
                Store::audit('experience-categories', $v['slug'], 'create');
            });
            $slug = $v['slug'];
        } else {
            Store::tx(function () use ($slug, $vals): void {
                Store::exec('UPDATE experience_categories SET label_id = ?, label_en = ?, color = ?, sort_order = ?, visible = ?, default_on = ? WHERE slug = ?', [...$vals, $slug]);
                Store::audit('experience-categories', $slug, 'update');
            });
        }
        return self::hydrate($this->load($slug)[0]);
    }

    /** Ditolak bila masih dipakai experience (cegah entri yatim) atau kategori cadangan. */
    public function delete(string $slug): void
    {
        $this->assertSlug($slug);
        if (!Store::row('SELECT slug FROM experience_categories WHERE slug = ?', [$slug])) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
        if (in_array($slug, self::RESERVED, true)) {
            throw new ServiceException('validation', 'Kategori cadangan.', 409, ['slug' => 'kategori cadangan tidak bisa dihapus']);
        }
        $n = (int) Store::row('SELECT COUNT(*) AS n FROM companies WHERE category = ?', [$slug])['n'];
        if ($n > 0) {
            throw new ServiceException('validation', 'Kategori masih dipakai.', 409, ['slug' => "masih dipakai $n experience; pindahkan dulu"]);
        }
        Store::tx(function () use ($slug): void {
            Store::exec('DELETE FROM experience_categories WHERE slug = ?', [$slug]);
            Store::audit('experience-categories', $slug, 'delete');
        });
    }

    public static function blank(): array
    {
        return ['slug' => '', 'label_id' => '', 'label_en' => '', 'color' => '', 'sort_order' => 0, 'visible' => true, 'default_on' => true, 'entry_count' => 0];
    }

    public static function hydrate(array $x): array
    {
        $o = self::blank();
        $o['slug'] = (string) ($x['slug'] ?? '');
        $o['label_id'] = (string) ($x['label']['id'] ?? '');
        $o['label_en'] = (string) ($x['label']['en'] ?? '');
        $o['color'] = self::validColor($x['color'] ?? null) ?? '';
        $o['sort_order'] = (int) ($x['sort_order'] ?? 0);
        $o['visible'] = !isset($x['visible']) || !empty($x['visible']);
        $o['default_on'] = !isset($x['default_on']) || !empty($x['default_on']);
        $o['entry_count'] = (int) ($x['entry_count'] ?? 0);
        return $o;
    }

    /** Slug dari POST; kosong -> diturunkan dari label Indonesia. $existing: slug asli (tidak boleh diganti lewat POST). */
    public static function fromPost(array $p, ?string $existingSlug = null): array
    {
        $s = static fn ($v): string => is_string($v) ? trim($v) : '';
        $it = self::blank();
        $it['label_id'] = $s($p['label_id'] ?? '');
        $it['label_en'] = $s($p['label_en'] ?? '');
        $it['slug'] = $existingSlug ?? ($s($p['slug'] ?? '') !== '' ? strtolower($s($p['slug'])) : self::slugify($it['label_id']));
        $it['color'] = $s($p['color'] ?? '');
        $so = $s($p['sort_order'] ?? '');
        $it['sort_order'] = preg_match('/^\d+$/', $so) ? (int) $so : ($so === '' ? 0 : -1);   // -1 ditolak API (min 0)
        $it['visible'] = !empty($p['visible']);
        $it['default_on'] = !empty($p['default_on']);
        return $it;
    }

    public static function toBody(array $it): array
    {
        return [
            'slug' => (string) $it['slug'],
            'label' => ['id' => (string) $it['label_id'], 'en' => (string) $it['label_en']],
            'color' => ($it['color'] ?? '') === '' ? null : (string) $it['color'],
            'sort_order' => (int) ($it['sort_order'] ?? 0),
            'visible' => !empty($it['visible']),
            'default_on' => !isset($it['default_on']) || !empty($it['default_on']),
        ];
    }

    public static function slugify(string $label): string
    {
        // iconv //TRANSLIT berbeda antar platform (Windows memberi '?'), jadi pakai peta aksen sendiri
        $t = strtr($label, ['à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ù' => 'u', 'ú' => 'u',
            'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss', 'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ä' => 'A', 'È' => 'E', 'É' => 'E',
            'Ê' => 'E', 'Ì' => 'I', 'Í' => 'I', 'Ò' => 'O', 'Ó' => 'O', 'Ö' => 'O', 'Ù' => 'U', 'Ú' => 'U', 'Ü' => 'U', 'Ç' => 'C', 'Ñ' => 'N']);
        $t = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $t) ?? '');
        return trim($t, '-');
    }

    /** #RRGGBB atau null. Dipakai sebelum nilai masuk atribut style. */
    public static function validColor(mixed $c): ?string
    {
        return is_string($c) && preg_match('/^#[0-9a-fA-F]{6}$/', $c) === 1 ? $c : null;
    }

    /** Peta slug => item, untuk lencana di daftar experience. */
    public static function bySlug(array $cats): array
    {
        return array_column($cats, null, 'slug');
    }

    /** Kategori bawaan menurut jenis (sama dengan turunan di API). */
    public static function defaultForType(string $type): string
    {
        return $type === 'education' ? 'education' : 'software-developer';
    }

    private function assertSlug(string $slug): void
    {
        if (strlen($slug) > 64 || !preg_match(self::SLUG_RE, $slug)) {
            throw new ServiceException('notfound', 'Data tidak ditemukan.', 404);
        }
    }
}
