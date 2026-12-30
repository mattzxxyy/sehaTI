<?php
// Antarmuka Ruang Belajar. Daftar ruang, keanggotaan, diskusi, formulir, dan fragmen sinkronisasi menggunakan fungsi server bersama.
require_once __DIR__ . '/../config/avatar-mahasiswa.php';
require __DIR__ . '/../config/ruang-belajar.php';
// Permintaan fragmen dibatasi; parameter ruang, mode, dan ID menentukan bagian tampilan yang akan dimuat.
if (rbInput('fragmen', $_GET) === 'feed') sehatiWajibBatas($pdo,$idSaya,'ruang-poll',40,60,true);
$roomId = rbId($_GET['ruang'] ?? 0);
$mode = rbInput('mode', $_GET);
$openComment = rbId($_GET['komentar'] ?? 0);
$sebelum = rbId($_GET['sebelum'] ?? 0);
$tujuan = rbId($_GET['tujuan'] ?? 0);

// Tautan komentar atau notifikasi dapat menentukan ID diskusi tujuan meskipun diskusi tersebut sudah lama.
if ($openComment > 0) {
    $tujuan = $openComment;
}

if ($tujuan === 0) {
    $ref = rbInput('ref', $_GET);

    if (preg_match(
        '/^ruang_(?:post|suka)-([0-9]+)(?:-[0-9]+)?$/D',
        $ref,
        $cocok
    )) {
        $tujuan = rbId($cocok[1]);
    }
}
// Pesan hasil tindakan dikonsumsi oleh halaman penuh, bukan oleh polling fragmen.
$flash = null;
if (rbInput('fragmen', $_GET) !== 'feed') {
    $flash = $_SESSION['rb_flash'] ?? null;
    unset($_SESSION['rb_flash']);
}
$room = null;
$rooms = [];
$topics = [];
$members = [];
$error = '';
$isMember = false;
$owner = false;
// Data ruang atau daftar ruang diambil sesuai parameter; isi diskusi hanya diberikan kepada anggota.
if (!$rbSchemaOk)
    $error = 'Ruang Belajar belum dapat dibuka. Coba lagi nanti atau hubungi admin sehaTI.';
