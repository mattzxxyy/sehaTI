<?php
// Navigasi mahasiswa untuk desktop dan ponsel. Daftar rute, pencarian, profil, badge notifikasi, dan keluar akun digunakan bersama.
// Menu desktop dan ponsel membaca daftar rute yang sama.
$halamanMenu = basename($_SERVER['SCRIPT_NAME']);
$utamaMenu = [
  'Home.php' => ['beranda', 'Beranda'],
  'notifikasi.php' => ['notifikasi', 'Notifikasi'],
  'pengumuman.php' => ['pengumuman', 'Pengumuman'],
  'teman.php' => ['teman', 'Teman'],
  'pesan.php' => ['pesan', 'Pesan'],
  'ruang-belajar.php' => ['belajar', 'Ruang Belajar'],
];
$akunMenu = [
  'saran-masukan.php' => ['masukan', 'Saran & Masukan'],
  'Pengaturan.php' => ['pengaturan', 'Pengaturan'],
];
require_once __DIR__ . '/avatar-mahasiswa.php';
$namaMenu = (string) ($akun['nama'] ?? $_SESSION['nama'] ?? 'Mahasiswa');
$angkatanMenu = (string) ($akun['angkatan'] ?? '2026');

// Mengamankan teks serta nama simbol yang digunakan navigasi mahasiswa.
function teksMenu(string $teks): string
{
  return htmlspecialchars($teks, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Merujuk simbol pada sprite SVG lokal sehingga ikon dapat digunakan tanpa pustaka JavaScript tambahan.
function ikonMenu(string $nama): string
{
  return '<svg class="ikon-menu" aria-hidden="true" focusable="false"><use href="../assets/ikon/mahasiswa.svg#'
    . teksMenu($nama) . '"></use></svg>';
}
?>
<a class="lompat-konten" href="#konten"><?= sehati_h('Langsung ke konten') ?></a>
<div class="bilah-ponsel">
  <a class="merek-sehati" href="Home.php" aria-label="<?= sehati_h('sehaTI, Beranda') ?>">
    <img src="../assets/gambar/brand_sehaTI.png" alt="" width="32" height="32"><span>seha<b>TI</b></span>
  </a>
  <a class="cari-ponsel sehati-notif-ponsel" href="notifikasi.php" aria-label="<?= sehati_h('Notifikasi') ?>"
    title="<?= sehati_h('Notifikasi') ?>"><?= ikonMenu('notifikasi') ?></a>
  <a class="cari-ponsel" href="cari.php" aria-label="<?= sehati_h('Cari') ?>"><?= ikonMenu('cari') ?></a>
  <button class="buka-menu" type="button" aria-controls="menu-mahasiswa" aria-expanded="false" aria-label="Menu"
    hidden><?= ikonMenu('menu') ?> <span>Menu</span></button>
</div>
<aside class="sidebar" id="menu-mahasiswa" aria-label="<?= sehati_h('Navigasi mahasiswa') ?>">
  <div class="bagian-atas">
    <a class="merek-sehati" href="Home.php" aria-label="<?= sehati_h('sehaTI, Beranda') ?>">
      <img src="../assets/gambar/brand_sehaTI.png" alt="" width="40" height="40"><span>seha<b>TI</b></span>
    </a>
    <form class="pencarian" action="cari.php" method="get" role="search">
      <span class="ikon-cari"><?= ikonMenu('cari') ?></span>
      <input type="search" autocomplete="off" name="q" maxlength="80" placeholder="<?= sehati_h('Cari di sehaTI') ?>"
        aria-label="<?= sehati_h('Cari di sehaTI') ?>" value="<?= teksMenu((string) ($kataKunci ?? '')) ?>">
    </form>
    <?php foreach (['Menu utama' => $utamaMenu, 'Bantuan dan pengaturan' => $akunMenu] as $judulMenu => $tautanMenu): ?>
      <nav class="<?= $judulMenu === 'Menu utama' ? 'menu-utama' : 'menu-bantuan' ?>" aria-label="<?= sehati_h($judulMenu) ?>">
        <?php foreach ($tautanMenu as $ruteMenu => [$ikonItemMenu, $labelItemMenu]): ?>
          <a class="tautan-menu" href="<?= $ruteMenu ?>" <?= $ruteMenu === $halamanMenu ? 'aria-current="page"' : '' ?>>
            <?= ikonMenu($ikonItemMenu) ?><span><?= teksMenu(sehati_t($labelItemMenu)) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>
      <?php if ($judulMenu === 'Menu utama'): ?>
        <a class="tulis-menu" href="Home.php?buat=1" <?= $halamanMenu === 'Home.php' ? 'aria-haspopup="dialog" aria-controls="buat-postingan"' : '' ?>><?= sehati_h('Buat Postingan') ?></a>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <div class="profile">
    <a href="Pengaturan.php">
      <?= sehatiAvatar((int) ($_SESSION['mahasiswa_id'] ?? 0), $namaMenu, 'avatar-menu') ?>
      <span><strong><?= teksMenu($namaMenu) ?></strong><small><?= sehati_h('Angkatan') ?> <?= teksMenu($angkatanMenu) ?></small></span>
    </a>
    <form action="Home.php" method="post">
      <input type="hidden" name="aksi" value="keluar">
      <input type="hidden" name="csrf_token" value="<?= teksMenu(sehati_token_keluar()) ?>">
      <button class="tombol-keluar" type="submit" aria-label="<?= sehati_h('Keluar') ?>" title="<?= sehati_h('Keluar') ?>"><?= ikonMenu('keluar') ?></button>
    </form>
  </div>
</aside>
<div class="latar-menu-ponsel" hidden aria-hidden="true"></div>
<nav class="pintasan-ponsel" aria-label="<?= sehati_h('Pintasan mahasiswa') ?>">
  <?php foreach (['Home.php', 'teman.php', 'pesan.php', 'ruang-belajar.php'] as $ruteMenu): ?>
    <a href="<?= $ruteMenu ?>" <?= $ruteMenu === $halamanMenu ? 'aria-current="page"' : '' ?>>
      <?= ikonMenu($utamaMenu[$ruteMenu][0]) ?><span><?= sehati_h($ruteMenu === 'ruang-belajar.php' ? 'Belajar' : $utamaMenu[$ruteMenu][1]) ?></span>
    </a>
  <?php endforeach; ?>
</nav>
<!-- Indikator notifikasi sidebar -->
<script src="../assets/js/umum/notifikasi-sidebar.js?v=bahasa1" defer></script>