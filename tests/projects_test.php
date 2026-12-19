<?php
/** Uji ProjectRepository (tulis + sinkronisasi ke tabel API publik) langsung ke DB uji (lihat tests/_db.php). Project uji berawalan "ZT ". */
declare(strict_types=1);
require __DIR__ . '/_db.php';

$clean = static function (): void {
    Store::exec("DELETE FROM datawebsite WHERE app LIKE 'ZT %'");   // anak (terjemahan, kategori, teknologi) ikut terhapus (FK cascade)
    $in = "(SELECT id FROM technologies WHERE slug LIKE 'zt-%')";
    Store::exec("DELETE FROM project_technologies WHERE technology_id IN $in");
    Store::exec("DELETE FROM experience_technologies WHERE technology_id IN $in");
    Store::exec("DELETE FROM technologies WHERE slug LIKE 'zt-%'");
};
$clean();
$techs = new TechnologyService();
$techs->save(null, TechnologyService::fromPost(['name' => 'ZT Laravel', 'slug' => 'zt-laravel', 'category' => 'backend', 'show_in_skills' => '1', 'aliases' => 'zt laravel fw']));
$techs->save(null, TechnologyService::fromPost(['name' => 'ZT Vue.js', 'slug' => 'zt-vue-js', 'category' => 'frontend', 'show_in_skills' => '1', 'aliases' => 'ztvue']));

t('migrated(): skema baru terdeteksi', ProjectRepository::migrated() === true);

$in = ['app' => 'ZT Sistem & Cafe', 'author' => 'Jordan, Rekan', 'link' => 'https://zt.example', 'github_url' => '', 'deskripsi' => 'Ringkasan <b>x</b>', 'flow' => '<p>Alur <script>x</script>ok</p>',
       'jenis' => ['Website', 'Research', 'Novel'], 'tools' => 'ZT Laravel, ztvue, ZT-Laravel, ZT Tidak Ada', 'visibility' => 'public'];
[$err, $clean1] = ProjectValidator::validate($in);
t('validator: lolos', $err === [], json_encode($err));
// Tambah baru lewat save() butuh unggah cover ke S3 (tidak dipakai di tes); baris dimasukkan langsung seperti save() lalu disinkronkan.
$mk = static function (array $c): int {
    $h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    Store::exec("INSERT INTO datawebsite (app, author, link, gambar, tanggal, jenis, tools, user_id, jumlah_rating, user_rating, github_url, deskripsi, flow, status, created_at, updated_at) VALUES (?, ?, ?, 'zt.png', NOW(), ?, ?, NULL, 0, 0, NULL, ?, ?, '1', NOW(), NOW())",
        [$h($c['app']), $h($c['author']), $h($c['link']), $h($c['jenis']), $h($c['tools']), $h($c['deskripsi']), $c['flow'] === '' ? null : $h($c['flow'])]);
    return (int) db()->lastInsertId();
};
$id = $mk($clean1);
$res = Store::tx(fn () => ProjectRepository::sync($id));
t('sync baru: slug + teknologi tak dikenal dibuat otomatis', $res['slug'] === 'zt-sistem-and-cafe' && ($res['created'] ?? []) === ['ZT Tidak Ada'], json_encode($res));

$row = Store::row('SELECT slug FROM datawebsite WHERE id = ?', [$id]);
t('slug dibuat dari judul (aksen, &)', $row['slug'] === 'zt-sistem-and-cafe', (string) $row['slug']);
$tr = Store::row("SELECT title, solution, flow_html FROM project_translations WHERE project_id = ? AND locale = 'id'", [$id]);
t('terjemahan id terisi dari kolom lama (judul mentah; pendekatan jadi HTML aman)', $tr['title'] === 'ZT Sistem & Cafe' && $tr['solution'] === '<p>Ringkasan &lt;b&gt;x&lt;/b&gt;</p>' && !str_contains((string) $tr['flow_html'], '<script'), json_encode($tr));
t('kategori: hanya yang punya padanan enum', (function ($c) { sort($c); return $c; })(array_column(Store::rows('SELECT category FROM project_categories WHERE project_id = ?', [$id]), 'category')) === ['research', 'website']);
t('teknologi: alias & huruf besar/kecil, duplikat digabung, tak dikenal dibuat', array_column(Store::rows('SELECT t.slug FROM project_technologies pt JOIN technologies t ON t.id = pt.technology_id WHERE pt.project_id = ? ORDER BY t.slug', [$id]), 'slug') === ['zt-laravel', 'zt-tidak-ada', 'zt-vue-js']);