else
    try {
        if ($roomId) {
            $room = rbRoom($roomId);
            if (!$room) {
                http_response_code(404);
                $error = 'Ruang belajar tidak ditemukan.';
            } else {
                $isMember = rbMember($room);
                $owner = (int) $room['pembuat_id'] === $idSaya;
                // Keanggotaan memberi akses pengambilan diskusi dan daftar anggota aktif.
                if ($isMember) {
                    $topics = rbTopics($roomId, $sebelum, $tujuan);
                    $members = rbQuery('SELECT m.id,m.nama,m.angkatan FROM anggota_ruang a JOIN mahasiswa m ON m.id=a.mahasiswa_id WHERE a.ruang_id=? AND m.status=\'aktif\' ORDER BY m.nama', [$roomId])->fetchAll(PDO::FETCH_ASSOC);
                }
            }
        } else {
            $tab = rbInput('tab', $_GET) === 'ikut' ? 'ikut' : 'semua';
            $params = [$idSaya];
            $where = '1=1';
            if ($tab === 'ikut') {
                $where .= ' AND (r.pembuat_id=? OR EXISTS(SELECT 1 FROM anggota_ruang a WHERE a.ruang_id=r.id AND a.mahasiswa_id=?))';
                array_push($params, $idSaya, $idSaya);
            }
            $rooms = rbQuery("SELECT r.*,m.nama AS pembuat,(SELECT COUNT(*) FROM anggota_ruang a WHERE a.ruang_id=r.id) AS anggota,(SELECT COUNT(*) FROM topik_belajar t WHERE t.ruang_id=r.id) AS diskusi,EXISTS(SELECT 1 FROM anggota_ruang a WHERE a.ruang_id=r.id AND a.mahasiswa_id=?) AS ikut FROM ruang_komunitas r LEFT JOIN mahasiswa m ON m.id=r.pembuat_id WHERE $where ORDER BY r.id DESC", $params)->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Throwable $e) {
        error_log('sehaTI RB view: ' . $e->getMessage());
        $error = 'Ruang Belajar belum dapat dimuat. Coba lagi nanti.';
    }
// Memetakan nama ikon Ruang Belajar ke simbol SVG yang tersedia.
function rbIcon(string $name): string
{
    $paths = [
        'back' => '<path d="m12 19-7-7 7-7M5 12h14"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'people' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/><circle cx="9" cy="7" r="4"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'chat' => '<path d="M21 11.5a8.4 8.4 0 0 1-9 8.5 10 10 0 0 1-4-.8L3 21l1.6-4.7A8 8 0 0 1 3 11.5 9 9 0 0 1 21 11.5Z"/>',
        'heart' => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0l-1 1-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8Z"/>',
        'book' => '<path d="M12 5v16M3 4h5a4 4 0 0 1 4 2 4 4 0 0 1 4-2h5v15h-5a4 4 0 0 0-4 2 4 4 0 0 0-4-2H3Z"/>',
        'edit' => '<path d="m14 5 5 5M4 20l4-1L21 6l-3-3L5 16Z"/>',
        'dots' => '<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
        'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>'
    ];
    return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . ($paths[$name] ?? $paths['book']) . '</svg>';
}
// Menyajikan jadwal mulai dan selesai; jadwal teks lama tetap digunakan jika waktu terstruktur belum ada.
function rbSchedule(array $r): string
{
    if (!$r['mulai_pada'])
        return $r['jadwal'] ?: 'Jadwal belum ditentukan';
    return rbTanggal($r['mulai_pada']) . ' – ' . rbTanggal($r['selesai_pada']);
}
// Menentukan label waktu ruang berdasarkan jadwal yang tersimpan.
function rbStatus(array $r): string
{
    if (!$r['mulai_pada'] || !$r['selesai_pada'])
        return 'Jadwal lama';
    $now = time();
    return $now < strtotime($r['mulai_pada']) ? 'Terjadwal' : ($now < strtotime($r['selesai_pada']) ? 'Berlangsung' : 'Selesai');
}
// Menyusun pilihan kategori pada formulir dan menandai nilai yang sedang dipilih.
function rbOptions(array $values, string $selected): void
{
    foreach ($values as $v)
        echo '<option value="' . rbE($v) . '"' . ($selected === $v ? ' selected' : '') . '>' . sehati_h($v) . '</option>';
}
// Menyusun formulir pembuatan atau perubahan ruang sesuai data yang diberikan.
function rbRoomForm(?array $r): void
{
    $id = (int) ($r['id'] ?? 0);
    $now = new DateTimeImmutable();
    $start = $r['mulai_pada'] ?? $now->format('Y-m-d H:i:s');
    $end = $r['selesai_pada'] ?? $now->modify('+1 hour')->format('Y-m-d H:i:s'); ?>
    <section class="rb-card rb-form-card">
        <h2><?= $id ? sehati_t('Ubah ruang belajar') : sehati_t('Buat ruang belajar') ?></h2>
        <p class="rb-muted"><?= sehati_h('Isi informasi ruang dan jadwal pertemuan dalam WIB. Nama pembuat diambil dari akunmu.') ?></p>
        <form method="post" action="ruang-belajar.php" class="rb-form" data-schedule>
            <?= rbHidden($id ? 'edit_ruang' : 'buat_ruang', $id) ?>
            <label><?= sehati_h('Nama ruang / mata kuliah') ?><input name="nama" maxlength="80" required value="<?= rbE($r['nama'] ?? '') ?>"
                    placeholder="<?= sehati_h('Contoh: Pemrograman Dasar') ?>"></label>
            <label><?= sehati_h('Kategori') ?><select name="kategori"
                    required><?php rbOptions(RB_KATEGORI, $r['kategori'] ?? 'Teknologi'); ?></select></label>
            <label><?= sehati_h('Deskripsi') ?><textarea name="deskripsi" maxlength="240" rows="3" required
                    placeholder="<?= sehati_h('Apa yang akan dipelajari?') ?>"><?= rbE($r['deskripsi'] ?? '') ?></textarea></label>
            <div class="rb-date-grid"><label><?= sehati_h('Mulai (WIB)') ?><input type="datetime-local" name="mulai" required
                        <?= !$id ? 'min="' . date('Y-m-d') . 'T00:00"' : '' ?>
                        value="<?= rbE(date('Y-m-d\TH:i', strtotime($start))) ?>"></label><label><?= sehati_h('Selesai (WIB)') ?><input
                        type="datetime-local" name="selesai" required
                        value="<?= rbE(date('Y-m-d\TH:i', strtotime($end))) ?>"></label></div>
            <small class="rb-muted" data-duration></small>
            <div class="rb-form-actions"><a class="rb-btn rb-outline" href="<?= rbE(rbUrl($id)) ?>"><?= sehati_h('Batal') ?></a><button
                    class="rb-btn rb-primary" type="submit"><?= $id ? sehati_t('Simpan perubahan') : sehati_t('Buat ruang') ?></button></div>
        </form>
    </section><?php }
// Menyusun editor diskusi untuk mode publikasi atau perubahan postingan.
function rbTopicForm(int $room, ?array $t = null): void
{ ?>
    <form method="post" action="ruang-belajar.php" class="rb-form" data-draft>
        <?= rbHidden($t ? 'edit_topik' : 'buat_topik', $room, (int) ($t['id'] ?? 0)) ?>
        <label><?= sehati_h('Kategori') ?><select
                name="kategori"><?php rbOptions(RB_DISKUSI, $t['kategori'] ?? 'Diskusi Materi'); ?></select></label>
        <label><?= sehati_h('Judul') ?><input name="judul" maxlength="80" required placeholder="<?= sehati_h('Apa yang ingin kamu diskusikan?') ?>"
                value="<?= rbE($t['judul'] ?? '') ?>"></label>
        <label><?= sehati_h('Isi diskusi') ?><textarea name="isi" maxlength="5000" rows="3" required
                placeholder="<?= sehati_h('Tulis pertanyaan atau bagikan materi...') ?>"><?= rbE($t['isi'] ?? '') ?></textarea></label>
        <div class="rb-form-actions"><button class="rb-btn rb-primary"
                type="submit"><?= $t ? sehati_t('Simpan perubahan') : sehati_t('Terbitkan') ?></button></div>
    </form><?php }
// Merender setiap diskusi, informasi penulis, reaksi, menu tindakan, dan panel komentar sesuai hak akses.
function rbFeed(array $topics, int $roomId, bool $owner): void
{
    global $idSaya, $openComment, $akun;
    if (!$topics) { ?>
        <div class="rb-empty"><?= rbIcon('chat') ?><strong><?= sehati_h('Belum ada diskusi yang ditampilkan.') ?></strong>
            <p><?= sehati_h('Mulai diskusi pertama di ruang ini.') ?></p>
        </div><?php return;
    }
    foreach ($topics as $t) {
        $tid = (int) $t['id'];
        $mine = (int) $t['mahasiswa_id'] === $idSaya; ?>
        <article class="rb-post" id="topik-<?= $tid ?>">
            <div class="rb-post-head"><?= sehatiAvatar((int) $t['mahasiswa_id'], (string) $t['nama'], 'rb-avatar') ?>
                <div class="rb-author"><strong><?= rbE($t['nama']) ?></strong><small>TI <?= rbE($t['angkatan']) ?> ·
                        <?= rbE(rbTanggal($t['dibuat_pada'])) ?></small></div><span
                    class="rb-category"><?= rbE(sehati_t($t['kategori'])) ?></span>
                <?php if ($mine || $owner): ?>
                    <details class="rb-menu">
                        <summary aria-label="<?= sehati_h('Opsi diskusi') ?>"><?= rbIcon('dots') ?></summary>
                        <div class="rb-menu-content"><?php if ($mine): ?><a
                                    href="<?= rbE(rbUrl($roomId, ['mode' => 'edit_topik', 'topik' => $tid])) ?>"><?= sehati_h('Ubah diskusi') ?></a><?php endif; ?>
                            <form method="post" action="ruang-belajar.php"
                                data-confirm="<?= sehati_h('Hapus diskusi ini beserta komentar dan tanda suka?') ?>">
                                <?= rbHidden('hapus_topik', $roomId, $tid) ?><button class="rb-danger" type="submit"><?= sehati_h('Hapus diskusi') ?></button></form>
                        </div>
                    </details><?php endif; ?>
            </div>
            <h3><?= rbE($t['judul']) ?></h3>
            <p class="rb-post-body"><?= rbE($t['isi']) ?></p>
            <footer class="rb-post-actions">
                <form method="post" action="ruang-belajar.php" data-reaction><?= rbHidden('suka', $roomId, $tid) ?><button
                        class="rb-action <?= $t['disukai'] ? 'rb-liked' : '' ?>" aria-pressed="<?= $t['disukai'] ? 'true' : 'false' ?>"
                        aria-label="<?= $t['disukai'] ? 'Batalkan suka' : 'Sukai diskusi' ?>" type="submit"><?= rbIcon('heart') ?>
                        <?= sehati_h('Suka') ?> <span class="rb-action-count" data-like-count><?= (int) $t['jumlah_suka'] ?></span></button></form>
                <details class="rb-comments" id="komentar-<?= $tid ?>" <?= $openComment === $tid ? 'open' : '' ?>>
                    <summary class="rb-action"><?= rbIcon('chat') ?> <?= sehati_h('Komentar') ?> <span
                            class="rb-action-count"><?= (int) $t['jumlah_komentar'] ?></span></summary>
                    <div class="rb-comment-panel">
                        <div class="rb-comment-list">
                            <?php if (!(int) $t['jumlah_komentar']): ?>
                                <p class="rb-comment-empty"><?= sehati_h('Belum ada komentar.') ?></p><?php endif; ?>
                            <?php foreach (rbComments($tid) as $c): ?>
                                <div class="rb-comment sh-komentar">
                                    <?= sehatiAvatar((int) $c['mahasiswa_id'], (string) $c['nama'], 'sh-avatar-komentar') ?>
                                    <div class="sh-komentar-isi">
                                        <div class="sh-komentar-balon"><strong><?= rbE($c['nama']) ?></strong><p><?= rbE($c['isi']) ?></p></div>
                                        <div class="sh-komentar-aksi"><time datetime="<?= rbE(str_replace(' ', 'T', $c['dibuat_pada'])) ?>"><?= rbE(date('d/m/Y · H:i', strtotime($c['dibuat_pada']))) ?></time>
                                        <?php if ($owner || (int) $c['mahasiswa_id'] === $idSaya): ?>
                                            <form method="post" action="ruang-belajar.php" data-confirm="<?= sehati_h('Hapus komentar ini?') ?>">
                                                <?= rbHidden('hapus_komentar', $roomId, $tid) ?><input type="hidden" name="komentar_id" value="<?= (int) $c['id'] ?>"><button class="sh-link sh-hapus" type="submit"><?= sehati_h('Hapus') ?></button>
                                            </form>
                                        <?php endif; ?></div>
                                    </div>
                                </div><?php endforeach; ?>
                        </div>
                        <form method="post" action="ruang-belajar.php" class="sh-form-komentar" data-draft>
                            <?= rbHidden('komentar', $roomId, $tid) ?>
                            <div class="sh-komposer-komentar">
                                <?= sehatiAvatar($idSaya, (string) $akun['nama'], 'sh-avatar-komentar') ?>
                                <textarea name="isi" maxlength="1500" required rows="2" aria-label="<?= sehati_h('Tulis komentar') ?>" placeholder="<?= sehati_h('Tulis komentar...') ?>"></textarea>
                                <button class="sh-kirim" type="submit" aria-label="<?= sehati_h('Kirim komentar') ?>" title="<?= sehati_h('Kirim komentar') ?>"><svg class="ikon-menu" aria-hidden="true"><use href="../assets/ikon/mahasiswa.svg#kirim"></use></svg></button>
                            </div>
                        </form>
                    </div>
                </details>
            </footer>
        </article>
    <?php }
}
// Menampilkan 20 diskusi pertama dari hasil kueri; baris ke-21 menentukan ketersediaan tautan riwayat.
function rbFeedHalaman(
    array $topics,
    int $roomId,
    bool $owner
): void {
    global $sebelum, $tujuan;

    $adaBerikutnya = count($topics) > 20;
    $tampil = array_slice($topics, 0, 20);

    if (!$tampil && ($sebelum > 0 || $tujuan > 0)) {
        echo '<p class="rb-empty">Tidak ada diskusi pada bagian ini.</p>';
    } else {
        rbFeed($tampil, $roomId, $owner);
    }

    if ($sebelum > 0 || $tujuan > 0 || $adaBerikutnya):
        ?>
        <nav class="rb-pagination"
             aria-label="<?= sehati_h('Navigasi diskusi') ?>">

            <?php if ($sebelum > 0 || $tujuan > 0): ?>
                <a class="rb-btn rb-outline"
                   href="<?= rbE(rbUrl($roomId)) ?>">
                    <?= sehati_h('Diskusi terbaru') ?>
                </a>
            <?php endif; ?>

            <?php if ($adaBerikutnya): ?>
                <a class="rb-btn rb-outline"
                   href="<?= rbE(rbUrl($roomId, [
                       'sebelum' => (int) end($tampil)['id']
                   ])) ?>">
                    <?= sehati_h('Lihat diskusi sebelumnya') ?>
                </a>
            <?php endif; ?>

        </nav>
        <?php
    endif;
}

