<?php
// Pengelolaan pertemanan: pencarian, permintaan, penerimaan, penolakan, pembatalan, dan penghapusan hubungan.
require_once __DIR__ . '/../config/avatar-mahasiswa.php';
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

if (empty($_SESSION['csrf_teman'])) {
  $_SESSION['csrf_teman'] = bin2hex(random_bytes(32));
}

// Mengamankan nilai identitas dan teks teman sebelum ditampilkan pada HTML.
function eTeman(string $nilai): string
{
  return htmlspecialchars($nilai, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Meneruskan nama ke fungsi inisial bersama untuk menjaga konsistensi avatar.
function inisialTeman(string $nama): string
{
  return sehatiInisial($nama);
}

// Pilihan daftar juga dipakai saat kembali dari tindakan pertemanan.
$pesanError = '';
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (!preg_match('/^.{0,80}$/us', $q)) {
  $q = '';
  $pesanError = 'Pencarian maksimal 80 karakter.';
}

$bagian = $_GET['bagian'] ?? null;
if (!in_array($bagian, ['daftar', 'permintaan', 'temukan'], true)) {
  $ref = is_string($_GET['ref'] ?? null) ? $_GET['ref'] : '';
  $bagian = isset($_GET['q']) ? 'temukan' : 'daftar';
  if (preg_match('/^permintaan_teman-[0-9]+$/D', $ref)) {
    $bagian = 'permintaan';
  }
}
$parameter = ['bagian' => $bagian];
if ($bagian === 'temukan' && $q !== '') {
  $parameter['q'] = $q;
}
$urlDaftar = 'teman.php?' . http_build_query($parameter);

// Semua tindakan memakai POST, token CSRF, dan ID mahasiswa dari session.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
  if (!hash_equals($_SESSION['csrf_teman'], $token)) {
    http_response_code(403);
    exit('Muat ulang halaman, lalu coba lagi.');
  }

  $aksi = is_string($_POST['aksi'] ?? null) ? $_POST['aksi'] : '';
  if (!in_array($aksi, ['kirim', 'terima', 'tolak', 'batal', 'hapus'], true)) {
    http_response_code(400);
    exit('Tindakan ini tidak dapat dilakukan.');
  }
  $pesan = 'Tidak ada perubahan.';
  $jenis = 'warning';

  // Batas aktivitas berlaku untuk permintaan dan tindakan pertemanan sebelum operasi database.
  try {
    if (!sehatiBatasAkun($pdo, $idSaya, 'teman-' . $aksi, $aksi === 'kirim' ? 15 : 40, 600)) {
      $pesan = 'Terlalu banyak tindakan pertemanan. Coba lagi nanti.';
    } elseif ($aksi === 'kirim') {
      $idTujuan = filter_var($_POST['target_id'] ?? null, FILTER_VALIDATE_INT);
      // Pengiriman permintaan memeriksa penerima aktif, bukan diri sendiri, dan hubungan yang mungkin sudah ada.
      if (!$idTujuan || $idTujuan === $idSaya) {
        $pesan = 'Pilih mahasiswa yang ingin kamu tambahkan sebagai teman.';
      } else {
        $pdo->beginTransaction();
        $kunci = $pdo->prepare('SELECT id FROM mahasiswa WHERE id=? FOR UPDATE');
        $kunci->execute([min($idSaya, $idTujuan)]);
        $kunci->fetchColumn();
        $kunci->execute([max($idSaya, $idTujuan)]);
        $kunci->fetchColumn();
        $cek = $pdo->prepare(
          "SELECT id FROM mahasiswa WHERE id = :id AND status = 'aktif' LIMIT 1"
        );
        $cek->execute(['id' => $idTujuan]);
        if (!$cek->fetch()) {
          $pesan = 'Mahasiswa tidak ditemukan atau belum aktif.';
        } else {
          // Hubungan diperiksa pada kedua arah pengirim-penerima untuk mencegah permintaan ganda.
          $cekHubungan = $pdo->prepare(
            'SELECT id, pengirim_id, penerima_id, status
                         FROM pertemanan
                         WHERE (pengirim_id = :dari1 AND penerima_id = :ke1)
                            OR (pengirim_id = :ke2 AND penerima_id = :dari2)
                         LIMIT 1'
          );
          $cekHubungan->execute([
            'dari1' => $idSaya,
            'ke1' => $idTujuan,
            'ke2' => $idTujuan,
            'dari2' => $idSaya
          ]);
          $hubungan = $cekHubungan->fetch();
          if ($hubungan) {
            $pesan = $hubungan['status'] === 'diterima'
              ? 'Kamu sudah berteman dengan mahasiswa tersebut.'
              : 'Permintaan pertemanan sudah ada. Periksa daftar permintaan.';
          } else {
            $kirim = $pdo->prepare(
              "INSERT INTO pertemanan (pengirim_id, penerima_id, status)
                             VALUES (:dari, :ke, 'menunggu')"
            );
            $kirim->execute(['dari' => $idSaya, 'ke' => $idTujuan]);
            $pesan = 'Permintaan pertemanan berhasil dikirim.';
            $jenis = 'success';
          }
        }
      }
      if ($pdo->inTransaction())
        $pdo->commit();
    } elseif (in_array($aksi, ['terima', 'tolak', 'batal', 'hapus'], true)) {
      $idHubungan = filter_var($_POST['hubungan_id'] ?? null, FILTER_VALIDATE_INT);
      // Tindakan terhadap hubungan yang ada dibatasi menurut ID, peran pengirim atau penerima, serta status hubungan.
      if (!$idHubungan) {
        $pesan = 'Permintaan tidak dapat diproses.';
      } else {
        if ($aksi === 'terima') {
          $stmt = $pdo->prepare(
            "UPDATE pertemanan SET status = 'diterima'
                         WHERE id = :id AND penerima_id = :saya AND status = 'menunggu'"
          );
          $stmt->execute(['id' => $idHubungan, 'saya' => $idSaya]);
          $pesan = $stmt->rowCount() ? 'Permintaan diterima. Sekarang kalian berteman.' : 'Permintaan sudah tidak tersedia.';
        } elseif ($aksi === 'tolak') {
          $stmt = $pdo->prepare(
            "DELETE FROM pertemanan
                         WHERE id = :id AND penerima_id = :saya AND status = 'menunggu'"
          );
          $stmt->execute(['id' => $idHubungan, 'saya' => $idSaya]);
          $pesan = $stmt->rowCount() ? 'Permintaan pertemanan ditolak.' : 'Permintaan sudah tidak tersedia.';
        } elseif ($aksi === 'batal') {
          $stmt = $pdo->prepare(
            "DELETE FROM pertemanan
                         WHERE id = :id AND pengirim_id = :saya AND status = 'menunggu'"
          );
          $stmt->execute(['id' => $idHubungan, 'saya' => $idSaya]);
          $pesan = $stmt->rowCount() ? 'Permintaan pertemanan dibatalkan.' : 'Permintaan sudah tidak tersedia.';
        } else { // hapus pertemanan, boleh dilakukan oleh salah satu teman
          $stmt = $pdo->prepare(
            "DELETE FROM pertemanan
                         WHERE id = :id AND status = 'diterima'
                           AND (pengirim_id = :saya1 OR penerima_id = :saya2)"
          );
          $stmt->execute(['id' => $idHubungan, 'saya1' => $idSaya, 'saya2' => $idSaya]);
          $pesan = $stmt->rowCount() ? 'Pertemanan berhasil dihapus.' : 'Pertemanan sudah tidak tersedia.';
        }
        $jenis = $stmt->rowCount() ? 'success' : 'warning';
      }
    } else {
      $pesan = 'Tindakan ini tidak dapat dilakukan.';
    }
  } catch (PDOException $kesalahan) {
    if ($pdo->inTransaction())
      $pdo->rollBack();
    error_log('sehaTI pertemanan: ' . $kesalahan->getMessage());
    $pesan = 'Tindakan belum berhasil. Coba lagi nanti.';
    $jenis = 'danger';
  }

  $_SESSION['pesan_teman'] = ['isi' => $pesan, 'jenis' => $jenis];
  header('Location: ' . $urlDaftar, true, 303);
  exit;
}

$pesanTeman = $_SESSION['pesan_teman'] ?? null;
unset($_SESSION['pesan_teman']);
$permintaanMasuk = [];
$permintaanKeluar = [];
$daftarTeman = [];
$calonTeman = [];
$gagalMuat = false;


// Daftar teman, permintaan, dan hasil pencarian dibentuk dari hubungan akun yang sedang masuk.
try {
  $stmt = $pdo->prepare(
    "SELECT p.id AS hubungan_id, m.id AS mahasiswa_id, m.nama, m.angkatan, m.kom, m.minat, m.bio
         FROM pertemanan p
         JOIN mahasiswa m ON m.id = p.pengirim_id
         WHERE p.penerima_id = :saya AND p.status = 'menunggu' AND m.status = 'aktif'
         ORDER BY p.dibuat_pada DESC, p.id DESC LIMIT 50"
  );
  $stmt->execute(['saya' => $idSaya]);
  $permintaanMasuk = $stmt->fetchAll();

  $stmt = $pdo->prepare(
    "SELECT p.id AS hubungan_id, m.id AS mahasiswa_id, m.nama, m.angkatan, m.kom, m.minat, m.bio
         FROM pertemanan p
         JOIN mahasiswa m ON m.id = p.penerima_id
         WHERE p.pengirim_id = :saya AND p.status = 'menunggu' AND m.status = 'aktif'
         ORDER BY p.dibuat_pada DESC, p.id DESC LIMIT 50"
  );
  $stmt->execute(['saya' => $idSaya]);
  $permintaanKeluar = $stmt->fetchAll();

  $stmt = $pdo->prepare(
    "SELECT p.id AS hubungan_id, m.id AS mahasiswa_id, m.nama, m.angkatan, m.kom, m.minat, m.bio
         FROM pertemanan p
         JOIN mahasiswa m ON m.id = CASE
             WHEN p.pengirim_id = :pemilik THEN p.penerima_id
             ELSE p.pengirim_id END
         WHERE (p.pengirim_id = :saya1 OR p.penerima_id = :saya2)
           AND p.status = 'diterima' AND m.status = 'aktif'
         ORDER BY m.nama ASC LIMIT 100"
  );
  $stmt->execute(['pemilik' => $idSaya, 'saya1' => $idSaya, 'saya2' => $idSaya]);
  $daftarTeman = $stmt->fetchAll();

  $pola = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
  $stmt = $pdo->prepare(
    "SELECT m.id AS mahasiswa_id, m.nama, m.angkatan, m.kom, m.minat, m.bio
         FROM mahasiswa m
         WHERE m.status = 'aktif' AND m.id <> :saya
           AND (m.nama LIKE :nama OR m.nim LIKE :nim OR m.kom LIKE :kom)
           AND NOT EXISTS (
               SELECT 1 FROM pertemanan p
               WHERE (p.pengirim_id = m.id AND p.penerima_id = :saya1)
                  OR (p.penerima_id = m.id AND p.pengirim_id = :saya2)
           )
         ORDER BY m.nama ASC LIMIT 30"
  );
  $stmt->execute([
    'saya' => $idSaya,
    'nama' => $pola,
    'nim' => $pola,
    'kom' => $pola,
    'saya1' => $idSaya,
    'saya2' => $idSaya
  ]);
  $calonTeman = $stmt->fetchAll();
} catch (PDOException $kesalahan) {
  $gagalMuat = true;
  error_log('sehaTI daftar teman: ' . $kesalahan->getMessage());
  $pesanError = 'Daftar teman belum dapat dimuat. Coba lagi nanti.';
}

// Formulir kecil ini dipakai oleh setiap aksi agar token dan ID selalu ikut terkirim.
function tombolPertemanan(string $aksi, array $orang, string $urlDaftar): void
{
  $pilihan = [
    'kirim' => ['Tambah teman', 'utama', 'tambah'],
    'terima' => ['Terima', 'utama', 'cek'],
    'tolak' => ['Tolak', 'biasa', ''],
    'batal' => ['Batalkan', 'biasa', ''],
    'hapus' => ['Hapus teman', 'hapus', ''],
  ];
  [$label, $gaya, $ikon] = $pilihan[$aksi];
  $nama = (string) $orang['nama'];
  $konfirmasi = match ($aksi) {
    'hapus' => sehati_bahasa() === 'en' ? 'Remove ' . $nama . ' from your friends list?' : 'Hapus ' . $nama . ' dari daftar temanmu?',
    'tolak' => sehati_bahasa() === 'en' ? 'Reject friend request from ' . $nama . '?' : 'Tolak permintaan pertemanan dari ' . $nama . '?',
    default => '',
  };
  ?>
  <form method="post" action="<?= eTeman($urlDaftar) ?>" <?php if ($konfirmasi !== ''): ?>data-konfirmasi="<?= eTeman($konfirmasi) ?>" <?php endif; ?>>
    <input type="hidden" name="csrf_token" value="<?= eTeman($_SESSION['csrf_teman']) ?>">
    <input type="hidden" name="aksi" value="<?= eTeman($aksi) ?>">
    <?php if ($aksi === 'kirim'): ?>
      <input type="hidden" name="target_id" value="<?= (int) $orang['mahasiswa_id'] ?>">
    <?php else: ?>
      <input type="hidden" name="hubungan_id" value="<?= (int) $orang['hubungan_id'] ?>">
    <?php endif; ?>
    <button class="<?= $aksi === 'hapus' ? 'tm-action tm-btn-unfriend' : 'tm-tombol tm-' . eTeman($gaya) ?>"
      type="submit">
      <?= eTeman(sehati_t($label)) ?><span class="tm-sr"> · <?= eTeman($nama) ?></span>
    </button>
  </form>
  <?php
}

// Merender daftar orang sesuai jenis hubungan dan menampilkan tindakan yang relevan.
function daftarOrang(array $daftar, string $jenis, string $urlDaftar): void
{
  ?>
  <ul class="tm-daftar">
    <?php foreach ($daftar as $orang): ?>
      <?php
      $id = (int) $orang['mahasiswa_id'];
      $nama = (string) $orang['nama'];
      $angkatan = trim((string) ($orang['angkatan'] ?? ''));
      $kom = trim((string) ($orang['kom'] ?? ''));
      $keterangan = array_filter([$angkatan === '' ? '' : sehati_t('Angkatan') . ' ' . $angkatan, $kom]);
      $meta = $keterangan ? implode(' · ', $keterangan) : sehati_t('Teknologi Informasi');
      $minat = trim((string) ($orang['minat'] ?? ''));
      $bio = trim((string) ($orang['bio'] ?? ''));
      $adaDetail = $minat !== '' || $bio !== '';
      ?>
      <li class="tm-orang">
        <?= sehatiAvatar($id, $nama, 'tm-avatar') ?>
        <div class="tm-identitas">
          <?php if ($adaDetail): ?>
            <details>
              <summary>
                <span class="tm-nama"><?= eTeman($nama) ?>       <?= ikonMenu('panah') ?></span>
                <small class="tm-meta"><?= eTeman($meta) ?></small>
              </summary>
              <div class="tm-rincian">
                <?php if ($bio !== ''): ?>
                  <p><?= eTeman($bio) ?></p><?php endif; ?>
                <?php if ($minat !== ''): ?>
                  <p><strong><?= sehati_h('Minat') ?></strong> · <?= eTeman($minat) ?></p><?php endif; ?>
              </div>
            </details>
          <?php else: ?>
            <span class="tm-nama"><?= eTeman($nama) ?></span>
            <small class="tm-meta"><?= eTeman($meta) ?></small>
          <?php endif; ?>
        </div>
        <div class="tm-aksi<?= $jenis === 'diterima' ? ' tm-aksi-berteman' : '' ?>">
          <?php if ($jenis === 'diterima'): ?>
            <a class="tm-action tm-btn-message" href="pesan.php?teman=<?= $id ?>#panel-chat"
              aria-label="<?= sehati_h('Kirim pesan kepada') ?> <?= eTeman($nama) ?>">
              <span><?= sehati_h('Pesan') ?></span>
            </a>
            <?php tombolPertemanan('hapus', $orang, $urlDaftar); ?>
          <?php elseif ($jenis === 'masuk'): ?>
            <?php tombolPertemanan('terima', $orang, $urlDaftar); ?>
            <?php tombolPertemanan('tolak', $orang, $urlDaftar); ?>
          <?php elseif ($jenis === 'keluar'): ?>
            <?php tombolPertemanan('batal', $orang, $urlDaftar); ?>
          <?php else: ?>
            <?php tombolPertemanan('kirim', $orang, $urlDaftar); ?>
          <?php endif; ?>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php
}
?>
<!doctype html>
<html lang="<?= sehati_bahasa() ?>">

<head>
  <script src="../assets/js/umum/bahasa.js?v=1"></script>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= sehati_h('Teman | sehaTI') ?></title>
  <link rel="icon" type="image/png" href="../assets/gambar/brand_sehaTI.png?v=2">
  <link rel="stylesheet" href="../assets/css/umum/dasar-aplikasi.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/tata-letak.css?v=final1">
  <script src="../assets/js/umum/menu-navigasi.js?v=ui20261124c" defer></script>
  <link rel="stylesheet" href="../assets/css/mahasiswa/teman.css">
  <link rel="stylesheet" href="../assets/css/umum/responsif-mahasiswa.css?v=ui20261124c">
  <link rel="stylesheet" href="../assets/css/mahasiswa/detail-mahasiswa.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

<body class="aplikasi-mahasiswa halaman-teman">
  <div class="layout">
    <?php require __DIR__ . '/../config/pintasan-mahasiswa.php'; ?>
    <main id="konten" class="konten-kolom" tabindex="-1">
      <div class="isi-halaman">
        <header>
          <h1><?= sehati_h('Teman') ?></h1>
        </header>
        <nav class="tm-nav" aria-label="<?= sehati_h('Daftar pertemanan') ?>">
          <?php foreach (['daftar' => 'Teman saya', 'permintaan' => 'Permintaan', 'temukan' => 'Cari teman'] as $kode => $label): ?>
            <a href="teman.php?bagian=<?= $kode ?>" <?= $bagian === $kode ? 'aria-current="page"' : '' ?>>
              <?= sehati_h($label) ?>
              <?php if ($kode === 'permintaan' && $permintaanMasuk): ?>
                <span class="tm-jumlah"><?= count($permintaanMasuk) ?><span class="tm-sr"> <?= sehati_h('permintaan masuk') ?></span></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </nav>
        <?php if (is_array($pesanTeman)): ?>
          <p class="tm-umpan <?= ($pesanTeman['jenis'] ?? '') === 'success' ? '' : 'peringatan' ?>" role="status">
            <?= eTeman(sehati_t((string) ($pesanTeman['isi'] ?? ''))) ?>
          </p>
        <?php endif; ?>
        <?php if ($pesanError !== ''): ?>
          <p class="tm-umpan peringatan" role="alert"><?= eTeman(sehati_t($pesanError)) ?></p>
        <?php endif; ?>

        <?php if ($bagian === 'daftar'): ?>
          <section class="tm-bagian" aria-labelledby="judul-daftar-teman">
            <h2 id="judul-daftar-teman"><?= sehati_h('Daftar teman') ?></h2>
            <?php if ($daftarTeman): ?>
              <?php daftarOrang($daftarTeman, 'diterima', $urlDaftar); ?>
            <?php elseif (!$gagalMuat): ?>
              <div class="tm-kosong">
                <p><?= sehati_h('Belum ada teman di daftarmu.') ?></p>
                <a class="tm-lanjut" href="teman.php?bagian=temukan"><?= sehati_h('Cari teman') ?></a>
              </div>
            <?php endif; ?>
          </section>
        <?php elseif ($bagian === 'permintaan'): ?>
          <?php foreach (['masuk' => $permintaanMasuk, 'keluar' => $permintaanKeluar] as $jenis => $daftar): ?>
            <section class="tm-bagian" aria-labelledby="judul-<?= $jenis ?>">
              <h2 id="judul-<?= $jenis ?>"><?= $jenis === 'masuk' ? sehati_t('Permintaan masuk') : sehati_t('Permintaan terkirim') ?></h2>
              <?php if ($daftar): ?>
                <?php daftarOrang($daftar, $jenis, $urlDaftar); ?>
              <?php elseif (!$gagalMuat): ?>
                <div class="tm-kosong">
                  <p>
                    <?= $jenis === 'masuk' ? sehati_t('Belum ada permintaan pertemanan yang masuk.') : sehati_t('Tidak ada permintaan yang menunggu jawaban.') ?>
                  </p>
                </div>
              <?php endif; ?>
            </section>
          <?php endforeach; ?>
        <?php else: ?>
          <section class="tm-bagian" aria-labelledby="judul-cari-teman">
            <h2 id="judul-cari-teman"><?= sehati_h('Temukan teman baru') ?></h2>
            <form class="tm-cari" action="teman.php" method="get" role="search" aria-label="<?= sehati_h('Cari teman baru') ?>">
              <input type="hidden" name="bagian" value="temukan">
              <label class="tm-kolom">
                <span class="tm-sr"><?= sehati_h('Nama, NIM, atau KOM') ?></span><?= ikonMenu('cari') ?>
                <input type="search" autocomplete="off" name="q" maxlength="80" value="<?= eTeman($q) ?>" placeholder="<?= sehati_h('Nama, NIM, atau KOM') ?>">
              </label>
              <button class="tm-tombol tm-utama" type="submit"><?= sehati_h('Cari') ?></button>
            </form>
            <?php if ($calonTeman): ?>
              <?php daftarOrang($calonTeman, 'baru', $urlDaftar); ?>
            <?php elseif (!$gagalMuat): ?>
              <div class="tm-kosong">
                <?php if ($q !== ''): ?>
                  <p><?= sehati_h('Tidak ada calon teman yang cocok dengan “') ?><?= eTeman($q) ?>”.</p>
                  <a class="tm-lanjut" href="teman.php?bagian=temukan"><?= sehati_h('Hapus pencarian') ?></a>
                <?php else: ?>
                  <p><?= sehati_h('Belum ada mahasiswa lain yang bisa ditambahkan.') ?></p>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </section>
        <?php endif; ?>
      </div>
    </main>
  </div>
  <script src="../assets/js/mahasiswa/teman.js"></script>
</body>

</html>