<?php
// Reset kata sandi melalui laporan bantuan. Identitas dan status laporan diperiksa sebelum kata sandi sementara dibuat.
// Akses reset dibatasi pada admin yang telah masuk.
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('admin');

sehati_perlu_login('admin', 'admin_login.php');

header('Cache-Control: no-store');
require __DIR__ . '/../config/koneksi.php';

if (empty($_SESSION['csrf_reset_admin'])) {
    $_SESSION['csrf_reset_admin'] = bin2hex(random_bytes(32));
}

$id = filter_var(
    $_POST['id'] ?? $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$id) {
    http_response_code(400);
    exit('Laporan tidak tersedia.');
}

$pesan = '';
$sandiSementara = null;

// Permintaan reset memerlukan token dan konfirmasi verifikasi identitas.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = is_string($_POST['csrf_token'] ?? null)
        ? $_POST['csrf_token'] : '';

    $terverifikasi = ($_POST['verifikasi'] ?? null) === '1';

    if (!hash_equals($_SESSION['csrf_reset_admin'], $token)) {
        $pesan = 'Muat ulang halaman, lalu coba lagi.';
    } elseif (!$terverifikasi) {
        $pesan = 'Verifikasi identitas mahasiswa terlebih dahulu.';
    } else {
        // Transaksi mengunci laporan dan akun yang memenuhi syarat. Verifikasi identitas diperlukan sebelum hash diubah.
        try {
            $pdo->beginTransaction();

            $cek = $pdo->prepare(
                "SELECT l.id, l.nim, m.id AS mahasiswa_id
                 FROM laporan_bantuan l
                 JOIN mahasiswa m ON m.nim = l.nim
                 WHERE l.id = :id
                   AND l.status IN ('belum_dihubungi', 'sudah_dihubungi')
                   AND l.reset_pada IS NULL
                   AND m.status = 'aktif'
                 LIMIT 1 FOR UPDATE"
            );

            $cek->execute(['id' => $id]);
            $laporan = $cek->fetch();

            // Laporan yang tidak tersedia atau sudah tidak memenuhi syarat tidak dapat digunakan untuk reset ulang.
            if (!$laporan) {
                $pdo->rollBack();
                $pesan = 'Laporan tidak tersedia atau sudah diproses.';
            } else {
                // Sandi sementara berasal dari byte acak. Database menyimpan hash dan penanda wajib ganti sandi, bukan teks sandi sementara.
                $sandiSementara = bin2hex(random_bytes(10));

                $ubahSandi = $pdo->prepare(
                    'UPDATE mahasiswa
                     SET password = :password,
                         wajib_ganti_sandi = 1
                     WHERE id = :id'
                );

                $ubahSandi->execute([
                    'password' => password_hash(
                        $sandiSementara,
                        PASSWORD_DEFAULT
                    ),
                    'id' => $laporan['mahasiswa_id']
                ]);

                // Waktu reset dicatat pada laporan dalam transaksi yang sama, sehingga laporan tidak dapat dipakai untuk reset kedua.
                $ubahLaporan = $pdo->prepare(
                    'UPDATE laporan_bantuan
                     SET reset_pada = NOW()
                     WHERE id = :id'
                );

                $ubahLaporan->execute(['id' => $id]);

                // Perubahan hash dan penanda waktu reset berlaku bersama setelah transaksi berhasil.
                $pdo->commit();

                $_SESSION['csrf_reset_admin'] =
                    bin2hex(random_bytes(32));
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());
            $sandiSementara = null;
            $pesan = 'Kata sandi belum berhasil diatur ulang. Coba lagi nanti.';
        }
    }
}

// Detail laporan dibaca untuk tampilan verifikasi jika belum ada hasil reset pada respons ini.
// Data akun dan laporan menjadi dasar tampilan verifikasi.
$detail = null;

if ($sandiSementara === null) {
    $cek = $pdo->prepare(
        "SELECT l.id, l.nim, l.nomor_wa, m.nama, m.id AS mahasiswa_id
         FROM laporan_bantuan l
         JOIN mahasiswa m ON m.nim = l.nim
         WHERE l.id = :id
           AND l.status IN ('belum_dihubungi', 'sudah_dihubungi')
           AND l.reset_pada IS NULL
           AND m.status = 'aktif'
         LIMIT 1"
    );

    $cek->execute(['id' => $id]);
    $detail = $cek->fetch();
}

// Mengamankan isian atau pesan sebelum nilai tersebut ditampilkan kembali dalam HTML.
function aman(string $nilai): string
{
    return htmlspecialchars(
        $nilai,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

define('SEHATI_PANEL_ADMIN', true);
require_once __DIR__ . '/../config/fungsi-admin.php';
$halamanAdmin = 'bantuan';
$tampilanAdminKhusus = 'reset-sandi';
$judulAdminKhusus = 'Atur ulang kata sandi';
$deskripsiAdminKhusus = 'Pastikan identitas mahasiswa telah diverifikasi.';
$pesanAdmin = '';
if (empty($_SESSION['csrf_admin']))
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
require __DIR__ . '/../config/data-admin.php';
require __DIR__ . '/../config/layout-admin.php';