// Fragmen untuk sinkronisasi berkala dan reaksi. Hak akses tetap diperiksa di server.
if (rbInput('fragmen', $_GET) === 'feed') {
    if ($error || !$room || !$isMember)
        rbJson(['ok' => false, 'message' => $error ?: 'Bergabung dengan ruang ini untuk melihat diskusi.'], 403);
    ob_start();
    rbFeedHalaman($topics, $roomId, $owner);
    $html = ob_get_clean();
    rbJson(['ok' => true, 'html' => $html, 'anggota' => (int) $room['anggota'], 'status' => rbStatus($room), 'revision' => hash('sha256', $html)]);
}
?>
<!doctype html>
<html lang="<?= sehati_bahasa() ?>">

<head>
  <script src="../assets/js/umum/bahasa.js?v=1"></script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= rbE($room['nama'] ?? sehati_t('Ruang Belajar')) ?> | sehaTI</title>
    <link rel="icon" type="image/png" href="../assets/gambar/brand_sehaTI.png?v=2">
    <link rel="stylesheet" href="../assets/css/umum/dasar-aplikasi.css?v=final1">
    <link rel="stylesheet" href="../assets/css/umum/tata-letak.css?v=final1">
    <link rel="stylesheet" href="../assets/css/mahasiswa/ruang-belajar.css?v=final2">
    <script src="../assets/js/umum/menu-navigasi.js?v=ui20261124c" defer></script>
    <script src="../assets/js/mahasiswa/ruang-belajar.js?v=bahasa1" defer></script>
  <link rel="stylesheet" href="../assets/css/umum/responsif-mahasiswa.css?v=ui20261124c">
  <link rel="stylesheet" href="../assets/css/mahasiswa/detail-mahasiswa.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

