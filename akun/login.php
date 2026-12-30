<?php
// Autentikasi mahasiswa menggunakan NIM dan kata sandi. Status akun menentukan apakah mahasiswa dapat masuk atau harus mengganti sandi.
// Sesi mahasiswa dan token formulir masuk.
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('mahasiswa');

$pesan = '';
$pesanMasukUlang = (string)($_SESSION['pesan_masuk_ulang'] ?? '');
unset($_SESSION['pesan_masuk_ulang']);
$pesanSandi = (string)($_SESSION['pesan_login_sandi'] ?? '');
unset($_SESSION['pesan_login_sandi']);
$nim = '';

if (empty($_SESSION['csrf_login'])) {
    $_SESSION['csrf_login'] = bin2hex(random_bytes(32));
}

if (!empty($_SESSION['mahasiswa_id'])) {
    header('Location: ../mahasiswa/Home.php');
    exit;
}

// Validasi token, NIM, dan kata sandi dari formulir.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $nim = is_string($_POST['nim'] ?? null) ? trim($_POST['nim']) : '';
    $sandi = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';

    if (!hash_equals($_SESSION['csrf_login'], $token)) {
        $pesan = 'Muat ulang halaman, lalu coba lagi.';
    } elseif (!preg_match('/^[0-9]{9}$/', $nim) || $sandi === '' || strlen($sandi) > 4096 || str_contains($sandi, "\0")) {
        $pesan = 'Masukkan NIM (9 angka) dan kata sandi.';
    } else {
        // Pembatasan berdasarkan IP dan kombinasi NIM-IP dilakukan sebelum pemeriksaan kredensial.
        try {
            require __DIR__ . '/../config/koneksi.php';
            require_once __DIR__ . '/../config/fungsi-batas.php';
            if (!sehatiBatas($pdo,'login-ip',sehatiIP(),60,900) || !sehatiBatas($pdo,'login-nim-ip',$nim.'|'.sehatiIP(),10,900)) {
                http_response_code(429);
                throw new DomainException('Terlalu banyak percobaan masuk. Coba lagi dalam 15 menit.');
            }

            // Pemeriksaan kata sandi dan status akun mahasiswa.
            $cek = $pdo->prepare(
                'SELECT id, nim, nama, password, status, wajib_ganti_sandi
                 FROM mahasiswa WHERE nim = :nim LIMIT 1'
            );

            $cek->execute(['nim' => $nim]);
            $akun = $cek->fetch();

            $hashCek = $akun ? (string)$akun['password'] : '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
            $cocok = password_verify($sandi, $hashCek);
            // Kredensial yang salah tidak membentuk sesi; status akun diperiksa setelah hash cocok.
            if (!$akun || !$cocok) {
                $pesan = 'NIM atau kata sandi salah.';
            } elseif ($akun['status'] !== 'aktif') {
                $pesan = $akun['status'] === 'menunggu'
                    ? 'Akun masih menunggu persetujuan admin.'
                    : 'Akun belum dapat digunakan. Hubungi admin sehaTI.';
            } else {
                // Penyimpanan identitas dan pemilihan halaman setelah login.
                session_regenerate_id(true);

                $_SESSION = [];
                $_SESSION['sidik_sandi'] = hash('sha256', (string)$akun['password']);
                $_SESSION['aktivitas_terakhir'] = time();
                $_SESSION['mahasiswa_id'] = (int) $akun['id'];
                $_SESSION['nim'] = $akun['nim'];
                $_SESSION['nama'] = $akun['nama'];
                $_SESSION['wajib_ganti_sandi'] = (int) $akun['wajib_ganti_sandi'];

                $tujuan = (int) $akun['wajib_ganti_sandi'] === 1
                    ? 'ganti_kata_sandi.php'
                    : '../mahasiswa/Home.php';

                header('Location: ' . $tujuan, true, 303);
                exit;
            }
        } catch (DomainException $e) {
            $pesan = $e->getMessage();
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $pesan = 'Belum bisa masuk. Silakan coba lagi nanti.';
        }
    }
}
?>

