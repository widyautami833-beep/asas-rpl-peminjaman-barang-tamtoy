
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return 'Rp' . number_format((float)$angka, 0, ',', '.');
}

/* =========================================
   FILTER TANGGAL
========================================= */

$dari = $_GET['dari'] ?? date('Y-m-01');
$sampai = $_GET['sampai'] ?? date('Y-m-d');

$validTanggal = function ($tanggal) {
    if (!is_string($tanggal)) {
        return false;
    }

    $d = DateTime::createFromFormat('!Y-m-d', $tanggal);

    return $d && $d->format('Y-m-d') === $tanggal;
};

if (
    !$validTanggal($dari) ||
    !$validTanggal($sampai) ||
    $dari > $sampai
) {
    $dari = date('Y-m-01');
    $sampai = date('Y-m-d');
}

/*
 * Batas akhir dibuat satu hari setelah tanggal selesai.
 * Ini penting karena tgl_pengajuan menggunakan DATETIME.
 */
$batasSampai = (new DateTime($sampai))
    ->modify('+1 day')
    ->format('Y-m-d');

/* =========================================
   STATISTIK PEMINJAMAN
========================================= */

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'menunggu'), 0) AS menunggu,
        COALESCE(SUM(status = 'disetujui'), 0) AS disetujui,
        COALESCE(SUM(status = 'ditolak'), 0) AS ditolak,
        COALESCE(SUM(status = 'dikembalikan'), 0) AS dikembalikan
    FROM peminjaman
    WHERE tgl_pengajuan >= ?
      AND tgl_pengajuan < ?
");

$stmt->execute([$dari, $batasSampai]);
$stat = $stmt->fetch(PDO::FETCH_ASSOC);

/* =========================================
   STATISTIK PENGEMBALIAN DAN DENDA
========================================= */

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_pengembalian,
        COALESCE(SUM(hari_terlambat > 0), 0) AS terlambat,
        COALESCE(SUM(denda), 0) AS total_denda
    FROM pengembalian
    WHERE tgl_kembali >= ?
      AND tgl_kembali < ?
");

$stmt->execute([$dari, $batasSampai]);
$statKembali = $stmt->fetch(PDO::FETCH_ASSOC);

/* =========================================
   DETAIL PEMINJAMAN
========================================= */

