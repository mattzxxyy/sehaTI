<?php
// Endpoint JSON untuk badge notifikasi dan pesan. Permintaan dibatasi dan hanya mengembalikan jumlah milik akun yang masuk.
// Endpoint baca saja untuk badge seluruh halaman mahasiswa.
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('mahasiswa');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
// Mengirim jumlah notifikasi dalam JSON dan menghentikan proses dengan status HTTP yang sesuai.
function hasilBadge(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET')
    hasilBadge(['ok' => false], 405);
$id = (int) ($_SESSION['mahasiswa_id'] ?? 0);
if ($id < 1)
    hasilBadge(['ok' => false, 'kode' => 'LOGIN_ULANG'], 401);
session_write_close();
require __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/fungsi-notifikasi.php';
try {
    $cek = $pdo->prepare("SELECT 1 FROM mahasiswa WHERE id=? AND status='aktif' AND wajib_ganti_sandi=0");
    $cek->execute([$id]);
    if (!$cek->fetchColumn())
        hasilBadge(['ok' => false, 'kode' => 'AKUN_BELUM_SIAP'], 403);
    hasilBadge(['ok' => true] + sehatiJumlahNotifikasi($pdo, $id));
} catch (Throwable $e) {
    error_log('sehaTI badge: ' . $e->getMessage());
    hasilBadge(['ok' => false, 'pesan' => 'Notifikasi belum dapat dimuat.'], 503);
}
