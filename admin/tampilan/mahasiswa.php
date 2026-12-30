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
    <a class="daftar-kembali" href="<?= e($kembali) ?>">‹ Kembali ke mahasiswa</a>
    <?php if (!$mahasiswaDetail): ?>
        <div class="daftar-kosong"><strong>Akun tidak tersedia</strong><p>Akun mahasiswa ini tidak ditemukan.</p></div>
    <?php else: $item = $mahasiswaDetail; ?>
        <section class="mhs-detail" aria-labelledby="judul-detail">
            <div class="mhs-detail-header"><h2 id="judul-detail">Detail mahasiswa</h2><span class="mhs-status mhs-status-<?= $statusKelas($item['status']) ?>"><?= e(adminStatus($item['status'])) ?></span></div>
            <div class="mhs-detail-grid">
                <div class="mhs-data">
                    <div class="daftar-identitas daftar-identitas-besar"><?= sehatiAvatar((int)$item['id'],$item['nama'],'daftar-avatar') ?><div><strong><?= e($item['nama']) ?></strong><span><?= e($item['nim']) ?></span></div></div>
                    <dl class="daftar-rincian"><div><dt>Angkatan</dt><dd><?= e($item['angkatan']) ?></dd></div><div><dt>KOM</dt><dd><?= e($item['kom']) ?></dd></div><div><dt>Tanggal daftar</dt><dd><?= e($tanggalAkun($item['dibuat_pada'])) ?></dd></div></dl>
                </div>
                <div class="mhs-kelola">
                    <h3>Akses akun</h3>
                    <?php
                    // Perubahan aktif atau nonaktif hanya ditawarkan pada akun yang sudah melewati pendaftaran.
                    if (in_array($item['status'],['aktif','nonaktif'],true)): $aktif=$item['status']==='aktif'; ?>
                        <p><?= $aktif?'Akun dapat digunakan untuk masuk ke sehaTI. Jika dinonaktifkan, mahasiswa kehilangan akses tanpa menghapus data akunnya.':'Akun tidak dapat digunakan untuk masuk. Aktifkan kembali jika mahasiswa sudah diizinkan mengakses sehaTI.' ?></p>
                        <form method="post" action="<?= e($kembali) ?>" class="mhs-form-status">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin']) ?>"><input type="hidden" name="aksi" value="ubah_status_mahasiswa"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="status_baru" value="<?= $aktif?'nonaktif':'aktif' ?>">
                            <div class="mhs-tindakan"><a class="btn btn-outline-secondary" href="<?= e($kembali) ?>">Batal</a><button type="submit" class="btn <?= $aktif?'btn-outline-danger':'btn-primary' ?>"><?= $aktif?'Nonaktifkan akun':'Aktifkan akun' ?></button></div>
                        </form>
                    <?php
                    // Akun menunggu ditangani melalui fitur verifikasi pendaftaran, bukan pengaktifan biasa.
                    elseif ($item['status']==='menunggu'): ?>
                        <p>Akun belum mendapatkan akses. Verifikasi identitas mahasiswa melalui menu Pendaftaran terlebih dahulu.</p>
                        <a class="btn btn-primary" href="<?= e(adminPendaftaranUrl('',1,(int)$item['id'])) ?>">Tinjau pendaftaran</a>
                    <?php else: ?>
                        <p><?= $item['status']==='ditolak'?'Pendaftaran akun ini telah ditolak. Akun tidak dapat digunakan untuk masuk.':'Status akun ini tidak dapat diubah dari halaman ini.' ?></p>
                        <a class="btn btn-outline-secondary" href="<?= e($kembali) ?>">Kembali</a>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>
