<?php
// Utilitas terminal untuk membuat administrator. Kata sandi acak disimpan sebagai hash dan ditampilkan setelah akun berhasil dibuat.
// Hanya CLI. Membuat admin baru dengan kata sandi acak yang ditampilkan sekali.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/koneksi.php';
fwrite(STDOUT, 'Nama pengguna admin: ');
$nama = trim((string) fgets(STDIN));
if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/D', $nama)) { fwrite(STDERR, "Nama pengguna tidak sesuai.\n"); exit(1); }
$sandi = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
try {
    $q = $pdo->prepare('INSERT INTO admin (username,password) VALUES (?,?)');
    $q->execute([$nama,password_hash($sandi,PASSWORD_DEFAULT)]);
    echo "Admin berhasil dibuat. Kata sandi: " . $sandi . PHP_EOL;
    echo "Simpan dengan aman, lalu segera ubah kata sandi melalui Pengaturan admin.\n";
} catch (PDOException $e) { fwrite(STDERR,"Admin belum dapat dibuat. Periksa apakah nama pengguna sudah digunakan.\n"); exit(1); }
