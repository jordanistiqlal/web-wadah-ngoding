<?php
/** Uji JourneyService langsung ke DB uji (lihat tests/_db.php). Memakai entri berawalan "ZT " agar data contoh tidak tersentuh. */
declare(strict_types=1);
require __DIR__ . '/_db.php';

$clean = static function (): void {
    foreach (Store::rows("SELECT id FROM companies WHERE company LIKE 'ZT %'") as $r) { Store::exec('DELETE FROM positions WHERE induk_id = ?', [$r['id']]); Store::exec('DELETE FROM companies WHERE id = ?', [$r['id']]); }
};
$clean();
seed_categories();
$s = new JourneyService();
$mine = static fn (?string $type = null) => array_values(array_filter($GLOBALS['s']->all($type), static fn ($e) => str_starts_with($e['organization'], 'ZT ')));

// --- fromPost: rapikan, abaikan baris kosong, id posisi asing dibuang, current_pos memakai kunci asli
$post = ['type' => ' work ', 'organization' => '  ZT Sekawan Media ', 'visible' => '1',
  'positions' => [3 => ['id' => 'bukan-milik-ini', 'title_id' => 'Lead', 'title_en' => '', 'start_date' => '2023-06-01', 'end_date' => '2023-08-20'],
                  5 => ['id' => '', 'title_id' => '', 'title_en' => '', 'start_date' => '', 'end_date' => ''],
                  7 => ['id' => '', 'title_id' => 'Backend', 'title_en' => 'Backend Dev', 'start_date' => '2022-05-09', 'end_date' => '2023-05-31']],
  'current_pos' => '3',
  'tr' => ['id' => ['summary' => ' Ringkas ', 'degree_or_major' => '', 'highlights' => ['a', '  ', 'b']], 'en' => ['summary' => '', 'degree_or_major' => '', 'highlights' => ['', ' ']]],
  'technology_ids' => ['1', '1', 'x', '0', '2'], 'project_ids' => ['5']];
$it = JourneyService::fromPost($post);
t('fromPost: trim + baris kosong dibuang (2 posisi)', $it['organization'] === 'ZT Sekawan Media' && $it['type'] === 'work' && count($it['positions']) === 2);
t('fromPost: current_pos memakai kunci asli (3) -> is_current, end_date posisi itu dikosongkan', $it['is_current'] === true && $it['positions'][0]['end_date'] === '' && $it['positions'][1]['end_date'] === '2023-05-31');
t('fromPost: id posisi bukan milik experience -> dianggap baru', $it['positions'][0]['id'] === null);
t('fromPost: highlights kosong dibuang; id teknologi unik & valid', $it['translations']['id']['highlights'] === ['a', 'b'] && $it['technology_ids'] === [1, 2] && $it['project_ids'] === [5]);
$body = JourneyService::toBody($it);
t('toBody: EN kosong -> null (hapus terjemahan), ID terisi', $body['translations']['en'] === null && $body['translations']['id']['summary'] === 'Ringkas');
t('toBody: string kosong -> null, tidak ada start/end level atas, sort urut', $body['logo_url'] === null && !array_key_exists('start_date', $body) && $body['positions'][1]['sort'] === 1);
t('toBody: tidak memuat field asing', !isset($body['translation_status']));
$it2 = JourneyService::fromPost(['positions' => [0 => ['start_date' => '2020-01-01', 'end_date' => '2021-01-01', 'title_id' => 'X']], 'current_pos' => '9']);
t('fromPost: current_pos menunjuk baris yang tak ada -> is_current false', $it2['is_current'] === false);

// --- validasi API dipetakan ke field
$e = ex(fn() => $s->save(null, JourneyService::fromPost(['type' => 'work', 'organization' => '', 'positions' => [0 => ['title_id' => '', 'start_date' => '', 'end_date' => '2021-01-01', 'title_en' => '', 'id' => '', 'x' => 1]]])));
t('API 422: organization & positions.0.* terpetakan per field', $e && $e->isValidation() && isset($e->fields['organization'], $e->fields['positions.0.start_date'], $e->fields['positions.0.title']), json_encode($e?->fields));

$e = ex(fn() => $s->save(null, JourneyService::fromPost(['type' => 'work', 'organization' => 'A', 'positions' => [0 => ['title_id' => '', 'start_date' => '', 'end_date' => '']]])));
t('baris posisi kosong dibuang -> API: positions minimal 1 item', $e && ($e->fields['positions'] ?? '') !== '');

