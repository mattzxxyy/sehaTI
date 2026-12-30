<?php
// Pendaftaran mahasiswa: data identitas divalidasi, kata sandi di-hash, dan akun baru disimpan untuk verifikasi admin.
// Alur pendaftaran memproses identitas, pemeriksaan NIM, dan penyimpanan akun baru.
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('mahasiswa');

$nama = $nim = $kom = $pesan = '';
$angkatan = '2026';
$jenisPesan = 'danger';

if (!isset($_SESSION['csrf_daftar'])) {
    $_SESSION['csrf_daftar'] = bin2hex(random_bytes(32));
}

if (isset($_SESSION['pesan_daftar'])) {
    $pesan = $_SESSION['pesan_daftar'];
    $jenisPesan = 'success';
    unset($_SESSION['pesan_daftar']);
}

// Masukan pendaftaran dinormalisasi dan diperiksa terhadap token CSRF serta aturan identitas dan kata sandi.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $nama = trim(is_string($_POST['nama'] ?? null) ? $_POST['nama'] : '');
    $nim = trim(is_string($_POST['nim'] ?? null) ? $_POST['nim'] : '');
    $kom = trim(is_string($_POST['kom'] ?? null) ? $_POST['kom'] : '');
    $sandi = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $konfirmasi = is_string($_POST['konfirmasi_password'] ?? null) ? $_POST['konfirmasi_password'] : '';
    $csrf = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';

    if (!hash_equals($_SESSION['csrf_daftar'], $csrf)) {
        $pesan = 'Halaman perlu dimuat ulang. Silakan coba lagi.';
    } elseif ($nama === '' || $nim === '' || $kom === '' || $sandi === '' || $konfirmasi === '') {
        $pesan = 'Lengkapi semua kolom terlebih dahulu.';
    } elseif (!preg_match('/\A.{1,100}\z/u', $nama) || !preg_match('/[\p{L}\p{N}]/u',$nama) || preg_match('/[\p{Cc}\p{Cf}]/u',$nama)) {
        $pesan = 'Masukkan nama yang sesuai, maksimal 100 karakter.';
    } elseif (!preg_match('/^[0-9]{9}$/', $nim)) {
        $pesan = 'Masukkan NIM yang terdiri dari 9 angka.';
    } elseif ((int) $nim < 990000001 || (int) $nim > 990000149) {
        $pesan = 'Gunakan NIM demo 990000001 sampai 990000149.';
    } elseif (!in_array($kom, ['KOM A', 'KOM B', 'KOM C'], true)) {
        $pesan = 'Pilih KOM A, KOM B, atau KOM C.';
    } elseif (strlen($sandi) > 72) {
        $pesan = 'Kata sandi terlalu panjang. Coba gunakan kata sandi yang lebih pendek.';
    } elseif (!preg_match('/\A.{12,72}\z/us', $sandi) || str_contains($sandi, "\0") || trim($sandi) === '') {
        $pesan = 'Gunakan minimal 12 karakter dan jangan hanya memakai spasi.';
    } elseif ($sandi !== $konfirmasi) {
        $pesan = 'Kedua kata sandi belum sama.';
    } else {
        // Batas pendaftaran mengurangi percobaan berulang; NIM diperiksa sebelum akun baru disimpan.
        try {
            require __DIR__ . '/../config/koneksi.php';
            require_once __DIR__ . '/../config/fungsi-batas.php';
            if (!sehatiBatas($pdo,'daftar-ip',sehatiIP(),8,3600)) {
                http_response_code(429); throw new DomainException('Terlalu banyak pendaftaran. Coba lagi nanti.');
            }

            $cek = $pdo->prepare(
                'SELECT id FROM mahasiswa WHERE nim = :nim LIMIT 1'
            );
            $cek->execute(['nim' => $nim]);

            // NIM yang telah terdaftar tidak dibuat sebagai akun kedua.
            if ($cek->fetch()) {
                $pesan = 'NIM sudah terdaftar.';
            } else {
                $hash = password_hash($sandi, PASSWORD_DEFAULT);

                $simpan = $pdo->prepare(
                    'INSERT INTO mahasiswa
                     (nim, nama, angkatan, kom, password, status, wajib_ganti_sandi)
                     VALUES
                     (:nim, :nama, :angkatan, :kom, :password, :status, :wajib)'
                );

                $simpan->execute([
                    'nim' => $nim,
                    'nama' => $nama,
                    'angkatan' => $angkatan,
                    'kom' => $kom,
                    'password' => $hash,
                    'status' => 'menunggu',
                    'wajib' => 0
                ]);

                $_SESSION['pesan_daftar'] = 'Pendaftaran berhasil dikirim. Tunggu persetujuan admin.';
                $_SESSION['csrf_daftar'] = bin2hex(random_bytes(32));

                header('Location: daftar_akun.php', true, 303);
                exit;
            }
        } catch (DomainException $e) {
            $pesan = $e->getMessage();
        } catch (PDOException $e) {
            error_log($e->getMessage());

            $pesan = $e->getCode() === '23000'
                ? 'Pendaftaran belum berhasil. Jika NIM sudah terdaftar, silakan masuk atau minta bantuan akun.'
                : 'Pendaftaran belum berhasil. Silakan coba lagi nanti.';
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
    <title><?= sehati_h('Daftar | sehaTI') ?></title>
    <link rel="icon" type="image/png" sizes="any" href="../assets/gambar/brand_sehaTI.png?v=2">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.6/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/css/akun/daftar-akun.css">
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
                                <span><?= sehati_h('Satu Rasa,') ?></span><span class="satu-hati"><?= sehati_h('Satu Hati,') ?></span><span
                                    class="satu-ti"><?= sehati_h('Satu TI.') ?></span>
                            </h2>
                            <p class="deskripsi-kiri mx-auto mb-0"><?= sehati_h('sehaTI memudahkan mahasiswa TI USU, khususnya angkatan 2026, berbagi pengalaman kuliah, bertanya, dan saling membantu melalui postingan.') ?></p>
                        </div>
                        <div class="area-postingan mt-4" aria-label="<?= sehati_h('Contoh postingan sehaTI') ?>">
                            <article class="kartu-postingan kartu-utama">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                    <strong class="nama-post"><?= sehati_h('Contoh postingan') ?></strong><span
                                        class="tag-topik"><?= sehati_h('#Diskusi') ?></span>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="avatar d-flex align-items-center justify-content-center">BI</span>
                                    <div><strong class="nama-post d-block">Demo A</strong><small class="waktu-post"><?= sehati_h('TI 2026 · 15 menit lalu') ?></small></div>
                                </div>
                                <p class="isi-post my-2"><?= sehati_h('Ada yang mau berdiskusi tentang tugas pemrograman web?') ?></p>
                                <div class="aksi-post pt-2"><?= sehati_h('Contoh interaksi') ?></div>
                            </article>
                            <article class="kartu-postingan kartu-kedua">
                                <div class="d-flex align-items-center gap-2">
                                    <span
                                        class="avatar avatar-biru d-flex align-items-center justify-content-center">ZE</span>
                                    <div><strong class="nama-post d-block">Demo B</strong><small class="waktu-post">TI
                                            2026</small></div>
                                </div>
                                <p class="isi-post my-2"><?= sehati_h('Besok ada yang mau belajar Daspro bareng?') ?></p>
                                <span class="tag-topik"><?= sehati_h('#RuangBelajar') ?></span>
                            </article>
                            <article class="kartu-postingan kartu-balasan">
                                <div class="d-flex align-items-center gap-2">
                                    <span
                                        class="avatar avatar-hijau d-flex align-items-center justify-content-center">FA</span>
                                    <div><strong class="nama-post d-block"><?= sehati_h('Demo C membalas') ?></strong><small
                                            class="waktu-post"><?= sehati_h('Baru saja') ?></small></div>
                                </div>
                                <p class="isi-post mt-2 mb-0"><?= sehati_h('Boleh! Kita bisa belajar bersama dan saling membantu.') ?></p>
                            </article>
                        </div>
                    </div>
                </div>
                <p class="catatan-kiri mb-0"><?= sehati_h('Ruang komunikasi mahasiswa Teknologi Informasi · Universitas Sumatera Utara') ?>
                </p>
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
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M19 12H5" />
                            <path d="m12 19-7-7 7-7" />
                        </svg>
                    </a>
                    <header class="text-center mb-4">
                        <h1 class="judul-form mb-2"><?= sehati_h('Buat akun') ?> <span class="nama-sehati">seha<span
                                    class="warna-emas">TI</span></span></h1>
                        <p class="subjudul-form mb-0"><?= sehati_h('Mulai berbagi cerita dan berdiskusi bersama keluarga besar TI 26.') ?>
                        </p>
                    </header>
                    <?php if ($pesan !== ''): ?>
                        <div class="alert alert-<?= $jenisPesan ?> small" role="alert"><?= aman(sehati_t($pesan)) ?></div>
                    <?php endif; ?>
                    <form method="post" data-auth-form="daftar">
                        <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_daftar']) ?>">
                        <div class="mb-3">
                            <label for="nama" class="form-label"><?= sehati_h('Nama lengkap') ?></label>
                            <input type="text" class="form-control" id="nama" name="nama"
                                placeholder="<?= sehati_h('Masukkan nama lengkap') ?>" maxlength="100" autocomplete="name"
                                aria-describedby="pesan-nama" value="<?= aman($nama) ?>" required data-validasi>
                            <div class="invalid-feedback" id="pesan-nama" aria-live="polite"></div>
                        </div>
                        <div class="mb-3">
                            <label for="nim" class="form-label"><?= sehati_h('Nomor Induk Mahasiswa (NIM)') ?></label>
                            <input type="text" class="form-control" id="nim" name="nim" placeholder="<?= sehati_h('Masukkan NIM') ?>"
                                maxlength="9" inputmode="numeric" pattern="[0-9]{9}" autocomplete="username"
                                aria-describedby="pesan-nim" value="<?= aman($nim) ?>" required data-validasi>
                            <div class="invalid-feedback" id="pesan-nim" aria-live="polite"></div>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <label for="angkatan" class="form-label"><?= sehati_h('Angkatan') ?></label>
                                <input type="text" class="form-control" id="angkatan" name="angkatan" value="2026"
                                    readonly>
                            </div>
                            <div class="col-6">
                                <label for="kom" class="form-label"><?= sehati_h('KOM') ?></label>
                                <select class="form-select" id="kom" name="kom" aria-describedby="pesan-kom" required
                                    data-validasi>
                                    <option value=""><?= sehati_h('Pilih KOM') ?></option>
                                    <option value="KOM A" <?= $kom === 'KOM A' ? 'selected' : '' ?>><?= sehati_h('KOM A') ?></option>
                                    <option value="KOM B" <?= $kom === 'KOM B' ? 'selected' : '' ?>><?= sehati_h('KOM B') ?></option>
                                    <option value="KOM C" <?= $kom === 'KOM C' ? 'selected' : '' ?>><?= sehati_h('KOM C') ?></option>
                                </select>
                                <div class="invalid-feedback" id="pesan-kom" aria-live="polite"></div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label"><?= sehati_h('Kata sandi') ?></label>
                            <div class="sandi-wrap">
                                <input type="password" class="form-control" id="password" name="password"
                                    placeholder="<?= sehati_h('Minimal 12 karakter') ?>" autocomplete="new-password"
                                    aria-describedby="pesan-password" required data-validasi minlength="12">
                                <button type="button"
                                    class="lihat-sandi d-flex align-items-center justify-content-center"
                                    data-toggle-password="password" data-label="<?= sehati_h('kata sandi') ?>"
                                    aria-label="<?= sehati_h('Tampilkan kata sandi') ?>" aria-pressed="false">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6z" />
                                        <circle cx="12" cy="12" r="3" />
                                        <path class="garis-mata d-none" d="M3 21 21 3" />
                                    </svg>
                                </button>
                            </div>
                            <div class="invalid-feedback" id="pesan-password" aria-live="polite"></div>
                        </div>
                        <div class="mb-3">
                            <label for="konfirmasi_password" class="form-label"><?= sehati_h('Konfirmasi kata sandi') ?></label>
                            <div class="sandi-wrap">
                                <input type="password" class="form-control" id="konfirmasi_password"
                                    name="konfirmasi_password" placeholder="<?= sehati_h('Ulangi kata sandi') ?>"
                                    autocomplete="new-password" aria-describedby="pesan-konfirmasi_password" required
                                    data-validasi minlength="12">
                                <button type="button"
                                    class="lihat-sandi d-flex align-items-center justify-content-center"
                                    data-toggle-password="konfirmasi_password" data-label="<?= sehati_h('konfirmasi kata sandi') ?>"
                                    aria-label="<?= sehati_h('Tampilkan konfirmasi kata sandi') ?>" aria-pressed="false">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6z" />
                                        <circle cx="12" cy="12" r="3" />
                                        <path class="garis-mata d-none" d="M3 21 21 3" />
                                    </svg>
                                </button>
                            </div>
                            <div class="invalid-feedback" id="pesan-konfirmasi_password" aria-live="polite"></div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-masuk w-100 mt-1"><?= sehati_h('Daftar akun') ?></button>
                    </form>
                    <p class="teks-bantuan text-center border-top mt-4 pt-3 mb-0"><?= sehati_h('Sudah punya akun?') ?> <a
                            href="../akun/login.php" class="fw-semibold text-decoration-none"><?= sehati_h('Masuk') ?></a></p>
                </div>
            </section>
        </div>
    </main>
    <script src="../assets/js/akun/daftar-akun.js?v=bahasa1"></script>
</body>

</html>