<?php else: ?>
    <div class="daftar-kepala"><div><h2>Daftar mahasiswa <span class="daftar-jumlah"><?= number_format((int)$jumlahMahasiswa,0,',','.') ?></span></h2></div></div>
    <form class="mhs-filter" method="get" action="mahasiswa.php" role="search">
        <label class="visually-hidden" for="cari-mahasiswa">Cari nama, NIM, angkatan, atau KOM</label>
        <div class="daftar-kolom-cari"><svg class="daftar-ikon-cari" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5" stroke-linecap="round"/></svg><input class="form-control" id="cari-mahasiswa" type="search" autocomplete="off" name="q" maxlength="80" placeholder="Cari nama, NIM, angkatan atau KOM" value="<?= e($kataKunci) ?>"><?php if($kataKunci!==''): ?><a class="daftar-hapus-cari" href="<?= e(adminMahasiswaUrl('', $filterAdmin)) ?>" title="Hapus pencarian" aria-label="Hapus pencarian"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" stroke-linecap="round"/></svg></a><?php endif; ?></div>
        <label class="visually-hidden" for="status-mahasiswa">Status akun</label><select class="form-select" id="status-mahasiswa" name="status"><option value="">Semua status</option><?php foreach(adminFilters('mahasiswa') as $nilai=>$label): ?><option value="<?= e($nilai) ?>" <?= $filterAdmin===$nilai?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>
        <button type="submit" class="btn btn-primary">Cari</button>
    </form>
    <?php if ($kataKunci!=='' || $filterAdmin!==''): ?><div class="mhs-hasil"><p class="daftar-hasil" role="status"><?= number_format((int)$totalData,0,',','.') ?> hasil<?= $kataKunci!==''?' untuk “'.e($kataKunci).'”':'' ?><?= $filterAdmin!==''?' · '.e(adminStatus($filterAdmin)):'' ?></p><a class="daftar-tautan" href="mahasiswa.php">Reset filter</a></div><?php endif; ?>
    <?php if ($pengguna): ?>
        <div class="daftar-tabel mhs-tabel">
            <div class="mhs-baris mhs-label" aria-hidden="true"><span>Mahasiswa</span><span>Angkatan / KOM</span><span>Status akun</span><span class="mhs-label-aksi">Tindakan</span></div>
            <ul class="daftar-list" aria-label="Daftar akun mahasiswa">
                <?php
                // Baris daftar berisi identitas, angkatan, KOM, status, dan tautan detail akun.
                foreach($pengguna as $item): ?>
                <li class="mhs-baris">
                    <div class="daftar-identitas"><?= sehatiAvatar((int)$item['id'],$item['nama'],'daftar-avatar') ?><div><strong><?= e($item['nama']) ?></strong><span><?= e($item['nim']) ?></span></div></div>
                    <div class="daftar-akademik"><span><?= e($item['angkatan']) ?> / <?= e($item['kom']) ?></span></div>
                    <div class="mhs-status-wrap"><span class="mhs-status mhs-status-<?= $statusKelas($item['status']) ?>"><?= e(adminStatus($item['status'])) ?></span></div>
                    <a class="btn btn-outline-primary mhs-tombol" href="<?= e(adminMahasiswaUrl($kataKunci,$filterAdmin,$halaman,(int)$item['id'])) ?>" aria-label="Kelola akun <?= e($item['nama']) ?>">Kelola </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php adminPagination($halamanAdmin,$halaman,$jumlahHalaman,$totalData,$kataKunci,$filterAdmin); ?>
    <?php else: ?><div class="daftar-kosong"><strong><?= $kataKunci!==''||$filterAdmin!==''?'Tidak ada akun yang cocok':'Belum ada akun mahasiswa' ?></strong><p><?= $kataKunci!==''||$filterAdmin!==''?'Coba ubah kata kunci atau status akun.':'Akun yang terdaftar akan muncul di sini.' ?></p><?php if($kataKunci!==''||$filterAdmin!==''): ?><a class="daftar-tautan" href="mahasiswa.php">Lihat semua mahasiswa</a><?php endif; ?></div><?php endif; ?>
<?php endif; ?>
</section>
