// file: tests/browser/admin_test.js
// Tes browser untuk panel admin: login (password dan kode 2FA diketik sendiri di terminal),
// tiap halaman admin tanpa error JavaScript atau pelanggaran CSP, tombol Reset PIN bisa diklik,
// dan modal logout terbuka. Tidak mengubah data: tombol Reset PIN hanya membuka konfirmasi.
//
// Jalankan (Apache menyala):
//   cd /d C:\xampp\htdocs\absensi_pensiunan_dev\tests\browser
//   node admin_test.js

const puppeteer = require('puppeteer-core');
const readline = require('readline');

const BASE = process.env.BASE_URL || 'http://localhost/absensi_pensiunan_dev';
const BROWSER = process.env.BROWSER_PATH || 'C:\\Program Files\\BraveSoftware\\Brave-Browser\\Application\\brave.exe';

const HALAMAN = [
    'admin/dashboard.php',
    'admin/data_pensiunan.php',
    'admin/riwayat_absen.php',
    'admin/kelola_dokumen.php',
    'admin/audit_log.php',
    'admin/kelola_admin.php',
    'admin/import_pensiunan.php',
    'admin/monitoring_lapor.php',
];

const hasil = [];
function cek(ok, nama, detail = '') {
    hasil.push([ok, ok ? nama : `${nama}${detail ? ` (${detail})` : ''}`]);
}

const rl = readline.createInterface({ input: process.stdin, output: process.stdout, terminal: true });
let sembunyi = false;
rl._writeToOutput = function (s) {
    rl.output.write(sembunyi && s ? '*'.repeat(s.length) : s);
};
function tanya(pertanyaan, rahasia = false) {
    return new Promise((resolve) => {
        rl.output.write(pertanyaan);
        sembunyi = rahasia;
        rl.question('', (jawab) => {
            sembunyi = false;
            rl.output.write('\n');
            resolve(jawab);
        });
    });
}

function pasangPengamat(page, catatan, nama) {
    page.on('pageerror', (e) => catatan.push(`[${nama}] error halaman: ${e.message}`));
    page.on('console', (m) => {
        if (m.type() === 'error') catatan.push(`[${nama}] console: ${m.text()}`);
    });
}

(async () => {
    const browser = await puppeteer.launch({
        executablePath: BROWSER,
        headless: true,
        defaultViewport: { width: 1280, height: 800 },
    });

    try {
        const page = await browser.newPage();
        const catatan = [];
        pasangPengamat(page, catatan, 'login');

        // 1) Halaman login tampil tanpa error.
        await page.goto(`${BASE}/admin/login.php`, { waitUntil: 'networkidle0' });
        cek(catatan.length === 0, 'halaman login admin tanpa error', catatan.join(' | '));

        // 2) Login: username dan password diketik di terminal, bukan disimpan di sini.
        const username = await tanya('Username admin: ');
        const password = await tanya('Password admin (tidak tampil): ', true);
        await page.type('input[name="username"]', username);
        await page.type('input[name="password"]', password);
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('form button[type="submit"]')]);

        const masukKeKode = page.url().includes('verifikasi_2fa.php');
        cek(masukKeKode, 'password benar, diarahkan ke kode 2FA', `url: ${page.url()}`);
        if (!masukKeKode) {
            console.log('Login tidak lanjut ke kode 2FA. Periksa username, password, atau batas percobaan login (10 menit).');
            throw new Error('berhenti');
        }

        // 3) Kode 2FA diketik di terminal.
        const kode = await tanya('Kode 6 digit dari aplikasi: ');
        await page.type('input[name="kode"]', kode);
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('form button[type="submit"]')]);
        cek(page.url().includes('dashboard.php'), 'kode 2FA diterima, masuk dashboard', `url: ${page.url()}`);
        if (!page.url().includes('dashboard.php')) throw new Error('berhenti');

        // 4) Setiap halaman admin tanpa error JavaScript dan tanpa pelanggaran CSP.
        for (const p of HALAMAN) {
            const halaman = await browser.newPage();
            const catatanHalaman = [];
            pasangPengamat(halaman, catatanHalaman, p);
            await halaman.goto(`${BASE}/${p}`, { waitUntil: 'networkidle0' });
            const csp = catatanHalaman.filter((c) => /Content Security Policy|Refused to/i.test(c));
            cek(catatanHalaman.length === 0, `tanpa error: ${p}`, catatanHalaman.join(' | '));
            cek(csp.length === 0, `tanpa pelanggaran CSP: ${p}`, csp.join(' | '));

            // Halaman dengan Alpine harus punya Alpine yang berjalan.
            const pakaiAlpine = await halaman.evaluate(() => !!document.querySelector('[x-data]'));
            if (pakaiAlpine) {
                const alpineJalan = await halaman.evaluate(() => typeof window.Alpine !== 'undefined');
                cek(alpineJalan, `Alpine berjalan: ${p}`);
            }
            await halaman.close();
        }

        // 5) Tombol Reset PIN (bug sebelumnya): klik tidak boleh error.
        const pageData = await browser.newPage();
        const catatanData = [];
        pasangPengamat(pageData, catatanData, 'data_pensiunan');
        await pageData.goto(`${BASE}/admin/data_pensiunan.php`, { waitUntil: 'networkidle0' });
        const tombolReset = await pageData.$('button[title="Reset PIN"]');
        if (tombolReset) {
            await tombolReset.click();
            await new Promise((r) => setTimeout(r, 500));
            const salah = catatanData.filter((c) => /is not defined|Alpine Expression Error/i.test(c));
            cek(salah.length === 0, 'tombol Reset PIN bisa diklik tanpa error', salah.join(' | '));
        } else {
            console.log('Lewati tes Reset PIN: belum ada data pensiunan di halaman.');
        }
        await pageData.close();

        // 6) Tombol logout di sidebar membuka modal.
        const pageDashboard = await browser.newPage();
        await pageDashboard.goto(`${BASE}/admin/dashboard.php`, { waitUntil: 'networkidle0' });
        const tombolLogout = await pageDashboard.$('button[data-modal-buka="modal-logout-admin"]');
        if (tombolLogout) {
            await tombolLogout.click();
            await new Promise((r) => setTimeout(r, 300));
            const terbuka = await pageDashboard.evaluate(() => {
                const m = document.getElementById('modal-logout-admin');
                return !!m && getComputedStyle(m).display !== 'none';
            });
            cek(terbuka, 'modal logout terbuka dari sidebar');
        } else {
            cek(false, 'tombol logout sidebar ditemukan');
        }
        await pageDashboard.close();
    } catch (e) {
        if (e.message !== 'berhenti') cek(false, 'tes berjalan sampai selesai', e.message);
    } finally {
        await browser.close();
        rl.close();
    }

    const lulus = hasil.filter(([ok]) => ok).length;
    const gagal = hasil.length - lulus;
    for (const [ok, nama] of hasil) console.log(`${ok ? 'PASS' : 'FAIL'}  ${nama}`);
    console.log(`\nLulus: ${lulus}, gagal: ${gagal}`);
    process.exit(gagal === 0 ? 0 : 1);
})();
