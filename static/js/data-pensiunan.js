function pensiunanApp() {
    const DATA_AWAL = JSON.parse(document.getElementById('data-awal').textContent);
    return {
        modalDetail:  false,
        modalReset:   false,
        modalNonaktif: false,
        modalTambah:  false,
        tab:          'identitas',
        editMode:     false,
        aktif:        {},
        resetNpk:     '',
        resetPinHasil: '',
        resetPinError: '',
        resetPinLoading: false,
        nonaktifNpk:  '',
        nonaktifStatus: '',
        riwayatLapor: DATA_AWAL.riwayatLapor,
        tahunRange: DATA_AWAL.tahunRange,
        dokumenMap: DATA_AWAL.dokumenMap,
        modalDok:   false,
        dokId:      '',
        dokSrc:     '',
        dokPdf:     false,
        dokNama:    '',
        dokJenis:   '',
        dokLoading: false,
        modalAlihStatus: false,
        alihNpk:         '',
        alihNama:        '',
        alihJenisPenerima: '',
        alihValidasiUmur:  '',

        bukaAlihStatus(npk, nama) {
            this.alihNpk             = npk;
            this.alihNama            = nama;
            this.alihJenisPenerima   = '';
            this.alihValidasiUmur    = '';
            this.modalAlihStatus     = true;
        },

        hitungUmur(tgl_lahir) {
            if (!tgl_lahir) return;
            const today = new Date();
            const lahir = new Date(tgl_lahir);
            const umur  = today.getFullYear() - lahir.getFullYear()
                        - (today < new Date(today.getFullYear(), lahir.getMonth(), lahir.getDate()) ? 1 : 0);

            if (this.alihJenisPenerima === 'Anak' && umur >= 25) {
                this.alihValidasiUmur = 'Penerima anak tidak memenuhi syarat (usia ' + umur + ' tahun ≥ 25 tahun).';
            } else {
                this.alihValidasiUmur = '';
            }
        },

        bukaDokumen(id, nama, jenis) {
            this.dokId      = id;
            this.dokNama    = nama;
            this.dokJenis   = jenis;
            this.dokSrc     = '';
            this.dokPdf     = false;
            this.dokLoading = true;
            this.modalDok   = true;

            fetch('lihat_dokumen.php?id=' + id)
                .then(r => {
                    const ct = r.headers.get('Content-Type') || '';
                    if (ct.includes('pdf')) {
                        this.dokPdf     = true;
                        this.dokLoading = false;
                        return null;
                    }
                    return r.blob();
                })
                .then(blob => {
                    if (blob) {
                        this.dokSrc     = URL.createObjectURL(blob);
                        this.dokLoading = false;
                    }
                })
                .catch(() => { this.dokLoading = false; });
        },

        async bukaDetail(npk) {
            try {
                const r = await fetch('lihat_profil.php?npk=' + encodeURIComponent(npk));
                if (!r.ok) throw new Error('HTTP ' + r.status);
                this.aktif       = await r.json();
                this.aktif.nama_penerima_asli = this.aktif.nama_asli_plain || '';
                this.siapkanTampil();
                this.tab         = 'identitas';
                this.editMode    = false;
                this.modalDetail = true;
            } catch (e) {
                alert('Data profil tidak bisa dibuka. Coba lagi.');
            }
        },
        async resetPinKirim(e) {
            const form = e.target;
            this.resetPinLoading = true;
            this.resetPinError = '';
            try {
                const r = await fetch('proses_reset_pin.php', {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { 'Accept': 'application/json' },
                });
                const data = await r.json().catch(() => null);
                if (!r.ok || !data || !data.pin) {
                    throw new Error((data && data.error) || 'Gagal reset PIN. Coba lagi.');
                }
                this.resetPinHasil = data.pin;
            } catch (e) {
                this.resetPinError = e.message;
            } finally {
                this.resetPinLoading = false;
            }
        },

        bukaResetPin(npk) {
            this.resetNpk = npk;
            this.resetPinHasil = '';
            this.resetPinError = '';
            this.modalReset = true;
        },
        bukaNonaktif(npk, status) {
            this.nonaktifNpk    = npk;
            this.nonaktifStatus = status;
            this.modalNonaktif  = true;
        },

        siapkanTampil() {
            const kunci = ['nama_plain', 'nik_plain', 'tmpt_lhr_plain', 'tgl_lhr_fmt', 'jk_label', 'telp_plain',
                'telp2_plain', 'alamat_plain', 'nama_penerima_asli', 'tgl_msk_fmt', 'tgl_psn_fmt', 'jns_mnft'];
            for (const k of kunci) {
                this.aktif[k + '_t'] = this.aktif[k] || '—';
            }
        },
        atur(e) {
            const d = e.currentTarget.dataset;
            this[d.kolom] = d.nilai === 'true' ? true : d.nilai === 'false' ? false : d.nilai;
        },
        klikDetail(e) { this.bukaDetail(e.currentTarget.dataset.npk); },
        klikResetPin(e) { this.bukaResetPin(e.currentTarget.dataset.npk); },
        klikNonaktif(e) {
            const d = e.currentTarget.dataset;
            this.bukaNonaktif(d.npk, d.status);
        },
        klikAlihStatus() { this.bukaAlihStatus(this.aktif.npk, this.aktif.nama_plain); },
        klikDokumen(e) {
            const d = e.currentTarget.dataset;
            this.bukaDokumen(d.id, this.aktif.nama_plain, d.jenis);
        },
        toggleEdit() { this.editMode = !this.editMode; },
        hitungUmurDariInput(e) { this.hitungUmur(e.target.value); },
        tutupDetail() { this.modalDetail = false; this.editMode = false; },
        tutupDok() { this.modalDok = false; },
        tutupAlih() { this.modalAlihStatus = false; },
        tutupNonaktif() { this.modalNonaktif = false; },
        tutupTambah() { this.modalTambah = false; },
        tutupReset() {
            this.modalReset = false;
            this.resetPinHasil = '';
            this.resetPinError = '';
        },

        get teksNpkDetail() { return 'NPK: ' + (this.aktif.npk || ''); },
        get tabIdentitas() { return this.tab === 'identitas'; },
        get tabBerkas() { return this.tab === 'berkas'; },
        get tabRiwayat() { return this.tab === 'riwayat'; },
        get tabBukanIdentitas() { return this.tab !== 'identitas'; },
        get kelasTabIdentitas() { return this.tab === 'identitas' ? 'border-blue-600 text-blue-600 font-bold' : 'border-transparent text-slate-500'; },
        get kelasTabBerkas() { return this.tab === 'berkas' ? 'border-blue-600 text-blue-600 font-bold' : 'border-transparent text-slate-500'; },
        get kelasTabRiwayat() { return this.tab === 'riwayat' ? 'border-blue-600 text-blue-600 font-bold' : 'border-transparent text-slate-500'; },
        get bukanEdit() { return !this.editMode; },
        get kelasTombolEdit() { return this.editMode ? 'bg-amber-500 hover:bg-amber-600' : 'bg-slate-600 hover:bg-slate-700'; },
        get teksTombolEdit() { return this.editMode ? 'Batal Edit' : 'Edit Data'; },
        get terpilihLaki() { return this.aktif.jk === 'L'; },
        get terpilihPerempuan() { return this.aktif.jk === 'P'; },
        get terpilihAktif() { return this.aktif.status === 'Aktif'; },
        get terpilihTidakAktif() { return this.aktif.status === 'Tidak Aktif'; },
        get adaPenerimaAsli() { return !!this.aktif.jns_penerima && this.aktif.jns_penerima !== 'Pensiunan Asli'; },
        get daftarDokumen() {
            const dokumen = this.dokumenMap[this.aktif.npk] || {};
            return ['KTP', 'KK'].map((jenis) => {
                const doc = dokumen[jenis];
                const status = doc ? doc.status : '';
                return {
                    jenis,
                    nama: jenis === 'KTP' ? 'Kartu Tanda Penduduk' : 'Kartu Keluarga',
                    ada: !!doc,
                    kosong: !doc,
                    id: doc ? doc.id : '',
                    status,
                    kelasStatus: status === 'Disetujui' ? 'bg-emerald-100 text-emerald-700'
                        : status === 'Ditolak' ? 'bg-red-100 text-red-700'
                        : status === 'Menunggu Verifikasi' ? 'bg-amber-100 text-amber-800' : '',
                };
            });
        },
        get rincianRiwayat() {
            const laporan = this.riwayatLapor[this.aktif.npk] || {};
            const labelKuartal = { Q1: 'Jan–Mar', Q2: 'Apr–Jun', Q3: 'Jul–Sep', Q4: 'Okt–Des' };
            return this.tahunRange.map((tahun) => {
                const tahunIni = laporan[tahun] || {};
                return {
                    tahun,
                    jumlah: Object.keys(tahunIni).length,
                    kuartal: ['Q1', 'Q2', 'Q3', 'Q4'].map((q) => {
                        const st = tahunIni[q];
                        return {
                            q,
                            label: labelKuartal[q],
                            disetujui: st === 'Disetujui',
                            menunggu: st === 'Menunggu Verifikasi',
                            ditolak: st === 'Ditolak',
                            kosong: !st,
                        };
                    }),
                };
            });
        },
        get judulDok() { return this.dokNama + ' — ' + this.dokJenis; },
        get tampilGambarDok() { return !this.dokLoading && !!this.dokSrc; },
        get tampilPdfDok() { return !this.dokLoading && !!this.dokPdf; },
        get tautanDok() { return 'lihat_dokumen.php?id=' + this.dokId + '&mode=download'; },
        get formResetTampil() { return !this.resetPinHasil; },
        get teksTombolReset() { return this.resetPinLoading ? 'Memproses...' : 'Konfirmasi Reset'; },
        get teksNpkAlih() { return 'NPK: ' + this.alihNpk + ' — ' + this.alihNama; },
        get alihTidakValid() { return !this.alihJenisPenerima || !!this.alihValidasiUmur; },
        get kelasTombolAlih() {
            return this.alihTidakValid
                ? 'bg-slate-300 text-slate-700 cursor-not-allowed'
                : 'bg-amber-500 hover:bg-amber-600 text-white';
        },
        get judulNonaktif() { return this.nonaktifStatus === 'Aktif' ? 'Nonaktifkan Pensiunan?' : 'Aktifkan Kembali?'; },
        get pesanNonaktif() {
            return this.nonaktifStatus === 'Aktif'
                ? 'Pensiunan tidak dapat login setelah dinonaktifkan.'
                : 'Pensiunan dapat login kembali setelah diaktifkan.';
        },
        get kelasTombolNonaktif() {
            return this.nonaktifStatus === 'Aktif' ? 'bg-red-600 hover:bg-red-700' : 'bg-emerald-600 hover:bg-emerald-700';
        },
        get teksTombolNonaktif() { return this.nonaktifStatus === 'Aktif' ? 'Nonaktifkan' : 'Aktifkan Kembali'; },
    }
}

document.addEventListener('alpine:init', () => {
    Alpine.data('pensiunanApp', pensiunanApp);
});
