<?php
// Pembatasan aktivitas berbasis database. Penghitung tersimpan lintas sesi dan perangkat untuk membatasi permintaan berulang.
// Pembatasan aktivitas memakai transaksi tersendiri sebelum transaksi fitur agar penghitung dapat dikunci secara independen.
function sehatiBatas(PDO $pdo, string $aksi, string $subjek, int $maks, int $detik): bool
{
    if ($pdo->inTransaction())
        throw new LogicException('Batas harus diperiksa sebelum transaksi fitur.');
    // Gabungan aksi dan subjek di-hash sebagai kunci penghitung; transaksi mengunci baris agar permintaan paralel tidak saling menimpa.
    $kunci = hash('sha256', $aksi . "|" . $subjek);
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('INSERT INTO batas_aktivitas (kunci, mulai, jumlah) VALUES (?, UNIX_TIMESTAMP(), 0) ON DUPLICATE KEY UPDATE kunci=kunci');
        $q->execute([$kunci]);
        $q = $pdo->prepare('SELECT mulai, jumlah, UNIX_TIMESTAMP() AS sekarang FROM batas_aktivitas WHERE kunci=? FOR UPDATE');
        $q->execute([$kunci]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        $mulai = (int) $r['mulai'];
        $jumlah = (int) $r['jumlah'];
        $now = (int) $r['sekarang'];
        // Jendela waktu baru mereset hitungan, sedangkan permintaan di jendela yang sama memakai jumlah sebelumnya.
        if ($now - $mulai >= $detik || $now < $mulai) {
            $mulai = $now;
            $jumlah = 0;
        }
        // Permintaan diterima hanya jika kuota masih tersedia. Hitungan dan waktu disimpan sebelum transaksi selesai.
        $boleh = $jumlah < $maks;
        if ($boleh) {
            $q = $pdo->prepare('UPDATE batas_aktivitas SET mulai=?, jumlah=? WHERE kunci=?');
            $q->execute([$mulai, $jumlah + 1, $kunci]);
        }
        $pdo->commit();
        return $boleh;
    } catch (Throwable $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        throw $e;
    }
}
// Mengambil alamat IP dari informasi koneksi yang diberikan server untuk identitas pembatasan aktivitas.
function sehatiIP(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}
// Menggunakan ID akun sebagai subjek penghitung agar aktivitas akun yang sama dihitung bersama.
function sehatiBatasAkun(PDO $pdo, int $id, string $aksi, int $maks, int $detik): bool
{
    return sehatiBatas($pdo, $aksi, 'mhs:' . $id, $maks, $detik);
}
// Pembatasan wajib mengakhiri aksi jika kuota habis atau pemeriksaan database gagal; respons disesuaikan dengan jenis permintaan.
function sehatiWajibBatas(PDO $pdo, int $id, string $aksi, int $maks, int $detik, bool $json = false): void
{
    try {
        if (sehatiBatasAkun($pdo, $id, $aksi, $maks, $detik))
            return;
        $status = 429;
        $pesan = 'Terlalu banyak aktivitas. Tunggu sebentar lalu coba lagi.';
    } catch (Throwable $e) {
        error_log('sehaTI pembatas: ' . get_class($e));
        $status = 503;
        $pesan = 'Layanan sementara belum tersedia.';
    }
    http_response_code($status);
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => $pesan]);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $pesan;
    }
    exit;
}
