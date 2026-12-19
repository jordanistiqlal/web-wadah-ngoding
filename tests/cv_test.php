<?php
/** Uji GET /cv (PDF dirakit dari DB) langsung ke DB uji (lihat tests/_db.php). */
declare(strict_types=1);
require __DIR__ . '/_db.php';

CvPdf::$compress = false;   // agar teks dapat dicari di dalam stream
Translator::$override = static fn (string $text) => '[EN] ' . $text;
$api = new PublicApi();

Store::exec('DELETE FROM profile_translations');
Store::exec('DELETE FROM profile');
$r = $api->dispatch('GET', '/cv?lang=id');
t('tanpa profil -> 404', $r[0] === 404);

(new ProfileService())->save(ProfileService::fromPost(['full_name' => 'Jordan Istiqlal Ñandú', 'email' => 'a@b.co', 'headline' => 'Pengembang Backend', 'summary_id' => 'Ringkasan profil saya.',
    'socials' => ['github' => 'https://www.github.com/zt-me/']]));
$r = $api->dispatch('GET', '/cv?lang=id');
t('200 + application/pdf + attachment', $r[0] === 200 && $r[2]['Content-Type'] === 'application/pdf' && str_starts_with($r[2]['Content-Disposition'], 'attachment; filename="CV-Jordan-Istiqlal-Nandu-ID.pdf"') && $r[2]['Cache-Control'] === 'no-cache', json_encode($r[2] ?? null));
t('isi berupa PDF utuh', str_starts_with((string) $r[1], '%PDF-') && str_contains((string) $r[1], '%%EOF'));
t('nama, headline, ringkasan, kontak ada; label bahasa Indonesia', str_contains($r[1], 'Jordan Istiqlal') && str_contains($r[1], 'Pengembang Backend') && str_contains($r[1], 'Ringkasan profil') && str_contains($r[1], 'RINGKASAN') && str_contains($r[1], 'github.com/zt-me'));
$en = $api->dispatch('GET', '/cv?lang=en');
t('lang=en: headline hasil terjemahan + judul bagian Inggris', $en[0] === 200 && str_contains($en[1], '[EN] Pengembang Backend') && str_contains($en[1], 'SUMMARY') && str_ends_with($en[2]['Content-Disposition'], '-EN.pdf"'));
t('lang tak valid -> 400', $api->dispatch('GET', '/cv?lang=xx')[0] === 400);
t('POST ditolak, /cv/x tidak ada', $api->dispatch('POST', '/cv')[0] === 404 && $api->dispatch('GET', '/cv/x')[0] === 404);
t('/profile menunjuk ke /cv (tanpa /v1)', str_contains($api->dispatch('GET', '/profile?lang=id')[1]['data']['cv_url'], '/cv?lang=id') && !str_contains($api->dispatch('GET', '/profile')[1]['data']['cv_url'], '/v1'));

// Isi dari data admin: pengalaman, pendidikan, skill, bahasa, sertifikasi (data uji sendiri)
Store::exec("DELETE FROM companies WHERE company LIKE 'ZT %'");
seed_categories();
$j = new JourneyService();
$j->save(null, JourneyService::fromPost(['type' => 'work', 'organization' => 'ZT Perusahaan', 'visible' => '1', 'current_pos' => '0', 'positions' => [0 => ['title_id' => 'Lead Engineer', 'start_date' => '2022-05-09', 'end_date' => '']],
    'tr' => ['id' => ['summary' => 'Memimpin tim', 'highlights' => ['Naik 40%']]]]));
$j->save(null, JourneyService::fromPost(['type' => 'education', 'organization' => 'ZT Universitas', 'visible' => '1', 'positions' => [0 => ['title_id' => 'Mahasiswa', 'start_date' => '2018-08-01', 'end_date' => '2022-07-01']], 'tr' => ['id' => ['degree_or_major' => 'S1 Informatika']]]));
$cert = (new CertificationService())->save(null, CertificationService::fromPost(['category' => 'technical', 'name' => 'ZT Sertifikat', 'issuer' => 'Penerbit', 'score' => '90', 'score_max' => '100', 'issued_at' => '2024-03-01', 'visible' => '1']));
$full = $api->dispatch('GET', '/cv?lang=id')[1];
t('pengalaman: organisasi, posisi + rentang, ringkasan, highlight, "Sekarang"', str_contains($full, 'ZT Perusahaan') && str_contains($full, 'Lead Engineer') && str_contains($full, 'Mei 2022 - Sekarang') && str_contains($full, 'Memimpin tim') && str_contains($full, 'Naik 40%'));
t('pendidikan: kampus + jurusan + rentang', str_contains($full, 'ZT Universitas') && str_contains($full, 'S1 Informatika') && str_contains($full, 'Agu 2018 - Jul 2022'));
t('sertifikasi: nama, penerbit, skor, bulan terbit', str_contains($full, 'ZT Sertifikat') && str_contains($full, 'Penerbit - Skor 90/100') && str_contains($full, 'Mar 2024'));
t('bagian pengalaman/pendidikan/sertifikasi berjudul', str_contains($full, 'PENGALAMAN') && str_contains($full, 'PENDIDIKAN') && str_contains($full, 'SERTIFIKASI'));
file_put_contents(getenv('CV_OUT') ?: sys_get_temp_dir() . '/cv_test_out.pdf', $full);

(new CertificationService())->delete($cert['id']);
Store::exec("DELETE FROM companies WHERE company LIKE 'ZT %'");
Store::exec('DELETE FROM profile_translations');
Store::exec('DELETE FROM profile');
done();
