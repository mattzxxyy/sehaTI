<?php
// Tampilan moderasi postingan. Daftar memisahkan status laporan dari visibilitas; detail menyajikan alasan dan pilihan keputusan.
if (!defined('SEHATI_PANEL_ADMIN')) { http_response_code(404); exit; }
require_once __DIR__.'/../../config/avatar-mahasiswa.php';
$kembali=adminKontenUrl($kataKunci,$filterAdmin,$halaman);
$jumlah=static fn($n)=>number_format((int)$n,0,',','.');
?>
<section class="bagian-panel moderasi-admin" id="halaman-konten">
<?php
// Mode detail menampilkan postingan dan laporan yang benar-benar ditemukan dari kueri server.
if($idKontenDetail): ?>
    <a class="daftar-kembali" href="<?= e($kembali) ?>">‹ Kembali ke moderasi konten</a>
    <?php if(!$kontenDetail): ?>
        <div class="daftar-kosong"><strong>Postingan tidak tersedia</strong><p>Postingan mungkin telah dihapus.</p></div>
    <?php else: $item=$kontenDetail;$tersembunyi=(int)$item['disembunyikan']===1;$baru=(int)$item['laporan_baru'];$ditinjau=(int)$item['laporan_ditinjau'];$semua=(int)$item['jumlah_laporan'];[$label,$kelas]=adminRingkasanLaporan($item); ?>
        <div class="moderasi-detail-grid">
            <article class="moderasi-panel moderasi-post" aria-labelledby="judul-postingan">
                <div class="moderasi-panel-head"><h2 id="judul-postingan">Detail postingan</h2><span class="mhs-status <?= $tersembunyi?'mhs-status-ditolak':'mhs-status-aktif' ?>"><?= $tersembunyi?'Disembunyikan':'Ditampilkan' ?></span></div>
                <div class="daftar-identitas moderasi-penulis"><?= sehatiAvatar((int)$item['mahasiswa_id'],$item['nama'],'daftar-avatar') ?><div><strong><?= e($item['nama']) ?></strong><span><?= e($item['nim']) ?> · <?= e(adminTanggalBantuan($item['dibuat_pada'])) ?></span></div></div>
                <div class="moderasi-meta"><span class="moderasi-kategori"><?= e($item['kategori']) ?></span><?php if($item['induk_id']!==null): ?><span>Bagian dari utas</span><?php endif; ?></div>
                <div class="moderasi-isi-penuh"><?= e($item['isi']) ?></div>
                <?php if($item['status_penulis']!=='aktif'||($item['induk_id']!==null&&((int)$item['induk_disembunyikan']===1||$item['status_penulis_induk']!=='aktif'))): ?><p class="moderasi-catatan">Postingan ini juga dapat tidak terlihat oleh mahasiswa karena status akun penulis atau postingan induk.</p><?php endif; ?>
            </article>
            <section class="moderasi-panel moderasi-laporan" aria-labelledby="judul-laporan">
                <div class="moderasi-panel-head"><h2 id="judul-laporan">Laporan mahasiswa</h2><span class="mhs-status <?= e($kelas) ?>"><?= e($label) ?></span></div>
                <p class="moderasi-catatan moderasi-total"><?= $jumlah($semua) ?> laporan secara keseluruhan.<?php if($baru+$ditinjau===0 && $semua>0): ?> Status di atas menunjukkan keputusan terakhir.<?php endif; ?></p>
                <dl class="moderasi-angka"><div><dt>Belum ditinjau</dt><dd><?= $jumlah($baru) ?></dd></div><div><dt>Sedang ditinjau</dt><dd><?= $jumlah($ditinjau) ?></dd></div><div><dt>Diterima</dt><dd><?= $jumlah($item['laporan_diterima']) ?></dd></div><div><dt>Ditolak</dt><dd><?= $jumlah($item['laporan_ditolak']) ?></dd></div></dl>
                <?php if($item['laporan_lama']>0): ?><p class="moderasi-catatan"><?= $jumlah($item['laporan_lama']) ?> laporan lama selesai ditangani, tetapi hasil pemeriksaannya belum tercatat.</p><?php endif; ?>
                <?php
                // Alasan ditampilkan bersama status, jumlah, serta waktu terakhir untuk setiap kelompok laporan.
                if($rincianLaporan): ?><h3 class="moderasi-subjudul">Alasan laporan</h3><ul class="moderasi-alasan"><?php foreach($rincianLaporan as $lap): ?><li><div><strong><?= e($lap['alasan']) ?></strong><small><?= e(adminStatusLaporanKonten($lap['status'])) ?> · <?= e(adminTanggalBantuan($lap['terakhir'])) ?></small></div><span class="moderasi-jumlah-alasan"><?= $jumlah($lap['jumlah']) ?></span></li><?php endforeach; ?></ul>
                <?php else: ?><p class="moderasi-catatan">Belum ada laporan untuk postingan ini.</p><?php endif; ?>
            </section>
        <section class="moderasi-panel moderasi-keputusan" aria-labelledby="judul-keputusan">
            <div class="moderasi-panel-head"><h2 id="judul-keputusan"><?= $baru+$ditinjau>0?'Hasil pemeriksaan':'Kelola visibilitas' ?></h2></div>
            <?php
            // Keputusan pemeriksaan hanya tersedia jika masih ada laporan yang belum ditangani.
            if($baru+$ditinjau>0): ?>
                <p class="moderasi-catatan">Periksa isi postingan dan alasan laporan. Pilih hasil pemeriksaan untuk <?= $jumlah($baru+$ditinjau) ?> laporan yang belum selesai.</p>
                <?php
                // Tombol mulai peninjauan hanya tersedia ketika terdapat laporan baru yang masih menunggu.
                if($baru>0): ?>
                <form class="moderasi-mulai" method="post" action="<?= e(adminKontenUrl($kataKunci,$filterAdmin,$halaman,(int)$item['id'])) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin']) ?>"><input type="hidden" name="postingan_id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="snapshot" value="<?= e($snapshotKonten) ?>">
                    <button class="btn btn-outline-primary" name="aksi" value="tinjau_laporan_konten" type="submit">Mulai peninjauan</button>
                    <small>Gunakan jika pemeriksaan masih berlangsung. Laporan tetap belum selesai.</small>
                </form>
                <?php endif; ?>
                <form method="post" action="<?= e(adminKontenUrl($kataKunci,$filterAdmin,$halaman,(int)$item['id'])) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin']) ?>"><input type="hidden" name="postingan_id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="snapshot" value="<?= e($snapshotKonten) ?>"><input type="hidden" name="aksi" value="putuskan_laporan">
                    <fieldset class="moderasi-pilihan"><legend>Pilih keputusan</legend>
                        <label class="moderasi-opsi"><input type="radio" name="keputusan" value="tidak_melanggar" required><span><strong>Tidak melanggar</strong><small>Laporan ditolak. <?= $tersembunyi?'Postingan akan ditampilkan kembali.':'Postingan tetap ditampilkan.' ?></small></span></label>
                        <label class="moderasi-opsi"><input type="radio" name="keputusan" value="melanggar" required><span><strong>Melanggar</strong><small>Laporan diterima. <?= $tersembunyi?'Postingan tetap disembunyikan.':'Postingan akan disembunyikan.' ?> Postingan tidak dihapus.</small></span></label>
                    </fieldset>
                    <label class="daftar-verifikasi"><input type="checkbox" name="konfirmasi" value="1" required><span>Saya telah memeriksa isi postingan dan alasan laporan.</span></label>
                    <div class="moderasi-tindakan"><a class="btn btn-outline-secondary" href="<?= e($kembali) ?>">Batal</a><button class="btn btn-primary" type="submit">Simpan keputusan</button></div>
                </form>
            <?php else: ?>
                <p class="moderasi-catatan"><?= $semua===0?'Belum ada laporan untuk postingan ini.':'Semua laporan sudah ditangani. Mengubah visibilitas tidak mengubah riwayat keputusan laporan.' ?> <?= $tersembunyi?'Postingan dapat ditampilkan kembali.':'Postingan dapat disembunyikan tanpa dihapus.' ?></p>
                <form method="post" action="<?= e(adminKontenUrl($kataKunci,$filterAdmin,$halaman,(int)$item['id'])) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin']) ?>"><input type="hidden" name="postingan_id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="snapshot" value="<?= e($snapshotKonten) ?>">
                    <label class="daftar-verifikasi"><input type="checkbox" name="konfirmasi" value="1" required><span>Saya telah memeriksa isi postingan dan ingin mengubah visibilitasnya.</span></label>
                    <div class="moderasi-tindakan"><a class="btn btn-outline-secondary" href="<?= e($kembali) ?>">Batal</a><button class="btn <?= $tersembunyi?'btn-primary':'btn-outline-danger' ?>" name="aksi" value="<?= $tersembunyi?'tampilkan_postingan':'sembunyikan_postingan' ?>" type="submit"><?= $tersembunyi?'Tampilkan kembali':'Sembunyikan postingan' ?></button></div>
                </form>
            <?php endif; ?>
        </section>
        </div>
    <?php endif; ?>
