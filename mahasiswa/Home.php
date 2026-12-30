<?php
// Beranda mahasiswa: autentikasi, pengelolaan postingan dan utas, reaksi, komentar, laporan, serta penyajian linimasa.
require_once __DIR__ . '/../config/avatar-mahasiswa.php';
// Sesi mahasiswa dimulai sebelum identitas dan hak akses diperiksa.
require_once __DIR__ . '/../config/session.php';
sehati_mulai_session('mahasiswa');

// Halaman hanya dapat dibuka oleh mahasiswa yang telah masuk.
sehati_perlu_login('mahasiswa', '../akun/login.php');

// Logout mahasiswa: hanya POST dengan token CSRF, dan session/cookie dihapus.
if (
  ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
  && ($_POST['aksi'] ?? null) === 'keluar'
) {
  $tokenKeluar = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
  if (!hash_equals(sehati_token_keluar(), $tokenKeluar)) {
    http_response_code(403);
    exit('Belum berhasil keluar. Muat ulang halaman, lalu coba lagi.');
  }
  sehati_keluar('../akun/login.php');
}


// Koneksi PDO menyediakan akses ke data akun, postingan, reaksi, dan komentar.
require __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/fungsi-batas.php';

// Status dan identitas akun dibaca ulang agar perubahan dari admin berlaku pada permintaan berikutnya.
$cekAkun = $pdo->prepare(
  'SELECT nama, angkatan, status, wajib_ganti_sandi
     FROM mahasiswa
     WHERE id = :id
     LIMIT 1'
);

$cekAkun->execute([
  'id' => $_SESSION['mahasiswa_id']
]);

$akun = $cekAkun->fetch();

// Akun yang tidak aktif atau tidak ditemukan diarahkan kembali ke halaman masuk.
if (!$akun || $akun['status'] !== 'aktif') {
  unset(
    $_SESSION['mahasiswa_id'],
    $_SESSION['nim'],
    $_SESSION['nama'],
    $_SESSION['wajib_ganti_sandi']
  );

  header('Location: ../akun/login.php');
  exit;
}

// Penanda wajib ganti sandi mengarahkan mahasiswa ke alur penggantian sebelum mengakses linimasa.
if ((int) $akun['wajib_ganti_sandi'] === 1) {
  header('Location: ../akun/ganti_kata_sandi.php');
  exit;
}
// Token CSRF dibuat sekali per sesi untuk seluruh perubahan data pada Beranda.
if (empty($_SESSION['csrf_postingan'])) {
  $_SESSION['csrf_postingan'] = bin2hex(random_bytes(32));
}

$pesanPostingan = $_SESSION['pesan_postingan'] ?? '';
unset($_SESSION['pesan_postingan']);

// Pesan khusus komentar ditampilkan pada postingan yang bersangkutan.
$pesanKomentar = $_SESSION['pesan_komentar'] ?? null;
unset($_SESSION['pesan_komentar']);
$pesanLaporan = $_SESSION['pesan_laporan'] ?? null;
unset($_SESSION['pesan_laporan']);

$jenisPesan = 'success';
$bukaPenulis = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['buat'] ?? '') === '1';
$isiPostingan = '';
$kategoriDipilih = 'Cerita';
$alasanValid = [
  'Spam atau promosi',
  'Perundungan',
  'Ujaran kebencian',
  'Informasi menyesatkan',
  'Konten tidak pantas'
];
$kategoriValid = ['Cerita', 'Diskusi', 'Pertanyaan'];
// Memilih kelompok dan batas aktivitas berdasarkan aksi Beranda sebelum perubahan data diproses.
function sehatiBatasBeranda(PDO $pdo, int $id, string $aksi): bool
{
  $grup = match ($aksi) {
    'buat_postingan', 'lanjutkan_utas' => ['postingan', 8, 60],
    'tambah_komentar' => ['komentar', 20, 60],
    'suka_postingan', 'batal_suka' => ['reaksi', 60, 60],
    'laporkan_postingan' => ['laporan', 8, 600],
    default => ['ubah-konten', 30, 60]
  };
  try {
    return sehatiBatasAkun($pdo, $id, 'beranda-' . $grup[0], $grup[1], $grup[2]);
  } catch (Throwable $e) {
    error_log('sehaTI batas beranda: ' . get_class($e));
    return false;
  }
}

// Halaman utas menggunakan Home.php yang sama, tanpa menambah file baru.
// Contoh: Home.php?utas=7 menampilkan postingan #7 dan semua lanjutannya.
$utasId = filter_var(
  $_GET['utas'] ?? null,
  FILTER_VALIDATE_INT,
  ['options' => ['min_range' => 1]]
);
$utasId = $utasId === false ? null : $utasId;
$alamatFeed = $utasId !== null ? 'Home.php?utas=' . $utasId : 'Home.php';

