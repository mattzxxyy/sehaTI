<?php
// Fungsi keamanan kata sandi: validasi, verifikasi dengan batas percobaan, penyimpanan hash, dan pembatalan sesi lama.
// Kebijakan kata sandi bersama untuk pengaturan dan penggantian wajib.
const SEHATI_MIN_SANDI = 12;
const SEHATI_MAKS_SANDI_BYTE = 72; // Batas 72 byte mencegah kata sandi dipotong diam-diam oleh bcrypt.
const SEHATI_BATAS_VERIFIKASI = 300;

// Membuat sidik SHA-256 dari hash kata sandi untuk mengaitkan sesi dengan kondisi sandi saat login.
function sehatiSidikSandi(string $hash): string
{
    return hash('sha256', $hash);
}

// Memeriksa format UTF-8, panjang, konfirmasi, serta perbedaan dari kata sandi lama sebelum penyimpanan.
function sehatiValidasiSandiBaru(string $baru, string $konfirmasi, string $hashLama): string
{
    if (preg_match('//u', $baru) !== 1 || str_contains($baru, "\0")) {
        return 'Gunakan kata sandi yang berisi huruf, angka, atau simbol yang dapat diketik.';
    }
    if (strlen($baru) > SEHATI_MAKS_SANDI_BYTE) {
        return 'Kata sandi terlalu panjang. Coba gunakan kata sandi yang lebih pendek.';
    }
    if (preg_match_all('/./us', $baru) < SEHATI_MIN_SANDI || trim($baru) === '') {
        return 'Gunakan minimal 12 karakter dan jangan hanya memakai spasi.';
    }
    if ($baru !== $konfirmasi)
        return 'Kedua kata sandi belum sama.';
    if (password_verify($baru, $hashLama))
        return 'Kata sandi baru harus berbeda dari kata sandi lama.';
    return '';
}

// Penguncian baris akun memastikan percobaan verifikasi sandi dari beberapa perangkat dihitung bersama.
function sehatiVerifikasiSandi(PDO $pdo, int $id, string $lama, bool $wajib = false): array
{
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT password, status, wajib_ganti_sandi, sandi_gagal,
            UNIX_TIMESTAMP(sandi_tunggu_sampai) AS batas, UNIX_TIMESTAMP() AS sekarang
            FROM mahasiswa WHERE id = ? FOR UPDATE');
        $q->execute([$id]);
        $akun = $q->fetch(PDO::FETCH_ASSOC);
        // Akun yang tidak aktif atau berada di alur penggantian sandi berbeda tidak dapat memakai verifikasi ini.
        if (!$akun || $akun['status'] !== 'aktif' || (int) $akun['wajib_ganti_sandi'] !== (int) $wajib) {
            $pdo->rollBack();
            return ['pesan' => 'Akunmu perlu diverifikasi kembali. Silakan masuk ulang.'];
        }
        // Batas waktu blokir diperiksa sebelum pengujian hash kata sandi.
        if ((int) $akun['batas'] > (int) $akun['sekarang']) {
            $pdo->rollBack();
            return ['pesan' => 'Terlalu banyak percobaan. Coba lagi setelah ' . max(1, (int) ceil(((int) $akun['batas'] - (int) $akun['sekarang']) / 60)) . ' menit.'];
        }
        // Lima kegagalan memicu penundaan 15 menit; verifikasi berhasil mereset penghitung dan mengembalikan hash yang telah diperiksa.
        if ($lama === '' || strlen($lama) > 4096 || str_contains($lama, "\0") || !password_verify($lama, $akun['password'])) {
            $gagal = ($akun['batas'] !== null ? 0 : (int) $akun['sandi_gagal']) + 1;
            $kunci = $gagal >= 5;
            $q = $pdo->prepare('UPDATE mahasiswa SET sandi_gagal = ?, sandi_tunggu_sampai = ' . ($kunci ? 'DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 15 MINUTE)' : 'NULL') . ' WHERE id = ?');
            $q->execute([$gagal, $id]);
            $pdo->commit();
            return ['pesan' => $kunci ? 'Terlalu banyak percobaan. Coba lagi setelah 15 menit.' : 'Kata sandi saat ini salah. Sisa percobaan: ' . (5 - $gagal) . '.'];
        }
        $q = $pdo->prepare('UPDATE mahasiswa SET sandi_gagal = 0, sandi_tunggu_sampai = NULL WHERE id = ?');
        $q->execute([$id]);
        $pdo->commit();
        return ['hash' => (string) $akun['password']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        throw $e;
    }
}

// Penyimpanan hash baru bersyarat pada hash lama yang diverifikasi agar perubahan bersamaan tidak tertimpa.
function sehatiSimpanSandi(PDO $pdo, int $id, string $hashLama, string $baru, bool $wajib = false): bool
{
    $hashBaru = password_hash($baru, PASSWORD_DEFAULT);
    $q = $pdo->prepare("UPDATE mahasiswa SET password = :baru, wajib_ganti_sandi = 0,
        sandi_gagal = 0, sandi_tunggu_sampai = NULL
        WHERE id = :id AND status = 'aktif' AND wajib_ganti_sandi = :wajib
        AND BINARY password = :lama");
    $q->execute(['baru' => $hashBaru, 'id' => $id, 'wajib' => (int) $wajib, 'lama' => $hashLama]);
    return $q->rowCount() === 1;
}

// Mengakhiri identitas login setelah sandi berubah dan mengarahkan pengguna untuk masuk kembali.
function sehatiSelesaiUbahSandi(string $tujuan): never
{
    // Identitas dan token lama dihapus setelah perubahan sandi; pesan sekali tampil dibawa ke halaman masuk.
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['pesan_login_sandi'] = 'Kata sandi berhasil diubah. Silakan masuk kembali dengan kata sandi baru.';
    header('Location: ' . $tujuan, true, 303);
    exit;
}
