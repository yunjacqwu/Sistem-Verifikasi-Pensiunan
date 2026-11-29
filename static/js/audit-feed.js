// file: static/js/audit-feed.js
// Kartu riwayat audit untuk Alpine (build CSP): logika ada di komponen, bukan di atribut.
document.addEventListener('alpine:init', () => {
    Alpine.data('auditItem', () => ({
        open: false,
        toggle() {
            this.open = !this.open;
        },
        get putarIkon() {
            return this.open ? 'rotate-180' : '';
        },
    }));
});
