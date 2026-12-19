-- Kategori teknologi bisa disembunyikan dari bagian Keahlian portfolio.
ALTER TABLE technology_categories ADD COLUMN visible TINYINT(1) NOT NULL DEFAULT 1 AFTER label;