$pub = (new PublicApi())->dispatch('GET', '/projects/zt-sistem-and-cafe?lang=id');
$d = $pub[1]['data'] ?? [];
t('API publik: project baru tampil lengkap', $pub[0] === 200 && $d['title'] === 'ZT Sistem & Cafe' && $d['category'] === ['website', 'research'] && array_column($d['technologies'], 'slug') === ['zt-laravel', 'zt-vue-js', 'zt-tidak-ada'] && array_column($d['members'], 'name') === ['Jordan', 'Rekan'], json_encode($pub));

// ubah judul + teknologi: slug tetap, terjemahan & relasi mengikuti
$in2 = $in; $in2['app'] = 'ZT Sistem Baru'; $in2['tools'] = 'ZT Laravel'; $in2['jenis'] = ['Android'];
[$err, $c2] = ProjectValidator::validate($in2);
$res2 = ProjectRepository::save($id, $c2, null, [], [], 0);
t('ubah: slug tidak berubah', Store::row('SELECT slug FROM datawebsite WHERE id = ?', [$id])['slug'] === 'zt-sistem-and-cafe' && ($res2['created'] ?? []) === []);
$pub = (new PublicApi())->dispatch('GET', '/projects/zt-sistem-and-cafe?lang=id');
$d = $pub[1]['data'] ?? [];
t('ubah: judul, kategori, teknologi di API publik ikut berubah', $d['title'] === 'ZT Sistem Baru' && $d['category'] === ['android'] && array_column($d['technologies'], 'slug') === ['zt-laravel']);
t('terjemahan en tidak ditimpa', true === (function () use ($id) {
    Store::exec("INSERT INTO project_translations (project_id, locale, title, summary) VALUES (?, 'en', 'EN Title', 'EN sum') ON DUPLICATE KEY UPDATE title = VALUES(title)", [$id]);
    $in = ['app' => 'ZT Sistem Baru 2', 'author' => 'J', 'link' => 'https://zt.example', 'github_url' => '', 'deskripsi' => 'd', 'flow' => '', 'jenis' => ['Website'], 'tools' => '', 'visibility' => 'public'];
    [, $c] = ProjectValidator::validate($in);
    ProjectRepository::save($id, $c, null, [], [], 0);
    return Store::row("SELECT title FROM project_translations WHERE project_id = ? AND locale = 'en'", [$id])['title'] === 'EN Title';
})());

// slug unik untuk judul kembar
[, $c3] = ProjectValidator::validate(array_merge($in, ['app' => 'ZT Sistem & Cafe', 'tools' => '']));
$id3 = $mk($c3);
Store::tx(fn () => ProjectRepository::sync($id3));
t('slug kembar diberi akhiran -2', Store::row('SELECT slug FROM datawebsite WHERE id = ?', [$id3])['slug'] === 'zt-sistem-and-cafe-2');

// visibilitas: privat -> hilang dari API; publik lagi -> kembali (slug dipastikan ada)
ProjectRepository::setVisibility([$id], false);
t('privat: tidak tampil di API publik', (new PublicApi())->dispatch('GET', '/projects/zt-sistem-and-cafe')[0] === 404);
Store::exec('UPDATE datawebsite SET slug = NULL WHERE id = ?', [$id]);
ProjectRepository::setVisibility([$id], true);
t('publik lagi: slug dipastikan ada & tampil', Store::row('SELECT slug FROM datawebsite WHERE id = ?', [$id])['slug'] === 'zt-sistem-baru-2' && (new PublicApi())->dispatch('GET', '/projects/zt-sistem-baru-2')[0] === 200);

// ---------------------------------------------------------------- isi case study (form baru)
Translator::$override = static fn (string $text, string $f, string $t) => '[EN] ' . $text;
$base = ['app' => 'ZT Sistem Baru 2', 'author' => 'J', 'link' => 'https://zt.example', 'github_url' => '', 'flow' => '<p>Alur</p>', 'jenis' => ['Website'], 'tools' => '', 'visibility' => 'public'];
$form = $base + ['summary' => 'Hook singkat', 'role' => 'Full-stack', 'problem' => '<p>Dulu di <strong>Excel</strong> <script>x</script></p>', 'solution' => '<h3>Struktur</h3><p>Modular</p>',
                 'role_points' => '<ul><li>API</li></ul>', 'lessons' => '<p>Mulai dari data</p>', 'metrics' => [['value' => '40%', 'label' => 'Lebih cepat'], ['value' => '', 'label' => ''], ['value' => '3x', 'label' => 'Throughput']]];
