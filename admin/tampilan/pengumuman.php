<?php
// Tampilan daftar, detail, editor, dan konfirmasi penghapusan pengumuman. Mode halaman ditentukan oleh pengendali admin.
if (!defined('SEHATI_PANEL_ADMIN')) { http_response_code(404); exit; }
$kembali=adminPengumumanUrl($kataKunci,$filterAdmin,$halaman);
$url=static fn(string $mode,int $id=0)=>adminPengumumanUrl($kataKunci,$filterAdmin,$halaman,$mode,$id);
$kategoriLabel=static fn(string $kategori)=>['Akademik'=>'pengumuman-akademik','Kegiatan'=>'pengumuman-kegiatan'][$kategori]??'pengumuman-informasi';
$angka=static fn($n)=>number_format((int)$n,0,',','.');
?>
<section class="bagian-panel pengumuman-admin" id="halaman-pengumuman">
<?php
// Mode dari URL membedakan pembuatan, perubahan, detail, dan konfirmasi penghapusan.
if($modePengumuman!==''): ?>
    <a class="daftar-kembali" href="<?= e($kembali) ?>"><span aria-hidden="true">‹</span> <?= sehati_h('Kembali ke pengumuman') ?></a>
    <?php if($modePengumuman!=='buat'&&!$pengumumanDetail): ?>
        <div class="daftar-kosong"><strong><?= sehati_h('Pengumuman tidak tersedia') ?></strong><p><?= sehati_h('Pengumuman mungkin sudah dihapus.') ?></p><a class="daftar-tautan" href="<?= e($kembali) ?>"><?= sehati_h('Lihat daftar pengumuman') ?></a></div>
    <?php
    // Editor memakai data lama atau draf terakhir agar isian tetap tersedia setelah validasi gagal.
    elseif(in_array($modePengumuman,['buat','ubah'],true)):
        $ubah=$modePengumuman==='ubah';$nilai=array_replace($pengumumanDetail??['judul'=>'','kategori'=>'','isi'=>''],$drafPengumuman??[]); ?>
        <div class="pengumuman-editor">
            <div class="pengumuman-head"><h2><?= $ubah?sehati_t('Ubah pengumuman'):sehati_t('Buat pengumuman') ?></h2><p><?= $ubah?sehati_t('Perbarui informasi yang telah diterbitkan.'):sehati_t('Informasi akan tersedia untuk seluruh mahasiswa setelah diterbitkan.') ?></p></div>
            <form method="post" id="formPengumuman" action="<?= e($url($modePengumuman,(int)$idPengumumanDetail)) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin']) ?>">
                <input type="hidden" name="aksi" value="<?= $ubah?'edit_pengumuman':'buat_pengumuman' ?>">
                <?php if($ubah): ?><input type="hidden" name="id" value="<?= (int)$idPengumumanDetail ?>"><?php endif; ?>
                <div class="pengumuman-field"><label for="judulPengumuman"><?= sehati_h('Judul') ?></label><input class="form-control" id="judulPengumuman" name="judul" maxlength="100" placeholder="<?= sehati_h('Contoh: Jadwal ujian akhir semester') ?>" value="<?= e($nilai['judul']) ?>" required><small class="pengumuman-counter" data-hitung="judulPengumuman" data-maks="100"><?= sehati_h('Maksimal 100 karakter') ?></small></div>
                <div class="pengumuman-field"><label for="kategoriPengumuman"><?= sehati_h('Kategori') ?></label><select class="form-select" id="kategoriPengumuman" name="kategori" required><option value="" <?= $nilai['kategori']===''?'selected':'' ?> disabled><?= sehati_h('Pilih kategori') ?></option><?php foreach($kategoriValid as $kategori): ?><option value="<?= e($kategori) ?>" <?= $nilai['kategori']===$kategori?'selected':'' ?>><?= e(sehati_t($kategori)) ?></option><?php endforeach; ?></select></div>
                <div class="pengumuman-field"><label for="isiPengumuman"><?= sehati_h('Isi pengumuman') ?></label><textarea class="form-control" id="isiPengumuman" name="isi" rows="7" maxlength="1000" placeholder="<?= sehati_h('Tulis informasi yang ingin disampaikan kepada mahasiswa...') ?>" required><?= e($nilai['isi']) ?></textarea><small class="pengumuman-counter" data-hitung="isiPengumuman" data-maks="1000"><?= sehati_h('Maksimal 1.000 karakter') ?></small></div>
                <div class="pengumuman-actions"><a class="btn btn-outline-secondary" href="<?= e($ubah?$url('detail',(int)$idPengumumanDetail):$kembali) ?>"><?= sehati_h('Batal') ?></a><button class="btn btn-primary" type="submit"><?= $ubah?sehati_t('Simpan perubahan'):sehati_t('Terbitkan pengumuman') ?></button></div>
            </form>
        </div>
    <?php else: $item=$pengumumanDetail; ?>
        <article class="pengumuman-card pengumuman-detail">
            <div class="pengumuman-meta"><span class="pengumuman-kategori <?= e($kategoriLabel($item['kategori'])) ?>"><?= e(sehati_t($item['kategori'])) ?></span><time><?= e(adminTanggalBantuan($item['dibuat_pada'])) ?></time></div>
            <h2><?= e($item['judul']) ?></h2><div class="pengumuman-isi"><?= e($item['isi']) ?></div><footer><?= sehati_h('Admin sehaTI') ?></footer>
        </article>
        <?php
        // Penghapusan memerlukan konfirmasi pada formulir POST, bukan sekadar membuka tautan.
        if($modePengumuman==='hapus'): ?>
            <section class="pengumuman-hapus"><h2><?= sehati_h('Hapus pengumuman?') ?></h2><p><?= sehati_h('Pengumuman ini tidak akan terlihat lagi oleh mahasiswa. Tindakan ini tidak dapat dibatalkan.') ?></p><form method="post" action="<?= e($url('hapus',(int)$item['id'])) ?>"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin']) ?>"><input type="hidden" name="aksi" value="hapus_pengumuman"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><label class="daftar-verifikasi"><input type="checkbox" name="konfirmasi" value="1" required><span><?= sehati_h('Saya ingin menghapus pengumuman ini.') ?></span></label><div class="pengumuman-actions"><a class="btn btn-outline-secondary" href="<?= e($url('detail',(int)$item['id'])) ?>"><?= sehati_h('Batal') ?></a><button class="btn btn-danger" type="submit"><?= sehati_h('Hapus pengumuman') ?></button></div></form></section>
        <?php else: ?>
            <div class="pengumuman-actions"><a class="btn btn-outline-danger" href="<?= e($url('hapus',(int)$item['id'])) ?>"><?= sehati_h('Hapus') ?></a><a class="btn btn-primary" href="<?= e($url('ubah',(int)$item['id'])) ?>"><?= sehati_h('Ubah pengumuman') ?></a></div>
        <?php endif; ?>
    <?php endif; ?>
