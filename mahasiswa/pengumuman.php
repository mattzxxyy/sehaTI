<?php
// Daftar pengumuman admin dengan pagination dan pencarian posisi pengumuman yang dituju oleh tautan notifikasi.
require_once __DIR__ . '/../config/avatar-mahasiswa.php';
// Akses hanya untuk mahasiswa dengan akun aktif.
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('mahasiswa');
sehati_perlu_login('mahasiswa', '../akun/login.php');

header('Cache-Control: no-store, private');
require __DIR__ . '/../config/koneksi.php';

$idSaya = (int) $_SESSION['mahasiswa_id'];
$cekAkun = $pdo->prepare('SELECT id, nama, angkatan, status, wajib_ganti_sandi
    FROM mahasiswa WHERE id = :id LIMIT 1');
$cekAkun->execute(['id' => $idSaya]);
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

// Mengamankan teks pengumuman agar karakter khusus tidak diproses sebagai HTML.
function amanPengumuman(string $teks): string
{
  return htmlspecialchars($teks, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Memformat tanggal pengumuman agar mudah dibaca mahasiswa.
function tanggalPengumuman(string $nilai): string
{
  $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  $waktu = strtotime($nilai);
  if ($nilai === '' || $waktu === false)
    return 'Waktu tidak tersedia';
  return date('j', $waktu) . ' ' . $bulan[(int) date('n', $waktu)] . ' ' . date('Y', $waktu) . ' · ' . date('H.i', $waktu);
}

// Tautan notifikasi lama maupun baru: pengumuman.php?ref=pengumuman-ID.
$ref = is_string($_GET['ref'] ?? null) ? $_GET['ref'] : '';
$idTujuan = 0;
if (preg_match('/\Apengumuman-([1-9][0-9]{0,9})\z/D', $ref, $cocok) === 1) {
  $idTujuan = (int) filter_var($cocok[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
}

$perHalaman = 10;
$halaman = max(1, (int) filter_var($_GET['halaman'] ?? 1, FILTER_VALIDATE_INT));
$jumlahHalaman = 1;
$pengumuman = [];
$galat = false;
$tujuanHilang = $ref !== '' && $idTujuan === 0;
try {
  $jumlah = (int) $pdo->query('SELECT COUNT(*) FROM pengumuman')->fetchColumn();
  $jumlahHalaman = max(1, (int) ceil($jumlah / $perHalaman));

  // Temukan halaman tempat pengumuman tujuan berada, termasuk pengumuman lama.
  if ($idTujuan > 0) {
    $ambilTujuan = $pdo->prepare('SELECT id, dibuat_pada FROM pengumuman WHERE id = :id LIMIT 1');
    $ambilTujuan->execute(['id' => $idTujuan]);
    $tujuan = $ambilTujuan->fetch(PDO::FETCH_ASSOC);
    if ($tujuan) {
      $hitung = $pdo->prepare('SELECT COUNT(*) FROM pengumuman
                WHERE dibuat_pada > :tanggal_baru
                   OR (dibuat_pada = :tanggal_sama AND id > :id)');
      $hitung->execute(['tanggal_baru' => $tujuan['dibuat_pada'], 'tanggal_sama' => $tujuan['dibuat_pada'], 'id' => $idTujuan]);
      $halaman = intdiv((int) $hitung->fetchColumn(), $perHalaman) + 1;
    } else {
      $idTujuan = 0;
      $tujuanHilang = true;
    }
  }

  $halaman = min($halaman, $jumlahHalaman);
  $offset = ($halaman - 1) * $perHalaman;
  $ambil = $pdo->prepare('SELECT id, judul, kategori, isi, dibuat_pada FROM pengumuman
        ORDER BY dibuat_pada DESC, id DESC LIMIT :batas OFFSET :offset');
  $ambil->bindValue(':batas', $perHalaman, PDO::PARAM_INT);
  $ambil->bindValue(':offset', $offset, PDO::PARAM_INT);
  $ambil->execute();
  $pengumuman = $ambil->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  error_log('sehaTI Pengumuman: ' . $e->getMessage());
  $galat = true;
}
?>
<!doctype html>
<html lang="<?= sehati_bahasa() ?>">

<head>
  <script src="../assets/js/umum/bahasa.js?v=1"></script>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= sehati_h('sehaTI | Pengumuman') ?></title>
  <link rel="icon" type="image/png" href="../assets/gambar/brand_sehaTI.png?v=2">
  <link rel="stylesheet" href="../assets/css/umum/dasar-aplikasi.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/tata-letak.css?v=final1">
  <script src="../assets/js/umum/menu-navigasi.js?v=ui20261124c" defer></script>
  <link rel="stylesheet" href="../assets/css/mahasiswa/pengumuman.css">
  <link rel="stylesheet" href="../assets/css/umum/responsif-mahasiswa.css?v=ui20261124c">
  <link rel="stylesheet" href="../assets/css/mahasiswa/detail-mahasiswa.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

<body class="aplikasi-mahasiswa halaman-pengumuman">
  <div class="layout">
    <?php require __DIR__ . '/../config/pintasan-mahasiswa.php'; ?>
    <main class="konten-kolom" id="konten" tabindex="-1">
      <div class="isi-halaman">
        <div class="pg-wrap">
          <header class="pg-head">
            <h1><?= sehati_h('Pengumuman') ?></h1>
            <p><?= sehati_h('Informasi akademik dan kegiatan mahasiswa TI.') ?></p>
          </header>
          <?php if ($galat): ?>
            <p class="pg-notice pg-error" role="alert"><?= sehati_h('Pengumuman belum dapat dimuat. Silakan muat ulang halaman.') ?></p>
          <?php else: ?>
            <?php if ($tujuanHilang): ?>
              <p class="pg-notice" role="status"><?= sehati_h('Pengumuman yang kamu cari sudah tidak tersedia. Kamu tetap dapat membaca pengumuman lainnya.') ?></p><?php endif; ?>
            <?php if (!$pengumuman): ?>
              <section class="pg-empty" aria-label="<?= sehati_h('Belum ada pengumuman') ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"
                  stroke-linejoin="round" aria-hidden="true">
                  <path d="M3 9v6h4l4 4v-4l10 3V6L7 9H3Z" />
                  <path d="m6 15 2 5h3" />
                </svg>
                <strong><?= sehati_h('Belum ada pengumuman') ?></strong>
                <span><?= sehati_h('Informasi terbaru dari admin sehaTI akan tampil di sini.') ?></span>
              </section>
            <?php else: ?>
              <section class="pg-list" aria-label="<?= sehati_h('Daftar pengumuman') ?>">
                <?php foreach ($pengumuman as $item):
                  $id = (int) $item['id'];
                  $kelasKategori = match ($item['kategori']) { 'Akademik' => 'pg-akademik', 'Kegiatan' => 'pg-kegiatan', default => 'pg-informasi'};
                  $dipilih = $id === $idTujuan;
                  ?>
                  <article id="pengumuman-<?= $id ?>" class="pg-card<?= $dipilih ? ' pg-tujuan' : '' ?>"
                    aria-labelledby="judul-pengumuman-<?= $id ?>" <?= $dipilih ? ' tabindex="-1"' : '' ?>>
                    <div class="pg-meta">
                      <span class="pg-label <?= $kelasKategori ?>"><?= amanPengumuman(sehati_t($item['kategori'])) ?></span>
                      <time
                        datetime="<?= amanPengumuman(str_replace(' ', 'T', (string) $item['dibuat_pada'])) ?>"><?= amanPengumuman(tanggalPengumuman((string) $item['dibuat_pada'])) ?></time>
                    </div>
                    <h2 id="judul-pengumuman-<?= $id ?>"><?= amanPengumuman($item['judul']) ?></h2>
                    <p class="pg-isi"><?= amanPengumuman($item['isi']) ?></p>
                    <footer class="pg-author"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 22s8-4 8-12V5l-8-3-8 3v5c0 8 8 12 8 12Z" />
                        <path d="m9 12 2 2 4-4" />
                      </svg><?= sehati_h('Admin sehaTI') ?></footer>
                  </article>
                <?php endforeach; ?>
              </section>
              <?php if ($jumlahHalaman > 1): ?>
                <nav class="pg-pages" aria-label="<?= sehati_h('Halaman pengumuman') ?>">
                  <?php if ($halaman > 1): ?><a href="?halaman=<?= $halaman - 1 ?>" rel="prev"><?= sehati_h('‹ Sebelumnya') ?></a><?php else: ?><span></span><?php endif; ?>
                  <span class="pg-page-number"><?= sehati_h('Halaman') ?> <?= $halaman ?> <?= sehati_h('dari') ?> <?= $jumlahHalaman ?></span>
                  <?php if ($halaman < $jumlahHalaman): ?><a href="?halaman=<?= $halaman + 1 ?>" rel="next"><?= sehati_h('Berikutnya ›') ?></a><?php else: ?><span></span><?php endif; ?>
                </nav>
              <?php endif; ?>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
    </main>
  </div>
  <?php if ($idTujuan > 0 && !$galat): ?>
    <script src="../assets/js/mahasiswa/pengumuman.js?v=final1"></script>
  <?php endif; ?>
</body>

</html>