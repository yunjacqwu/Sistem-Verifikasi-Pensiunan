function dokumenApp() {
    return {
        modalDok:     false,
        modalTolak:   false,
        dokId:        '',
        dokSrc:       '',
        dokPdf:       false,
        dokNama:      '',
        dokJenis:     '',
        dokLoading:   false,
        tolakId:      '',
        tolakNpk:     '',
        catatanFinal: '',
        customCatatan: false,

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
                .catch(() => {
                    this.dokLoading = false;
                });
        },

        bukaTolak(id, npk) {
            this.tolakId      = id;
            this.tolakNpk     = npk;
            this.catatanFinal = '';
            this.customCatatan = false;
            this.modalTolak   = true;
        },

        tutupDok() { this.modalDok = false; },
        tutupTolak() { this.modalTolak = false; },
        klikDokumen(e) {
            const d = e.currentTarget.dataset;
            this.bukaDokumen(d.id, d.nama, d.jenis);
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
        get judulDok() { return this.dokNama + ' — ' + this.dokJenis; },
        get tautanUnduh() { return 'lihat_dokumen.php?id=' + this.dokId + '&mode=download'; },
        get tampilGambarDok() { return !this.dokLoading && !!this.dokSrc; },
        get tampilPdfDok() { return !this.dokLoading && !!this.dokPdf; },
        get catatanKosong() { return !this.catatanFinal; },
        get kelasKirimTolak() {
            return this.catatanFinal
                ? 'bg-red-600 hover:bg-red-700 text-white'
                : 'bg-slate-300 text-slate-700 cursor-not-allowed';
        },
    }
}

document.addEventListener('alpine:init', () => {
    Alpine.data('dokumenApp', dokumenApp);
});
