<?php
require_once __DIR__ . '/bahasa.php';
// Pengelolaan sesi berdasarkan peran, pengaturan kuki, validasi identitas login, batas tidak aktif, dan pengakhiran sesi.
// Nilai 1.800 detik menjadi batas tidak aktif untuk sesi yang sudah memiliki identitas login.
const SEHATI_BATAS_TIDAK_AKTIF = 1800;

// Peran sesi menentukan nama kuki dan kunci identitas, sehingga sesi administrator terpisah dari sesi mahasiswa.
function sehati_mulai_session(string $peran): void
{
    if (!in_array($peran, ['mahasiswa', 'admin'], true)) {
        throw new InvalidArgumentException('Peran session tidak valid.');
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        throw new LogicException('Session sudah dimulai sebelum pengelola session sehaTI.');
    }

    // Rincian kesalahan hanya untuk catatan pengelola, bukan tampilan pengguna.
    if (PHP_SAPI !== 'cli') {
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        set_exception_handler(static function (Throwable $e): void {
            error_log('sehaTI: ' . get_class($e) . ': ' . $e->getMessage());
            $pesan = sehati_t('Terjadi gangguan. Silakan coba lagi nanti atau hubungi admin sehaTI.');
            if (!headers_sent()) {
                http_response_code(503);
                if (sehatiPermintaanLatar() || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest' || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => false, 'message' => $pesan, 'pesan' => $pesan], JSON_UNESCAPED_UNICODE);
                    return;
                }
                header('Content-Type: text/plain; charset=utf-8');
            }
            echo $pesan;
        });
    }

    date_default_timezone_set('Asia/Jakarta');
    session_name($peran === 'admin' ? 'SEHATI_ADMIN' : 'SEHATI_MHS');

    // Jalur kuki dihitung dari lokasi proyek agar halaman akun, mahasiswa, dan admin dapat memakai sesi sesuai perannya.
    $folder = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
    $folder = rtrim($folder, '/');
    $folder = preg_replace('~/(?:mahasiswa|admin|akun|tests)$~', '', $folder);
    $jalurCookie = $folder === '' || $folder === '.' ? '/' : $folder . '/';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', '7200');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $jalurCookie,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_only_cookies', '1');
    session_start();
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');

    // Setiap sesi mahasiswa terikat pada hash kata sandi saat login.
    // Reset admin atau perubahan sandi membatalkan sesi lama pada permintaan berikutnya.
    if ($peran === 'mahasiswa' && !empty($_SESSION['mahasiswa_id'])) {
        require_once __DIR__ . '/fungsi-keamanan.php';
        $sidik = $_SESSION['sidik_sandi'] ?? null;
        $valid = false;
        if (is_string($sidik)) {
            require __DIR__ . '/koneksi.php';
            $cekSesi = $pdo->prepare('SELECT password, status FROM mahasiswa WHERE id = ? LIMIT 1');
            $cekSesi->execute([(int) $_SESSION['mahasiswa_id']]);
            $dataSesi = $cekSesi->fetch(PDO::FETCH_ASSOC);
            $valid = $dataSesi && $dataSesi['status'] === 'aktif'
                && hash_equals(sehatiSidikSandi((string) $dataSesi['password']), $sidik);
        }
        if (!$valid) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['pesan_masuk_ulang'] = 'Demi keamanan akunmu, silakan masuk kembali.';
        }
    }

    // Sesi administrator juga diverifikasi terhadap hash sandi yang tersimpan agar perubahan sandi membatalkan sesi sebelumnya.
    if ($peran === 'admin' && !empty($_SESSION['admin_id'])) {
        require __DIR__ . '/koneksi.php';
        $cekAdmin = $pdo->prepare('SELECT password FROM admin WHERE id = ? LIMIT 1');
        $cekAdmin->execute([(int) $_SESSION['admin_id']]);
        $hashAdmin = $cekAdmin->fetchColumn();
        $sidikAdmin = $_SESSION['sidik_admin'] ?? null;
        if (!is_string($hashAdmin) || !is_string($sidikAdmin) || !hash_equals(hash('sha256', $hashAdmin), $sidikAdmin)) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['pesan_login_admin'] = 'Demi keamanan, silakan masuk kembali.';
        }
    }

    // Masa aktif sesi dihitung sejak aktivitas terakhir pengguna.
    $kunciLogin = $peran === 'admin' ? 'admin_id' : 'mahasiswa_id';
    if (!empty($_SESSION[$kunciLogin])) {
        $sekarang = time();
        $terakhir = (int) ($_SESSION['aktivitas_terakhir'] ?? $sekarang);
        if ($sekarang - $terakhir >= SEHATI_BATAS_TIDAK_AKTIF) {
            $_SESSION = [];
            session_regenerate_id(true);
            if ($peran === 'mahasiswa')
                $_SESSION['pesan_masuk_ulang'] = 'Kamu sudah lama tidak aktif. Silakan masuk kembali.';
        } elseif (!sehatiPermintaanLatar()) {
            $_SESSION['aktivitas_terakhir'] = $sekarang;
        }
    }
}

// Pengenalan permintaan latar membedakan respons sinkronisasi dari navigasi halaman biasa.
function sehatiPermintaanLatar(): bool
{
    $file = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    return $file === 'jumlah-notifikasi.php'
        || ($file === 'pesan.php' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && in_array($_POST['aksi'] ?? null, ['sinkron', 'kehadiran'], true))
        || ($file === 'ruang-belajar.php' && ($_GET['fragmen'] ?? null) === 'feed');
}

// Menghapus data sesi, kuki sesi, dan identitas sesi yang tersimpan di server.
function sehati_hapus_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $_SESSION = [];
    $namaCookie = session_name();
    $opsi = session_get_cookie_params();
    if (ini_get('session.use_cookies')) {
        setcookie($namaCookie, '', [
            'expires' => time() - 3600,
            'path' => $opsi['path'],
            'domain' => $opsi['domain'],
            'secure' => $opsi['secure'],
            'httponly' => $opsi['httponly'],
            'samesite' => $opsi['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
    session_id('');
    unset($_COOKIE[$namaCookie]);
}

// Pembatasan akses halaman berdasarkan peran pengguna.
function sehati_perlu_login(string $peran, string $tujuan): void
{
    $kunci = $peran === 'admin' ? 'admin_id' : 'mahasiswa_id';
    if (empty($_SESSION[$kunci])) {
        if (sehatiPermintaanLatar()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'kode' => 'LOGIN_ULANG', 'message' => sehati_t('Silakan masuk kembali.')]);
            exit;
        }
        header('Location: ' . $tujuan, true, 303);
        exit;
    }
    header('Cache-Control: no-store, private');
}

// Token CSRF untuk formulir keluar.
function sehati_token_keluar(): string
{
    if (empty($_SESSION['csrf_logout'])) {
        $_SESSION['csrf_logout'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_logout'];
}

// Pengakhiran sesi dan pengalihan ke halaman tujuan.
function sehati_keluar(string $tujuan): void
{
    sehati_hapus_session();
    header('Location: ' . $tujuan, true, 303);
    exit;
}
