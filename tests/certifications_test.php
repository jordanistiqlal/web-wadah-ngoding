<?php
/** Uji CertificationService langsung ke DB uji (lihat tests/_db.php). */
declare(strict_types=1);
require __DIR__ . '/_db.php';

Store::exec('DELETE FROM certifications');
Store::exec('DELETE FROM language_skills');
$s = new CertificationService();

$it = CertificationService::fromPost(['category' => 'technical', 'language_skill_id' => 'abc', 'name' => ' AWS SAA ', 'score' => '8,5', 'score_max' => '10', 'issued_at' => '2024-03-01', 'visible' => '1']);
t('fromPost: trim, koma desimal -> titik, bahasa dikosongkan untuk non-language', $it['name'] === 'AWS SAA' && $it['score'] === '8.5' && $it['language_skill_id'] === '');
$b = CertificationService::toBody($it);
t('toBody: skor numerik, kosong -> null, visible bool', $b['score'] === 8.5 && $b['score_max'] === 10 && $b['issuer'] === null && $b['expires_at'] === null && $b['visible'] === true);
t('toBody: skor bukan angka dikirim apa adanya (validasi menolak)', CertificationService::toBody(['score' => 'abc'])['score'] === 'abc');

$e = ex(fn() => $s->save(null, CertificationService::fromPost(['category' => 'x', 'name' => '', 'score' => '9', 'score_max' => '5', 'issued_at' => '2024-05-01', 'expires_at' => '2024-01-01', 'verify_url' => 'ftp://x'])));
t('validasi: category, name, score, expires_at, verify_url terpetakan', $e && $e->isValidation() && isset($e->fields['category'], $e->fields['name'], $e->fields['score'], $e->fields['expires_at'], $e->fields['verify_url']), json_encode($e?->fields));
$e = ex(fn() => $s->save(null, ['sort_order' => 0] + CertificationService::fromPost(['category' => 'language', 'language_skill_id' => '00000000-0000-4000-a000-000000000009', 'name' => 'IELTS'])));
t('bahasa terkait tak ada -> error di language_skill_id', $e && isset($e->fields['language_skill_id']), json_encode($e?->fields));
$e = ex(fn() => $s->save(null, CertificationService::fromPost(['category' => 'course', 'name' => 'X', 'score' => 'abc'])));
t('skor bukan angka -> error di score', $e && isset($e->fields['score']), json_encode($e?->fields));

$a = $s->save(null, ['sort_order' => 0] + $it);
$lang = (new LanguageService())->save(null, ['code' => 'en', 'level' => 'professional', 'cefr' => '', 'score_1_5' => '', 'visible' => true, 'sort_order' => 0, 'name_id' => 'Inggris', 'name_en' => 'English']);
$c = $s->save(null, ['sort_order' => 1] + CertificationService::fromPost(['category' => 'language', 'language_skill_id' => $lang['id'], 'name' => 'IELTS', 'score' => '7.5', 'score_max' => '9', 'visible' => '1']));
$all = $s->all();
t('create + list: 2 baris, hydrate string aman', count($all) === 2 && $all[0]['name'] === 'AWS SAA' && $all[1]['language_skill_id'] === $lang['id'] && is_string($all[0]['score']) && $all[0]['score'] === '8.5' && $all[0]['issued_at'] === '2024-03-01', json_encode($all[0]));
$u = $s->save($a['id'], array_merge($all[0], ['issuer' => 'Amazon', 'visible' => false]));
t('update: penerbit & visible=false', $u['issuer'] === 'Amazon' && $u['visible'] === false && $u['name'] === 'AWS SAA');
t('update id tak ada -> notfound', ex(fn() => $s->save(Store::uuid(), $all[0]))?->type === 'notfound');
$s->reorder([$c['id'], $a['id']]);
t('reorder: urutan baru', array_column($s->all(), 'id') === [$c['id'], $a['id']]);
t('reorder: id bukan UUID ditolak', ex(fn() => $s->reorder(['x']))?->type === 'notfound');

$pub = (new PublicApi())->dispatch('GET', '/certifications');
t('API publik /certifications hanya menampilkan yang visible', $pub[0] === 200 && count($pub[1]['data']) === 1 && $pub[1]['data'][0]['name'] === 'IELTS' && $pub[1]['data'][0]['score_percent'] === 83.3, json_encode($pub[1]['data'] ?? null));
$s->delete($a['id']);
t('delete: tersisa 1', count($s->all()) === 1);
Store::exec('DELETE FROM certifications');
Store::exec('DELETE FROM language_skills');
done();