// Semua aksi perubahan data masuk melalui POST dan diperiksa token serta batas aktivitas sebelum diproses.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  $aksi = is_string($_POST['aksi'] ?? null)
    ? $_POST['aksi'] : '';
  $token = is_string($_POST['csrf_token'] ?? null)
    ? $_POST['csrf_token'] : '';

  // Jika kiriman gagal, tampilkan kembali kartu beserta draf yang tadi diketik.
  $bukaPenulis = $aksi === 'buat_postingan';
  if ($bukaPenulis) {
    $isiPostingan = is_string($_POST['isi'] ?? null)
      ? trim($_POST['isi']) : '';
    $kategoriDipilih = is_string($_POST['kategori'] ?? null)
      ? $_POST['kategori'] : '';
  }

  if (!hash_equals($_SESSION['csrf_postingan'], $token)) {
    http_response_code(403);
    $pesanPostingan = 'Muat ulang halaman, lalu coba lagi.';
    $jenisPesan = 'danger';
  } elseif (!sehatiBatasBeranda($pdo, (int) $_SESSION['mahasiswa_id'], $aksi)) {
    $pesanPostingan = 'Terlalu banyak aktivitas atau layanan sementara tidak tersedia. Coba lagi nanti.';
    $jenisPesan = 'danger';
  } elseif ($aksi === 'buat_postingan') {
    $panjangIsi = preg_match_all('/./us', $isiPostingan);

    // Kategori dan isi postingan divalidasi sebelum INSERT; pengalihan sukses mengarah ke postingan baru.
    if (
      !in_array($kategoriDipilih, $kategoriValid, true) ||
      $isiPostingan === '' ||
      $panjangIsi === false || $panjangIsi > 1000
    ) {
      $pesanPostingan = 'Tulis isi postingan (maksimal 1.000 karakter) dan pilih kategori.';
      $jenisPesan = 'danger';
    } else {
      try {
        $simpan = $pdo->prepare(
          'INSERT INTO postingan (mahasiswa_id, kategori, isi)
           VALUES (:mahasiswa_id, :kategori, :isi)'
        );
        $simpan->execute([
          'mahasiswa_id' => (int) $_SESSION['mahasiswa_id'],
          'kategori' => $kategoriDipilih,
          'isi' => $isiPostingan
        ]);

        $_SESSION['pesan_postingan'] = 'Postingan berhasil diterbitkan.';
        header('Location: Home.php#postingan-' . (int) $pdo->lastInsertId(), true, 303);
        exit;
      } catch (PDOException $e) {
        error_log($e->getMessage());
        $pesanPostingan = 'Postingan belum berhasil dikirim. Coba lagi nanti.';
        $jenisPesan = 'danger';
      }
    }
  } elseif ($aksi === 'lanjutkan_utas') {
    $idAkar = filter_var(
      $_POST['induk_id'] ?? null,
      FILTER_VALIDATE_INT,
      ['options' => ['min_range' => 1]]
    );
    $isiUtas = is_string($_POST['isi'] ?? null) ? trim($_POST['isi']) : '';
    $panjangUtas = function_exists('mb_strlen')
      ? mb_strlen($isiUtas, 'UTF-8')
      : preg_match_all('/./us', $isiUtas);

    // Lanjutan utas harus merujuk postingan awal dan memiliki isi yang memenuhi batas karakter.
    if (!$idAkar || $isiUtas === '' || $panjangUtas === false || $panjangUtas > 1000) {
      $pesanPostingan = 'Lanjutan utas harus berisi 1–1000 karakter.';
      $jenisPesan = 'danger';
    } else {
      try {
        // Postingan yang dilanjutkan harus postingan AWAL milik akun login.
        // Tidak boleh membuat utas dengan mengaku sebagai penulis orang lain.
        $pdo->beginTransaction();
        $cekAwal = $pdo->prepare(
          'SELECT kategori FROM postingan
           WHERE id = :id AND mahasiswa_id = :mahasiswa_id
             AND induk_id IS NULL AND disembunyikan = 0 LIMIT 1 FOR UPDATE'
        );
        $cekAwal->execute([
          'id' => $idAkar,
          'mahasiswa_id' => (int) $_SESSION['mahasiswa_id']
        ]);
        $kategoriAkar = $cekAwal->fetchColumn();

        if ($kategoriAkar === false) {
          $pdo->rollBack();
          $pesanPostingan = 'Kamu hanya boleh melanjutkan utas milikmu sendiri.';
          $jenisPesan = 'danger';
        } else {
          // Seluruh lanjutan menunjuk ke ID postingan awal (satu tingkat).
          $simpanUtas = $pdo->prepare(
            'INSERT INTO postingan (mahasiswa_id, kategori, isi, induk_id)
             VALUES (:mahasiswa_id, :kategori, :isi, :induk_id)'
          );
          $simpanUtas->execute([
            'mahasiswa_id' => (int) $_SESSION['mahasiswa_id'],
            'kategori' => $kategoriAkar,
            'isi' => $isiUtas,
            'induk_id' => $idAkar
          ]);
          $idLanjutan = (int) $pdo->lastInsertId();
          $pdo->commit();

          $_SESSION['pesan_postingan'] = 'Lanjutan utas berhasil diterbitkan.';
          header('Location: Home.php?utas=' . $idAkar . '#postingan-' . $idLanjutan, true, 303);
          exit;
        }
      } catch (PDOException $e) {
        if ($pdo->inTransaction())
          $pdo->rollBack();
        error_log($e->getMessage());
        $pesanPostingan = 'Lanjutan utas belum berhasil dikirim. Coba lagi nanti.';
        $jenisPesan = 'danger';
      }
    }
  } elseif ($aksi === 'edit_postingan') {
    $idPostingan = filter_var(
      $_POST['id'] ?? null,
      FILTER_VALIDATE_INT,
      ['options' => ['min_range' => 1]]
    );
    $isiBaru = is_string($_POST['isi'] ?? null)
      ? trim($_POST['isi']) : '';
    $kategoriBaru = is_string($_POST['kategori'] ?? null)
      ? $_POST['kategori'] : '';

    $panjangIsi = preg_match_all('/./us', $isiBaru);

    // Perubahan postingan memeriksa kategori, isi, dan kepemilikan sebelum UPDATE.
    if (
      !$idPostingan ||
      !in_array($kategoriBaru, $kategoriValid, true) ||
      $isiBaru === '' ||
      $panjangIsi === false || $panjangIsi > 1000
    ) {
      $pesanPostingan = 'Isi postingan dan pilih kategori sebelum menyimpan perubahan.';
      $jenisPesan = 'danger';
    } else {
      try {
        $ubah = $pdo->prepare(
          'UPDATE postingan
           SET kategori = :kategori, isi = :isi
           WHERE id = :id AND mahasiswa_id = :mahasiswa_id AND disembunyikan = 0'
        );
        $ubah->execute([
          'kategori' => $kategoriBaru,
          'isi' => $isiBaru,
          'id' => $idPostingan,
          'mahasiswa_id' => (int) $_SESSION['mahasiswa_id']
        ]);

        $_SESSION['pesan_postingan'] = $ubah->rowCount() > 0
          ? 'Postingan berhasil diperbarui.'
          : 'Tidak ada perubahan atau postingan tidak ditemukan.';
        header('Location: ' . $alamatFeed . '#postingan-' . (int) $idPostingan, true, 303);
        exit;
      } catch (PDOException $e) {
        error_log($e->getMessage());
        $pesanPostingan = 'Perubahan postingan belum tersimpan. Coba lagi nanti.';
        $jenisPesan = 'danger';
      }
    }
  } elseif ($aksi === 'suka_postingan' || $aksi === 'batal_suka') {
    $idPostingan = filter_var(
      $_POST['id'] ?? null,
      FILTER_VALIDATE_INT,
      ['options' => ['min_range' => 1]]
    );

    // ID postingan yang valid menjadi syarat untuk menambah atau membatalkan reaksi.
    if (!$idPostingan) {
      $pesanPostingan = 'Postingan tidak tersedia.';
      $jenisPesan = 'danger';
    } else {
      try {
        if ($aksi === 'suka_postingan') {
          // Hanya postingan mahasiswa aktif yang boleh disukai.
          // Kunci UNIQUE mencegah satu akun menyukai postingan dua kali.
          $suka = $pdo->prepare(
            "INSERT INTO suka_postingan (postingan_id, mahasiswa_id)
             SELECT p.id, :mahasiswa_id
             FROM postingan p
             INNER JOIN mahasiswa m ON m.id = p.mahasiswa_id
             WHERE p.id = :postingan_id AND m.status = 'aktif'
               AND p.disembunyikan = 0
               AND (p.induk_id IS NULL OR EXISTS (
                 SELECT 1 FROM postingan akar
                 WHERE akar.id = p.induk_id AND akar.disembunyikan = 0
                         AND EXISTS (SELECT 1 FROM mahasiswa ma WHERE ma.id=akar.mahasiswa_id AND ma.status='aktif')
               ))
             ON DUPLICATE KEY UPDATE id = suka_postingan.id"
          );
          $suka->execute([
            'mahasiswa_id' => (int) $_SESSION['mahasiswa_id'],
            'postingan_id' => $idPostingan
          ]);
        } else {
          // Mahasiswa hanya boleh membatalkan like miliknya sendiri.
          $batalSuka = $pdo->prepare(
            'DELETE FROM suka_postingan
             WHERE postingan_id = :postingan_id
               AND mahasiswa_id = :mahasiswa_id'
          );
          $batalSuka->execute([
            'postingan_id' => $idPostingan,
            'mahasiswa_id' => (int) $_SESSION['mahasiswa_id']
          ]);
        }

        // Setelah POST, kembali ke kartu yang sama agar tidak terkirim ulang saat refresh.
        header('Location: ' . $alamatFeed . '#postingan-' . $idPostingan, true, 303);
        exit;
      } catch (PDOException $e) {
        error_log($e->getMessage());
        $pesanPostingan = 'Suka belum berhasil diperbarui. Coba lagi nanti.';
        $jenisPesan = 'danger';
      }
    }
  } elseif ($aksi === 'tambah_komentar' || $aksi === 'hapus_komentar') {
    // Satu file Home.php menangani seluruh aksi komentar melalui POST.
    $idPostingan = filter_var(
      $_POST['postingan_id'] ?? null,
      FILTER_VALIDATE_INT,
      ['options' => ['min_range' => 1]]
    );
    $idMahasiswa = (int) $_SESSION['mahasiswa_id'];

    if (!$idPostingan) {
      $pesanPostingan = 'Postingan tidak tersedia.';
      $jenisPesan = 'danger';
    } else {
      $berhasil = false;
      $pesan = '';

      try {
        if ($aksi === 'tambah_komentar') {
          $isiKomentar = is_string($_POST['isi_komentar'] ?? null)
            ? trim($_POST['isi_komentar']) : '';
          $indukMasukan = $_POST['induk_id'] ?? '';
          $idInduk = null;
          $indukValid = $indukMasukan === '' || $indukMasukan === null;

          if (!$indukValid) {
            $idInduk = filter_var(
              $indukMasukan,
              FILTER_VALIDATE_INT,
              ['options' => ['min_range' => 1]]
            );
            $indukValid = $idInduk !== false;
          }

          // Hitung karakter UTF-8, termasuk baris baru, meski mbstring tidak aktif.
          $panjangKomentar = function_exists('mb_strlen')
            ? mb_strlen($isiKomentar, 'UTF-8')
            : preg_match_all('/./us', $isiKomentar);

          if (
            !$indukValid || $isiKomentar === '' ||
            $panjangKomentar === false || $panjangKomentar > 500
          ) {
            $pesan = 'Komentar harus berisi 1–500 karakter.';
          } else {
            // Postingan tujuan diperiksa bersama status penulis dan visibilitas sebelum komentar disimpan.
            $cekPostingan = $pdo->prepare(
              "SELECT p.id FROM postingan p
               JOIN mahasiswa m ON m.id = p.mahasiswa_id
               WHERE p.id = :id AND m.status = 'aktif'
                 AND p.disembunyikan = 0
                 AND (p.induk_id IS NULL OR EXISTS (
                    SELECT 1 FROM postingan akar
                    WHERE akar.id = p.induk_id AND akar.disembunyikan = 0
                         AND EXISTS (SELECT 1 FROM mahasiswa ma WHERE ma.id=akar.mahasiswa_id AND ma.status='aktif')
                 )) LIMIT 1"
            );
            $cekPostingan->execute(['id' => $idPostingan]);

            if (!$cekPostingan->fetchColumn()) {
              $pesan = 'Postingan sudah tidak tersedia.';
            } else {
              if ($idInduk !== null) {
                // Balasan harus mengarah ke komentar utama pada postingan yang sama.
                $cekInduk = $pdo->prepare(
                  'SELECT id FROM komentar
                   WHERE id = :induk_id AND postingan_id = :postingan_id
                     AND induk_id IS NULL LIMIT 1'
                );
                $cekInduk->execute([
                  'induk_id' => $idInduk,
                  'postingan_id' => $idPostingan
                ]);
                if (!$cekInduk->fetchColumn()) {
                  $pesan = 'Komentar yang ingin dibalas tidak ditemukan.';
                }
              }

              if ($pesan === '') {
                $simpanKomentar = $pdo->prepare(
                  'INSERT INTO komentar (postingan_id, mahasiswa_id, induk_id, isi)
                   VALUES (:postingan_id, :mahasiswa_id, :induk_id, :isi)'
                );
                $simpanKomentar->execute([
                  'postingan_id' => $idPostingan,
                  'mahasiswa_id' => $idMahasiswa,
                  'induk_id' => $idInduk,
                  'isi' => $isiKomentar
                ]);
                $pesan = $idInduk === null
                  ? 'Komentar berhasil dikirim.'
                  : 'Balasan berhasil dikirim.';
                $berhasil = true;
              }
            }
          }
        } else {
          $idKomentar = filter_var(
            $_POST['komentar_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
          );

          if (!$idKomentar) {
            $pesan = 'Komentar tidak tersedia.';
          } else {
            // Hanya pemilik komentar yang dapat menghapus komentar.
            $hapusKomentar = $pdo->prepare(
              'DELETE FROM komentar
               WHERE id = :id AND postingan_id = :postingan_id
                 AND mahasiswa_id = :mahasiswa_id'
            );
            $hapusKomentar->execute([
              'id' => $idKomentar,
              'postingan_id' => $idPostingan,
              'mahasiswa_id' => $idMahasiswa
            ]);
            $berhasil = $hapusKomentar->rowCount() > 0;
            $pesan = $berhasil
              ? 'Komentar berhasil dihapus.'
              : 'Komentar tidak ditemukan atau bukan milikmu.';
          }
        }
      } catch (PDOException $e) {
        error_log($e->getMessage());
        $pesan = 'Komentar belum berhasil diproses. Coba lagi nanti.';
      }

      // Redirect mencegah komentar terkirim ulang saat halaman dimuat ulang.
      $_SESSION['pesan_komentar'] = [
        'postingan_id' => $idPostingan,
        'pesan' => $pesan,
        'jenis' => $berhasil ? 'success' : 'danger'
      ];
      header('Location: ' . $alamatFeed . '#komentar-' . $idPostingan, true, 303);
      exit;
    }
  } elseif ($aksi === 'laporkan_postingan') {
    $idPostingan = filter_var(
      $_POST['id'] ?? null,
      FILTER_VALIDATE_INT,
      ['options' => ['min_range' => 1]]
    );
    $alasan = is_string($_POST['alasan'] ?? null) ? trim($_POST['alasan']) : '';


    // Laporan hanya menerima alasan dalam daftar yang tersedia; pasangan postingan dan pelapor bersifat unik.
    if (!$idPostingan || !in_array($alasan, $alasanValid, true)) {
      $pesanLaporan = [
        'postingan_id' => (int) ($idPostingan ?: 0),
        'pesan' => 'Pilih alasan laporan yang tersedia.',
        'jenis' => 'danger'
      ];
    } else {
      try {
        // Hanya postingan mahasiswa aktif, milik akun lain, dan masih terlihat.
        $lapor = $pdo->prepare(
          "INSERT INTO laporan_konten (postingan_id, pelapor_id, alasan, status)
           SELECT p.id, :pelapor_id, :alasan, 'menunggu'
           FROM postingan p
           JOIN mahasiswa m ON m.id = p.mahasiswa_id
           WHERE p.id = :postingan_id
             AND p.mahasiswa_id <> :akun_sendiri
             AND m.status = 'aktif'
             AND p.disembunyikan = 0
             AND (p.induk_id IS NULL OR EXISTS (
               SELECT 1 FROM postingan akar
               WHERE akar.id = p.induk_id AND akar.disembunyikan = 0
                         AND EXISTS (SELECT 1 FROM mahasiswa ma WHERE ma.id=akar.mahasiswa_id AND ma.status='aktif')
             ))
           ON DUPLICATE KEY UPDATE id = laporan_konten.id"
        );
        $lapor->execute([
          'pelapor_id' => (int) $_SESSION['mahasiswa_id'],
          'alasan' => $alasan,
          'postingan_id' => $idPostingan,
          'akun_sendiri' => (int) $_SESSION['mahasiswa_id']
        ]);
        $_SESSION['pesan_laporan'] = [
          'postingan_id' => $idPostingan,
          'pesan' => $lapor->rowCount() > 0
            ? 'Laporan berhasil dikirim dan dapat ditinjau admin.'
            : 'Laporan tidak dikirim. Mungkin sudah pernah dilaporkan, postingan tidak tersedia, atau bukan postingan orang lain.',
          'jenis' => $lapor->rowCount() > 0 ? 'success' : 'warning'
        ];
      } catch (PDOException $e) {
        error_log('sehaTI laporan postingan: ' . $e->getMessage());
        $_SESSION['pesan_laporan'] = [
          'postingan_id' => $idPostingan,
          'pesan' => 'Laporan belum berhasil dikirim. Coba lagi nanti.',
          'jenis' => 'danger'
        ];
      }
      header('Location: ' . $alamatFeed . '#postingan-' . $idPostingan, true, 303);
      exit;
    }
  } elseif ($aksi === 'hapus_postingan') {
    $idPostingan = filter_var(
      $_POST['id'] ?? null,
      FILTER_VALIDATE_INT,
      ['options' => ['min_range' => 1]]
    );

    // Penghapusan memeriksa ID, kepemilikan, dan visibilitas sebelum mengubah data dalam transaksi.
    if (!$idPostingan) {
      $pesanPostingan = 'Postingan tidak tersedia.';
      $jenisPesan = 'danger';
    } else {
      try {
        $pdo->beginTransaction();
        $cekMilik = $pdo->prepare(
          'SELECT induk_id FROM postingan
           WHERE id = :id AND mahasiswa_id = :mahasiswa_id
           LIMIT 1 FOR UPDATE'
        );
        $cekMilik->execute([
          'id' => $idPostingan,
          'mahasiswa_id' => (int) $_SESSION['mahasiswa_id']
        ]);
        $milik = $cekMilik->fetch();

        if ($milik !== false && $milik['induk_id'] === null) {
          // Jika postingan awal dihapus, semua lanjutannya juga dihapus.
          // Like dan komentar ikut dibersihkan oleh ON DELETE CASCADE
          // pada tabel suka_postingan dan komentar.
          $hapusLanjutan = $pdo->prepare(
            'DELETE FROM postingan
             WHERE induk_id = :induk_id AND mahasiswa_id = :mahasiswa_id'
          );
          $hapusLanjutan->execute([
            'induk_id' => $idPostingan,
            'mahasiswa_id' => (int) $_SESSION['mahasiswa_id']
          ]);
        }

        $hapus = $pdo->prepare(
          'DELETE FROM postingan
           WHERE id = :id AND mahasiswa_id = :mahasiswa_id'
        );
        $hapus->execute([
          'id' => $idPostingan,
          'mahasiswa_id' => (int) $_SESSION['mahasiswa_id']
        ]);
        $pdo->commit();

        $_SESSION['pesan_postingan'] = $hapus->rowCount() > 0
          ? 'Postingan berhasil dihapus.'
          : 'Postingan tidak ditemukan atau bukan milikmu.';
        $kembaliHapus = $milik && $milik['induk_id'] !== null && $utasId === (int) $milik['induk_id']
          ? $alamatFeed . '#postingan-' . $utasId : 'Home.php';
        header('Location: ' . $kembaliHapus, true, 303);
        exit;
      } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
          $pdo->rollBack();
        }
        error_log($e->getMessage());
        $pesanPostingan = 'Gagal menghapus postingan.';
        $jenisPesan = 'danger';
      }
    }
  } else {
    http_response_code(400);
    $pesanPostingan = 'Tindakan ini tidak dapat dilakukan.';
    $jenisPesan = 'danger';
  }
}