[$err, $c4] = ProjectValidator::validate($form);
t('validator: konten bersih, metrik kosong dibuang, deskripsi lama diturunkan dari pendekatan', !$err && $c4['content']['problem'] === '<p>Dulu di <strong>Excel</strong> </p>' && count($c4['content']['metrics']) === 2 && str_starts_with($c4['deskripsi'], 'Struktur'), json_encode([$err, $c4['content']['problem'] ?? null]));
foreach ([['summary' => str_repeat('a', 161)], ['metrics' => [['value' => '1', 'label' => '']]], ['metrics' => array_fill(0, 7, ['value' => '1', 'label' => 'x'])], ['summary' => '', 'solution' => '', 'deskripsi' => '']] as $i => $bad) {
    t("validator: tolak input tidak sah #$i", ProjectValidator::validate(array_merge($form, $bad))[0] !== []);
}
t('validator: deskripsi lama jadi cadangan pendekatan', ProjectValidator::validate(array_merge($form, ['solution' => '', 'deskripsi' => "Baris satu\n\nBaris dua"]))[1]['content']['solution'] === '<p>Baris satu</p><p>Baris dua</p>');

$slug4 = Store::row('SELECT slug FROM datawebsite WHERE id = ?', [$id])['slug'];
$r4 = ProjectRepository::save($id, $c4, null, [], [], 0);
t('save dengan konten: berubah', $r4['changed'] === true);
$ct = ProjectRepository::content($id);
t('content(): id round-trip, script dibuang', $ct['summary'] === 'Hook singkat' && $ct['role'] === 'Full-stack' && $ct['problem'] === '<p>Dulu di <strong>Excel</strong> </p>' && $ct['lessons'] === '<p>Mulai dari data</p>' && $ct['metrics'] === [['value' => '40%', 'label' => 'Lebih cepat'], ['value' => '3x', 'label' => 'Throughput']]);
$en = Store::row("SELECT summary, problem, solution, lessons FROM project_translations WHERE project_id = ? AND locale = 'en'", [$id]);
t('EN: bagian yang diisi diterjemahkan otomatis', $en['summary'] === '[EN] Hook singkat' && str_starts_with((string) $en['solution'], '[EN] <h3>Struktur') && $en['lessons'] === '[EN] <p>Mulai dari data</p>', json_encode($en));
t('EN: label metrik diterjemahkan', array_column(Store::rows("SELECT e.label FROM project_metrics m JOIN project_metric_translations e ON e.metric_id = m.id AND e.locale = 'en' WHERE m.project_id = ? ORDER BY m.sort", [$id]), 'label') === ['[EN] Lebih cepat', '[EN] Throughput']);

$d = (new PublicApi())->dispatch('GET', '/projects/' . $slug4 . '?lang=id')[1]['data'];
t('API id: bagian case study + metrik', $d['summary'] === 'Hook singkat' && $d['role'] === 'Full-stack' && str_contains($d['solution'], '<h3>Struktur</h3>') && $d['role_points'] === '<ul><li>API</li></ul>' && $d['metrics'][0] === ['value' => '40%', 'label' => 'Lebih cepat'], json_encode($d));
$de = (new PublicApi())->dispatch('GET', '/projects/' . $slug4 . '?lang=en')[1];
t('API en: pakai terjemahan; tidak ada fallback', $de['data']['summary'] === '[EN] Hook singkat' && str_starts_with($de['data']['solution'], '[EN] <h3>'));

