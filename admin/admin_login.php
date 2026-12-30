<?php
// Autentikasi administrator: validasi formulir, pembatasan percobaan, pemeriksaan hash kata sandi, dan pembentukan sesi admin.
// Sesi admin digunakan terpisah dari sesi mahasiswa.
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('admin');

if (!empty($_SESSION['admin_id'])) {
  header('Location: admin_dashboard.php');
  exit;
}

if (empty($_SESSION['csrf_admin_login'])) {
  $_SESSION['csrf_admin_login'] = bin2hex(random_bytes(32));
}

$pesan = $_SESSION['pesan_login_admin'] ?? '';
unset($_SESSION['pesan_login_admin']);

// POST memeriksa token, format isian, dan batas percobaan sebelum mencocokkan hash sandi.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
  $sandi = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
  $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';

  if (!hash_equals($_SESSION['csrf_admin_login'], $token)) {
    $pesan = 'Muat ulang halaman, lalu coba lagi.';
  } elseif ($username === '' || $sandi === '') {
    $pesan = 'Nama pengguna dan kata sandi wajib diisi.';
  } else {
    try {
      require __DIR__ . '/../config/koneksi.php';

      require_once __DIR__ . '/../config/fungsi-batas.php';
      if (!sehatiBatas($pdo, 'login-admin-ip', sehatiIP(), 30, 900) || !sehatiBatas($pdo, 'login-admin-akun', strtolower($username), 10, 900)) {
        $pesan = 'Terlalu banyak percobaan masuk. Coba lagi nanti.';
      } else {
        $cek = $pdo->prepare(
          'SELECT id, username, password
                 FROM admin
                 WHERE username = :username
                 LIMIT 1'
        );

        $cek->execute(['username' => $username]);
        $admin = $cek->fetch();


        $cocok = strlen($sandi) <= 4096 && !str_contains($sandi, "\0") && password_verify($sandi, (string) ($admin['password'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.'));
        // Sesi admin dibentuk hanya setelah nama pengguna dan kata sandi cocok; ID sesi diperbarui.
        if (!$admin || !$cocok) {
          $pesan = 'Nama pengguna atau kata sandi salah.';
        } else {
          session_regenerate_id(true);

          $_SESSION['sidik_admin'] = hash('sha256', (string) $admin['password']);
          $_SESSION['admin_id'] = (int) $admin['id'];
          $_SESSION['admin_username'] = $admin['username'];
          $_SESSION['aktivitas_terakhir'] = time();

          unset($_SESSION['csrf_admin_login']);

          header('Location: admin_dashboard.php', true, 303);
          exit;
        }
      }
    } catch (Throwable $e) {
      error_log($e->getMessage());
      $pesan = 'Belum bisa masuk. Coba lagi nanti.';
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
  <meta name="description" content="Layanan administrasi sehaTI untuk mahasiswa Teknologi Informasi USU.">
  <title><?= sehati_h('Masuk Admin | sehaTI') ?></title>
  <link rel="icon" type="image/png" sizes="any" href="../assets/gambar/brand_sehaTI.png?v=2">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.6/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="../assets/css/admin/login-admin.css">
  <link rel="stylesheet" href="../assets/css/akun/responsif-akun.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

<body>
  <main class="container-fluid p-0">
    <div class="row g-0 min-vh-100">
      <!-- Panel pengenalan admin menggunakan identitas visual yang konsisten dengan halaman mahasiswa. -->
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
            <div class="area-postingan mt-4" aria-label="<?= sehati_h('Contoh fitur dashboard admin') ?>">
              <article class="kartu-postingan kartu-utama">
                <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                  <strong class="nama-post"><?= sehati_h('Pendaftaran Mahasiswa') ?></strong><span class="tag-topik"><?= sehati_h('#Verifikasi') ?></span>
                </div>
                <div class="d-flex align-items-center gap-2">
                  <span class="avatar d-flex align-items-center justify-content-center">PM</span>
                  <div><strong class="nama-post d-block"><?= sehati_h('Kelola mahasiswa') ?></strong><small class="waktu-post"><?= sehati_h('Akun TI 2026') ?></small></div>
                </div>
                <p class="isi-post my-2"><?= sehati_h('Tinjau pendaftaran baru, setujui akun, dan kelola data mahasiswa aktif.') ?></p>
                <div class="aksi-post pt-2"><?= sehati_h('Pendaftaran · Mahasiswa') ?></div>
              </article>
              <article class="kartu-postingan kartu-kedua">
                <div class="d-flex align-items-center gap-2">
                  <span class="avatar avatar-biru d-flex align-items-center justify-content-center">BA</span>
                  <div><strong class="nama-post d-block"><?= sehati_h('Bantuan Akun') ?></strong><small class="waktu-post"><?= sehati_h('Laporan mahasiswa') ?></small></div>
                </div>
                <p class="isi-post my-2"><?= sehati_h('Tinjau permintaan bantuan kata sandi.') ?></p>
                <span class="tag-topik"><?= sehati_h('#Bantuan') ?></span>
              </article>
              <article class="kartu-postingan kartu-balasan">
                <div class="d-flex align-items-center gap-2">
                  <span class="avatar avatar-hijau d-flex align-items-center justify-content-center">MK</span>
                  <div><strong class="nama-post d-block"><?= sehati_h('Moderasi Konten') ?></strong><small class="waktu-post"><?= sehati_h('Pengelolaan sehaTI') ?></small></div>
                </div>
                <p class="isi-post mt-2 mb-0"><?= sehati_h('Tinjau laporan konten, pengumuman, serta saran dan masukan mahasiswa.') ?></p>
              </article>
            </div>
          </div>
        </div>
        <p class="catatan-kiri mb-0"><?= sehati_h('Ruang Khusus Admin Baik Hati Dari Kom A · Universitas Sumatera Utara') ?></p>
      </section>

      <!-- Formulir admin menyediakan nama pengguna, kata sandi, dan umpan balik autentikasi. -->
      <section
        class="col-12 col-lg-5 panel-kanan d-flex flex-column align-items-center justify-content-center px-3 px-sm-4 py-4 py-lg-5">
        <div class="w-100 d-lg-none text-center mb-3">
          <img src="../assets/gambar/brand_sehaTI.png" alt="<?= sehati_h('Logo sehaTI') ?>" class="logo-mobile">
        </div>
        <div class="form-shell w-100 mx-auto p-3 p-sm-4 p-lg-0">
          <header class="text-center mb-4">
            <h1 class="judul-form mb-2"><?= sehati_h('Login Admin') ?> <span class="nama-sehati">seha<span
                  class="warna-emas">TI</span></span></h1>
            <p class="subjudul-form mb-0"><?= sehati_h('Masuk untuk mengelola layanan dan aktivitas sehaTI.') ?></p>
          </header>
          <?php if ($pesan !== ''): ?>
            <div class="alert alert-danger small" role="alert">
              <?= htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') ?>
            </div>
          <?php endif; ?>
          <form method="post" data-auth-form="admin-login">
            <input type="hidden" name="csrf_token"
              value="<?= htmlspecialchars($_SESSION['csrf_admin_login'], ENT_QUOTES, 'UTF-8') ?>">
            <div class="mb-3">
              <label for="username" class="form-label"><?= sehati_h('Nama pengguna') ?></label>
              <input type="text" class="form-control" id="username" name="username"
                placeholder="<?= sehati_h('Masukkan nama pengguna admin') ?>" autocomplete="username" aria-describedby="pesan-username"
                required data-validasi>
              <div class="invalid-feedback" id="pesan-username" aria-live="polite"></div>
            </div>
            <div class="mb-3">
              <label for="password" class="form-label"><?= sehati_h('Kata sandi') ?></label>
              <div class="sandi-wrap">
                <input type="password" class="form-control" id="password" name="password"
                  placeholder="<?= sehati_h('Masukkan kata sandi') ?>" autocomplete="current-password" aria-describedby="pesan-password"
                  required data-validasi>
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
            <button type="submit" class="btn btn-primary btn-masuk w-100 mt-2"><?= sehati_h('Masuk') ?></button>
          </form>
          <div class="text-center border-top mt-4 pt-3">
            <p class="teks-bantuan mb-0"><?= sehati_h('Akses khusus pengelola sehaTI') ?></p>
            <p class="teks-bantuan mt-3 mb-0"><?= sehati_h('Teknologi Informasi · Universitas Sumatera Utara') ?></p>
          </div>
        </div>
      </section>

    </div>
  </main>
  <script src="../assets/js/admin/login-admin.js?v=bahasa1"></script>
</body>

</html>