<?php
// Permintaan bantuan akun melalui NIM dan nomor WhatsApp. Laporan diteruskan kepada admin, bukan mereset kata sandi secara otomatis.
// Alur bantuan mencatat permintaan pemulihan akses untuk ditinjau admin.
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('mahasiswa');

$nim = $nomorWa = $pesan = '';
$jenisPesan = 'danger';

if (empty($_SESSION['csrf_bantuan'])) {
  $_SESSION['csrf_bantuan'] = bin2hex(random_bytes(32));
}

if (isset($_SESSION['pesan_bantuan'])) {
  $pesan = $_SESSION['pesan_bantuan'];
  $jenisPesan = 'success';
  unset($_SESSION['pesan_bantuan']);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  $nim = trim(is_string($_POST['nim'] ?? null) ? $_POST['nim'] : '');
  $nomorWa = trim(is_string($_POST['nomor_wa'] ?? null) ? $_POST['nomor_wa'] : '');
  $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';

  $wa = preg_replace('/[\s-]+/', '', $nomorWa);

  if (!hash_equals($_SESSION['csrf_bantuan'], $token)) {
    $pesan = 'Muat ulang halaman, lalu coba lagi.';
  } elseif (
    !preg_match('/^[0-9]{9}$/', $nim)
    || (int) $nim < 990000001
    || (int) $nim > 990000149
  ) {
    $pesan = 'Masukkan NIM demo 990000001 sampai 990000149.';
  } elseif (!preg_match('/^(?:08[0-9]{8,11}|(?:\+?62)8[0-9]{8,11})$/', $wa)) {
    $pesan = 'Masukkan nomor WhatsApp aktif yang diawali 08 atau +62.';
  } elseif (time() - ($_SESSION['waktu_laporan'] ?? 0) < 60) {
    $pesan = 'Tunggu sebentar sebelum mengirim laporan lagi.';
  } else {
    // Permintaan bantuan dibatasi berdasarkan IP dan NIM-IP sebelum laporan diproses dalam transaksi.
    try {
      require __DIR__ . '/../config/koneksi.php';
      require_once __DIR__ . '/../config/fungsi-batas.php';
      if (!sehatiBatas($pdo,'bantuan-ip',sehatiIP(),10,3600) || !sehatiBatas($pdo,'bantuan-nim-ip',$nim.'|'.sehatiIP(),3,3600)) {
        http_response_code(429); throw new DomainException('Terlalu banyak permintaan. Coba lagi nanti.');
      }
      $pdo->beginTransaction();

      // Akun dengan NIM terkait dicari sebelum laporan bantuan dapat disimpan.
      $cekAkun = $pdo->prepare(
        "SELECT id FROM mahasiswa
                 WHERE nim = :nim AND status = 'aktif'
                 LIMIT 1 FOR UPDATE"
      );

      $cekAkun->execute(['nim' => $nim]);

      if ($cekAkun->fetch()) {
        // Laporan yang masih memenuhi kondisi permintaan aktif diperiksa untuk mencegah pengajuan ganda.
        $cekLaporan = $pdo->prepare(
          "SELECT id FROM laporan_bantuan
                     WHERE nim = :nim
                     AND status = 'belum_dihubungi'
                     LIMIT 1"
        );

        $cekLaporan->execute(['nim' => $nim]);

        if (!$cekLaporan->fetch()) {
          // Laporan menyimpan NIM dan kontak WhatsApp agar admin dapat menghubungi pemohon.
          $simpan = $pdo->prepare(
            "INSERT INTO laporan_bantuan
                         (nim, nomor_wa, kendala, status)
                         VALUES
                         (:nim, :wa, :kendala, :status)"
          );

          $simpan->execute([
            'nim' => $nim,
            'wa' => $wa,
            'kendala' => 'Lupa kata sandi',
            'status' => 'belum_dihubungi'
          ]);
        }
      }

      $pdo->commit();
      $_SESSION['waktu_laporan'] = time();
      $_SESSION['pesan_bantuan'] =
        'Permintaan diterima. Jika akun terdaftar, admin akan menindaklanjuti permintaan bantuanmu.';

      header('Location: lupa_kata_sandi.php', true, 303);
      exit;

    } catch (DomainException $e) {
      $pesan = $e->getMessage();
    } catch (PDOException $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      error_log($e->getMessage());
      $pesan = 'Permintaan bantuan belum berhasil dikirim. Coba lagi nanti.';
    }
  }
}

