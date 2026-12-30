<?php
// Kerangka HTML bersama panel admin. Navigasi, judul, pesan status, tampilan fitur, dan aset dimuat pada satu layout.
if (!defined('SEHATI_PANEL_ADMIN')) {
    http_response_code(404);
    exit;
}
$metaAdmin = ADMIN_MENU[$halamanAdmin];
$adminCss = __DIR__ . '/../assets/css/admin/dasbor-admin.css';
$adminCssVersi = is_file($adminCss) ? substr(hash_file('sha256', $adminCss), 0, 12) : 'final2'; ?>
<!doctype html>
<html lang="<?= sehati_bahasa() ?>">

<head>
  <script src="../assets/js/umum/bahasa.js?v=1"></script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e(sehati_t($judulAdminKhusus ?? $metaAdmin[2])) ?> | Admin sehaTI</title>
    <link rel="icon" href="../assets/gambar/brand_sehaTI.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.6/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/css/umum/dasar-aplikasi.css?v=final1">
    <link rel="stylesheet" href="../assets/css/umum/tata-letak.css?v=final1">
    <link rel="stylesheet" href="../assets/css/umum/responsif-mahasiswa.css?v=ui20261124c">
    <link rel="stylesheet" href="../assets/css/umum/notifikasi-sidebar.css?v=final1">
    <link rel="stylesheet" href="../assets/css/admin/dasbor-admin.css?v=<?= e($adminCssVersi) ?>">
    <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

<body class="aplikasi-mahasiswa aplikasi-admin">
    <div class="layout">
        <?php
        // Navigasi bersama menampilkan menu dan badge berdasarkan halaman aktif.
        require __DIR__ . '/pintasan-admin.php'; ?>
        <main id="konten" class="konten konten-kolom">
            <div class="badan-konten">
                <header class="kepala-admin">
                    <h1><?= e(sehati_t($judulAdminKhusus ?? $metaAdmin[2])) ?></h1>
                    <p><?= e(sehati_t($deskripsiAdminKhusus ?? $metaAdmin[3])) ?></p>
                </header>
                <?php if ($pesanAdmin !== ''): ?>
                    <div class="alert alert-info" role="status"><?= e(sehati_t($pesanAdmin)) ?></div><?php endif; ?>
                <?php
                // Tampilan fitur dipilih dari rute panel atau tampilan khusus yang ditetapkan pengendali.
                require __DIR__ . '/../admin/tampilan/' . ($tampilanAdminKhusus ?? $halamanAdmin) . '.php'; ?>
            </div>
        </main>
    </div>
    <script src="../assets/js/umum/menu-navigasi.js?v=ui20261124c" defer></script>
    <script src="../assets/js/admin/dasbor-admin.js?v=bahasa1" defer></script>
</body>

</html>