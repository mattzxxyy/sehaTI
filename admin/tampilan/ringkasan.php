<?php
// Tampilan statistik platform dan antrean pekerjaan admin. Tautan statistik mengarah ke fitur dengan filter yang relevan.
if (!defined('SEHATI_PANEL_ADMIN')) { http_response_code(404); exit; }
$statistikRingkasan = [
    ['teman', 'Mahasiswa aktif', $jumlahMahasiswaAktif, 'mahasiswa.php?status=aktif'],
    ['catatan', 'Postingan tampil', $jumlahPostinganTampil, 'moderasi-konten.php?status=ditampilkan'],
    ['pengumuman', 'Pengumuman', $jumlahPengumuman, 'pengumuman.php'],
];
$pekerjaanRingkasan = [
    ['pendaftaran', 'Pendaftaran', 'Menunggu verifikasi', $jumlahPendaftaran, 'pendaftaran.php'],
    ['bantuan', 'Bantuan akun', 'Belum dihubungi', $jumlahBantuan, 'bantuan-akun.php?status=belum_dihubungi'],
    ['moderasi', 'Laporan konten', 'Belum selesai', $jumlahLaporanBelumSelesai, 'moderasi-konten.php?status=belum_selesai'],
    ['masukan', 'Saran & Masukan', 'Belum dibaca', $jumlahMasukan, 'saran-masukan.php?status=belum_dibaca'],
];
$jumlahPekerjaanBaru = $jumlahPendaftaran + $jumlahBantuan + $jumlahLaporanBelumSelesai + $jumlahMasukan;
$formatAngkaRingkasan = static fn($n) => number_format((int)$n, 0, ',', '.');
$bulanRingkasan = [1=>'Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
?>
<section class="bagian-panel ringkasan-admin" id="halaman-ringkasan" aria-label="<?= sehati_h('Ringkasan sehaTI') ?>">
    <section aria-label="<?= sehati_h('Statistik sehaTI') ?>" class="ringkasan-statistik">
        <?php
        // Statistik berfungsi sebagai pintasan menuju halaman data dengan filter terkait.
        foreach ($statistikRingkasan as [$ikon, $label, $jumlah, $tujuan]): ?>
            <a class="ringkasan-stat" href="<?= e($tujuan) ?>">
                <span class="ringkasan-stat-label"><?= e(sehati_t($label)) ?></span>
                <strong class="ringkasan-angka"><?= $formatAngkaRingkasan($jumlah) ?></strong>
                <span class="ringkasan-ikon" aria-hidden="true"><?= adminIcon($ikon) ?></span>
            </a>
        <?php endforeach; ?>
    </section>
    <div class="ringkasan-kolom">
        <section class="ringkasan-panel ringkasan-panel-tugas" aria-labelledby="judul-pekerjaan-admin">
            <header class="ringkasan-panel-header">
                <div><h2 class="ringkasan-judul" id="judul-pekerjaan-admin"><?= sehati_h('Perlu ditangani') ?></h2>
                <p><?= $jumlahPekerjaanBaru > 0 ? $formatAngkaRingkasan($jumlahPekerjaanBaru).' pekerjaan belum selesai' : sehati_t('Semua pekerjaan sudah tertangani') ?></p></div>
                <?php if ($jumlahPekerjaanBaru === 0): ?><span class="ringkasan-cek" aria-hidden="true"><?= adminIcon('cek') ?></span><?php endif; ?>
            </header>
            <ul class="ringkasan-daftar ringkasan-tugas">
                <?php
                // Antrean menampilkan jumlah pekerjaan yang masih membutuhkan perhatian admin.
                foreach ($pekerjaanRingkasan as [$ikon, $label, $keterangan, $jumlah, $tujuan]): ?>
                    <li><a class="ringkasan-pekerjaan" href="<?= e($tujuan) ?>">
                        <span class="ringkasan-ikon-kecil" aria-hidden="true"><?= adminIcon($ikon) ?></span>
                        <span class="ringkasan-teks"><strong><?= e(sehati_t($label)) ?></strong><small><?= e(sehati_t($keterangan)) ?></small></span>
                        <span class="ringkasan-jumlah<?= $jumlah > 0 ? ' ada-pekerjaan' : '' ?>"><?= $formatAngkaRingkasan($jumlah) ?></span>
                        <span class="ringkasan-panah" aria-hidden="true"></span>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </section>
        <section class="ringkasan-panel" aria-labelledby="judul-pengumuman-admin">
            <header class="ringkasan-panel-header">
                <div><h2 class="ringkasan-judul" id="judul-pengumuman-admin"><?= sehati_h('Pengumuman terbaru') ?></h2>
                <p><?= sehati_h('Informasi terakhir yang diterbitkan') ?></p></div>
                <a class="ringkasan-tautan" href="pengumuman.php"><?= sehati_h('Lihat semua') ?><span class="ringkasan-panah" aria-hidden="true"></span></a>
            </header>
            <?php if (!$pengumumanTerbaru): ?>
                <div class="ringkasan-kosong">
                    <span class="ringkasan-ikon" aria-hidden="true"><?= adminIcon('pengumuman') ?></span>
                    <strong><?= sehati_h('Belum ada pengumuman') ?></strong>
                    <p><?= sehati_h('Terbitkan informasi untuk mahasiswa.') ?></p>
                    <a href="pengumuman.php?buat=1"><?= sehati_h('Buat pengumuman') ?></a>
                </div>
            <?php else: ?>
                <ul class="ringkasan-daftar ringkasan-pengumuman">
                    <?php
                    // Pengumuman terbaru diambil oleh penyedia data ringkasan dan ditampilkan menurut urutan yang diterima.
                    foreach ($pengumumanTerbaru as $item): $waktu = strtotime($item['dibuat_pada']); ?>
                        <li>
                            <span class="ringkasan-kategori"><?= e(sehati_t($item['kategori'])) ?></span>
                            <strong class="ringkasan-judul-pengumuman" title="<?= e($item['judul']) ?>"><?= e($item['judul']) ?></strong>
                            <?php if ($waktu !== false): ?><time datetime="<?= e(date('c', $waktu)) ?>"><?= e(date('j', $waktu).' '.$bulanRingkasan[(int)date('n', $waktu)].' '.date('Y · H.i', $waktu)) ?></time><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</section>
