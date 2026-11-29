function riwayatApp() {
    const DATA_AWAL = JSON.parse(document.getElementById('data-awal').textContent);
    return {
        modalFoto:    false,
        modalTolak:   false,
        fotoId:       '',
        fotoSrc:      '',
        fotoNama:     '',
        fotoTgl:      '',
        fotoJam:      '',
        fotoLoading:  false,
        tolakId:      '',
        tolakNpk:     '',
        catatanFinal: '',
        customCatatan: false,
        riwayatDetail: DATA_AWAL.riwayatDetail,
        tahunRangeDetail: DATA_AWAL.tahunRangeDetail,
        modalDetailLapor: false,
        detailNpk:        '',
        detailNama:       '',

        bukaDetailLapor(npk, nama) {
            this.detailNpk  = npk;
            this.detailNama = nama;
            this.modalDetailLapor = true;
        },

        bukaFoto(id, nama, tgl, jam) {
            this.fotoId      = id;
            this.fotoNama    = nama;
            this.fotoTgl     = tgl;
            this.fotoJam     = jam;
            this.fotoSrc     = '';
            this.fotoLoading = true;
            this.modalFoto   = true;

            // Load foto via fetch ke endpoint dekripsi
            fetch('lihat_foto_lapor.php?id=' + id)
                .then(r => r.blob())
                .then(blob => {
                    this.fotoSrc     = URL.createObjectURL(blob);
                    this.fotoLoading = false;
                })
                .catch(() => {
                    this.fotoLoading = false;
                    this.fotoSrc     = '';
                });
        },

        bukaTolak(id, npk) {
            this.tolakId      = id;
            this.tolakNpk     = npk;
            this.catatanFinal = '';
            this.customCatatan = false;
            this.modalTolak   = true;
        },

        tutupDetail() { this.modalDetailLapor = false; },
        tutupFoto() { this.modalFoto = false; },
        tutupTolak() { this.modalTolak = false; },
        klikFoto(e) {
            const d = e.currentTarget.dataset;
            this.bukaFoto(d.id, d.nama, d.tgl, d.jam);
        },
        klikFotoDetail(e) {
            const d = e.currentTarget.dataset;
            this.bukaFoto(d.id, this.detailNpk + ' / ' + this.detailNama, d.q + ' / ' + d.tahun, d.jam);
        },
        klikDetailLapor(e) {
            const d = e.currentTarget.dataset;
            this.bukaDetailLapor(d.npk, d.nama);
        },
        klikTolak(e) {
            const d = e.currentTarget.dataset;
            this.bukaTolak(d.id, d.npk);
        },
        pilihAlasan(e) {
            this.catatanFinal = e.target.value;
            this.customCatatan = false;
        },
        pilihAlasanSendiri() {
            this.customCatatan = true;
            this.catatanFinal = '';
        },
        get rincianDetail() {
            const data = this.riwayatDetail[this.detailNpk] || {};
            const labelKuartal = { Q1: 'Jan–Mar', Q2: 'Apr–Jun', Q3: 'Jul–Sep', Q4: 'Okt–Des' };
            return this.tahunRangeDetail.map((tahun) => ({
                tahun,
                kuartal: ['Q1', 'Q2', 'Q3', 'Q4'].map((q) => {
                    const d = (data[tahun] || {})[q];
                    return {
                        q,
                        label: labelKuartal[q],
                        ada: !!d,
                        kosong: !d,
                        disetujui: !!d && d.status === 'Disetujui',
                        menunggu: !!d && d.status === 'Menunggu Verifikasi',
                        ditolak: !!d && d.status === 'Ditolak',
                        id: d ? d.id : '',
                        tanggal: d ? d.tanggal : '',
                        jam: d ? d.jam : '',
                    };
                }),
            }));
        },
        get fotoSelesai() { return !this.fotoLoading; },
        get tautanFoto() { return 'lihat_foto_lapor.php?id=' + this.fotoId + '&mode=download'; },
        get catatanKosong() { return !this.catatanFinal; },
        get kelasKirimTolak() {
            return this.catatanFinal
                ? 'bg-red-600 hover:bg-red-700 text-white'
                : 'bg-slate-300 text-slate-700 cursor-not-allowed';
        },
    }
}

document.addEventListener('alpine:init', () => {
    Alpine.data('riwayatApp', riwayatApp);
});