// Mengamankan isian atau pesan sebelum nilai tersebut ditampilkan kembali dalam HTML.
function aman(string $nilai): string
{
  return htmlspecialchars($nilai, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>

<!doctype html>
<html lang="<?= sehati_bahasa() ?>">

<head>
  <script src="../assets/js/umum/bahasa.js?v=1"></script>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="sehaTI, media sosial mahasiswa Teknologi Informasi USU.">
  <title><?= sehati_h('Bantuan Akun | sehaTI') ?></title>
  <link rel="icon" type="image/png" sizes="any" href="../assets/gambar/brand_sehaTI.png?v=2">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.6/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="../assets/css/akun/lupa-kata-sandi.css">
  <link rel="stylesheet" href="../assets/css/akun/responsif-akun.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

<body>
  <main class="container-fluid p-0">
    <div class="row g-0 min-vh-100">
      <!-- Panel pengenalan menampilkan identitas visual dan ilustrasi penggunaan sehaTI. -->
      <section
        class="col-lg-7 d-none d-lg-flex flex-column justify-content-between panel-kiri px-4 px-xl-5 py-3 py-xl-4"
        aria-label="<?= sehati_h('Pengenalan sehaTI') ?>">
        <header class="d-flex align-items-center gap-2">
          <img src="../assets/gambar/brand_sehaTI.png" alt="" class="logo-simbol">
          <img src="../assets/gambar/tulisan_sehaTI.png" alt="sehaTI" class="logo-tulisan">
        </header>
        <div>
          <div class="konten-kiri-naik">
            <div class="text-center mb-3">
              <h2 class="judul-kiri d-flex flex-wrap justify-content-center column-gap-2 mb-2">
                <span><?= sehati_h('Satu Rasa,') ?></span><span class="satu-hati"><?= sehati_h('Satu Hati,') ?></span><span class="satu-ti"><?= sehati_h('Satu TI.') ?></span>
              </h2>
              <p class="deskripsi-kiri mx-auto mb-0"><?= sehati_h('sehaTI memudahkan mahasiswa TI USU, khususnya angkatan 2026, berbagi pengalaman kuliah, bertanya, dan saling membantu melalui postingan.') ?></p>
            </div>
            <div class="area-postingan mt-4" aria-label="<?= sehati_h('Contoh postingan sehaTI') ?>">
              <article class="kartu-postingan kartu-utama">
                <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                  <strong class="nama-post"><?= sehati_h('Contoh postingan') ?></strong><span class="tag-topik"><?= sehati_h('#Diskusi') ?></span>
                </div>
                <div class="d-flex align-items-center gap-2">
                  <span class="avatar d-flex align-items-center justify-content-center">BI</span>
                  <div><strong class="nama-post d-block">Demo A</strong><small class="waktu-post">TI 2026</small></div>
                </div>
                <p class="isi-post my-2"><?= sehati_h('Ada yang mau berdiskusi tentang tugas pemrograman web?') ?></p>
                <div class="aksi-post pt-2"><?= sehati_h('Contoh interaksi') ?></div>
              </article>
              <article class="kartu-postingan kartu-kedua">
                <div class="d-flex align-items-center gap-2">
                  <span class="avatar avatar-biru d-flex align-items-center justify-content-center">ZE</span>
                  <div><strong class="nama-post d-block">Demo B</strong><small class="waktu-post">TI 2026</small></div>
                </div>
                <p class="isi-post my-2"><?= sehati_h('Besok ada yang mau belajar Daspro bareng?') ?></p>
                <span class="tag-topik"><?= sehati_h('#RuangBelajar') ?></span>
              </article>
              <article class="kartu-postingan kartu-balasan">
                <div class="d-flex align-items-center gap-2">
                  <span class="avatar avatar-hijau d-flex align-items-center justify-content-center">FA</span>
                  <div><strong class="nama-post d-block"><?= sehati_h('Demo C membalas') ?></strong><small class="waktu-post"><?= sehati_h('Contoh balasan') ?></small></div>
                </div>
                <p class="isi-post mt-2 mb-0"><?= sehati_h('Boleh! Kita bisa belajar bersama dan saling membantu.') ?></p>
              </article>
            </div>
          </div>
        </div>
        <p class="catatan-kiri mb-0"><?= sehati_h('Ruang komunikasi mahasiswa Teknologi Informasi · Universitas Sumatera Utara') ?></p>
      </section>
      <!-- Formulir memuat isian, umpan balik validasi, dan tombol pengiriman. -->
      <section
        class="col-12 col-lg-5 panel-kanan d-flex flex-column align-items-center justify-content-center px-3 px-sm-4 py-4 py-lg-5">
        <div class="w-100 d-lg-none text-center mb-3">
          <img src="../assets/gambar/brand_sehaTI.png" alt="<?= sehati_h('Logo sehaTI') ?>" class="logo-mobile">
        </div>
        <div class="form-shell w-100 mx-auto p-3 p-sm-4 p-lg-0">
          <a href="../akun/login.php" class="btn-kembali d-inline-flex align-items-center mb-3"
            aria-label="<?= sehati_h('Kembali ke halaman masuk') ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
              stroke-linejoin="round" aria-hidden="true">
              <path d="M19 12H5" />
              <path d="m12 19-7-7 7-7" />
            </svg>
          </a>
          <header class="text-center mb-4">
            <h1 class="judul-form mb-2"><?= sehati_h('Bantuan Akun') ?> <span class="nama-sehati">seha<span
                  class="warna-emas">TI</span></span></h1>
            <p class="subjudul-form mb-0"><?= sehati_h('Lupa kata sandi? Kirim laporan agar tim admin bisa menghubungimu melalui WhatsApp.') ?></p>
          </header>
          <?php if ($pesan !== ''): ?>
            <div class="alert alert-<?= $jenisPesan ?> small" role="alert"><?= aman(sehati_t($pesan)) ?></div>
          <?php endif; ?>
          <form method="post" data-auth-form="bantuan">
            <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_bantuan']) ?>">
            <div class="mb-3">
              <label for="nim" class="form-label"><?= sehati_h('Nomor Induk Mahasiswa (NIM)') ?></label>
              <input type="text" class="form-control" id="nim" name="nim" placeholder="<?= sehati_h('Masukkan NIM') ?>" maxlength="9"
                inputmode="numeric" pattern="[0-9]{9}" autocomplete="username" aria-describedby="pesan-nim"
                value="<?= aman($nim) ?>" required data-validasi>
              <div class="invalid-feedback" id="pesan-nim" aria-live="polite"></div>
            </div>
            <div class="mb-3">
              <label for="nomor_wa" class="form-label"><?= sehati_h('Nomor WhatsApp aktif') ?></label>
              <input type="tel" class="form-control" id="nomor_wa" name="nomor_wa" placeholder="<?= sehati_h('Contoh format: 08XXXXXXXXXX') ?>"
                maxlength="20" autocomplete="tel" inputmode="tel" aria-describedby="pesan-nomor_wa"
                value="<?= aman($nomorWa) ?>" required data-validasi>
              <div class="invalid-feedback" id="pesan-nomor_wa" aria-live="polite"></div>
            </div>
            <div class="mb-3">
              <label class="form-label"><?= sehati_h('Jenis kendala') ?></label>
              <div class="kendala-tetap d-flex align-items-center justify-content-between px-3 py-2 gap-2">
                <span class="fw-semibold"><?= sehati_h('Lupa kata sandi') ?></span>
              </div>
            </div>
            <button type="submit" class="btn btn-primary btn-masuk w-100 mt-2"><?= sehati_h('Kirim Laporan') ?></button>
          </form>
          <p class="teks-bantuan text-center mt-3 mb-0"><?= sehati_h('Jangan kirim kata sandi atau OTP. Admin akan memverifikasi identitasmu terlebih dahulu.') ?></p>
          <p class="teks-bantuan text-center border-top mt-4 pt-3 mb-0"><a href="../akun/login.php"
              class="fw-semibold text-decoration-none"><?= sehati_h('Kembali ke halaman masuk') ?></a></p>
        </div>
      </section>
    </div>
  </main>
  <script src="../assets/js/akun/lupa-kata-sandi.js?v=bahasa1"></script>
</body>

</html>