<?php
/** Uji LanguageService langsung ke DB uji (lihat tests/_db.php). */
declare(strict_types=1);
require __DIR__ . '/_db.php';

Store::exec('DELETE FROM language_skills');   // terjemahan ikut terhapus (FK cascade)
$s = new LanguageService();

$it = LanguageService::fromPost(['code' => ' ID ', 'level' => 'native', 'cefr' => '', 'score_1_5' => '5', 'visible' => '1', 'name_id' => ' Bahasa Indonesia ', 'name_en' => '']);
t('fromPost: kode di-lowercase + trim, nama trim', $it['code'] === 'id' && $it['name_id'] === 'Bahasa Indonesia');
$b = LanguageService::toBody($it);
t('toBody: cefr kosong -> null, skor int, EN kosong -> null', $b['cefr'] === null && $b['score_1_5'] === 5 && $b['translations']['en'] === null && $b['translations']['id'] === ['name' => 'Bahasa Indonesia']);
t('toBody: skor bukan angka dikirim apa adanya (validasi yang menolak)', LanguageService::toBody(['score_1_5' => '9x'])['score_1_5'] === '9x');

$e = ex(fn() => $s->save(null, LanguageService::fromPost(['code' => 'X1', 'level' => '', 'score_1_5' => '9', 'name_id' => ''])));
t('validasi terpetakan: code, level, score_1_5, translations', $e && $e->isValidation() && isset($e->fields['code'], $e->fields['level'], $e->fields['score_1_5'], $e->fields['translations']), json_encode($e?->fields));
$e = ex(fn() => $s->save(null, LanguageService::fromPost(['code' => 'xx', 'level' => 'basic', 'score_1_5' => '9x', 'name_id' => 'X'])));
t('skor bukan angka -> error di score_1_5', $e && isset($e->fields['score_1_5']), json_encode($e?->fields));

$a = $s->save(null, ['sort_order' => 0] + $it);
t('create: id UUID', Store::isUuid($a['id'] ?? ''));
$en = $s->save(null, ['sort_order' => 1] + LanguageService::fromPost(['code' => 'en', 'level' => 'professional', 'cefr' => 'C1', 'score_1_5' => '4', 'visible' => '1', 'name_en' => 'English']));
$all = $s->all();
t('list: 2 baris, hydrate aman, status terjemahan', count($all) === 2 && $all[0]['name_id'] === 'Bahasa Indonesia' && $all[1]['status'] === ['id' => false, 'en' => true], json_encode($all));
$e = ex(fn() => $s->save(null, ['sort_order' => 2] + LanguageService::fromPost(['code' => 'en', 'level' => 'basic', 'name_en' => 'dup'])));
t('kode duplikat -> error di field code', $e && ($e->fields['code'] ?? '') === 'sudah dipakai');

$upd = $all[1]; $upd['cefr'] = 'C2'; $upd['name_id'] = 'Inggris';
$r = $s->save($en['id'], $upd);
t('update: cefr & nama ID berubah, EN tetap', $r['cefr'] === 'C2' && $r['translations']['id']['name'] === 'Inggris' && $r['translations']['en']['name'] === 'English', json_encode($r));
t('update id tak dikenal -> notfound', ex(fn() => $s->save(Store::uuid(), $upd))?->type === 'notfound');
$s->reorder([$en['id'], $a['id']]);
t('reorder: urutan baru', array_column($s->all(), 'id') === [$en['id'], $a['id']]);
t('reorder: id bukan UUID ditolak', ex(fn() => $s->reorder(['x']))?->type === 'notfound');
t('reorder: id tak ada -> validasi, tidak ada yang berubah', ex(fn() => $s->reorder([$a['id'], Store::uuid()]))?->isValidation() === true && array_column($s->all(), 'id') === [$en['id'], $a['id']]);

$pub = (new PublicApi())->dispatch('GET', '/languages?lang=en');
t('API publik /languages membaca data admin', $pub[0] === 200 && array_column($pub[1]['data'], 'code') === ['en', 'id'] && $pub[1]['data'][0]['name'] === 'English');
$s->delete($a['id']);
t('delete: tersisa 1', count($s->all()) === 1);
t('delete id tak ada -> notfound', ex(fn() => $s->delete($a['id']))?->type === 'notfound');
Store::exec('DELETE FROM language_skills');
done();
