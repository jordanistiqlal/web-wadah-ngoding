# PRD — Repo `admin` (PHP: Admin + Ideghonam publik)

> Baca `PRD-overview.md` dulu. UI admin berbahasa **Indonesia saja**. Referensi UI: `stitch/admin/03`–`06` (hasil export HTML di `designs/`).

## 1. Peran repo ini
- UI untuk seluruh konten (project + konten portfolio). Pemakainya hanya owner.
- Project: tetap menulis langsung ke DB seperti sekarang (v1).
- Konten portfolio (experience, bahasa, sertifikasi, teknologi, profil): **hanya lewat API** memakai `ApiClient`. Admin tidak menulis langsung ke tabel-tabel ini.
- Menangani upload file (gambar, PDF sertifikat, CV, logo), lalu mengirim URL-nya ke API.
- Halaman publik Ideghonam.

## 2. Langkah 0 — Audit
Laporkan dalam `docs/audit.md`:
- Struktur kode PHP (native/framework, versi), cara routing dan auth login.
- Alur simpan project (validasi, upload, tag), dan perbandingannya dengan API.
- Fungsi kolom `rating` dan tombol `Show`.
- Lokasi upload dan URL publik.
- Library front-end yang dipakai (DataTables, editor rich text yang sekarang terlihat seperti CKEditor 5, Bootstrap).
- Beri rekomendasi: perlu migrasi bertahap ke struktur yang lebih rapi atau tidak (tanpa rewrite besar).

## 3. ApiClient (kunci "tidak mengulang logika")
- Satu kelas `ApiClient` (cURL/Guzzle), base URL dan token dari `.env` (`API_BASE_URL`, `ADMIN_API_TOKEN`).
- Method generik: `get/post/put/delete/patch(path, body)`, timeout 10 detik, retry 1x untuk error jaringan (bukan 4xx).
- Memetakan error validasi API (`error.fields`) ke error inline di form.
- Token **tidak pernah** dikirim ke browser. Semua panggilan berjalan di sisi server PHP.
- Jika API mati, tampilkan banner "API tidak dapat dihubungi" di layar konten portfolio, sementara layar project tetap jalan.

## 4. Layar & fitur

### 4.1 Layout umum (Stitch 04)
- Sidebar putih menggantikan sidebar kuning penuh. Grup menu: Konten Project (Dashboard, Project, Teknologi, Kolaborator), Konten Portfolio (Profil & Hero, Perjalanan, Bahasa, Sertifikasi, Skill), Sistem.
- Toast sukses/gagal, konfirmasi hapus dengan mengetik nama item.

### 4.2 Daftar project (Stitch 04)
- Stat ringkas: total, publik, privat, featured.
- Tabel dengan pencarian (nama, kolaborator, teknologi), filter (kategori, status, visibilitas, tahun), dan default "Tampilkan 10". Dropdown sekarang kosong; ini diperbaiki.
- Kolom status terjemahan ID/EN.
- Toggle featured dan visibilitas langsung dari tabel (AJAX).
- Drag untuk mengatur urutan featured.
- Bulk action: publik / privat / hapus.
- Kolom `Rating` mengikuti hasil audit: dihapus, atau diganti `views`.

### 4.3 Form project (Stitch 05)
Satu halaman panjang dengan stepper (anchor), bukan wizard yang memblokir. Auto-save draf.

| Langkah | Field |
|---|---|
| 1 Info Dasar | nama, slug (otomatis, bisa diedit, cek unik secara live), kategori (multi), periode, status, link demo/GitHub/paper |
| 2 Case Study (tab ID/EN) | ringkasan ≤160, peran, masalah, solusi, alur (rich text, editor yang sama), pelajaran, poin peran (repeater), metrik (repeater angka + label) |
| 3 Media | cover, screenshot (drag-drop, multi, urut ulang, caption ID/EN), diagram arsitektur. Validasi: JPG/PNG/WebP, maks 2 MB. Konversi ke WebP + thumbnail jika memungkinkan |
| 4 Teknologi & Tim | picker teknologi dari master (bisa tambah baru → disimpan via API `technologies`), anggota tim (nama, link, peran) |
| 5 Publikasi | visibilitas, featured, urutan |

- Tombol "Salin dari Indonesia" mengisi tab EN sebagai draf.
- Panel pratinjau kartu + checklist kelengkapan (ringkasan, cover, teknologi, terjemahan EN, metrik opsional).
- Field lama "State/Pilih jenis" → `category`. "Tags" teks bebas → `project_technologies` (setelah migrasi API fase 1).
- Label yang sebelumnya santai ("Lalu Namamu siapa ?", "Link nya dong....") diganti label yang jelas. Kalau mau tetap santai, cukup di placeholder saja.

### 4.4 Konten Portfolio, lewat API (Stitch 06)
- **Perjalanan**: master–detail, filter jenis, drag urutan, repeater posisi (untuk promosi), tab ID/EN (deskripsi + pencapaian), picker teknologi, project terkait.
- **Bahasa**: tabel inline-edit (level, CEFR, skor 1–5, tampil).
- **Sertifikasi**: list + drawer editor (kategori, bahasa terkait, skor/maks, tanggal, berlaku hingga, kredensial, link verifikasi, upload file + preview).
- **Teknologi & Skill**: master per kategori, kolom "Dipakai di" (read-only dari API), toggle tampil di Skills, merge duplikat.
- **Profil & Hero**: headline & ringkasan ID/EN, status ketersediaan, CV per bahasa, foto, sosial, email, kartu statistik otomatis (read-only dari `/v1/stats`).

### 4.5 Ideghonam publik (Stitch 03)
- Top bar putih (bukan hitam), pencarian, stat ringkas.
- Filter kategori/teknologi/tahun, sort, toggle grid/list, URL query (`?kategori=ai&tech=flask`) agar bisa dibagikan.
- Kartu: status, featured ribbon, ringkasan, kolaborator, maks 4 chip + "+n".
- Halaman detail project (sekarang hanya tombol "Detail"): slug URL, galeri lightbox, Masalah/Solusi/Peran/Alur/Hasil, link. Banner ke case study di portfolio jika featured.
- Hanya project `visibility='public'`.
- Meta OG per project (judul, ringkasan, cover).

## 5. Non-fungsional
- CSRF token di semua form. Session login di-regenerate saat login. Rate limit login.
- Escape output (XSS), terutama untuk konten rich text. Sanitasi HTML editor dengan allowlist tag.
- Upload: validasi MIME sungguhan (bukan hanya ekstensi), nama file acak, simpan di luar web root jika memungkinkan.
- Responsif minimal untuk tablet. Admin utamanya dipakai di desktop.

## 6. Acceptance criteria
- [ ] `docs/audit.md` disetujui owner.
- [ ] Tidak ada query tulis langsung dari PHP ke tabel experience, language, certification, technology, atau profile. Semua lewat `ApiClient` (dicek dengan grep).
- [ ] Error validasi dari API tampil di field yang tepat.
- [ ] Project baru bisa dibuat lengkap ID+EN dan tampil benar di `GET /v1/projects/:slug` untuk kedua lang.
- [ ] Toggle privat menyembunyikan project dari Ideghonam publik dan portfolio.
- [ ] Merge teknologi duplikat memindahkan semua relasi tanpa kehilangan data.
- [ ] Upload file >2 MB atau bukan gambar ditolak dengan pesan jelas.
- [ ] Ideghonam: filter + URL query bekerja, dan halaman detail punya meta OG.
- [ ] Sertifikat dan entri perjalanan yang dulu diinput lewat API muncul dan bisa diedit di UI.
