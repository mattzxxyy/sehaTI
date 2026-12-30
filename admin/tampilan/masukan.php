<?php
// Tampilan saran dan masukan mahasiswa. Detail memperlihatkan isi lengkap dan kontrol perubahan status baca.
if (!defined('SEHATI_PANEL_ADMIN')) { http_response_code(404); exit; }
require_once __DIR__.'/../../config/avatar-mahasiswa.php';
$kembali=adminMasukanUrl($kataKunci,$filterAdmin,$halaman);
$angka=static fn($n)=>number_format((int)$n,0,',','.');
$kategoriKelas=static fn($k)=>['Saran fitur'=>'masukan-fitur','Laporan masalah'=>'masukan-masalah'][$k]??'masukan-umum';
$statusLabel=static fn($s)=>adminFilters('masukan')[$s]??'Status tidak tersedia';
?>
<section class="bagian-panel masukan-admin" id="halaman-masukan">
<?php
// Mode detail menampilkan isi lengkap masukan dan tindakan status baca.
if ($modeMasukanDetail): ?>
    <a class="daftar-kembali" href="<?= e($kembali) ?>"><?= sehati_h('‹ Kembali ke saran & masukan') ?></a>
    <?php if (!$masukanDetail): ?>
        <div class="daftar-kosong"><strong><?= sehati_h('Masukan tidak tersedia') ?></strong><p><?= sehati_h('Masukan ini tidak ditemukan.') ?></p><a class="daftar-tautan" href="<?= e($kembali) ?>"><?= sehati_h('Lihat daftar masukan') ?></a></div>
    <?php else: $item=$masukanDetail; $dibaca=$item['status']==='sudah_dibaca'; ?>
        <article class="masukan-card masukan-detail">
            <header class="masukan-meta"><span class="masukan-kategori <?= e($kategoriKelas($item['kategori'])) ?>"><?= e(sehati_t($item['kategori'])) ?></span><span class="masukan-status <?= $dibaca?'masukan-dibaca':'masukan-baru' ?>"><?= e(sehati_t($statusLabel($item['status']))) ?></span></header>
            <h2><?= e($item['judul']) ?></h2>
            <div class="masukan-identitas"><div class="daftar-identitas"><?= sehatiAvatar((int)$item['mahasiswa_id'],$item['nama'],'daftar-avatar') ?><div><strong><?= e($item['nama']) ?></strong><span><?= e($item['nim']) ?></span></div></div><time><?= e(adminTanggalBantuan($item['dibuat_pada'])) ?></time></div>
            <div class="masukan-isi"><?= e($item['isi']) ?></div>
            <?php
            // Tanggal pembacaan muncul bila status telah dibaca dan waktu pembacaan tersedia.
            if ($dibaca && $item['dibaca_pada']): ?><footer><?= sehati_h('Dibaca pada') ?> <?= e(adminTanggalBantuan($item['dibaca_pada'])) ?></footer><?php endif; ?>
        </article>
        <div class="masukan-penanganan"><div><h2><?= sehati_h('Status masukan') ?></h2><p><?= $dibaca?sehati_t('Masukan telah dibaca. Tandai belum dibaca jika perlu ditinjau kembali.'):sehati_t('Tandai sudah dibaca setelah meninjau isi masukan.') ?></p></div>
        <form method="post" action="<?= e(adminMasukanUrl($kataKunci,$filterAdmin,$halaman,(int)$item['id'])) ?>">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin']) ?>"><input type="hidden" name="aksi" value="ubah_status_masukan"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="status_baru" value="<?= $dibaca?'belum_dibaca':'sudah_dibaca' ?>">
            <button class="btn <?= $dibaca?'btn-outline-primary':'btn-primary' ?>" type="submit"><?= $dibaca?sehati_t('Tandai belum dibaca'):sehati_t('Tandai sudah dibaca') ?></button>
        </form></div>
    <?php endif; ?>
