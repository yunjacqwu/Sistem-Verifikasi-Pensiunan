-- Masa tenggang 2FA admin (30 hari). Dijalankan operator sebagai root, di database aplikasi.
-- Tidak menghapus data apa pun. Hak akses UPDATE pada admin_sistem sudah ada dari migrasi 2FA.

USE db_absensi_pensiun_dev;

ALTER TABLE admin_sistem ADD COLUMN totp_batas_pada DATETIME NULL AFTER totp_langkah_terakhir;
