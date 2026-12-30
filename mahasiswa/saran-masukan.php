<?php
// Pengiriman saran kepada admin dan riwayat masukan pribadi. Kategori, panjang isi, token, dan batas aktivitas diperiksa sebelum penyimpanan.
require_once __DIR__ . '/../config/avatar-mahasiswa.php';
// Sesi mahasiswa dan pemeriksaan status akun.
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('mahasiswa');

sehati_perlu_login('mahasiswa', '../akun/login.php');

header('Cache-Control: no-store, private');
require __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/fungsi-batas.php';

$idSaya = (int) $_SESSION['mahasiswa_id'];
$cekAkun = $pdo->prepare(
  'SELECT id, nama, angkatan, status, wajib_ganti_sandi
     FROM mahasiswa WHERE id = :id LIMIT 1'
);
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

// Token formulir saran dan masukan.
if (empty($_SESSION['csrf_masukan'])) {
  $_SESSION['csrf_masukan'] = bin2hex(random_bytes(32));
}

// Pengamanan teks dan validasi panjang judul serta isi.
function amanMasukan(string $teks): string
{
  return htmlspecialchars($teks, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Memeriksa apakah teks memiliki format dan panjang karakter Unicode yang sesuai batas isian.
function panjangMasukanValid(string $teks, int $maksimal): bool
{
  return preg_match('/\A.{1,' . $maksimal . '}\z/us', $teks) === 1;
}

// Pilihan kategori dan nilai awal formulir masukan.
$kategoriValid = ['Saran fitur', 'Laporan masalah', 'Masukan umum'];
$kategori = '';
$judul = '';
$isi = '';
$pesan = $_SESSION['flash_masukan'] ?? '';
$jenisPesan = $pesan !== '' ? 'success' : 'danger';
unset($_SESSION['flash_masukan']);

// Validasi kategori, panjang masukan, dan jeda antarpermintaan.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
  $kategori = is_string($_POST['kategori'] ?? null) ? trim($_POST['kategori']) : '';
  $judul = is_string($_POST['judul'] ?? null) ? trim($_POST['judul']) : '';
  $isi = is_string($_POST['isi'] ?? null) ? trim(str_replace(["\r\n", "\r"], "\n", $_POST['isi'])) : '';

  if (!hash_equals($_SESSION['csrf_masukan'], $token)) {
    http_response_code(403);
    $pesan = 'Muat ulang halaman, lalu coba lagi.';
  } elseif (!in_array($kategori, $kategoriValid, true)) {
    $pesan = 'Pilih kategori masukan yang tersedia.';
  } elseif (!panjangMasukanValid($judul, 80) || !panjangMasukanValid($isi, 1000)) {
    $pesan = 'Isi judul (maksimal 80 karakter) dan masukan (maksimal 1.000 karakter).';
  } elseif (time() - (int) ($_SESSION['waktu_masukan'] ?? 0) < 30) {
    $pesan = 'Masukan baru bisa dikirim lagi setelah 30 detik.';
  } else {
    try {
      // Penyimpanan masukan atas nama mahasiswa yang sedang masuk.
      if (!sehatiBatasAkun($pdo, $idSaya, 'saran', 1, 30))
        throw new DomainException('Masukan baru bisa dikirim lagi setelah 30 detik.');
      $simpan = $pdo->prepare(
        'INSERT INTO saran_masukan (mahasiswa_id, kategori, judul, isi, status)
                 VALUES (:mahasiswa_id, :kategori, :judul, :isi, :status)'
      );
      $simpan->execute([
        'mahasiswa_id' => $idSaya,
        'kategori' => $kategori,
        'judul' => $judul,
        'isi' => $isi,
        'status' => 'belum_dibaca'
      ]);

      $_SESSION['waktu_masukan'] = time();
      $_SESSION['flash_masukan'] = 'Masukan berhasil dikirim. Terima kasih!';
      header('Location: saran-masukan.php#status-masukan', true, 303);
      exit;
    } catch (DomainException $e) {
      $pesan = $e->getMessage();
    } catch (PDOException $e) {
      error_log('sehaTI Saran Masukan: ' . $e->getMessage());
      $pesan = 'Masukan belum berhasil dikirim. Silakan coba lagi.';
    }
  }
}

// Riwayat pribadi: terbaru dahulu, 10 masukan per halaman.
$riwayat = [];
$jumlahMasukan = 0;
$jumlahHalaman = 1;
$halaman = max(1, (int) filter_var($_GET['halaman'] ?? 1, FILTER_VALIDATE_INT));
$galatRiwayat = false;
try {
  $hitung = $pdo->prepare('SELECT COUNT(*) FROM saran_masukan WHERE mahasiswa_id = :saya');
  $hitung->execute(['saya' => $idSaya]);
  $jumlahMasukan = (int) $hitung->fetchColumn();
  $jumlahHalaman = max(1, (int) ceil($jumlahMasukan / 10));
  $halaman = min($halaman, $jumlahHalaman);
  $offset = ($halaman - 1) * 10;
  $ambil = $pdo->prepare('SELECT id, kategori, judul, isi, status, dibuat_pada
        FROM saran_masukan WHERE mahasiswa_id = :saya
        ORDER BY dibuat_pada DESC, id DESC LIMIT 10 OFFSET :offset');
  $ambil->bindValue(':saya', $idSaya, PDO::PARAM_INT);
  $ambil->bindValue(':offset', $offset, PDO::PARAM_INT);
  $ambil->execute();
  $riwayat = $ambil->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  error_log('sehaTI riwayat masukan: ' . $e->getMessage());
  $galatRiwayat = true;
}

// Memformat waktu pengiriman atau pembacaan masukan dalam bahasa Indonesia.
function tanggalMasukan(string $nilai): string
{
  $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  $waktu = strtotime($nilai);
  if ($nilai === '' || $waktu === false)
    return 'Waktu tidak tersedia';
  return date('j', $waktu) . ' ' . $bulan[(int) date('n', $waktu)] . ' ' . date('Y', $waktu) . ' · ' . date('H.i', $waktu);
}
?>
<!doctype html>
<html lang="<?= sehati_bahasa() ?>">

<head>
  <script src="../assets/js/umum/bahasa.js?v=1"></script>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= sehati_h('sehaTI | Saran & Masukan') ?></title>
  <link rel="icon" type="image/png" href="../assets/gambar/brand_sehaTI.png?v=2">
  <link rel="stylesheet" href="../assets/css/umum/dasar-aplikasi.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/tata-letak.css?v=final1">
  <script src="../assets/js/umum/menu-navigasi.js?v=ui20261124c" defer></script>
  <link rel="stylesheet" href="../assets/css/mahasiswa/saran-masukan.css">
  <link rel="stylesheet" href="../assets/css/umum/responsif-mahasiswa.css?v=ui20261124c">
  <link rel="stylesheet" href="../assets/css/mahasiswa/detail-mahasiswa.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

<body class="aplikasi-mahasiswa halaman-saran-masukan">
  <div class="layout">
    <?php require __DIR__ . '/../config/pintasan-mahasiswa.php'; ?>
    <main id="konten" class="konten-kolom" tabindex="-1">
      <div class="isi-halaman">
        <div class="sm-wrap">
          <header class="sm-head">
            <h1><?= sehati_h('Saran & Masukan') ?></h1>
            <p><?= sehati_h('Bantu kami mengembangkan sehaTI menjadi lebih baik.') ?></p>
          </header>
          <?php if ($pesan !== ''): ?>
            <p id="status-masukan" class="sm-notice <?= $jenisPesan === 'danger' ? 'sm-error' : '' ?>"
              role="<?= $jenisPesan === 'danger' ? 'alert' : 'status' ?>"><?= amanMasukan(sehati_t($pesan)) ?></p>
          <?php endif; ?>
          <section class="sm-card" aria-labelledby="sm-form-title">
            <h2 id="sm-form-title"><?= sehati_h('Kirim masukan') ?></h2>
            <p><?= sehati_h('Masukanmu hanya dapat dilihat oleh kamu dan admin.') ?></p>
            <form class="sm-form" id="form-masukan" method="post" action="saran-masukan.php#status-masukan">
              <input type="hidden" name="csrf_token" value="<?= amanMasukan($_SESSION['csrf_masukan']) ?>">
              <div class="sm-field">
                <label for="kategori-masukan"><?= sehati_h('Kategori') ?></label>
                <select id="kategori-masukan" name="kategori" required>
                  <option value="" <?= $kategori === '' ? 'selected' : '' ?> disabled><?= sehati_h('Pilih kategori') ?></option>
                  <?php foreach ($kategoriValid as $pilihan): ?>
                    <option value="<?= amanMasukan($pilihan) ?>" <?= $kategori === $pilihan ? 'selected' : '' ?>>
                      <?= amanMasukan(sehati_t($pilihan)) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="sm-field">
                <label for="judul-masukan"><?= sehati_h('Judul') ?></label>
                <input id="judul-masukan" name="judul" type="text" maxlength="80" value="<?= amanMasukan($judul) ?>"
                  placeholder="<?= sehati_h('Tulis judul masukan') ?>" required>
              </div>
              <div class="sm-field">
                <label for="isi-masukan"><?= sehati_h('Isi masukan') ?></label>
                <textarea id="isi-masukan" name="isi" rows="5" maxlength="1000"
                  aria-describedby="petunjuk-masukan sm-count" placeholder="<?= sehati_h('Ceritakan saran atau masalahmu...') ?>"
                  required><?= amanMasukan($isi) ?></textarea>
                <div class="sm-hint">
                  <span id="petunjuk-masukan"><?= sehati_h('Jika melaporkan masalah, sebutkan halaman dan kendala yang kamu alami.') ?></span>
                  <span id="sm-count" class="sm-count"><?= preg_match_all('/./us', $isi) ?: 0 ?> / 1000</span>
                </div>
              </div>
              <div class="sm-actions">
                <button class="sm-send" type="submit"><?= sehati_h('Kirim masukan') ?></button>
              </div>
            </form>
          </section>
          <section class="sm-history" id="hasil-masukan" aria-labelledby="sm-history-title">
            <div class="sm-history-head">
              <h2 id="sm-history-title"><?= sehati_h('Riwayat masukan') ?></h2><?php if (!$galatRiwayat): ?><small><?= $jumlahMasukan ?>
                  <?= sehati_h('masukan') ?></small><?php endif; ?>
            </div>
            <?php if ($galatRiwayat): ?>
              <p class="sm-notice sm-error" role="alert"><?= sehati_h('Riwayat belum dapat dimuat. Silakan muat ulang halaman.') ?></p>
            <?php elseif (!$riwayat): ?>
              <div class="sm-empty"><strong><?= sehati_h('Belum ada masukan') ?></strong><?= sehati_h('Masukan yang kamu kirim akan tampil di sini.') ?></div>
            <?php else: ?>
              <div class="sm-list">
                <?php foreach ($riwayat as $item):
                  $dibaca = $item['status'] === 'sudah_dibaca'; ?>
                  <article class="sm-item">
                    <div class="sm-item-head"><span class="sm-category"><?= amanMasukan(sehati_t($item['kategori'])) ?></span><span
                        class="sm-state <?= $dibaca ? 'sm-read' : '' ?>"><?= $dibaca ? sehati_t('Sudah dibaca admin') : sehati_t('Belum dibaca') ?></span>
                    </div>
                    <h3><?= amanMasukan($item['judul']) ?></h3>
                    <time
                      datetime="<?= amanMasukan(str_replace(' ', 'T', (string) $item['dibuat_pada'])) ?>"><?= amanMasukan(tanggalMasukan((string) $item['dibuat_pada'])) ?></time>
                    <p><?= amanMasukan($item['isi']) ?></p>
                  </article>
                <?php endforeach; ?>
              </div>
              <?php if ($jumlahHalaman > 1): ?>
                <nav class="sm-pages" aria-label="<?= sehati_h('Halaman riwayat masukan') ?>">
                  <?php if ($halaman > 1): ?><a
                      href="?halaman=<?= $halaman - 1 ?>#hasil-masukan"><?= sehati_h('Sebelumnya') ?></a><?php else: ?><span></span><?php endif; ?>
                  <span><?= sehati_h('Halaman') ?> <?= $halaman ?> <?= sehati_h('dari') ?> <?= $jumlahHalaman ?></span>
                  <?php if ($halaman < $jumlahHalaman): ?><a
                      href="?halaman=<?= $halaman + 1 ?>#hasil-masukan"><?= sehati_h('Berikutnya') ?></a><?php else: ?><span></span><?php endif; ?>
                </nav>
              <?php endif; ?>
            <?php endif; ?>
          </section>
        </div>
      </div>
    </main>
  </div>
  <script src="../assets/js/mahasiswa/saran-masukan.js"></script>
</body>

</html>