// hanya bagian yang berubah diterjemahkan ulang; EN yang diedit tangan tidak ditimpa bila id tak berubah
$calls = [];
Translator::$override = static function (string $text) use (&$calls) { $calls[] = $text; return '[EN2] ' . $text; };
Store::exec("UPDATE project_translations SET lessons = 'EN manual' WHERE project_id = ? AND locale = 'en'", [$id]);
$form2 = array_merge($form, ['summary' => 'Hook baru']); [, $c5] = ProjectValidator::validate($form2);
ProjectRepository::save($id, $c5, null, [], [], 0);
t('terjemah ulang hanya bagian yang berubah', $calls === ['Hook baru'], json_encode($calls));
t('EN manual pada bagian tak berubah dipertahankan; metrik EN dipertahankan', Store::row("SELECT lessons FROM project_translations WHERE project_id = ? AND locale = 'en'", [$id])['lessons'] === 'EN manual' && (int) Store::row("SELECT COUNT(*) n FROM project_metric_translations t JOIN project_metrics m ON m.id = t.metric_id WHERE m.project_id = ? AND t.locale = 'en'", [$id])['n'] === 2);
t('simpan tanpa perubahan konten -> changed=false & tanpa terjemahan', ($calls = []) === [] && ProjectRepository::save($id, $c5, null, [], [], 0)['changed'] === false && $calls === []);

// kegagalan terjemahan tidak menggagalkan simpan; nilai EN lama tetap
Translator::$override = static fn () => null;
[, $c6] = ProjectValidator::validate(array_merge($form, ['summary' => 'Hook tiga', 'metrics' => [['value' => '9', 'label' => 'Baru']]]));
$r6 = ProjectRepository::save($id, $c6, null, [], [], 0);
t('terjemahan gagal: simpan tetap sukses, EN lama dipertahankan, API en jatuh ke id untuk bagian tanpa EN', $r6['changed'] === true && Store::row("SELECT summary FROM project_translations WHERE project_id = ? AND locale = 'en'", [$id])['summary'] === '[EN2] Hook baru');
// kosongkan bagian -> EN ikut kosong
[, $c7] = ProjectValidator::validate(array_merge($form, ['summary' => 'Hook tiga', 'lessons' => '', 'metrics' => []]));
Translator::$override = static fn (string $t) => '[EN3] ' . $t;
ProjectRepository::save($id, $c7, null, [], [], 0);
t('bagian dikosongkan: id dan en kosong, metrik terhapus', Store::row("SELECT lessons FROM project_translations WHERE project_id = ? AND locale = 'en'", [$id])['lessons'] === null && ProjectRepository::content($id)['lessons'] === '' && ProjectRepository::content($id)['metrics'] === []);

// data lama berupa teks biasa / JSON list tetap tampil sebagai HTML
Store::exec("UPDATE project_translations SET problem = 'Teks lama & polos', role_points = ? WHERE project_id = ? AND locale = 'id'", [json_encode(['A', 'B<']), $id]);
$d = (new PublicApi())->dispatch('GET', '/projects/' . $slug4 . '?lang=id')[1]['data'];
t('API: teks lama dibungkus <p>, role_points JSON jadi <ul>', $d['problem'] === '<p>Teks lama &amp; polos</p>' && $d['role_points'] === '<ul><li>A</li><li>B&lt;</li></ul>');
Translator::$override = null;

// backfill massal tidak menimpa pendekatan yang sudah diedit
Store::exec("UPDATE project_translations SET solution = '<p>Hasil edit</p>' WHERE project_id = ? AND locale = 'id'", [$id]);
Store::tx(fn () => ProjectRepository::sync($id));
t('sync massal: pendekatan yang sudah ada tidak ditimpa', Store::row("SELECT solution FROM project_translations WHERE project_id = ? AND locale = 'id'", [$id])['solution'] === '<p>Hasil edit</p>');

// jumlah per jenis untuk tab filter: konsisten dengan total saat jenis itu dipilih, dan tidak berubah oleh pilihan jenis
$all = (new PublicApi())->dispatch('GET', '/projects?per_page=1')[1]['meta'];
$cc = $all['category_counts'] ?? [];
t('API: category_counts berisi 6 jenis bilangan bulat', array_keys($cc) === ['website', 'android', 'ai', 'research', 'decision_system', 'data_analyst'] && count(array_filter($cc, 'is_int')) === 6);
$ok = true;
foreach ($cc as $k => $v) {
    $m = (new PublicApi())->dispatch('GET', '/projects?per_page=1&category=' . $k)[1]['meta'];
    $ok = $ok && $m['total'] === $v && $m['category_counts'] === $cc;
}
t('API: category_counts = total per jenis & stabil saat jenis dipilih', $ok);

$n = ProjectRepository::delete([$id, $id3]);
t('hapus: project + anak terhapus', $n === 2 && (int) Store::row('SELECT COUNT(*) AS n FROM project_translations WHERE project_id IN (?, ?)', [$id, $id3])['n'] === 0);
$clean();
done();
