-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 07 Des 2026 pada 04.38
-- Versi server: 10.11.16-MariaDB
-- Versi PHP: 8.3.36

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Basis data: `db_peminjaman_barang`
--

DELIMITER $$
--
-- Prosedur
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_ajukan_peminjaman` (IN `p_id_user` INT, IN `p_id_barang` INT, IN `p_jumlah` INT, IN `p_tgl_pinjam` DATE, IN `p_tgl_kembali` DATE, IN `p_catatan` TEXT)   BEGIN
    DECLARE v_stok INT DEFAULT 0;
    DECLARE v_aktif INT DEFAULT 0;

    IF p_jumlah <= 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Jumlah peminjaman harus lebih dari 0';
    END IF;

    IF p_tgl_kembali < p_tgl_pinjam THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Tanggal kembali tidak valid';
    END IF;

    SELECT stok INTO v_stok
    FROM barang
    WHERE id_barang = p_id_barang;

    IF v_stok < p_jumlah THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Stok barang tidak mencukupi';
    END IF;

    SELECT fn_pinjam_aktif(p_id_user) INTO v_aktif;

    IF v_aktif >= 3 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Maksimal 3 peminjaman aktif';
    END IF;

    INSERT INTO peminjaman (
        id_user,
        id_barang,
        jumlah,
        tgl_pinjam,
        tgl_kembali_rencana,
        catatan
    )
    VALUES (
        p_id_user,
        p_id_barang,
        p_jumlah,
        p_tgl_pinjam,
        p_tgl_kembali,
        p_catatan
    );

    SELECT 'Pengajuan peminjaman berhasil' AS pesan;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_proses_pengembalian` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT, IN `p_tgl_kembali` DATE, IN `p_kondisi` VARCHAR(20), IN `p_catatan` TEXT)   BEGIN
    DECLARE v_rencana DATE;
    DECLARE v_jumlah INT;
    DECLARE v_status VARCHAR(20);
    DECLARE v_terlambat INT;
    DECLARE v_denda DECIMAL(12,2);

    SELECT tgl_kembali_rencana, jumlah, status
    INTO v_rencana, v_jumlah, v_status
    FROM peminjaman
    WHERE id_peminjaman = p_id_peminjaman;

    IF v_status <> 'disetujui' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Peminjaman belum disetujui atau sudah dikembalikan';
    END IF;

    SET v_terlambat = GREATEST(
        DATEDIFF(p_tgl_kembali, v_rencana),
        0
    );

    SET v_denda = fn_hitung_denda(
        v_rencana,
        p_tgl_kembali,
        v_jumlah
    );

    INSERT INTO pengembalian (
        id_peminjaman,
        id_petugas,
        tgl_kembali,
        kondisi_kembali,
        hari_terlambat,
        denda,
        catatan
    )
    VALUES (
        p_id_peminjaman,
        p_id_petugas,
        p_tgl_kembali,
        p_kondisi,
        v_terlambat,
        v_denda,
        p_catatan
    );

    SELECT
        'Pengembalian berhasil diproses' AS pesan,
        v_terlambat AS hari_terlambat,
        v_denda AS total_denda;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_setujui_peminjaman` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT)   BEGIN
    DECLARE v_id_barang INT;
    DECLARE v_jumlah INT;
    DECLARE v_stok INT;
    DECLARE v_status VARCHAR(20);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT id_barang, jumlah, status
    INTO v_id_barang, v_jumlah, v_status
    FROM peminjaman
    WHERE id_peminjaman = p_id_peminjaman
    FOR UPDATE;

    IF v_status <> 'menunggu' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Peminjaman bukan berstatus menunggu';
    END IF;

    SELECT stok INTO v_stok
    FROM barang
    WHERE id_barang = v_id_barang
    FOR UPDATE;

    IF v_stok < v_jumlah THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Stok barang tidak mencukupi';
    END IF;

    UPDATE barang
    SET stok = stok - v_jumlah
    WHERE id_barang = v_id_barang;

    UPDATE peminjaman
    SET status = 'disetujui',
        id_petugas = p_id_petugas
    WHERE id_peminjaman = p_id_peminjaman;

    COMMIT;

    SELECT 'Peminjaman berhasil disetujui' AS pesan;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_tolak_peminjaman` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT)   BEGIN
    UPDATE peminjaman
    SET status = 'ditolak',
        id_petugas = p_id_petugas
    WHERE id_peminjaman = p_id_peminjaman
      AND status = 'menunggu';

    IF ROW_COUNT() = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Peminjaman tidak ditemukan atau sudah diproses';
    END IF;

    SELECT 'Peminjaman berhasil ditolak' AS pesan;
