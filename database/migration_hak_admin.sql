-- Hak akses admin per modul. Super admin tidak perlu baris di tabel ini.
-- Dijalankan operator sebagai root di database aplikasi. Tidak menghapus data apa pun.

USE db_absensi_pensiun_dev;

CREATE TABLE IF NOT EXISTS admin_hak (
  admin_id INT NOT NULL,
  hak VARCHAR(40) NOT NULL,
  PRIMARY KEY (admin_id, hak),
  CONSTRAINT fk_hak_admin FOREIGN KEY (admin_id) REFERENCES admin_sistem(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

GRANT SELECT, INSERT, DELETE ON db_absensi_pensiun_dev.admin_hak TO 'absensi_app'@'localhost';
FLUSH PRIVILEGES;
