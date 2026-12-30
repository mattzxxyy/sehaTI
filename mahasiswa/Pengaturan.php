<?php
// Pengaturan profil, preferensi notifikasi, dan kata sandi. Setiap perubahan diproses atas identitas akun yang sedang masuk.
require_once __DIR__ . '/../config/avatar-mahasiswa.php';
// Akses pengaturan hanya untuk pemilik akun yang aktif.
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('mahasiswa');
sehati_perlu_login('mahasiswa', '../akun/login.php');
require __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/fungsi-keamanan.php';
require_once __DIR__ . '/../config/fungsi-batas.php';
header('Cache-Control: no-store, private');

$idSaya = (int) $_SESSION['mahasiswa_id'];
try {
  $cek = $pdo->prepare('SELECT id, nama, nim, angkatan, kom, bio, minat, password, status, wajib_ganti_sandi,
    notif_komentar, notif_reaksi, notif_pengumuman, notif_pertemanan, notif_pesan, notif_ruang
    FROM mahasiswa WHERE id = ? LIMIT 1');
  $cek->execute([$idSaya]);
  $akun = $cek->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  error_log('sehaTI pengaturan: ' . $e->getCode());
  http_response_code(503);
  exit('Pengaturan belum dapat dibuka. Coba lagi nanti atau hubungi admin sehaTI.');
}
if (!$akun || $akun['status'] !== 'aktif')
  sehati_keluar('../akun/login.php');
if ((int) $akun['wajib_ganti_sandi'] === 1) {
  header('Location: ../akun/ganti_kata_sandi.php', true, 303);
  exit;
}

$_SESSION['csrf_pengaturan'] ??= bin2hex(random_bytes(32));
// Mengamankan teks dari profil sebelum disisipkan ke HTML.
function amanPengaturan(string $s): string
{
  return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
// Menghitung jumlah karakter Unicode pada isian pengaturan.
function panjangPengaturan(string $s): int
{
  return preg_match('//u', $s) === 1 ? (int) preg_match_all('/./us', $s) : PHP_INT_MAX;
}
// Mengambil nilai POST bertipe string untuk validasi pengaturan.
function postPengaturan(string $k): string
{
  return is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
}
// Menyimpan pesan hasil tindakan lalu mengalihkan ke bagian pengaturan terkait.
function kembaliPengaturan(string $bagian, string $pesan, bool $sukses): never
{
  $_SESSION['flash_pengaturan'] = ['bagian' => $bagian, 'pesan' => $pesan, 'sukses' => $sukses];
  header('Location: Pengaturan.php#' . $bagian . '-pengaturan', true, 303);
  exit;
}
// Memeriksa bukti verifikasi kata sandi yang terikat akun, hash, dan masa berlaku pada sesi.
function buktiPengaturan(array $akun): bool
{
  $bukti = $_SESSION['bukti_sandi_pengaturan'] ?? null;
  $valid = is_array($bukti) && ($bukti['id'] ?? 0) === (int) $akun['id']
    && (int) ($bukti['batas'] ?? 0) > time() && is_string($bukti['sidik'] ?? null)
    && hash_equals(sehatiSidikSandi((string) $akun['password']), $bukti['sidik']);
  if (!$valid)
    unset($_SESSION['bukti_sandi_pengaturan']);
  return $valid;
}

$opsi = [
  'notif_komentar' => ['Komentar', 'Komentar baru dan balasan pada postinganmu.'],
  'notif_reaksi' => ['Suka', 'Saat seseorang menyukai postinganmu.'],
  'notif_pengumuman' => ['Pengumuman', 'Informasi resmi terbaru dari admin.'],
  'notif_pertemanan' => ['Pertemanan', 'Permintaan teman baru dan permintaan yang diterima.'],
  'notif_pesan' => ['Pesan', 'Pemberitahuan dan badge saat menerima pesan baru.'],
  'notif_ruang' => ['Ruang Belajar', 'Aktivitas di ruang yang kamu ikuti; suka dan komentar juga mengikuti preferensinya.'],
];
$flash = $_SESSION['flash_pengaturan'] ?? null;
unset($_SESSION['flash_pengaturan']);
$profil = ['nama' => (string) $akun['nama'], 'bio' => (string) $akun['bio'], 'minat' => (string) $akun['minat']];
$terverifikasi = buktiPengaturan($akun);
$aksi = postPengaturan('aksi');
// Setiap POST diperiksa token CSRF dan jenis tindakan; operasi profil serta preferensi memiliki batas aktivitas.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  if (!hash_equals($_SESSION['csrf_pengaturan'], postPengaturan('csrf_token'))) {
    http_response_code(403);
    $flash = ['bagian' => 'umum', 'pesan' => 'Halaman perlu dimuat ulang. Silakan coba lagi.', 'sukses' => false];
  } else {
    if ($aksi === 'bahasa') {
      if (sehati_simpan_bahasa(postPengaturan('bahasa'))) {
        header('Location: Pengaturan.php#bahasa-pengaturan', true, 303);
        exit;
      }
      kembaliPengaturan('bahasa', 'Pilihan bahasa tidak valid.', false);
    }
    $bagian = match ($aksi) { 'profil' => 'profil', 'notifikasi' => 'notifikasi', default => 'keamanan'};
    try {
      if (in_array($aksi, ['profil', 'notifikasi'], true) && !sehatiBatasAkun($pdo, $idSaya, 'pengaturan-' . $aksi, 20, 60))
        kembaliPengaturan($bagian, 'Terlalu banyak perubahan. Coba lagi nanti.', false);
      // Profil diperbarui setelah nama, bio, dan minat memenuhi batas karakter dan format.
      if ($aksi === 'profil') {
        foreach ($profil as $k => $_)
          $profil[$k] = trim(postPengaturan($k));
        if (!preg_match('/[\p{L}\p{N}]/u', $profil['nama']) || preg_match('/[\p{Cc}\p{Cf}]/u', $profil['nama']) || panjangPengaturan($profil['nama']) > 60 || panjangPengaturan($profil['bio']) > 200 || panjangPengaturan($profil['minat']) > 120) {
          $flash = ['bagian' => 'profil', 'pesan' => 'Masukkan nama tampilan (maksimal 60 karakter), bio maksimal 200 karakter, dan minat maksimal 120 karakter.', 'sukses' => false];
        } else {
          $q = $pdo->prepare("UPDATE mahasiswa SET nama=:nama, bio=:bio, minat=:minat WHERE id=:id AND status='aktif' AND wajib_ganti_sandi=0");
          $q->execute($profil + ['id' => $idSaya]);
          $_SESSION['nama'] = $profil['nama'];
          kembaliPengaturan('profil', 'Profil berhasil disimpan.', true);
        }
      } elseif ($aksi === 'notifikasi') {
        // Hanya kolom yang masuk daftar izin; profil dan identitas tidak disentuh.
        $nilai = [];
        foreach ($opsi as $kolom => $_)
          $nilai[$kolom] = postPengaturan($kolom) === '1' ? 1 : 0;
        $set = implode(', ', array_map(static fn($k) => $k . ' = :' . $k, array_keys($opsi)));
        $q = $pdo->prepare("UPDATE mahasiswa SET $set WHERE id=:id AND status='aktif' AND wajib_ganti_sandi=0");
        $q->execute($nilai + ['id' => $idSaya]);
        kembaliPengaturan('notifikasi', 'Preferensi notifikasi berhasil disimpan.', true);
      } elseif ($aksi === 'verifikasi_sandi') {
        unset($_SESSION['bukti_sandi_pengaturan']);
        $hasil = sehatiVerifikasiSandi($pdo, $idSaya, postPengaturan('password_lama'));
        // Verifikasi sandi lama menghasilkan bukti sementara yang diperlukan untuk tahap penggantian.
        if (!isset($hasil['hash']))
          kembaliPengaturan('keamanan', $hasil['pesan'], false);
        // Bukti hanya berlaku untuk sesi, akun, dan hash saat ini, selama lima menit.
        $_SESSION['bukti_sandi_pengaturan'] = ['id' => $idSaya, 'sidik' => sehatiSidikSandi($hasil['hash']), 'batas' => time() + SEHATI_BATAS_VERIFIKASI];
        kembaliPengaturan('keamanan', 'Kata sandi benar. Buat kata sandi baru dalam 5 menit.', true);
      } elseif ($aksi === 'simpan_sandi') {
        // Tahap penyimpanan memeriksa bukti verifikasi dan validasi sandi baru sebelum memperbarui hash.
        if (!buktiPengaturan($akun))
          kembaliPengaturan('keamanan', 'Verifikasi telah berakhir. Masukkan kembali kata sandi saat ini.', false);
        $baru = postPengaturan('password_baru');
        $pesan = sehatiValidasiSandiBaru($baru, postPengaturan('konfirmasi_password'), (string) $akun['password']);
        if ($pesan !== '')
          kembaliPengaturan('keamanan', $pesan, false);
        if (!sehatiSimpanSandi($pdo, $idSaya, (string) $akun['password'], $baru)) {
          unset($_SESSION['bukti_sandi_pengaturan']);
          kembaliPengaturan('keamanan', 'Demi keamanan, masukkan kembali kata sandi saat ini.', false);
        }
        sehatiSelesaiUbahSandi('../akun/login.php');
      } elseif ($aksi === 'batal_sandi') {
        unset($_SESSION['bukti_sandi_pengaturan']);
        kembaliPengaturan('keamanan', 'Perubahan kata sandi dibatalkan.', true);
      } else {
        http_response_code(400);
        $flash = ['bagian' => 'umum', 'pesan' => 'Tindakan ini tidak dapat dilakukan.', 'sukses' => false];
      }
    } catch (Throwable $e) {
      error_log('sehaTI pengaturan ' . $bagian . ': ' . get_class($e));
      $flash = ['bagian' => $bagian, 'pesan' => 'Perubahan belum dapat diproses. Silakan coba lagi.', 'sukses' => false];
    }
  }
}
$terverifikasi = buktiPengaturan($akun);
// Hash tidak diperlukan lagi untuk tampilan atau komponen sidebar.
unset($akun['password']);
// Menampilkan pesan hanya pada bagian pengaturan yang menghasilkan pesan tersebut.
function pesanPengaturan(?array $flash, string $bagian): void
{
  if (($flash['bagian'] ?? '') !== $bagian)
    return;
  $sukses = !empty($flash['sukses']);
  echo '<p class="pt-notice ' . ($sukses ? 'pt-success' : 'pt-error') . '" role="' . ($sukses ? 'status' : 'alert') . '">' . sehati_h((string) $flash['pesan']) . '</p>';
}
// Menghasilkan input token CSRF untuk formulir pengaturan.
function tokenPengaturan(): void
{
  echo '<input type="hidden" name="csrf_token" value="' . amanPengaturan($_SESSION['csrf_pengaturan']) . '">';
}
// Membentuk komponen input kata sandi beserta label dan kontrol tampilkan sandi.
function bidangSandiPengaturan(string $id, string $label, string $jenis, bool $baru = false): void
{ ?>
  <div class="pt-field">
    <label for="<?= amanPengaturan($id) ?>"><?= amanPengaturan(sehati_t($label)) ?></label>
    <div class="pt-password">
      <input id="<?= amanPengaturan($id) ?>" name="<?= amanPengaturan($id) ?>" type="password"
        autocomplete="<?= amanPengaturan($jenis) ?>" required<?= $baru ? ' minlength="12"' : ' maxlength="4096"' ?>>
      <button type="button" class="pt-eye" data-sandi="<?= amanPengaturan($id) ?>"
        aria-label="<?= sehati_h('Tampilkan') ?> <?= amanPengaturan(strtolower(sehati_t($label))) ?>" aria-pressed="false" hidden>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
          stroke-linejoin="round" aria-hidden="true">
          <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z" />
          <circle cx="12" cy="12" r="3" />
          <path class="pt-eye-slash" d="m3 3 18 18" hidden />
        </svg>
      </button>
    </div>
  </div>
<?php }
?>
<!doctype html>
<html lang="<?= sehati_bahasa() ?>">