END$$

--
-- Fungsi
--
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_hitung_denda` (`p_rencana` DATE, `p_kembali` DATE, `p_jumlah` INT) RETURNS DECIMAL(12,2) DETERMINISTIC BEGIN
    DECLARE v_terlambat INT DEFAULT 0;

    SET v_terlambat = GREATEST(
        DATEDIFF(p_kembali, p_rencana),
        0
    );

    RETURN v_terlambat * 2000 * p_jumlah;
END$$

CREATE DEFINER=`root`@`localhost` FUNCTION `fn_pinjam_aktif` (`p_id_user` INT) RETURNS INT(11) READS SQL DATA BEGIN
    DECLARE v_total INT DEFAULT 0;

    SELECT COUNT(*)
    INTO v_total
    FROM peminjaman
    WHERE id_user = p_id_user
    AND status IN ('menunggu', 'disetujui');

    RETURN v_total;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur dari tabel `barang`
--

CREATE TABLE `barang` (
  `id_barang` int(11) NOT NULL,
  `id_kategori` int(11) NOT NULL,
  `kode_barang` varchar(30) NOT NULL,
  `nama_barang` varchar(100) NOT NULL,
  `stok` int(11) NOT NULL DEFAULT 0,
  `kondisi` enum('baik','rusak ringan','rusak berat') DEFAULT 'baik',
  `keterangan` text DEFAULT NULL,
  `barcode` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `barang`
--

INSERT INTO `barang` (`id_barang`, `id_kategori`, `kode_barang`, `nama_barang`, `stok`, `kondisi`, `keterangan`, `barcode`) VALUES
(1, 1, 'BRG-001', 'Laptop Praktik', 10, 'baik', 'Laptop untuk praktik siswa', NULL),
(2, 1, 'BRG-002', 'Mouse USB', 15, 'baik', 'Mouse untuk komputer', NULL),
(3, 2, 'BRG-003', 'Router MikroTik', 5, 'baik', 'Perangkat jaringan', NULL),
(4, 2, 'BRG-004', 'Switch 8 Port', 6, 'baik', 'Switch jaringan', NULL),
(5, 2, 'BRG-005', 'Crimping Tool', 10, 'baik', 'Alat pemasangan konektor', NULL),
(6, 3, 'BRG-006', 'Multimeter Digital', 6, 'baik', 'Alat ukur listrik', NULL),
(7, 3, 'BRG-007', 'Solder Set', 5, 'rusak ringan', 'Peralatan menyolder', NULL),
(8, 4, 'BRG-008', 'Proyektor', 3, 'baik', 'Alat presentasi', NULL),
(9, 1, 'BRG-009', 'Keyboard USB', 5, 'baik', 'Keyboard untuk komputer', 'BRG-009');

--
-- Trigger `barang`
--
DELIMITER $$
CREATE TRIGGER `trg_barang_bu_cek_stok` BEFORE UPDATE ON `barang` FOR EACH ROW BEGIN
    IF NEW.stok < 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Stok barang tidak boleh negatif';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur dari tabel `kategori`
--

CREATE TABLE `kategori` (
  `id_kategori` int(11) NOT NULL,
  `nama_kategori` varchar(100) NOT NULL,
  `deskripsi` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `kategori`
--

INSERT INTO `kategori` (`id_kategori`, `nama_kategori`, `deskripsi`) VALUES
(1, 'Komputer', 'Peralatan komputer'),
(2, 'Jaringan', 'Peralatan jaringan komputer'),
(3, 'Elektronika', 'Peralatan elektronika'),
(4, 'Presentasi', 'Peralatan presentasi');

-- --------------------------------------------------------

--
-- Struktur dari tabel `log_aktivitas`
--

CREATE TABLE `log_aktivitas` (
  `id_log` int(11) NOT NULL,
  `id_user` int(11) DEFAULT NULL,
  `aktivitas` varchar(100) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `waktu` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `peminjaman`
--

CREATE TABLE `peminjaman` (
  `id_peminjaman` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `id_petugas` int(11) DEFAULT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `tgl_pengajuan` timestamp NULL DEFAULT current_timestamp(),
  `tgl_pinjam` date NOT NULL,
  `tgl_kembali_rencana` date NOT NULL,
  `status` enum('menunggu','disetujui','ditolak','dikembalikan') DEFAULT 'menunggu',
  `catatan` text DEFAULT NULL
) ;

--
-- Dumping data untuk tabel `peminjaman`
--

INSERT INTO `peminjaman` (`id_peminjaman`, `id_user`, `id_barang`, `id_petugas`, `jumlah`, `tgl_pengajuan`, `tgl_pinjam`, `tgl_kembali_rencana`, `status`, `catatan`) VALUES
(1, 4, 3, 2, 2, '2026-12-07 02:41:54', '2026-03-10', '2026-03-12', 'dikembalikan', 'Peminjaman untuk praktik jaringan'),
(2, 3, 1, NULL, 1, '2026-12-07 02:55:26', '2026-03-10', '2026-03-12', 'menunggu', 'Pengujian batas peminjaman 1'),
(3, 3, 2, NULL, 1, '2026-12-07 02:55:35', '2026-03-10', '2026-03-12', 'menunggu', 'Pengujian batas peminjaman 2'),
(4, 3, 3, NULL, 1, '2026-12-07 02:55:38', '2026-03-10', '2026-03-12', 'menunggu', 'Pengujian batas peminjaman 3');

--
-- Trigger `peminjaman`
--
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_ai_log` AFTER INSERT ON `peminjaman` FOR EACH ROW BEGIN
    INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
    VALUES (
        NEW.id_user,
        'Pengajuan Peminjaman',
        CONCAT('Peminjaman ID: ', NEW.id_peminjaman)
    );
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_au_log` AFTER UPDATE ON `peminjaman` FOR EACH ROW BEGIN
    IF OLD.status <> NEW.status THEN
        INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
        VALUES (
            NEW.id_user,
            'Perubahan Status Peminjaman',
            CONCAT(
                'Peminjaman ID: ', NEW.id_peminjaman,
                ', Status: ', OLD.status, ' menjadi ', NEW.status
            )
        );
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur dari tabel `pengembalian`
--

CREATE TABLE `pengembalian` (
  `id_pengembalian` int(11) NOT NULL,
  `id_peminjaman` int(11) NOT NULL,
  `id_petugas` int(11) NOT NULL,
  `tgl_kembali` date NOT NULL,
  `kondisi_kembali` enum('baik','rusak ringan','rusak berat') DEFAULT 'baik',
  `hari_terlambat` int(11) DEFAULT 0,
  `denda` decimal(12,2) DEFAULT 0.00,
  `catatan` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `pengembalian`
--

INSERT INTO `pengembalian` (`id_pengembalian`, `id_peminjaman`, `id_petugas`, `tgl_kembali`, `kondisi_kembali`, `hari_terlambat`, `denda`, `catatan`) VALUES
(1, 1, 2, '2026-03-16', 'baik', 4, 16000.00, 'Barang dikembalikan dalam kondisi baik');

--
-- Trigger `pengembalian`
--
DELIMITER $$
CREATE TRIGGER `trg_pengembalian_ai_log` AFTER INSERT ON `pengembalian` FOR EACH ROW BEGIN
    INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
    SELECT
        p.id_user,
        'Pengembalian Barang',
        CONCAT('Peminjaman ID: ', NEW.id_peminjaman)
    FROM peminjaman p
    WHERE p.id_peminjaman = NEW.id_peminjaman;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_pengembalian_ai_stok` AFTER INSERT ON `pengembalian` FOR EACH ROW BEGIN
    DECLARE v_id_barang INT;
    DECLARE v_jumlah INT;

    SELECT id_barang, jumlah
    INTO v_id_barang, v_jumlah
    FROM peminjaman
    WHERE id_peminjaman = NEW.id_peminjaman;

    UPDATE barang
    SET stok = stok + v_jumlah
    WHERE id_barang = v_id_barang;

    UPDATE peminjaman
    SET status = 'dikembalikan'
    WHERE id_peminjaman = NEW.id_peminjaman;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id_user` int(11) NOT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','petugas','peminjam') DEFAULT 'peminjam',
  `no_telp` varchar(20) DEFAULT NULL,
  `status` enum('aktif','nonaktif') DEFAULT 'aktif',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id_user`, `nama_lengkap`, `username`, `password`, `role`, `no_telp`, `status`, `created_at`) VALUES
