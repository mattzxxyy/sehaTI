<?php
// Tampilan identitas administrator dan formulir penggantian kata sandi. Verifikasi dilakukan oleh pengendali admin.
if (!defined('SEHATI_PANEL_ADMIN')) { http_response_code(404); exit; }
$ubahSandiAdmin=($_GET['ubah']??null)==='sandi';
require_once __DIR__.'/../../config/avatar-mahasiswa.php';
?>
<div class="admin-settings bagian-panel pengaturan-admin" id="halaman-pengaturan">
<?php
// Mode ubah sandi menampilkan editor; halaman biasa menampilkan identitas dan pintasan keamanan.
if ($ubahSandiAdmin): ?>
    <a class="daftar-kembali" href="pengaturan.php">‹ Kembali ke pengaturan</a>
    <section class="pengaturan-editor" aria-labelledby="judul-sandi-admin">
        <h2 id="judul-sandi-admin">Ubah kata sandi</h2><p class="pengaturan-petunjuk">Masukkan kata sandi saat ini untuk memastikan bahwa perubahan dilakukan oleh pemilik akun.</p>
        <form method="post" action="pengaturan.php?ubah=sandi" class="pengaturan-form">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin']) ?>"><input type="hidden" name="aksi" value="ubah_sandi_admin">
            <input class="visually-hidden" name="username" value="<?= e($_SESSION['admin_username']??'') ?>" autocomplete="username" tabindex="-1" aria-hidden="true" readonly>
            <?php
            // Ketiga kolom sandi memakai struktur label dan kontrol visibilitas yang sama.
            foreach (['sandi_lama'=>'Kata sandi saat ini','sandi_baru'=>'Kata sandi baru','konfirmasi'=>'Ulangi kata sandi baru'] as $key=>$label): ?>
                <div class="pengaturan-field"><label for="<?= $key ?>"><?= $label ?></label><div class="pengaturan-sandi"><input class="form-control" type="password" name="<?= $key ?>" id="<?= $key ?>" autocomplete="<?= $key==='sandi_lama'?'current-password':'new-password' ?>" <?= $key==='sandi_baru'?'aria-describedby="aturan-sandi"':'' ?> required><button class="btn" type="button" data-tampil-sandi="<?= $key ?>" aria-controls="<?= $key ?>" aria-pressed="false">Tampilkan</button></div><?php if($key==='sandi_baru'): ?><small id="aturan-sandi">Gunakan minimal 12 karakter yang sulit ditebak dan berbeda dari kata sandi sebelumnya.</small><?php endif; ?></div>
            <?php endforeach; ?>
            <div class="pengaturan-info"><svg class="ikon-menu" aria-hidden="true"><use href="../assets/ikon/mahasiswa.svg#pengaturan"></use></svg><p>Setelah kata sandi berhasil diubah, kamu perlu masuk kembali. Sesi akun di perangkat lain juga akan berakhir saat digunakan kembali.</p></div>
            <div class="pengaturan-actions"><a class="btn btn-outline-secondary" href="pengaturan.php">Batal</a><button class="btn btn-primary" type="submit">Simpan kata sandi</button></div>
        </form>
    </section>
<?php else: ?>
    <section aria-labelledby="profil-admin"><h2 id="profil-admin">Profil</h2>
        <div class="pengaturan-profil"><?= sehatiAvatar((int)($_SESSION['admin_id']??0),'Admin sehaTI','daftar-avatar pengaturan-avatar') ?><div><strong>Admin sehaTI</strong><span>Administrator</span></div></div>
        <dl class="pengaturan-data"><div><dt>Nama pengguna</dt><dd><?= e($_SESSION['admin_username']??'Administrator') ?></dd></div><div><dt>Hak akses</dt><dd>Administrator</dd></div></dl>
    </section>
    <section aria-labelledby="keamanan-admin"><h2 id="keamanan-admin">Keamanan akun</h2>
        <div class="pengaturan-keamanan"><div><h3>Kata sandi</h3><p>Gunakan kata sandi yang unik untuk menjaga keamanan akun admin.</p></div><a class="btn btn-outline-primary" href="pengaturan.php?ubah=sandi">Ubah kata sandi </a></div>
    </section>
<?php endif; ?>
</div>
