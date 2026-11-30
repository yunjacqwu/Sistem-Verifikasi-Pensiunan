<?php
// file: tests/regresi/halaman_test.php
// Tes regresi halaman: skrip inline, handler inline, aset yang hilang, CDN, sintaks JS,
// CSP, dan redirect halaman terproteksi. Tidak butuh database dan tidak butuh login.
// Jalankan (Apache menyala): php tests/regresi/halaman_test.php

$root = realpath(__DIR__ . '/../..');
$base = 'http://localhost/absensi_pensiunan_dev';
$hasil = [];

function cek(bool $kondisi, string $nama, array &$hasil, string $detail = ''): void {
    $hasil[] = [$kondisi, $nama . ($detail !== '' && !$kondisi ? " ($detail)" : '')];
}

function file_halaman(string $root): array {
    $daftar = [];
    foreach (['admin', 'users', 'includes'] as $dir) {
        foreach (glob("$root/$dir/*.php") ?: [] as $f) {
            if (!str_contains($f, 'backup')) $daftar[] = $f;
        }
    }
    return $daftar;
}

$halaman = file_halaman($root);
$pola_inline = '/<script(?![^>]*\bsrc\s*=)(?![^>]*type\s*=\s*["\']application\/json["\'])[^>]*>/i';
$pola_handler = '/\son[a-z]+\s*=\s*["\']/i';

// 1) Tidak ada skrip inline atau handler inline di halaman.
foreach ($halaman as $f) {
    $isi = file_get_contents($f);
    $rel = str_replace("$root/", '', $f);
    cek(!preg_match($pola_inline, $isi), "tanpa skrip inline: $rel", $hasil, 'ada <script> tanpa src');
    cek(!preg_match($pola_handler, $isi), "tanpa handler inline: $rel", $hasil, 'ada atribut onclick/onchange dll');
    cek(stripos($isi, 'cdn.tailwindcss.com') === false, "tanpa CDN Tailwind: $rel", $hasil, 'masih memuat CDN');
}

// 2) Setiap aset lokal yang dirujuk halaman ada di disk.
$rujukan_hilang = [];
foreach ($halaman as $f) {
    preg_match_all('~(?:src|href)="/absensi_pensiunan_dev/([^"?#]+)~', file_get_contents($f), $m);
    foreach ($m[1] as $aset) {
        if (!file_exists("$root/$aset") && !str_ends_with($aset, '/')) {
            $rujukan_hilang[] = $aset;
        }
    }
}
$rujukan_hilang = array_values(array_unique($rujukan_hilang));
cek(!$rujukan_hilang, 'semua aset lokal yang dirujuk halaman ada', $hasil, implode(', ', $rujukan_hilang));

// 3) Setiap file JS di static/js lolos pemeriksaan sintaks.
$js_gagal = [];
foreach (glob("$root/static/js/*.js") ?: [] as $js) {
    exec('node --check ' . escapeshellarg($js) . ' 2>&1', $keluaran, $kode);
    if ($kode !== 0) $js_gagal[] = basename($js);
    $keluaran = [];
}
cek(!$js_gagal, 'semua static/js lolos node --check', $hasil, implode(', ', $js_gagal));

// 4) CSP di bootstrap: script-src tanpa unsafe-inline dan tanpa CDN.
$bootstrap = file_get_contents("$root/config/bootstrap.php");
preg_match("/script-src([^;\"]*)/", $bootstrap, $sm);
$script_src = $sm[1] ?? '';
cek($script_src !== '', 'CSP punya script-src', $hasil);
cek(!str_contains($script_src, "'unsafe-inline'"), 'script-src tanpa unsafe-inline', $hasil, $script_src);
cek(!str_contains($script_src, 'https://'), 'script-src tanpa domain CDN', $hasil, $script_src);

// 4b) F-08: setiap halaman unduhan admin wajib memeriksa sesi admin, dan ekspor Excel biasa tidak memuat PIN.
foreach (glob("$root/admin/*.php") ?: [] as $f) {
    $isi = file_get_contents($f);
    if (!str_contains($isi, 'Content-Disposition') || str_contains($f, 'backup')) continue;
    $rel = str_replace("$root/", '', $f);
    cek(str_contains($isi, "isset(\$_SESSION['admin_logged_in'])"), "unduhan dibatasi sesi admin: $rel", $hasil);
}
cek(str_contains(file_get_contents("$root/admin/includes/topbar.php"), 'banner_2fa.php'), 'banner 2FA terpasang di topbar', $hasil);
// 4c) B7: atribut Alpine hanya memakai jalur properti, metode, atau 'item in daftar' (build CSP, tanpa eval).
$atribut_alpine = '~(?<![\w-])((?:x-[\w:.-]+|@[\w.-]+|:[\w-]+))\s*=\s*"([^"]*)"~';
$pola_sederhana = '~^!?\s*[A-Za-z_$][\w$]*(\.[A-Za-z_$][\w$]*)*$|^[A-Za-z_$][\w$]*\s+in\s+[A-Za-z_$][\w$.]*$~';
$tidak_didukung = [];
foreach ($halaman as $f) {
    $isi = file_get_contents($f);
    preg_match_all($atribut_alpine, $isi, $m, PREG_SET_ORDER);
    foreach ($m as $x) {
        if ($x[1] === 'x-data' || str_contains($x[2], '<?') || str_contains($x[2], '="')) continue;
        if (!preg_match($pola_sederhana, trim($x[2])) && !preg_match('~^[a-z]+(\.[a-z]+)*$~', trim($x[2]))) {
            $tidak_didukung[] = str_replace("$root/", '', $f) . ' ' . $x[1] . '="' . substr($x[2], 0, 50) . '"';
        }
    }
}
cek(!$tidak_didukung, 'atribut Alpine kompatibel dengan build CSP', $hasil, implode(' | ', array_slice($tidak_didukung, 0, 3)));

