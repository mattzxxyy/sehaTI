<?php
// Fungsi pendukung panel admin: rute, filter, kueri daftar, format tampilan, dan aturan keputusan moderasi.
if (!defined('SEHATI_PANEL_ADMIN')) {
    http_response_code(404);
    exit;
}
// Daftar menu menjadi sumber rute, ikon, judul, dan deskripsi halaman admin.
const ADMIN_MENU = [
    'ringkasan' => ['admin_dashboard.php', 'beranda', 'Ringkasan', 'Kelola sehaTI dan pantau pekerjaan yang perlu ditangani.'],
    'pendaftaran' => ['pendaftaran.php', 'pendaftaran', 'Pendaftaran', 'Verifikasi pendaftaran akun mahasiswa.'],
    'mahasiswa' => ['mahasiswa.php', 'teman', 'Mahasiswa', 'Kelola data dan status akun mahasiswa.'],
    'bantuan' => ['bantuan-akun.php', 'bantuan', 'Bantuan Akun', 'Tangani permintaan bantuan kata sandi.'],
    'konten' => ['moderasi-konten.php', 'moderasi', 'Moderasi Konten', 'Tinjau postingan Beranda dan laporan mahasiswa.'],
    'pengumuman' => ['pengumuman.php', 'pengumuman', 'Pengumuman', 'Kelola informasi resmi untuk mahasiswa.'],
    'masukan' => ['saran-masukan.php', 'masukan', 'Saran & Masukan', 'Baca masukan untuk pengembangan sehaTI.'],
    'pengaturan' => ['pengaturan.php', 'pengaturan', 'Pengaturan', 'Kelola profil dan keamanan akun admin.'],
    'cari' => ['cari.php', 'cari', 'Pencarian', 'Cari data dari berbagai bagian panel admin.'],
];
// Mengubah karakter khusus menjadi entitas HTML agar data dari database ditampilkan sebagai teks.
function e($nilai): string
{
    return htmlspecialchars((string) $nilai, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
// Mengambil alamat halaman dari daftar rute admin terpusat.
function adminRute(string $key): string
{
    return ADMIN_MENU[$key][0] ?? ADMIN_MENU['ringkasan'][0];
}
// Memilih sprite SVG sesuai jenis ikon dan membentuk referensi simbolnya.
function adminIcon(string $key): string
{
    $sprite = in_array($key, ['pendaftaran', 'bantuan', 'moderasi'], true) ? 'admin' : 'mahasiswa';
    return '<svg class="ikon-menu" aria-hidden="true" focusable="false"><use href="../assets/ikon/' . $sprite . '.svg#' . e($key) . '"></use></svg>';
}
// Menerjemahkan nilai status akun dari database menjadi label tampilan.
function adminStatus(string $s): string
{
    return ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'menunggu' => 'Menunggu', 'ditolak' => 'Ditolak'][$s] ?? 'Tidak diketahui';
}
// Menampilkan badge pekerjaan hanya ketika jumlahnya lebih dari nol.
function adminBadge(int $n): void
{
    if ($n > 0)
        echo '<span class="sehati-badge-notif" aria-label="' . $n . ' belum ditangani">' . ($n > 99 ? '99+' : $n) . '</span>';
}
// Menjalankan kueri hitung dengan parameter terikat dan mengembalikan jumlah sebagai bilangan bulat.
function adminCount(PDO $pdo, string $sql, array $args = []): int
{
    $q = $pdo->prepare($sql);
    $q->execute($args);
    return (int) $q->fetchColumn();
}
// Menyediakan pasangan nilai filter dan label yang sah untuk setiap fitur admin.
function adminFilters(string $page): array
{
    return match ($page) {
        'bantuan' => ['belum_dihubungi' => 'Belum dihubungi', 'sudah_dihubungi' => 'Sudah dihubungi'],
        'mahasiswa' => ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'menunggu' => 'Menunggu', 'ditolak' => 'Ditolak'],
        'konten' => ['belum_selesai' => 'Belum selesai', 'dilaporkan' => 'Belum ditinjau', 'ditinjau' => 'Sedang ditinjau', 'diterima' => 'Diterima', 'ditolak' => 'Ditolak', 'selesai' => 'Selesai (riwayat lama)', 'tanpa_laporan' => 'Belum ada laporan', 'disembunyikan' => 'Disembunyikan', 'ditampilkan' => 'Ditampilkan'],
        'pengumuman' => ['Akademik' => 'Akademik', 'Kegiatan' => 'Kegiatan', 'Informasi' => 'Informasi'],
        'masukan' => ['belum_dibaca' => 'Belum dibaca', 'sudah_dibaca' => 'Sudah dibaca'], default => []
    };
}
// Membentuk formulir pencarian dan filter menggunakan pilihan yang tersedia untuk halaman aktif.
function adminFilter(string $page, string $kata, string $filter): void
{
    $opsi = adminFilters($page); ?>
    <form class="admin-filter" method="get" action="<?= e(adminRute($page)) ?>" role="search">
        <div><label for="filter-kata"><?= sehati_h('Pencarian') ?></label><input class="form-control" id="filter-kata" type="search"
                autocomplete="off" name="q" maxlength="80" value="<?= e($kata) ?>"
                placeholder="<?= in_array($page, ['mahasiswa', 'pendaftaran', 'bantuan'], true) ? 'Nama atau NIM' : 'Cari data' ?>">
        </div>
        <?php if ($opsi): ?>
            <div><label for="filter-status">Filter</label><select class="form-select" name="status" id="filter-status">
                    <option value=""><?= sehati_h('Semua') ?></option><?php foreach ($opsi as $k => $v): ?>
                        <option value="<?= e($k) ?>" <?= $filter === $k ? 'selected' : '' ?>><?= e(sehati_t($v)) ?></option><?php endforeach; ?>
                </select></div><?php endif; ?>
        <button class="btn btn-primary" type="submit"><?= sehati_h('Cari') ?></button><?php if ($kata !== '' || $filter !== ''): ?><a
                class="btn btn-outline-secondary" href="<?= e(adminRute($page)) ?>"><?= sehati_h('Hapus filter') ?></a><?php endif; ?>
    </form>
<?php }
// Membentuk tautan halaman sebelumnya dan berikutnya dengan mempertahankan kata kunci serta status.
function adminPagination(string $page, int $n, int $max, int $total, string $q, string $status): void
{
    if ($total === 0)
        return;
    $url = static fn($i) => adminRute($page) . '?' . http_build_query(array_filter(['q' => $q, 'status' => $status, 'halaman' => $i], static fn($v) => $v !== '')); ?>
    <div class="admin-pages"><small class="teks-halus"><?= $total ?> <?= sehati_h('data · Halaman') ?> <?= $n ?> <?= sehati_h('dari') ?>
            <?= $max ?></small><?php if ($max > 1): ?>
            <nav aria-label="<?= sehati_h('Halaman hasil') ?>"><?php if ($n > 1): ?><a class="btn btn-sm btn-outline-primary"
                        href="<?= e($url($n - 1)) ?>"><?= sehati_h('Sebelumnya') ?></a><?php endif; ?><?php if ($n < $max): ?><a
                        class="btn btn-sm btn-outline-primary" href="<?= e($url($n + 1)) ?>"><?= sehati_h('Berikutnya') ?></a><?php endif; ?></nav>
        <?php endif; ?>
    </div>
<?php }
// Pencarian, hitungan total, dan daftar per halaman memakai kondisi kueri yang sama agar hasilnya konsisten.
function adminSpec(string $page, string $kata, string $filter): array
{
    $where = [];
    $args = [];
    switch ($page) {
        case 'bantuan':
            $from = 'laporan_bantuan l LEFT JOIN mahasiswa m ON m.nim=l.nim';
            $select = "l.id,l.nim,l.nomor_wa AS wa,l.dibuat_pada,l.status,l.reset_pada,l.dihubungi_pada,m.id AS mahasiswa_id,m.nama,m.status AS status_akun";
            $order = "(l.status='belum_dihubungi') DESC,CASE WHEN l.status='belum_dihubungi' THEN l.dibuat_pada END ASC,l.dibuat_pada DESC,l.id DESC";
            $cols = ['l.nim', 'l.nomor_wa', 'm.nama'];
            $status = 'l.status';
            break;
        case 'pendaftaran':
        case 'mahasiswa':
            $from = 'mahasiswa m';
            $select = 'm.id,m.nama,m.nim,m.angkatan,m.kom,m.status';
            $order = 'm.id DESC';
            $cols = ['m.nama', 'm.nim', 'm.kom', 'm.angkatan'];
            $status = 'm.status';
            if ($page === 'pendaftaran') {
                $where[] = "m.status='menunggu'";
                $select .= ',m.dibuat_pada';
                $order = 'm.dibuat_pada ASC,m.id ASC';
            }
            break;
        // Moderasi menggabungkan informasi penulis dan hitungan status laporan; laporan baru diprioritaskan.
        case 'konten':
            $from = 'postingan p JOIN mahasiswa m ON m.id=p.mahasiswa_id';
            $select = "p.id,p.isi,p.kategori,p.disembunyikan,p.dibuat_pada,p.mahasiswa_id,p.induk_id,m.nama,m.nim,m.status AS status_penulis,
              (SELECT COUNT(*) FROM laporan_konten lc WHERE lc.postingan_id=p.id) AS jumlah_laporan,
              (SELECT COUNT(*) FROM laporan_konten lc WHERE lc.postingan_id=p.id AND lc.status='menunggu') AS laporan_baru,
              (SELECT COUNT(*) FROM laporan_konten lc WHERE lc.postingan_id=p.id AND lc.status='ditinjau') AS laporan_ditinjau,
              (SELECT lc.status FROM laporan_konten lc WHERE lc.postingan_id=p.id ORDER BY lc.id DESC LIMIT 1) AS keputusan_terakhir";
            $order = '(laporan_baru>0) DESC,(laporan_ditinjau>0) DESC,laporan_baru DESC,p.dibuat_pada DESC,p.id DESC';
            $cols = ['p.isi', 'p.kategori', 'm.nama', 'm.nim'];
            $status = '';
            // Filter laporan ditentukan dari keberadaan status per postingan, terpisah dari visibilitas konten.
            if ($filter === 'dilaporkan')
                $where[] = "EXISTS(SELECT 1 FROM laporan_konten lc WHERE lc.postingan_id=p.id AND lc.status='menunggu')";
            if ($filter === 'ditinjau') {
                $where[] = "EXISTS(SELECT 1 FROM laporan_konten lc WHERE lc.postingan_id=p.id AND lc.status='ditinjau')";
                $where[] = "NOT EXISTS(SELECT 1 FROM laporan_konten lc WHERE lc.postingan_id=p.id AND lc.status='menunggu')";
            }
            if ($filter === 'belum_selesai')
                $where[] = "EXISTS(SELECT 1 FROM laporan_konten lc WHERE lc.postingan_id=p.id AND lc.status IN ('menunggu','ditinjau'))";
            if ($filter === 'tanpa_laporan')
                $where[] = "NOT EXISTS(SELECT 1 FROM laporan_konten lc WHERE lc.postingan_id=p.id)";
            if (in_array($filter, ['diterima', 'ditolak', 'selesai'], true)) {
                $where[] = "NOT EXISTS(SELECT 1 FROM laporan_konten lc WHERE lc.postingan_id=p.id AND lc.status IN ('menunggu','ditinjau'))";
                $where[] = "(SELECT lc.status FROM laporan_konten lc WHERE lc.postingan_id=p.id ORDER BY lc.id DESC LIMIT 1)=?";
                $args[] = $filter;
            }
            if ($filter === 'disembunyikan')
                $where[] = 'p.disembunyikan=1';
            if ($filter === 'ditampilkan')
                $where[] = 'p.disembunyikan=0';
            break;
        case 'pengumuman':
            $from = 'pengumuman p';
            $select = 'p.id,p.judul,p.kategori,p.isi,p.dibuat_pada';
            $order = 'p.dibuat_pada DESC,p.id DESC';
            $cols = ['p.judul', 'p.isi', 'p.kategori'];
            $status = 'p.kategori';
            break;
        case 'masukan':
            $from = 'saran_masukan s JOIN mahasiswa m ON m.id=s.mahasiswa_id';
            $select = 's.id,s.mahasiswa_id,s.kategori,s.judul,s.isi,s.status,s.dibuat_pada,s.dibaca_pada,m.nama,m.nim';
            $order = "(s.status='belum_dibaca') DESC,s.dibuat_pada DESC,s.id DESC";
            $cols = ['s.judul', 's.isi', 's.kategori', 'm.nama', 'm.nim'];
            $status = 's.status';
            break;
        default:
            throw new LogicException('Rute data tidak tersedia.');
    }
    // Filter yang diizinkan serta kata kunci ditambahkan sebagai kondisi SQL dengan parameter terikat.
    if ($filter !== '' && $status !== '' && isset(adminFilters($page)[$filter])) {
        $where[] = "$status = ?";
        $args[] = $filter;
    }
    // Karakter wildcard LIKE di-escape supaya kata kunci diperlakukan sebagai teks biasa.
    if ($kata !== '') {
        $where[] = '(' . implode(' OR ', array_map(static fn($v) => "$v LIKE ? ESCAPE '!'", $cols)) . ')';
        $term = '%' . strtr($kata, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        foreach ($cols as $_)
            $args[] = $term;
    }
    return [$from . ($where ? ' WHERE ' . implode(' AND ', $where) : ''), $select, $order, $args];
}

// URL pendaftaran membawa kata kunci dan nomor halaman agar konteks antrean tetap tersedia.
function adminPendaftaranUrl(string $q = '', int $halaman = 1, int $tinjau = 0): string
{
    if (!preg_match('//u', $q) || strlen($q) > 320 || preg_match_all('/./us', $q) > 80)
        $q = '';
    $param = [];
    if ($q !== '')
        $param['q'] = $q;
    if ($halaman > 1)
        $param['halaman'] = $halaman;
    if ($tinjau > 0)
        $param['tinjau'] = $tinjau;
    return 'pendaftaran.php' . ($param ? '?' . http_build_query($param) : '');
}

// URL mahasiswa menyimpan pencarian, filter, halaman, dan ID detail saat pengguna berpindah tampilan.
function adminMahasiswaUrl(string $q = '', string $status = '', int $halaman = 1, int $detail = 0): string
{
    if (!preg_match('//u', $q) || strlen($q) > 320 || preg_match_all('/./us', $q) > 80)
        $q = '';
    if (!isset(adminFilters('mahasiswa')[$status]))
        $status = '';
    $param = [];
    if ($q !== '')
        $param['q'] = $q;
    if ($status !== '')
        $param['status'] = $status;
    if ($halaman > 1)
        $param['halaman'] = $halaman;
    if ($detail > 0)
        $param['detail'] = $detail;
    return 'mahasiswa.php' . ($param ? '?' . http_build_query($param) : '');
}

// URL bantuan menyimpan kata kunci, filter, halaman, dan ID laporan yang sedang dilihat.
function adminBantuanUrl(string $q = '', string $status = '', int $halaman = 1, int $detail = 0): string
{
    if (!preg_match('//u', $q) || strlen($q) > 320 || preg_match_all('/./us', $q) > 80)
        $q = '';
    if (!isset(adminFilters('bantuan')[$status]))
        $status = '';
    $param = [];
    if ($q !== '')
        $param['q'] = $q;
    if ($status !== '')
        $param['status'] = $status;
    if ($halaman > 1)
        $param['halaman'] = $halaman;
    if ($detail > 0)
        $param['detail'] = $detail;
    return 'bantuan-akun.php' . ($param ? '?' . http_build_query($param) : '');
}
// Memformat tanggal laporan menggunakan singkatan bulan Indonesia dan nilai pengganti jika tanggal tidak tersedia.
function adminTanggalBantuan($nilai): string
{
    if (!$nilai || !($t = strtotime((string) $nilai)))
        return '—';
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('j', $t) . ' ' . $bulan[(int) date('n', $t) - 1] . ' ' . date('Y', $t) . ' · ' . date('H:i', $t);
}
// Menormalkan nomor WhatsApp menjadi digit dan mengubah awalan 0 menjadi kode negara 62.
function adminNomorBantuan(string $wa): string
{
    $nomor = preg_replace('/[^0-9]/', '', $wa);
    if (str_starts_with($nomor, '0'))
        $nomor = '62' . substr($nomor, 1);
    return preg_match('/^[1-9][0-9]{7,14}$/D', $nomor) ? $nomor : '';
}

// URL moderasi membawa pencarian, filter, halaman, dan ID postingan detail jika diperlukan.
function adminKontenUrl(string $q = '', string $status = '', int $halaman = 1, int $detail = 0): string
{
    if (!preg_match('//u', $q) || strlen($q) > 320 || preg_match_all('/./us', $q) > 80)
        $q = '';
    if (!isset(adminFilters('konten')[$status]))
        $status = '';
    $param = [];
    if ($q !== '')
        $param['q'] = $q;
    if ($status !== '')
        $param['status'] = $status;
    if ($halaman > 1)
        $param['halaman'] = $halaman;
    if ($detail > 0)
        $param['detail'] = $detail;
    return 'moderasi-konten.php' . ($param ? '?' . http_build_query($param) : '');
}
// Menerjemahkan status setiap laporan, termasuk status selesai dari sistem lama, menjadi label yang dapat dibaca.
function adminStatusLaporanKonten(string $status): string
{
    return ['menunggu' => 'Belum ditinjau', 'ditinjau' => 'Sedang ditinjau', 'diterima' => 'Diterima (melanggar)', 'ditolak' => 'Ditolak (tidak melanggar)', 'selesai' => 'Selesai (riwayat lama)'][$status] ?? 'Status tidak tersedia';
}

// Status agregat postingan dipakai pada daftar, detail, dan filter moderasi.
function adminRingkasanLaporan(array $item): array
{
    if ((int) $item['laporan_baru'] > 0)
        return ['Belum ditinjau', 'mhs-status-menunggu'];
    if ((int) $item['laporan_ditinjau'] > 0)
        return ['Sedang ditinjau', 'moderasi-status-tinjau'];
    if ((int) $item['jumlah_laporan'] > 0)
        return match ($item['keputusan_terakhir'] ?? '') {
            'diterima' => ['Diterima', 'mhs-status-ditolak'],
            'ditolak' => ['Ditolak', 'mhs-status-aktif'],
            'selesai' => ['Selesai (lama)', ''],
            default => ['Status tidak tersedia', ''],
        };
    return ['Belum ada laporan', ''];
}

// Snapshot merangkum isi, kategori, visibilitas, serta laporan menjadi sidik hash untuk mendeteksi perubahan sebelum keputusan disimpan.
function adminSnapshotModerasi(array $post, array $laporan): string
{
    $data = [(string) $post['id'], (string) $post['isi'], (string) $post['kategori'], (string) $post['disembunyikan']];
    foreach ($laporan as $lap) {
        $data[] = [(string) $lap['id'], (string) $lap['alasan'], (string) $lap['status'], (string) $lap['dibuat_pada']];
    }
    return hash('sha256', serialize($data));
}
// Menghitung laporan per status dan mengelompokkan alasan yang sama menurut hasil pemeriksaan.
function adminDataLaporan(array $laporan): array
{
    $stat = ['jumlah_laporan' => count($laporan), 'laporan_baru' => 0, 'laporan_ditinjau' => 0, 'laporan_diterima' => 0, 'laporan_ditolak' => 0, 'laporan_lama' => 0, 'keputusan_terakhir' => null];
    $kelompok = [];
    $kolom = ['menunggu' => 'laporan_baru', 'ditinjau' => 'laporan_ditinjau', 'diterima' => 'laporan_diterima', 'ditolak' => 'laporan_ditolak', 'selesai' => 'laporan_lama'];
    foreach ($laporan as $lap) {
        $status = (string) $lap['status'];
        if (isset($kolom[$status]))
            $stat[$kolom[$status]]++;
        $stat['keputusan_terakhir'] = $status;
        $key = serialize([(string) $lap['alasan'], $status]);
        if (!isset($kelompok[$key]))
            $kelompok[$key] = ['alasan' => $lap['alasan'], 'status' => $status, 'jumlah' => 0, 'terakhir' => $lap['dibuat_pada']];
        $kelompok[$key]['jumlah']++;
        $kelompok[$key]['terakhir'] = max($kelompok[$key]['terakhir'], $lap['dibuat_pada']);
    }
    return [$stat, array_reverse(array_values($kelompok))];
}
// Rencana moderasi menentukan perubahan status laporan dan visibilitas berdasarkan keputusan; pengelolaan visibilitas setelah penutupan tidak mengubah hasil lama.
function adminRencanaModerasi(string $aksi, string $keputusan, int $tersembunyi, array $stat): ?array
{
    $aktif = $stat['laporan_baru'] + $stat['laporan_ditinjau'];
    if ($aksi === 'tinjau_laporan_konten' && $stat['laporan_baru'] > 0)
        return ['status' => 'ditinjau', 'visibilitas' => $tersembunyi, 'pesan' => 'Laporan sedang ditinjau. Pilih hasil pemeriksaan setelah selesai.'];
    if ($aksi === 'putuskan_laporan' && $aktif > 0) {
        if ($keputusan === 'tidak_melanggar')
            return ['status' => 'ditolak', 'visibilitas' => 0, 'pesan' => 'Laporan ditolak karena postingan tidak melanggar aturan. Postingan tidak disembunyikan.'];
        if ($keputusan === 'melanggar')
            return ['status' => 'diterima', 'visibilitas' => 1, 'pesan' => 'Laporan diterima karena postingan melanggar aturan. Postingan disembunyikan.'];
    }
    if ($aktif === 0 && $aksi === 'sembunyikan_postingan' && $tersembunyi === 0)
        return ['status' => null, 'visibilitas' => 1, 'pesan' => 'Postingan disembunyikan. Riwayat keputusan laporan tidak berubah.'];
    if ($aktif === 0 && $aksi === 'tampilkan_postingan' && $tersembunyi === 1)
        return ['status' => null, 'visibilitas' => 0, 'pesan' => 'Postingan ditampilkan kembali. Riwayat keputusan laporan tidak berubah.'];
    return null;
}

// URL pengumuman mempertahankan kata kunci, kategori, halaman, serta mode editor atau detail.
function adminPengumumanUrl(string $q = '', string $kategori = '', int $halaman = 1, string $mode = '', int $id = 0): string
{
    if (!preg_match('//u', $q) || strlen($q) > 320 || preg_match_all('/./us', $q) > 80)
        $q = '';
    if (!isset(adminFilters('pengumuman')[$kategori]))
        $kategori = '';
    $param = [];
    if ($q !== '')
        $param['q'] = $q;
    if ($kategori !== '')
        $param['status'] = $kategori;
    if ($halaman > 1)
        $param['halaman'] = $halaman;
    if ($mode === 'buat')
        $param['buat'] = 1;
    elseif (in_array($mode, ['detail', 'ubah', 'hapus'], true) && $id > 0)
        $param[$mode] = $id;
    return 'pengumuman.php' . ($param ? '?' . http_build_query($param) : '');
}

// URL masukan mempertahankan kata kunci, status, halaman, dan ID detail selama peninjauan.
function adminMasukanUrl(string $q = '', string $status = '', int $halaman = 1, int $detail = 0): string
{
    if (!preg_match('//u', $q) || strlen($q) > 320 || preg_match_all('/./us', $q) > 80)
        $q = '';
    if (!isset(adminFilters('masukan')[$status]))
        $status = '';
    $param = [];
    if ($q !== '')
        $param['q'] = $q;
    if ($status !== '')
        $param['status'] = $status;
    if ($halaman > 1)
        $param['halaman'] = $halaman;
    if ($detail > 0)
        $param['detail'] = $detail;
    return 'saran-masukan.php' . ($param ? '?' . http_build_query($param) : '');
}