(1, 'Administrator', 'admin', 'admin123', 'admin', NULL, 'aktif', '2026-12-07 02:30:03'),
(2, 'Petugas 1', 'petugas1', 'petugas123', 'petugas', NULL, 'aktif', '2026-12-07 02:30:03'),
(3, 'Siswa 1', 'siswa1', 'siswa123', 'peminjam', NULL, 'aktif', '2026-12-07 02:30:03'),
(4, 'Siswa 2', 'siswa2', 'siswa123', 'peminjam', NULL, 'aktif', '2026-12-07 02:30:03');

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `v_inventaris_barang`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `v_inventaris_barang` (
`id_barang` int(11)
,`kode_barang` varchar(30)
,`nama_barang` varchar(100)
,`stok` int(11)
,`sedang_dipinjam` decimal(32,0)
,`total_aset` decimal(33,0)
);

--
-- Indeks untuk tabel yang dibuang
--

--
-- Indeks untuk tabel `barang`
--
ALTER TABLE `barang`
  ADD PRIMARY KEY (`id_barang`),
  ADD UNIQUE KEY `kode_barang` (`kode_barang`),
  ADD KEY `fk_barang_kategori` (`id_kategori`),
  ADD KEY `idx_barang_nama` (`nama_barang`);

--
-- Indeks untuk tabel `kategori`
--
ALTER TABLE `kategori`
  ADD PRIMARY KEY (`id_kategori`),
  ADD UNIQUE KEY `nama_kategori` (`nama_kategori`);

