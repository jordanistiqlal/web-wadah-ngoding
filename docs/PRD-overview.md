# PRD Overview — Portfolio Ecosystem Improvement

> Dokumen induk. Berlaku untuk ketiga repo. Setiap PRD per repo (`PRD-api.md`, `PRD-admin.md`, `PRD-porto.md`) merujuk ke sini untuk skema data, kontrak API, dan aturan bersama.

| | |
|---|---|
| Owner | Jordan Istiqlal |
| Status | Draft v1 · 13 Des 2026 |
| Repo terlibat | `porto` (Vue) · `api` (Node.js) · `admin` (PHP) |
| Database | 1 database bersama (dipakai `api` dan `admin`) |

---

## 1. Latar belakang

Portfolio sekarang sudah fungsional, tetapi informasinya tipis untuk recruiter:
- Journey hanya menampilkan nama institusi, jabatan, dan tanggal, tanpa pencapaian maupun tech yang dipakai.
- Skor bahasa tidak punya konteks (nama tes, skala maksimal). Bahasa Indonesia ditampilkan sebagai "#".
- Section "Preferred" hanya berisi daftar tech yang rata, tanpa kategori dan tanpa bukti pemakaian.
- Kartu project hanya berisi screenshot + tag, tanpa role, problem, dan hasil. Belum ada halaman detail.
- Jumlah project tidak konsisten: portfolio 20, Ideghonam publik 21, admin 34.
- Experience, sertifikat, dan bahasa hanya bisa diisi lewat API secara manual (tidak ada UI admin).
- Belum ada CTA (CV, kontak) dan belum ada dukungan multi-bahasa.
- Typo: "PORTOFOLIO", "Languange", "Intership".

## 2. Tujuan

**Pembaca utama: tech recruiter.**

| # | Tujuan | Ukuran keberhasilan |
|---|---|---|
| G1 | Recruiter paham profil dalam ≤30 detik | Hero memuat role, status ketersediaan, stat ringkas, CTA CV di atas lipatan (above the fold) |
| G2 | Setiap project unggulan punya bukti kerja | 100% project `featured` punya ringkasan, role, problem, solusi, dan minimal 1 metrik |
| G3 | Journey menunjukkan dampak | Setiap entri kerja punya ≥2 poin pencapaian + tech |
| G4 | Sertifikasi dan bahasa jelas | Setiap skor punya nama tes, penerbit, skala maksimal, dan file bukti |
| G5 | Semua konten bisa dikelola lewat UI admin | Tidak ada lagi input data langsung lewat API/DB manual |
| G6 | Konten tersedia dalam ID & EN | Portfolio bisa berganti bahasa, dan admin menandai terjemahan yang belum lengkap |

## 3. Non-goals (v1)
- Tidak redesign total. Arah visual tetap light & clean, hanya dirapikan (lihat `stitch/00-design-system.md`).
- Admin tidak multi-user dan UI admin tidak multi-bahasa (cukup Bahasa Indonesia).
- Tidak ada blog atau CMS halaman bebas.
- Belum memindahkan logika tulis **project** yang sudah ada dari PHP ke API (lihat §5, fase opsional).

## 4. Arsitektur

```
 [porto · Vue]  ──GET (public, ?lang=)──►  [api · Node.js]  ◄──►  [DB]
                                                ▲                  ▲
 [admin · PHP] ──server-to-server (token)───────┘                  │
       └──────────── tulis langsung (khusus project, sudah ada) ───┘
```

## 5. Keputusan: siapa yang menulis apa

Masalahnya: kalau admin PHP dan API JS sama-sama menulis langsung ke DB untuk semua entitas, setiap aturan (validasi, slug, translasi) harus ditulis dua kali.

**Aturan v1:**

| Entitas | Ditulis oleh | Alasan |
|---|---|---|
| Project (+ media, tim, tech, translasi) | Admin PHP langsung ke DB **dan** API (kondisi sekarang, dipertahankan) | Sudah jalan; dipindah nanti |
| Experience, Position, Language, Certification, Technology master, Profile | **Hanya API.** Admin PHP memanggil endpoint API | Satu sumber logika, tidak menulis dua kali |
| File upload (gambar, PDF sertifikat, CV) | Admin PHP (seperti sekarang), lalu path/URL dikirim ke API | Tidak perlu mengubah storage |