// Linimasa: 50 postingan terbaru. Halaman ?utas=ID menampilkan seluruh rangkaian.
$sqlPostingan = "SELECT p.id, p.mahasiswa_id, p.induk_id, p.kategori, p.isi, p.dibuat_pada,
          m.nama, m.angkatan, m.kom,
          (SELECT COUNT(*) FROM postingan l WHERE l.induk_id =
             COALESCE(p.induk_id, p.id) AND l.disembunyikan = 0) AS jumlah_lanjutan,
          (SELECT COUNT(*)
             FROM suka_postingan s
            WHERE s.postingan_id = p.id) AS jumlah_suka,
          (SELECT COUNT(*)
             FROM suka_postingan ss
            WHERE ss.postingan_id = p.id
              AND ss.mahasiswa_id = :mahasiswa_id) AS sudah_suka,
          (SELECT COUNT(*) FROM komentar k
           JOIN mahasiswa mk ON mk.id = k.mahasiswa_id
           WHERE k.postingan_id = p.id AND mk.status = 'aktif') AS jumlah_komentar
   FROM postingan p
   INNER JOIN mahasiswa m ON m.id = p.mahasiswa_id";

$parameterPostingan = ['mahasiswa_id' => (int) $_SESSION['mahasiswa_id']];
if ($utasId !== null) {
  // Urutan: postingan awal, lalu lanjutan dari yang paling lama.
  $sqlPostingan .= " WHERE m.status = 'aktif'
    AND p.disembunyikan = 0
    AND (p.induk_id IS NULL OR EXISTS (
       SELECT 1 FROM postingan akar
       WHERE akar.id = p.induk_id AND akar.disembunyikan = 0
                         AND EXISTS (SELECT 1 FROM mahasiswa ma WHERE ma.id=akar.mahasiswa_id AND ma.status='aktif')
    ))
    AND (p.id = :utas_awal OR p.induk_id = :utas_lanjutan)
    ORDER BY CASE WHEN p.id = :utas_urut THEN 0 ELSE 1 END,
             p.dibuat_pada ASC, p.id ASC LIMIT 1000";
  $parameterPostingan['utas_awal'] = $utasId;
  $parameterPostingan['utas_lanjutan'] = $utasId;
  $parameterPostingan['utas_urut'] = $utasId;
} else {
  $sqlPostingan .= " WHERE m.status = 'aktif'
    AND p.disembunyikan = 0
    AND (p.induk_id IS NULL OR EXISTS (
       SELECT 1 FROM postingan akar
       WHERE akar.id = p.induk_id AND akar.disembunyikan = 0
                         AND EXISTS (SELECT 1 FROM mahasiswa ma WHERE ma.id=akar.mahasiswa_id AND ma.status='aktif')
    ))
    ORDER BY p.dibuat_pada DESC, p.id DESC LIMIT 50";
}