--
-- Indeks untuk tabel `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD PRIMARY KEY (`id_log`),
  ADD KEY `fk_log_user` (`id_user`),
  ADD KEY `idx_log_waktu` (`waktu`);

--
-- Indeks untuk tabel `peminjaman`
--
ALTER TABLE `peminjaman`
  ADD PRIMARY KEY (`id_peminjaman`),
  ADD KEY `fk_peminjaman_user` (`id_user`),
  ADD KEY `fk_peminjaman_barang` (`id_barang`),
  ADD KEY `fk_peminjaman_petugas` (`id_petugas`),
  ADD KEY `idx_peminjaman_status` (`status`);

--
-- Indeks untuk tabel `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD PRIMARY KEY (`id_pengembalian`),
  ADD UNIQUE KEY `id_peminjaman` (`id_peminjaman`),
  ADD KEY `fk_pengembalian_petugas` (`id_petugas`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `barang`
--
ALTER TABLE `barang`
  MODIFY `id_barang` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT untuk tabel `kategori`
--
ALTER TABLE `kategori`
  MODIFY `id_kategori` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  MODIFY `id_log` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `peminjaman`
--
ALTER TABLE `peminjaman`
  MODIFY `id_peminjaman` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `pengembalian`
--
ALTER TABLE `pengembalian`
  MODIFY `id_pengembalian` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id_user` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

-- --------------------------------------------------------

--
-- Struktur untuk view `v_inventaris_barang`
--
DROP TABLE IF EXISTS `v_inventaris_barang`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_inventaris_barang`  AS SELECT `b`.`id_barang` AS `id_barang`, `b`.`kode_barang` AS `kode_barang`, `b`.`nama_barang` AS `nama_barang`, `b`.`stok` AS `stok`, coalesce(`p`.`sedang_dipinjam`,0) AS `sedang_dipinjam`, `b`.`stok`+ coalesce(`p`.`sedang_dipinjam`,0) AS `total_aset` FROM (`barang` `b` left join (select `peminjaman`.`id_barang` AS `id_barang`,sum(`peminjaman`.`jumlah`) AS `sedang_dipinjam` from `peminjaman` where `peminjaman`.`status` = 'disetujui' group by `peminjaman`.`id_barang`) `p` on(`b`.`id_barang` = `p`.`id_barang`)) ;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `barang`
--
ALTER TABLE `barang`
  ADD CONSTRAINT `fk_barang_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL;

--
-- Ketidakleluasaan untuk tabel `peminjaman`
--
ALTER TABLE `peminjaman`
  ADD CONSTRAINT `fk_peminjaman_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`),
  ADD CONSTRAINT `fk_peminjaman_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`),
  ADD CONSTRAINT `fk_peminjaman_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`);

--
-- Ketidakleluasaan untuk tabel `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD CONSTRAINT `fk_pengembalian_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`),
  ADD CONSTRAINT `fk_pengembalian_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
