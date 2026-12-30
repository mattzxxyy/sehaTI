<?php
// Tampilan daftar mahasiswa dan detail akun, termasuk formulir konfirmasi perubahan status aktif atau nonaktif.
if (!defined('SEHATI_PANEL_ADMIN')) { http_response_code(404); exit; }
require_once __DIR__.'/../../config/avatar-mahasiswa.php';
$kembali = adminMahasiswaUrl($kataKunci, $filterAdmin, $halaman);
$statusKelas = static fn(string $status): string => in_array($status, ['aktif','nonaktif','menunggu','ditolak'], true) ? $status : 'lain';
$tanggalAkun = static function ($waktu): string {
    if (!$waktu || !($t = strtotime((string)$waktu))) return '—';
    $bulan=['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    return date('j',$t).' '.$bulan[(int)date('n',$t)-1].' '.date('Y',$t);
};
?>
<section id="halaman-mahasiswa" class="bagian-panel mhs-admin">
<?php
// Mode detail menampilkan satu akun; mode daftar menggunakan hasil pencarian dan filter.
if ($idMahasiswaDetail): ?>
    <a class="daftar-kembali" href="<?= e($kembali) ?>"><?= sehati_h('‹ Kembali ke mahasiswa') ?></a>
    <?php if (!$mahasiswaDetail): ?>
        <div class="daftar-kosong"><strong><?= sehati_h('Akun tidak tersedia') ?></strong><p><?= sehati_h('Akun mahasiswa ini tidak ditemukan.') ?></p></div>
    <?php else: $item = $mahasiswaDetail; ?>
        <section class="mhs-detail" aria-labelledby="judul-detail">
            <div class="mhs-detail-header"><h2 id="judul-detail"><?= sehati_h('Detail mahasiswa') ?></h2><span class="mhs-status mhs-status-<?= $statusKelas($item['status']) ?>"><?= e(sehati_t(adminStatus($item['status']))) ?></span></div>
            <div class="mhs-detail-grid">
                <div class="mhs-data">
                    <div class="daftar-identitas daftar-identitas-besar"><?= sehatiAvatar((int)$item['id'],$item['nama'],'daftar-avatar') ?><div><strong><?= e($item['nama']) ?></strong><span><?= e($item['nim']) ?></span></div></div>
                    <dl class="daftar-rincian"><div><dt><?= sehati_h('Angkatan') ?></dt><dd><?= e($item['angkatan']) ?></dd></div><div><dt><?= sehati_h('KOM') ?></dt><dd><?= e($item['kom']) ?></dd></div><div><dt><?= sehati_h('Tanggal daftar') ?></dt><dd><?= e($tanggalAkun($item['dibuat_pada'])) ?></dd></div></dl>
                </div>
                <div class="mhs-kelola">
                    <h3><?= sehati_h('Akses akun') ?></h3>
                    <?php
                    // Perubahan aktif atau nonaktif hanya ditawarkan pada akun yang sudah melewati pendaftaran.
                    if (in_array($item['status'],['aktif','nonaktif'],true)): $aktif=$item['status']==='aktif'; ?>
                        <p><?= $aktif?sehati_t('Akun dapat digunakan untuk masuk ke sehaTI. Jika dinonaktifkan, mahasiswa kehilangan akses tanpa menghapus data akunnya.'):sehati_t('Akun tidak dapat digunakan untuk masuk. Aktifkan kembali jika mahasiswa sudah diizinkan mengakses sehaTI.') ?></p>
                        <form method="post" action="<?= e($kembali) ?>" class="mhs-form-status">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin']) ?>"><input type="hidden" name="aksi" value="ubah_status_mahasiswa"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="status_baru" value="<?= $aktif?'nonaktif':'aktif' ?>">
                            <div class="mhs-tindakan"><a class="btn btn-outline-secondary" href="<?= e($kembali) ?>"><?= sehati_h('Batal') ?></a><button type="submit" class="btn <?= $aktif?'btn-outline-danger':'btn-primary' ?>"><?= $aktif?sehati_t('Nonaktifkan akun'):sehati_t('Aktifkan akun') ?></button></div>
                        </form>
                    <?php
                    // Akun menunggu ditangani melalui fitur verifikasi pendaftaran, bukan pengaktifan biasa.
                    elseif ($item['status']==='menunggu'): ?>
                        <p><?= sehati_h('Akun belum mendapatkan akses. Verifikasi identitas mahasiswa melalui menu Pendaftaran terlebih dahulu.') ?></p>
                        <a class="btn btn-primary" href="<?= e(adminPendaftaranUrl('',1,(int)$item['id'])) ?>"><?= sehati_h('Tinjau pendaftaran') ?></a>
                    <?php else: ?>
                        <p><?= $item['status']==='ditolak'?sehati_t('Pendaftaran akun ini telah ditolak. Akun tidak dapat digunakan untuk masuk.'):sehati_t('Status akun ini tidak dapat diubah dari halaman ini.') ?></p>
                        <a class="btn btn-outline-secondary" href="<?= e($kembali) ?>"><?= sehati_h('Kembali') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>
<?php else: ?>
    <div class="daftar-kepala"><div><h2><?= sehati_h('Daftar mahasiswa') ?> <span class="daftar-jumlah"><?= number_format((int)$jumlahMahasiswa,0,',','.') ?></span></h2></div></div>
    <form class="mhs-filter" method="get" action="mahasiswa.php" role="search">
        <label class="visually-hidden" for="cari-mahasiswa"><?= sehati_h('Cari nama, NIM, angkatan, atau KOM') ?></label>
        <div class="daftar-kolom-cari"><svg class="daftar-ikon-cari" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5" stroke-linecap="round"/></svg><input class="form-control" id="cari-mahasiswa" type="search" autocomplete="off" name="q" maxlength="80" placeholder="<?= sehati_h('Cari nama, NIM, angkatan atau KOM') ?>" value="<?= e($kataKunci) ?>"><?php if($kataKunci!==''): ?><a class="daftar-hapus-cari" href="<?= e(adminMahasiswaUrl('', $filterAdmin)) ?>" title="<?= sehati_h('Hapus pencarian') ?>" aria-label="<?= sehati_h('Hapus pencarian') ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" stroke-linecap="round"/></svg></a><?php endif; ?></div>
        <label class="visually-hidden" for="status-mahasiswa"><?= sehati_h('Status akun') ?></label><select class="form-select" id="status-mahasiswa" name="status"><option value=""><?= sehati_h('Semua status') ?></option><?php foreach(adminFilters('mahasiswa') as $nilai=>$label): ?><option value="<?= e($nilai) ?>" <?= $filterAdmin===$nilai?'selected':'' ?>><?= e(sehati_t($label)) ?></option><?php endforeach; ?></select>
        <button type="submit" class="btn btn-primary"><?= sehati_h('Cari') ?></button>
    </form>
    <?php if ($kataKunci!=='' || $filterAdmin!==''): ?><div class="mhs-hasil"><p class="daftar-hasil" role="status"><?= number_format((int)$totalData,0,',','.') ?> <?= sehati_h('hasil') ?><?= $kataKunci!==''?' untuk “'.e($kataKunci).'”':'' ?><?= $filterAdmin!==''?' · '.e(adminStatus($filterAdmin)):'' ?></p><a class="daftar-tautan" href="mahasiswa.php"><?= sehati_h('Reset filter') ?></a></div><?php endif; ?>
    <?php if ($pengguna): ?>
        <div class="daftar-tabel mhs-tabel">
            <div class="mhs-baris mhs-label" aria-hidden="true"><span><?= sehati_h('Mahasiswa') ?></span><span><?= sehati_h('Angkatan / KOM') ?></span><span><?= sehati_h('Status akun') ?></span><span class="mhs-label-aksi"><?= sehati_h('Tindakan') ?></span></div>
            <ul class="daftar-list" aria-label="<?= sehati_h('Daftar akun mahasiswa') ?>">
                <?php
                // Baris daftar berisi identitas, angkatan, KOM, status, dan tautan detail akun.
                foreach($pengguna as $item): ?>
                <li class="mhs-baris">
                    <div class="daftar-identitas"><?= sehatiAvatar((int)$item['id'],$item['nama'],'daftar-avatar') ?><div><strong><?= e($item['nama']) ?></strong><span><?= e($item['nim']) ?></span></div></div>
                    <div class="daftar-akademik"><span><?= e($item['angkatan']) ?> / <?= e($item['kom']) ?></span></div>
                    <div class="mhs-status-wrap"><span class="mhs-status mhs-status-<?= $statusKelas($item['status']) ?>"><?= e(sehati_t(adminStatus($item['status']))) ?></span></div>
                    <a class="btn btn-outline-primary mhs-tombol" href="<?= e(adminMahasiswaUrl($kataKunci,$filterAdmin,$halaman,(int)$item['id'])) ?>" aria-label="<?= sehati_h('Kelola akun') ?> <?= e($item['nama']) ?>"><?= sehati_h('Kelola') ?> </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php adminPagination($halamanAdmin,$halaman,$jumlahHalaman,$totalData,$kataKunci,$filterAdmin); ?>
    <?php else: ?><div class="daftar-kosong"><strong><?= $kataKunci!==''||$filterAdmin!==''?sehati_t('Tidak ada akun yang cocok'):sehati_t('Belum ada akun mahasiswa') ?></strong><p><?= $kataKunci!==''||$filterAdmin!==''?sehati_t('Coba ubah kata kunci atau status akun.'):sehati_t('Akun yang terdaftar akan muncul di sini.') ?></p><?php if($kataKunci!==''||$filterAdmin!==''): ?><a class="daftar-tautan" href="mahasiswa.php"><?= sehati_h('Lihat semua mahasiswa') ?></a><?php endif; ?></div><?php endif; ?>
<?php endif; ?>
</section>
