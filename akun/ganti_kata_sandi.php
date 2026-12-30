<?php
// Penggantian kata sandi wajib bagi akun baru atau akun yang direset. Kata sandi lama diverifikasi sebelum hash baru disimpan.
// Penggantian wajib untuk akun baru atau yang direset admin.
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('mahasiswa');
sehati_perlu_login('mahasiswa', '../akun/login.php');
require __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/fungsi-keamanan.php';
$id = (int)$_SESSION['mahasiswa_id'];
$cek = $pdo->prepare('SELECT status, wajib_ganti_sandi FROM mahasiswa WHERE id = ? LIMIT 1');
$cek->execute([$id]);
$akun = $cek->fetch(PDO::FETCH_ASSOC);
if (!$akun || $akun['status'] !== 'aktif') sehati_keluar('../akun/login.php');
if ((int)$akun['wajib_ganti_sandi'] !== 1) {
    header('Location: ../mahasiswa/Pengaturan.php#keamanan-pengaturan', true, 303);
    exit;
}
$_SESSION['csrf_ganti'] ??= bin2hex(random_bytes(32));
$pesan = '';
$jenisPesan = 'danger';
// POST memeriksa token dan sandi saat ini, lalu memvalidasi sandi baru serta konfirmasi sebelum menyimpan hash.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $teks = static fn(string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    if (!hash_equals($_SESSION['csrf_ganti'], $teks('csrf_token'))) {
        http_response_code(403);
        $pesan = 'Muat ulang halaman, lalu coba lagi.';
    } else {
        try {
            $hasil = sehatiVerifikasiSandi($pdo, $id, $teks('password_lama'), true);
            if (!isset($hasil['hash'])) {
                $pesan = $hasil['pesan'];
            } else {
                $baru = $teks('password_baru');
                $pesan = sehatiValidasiSandiBaru($baru, $teks('konfirmasi_password'), $hasil['hash']);
                if ($pesan === '') {
                    if (sehatiSimpanSandi($pdo, $id, $hasil['hash'], $baru, true)) sehatiSelesaiUbahSandi('login.php');
                    $pesan = 'Data akun telah berubah. Masuk kembali dan coba lagi.';
                }
            }
        } catch (Throwable $e) {
            error_log('sehaTI penggantian wajib: ' . get_class($e));
            $pesan = 'Kata sandi belum dapat diubah. Silakan coba kembali.';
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
    <title><?= sehati_h('Ganti Kata Sandi | sehaTI') ?></title>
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
            <a href="../akun/login.php" class="btn-kembali d-inline-flex align-items-center mb-3"
              aria-label="<?= sehati_h('Kembali ke halaman masuk') ?>">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                stroke-linejoin="round" aria-hidden="true">
                <path d="M19 12H5" />
                <path d="m12 19-7-7 7-7" />
              </svg>
            </a>
            <header class="text-center mb-4">
              <h1 class="judul-form mb-2"><?= sehati_h('Ganti Kata Sandi') ?> <span class="nama-sehati">seha<span class="warna-emas">TI</span></span></h1>
              <p class="subjudul-form mb-0"><?= sehati_h('Setelah menggunakan kata sandi sementara dari admin, buat kata sandi baru untuk akunmu.') ?></p>
            </header>
            <div class="info-reset rounded-3 p-3 mb-3"><?= sehati_h('Masukkan kata sandi saat ini. Jika dibantu admin, gunakan kata sandi sementara yang diberikan.') ?></div>
            <?php if ($pesan !== ''): ?>
              <div class="alert alert-<?= $jenisPesan ?> small" role="alert">
                <?= sehati_h($pesan) ?>
              </div>
            <?php endif; ?>
            <!-- Formulir kata sandi lama, kata sandi baru, dan konfirmasi. -->
            <form method="post" data-auth-form="ganti">
              <input type="hidden" name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_ganti'], ENT_QUOTES, 'UTF-8') ?>">
              <div class="mb-3">
                <label for="password_lama" class="form-label"><?= sehati_h('Kata sandi lama') ?></label>
                <div class="sandi-wrap">
                  <input type="password" class="form-control" id="password_lama" name="password_lama"
                    placeholder="<?= sehati_h('Masukkan kata sandi lama') ?>" autocomplete="current-password"
                    aria-describedby="pesan-password_lama" required data-validasi>
                  <button type="button" class="lihat-sandi d-flex align-items-center justify-content-center"
                    data-toggle-password="password_lama" data-label="<?= sehati_h('kata sandi lama') ?>"
                    aria-label="<?= sehati_h('Tampilkan kata sandi lama') ?>" aria-pressed="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                      stroke-linejoin="round" aria-hidden="true">
                      <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6z" />
                      <circle cx="12" cy="12" r="3" />
                      <path class="garis-mata d-none" d="M3 21 21 3" />
                    </svg>
                  </button>
                </div>
                <div class="invalid-feedback" id="pesan-password_lama" aria-live="polite"></div>
              </div>
              <div class="mb-3">
                <label for="password_baru" class="form-label"><?= sehati_h('Kata sandi baru') ?></label>
                <div class="sandi-wrap">
                  <input type="password" class="form-control" id="password_baru" name="password_baru"
                    placeholder="<?= sehati_h('Buat kata sandi baru') ?>" autocomplete="new-password" aria-describedby="pesan-password_baru"
                    required data-validasi minlength="12">
                  <button type="button" class="lihat-sandi d-flex align-items-center justify-content-center"
                    data-toggle-password="password_baru" data-label="<?= sehati_h('kata sandi baru') ?>"
                    aria-label="<?= sehati_h('Tampilkan kata sandi baru') ?>" aria-pressed="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                      stroke-linejoin="round" aria-hidden="true">
                      <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6z" />
                      <circle cx="12" cy="12" r="3" />
                      <path class="garis-mata d-none" d="M3 21 21 3" />
                    </svg>
                  </button>
                </div>
                <div class="invalid-feedback" id="pesan-password_baru" aria-live="polite"></div>
              </div>
              <p class="teks-bantuan mt-n2"><?= sehati_h('Gunakan minimal 12 karakter dan pilih kata sandi yang berbeda dari sebelumnya. Setelah disimpan, kamu perlu masuk kembali.') ?></p>
              <div class="mb-3">
                <label for="konfirmasi_password" class="form-label"><?= sehati_h('Konfirmasi kata sandi baru') ?></label>
                <div class="sandi-wrap">
                  <input type="password" class="form-control" id="konfirmasi_password" name="konfirmasi_password"
                    placeholder="<?= sehati_h('Ulangi kata sandi baru') ?>" autocomplete="new-password"
                    aria-describedby="pesan-konfirmasi_password" required data-validasi minlength="12">
                  <button type="button" class="lihat-sandi d-flex align-items-center justify-content-center"
                    data-toggle-password="konfirmasi_password" data-label="<?= sehati_h('konfirmasi kata sandi baru') ?>"
                    aria-label="<?= sehati_h('Tampilkan konfirmasi kata sandi baru') ?>" aria-pressed="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                      stroke-linejoin="round" aria-hidden="true">
                      <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6z" />
                      <circle cx="12" cy="12" r="3" />
                      <path class="garis-mata d-none" d="M3 21 21 3" />
                    </svg>
                  </button>
                </div>
                <div class="invalid-feedback" id="pesan-konfirmasi_password" aria-live="polite"></div>
              </div>

              <!-- Tombol simpan kata sandi baru. -->
              <button type="submit" class="btn btn-primary btn-masuk w-100 mt-2"><?= sehati_h('Simpan Kata Sandi Baru') ?></button>
            </form>
            <p class="teks-bantuan text-center mt-3 mb-0"><?= sehati_h('Jangan membagikan kata sandi kepada siapa pun.') ?></p>
            <p class="teks-bantuan text-center border-top mt-4 pt-3 mb-0"><a href="../akun/login.php" class="fw-semibold text-decoration-none"><?= sehati_h('Kembali ke halaman masuk') ?></a></p>
          </div>
        </section>
      </div>
    </main>
    <script src="../assets/js/akun/formulir-akun.js?v=bahasa1"></script>
  </body>
</html>
