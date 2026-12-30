<?php
// Logika server Ruang Belajar: akses anggota, validasi masukan, pengambilan diskusi, serta transaksi ruang, reaksi, dan komentar.
// Sesi mahasiswa, koneksi PDO, pembatasan aktivitas, dan zona waktu menjadi dasar operasi ruang.
require_once __DIR__ . '/session.php';
sehati_mulai_session('mahasiswa');
sehati_perlu_login('mahasiswa', '../akun/login.php');
header('Cache-Control: no-store, private');
require __DIR__ . '/koneksi.php';
require_once __DIR__ . '/fungsi-batas.php';
date_default_timezone_set('Asia/Jakarta');
$pdo->exec("SET time_zone = '+07:00'");
$idSaya = (int) ($_SESSION['mahasiswa_id'] ?? 0);
// Menyiapkan dan menjalankan pernyataan PDO dengan parameter terikat agar nilai pengguna terpisah dari sintaks SQL.
function rbQuery(string $sql, array $args = [])
{
    global $pdo;
    $s = $pdo->prepare($sql);
    $s->execute($args);
    return $s;
}
// Identitas mahasiswa diperiksa kembali sebelum fitur dan data ruang dapat digunakan.
$akun = rbQuery('SELECT id,nama,angkatan,status,wajib_ganti_sandi FROM mahasiswa WHERE id = ?', [$idSaya])->fetch(PDO::FETCH_ASSOC);
if (!$akun || $akun['status'] !== 'aktif') {
    unset($_SESSION['mahasiswa_id'], $_SESSION['nim'], $_SESSION['nama'], $_SESSION['wajib_ganti_sandi']);
    header('Location: ../akun/login.php');
    exit;
}
if ((int) $akun['wajib_ganti_sandi'] === 1) {
    header('Location: ../akun/ganti_kata_sandi.php');
    exit;
}
$_SESSION['csrf_ruang_belajar'] ??= bin2hex(random_bytes(32));
// Kategori ruang dan kategori diskusi dibatasi oleh daftar nilai tetap.
const RB_KATEGORI = ['Teknologi', 'Matematika', 'Bahasa', 'Umum'];
const RB_DISKUSI = ['Diskusi Materi', 'Tanya Jawab', 'Ajakan Belajar'];
// Mengubah karakter khusus menjadi entitas HTML sebelum data ditampilkan.
function rbE($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
// Mengambil input bertipe string dan membuang spasi di awal serta akhir; tipe lain menjadi string kosong.
function rbInput(string $key, array $source): string
{
    return is_string($source[$key] ?? null) ? trim($source[$key]) : '';
}
// Memvalidasi ID positif agar nilai yang tidak sah menjadi nol.
function rbId($v): int
{
    return max(0, (int) filter_var($v, FILTER_VALIDATE_INT));
}
// Menghitung panjang teks Unicode untuk batas isian.
function rbLength(string $s): int
{
    return preg_match_all('/./us', $s, $m) ?: 0;
}
// Memeriksa isian wajib, batas karakter, dan UTF-8 sebelum teks digunakan dalam transaksi.
function rbText(string $key, int $max): string
{
    $v = rbInput($key, $_POST);
    if ($v === '' || rbLength($v) > $max || !preg_match('//u', $v))
        throw new DomainException('Lengkapi isian dan pastikan panjang teks sesuai petunjuk.');
    return $v;
}
// Memastikan kategori yang dikirim termasuk daftar nilai yang diperbolehkan.
function rbChoice(string $key, array $values): string
{
    $v = rbInput($key, $_POST);
    if (!in_array($v, $values, true))
        throw new DomainException('Pilih kategori yang tersedia.');
    return $v;
}
// Mengurai tanggal dan jam dari input lokal, lalu mencocokkan format untuk menolak tanggal yang tidak sah.
function rbDate(string $key): DateTimeImmutable
{
    $v = rbInput($key, $_POST);
    $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $v);
    if (!$d || $d->format('Y-m-d\TH:i') !== $v)
        throw new DomainException('Pilih tanggal dan jam yang sesuai.');
    return $d;
}
// Mengubah waktu database menjadi tanggal dan jam WIB yang mudah dibaca.
function rbTanggal($v): string
{
    return $v ? date('d/m/Y · H:i', strtotime($v)) . ' WIB' : 'Belum ditentukan';
}
// Mengambil huruf pertama dari maksimal dua kata nama sebagai inisial.
function rbInisial(string $v): string
{
    $r = '';
    foreach (array_slice(preg_split('/\s+/u', trim($v)) ?: [], 0, 2) as $w) {
        if (preg_match('/^./u', $w, $m))
            $r .= $m[0];
    }
    return function_exists('mb_strtoupper') ? mb_strtoupper($r, 'UTF-8') : strtoupper($r);
}
// Membentuk alamat internal ruang beserta parameter tambahan menggunakan pengodean query string.
function rbUrl(int $id = 0, array $extra = []): string
{
    return 'ruang-belajar.php' . (($p = ($id ? ['ruang' => $id] : []) + $extra) ? '?' . http_build_query($p) : '');
}
// Menghasilkan input tersembunyi untuk token CSRF, jenis aksi, ID ruang, dan ID diskusi jika tersedia.
function rbHidden(string $action, int $room = 0, int $topic = 0): void
{
    echo '<input type="hidden" name="csrf_token" value="' . rbE($_SESSION['csrf_ruang_belajar']) . '"><input type="hidden" name="aksi" value="' . rbE($action) . '"><input type="hidden" name="ruang_id" value="' . $room . '">';
    if ($topic)
        echo '<input type="hidden" name="topik_id" value="' . $topic . '">';
}
// Mengambil satu ruang beserta pembuat, jumlah anggota, dan penanda keanggotaan akun aktif.
function rbRoom(int $id): ?array
{
    global $idSaya;
    return rbQuery('SELECT r.*,m.nama AS pembuat, (SELECT COUNT(*) FROM anggota_ruang a WHERE a.ruang_id=r.id) AS anggota, EXISTS(SELECT 1 FROM anggota_ruang a WHERE a.ruang_id=r.id AND a.mahasiswa_id=?) AS ikut FROM ruang_komunitas r LEFT JOIN mahasiswa m ON m.id=r.pembuat_id WHERE r.id=?', [$idSaya, $id])->fetch(PDO::FETCH_ASSOC) ?: null;
}
// Menentukan akses diskusi berdasarkan status pemilik atau keanggotaan ruang.
function rbMember(array $r): bool
{
    global $idSaya;
    return (int) $r['pembuat_id'] === $idSaya || (bool) $r['ikut'];
}
// Kueri mengambil maksimal 21 diskusi berurutan dari ID terbesar. Parameter tujuan memakai batas inklusif, sedangkan sebelum memakai batas eksklusif.
function rbTopics(
    int $room,
    int $sebelum = 0,
    int $tujuan = 0
): array {
    global $idSaya;

    $syarat = '';
    $params = [$idSaya, $room];

    if ($tujuan > 0) {
        $syarat = ' AND t.id <= ?';
        $params[] = $tujuan;
    } elseif ($sebelum > 0) {
        $syarat = ' AND t.id < ?';
        $params[] = $sebelum;
    }

    return rbQuery(
        "SELECT t.*, m.nama, m.angkatan,
            (SELECT COUNT(*)
             FROM tanda_topik x
             WHERE x.topik_id = t.id
             AND x.jenis = 'suka') AS jumlah_suka,

            (SELECT COUNT(*)
             FROM balasan_topik b
             JOIN mahasiswa mb ON mb.id = b.mahasiswa_id
             WHERE b.topik_id = t.id
             AND mb.status = 'aktif') AS jumlah_komentar,

            EXISTS(
                SELECT 1 FROM tanda_topik x
                WHERE x.topik_id = t.id
                AND x.mahasiswa_id = ?
                AND x.jenis = 'suka'
            ) AS disukai

        FROM topik_belajar t
        JOIN mahasiswa m ON m.id = t.mahasiswa_id

        WHERE t.ruang_id = ?
        AND m.status = 'aktif'
        $syarat

        ORDER BY t.id DESC
        LIMIT 21",
        $params
    )->fetchAll(PDO::FETCH_ASSOC);
}
// Mengambil komentar diskusi dari mahasiswa aktif sesuai urutan yang digunakan tampilan.
function rbComments(int $topic): array
{
    return rbQuery('SELECT b.*,m.nama FROM balasan_topik b JOIN mahasiswa m ON m.id=b.mahasiswa_id WHERE b.topik_id=? AND m.status=\'aktif\' ORDER BY b.id ASC', [$topic])->fetchAll(PDO::FETCH_ASSOC);
}
// Menyimpan pesan hasil tindakan pada sesi untuk ditampilkan sekali setelah pengalihan.
function rbFlash(string $msg, bool $ok): void
{
    $_SESSION['rb_flash'] = ['msg' => $msg, 'ok' => $ok];
}
// Mengirim pengalihan HTTP dan menghentikan proses agar formulir tidak diproses lagi saat refresh.
function rbRedirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}
// Mengirim respons JSON beserta status HTTP dan mengakhiri eksekusi untuk permintaan latar.
function rbJson(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
// Pemeriksaan kolom dan tabel memastikan skema Ruang Belajar tersedia; kegagalan ditangani sebagai kondisi fitur tidak dapat dibuka.
$rbSchemaOk = true;
try {
    rbQuery('SELECT mulai_pada,selesai_pada FROM ruang_komunitas LIMIT 0');
    rbQuery('SELECT ruang_id FROM topik_belajar LIMIT 0');
} catch (PDOException $e) {
    $rbSchemaOk = false;
    error_log('sehaTI RB schema: ' . $e->getMessage());
}
// POST menangani perubahan data; jenis aksi, token, dan kuota aktivitas diperiksa sebelum transaksi.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $room = rbId($_POST['ruang_id'] ?? 0);
    $topic = rbId($_POST['topik_id'] ?? 0);
    $action = rbInput('aksi', $_POST);
    $url = rbUrl($room);
    $anchor = '';
    $ok = false;
    $reaction = null;
    $ajax = rbInput('ajax', $_POST) === '1';
    try {
        if (!$rbSchemaOk)
            throw new DomainException('Ruang Belajar belum tersedia. Silakan coba lagi nanti.');
        if (!hash_equals($_SESSION['csrf_ruang_belajar'], rbInput('csrf_token', $_POST)))
            throw new DomainException('Muat ulang halaman, lalu coba lagi.');
        $grup = match ($action) {
            'buat_ruang' => ['buat', 5, 3600], 'buat_topik' => ['topik', 10, 60],
            'komentar' => ['komentar', 20, 60], 'suka' => ['suka', 60, 60],
            default => ['lain', 30, 60]
        };
        if (!sehatiBatasAkun($pdo, $idSaya, 'ruang-' . $grup[0], $grup[1], $grup[2]))
            throw new DomainException('Terlalu banyak aktivitas. Coba lagi nanti.');
        $pdo->beginTransaction();
        // Pembuatan dan perubahan ruang memvalidasi nama, deskripsi, kategori, serta urutan jadwal.
        if ($action === 'buat_ruang' || $action === 'edit_ruang') {
            $name = rbText('nama', 80);
            $desc = rbText('deskripsi', 240);
            $cat = rbChoice('kategori', RB_KATEGORI);
            $start = rbDate('mulai');
            $end = rbDate('selesai');
            if ($end <= $start)
                throw new DomainException('Jam selesai harus setelah jam mulai.');
            if ($action === 'buat_ruang' && $start < new DateTimeImmutable('today'))
                throw new DomainException('Tanggal mulai tidak boleh sebelum hari ini.');
            $startSql = $start->format('Y-m-d H:i:s');
            $endSql = $end->format('Y-m-d H:i:s');
            $legacy = $start->format('d/m/Y H:i') . ' WIB – ' . $end->format('d/m/Y H:i') . ' WIB';
            if ($action === 'buat_ruang') {
                rbQuery('INSERT INTO ruang_komunitas(pembuat_id,nama,deskripsi,jadwal,mulai_pada,selesai_pada,kategori) VALUES(?,?,?,?,?,?,?)', [$idSaya, $name, $desc, $legacy, $startSql, $endSql, $cat]);
                $room = (int) $pdo->lastInsertId();
                rbQuery('INSERT INTO anggota_ruang(ruang_id,mahasiswa_id) VALUES(?,?)', [$room, $idSaya]);
                $msg = 'Ruang belajar berhasil dibuat.';
            } else {
                rbQuery('SELECT id FROM ruang_komunitas WHERE id=? FOR UPDATE', [$room]);
                $r = rbRoom($room);
                if (!$r || (int) $r['pembuat_id'] !== $idSaya)
                    throw new DomainException('Hanya pembuat yang dapat mengubah ruang.');
                rbQuery('UPDATE ruang_komunitas SET nama=?,deskripsi=?,jadwal=?,mulai_pada=?,selesai_pada=?,kategori=? WHERE id=? AND pembuat_id=?', [$name, $desc, $legacy, $startSql, $endSql, $cat, $room, $idSaya]);
                $msg = 'Informasi ruang diperbarui.';
            }
            $url = rbUrl($room);
        } else {
            // Baris ruang dikunci agar perubahan keanggotaan dan tindakan anggota tidak diproses secara bersamaan pada ruang yang sama.
            if (!rbQuery('SELECT id FROM ruang_komunitas WHERE id=? FOR UPDATE', [$room])->fetchColumn())
                throw new DomainException('Ruang tidak ditemukan.');
            $r = rbRoom($room);
            $owner = (int) $r['pembuat_id'] === $idSaya;
            // Keanggotaan ruang dapat ditambah atau dihapus; pemilik tidak dapat keluar melalui aksi anggota biasa.
            if ($action === 'gabung') {
                rbQuery('INSERT IGNORE INTO anggota_ruang(ruang_id,mahasiswa_id) VALUES(?,?)', [$room, $idSaya]);
                $msg = 'Kamu telah bergabung.';
            } elseif ($action === 'keluar') {
                if ($owner)
                    throw new DomainException('Pembuat ruang tidak dapat keluar.');
                rbQuery('DELETE FROM anggota_ruang WHERE ruang_id=? AND mahasiswa_id=?', [$room, $idSaya]);
                $msg = 'Kamu telah keluar dari ruang.';
                $url = rbUrl();
            } else {
                // Aksi diskusi hanya diteruskan bila akun masih memiliki akses ruang.
                if (!rbMember($r))
                    throw new DomainException('Bergabung dahulu untuk berdiskusi.');
                // Publikasi diskusi mengaitkan topik dengan ruang dan penulis yang sedang masuk.
                if ($action === 'buat_topik') {
                    rbQuery('INSERT INTO topik_belajar(ruang_id,mahasiswa_id,kategori,judul,isi) VALUES(?,?,?,?,?)', [$room, $idSaya, rbChoice('kategori', RB_DISKUSI), rbText('judul', 80), rbText('isi', 5000)]);
                    $topic = (int) $pdo->lastInsertId();
                    $msg = 'Diskusi dipublikasikan.';
                    $anchor = '#topik-' . $topic;
                } else {
                    // Topik dikunci dan dicocokkan dengan ruang tujuan agar ID dari ruang lain tidak dapat dipakai.
                    $t = rbQuery('SELECT id,mahasiswa_id FROM topik_belajar WHERE id=? AND ruang_id=? FOR UPDATE', [$topic, $room])->fetch(PDO::FETCH_ASSOC);
                    if (!$t)
                        throw new DomainException('Diskusi tidak ditemukan di ruang ini.');
                    $anchor = '#topik-' . $topic;
                    $url = rbUrl($room, ['tujuan' => $topic]);
                    switch ($action) {
                        // Reaksi suka bersifat toggle: keberadaan reaksi menentukan apakah data ditambah atau dihapus.
                        case 'suka':
                            $exists = rbQuery('SELECT 1 FROM tanda_topik WHERE topik_id=? AND mahasiswa_id=? AND jenis=?', [$topic, $idSaya, $action])->fetchColumn();
                            if ($exists)
                                rbQuery('DELETE FROM tanda_topik WHERE topik_id=? AND mahasiswa_id=? AND jenis=?', [$topic, $idSaya, $action]);
                            else
                                rbQuery('INSERT INTO tanda_topik(topik_id,mahasiswa_id,jenis) VALUES(?,?,?)', [$topic, $idSaya, $action]);
                            $msg = $exists ? 'Suka dibatalkan.' : 'Diskusi disukai.';
                            $reaction = ['liked' => !$exists, 'count' => (int) rbQuery("SELECT COUNT(*) FROM tanda_topik WHERE topik_id=? AND jenis='suka'", [$topic])->fetchColumn()];
                            break;
                        // Komentar baru dihubungkan ke ID diskusi dan pengirim yang sedang masuk.
                        case 'komentar':
                            rbQuery('INSERT INTO balasan_topik(topik_id,mahasiswa_id,isi) VALUES(?,?,?)', [$topic, $idSaya, rbText('isi', 1500)]);
                            $msg = 'Komentar terkirim.';
                            $url = rbUrl($room, ['komentar' => $topic]);
                            $anchor = '#komentar-' . $topic;
                            break;
                        // Perubahan isi diskusi hanya dapat dilakukan oleh penulisnya.
                        case 'edit_topik':
                            if ((int) $t['mahasiswa_id'] !== $idSaya)
                                throw new DomainException('Hanya penulis yang dapat mengedit diskusi.');
                            rbQuery('UPDATE topik_belajar SET kategori=?,judul=?,isi=? WHERE id=?', [rbChoice('kategori', RB_DISKUSI), rbText('judul', 80), rbText('isi', 5000), $topic]);
                            $msg = 'Diskusi diperbarui.';
                            break;
                        // Penghapusan diskusi dapat dilakukan oleh penulis atau pemilik ruang; data terkait ikut dibersihkan.
                        case 'hapus_topik':
                            if ((int) $t['mahasiswa_id'] !== $idSaya && !$owner)
                                throw new DomainException('Tidak berhak menghapus diskusi.');
                            rbQuery('DELETE FROM tanda_topik WHERE topik_id=?', [$topic]);
                            rbQuery('DELETE FROM balasan_topik WHERE topik_id=?', [$topic]);
                            rbQuery('DELETE FROM topik_belajar WHERE id=?', [$topic]);
                            $msg = 'Diskusi dihapus.';
                            $url = rbUrl($room);
                            $anchor = '';
                            break;
                        // Komentar dapat dihapus oleh penulisnya atau pemilik ruang setelah ID dan topik diperiksa.
                        case 'hapus_komentar':
                            $cid = rbId($_POST['komentar_id'] ?? 0);
                            $c = rbQuery('SELECT mahasiswa_id FROM balasan_topik WHERE id=? AND topik_id=?', [$cid, $topic])->fetch(PDO::FETCH_ASSOC);
                            if (!$c || ((int) $c['mahasiswa_id'] !== $idSaya && !$owner))
                                throw new DomainException('Tidak berhak menghapus komentar.');
                            rbQuery('DELETE FROM balasan_topik WHERE id=? AND topik_id=?', [$cid, $topic]);
                            $msg = 'Komentar dihapus.';
                            $url = rbUrl($room, ['komentar' => $topic]);
                            $anchor = '#komentar-' . $topic;
                            break;
                        default:
                            throw new DomainException('Tindakan ini tidak dapat dilakukan.');
                    }
                }
            }
        }
        $pdo->commit();
        $ok = true;
    } catch (DomainException $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        $msg = $e->getMessage();
    } catch (Throwable $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        error_log('sehaTI RB: ' . $e->getMessage());
        $msg = 'Tindakan belum berhasil. Silakan coba lagi nanti.';
    }
    // Permintaan AJAX menerima JSON; formulir biasa menyimpan pesan hasil dan melakukan redirect.
    if ($ajax)
        rbJson(['ok' => $ok, 'message' => $msg, 'url' => $url . $anchor, 'reaction' => $ok ? $reaction : null], $ok ? 200 : 400);
    rbFlash($msg, $ok);
    rbRedirect($url . $anchor);
}