$stmt = $pdo->prepare("
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        u.nama_lengkap,
        b.kode_barang,
        b.nama_barang,
        pt.nama_lengkap AS nama_petugas
    FROM peminjaman p
    INNER JOIN users u
        ON p.id_user = u.id_user
    INNER JOIN barang b
        ON p.id_barang = b.id_barang
    LEFT JOIN users pt
        ON p.id_petugas = pt.id_user
    WHERE p.tgl_pengajuan >= ?
      AND p.tgl_pengajuan < ?
    ORDER BY p.tgl_pengajuan DESC, p.id_peminjaman DESC
");

$stmt->execute([$dari, $batasSampai]);
$daftarPeminjaman = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   DETAIL PENGEMBALIAN
========================================= */

$stmt = $pdo->prepare("
    SELECT
        pg.id_pengembalian,
        pg.tgl_kembali,
        pg.kondisi_kembali,
        pg.hari_terlambat,
        pg.denda,
        u.nama_lengkap,
        b.nama_barang,
        p.jumlah
    FROM pengembalian pg
    INNER JOIN peminjaman p
        ON pg.id_peminjaman = p.id_peminjaman
    INNER JOIN users u
        ON p.id_user = u.id_user
    INNER JOIN barang b
        ON p.id_barang = b.id_barang
    WHERE pg.tgl_kembali >= ?
      AND pg.tgl_kembali < ?
    ORDER BY pg.tgl_kembali DESC, pg.id_pengembalian DESC
");

$stmt->execute([$dari, $batasSampai]);
$daftarPengembalian = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   BARANG PALING SERING DIPINJAM
========================================= */

$stmt = $pdo->prepare("
    SELECT
        b.kode_barang,
        b.nama_barang,
        SUM(p.jumlah) AS total_dipinjam
    FROM peminjaman p
    INNER JOIN barang b
        ON p.id_barang = b.id_barang
    WHERE p.tgl_pengajuan >= ?
      AND p.tgl_pengajuan < ?
      AND p.status IN ('disetujui', 'dikembalikan')
    GROUP BY
        b.id_barang,
        b.kode_barang,
        b.nama_barang
    ORDER BY total_dipinjam DESC
    LIMIT 10
");

$stmt->execute([$dari, $batasSampai]);
$barangPopuler = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   BARANG YANG MASIH DIPINJAM
========================================= */

$masihDipinjam = $pdo->query("
    SELECT
        COUNT(*) AS jumlah_transaksi,
        COALESCE(SUM(jumlah), 0) AS jumlah_barang
    FROM peminjaman
    WHERE status = 'disetujui'
")->fetch(PDO::FETCH_ASSOC);

/* =========================================
   DATA UNTUK PDF
========================================= */

$dataRingkasan = [
    ['Total Pengajuan Peminjaman', (int)$stat['total']],
    ['Peminjaman Menunggu', (int)$stat['menunggu']],
    ['Peminjaman Disetujui', (int)$stat['disetujui']],
    ['Peminjaman Ditolak', (int)$stat['ditolak']],
    ['Peminjaman Dikembalikan', (int)$stat['dikembalikan']],
    ['Total Pengembalian', (int)$statKembali['total_pengembalian']],
    ['Pengembalian Terlambat', (int)$statKembali['terlambat']],
    ['Barang Masih Dipinjam', (int)$masihDipinjam['jumlah_barang']],
    ['Total Denda Periode', rupiah($statKembali['total_denda'])]
];

$dataPDFPeminjaman = [];

foreach ($daftarPeminjaman as $p) {
    $dataPDFPeminjaman[] = [
        $p['nama_lengkap'],
        $p['kode_barang'] . ' - ' . $p['nama_barang'],
        $p['jumlah'] . ' unit',
        $p['tgl_pengajuan'],
        $p['tgl_kembali_rencana'] ?: '-',
        ucfirst($p['status']),
        $p['nama_petugas'] ?: '-'
    ];
}

$dataPDFPengembalian = [];

foreach ($daftarPengembalian as $r) {
    $dataPDFPengembalian[] = [
        $r['nama_lengkap'],
        $r['nama_barang'],
        $r['jumlah'] . ' unit',
        $r['tgl_kembali'],
        ucfirst($r['kondisi_kembali']),
        $r['hari_terlambat'] . ' hari',
        rupiah($r['denda'])
    ];
}

$dataPDFPopuler = [];

foreach ($barangPopuler as $b) {
    $dataPDFPopuler[] = [
        $b['kode_barang'],
        $b['nama_barang'],
        $b['total_dipinjam'] . ' unit'
    ];
}

$jsonOptions = JSON_UNESCAPED_UNICODE
    | JSON_HEX_TAG
    | JSON_HEX_APOS
    | JSON_HEX_QUOT
    | JSON_HEX_AMP;

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Laporan | PinjamBarang</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            font-family: 'Inter', sans-serif;
        }

        body {
            background: #f4f7fc;
            color: #1e293b;
        }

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
            overflow-y: auto;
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

        .brand-name {
            font-size: 17px;
            font-weight: 800;
        }

        .brand-sub {
            font-size: 10px;
            color: #94a3b8;
        }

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

        .menu-link:hover,
        .menu-link.active {
            background: #edf4ff;
            color: #2563eb;
        }

        .menu-link i {
            font-size: 17px;
        }

        .main {
            margin-left: 255px;
            padding: 30px;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 28px;
        }

        .page-title {
            font-size: 23px;
            font-weight: 800;
        }

        .page-subtitle {
            color: #94a3b8;
            font-size: 12px;
        }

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

        .profile-name {
            font-size: 12px;
            font-weight: 700;
        }

        .profile-role {
            font-size: 10px;
            color: #94a3b8;
        }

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

        .blue {
            background: #edf4ff;
            color: #2563eb;
        }

        .green {
            background: #e9f9f0;
            color: #16a34a;
        }

        .orange {
            background: #fff4e8;
            color: #ea580c;
        }

        .purple {
            background: #f3edff;
            color: #9333ea;
        }

        .stat-number {
            font-size: 25px;
            font-weight: 800;
        }

        .stat-label {
            color: #94a3b8;
            font-size: 12px;
        }

        .content-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 15px;
            padding: 22px;
            margin-top: 25px;
        }

        .section-title {
            font-size: 15px;
            font-weight: 800;
        }

        .section-subtitle {
            font-size: 11px;
            color: #94a3b8;
        }

        .table {
            font-size: 12px;
        }

        .table thead th {
            background: #f8fafc;
            color: #64748b;
            padding: 14px;
            border: none;
            white-space: nowrap;
        }

        .table tbody td {
            padding: 14px;
            vertical-align: middle;
        }

        .form-label {
            font-size: 12px;
            font-weight: 600;
        }

        .form-control {
            font-size: 13px;
            padding: 10px 12px;
            border-color: #e2e8f0;
        }

        .btn {
            font-size: 12px;
            font-weight: 600;
        }

        .badge {
            font-size: 10px;
            padding: 7px 9px;
        }

        .print-title {
            display: none;
        }

        @media(max-width: 900px) {
            .sidebar {
                width: 75px;
            }

            .brand-name,
            .brand-sub,
            .menu-link span,
            .menu-label {
                display: none;
            }

            .brand {
                justify-content: center;
            }

            .menu-link {
                justify-content: center;
            }

            .main {
                margin-left: 75px;
            }
        }

        @media(max-width: 576px) {
            .main {
                padding: 15px;
            }

            .profile-info {
                display: none;
            }

            .page-title {
                font-size: 19px;
            }
        }

        @media print {
            .sidebar,
            .topbar,
            .filter-card,
            .no-print,
            .btn {
                display: none !important;
            }

            body {
                background: white;
            }

            .main {
                margin: 0;
                padding: 0;
            }

            .content-card,
            .stat-card {
                border: 1px solid #ddd;
                break-inside: avoid;
            }

            .print-title {
                display: block !important;
            }
        }
    </style>
</head>

<body>

<!-- SIDEBAR -->
<aside class="sidebar">

    <div class="brand">
        <div class="brand-icon">
            <i class="bi bi-box-seam"></i>
        </div>

        <div>
            <div class="brand-name">PinjamBarang</div>
            <div class="brand-sub">Sistem Inventaris</div>
        </div>
    </div>

    <div class="menu-label">Menu Utama</div>

    <a href="dashboard.php" class="menu-link">
        <i class="bi bi-grid"></i>
        <span>Dashboard</span>
    </a>

    <a href="users.php" class="menu-link">
        <i class="bi bi-people"></i>
        <span>Data Pengguna</span>
    </a>

    <a href="kategori.php" class="menu-link">
        <i class="bi bi-tags"></i>
        <span>Kategori Barang</span>
    </a>

    <a href="barang.php" class="menu-link">
        <i class="bi bi-box-seam"></i>
        <span>Data Barang</span>
    </a>

    <a href="peminjaman.php" class="menu-link">
        <i class="bi bi-arrow-left-right"></i>
        <span>Data Peminjaman</span>
    </a>

    <a href="pengembalian.php" class="menu-link">
        <i class="bi bi-arrow-counterclockwise"></i>
        <span>Pengembalian Barang</span>
    </a>

    <a href="laporan.php" class="menu-link active">
        <i class="bi bi-file-earmark-bar-graph"></i>
        <span>Laporan</span>
    </a>

    <a href="backup_restore.php" class="menu-link">
        <i class="bi bi-database"></i>
        <span>Backup & Restore</span>
    </a>

    <a href="log.php" class="menu-link">
        <i class="bi bi-clock-history"></i>
        <span>Log Aktivitas</span>
    </a>

    <div class="menu-label">Akun</div>

    <a href="../auth/logout.php" class="menu-link">
        <i class="bi bi-box-arrow-left"></i>
        <span>Keluar</span>
    </a>

</aside>

<!-- KONTEN UTAMA -->
<main class="main">

    <div class="topbar">

        <div>
            <div class="page-title">Laporan</div>
            <div class="page-subtitle">
                Rekapitulasi aktivitas peminjaman barang
            </div>
        </div>

        <div class="profile">
            <div class="profile-icon">
                <i class="bi bi-person-fill"></i>
            </div>

            <div class="profile-info">
                <div class="profile-name">
                    <?= e($_SESSION['nama_lengkap'] ?? 'Administrator') ?>
                </div>

                <div class="profile-role">Administrator</div>
            </div>
        </div>

    </div>

    <div class="print-title mb-4">
        <h2 class="fw-bold">LAPORAN PEMINJAMAN BARANG</h2>
        <p>
            Periode <?= e($dari) ?> sampai <?= e($sampai) ?>
        </p>
        <hr>
    </div>

    <!-- FILTER PERIODE -->
    <div class="content-card filter-card">

        <div class="section-title mb-3">
            Filter Periode Laporan
        </div>

        <form method="GET" class="row g-3 align-items-end">

            <div class="col-md-4">
                <label class="form-label">Tanggal Mulai</label>

                <input
                    type="date"
                    name="dari"
                    class="form-control"
                    value="<?= e($dari) ?>"
                    required
                >
            </div>

            <div class="col-md-4">
                <label class="form-label">Tanggal Selesai</label>

                <input
                    type="date"
                    name="sampai"
                    class="form-control"
                    value="<?= e($sampai) ?>"
                    required
                >
            </div>

            <div class="col-md-4 d-flex gap-2">

                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-search me-1"></i>
                    Tampilkan
                </button>

                <button
                    type="button"
                    onclick="exportPDF()"
                    class="btn btn-danger"
                >
                    <i class="bi bi-file-earmark-pdf me-1"></i>
                    Export PDF
                </button>

            </div>

        </form>

    </div>

    <!-- STATISTIK -->
    <div class="row g-3 mt-1">

        <div class="col-md-3 col-6">
            <div class="stat-card">

                <div class="stat-icon blue">
                    <i class="bi bi-clipboard-data"></i>
                </div>

                <div class="stat-number">
                    <?= (int)$stat['total'] ?>
                </div>

                <div class="stat-label">
                    Total Pengajuan
                </div>

            </div>
        </div>

        <div class="col-md-3 col-6">
            <div class="stat-card">

                <div class="stat-icon green">
                    <i class="bi bi-check-circle"></i>
                </div>

                <div class="stat-number">
                    <?= (int)$stat['dikembalikan'] ?>
                </div>

                <div class="stat-label">
                    Sudah Dikembalikan
                </div>

            </div>
        </div>

        <div class="col-md-3 col-6">
            <div class="stat-card">

                <div class="stat-icon orange">
                    <i class="bi bi-hourglass-split"></i>
                </div>

                <div class="stat-number">
                    <?= (int)$masihDipinjam['jumlah_barang'] ?>
                </div>

                <div class="stat-label">
                    Unit Masih Dipinjam
                </div>

            </div>
        </div>

        <div class="col-md-3 col-6">
            <div class="stat-card">

                <div class="stat-icon purple">
                    <i class="bi bi-cash-stack"></i>
                </div>

                <div class="stat-number" style="font-size:20px">
                    <?= rupiah($statKembali['total_denda']) ?>
                </div>

                <div class="stat-label">
                    Total Denda Periode
                </div>

            </div>
        </div>

    </div>

    <!-- RINGKASAN STATUS -->
    <div class="content-card">

        <div class="section-title mb-3">
            Ringkasan Status Peminjaman
        </div>

        <div class="row g-3">

            <div class="col-md-3 col-6">
                <div class="p-3 rounded-3 bg-light">
                    <div class="text-muted small">Menunggu</div>

                    <div class="fw-bold fs-4">
                        <?= (int)$stat['menunggu'] ?>
                    </div>
                </div>
            </div>

            <div class="col-md-3 col-6">
                <div class="p-3 rounded-3 bg-light">
                    <div class="text-muted small">Disetujui</div>

                    <div class="fw-bold fs-4">
                        <?= (int)$stat['disetujui'] ?>
                    </div>
                </div>
            </div>

            <div class="col-md-3 col-6">
                <div class="p-3 rounded-3 bg-light">
                    <div class="text-muted small">Ditolak</div>

                    <div class="fw-bold fs-4">
                        <?= (int)$stat['ditolak'] ?>
                    </div>
                </div>
            </div>

            <div class="col-md-3 col-6">
                <div class="p-3 rounded-3 bg-light">
                    <div class="text-muted small">Dikembalikan</div>

                    <div class="fw-bold fs-4">
                        <?= (int)$stat['dikembalikan'] ?>
                    </div>
                </div>
            </div>

        </div>

    </div>

    <!-- DETAIL PEMINJAMAN -->
    <div class="content-card">

        <div class="mb-3">
            <div class="section-title">
                Detail Peminjaman
            </div>

            <div class="section-subtitle">
                Daftar pengajuan berdasarkan tanggal pengajuan
            </div>
        </div>

        <div class="table-responsive">

            <table class="table table-hover">

                <thead>
                    <tr>
                        <th>No</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pengajuan</th>
                        <th>Rencana Kembali</th>
                        <th>Status</th>
                        <th>Petugas</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$daftarPeminjaman): ?>

                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">
                            Tidak ada data pada periode ini.
                        </td>
                    </tr>

                <?php endif; ?>

                <?php foreach ($daftarPeminjaman as $i => $p): ?>

                    <tr>
                        <td><?= $i + 1 ?></td>

                        <td>
                            <?= e($p['nama_lengkap']) ?>
                        </td>

                        <td>
                            <?= e($p['nama_barang']) ?>

                            <div class="text-muted small">
                                <?= e($p['kode_barang']) ?>
                            </div>
                        </td>

                        <td>
                            <?= (int)$p['jumlah'] ?> unit
                        </td>

                        <td>
                            <?= e($p['tgl_pengajuan']) ?>
                        </td>

                        <td>
                            <?= e($p['tgl_kembali_rencana'] ?: '-') ?>
                        </td>

                        <td>
                            <?php
                            $warna = [
                                'menunggu' => 'warning',
                                'disetujui' => 'success',
                                'ditolak' => 'danger',
                                'dikembalikan' => 'primary'
                            ];
                            ?>

                            <span class="badge bg-<?= $warna[$p['status']] ?? 'secondary' ?>">
                                <?= e(ucfirst($p['status'])) ?>
                            </span>
                        </td>

                        <td>
                            <?= e($p['nama_petugas'] ?? '-') ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- DETAIL PENGEMBALIAN -->
    <div class="content-card">

        <div class="mb-3">
            <div class="section-title">
                Detail Pengembalian
            </div>

            <div class="section-subtitle">
                Daftar pengembalian berdasarkan tanggal pengembalian
            </div>
        </div>

        <div class="table-responsive">

            <table class="table table-hover">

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
                    </tr>
                </thead>

                <tbody>

                <?php if (!$daftarPengembalian): ?>

                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">
                            Belum ada pengembalian pada periode ini.
                        </td>
                    </tr>

                <?php endif; ?>

                <?php foreach ($daftarPengembalian as $i => $r): ?>

                    <tr>
                        <td><?= $i + 1 ?></td>

                        <td>
                            <?= e($r['nama_lengkap']) ?>
                        </td>

                        <td>
                            <?= e($r['nama_barang']) ?>
                        </td>

                        <td>
                            <?= (int)$r['jumlah'] ?> unit
                        </td>

                        <td>
                            <?= e($r['tgl_kembali']) ?>
                        </td>

                        <td>
                            <?= e($r['kondisi_kembali']) ?>
                        </td>

                        <td>
                            <?= (int)$r['hari_terlambat'] ?> hari
                        </td>

                        <td>
                            <?= rupiah($r['denda']) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

                <tfoot>
                    <tr>
                        <th colspan="7" class="text-end">
                            Total Denda Periode
                        </th>

                        <th>
                            <?= rupiah($statKembali['total_denda']) ?>
                        </th>
                    </tr>
                </tfoot>

            </table>

        </div>

    </div>

    <!-- BARANG TERPOPULER -->
    <div class="content-card">

        <div class="mb-3">
            <div class="section-title">
                Barang Paling Sering Dipinjam
            </div>

            <div class="section-subtitle">
                Maksimal 10 barang pada periode terpilih
            </div>
        </div>

        <div class="table-responsive">

            <table class="table table-hover">

                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kode Barang</th>
                        <th>Nama Barang</th>
                        <th>Total Dipinjam</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$barangPopuler): ?>

                    <tr>
                        <td colspan="4" class="text-center text-muted py-4">
                            Belum ada data barang yang dipinjam.
                        </td>
                    </tr>

                <?php endif; ?>

                <?php foreach ($barangPopuler as $i => $b): ?>

                    <tr>
                        <td><?= $i + 1 ?></td>

                        <td>
                            <?= e($b['kode_barang']) ?>
                        </td>

                        <td>
                            <?= e($b['nama_barang']) ?>
                        </td>

                        <td>
                            <strong>
                                <?= (int)$b['total_dipinjam'] ?> unit
                            </strong>
                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </div>

    <div class="text-center text-muted small mt-4 no-print">
        PinjamBarang - Sistem Informasi Peminjaman Barang
    </div>