**Fase opsional (v2):** pindahkan juga penulisan project ke API, sehingga admin PHP murni menjadi UI. Sebelum memutuskan, coding agent **wajib mengaudit** dulu (lihat §10).

## 6. Multi-bahasa (konten)
- Locale: `id`, `en`. Default publik: `en` (recruiter), dengan fallback ke `id` jika terjemahan kosong.
- Field teks konten disimpan di tabel `*_translations` (satu baris per locale). Field non-teks (tanggal, URL, angka) tetap di tabel utama.
- API membaca `?lang=en|id` (atau header `Accept-Language`) dan mengembalikan teks yang sudah diselesaikan beserta `meta.missing_locales`.
- Label UI portfolio (tombol, judul section) memakai `vue-i18n` di repo porto, bukan dari DB.
- Admin menampilkan status kelengkapan terjemahan per item.

## 7. Model data (usulan)

> Nama tabel/kolom adalah usulan. Coding agent harus mencocokkannya dulu dengan skema yang sudah ada, lalu memakai nama yang sudah ada bila setara. Jangan membuat duplikat.

### Project (perluasan tabel yang ada)
`projects`: `id`, `slug` (unik), `category` (set: website, android, ai, research, decision_system, data_analyst), `status` (live, private, research, archived), `visibility` (public, private), `is_featured`, `sort_order`, `period_start`, `period_end`, `demo_url`, `repo_url`, `paper_url`, `cover_media_id`, `created_at`, `updated_at`

`project_translations`: `project_id`, `locale`, `title`, `summary` (≤160), `role`, `problem`, `solution`, `flow_html`, `lessons`, `role_points` (JSON array)

`project_metrics`: `project_id`, `sort`, `value` ("92%"), + translasi `label`

`project_media`: `id`, `project_id`, `type` (cover, screenshot, architecture), `url`, `sort`, `caption_id`, `caption_en`

`project_members`: `project_id`, `name`, `url`, `role`, `is_owner`, `sort`

### Taksonomi tech (menggantikan tag teks bebas)
`technologies`: `id`, `name`, `slug`, `category` (backend, frontend, mobile, ai_ml, devops, method), `icon`, `show_in_skills`, `sort_order`

`project_technologies`: `project_id`, `technology_id`

`experience_technologies`: `experience_id`, `technology_id`

> Migrasi data: tag lama (teks) dipetakan ke `technologies`. Duplikat seperti "Vuejs" dan "Vue.js" digabung. Sediakan skrip mapping + laporan tag yang tidak cocok.

### Journey
`experiences`: `id`, `type` (work, education, internship), `organization`, `logo_url`, `location`, `website_url`, `start_date`, `end_date` (nullable), `is_current`, `visible`, `sort_order`

`experience_positions`: `id`, `experience_id`, `start_date`, `end_date`, `sort`, + translasi `title` (mendukung promosi di satu perusahaan, misalnya Sekawan Media)

`experience_translations`: `experience_id`, `locale`, `summary`, `highlights` (JSON array), `degree_or_major`

`experience_projects`: `experience_id`, `project_id`

### Bahasa & sertifikasi
`languages`: `id`, `code` (id, en, ar), `level` (native, professional, intermediate, basic), `cefr` (nullable), `score_1_5`, `visible`, `sort_order`, + translasi `name`

`certifications`: `id`, `category` (language, technical, course), `language_id` (nullable), `name`, `issuer`, `score` (nullable), `score_max` (nullable), `issued_at`, `expires_at` (nullable), `credential_id`, `verify_url`, `file_url`, `visible`, `sort_order`

### Profil
`profile` (1 baris): `full_name`, `photo_url`, `email`, `availability` (open_to_work, freelance, unavailable), `socials` (JSON), `cv_url_id`, `cv_url_en`, + `profile_translations` (`headline`, `summary`)

### Statistik (dihitung, tidak disimpan)
`years_experience` (dari experience bertipe `work` + `internship`), `total_projects` (publik), `total_technologies`, `research_count` (project kategori research), `projects_per_technology`.

