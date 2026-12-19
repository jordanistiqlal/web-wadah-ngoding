-- Kategori Journey: pilih mana yang tercentang di awal pada filter situs publik.
-- Kategori yang tidak tercentang di awal dikelompokkan di bawah "Lainnya" (sub-filter), tidak jadi checkbox sendiri.
-- Bawaan 1 (tercentang) agar perilaku kategori yang sudah ada tidak berubah; 'others' sebelumnya otomatis nonaktif, jadi dipertahankan 0.
-- Rollback: ALTER TABLE experience_categories DROP COLUMN default_on;
ALTER TABLE experience_categories ADD COLUMN default_on TINYINT(1) NOT NULL DEFAULT 1 AFTER visible;
UPDATE experience_categories SET default_on = 0 WHERE slug = 'others';