</main>

<!-- LIBRARY PDF -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.4/jspdf.plugin.autotable.min.js"></script>

<script>
function exportPDF() {

    if (
        !window.jspdf ||
        !window.jspdf.jsPDF
    ) {
        alert('Library PDF gagal dimuat. Periksa koneksi internet.');
        return;
    }

    const { jsPDF } = window.jspdf;

    const doc = new jsPDF('p', 'mm', 'a4');

    const ringkasan = <?= json_encode($dataRingkasan, $jsonOptions) ?>;

    const peminjaman = <?= json_encode($dataPDFPeminjaman, $jsonOptions) ?>;

    const pengembalian = <?= json_encode($dataPDFPengembalian, $jsonOptions) ?>;

    const populer = <?= json_encode($dataPDFPopuler, $jsonOptions) ?>;

    // =====================================
    // JUDUL LAPORAN
    // =====================================

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(16);

    doc.text(
        'LAPORAN PEMINJAMAN BARANG',
        105,
        18,
        { align: 'center' }
    );

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(10);

    doc.text(
        'Sistem Informasi Peminjaman Barang',
        105,
        25,
        { align: 'center' }
    );

    doc.text(
        'Periode: <?= date('d-m-Y', strtotime($dari)) ?> sampai <?= date('d-m-Y', strtotime($sampai)) ?>',
        105,
        32,
        { align: 'center' }
    );

    doc.setDrawColor(180);
    doc.line(14, 37, 196, 37);

    // =====================================
    // RINGKASAN LAPORAN
    // =====================================

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(12);

    doc.text(
        'Ringkasan Laporan',
        14,
        46
    );

    doc.autoTable({
        startY: 51,

        head: [[
            'No',
            'Keterangan',
            'Jumlah'
        ]],

        body: ringkasan.map((item, index) => [
            index + 1,
            item[0],
            item[1]
        ]),

        theme: 'grid',

        headStyles: {
            fillColor: [37, 99, 235]
        },

        styles: {
            fontSize: 9,
            cellPadding: 3
        },

        columnStyles: {
            0: {
                cellWidth: 15,
                halign: 'center'
            },

            2: {
                cellWidth: 40,
                halign: 'center'
            }
        }
    });

    // =====================================
    // DETAIL PEMINJAMAN
    // =====================================

    let posisi = doc.lastAutoTable.finalY + 12;

    if (posisi > 250) {
        doc.addPage();
        posisi = 20;
    }

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(12);

    doc.text(
        'Detail Peminjaman',
        14,
        posisi
    );

    doc.autoTable({
        startY: posisi + 5,

        head: [[
            'Peminjam',
            'Barang',
            'Jumlah',
            'Tgl Pengajuan',
            'Rencana Kembali',
            'Status',
            'Petugas'
        ]],

        body: peminjaman.length
            ? peminjaman
            : [[
                'Tidak ada data peminjaman',
                '-',
                '-',
                '-',
                '-',
                '-',
                '-'
            ]],

        theme: 'grid',

        headStyles: {
            fillColor: [37, 99, 235]
        },

        styles: {
            fontSize: 7,
            cellPadding: 2,
            overflow: 'linebreak'
        }
    });

    // =====================================
    // DETAIL PENGEMBALIAN
    // =====================================

    posisi = doc.lastAutoTable.finalY + 12;

    if (posisi > 250) {
        doc.addPage();
        posisi = 20;
    }

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(12);

    doc.text(
        'Detail Pengembalian',
        14,
        posisi
    );

    doc.autoTable({
        startY: posisi + 5,

        head: [[
            'Peminjam',
            'Barang',
            'Jumlah',
            'Tgl Kembali',
            'Kondisi',
            'Terlambat',
            'Denda'
        ]],

        body: pengembalian.length
            ? pengembalian
            : [[
                'Tidak ada data pengembalian',
                '-',
                '-',
                '-',
                '-',
                '-',
                '-'
            ]],

        theme: 'grid',

        headStyles: {
            fillColor: [37, 99, 235]
        },

        styles: {
            fontSize: 8,
            cellPadding: 2,
            overflow: 'linebreak'
        }
    });

    // =====================================
    // BARANG PALING SERING DIPINJAM
    // =====================================

    posisi = doc.lastAutoTable.finalY + 12;

    if (posisi > 250) {
        doc.addPage();
        posisi = 20;
    }

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(12);

    doc.text(
        'Barang Paling Sering Dipinjam',
        14,
        posisi
    );

    doc.autoTable({
        startY: posisi + 5,

        head: [[
            'Kode Barang',
            'Nama Barang',
            'Total Dipinjam'
        ]],

        body: populer.length
            ? populer
            : [[
                '-',
                'Belum ada data barang yang dipinjam',
                '-'
            ]],

        theme: 'grid',

        headStyles: {
            fillColor: [37, 99, 235]
        },

        styles: {
            fontSize: 9,
            cellPadding: 3
        }
    });

    // =====================================
    // NOMOR HALAMAN
    // =====================================

    const jumlahHalaman = doc.internal.getNumberOfPages();

    for (let i = 1; i <= jumlahHalaman; i++) {

        doc.setPage(i);

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8);

        doc.text(
            'PinjamBarang - Halaman ' + i + ' dari ' + jumlahHalaman,
            105,
            290,
            { align: 'center' }
        );
    }

    // =====================================
    // SIMPAN PDF
    // =====================================

    doc.save(
        'Laporan_Peminjaman_<?= $dari ?>_sampai_<?= $sampai ?>.pdf'
    );
}
</script>

</body>
</html>