$ambilPostingan = $pdo->prepare($sqlPostingan);
$ambilPostingan->execute($parameterPostingan);
$postingan = $ambilPostingan->fetchAll();

// Utas dianggap tidak tersedia jika postingan awal tidak ditemukan; lanjutan tidak ditampilkan tanpa induknya.
if (
  $utasId !== null && (!$postingan || (int) $postingan[0]['id'] !== $utasId ||
    $postingan[0]['induk_id'] !== null)
) {
  $postingan = [];
}

// Komentar semua postingan yang tampil diambil dalam satu kueri lalu dikelompokkan menurut ID postingan.
$komentarUtama = [];
$balasanKomentar = [];
if ($postingan) {
  $idYangTampil = array_map('intval', array_column($postingan, 'id'));
  $placeholder = implode(',', array_fill(0, count($idYangTampil), '?'));
  $ambilKomentar = $pdo->prepare(
    "SELECT k.id, k.postingan_id, k.mahasiswa_id, k.induk_id, k.isi,
            k.dibuat_pada, m.nama
     FROM komentar k JOIN mahasiswa m ON m.id = k.mahasiswa_id
     WHERE k.postingan_id IN ($placeholder) AND m.status = 'aktif'
     ORDER BY k.dibuat_pada ASC, k.id ASC"
  );
  $ambilKomentar->execute($idYangTampil);

  foreach ($ambilKomentar->fetchAll() as $komentar) {
    if ($komentar['induk_id'] === null) {
      $komentarUtama[(int) $komentar['postingan_id']][] = $komentar;
    } else {
      $balasanKomentar[(int) $komentar['induk_id']][] = $komentar;
    }
  }
}