// 4d) Tidak ada x-data memakai pemanggilan atau objek literal (build CSP mewajibkan nama komponen).
$x_data_salah = [];
foreach ($halaman as $f) {
    preg_match_all('~x-data="([^"]*)"~', file_get_contents($f), $m);
    foreach ($m[1] as $nilai) {
        if (!preg_match('~^[A-Za-z_$][\w$]*$~', $nilai)) $x_data_salah[] = str_replace("$root/", '', $f) . " x-data=\"$nilai\"";
    }
}
cek(!$x_data_salah, 'x-data hanya nama komponen terdaftar', $hasil, implode(' | ', $x_data_salah));

// 4e) Setiap nama x-data terdaftar di skrip (Alpine.data) sebelum Alpine berjalan.
$skrip_js = implode("
", array_map('file_get_contents', glob("$root/static/js/*.js") ?: []));
$tanpa_daftar = [];
foreach ($halaman as $f) {
    preg_match_all('~x-data="([A-Za-z_$][\w$]*)"~', file_get_contents($f), $m);
    foreach (array_unique($m[1]) as $nama) {
        if (!str_contains($skrip_js, "Alpine.data('$nama'")) $tanpa_daftar[] = $nama;
    }
}
cek(!$tanpa_daftar, 'setiap x-data terdaftar di Alpine.data', $hasil, implode(', ', $tanpa_daftar));

// 4f) CSP tanpa unsafe-inline untuk style: tidak ada atribut style atau blok <style> di halaman (export Excel dikecualikan).
$pakai_style = [];
foreach ($halaman as $f) {
    if (str_contains($f, 'export_')) continue;
    $isi = file_get_contents($f);
    if (preg_match('~\sstyle\s*=~i', $isi) || stripos($isi, '<style') !== false) {
        $pakai_style[] = str_replace("$root/", '', $f);
    }
}
cek(!$pakai_style, 'tidak ada atribut style atau blok <style> di halaman', $hasil, implode(', ', $pakai_style));

// 4g) Hak akses: setiap berkas di HAK_BERKAS memanggil hak_wajib dengan hak yang sama, dan hak-nya terdaftar.
require_once "$root/config/hak.php";
$hak_salah = [];
foreach (HAK_BERKAS as $berkas => $hak) {
    $isi = @file_get_contents("$root/admin/$berkas");
    if ($isi === false || !str_contains($isi, "hak_wajib(\$db, '$hak')")) $hak_salah[] = $berkas;
    if (!array_key_exists($hak, HAK_DAFTAR)) $hak_salah[] = "hak tidak terdaftar: $hak";
}
cek(!$hak_salah, 'setiap berkas terbatas memanggil hak_wajib dengan hak yang benar', $hasil, implode(', ', $hak_salah));

$excel = file_get_contents("$root/admin/export_excel.php");
cek(!preg_match('/\bpin\b/i', $excel), 'export_excel.php tidak memuat PIN', $hasil);

// 5) Halaman terproteksi redirect ke login saat belum masuk, dan selalu mengirim CSP.
$ambil = function (string $url): array {
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 5]]);
    @file_get_contents($url, false, $ctx);
    $header = $http_response_header ?? [];
    $status = 0;
    $lokasi = '';
    $csp = false;
    foreach ($header as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $x)) $status = (int)$x[1];
        if (stripos($h, 'Location:') === 0) $lokasi = trim(substr($h, 9));
        if (stripos($h, 'Content-Security-Policy:') === 0) $csp = true;
    }
    return ['status' => $status, 'lokasi' => $lokasi, 'csp' => $csp, 'ada_respons' => $header !== []];
};

$terproteksi = [
    'admin/dashboard.php', 'admin/data_pensiunan.php', 'admin/riwayat_absen.php',
    'admin/kelola_dokumen.php', 'admin/audit_log.php', 'admin/kelola_admin.php',
    'users/dashboard.php', 'users/absen.php',
];
$server_hidup = $ambil("$base/users/login.php")['ada_respons'];
cek($server_hidup, 'server Apache menjawab di localhost', $hasil, 'nyalakan Apache dulu');

if ($server_hidup) {
    foreach ($terproteksi as $p) {
        $r = $ambil("$base/$p");
        cek($r['status'] >= 300 && $r['status'] < 400 && str_contains($r['lokasi'], 'login'), "redirect ke login: $p", $hasil, "status {$r['status']}, lokasi '{$r['lokasi']}'");
    }
    foreach (['admin/login.php', 'users/login.php'] as $p) {
        $r = $ambil("$base/$p");
        cek($r['csp'], "CSP dikirim: $p", $hasil);
    }
}

$lulus = 0;
$gagal = 0;
foreach ($hasil as [$ok, $nama]) {
    if ($ok) { $lulus++; echo "PASS  $nama\n"; }
    else     { $gagal++; echo "FAIL  $nama\n"; }
}
echo "\nLulus: $lulus, gagal: $gagal\n";
exit($gagal === 0 ? 0 : 1);
