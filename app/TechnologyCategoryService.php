<?php
declare(strict_types=1);

/** Kategori Teknologi & Skill (tabel technology_categories): tambah, ubah nama, urutkan, hapus. Hapus -> teknologinya jadi "belum dikategorikan". */
final class TechnologyCategoryService
{
    private static ?array $cache = null;

    /** @return list<array{slug:string,label:string,visible:bool,sort_order:int,count:int}> */
    public static function all(): array
    {
        return array_map(static fn (array $r) => ['slug' => $r['slug'], 'label' => $r['label'], 'visible' => (bool) $r['visible'], 'sort_order' => (int) $r['sort_order'], 'count' => (int) $r['n']],
            Store::rows('SELECT c.slug, c.label, c.visible, c.sort_order, (SELECT COUNT(*) FROM technologies t WHERE t.category = c.slug) AS n FROM technology_categories c ORDER BY c.sort_order, c.label'));
    }

    /** @return array<string,string> slug => label */
    public static function map(): array
    {
        return self::$cache ??= array_column(Store::rows('SELECT slug, label FROM technology_categories ORDER BY sort_order, label'), 'label', 'slug');
    }

    /** @throws ServiceException */
    public function add(string $label): array
    {
        $label = $this->label($label);
        $base = Store::slugify($label, 60) ?: 'kategori';
        $slug = $base;
        for ($i = 2; Store::row('SELECT slug FROM technology_categories WHERE slug = ?', [$slug]); $i++) { $slug = substr($base, 0, 56) . "-$i"; }
        $max = (int) (Store::row('SELECT COALESCE(MAX(sort_order), 0) m FROM technology_categories')['m'] ?? 0);
        Store::exec('INSERT INTO technology_categories (slug, label, sort_order) VALUES (?, ?, ?)', [$slug, $label, $max + 1]);
        Store::audit('technology_categories', $slug, 'create');
        self::$cache = null;
        return ['slug' => $slug, 'label' => $label];
    }

    /** @throws ServiceException */
    public function rename(string $slug, string $label): void
    {
        $this->exists($slug);
        $label = $this->label($label, $slug);
        Store::exec('UPDATE technology_categories SET label = ? WHERE slug = ?', [$label, $slug]);
        Store::audit('technology_categories', $slug, 'update');
        self::$cache = null;
    }

    /** Tampilkan/sembunyikan kategori di bagian Keahlian portfolio. */
    public function setVisible(string $slug, bool $visible): void
    {
        $this->exists($slug);
        Store::exec('UPDATE technology_categories SET visible = ? WHERE slug = ?', [$visible ? 1 : 0, $slug]);
        Store::audit('technology_categories', $slug, 'update');
        self::$cache = null;
    }

    /** Geser satu langkah ('up'|'down'). */
    public function move(string $slug, string $dir): void
    {
        $this->exists($slug);
        $slugs = array_column(self::all(), 'slug');
        $i = array_search($slug, $slugs, true);
        $j = $dir === 'up' ? $i - 1 : $i + 1;
        if (!isset($slugs[$j])) { return; }
        [$slugs[$i], $slugs[$j]] = [$slugs[$j], $slugs[$i]];
        Store::tx(function () use ($slugs): void {
            foreach ($slugs as $n => $s) { Store::exec('UPDATE technology_categories SET sort_order = ? WHERE slug = ?', [$n + 1, $s]); }
        });
        self::$cache = null;
    }

    /** @return int jumlah teknologi yang menjadi belum dikategorikan */
    public function delete(string $slug): int
    {
        $this->exists($slug);
        $n = (int) Store::row('SELECT COUNT(*) n FROM technologies WHERE category = ?', [$slug])['n'];
        Store::tx(function () use ($slug): void {
            Store::exec('UPDATE technologies SET category = NULL WHERE category = ?', [$slug]);   // jaga-jaga selain ON DELETE SET NULL
            Store::exec('DELETE FROM technology_categories WHERE slug = ?', [$slug]);
            Store::audit('technology_categories', $slug, 'delete');
        });
        self::$cache = null;
        return $n;
    }

    private function exists(string $slug): void
    {
        if (!Store::row('SELECT slug FROM technology_categories WHERE slug = ?', [$slug])) {
            throw new ServiceException('notfound', 'Kategori tidak ditemukan.', 404);
        }
    }

    private function label(string $label, ?string $exceptSlug = null): string
    {
        $label = trim((string) preg_replace('/\s+/u', ' ', $label));
        if ($label === '' || mb_strlen($label) > 80) {
            throw new ServiceException('validation', 'Nama kategori wajib diisi (maks 80 karakter).', 422, ['label' => 'wajib diisi, maks 80 karakter']);
        }
        foreach (Store::rows('SELECT slug FROM technology_categories WHERE label = ?', [$label]) as $r) {
            if ($r['slug'] !== $exceptSlug) { throw new ServiceException('validation', 'Nama kategori sudah dipakai.', 422, ['label' => 'sudah dipakai']); }
        }
        return $label;
    }
}
