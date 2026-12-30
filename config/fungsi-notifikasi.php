<?php
// Penyaringan dan penghitungan notifikasi. Data aktivitas dibuat oleh trigger database, sedangkan fungsi ini membaca dan memperbarui status baca.
// CASE memilih preferensi sesuai jenis aktivitas. Suka dan komentar ruang juga memerlukan preferensi ruang yang aktif.
function sehatiFilterNotifikasi(): string
{
    return "(CASE n.jenis
        WHEN 'suka' THEN m.notif_reaksi
        WHEN 'komentar' THEN m.notif_komentar
        WHEN 'balasan' THEN m.notif_komentar
        WHEN 'pengumuman' THEN m.notif_pengumuman
        WHEN 'permintaan_teman' THEN m.notif_pertemanan
        WHEN 'teman_diterima' THEN m.notif_pertemanan
        WHEN 'pesan' THEN m.notif_pesan
        WHEN 'ruang_post' THEN m.notif_ruang
        WHEN 'ruang_suka' THEN (m.notif_ruang = 1 AND m.notif_reaksi = 1)
        WHEN 'ruang_komentar' THEN (m.notif_ruang = 1 AND m.notif_komentar = 1)
        ELSE 1 END) = 1";
}
// Menghitung notifikasi belum dibaca dan pesan yang memenuhi syarat badge secara terpisah.
function sehatiJumlahNotifikasi(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifikasi n JOIN mahasiswa m ON m.id=n.mahasiswa_id
        WHERE m.id=? AND m.status=\'aktif\' AND n.sudah_dibaca=0 AND ' . sehatiFilterNotifikasi());
    $stmt->execute([$id]);
    $total = (int) $stmt->fetchColumn();
    // Pesan belum dibaca independen dari "Tandai semua dibaca" di halaman Notifikasi.
    // Hanya pesan yang benar-benar mendapat notifikasi saat dikirim yang masuk badge.
    $pesan = $pdo->prepare("SELECT COUNT(*) FROM pesan p JOIN mahasiswa m ON m.id=p.penerima_id
        WHERE m.id=? AND m.status='aktif' AND m.notif_pesan=1 AND p.dibaca_pada IS NULL
          AND EXISTS (SELECT 1 FROM notifikasi n WHERE n.mahasiswa_id=m.id AND n.jenis='pesan'
            AND n.tautan=CONCAT('pesan.php?teman=',p.pengirim_id,'&ref=pesan-',p.id))");
    $pesan->execute([$id]);
    return ['notifikasi' => $total, 'pesan' => (int) $pesan->fetchColumn()];
}
// Menghitung seluruh notifikasi yang memenuhi filter untuk menentukan jumlah halaman.
function sehatiTotalNotifikasi(PDO $pdo, int $id): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifikasi n JOIN mahasiswa m ON m.id=n.mahasiswa_id WHERE m.id=? AND m.status='aktif' AND " . sehatiFilterNotifikasi());
    $stmt->execute([$id]);
    return (int) $stmt->fetchColumn();
}
// Mengambil satu halaman notifikasi; yang belum dibaca diprioritaskan, kemudian waktu dan ID terbaru.
function sehatiDaftarNotifikasi(PDO $pdo, int $id, int $limit = 30, int $offset = 0): array
{
    $limit = max(1, min(100, $limit));
    $offset = max(0, $offset);
    $stmt = $pdo->prepare('SELECT n.id,n.jenis,n.isi,n.tautan,n.sudah_dibaca,n.dibuat_pada,a.id AS avatar_id,a.nama AS avatar_nama
        FROM notifikasi n JOIN mahasiswa m ON m.id=n.mahasiswa_id
        LEFT JOIN mahasiswa a ON a.id=n.pelaku_id AND a.status=\'aktif\'
        WHERE m.id=? AND m.status=\'aktif\' AND ' . sehatiFilterNotifikasi() . '
        ORDER BY n.sudah_dibaca ASC,n.dibuat_pada DESC,n.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset);
    $stmt->execute([$id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
// Menandai notifikasi yang memenuhi filter milik akun sebagai dibaca tanpa menghapus riwayat.
function sehatiBacaSemuaNotifikasi(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare('UPDATE notifikasi n JOIN mahasiswa m ON m.id=n.mahasiswa_id
        SET n.sudah_dibaca=1 WHERE m.id=? AND m.status=\'aktif\' AND n.sudah_dibaca=0 AND ' . sehatiFilterNotifikasi());
    $stmt->execute([$id]);
}
