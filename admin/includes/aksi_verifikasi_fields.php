<?php
// file: admin/includes/aksi_verifikasi_fields.php
// Kolom alasan, password, dan kode 2FA milik admin yang bertindak. Dipakai bersama oleh tindakan super admin.
?>
<div>
    <label class="block text-sm font-semibold text-slate-700 mb-1">Alasan</label>
    <input type="text" name="alasan" required minlength="5" maxlength="200" placeholder="Contoh: HP hilang, sudah diverifikasi langsung"
           class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
</div>
<div class="grid grid-cols-2 gap-3">
    <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1">Password Anda</label>
        <input type="password" name="password" required autocomplete="current-password"
               class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
    </div>
    <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1">Kode 2FA Anda</label>
        <input type="text" name="kode" required autocomplete="one-time-code" inputmode="text"
               class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm font-mono">
    </div>
</div>