## 8. Kontrak API ringkas
Detail lengkap ada di `PRD-api.md`.

Publik (GET, tanpa auth, `?lang=`):
`/v1/profile` · `/v1/stats` · `/v1/experiences` · `/v1/languages` · `/v1/certifications` · `/v1/technologies?group=category` · `/v1/projects` (filter, sort, paginasi) · `/v1/projects/featured` · `/v1/projects/:slug`

Admin (token, dipanggil server-to-server dari PHP):
CRUD `/v1/admin/experiences`, `/v1/admin/languages`, `/v1/admin/certifications`, `/v1/admin/technologies`, `/v1/admin/profile`, plus `PATCH /v1/admin/reorder/:resource`

## 9. Soal "migrasi DB"
"Migrasi" di sini artinya **perubahan skema yang dicatat sebagai file SQL bernomor**, misalnya `001_add_project_case_study.sql` dan `002_create_technologies.sql`. Isinya `ALTER TABLE`/`CREATE TABLE` yang dibutuhkan dokumen ini.

Kenapa perlu walaupun kamu yang pegang DB:
1. PRD ini menambah banyak tabel/kolom, dan perubahan itu harus diterapkan **sama persis** di DB lokal dan produksi.
2. Dua aplikasi (PHP & JS) membaca skema yang sama. Kalau satu kolom berubah tanpa catatan, salah satunya rusak diam-diam.
3. Kalau ada yang salah, kamu tahu persis perubahan mana yang harus di-rollback.

Aturannya: file migrasi disimpan di **satu tempat saja** (usulan: `api/migrations/`), dijalankan manual olehmu, dan dicatat di tabel `schema_migrations` agar tidak dijalankan dua kali. Tidak wajib memakai tool migrasi khusus. File SQL bernomor saja sudah cukup.

## 10. Tugas audit sebelum implementasi (untuk coding agent)
Jalankan audit ini dulu di masing-masing repo, lalu laporkan sebelum menulis kode:
1. Dump skema DB yang sekarang, lalu buat pemetaan ke model §7: mana yang sudah ada, mana yang perlu ditambah, dan konflik nama.
2. Inventaris endpoint API yang sudah ada beserta pemakainya (porto/admin).
3. Telusuri logika tulis project di PHP dan di JS. Bandingkan validasi, slug, upload, dan tag. Beri rekomendasi: tetap dual-write, atau pindahkan ke API (dengan estimasi effort).
4. Cek fungsi kolom `rating` dan status `Show` di admin. Rekomendasikan dipertahankan, dihapus, atau diganti `views`.
5. Kenapa jumlah project berbeda (20 / 21 / 34)? Tentukan aturan visibilitas tunggal.
6. Cek lokasi storage upload dan URL publiknya.

## 11. Urutan rilis
| Fase | Isi | Repo |
|---|---|---|
| 0 | Audit (§10) | semua |
| 1 | Migrasi skema + migrasi data tag → technologies + seed translasi `id` dari data lama | api |
| 2 | Endpoint publik baru + endpoint admin + token | api |
| 3 | Admin: redesign list & form project, layar Konten Portfolio via API client | admin |
| 4 | Porto: redesign home, halaman case study, i18n | porto |
| 5 | Ideghonam publik: filter, detail | admin |
| 6 (opsional) | Pindahkan tulis project ke API | api + admin |

Setiap fase harus bisa dirilis sendiri tanpa merusak yang lama. Endpoint lama tetap hidup sampai porto baru dirilis.

## 12. Risiko
| Risiko | Mitigasi |
|---|---|
| Skema berubah tapi salah satu app belum diupdate | Kolom baru nullable/default, endpoint `/v1` tidak mengubah respons lama |
| Terjemahan EN kosong saat rilis | Fallback ke `id` + indikator di admin |
| Token admin bocor | Token hanya di `.env` server PHP, tidak pernah dikirim ke browser |
| SEO SPA buruk untuk halaman case study | Pre-render/SSG route project (lihat `PRD-porto.md`) |
| Metrik project dikarang | Field metrik opsional; hanya isi angka yang bisa dipertanggungjawabkan saat interview |
