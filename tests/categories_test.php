<?php
/** Uji ExperienceCategoryService + category di JourneyService langsung ke DB uji (lihat tests/_db.php). Memakai slug "zt-*". */
declare(strict_types=1);
require __DIR__ . '/_db.php';

$clean = static function (): void {
    foreach (Store::rows("SELECT id FROM companies WHERE company LIKE 'ZT %'") as $r) { Store::exec('DELETE FROM positions WHERE induk_id = ?', [$r['id']]); Store::exec('DELETE FROM companies WHERE id = ?', [$r['id']]); }
    Store::exec("DELETE FROM experience_categories WHERE slug LIKE 'zt-%'");
};
$clean();
seed_categories();
$c = new ExperienceCategoryService();
$j = new JourneyService();

$all = $c->all();
t('all: daftar kategori, label terpecah id/en bila ada isi', $all === [] || isset($all[0]['label_id'], $all[0]['label_en'], $all[0]['entry_count']));
t('slugify: label -> slug (aksen & spasi)', ExperienceCategoryService::slugify(' Freelance Pekerja Lépas! ') === 'freelance-pekerja-lepas');
$it = ExperienceCategoryService::fromPost(['slug' => 'zt-freelance', 'label_id' => 'Freelance', 'label_en' => 'Freelance', 'color' => ' #10b981 ', 'sort_order' => '5', 'visible' => '1']);
t('fromPost: slug otomatis dari label, warna di-trim, urutan int, visible', $it['slug'] === 'zt-freelance' && $it['color'] === '#10b981' && $it['sort_order'] === 5 && $it['visible'] === true);
t('fromPost: slug eksplisit dihormati (lowercase); slug lama tidak bisa ditimpa POST', ExperienceCategoryService::fromPost(['slug' => 'Riset', 'label_id' => 'x'])['slug'] === 'riset' && ExperienceCategoryService::fromPost(['slug' => 'x', 'label_id' => 'y'], 'asli')['slug'] === 'asli');
t('toBody: color kosong -> null; label bersarang', ExperienceCategoryService::toBody(ExperienceCategoryService::blank())['color'] === null && ExperienceCategoryService::toBody($it)['label'] === ['id' => 'Freelance', 'en' => 'Freelance']);
t('default_on: bawaan tercentang; fromPost tanpa checkbox = mati; toBody meneruskannya', ExperienceCategoryService::blank()['default_on'] === true && ExperienceCategoryService::fromPost(['label_id' => 'x'])['default_on'] === false && ExperienceCategoryService::fromPost(['label_id' => 'x', 'default_on' => '1'])['default_on'] === true && ExperienceCategoryService::toBody(['default_on' => false] + ExperienceCategoryService::blank())['default_on'] === false && ExperienceCategoryService::hydrate(['slug' => 'a'])['default_on'] === true);
t('validColor menolak non-hex (cegah injeksi style)', ExperienceCategoryService::validColor('red;x:y') === null && ExperienceCategoryService::validColor('#10b981') === '#10b981');

$new = $c->save(null, $it);
t('create: tersimpan, entry_count 0', $new['slug'] === 'zt-freelance' && $new['color'] === '#10b981' && $new['entry_count'] === 0);
$e = ex(fn() => $c->save(null, $it));
t('create duplikat -> 409 terpetakan ke field slug', $e && $e->isValidation() && ($e->fields['slug'] ?? '') === 'sudah dipakai', json_encode($e?->fields));
$e = ex(fn() => $c->save(null, ExperienceCategoryService::fromPost(['slug' => 'ok', 'label_id' => '', 'label_en' => '', 'color' => 'biru'])));
t('validasi: label.id, label.en, color terpetakan', $e && isset($e->fields['label.id'], $e->fields['label.en'], $e->fields['color']), json_encode($e?->fields));
$up = $c->save('zt-freelance', ['label_id' => 'Lepas', 'label_en' => 'Freelance', 'color' => '', 'sort_order' => 1, 'visible' => false] + $new);
t('update: label/warna/visible berubah, slug tetap', $up['slug'] === 'zt-freelance' && $up['label_id'] === 'Lepas' && $up['color'] === '' && $up['visible'] === false);
t('slug tak valid -> notfound sebelum request', ex(fn() => $c->delete('../x'))?->type === 'notfound');

// experience: category dikirim/diturunkan
$base0 = JourneyService::fromPost(['type' => 'work', 'organization' => 'ZT Acme', 'visible' => '1', 'positions' => [0 => ['title_id' => 'Dev', 'start_date' => '2022-01-01', 'end_date' => '2022-12-01']]]);
t('toBody: category kosong tidak dikirim (bukan null yang mengosongkan)', !array_key_exists('category', JourneyService::toBody($base0)));
$a = $j->save(null, $base0);
t('experience baru tanpa category -> diturunkan dari type (software-developer)', ($a['category'] ?? null) === 'software-developer');
$withCat = $base0; $withCat['category'] = 'zt-freelance'; $withCat['organization'] = 'ZT Lepas Co';
$b = $j->save(null, $withCat);
t('experience dengan category dipilih -> tersimpan', ($b['category'] ?? null) === 'zt-freelance');
$edit = JourneyService::hydrate($b); $edit['organization'] = 'ZT Lepas Co 2'; $edit['category'] = '';
$b2 = $j->save($b['id'], $edit);
t('ubah tanpa memilih category -> dipertahankan', ($b2['category'] ?? null) === 'zt-freelance');
$bad = $withCat; $bad['category'] = 'tidak-ada';
$e = ex(fn() => $j->save(null, $bad));
t('category tak dikenal -> 422 fields.category', $e && isset($e->fields['category']), json_encode($e?->fields));
t('entry_count mengikuti pemakaian', array_column($c->all(), 'entry_count', 'slug')['zt-freelance'] === 1);

$e = ex(fn() => $c->delete('zt-freelance'));
t('hapus kategori terpakai -> ditolak dengan pesan API di fields.slug', $e && str_contains($e->fields['slug'] ?? '', 'masih dipakai 1 experience'), json_encode($e?->fields));
$e = ex(fn() => $c->delete('others'));
t('hapus others -> ditolak', $e && str_contains($e->fields['slug'] ?? '', 'cadangan'));
$j->delete($b['id']);
$c->delete('zt-freelance');
t('hapus kategori kosong -> berhasil', !in_array('zt-freelance', array_column($c->all(), 'slug'), true));
$c->save(null, $it);
$b = $j->save(null, $withCat);

// kategori disembunyikan -> entrinya hilang dari API publik
$x = $b;
$pub = (new PublicApi())->dispatch('GET', '/experiences?lang=id');
t('entri berkategori tampil di API publik dengan label kategori', in_array('ZT Lepas Co', array_column($pub[1]['data'], 'organization'), true));
$c->save('zt-freelance', ['label_id' => 'Lepas', 'label_en' => 'Freelance', 'color' => '', 'sort_order' => 1, 'visible' => false] + $new);
$pub = (new PublicApi())->dispatch('GET', '/experiences?lang=id');
t('kategori disembunyikan -> entrinya tidak tampil', !in_array('ZT Lepas Co', array_column($pub[1]['data'], 'organization'), true));
$clean();
done();
