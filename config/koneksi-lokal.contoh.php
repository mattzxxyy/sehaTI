<?php
// Contoh konfigurasi koneksi database lokal. Kunci array ini menjadi masukan bagi pengaturan koneksi di koneksi.php.
// Nama koneksi-lokal.php digunakan untuk konfigurasi lokal yang dibaca oleh koneksi.php.
// Nilai akun database mengikuti instalasi lokal; kredensial asli bukan bagian dari distribusi publik.
return [
    'host' => '127.0.0.1',
    'port' => 3306,
    'database' => 'db_sehati',
    'username' => 'sehati_app',
    'password' => '', // Isi password MySQL; biarkan kosong hanya jika akun lokal memang tanpa password.
];
