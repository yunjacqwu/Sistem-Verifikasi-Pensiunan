// file: static/js/hak-akses.js
// Panel hak akses admin: pilih admin di kiri, atur tiap hak Ya/Tidak di kanan. Komponen untuk build CSP Alpine.
// Hak anak (Verifikasi) hanya bisa diatur kalau hak induknya Ya.
document.addEventListener('alpine:init', () => {
    Alpine.data('hakAkses', () => {
        const data = JSON.parse(document.getElementById('data-hak').textContent);
        return {
            admins: data.admins,
            daftar: data.daftar,
            terpilihId: data.admins.length ? data.admins[0].id : 0,
            hakTerpilih: data.admins.length ? [...data.admins[0].hak] : [],

            pilih(e) {
                const id = Number(e.currentTarget.dataset.id);
                const admin = this.admins.find((a) => a.id === id);
                this.terpilihId = id;
                this.hakTerpilih = admin ? [...admin.hak] : [];
            },
            set(e) {
                const d = e.currentTarget.dataset;
                const item = this.daftar.find((h) => h.kunci === d.kunci);
                const ada = this.hakTerpilih.includes(d.kunci);
                if (d.nilai === 'ya' && !ada) {
                    if (item && item.induk && !this.hakTerpilih.includes(item.induk)) {
                        return; // Induk belum Ya.
                    }
                    this.hakTerpilih = [...this.hakTerpilih, d.kunci];
                }
                if (d.nilai === 'tidak' && ada) {
                    // Mematikan induk ikut mematikan anaknya.
                    this.hakTerpilih = this.hakTerpilih.filter((k) => {
                        if (k === d.kunci) return false;
                        const anak = this.daftar.find((h) => h.kunci === k);
                        return !(anak && anak.induk === d.kunci);
                    });
                }
            },
            get daftarAdmin() {
                return this.admins.map((a) => ({
                    id: a.id,
                    username: a.username,
                    nama: a.nama,
                    kelas: a.id === this.terpilihId
                        ? 'bg-blue-600 text-white'
                        : 'text-slate-700 hover:bg-slate-100',
                }));
            },
            get baris() {
                return this.daftar.map((h) => {
                    const ya = this.hakTerpilih.includes(h.kunci);
                    const nonaktif = !!h.induk && !this.hakTerpilih.includes(h.induk);
                    return {
                        kunci: h.kunci,
                        label: h.label,
                        nonaktif,
                        kelasBaris: h.induk ? 'pl-10' : '',
                        kelasYa: ya ? 'bg-emerald-600 text-white' : 'text-slate-500 hover:bg-slate-100',
                        kelasTidak: ya ? 'text-slate-500 hover:bg-slate-100' : 'bg-slate-600 text-white',
                    };
                });
            },
        };
    });
});
