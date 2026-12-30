<?php
// Pusat koneksi database PDO. Sumber konfigurasi dipilih, nilai diperiksa, dan koneksi disiapkan untuk kueri aplikasi.
// File ini juga bisa dijalankan langsung dari terminal untuk memeriksa koneksi.
$ujiKoneksi = PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__;
$hentikan = static function (string $alasan) use ($ujiKoneksi): void {
    if ($ujiKoneksi) {
        fwrite(STDERR, $alasan . PHP_EOL);
        exit(1);
    }
    error_log('sehaTI: ' . $alasan);
    http_response_code(503);
    exit('sehaTI belum dapat diakses. Silakan coba lagi nanti atau hubungi admin sehaTI.');
};

// Nilai dasar menggunakan variabel lingkungan SEHATI_DB_PASSWORD; konfigurasi lokal mengganti nilai tersebut jika tersedia.
$db = [
    'host' => '127.0.0.1',
    'port' => 3306,
    'database' => 'db_sehati',
    'username' => 'sehati_app',
    'password' => getenv('SEHATI_DB_PASSWORD'),
];
$fileLokal = __DIR__ . '/koneksi-lokal.php';
$pakaiLokal = is_file($fileLokal);
// Konfigurasi lokal dipakai bila tersedia sesuai aturan pemilihan sumber konfigurasi.
if ($pakaiLokal) {
    try {
        $lokal = require $fileLokal;
    } catch (ParseError $e) {
        $hentikan('Format koneksi-lokal.php keliru. Periksa tanda kutip dan koma pada baris ' . $e->getLine() . '.');
    }
    if (!is_array($lokal) || !isset($lokal['password']) || !is_string($lokal['password'])) {
        $hentikan('Salin format lengkap dari koneksi-lokal.contoh.php dan isi pengaturan MySQL.');
    }
    $db = array_replace($db, $lokal);
}
// Nilai kata sandi dan host diperiksa; sandi kosong hanya diizinkan pada konfigurasi lokal dengan host loopback.
if (!is_string($db['password']) || ($db['password'] === '' && !$pakaiLokal)) {
    $hentikan('Password belum diatur. Salin config/koneksi-lokal.contoh.php menjadi config/koneksi-lokal.php dan isi akun MySQL. SetEnv milik Apache hanya tersedia saat aplikasi dibuka melalui Apache.');
}
if ($db['password'] === '' && !in_array($db['host'], ['127.0.0.1', 'localhost', '::1'], true)) {
    $hentikan('Isi password untuk koneksi ke server database lain.');
}
$port = filter_var($db['port'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
if (
    !$port || !is_string($db['host']) || !is_string($db['database']) || !is_string($db['username'])
    || $db['host'] === '' || $db['database'] === '' || $db['username'] === ''
) {
    $hentikan('Periksa host, port, nama database, dan username di koneksi-lokal.php.');
}
// PDO MySQL menjadi prasyarat agar aplikasi dapat membuka koneksi database.
if (!class_exists('PDO') || !in_array('mysql', PDO::getAvailableDrivers(), true)) {
    $hentikan('Driver pdo_mysql belum aktif pada PHP yang menjalankan sehaTI.');
}

// DSN menggunakan utf8mb4; PDO memakai exception, hasil asosiatif, dan prepared statement native. Zona waktu koneksi mengikuti WIB.
$dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $port, $db['database']);
try {
    $pdo = new PDO($dsn, $db['username'], $db['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
} catch (PDOException $e) {
    $kode = (int) ($e->errorInfo[1] ?? $e->getCode());
    $alasan = match ($kode) {
        1045, 1698 => 'MySQL menolak akun. Cocokkan username, password, dan host akun MySQL.',
        1044 => 'Akun MySQL belum memiliki izin pada database yang dipilih.',
        1049 => 'Nama database tidak ditemukan. Periksa nama yang tampil di phpMyAdmin.',
        2002, 2003 => 'Server MySQL tidak terjangkau. Periksa status MySQL di XAMPP dan nomor portnya.',
        default => 'Periksa konfigurasi dan catatan kesalahan MySQL.',
    };
    $hentikan("Koneksi gagal ($kode). $alasan");
}

// Mode terminal menguji koneksi dan struktur kolom utama tanpa menampilkan data akun.
if ($ujiKoneksi) {
    echo 'Koneksi MySQL berhasil.' . PHP_EOL;
    try {
        // LIMIT 0 memeriksa kolom yang dipakai login tanpa mengambil data mahasiswa.
        $pdo->query('SELECT id, nim, nama, password, status, wajib_ganti_sandi FROM mahasiswa LIMIT 0');
        echo 'Tabel dan kolom untuk login mahasiswa dapat dibaca.' . PHP_EOL;
    } catch (PDOException $e) {
        $kode = (int) ($e->errorInfo[1] ?? $e->getCode());
        $alasan = match ($kode) {
            1146 => 'Tabel mahasiswa tidak ditemukan. Pilih database proyek awal yang berisi akun sehaTI.',
            1054 => 'Struktur tabel mahasiswa berbeda dari yang diperlukan halaman login.',
            1142, 1143 => 'Akun MySQL belum memiliki hak baca untuk data login mahasiswa.',
            default => 'Periksa struktur dan izin tabel mahasiswa.',
        };
        $hentikan("Pemeriksaan tabel gagal ($kode). $alasan");
    }
}
