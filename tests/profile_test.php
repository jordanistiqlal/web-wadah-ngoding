<?php
/** Uji ProfileService langsung ke DB uji (lihat tests/_db.php). */
declare(strict_types=1);
require __DIR__ . '/_db.php';

Translator::$override = static fn (string $text) => str_contains($text, 'FAILTR') ? null : '[EN] ' . $text;
foreach (['profile_translations', 'profile'] as $tb) { Store::exec("DELETE FROM $tb"); }
$s = new ProfileService();

$p = $s->get();
t('get: profil kosong -> hydrate aman', $p['full_name'] === '' && $p['socials'] === [] && $p['status'] === ['id' => false, 'en' => false]);
$it = ProfileService::fromPost(['full_name' => ' Jordan ', 'email' => 'a@b.co', 'availability' => 'freelance', 'headline' => ' Halo ', 'summary_id' => 'Ringkas', 'summary_en' => '',
  'socials' => ['GitHub' => 'https://github.com/x', 'linkedin' => '', 'bad key!' => 'https://x.y'], 'social_extra_key' => ' Medium ', 'social_extra_url' => 'https://medium.com/@x']);
t('fromPost: trim, kunci sosial lowercase, kosong & kunci tak valid dibuang, tautan tambahan masuk', $it['full_name'] === 'Jordan' && $it['socials'] === ['github' => 'https://github.com/x', 'medium' => 'https://medium.com/@x'], json_encode($it['socials']));
$b = ProfileService::toBody($it);
t('toBody: headline tunggal terpisah; EN kosong -> null; ringkasan saja di translations; field kosong -> null; tanpa cv_url', $b['translations']['en'] === null && $b['headline'] === 'Halo' && $b['translations']['id'] === ['summary' => 'Ringkas'] && $b['photo_url'] === null && !array_key_exists('cv_url_id', $b) && !array_key_exists('cv_url_en', $b) && str_starts_with(json_encode($b['socials']), '{'));
t('toBody: socials kosong tetap {} (bukan [])', json_encode(ProfileService::toBody(ProfileService::blank())['socials']) === '{}');

$e = ex(fn() => $s->save(ProfileService::fromPost(['email' => 'bukan-email', 'availability' => 'sibuk', 'photo_url' => 'ftp://x', 'socials' => ['github' => 'bukan-url'], 'headline' => str_repeat('a', 161)])));
t('validasi: email, availability, photo_url, socials.github, headline terpetakan', $e && $e->isValidation() && isset($e->fields['email'], $e->fields['availability'], $e->fields['photo_url'], $e->fields['socials.github'], $e->fields['headline']), json_encode($e?->fields));
t('validasi gagal -> tidak ada yang tertulis', Store::row('SELECT id FROM profile') === null);

$r = $s->save($it);
t('save: tersimpan & dibaca ulang', $r['full_name'] === 'Jordan' && $r['availability'] === 'freelance' && $r['headline'] === 'Halo' && $r['headline_en'] === '[EN] Halo' && $s->lastTranslation === 'translated' && $r['socials']['medium'] === 'https://medium.com/@x' && $r['status'] === ['id' => true, 'en' => true], json_encode($r));
$it2 = ProfileService::fromPost(['full_name' => 'Jordan', 'socials' => ['github' => 'https://github.com/x'], 'headline' => 'Halo', 'summary_id' => 'Ringkas']);
$r2 = $s->save($it2);
t('save: headline tidak berubah -> tidak diterjemahkan ulang', $s->lastTranslation === 'unchanged' && $r2['headline_en'] === '[EN] Halo');
$r3 = $s->save(ProfileService::fromPost(['headline' => 'Uji FAILTR', 'summary_id' => 'Ringkas']));
t('save: terjemahan gagal -> tetap tersimpan, EN kosong, lastTranslation=failed', $s->lastTranslation === 'failed' && $r3['headline'] === 'Uji FAILTR' && $r3['headline_en'] === '');
$r4 = $s->save(ProfileService::fromPost(['headline' => '', 'summary_id' => 'Ringkas']));
t('save: headline dikosongkan -> cleared, ringkasan ID tetap', $s->lastTranslation === 'cleared' && $r4['headline'] === '' && $r4['summary_id'] === 'Ringkas');
$r2 = $s->save($it2);
t('save: tautan yang dikosongkan terhapus', array_keys($r2['socials']) === ['github'] && $r2['email'] === '');
t('save: ditulis ke log audit', (int) Store::row("SELECT COUNT(*) AS n FROM admin_audit_log WHERE resource = 'profile'")['n'] >= 5);

// Publik membaca hasil tulis yang sama
$pub = (new PublicApi())->dispatch('GET', '/profile?lang=id');
t('API publik /profile membaca data admin', $pub[0] === 200 && $pub[1]['data']['full_name'] === 'Jordan' && $pub[1]['data']['socials'] === ['github' => 'https://github.com/x']);

// S3Storage: URL publik permanen (tanpa jaringan)
$_ENV['AWS_BUCKET'] = 'bkt'; $_ENV['AWS_URL'] = 'https://is3.example.id/'; $_ENV['AWS_USE_PATH_STYLE_ENDPOINT'] = 'true';
t('publicUrl path-style: {AWS_URL}/{bucket}/{key}', S3Storage::publicUrl('profile/a b.jpg') === 'https://is3.example.id/bkt/profile/a%20b.jpg', S3Storage::publicUrl('profile/a b.jpg'));
$_ENV['AWS_USE_PATH_STYLE_ENDPOINT'] = 'false';
t('publicUrl virtual-host: bucket sebagai subdomain', S3Storage::publicUrl('profile/x.png') === 'https://bkt.is3.example.id/profile/x.png');
$_ENV['AWS_USE_PATH_STYLE_ENDPOINT'] = 'true';
t('deletePublicUrl mengabaikan URL luar bucket / path traversal', S3Storage::deletePublicUrl('https://img.test/me.png') === false && S3Storage::deletePublicUrl('https://is3.example.id/bkt/profile/..%2Fprojects%2Fa.jpg') === false && S3Storage::deletePublicUrl(null) === false);
t('stats: kartu dibaca (hanya baca)', isset($s->stats()['total_projects']) && is_int($s->stats()['total_projects']));
foreach (['profile_translations', 'profile'] as $tb) { Store::exec("DELETE FROM $tb"); }
done();