<head>
  <script src="../assets/js/umum/bahasa.js?v=1"></script>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= sehati_h('sehaTI | Pengaturan') ?></title>
  <link rel="icon" type="image/png" href="../assets/gambar/brand_sehaTI.png?v=2">
  <link rel="stylesheet" href="../assets/css/umum/dasar-aplikasi.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/tata-letak.css?v=final1">
  <script src="../assets/js/umum/menu-navigasi.js?v=ui20261124c" defer></script>
  <link rel="stylesheet" href="../assets/css/mahasiswa/pengaturan.css?v=bahasa1">
  <link rel="stylesheet" href="../assets/css/umum/responsif-mahasiswa.css?v=ui20261124c">
  <link rel="stylesheet" href="../assets/css/mahasiswa/detail-mahasiswa.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

<body class="aplikasi-mahasiswa halaman-pengaturan">
  <div class="layout">
    <?php require __DIR__ . '/../config/pintasan-mahasiswa.php'; ?>
    <main class="konten-kolom" id="konten" tabindex="-1">
      <div class="isi-halaman">
        <div class="pt-wrap">
          <header class="pt-head">
            <h1><?= sehati_h('Pengaturan') ?></h1>
            <p><?= sehati_h('Kelola profil, preferensi notifikasi, dan keamanan akunmu.') ?></p>
          </header>
          <?php pesanPengaturan($flash, 'umum'); ?>
          <section class="pt-section" id="bahasa-pengaturan" aria-labelledby="judul-bahasa">
            <h2 id="judul-bahasa"><?= sehati_h('Bahasa tampilan') ?></h2>
            <p class="pt-desc"><?= sehati_h('Pilih bahasa antarmuka sehaTI. Perubahan akan diterapkan setelah halaman dimuat ulang.') ?></p>
            <?php pesanPengaturan($flash, 'bahasa'); ?>
            <form method="post" class="pt-form" action="Pengaturan.php#bahasa-pengaturan">
              <?php tokenPengaturan(); ?><input type="hidden" name="aksi" value="bahasa">
              <div class="pt-field"><label for="bahasa-sehati"><?= sehati_h('Bahasa') ?></label>
                <select id="bahasa-sehati" name="bahasa" required>
                  <option value="id" <?= sehati_bahasa() === 'id' ? 'selected' : '' ?>>Bahasa Indonesia</option>
                  <option value="en" <?= sehati_bahasa() === 'en' ? 'selected' : '' ?>>English</option>
                </select>
              </div>
              <div class="pt-actions"><button class="pt-btn" type="submit"><?= sehati_h('Simpan bahasa') ?></button></div>
            </form>
          </section>
          <section class="pt-section" id="profil-pengaturan" aria-labelledby="judul-profil">
            <h2 id="judul-profil"><?= sehati_h('Profil') ?></h2>
            <p class="pt-desc"><?= sehati_h('Perkenalkan dirimu kepada teman satu prodi.') ?></p>
            <?php pesanPengaturan($flash, 'profil'); ?>
            <div class="pt-profile">
              <?= sehatiAvatar((int) $_SESSION['mahasiswa_id'], (string) $akun['nama'], 'pt-avatar') ?>
              <div><strong><?= amanPengaturan((string) $akun['nama']) ?></strong><small><?= sehati_h('Teknologi Informasi ·') ?>
                  <?= amanPengaturan((string) $akun['angkatan']) ?></small></div>
            </div>
            <form class="pt-form" method="post" action="Pengaturan.php#profil-pengaturan">
              <?php tokenPengaturan(); ?><input type="hidden" name="aksi" value="profil">
              <div class="pt-field"><label for="nama-tampilan"><?= sehati_h('Nama tampilan') ?></label><input id="nama-tampilan"
                  name="nama" type="text" maxlength="60" value="<?= amanPengaturan($profil['nama']) ?>"
                  autocomplete="name" required></div>
              <div class="pt-grid">
                <div class="pt-field"><label for="nim-profil"><?= sehati_h('NIM') ?></label><input id="nim-profil" type="text"
                    value="<?= amanPengaturan((string) $akun['nim']) ?>" readonly></div>
                <div class="pt-field"><label for="angkatan-profil"><?= sehati_h('Angkatan') ?></label><input id="angkatan-profil"
                    type="text" value="<?= amanPengaturan((string) $akun['angkatan']) ?>" readonly></div>
              </div>
              <div class="pt-field"><label for="kom-profil"><?= sehati_h('KOM') ?></label><input id="kom-profil" type="text"
                  value="<?= amanPengaturan((string) $akun['kom']) ?>" readonly>
                <p class="pt-hint"><?= sehati_h('Identitas akademik hanya dapat diubah oleh admin.') ?></p>
              </div>
              <div class="pt-field"><label for="bio-profil"><?= sehati_h('Bio singkat') ?></label><textarea id="bio-profil" name="bio"
                  maxlength="200" rows="3"
                  placeholder="<?= sehati_h('Ceritakan sedikit tentang dirimu...') ?>"><?= amanPengaturan($profil['bio']) ?></textarea><span
                  class="pt-count" data-hitung="bio-profil"><?= panjangPengaturan($profil['bio']) ?> / 200</span></div>
              <div class="pt-field"><label for="minat-profil"><?= sehati_h('Minat') ?></label><input id="minat-profil" name="minat"
                  type="text" maxlength="120" value="<?= amanPengaturan($profil['minat']) ?>"
                  placeholder="<?= sehati_h('Contoh: pemrograman web, desain, fotografi') ?>"><span class="pt-count"
                  data-hitung="minat-profil"><?= panjangPengaturan($profil['minat']) ?> / 120</span></div>
              <div class="pt-actions"><button class="pt-btn" type="submit"><?= sehati_h('Simpan profil') ?></button></div>
            </form>
          </section>
          <section class="pt-section" id="notifikasi-pengaturan" aria-labelledby="judul-notifikasi">
            <h2 id="judul-notifikasi"><?= sehati_h('Preferensi notifikasi') ?></h2>
            <p class="pt-desc"><?= sehati_h('Pilih pemberitahuan yang ingin kamu terima.') ?></p>
            <?php pesanPengaturan($flash, 'notifikasi'); ?>
            <form method="post" class="pt-form" action="Pengaturan.php#notifikasi-pengaturan">
              <?php tokenPengaturan(); ?><input type="hidden" name="aksi" value="notifikasi">
              <div class="pt-options">
                <?php foreach ($opsi as $kolom => [$judul, $deskripsi]): ?>
                  <label class="pt-option"
                    for="<?= amanPengaturan($kolom) ?>"><span><strong><?= amanPengaturan(sehati_t($judul)) ?></strong><small><?= amanPengaturan(sehati_t($deskripsi)) ?></small></span><input
                      id="<?= amanPengaturan($kolom) ?>" class="pt-switch" name="<?= amanPengaturan($kolom) ?>"
                      role="switch" type="checkbox" value="1" <?= (int) $akun[$kolom] ? 'checked' : '' ?>></label>
                <?php endforeach; ?>
              </div>
              <p class="pt-hint"><?= sehati_h('Jika dimatikan, kamu tetap bisa melihat pesan dan aktivitas tersebut di halaman terkait.') ?></p>
              <div class="pt-actions"><button class="pt-btn" type="submit"><?= sehati_h('Simpan preferensi') ?></button></div>
            </form>
          </section>
          <section class="pt-section" id="keamanan-pengaturan" aria-labelledby="judul-keamanan">
            <h2 id="judul-keamanan"><?= sehati_h('Keamanan akun') ?></h2>
            <p class="pt-desc"><?= sehati_h('Lindungi akunmu dengan kata sandi yang kuat dan unik.') ?></p>
            <?php pesanPengaturan($flash, 'keamanan'); ?>
            <details class="pt-security" <?= $terverifikasi || (($flash['bagian'] ?? '') === 'keamanan' && empty($flash['sukses'])) ? 'open' : '' ?>>
              <summary><span><strong><?= sehati_h('Kata sandi') ?></strong><small><?= sehati_h('Verifikasi kata sandi saat ini sebelum mengubahnya.') ?></small></span><span class="pt-btn pt-secondary"><?= sehati_h('Ubah kata sandi') ?></span></summary>
              <div class="pt-security-content">
                <?php if (!$terverifikasi): ?>
                  <h3><?= sehati_h('1. Verifikasi kata sandi') ?></h3>
                  <p class="pt-hint"><?= sehati_h('Masukkan kata sandi yang kamu gunakan untuk masuk ke sehaTI.') ?></p>
                  <form class="pt-form" method="post" action="Pengaturan.php#keamanan-pengaturan">
                    <?php tokenPengaturan(); ?><input type="hidden" name="aksi" value="verifikasi_sandi">
                    <?php bidangSandiPengaturan('password_lama', 'Kata sandi saat ini', 'current-password'); ?>
                    <div class="pt-actions"><button class="pt-btn" type="submit"><?= sehati_h('Verifikasi') ?></button></div>
                    <p class="pt-hint"><?= sehati_h('Lupa kata sandi? Gunakan bantuan') ?> <a href="../akun/lupa_kata_sandi.php"><?= sehati_h('pemulihan akun') ?></a>.</p>
                  </form>
                <?php else: ?>
                  <h3><?= sehati_h('2. Buat kata sandi baru') ?></h3>
                  <p class="pt-hint"><?= sehati_h('Gunakan minimal 12 karakter dan pilih kata sandi yang unik, sulit ditebak, serta berbeda dari sebelumnya.') ?></p>
                  <form class="pt-form" method="post" action="Pengaturan.php#keamanan-pengaturan">
                    <?php tokenPengaturan(); ?>
                    <?php bidangSandiPengaturan('password_baru', 'Kata sandi baru', 'new-password', true);
                    bidangSandiPengaturan('konfirmasi_password', 'Konfirmasi kata sandi baru', 'new-password', true); ?>
                    <p class="pt-hint"><?= sehati_h('Setelah kata sandi diubah, kamu akan diminta masuk kembali, termasuk di perangkat lain.') ?></p>
                    <div class="pt-actions"><button class="pt-btn pt-secondary" type="submit" name="aksi"
                        value="batal_sandi" formnovalidate><?= sehati_h('Batal') ?></button><button class="pt-btn" type="submit" name="aksi"
                        value="simpan_sandi"><?= sehati_h('Simpan kata sandi') ?></button></div>
                  </form>
                <?php endif; ?>
              </div>
            </details>
          </section>
        </div>
      </div>
    </main>
  </div>
  <script src="../assets/js/mahasiswa/pengaturan.js?v=bahasa1"></script>
</body>

</html>