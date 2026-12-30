<?php
// Tampilan daftar dan detail bantuan akun. Data kontak, status penanganan, dan kelayakan reset berasal dari pengendali admin.
if (!defined('SEHATI_PANEL_ADMIN')) { http_response_code(404); exit; }
require_once __DIR__.'/../../config/avatar-mahasiswa.php';
$kembali=adminBantuanUrl($kataKunci,$filterAdmin,$halaman);
$labelStatus=static fn($s)=>adminFilters('bantuan')[$s] ?? 'Status tidak tersedia';
$avatarBantuan=static function($item) { if (!empty($item['mahasiswa_id']) && !empty($item['nama'])) return sehatiAvatar((int)$item['mahasiswa_id'],$item['nama'],'daftar-avatar'); return '<span class="daftar-avatar" aria-hidden="true">?</span>'; };
?>
<section id="halaman-bantuan" class="bagian-panel bantuan-admin">
<?php
// Mode detail menggunakan ID laporan, sedangkan daftar tetap mempertahankan parameter pencarian.
if ($idBantuanDetail): ?>
    <a class="daftar-kembali" href="<?= e($kembali) ?>"><?= sehati_h('‹ Kembali ke bantuan akun') ?></a>
    <?php if (!$bantuanDetail): ?><div class="daftar-kosong"><strong><?= sehati_h('Permintaan tidak tersedia') ?></strong><p><?= sehati_h('Permintaan bantuan ini tidak ditemukan.') ?></p></div>
    <?php else: $item=$bantuanDetail; $sudah=$item['status']==='sudah_dihubungi'; $nomor=adminNomorBantuan($item['wa']); $urlDetail=adminBantuanUrl($kataKunci,$filterAdmin,$halaman,(int)$item['id']); $urlReset='admin_reset_sandi.php?'.http_build_query(['id'=>(int)$item['id'],'q'=>$kataKunci,'status'=>$filterAdmin,'halaman'=>$halaman]); ?>
    <section class="mhs-detail bantuan-detail" aria-labelledby="judul-bantuan-detail">
        <div class="mhs-detail-header"><h2 id="judul-bantuan-detail"><?= sehati_h('Detail permintaan') ?></h2><span class="mhs-status <?= $sudah?'mhs-status-aktif':'mhs-status-menunggu' ?>"><?= e(sehati_t($labelStatus($item['status']))) ?></span></div>
        <div class="mhs-detail-grid">
            <div class="mhs-data"><div class="daftar-identitas daftar-identitas-besar"><?= $avatarBantuan($item) ?><div><strong><?= e($item['nama']??'Akun tidak ditemukan') ?></strong><span><?= e($item['nim']) ?></span></div></div>
                <dl class="daftar-rincian"><div><dt><?= sehati_h('Jenis kendala') ?></dt><dd><?= sehati_h('Lupa kata sandi') ?></dd></div><div><dt><?= sehati_h('Status akun') ?></dt><dd><?= e($item['status_akun']?adminStatus($item['status_akun']):sehati_t('Tidak ditemukan')) ?></dd></div><div><dt><?= sehati_h('Nomor WhatsApp yang diajukan') ?></dt><dd><?= e($item['wa']) ?></dd></div><div><dt><?= sehati_h('Waktu permintaan') ?></dt><dd><?= e(adminTanggalBantuan($item['dibuat_pada'])) ?></dd></div><div><dt><?= sehati_h('Terakhir dihubungi') ?></dt><dd><?= e(adminTanggalBantuan($item['dihubungi_pada'])) ?></dd></div><div><dt><?= sehati_h('Atur ulang kata sandi') ?></dt><dd><?= $item['reset_pada']?e(adminTanggalBantuan($item['reset_pada'])):sehati_t('Belum dilakukan') ?></dd></div></dl>
            </div>
            <div class="mhs-kelola bantuan-kelola">
                <h3><?= sehati_h('Hubungi mahasiswa') ?></h3><p><?= sehati_h('Pastikan identitas mahasiswa melalui data resmi. Nomor WhatsApp yang diajukan belum tentu milik mahasiswa tersebut.') ?></p>
                <div class="bantuan-tindakan"><?php if($nomor!==''): ?><a class="btn btn-primary" href="https://wa.me/<?= e($nomor) ?>" target="_blank" rel="noopener noreferrer"><?= sehati_h('Hubungi WhatsApp') ?></a><?php else: ?><p><?= sehati_h('Nomor WhatsApp tidak tersedia.') ?></p><?php endif; ?>
                <?php
                // Status kontak dapat diubah selama laporan memiliki status yang dikenal; perubahan dikirim melalui POST.
                if(in_array($item['status'],['belum_dihubungi','sudah_dihubungi'],true)): ?><form method="post" action="<?= e($urlDetail) ?>"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin']) ?>"><input type="hidden" name="aksi" value="ubah_laporan"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="status_baru" value="<?= $sudah?'belum_dihubungi':'sudah_dihubungi' ?>"><button class="btn btn-outline-secondary" type="submit"><?= $sudah?sehati_t('Tandai belum dihubungi'):sehati_t('Tandai sudah dihubungi') ?></button></form><?php endif; ?></div>
                <div class="bantuan-reset"><h3><?= sehati_h('Atur ulang kata sandi') ?></h3>
                <?php
                // Riwayat reset, status akun, dan status laporan menentukan apakah tombol reset tersedia.
                if ($item['reset_pada']): ?><p><?= sehati_h('Kata sandi sementara sudah dibuat untuk permintaan ini.') ?></p>
                <?php elseif ($item['status_akun']!=='aktif'): ?><p><?= sehati_h('Kata sandi hanya dapat diatur ulang untuk akun aktif.') ?></p>
                <?php elseif (!in_array($item['status'], ['belum_dihubungi','sudah_dihubungi'], true)): ?><p><?= sehati_h('Permintaan ini tidak dapat diproses.') ?></p>
                <?php else: ?><p><?= sehati_h('Jika identitas sudah dipastikan, buat kata sandi sementara. Status kontak tidak berubah secara otomatis.') ?></p><a class="btn btn-primary" href="<?= e($urlReset) ?>"><?= sehati_h('Atur ulang kata sandi') ?></a><?php endif; ?></div>
            </div>
        </div>
    </section>
    <?php endif; ?>
