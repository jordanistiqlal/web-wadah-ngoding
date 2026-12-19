<?php
/** Uji TechnologyService langsung ke DB uji (lihat tests/_db.php). */
declare(strict_types=1);
require __DIR__ . '/_db.php';

// Data uji sendiri (nama/slug khusus) agar data contoh lain di DB uji tidak tersentuh
$clean = static function (): void {
    $in = "(SELECT id FROM technologies WHERE slug LIKE 'zt-%')";
    Store::exec("DELETE FROM project_technologies WHERE technology_id IN $in");
    Store::exec("DELETE FROM experience_technologies WHERE technology_id IN $in");
    Store::exec("DELETE FROM technologies WHERE slug LIKE 'zt-%'");
};
$clean();
Store::exec("INSERT INTO technologies (name, slug, category, show_in_skills, sort_order) VALUES ('ZT PHP', 'zt-php', 'backend', 1, 9000), ('ZT Vue.js', 'zt-vue-js', 'frontend', 1, 9001)");
$php = (int) Store::row("SELECT id FROM technologies WHERE slug = 'zt-php'")['id'];
$vue = (int) Store::row("SELECT id FROM technologies WHERE slug = 'zt-vue-js'")['id'];
$pids = array_column(Store::rows("SELECT id FROM datawebsite d WHERE d.deleted_at IS NULL AND d.status = '1' AND COALESCE(d.visibility, 'public') = 'public' AND d.slug IS NOT NULL ORDER BY id LIMIT 5"), 'id');
foreach (array_slice($pids, 0, 3) as $pid) { Store::exec('INSERT INTO project_technologies (project_id, technology_id) VALUES (?, ?)', [$pid, $php]); }
foreach (array_slice($pids, 3, 2) as $pid) { Store::exec('INSERT INTO project_technologies (project_id, technology_id) VALUES (?, ?)', [$pid, $vue]); }
$s = new TechnologyService();

$it = TechnologyService::fromPost(['name' => ' ZT Laravel ', 'slug' => ' ZT-Laravel ', 'category' => 'backend', 'icon' => '', 'show_in_skills' => '1', 'aliases' => "laravel, Laravel,\n  lara vel ,, LARAVEL"]);
t('fromPost: trim, slug lowercase, alias unik (case-insensitive) & tanpa kosong', $it['name'] === 'ZT Laravel' && $it['slug'] === 'zt-laravel' && $it['aliases'] === ['laravel', 'lara vel'], json_encode($it['aliases']));
$b = TechnologyService::toBody($it);
t('toBody: icon kosong -> null, slug terisi dikirim', $b['icon'] === null && $b['slug'] === 'zt-laravel' && $b['show_in_skills'] === true);
t('toBody: slug kosong -> null (dibuat dari nama)', TechnologyService::toBody(['name' => 'X'])['slug'] === null);

$mine = static fn () => array_values(array_filter($GLOBALS['s']->all(), static fn ($x) => str_starts_with($x['slug'], 'zt-')));
$list = $mine();
t('list: teknologi uji, hydrate aman', count($list) === 2 && $list[0]['name'] === 'ZT PHP' && $list[0]['project_count'] === 3, json_encode($list[0] ?? null));
$e = ex(fn() => $s->save(null, TechnologyService::fromPost(['name' => '', 'category' => 'x', 'slug' => 'Bad Slug'])));
t('validasi: name & category terpetakan', $e && $e->isValidation() && isset($e->fields['name'], $e->fields['category']), json_encode($e?->fields));
$e = ex(fn() => $s->save(null, ['sort_order' => 2] + TechnologyService::fromPost(['name' => 'ZT PHP', 'category' => 'backend'])));
t('duplikat nama -> error di field name', $e && ($e->fields['name'] ?? '') === 'sudah dipakai');

$c = $s->save(null, ['sort_order' => 2] + $it);
t('create: id integer, slug, alias', is_int($c['id'] ?? null) && $c['slug'] === 'zt-laravel' && in_array('lara vel', $c['aliases'], true), json_encode($c));
$cid = (int) $c['id'];
$g = $s->save(null, ['sort_order' => 3] + TechnologyService::fromPost(['name' => 'ZT Café & Bar (private)', 'category' => 'method']));
t('slug otomatis dari nama (aksen, &, "(private)")', $g['slug'] === 'zt-cafe-and-bar', $g['slug'] ?? '');
t('kategori method -> tidak tampil di skills secara bawaan? (form selalu mengirim nilai eksplisit)', $g['show_in_skills'] === false);
$s->delete((int) $g['id']);
$u = $s->save($cid, ['sort_order' => 2] + TechnologyService::fromPost(['name' => 'ZT Laravel', 'category' => 'backend', 'show_in_skills' => ''], TechnologyService::hydrate($c)));
t('update: show_in_skills dimatikan', $u['show_in_skills'] === false);
t('update id tak ada -> notfound', ex(fn() => $s->save(987654, $it))?->type === 'notfound');

$e = ex(fn() => $s->delete($php));
t('hapus teknologi yang dipakai -> ditolak di field technology', $e && $e->isValidation() && isset($e->fields['technology']), json_encode($e?->fields));
$s->reorder([$vue, $php, $cid]);
t('reorder: urutan baru', array_column($mine(), 'id') === [$vue, $php, $cid], json_encode(array_column($mine(), 'id')));
t('reorder: id tidak valid ditolak', ex(fn() => $s->reorder([0]))?->type === 'notfound');

$e = ex(fn() => $s->merge($php, $php));
t('merge ke diri sendiri -> error into_id', $e && isset($e->fields['into_id']));
$e = ex(fn() => $s->merge(999999, $php));
t('merge id tak ada -> error from_id', $e && isset($e->fields['from_id']));
$r = $s->merge($vue, $php);
$after = array_column($mine(), null, 'id');
t('merge: dampak dilaporkan & tujuan = A+B', $r['moved'] === ['projects' => 2, 'experiences' => 0] && $after[$php]['project_count'] === 5 && !isset($after[$vue]), json_encode($r));
t('merge: nama sumber jadi alias tujuan', in_array('ZT Vue.js', $after[$php]['aliases'], true));
$s->delete($cid);
t('hapus teknologi tak terpakai berhasil', !isset(array_column($mine(), null, 'id')[$cid]));

$pub = (new PublicApi())->dispatch('GET', '/technologies');
$pubPhp = array_values(array_filter($pub[1]['data'] ?? [], static fn ($x) => $x['slug'] === 'zt-php'));
t('API publik /technologies membaca data admin', $pub[0] === 200 && count($pubPhp) === 1 && $pubPhp[0]['project_count'] === 5 && !array_filter($pub[1]['data'], static fn ($x) => $x['slug'] === 'zt-vue-js'));
$clean();
done();
