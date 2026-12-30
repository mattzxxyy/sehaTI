<?php
// Tampilan antrean pendaftaran dan detail verifikasi. Keputusan dikirim melalui formulir POST dengan token CSRF.
if (!defined('SEHATI_PANEL_ADMIN')) { http_response_code(404); exit; }
require_once __DIR__.'/../../config/avatar-mahasiswa.php';
$kembaliPendaftaran = adminPendaftaranUrl($kataKunci,$halaman);
$tanggalDaftar = static function ($waktu): string {
    if (!$waktu || !($t = strtotime((string)$waktu))) return '—';
    $bulan = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    return date('j',$t).' '.$bulan[(int)date('n',$t)-1].' '.date('Y',$t);
};
?>
<section id="halaman-pendaftaran" class="bagian-panel daftar-admin">
<?php
// ID tinjau memilih mode verifikasi; data yang tidak lagi menunggu tidak tersedia untuk diputuskan ulang.
if ($idTinjau): ?>
    <a class="daftar-kembali" href="<?= e($kembaliPendaftaran) ?>">‹ Kembali ke pendaftaran</a>
    <?php if (!$pendaftaranTinjau): ?>
        <div class="daftar-kosong"><strong>Pendaftaran tidak tersedia</strong><p>Pendaftaran ini mungkin sudah diproses oleh admin lain.</p></div>
    <?php else: $item=$pendaftaranTinjau; ?>
        <section class="daftar-tinjau" aria-labelledby="judul-tinjau">
            <h2 id="judul-tinjau">Tinjau pendaftaran</h2>
            <div class="daftar-tinjau-grid"><div class="daftar-data">
            <div class="daftar-identitas daftar-identitas-besar">
                <?= sehatiAvatar((int)$item['id'], $item['nama'], 'daftar-avatar') ?>
                <div><strong><?= e($item['nama']) ?></strong><span><?= e($item['nim']) ?></span></div>
            </div>
            <dl class="daftar-rincian">
                <div><dt>Angkatan</dt><dd><?= e($item['angkatan']) ?></dd></div>
                <div><dt>KOM</dt><dd><?= e($item['kom']) ?></dd></div>
                <div><dt>Tanggal pendaftaran</dt><dd><?= e($tanggalDaftar($item['dibuat_pada'])) ?></dd></div>
                <div><dt>Status</dt><dd><span class="tag-status tag-belum">Menunggu</span></dd></div>
            </dl>
            </div><div class="daftar-verifikasi-panel">
            <h3>Verifikasi identitas</h3>
            <p class="daftar-petunjuk">Cocokkan nama, NIM, angkatan, dan KOM dengan data resmi mahasiswa. Data yang diisi saat mendaftar belum membuktikan kepemilikan identitas.</p>
            <form method="post" action="pendaftaran.php" class="daftar-keputusan">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin']) ?>">
                <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                <input type="hidden" name="q_kembali" value="<?= e($kataKunci) ?>">
                <input type="hidden" name="halaman_kembali" value="<?= (int)$halaman ?>">
                <label class="daftar-verifikasi"><input type="checkbox" name="identitas_terverifikasi" value="1" required><span>Saya telah memverifikasi identitas mahasiswa ini.</span></label>
                <p class="daftar-petunjuk">Persetujuan memberi mahasiswa akses ke sehaTI. Penolakan membuat akun tidak dapat digunakan untuk masuk.</p>
                <div class="daftar-tindakan">
                    <a class="btn btn-outline-secondary" href="<?= e($kembaliPendaftaran) ?>">Batal</a>
                    <button type="submit" name="aksi" value="tolak" class="btn btn-outline-danger" formnovalidate data-konfirmasi="Tolak pendaftaran mahasiswa ini?">Tolak</button>
                    <button type="submit" name="aksi" value="setujui" class="btn btn-primary">Setujui</button>
                </div>
            </form>
            </div></div>
        </section>
    <?php endif; ?>
<?php else: ?>
    <div class="daftar-kepala">
        <div><h2>Menunggu verifikasi <span class="daftar-jumlah"><?= number_format((int)$jumlahPendaftaran,0,',','.') ?></span></h2><p>Diurutkan dari pendaftaran terlama.</p></div>
        <a class="daftar-tautan" href="mahasiswa.php">Semua mahasiswa <span aria-hidden="true">›</span></a>
    </div>
    <form class="daftar-pencarian" method="get" action="pendaftaran.php" role="search">
        <label class="visually-hidden" for="cari-pendaftaran">Cari nama, NIM, angkatan, atau KOM</label>
        <div class="daftar-kolom-cari">
            <svg class="daftar-ikon-cari" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5" stroke-linecap="round"/></svg>
            <input class="form-control" type="search" autocomplete="off" name="q" id="cari-pendaftaran" maxlength="80" placeholder="Cari nama atau NIM" title="Cari berdasarkan nama, NIM, angkatan, atau KOM" value="<?= e($kataKunci) ?>">
            <?php if ($kataKunci !== ''): ?><a href="pendaftaran.php" class="daftar-hapus-cari" aria-label="Hapus pencarian" title="Hapus pencarian"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" stroke-linecap="round"/></svg></a><?php endif; ?>
        </div>
        <button class="btn btn-primary" type="submit">Cari</button>
    </form>
    <?php if ($kataKunci !== ''): ?><p class="daftar-hasil" role="status"><?= (int)$totalData ?> hasil untuk “<?= e($kataKunci) ?>”</p><?php endif; ?>
    <?php if ($pendaftaran): ?>
        <div class="daftar-tabel">
            <div class="daftar-baris daftar-label" aria-hidden="true"><span>Mahasiswa</span><span>Angkatan / KOM</span><span>Tanggal daftar</span><span class="daftar-label-aksi">Tindakan</span></div>
            <ul class="daftar-list" aria-label="Pendaftaran menunggu verifikasi">
                <?php
                // Antrean menampilkan identitas calon mahasiswa dan tautan verifikasi tiap pendaftaran.
                foreach ($pendaftaran as $item): ?>
                <li class="daftar-baris">
                    <div class="daftar-identitas"><?= sehatiAvatar((int)$item['id'],$item['nama'],'daftar-avatar') ?><div><strong><?= e($item['nama']) ?></strong><span><?= e($item['nim']) ?></span></div></div>
                    <div class="daftar-akademik"><span><?= e($item['angkatan']) ?> / <?= e($item['kom']) ?></span></div>
                    <div class="daftar-tanggal"><span class="daftar-label-mobile">Daftar </span><?= e($tanggalDaftar($item['dibuat_pada'])) ?></div>
                    <a class="btn btn-outline-primary daftar-tombol" href="<?= e(adminPendaftaranUrl($kataKunci,$halaman,(int)$item['id'])) ?>" aria-label="Tinjau pendaftaran <?= e($item['nama']) ?>">Tinjau </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php adminPagination($halamanAdmin,$halaman,$jumlahHalaman,$totalData,$kataKunci,$filterAdmin); ?>
    <?php else: ?>
        <div class="daftar-kosong"><strong><?= $kataKunci!==''?'Tidak ada hasil pencarian':'Semua pendaftaran sudah ditangani' ?></strong><p><?= $kataKunci!==''?'Coba gunakan nama, NIM, atau kata kunci lain.':'Pendaftaran baru akan muncul di sini.' ?></p><?php if($kataKunci!==''): ?><a class="daftar-tautan" href="pendaftaran.php">Lihat semua pendaftaran</a><?php endif; ?></div>
    <?php endif; ?>
<?php endif; ?>
</section>
