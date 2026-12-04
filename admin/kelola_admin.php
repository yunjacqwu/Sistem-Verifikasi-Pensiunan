<?php
// file: admin/kelola_admin.php
// Kelola admin. Hanya super admin yang bisa membuat admin, mereset password, mereset 2FA, dan mengubah peran.
// Setiap tindakan butuh password dan kode 2FA milik admin yang bertindak, dan tercatat di audit.
require_once '../config/bootstrap.php';
require_once '../config/koneksi.php';
require_once '../config/csrf.php';
require_once '../config/security.php';
require_once '../config/audit.php';
require_once '../config/totp.php';
require_once '../config/admin_2fa.php';
require_once '../config/hak.php';

if (!isset($_SESSION['admin_logged_in'])) {
    header('Location: login.php');
    exit;
}

$pesan_sukses = '';
$pesan_error  = '';
$password_baru = '';
$me_id = (int)$_SESSION['admin_id'];
$me_username = $_SESSION['admin_username'];

$st = $db->prepare("SELECT peran, totp_aktif FROM admin_sistem WHERE id = :id");
$st->execute(['id' => $me_id]);
$saya_db = $st->fetch(PDO::FETCH_ASSOC);
$saya_super = ($saya_db['peran'] ?? '') === 'super';
$saya_aktif_2fa = (int)($saya_db['totp_aktif'] ?? 0) === 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('kelola_admin.php');

    $aksi      = (string)($_POST['aksi'] ?? '');
    $target_id = (int)($_POST['target_id'] ?? 0);
    $alasan    = trim($_POST['alasan'] ?? '');
    $password  = (string)($_POST['password'] ?? '');
    $kode      = trim($_POST['kode'] ?? '');
    $konteks   = 'aksi_admin_' . $me_id;

    if (!in_array($aksi, ['buat_admin', 'reset_password', 'reset_2fa', 'ubah_peran', 'hapus_admin', 'simpan_hak'], true)) {
        $pesan_error = 'Tindakan tidak dikenal.';
    } elseif (!$saya_super) {
        $pesan_error = 'Hanya super admin yang bisa melakukan tindakan ini.';
    } elseif ($aksi !== 'simpan_hak' && rate_limit_check($db, $konteks, 5, 600) > 0) {
        $pesan_error = 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.';
    } elseif ($aksi !== 'simpan_hak' && !$saya_aktif_2fa) {
        $pesan_error = 'Akun Anda belum mengaktifkan verifikasi dua langkah. Aktifkan dulu untuk melakukan tindakan ini.';
    } else {
        $galat = '';
        $username_baru = strtolower(trim($_POST['username'] ?? ''));
        $nama_baru = trim($_POST['nama'] ?? '');
        $peran_baru = (string)($_POST['peran'] ?? '');

        if ($aksi !== 'simpan_hak' && mb_strlen($alasan) < 5) {
            $galat = 'Isi alasan (minimal 5 karakter).';
        } elseif ($aksi === 'buat_admin') {
            if (!preg_match('/^[a-z0-9_]{3,30}$/', $username_baru)) {
                $galat = 'Username 3–30 karakter: huruf kecil, angka, atau garis bawah.';
            } elseif (mb_strlen($nama_baru) < 3 || mb_strlen($nama_baru) > 100) {
                $galat = 'Nama harus 3–100 karakter.';
            }
        } elseif ($target_id === $me_id) {
            $galat = 'Tindakan ini tidak bisa dilakukan pada akun Anda sendiri.';
        } elseif ($aksi === 'ubah_peran' && !in_array($peran_baru, ['admin', 'super'], true)) {
            $galat = 'Peran tidak valid.';
        }

        if ($galat === '' && in_array($aksi, ['buat_admin', 'reset_password'], true)) {
            $pw_baru = (string)($_POST['password_baru'] ?? '');
            if (strlen($pw_baru) < 8 || strlen($pw_baru) > 72) {
                $galat = 'Password baru harus 8–72 karakter.';
            } elseif ($pw_baru !== (string)($_POST['konfirmasi_password'] ?? '')) {
                $galat = 'Konfirmasi password tidak sama.';
            }
        }

        if ($galat !== '') {
            $pesan_error = $galat;
        } elseif ($aksi !== 'simpan_hak' && !admin_verifikasi_saya($db, $me_id, $password, $kode)) {
            rate_limit_hit($db, $konteks, 5, 600);
            $pesan_error = 'Password atau kode verifikasi tidak valid.';
        } else {
            try {
                if ($aksi === 'simpan_hak') {
                    $st = $db->prepare("SELECT id, username FROM admin_sistem WHERE id = :id AND peran <> 'super' AND id <> :me");
                    $st->execute(['id' => $target_id, 'me' => $me_id]);
                    $sasaran = $st->fetch(PDO::FETCH_ASSOC);
                    if (!$sasaran) {
                        $pesan_error = 'Admin itu tidak ditemukan atau haknya tidak bisa diatur di sini.';
                    } else {
                        $pilih = array_values(array_intersect(array_keys(HAK_DAFTAR), (array)($_POST['hak'] ?? [])));
                        $pilih = array_values(array_filter($pilih, fn($h) => !isset(HAK_INDUK[$h]) || in_array(HAK_INDUK[$h], $pilih, true)));
                        sort($pilih);
                        $st = $db->prepare("SELECT hak FROM admin_hak WHERE admin_id = :id");
                        $st->execute(['id' => $target_id]);
                        $lama = $st->fetchAll(PDO::FETCH_COLUMN);
                        sort($lama);
                        if ($lama === $pilih) {
                            $pesan_sukses = 'Tidak ada perubahan hak akses.';
                        } else {
                            $db->prepare("DELETE FROM admin_hak WHERE admin_id = :id")->execute(['id' => $target_id]);
                            $tambah = $db->prepare("INSERT INTO admin_hak (admin_id, hak) VALUES (:id, :h)");
                            foreach ($pilih as $h) {
                                $tambah->execute(['id' => $target_id, 'h' => $h]);
                            }
                            $nama_hak = fn(array $daftar_hak): string => $daftar_hak
                                ? implode(', ', array_map(fn($h) => HAK_DAFTAR[$h] ?? $h, $daftar_hak))
                                : 'Tidak ada hak';
                            audit_tulis($db, null, 'admin_hak', 'simpan_hak', $nama_hak($lama),
                                $nama_hak($pilih) . ' untuk ' . $sasaran['username'], $me_username);
                            $pesan_sukses = 'Hak akses ' . $sasaran['username'] . ' sudah diperbarui.';
                        }
                    }
                } elseif ($aksi === 'buat_admin') {
                    $ada = $db->prepare("SELECT id FROM admin_sistem WHERE username = :u");
                    $ada->execute(['u' => $username_baru]);
                    if ($ada->fetchColumn()) {
                        $pesan_error = 'Username itu sudah dipakai.';
                    } else {
                        $db->prepare("INSERT INTO admin_sistem (username, pass_hash, nama, peran, totp_aktif) VALUES (:u, :h, :n, 'admin', 0)")
                           ->execute(['u' => $username_baru, 'h' => password_hash($pw_baru, PASSWORD_BCRYPT), 'n' => $nama_baru]);
                        audit_tulis($db, null, 'admin_sistem', 'buat_admin', null,
                            'Buat admin ' . $username_baru . ' (alasan: ' . $alasan . ')', $me_username);
                        $pesan_sukses = 'Admin ' . $username_baru . ' sudah dibuat dengan password yang Anda tetapkan. Sampaikan password itu ke admin tersebut, lalu minta dia mendaftar 2FA saat login pertama.';
                    }
                } else {
                    $st = $db->prepare("SELECT id, username, peran FROM admin_sistem WHERE id = :id");
                    $st->execute(['id' => $target_id]);
                    $target = $st->fetch(PDO::FETCH_ASSOC);

                    if (!$target) {
                        $pesan_error = 'Admin yang dipilih tidak ditemukan.';
                    } elseif ($aksi === 'reset_password') {
                        $db->prepare("UPDATE admin_sistem SET pass_hash = :h WHERE id = :id")
                           ->execute(['h' => password_hash($pw_baru, PASSWORD_BCRYPT), 'id' => $target_id]);
                        admin_perangkat_cabut_semua($db, $target_id);
                        audit_tulis($db, null, 'admin_sistem', 'reset_password', null,
                            'Ubah password untuk ' . $target['username'] . ' (alasan: ' . $alasan . ')', $me_username);
                        $pesan_sukses = 'Password ' . $target['username'] . ' sudah diganti. Perangkat tepercayanya juga dicabut. Sampaikan password baru itu ke admin yang bersangkutan.';
                    } elseif ($aksi === 'reset_2fa') {
                        admin_2fa_reset($db, $target_id);
                        audit_tulis($db, null, 'admin_sistem', 'reset_2fa', null,
                            'Reset 2FA untuk ' . $target['username'] . ' (alasan: ' . $alasan . ')', $me_username);
                        $pesan_sukses = 'Dua langkah untuk ' . $target['username'] . ' sudah direset. Akun itu harus mendaftar ulang saat login berikutnya.';
                    } elseif ($aksi === 'hapus_admin') {
                        $db->prepare("DELETE FROM admin_sistem WHERE id = :id")->execute(['id' => $target_id]);
                        audit_tulis($db, null, 'admin_sistem', 'hapus_admin', $target['username'],
                            'Hapus admin ' . $target['username'] . ' (alasan: ' . $alasan . ')', $me_username);
                        $pesan_sukses = 'Admin ' . $target['username'] . ' sudah dihapus. Sesi yang masih terbuka di browser-nya berakhir paling lambat setelah 30 menit tidak aktif.';
                    } else {
                        $db->prepare("UPDATE admin_sistem SET peran = :p WHERE id = :id")
                           ->execute(['p' => $peran_baru, 'id' => $target_id]);
                        audit_tulis($db, null, 'admin_sistem', 'ubah_peran', $target['peran'],
                            $peran_baru . ' untuk ' . $target['username'] . ' (alasan: ' . $alasan . ')', $me_username);
                        $pesan_sukses = 'Peran ' . $target['username'] . ' diubah menjadi ' . ($peran_baru === 'super' ? 'super admin' : 'admin') . '.';
                    }
                }
                if ($pesan_error === '') {
                    rate_limit_reset($db, $konteks);
                }
            } catch (PDOException $e) {
                error_log('Kelola admin gagal: ' . get_class($e));
                $pesan_error = 'Terjadi kesalahan sistem. Silakan coba lagi.';
            }
        }
    }
}

