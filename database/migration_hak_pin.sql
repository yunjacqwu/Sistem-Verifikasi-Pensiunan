-- Hak PIN dipisah menjadi pin.reset (Reset PIN) dan pin.ekspor (Ekspor PIN).
-- Baris lama 'pin' diberikan ke keduanya. Dijalankan operator sebagai root. Tidak menghapus data apa pun.

USE db_absensi_pensiun_dev;

INSERT IGNORE INTO admin_hak (admin_id, hak) SELECT admin_id, 'pin.reset' FROM admin_hak WHERE hak = 'pin';
INSERT IGNORE INTO admin_hak (admin_id, hak) SELECT admin_id, 'pin.ekspor' FROM admin_hak WHERE hak = 'pin';
DELETE FROM admin_hak WHERE hak = 'pin';
