
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return 'Rp' . number_format((float)$angka, 0, ',', '.');
}

$pesan = '';
$error = '';
$tarifDenda = 2000;

/* =========================================
   CETAK STRUK PENGEMBALIAN 58 MM
========================================= */
if (isset($_GET['cetak'])) {
    $idCetak = (int)$_GET['cetak'];

    if ($idCetak <= 0) {
        exit('ID pengembalian tidak valid.');
    }

    $stmtCetak = $pdo->prepare("
        SELECT
            pg.id_pengembalian,
            pg.id_peminjaman,
            pg.tgl_kembali,
            pg.kondisi_kembali,
            pg.hari_terlambat,
            pg.denda,
            pg.catatan,
            u.nama_lengkap,
            u.username,
            pt.nama_lengkap AS nama_petugas,
            b.nama_barang,
            b.kode_barang,
            p.jumlah,
            p.tgl_pinjam,
            p.tgl_kembali_rencana
        FROM pengembalian pg
        INNER JOIN peminjaman p ON pg.id_peminjaman = p.id_peminjaman
        INNER JOIN users u ON p.id_user = u.id_user
        LEFT JOIN users pt ON pg.id_petugas = pt.id_user
        INNER JOIN barang b ON p.id_barang = b.id_barang
        WHERE pg.id_pengembalian = ?
        LIMIT 1
    ");

    $stmtCetak->execute([$idCetak]);
    $struk = $stmtCetak->fetch(PDO::FETCH_ASSOC);

    if (!$struk) {
        exit('Data pengembalian tidak ditemukan.');
    }
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Struk Pengembalian #<?= (int)$struk['id_pengembalian'] ?></title>
        <style>
            * { box-sizing: border-box; }
            body {
                margin: 0;
                padding: 20px;
                background: #f1f5f9;
                color: #000;
                font-family: Arial, sans-serif;
            }
            .toolbar {
                width: 58mm;
                max-width: 100%;
                margin: 0 auto 15px;
                display: flex;
                gap: 8px;
            }
            .toolbar button {
                flex: 1;
                border: none;
                padding: 10px;
                border-radius: 5px;
                background: #2563eb;
                color: white;
                font-weight: bold;
                cursor: pointer;
            }
            .toolbar .back { background: #64748b; }
            .receipt {
                width: 58mm;
                max-width: 58mm;
                margin: 0 auto;
                padding: 3mm 2mm;
                background: white;
                font-size: 10px;
                line-height: 1.5;
                overflow-wrap: anywhere;
            }
            .center { text-align: center; }
            .store-name {
                font-size: 16px;
                font-weight: bold;
                letter-spacing: .5px;
            }
            .subtitle { font-size: 9px; }
            .line {
                border-top: 1px dashed #000;
                margin: 8px 0;
            }
            .data {
                display: flex;
                justify-content: space-between;
                gap: 5px;
                margin: 3px 0;
            }
            .data span:first-child { flex: 1; }
            .data span:last-child {
                text-align: right;
                font-weight: bold;
            }
            .item-name {
                font-weight: bold;
                margin: 5px 0;
            }
            .total {
                font-size: 12px;
                font-weight: bold;
            }
            .note { overflow-wrap: anywhere; }
            .footer {
                text-align: center;
                margin-top: 12px;
                font-size: 9px;
            }
            @page {
                size: 58mm auto;
                margin: 0;
            }
            @media print {
                html, body {
                    width: 58mm;
                    margin: 0;
                    padding: 0;
                    background: white;
                }
                .toolbar { display: none !important; }
                .receipt {
                    width: 58mm;
                    max-width: 58mm;
                    margin: 0;
                    padding: 3mm 2mm;
                }
            }
        </style>
    </head>
    <body>
        <div class="toolbar">
            <button class="back" onclick="window.close()">Tutup</button>
            <button onclick="window.print()">Cetak Struk</button>
        </div>

        <div class="receipt">
            <div class="center">
                <div class="store-name">PINJAMBARANG</div>
                <div class="subtitle">SISTEM INFORMASI INVENTARIS</div>
                <div class="subtitle">BUKTI PENGEMBALIAN BARANG</div>
            </div>

            <div class="line"></div>

            <div class="data">
                <span>No. Pengembalian</span>
                <span>#<?= (int)$struk['id_pengembalian'] ?></span>
            </div>
            <div class="data">
                <span>No. Peminjaman</span>
                <span>#<?= (int)$struk['id_peminjaman'] ?></span>
            </div>
            <div class="data">
                <span>Tanggal Kembali</span>
                <span><?= e(date('d-m-Y', strtotime($struk['tgl_kembali']))) ?></span>
            </div>

            <div class="line"></div>
            <strong>DATA PEMINJAM</strong>

            <div class="data">
                <span>Nama</span>
                <span><?= e($struk['nama_lengkap']) ?></span>
            </div>
            <div class="data">
                <span>Username</span>
                <span><?= e($struk['username']) ?></span>
            </div>

            <div class="line"></div>
            <strong>DETAIL BARANG</strong>

            <div class="item-name"><?= e($struk['nama_barang']) ?></div>
            <div class="data">
                <span>Kode Barang</span>
                <span><?= e($struk['kode_barang']) ?></span>
            </div>
            <div class="data">
                <span>Jumlah</span>
                <span><?= (int)$struk['jumlah'] ?> unit</span>
            </div>
            <div class="data">
                <span>Tanggal Pinjam</span>
                <span><?= e(date('d-m-Y', strtotime($struk['tgl_pinjam']))) ?></span>
            </div>
            <div class="data">
                <span>Rencana Kembali</span>
                <span><?= e(date('d-m-Y', strtotime($struk['tgl_kembali_rencana']))) ?></span>
            </div>

            <div class="line"></div>
            <strong>PEMERIKSAAN BARANG</strong>

            <div class="data">
                <span>Kondisi</span>
                <span><?= e(ucwords($struk['kondisi_kembali'])) ?></span>
            </div>
            <div class="data">
                <span>Terlambat</span>
                <span><?= (int)$struk['hari_terlambat'] ?> hari</span>
            </div>
            <div class="data">
                <span>Tarif Denda</span>
                <span>Rp2.000/hari/unit</span>
            </div>

            <div class="line"></div>
            <div class="data total">
                <span>TOTAL DENDA</span>
                <span><?= rupiah($struk['denda']) ?></span>
            </div>

            <?php if (!empty($struk['catatan'])): ?>
                <div class="line"></div>
                <strong>CATATAN</strong>
                <div class="note"><?= nl2br(e($struk['catatan'])) ?></div>
            <?php endif; ?>

            <div class="line"></div>
            <div class="data">
                <span>Petugas</span>
                <span><?= e($struk['nama_petugas'] ?? '-') ?></span>
            </div>

            <div class="footer">
                <strong>TERIMA KASIH</strong>
                <br>Harap simpan struk ini sebagai
                <br>bukti pengembalian barang.
                <br><br>*** STRUK PENGEMBALIAN ***
            </div>
        </div>

        <script>
            window.addEventListener('load', function() {
                setTimeout(function() {
                    window.print();
                }, 500);
            });
        </script>
    </body>
    </html>
    <?php
    exit;
}

/* =========================================
   PROSES PENGEMBALIAN
========================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $idPeminjaman = (int)($_POST['id_peminjaman'] ?? 0);
        $kondisiKembali = trim($_POST['kondisi_kembali'] ?? '');
        $catatan = trim($_POST['catatan'] ?? '');

        try {
            if ($idPeminjaman <= 0 || $kondisiKembali === '') {
                throw new Exception('Lengkapi data pengembalian.');
            }

            $kondisiValid = ['baik', 'rusak ringan', 'rusak berat'];
            if (!in_array($kondisiKembali, $kondisiValid, true)) {
                throw new Exception('Kondisi barang tidak valid.');
            }

            $pdo->beginTransaction();

            // Kunci data peminjaman dan barang agar tidak diproses bersamaan.
            $stmt = $pdo->prepare("
                SELECT
                    p.id_peminjaman,
                    p.id_barang,
                    p.jumlah,
                    p.tgl_kembali_rencana,
                    p.status,
                    b.nama_barang
                FROM peminjaman p
                INNER JOIN barang b ON p.id_barang = b.id_barang
                WHERE p.id_peminjaman = ?
                FOR UPDATE
            ");
            $stmt->execute([$idPeminjaman]);
            $data = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$data) {
                throw new Exception('Data peminjaman tidak ditemukan.');
            }

            if ($data['status'] !== 'disetujui') {
                throw new Exception(
                    'Peminjaman tidak dapat dikembalikan. Status saat ini: ' .
                    $data['status']
                );
            }

            if (empty($data['tgl_kembali_rencana'])) {
                throw new Exception('Tanggal rencana pengembalian belum tersedia.');
            }

            if ((int)$data['jumlah'] <= 0) {
                throw new Exception('Jumlah barang pada peminjaman tidak valid.');
            }

            // Hitung keterlambatan.
            $tanggalRencana = new DateTime($data['tgl_kembali_rencana']);
            $tanggalSekarang = new DateTime(date('Y-m-d'));

            $hariTerlambat = 0;
            if ($tanggalSekarang > $tanggalRencana) {
                $hariTerlambat = (int)$tanggalRencana
                    ->diff($tanggalSekarang)->days;
            }

            // Denda Rp2.000 per hari per unit.
            $denda = $hariTerlambat * $tarifDenda * (int)$data['jumlah'];

            // Simpan data pengembalian.
            $stmt = $pdo->prepare("
                INSERT INTO pengembalian (
                    id_peminjaman,
                    id_petugas,
                    tgl_kembali,
                    kondisi_kembali,
                    hari_terlambat,
                    denda,
                    catatan
                ) VALUES (?, ?, CURDATE(), ?, ?, ?, ?)
            ");
            $stmt->execute([
                $idPeminjaman,
                $_SESSION['id_user'],
                $kondisiKembali,
                $hariTerlambat,
                $denda,
                $catatan
            ]);

            // Tambahkan stok barang kembali.
            $stmt = $pdo->prepare("
                UPDATE barang
                SET stok = stok + ?
                WHERE id_barang = ?
            ");
            $stmt->execute([
                (int)$data['jumlah'],
                (int)$data['id_barang']
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception('Stok barang gagal diperbarui.');
            }

            // Ubah status peminjaman.
            $stmt = $pdo->prepare("
                UPDATE peminjaman
                SET status = 'dikembalikan'
                WHERE id_peminjaman = ?
                  AND status = 'disetujui'
            ");
            $stmt->execute([$idPeminjaman]);

            // Verifikasi status langsung dari database.
            $stmtCek = $pdo->prepare("
                SELECT status
                FROM peminjaman
                WHERE id_peminjaman = ?
                LIMIT 1
            ");
            $stmtCek->execute([$idPeminjaman]);
            $statusTerbaru = $stmtCek->fetchColumn();

            if ($statusTerbaru !== 'dikembalikan') {
                throw new Exception(
                    'Status peminjaman gagal diubah. Status database saat ini: ' .
                    ($statusTerbaru ?: 'tidak ditemukan')
                );
            }

            $pdo->commit();

            $pesan = 'Pengembalian barang berhasil diproses. Denda: ' .
                rupiah($denda);

        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $ex->getMessage();
        }
    }
}

/* =========================================
   DAFTAR BARANG BELUM DIKEMBALIKAN
========================================= */
$stmt = $pdo->query("
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        u.nama_lengkap,
        u.username,
        b.nama_barang,
        b.kode_barang
    FROM peminjaman p
    INNER JOIN users u ON p.id_user = u.id_user
    INNER JOIN barang b ON p.id_barang = b.id_barang
    WHERE p.status = 'disetujui'
    ORDER BY p.tgl_kembali_rencana ASC
");
$belumKembali = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   RIWAYAT PENGEMBALIAN
========================================= */
$stmt = $pdo->query("
    SELECT
        pg.id_pengembalian,
        pg.id_peminjaman,
        pg.tgl_kembali,
        pg.kondisi_kembali,
        pg.hari_terlambat,
        pg.denda,
        pg.catatan,
        u.nama_lengkap,
        b.nama_barang,
        p.jumlah
    FROM pengembalian pg
    INNER JOIN peminjaman p ON pg.id_peminjaman = p.id_peminjaman
    INNER JOIN users u ON p.id_user = u.id_user
    INNER JOIN barang b ON p.id_barang = b.id_barang
    ORDER BY pg.id_pengembalian DESC
");
$riwayat = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   STATISTIK
========================================= */
$statistik = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(hari_terlambat > 0), 0) AS terlambat,
        COALESCE(SUM(denda), 0) AS total_denda
    FROM pengembalian
")->fetch(PDO::FETCH_ASSOC);

$totalBelumKembali = count($belumKembali);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pengembalian Barang | PinjamBarang</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * { font-family: 'Inter', sans-serif; }
        body { background: #f4f7fc; color: #1e293b; }

        .sidebar {
            width: 255px;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            background: white;
            border-right: 1px solid #e8edf5;
            padding: 25px 18px;
            z-index: 1000;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 35px;
            padding: 0 5px;
        }
        .brand-icon {
            width: 43px;
            height: 43px;
            border-radius: 13px;
            background: #2563eb;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
        }
        .brand-name { font-size: 17px; font-weight: 800; }
        .brand-sub { font-size: 10px; color: #94a3b8; }
        .menu-label {
            font-size: 10px;
            font-weight: 700;
            color: #94a3b8;
            margin: 22px 10px 10px;
            text-transform: uppercase;
        }
        .menu-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 13px;
            border-radius: 9px;
            color: #64748b;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 5px;
        }
        .menu-link:hover, .menu-link.active {
            background: #edf4ff;
            color: #2563eb;
        }
        .menu-link i { font-size: 17px; }
        .main { margin-left: 255px; padding: 30px; }
        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 28px;
        }
        .page-title { font-size: 23px; font-weight: 800; }
        .page-subtitle { color: #94a3b8; font-size: 12px; }
        .profile {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 12px;
            padding: 9px 14px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .profile-icon {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            background: #edf4ff;
            color: #2563eb;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .profile-name { font-size: 12px; font-weight: 700; }
        .profile-role { font-size: 10px; color: #94a3b8; }
        .stat-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 15px;
            padding: 21px;
            height: 100%;
        }
        .stat-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
            margin-bottom: 15px;
        }
        .blue { background: #edf4ff; color: #2563eb; }
        .orange { background: #fff4e8; color: #ea580c; }
        .green { background: #e9f9f0; color: #16a34a; }
        .purple { background: #f3edff; color: #9333ea; }
        .stat-number { font-size: 25px; font-weight: 800; }
        .stat-label { color: #94a3b8; font-size: 12px; }
        .content-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 15px;
            padding: 22px;
            margin-top: 25px;
        }
        .section-title { font-size: 15px; font-weight: 800; }
        .section-subtitle { font-size: 11px; color: #94a3b8; }
        .table { font-size: 12px; }
        .table thead th {
            background: #f8fafc;
            color: #64748b;
            padding: 14px;
            border: none;
            white-space: nowrap;
        }
        .table tbody td { padding: 14px; vertical-align: middle; }
        .badge { font-size: 10px; padding: 7px 9px; }
        .btn { font-size: 12px; font-weight: 600; }
        .form-label { font-size: 12px; font-weight: 600; }
        .form-control, .form-select {
            font-size: 13px;
            padding: 10px 12px;
            border-color: #e2e8f0;
        }
        @media(max-width: 900px) {
            .sidebar { width: 75px; }
            .brand-name, .brand-sub, .menu-link span, .menu-label {
                display: none;
            }
            .brand, .menu-link { justify-content: center; }
            .main { margin-left: 75px; }
        }
        @media(max-width: 576px) {
            .main { padding: 15px; }
            .profile-info { display: none; }
            .page-title { font-size: 19px; }
        }
    </style>
</head>

<body>

<aside class="sidebar">
    <div class="brand">
        <div class="brand-icon"><i class="bi bi-box-seam"></i></div>
        <div>
            <div class="brand-name">PinjamBarang</div>
            <div class="brand-sub">Sistem Inventaris</div>
        </div>
    </div>

    <div class="menu-label">Menu Utama</div>

    <a href="dashboard.php" class="menu-link">
        <i class="bi bi-grid"></i><span>Dashboard</span>
    </a>
    <a href="users.php" class="menu-link">
        <i class="bi bi-people"></i><span>Data Pengguna</span>
    </a>
    <a href="kategori.php" class="menu-link">
        <i class="bi bi-tags"></i><span>Kategori Barang</span>
    </a>
    <a href="barang.php" class="menu-link">
        <i class="bi bi-box-seam"></i><span>Data Barang</span>
    </a>
    <a href="peminjaman.php" class="menu-link">
        <i class="bi bi-arrow-left-right"></i><span>Data Peminjaman</span>
    </a>
    <a href="pengembalian.php" class="menu-link active">
        <i class="bi bi-arrow-counterclockwise"></i><span>Pengembalian Barang</span>
    </a>
    <a href="laporan.php" class="menu-link">
        <i class="bi bi-file-earmark-bar-graph"></i><span>Laporan</span>
    </a>
    <a href="backup_restore.php" class="menu-link">
    <i class="bi bi-database"></i>
    <span>Backup & Restore</span>
        </a>
    <a href="log.php" class="menu-link">
        <i class="bi bi-clock-history"></i><span>Log Aktivitas</span>
    </a>

    <div class="menu-label">Akun</div>
    <a href="../auth/logout.php" class="menu-link">
        <i class="bi bi-box-arrow-left"></i><span>Keluar</span>
    </a>
</aside>

<main class="main">
    <div class="topbar">
        <div>
            <div class="page-title">Pengembalian Barang</div>
            <div class="page-subtitle">Kelola proses pengembalian inventaris</div>
        </div>

        <div class="profile">
            <div class="profile-icon"><i class="bi bi-person-fill"></i></div>
            <div class="profile-info">
                <div class="profile-name">
                    <?= e($_SESSION['nama_lengkap'] ?? 'Administrator') ?>
                </div>
                <div class="profile-role">Administrator</div>
            </div>
        </div>
    </div>

    <?php if ($pesan): ?>
        <div class="alert alert-success">
            <i class="bi bi-check-circle me-1"></i><?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <div class="row g-3">
        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="stat-icon blue"><i class="bi bi-clipboard-check"></i></div>
                <div class="stat-number"><?= (int)$statistik['total'] ?></div>
                <div class="stat-label">Total Pengembalian</div>
            </div>
        </div>

        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="stat-icon orange"><i class="bi bi-hourglass-split"></i></div>
                <div class="stat-number"><?= $totalBelumKembali ?></div>
                <div class="stat-label">Belum Dikembalikan</div>
            </div>
        </div>

        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="stat-icon purple"><i class="bi bi-calendar-x"></i></div>
                <div class="stat-number"><?= (int)$statistik['terlambat'] ?></div>
                <div class="stat-label">Terlambat</div>
            </div>
        </div>

        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="stat-icon green"><i class="bi bi-cash-stack"></i></div>
                <div class="stat-number" style="font-size:20px">
                    <?= rupiah($statistik['total_denda']) ?>
                </div>
                <div class="stat-label">Total Denda</div>
            </div>
        </div>
    </div>

    <!-- BARANG BELUM DIKEMBALIKAN -->
    <div class="content-card">
        <div class="mb-4">
            <div class="section-title">Barang Belum Dikembalikan</div>
            <div class="section-subtitle">
                Pilih pengajuan untuk memproses pengembalian
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$belumKembali): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">
                            Tidak ada barang yang menunggu pengembalian.
                        </td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($belumKembali as $i => $p): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td>
                            <strong><?= e($p['nama_lengkap']) ?></strong>
                            <div class="text-muted small">@<?= e($p['username']) ?></div>
                        </td>
                        <td>
                            <strong><?= e($p['nama_barang']) ?></strong>
                            <div class="text-muted small"><?= e($p['kode_barang']) ?></div>
                        </td>
                        <td><?= (int)$p['jumlah'] ?> unit</td>
                        <td><?= e($p['tgl_pinjam'] ?: '-') ?></td>
                        <td><?= e($p['tgl_kembali_rencana']) ?></td>
                        <td>
                            <button
                                type="button"
                                class="btn btn-sm btn-primary"
                                data-bs-toggle="modal"
                                data-bs-target="#modalKembali"
                                data-id="<?= (int)$p['id_peminjaman'] ?>"
                                data-barang="<?= e($p['nama_barang']) ?>"
                                data-peminjam="<?= e($p['nama_lengkap']) ?>"
                                data-jumlah="<?= (int)$p['jumlah'] ?>"
                                data-rencana="<?= e($p['tgl_kembali_rencana']) ?>"
                            >
                                <i class="bi bi-arrow-counterclockwise me-1"></i>
                                Kembalikan
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- RIWAYAT PENGEMBALIAN -->
    <div class="content-card">
        <div class="mb-4">
            <div class="section-title">Riwayat Pengembalian</div>
            <div class="section-subtitle">
                Daftar barang yang sudah dikembalikan
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Kembali</th>
                        <th>Kondisi</th>
                        <th>Terlambat</th>
                        <th>Denda</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$riwayat): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">
                            Belum ada riwayat pengembalian.
                        </td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($riwayat as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= e($r['nama_lengkap']) ?></td>
                        <td><?= e($r['nama_barang']) ?></td>
                        <td><?= (int)$r['jumlah'] ?> unit</td>
                        <td><?= e($r['tgl_kembali']) ?></td>
                        <td><?= e(ucwords($r['kondisi_kembali'])) ?></td>
                        <td>
                            <?php if ((int)$r['hari_terlambat'] > 0): ?>
                                <span class="badge bg-warning text-dark">
                                    <?= (int)$r['hari_terlambat'] ?> hari
                                </span>
                            <?php else: ?>
                                <span class="badge bg-success">Tepat waktu</span>
                            <?php endif; ?>
                        </td>
                        <td><strong><?= rupiah($r['denda']) ?></strong></td>
                        <td>
                            <a
                                href="pengembalian.php?cetak=<?= (int)$r['id_pengembalian'] ?>"
                                target="_blank"
                                class="btn btn-sm btn-primary"
                            >
                                <i class="bi bi-printer me-1"></i>Cetak Struk
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<!-- MODAL PENGEMBALIAN -->
<div class="modal fade" id="modalKembali" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Proses Pengembalian</h5>
                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>
                </div>

                <div class="modal-body">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >
                    <input
                        type="hidden"
                        name="id_peminjaman"
                        id="id_peminjaman"
                    >

                    <div class="bg-light rounded-3 p-3 mb-3">
                        <div class="small text-muted">Peminjam</div>
                        <div class="fw-bold" id="nama_peminjam"></div>

                        <div class="small text-muted mt-2">Barang</div>
                        <div class="fw-bold" id="nama_barang"></div>

                        <div class="small text-muted mt-2">Jumlah</div>
                        <div class="fw-bold" id="jumlah_barang"></div>

                        <div class="small text-muted mt-2">Rencana Kembali</div>
                        <div class="fw-bold" id="tanggal_rencana"></div>
                    </div>

                    <div class="alert alert-info small">
                        Denda keterlambatan: Rp2.000 per hari per unit.
                        Perhitungan dilakukan otomatis saat pengembalian disimpan.
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Kondisi Barang Saat Kembali</label>
                        <select name="kondisi_kembali" class="form-select" required>
                            <option value="">Pilih kondisi</option>
                            <option value="baik">Baik</option>
                            <option value="rusak ringan">Rusak Ringan</option>
                            <option value="rusak berat">Rusak Berat</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Catatan</label>
                        <textarea
                            name="catatan"
                            class="form-control"
                            rows="3"
                            placeholder="Catatan tambahan (opsional)"
                        ></textarea>
                    </div>
                </div>

                <div class="modal-footer">
                    <button
                        type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal"
                    >Batal</button>

                    <button type="submit" class="btn btn-primary">
                        Simpan Pengembalian
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.getElementById('modalKembali').addEventListener('show.bs.modal', function(event) {
    const button = event.relatedTarget;

    document.getElementById('id_peminjaman').value = button.dataset.id;
    document.getElementById('nama_peminjam').textContent = button.dataset.peminjam;
    document.getElementById('nama_barang').textContent = button.dataset.barang;
    document.getElementById('jumlah_barang').textContent = button.dataset.jumlah + ' unit';
    document.getElementById('tanggal_rencana').textContent = button.dataset.rencana;
});
</script>

</body>
</html>