<?php else: ?>
    <div class="daftar-kepala"><h2><?= sehati_h('Daftar masukan') ?> <span class="daftar-jumlah"><?= $angka($jumlahSemuaMasukan) ?></span></h2><span class="masukan-ringkas"><?= $angka($jumlahMasukan) ?> <?= sehati_h('belum dibaca') ?></span></div>
    <form class="mhs-filter masukan-filter" method="get" action="saran-masukan.php" role="search">
        <label class="visually-hidden" for="cari-masukan"><?= sehati_h('Cari masukan') ?></label><div class="daftar-kolom-cari"><svg class="daftar-ikon-cari" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5" stroke-linecap="round"/></svg><input class="form-control" id="cari-masukan" type="search" autocomplete="off" name="q" maxlength="80" placeholder="<?= sehati_h('Cari judul, isi, nama atau NIM') ?>" value="<?= e($kataKunci) ?>"><?php if($kataKunci!==''): ?><a class="daftar-hapus-cari" href="<?= e(adminMasukanUrl('',$filterAdmin)) ?>" aria-label="<?= sehati_h('Hapus pencarian') ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" stroke-linecap="round"/></svg></a><?php endif; ?></div>
        <label class="visually-hidden" for="status-masukan"><?= sehati_h('Status masukan') ?></label><select class="form-select" name="status" id="status-masukan"><option value=""><?= sehati_h('Semua status') ?></option><?php foreach(adminFilters('masukan') as $nilai=>$label): ?><option value="<?= e($nilai) ?>" <?= $filterAdmin===$nilai?'selected':'' ?>><?= e(sehati_t($label)) ?></option><?php endforeach; ?></select><button class="btn btn-primary" type="submit"><?= sehati_h('Cari') ?></button>
    </form>
    <?php if ($kataKunci!==''||$filterAdmin!==''): ?><div class="mhs-hasil"><p class="daftar-hasil" role="status"><?= $angka($totalData) ?> <?= sehati_h('hasil') ?><?= $kataKunci!==''?' untuk “'.e($kataKunci).'”':'' ?><?= $filterAdmin!==''?' · '.e($statusLabel($filterAdmin)):'' ?></p><a class="daftar-tautan" href="saran-masukan.php"><?= sehati_h('Reset filter') ?></a></div><?php endif; ?>
    <?php if ($masukan): ?>
        <div class="masukan-list">
        <?php
        // Daftar menampilkan ringkasan identitas, kategori, dan status setiap masukan.
        foreach ($masukan as $item): $dibaca=$item['status']==='sudah_dibaca'; ?>
            <article class="masukan-card"><header class="masukan-meta"><span class="masukan-kategori <?= e($kategoriKelas($item['kategori'])) ?>"><?= e(sehati_t($item['kategori'])) ?></span><span class="masukan-status <?= $dibaca?'masukan-dibaca':'masukan-baru' ?>"><?= e(sehati_t($statusLabel($item['status']))) ?></span></header>
                <h3><?= e($item['judul']) ?></h3><p class="masukan-preview"><?= e($item['isi']) ?></p>
                <footer class="masukan-foot"><div class="masukan-identitas"><div class="daftar-identitas"><?= sehatiAvatar((int)$item['mahasiswa_id'],$item['nama'],'daftar-avatar') ?><div><strong><?= e($item['nama']) ?></strong><span><?= e($item['nim']) ?> · <?= e(adminTanggalBantuan($item['dibuat_pada'])) ?></span></div></div></div><a class="btn btn-outline-primary" href="<?= e(adminMasukanUrl($kataKunci,$filterAdmin,$halaman,(int)$item['id'])) ?>" aria-label="<?= sehati_h('Tinjau') ?> <?= e($item['judul']) ?>"><?= sehati_h('Tinjau') ?> </a></footer>
            </article>
        <?php endforeach; ?>
        </div>
        <?php adminPagination($halamanAdmin,$halaman,$jumlahHalaman,$totalData,$kataKunci,$filterAdmin); ?>
    <?php else: ?><div class="daftar-kosong"><strong><?= $kataKunci!==''||$filterAdmin!==''?sehati_t('Tidak ada masukan yang cocok'):sehati_t('Belum ada saran atau masukan') ?></strong><p><?= $kataKunci!==''||$filterAdmin!==''?sehati_t('Coba ubah kata kunci atau status.'):sehati_t('Masukan dari mahasiswa akan muncul di sini.') ?></p><?php if($kataKunci!==''||$filterAdmin!==''): ?><a class="daftar-tautan" href="saran-masukan.php"><?= sehati_h('Lihat semua masukan') ?></a><?php endif; ?></div><?php endif; ?>
<?php endif; ?>
</section>
