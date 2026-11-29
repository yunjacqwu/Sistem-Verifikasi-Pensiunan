-- Peran admin: super (boleh membuat admin, reset password, reset 2FA, dan ubah peran) dan admin biasa.
-- Dijalankan operator sebagai root di database aplikasi. Tidak menghapus data apa pun.
-- Akun admin dengan id 1 dijadikan super admin.

USE db_absensi_pensiun_dev;

ALTER TABLE admin_sistem ADD COLUMN peran VARCHAR(10) NOT NULL DEFAULT 'admin' AFTER nama;
UPDATE admin_sistem SET peran = 'super' WHERE id = 1;
