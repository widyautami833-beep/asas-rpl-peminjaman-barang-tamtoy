
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Proteksi halaman admin
if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$namaAdmin = $_SESSION['nama_lengkap'] ?? 'Administrator';

// Mengambil statistik
$totalUser = $pdo->query("
    SELECT COUNT(*) FROM users
")->fetchColumn();

$totalBarang = $pdo->query("
    SELECT COUNT(*) FROM barang
")->fetchColumn();

$totalKategori = $pdo->query("
    SELECT COUNT(*) FROM kategori
")->fetchColumn();

$totalPeminjaman = $pdo->query("
    SELECT COUNT(*) FROM peminjaman
")->fetchColumn();

$menunggu = $pdo->query("
    SELECT COUNT(*) FROM peminjaman
    WHERE status = 'menunggu'
")->fetchColumn();

$disetujui = $pdo->query("
    SELECT COUNT(*) FROM peminjaman
    WHERE status = 'disetujui'
")->fetchColumn();

$totalLog = $pdo->query("
    SELECT COUNT(*) FROM log_aktivitas
")->fetchColumn();

// Peminjaman terbaru
$stmt = $pdo->query("
    SELECT
        p.id_peminjaman,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.jumlah,
        p.status,
        u.nama_lengkap,
        b.nama_barang
    FROM peminjaman p
    JOIN users u ON p.id_user = u.id_user
    JOIN barang b ON p.id_barang = b.id_barang
    ORDER BY p.id_peminjaman DESC
    LIMIT 7
");

$peminjamanTerbaru = $stmt->fetchAll();

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function badgeStatus($status) {
    $warna = [
        'menunggu' => 'warning',
        'disetujui' => 'success',
        'ditolak' => 'danger',
        'dikembalikan' => 'primary'
    ];

    $color = $warna[$status] ?? 'secondary';

    return '<span class="badge text-bg-' . $color . '">' .
        e(ucfirst($status)) .
        '</span>';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Dashboard Admin | Peminjaman Barang</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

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
            top: 0;
            left: 0;
            background: #fff;
            border-right: 1px solid #e8edf5;
            padding: 25px 18px;
            z-index: 1000;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 10px;
            margin-bottom: 38px;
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
            font-size: 16px;
            font-weight: 800;
            margin: 0;
        }

        .brand-subtitle {
            font-size: 11px;
            color: #94a3b8;
        }

        .menu-label {
            font-size: 10px;
            font-weight: 700;
            color: #94a3b8;
            letter-spacing: 1px;
            padding: 0 12px;
            margin: 23px 0 10px;
        }

        .menu-link {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 12px 14px;
            border-radius: 10px;
            color: #64748b;
            text-decoration: none;
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 5px;
            transition: .2s;
        }

        .menu-link:hover,
        .menu-link.active {
            background: #edf4ff;
            color: #2563eb;
        }

        .menu-link.active {
            font-weight: 700;
        }

        .menu-link i {
            font-size: 17px;
        }

        .main-content {
            margin-left: 255px;
            padding: 30px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .page-title {
            font-size: 23px;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .page-subtitle {
            color: #94a3b8;
            font-size: 13px;
            margin: 0;
        }

        .profile {
            display: flex;
            align-items: center;
            gap: 11px;
            background: white;
            padding: 9px 15px;
            border: 1px solid #e8edf5;
            border-radius: 12px;
        }

        .profile-icon {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            background: #dbeafe;
            color: #2563eb;
            font-weight: 700;
        }

        .profile-name {
            font-size: 12px;
            font-weight: 700;
        }

        .profile-role {
            font-size: 10px;
            color: #94a3b8;
        }

        .welcome-card {
            background: linear-gradient(115deg, #1d4ed8, #3b82f6);
            border-radius: 17px;
            padding: 27px 30px;
            color: white;
            margin-bottom: 25px;
            position: relative;
            overflow: hidden;
        }

        .welcome-card h3 {
            font-size: 21px;
            font-weight: 700;
        }

        .welcome-card p {
            font-size: 13px;
            opacity: .85;
            margin: 8px 0 0;
        }

        .welcome-decoration {
            position: absolute;
            right: 40px;
            top: -35px;
            font-size: 145px;
            opacity: .10;
        }

        .stat-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 15px;
            padding: 21px;
            height: 100%;
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 18px;
        }

        .stat-icon {
            width: 43px;
            height: 43px;
            display: flex;
            justify-content: center;
            align-items: center;
            border-radius: 12px;
            font-size: 20px;
        }

        .blue { background: #eaf2ff; color: #2563eb; }
        .green { background: #e8f8ef; color: #16a34a; }
        .orange { background: #fff4e5; color: #ea8a12; }
        .purple { background: #f2eaff; color: #9333ea; }
        .red { background: #fff0f0; color: #dc2626; }
        .cyan { background: #e7faff; color: #0891b2; }

        .stat-number {
            font-size: 26px;
            font-weight: 800;
            margin: 0;
        }

        .stat-title {
            font-size: 12px;
            color: #94a3b8;
            margin-top: 5px;
        }

        .section-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 15px;
            padding: 22px;
            margin-top: 25px;
        }

        .section-title {
            font-size: 15px;
            font-weight: 700;
            margin: 0;
        }

        .table {
            font-size: 12px;
            vertical-align: middle;
        }

        .table thead th {
            background: #f8fafc;
            color: #64748b;
            font-weight: 600;
            padding: 14px;
            border-bottom: none;
            white-space: nowrap;
        }

        .table tbody td {
            padding: 14px;
            color: #475569;
        }

        .table tbody tr:last-child td {
            border-bottom: none;
        }

        .logout-link {
            color: #dc2626;
        }

        @media(max-width: 900px) {
            .sidebar {
                width: 75px;
                padding: 22px 10px;
            }

            .brand {
                justify-content: center;
                padding: 0;
            }

            .brand-text,
            .menu-label,
            .menu-link span {
                display: none;
            }

            .menu-link {
                justify-content: center;
                padding: 13px 8px;
            }

            .main-content {
                margin-left: 75px;
                padding: 20px;
            }
        }

        @media(max-width: 576px) {
            .main-content {
                padding: 15px;
            }

            .topbar {
                align-items: flex-start;
                gap: 12px;
            }

            .page-title {
                font-size: 19px;
            }

            .profile {
                padding: 7px;
            }

            .profile-text {
                display: none;
            }

            .welcome-card {
                padding: 23px;
            }

            .welcome-card h3 {
                font-size: 18px;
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

        <div class="brand-text">
            <p class="brand-name">PinjamBarang</p>
            <span class="brand-subtitle">Sistem Inventaris</span>
        </div>
    </div>

    <div class="menu-label">MENU UTAMA</div>

    <a href="dashboard.php" class="menu-link active">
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
        <i class="bi bi-boxes"></i>
        <span>Data Barang</span>
    </a>

    <a href="peminjaman.php" class="menu-link">
        <i class="bi bi-clipboard-check"></i>
        <span>Data Peminjaman</span>
    </a>

    <a href="pengembalian.php" class="menu-link">
        <i class="bi bi-arrow-counterclockwise"></i>
        <span>Pengembalian Barang</span>
    </a>

    <a href="laporan.php" class="menu-link">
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

    <div class="menu-label">AKUN</div>

    <a href="../auth/logout.php" class="menu-link">
        <i class="bi bi-box-arrow-left"></i><span>Keluar</span>
    </a>

</aside>

<!-- MAIN CONTENT -->
<main class="main-content">

    <div class="topbar">

        <div>
            <h2 class="page-title">Dashboard</h2>
            <p class="page-subtitle">
                Ringkasan informasi sistem peminjaman barang
            </p>
        </div>

        <div class="profile">
            <div class="profile-icon">
                <?= strtoupper(substr($namaAdmin, 0, 1)) ?>
            </div>

            <div class="profile-text">
                <div class="profile-name"><?= e($namaAdmin) ?></div>
                <div class="profile-role">Administrator</div>
            </div>
        </div>

    </div>

    <!-- WELCOME -->
    <section class="welcome-card">
        <i class="bi bi-box-seam welcome-decoration"></i>

        <h3>Selamat Datang, <?= e($namaAdmin) ?>!</h3>

        <p>
            Kelola data barang, pengguna, dan aktivitas peminjaman
            melalui halaman administrator.
        </p>
    </section>

    <!-- STATISTIK -->
    <div class="row g-3">

        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon blue">
                        <i class="bi bi-people"></i>
                    </div>
                </div>
                <h3 class="stat-number"><?= number_format($totalUser) ?></h3>
                <div class="stat-title">Total Pengguna</div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon green">
                        <i class="bi bi-box-seam"></i>
                    </div>
                </div>
                <h3 class="stat-number"><?= number_format($totalBarang) ?></h3>
                <div class="stat-title">Jenis Barang</div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon purple">
                        <i class="bi bi-tags"></i>
                    </div>
                </div>
                <h3 class="stat-number"><?= number_format($totalKategori) ?></h3>
                <div class="stat-title">Kategori Barang</div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon orange">
                        <i class="bi bi-clipboard-data"></i>
                    </div>
                </div>
                <h3 class="stat-number"><?= number_format($totalPeminjaman) ?></h3>
                <div class="stat-title">Total Peminjaman</div>
            </div>
        </div>

        <div class="col-6 col-xl-4">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon orange">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                </div>
                <h3 class="stat-number"><?= number_format($menunggu) ?></h3>
                <div class="stat-title">Menunggu Persetujuan</div>
            </div>
        </div>

        <div class="col-6 col-xl-4">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon green">
                        <i class="bi bi-check-circle"></i>
                    </div>
                </div>
                <h3 class="stat-number"><?= number_format($disetujui) ?></h3>
                <div class="stat-title">Peminjaman Disetujui</div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon cyan">
                        <i class="bi bi-clock-history"></i>
                    </div>
                </div>
                <h3 class="stat-number"><?= number_format($totalLog) ?></h3>
                <div class="stat-title">Log Aktivitas</div>
            </div>
        </div>

    </div>

    <!-- PEMINJAMAN TERBARU -->
    <section class="section-card">

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h5 class="section-title">Peminjaman Terbaru</h5>
                <small class="text-secondary">
                    Daftar pengajuan peminjaman barang
                </small>
            </div>

            <a href="peminjaman.php"
               class="btn btn-sm btn-outline-primary">
                Lihat Semua
            </a>
        </div>

        <div class="table-responsive">

            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Peminjam</th>
                        <th>Nama Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pengajuan</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($peminjamanTerbaru) > 0): ?>

                    <?php foreach ($peminjamanTerbaru as $row): ?>
                        <tr>
                            <td>#<?= e($row['id_peminjaman']) ?></td>

                            <td class="fw-semibold">
                                <?= e($row['nama_lengkap']) ?>
                            </td>

                            <td><?= e($row['nama_barang']) ?></td>

                            <td><?= e($row['jumlah']) ?> unit</td>

                            <td>
                                <?= e(date(
                                    'd-m-Y',
                                    strtotime($row['tgl_pengajuan'])
                                )) ?>
                            </td>

                            <td>
                                <?= badgeStatus($row['status']) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="text-center py-5 text-secondary">
                            <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                            Belum ada data peminjaman
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>

        </div>

    </section>

    <footer class="text-center text-secondary small mt-4">
        Sistem Informasi Peminjaman Barang &copy; 2026
    </footer>

</main>

</body>
</html>
