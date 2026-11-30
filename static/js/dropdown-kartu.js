// file: static/js/dropdown-kartu.js
// Dropdown kartu di Kelola Admin dengan animasi buka-tutup seperti riwayat audit. Komponen untuk build CSP Alpine.
document.addEventListener('alpine:init', () => {
    Alpine.data('dropdownKartu', () => ({
        open: false,
        toggle() {
            this.open = !this.open;
        },
        get putarIkon() {
            return this.open ? 'rotate-180' : '';
        },
    }));
});
