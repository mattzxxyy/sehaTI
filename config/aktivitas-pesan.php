<?php
// Sinkronisasi percakapan: memeriksa hubungan pertemanan, memperbarui kehadiran, menandai pesan dibaca, dan mengirim riwayat dalam JSON.
// Klien hanya dapat membaca percakapan dengan teman aktif yang masih terhubung.
function sinkronPercakapan(PDO $pdo, int $saya, int $teman, bool $mengetik): void
{
    header('Content-Type: application/json; charset=utf-8');
    if ($teman < 1 || $teman === $saya) {
        http_response_code(400);
        echo '{}';
        return;
    }
    // Kueri memastikan lawan bicara aktif dan hubungan diterima dalam salah satu arah; akun pemohon sudah diverifikasi oleh halaman pemanggil.
    $cek = $pdo->prepare(
        "SELECT 1 FROM pertemanan p JOIN mahasiswa m ON m.id = ? AND m.status = 'aktif'
         WHERE p.status = 'diterima' AND ((p.pengirim_id = ? AND p.penerima_id = ?)
             OR (p.pengirim_id = ? AND p.penerima_id = ?)) LIMIT 1"
    );
    $cek->execute([$teman, $saya, $teman, $teman, $saya]);
    if (!$cek->fetchColumn()) {
        http_response_code(403);
        echo '{}';
        return;
    }

    // Setiap sinkronisasi mencatat aktivitas terbaru; tujuan mengetik hanya diisi ketika mahasiswa sedang mengetik.
    // Status mengetik disimpan hanya untuk tujuan percakapan yang aktif.
    $tujuanKetik = $mengetik ? $teman : null;
    $hadir = $pdo->prepare(
        'INSERT INTO aktivitas_pesan (mahasiswa_id, terakhir_aktif, mengetik_ke, mengetik_pada)
         VALUES (?, NOW(), ?, NOW()) ON DUPLICATE KEY UPDATE
         terakhir_aktif = NOW(), mengetik_ke = ?, mengetik_pada = NOW()'
    );
    $hadir->execute([$saya, $tujuanKetik, $tujuanKetik]);
    // Status lawan bicara dihitung dari selisih waktu aktivitas terakhir.
    $status = $pdo->prepare(
        'SELECT TIMESTAMPDIFF(SECOND, terakhir_aktif, NOW()) AS jeda,
                (mengetik_ke = ? AND mengetik_pada >= NOW() - INTERVAL 8 SECOND) AS mengetik
         FROM aktivitas_pesan WHERE mahasiswa_id = ?'
    );
    $status->execute([$saya, $teman]);
    $aktivitas = $status->fetch() ?: [];

    // Pesan masuk dari teman ini ditandai dibaca sebelum riwayat dikirim.
    $baca = $pdo->prepare('UPDATE pesan SET dibaca_pada = NOW()
        WHERE pengirim_id = ? AND penerima_id = ? AND dibaca_pada IS NULL');
    $baca->execute([$teman, $saya]);
    // Riwayat mengambil 100 pesan terbaru dari dua arah, lalu membalik urutannya agar pesan lama tampil terlebih dahulu.
    $riwayat = $pdo->prepare(
        'SELECT id, pengirim_id, isi, dibuat_pada, dibaca_pada FROM pesan
         WHERE (pengirim_id = ? AND penerima_id = ?) OR (pengirim_id = ? AND penerima_id = ?)
         ORDER BY dibuat_pada DESC, id DESC LIMIT 100'
    );
    $riwayat->execute([$saya, $teman, $teman, $saya]);
    echo json_encode([
        'jeda' => isset($aktivitas['jeda']) ? (int) $aktivitas['jeda'] : null,
        'mengetik' => !empty($aktivitas['mengetik']),
        'pesan' => array_reverse($riwayat->fetchAll()),
    ], JSON_INVALID_UTF8_SUBSTITUTE);
}