<?php else: ?>
    <div class="daftar-kepala pengumuman-daftar-head"><h2><?= sehati_h('Daftar pengumuman') ?> <span class="daftar-jumlah"><?= $angka($jumlahSemuaPengumuman) ?></span></h2><a id="formPengumuman" class="btn btn-primary pengumuman-buat" href="<?= e($url('buat')) ?>"><?= adminIcon('tulis') ?> <?= sehati_h('Buat pengumuman') ?></a></div>
    <form class="mhs-filter pengumuman-filter" method="get" action="pengumuman.php" role="search">
        <label class="visually-hidden" for="cari-pengumuman"><?= sehati_h('Cari pengumuman') ?></label><div class="daftar-kolom-cari"><svg class="daftar-ikon-cari" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5" stroke-linecap="round"/></svg><input class="form-control" id="cari-pengumuman" type="search" autocomplete="off" name="q" maxlength="80" placeholder="<?= sehati_h('Cari judul atau isi pengumuman') ?>" value="<?= e($kataKunci) ?>"><?php if($kataKunci!==''): ?><a class="daftar-hapus-cari" href="<?= e(adminPengumumanUrl('',$filterAdmin)) ?>" aria-label="<?= sehati_h('Hapus pencarian') ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" stroke-linecap="round"/></svg></a><?php endif; ?></div>
        <label class="visually-hidden" for="filter-pengumuman"><?= sehati_h('Kategori') ?></label><select class="form-select" id="filter-pengumuman" name="status"><option value=""><?= sehati_h('Semua kategori') ?></option><?php foreach($kategoriValid as $kategori): ?><option value="<?= e($kategori) ?>" <?= $filterAdmin===$kategori?'selected':'' ?>><?= e(sehati_t($kategori)) ?></option><?php endforeach; ?></select><button type="submit" class="btn btn-primary"><?= sehati_h('Cari') ?></button>
    </form>
    <?php if($kataKunci!==''||$filterAdmin!==''): ?><div class="mhs-hasil"><p class="daftar-hasil" role="status"><?= $angka($totalData) ?> <?= sehati_h('hasil') ?><?= $kataKunci!==''?' untuk “'.e($kataKunci).'”':'' ?><?= $filterAdmin!==''?' · '.e($filterAdmin):'' ?></p><a class="daftar-tautan" href="pengumuman.php"><?= sehati_h('Reset filter') ?></a></div><?php endif; ?>
    <?php if($pengumuman): ?><div class="pengumuman-list"><?php /* Setiap kartu menyajikan kategori, judul, isi, waktu, serta tautan pengelolaan. */ foreach($pengumuman as $item): ?><article class="pengumuman-card"><div class="pengumuman-meta"><span class="pengumuman-kategori <?= e($kategoriLabel($item['kategori'])) ?>"><?= e(sehati_t($item['kategori'])) ?></span><time><?= e(adminTanggalBantuan($item['dibuat_pada'])) ?></time></div><h3><?= e($item['judul']) ?></h3><p class="pengumuman-preview"><?= e($item['isi']) ?></p><div class="pengumuman-card-foot"><span><?= sehati_h('Admin sehaTI') ?></span><a class="btn btn-outline-primary" href="<?= e($url('detail',(int)$item['id'])) ?>" aria-label="<?= sehati_h('Kelola') ?> <?= e($item['judul']) ?>"><?= sehati_h('Kelola') ?> </a></div></article><?php endforeach; ?></div><?php adminPagination($halamanAdmin,$halaman,$jumlahHalaman,$totalData,$kataKunci,$filterAdmin); ?>
    <?php else: ?><div class="daftar-kosong"><strong><?= $kataKunci!==''||$filterAdmin!==''?sehati_t('Tidak ada pengumuman yang cocok'):sehati_t('Belum ada pengumuman') ?></strong><p><?= $kataKunci!==''||$filterAdmin!==''?sehati_t('Coba ubah kata kunci atau kategori.'):sehati_t('Informasi yang diterbitkan akan muncul di sini.') ?></p><a class="daftar-tautan" href="<?= e($kataKunci!==''||$filterAdmin!==''?'pengumuman.php':$url('buat')) ?>"><?= $kataKunci!==''||$filterAdmin!==''?sehati_t('Lihat semua pengumuman'):sehati_t('Buat pengumuman') ?></a></div><?php endif; ?>
<?php endif; ?>
</section>
