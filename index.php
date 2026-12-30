<?php
// Pintu masuk aplikasi. Permintaan ke folder utama dialihkan ke halaman masuk mahasiswa.
header('Location: akun/login.php', true, 302);
exit;