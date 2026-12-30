<?php
// Tampilan hasil pencarian lintas fitur admin. Setiap kelompok hasil mengarahkan pembaca ke halaman pengelolaan terkait.
if(!defined('SEHATI_PANEL_ADMIN')){http_response_code(404);exit;} ?>
<form class="admin-filter" action="cari.php" method="get"><div><label for="cari-admin"><?= sehati_h('Cari di sehaTI') ?></label><input class="form-control" id="cari-admin" name="q" type="search" autocomplete="off" maxlength="80" value="<?= e($kataKunci) ?>" placeholder="<?= sehati_h('Nama, NIM, judul, atau kata kunci') ?>"></div><button class="btn btn-primary"><?= sehati_h('Cari') ?></button></form>
<?php
// Hasil dikelompokkan menurut fitur; keadaan kosong dibedakan dari pencarian tanpa hasil.
if($kataKunci===''): ?><p class="teks-halus"><?= sehati_h('Masukkan kata kunci untuk mencari data.') ?></p><?php elseif(!array_sum($hasilAdmin)): ?><p class="teks-halus"><?= sehati_h('Tidak ada data yang cocok.') ?></p><?php else: foreach($hasilAdmin as $key=>$jumlah): if(!$jumlah)continue; ?>
<div class="hasil-cari-admin"><div><strong><?= e(sehati_t(ADMIN_MENU[$key][2])) ?></strong><p class="teks-halus mb-0"><?= $jumlah ?> <?= sehati_h('hasil') ?></p></div><a class="btn btn-outline-primary" href="<?= e(adminRute($key).'?'.http_build_query(['q'=>$kataKunci])) ?>"><?= sehati_h('Lihat') ?></a></div>
<?php endforeach; endif; ?>
