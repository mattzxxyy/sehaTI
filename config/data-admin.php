<?php
// Penyedia data panel admin. Statistik umum, pencarian, pagination, dan detail diambil sesuai halaman yang sedang dibuka.
if (!defined('SEHATI_PANEL_ADMIN')) {
    http_response_code(404);
    exit;
}
// Jumlah pekerjaan pada badge dihitung dari seluruh data, bukan hanya baris di halaman aktif.
$jumlahBantuan = adminCount($pdo, "SELECT COUNT(*) FROM laporan_bantuan WHERE status='belum_dihubungi'");
$jumlahPendaftaran = adminCount($pdo, "SELECT COUNT(*) FROM mahasiswa WHERE status='menunggu'");
$jumlahLaporanBelumSelesai = adminCount($pdo, "SELECT COUNT(*) FROM laporan_konten WHERE status IN ('menunggu','ditinjau')");
$jumlahMasukan = adminCount($pdo, "SELECT COUNT(*) FROM saran_masukan WHERE status='belum_dibaca'");
$badgeAdmin = ['bantuan' => $jumlahBantuan, 'pendaftaran' => $jumlahPendaftaran, 'konten' => $jumlahLaporanBelumSelesai, 'masukan' => $jumlahMasukan];
// Ringkasan: statistik platform dan pengumuman terbaru hanya dimuat di halaman ini.
if ($halamanAdmin === 'ringkasan') {
    $jumlahMahasiswaAktif = adminCount($pdo, "SELECT COUNT(*) FROM mahasiswa WHERE status='aktif'");
    $jumlahPostinganTampil = adminCount($pdo, "SELECT COUNT(*) FROM postingan p JOIN mahasiswa m ON m.id=p.mahasiswa_id AND m.status='aktif' WHERE p.disembunyikan=0 AND (p.induk_id IS NULL OR EXISTS(SELECT 1 FROM postingan a JOIN mahasiswa ma ON ma.id=a.mahasiswa_id AND ma.status='aktif' WHERE a.id=p.induk_id AND a.disembunyikan=0))");
    $jumlahPengumuman = adminCount($pdo, 'SELECT COUNT(*) FROM pengumuman');
    $qRingkasan = $pdo->prepare('SELECT p.id,p.judul,p.kategori,p.dibuat_pada FROM pengumuman p ORDER BY p.dibuat_pada DESC,p.id DESC LIMIT 3');
    $qRingkasan->execute();
    $pengumumanTerbaru = $qRingkasan->fetchAll(PDO::FETCH_ASSOC);
}
// Parameter pencarian, filter, dan halaman dinormalisasi sebelum kueri daftar dibentuk.
$kataKunci = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (!preg_match('//u', $kataKunci) || strlen($kataKunci) > 320 || preg_match_all('/./us', $kataKunci) > 80)
    $kataKunci = '';
$filterAdmin = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
if (!isset(adminFilters($halamanAdmin)[$filterAdmin]))
    $filterAdmin = '';
$halaman = max(1, (int) filter_var($_GET['halaman'] ?? 1, FILTER_VALIDATE_INT));
$jumlahHalaman = 1;
$totalData = 0;
$variabel = ['bantuan' => 'laporan', 'pendaftaran' => 'pendaftaran', 'mahasiswa' => 'pengguna', 'konten' => 'konten', 'pengumuman' => 'pengumuman', 'masukan' => 'masukan'];
// Jumlah hasil menentukan batas halaman; hanya 15 baris untuk halaman aktif yang diambil.
if (isset($variabel[$halamanAdmin])) {
    [$from, $select, $order, $args] = adminSpec($halamanAdmin, $kataKunci, $filterAdmin);
    $totalData = adminCount($pdo, 'SELECT COUNT(*) FROM ' . $from, $args);
    $jumlahHalaman = max(1, (int) ceil($totalData / 15));
    $halaman = min($halaman, $jumlahHalaman);
    $offset = ($halaman - 1) * 15;
    $q = $pdo->prepare("SELECT $select FROM $from ORDER BY $order LIMIT 15 OFFSET $offset");
    $q->execute($args);
    ${$variabel[$halamanAdmin]} = $q->fetchAll(PDO::FETCH_ASSOC);
}
$hasilAdmin = [];
// Pencarian global memanfaatkan spesifikasi kueri setiap fitur dan membatasi hasil per kelompok.
if ($halamanAdmin === 'cari' && $kataKunci !== '')
    foreach ($variabel as $key => $_) {
        [$from, , , $args] = adminSpec($key, $kataKunci, '');
        $hasilAdmin[$key] = adminCount($pdo, 'SELECT COUNT(*) FROM ' . $from, $args);
    }

