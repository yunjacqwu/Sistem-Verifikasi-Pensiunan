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
    <div class="flex items-center gap-4 whitespace-nowrap">
        <button type="button" data-modal-buka="modal-2fa-info" class="font-semibold underline">Pelajari selengkapnya</button>
        <a href="setup_2fa.php" class="inline-block bg-amber-600 hover:bg-amber-700 text-white font-semibold px-4 py-2 rounded-lg">Aktifkan sekarang</a>
    </div>
</div>
<div id="modal-2fa-info" class="hidden fixed inset-0 z-[999] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-slate-900/60" data-modal-tutup="modal-2fa-info"></div>
    <div class="relative bg-white rounded-2xl shadow-xl max-w-lg w-full p-6 text-slate-700">
        <h3 class="text-lg font-bold text-slate-800 mb-3">Mengapa perlu verifikasi dua langkah?</h3>
        <ul class="space-y-3 text-sm list-disc pl-5">
            <li>Panel ini menampilkan data pribadi pensiunan dan bisa mengekspor PIN. Password saja mudah bocor, jadi perlu lapisan kedua.</li>
            <li>Setelah aktif, login memerlukan kode 6 digit dari aplikasi autentikator di ponsel Anda. Orang yang hanya tahu password tetap tidak bisa masuk.</li>
            <li>Mendaftar hanya butuh beberapa menit: pasang aplikasi autentikator, pindai QR, masukkan kode pertama, lalu simpan 8 kode cadangan.</li>
            <li>Kalau ponsel hilang atau rusak, admin lain bisa mereset 2FA Anda, atau Anda bisa memakai kode cadangan.</li>
            <li>Batas waktu pendaftaran 30 hari. Setelah itu login wajib mendaftar.</li>
        </ul>
        <div class="flex justify-end gap-3 mt-6">
            <button type="button" data-modal-tutup="modal-2fa-info" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-sm font-medium">Nanti saja</button>
            <a href="setup_2fa.php" class="px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold">Aktifkan sekarang</a>
        </div>
    </div>
</div>
<?php
    }
}
