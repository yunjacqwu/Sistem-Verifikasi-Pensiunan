<?php
// file: admin/includes/banner_2fa.php
// Pengingat untuk admin yang belum mengaktifkan 2FA. Hanya tampil untuk akun yang sedang login.
require_once __DIR__ . '/../../config/admin_2fa.php';

if (!empty($_SESSION['admin_logged_in']) && isset($_SESSION['admin_id'])) {
    $status_2fa = admin_2fa_masa_tenggang($db, (int)$_SESSION['admin_id']);
    if (!$status_2fa['aktif']) {
        $hari = (int)$status_2fa['hari'];
        $pesan = $hari > 0
            ? "Sisa $hari hari sebelum wajib diaktifkan."
            : 'Masa tenggang sudah habis. Aktifkan sekarang untuk melanjutkan login berikutnya.';
?>
<div class="bg-amber-50 border-b border-amber-200 text-amber-900 px-6 py-3 text-sm flex flex-wrap items-center justify-between gap-3">
    <p>Akun Anda belum memakai verifikasi dua langkah. <?= $pesan; ?></p>
    <a href="setup_2fa.php" class="font-semibold underline whitespace-nowrap">Aktifkan sekarang</a>
</div>
<?php
    }
}
