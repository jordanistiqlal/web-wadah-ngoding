-- Jenis Journey: 'internship' (Magang) diganti 'others' (Lainnya).
-- Aman dijalankan ulang. Urutan: perluas enum -> pindahkan data -> sempitkan enum.
-- Rollback: ALTER ... enum('work','education','internship','others'); UPDATE ... SET type='internship' WHERE ... (data lama tidak dapat dibedakan lagi dari 'others' asli).
ALTER TABLE companies MODIFY COLUMN `type` ENUM('work','education','internship','others') NULL;
UPDATE companies SET `type` = 'others' WHERE `type` = 'internship';
ALTER TABLE companies MODIFY COLUMN `type` ENUM('work','education','others') NULL;