// Detail verifikasi hanya dapat dibuka untuk akun yang masih menunggu.
if ($halamanAdmin === 'pendaftaran') {
    $idTinjau = filter_var($_GET['tinjau'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $pendaftaranTinjau = null;
    if ($idTinjau) {
        $qTinjau = $pdo->prepare("SELECT id,nama,nim,angkatan,kom,dibuat_pada FROM mahasiswa WHERE id=? AND status='menunggu'");
        $qTinjau->execute([$idTinjau]);
        $pendaftaranTinjau = $qTinjau->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

// Detail mahasiswa dimuat berdasarkan ID yang valid, terpisah dari daftar.
if ($halamanAdmin === 'mahasiswa') {
    $jumlahMahasiswa = adminCount($pdo, 'SELECT COUNT(*) FROM mahasiswa');
    $idMahasiswaDetail = filter_var($_GET['detail'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $mahasiswaDetail = null;
    if ($idMahasiswaDetail) {
        $qDetail = $pdo->prepare('SELECT id,nama,nim,angkatan,kom,status,dibuat_pada FROM mahasiswa WHERE id=?');
        $qDetail->execute([$idMahasiswaDetail]);
        $mahasiswaDetail = $qDetail->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

// Detail bantuan menghubungkan NIM laporan dengan akun mahasiswa jika tersedia.
if ($halamanAdmin === 'bantuan') {
    $jumlahSemuaBantuan = adminCount($pdo, 'SELECT COUNT(*) FROM laporan_bantuan');
    $idBantuanDetail = filter_var($_GET['detail'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $bantuanDetail = null;
    if ($idBantuanDetail) {
        $qBantuan = $pdo->prepare('SELECT l.id,l.nim,l.nomor_wa AS wa,l.dibuat_pada,l.status,l.reset_pada,l.dihubungi_pada,m.id AS mahasiswa_id,m.nama,m.status AS status_akun FROM laporan_bantuan l LEFT JOIN mahasiswa m ON m.nim=l.nim WHERE l.id=?');
        $qBantuan->execute([$idBantuanDetail]);
        $bantuanDetail = $qBantuan->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

// Detail moderasi mengambil isi postingan dan laporan; snapshot merekam kondisi yang akan diperiksa admin.
if ($halamanAdmin === 'konten') {
    $jumlahSemuaKonten = adminCount($pdo, 'SELECT COUNT(*) FROM postingan');
    $idKontenDetail = filter_var($_GET['detail'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $kontenDetail = null;
    $rincianLaporan = [];
    $snapshotKonten = '';
    if ($idKontenDetail) {
        [$from, $select] = adminSpec('konten', '', '');
        $qDetail = $pdo->prepare("SELECT $select, akar.disembunyikan AS induk_disembunyikan, ma.status AS status_penulis_induk FROM $from LEFT JOIN postingan akar ON akar.id=p.induk_id LEFT JOIN mahasiswa ma ON ma.id=akar.mahasiswa_id WHERE p.id=?");
        $qDetail->execute([$idKontenDetail]);
        $kontenDetail = $qDetail->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($kontenDetail) {
            $qLaporan = $pdo->prepare('SELECT id,alasan,status,dibuat_pada FROM laporan_konten WHERE postingan_id=? ORDER BY id ASC');
            $qLaporan->execute([$idKontenDetail]);
            $laporanSnapshot = $qLaporan->fetchAll(PDO::FETCH_ASSOC);
            [$stat, $rincianLaporan] = adminDataLaporan($laporanSnapshot);
            $kontenDetail = array_replace($kontenDetail, $stat);
            $snapshotKonten = adminSnapshotModerasi($kontenDetail, $laporanSnapshot);
        }
    }
}

// Mode pengumuman memilih editor, detail, atau penghapusan; draf gagal dipulihkan sesuai konteks.
if ($halamanAdmin === 'pengumuman') {
    $jumlahSemuaPengumuman = adminCount($pdo, 'SELECT COUNT(*) FROM pengumuman');
    $modePengumuman = '';
    $idPengumumanDetail = 0;
    $pengumumanDetail = null;
    if (($_GET['buat'] ?? null) === '1')
        $modePengumuman = 'buat';
    else
        foreach (['detail', 'ubah', 'hapus'] as $mode) {
            if (!isset($_GET[$mode]))
                continue;
            $modePengumuman = $mode;
            $idPengumumanDetail = (int) filter_var($_GET[$mode], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            break;
        }
    if ($idPengumumanDetail > 0) {
        $qDetail = $pdo->prepare('SELECT id,judul,kategori,isi,dibuat_pada FROM pengumuman WHERE id=?');
        $qDetail->execute([$idPengumumanDetail]);
        $pengumumanDetail = $qDetail->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    $drafPengumuman = $_SESSION['draf_pengumuman_admin'] ?? [];
    unset($_SESSION['draf_pengumuman_admin']);
    if (($drafPengumuman['mode'] ?? null) !== $modePengumuman || ($drafPengumuman['id'] ?? null) !== $idPengumumanDetail)
        $drafPengumuman = [];
}

// Detail masukan memuat identitas pengirim dan status baca tanpa otomatis mengubah data.
if ($halamanAdmin === 'masukan') {
    $jumlahSemuaMasukan = adminCount($pdo, 'SELECT COUNT(*) FROM saran_masukan');
    $modeMasukanDetail = isset($_GET['detail']);
    $idMasukanDetail = filter_var($_GET['detail'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $masukanDetail = null;
    if ($idMasukanDetail) {
        $qDetail = $pdo->prepare('SELECT s.id,s.mahasiswa_id,s.kategori,s.judul,s.isi,s.status,s.dibuat_pada,s.dibaca_pada,m.nama,m.nim FROM saran_masukan s JOIN mahasiswa m ON m.id=s.mahasiswa_id WHERE s.id=?');
        $qDetail->execute([$idMasukanDetail]);
        $masukanDetail = $qDetail->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
