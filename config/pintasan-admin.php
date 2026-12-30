<?php
// Navigasi admin untuk desktop dan ponsel. Daftar rute, penanda halaman aktif, badge pekerjaan, serta keluar akun berbagi data yang sama.
if (!defined('SEHATI_PANEL_ADMIN')) {
  http_response_code(404);
  exit;
}
require_once __DIR__ . '/avatar-mahasiswa.php'; ?>
<a class="lompat-konten" href="#konten"><?= sehati_h('Langsung ke konten') ?></a>
<div class="bilah-ponsel">
  <a class="merek-sehati" href="admin_dashboard.php" aria-label="<?= sehati_h('sehaTI, Ringkasan') ?>"><img
      src="../assets/gambar/brand_sehaTI.png" alt="" width="32" height="32"><span>seha<b>TI</b></span></a>
  <a class="cari-ponsel" href="cari.php" aria-label="<?= sehati_h('Cari data') ?>"><?= adminIcon('cari') ?></a>
  <button class="buka-menu" type="button" aria-controls="menu-mahasiswa" aria-expanded="false" aria-label="Menu"
    hidden><?= adminIcon('menu') ?> <span>Menu</span></button>
</div>
<aside class="sidebar" id="menu-mahasiswa" aria-label="<?= sehati_h('Navigasi admin') ?>">
  <div class="bagian-atas">
    <a class="merek-sehati" href="admin_dashboard.php" aria-label="<?= sehati_h('sehaTI, Ringkasan') ?>"><img
        src="../assets/gambar/brand_sehaTI.png" alt="" width="40" height="40"><span>seha<b>TI</b></span></a>
    <form class="pencarian" action="cari.php" method="get" role="search"><span
        class="ikon-cari"><?= adminIcon('cari') ?></span><input type="search" autocomplete="off" name="q" maxlength="80"
        placeholder="<?= sehati_h('Cari di sehaTI') ?>" aria-label="<?= sehati_h('Cari data admin') ?>"
        value="<?= e($halamanAdmin === 'cari' ? $kataKunci : '') ?>"></form>
    <?php
    // Kelompok menu menggunakan definisi rute terpusat dan status halaman aktif.
    foreach (['menu-utama' => ['ringkasan', 'pendaftaran', 'mahasiswa', 'bantuan', 'konten', 'pengumuman'], 'menu-bantuan' => ['masukan', 'pengaturan']] as $kelas => $keys): ?>
      <nav class="<?= $kelas ?>" aria-label="<?= sehati_h($kelas === 'menu-utama' ? 'Menu utama' : 'Masukan dan pengaturan') ?>">
        <?php foreach ($keys as $key):
          [$rute, $ikon, $label] = ADMIN_MENU[$key]; ?>
          <a class="tautan-menu" href="<?= e($rute) ?>" <?= $halamanAdmin === $key ? 'aria-current="page"' : '' ?>><?= adminIcon($ikon) ?><span><?= e(sehati_t($label)) ?></span><?php adminBadge($badgeAdmin[$key] ?? 0); ?></a>
        <?php endforeach; ?>
      </nav>
      <?php if ($kelas === 'menu-utama'): ?><a class="tulis-menu" href="pengumuman.php?buat=1"><?= sehati_h('Buat Pengumuman') ?></a><?php endif; ?>
    <?php endforeach; ?>
  </div>
  <div class="profile"><a
      href="pengaturan.php"><?= sehatiAvatar((int) ($_SESSION['admin_id'] ?? 0), sehati_t('Admin sehaTI'), 'avatar-menu daftar-avatar') ?><span><strong><?= sehati_h('Admin sehaTI') ?></strong><small>Administrator</small></span></a>
    <form action="admin_dashboard.php" method="post"><input type="hidden" name="aksi" value="keluar"><input
        type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin']) ?>"><button class="tombol-keluar"
        type="submit" aria-label="<?= sehati_h('Keluar') ?>" title="<?= sehati_h('Keluar') ?>"><?= adminIcon('keluar') ?></button></form>
  </div>
</aside>
<div class="latar-menu-ponsel" hidden aria-hidden="true"></div>
<nav class="pintasan-ponsel" aria-label="<?= sehati_h('Pintasan admin') ?>">
  <?php
  // Navigasi bawah memakai sebagian rute utama dengan badge yang sama seperti sidebar.
  foreach (['ringkasan' => 'Ringkasan', 'pendaftaran' => 'Daftar', 'mahasiswa' => 'Mahasiswa', 'konten' => 'Moderasi'] as $key => $label): ?>
    <a href="<?= e(adminRute($key)) ?>" <?= $halamanAdmin === $key ? 'aria-current="page"' : '' ?>><?= adminIcon(ADMIN_MENU[$key][1]) ?><span><?= e(sehati_t($label)) ?></span><?php adminBadge($badgeAdmin[$key] ?? 0); ?></a>
  <?php endforeach; ?>
</nav>