// --- create
$post['id'] = ''; $post['positions'][3]['id'] = '';
$created = $s->save(null, JourneyService::fromPost($post));
$id = $created['id'] ?? '';
t('create: 201 + id UUID, is_current, posisi terbaru end_date null', preg_match('/^[0-9a-f-]{36}$/', $id) === 1 && $created['is_current'] === true && $created['positions'][0]['end_date'] === null);
t('create: terjemahan ID tersimpan, EN null', $created['translations']['id']['highlights'] === ['a', 'b'] && $created['translations']['en'] === null);
t('list: 1 entri, filter type', count($mine()) === 1 && count($mine('education')) === 0 && count($mine('work')) === 1);

// --- update lewat hydrate -> fromPost-like round trip
$h = JourneyService::hydrate($s->find($id));
t('hydrate: bentuk aman render (string/array)', $h['organization'] === 'ZT Sekawan Media' && is_array($h['positions']) && $h['translations']['en']['highlights'] === []);
$h['organization'] = 'ZT Sekawan Media Utama'; $h['sort_order'] = 0;
$upd = $s->save($id, $h);
t('update: PUT round-trip tanpa kehilangan posisi/terjemahan', $upd['organization'] === 'ZT Sekawan Media Utama' && count($upd['positions']) === 2 && $upd['translations']['id']['summary'] === 'Ringkas' && $upd['is_current'] === true, json_encode($upd['positions'] ?? null));
$e = ex(fn() => $s->save($id, array_merge($h, ['positions' => [['id' => null, 'start_date' => '2023-01-01', 'end_date' => '2022-01-01', 'sort' => 0, 'title' => ['id' => 'x', 'en' => '']]], 'is_current' => false])));
t('update: end_date sebelum start_date -> error di positions.0.end_date', $e && isset($e->fields['positions.0.end_date']));

// --- toggle visible (hanya kolom visible)
$v = $s->setVisible($id, false);
t('setVisible: visible=false, data lain tetap', $v['visible'] === false && $v['organization'] === 'ZT Sekawan Media Utama' && count($v['positions']) === 2 && $v['translations']['id']['summary'] === 'Ringkas');

// --- reorder
$b = $s->save(null, JourneyService::fromPost(['type' => 'education', 'organization' => 'ZT ITS', 'visible' => '1', 'positions' => [0 => ['title_id' => 'S1', 'start_date' => '2019-01-01', 'end_date' => '2023-01-01']]]));
$s->reorder([$b['id'], $id]);
$ids = array_column($mine(), 'id');
t('reorder: urutan baru dipakai', $ids === [$b['id'], $id], json_encode($ids));
t('reorder: id bukan UUID ditolak', ex(fn() => $s->reorder(['1 OR 1=1']))?->type === 'notfound');

// --- id tak valid / tak ada
t('find: id bukan UUID -> notfound tanpa request', ex(fn() => $s->find('../etc'))?->type === 'notfound');
t('find: UUID tak ada -> notfound', ex(fn() => $s->find('00000000-0000-4000-a000-000000000000'))?->type === 'notfound');

// --- delete
$s->delete($id);
t('delete: entri hilang, entri lain tetap', count($mine()) === 1 && ex(fn() => $s->find($id))?->type === 'notfound');
t('technologies: picker', isset($s->technologies()[0]['name'], $s->technologies()[0]['id']));

t('rangeLabel', JourneyService::rangeLabel(['start_date' => '2022-05-09', 'end_date' => null, 'is_current' => true]) === 'Mei 2022 – sekarang');

// --- API publik membaca hasil tulis admin (b disembunyikan? id dihapus; b = education tampil)
$pub = (new PublicApi())->dispatch('GET', '/experiences?type=education&lang=id');
t('API publik /experiences membaca data admin', $pub[0] === 200 && in_array('ZT ITS', array_column($pub[1]['data'], 'organization'), true));
$s->setVisible($b['id'], false);
$pub = (new PublicApi())->dispatch('GET', '/experiences?type=education&lang=id');
t('entri disembunyikan -> tidak tampil di API publik', !in_array('ZT ITS', array_column($pub[1]['data'], 'organization'), true));
$clean();
done();