$daftar = $db->query("SELECT id, username, nama, peran, totp_aktif FROM admin_sistem ORDER BY username")->fetchAll(PDO::FETCH_ASSOC);
$hak_aktif = [];
foreach ($db->query("SELECT admin_id, hak FROM admin_hak")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $hak_aktif[(int)$r['admin_id']][] = $r['hak'];
}
if ($pesan_sukses === '' && isset($_GET['sukses'])) { $pesan_sukses = (string)$_GET['sukses']; }
if ($pesan_error === '' && isset($_GET['error'])) { $pesan_error = (string)$_GET['error']; }
$current_page = 'kelola_admin.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Admin - Admin</title>
    <link rel="icon" type="image/png" href="/absensi_pensiunan_dev/sikepen.png">
    <link rel="stylesheet" href="/absensi_pensiunan_dev/static/css/app.css">
    <link rel="stylesheet" href="/absensi_pensiunan_dev/static/vendor/daisyui-4.12.10.full.min.css" integrity="sha384-yxrQVVFFRZdq4Z/YbeTDzSYbn1W6VnVonm2vAgnxtxUMehcccE4k2NufOz2tJnOe">
    <link rel="stylesheet" href="/absensi_pensiunan_dev/static/css/fonts.css">
    <script defer src="/absensi_pensiunan_dev/static/js/modal-focus.js"></script>
    <script src="/absensi_pensiunan_dev/static/js/hak-akses.js"></script>
    <script src="/absensi_pensiunan_dev/static/js/dropdown-kartu.js"></script>
    <script defer src="/absensi_pensiunan_dev/static/vendor/alpine-csp-3.14.1.min.js" integrity="sha384-rCnzN/DdCU4dORuP99iqMm3OJPQKDUtMAjgeZ9nfqF9Fz4P/n4BGlOrtfsaiDNAL"></script>