<?php else: ?>
    <div class="daftar-kepala"><h2>Daftar postingan <span class="daftar-jumlah"><?= $jumlah($jumlahSemuaKonten) ?></span></h2><span class="bantuan-antrean"><?= $jumlah($jumlahLaporanBelumSelesai) ?> laporan belum selesai</span></div>
    <form class="mhs-filter moderasi-filter" method="get" action="moderasi-konten.php" role="search">
        <label class="visually-hidden" for="cari-konten">Cari isi postingan, nama, atau NIM</label>
        <div class="daftar-kolom-cari"><svg class="daftar-ikon-cari" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5" stroke-linecap="round"/></svg><input class="form-control" id="cari-konten" type="search" autocomplete="off" name="q" maxlength="80" placeholder="Cari postingan, nama atau NIM" value="<?= e($kataKunci) ?>"><?php if($kataKunci!==''): ?><a class="daftar-hapus-cari" href="<?= e(adminKontenUrl('',$filterAdmin)) ?>" aria-label="Hapus pencarian" title="Hapus pencarian"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" stroke-linecap="round"/></svg></a><?php endif; ?></div>
        <label class="visually-hidden" for="status-konten">Filter postingan</label><select class="form-select" id="status-konten" name="status"><option value="">Semua postingan</option><?php foreach(adminFilters('konten') as $nilai=>$nama): ?><option value="<?= e($nilai) ?>" <?= $filterAdmin===$nilai?'selected':'' ?>><?= e($nama) ?></option><?php endforeach; ?></select><button class="btn btn-primary" type="submit">Cari</button>
    </form>
    <?php if($kataKunci!==''||$filterAdmin!==''): ?><div class="mhs-hasil"><p class="daftar-hasil" role="status"><?= $jumlah($totalData) ?> hasil<?= $kataKunci!==''?' untuk “'.e($kataKunci).'”':'' ?><?= $filterAdmin!==''?' · '.e(adminFilters('konten')[$filterAdmin]):'' ?></p><a class="daftar-tautan" href="moderasi-konten.php">Reset filter</a></div><?php endif; ?>
    <?php if($konten): ?><div class="daftar-tabel moderasi-tabel"><div class="moderasi-baris mhs-label" aria-hidden="true"><span>Postingan</span><span>Status laporan</span><span>Status konten</span><span class="mhs-label-aksi">Tindakan</span></div><ul class="daftar-list" aria-label="Daftar postingan">
        <?php
        // Setiap baris menghitung status laporan agregat secara terpisah dari status visibilitas postingan.
        foreach($konten as $item): [$label,$kelas]=adminRingkasanLaporan($item);$tersembunyi=(int)$item['disembunyikan']===1; ?><li class="moderasi-baris">
            <div class="moderasi-identitas"><div class="daftar-identitas"><?= sehatiAvatar((int)$item['mahasiswa_id'],$item['nama'],'daftar-avatar') ?><div><strong><?= e($item['nama']) ?></strong><span><?= e($item['nim']) ?> · <?= e(adminTanggalBantuan($item['dibuat_pada'])) ?></span></div></div><div class="moderasi-preview"><span class="moderasi-kategori"><?= e($item['kategori']) ?></span><p><?= e($item['isi']) ?></p></div></div>
            <div class="moderasi-status">
                <span class="moderasi-label-mobile" aria-hidden="true">Laporan</span>
                <span class="mhs-status <?= e($kelas) ?>"><?= e($label) ?></span>
            </div>
            <div class="moderasi-visibilitas"><span class="moderasi-label-mobile" aria-hidden="true">Konten</span><span class="mhs-status <?= $tersembunyi?'mhs-status-ditolak':'mhs-status-aktif' ?>"><?= $tersembunyi?'Disembunyikan':'Ditampilkan' ?></span></div>
            <a class="btn btn-outline-primary mhs-tombol moderasi-tombol" href="<?= e(adminKontenUrl($kataKunci,$filterAdmin,$halaman,(int)$item['id'])) ?>" aria-label="<?= (int)$item['laporan_baru']+(int)$item['laporan_ditinjau']>0 ? 'Tinjau' : 'Kelola' ?> postingan <?= e($item['nama']) ?>"><?= (int)$item['laporan_baru']+(int)$item['laporan_ditinjau']>0 ? 'Tinjau' : 'Kelola' ?></a>
        </li><?php endforeach; ?>
        </ul></div><?php adminPagination($halamanAdmin,$halaman,$jumlahHalaman,$totalData,$kataKunci,$filterAdmin); ?>
    <?php else: ?><div class="daftar-kosong"><strong><?= $kataKunci!==''||$filterAdmin!==''?'Tidak ada postingan yang cocok':'Belum ada postingan' ?></strong><p><?= $kataKunci!==''||$filterAdmin!==''?'Coba ubah kata kunci atau filter.':'Postingan mahasiswa akan muncul di sini.' ?></p><?php if($kataKunci!==''||$filterAdmin!==''): ?><a class="daftar-tautan" href="moderasi-konten.php">Lihat semua postingan</a><?php endif; ?></div><?php endif; ?>
<?php endif; ?>
</section>
