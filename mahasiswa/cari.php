<?php
// Pencarian postingan, mahasiswa, dan pengumuman. Kata kunci divalidasi sebelum kueri yang sesuai dijalankan.
require_once __DIR__ . '/../config/avatar-mahasiswa.php';
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('mahasiswa');

sehati_perlu_login('mahasiswa', '../akun/login.php');

header('Cache-Control: no-store, private');
require __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/fungsi-batas.php';

// Nama tampilan mahasiswa menggunakan variabel tersendiri agar tidak bercampur dengan pengaturan koneksi database.
$cekAkun = $pdo->prepare(
  'SELECT nama, angkatan, status, wajib_ganti_sandi FROM mahasiswa WHERE id = :id LIMIT 1'
);
$cekAkun->execute(['id' => (int) $_SESSION['mahasiswa_id']]);
$akun = $cekAkun->fetch();
if (!$akun || $akun['status'] !== 'aktif') {
  unset($_SESSION['mahasiswa_id'], $_SESSION['nim'], $_SESSION['nama'], $_SESSION['wajib_ganti_sandi']);
  header('Location: ../akun/login.php');
  exit;
}
if ((int) $akun['wajib_ganti_sandi'] === 1) {
  header('Location: ../akun/ganti_kata_sandi.php');
  exit;
}

