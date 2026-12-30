<?php
// Daftar aktivitas mahasiswa, penandaan dibaca, dan pengalihan ke konten tujuan. Filter mengikuti preferensi akun.
require_once __DIR__ . '/../config/avatar-mahasiswa.php';
// Notifikasi dicatat saat aktivitas terjadi oleh trigger database.
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('mahasiswa');

sehati_perlu_login('mahasiswa', '../akun/login.php');

header('Cache-Control: no-store, private');
require __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/fungsi-notifikasi.php';
require_once __DIR__ . '/../config/fungsi-batas.php';

$idSaya = (int) $_SESSION['mahasiswa_id'];
$cekAkun = $pdo->prepare(
  'SELECT id, nama, angkatan, status, wajib_ganti_sandi,
            notif_komentar, notif_reaksi, notif_pengumuman,
            notif_pertemanan, notif_pesan, notif_ruang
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

if (empty($_SESSION['csrf_notifikasi'])) {
  $_SESSION['csrf_notifikasi'] = bin2hex(random_bytes(32));
}

// Mengamankan isi, label, dan atribut notifikasi sebelum ditampilkan.
function amanNotifikasi(string $teks): string
{
  return htmlspecialchars($teks, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Memeriksa alamat tujuan berdasarkan daftar halaman internal yang diizinkan.
function alamatNotifikasiValid(string $alamat): bool
{
  // Membatasi redirect ke halaman internal sehaTI saja.
  return preg_match(
    '/\A(?:Home\.php|teman\.php|pesan\.php|pengumuman\.php|ruang-belajar\.php)(?:\?[a-zA-Z0-9_=&-]*)?(?:\#[a-zA-Z0-9_-]+)?\z/D',
    $alamat
  ) === 1;
}

// Ketika notifikasi diklik, tandai dibaca terlebih dahulu, baru buka halaman tujuan.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
  if (!hash_equals($_SESSION['csrf_notifikasi'], $token)) {
    http_response_code(403);
    exit('Muat ulang halaman, lalu coba lagi.');
  }

  $aksi = is_string($_POST['aksi'] ?? null) ? $_POST['aksi'] : '';
  sehatiWajibBatas($pdo, $idSaya, 'notifikasi-baca', 60, 60);
  // Aksi baca semua memperbarui status notifikasi akun yang memenuhi filter aktif.
  if ($aksi === 'baca_semua') {
    sehatiBacaSemuaNotifikasi($pdo, $idSaya);
    header('Location: notifikasi.php', true, 303);
    exit;
  }

  // Aksi baca satu memeriksa ID dan kepemilikan sebelum menandai notifikasi serta membuka tujuan.
  if ($aksi === 'baca_satu') {
    $idNotifikasi = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$idNotifikasi) {
      http_response_code(400);
      exit('Notifikasi tidak tersedia.');
    }

    $ambil = $pdo->prepare(
      'SELECT tautan FROM notifikasi
             WHERE id = :id AND mahasiswa_id = :saya LIMIT 1'
    );
    $ambil->execute(['id' => (int) $idNotifikasi, 'saya' => $idSaya]);
    $item = $ambil->fetch();
    if (!$item) {
      http_response_code(404);
      exit('Notifikasi tidak ditemukan.');
    }

    $ubah = $pdo->prepare(
      'UPDATE notifikasi SET sudah_dibaca = 1
             WHERE id = :id AND mahasiswa_id = :saya'
    );
    $ubah->execute(['id' => (int) $idNotifikasi, 'saya' => $idSaya]);

    $alamat = (string) $item['tautan'];
    header('Location: ' . (alamatNotifikasiValid($alamat) ? $alamat : 'notifikasi.php'), true, 303);
    exit;
  }

  http_response_code(400);
  exit('Tindakan ini tidak dapat dilakukan.');
}

// Daftar dan angka menggunakan filter yang sama dengan badge sidebar.
$kesalahanNotifikasi = '';
$daftarNotifikasi = [];
$belumDibaca = 0;
$halamanNotif = max(1, (int) filter_var($_GET['halaman'] ?? 1, FILTER_VALIDATE_INT));
$jumlahHalamanNotif = 1;
try {
  $belumDibaca = sehatiJumlahNotifikasi($pdo, $idSaya)['notifikasi'];
  $jumlahHalamanNotif = max(1, (int) ceil(sehatiTotalNotifikasi($pdo, $idSaya) / 30));
  $halamanNotif = min($halamanNotif, $jumlahHalamanNotif);
  $daftarNotifikasi = sehatiDaftarNotifikasi($pdo, $idSaya, 30, ($halamanNotif - 1) * 30);
} catch (PDOException $kesalahan) {
  error_log('sehaTI notifikasi: ' . $kesalahan->getMessage());
  $kesalahanNotifikasi = 'Notifikasi belum dapat dimuat. Silakan coba lagi nanti.';
}

$notifikasiBaru = [];
$notifikasiLama = [];
foreach ($daftarNotifikasi as $notifikasi) {
  if ((int) $notifikasi['sudah_dibaca'] === 0) {
    $notifikasiBaru[] = $notifikasi;
  } else {
    $notifikasiLama[] = $notifikasi;
  }
}

// Nama ikon dan warna hanya digunakan untuk membedakan jenis aktivitas secara visual.
$tampilanJenis = [
  'suka' => ['suka', 'reaksi'],
  'komentar' => ['pesan', 'diskusi'],
  'balasan' => ['pesan', 'diskusi'],
  'permintaan_teman' => ['teman', 'pertemanan'],
  'teman_diterima' => ['teman', 'pertemanan'],
  'pesan' => ['pesan', 'pesan'],
  'pengumuman' => ['pengumuman', 'pengumuman'],
  'ruang_post' => ['pesan', 'diskusi'],
  'ruang_suka' => ['suka', 'reaksi'],
  'ruang_komentar' => ['pesan', 'diskusi'],
];

$kelompokNotifikasi = [
  'baru' => ['judul' => 'Belum dibaca', 'daftar' => $notifikasiBaru],
  'lama' => ['judul' => 'Sudah dibaca', 'daftar' => $notifikasiLama],
];

// Mengubah waktu aktivitas menjadi label waktu sesuai aturan tampilan notifikasi.
function waktuNotifikasi(string $nilai): string
{
  static $bulan = [
  1 => 'Jan',
  'Feb',
  'Mar',
  'Apr',
  'Mei',
  'Jun',
  'Jul',
  'Agu',
  'Sep',
  'Okt',
  'Nov',
  'Des',
  ];
  $waktu = strtotime($nilai);
  if ($waktu === false) {
    return $nilai;
  }
  return date('j', $waktu) . ' ' . (sehati_bahasa() === 'en' ? date('M', $waktu) : $bulan[(int) date('n', $waktu)])
    . ' ' . date('Y', $waktu) . ' · ' . date('H.i', $waktu);
}
?>
<!doctype html>
<html lang="<?= sehati_bahasa() ?>">

<head>
  <script src="../assets/js/umum/bahasa.js?v=1"></script>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= sehati_h('sehaTI | Notifikasi') ?></title>
  <link rel="icon" href="../assets/gambar/brand_sehaTI.png" type="image/png">
  <link rel="stylesheet" href="../assets/css/umum/dasar-aplikasi.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/tata-letak.css?v=final1">
  <script src="../assets/js/umum/menu-navigasi.js?v=ui20261124c" defer></script>

  <!-- Gaya khusus Notifikasi. Sidebar dan latar konten mengikuti tata letak sehaTI. -->
  <link rel="stylesheet" href="../assets/css/mahasiswa/notifikasi.css">
  <link rel="stylesheet" href="../assets/css/umum/responsif-mahasiswa.css?v=ui20261124c">
  <link rel="stylesheet" href="../assets/css/mahasiswa/detail-mahasiswa.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

<body class="aplikasi-mahasiswa halaman-notifikasi">
  <div class="layout">
    <?php require __DIR__ . '/../config/pintasan-mahasiswa.php'; ?>
    <main id="konten" class="konten-kolom" tabindex="-1">
      <div class="isi-halaman">
        <header class="notif-kepala">
          <div>
            <h1><?= sehati_h('Notifikasi') ?></h1>
            <?php if ($kesalahanNotifikasi === '' && $belumDibaca > 0): ?>
              <p><strong><?= (int) $belumDibaca ?></strong> <?= sehati_h('notifikasi belum dibaca') ?></p>
            <?php elseif ($kesalahanNotifikasi === '' && $daftarNotifikasi): ?>
              <p><?= sehati_h('Semua notifikasi sudah dibaca.') ?></p>
            <?php endif; ?>
          </div>
          <?php if ($belumDibaca > 0 && $kesalahanNotifikasi === ''): ?>
            <form method="post" action="notifikasi.php">
              <input type="hidden" name="csrf_token" value="<?= amanNotifikasi($_SESSION['csrf_notifikasi']) ?>">
              <input type="hidden" name="aksi" value="baca_semua">
              <button class="notif-aksi" type="submit"><?= sehati_h('Tandai semua dibaca') ?></button>
            </form>
          <?php endif; ?>
        </header>

        <?php if ($kesalahanNotifikasi !== ''): ?>
          <p class="notif-galat" role="alert"><?= amanNotifikasi(sehati_t($kesalahanNotifikasi)) ?></p>
        <?php elseif (!$daftarNotifikasi): ?>
          <section class="notif-kosong" aria-labelledby="notif-kosong-judul">
            <?= ikonMenu('notifikasi') ?>
            <h2 id="notif-kosong-judul"><?= sehati_h('Belum ada notifikasi') ?></h2>
            <p><?= sehati_h('Pesan, tanggapan, dan aktivitas terbaru akan muncul di sini.') ?></p>
          </section>
        <?php else: ?>
          <?php foreach ($kelompokNotifikasi as $kode => $kelompok): ?>
            <?php if (!$kelompok['daftar'])
              continue; ?>
            <section class="notif-grup" aria-labelledby="notif-<?= $kode ?>">
              <h2 id="notif-<?= $kode ?>"><?= sehati_h($kelompok['judul']) ?></h2>
              <ul class="notif-daftar">
                <?php foreach ($kelompok['daftar'] as $item): ?>
                  <?php
                  [$ikon, $warna] = $tampilanJenis[$item['jenis']] ?? ['notifikasi', 'umum'];
                  $tanggal = (string) $item['dibuat_pada'];
                  ?>
                  <li>
                    <form method="post" action="notifikasi.php">
                      <input type="hidden" name="csrf_token" value="<?= amanNotifikasi($_SESSION['csrf_notifikasi']) ?>">
                      <input type="hidden" name="aksi" value="baca_satu">
                      <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                      <button class="notif-baris <?= $kode === 'baru' ? 'notif-baru' : '' ?>" type="submit">
                        <?php if (!empty($item['avatar_id'])): ?>
                          <span
                            class="sh-notif-avatar"><?= sehatiAvatar((int) $item['avatar_id'], (string) $item['avatar_nama'], 'sh-avatar-notif') ?><span
                              class="sh-notif-jenis <?= $warna ?>"><?= ikonMenu($ikon) ?></span></span>
                        <?php else: ?><span class="notif-ikon <?= $warna ?>"><?= ikonMenu($ikon) ?></span><?php endif; ?>
                        <span class="notif-isi"><?= amanNotifikasi((string) $item['isi']) ?></span>
                        <time class="notif-waktu" datetime="<?= amanNotifikasi(str_replace(' ', 'T', $tanggal)) ?>">
                          <?= amanNotifikasi(waktuNotifikasi($tanggal)) ?>
                        </time>
                      </button>
                    </form>
                  </li>
                <?php endforeach; ?>
              </ul>
            </section>
          <?php endforeach; ?>
          <?php if ($jumlahHalamanNotif > 1): ?>
            <nav class="sehati-halaman" aria-label="<?= sehati_h('Halaman notifikasi') ?>">
              <?php if ($halamanNotif > 1): ?><a href="?halaman=<?= $halamanNotif - 1 ?>"><?= sehati_h('Sebelumnya') ?></a><?php else: ?><span aria-disabled="true"><?= sehati_h('Sebelumnya') ?></span><?php endif; ?>
              <span><?= $halamanNotif ?> <?= sehati_h('dari') ?> <?= $jumlahHalamanNotif ?></span>
              <?php if ($halamanNotif < $jumlahHalamanNotif): ?><a href="?halaman=<?= $halamanNotif + 1 ?>"><?= sehati_h('Selanjutnya') ?></a><?php else: ?><span aria-disabled="true"><?= sehati_h('Selanjutnya') ?></span><?php endif; ?>
            </nav>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </main>
  </div>
</body>

</html>