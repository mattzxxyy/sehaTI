<?php
// Pengendali utama admin. Sesi, token, jenis tindakan, dan data diperiksa sebelum tampilan fitur dimuat.
if (!defined('SEHATI_PANEL_ADMIN')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/fungsi-admin.php';
// Sesi dan hak akses admin diperiksa sebelum pengendali memproses permintaan.
require_once __DIR__ . '/session.php';
sehati_mulai_session('admin');

sehati_perlu_login('admin', 'admin_login.php');

// Header no-store membatasi penyimpanan halaman admin pada cache browser.
header('Cache-Control: no-store, private');

if (empty($_SESSION['csrf_admin'])) {
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

// Semua tindakan yang mengubah data wajib melalui POST dan CSRF.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    $aksi = is_string($_POST['aksi'] ?? null) ? $_POST['aksi'] : '';

    if (!hash_equals($_SESSION['csrf_admin'], $token)) {
        http_response_code(403);
        exit('Permintaan tidak dapat diproses.');
    }

    // Bahasa antarmuka disimpan di kuki proyek, tanpa mengubah data aplikasi.
    if ($halamanAdmin === 'pengaturan' && $aksi === 'bahasa') {
        $bahasa = is_string($_POST['bahasa'] ?? null) ? $_POST['bahasa'] : '';
        if (!sehati_simpan_bahasa($bahasa)) {
            $_SESSION['pesan_admin'] = 'Pilihan bahasa tidak valid.';
        }
        header('Location: pengaturan.php', true, 303);
        exit;
    }

    // Logout diproses sebelum menghubungi database.
    if ($aksi === 'keluar') {
        sehati_keluar('admin_login.php');
    }
}

require __DIR__ . '/koneksi.php';

// Daftar kategori yang boleh digunakan pada pengumuman.
$kategoriValid = ['Akademik', 'Kegiatan', 'Informasi'];

// Daftar izin aksi per halaman membatasi tindakan yang dapat diproses oleh pengendali bersama.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $aksiPerHalaman = [
        'bantuan' => ['ubah_laporan'],
        'pendaftaran' => ['setujui', 'tolak'],
        'mahasiswa' => ['ubah_status_mahasiswa'],
        'konten' => ['sembunyikan_postingan', 'tampilkan_postingan', 'tinjau_laporan_konten', 'putuskan_laporan'],
        'pengumuman' => ['buat_pengumuman', 'edit_pengumuman', 'hapus_pengumuman'],
        'masukan' => ['ubah_status_masukan'],
        'pengaturan' => ['ubah_sandi_admin'],
    ];
    if (!in_array($aksi, $aksiPerHalaman[$halamanAdmin] ?? [], true)) {
        http_response_code(400);
        exit('Tindakan ini tidak dapat dilakukan.');
    }
    // Perubahan status laporan bantuan.
    if ($aksi === 'ubah_laporan') {
        $idLaporan = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $statusBaru = is_string($_POST['status_baru'] ?? null)
            ? $_POST['status_baru']
            : '';

        if (!$idLaporan || !in_array($statusBaru, ['belum_dihubungi', 'sudah_dihubungi'], true)) {
            http_response_code(400);
            exit('Laporan tidak tersedia.');
        }

        try {
            if ($statusBaru === 'sudah_dihubungi') {
                $sql = "UPDATE laporan_bantuan
                        SET status = 'sudah_dihubungi', dihubungi_pada = NOW()
                        WHERE id = :id AND status = 'belum_dihubungi'";
            } else {
                $sql = "UPDATE laporan_bantuan
                        SET status = 'belum_dihubungi', dihubungi_pada = NULL
                        WHERE id = :id AND status = 'sudah_dihubungi'";
            }

            $ubah = $pdo->prepare($sql);
            $ubah->execute(['id' => $idLaporan]);
            $_SESSION['pesan_admin'] = $ubah->rowCount() > 0
                ? 'Status laporan berhasil diperbarui.'
                : 'Status laporan tidak berubah.';
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $_SESSION['pesan_admin'] = 'Gagal mengubah status laporan.';
        }

        $kembaliQ = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $kembaliStatus = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $kembaliHalaman = max(1, (int) filter_var($_GET['halaman'] ?? 1, FILTER_VALIDATE_INT));
        header('Location: ' . adminBantuanUrl($kembaliQ, $kembaliStatus, $kembaliHalaman, $idLaporan), true, 303);
        exit;
    }

    // Pengumuman: pertahankan konteks pencarian dan draf bila penyimpanan gagal.
    if (in_array($aksi, ['buat_pengumuman', 'edit_pengumuman', 'hapus_pengumuman'], true)) {
        $qKembali = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $kategoriKembali = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $halamanKembali = max(1, (int) filter_var($_GET['halaman'] ?? 1, FILTER_VALIDATE_INT));
        $id = (int) filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $mode = $aksi === 'buat_pengumuman' ? 'buat' : ($aksi === 'edit_pengumuman' ? 'ubah' : 'hapus');
        $kembali = adminPengumumanUrl($qKembali, $kategoriKembali, $halamanKembali, $mode, $id);
        if ($mode !== 'buat' && !$id) {
            $_SESSION['pesan_admin'] = 'Pengumuman tidak ditemukan.';
            header('Location: ' . adminPengumumanUrl($qKembali, $kategoriKembali, $halamanKembali), true, 303);
            exit;
        }
        if ($mode === 'hapus') {
            if (($_POST['konfirmasi'] ?? null) !== '1')
                $_SESSION['pesan_admin'] = 'Konfirmasi penghapusan terlebih dahulu.';
            else
                try {
                    $hapus = $pdo->prepare('DELETE FROM pengumuman WHERE id=?');
                    $hapus->execute([$id]);
                    $_SESSION['pesan_admin'] = $hapus->rowCount() ? 'Pengumuman berhasil dihapus.' : 'Pengumuman sudah tidak tersedia.';
                    $kembali = adminPengumumanUrl($qKembali, $kategoriKembali, $halamanKembali);
                } catch (PDOException $e) {
                    error_log($e->getMessage());
                    $_SESSION['pesan_admin'] = 'Pengumuman belum berhasil dihapus. Coba lagi nanti.';
                }
        } else {
            $judul = is_string($_POST['judul'] ?? null) ? trim($_POST['judul']) : '';
            $kategori = is_string($_POST['kategori'] ?? null) ? trim($_POST['kategori']) : '';
            $isi = is_string($_POST['isi'] ?? null) ? trim($_POST['isi']) : '';
            $panjangJudul = preg_match_all('/./us', $judul);
            $panjangIsi = preg_match_all('/./us', $isi);
            $berhasil = false;
            if ($panjangJudul === false || $panjangIsi === false || $panjangJudul < 1 || $panjangJudul > 100 || $panjangIsi < 1 || $panjangIsi > 1000 || !preg_match('/[^\s\p{Z}\p{C}]/u', $judul) || !preg_match('/[^\s\p{Z}\p{C}]/u', $isi) || !in_array($kategori, $kategoriValid, true)) {
                $_SESSION['pesan_admin'] = 'Periksa judul, kategori, dan isi pengumuman. Judul maksimal 100 karakter, isi maksimal 1.000 karakter.';
            } else
                try {
                    if ($mode === 'buat') {
                        $simpan = $pdo->prepare('INSERT INTO pengumuman (judul,kategori,isi,admin_id) VALUES (?,?,?,?)');
                        $simpan->execute([$judul, $kategori, $isi, (int) $_SESSION['admin_id']]);
                        $id = (int) $pdo->lastInsertId();
                        $_SESSION['pesan_admin'] = 'Pengumuman berhasil diterbitkan.';
                    } else {
                        $ubah = $pdo->prepare('UPDATE pengumuman SET judul=?,kategori=?,isi=? WHERE id=?');
                        $ubah->execute([$judul, $kategori, $isi, $id]);
                        $_SESSION['pesan_admin'] = $ubah->rowCount() ? 'Pengumuman berhasil diperbarui.' : 'Tidak ada perubahan atau pengumuman sudah tidak tersedia.';
                    }
                    $berhasil = true;
                    $kembali = adminPengumumanUrl($qKembali, $kategoriKembali, $halamanKembali, 'detail', $id);
                } catch (PDOException $e) {
                    error_log($e->getMessage());
                    $_SESSION['pesan_admin'] = 'Pengumuman belum berhasil disimpan. Coba lagi nanti.';
                }
            if (!$berhasil)
                $_SESSION['draf_pengumuman_admin'] = ['mode' => $mode, 'id' => $mode === 'buat' ? 0 : $id, 'judul' => substr($judul, 0, 400), 'kategori' => $kategori, 'isi' => substr($isi, 0, 4000)];
        }
        header('Location: ' . $kembali, true, 303);
        exit;
    }

    // Persetujuan atau penolakan akun mahasiswa baru.
    if ($aksi === 'setujui' || $aksi === 'tolak') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $qKembali = is_string($_POST['q_kembali'] ?? null) ? trim($_POST['q_kembali']) : '';
        $halamanKembali = max(1, (int) filter_var($_POST['halaman_kembali'] ?? 1, FILTER_VALIDATE_INT));
        $kembali = adminPendaftaranUrl($qKembali, $halamanKembali);
        if (!$id) {
            $_SESSION['pesan_admin'] = 'Pendaftaran tidak ditemukan.';
        } elseif ($aksi === 'setujui' && ($_POST['identitas_terverifikasi'] ?? null) !== '1') {
            $_SESSION['pesan_admin'] = 'Pastikan identitas mahasiswa telah diverifikasi sebelum menyetujui pendaftaran.';
            $kembali = adminPendaftaranUrl($qKembali, $halamanKembali, $id);
        } else {
            $statusBaru = $aksi === 'setujui' ? 'aktif' : 'ditolak';
            try {
                // Kondisi status menjaga agar keputusan tidak ditimpa admin lain.
                $ubah = $pdo->prepare("UPDATE mahasiswa SET status = :status WHERE id = :id AND status = 'menunggu'");
                $ubah->execute(['status' => $statusBaru, 'id' => $id]);
                $_SESSION['pesan_admin'] = $ubah->rowCount() === 1
                    ? ($aksi === 'setujui' ? 'Pendaftaran disetujui. Mahasiswa sekarang dapat masuk.' : 'Pendaftaran ditolak. Akun tidak dapat digunakan untuk masuk.')
                    : 'Pendaftaran sudah diproses atau tidak ditemukan.';
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $_SESSION['pesan_admin'] = 'Keputusan belum berhasil disimpan. Coba lagi nanti.';
                $kembali = adminPendaftaranUrl($qKembali, $halamanKembali, $id);
            }
        }
        header('Location: ' . $kembali, true, 303);
        exit;
    }
    // Moderasi memisahkan peninjauan, keputusan laporan, dan perubahan visibilitas setelah laporan ditutup.
    if (in_array($aksi, ['sembunyikan_postingan', 'tampilkan_postingan', 'tinjau_laporan_konten', 'putuskan_laporan'], true)) {
        $idPostingan = filter_var($_POST['postingan_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $snapshot = is_string($_POST['snapshot'] ?? null) ? $_POST['snapshot'] : '';
        $keputusan = is_string($_POST['keputusan'] ?? null) ? $_POST['keputusan'] : '';
        $kembali = adminKontenUrl(is_string($_GET['q'] ?? null) ? $_GET['q'] : '', is_string($_GET['status'] ?? null) ? $_GET['status'] : '', max(1, (int) filter_var($_GET['halaman'] ?? 1, FILTER_VALIDATE_INT)), (int) $idPostingan);
        if (!$idPostingan || !preg_match('/^[a-f0-9]{64}$/D', $snapshot) || ($aksi !== 'tinjau_laporan_konten' && ($_POST['konfirmasi'] ?? null) !== '1')) {
            $_SESSION['pesan_admin'] = 'Pilih keputusan dan konfirmasi pemeriksaan sebelum melanjutkan.';
            header('Location: ' . $kembali, true, 303);
            exit;
        }
        try {
            // Postingan dan laporan dibaca dengan penguncian transaksi, sehingga keputusan memakai kondisi yang konsisten.
            $pdo->beginTransaction();
            $cek = $pdo->prepare('SELECT id,isi,kategori,disembunyikan FROM postingan WHERE id=? FOR UPDATE');
            $cek->execute([$idPostingan]);
            $post = $cek->fetch(PDO::FETCH_ASSOC);
            if (!$post) {
                $_SESSION['pesan_admin'] = 'Postingan sudah tidak tersedia.';
                $pdo->rollBack();
            } else {
                $cek = $pdo->prepare('SELECT id,alasan,status,dibuat_pada FROM laporan_konten WHERE postingan_id=? ORDER BY id ASC FOR UPDATE');
                $cek->execute([$idPostingan]);
                $laporan = $cek->fetchAll(PDO::FETCH_ASSOC);
                // Snapshot yang berbeda menandakan isi atau laporan berubah sejak detail dibuka; keputusan lama dibatalkan.
                if (!hash_equals(adminSnapshotModerasi($post, $laporan), $snapshot)) {
                    $_SESSION['pesan_admin'] = 'Isi postingan atau laporan telah berubah. Periksa kembali sebelum mengambil keputusan.';
                    $pdo->rollBack();
                } else {
                    [$stat] = adminDataLaporan($laporan);
                    $rencana = adminRencanaModerasi($aksi, $keputusan, (int) $post['disembunyikan'], $stat);
                    if ($rencana === null) {
                        $_SESSION['pesan_admin'] = 'Tindakan tidak tersedia untuk kondisi laporan saat ini.';
                        $pdo->rollBack();
                    } else {
                        if ($rencana['status'] !== null) {
                            // Hanya laporan yang ada dan diperiksa pada snapshot ini.
                            $batas = (int) end($laporan)['id'];
                            $sql = $rencana['status'] === 'ditinjau'
                                ? "UPDATE laporan_konten SET status=? WHERE postingan_id=? AND id<=? AND status='menunggu'"
                                : "UPDATE laporan_konten SET status=? WHERE postingan_id=? AND id<=? AND status IN ('menunggu','ditinjau')";
                            $ubah = $pdo->prepare($sql);
                            $ubah->execute([$rencana['status'], $idPostingan, $batas]);
                            $diharapkan = $rencana['status'] === 'ditinjau' ? $stat['laporan_baru'] : $stat['laporan_baru'] + $stat['laporan_ditinjau'];
                            if ($ubah->rowCount() !== $diharapkan)
                                throw new RuntimeException('Status laporan berubah.');
                        }
                        // Visibilitas dan hasil laporan disimpan dalam transaksi yang sama, sehingga keduanya berhasil atau dibatalkan bersama.
                        if ($rencana['visibilitas'] !== (int) $post['disembunyikan']) {
                            $ubah = $pdo->prepare('UPDATE postingan SET disembunyikan=? WHERE id=?');
                            $ubah->execute([$rencana['visibilitas'], $idPostingan]);
                        }
                        $pdo->commit();
                        $_SESSION['pesan_admin'] = $rencana['pesan'];
                    }
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction())
                $pdo->rollBack();
            error_log('sehaTI moderasi: ' . $e->getMessage());
            $_SESSION['pesan_admin'] = 'Tindakan belum berhasil. Coba lagi nanti.';
        }
        header('Location: ' . $kembali, true, 303);
        exit;
    }
    // Status masukan diubah berdasarkan ID dan nilai yang diizinkan; waktu baca mengikuti keputusan admin.
    if ($aksi === 'ubah_status_masukan') {
        $idMasukan = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $statusMasukan = is_string($_POST['status_baru'] ?? null)
            ? $_POST['status_baru'] : '';
        if (!$idMasukan || !in_array($statusMasukan, ['belum_dibaca', 'sudah_dibaca'], true)) {
            http_response_code(400);
            exit('Masukan tidak tersedia.');
        }

        try {
            $ubahMasukan = $pdo->prepare(
                'UPDATE saran_masukan
                 SET status = :status,
                     dibaca_pada = CASE WHEN :dibaca = 1 THEN NOW() ELSE NULL END
                 WHERE id = :id AND status = :status_lama'
            );
            $ubahMasukan->execute([
                'status' => $statusMasukan,
                'dibaca' => $statusMasukan === 'sudah_dibaca' ? 1 : 0,
                'status_lama' => $statusMasukan === 'sudah_dibaca' ? 'belum_dibaca' : 'sudah_dibaca',
                'id' => $idMasukan,
            ]);
            $_SESSION['pesan_admin'] = $ubahMasukan->rowCount() > 0
                ? 'Status saran dan masukan berhasil diperbarui.'
                : 'Tidak ada perubahan pada saran atau masukan.';
        } catch (PDOException $e) {
            error_log('sehaTI masukan admin: ' . $e->getMessage());
            $_SESSION['pesan_admin'] = 'Status masukan belum berhasil diperbarui. Coba lagi nanti.';
        }
        header('Location: ' . adminMasukanUrl(is_string($_GET['q'] ?? null) ? $_GET['q'] : '', is_string($_GET['status'] ?? null) ? $_GET['status'] : '', max(1, (int) filter_var($_GET['halaman'] ?? 1, FILTER_VALIDATE_INT)), $idMasukan), true, 303);
        exit;
    }

    // Perubahan status mahasiswa dibatasi pada akun aktif atau nonaktif.
    if ($aksi === 'ubah_status_mahasiswa') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $status = $_POST['status_baru'] ?? '';
        if (!$id || !in_array($status, ['aktif', 'nonaktif'], true)) {
            http_response_code(400);
            exit('Akun tidak tersedia.');
        }
        try {
            $q = $pdo->prepare('UPDATE mahasiswa SET status = ? WHERE id = ? AND status = ?');
            $q->execute([$status, $id, $status === 'aktif' ? 'nonaktif' : 'aktif']);
            $_SESSION['pesan_admin'] = $q->rowCount() === 1 ? 'Status akun berhasil diperbarui.' : 'Status akun sudah berubah atau akun tidak tersedia.';
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $_SESSION['pesan_admin'] = 'Status akun belum berhasil diperbarui. Coba lagi nanti.';
        }
        $kembaliQ = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $kembaliStatus = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $kembaliHalaman = max(1, (int) filter_var($_GET['halaman'] ?? 1, FILTER_VALIDATE_INT));
        header('Location: ' . adminMahasiswaUrl($kembaliQ, $kembaliStatus, $kembaliHalaman), true, 303);
        exit;
    }
    // Perubahan sandi admin memerlukan sandi lama, validasi sandi baru, dan pembaruan hash bersyarat.
    if ($aksi === 'ubah_sandi_admin') {
        require_once __DIR__ . '/fungsi-keamanan.php';
        require_once __DIR__ . '/fungsi-batas.php';
        $lama = is_string($_POST['sandi_lama'] ?? null) ? $_POST['sandi_lama'] : '';
        $baru = is_string($_POST['sandi_baru'] ?? null) ? $_POST['sandi_baru'] : '';
        $ulang = is_string($_POST['konfirmasi'] ?? null) ? $_POST['konfirmasi'] : '';
        $id = (int) $_SESSION['admin_id'];
        try {
            if (!sehatiBatas($pdo, 'verifikasi-sandi-admin', 'admin:' . $id, 5, 900)) {
                $_SESSION['pesan_admin'] = 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.';
            } else {
                $q = $pdo->prepare('SELECT password FROM admin WHERE id = ?');
                $q->execute([$id]);
                $hash = $q->fetchColumn();
                if (!is_string($hash) || $lama === '' || strlen($lama) > 4096 || str_contains($lama, "\0") || !password_verify($lama, $hash)) {
                    $_SESSION['pesan_admin'] = 'Kata sandi saat ini salah.';
                } elseif (($galat = sehatiValidasiSandiBaru($baru, $ulang, $hash)) !== '') {
                    $_SESSION['pesan_admin'] = $galat;
                } else {
                    $q = $pdo->prepare('UPDATE admin SET password = ? WHERE id = ? AND BINARY password = ?');
                    $q->execute([password_hash($baru, PASSWORD_DEFAULT), $id, $hash]);
                    if ($q->rowCount() === 1) {
                        $_SESSION = [];
                        session_regenerate_id(true);
                        $_SESSION['pesan_login_admin'] = 'Kata sandi berhasil diubah. Silakan masuk kembali.';
                        header('Location: admin_login.php', true, 303);
                        exit;
                    }
                    $_SESSION['pesan_admin'] = 'Kata sandi belum berhasil diubah. Silakan masuk kembali.';
                }
            }
        } catch (Throwable $e) {
            error_log('sehaTI sandi admin: ' . get_class($e));
            $_SESSION['pesan_admin'] = 'Kata sandi belum berhasil diubah. Coba lagi nanti.';
        }
        header('Location: pengaturan.php?ubah=sandi', true, 303);
        exit;
    }
    http_response_code(400);
    exit('Tindakan ini tidak dapat dilakukan.');
}


// Rute tab lama pada ringkasan dialihkan ke halaman fitur yang bersesuaian.
if ($halamanAdmin === 'ringkasan' && isset($_GET['tab']) && is_string($_GET['tab'])) {
    $tujuan = adminRute($_GET['tab']);
    if ($tujuan !== 'admin_dashboard.php') {
        header('Location: ' . $tujuan, true, 303);
        exit;
    }
}
$pesanAdmin = $_SESSION['pesan_admin'] ?? '';
unset($_SESSION['pesan_admin']);
require __DIR__ . '/data-admin.php';
require __DIR__ . '/layout-admin.php';