// Mengubah karakter khusus menjadi entitas HTML agar data dari database ditampilkan sebagai teks.
function e(string $teks): string
{
  return htmlspecialchars($teks, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Ikon disimpan di dalam proyek agar navigasi dan aksi tetap terbaca di XAMPP.
function ikonBeranda(string $nama): string
{
  return '<svg class="ikon-beranda" aria-hidden="true" focusable="false"><use href="../assets/ikon/mahasiswa.svg#'
    . e($nama) . '"></use></svg>';
}

// Menggunakan fungsi inisial bersama agar avatar penulis konsisten dengan halaman lain.
function inisialBeranda(string $nama): string
{
  return sehatiInisial($nama);
}

// PHP dapat membuka editor melalui tautan biasa, termasuk setelah validasi gagal.
$pemisahEditor = $utasId === null ? '?' : '&';
$modeEditor = $_GET['editor'] ?? '';
$idEditor = filter_var($_GET['pilih'] ?? null, FILTER_VALIDATE_INT);
$kirimanEditor = in_array($aksi ?? '', ['edit_postingan', 'lanjutkan_utas'], true);
if ($kirimanEditor) {
  $modeEditor = $aksi === 'edit_postingan' ? 'edit' : 'utas';
  $idEditor = filter_var($_POST['sumber_id'] ?? $_POST['id'] ?? $_POST['induk_id'] ?? null, FILTER_VALIDATE_INT);
}
$itemEditor = null;
if (!$bukaPenulis && $idEditor && in_array($modeEditor, ['edit', 'utas'], true)) {
  foreach ($postingan as $calonEditor) {
    if ((int) $calonEditor['id'] === $idEditor && (int) $calonEditor['mahasiswa_id'] === (int) $_SESSION['mahasiswa_id']) {
      $itemEditor = $calonEditor;
      break;
    }
  }
}
$lanjutEditor = $modeEditor === 'utas';
$judulEditor = $lanjutEditor ? 'Lanjutkan Utas' : 'Ubah postingan';
$isiEditor = $lanjutEditor ? '' : ($itemEditor['isi'] ?? '');
$kategoriEditor = $itemEditor['kategori'] ?? 'Cerita';
if ($kirimanEditor && $itemEditor) {
  $isiEditor = is_string($_POST['isi'] ?? null) ? $_POST['isi'] : '';
  $kategoriEditor = is_string($_POST['kategori'] ?? null) ? $_POST['kategori'] : $kategoriEditor;
}
$kembaliEditor = $alamatFeed . $pemisahEditor . 'tutup=1#postingan-' . (int) $idEditor;

// Tautan menu tetap membuka formulir yang sesuai saat JavaScript dinonaktifkan.
$opsiDiminta = $_GET['opsi'] ?? '';
$idOpsi = filter_var($_GET['pilih'] ?? null, FILTER_VALIDATE_INT);
$itemOpsi = null;
if (!$bukaPenulis && !$itemEditor && $idOpsi && $opsiDiminta === 'hapus') {
  foreach ($postingan as $calon) {
    if ((int) $calon['id'] !== $idOpsi)
      continue;
    $milikSaya = (int) $calon['mahasiswa_id'] === (int) $_SESSION['mahasiswa_id'];
    if ($milikSaya)
      $itemOpsi = $calon;
    break;
  }
}
$kembaliOpsi = $alamatFeed . ($itemOpsi ? '#postingan-' . $idOpsi : '#daftar-postingan');

$namaSaya = (string) ($akun['nama'] ?? $_SESSION['nama'] ?? 'Mahasiswa');
?>


<!doctype html>
<html lang="<?= sehati_bahasa() ?>">

<head>
  <script src="../assets/js/umum/bahasa.js?v=1"></script>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= sehati_h('sehaTI | Beranda') ?></title>
  <link rel="icon" type="image/png" sizes="any" href="../assets/gambar/brand_sehaTI.png?v=2">
  <link rel="stylesheet" href="../assets/css/umum/dasar-aplikasi.css?v=final1" />
  <link rel="stylesheet" href="../assets/css/mahasiswa/beranda.css?v=final1" />
  <script src="../assets/js/umum/menu-navigasi.js?v=ui20261124c" defer></script>
  <script src="../assets/js/mahasiswa/beranda.js?v=bahasa1" defer></script>
  <link rel="stylesheet" href="../assets/css/umum/tata-letak.css?v=final1">
  <!-- Gaya menu dan dialog mengikuti warna serta ukuran huruf Beranda. -->
  <link rel="stylesheet" href="../assets/css/mahasiswa/komponen-beranda.css">
  <link rel="stylesheet" href="../assets/css/umum/responsif-mahasiswa.css?v=ui20261124c">
  <link rel="stylesheet" href="../assets/css/mahasiswa/detail-mahasiswa.css?v=final1">
  <link rel="stylesheet" href="../assets/css/umum/ponsel-sehati.css?v=20261124-mobile1">
</head>

<body class="aplikasi-mahasiswa halaman-beranda">
  <div class="layout">
    <?php require __DIR__ . '/../config/pintasan-mahasiswa.php'; ?>
    <main class="konten-kolom" id="konten" tabindex="-1">
      <div class="isi-halaman">
        <header class="kepala-linimasa">
          <div>
            <h1><?= $utasId === null ? sehati_t('Beranda') : sehati_t('Utas') ?></h1>
            <p><?= $utasId === null ? sehati_t('Postingan terbaru mahasiswa TI') : sehati_t('Percakapan dalam satu rangkaian') ?></p>
          </div>
          <a class="tombol-tulis" href="<?= e($alamatFeed . $pemisahEditor . 'buat=1') ?>" aria-haspopup="dialog"
            aria-controls="buat-postingan">
            <?= sehati_h('Buat Postingan') ?>
          </a>
        </header>

        <?php if ($pesanPostingan !== '' && !$bukaPenulis && !($kirimanEditor && $itemEditor)): ?>
          <p class="alert alert-<?= e($jenisPesan) ?>" role="status"><?= e(sehati_t($pesanPostingan)) ?></p>
        <?php endif; ?>

        <?php if ($utasId !== null): ?>
          <div class="tautan-utas">
            <a class="btn btn-outline-primary btn-sm" href="Home.php#daftar-postingan">
              <?= sehati_h('Kembali ke Beranda') ?>
            </a>
          </div>
        <?php endif; ?>

        <section id="daftar-postingan" class="daftar-postingan" aria-label="<?= sehati_h('Postingan terbaru') ?>">
          <?php foreach ($postingan as $item): ?>
            <?php
            $namaPenulis = trim($item['nama']);
            $idItem = (int) $item['id'];
            $pemilik = (int) $item['mahasiswa_id'] === (int) $_SESSION['mahasiswa_id'];
            $adaPesanKomentar = is_array($pesanKomentar) && (int) ($pesanKomentar['postingan_id'] ?? 0) === $idItem;
            ?>
            <article class="kartu-postingan<?= $item['induk_id'] !== null ? ' lanjutan-utas' : '' ?>"
              id="postingan-<?= (int) $item['id'] ?>">
              <header class="kepala-postingan">
                <?= sehatiAvatar((int) $item['mahasiswa_id'], $namaPenulis, 'avatar-postingan') ?>

                <div class="info-penulis">
                  <h2><?= e($namaPenulis) ?></h2>
                  <small>TI <?= e((string) $item['angkatan']) ?> <span aria-hidden="true">·</span>
                    <time
                      datetime="<?= e(str_replace(' ', 'T', $item['dibuat_pada'])) ?>"><?= e(date('d/m/Y · H:i', strtotime($item['dibuat_pada']))) ?></time>
                  </small>
                  <?php if ($item['induk_id'] !== null): ?>
                    <span class="label-lanjutan"><?= sehati_h('Lanjutan utas') ?></span>
                  <?php endif; ?>
                </div>

                <span class="kategori-postingan"><?= e(sehati_t($item['kategori'])) ?></span>
              </header>

              <p class="isi-postingan"><?= nl2br(e($item['isi'])) ?></p>

              <?php $idAwalUtas = $item['induk_id'] === null
                ? (int) $item['id'] : (int) $item['induk_id']; ?>
              <?php if ($item['induk_id'] !== null): ?>
                <p class="info-utas">
                  
                  <a href="Home.php?utas=<?= $idAwalUtas ?>#postingan-<?= $idAwalUtas ?>"><?= sehati_h('Lihat postingan awal dan utas') ?></a>
                </p>
              <?php elseif ((int) $item['jumlah_lanjutan'] > 0): ?>
                <p class="info-utas">
                  
                  <a href="Home.php?utas=<?= $idAwalUtas ?>#daftar-postingan">
                    <?= sehati_h('Baca utas (') ?><?= (int) $item['jumlah_lanjutan'] ?> <?= sehati_h('lanjutan)') ?>
                  </a>
                </p>
              <?php endif; ?>

              <details class="pilihan-postingan<?= $pemilik ? '' : ' pilihan-publik' ?>">
                <summary aria-label="<?= sehati_h('Opsi postingan') ?> <?= $idItem ?>" title="<?= sehati_h('Opsi postingan') ?>"><span
                    aria-hidden="true">•••</span></summary>
                <div class="isi-pilihan">
                  <?php if ($pemilik): ?>
                    <div class="menu-aksi-sendiri">
                      <a href="<?= e($alamatFeed . $pemisahEditor . 'editor=utas&pilih=' . $idItem) ?>"
                        aria-haspopup="dialog" data-mode="utas" data-item="<?= $idItem ?>" data-akar="<?= $idAwalUtas ?>">
                        <?= ikonBeranda('pesan') ?> <?= sehati_h('Lanjutkan Utas') ?>
                      </a>
                      <a href="<?= e($alamatFeed . $pemisahEditor . 'editor=edit&pilih=' . $idItem) ?>"
                        aria-haspopup="dialog" data-mode="edit" data-item="<?= $idItem ?>" data-isi="<?= e($item['isi']) ?>"
                        data-kategori="<?= e($item['kategori']) ?>">
                        <?= ikonBeranda('tulis') ?> <?= sehati_h('Ubah') ?>
                      </a>
                    </div>
                    <a class="aksi-menu-post aksi-peka" aria-haspopup="dialog" aria-controls="opsi-hapus"
                      href="<?= e($alamatFeed . $pemisahEditor . 'opsi=hapus&pilih=' . $idItem) ?>" data-opsi="hapus"
                      data-id="<?= $idItem ?>" data-akar="<?= $item['induk_id'] === null ? '1' : '0' ?>">
                      <svg class="ikon-beranda" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M3 6h18M9 6V4h6v2M6 6l1 15h10l1-15M10 10v7m4-7v7" />
                      </svg>
                      <?= sehati_h('Hapus postingan') ?>
                    </a>
                  <?php else: ?>
                    <details class="lapor-dalam">
                      <summary class="aksi-menu-post aksi-peka">
                        <svg class="ikon-beranda" viewBox="0 0 24 24" aria-hidden="true">
                          <path d="M5 21V4c5-4 9 4 15 0v10c-6 4-10-4-15 0" />
                        </svg>
                        <?= sehati_h('Laporkan') ?>
                        <span class="lapor-panah" aria-hidden="true"><?= ikonBeranda('panah') ?></span>
                      </summary>
                      <form class="form-laporan" method="post" action="<?= e($alamatFeed) ?>#postingan-<?= $idItem ?>">
                        <input type="hidden" name="aksi" value="laporkan_postingan">
                        <input type="hidden" name="id" value="<?= $idItem ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_postingan']) ?>">
                        <fieldset>
                          <legend><?= sehati_h('Pilih alasan laporan') ?></legend>
                          <?php foreach ($alasanValid as $alasanPilihan): ?>
                            <label class="alasan-laporan">
                              <input type="radio" name="alasan" value="<?= e($alasanPilihan) ?>" required>
                              <span><?= e(sehati_t($alasanPilihan)) ?></span>
                            </label>
                          <?php endforeach; ?>
                        </fieldset>
                        <button class="opsi-kirim" type="submit"><?= sehati_h('Kirim laporan') ?></button>
                      </form>
                    </details>
                  <?php endif; ?>
                </div>
              </details>
              <?php if (
                is_array($pesanLaporan)
                && (int) ($pesanLaporan['postingan_id'] ?? 0) === (int) $item['id']
              ): ?>
                <div class="alert alert-<?= in_array(($pesanLaporan['jenis'] ?? ''), ['success', 'warning'], true)
                  ? e($pesanLaporan['jenis']) : 'danger' ?> py-2" role="status">
                  <?= e(sehati_t((string) ($pesanLaporan['pesan'] ?? ''))) ?>
                </div>
              <?php endif; ?>

              <footer class="interaksi-postingan">
                <form method="post" action="<?= e($alamatFeed) ?>#postingan-<?= (int) $item['id'] ?>">
                  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_postingan']) ?>">
                  <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                  <input type="hidden" name="aksi"
                    value="<?= (int) $item['sudah_suka'] > 0 ? 'batal_suka' : 'suka_postingan' ?>">
                  <button type="submit" class="tombol-reaksi"
                    aria-pressed="<?= (int) $item['sudah_suka'] > 0 ? 'true' : 'false' ?>"
                    aria-label="<?= (int) $item['sudah_suka'] > 0 ? 'Batalkan suka' : 'Sukai postingan' ?>">
                    <?= ikonBeranda('suka') ?>
                    <?= sehati_h('Suka') ?> <span class="jumlah-reaksi"><?= (int) $item['jumlah_suka'] ?></span>
                  </button>
                </form>
                <details class="diskusi-postingan" id="komentar-<?= $idItem ?>" <?= $adaPesanKomentar ? 'open' : '' ?>>
                  <summary><?= ikonBeranda('pesan') ?> <?= sehati_h('Komentar') ?> <span
                      class="jumlah-reaksi"><?= (int) $item['jumlah_komentar'] ?></span></summary>
                  <div class="blok-komentar">
                    <?php if ($adaPesanKomentar): ?>
                      <p class="alert alert-<?= ($pesanKomentar['jenis'] ?? '') === 'success' ? 'success' : 'danger' ?>"
                        role="status">
                        <?= e(sehati_t((string) ($pesanKomentar['pesan'] ?? ''))) ?>
                      </p>
                    <?php endif; ?>

                    <?php foreach ($komentarUtama[(int) $item['id']] ?? [] as $komentar): ?>
                      <div class="komentar-item sh-komentar" id="komentar-item-<?= (int) $komentar['id'] ?>">
                        <?= sehatiAvatar((int) $komentar['mahasiswa_id'], (string) $komentar['nama'], 'sh-avatar-komentar') ?>
                        <div class="sh-komentar-isi">
                          <div class="sh-komentar-balon">
                            <strong class="judul-komentar"><?= e($komentar['nama']) ?></strong>
                            <div class="isi-komentar"><?= e($komentar['isi']) ?></div>
                          </div>
                          <div class="sh-komentar-aksi">
                            <time class="waktu-komentar"
                              datetime="<?= e(str_replace(' ', 'T', $komentar['dibuat_pada'])) ?>"><?= e(date('d/m/Y · H:i', strtotime($komentar['dibuat_pada']))) ?></time>
                            <button type="button" class="sh-link" data-balas="balas-form-<?= (int) $komentar['id'] ?>"
                              aria-controls="balas-form-<?= (int) $komentar['id'] ?>" aria-expanded="false"><?= sehati_h('Balas') ?></button>
                            <?php if ((int) $komentar['mahasiswa_id'] === (int) $_SESSION['mahasiswa_id']): ?>
                              <form method="post" action="<?= e($alamatFeed) ?>#komentar-<?= (int) $item['id'] ?>"
                                data-konfirmasi="<?= sehati_h('Hapus komentar ini beserta balasannya?') ?>">
                                <input type="hidden" name="aksi" value="hapus_komentar">
                                <input type="hidden" name="postingan_id" value="<?= (int) $item['id'] ?>">
                                <input type="hidden" name="komentar_id" value="<?= (int) $komentar['id'] ?>">
                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_postingan']) ?>">
                                <button type="submit" class="sh-link sh-hapus"><?= sehati_h('Hapus') ?></button>
                              </form>
                            <?php endif; ?>
                          </div>
                          <form method="post" action="<?= e($alamatFeed) ?>#komentar-<?= (int) $item['id'] ?>"
                            class="sh-form-balasan sh-form-komentar" id="balas-form-<?= (int) $komentar['id'] ?>" hidden>
                            <input type="hidden" name="aksi" value="tambah_komentar">
                            <input type="hidden" name="postingan_id" value="<?= (int) $item['id'] ?>">
                            <input type="hidden" name="induk_id" value="<?= (int) $komentar['id'] ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_postingan']) ?>">
                            <div class="sh-balas-label"><label for="balas-<?= (int) $komentar['id'] ?>"><?= sehati_h('Membalas') ?>
                                <strong><?= e($komentar['nama']) ?></strong></label><button type="button" class="sh-link"
                                data-batal-balas><?= sehati_h('Batal') ?></button></div>
                            <div class="sh-komposer-komentar">
                              <?= sehatiAvatar((int) $_SESSION['mahasiswa_id'], $namaSaya, 'sh-avatar-balasan') ?>
                              <textarea class="form-control" id="balas-<?= (int) $komentar['id'] ?>" name="isi_komentar"
                                rows="2" maxlength="500" required placeholder="<?= sehati_h('Tulis balasan...') ?>"></textarea>
                              <button type="submit" class="sh-kirim" aria-label="<?= sehati_h('Kirim balasan') ?>"
                                title="<?= sehati_h('Kirim balasan') ?>"><?= ikonBeranda('kirim') ?></button>
                            </div>
                          </form>
                          <?php if (!empty($balasanKomentar[(int) $komentar['id']])): ?>
                            <div class="sh-utas-balasan">
                              <?php foreach ($balasanKomentar[(int) $komentar['id']] ?? [] as $balasan): ?>
                                <div class="komentar-balasan sh-komentar" id="balasan-<?= (int) $balasan['id'] ?>">
                                  <?= sehatiAvatar((int) $balasan['mahasiswa_id'], (string) $balasan['nama'], 'sh-avatar-balasan') ?>
                                  <div class="sh-komentar-isi">
                                    <div class="sh-komentar-balon"><strong
                                        class="judul-komentar"><?= e($balasan['nama']) ?></strong>
                                      <div class="isi-komentar"><?= e($balasan['isi']) ?></div>
                                    </div>
                                    <div class="sh-komentar-aksi">
                                      <time class="waktu-komentar"
                                        datetime="<?= e(str_replace(' ', 'T', $balasan['dibuat_pada'])) ?>"><?= e(date('d/m/Y · H:i', strtotime($balasan['dibuat_pada']))) ?></time>
                                      <?php if ((int) $balasan['mahasiswa_id'] === (int) $_SESSION['mahasiswa_id']): ?>
                                        <form method="post" action="<?= e($alamatFeed) ?>#komentar-<?= (int) $item['id'] ?>"
                                          data-konfirmasi="<?= sehati_h('Hapus balasan ini?') ?>">
                                          <input type="hidden" name="aksi" value="hapus_komentar">
                                          <input type="hidden" name="postingan_id" value="<?= (int) $item['id'] ?>">
                                          <input type="hidden" name="komentar_id" value="<?= (int) $balasan['id'] ?>">
                                          <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_postingan']) ?>">
                                          <button type="submit" class="sh-link sh-hapus"><?= sehati_h('Hapus') ?></button>
                                        </form>
                                      <?php endif; ?>
                                    </div>
                                  </div>
                                </div>
                              <?php endforeach; ?>
                            </div>
                          <?php endif; ?>

                        </div>
                      </div>
                    <?php endforeach; ?>

                    <?php if (empty($komentarUtama[(int) $item['id']])): ?>
                      <p class="sh-komentar-kosong"><?= sehati_h('Belum ada komentar. Jadilah yang pertama menanggapi.') ?></p>
                    <?php endif; ?>

                    <form method="post" action="<?= e($alamatFeed) ?>#komentar-<?= (int) $item['id'] ?>"
                      class="sh-form-komentar" data-komentar-utama>
                      <input type="hidden" name="aksi" value="tambah_komentar">
                      <input type="hidden" name="postingan_id" value="<?= (int) $item['id'] ?>">
                      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_postingan']) ?>">
                      <div class="sh-komposer-komentar">
                        <?= sehatiAvatar((int) $_SESSION['mahasiswa_id'], $namaSaya, 'sh-avatar-komentar') ?>
                        <textarea class="form-control" id="isi-komentar-<?= (int) $item['id'] ?>" name="isi_komentar"
                          rows="2" maxlength="500" required aria-label="<?= sehati_h('Tulis komentar') ?>"
                          placeholder="<?= sehati_h('Tulis komentar...') ?>"></textarea>
                        <button type="submit" class="sh-kirim" aria-label="<?= sehati_h('Kirim komentar') ?>"
                          title="<?= sehati_h('Kirim komentar') ?>"><?= ikonBeranda('kirim') ?></button>
                      </div>
                    </form>
                  </div>
                </details>
              </footer>
            </article>
          <?php endforeach; ?>

          <?php if (!$postingan): ?>
            <div class="kartu-postingan linimasa-kosong">
              <span class="ikon-kosong"><?= ikonBeranda($utasId === null ? 'pesan' : 'info') ?></span>
              <h2><?= $utasId === null ? sehati_t('Belum ada postingan') : sehati_t('Utas tidak tersedia') ?></h2>
              <p>
                <?= $utasId === null ? sehati_t('Mulai percakapan pertama dengan teman seangkatanmu.') : sehati_t('Postingan awal tidak dapat ditampilkan.') ?>
              </p>
            </div>
          <?php endif; ?>
        </section>
      </div>
    </main>
  </div>

  <!-- Kartu penulis dibuka dari tombol Beranda maupun pintasan pada halaman mahasiswa lain. -->
  <dialog id="buat-postingan" class="kartu-penulis" aria-labelledby="judulBuatPostingan" <?= $bukaPenulis ? 'open' : '' ?>>
    <header class="kepala-penulis">
      <h2 id="judulBuatPostingan"><?= sehati_h('Buat Postingan') ?></h2>
      <a class="tutup-penulis" href="<?= e($alamatFeed) ?>#konten" aria-label="<?= sehati_h('Tutup kartu postingan') ?>" data-tutup>×</a>
    </header>
    <form method="post" action="Home.php">
      <input type="hidden" name="aksi" value="buat_postingan">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_postingan']) ?>">
      <div class="penulis-aktif">
        <?= sehatiAvatar((int) $_SESSION['mahasiswa_id'], $namaSaya, 'avatar-profil') ?>
        <strong><?= e($namaSaya) ?></strong>
      </div>
      <?php if ($bukaPenulis && $pesanPostingan !== ''): ?>
        <p class="alert alert-danger" role="alert"><?= e(sehati_t($pesanPostingan)) ?></p>
      <?php endif; ?>
      <label for="isiPostingan"><?= sehati_h('Isi postingan') ?></label>
      <textarea id="isiPostingan" name="isi" aria-describedby="batasPostingan" rows="5" maxlength="1000" required
        placeholder="<?= sehati_h('Apa yang ingin kamu bagikan?') ?>"><?= e($isiPostingan) ?></textarea>
      <div class="hitung-isi" id="batasPostingan"><?= sehati_h('Maksimal 1.000 karakter') ?></div>
      <label for="kategoriPostingan"><?= sehati_h('Kategori') ?></label>
      <select id="kategoriPostingan" name="kategori" required>
        <?php foreach ($kategoriValid as $kategori): ?>
          <option value="<?= e($kategori) ?>" <?= $kategoriDipilih === $kategori ? 'selected' : '' ?>><?= e(sehati_t($kategori)) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <footer class="kaki-penulis">
        <a class="batal-penulis" href="<?= e($alamatFeed) ?>#konten" data-tutup><?= sehati_h('Batal') ?></a>
        <button class="tombol-tulis" type="submit"><?= ikonBeranda('kirim') ?> <?= sehati_h('Terbitkan') ?></button>
      </footer>
    </form>
  </dialog>
  <!-- Kedua pilihan menggunakan satu dialog. Formulir hanya menampilkan tindakan yang dipilih. -->
  <dialog id="editor-postingan" class="kartu-penulis" aria-labelledby="judulEditor" <?= $itemEditor ? 'open' : '' ?>>
    <header class="kepala-penulis">
      <h2 id="judulEditor"><?= sehati_h($judulEditor) ?></h2>
      <a class="tutup-penulis" href="<?= e($kembaliEditor) ?>" aria-label="<?= sehati_h('Tutup formulir') ?>" data-tutup>×</a>
    </header>
    <form method="post" action="<?= e($alamatFeed) ?>">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_postingan']) ?>">
      <input type="hidden" name="aksi" value="<?= $lanjutEditor ? 'lanjutkan_utas' : 'edit_postingan' ?>">
      <input type="hidden" name="sumber_id" value="<?= (int) $idEditor ?>">
      <input type="hidden" name="id" value="<?= (int) $idEditor ?>" <?= $lanjutEditor ? 'disabled' : '' ?>>
      <input type="hidden" name="induk_id" value="<?= (int) ($itemEditor['induk_id'] ?? $idEditor) ?>" <?= $lanjutEditor ? '' : 'disabled' ?>>
      <?php if ($kirimanEditor && $itemEditor && $pesanPostingan !== ''): ?>
        <p class="alert alert-danger" role="alert"><?= e(sehati_t($pesanPostingan)) ?></p>
      <?php endif; ?>
      <label for="isiEditor"><?= $lanjutEditor ? sehati_t('Tulis lanjutan utas') : sehati_t('Isi postingan') ?></label>
      <textarea id="isiEditor" name="isi" rows="5" maxlength="1000" required><?= e($isiEditor) ?></textarea>
      <div class="kategori-editor" <?= $lanjutEditor ? 'hidden' : '' ?>>
        <label for="kategoriEditor"><?= sehati_h('Kategori') ?></label>
        <select id="kategoriEditor" name="kategori" required <?= $lanjutEditor ? 'disabled' : '' ?>>
          <?php foreach ($kategoriValid as $kategori): ?>
            <option value="<?= e($kategori) ?>" <?= $kategori === $kategoriEditor ? 'selected' : '' ?>><?= e(sehati_t($kategori)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <footer class="kaki-penulis">
        <a class="batal-penulis" href="<?= e($kembaliEditor) ?>" data-tutup><?= sehati_h('Batal') ?></a>
        <button class="tombol-tulis"
          type="submit"><?= $lanjutEditor ? sehati_t('Terbitkan Lanjutan') : sehati_t('Simpan Perubahan') ?></button>
      </footer>
    </form>
  </dialog>
  <!-- Hanya konfirmasi yang mengirim POST. Tautan menu sendiri aman dibuka atau dibatalkan. -->
  <dialog id="opsi-hapus" class="opsi-dialog" aria-labelledby="judul-hapus" aria-describedby="akibat-hapus" <?= $itemOpsi && $opsiDiminta === 'hapus' ? 'open' : '' ?>>
    <header>
      <h2 id="judul-hapus"><?= sehati_h('Hapus postingan?') ?></h2>
      <a class="opsi-tutup" href="<?= e($kembaliOpsi) ?>" data-batal-opsi aria-label="<?= sehati_h('Tutup konfirmasi hapus') ?>">×</a>
    </header>
    <form method="post" action="<?= e($alamatFeed) ?>">
      <input type="hidden" name="aksi" value="hapus_postingan">
      <input type="hidden" name="id" value="<?= $itemOpsi && $opsiDiminta === 'hapus' ? (int) $idOpsi : '' ?>">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_postingan']) ?>">
      <p id="akibat-hapus">
        <span data-dampak="akar" <?= $itemOpsi && $itemOpsi['induk_id'] !== null ? 'hidden' : '' ?>><?= sehati_h('Postingan ini beserta semua lanjutan utasnya akan dihapus secara permanen.') ?></span>
        <span data-dampak="lanjutan" <?= !$itemOpsi || $itemOpsi['induk_id'] === null ? 'hidden' : '' ?>><?= sehati_h('Lanjutan utas ini akan dihapus secara permanen. Postingan awal tetap bisa dibaca.') ?></span>
      </p>
      <div class="opsi-kaki">
        <a class="opsi-batal" href="<?= e($kembaliOpsi) ?>" data-batal-opsi><?= sehati_h('Batal') ?></a>
        <button class="opsi-kirim hapus" type="submit"><?= sehati_h('Hapus') ?></button>
      </div>
    </form>
  </dialog>
  <script src="../assets/js/mahasiswa/opsi-beranda.js?v=final2"></script>
</body>

</html>