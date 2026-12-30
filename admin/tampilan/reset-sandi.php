<?php
// Tampilan verifikasi identitas dan hasil reset. Kata sandi sementara ditampilkan pada respons keberhasilan, bukan sebagai riwayat.
if(!defined('SEHATI_PANEL_ADMIN')){http_response_code(404);exit;}
require_once __DIR__.'/../../config/avatar-mahasiswa.php';
$kembaliReset=adminBantuanUrl($kataKunci,$filterAdmin,$halaman,(int)$id);
?>
<section class="bagian-panel bantuan-admin" id="halaman-reset-bantuan">
<a class="daftar-kembali" href="<?= e($kembaliReset) ?>">‹ Kembali ke detail permintaan</a>
<?php if($pesan!==''): ?><div class="alert alert-danger" role="alert"><?= aman($pesan) ?></div><?php endif; ?>
<?php
// Hasil sukses menampilkan sandi sementara pada respons saat ini; jika belum berhasil, tampilan memakai data laporan.
if($sandiSementara!==null): ?>
<div class="mhs-detail bantuan-hasil-reset"><h2>Kata sandi sementara berhasil dibuat</h2><p>Mahasiswa wajib membuat kata sandi baru setelah masuk.</p><label class="form-label" for="sandi-sementara">Kata sandi sementara (hanya tampil sekali)</label><input id="sandi-sementara" class="form-control" type="text" readonly value="<?= aman($sandiSementara) ?>" autocomplete="off" spellcheck="false"><p>Sampaikan secara pribadi hanya kepada mahasiswa yang identitasnya telah diverifikasi.</p><a class="btn btn-primary" href="<?= e($kembaliReset) ?>">Selesai</a></div>
<?php elseif(!$detail): ?><div class="daftar-kosong"><strong>Permintaan tidak dapat diproses</strong><p>Permintaan mungkin tidak tersedia, kata sandi sudah diatur ulang, atau akun tidak aktif.</p><a class="daftar-tautan" href="<?= e($kembaliReset) ?>">Kembali</a></div>
<?php else: ?><div class="mhs-detail"><h2>Verifikasi identitas mahasiswa</h2><div class="mhs-detail-grid"><div class="mhs-data"><div class="daftar-identitas daftar-identitas-besar"><?= sehatiAvatar((int)$detail['mahasiswa_id'],$detail['nama'],'daftar-avatar') ?><div><strong><?= aman($detail['nama']) ?></strong><span><?= aman($detail['nim']) ?></span></div></div><dl class="daftar-rincian"><div><dt>Nomor WhatsApp yang diajukan</dt><dd><?= aman($detail['nomor_wa']) ?></dd></div></dl></div><div class="mhs-kelola"><h3>Konfirmasi keamanan</h3><p>Verifikasi melalui data resmi mahasiswa, bukan hanya nomor WhatsApp dalam laporan. Setelah diatur ulang, kata sandi lama tidak dapat digunakan lagi.</p><form method="post"><input type="hidden" name="id" value="<?= (int)$detail['id'] ?>"><input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_reset_admin']) ?>"><label class="daftar-verifikasi"><input type="checkbox" name="verifikasi" value="1" required><span>Saya telah memverifikasi identitas mahasiswa melalui sumber tepercaya.</span></label><div class="mhs-tindakan"><a class="btn btn-outline-secondary" href="<?= e($kembaliReset) ?>">Batal</a><button type="submit" class="btn btn-primary">Buat kata sandi sementara</button></div></form></div></div></div><?php endif; ?>
</section>