// Mengubah karakter khusus menjadi entitas HTML agar data dari database ditampilkan sebagai teks.
function e(string $nilai): string
{
  return htmlspecialchars($nilai, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Meringkas hasil tanpa memotong karakter Unicode/emoji.
function ringkasCari(string $teks): string
{
  $teks = trim(preg_replace('/\\s+/u', ' ', $teks) ?? $teks);
  if (preg_match('/^(.{150}).+/us', $teks, $cocok)) {
    return $cocok[1] . '…';
  }
  return $teks;
}

$jenisValid = ['semua', 'postingan', 'teman', 'pengumuman'];
$jenis = is_string($_GET['jenis'] ?? null) ? $_GET['jenis'] : 'semua';
if (!in_array($jenis, $jenisValid, true)) {
  $jenis = 'semua';
}
$kataKunci = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$adaPencarian = array_key_exists('q', $_GET);
$pesanError = '';
$hasilCari = [];

// Maksimal 80 karakter untuk membatasi beban pencarian.
if ($adaPencarian && $kataKunci !== '') {
  if (!preg_match('/^.{1,80}$/us', $kataKunci)) {
    $pesanError = 'Kata kunci maksimal 80 karakter.';
  } else {
    sehatiWajibBatas($pdo, (int) $_SESSION['mahasiswa_id'], 'pencarian', 40, 60);
    // Escape wildcard LIKE agar tanda % dan _ dianggap teks biasa.
    $kataAman = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $kataKunci);
    $pola = '%' . $kataAman . '%';
    try {
      // Pencarian postingan hanya mengambil konten yang terlihat dari akun aktif, termasuk syarat postingan induk.
      if ($jenis === 'semua' || $jenis === 'postingan') {
        $stmt = $pdo->prepare(
          "SELECT p.id, p.mahasiswa_id, p.induk_id, p.kategori, p.isi, m.nama, m.angkatan, m.kom
                     FROM postingan p
                     JOIN mahasiswa m ON m.id = p.mahasiswa_id
                     WHERE m.status = 'aktif'
                       AND p.disembunyikan = 0
                       AND (p.induk_id IS NULL OR EXISTS (
                         SELECT 1 FROM postingan akar
                         WHERE akar.id = p.induk_id AND akar.disembunyikan = 0
                         AND EXISTS (SELECT 1 FROM mahasiswa ma WHERE ma.id=akar.mahasiswa_id AND ma.status='aktif')
                       ))
                       AND (p.isi LIKE :isi OR m.nama LIKE :nama)
                     ORDER BY p.dibuat_pada DESC, p.id DESC LIMIT 25"
        );
        $stmt->execute(['isi' => $pola, 'nama' => $pola]);
        foreach ($stmt->fetchAll() as $baris) {
          $id = (int) $baris['id'];
          $akar = $baris['induk_id'] === null ? $id : (int) $baris['induk_id'];
          $hasilCari[] = [
            'jenis' => 'Postingan',
            'avatar_id' => (int) $baris['mahasiswa_id'],
            'avatar_nama' => $baris['nama'],
            'judul' => $baris['nama'] . ' · ' . $baris['kategori'],
            'ringkasan' => ringkasCari($baris['isi']),
            'tautan' => 'Home.php?utas=' . $akar . '#postingan-' . $id
          ];
        }
      }

      // Pencarian mahasiswa mencocokkan identitas akun aktif menggunakan kata kunci yang sama.
      if ($jenis === 'semua' || $jenis === 'teman') {
        $stmt = $pdo->prepare(
          "SELECT id, nama, angkatan, kom FROM mahasiswa
                     WHERE status = 'aktif'
                       AND (nama LIKE :nama OR nim LIKE :nim OR kom LIKE :kom)
                     ORDER BY nama ASC LIMIT 25"
        );
        $stmt->execute(['nama' => $pola, 'nim' => $pola, 'kom' => $pola]);
        foreach ($stmt->fetchAll() as $baris) {
          $hasilCari[] = [
            'jenis' => 'Teman',
            'avatar_id' => (int) $baris['id'],
            'avatar_nama' => $baris['nama'],
            'judul' => $baris['nama'],
            'ringkasan' => 'Teknologi Informasi · Angkatan ' . $baris['angkatan'] . ' · ' . $baris['kom'],
            // Hasil mahasiswa mengarahkan pembaca ke fitur pertemanan melalui tautan yang dibentuk di bawah ini.
            'tautan' => 'teman.php?q=' . rawurlencode($baris['nama'])
          ];
        }
      }

      // Pencarian pengumuman mencocokkan judul, isi, atau kategori sesuai kueri fitur.
      if ($jenis === 'semua' || $jenis === 'pengumuman') {
        $stmt = $pdo->prepare(
          "SELECT id, judul, kategori, isi FROM pengumuman
                     WHERE judul LIKE :judul OR isi LIKE :isi OR kategori LIKE :kategori
                     ORDER BY dibuat_pada DESC, id DESC LIMIT 25"
        );
        $stmt->execute(['judul' => $pola, 'isi' => $pola, 'kategori' => $pola]);
        foreach ($stmt->fetchAll() as $baris) {
          $hasilCari[] = [
            'jenis' => 'Pengumuman',
            'judul' => $baris['judul'],
            'ringkasan' => $baris['kategori'] . ' · ' . ringkasCari($baris['isi']),
            'tautan' => 'pengumuman.php?ref=pengumuman-' . (int) $baris['id']
          ];
        }
      }
    } catch (PDOException $e) {
      error_log('Pencarian sehaTI gagal: ' . $e->getMessage());
      $hasilCari = [];
      $pesanError = 'Pencarian belum berhasil. Silakan coba lagi nanti.';
    }
  }
}
?>

<!doctype html>
<html lang="<?= sehati_bahasa() ?>">

<head>
  <script src="../assets/js/umum/bahasa.js?v=1"></script>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= sehati_h('sehaTI | Cari') ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.6/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="../assets/css/umum/dasar-aplikasi.css?v=final1" />
  <link rel="icon" type="image/png" sizes="any" href="../assets/gambar/brand_sehaTI.png?v=2">

  <link rel="stylesheet" href="../assets/css/mahasiswa/cari.css">
  <script src="../assets/js/umum/menu-navigasi.js?v=ui20261124c" defer></script>
  <link rel="stylesheet" href="../assets/css/umum/tata-letak.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/responsif-mahasiswa.css?v=ui20261124c">
  <link rel="stylesheet" href="../assets/css/mahasiswa/detail-mahasiswa.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

<body class="aplikasi-mahasiswa">
  <div class="layout">
    <?php require __DIR__ . '/../config/pintasan-mahasiswa.php'; ?>
    <main class="konten-kolom" id="konten" tabindex="-1">
      <div class="isi-halaman">
        <header class="kepala-cari">
          <div>
            <h1><?= sehati_h('Cari') ?></h1>
            <p><?= sehati_h('Temukan postingan, mahasiswa, dan pengumuman di sehaTI.') ?></p>
          </div>
        </header>

        <form class="form-hasil-cari" action="cari.php" method="get" role="search" aria-label="<?= sehati_h('Cari dan saring hasil') ?>">
          <div>
            <label for="kata-kunci"><?= sehati_h('Kata kunci') ?></label>
            <input class="form-control" id="kata-kunci" type="search" autocomplete="off" name="q" maxlength="80"
              placeholder="<?= sehati_h('Contoh: bahasa C') ?>" required value="<?= e($kataKunci) ?>" />
          </div>

          <div>
            <label for="jenis-cari"><?= sehati_h('Kategori') ?></label>
            <select class="form-control" id="jenis-cari" name="jenis">
              <option value="semua" <?= $jenis === 'semua' ? 'selected' : '' ?>><?= sehati_h('Semua') ?></option>
              <option value="postingan" <?= $jenis === 'postingan' ? 'selected' : '' ?>><?= sehati_h('Postingan') ?></option>
              <option value="teman" <?= $jenis === 'teman' ? 'selected' : '' ?>><?= sehati_h('Teman') ?></option>
              <option value="pengumuman" <?= $jenis === 'pengumuman' ? 'selected' : '' ?>><?= sehati_h('Pengumuman') ?></option>
            </select>
          </div>

          <button class="btn-solid theme-primary" type="submit">
            <?= sehati_h('Cari') ?>
          </button>
        </form>

        <p class="ringkasan-cari" id="ringkasan-cari" role="status">
          <?php if ($pesanError !== ''): ?>
            <?= e(sehati_t($pesanError)) ?>
          <?php elseif ($kataKunci !== ''): ?>
            <?= sehati_h('Menampilkan') ?> <?= count($hasilCari) ?> <?= sehati_h('hasil untuk “') ?><?= e($kataKunci) ?>”.
          <?php else: ?>
            <?= sehati_h('Masukkan kata kunci atau coba contoh di bawah.') ?>
          <?php endif; ?>
        </p>

        <?php if ($kataKunci === ''): ?>
          <div class="contoh-cari" id="contoh-cari">
            <a href="cari.php?q=bahasa+C"><?= sehati_h('bahasa C') ?></a>
            <a href="cari.php?q=KOM+A&amp;jenis=teman"><?= sehati_h('KOM A') ?></a>
            <a href="cari.php?q=praktikum"><?= sehati_h('praktikum') ?></a>
          </div>
        <?php endif; ?>

        <?php if ($kataKunci !== '' && $pesanError === '' && !$hasilCari): ?>
          <p class="text-secondary"><?= sehati_h('Belum ada hasil yang cocok. Coba kata lain atau kategori Semua.') ?></p>
        <?php endif; ?>

        <ul class="daftar-hasil-cari" id="hasil-cari" aria-label="<?= sehati_h('Hasil pencarian') ?>">
          <?php foreach ($hasilCari as $item): ?>
            <li>
              <?php if ($item['tautan'] !== null): ?>
                <a class="item-cari" href="<?= e($item['tautan']) ?>">
                <?php else: ?>
                  <div class="item-cari">
                  <?php endif; ?>
                  <?php if (isset($item['avatar_id'])): ?>
                    <?= sehatiAvatar($item['avatar_id'], $item['avatar_nama'], 'sh-avatar-hasil') ?>
                  <?php else: ?><span
                      class="sh-avatar-hasil sh-ikon-hasil"><?= ikonMenu('pengumuman') ?></span><?php endif; ?>
                  <div class="sh-hasil-isi"><span class="label-jenis"><?= e(sehati_t($item['jenis'])) ?></span>
                    <strong><?= e($item['judul']) ?></strong>
                    <small><?= e($item['ringkasan']) ?></small>
                  </div>
                  <?php if ($item['tautan'] !== null): ?>
                </a>
              <?php else: ?>
          </div>
        <?php endif; ?>
        </li>
      <?php endforeach; ?>
      </ul>
  </div>
  </main>
  </div>

</body>

</html>