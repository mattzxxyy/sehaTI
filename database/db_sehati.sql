-- sehaTI portfolio schema (no imported user data)
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Versi server: 10.11.16-MariaDB
-- Versi PHP: 8.5.12

-- Pemeriksaan relasi dinonaktifkan sementara selama pemuatan struktur tabel.
SET FOREIGN_KEY_CHECKS=0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
--

-- --------------------------------------------------------

--
-- Struktur tabel `admin`
-- Identitas administrator dan hash sandi untuk autentikasi panel.
--

CREATE TABLE `admin` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `admin`:
--

--
--


-- --------------------------------------------------------

--
-- Struktur tabel `aktivitas_pesan`
-- Catatan singkat, kehadiran, dan tujuan mengetik; data sementara diatur ulang sebelum demo.
--

CREATE TABLE `aktivitas_pesan` (
  `mahasiswa_id` bigint(20) UNSIGNED NOT NULL,
  `catatan` varchar(20) NOT NULL DEFAULT '',
  `terakhir_aktif` datetime DEFAULT NULL,
  `mengetik_ke` bigint(20) UNSIGNED DEFAULT NULL,
  `mengetik_pada` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `aktivitas_pesan`:
--

--
--


-- --------------------------------------------------------

--
-- Struktur tabel `anggota_ruang`
-- Relasi anggota terhadap ruang; pasangan ID menjadi kunci unik keanggotaan.
--

CREATE TABLE `anggota_ruang` (
  `ruang_id` bigint(20) UNSIGNED NOT NULL,
  `mahasiswa_id` bigint(20) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `anggota_ruang`:
--   `ruang_id`
--       `ruang_komunitas` -> `id`
--

--
--


-- --------------------------------------------------------

--
-- Struktur tabel `balasan_topik`
-- Komentar diskusi Ruang Belajar, terkait topik dan mahasiswa penulis.
--

CREATE TABLE `balasan_topik` (
  `id` int(11) NOT NULL,
  `topik_id` int(11) NOT NULL,
  `mahasiswa_id` int(11) NOT NULL,
  `isi` text NOT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `balasan_topik`:
--   `topik_id`
--       `topik_belajar` -> `id`
--   `mahasiswa_id`
--       `mahasiswa` -> `id`
--

--
-- Trigger `balasan_topik`
--
-- Notifikasi komentar dikirim kepada penulis topik yang aktif dan masih memiliki akses ruang jika preferensi sesuai.
DELIMITER $$
CREATE TRIGGER `sehati_nf_ruang_komentar` AFTER INSERT ON `balasan_topik` FOR EACH ROW BEGIN
  INSERT INTO notifikasi (mahasiswa_id,pelaku_id,jenis,isi,tautan,dibuat_pada)
  SELECT m.id,a.id,'ruang_komentar',LEFT(CONCAT(a.nama,' mengomentari diskusimu di Ruang Belajar.'),255),
  CONCAT('ruang-belajar.php?ruang=',r.id,'&komentar=',t.id,'&ref=ruang_komentar-',NEW.id,'#komentar-',t.id),CURRENT_TIMESTAMP
  FROM topik_belajar t JOIN ruang_komunitas r ON r.id=t.ruang_id
  JOIN mahasiswa m ON m.id=t.mahasiswa_id JOIN mahasiswa a ON a.id=NEW.mahasiswa_id
  WHERE t.id=NEW.topik_id AND m.id<>a.id AND m.status='aktif' AND a.status='aktif'
    AND m.notif_ruang=1 AND m.notif_komentar=1
    AND (m.id=r.pembuat_id OR EXISTS(SELECT 1 FROM anggota_ruang ar WHERE ar.ruang_id=r.id AND ar.mahasiswa_id=m.id))
  ON DUPLICATE KEY UPDATE id=notifikasi.id;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur tabel `batas_aktivitas`
-- Penghitung permintaan berdasarkan kunci hash dan jendela waktu.
--

CREATE TABLE `batas_aktivitas` (
  `kunci` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `mulai` bigint(20) UNSIGNED NOT NULL,
  `jumlah` int(10) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `batas_aktivitas`:
--

-- --------------------------------------------------------

--
-- Struktur tabel `komentar`
-- Komentar Beranda dan balasan yang menunjuk komentar induk.
--

CREATE TABLE `komentar` (
  `id` int(11) NOT NULL,
  `postingan_id` int(11) NOT NULL,
  `mahasiswa_id` int(11) NOT NULL,
  `induk_id` int(11) DEFAULT NULL,
  `isi` text NOT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `komentar`:
--   `postingan_id`
--       `postingan` -> `id`
--   `mahasiswa_id`
--       `mahasiswa` -> `id`
--   `induk_id`
--       `komentar` -> `id`
--

--
--


--
-- Trigger `komentar`
--
-- Komentar memicu notifikasi penulis postingan dan, jika sesuai, pemilik komentar induk tanpa menggandakan penerima.
DELIMITER $$
CREATE TRIGGER `sehati_nf_komentar` AFTER INSERT ON `komentar` FOR EACH ROW BEGIN
  INSERT INTO notifikasi (mahasiswa_id,pelaku_id,jenis,isi,tautan,dibuat_pada)
  SELECT penerima.id, pelaku.id, 'komentar', LEFT(CONCAT(pelaku.nama,' mengomentari postinganmu.'),255),
  CONCAT('Home.php?utas=',COALESCE(p.induk_id,p.id),'&ref=komentar-',NEW.id,'#komentar-',p.id), CURRENT_TIMESTAMP
  FROM postingan p JOIN mahasiswa penerima ON penerima.id=p.mahasiswa_id
  JOIN mahasiswa pelaku ON pelaku.id=NEW.mahasiswa_id
  WHERE p.id=NEW.postingan_id AND p.disembunyikan=0 AND penerima.id<>pelaku.id
    AND penerima.status='aktif' AND penerima.notif_komentar=1 AND pelaku.status='aktif'
  ON DUPLICATE KEY UPDATE id=notifikasi.id;
  INSERT INTO notifikasi (mahasiswa_id,pelaku_id,jenis,isi,tautan,dibuat_pada)
  SELECT penerima.id, pelaku.id, 'balasan', LEFT(CONCAT(pelaku.nama,' membalas komentarmu.'),255),
  CONCAT('Home.php?utas=',COALESCE(p.induk_id,p.id),'&ref=balasan-',NEW.id,'#komentar-',p.id), CURRENT_TIMESTAMP
  FROM komentar induk JOIN postingan p ON p.id=NEW.postingan_id
  JOIN mahasiswa penerima ON penerima.id=induk.mahasiswa_id
  JOIN mahasiswa pelaku ON pelaku.id=NEW.mahasiswa_id
  WHERE induk.id=NEW.induk_id AND induk.postingan_id=p.id AND p.disembunyikan=0
    AND penerima.id<>pelaku.id AND penerima.id<>p.mahasiswa_id
    AND penerima.status='aktif' AND penerima.notif_komentar=1 AND pelaku.status='aktif'
  ON DUPLICATE KEY UPDATE id=notifikasi.id;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur tabel `laporan_bantuan`
-- Permintaan bantuan berdasarkan NIM, kontak, status penanganan, dan waktu reset.
--

CREATE TABLE `laporan_bantuan` (
  `id` int(11) NOT NULL,
  `nim` char(9) NOT NULL,
  `nomor_wa` varchar(20) NOT NULL,
  `kendala` varchar(50) NOT NULL DEFAULT 'lupa kata sandi',
  `status` varchar(20) NOT NULL DEFAULT 'belum_dihubungi',
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `dihubungi_pada` datetime DEFAULT NULL,
  `reset_pada` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `laporan_bantuan`:
--

--
--


-- --------------------------------------------------------

--
-- Struktur tabel `laporan_konten`
-- Laporan mahasiswa terhadap postingan, alasan, status pemeriksaan, dan waktu pengajuan.
--

CREATE TABLE `laporan_konten` (
  `id` int(11) NOT NULL,
  `postingan_id` int(11) NOT NULL,
  `pelapor_id` int(11) NOT NULL,
  `alasan` varchar(200) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'menunggu',
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `laporan_konten`:
--   `postingan_id`
--       `postingan` -> `id`
--   `pelapor_id`
--       `mahasiswa` -> `id`
--

--
--


-- --------------------------------------------------------

--
-- Struktur tabel `mahasiswa`
-- Identitas akun, hash kata sandi, status, profil, preferensi notifikasi, serta pembatasan verifikasi sandi.
--

CREATE TABLE `mahasiswa` (
  `id` int(11) NOT NULL,
  `nim` char(9) NOT NULL,
  `nama` varchar(200) NOT NULL,
  `angkatan` char(4) NOT NULL,
  `kom` varchar(10) NOT NULL,
  `password` varchar(255) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'menunggu',
  `wajib_ganti_sandi` tinyint(1) NOT NULL DEFAULT 0,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `bio` varchar(200) NOT NULL DEFAULT '',
  `minat` varchar(120) NOT NULL DEFAULT '',
  `notif_komentar` tinyint(1) NOT NULL DEFAULT 1,
  `notif_reaksi` tinyint(1) NOT NULL DEFAULT 1,
  `notif_pengumuman` tinyint(1) NOT NULL DEFAULT 1,
  `notif_pertemanan` tinyint(1) NOT NULL DEFAULT 1,
  `notif_pesan` tinyint(1) NOT NULL DEFAULT 1,
  `notif_ruang` tinyint(1) NOT NULL DEFAULT 1,
  `sandi_gagal` smallint(5) UNSIGNED NOT NULL DEFAULT 0,
  `sandi_tunggu_sampai` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `mahasiswa`:
--

--
--


--
-- Trigger `mahasiswa`
--
-- Notifikasi yang belum dibaca ditandai dibaca saat preferensi terkait dinonaktifkan.
DELIMITER $$
CREATE TRIGGER `sehati_nf_preferensi` AFTER UPDATE ON `mahasiswa` FOR EACH ROW BEGIN
  IF OLD.notif_komentar=1 AND NEW.notif_komentar=0 THEN
    UPDATE notifikasi SET sudah_dibaca=1 WHERE mahasiswa_id=NEW.id AND jenis IN ('komentar','balasan','ruang_komentar') AND sudah_dibaca=0;
  END IF;
  IF OLD.notif_reaksi=1 AND NEW.notif_reaksi=0 THEN
    UPDATE notifikasi SET sudah_dibaca=1 WHERE mahasiswa_id=NEW.id AND jenis IN ('suka','ruang_suka') AND sudah_dibaca=0;
  END IF;
  IF OLD.notif_pengumuman=1 AND NEW.notif_pengumuman=0 THEN
    UPDATE notifikasi SET sudah_dibaca=1 WHERE mahasiswa_id=NEW.id AND jenis IN ('pengumuman') AND sudah_dibaca=0;
  END IF;
  IF OLD.notif_pertemanan=1 AND NEW.notif_pertemanan=0 THEN
    UPDATE notifikasi SET sudah_dibaca=1 WHERE mahasiswa_id=NEW.id AND jenis IN ('permintaan_teman','teman_diterima') AND sudah_dibaca=0;
  END IF;
  IF OLD.notif_pesan=1 AND NEW.notif_pesan=0 THEN
    UPDATE notifikasi SET sudah_dibaca=1 WHERE mahasiswa_id=NEW.id AND jenis IN ('pesan') AND sudah_dibaca=0;
  END IF;
  IF OLD.notif_ruang=1 AND NEW.notif_ruang=0 THEN
    UPDATE notifikasi SET sudah_dibaca=1 WHERE mahasiswa_id=NEW.id AND jenis IN ('ruang_post','ruang_suka','ruang_komentar') AND sudah_dibaca=0;
  END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur tabel `notifikasi`
-- Riwayat aktivitas untuk penerima, pelaku, jenis, tautan, dan status baca.
--

CREATE TABLE `notifikasi` (
  `id` int(11) NOT NULL,
  `mahasiswa_id` int(11) NOT NULL,
  `pelaku_id` int(11) DEFAULT NULL,
  `jenis` varchar(30) NOT NULL,
  `isi` varchar(255) NOT NULL,
  `tautan` varchar(200) NOT NULL,
  `sudah_dibaca` tinyint(1) NOT NULL DEFAULT 0,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `notifikasi`:
--   `mahasiswa_id`
--       `mahasiswa` -> `id`
--   `pelaku_id`
--       `mahasiswa` -> `id`
--

--
--


-- --------------------------------------------------------

--
-- Struktur tabel `pengumuman`
-- Informasi yang diterbitkan admin berdasarkan kategori dan waktu publikasi.
--

CREATE TABLE `pengumuman` (
  `id` int(11) NOT NULL,
  `judul` varchar(100) NOT NULL,
  `kategori` varchar(20) NOT NULL,
  `isi` text NOT NULL,
  `admin_id` int(11) NOT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `pengumuman`:
--

--
-- Trigger `pengumuman`
--
-- Pengumuman baru membuat notifikasi untuk mahasiswa aktif yang mengizinkan jenis tersebut.
DELIMITER $$
CREATE TRIGGER `sehati_nf_pengumuman` AFTER INSERT ON `pengumuman` FOR EACH ROW BEGIN
  INSERT INTO notifikasi (mahasiswa_id,pelaku_id,jenis,isi,tautan,dibuat_pada)
  SELECT m.id,NULL,'pengumuman',LEFT(CONCAT('Pengumuman: ',NEW.judul),255),
  CONCAT('pengumuman.php?ref=pengumuman-',NEW.id),CURRENT_TIMESTAMP
  FROM mahasiswa m WHERE m.status='aktif' AND m.notif_pengumuman=1
  ON DUPLICATE KEY UPDATE id=notifikasi.id;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur tabel `pertemanan`
-- Hubungan antara pengirim dan penerima beserta status permintaan.
--

CREATE TABLE `pertemanan` (
  `id` int(11) NOT NULL,
  `pengirim_id` int(11) NOT NULL,
  `penerima_id` int(11) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'menunggu',
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `pertemanan`:
--   `pengirim_id`
--       `mahasiswa` -> `id`
--   `penerima_id`
--       `mahasiswa` -> `id`
--

--
--


--
-- Trigger `pertemanan`
--
-- Penghapusan hubungan menandai notifikasi permintaan teman terkait sebagai dibaca.
DELIMITER $$
CREATE TRIGGER `sehati_nf_teman_hapus` AFTER DELETE ON `pertemanan` FOR EACH ROW BEGIN
  UPDATE notifikasi SET sudah_dibaca=1 WHERE mahasiswa_id=OLD.penerima_id AND jenis='permintaan_teman' AND tautan=CONCAT('teman.php?ref=permintaan_teman-',OLD.id);
END
$$
DELIMITER ;
-- Permintaan baru berstatus menunggu membuat notifikasi penerima jika preferensi aktif.
DELIMITER $$
CREATE TRIGGER `sehati_nf_teman_masuk` AFTER INSERT ON `pertemanan` FOR EACH ROW BEGIN
  IF NEW.status='menunggu' THEN
  INSERT INTO notifikasi (mahasiswa_id,pelaku_id,jenis,isi,tautan,dibuat_pada)
  SELECT m.id,a.id,'permintaan_teman',LEFT(CONCAT(a.nama,' mengirim permintaan pertemanan.'),255),
  CONCAT('teman.php?ref=permintaan_teman-',NEW.id),CURRENT_TIMESTAMP
  FROM mahasiswa m JOIN mahasiswa a ON a.id=NEW.pengirim_id
  WHERE m.id=NEW.penerima_id AND m.id<>a.id AND m.status='aktif' AND a.status='aktif' AND m.notif_pertemanan=1
  ON DUPLICATE KEY UPDATE id=notifikasi.id;
  END IF;
END
$$
DELIMITER ;
-- Peralihan status menunggu menjadi diterima membuat notifikasi pengirim; perubahan dari menunggu menutup notifikasi permintaan.
DELIMITER $$
CREATE TRIGGER `sehati_nf_teman_terima` AFTER UPDATE ON `pertemanan` FOR EACH ROW BEGIN
  IF OLD.status='menunggu' AND NEW.status='diterima' THEN
  INSERT INTO notifikasi (mahasiswa_id,pelaku_id,jenis,isi,tautan,dibuat_pada)
  SELECT m.id,a.id,'teman_diterima',LEFT(CONCAT(a.nama,' menerima permintaan pertemananmu.'),255),
  CONCAT('teman.php?ref=teman_diterima-',NEW.id),CURRENT_TIMESTAMP
  FROM mahasiswa m JOIN mahasiswa a ON a.id=NEW.penerima_id
  WHERE m.id=NEW.pengirim_id AND m.id<>a.id AND m.status='aktif' AND a.status='aktif' AND m.notif_pertemanan=1
  ON DUPLICATE KEY UPDATE id=notifikasi.id;
  END IF;
  IF OLD.status='menunggu' AND NEW.status<>'menunggu' THEN
    UPDATE notifikasi SET sudah_dibaca=1 WHERE mahasiswa_id=NEW.penerima_id AND jenis='permintaan_teman' AND tautan=CONCAT('teman.php?ref=permintaan_teman-',NEW.id);
  END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur tabel `pesan`
-- Isi percakapan pribadi, identitas pengirim dan penerima, waktu kirim, serta waktu dibaca.
--

CREATE TABLE `pesan` (
  `id` int(11) NOT NULL,
  `pengirim_id` int(11) NOT NULL,
  `penerima_id` int(11) NOT NULL,
  `isi` text NOT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  `dibaca_pada` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `pesan`:
--   `pengirim_id`
--       `mahasiswa` -> `id`
--   `penerima_id`
--       `mahasiswa` -> `id`
--

--
--


--
-- Trigger `pesan`
--
-- Pesan baru yang belum dibaca membuat notifikasi untuk penerima aktif yang mengizinkan notifikasi pesan.
DELIMITER $$
CREATE TRIGGER `sehati_nf_pesan` AFTER INSERT ON `pesan` FOR EACH ROW BEGIN
  INSERT INTO notifikasi (mahasiswa_id,pelaku_id,jenis,isi,tautan,dibuat_pada)
  SELECT m.id,a.id,'pesan',LEFT(CONCAT(a.nama,' mengirim pesan baru.'),255),
  CONCAT('pesan.php?teman=',a.id,'&ref=pesan-',NEW.id),CURRENT_TIMESTAMP
  FROM mahasiswa m JOIN mahasiswa a ON a.id=NEW.pengirim_id
  WHERE m.id=NEW.penerima_id AND m.id<>a.id AND m.status='aktif' AND a.status='aktif' AND m.notif_pesan=1 AND NEW.dibaca_pada IS NULL
  ON DUPLICATE KEY UPDATE id=notifikasi.id;
END
$$
DELIMITER ;
-- Saat pesan pertama kali dibaca, notifikasi terkait turut ditandai dibaca.
DELIMITER $$
CREATE TRIGGER `sehati_nf_pesan_baca` AFTER UPDATE ON `pesan` FOR EACH ROW BEGIN
  IF OLD.dibaca_pada IS NULL AND NEW.dibaca_pada IS NOT NULL THEN
    UPDATE notifikasi SET sudah_dibaca=1 WHERE mahasiswa_id=NEW.penerima_id AND jenis='pesan' AND tautan=CONCAT('pesan.php?teman=',NEW.pengirim_id,'&ref=pesan-',NEW.id);
  END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur tabel `postingan`
-- Konten Beranda, referensi induk utas, penulis, kategori, dan visibilitas.
--

CREATE TABLE `postingan` (
  `id` int(11) NOT NULL,
  `induk_id` int(11) DEFAULT NULL,
  `mahasiswa_id` int(11) NOT NULL,
  `kategori` varchar(20) NOT NULL,
  `isi` text NOT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `disembunyikan` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `postingan`:
--

--
--


-- --------------------------------------------------------

--
-- Struktur tabel `ruang_komunitas`
-- Identitas ruang, pembuat, kategori, deskripsi, dan jadwal belajar.
--

CREATE TABLE `ruang_komunitas` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `pembuat_id` bigint(20) UNSIGNED NOT NULL,
  `nama` varchar(80) NOT NULL,
  `deskripsi` varchar(240) NOT NULL,
  `jadwal` varchar(100) NOT NULL,
  `mulai_pada` datetime DEFAULT NULL,
  `selesai_pada` datetime DEFAULT NULL,
  `kategori` varchar(24) NOT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `ruang_komunitas`:
--

--
--


-- --------------------------------------------------------

--
-- Struktur tabel `saran_masukan`
-- Masukan mahasiswa kepada admin dan status pembacaan.
--

CREATE TABLE `saran_masukan` (
  `id` int(11) NOT NULL,
  `mahasiswa_id` int(11) NOT NULL,
  `kategori` varchar(30) NOT NULL,
  `judul` varchar(80) NOT NULL,
  `isi` text NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'belum_dibaca',
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  `dibaca_pada` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `saran_masukan`:
--   `mahasiswa_id`
--       `mahasiswa` -> `id`
--

--
--


-- --------------------------------------------------------

--
-- Struktur tabel `suka_postingan`
-- Relasi reaksi suka antara mahasiswa dan postingan.
--

CREATE TABLE `suka_postingan` (
  `id` int(11) NOT NULL,
  `postingan_id` int(11) NOT NULL,
  `mahasiswa_id` int(11) NOT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `suka_postingan`:
--   `postingan_id`
--       `postingan` -> `id`
--   `mahasiswa_id`
--       `mahasiswa` -> `id`
--

--
--


--
-- Trigger `suka_postingan`
--
-- Reaksi pada postingan yang terlihat menghasilkan notifikasi penulis jika pelaku berbeda dan preferensi aktif.
DELIMITER $$
CREATE TRIGGER `sehati_nf_suka` AFTER INSERT ON `suka_postingan` FOR EACH ROW BEGIN
  INSERT INTO notifikasi (mahasiswa_id,pelaku_id,jenis,isi,tautan,dibuat_pada)
  SELECT penerima.id, pelaku.id, 'suka', LEFT(CONCAT(pelaku.nama,' menyukai postinganmu.'),255),
  CONCAT('Home.php?utas=',COALESCE(p.induk_id,p.id),'&ref=suka-',NEW.id,'#postingan-',p.id), CURRENT_TIMESTAMP
  FROM postingan p JOIN mahasiswa penerima ON penerima.id=p.mahasiswa_id
  JOIN mahasiswa pelaku ON pelaku.id=NEW.mahasiswa_id
  WHERE p.id=NEW.postingan_id AND p.disembunyikan=0 AND penerima.id<>pelaku.id
    AND penerima.status='aktif' AND penerima.notif_reaksi=1
    AND pelaku.status='aktif'
  ON DUPLICATE KEY UPDATE id=notifikasi.id;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur tabel `tanda_topik`
-- Penanda reaksi diskusi, termasuk nilai simpan yang dipertahankan dari skema lama.
--

CREATE TABLE `tanda_topik` (
  `topik_id` bigint(20) UNSIGNED NOT NULL,
  `mahasiswa_id` bigint(20) UNSIGNED NOT NULL,
  `jenis` enum('suka','simpan') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `tanda_topik`:
--

--
--


--
-- Trigger `tanda_topik`
--
-- Reaksi suka diskusi membuat atau memperbarui notifikasi penulis yang masih memiliki akses ruang.
DELIMITER $$
CREATE TRIGGER `sehati_nf_ruang_suka` AFTER INSERT ON `tanda_topik` FOR EACH ROW BEGIN
  IF NEW.jenis='suka' THEN
  INSERT INTO notifikasi (mahasiswa_id,pelaku_id,jenis,isi,tautan,dibuat_pada)
  SELECT m.id,a.id,'ruang_suka',LEFT(CONCAT(a.nama,' menyukai diskusimu di Ruang Belajar.'),255),
  CONCAT('ruang-belajar.php?ruang=',r.id,'&ref=ruang_suka-',t.id,'-',a.id,'#topik-',t.id),CURRENT_TIMESTAMP
  FROM topik_belajar t JOIN ruang_komunitas r ON r.id=t.ruang_id
  JOIN mahasiswa m ON m.id=t.mahasiswa_id JOIN mahasiswa a ON a.id=NEW.mahasiswa_id
  WHERE t.id=NEW.topik_id AND m.id<>a.id AND m.status='aktif' AND a.status='aktif'
    AND m.notif_ruang=1 AND m.notif_reaksi=1
    AND (m.id=r.pembuat_id OR EXISTS(SELECT 1 FROM anggota_ruang ar WHERE ar.ruang_id=r.id AND ar.mahasiswa_id=m.id))
  ON DUPLICATE KEY UPDATE sudah_dibaca=0, dibuat_pada=VALUES(dibuat_pada), isi=VALUES(isi);
  END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur tabel `topik_belajar`
-- Diskusi pada ruang belajar beserta penulis, judul, kategori, isi, dan waktu.
--

CREATE TABLE `topik_belajar` (
  `id` int(11) NOT NULL,
  `ruang_id` bigint(20) UNSIGNED DEFAULT NULL,
  `mahasiswa_id` int(11) NOT NULL,
  `kategori` varchar(30) NOT NULL,
  `judul` varchar(80) NOT NULL,
  `isi` text NOT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- HUBUNGAN RELASI UNTUK TABEL `topik_belajar`:
--   `ruang_id`
--       `ruang_komunitas` -> `id`
--   `mahasiswa_id`
--       `mahasiswa` -> `id`
--

--
--


--
-- Trigger `topik_belajar`
--
-- Diskusi baru memberi notifikasi kepada pemilik dan anggota aktif lain yang mengaktifkan notifikasi ruang.
DELIMITER $$
CREATE TRIGGER `sehati_nf_ruang_post` AFTER INSERT ON `topik_belajar` FOR EACH ROW BEGIN
  INSERT INTO notifikasi (mahasiswa_id,pelaku_id,jenis,isi,tautan,dibuat_pada)
  SELECT m.id,a.id,'ruang_post',LEFT(CONCAT(a.nama,' membuat postingan di ruang ',r.nama,'.'),255),
  CONCAT('ruang-belajar.php?ruang=',r.id,'&ref=ruang_post-',NEW.id,'#topik-',NEW.id),CURRENT_TIMESTAMP
  FROM ruang_komunitas r JOIN mahasiswa a ON a.id=NEW.mahasiswa_id
  JOIN mahasiswa m ON (m.id=r.pembuat_id OR EXISTS(SELECT 1 FROM anggota_ruang ar WHERE ar.ruang_id=r.id AND ar.mahasiswa_id=m.id))
  WHERE r.id=NEW.ruang_id AND m.id<>a.id AND a.status='aktif' AND m.status='aktif' AND m.notif_ruang=1
  ON DUPLICATE KEY UPDATE id=notifikasi.id;
END
$$
DELIMITER ;

--
-- Indeks dan kunci untuk tabel hasil ekspor
--

--
-- Indeks untuk tabel `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indeks untuk tabel `aktivitas_pesan`
--
ALTER TABLE `aktivitas_pesan`
  ADD PRIMARY KEY (`mahasiswa_id`);

--
-- Indeks untuk tabel `anggota_ruang`
--
ALTER TABLE `anggota_ruang`
  ADD PRIMARY KEY (`ruang_id`,`mahasiswa_id`),
  ADD KEY `anggota_mahasiswa` (`mahasiswa_id`);

--
-- Indeks untuk tabel `balasan_topik`
--
ALTER TABLE `balasan_topik`
  ADD PRIMARY KEY (`id`),
  ADD KEY `topik_id` (`topik_id`),
  ADD KEY `mahasiswa_id` (`mahasiswa_id`);

--
-- Indeks untuk tabel `batas_aktivitas`
--
ALTER TABLE `batas_aktivitas`
  ADD PRIMARY KEY (`kunci`),
  ADD KEY `idx_batas_mulai` (`mulai`);

--
-- Indeks untuk tabel `komentar`
--
ALTER TABLE `komentar`
  ADD PRIMARY KEY (`id`),
  ADD KEY `postingan_id` (`postingan_id`),
  ADD KEY `mahasiswa_id` (`mahasiswa_id`),
  ADD KEY `induk_id` (`induk_id`);

--
-- Indeks untuk tabel `laporan_bantuan`
--
ALTER TABLE `laporan_bantuan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `nim` (`nim`);

--
-- Indeks untuk tabel `laporan_konten`
--
ALTER TABLE `laporan_konten`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unik_laporan` (`postingan_id`,`pelapor_id`),
  ADD KEY `pelapor_id` (`pelapor_id`);

--
-- Indeks untuk tabel `mahasiswa`
--
ALTER TABLE `mahasiswa`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nim` (`nim`);

--
-- Indeks untuk tabel `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unik_notifikasi` (`mahasiswa_id`,`jenis`,`tautan`),
  ADD KEY `mahasiswa_id` (`mahasiswa_id`,`sudah_dibaca`),
  ADD KEY `pelaku_id` (`pelaku_id`);

--
-- Indeks untuk tabel `pengumuman`
--
ALTER TABLE `pengumuman`
  ADD PRIMARY KEY (`id`),
  ADD KEY `admin_id` (`admin_id`);

--
-- Indeks untuk tabel `pertemanan`
--
ALTER TABLE `pertemanan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unik_permintaan` (`pengirim_id`,`penerima_id`),
  ADD KEY `penerima_id` (`penerima_id`);

--
-- Indeks untuk tabel `pesan`
--
ALTER TABLE `pesan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pengirim_id` (`pengirim_id`,`penerima_id`),
  ADD KEY `penerima_id` (`penerima_id`,`pengirim_id`);

--
-- Indeks untuk tabel `postingan`
--
ALTER TABLE `postingan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `mahasiswa_id` (`mahasiswa_id`);

--
-- Indeks untuk tabel `ruang_komunitas`
--
ALTER TABLE `ruang_komunitas`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `saran_masukan`
--
ALTER TABLE `saran_masukan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `mahasiswa_id` (`mahasiswa_id`);

--
-- Indeks untuk tabel `suka_postingan`
--
ALTER TABLE `suka_postingan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unik_suka` (`postingan_id`,`mahasiswa_id`),
  ADD KEY `mahasiswa_id` (`mahasiswa_id`);

--
-- Indeks untuk tabel `tanda_topik`
--
ALTER TABLE `tanda_topik`
  ADD PRIMARY KEY (`topik_id`,`mahasiswa_id`,`jenis`),
  ADD KEY `koleksi_mahasiswa` (`mahasiswa_id`,`jenis`);

--
-- Indeks untuk tabel `topik_belajar`
--
ALTER TABLE `topik_belajar`
  ADD PRIMARY KEY (`id`),
  ADD KEY `mahasiswa_id` (`mahasiswa_id`),
  ADD KEY `idx_topik_ruang` (`ruang_id`,`dibuat_pada`);

--
-- Penomoran otomatis untuk tabel hasil ekspor
--

--
-- AUTO_INCREMENT untuk tabel `admin`
--
ALTER TABLE `admin`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `balasan_topik`
--
ALTER TABLE `balasan_topik`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `komentar`
--
ALTER TABLE `komentar`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `laporan_bantuan`
--
ALTER TABLE `laporan_bantuan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `laporan_konten`
--
ALTER TABLE `laporan_konten`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `mahasiswa`
--
ALTER TABLE `mahasiswa`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `notifikasi`
--
ALTER TABLE `notifikasi`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `pengumuman`
--
ALTER TABLE `pengumuman`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `pertemanan`
--
ALTER TABLE `pertemanan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `pesan`
--
ALTER TABLE `pesan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `postingan`
--
ALTER TABLE `postingan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `ruang_komunitas`
--
ALTER TABLE `ruang_komunitas`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `saran_masukan`
--
ALTER TABLE `saran_masukan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `suka_postingan`
--
ALTER TABLE `suka_postingan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `topik_belajar`
--
ALTER TABLE `topik_belajar`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Relasi foreign key untuk menjaga keterkaitan data
--

--
-- Ketidakleluasaan untuk tabel `anggota_ruang`
--
ALTER TABLE `anggota_ruang`
  ADD CONSTRAINT `anggota_ruang_ibfk_1` FOREIGN KEY (`ruang_id`) REFERENCES `ruang_komunitas` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `balasan_topik`
--
ALTER TABLE `balasan_topik`
  ADD CONSTRAINT `balasan_topik_ibfk_1` FOREIGN KEY (`topik_id`) REFERENCES `topik_belajar` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `balasan_topik_ibfk_2` FOREIGN KEY (`mahasiswa_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `komentar`
--
ALTER TABLE `komentar`
  ADD CONSTRAINT `komentar_ibfk_1` FOREIGN KEY (`postingan_id`) REFERENCES `postingan` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `komentar_ibfk_2` FOREIGN KEY (`mahasiswa_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `komentar_ibfk_3` FOREIGN KEY (`induk_id`) REFERENCES `komentar` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `laporan_konten`
--
ALTER TABLE `laporan_konten`
  ADD CONSTRAINT `laporan_konten_ibfk_1` FOREIGN KEY (`postingan_id`) REFERENCES `postingan` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `laporan_konten_ibfk_2` FOREIGN KEY (`pelapor_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD CONSTRAINT `notifikasi_ibfk_1` FOREIGN KEY (`mahasiswa_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `notifikasi_ibfk_2` FOREIGN KEY (`pelaku_id`) REFERENCES `mahasiswa` (`id`) ON DELETE SET NULL;

--
-- Ketidakleluasaan untuk tabel `pertemanan`
--
ALTER TABLE `pertemanan`
  ADD CONSTRAINT `pertemanan_ibfk_1` FOREIGN KEY (`pengirim_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pertemanan_ibfk_2` FOREIGN KEY (`penerima_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `pesan`
--
ALTER TABLE `pesan`
  ADD CONSTRAINT `pesan_ibfk_1` FOREIGN KEY (`pengirim_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pesan_ibfk_2` FOREIGN KEY (`penerima_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `saran_masukan`
--
ALTER TABLE `saran_masukan`
  ADD CONSTRAINT `saran_masukan_ibfk_1` FOREIGN KEY (`mahasiswa_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `suka_postingan`
--
ALTER TABLE `suka_postingan`
  ADD CONSTRAINT `suka_postingan_ibfk_1` FOREIGN KEY (`postingan_id`) REFERENCES `postingan` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `suka_postingan_ibfk_2` FOREIGN KEY (`mahasiswa_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE;

--
-- Ketidakleluasaan untuk tabel `topik_belajar`
--
ALTER TABLE `topik_belajar`
  ADD CONSTRAINT `fk_topik_ruang` FOREIGN KEY (`ruang_id`) REFERENCES `ruang_komunitas` (`id`),
  ADD CONSTRAINT `topik_belajar_ibfk_1` FOREIGN KEY (`mahasiswa_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE;
-- Pemeriksaan relasi diaktifkan kembali setelah proses impor.
SET FOREIGN_KEY_CHECKS=1;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