</head>
<body class="bg-slate-100 font-sans antialiased text-slate-800">
<div class="flex h-screen overflow-hidden">
    <?php include 'includes/sidebar.php'; ?>
    <div class="flex-1 flex flex-col overflow-hidden">
        <?php include 'includes/topbar.php'; ?>
        <main class="flex-1 overflow-y-auto bg-slate-50 p-6 space-y-5">
            <div>
                <h2 class="text-2xl font-bold text-slate-800">Kelola Admin</h2>
                <p class="text-slate-500 text-sm mt-1">Status dua langkah dan peran setiap admin. Tindakan pengelolaan hanya untuk super admin, dan tercatat di audit.</p>
            </div>

            <?php if ($pesan_sukses !== ''): ?>
                <div class="bg-emerald-50 border-l-4 border-emerald-500 text-emerald-700 p-4 rounded-r-xl font-medium"><?= htmlspecialchars($pesan_sukses); ?></div>
            <?php endif; ?>
            <?php if ($pesan_error !== ''): ?>
                <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 rounded-r-xl font-medium"><?= htmlspecialchars($pesan_error); ?></div>
            <?php endif; ?>

                        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 max-w-2xl">
                <h3 class="font-bold text-slate-800 mb-1">Perangkat tepercaya Anda</h3>
                <p class="text-sm text-slate-500 mb-4">Perangkat yang dipilih "ingat perangkat ini" tidak akan diminta kode 2FA selama 30 hari. Cabut jika perangkat tidak lagi Anda pakai.</p>
                <?php $daftar_perangkat = admin_perangkat_daftar($db, $me_id); ?>
                <?php if (!$daftar_perangkat): ?>
                    <p class="text-sm text-slate-500 mb-4"><?= $saya_aktif_2fa
                        ? 'Belum ada perangkat tepercaya.'
                        : 'Akun ini belum mengaktifkan verifikasi dua langkah, jadi belum ada perangkat tepercaya.'; ?></p>
                <?php else: ?>
                    <ul class="divide-y divide-slate-200 mb-4">
                        <?php foreach ($daftar_perangkat as $p): ?>
                            <li class="py-3 flex items-start justify-between gap-4">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-800">
                                        <?= htmlspecialchars(admin_ringkas_ua($p['user_agent'])); ?>
                                        <?php if ($p['ini']): ?>
                                            <span class="ml-1 text-xs bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full">Perangkat ini</span>
                                        <?php endif; ?>
                                    </p>
                                    <p class="text-xs text-slate-500">Ditambahkan <?= htmlspecialchars($p['dibuat_pada']); ?> · Terakhir dipakai <?= htmlspecialchars($p['terakhir_dipakai'] ?? '-'); ?> · Berlaku sampai <?= htmlspecialchars($p['kedaluwarsa_pada']); ?></p>
                                </div>
                                <form method="POST" action="cabut_perangkat.php" class="shrink-0">
                                    <?= csrf_field(); ?>
                                    <input type="hidden" name="perangkat_id" value="<?= (int)$p['id']; ?>">
                                    <button type="submit" class="text-sm text-red-600 hover:underline font-semibold">Log out</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <form method="POST" action="cabut_perangkat.php">
                    <?= csrf_field(); ?>
                    <button type="submit" class="bg-slate-700 hover:bg-slate-800 text-white font-bold px-5 py-2.5 rounded-lg text-sm">Log out semua perangkat tepercaya saya</button>
                </form>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3 text-left">Username</th>
                            <th class="px-4 py-3 text-left">Nama</th>
                            <th class="px-4 py-3 text-left">Peran</th>
                            <th class="px-4 py-3 text-left">Dua langkah</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($daftar as $a): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono"><?= htmlspecialchars($a['username']); ?><?= (int)$a['id'] === $me_id ? ' (Anda)' : ''; ?></td>
                                <td class="px-4 py-3"><?= htmlspecialchars($a['nama']); ?></td>
                                <td class="px-4 py-3">
                                    <?php if ($a['peran'] === 'super'): ?>
                                        <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-blue-100 text-blue-700">Super admin</span>
                                    <?php else: ?>
                                        <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-600">Admin</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3">
                                    <?php if ((int)$a['totp_aktif'] === 1): ?>
                                        <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-700">Aktif</span>
                                    <?php else: ?>
                                        <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800">Belum daftar</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!$saya_super): ?>
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 max-w-2xl">
                    <h3 class="font-bold text-slate-800 mb-1">Tindakan super admin</h3>
                    <p class="text-sm text-slate-500">Membuat admin, mengubah password, mereset dua langkah, dan mengubah peran hanya bisa dilakukan oleh super admin.</p>
                </div>
            <?php else: ?>
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6" x-data="dropdownKartu">
                    <button type="button" @click="toggle" class="font-bold text-slate-800 cursor-pointer select-none w-full flex items-center justify-between text-left">Hak akses admin<span :class="putarIkon" class="text-slate-400 text-sm transition-transform">&#9662;</span></button>
                    <div x-show="open" x-cloak x-transition class="mt-4" x-data="hakAkses">
                    <p class="text-sm text-slate-500 mb-4">Pilih admin di kiri, lalu atur setiap hak menjadi Tidak atau Ya. Super admin selalu punya semua hak. Perubahan disimpan untuk admin yang sedang dipilih.</p>
                    <?php
                    $hak_json = ['admins' => [], 'daftar' => []];
                    foreach (HAK_DAFTAR as $kunci => $label) {
                        $hak_json['daftar'][] = ['kunci' => $kunci, 'label' => $label, 'induk' => HAK_INDUK[$kunci] ?? null];
                    }
                    foreach ($daftar as $a) {
                        if ($a['peran'] === 'super' || (int)$a['id'] === $me_id) continue;
                        $hak_json['admins'][] = ['id' => (int)$a['id'], 'username' => $a['username'], 'nama' => $a['nama'], 'hak' => $hak_aktif[(int)$a['id']] ?? []];
                    }
                    ?>
                    <script type="application/json" id="data-hak"><?= json_encode($hak_json, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?></script>
                    <?php if (!$hak_json['admins']): ?>
                        <p class="text-sm text-slate-500">Belum ada admin biasa yang bisa diatur haknya.</p>
                    <?php else: ?>
                        <form method="POST" action="kelola_admin.php" class="space-y-4">
                            <?= csrf_field(); ?>
                            <input type="hidden" name="aksi" value="simpan_hak">
                            <input type="hidden" name="target_id" :value="terpilihId">
                            <template x-for="k in hakTerpilih" :key="k">
                                <input type="hidden" name="hak[]" :value="k">
                            </template>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div class="border border-slate-200 rounded-xl divide-y divide-slate-100 overflow-hidden">
                                    <template x-for="a in daftarAdmin" :key="a.id">
                                        <button type="button" :data-id="a.id" @click="pilih" :class="a.kelas" class="w-full text-left px-4 py-3 text-sm">
                                            <span class="font-mono font-semibold" x-text="a.username"></span>
                                            <span class="block text-xs opacity-75" x-text="a.nama"></span>
                                        </button>
                                    </template>
                                </div>
                                <div class="md:col-span-2 border border-slate-200 rounded-xl divide-y divide-slate-100">
                                    <template x-for="b in baris" :key="b.kunci">
                                        <div :class="b.kelasBaris" class="flex items-center justify-between gap-4 px-4 py-3">
                                            <p class="text-sm font-semibold text-slate-800" x-text="b.label"></p>
                                            <div class="inline-flex rounded-lg border border-slate-300 overflow-hidden text-sm font-semibold shrink-0">
                                                <button type="button" :data-kunci="b.kunci" data-nilai="tidak" @click="set" :class="b.kelasTidak" :disabled="b.nonaktif" class="px-4 py-1.5 disabled:opacity-40 disabled:cursor-not-allowed">Tidak</button>
                                                <button type="button" :data-kunci="b.kunci" data-nilai="ya" @click="set" :class="b.kelasYa" :disabled="b.nonaktif" class="px-4 py-1.5 disabled:opacity-40 disabled:cursor-not-allowed">Ya</button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold px-5 py-2.5 rounded-lg text-sm">Simpan hak akses</button>
                        </form>
                    <?php endif; ?>
                </div>
                </div>

                <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 max-w-2xl" x-data="dropdownKartu">
                    <button type="button" @click="toggle" class="font-bold text-slate-800 cursor-pointer select-none w-full flex items-center justify-between text-left">
                        Buat admin baru
                        <span :class="putarIkon" class="text-slate-400 text-sm transition-transform">&#9662;</span>
                    </button>
                    <div x-show="open" x-cloak x-transition class="mt-4">
                    <p class="text-sm text-slate-500 mb-4">Password sementara dibuat otomatis dan ditampilkan sekali. Admin baru harus mendaftar dua langkah saat login pertama.</p>
                    <form method="POST" action="kelola_admin.php" class="space-y-4">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="aksi" value="buat_admin">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Username</label>
                                <input type="text" name="username" required maxlength="30" pattern="[a-z0-9_]{3,30}"
                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm font-mono">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Nama lengkap</label>
                                <input type="text" name="nama" required minlength="3" maxlength="100"
                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Password baru</label>
                                <input type="password" name="password_baru" required minlength="8" maxlength="72" autocomplete="new-password"
                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Konfirmasi password</label>
                                <input type="password" name="konfirmasi_password" required minlength="8" maxlength="72" autocomplete="new-password"
                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
                            </div>
                        </div>
                        <?php require __DIR__ . '/includes/aksi_verifikasi_fields.php'; ?>
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold px-5 py-2.5 rounded-lg text-sm">Buat admin</button>
                    </form>
                </div>
                </div>

                <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 max-w-2xl" x-data="dropdownKartu">
                    <button type="button" @click="toggle" class="font-bold text-slate-800 cursor-pointer select-none w-full flex items-center justify-between text-left">
                        Ubah password admin lain
                        <span :class="putarIkon" class="text-slate-400 text-sm transition-transform">&#9662;</span>
                    </button>
                    <div x-show="open" x-cloak x-transition class="mt-4">
                    <p class="text-sm text-slate-500 mb-4">Perangkat tepercaya admin itu ikut dicabut.</p>
                    <form method="POST" action="kelola_admin.php" class="space-y-4">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="aksi" value="reset_password">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Admin</label>
                            <select name="target_id" required class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white">
                                <option value="">Pilih admin...</option>
                                <?php foreach ($daftar as $a): if ((int)$a['id'] === $me_id) continue; ?>
                                    <option value="<?= (int)$a['id']; ?>"><?= htmlspecialchars($a['username']); ?> (<?= htmlspecialchars($a['nama']); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Password baru</label>
                                <input type="password" name="password_baru" required minlength="8" maxlength="72" autocomplete="new-password"
                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Konfirmasi password</label>
                                <input type="password" name="konfirmasi_password" required minlength="8" maxlength="72" autocomplete="new-password"
                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
                            </div>
                        </div>
                        <?php require __DIR__ . '/includes/aksi_verifikasi_fields.php'; ?>
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold px-5 py-2.5 rounded-lg text-sm">Ubah password</button>
                    </form>
                </div>
                </div>

                <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 max-w-2xl" x-data="dropdownKartu">
                    <button type="button" @click="toggle" class="font-bold text-slate-800 cursor-pointer select-none w-full flex items-center justify-between text-left">
                        Reset dua langkah admin lain
                        <span :class="putarIkon" class="text-slate-400 text-sm transition-transform">&#9662;</span>
                    </button>
                    <div x-show="open" x-cloak x-transition class="mt-4">
                    <p class="text-sm text-slate-500 mb-4">Admin itu harus mendaftar ulang saat login berikutnya.</p>
                    <form method="POST" action="kelola_admin.php" class="space-y-4">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="aksi" value="reset_2fa">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Admin yang direset</label>
                            <select name="target_id" required class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white">
                                <option value="">Pilih admin...</option>
                                <?php foreach ($daftar as $a): if ((int)$a['id'] === $me_id) continue; ?>
                                    <option value="<?= (int)$a['id']; ?>"><?= htmlspecialchars($a['username']); ?> (<?= htmlspecialchars($a['nama']); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php require __DIR__ . '/includes/aksi_verifikasi_fields.php'; ?>
                        <button type="submit" class="bg-amber-500 hover:bg-amber-600 text-white font-bold px-5 py-2.5 rounded-lg text-sm">Reset dua langkah</button>
                    </form>
                </div>
                </div>

                <div class="bg-white rounded-xl border border-red-200 shadow-sm p-6 max-w-2xl" x-data="dropdownKartu">
                    <button type="button" @click="toggle" class="font-bold text-slate-800 cursor-pointer select-none w-full flex items-center justify-between text-left">
                        Hapus admin
                        <span :class="putarIkon" class="text-slate-400 text-sm transition-transform">&#9662;</span>
                    </button>
                    <div x-show="open" x-cloak x-transition class="mt-4">
                    <p class="text-sm text-slate-500 mb-4">Akun dihapus permanen beserta kode cadangan dan perangkat tepercayanya. Riwayat audit tetap menyimpan username-nya.</p>
                    <form method="POST" action="kelola_admin.php" class="space-y-4">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="aksi" value="hapus_admin">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Admin yang dihapus</label>
                            <select name="target_id" required class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white">
                                <option value="">Pilih admin...</option>
                                <?php foreach ($daftar as $a): if ((int)$a['id'] === $me_id) continue; ?>
                                    <option value="<?= (int)$a['id']; ?>"><?= htmlspecialchars($a['username']); ?> (<?= htmlspecialchars($a['nama']); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php require __DIR__ . '/includes/aksi_verifikasi_fields.php'; ?>
                        <button type="submit" class="bg-red-600 hover:bg-red-700 text-white font-bold px-5 py-2.5 rounded-lg text-sm">Hapus admin</button>
                    </form>
                </div>
                </div>

                <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 max-w-2xl" x-data="dropdownKartu">
                    <button type="button" @click="toggle" class="font-bold text-slate-800 cursor-pointer select-none w-full flex items-center justify-between text-left">
                        Ubah peran admin lain
                        <span :class="putarIkon" class="text-slate-400 text-sm transition-transform">&#9662;</span>
                    </button>
                    <div x-show="open" x-cloak x-transition class="mt-4">
                    <p class="text-sm text-slate-500 mb-4">Peran akun sendiri tidak bisa diubah dari sini.</p>
                    <form method="POST" action="kelola_admin.php" class="space-y-4">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="aksi" value="ubah_peran">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Admin</label>
                                <select name="target_id" required class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white">
                                    <option value="">Pilih admin...</option>
                                    <?php foreach ($daftar as $a): if ((int)$a['id'] === $me_id) continue; ?>
                                        <option value="<?= (int)$a['id']; ?>"><?= htmlspecialchars($a['username']); ?> (<?= $a['peran'] === 'super' ? 'super admin' : 'admin'; ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Peran baru</label>
                                <select name="peran" required class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white">
                                    <option value="admin">Admin</option>
                                    <option value="super">Super admin</option>
                                </select>
                            </div>
                        </div>
                        <?php require __DIR__ . '/includes/aksi_verifikasi_fields.php'; ?>
                        <button type="submit" class="bg-slate-700 hover:bg-slate-800 text-white font-bold px-5 py-2.5 rounded-lg text-sm">Ubah peran</button>
                    </form>
                </div>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>
</body>
</html>
