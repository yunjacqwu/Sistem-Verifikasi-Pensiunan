<?php
// file: tests/security/hak_test.php
// Tes hak akses admin (config/hak.php) terhadap db_absensi_test.
// Jalankan: php tests/security/hak_test.php (variabel TEST_DB_* diset di terminal, seperti tes lain).

require_once __DIR__ . '/../../config/hak.php';

$dsn  = (string)getenv('TEST_DB_DSN');
if (!str_contains($dsn, 'dbname=db_absensi_test')) {
    fwrite(STDERR, "TEST_DB_DSN harus mengarah ke dbname=db_absensi_test. Tes dibatalkan.\n");
    exit(2);
}
$db = new PDO($dsn, (string)getenv('TEST_DB_USER'), (string)getenv('TEST_DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$hasil = [];
function cek(bool $kondisi, string $nama, array &$hasil): void {
    $hasil[] = [$kondisi, $nama];
}

$SUPER = 9101;
$BIASA = 9102;
$db->exec("DELETE FROM admin_sistem WHERE id IN (9101, 9102)");
$db->prepare("INSERT INTO admin_sistem (id, username, peran, totp_aktif) VALUES (:id, :u, :p, 1)")->execute(['id' => $SUPER, 'u' => 'tes_hak_super', 'p' => 'super']);
$db->prepare("INSERT INTO admin_sistem (id, username, peran, totp_aktif) VALUES (:id, :u, :p, 1)")->execute(['id' => $BIASA, 'u' => 'tes_hak_biasa', 'p' => 'admin']);

// Super admin selalu punya semua hak, tanpa baris di admin_hak.
cek(admin_punya_hak($db, $SUPER, 'audit.lihat') === true, 'super admin punya hak apa pun', $hasil);
cek(admin_punya_hak($db, $SUPER, 'pin') === true, 'super admin punya hak PIN', $hasil);

// Admin biasa tanpa baris tidak punya hak. Setiap pemeriksaan memakai hak yang belum pernah dicek,
// karena hasil dicache per request.
cek(admin_punya_hak($db, $BIASA, 'pin') === false, 'admin tanpa hak ditolak', $hasil);
$db->prepare("INSERT INTO admin_hak (admin_id, hak) VALUES (:id, 'monitoring.lihat')")->execute(['id' => $BIASA]);
cek(admin_punya_hak($db, $BIASA, 'monitoring.lihat') === true, 'admin dengan hak yang tercatat diizinkan', $hasil);
cek(admin_punya_hak($db, $BIASA, 'audit.lihat') === false, 'hak lain tidak ikut terbuka', $hasil);

// Hak anak (Verifikasi) ditolak kalau hak induknya belum Ya, walaupun barisnya ada.
$db->prepare("INSERT INTO admin_hak (admin_id, hak) VALUES (:id, 'riwayat.ubah')")->execute(['id' => $BIASA]);
cek(admin_punya_hak($db, $BIASA, 'riwayat.ubah') === false, 'hak anak ditolak tanpa induk', $hasil);

// Berkas yang dibatasi dan berkas bebas.
cek(hak_boleh_berkas($db, 'dashboard.php') === true, 'berkas tanpa pembatasan selalu boleh', $hasil);

// Hapus admin ikut menghapus hak-haknya (ON DELETE CASCADE).
$db->prepare("DELETE FROM admin_sistem WHERE id = :id")->execute(['id' => $BIASA]);
$jumlah = $db->prepare("SELECT COUNT(*) FROM admin_hak WHERE admin_id = :id");
$jumlah->execute(['id' => $BIASA]);
cek((int)$jumlah->fetchColumn() === 0, 'hak ikut terhapus saat admin dihapus', $hasil);

$db->exec("DELETE FROM admin_sistem WHERE id IN (9101, 9102)");

$lulus = 0;
$gagal = 0;
foreach ($hasil as [$ok, $nama]) {
    if ($ok) { $lulus++; echo "PASS  $nama\n"; }
    else     { $gagal++; echo "FAIL  $nama\n"; }
}
echo "\nLulus: $lulus, gagal: $gagal\n";
exit($gagal === 0 ? 0 : 1);
