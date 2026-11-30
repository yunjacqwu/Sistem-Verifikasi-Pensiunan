<?php
// file: config/hak.php
// Hak akses admin. Super admin selalu punya semua hak. Admin biasa hanya punya hak yang tercatat di tabel admin_hak.
// Pemetaan halaman ke hak ada di sini, supaya cukup satu tempat untuk diubah.

const HAK_DAFTAR = [
    'data_pensiunan.lihat' => 'Lihat Data Pensiunan',
    'data_pensiunan.ubah'  => 'Ubah Data Pensiunan',
    'pin.reset'            => 'Reset PIN',
    'pin.ekspor'           => 'Ekspor PIN',
    'riwayat.lihat'        => 'Lihat Riwayat Lapor Diri',
    'riwayat.ubah'         => 'Verifikasi Riwayat Lapor Diri',
    'dokumen.lihat'        => 'Lihat Kelola Dokumen',
    'dokumen.ubah'         => 'Verifikasi Kelola Dokumen',
    'import'               => 'Import Pensiunan',
    'monitoring.lihat'     => 'Lihat Monitoring Lapor',
    'audit.lihat'          => 'Lihat Audit Log',
];

// Hak anak hanya berlaku kalau hak induknya juga Ya.
const HAK_INDUK = [
    'riwayat.ubah' => 'riwayat.lihat',
    'dokumen.ubah' => 'dokumen.lihat',
];

// Berkas admin -> hak yang dibutuhkan. Berkas yang tidak tercantum tidak dibatasi di sini.
const HAK_BERKAS = [
    'audit_log.php'                    => 'audit.lihat',
    'data_pensiunan.php'               => 'data_pensiunan.lihat',
    'lihat_profil.php'                 => 'data_pensiunan.lihat',
    'export_excel.php'                 => 'data_pensiunan.lihat',
    'proses_edit_pensiunan.php'        => 'data_pensiunan.ubah',
    'proses_tambah_pensiunan.php'      => 'data_pensiunan.ubah',
    'proses_alih_status.php'           => 'data_pensiunan.ubah',
    'proses_nonaktifkan_pensiunan.php' => 'data_pensiunan.ubah',
    'proses_reset_pin.php'             => 'pin.reset',
    'export_pin_import.php'            => 'pin.ekspor',
    'riwayat_absen.php'                => 'riwayat.lihat',
    'lihat_foto_lapor.php'             => 'riwayat.lihat',
    'export_riwayat_lapor.php'         => 'riwayat.lihat',
    'proses_verifikasi_absen.php'      => 'riwayat.ubah',
    'kelola_dokumen.php'               => 'dokumen.lihat',
    'lihat_dokumen.php'                => 'dokumen.lihat',
    'proses_verifikasi_dokumen.php'    => 'dokumen.ubah',
    'import_pensiunan.php'             => 'import',
    'proses_import_pensiunan.php'      => 'import',
    'generate_template.php'            => 'import',
    'monitoring_lapor.php'             => 'monitoring.lihat',
];

// Super admin punya semua hak. Admin biasa dicek di tabel admin_hak. Hak anak juga butuh hak induknya.
function admin_punya_hak(PDO $db, int $admin_id, string $hak): bool {
    static $cache = [];
    $kunci = $admin_id . '|' . $hak;
    if (isset($cache[$kunci])) {
        return $cache[$kunci];
    }
    $st = $db->prepare("SELECT peran FROM admin_sistem WHERE id = :id");
    $st->execute(['id' => $admin_id]);
    if (($st->fetchColumn() ?: '') === 'super') {
        return $cache[$kunci] = true;
    }
    if (isset(HAK_INDUK[$hak]) && !admin_punya_hak($db, $admin_id, HAK_INDUK[$hak])) {
        return $cache[$kunci] = false;
    }
    $st = $db->prepare("SELECT COUNT(*) FROM admin_hak WHERE admin_id = :id AND hak = :h");
    $st->execute(['id' => $admin_id, 'h' => $hak]);
    return $cache[$kunci] = ((int)$st->fetchColumn() > 0);
}

// Membatasi halaman atau handler yang butuh hak tertentu. Permintaan JSON menerima 403, lainnya dikembalikan ke dashboard.
function hak_wajib(PDO $db, string $hak): void {
    if (empty($_SESSION['admin_logged_in'])) {
        return; // Pemeriksaan login ada di halaman masing-masing.
    }
    if (admin_punya_hak($db, (int)$_SESSION['admin_id'], $hak)) {
        return;
    }
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Anda tidak punya akses ke fitur ini.']);
        exit;
    }
    header('Location: dashboard.php?error=' . urlencode('Anda tidak punya akses ke halaman itu.'));
    exit;
}

// Dipakai menu sidebar: berkas tanpa pembatasan selalu boleh.
function hak_boleh_berkas(PDO $db, string $berkas): bool {
    if (!isset(HAK_BERKAS[$berkas]) || empty($_SESSION['admin_logged_in'])) {
        return true;
    }
    return admin_punya_hak($db, (int)$_SESSION['admin_id'], HAK_BERKAS[$berkas]);
}

// Untuk menampilkan tombol: hak admin yang sedang login.
function hak_saya(PDO $db, string $hak): bool {
    return !empty($_SESSION['admin_logged_in']) && admin_punya_hak($db, (int)$_SESSION['admin_id'], $hak);
}
