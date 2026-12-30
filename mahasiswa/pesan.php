<?php
// Pesan pribadi antarteman aktif: catatan singkat, kehadiran, pengiriman pesan, riwayat, serta sinkronisasi percakapan.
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

// Token formulir pengiriman pesan.
if (empty($_SESSION['csrf_pesan'])) {
  $_SESSION['csrf_pesan'] = bin2hex(random_bytes(32));
}

// Pengamanan teks dan pembentukan inisial teman.
function ePesan(string $nilai): string
{
  return htmlspecialchars($nilai, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Menggunakan fungsi inisial bersama untuk nama pada percakapan.
function inisialPesan(string $nama): string
{
  return sehatiInisial($nama);
}

// Ambang waktu mengikuti status pada sinkronisasi percakapan.
function statusPesan($jeda): string
{
  if ($jeda === null || (int) $jeda > 300)
    return 'Tidak aktif';
  return (int) $jeda <= 30 ? 'Aktif di pesan' : 'Baru saja aktif';
}

// Membentuk indikator kehadiran dengan atribut data yang dapat diperbarui oleh JavaScript.
function titikPesan(int $id, string $status): void
{
  ?>
  <span class="ps-titik" data-teman-status="<?= $id ?>" data-status="<?= ePesan($status) ?>" role="img"
    aria-label="<?= sehati_h($status) ?>" title="<?= sehati_h($status) ?>"></span>
  <?php
}

// Pemeriksaan token, penerima, dan panjang pesan.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
  if (!hash_equals($_SESSION['csrf_pesan'], $token)) {
    http_response_code(403);
    exit('Muat ulang halaman, lalu coba lagi.');
  }

  // Catatan diperbarui pada akun sendiri. Hapus isinya untuk menarik catatan.
  $aksi = is_string($_POST['aksi'] ?? null) ? $_POST['aksi'] : (!isset($_POST['aksi']) && is_string($_POST['isi'] ?? null) ? 'kirim' : '');
  if (!in_array($aksi, ['kirim', 'catatan', 'sinkron', 'suka', 'kehadiran'], true)) {
    http_response_code(400);
    exit('Tindakan ini tidak dapat dilakukan.');
  }
  $latar = in_array($aksi, ['sinkron', 'kehadiran'], true);
  sehatiWajibBatas($pdo, $idSaya, $latar ? 'pesan-poll' : ($aksi === 'catatan' ? 'pesan-catatan' : 'pesan-kirim'), $latar ? 60 : ($aksi === 'catatan' ? 10 : 40), 60, $latar);
  // Catatan kosong berarti menghapus isi catatan; batas 20 karakter diterapkan pada akun yang sedang masuk.
  if ($aksi === 'catatan') {
    $catatan = is_string($_POST['catatan'] ?? null) ? trim($_POST['catatan']) : '';
    $flash = ['jenis' => 'danger', 'isi' => 'Catatan maksimal 20 karakter.'];
    if (preg_match('/\A.{0,20}\z/u', $catatan)) {
      try {
        $ubah = $pdo->prepare('INSERT INTO aktivitas_pesan (mahasiswa_id, catatan)
                    VALUES (?, ?) ON DUPLICATE KEY UPDATE catatan = ?');
        $ubah->execute([$idSaya, $catatan, $catatan]);
        $flash = ['jenis' => 'success', 'isi' => $catatan === '' ? 'Catatan dihapus.' : 'Catatan diperbarui.'];
      } catch (PDOException $e) {
        error_log($e->getMessage());
        $flash['isi'] = 'Catatan belum dapat disimpan.';
      }
    }
    $_SESSION['flash_pesan'] = $flash;
    $kembali = filter_var($_POST['teman_id'] ?? null, FILTER_VALIDATE_INT);
    header('Location: pesan.php' . ($kembali ? '?teman=' . (int) $kembali : ''), true, 303);
    exit;
  }
  if ($aksi === 'kehadiran') {
    header('Content-Type: application/json; charset=utf-8');
    try {
      // Melihat kotak masuk juga dihitung sebagai aktivitas. Status mengetik dikelola oleh chat.
      $hadir = $pdo->prepare('INSERT INTO aktivitas_pesan (mahasiswa_id, terakhir_aktif)
                VALUES (?, NOW()) ON DUPLICATE KEY UPDATE terakhir_aktif = NOW()');
      $hadir->execute([$idSaya]);
      $ambil = $pdo->prepare("SELECT m.id, TIMESTAMPDIFF(SECOND, a.terakhir_aktif, NOW()) AS jeda
                FROM pertemanan p
                JOIN mahasiswa m ON m.id = CASE WHEN p.pengirim_id = ? THEN p.penerima_id ELSE p.pengirim_id END
                LEFT JOIN aktivitas_pesan a ON a.mahasiswa_id = m.id
                WHERE p.status = 'diterima' AND m.status = 'aktif'
                  AND (p.pengirim_id = ? OR p.penerima_id = ?)");
      $ambil->execute([$idSaya, $idSaya, $idSaya]);
      $statusTeman = [];
      foreach ($ambil as $baris) {
        $statusTeman[(int) $baris['id']] = statusPesan($baris['jeda']);
      }
      echo json_encode((object) $statusTeman);
    } catch (PDOException $e) {
      error_log($e->getMessage());
      http_response_code(503);
      echo '{}';
    }
    exit;
  }
  // Sinkronisasi mendelegasikan pemeriksaan akses dan riwayat ke fungsi aktivitas pesan.
  if ($aksi === 'sinkron') {
    require_once __DIR__ . '/../config/aktivitas-pesan.php';
    try {
      sinkronPercakapan($pdo, $idSaya, (int) filter_var($_POST['teman_id'] ?? null, FILTER_VALIDATE_INT), ($_POST['mengetik'] ?? '') === '1');
    } catch (PDOException $e) {
      error_log($e->getMessage());
      http_response_code(503);
      echo '{}';
    }
    exit;
  }

  $idTujuan = filter_var($_POST['teman_id'] ?? null, FILTER_VALIDATE_INT);
  $isi = is_string($_POST['isi'] ?? null) ? trim($_POST['isi']) : '';
  if ($aksi === 'suka') {
    $isi = '👍';
  }
  $jumlahKarakter = preg_match_all('/./us', $isi);
  $flash = ['jenis' => 'danger', 'isi' => 'Pesan tidak dapat dikirim.'];

  // Penerima harus valid dan bukan akun sendiri sebelum pengiriman diproses.
  if (!$idTujuan || (int) $idTujuan === $idSaya) {
    $flash['isi'] = 'Pilih teman yang ingin kamu kirimi pesan.';
  } elseif ($jumlahKarakter === false || $jumlahKarakter < 1 || $jumlahKarakter > 500) {
    $flash['isi'] = 'Pesan harus berisi 1 sampai 500 karakter.';
  } else {
    try {
      // Pengiriman pesan hanya ke mahasiswa yang masih berteman.
      $kirim = $pdo->prepare(
        "INSERT INTO pesan (pengirim_id, penerima_id, isi)
                 SELECT :pengirim, m.id, :isi
                 FROM mahasiswa m
                 WHERE m.id = :tujuan AND m.status = 'aktif'
                   AND EXISTS (
                     SELECT 1 FROM pertemanan t
                     WHERE t.status = 'diterima'
                       AND ((t.pengirim_id = :saya1 AND t.penerima_id = :tujuan1)
                         OR (t.pengirim_id = :tujuan2 AND t.penerima_id = :saya2))
                   )
                 LIMIT 1"
      );
      $kirim->execute([
        'pengirim' => $idSaya,
        'isi' => $isi,
        'tujuan' => (int) $idTujuan,
        'saya1' => $idSaya,
        'tujuan1' => (int) $idTujuan,
        'tujuan2' => (int) $idTujuan,
        'saya2' => $idSaya
      ]);
      if ($kirim->rowCount() === 1) {
        $flash = ['jenis' => 'success', 'isi' => 'Pesan berhasil dikirim.'];
      } else {
        $flash['isi'] = 'Kalian harus berteman terlebih dahulu untuk berkirim pesan.';
      }
    } catch (PDOException $kesalahan) {
      error_log('sehaTI kirim pesan: ' . $kesalahan->getMessage());
      $flash['isi'] = 'Pesan belum terkirim. Coba lagi nanti.';
    }
  }

  // Draf pesan yang gagal disimpan untuk ditampilkan kembali selama masih memenuhi batas karakter.
  if ($flash['jenis'] !== 'success' && $aksi === 'kirim' && $idTujuan && $jumlahKarakter !== false && $jumlahKarakter <= 500) {
    $flash['draf'] = $isi;
    $flash['tujuan'] = (int) $idTujuan;
  }
  $_SESSION['flash_pesan'] = $flash;
  $tujuanKembali = $idTujuan && (int) $idTujuan !== $idSaya
    ? 'pesan.php?teman=' . (int) $idTujuan
    : 'pesan.php';
  header('Location: ' . $tujuanKembali . '#panel-chat', true, 303);
  exit;
}

// Daftar teman dan ringkasan percakapan mahasiswa.
$flashPesan = $_SESSION['flash_pesan'] ?? null;
unset($_SESSION['flash_pesan']);
$daftarTeman = [];
$pesanPercakapan = [];
$temanAktif = null;
$pesanKesalahan = '';

try {
  $daftar = $pdo->prepare(
    "SELECT m.id, m.nama, m.angkatan, m.kom, m.bio, m.minat,
                (SELECT MAX(x.dibuat_pada) FROM pesan x
                 WHERE (x.pengirim_id = :w1 AND x.penerima_id = m.id)
                    OR (x.pengirim_id = m.id AND x.penerima_id = :w2)) AS waktu_terakhir,
                (SELECT x.isi FROM pesan x
                 WHERE (x.pengirim_id = :sayaP1 AND x.penerima_id = m.id)
                    OR (x.pengirim_id = m.id AND x.penerima_id = :sayaP2)
                 ORDER BY x.dibuat_pada DESC, x.id DESC LIMIT 1) AS pratinjau,
                (SELECT x.pengirim_id FROM pesan x
                 WHERE (x.pengirim_id = :sayaA1 AND x.penerima_id = m.id)
                    OR (x.pengirim_id = m.id AND x.penerima_id = :sayaA2)
                 ORDER BY x.dibuat_pada DESC, x.id DESC LIMIT 1) AS pengirim_terakhir,
                (SELECT COUNT(*) FROM pesan x
                 WHERE x.pengirim_id = m.id AND x.penerima_id = :sayaB
                   AND x.dibaca_pada IS NULL) AS belum_dibaca
         FROM pertemanan t
         JOIN mahasiswa m ON m.id = CASE
             WHEN t.pengirim_id = :sayaPilih THEN t.penerima_id
             ELSE t.pengirim_id END
         WHERE t.status = 'diterima'
           AND (t.pengirim_id = :sayaK1 OR t.penerima_id = :sayaK2)
           AND m.status = 'aktif'
         ORDER BY waktu_terakhir DESC, m.nama ASC"
  );
  $daftar->execute([
    'w1' => $idSaya,
    'w2' => $idSaya,
    'sayaP1' => $idSaya,
    'sayaP2' => $idSaya,
    'sayaA1' => $idSaya,
    'sayaA2' => $idSaya,
    'sayaB' => $idSaya,
    'sayaPilih' => $idSaya,
    'sayaK1' => $idSaya,
    'sayaK2' => $idSaya
  ]);
  $daftarTeman = $daftar->fetchAll();

  // Pemilihan percakapan dari daftar teman.
  $diminta = isset($_GET['teman']) ? filter_var($_GET['teman'], FILTER_VALIDATE_INT) : null;
  if (isset($_GET['teman']) && !$diminta) {
    $pesanKesalahan = 'Percakapan tidak tersedia.';
  } elseif ($diminta) {
    foreach ($daftarTeman as $data) {
      if ((int) $data['id'] === (int) $diminta) {
        $temanAktif = $data;
        break;
      }
    }
    if (!$temanAktif) {
      $pesanKesalahan = 'Percakapan tidak tersedia. Pastikan kalian sudah berteman.';
    }
  }

  // Penandaan pesan masuk sebagai dibaca dan pengambilan riwayat.
  if ($temanAktif) {
    $idTeman = (int) $temanAktif['id'];
    $baca = $pdo->prepare(
      'UPDATE pesan SET dibaca_pada = NOW()
             WHERE penerima_id = :saya AND pengirim_id = :teman AND dibaca_pada IS NULL'
    );
    $baca->execute(['saya' => $idSaya, 'teman' => $idTeman]);
    $temanAktif['belum_dibaca'] = 0;

    $riwayat = $pdo->prepare(
      'SELECT z.id, z.pengirim_id, z.penerima_id, z.isi, z.dibuat_pada, z.dibaca_pada
             FROM (
                 SELECT id, pengirim_id, penerima_id, isi, dibuat_pada, dibaca_pada
                 FROM pesan
                 WHERE (pengirim_id = :saya1 AND penerima_id = :teman1)
                    OR (pengirim_id = :teman2 AND penerima_id = :saya2)
                 ORDER BY dibuat_pada DESC, id DESC LIMIT 100
             ) AS z ORDER BY z.dibuat_pada ASC, z.id ASC'
    );
    $riwayat->execute([
      'saya1' => $idSaya,
      'teman1' => $idTeman,
      'teman2' => $idTeman,
      'saya2' => $idSaya
    ]);
    $pesanPercakapan = $riwayat->fetchAll();
  }
} catch (PDOException $kesalahan) {
  error_log('sehaTI percakapan: ' . $kesalahan->getMessage());
  $pesanKesalahan = 'Percakapan belum dapat dimuat. Silakan coba lagi nanti.';
  $daftarTeman = [];
  $temanAktif = null;
}
// Catatan dibaca dari akun sendiri dan teman terkonfirmasi; kegagalan mengambil catatan ditangani terpisah dari riwayat pesan.
$catatanTeman = [];
$aktivitasTersedia = true;
try {
  $daftarId = array_merge([$idSaya], array_column($daftarTeman, 'id'));
  $pengisi = implode(',', array_fill(0, count($daftarId), '?'));
  $stmtCatatan = $pdo->prepare("SELECT mahasiswa_id, catatan,
        TIMESTAMPDIFF(SECOND, terakhir_aktif, NOW()) AS jeda
        FROM aktivitas_pesan WHERE mahasiswa_id IN ($pengisi)");
  $stmtCatatan->execute($daftarId);
  foreach ($stmtCatatan as $itemCatatan) {
    $catatanTeman[(int) $itemCatatan['mahasiswa_id']] = $itemCatatan;
  }
} catch (PDOException $e) {
  $aktivitasTersedia = false;
  error_log($e->getMessage());
}

$catatanSaya = (string) ($catatanTeman[$idSaya]['catatan'] ?? '');
$judulEditor = $catatanSaya === '' ? 'Tambah catatan' : 'Ubah catatan';
$alamatPesan = $temanAktif ? 'pesan.php?teman=' . (int) $temanAktif['id'] : 'pesan.php';
$alamatEditor = $alamatPesan . ($temanAktif ? '&' : '?') . 'catatan=1';
$bukaEditor = ($_GET['catatan'] ?? '') === '1';

// Avatar percakapan memakai komponen identitas yang sama dengan halaman Teman.
function avatarPesan(int $id, string $nama): void
{
  ?>
  <?= sehatiAvatar($id, $nama, 'ps-avatar') ?>
  <?php
}
?>
<!doctype html>
<html lang="<?= sehati_bahasa() ?>">

<head>
  <script src="../assets/js/umum/bahasa.js?v=1"></script>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content">
  <title><?= sehati_h('Pesan | sehaTI') ?></title>
  <link rel="icon" type="image/png" href="../assets/gambar/brand_sehaTI.png?v=2">
  <link rel="stylesheet" href="../assets/css/umum/dasar-aplikasi.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/tata-letak.css?v=final1">
  <script src="../assets/js/umum/menu-navigasi.js?v=ui20261124c" defer></script>
  <link rel="stylesheet" href="../assets/css/mahasiswa/pesan.css">
  <link rel="stylesheet" href="../assets/css/umum/responsif-mahasiswa.css?v=ui20261124c">
  <link rel="stylesheet" href="../assets/css/mahasiswa/detail-mahasiswa.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

<body class="aplikasi-mahasiswa halaman-pesan">
  <div class="layout">
    <?php require __DIR__ . '/../config/pintasan-mahasiswa.php'; ?>
    <main id="konten" class="konten-kolom" tabindex="-1" aria-label="<?= sehati_h('Pesan') ?>">
      <?php if ($flashPesan && ($flashPesan['jenis'] !== 'success' || $flashPesan['isi'] !== 'Pesan berhasil dikirim.')): ?>
        <p class="ps-flash <?= ($flashPesan['jenis'] ?? '') === 'success' ? '' : 'galat' ?>" role="status">
          <?= ePesan(sehati_t((string) $flashPesan['isi'])) ?></p>
      <?php endif; ?>
      <?php if ($pesanKesalahan !== ''): ?>
        <p class="ps-flash galat" role="alert"><?= ePesan(sehati_t($pesanKesalahan)) ?></p>
      <?php endif; ?>

      <div class="ps-ruang<?= $temanAktif ? ' terbuka' : '' ?>">
        <section class="ps-inbox" aria-labelledby="judul-pesan">
          <h1 id="judul-pesan"><?= sehati_h('Pesan') ?></h1>
          <?php if ($daftarTeman): ?>
            <label class="ps-cari" for="filter-teman">
              <?= ikonMenu('cari') ?><span class="ps-sr"><?= sehati_h('Cari nama teman') ?></span>
              <input id="filter-teman" type="search" placeholder="<?= sehati_h('Cari percakapan') ?>" autocomplete="off">
            </label>
          <?php endif; ?>

          <?php if ($aktivitasTersedia): ?>
            <section class="ps-catatan" aria-labelledby="judul-catatan">
              <div class="ps-judul-nota">
                <h2 id="judul-catatan"><?= sehati_h('Catatan') ?></h2>
                <a class="ps-tulis-nota" href="<?= ePesan($alamatEditor) ?>" data-buka-catatan aria-haspopup="dialog"
                  aria-controls="editor-catatan">
                  <?= ikonMenu($catatanSaya === '' ? 'tambah' : 'tulis') ?>   <?= sehati_h($judulEditor) ?>
                </a>
              </div>
              <div class="ps-pita">
                <a class="ps-nota" href="<?= ePesan($alamatEditor) ?>" data-buka-catatan aria-haspopup="dialog"
                  aria-controls="editor-catatan">
                  <span class="ps-isi-nota"><?= ePesan($catatanSaya === '' ? sehati_t('Tulis catatan…') : $catatanSaya) ?></span>
                  <span class="ps-potret">
                    <?php avatarPesan($idSaya, (string) $akun['nama']); ?>
                    <span class="ps-plus"><?= ikonMenu($catatanSaya === '' ? 'tambah' : 'tulis') ?></span>
                  </span>
                  <small><?= sehati_h('Kamu') ?></small>
                </a>
                <?php foreach ($daftarTeman as $teman): ?>
                  <?php $catatan = (string) ($catatanTeman[$teman['id']]['catatan'] ?? ''); ?>
                  <?php if ($catatan === '')
                    continue; ?>
                  <a class="ps-nota" href="pesan.php?teman=<?= (int) $teman['id'] ?>#panel-chat">
                    <span class="ps-isi-nota"><?= ePesan($catatan) ?></span>
                    <span class="ps-potret">
                      <?php avatarPesan((int) $teman['id'], (string) $teman['nama']); ?>
                      <?php titikPesan((int) $teman['id'], statusPesan($catatanTeman[$teman['id']]['jeda'] ?? null)); ?>
                    </span>
                    <small><?= ePesan((string) $teman['nama']) ?></small>
                  </a>
                <?php endforeach; ?>
              </div>
            </section>
          <?php else: ?>
            <p class="ps-sekunder"><?= sehati_h('Catatan teman belum dapat dimuat. Coba lagi nanti.') ?></p>
          <?php endif; ?>

          <div class="ps-daftar">
            <h2><?= sehati_h('Percakapan') ?></h2>
            <?php if (!$daftarTeman && $pesanKesalahan === ''): ?>
              <p class="ps-sekunder"><?= sehati_h('Belum ada teman yang bisa kamu hubungi.') ?> <a href="teman.php"><?= sehati_h('Cari teman') ?></a></p>
            <?php endif; ?>
            <p class="ps-sekunder" id="teman-kosong" hidden><?= sehati_h('Tidak ada teman yang cocok.') ?></p>
            <?php foreach ($daftarTeman as $teman): ?>
              <?php
              $id = (int) $teman['id'];
              $nama = (string) $teman['nama'];
              $terpilih = $temanAktif && $id === (int) $temanAktif['id'];
              $belum = $terpilih ? 0 : (int) $teman['belum_dibaca'];
              $jeda = $catatanTeman[$id]['jeda'] ?? null;
              $pratinjau = $teman['pratinjau'] ?? 'Belum ada pesan.';
              if ($teman['pratinjau'] !== null && (int) $teman['pengirim_terakhir'] === $idSaya) {
                $pratinjau = 'Kamu: ' . $pratinjau;
              }
              $waktu = $teman['waktu_terakhir'] ? strtotime($teman['waktu_terakhir']) : false;
              $formatWaktu = $waktu !== false && date('Y-m-d', $waktu) === date('Y-m-d') ? 'H:i' : 'd/m/y';
              ?>
              <a class="pilihan-pesan<?= $belum ? ' ps-baru' : '' ?>" data-nama="<?= ePesan($nama) ?>"
                href="pesan.php?teman=<?= $id ?>#panel-chat" <?= $terpilih ? 'aria-current="page"' : '' ?>>
                <span class="ps-potret">
                  <?php avatarPesan($id, $nama); ?>
                  <?php if ($aktivitasTersedia)
                    titikPesan($id, statusPesan($jeda)); ?>
                </span>
                <span class="ps-ringkas">
                  <span class="ps-baris">
                    <strong class="ps-nama"><?= ePesan($nama) ?></strong>
                    <?php if ($waktu !== false): ?>
                      <time datetime="<?= ePesan(date('c', $waktu)) ?>"><?= ePesan(date($formatWaktu, $waktu)) ?></time>
                    <?php endif; ?>
                  </span>
                  <span class="ps-baris">
                    <small class="pratinjau-pesan"><?= ePesan((string) $pratinjau) ?></small>
                    <?php if ($belum): ?><span class="ps-jumlah"
                        aria-label="<?= $belum ?> <?= sehati_h('pesan belum dibaca') ?>"><?= $belum > 99 ? '99+' : $belum ?><span
                          class="ps-sr"> <?= sehati_h('pesan belum dibaca') ?></span></span><?php endif; ?>
                  </span>
                </span>
              </a>
            <?php endforeach; ?>
          </div>
        </section>

        <section id="panel-chat" class="ps-chat" data-saya="<?= $idSaya ?>"
          data-sinkron="<?= (int) $aktivitasTersedia ?>" aria-labelledby="nama-teman-pesan">
          <?php if ($temanAktif): ?>
            <header class="ps-kepala">
              <a class="ps-kembali" href="pesan.php"
                aria-label="<?= sehati_h('Kembali ke daftar percakapan') ?>"><?= ikonMenu('panah') ?></a>
              <?php $idAktif = (int) $temanAktif['id']; ?>
              <span class="ps-potret">
                <?php avatarPesan($idAktif, (string) $temanAktif['nama']); ?>
                <?php if ($aktivitasTersedia)
                  titikPesan($idAktif, statusPesan($catatanTeman[$idAktif]['jeda'] ?? null)); ?>
              </span>
              <div class="ps-identitas">
                <h2 id="nama-teman-pesan"><?= ePesan((string) $temanAktif['nama']) ?></h2>
                <small class="ps-angkatan"><span id="kehadiran" class="sh-status" aria-live="polite"><?= sehati_h($aktivitasTersedia ? statusPesan($catatanTeman[$idAktif]['jeda'] ?? null) : '') ?></span><?= sehati_h('Angkatan') ?>
                  <?= ePesan((string) $temanAktif['angkatan']) ?> · <?= ePesan((string) $temanAktif['kom']) ?></small>
              </div>
              <details class="ps-info">
                <summary aria-label="<?= sehati_h('Informasi teman') ?>" title="<?= sehati_h('Informasi teman') ?>"><?= ikonMenu('info') ?></summary>
                <div><strong><?= ePesan((string) $temanAktif['nama']) ?></strong>
                  <p><?= ePesan((string) (($temanAktif['bio'] ?? '') ?: sehati_t('Belum ada bio.'))) ?></p>
                  <?php if (!empty($temanAktif['minat'])): ?><small><?= sehati_h('Minat ·') ?>
                      <?= ePesan((string) $temanAktif['minat']) ?></small><?php endif; ?>
                </div>
              </details>
            </header>

            <!-- Riwayat awal menggunakan struktur gelembung yang sama dengan riwayat hasil sinkronisasi. -->
            <div class="ps-riwayat" id="riwayat-pesan" tabindex="0" role="log" aria-label="<?= sehati_h('Riwayat pesan') ?>">
              <?php if (!$pesanPercakapan): ?>
                <p class="pesan-kosong"><?= sehati_h('Belum ada pesan. Mulai percakapan dengan temanmu.') ?></p>
              <?php endif; ?>
              <?php $hariTerakhir = ''; ?>
              <?php foreach ($pesanPercakapan as $item): ?>
                <?php
                $keluar = (int) $item['pengirim_id'] === $idSaya;
                $waktu = strtotime((string) $item['dibuat_pada']);
                $tanggal = date('d/m/Y', $waktu);
                ?>
                <?php if ($tanggal !== $hariTerakhir): ?>
                  <div class="pemisah-hari"><?= ePesan($tanggal) ?></div>
                  <?php $hariTerakhir = $tanggal; ?>
                <?php endif; ?>
                <div class="sh-baris-pesan<?= $keluar ? ' keluar' : '' ?>">
                  <?php if (!$keluar): ?>      <?= sehatiAvatar($idAktif, (string) $temanAktif['nama'], 'sh-avatar-pesan') ?>    <?php endif; ?>
                  <div class="gelembung-pesan<?= $keluar ? ' keluar' : '' ?>">
                    <p><?= ePesan((string) $item['isi']) ?></p>
                    <small><?= ePesan(date('H:i', $waktu)) ?><?= $keluar && $item['dibaca_pada'] !== null ? ' · Dibaca' : '' ?></small>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <form class="form-pesan" method="post" action="pesan.php?teman=<?= (int) $temanAktif['id'] ?>"
              aria-label="<?= sehati_h('Tulis pesan') ?>">
              <input type="hidden" name="csrf_token" value="<?= ePesan($_SESSION['csrf_pesan']) ?>">
              <input type="hidden" name="teman_id" value="<?= (int) $temanAktif['id'] ?>">
              <input id="isi-pesan" name="isi" type="text" maxlength="500" required autocomplete="off" value="<?= ePesan((int) ($flashPesan['tujuan'] ?? 0) === (int) $temanAktif['id'] ? (string) ($flashPesan['draf'] ?? '') : '') ?>" placeholder="<?= sehati_h('Tulis pesan...') ?>"
                aria-label="<?= sehati_h('Isi pesan') ?>">
              <button class="ps-kirim" type="submit" name="aksi" value="kirim" aria-label="<?= sehati_h('Kirim pesan') ?>"
                title="<?= sehati_h('Kirim pesan') ?>"><?= ikonMenu('kirim') ?></button>
              <button class="ps-suka" type="submit" name="aksi" value="suka" formnovalidate aria-label="<?= sehati_h('Kirim reaksi suka') ?>"
                title="<?= sehati_h('Kirim suka') ?>"><span aria-hidden="true">👍</span></button>
            </form>
          <?php else: ?>
            <div class="ps-awal"><?= ikonMenu('pesan') ?>
              <h2 id="nama-teman-pesan"><?= $daftarTeman ? sehati_t('Pilih percakapan') : sehati_t('Belum ada percakapan') ?></h2>
              <?php if ($daftarTeman): ?>
                <p><?= sehati_h('Pilih nama teman untuk membuka percakapan.') ?></p><?php endif; ?>
            </div>
          <?php endif; ?>
        </section>
      </div>
    </main>
  </div>
  <?php if ($aktivitasTersedia): ?>
    <dialog class="ps-editor" id="editor-catatan" aria-labelledby="judul-editor" <?= $bukaEditor ? 'open' : '' ?>>
      <h2 id="judul-editor"><?= sehati_h($judulEditor) ?></h2>
      <form method="post" action="pesan.php">
        <input type="hidden" name="aksi" value="catatan">
        <input type="hidden" name="csrf_token" value="<?= ePesan($_SESSION['csrf_pesan']) ?>">
        <input type="hidden" name="teman_id" value="<?= (int) ($temanAktif['id'] ?? 0) ?>">
        <label for="catatanku"><?= sehati_h('Catatanmu') ?></label>
        <input type="text" id="catatanku" name="catatan" value="<?= ePesan($catatanSaya) ?>"
          placeholder="<?= sehati_h('Apa yang lagi kamu lakukan?') ?>" aria-describedby="batas-catatan" autocomplete="off" autofocus>
        <div class="ps-batas">
          <span
            id="batas-catatan"><?= $catatanSaya === '' ? sehati_t('Maksimal 20 karakter.') : sehati_t('Kosongkan untuk menghapus catatan.') ?></span>
          <output for="catatanku" id="jumlah-catatan"><?= (int) preg_match_all('/./us', $catatanSaya) ?>/20</output>
        </div>
        <div class="ps-aksi-nota">
          <a class="ps-batal" href="<?= ePesan($alamatPesan) ?>"><?= sehati_h('Batal') ?></a>
          <button class="ps-simpan" type="submit"><?= sehati_h('Simpan') ?></button>
        </div>
      </form>
    </dialog>
  <?php endif; ?>
  <script src="../assets/js/mahasiswa/pesan.js?v=bahasa1"></script>
  <script src="../assets/js/mahasiswa/catatan-pesan.js?v=bahasa1"></script>
</body>

</html>