<body class="aplikasi-mahasiswa halaman-ruang-belajar">
    <div class="layout"><?php require __DIR__ . '/../config/pintasan-mahasiswa.php'; ?>
        <main id="konten" class="konten-kolom" tabindex="-1">
            <div class="isi-halaman">
                <div class="rb-wrap" data-now="<?= time() ?>">
                    <header class="rb-head">
                        <div><?php if ($roomId || $mode === 'buat'): ?><a class="rb-back"
                                    href="<?= rbE(rbUrl($mode === 'edit_ruang' || $mode === 'edit_topik' ? $roomId : 0)) ?>"><?= rbIcon('back') ?>
                                    <?= $mode === 'edit_ruang' || $mode === 'edit_topik' ? sehati_t('Kembali ke ruang') : sehati_t('Ruang Belajar') ?></a><?php endif; ?>
                            <h1><?= rbE($room['nama'] ?? sehati_t('Ruang Belajar')) ?></h1>
                            <p><?= $room ? sehati_t('Belajar dan berdiskusi bersama anggota ruang.') : sehati_t('Temukan kelompok belajar dan diskusi bersama mahasiswa TI.') ?>
                            </p>
                        </div><?php if (!$roomId && $mode !== 'buat' && !$error): ?><a class="rb-btn rb-primary"
                                href="ruang-belajar.php?mode=buat"><?= sehati_h('Buat ruang') ?></a><?php endif; ?>
                    </header>
                    <div id="rb-notice" class="rb-notice <?= $flash && !$flash['ok'] ? 'rb-error' : '' ?>" role="status"
                        <?= !$flash ? 'hidden' : '' ?>><?= rbE(sehati_t($flash['msg'] ?? '')) ?></div>
                    <?php if ($error): ?>
                        <div class="rb-notice rb-error" role="alert"><?= rbE(sehati_t($error)) ?></div>
                    <?php elseif ($mode === 'buat' && !$roomId): rbRoomForm(null);
                    elseif ($mode === 'edit_ruang' && $owner): rbRoomForm($room);
                    elseif ($mode === 'edit_topik' && $isMember): $edit = rbQuery('SELECT * FROM topik_belajar WHERE id=? AND ruang_id=? AND mahasiswa_id=?', [rbId($_GET['topik'] ?? 0), $roomId, $idSaya])->fetch(PDO::FETCH_ASSOC);
                        if ($edit): ?>
                            <section class="rb-card rb-form-card">
                                <h2><?= sehati_h('Ubah diskusi') ?></h2><?php rbTopicForm($roomId, $edit); ?>
                            </section><?php else: ?>
                            <p class="rb-notice rb-error"><?= sehati_h('Diskusi tidak tersedia atau bukan milikmu.') ?></p><?php endif;
                    elseif (!$roomId): ?>
                        <nav class="rb-tabs" aria-label="<?= sehati_h('Daftar ruang') ?>"><a href="<?= rbE(rbUrl(0, ['tab' => 'semua'])) ?>"
                                <?= $tab === 'semua' ? 'aria-current="page"' : '' ?>><?= sehati_h('Semua ruang') ?></a><a
                                href="<?= rbE(rbUrl(0, ['tab' => 'ikut'])) ?>" <?= $tab === 'ikut' ? 'aria-current="page"' : '' ?>><?= sehati_h('Ruang saya') ?></a></nav>
                        <div class="rb-list-title">
                            <h2><?= $tab === 'ikut' ? sehati_t('Ruang yang diikuti') : sehati_t('Temukan ruang belajar') ?></h2>
                            <span><?= count($rooms) ?> <?= sehati_h('ruang') ?></span>
                        </div>
                        <?php if (!$rooms): ?>
                            <div class="rb-empty"><?= rbIcon('book') ?><strong><?= sehati_h('Belum ada ruang yang ditampilkan.') ?></strong>
                                <p><?= sehati_h('Buat ruang belajar baru untuk mulai berdiskusi.') ?></p><a href="ruang-belajar.php?mode=buat"
                                    class="rb-btn rb-primary"><?= sehati_h('Buat ruang') ?></a>
                            </div><?php endif; ?>
                        <div class="rb-room-list"><?php foreach ($rooms as $r):
                            $rid = (int) $r['id'];
                            $joined = rbMember($r); ?>
                                <article class="rb-room"><span class="rb-room-icon"><?= rbIcon('book') ?></span>
                                    <div class="rb-room-main">
                                        <div class="rb-room-title"><a
                                                href="<?= rbE(rbUrl($rid)) ?>"><?= rbE($r['nama']) ?></a><span
                                                class="rb-category"><?= rbE(sehati_t($r['kategori'])) ?></span></div>
                                        <p><?= rbE($r['deskripsi']) ?></p>
                                        <div class="rb-meta"><span><?= rbIcon('people') ?>         <?= (int) $r['anggota'] ?>
                                                <?= sehati_h('anggota') ?></span><span><?= rbIcon('chat') ?>         <?= (int) $r['diskusi'] ?>
                                                <?= sehati_h('diskusi') ?></span><span><?= rbE(sehati_t(rbStatus($r))) ?></span></div>
                                        <div class="rb-meta rb-schedule"><?= rbIcon('calendar') ?><span><?= rbE(rbSchedule($r)) ?></span></div>
                                    </div>
                                    <div class="rb-room-actions"><?php if ($joined): ?><a class="rb-btn rb-primary"
                                                href="<?= rbE(rbUrl($rid)) ?>"><?= sehati_bahasa() === 'en' ? 'Open room' : 'Masuk' ?></a><?php else: ?>
                                            <form method="post" action="ruang-belajar.php"><?= rbHidden('gabung', $rid) ?><button
                                                    type="submit" class="rb-btn rb-outline"><?= sehati_h('Gabung') ?></button>
                                            </form><a class="rb-link" href="<?= rbE(rbUrl($rid)) ?>"><?= sehati_h('Lihat ruang') ?></a><?php endif; ?>
                                    </div>
                                </article><?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <section class="rb-card rb-room-info">
                            <div class="rb-room-info-top"><span class="rb-room-icon"><?= rbIcon('book') ?></span>
                                <div><span class="rb-category"><?= rbE(sehati_t($room['kategori'])) ?></span>
                                    <p class="rb-muted"><?= sehati_h('Dibuat oleh') ?> <?= rbE($room['pembuat'] ?? sehati_t('Mahasiswa')) ?></p>
                                </div>
                                <div class="rb-room-actions"><?php if ($owner): ?><a class="rb-btn rb-outline"
                                            href="<?= rbE(rbUrl($roomId, ['mode' => 'edit_ruang'])) ?>"><?= sehati_h('Ubah ruang') ?></a><?php elseif ($isMember): ?>
                                        <form method="post" action="ruang-belajar.php"
                                            data-confirm="<?= sehati_h('Keluar dari ruang belajar ini?') ?>">
                                            <?= rbHidden('keluar', $roomId) ?><button type="submit"
                                                class="rb-btn rb-outline rb-danger"><?= sehati_bahasa() === 'en' ? 'Leave room' : 'Keluar' ?></button></form><?php else: ?>
                                        <form method="post" action="ruang-belajar.php"><?= rbHidden('gabung', $roomId) ?><button
                                                type="submit" class="rb-btn rb-primary"><?= sehati_h('Gabung ruang') ?></button></form><?php endif; ?>
                                </div>
                            </div>
                            <p class="rb-description"><?= rbE($room['deskripsi']) ?></p>
                            <div class="rb-meta"><span><?= rbIcon('people') ?> <span
                                        data-member-count><?= (int) $room['anggota'] ?></span> <?= sehati_h('anggota') ?></span><span
                                    data-room-status><?= rbE(sehati_t(rbStatus($room))) ?></span></div>
                            <div class="rb-meta rb-schedule"><?= rbIcon('calendar') ?><span><?= rbE(rbSchedule($room)) ?></span></div>
                        </section>
                        <?php if (!$isMember): ?>
                            <div class="rb-empty"><?= rbIcon('chat') ?><strong><?= sehati_h('Gabung ruang untuk melihat diskusi.') ?></strong>
                                <p><?= sehati_h('Anggota dapat membuat diskusi, menyukai postingan, dan memberi komentar.') ?></p>
                            </div><?php else: ?>
                            <nav class="rb-tabs" aria-label="<?= sehati_h('Isi ruang') ?>"><a href="<?= rbE(rbUrl($roomId)) ?>"
                                    <?= $mode !== 'anggota' ? 'aria-current="page"' : '' ?>><?= sehati_h('Diskusi') ?></a><a
                                    href="<?= rbE(rbUrl($roomId, ['mode' => 'anggota'])) ?>"
                                    <?= $mode === 'anggota' ? 'aria-current="page"' : '' ?>><?= sehati_h('Anggota') ?> <span
                                        class="rb-tab-count"><?= (int) $room['anggota'] ?></span></a></nav>
                            <?php if ($mode === 'anggota'): ?>
                                <section class="rb-member-list"><?php foreach ($members as $m): ?>
                                        <div class="rb-member"><?= sehatiAvatar((int) $m['id'], (string) $m['nama'], 'rb-avatar') ?>
                                            <div><strong><?= rbE($m['nama']) ?></strong><small><?= sehati_h('Angkatan') ?>
                                                    <?= rbE($m['angkatan']) ?></small></div>
                                            <?php if ((int) $m['id'] === (int) $room['pembuat_id']): ?><span
                                                    class="rb-category"><?= sehati_h('Pembuat') ?></span><?php endif; ?>
                                        </div><?php endforeach; ?>
                                </section>
                            <?php else: ?>
                                <section class="rb-card rb-composer" aria-labelledby="rb-judul-penulis">
                                    <div class="rb-composer-head"><?= sehatiAvatar($idSaya, (string) $akun['nama'], 'rb-avatar') ?>
                                        <div>
                                            <h2 id="rb-judul-penulis"><?= sehati_h('Buat postingan') ?></h2><small><?= rbE($akun['nama']) ?> <?= sehati_h('· Diskusi') ?></small>
                                        </div>
                                    </div><?php rbTopicForm($roomId); ?>
                                </section>
                                <div class="rb-list-title">
                                    <h2><?= sehati_h('Diskusi') ?></h2>
                                </div>
                                <div id="rb-feed" data-feed><?php rbFeedHalaman($topics, $roomId, $owner); ?></div>
                            <?php endif; endif; endif; ?>
                </div>
            </div>
        </main>
    </div>
</body>

</html>