<?php else: ?>
    <div class="daftar-kepala bantuan-kepala"><h2><?= sehati_h('Permintaan bantuan') ?> <span class="daftar-jumlah"><?= number_format((int)$jumlahSemuaBantuan,0,',','.') ?></span></h2><span class="bantuan-antrean"><?= number_format((int)$jumlahBantuan,0,',','.') ?> <?= sehati_h('belum dihubungi') ?></span></div>
    <form class="mhs-filter bantuan-filter" method="get" action="bantuan-akun.php" role="search">
        <label class="visually-hidden" for="cari-bantuan"><?= sehati_h('Cari nama, NIM, atau nomor WhatsApp') ?></label>
        <div class="daftar-kolom-cari"><svg class="daftar-ikon-cari" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5" stroke-linecap="round"/></svg><input class="form-control" id="cari-bantuan" type="search" autocomplete="off" name="q" maxlength="80" placeholder="<?= sehati_h('Cari nama, NIM, atau nomor WhatsApp') ?>" value="<?= e($kataKunci) ?>"><?php if($kataKunci!==''): ?><a class="daftar-hapus-cari" href="<?= e(adminBantuanUrl('',$filterAdmin)) ?>" aria-label="<?= sehati_h('Hapus pencarian') ?>" title="<?= sehati_h('Hapus pencarian') ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" stroke-linecap="round"/></svg></a><?php endif; ?></div>
        <label class="visually-hidden" for="status-bantuan"><?= sehati_h('Status permintaan') ?></label><select class="form-select" id="status-bantuan" name="status"><option value=""><?= sehati_h('Semua status') ?></option><?php foreach(adminFilters('bantuan') as $nilai=>$label): ?><option value="<?= e($nilai) ?>" <?= $filterAdmin===$nilai?'selected':'' ?>><?= e(sehati_t($label)) ?></option><?php endforeach; ?></select><button class="btn btn-primary" type="submit"><?= sehati_h('Cari') ?></button>
    </form>
    <?php if($kataKunci!==''||$filterAdmin!==''): ?><div class="mhs-hasil"><p class="daftar-hasil" role="status"><?= number_format((int)$totalData,0,',','.') ?> <?= sehati_h('hasil') ?><?= $kataKunci!==''?' untuk “'.e($kataKunci).'”':'' ?><?= $filterAdmin!==''?' · '.e($labelStatus($filterAdmin)):'' ?></p><a class="daftar-tautan" href="bantuan-akun.php"><?= sehati_h('Reset filter') ?></a></div><?php endif; ?>
    <?php if($laporan): ?><div class="daftar-tabel bantuan-tabel"><div class="bantuan-baris mhs-label" aria-hidden="true"><span><?= sehati_h('Mahasiswa') ?></span><span><?= sehati_h('Waktu permintaan') ?></span><span><?= sehati_h('Status kontak') ?></span><span class="mhs-label-aksi"><?= sehati_h('Tindakan') ?></span></div><ul class="daftar-list" aria-label="<?= sehati_h('Daftar permintaan bantuan') ?>">
    <?php
    // Setiap baris menampilkan identitas, kontak, status, dan tautan menuju laporan yang dipilih.
    foreach($laporan as $item): $sudah=$item['status']==='sudah_dihubungi'; ?><li class="bantuan-baris"><div class="daftar-identitas"><?= $avatarBantuan($item) ?><div><strong><?= e($item['nama']??'Akun tidak ditemukan') ?></strong><span><?= e($item['nim']) ?></span></div></div><div class="bantuan-waktu"><?= e(adminTanggalBantuan($item['dibuat_pada'])) ?></div><div class="mhs-status-wrap bantuan-status"><span class="mhs-status <?= $sudah?'mhs-status-aktif':'mhs-status-menunggu' ?>"><?= e(sehati_t($labelStatus($item['status']))) ?></span><?php if($item['reset_pada']): ?><small><?= sehati_h('Kata sandi sudah diatur ulang') ?></small><?php endif; ?></div><a class="btn btn-outline-primary mhs-tombol bantuan-tombol" href="<?= e(adminBantuanUrl($kataKunci,$filterAdmin,$halaman,(int)$item['id'])) ?>" aria-label="<?= sehati_h('Tinjau permintaan') ?> <?= e($item['nama']??$item['nim']) ?>"><?= sehati_h('Tinjau') ?> </a></li><?php endforeach; ?>
    </ul></div><?php adminPagination($halamanAdmin,$halaman,$jumlahHalaman,$totalData,$kataKunci,$filterAdmin); ?>
    <?php else: ?><div class="daftar-kosong"><strong><?= $kataKunci!==''||$filterAdmin!==''?sehati_t('Tidak ada permintaan yang cocok'):sehati_t('Belum ada permintaan bantuan') ?></strong><p><?= $kataKunci!==''||$filterAdmin!==''?sehati_t('Coba ubah kata kunci atau status.'):sehati_t('Permintaan bantuan kata sandi akan muncul di sini.') ?></p><?php if($kataKunci!==''||$filterAdmin!==''): ?><a class="daftar-tautan" href="bantuan-akun.php"><?= sehati_h('Lihat semua permintaan') ?></a><?php endif; ?></div><?php endif; ?>
<?php endif; ?>
</section>