<!doctype html>
<html lang="<?= sehati_bahasa() ?>">
  <head>
  <script src="../assets/js/umum/bahasa.js?v=1"></script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="sehaTI, media sosial mahasiswa Teknologi Informasi USU.">
    <title><?= sehati_h('Masuk | sehaTI') ?></title>
    <link rel="icon" type="image/png" sizes="any" href="../assets/gambar/brand_sehaTI.png?v=2">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.6/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/css/akun/formulir-akun.css?v=final1">
    <link rel="stylesheet" href="../assets/css/akun/responsif-akun.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

  <body>
    <main class="container-fluid p-0">
      <div class="row g-0 min-vh-100">
        <!-- Panel pengenalan sehaTI untuk mahasiswa. -->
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

              <!-- Contoh postingan pada panel pengenalan. -->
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
        <section
          class="col-12 col-lg-5 panel-kanan d-flex flex-column align-items-center justify-content-center px-3 px-sm-4 py-4 py-lg-5">
          <div class="w-100 d-lg-none text-center mb-3">
            <img src="../assets/gambar/brand_sehaTI.png" alt="<?= sehati_h('Logo sehaTI') ?>" class="logo-mobile">
          </div>
          <div class="form-shell w-100 mx-auto p-3 p-sm-4 p-lg-0">
            <header class="text-center mb-4">
              <h1 class="judul-form mb-2"><?= sehati_h('Masuk ke') ?> <span class="nama-sehati">seha<span class="warna-emas">TI</span></span>
              </h1>
              <p class="subjudul-form mb-0"><?= sehati_h('Lanjutkan cerita dan diskusi bersama keluarga besar TI 26.') ?></p>
            </header>
            <?php if ($pesanMasukUlang !== ''): ?>
              <div class="alert alert-info small" role="status"><?= sehati_h($pesanMasukUlang) ?></div>
            <?php endif; ?>
            <?php if ($pesanSandi !== ''): ?>
              <div class="alert alert-success small" role="status"><?= sehati_h($pesanSandi) ?></div>
            <?php endif; ?>
            <?php if ($pesan !== ''): ?>
              <div class="alert alert-<?= str_starts_with($pesan, 'Formulir valid') ? 'info' : 'danger' ?> small"
                role="status"><?= sehati_h($pesan) ?></div>
            <?php endif; ?>
            <!-- Formulir login mahasiswa dengan NIM dan kata sandi. -->
            <form method="post" data-auth-form="login">
              <input type="hidden" name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_login'], ENT_QUOTES, 'UTF-8') ?>">
              <div class="mb-3">
                <label for="nim" class="form-label"><?= sehati_h('Nomor Induk Mahasiswa (NIM)') ?></label>
                <input type="text" class="form-control" id="nim" name="nim" placeholder="<?= sehati_h('Masukkan NIM') ?>" inputmode="numeric"
                  maxlength="9" autocomplete="username" pattern="[0-9]{9}" aria-describedby="pesan-nim"
                  value="<?= htmlspecialchars($nim, ENT_QUOTES, 'UTF-8') ?>" required data-validasi>
                <div class="invalid-feedback" id="pesan-nim" aria-live="polite"></div>
              </div>
              <div class="mb-3">
                <label for="password" class="form-label"><?= sehati_h('Kata sandi') ?></label>
                <div class="sandi-wrap">
                  <input type="password" class="form-control" id="password" name="password"
                    placeholder="<?= sehati_h('Masukkan kata sandi') ?>" autocomplete="current-password" aria-describedby="pesan-password"
                    required data-validasi>
                  <!-- Tombol tampilkan atau sembunyikan kata sandi. -->
                  <button type="button" class="lihat-sandi d-flex align-items-center justify-content-center"
                    data-toggle-password="password" data-label="<?= sehati_h('kata sandi') ?>" aria-label="<?= sehati_h('Tampilkan kata sandi') ?>"
                    aria-pressed="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                      stroke-linejoin="round" aria-hidden="true">
                      <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6z" />
                      <circle cx="12" cy="12" r="3" />
                      <path class="garis-mata d-none" d="M3 21 21 3" />
                    </svg>
                  </button>
                </div>
                <div class="invalid-feedback" id="pesan-password" aria-live="polite"></div>
              </div>

              <!-- Tombol masuk ke akun mahasiswa. -->
              <button type="submit" class="btn btn-primary btn-masuk w-100 mt-2"><?= sehati_h('Masuk') ?></button>
            </form>

            <!-- Pendaftaran dan bantuan untuk mahasiswa yang lupa kata sandi. -->
            <a href="daftar_akun.php"
              class="btn btn-daftar w-100 mt-2 d-flex align-items-center justify-content-center"><?= sehati_h('Daftar akun') ?></a>
            <div class="text-center border-top mt-4 pt-3">
              <p class="teks-bantuan mb-1"><a href="lupa_kata_sandi.php" class="fw-semibold text-decoration-none"><?= sehati_h('Lupa kata sandi?') ?></a></p>
              <p class="teks-bantuan mb-0"><?= sehati_h('Butuh bantuan akun? Hubungi admin sehaTI.') ?></p>
              <p class="teks-bantuan mt-3 mb-0"><?= sehati_h('Khusus mahasiswa Teknologi Informasi USU') ?></p>
            </div>
          </div>
        </section>
      </div>
    </main>
    <script src="../assets/js/akun/formulir-akun.js?v=bahasa1"></script>
  </body>
</html>
