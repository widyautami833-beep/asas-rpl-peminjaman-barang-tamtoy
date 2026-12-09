
<?php
require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$keyword = trim($_GET['cari'] ?? '');
$dari = $_GET['dari'] ?? '';
$sampai = $_GET['sampai'] ?? '';

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = "(
        l.aktivitas LIKE ?
        OR l.keterangan LIKE ?
        OR u.nama_lengkap LIKE ?
        OR u.username LIKE ?
    )";

    $cari = "%{$keyword}%";
    array_push($params, $cari, $cari, $cari, $cari);
}

if ($dari !== '' && $sampai !== '') {
    $where[] = "DATE(l.waktu) BETWEEN ? AND ?";
    $params[] = $dari;
    $params[] = $sampai;
} elseif ($dari !== '') {
    $where[] = "DATE(l.waktu) >= ?";
    $params[] = $dari;
} elseif ($sampai !== '') {
    $where[] = "DATE(l.waktu) <= ?";
    $params[] = $sampai;
}

$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT
        l.id_log,
        l.id_user,
        l.aktivitas,
        l.keterangan,
        l.waktu,
        u.nama_lengkap,
        u.username,
        u.role
    FROM log_aktivitas l
    LEFT JOIN users u ON l.id_user = u.id_user
    $sqlWhere
    ORDER BY l.id_log DESC
");

$stmt->execute($params);
$logs = $stmt->fetchAll();

$stmtTotal = $pdo->prepare("
    SELECT COUNT(*)
    FROM log_aktivitas l
    LEFT JOIN users u ON l.id_user = u.id_user
    $sqlWhere
");
$stmtTotal->execute($params);
$totalLog = (int) $stmtTotal->fetchColumn();

$totalSemua = (int) $pdo->query("
    SELECT COUNT(*) FROM log_aktivitas
")->fetchColumn();

$totalPengguna = (int) $pdo->query("
    SELECT COUNT(DISTINCT id_user)
    FROM log_aktivitas
    WHERE id_user IS NOT NULL
")->fetchColumn();

$namaAdmin = $_SESSION['nama_lengkap'] ?? 'Administrator';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Aktivitas | PinjamBarang</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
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
            top: 0;
            left: 0;
            background: white;
            border-right: 1px solid #e8edf5;
            padding: 25px 18px;
            overflow-y: auto;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 35px;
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
            font-weight: 800;
            font-size: 16px;
            margin: 0;
        }

        .brand-sub {
            font-size: 11px;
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
            padding: 11px 13px;
            margin-bottom: 5px;
            border-radius: 9px;
            color: #64748b;
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
        }

        .menu-link i {
            font-size: 17px;
        }

        .menu-link:hover,
        .menu-link.active {
            background: #edf4ff;
            color: #2563eb;
        }

        .main {
            margin-left: 255px;
            padding: 30px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 28px;
        }

        .page-title {
            font-size: 23px;
            font-weight: 800;
            margin: 0;
        }

        .page-subtitle {
            color: #94a3b8;
            font-size: 12px;
            margin-top: 6px;
        }

        .profile {
            background: white;
            border: 1px solid #edf0f5;
            padding: 9px 13px;
            border-radius: 12px;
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
            color: #94a3b8;
            font-size: 10px;
        }

        .stat-card,
        .content-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 15px;
        }

        .stat-card {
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
            margin-bottom: 16px;
        }

        .blue { background: #eff6ff; color: #2563eb; }
        .green { background: #ecfdf5; color: #059669; }
        .orange { background: #fff7ed; color: #ea580c; }

        .stat-label {
            color: #94a3b8;
            font-size: 11px;
            font-weight: 600;
        }

        .stat-number {
            font-size: 24px;
            font-weight: 800;
            margin-top: 5px;
        }

        .content-card {
            padding: 22px;
            margin-top: 25px;
        }

        .section-title {
            font-size: 15px;
            font-weight: 800;
        }

        .form-control {
            font-size: 12px;
            border-color: #e2e8f0;
            padding: 10px 12px;
            border-radius: 9px;
        }

        .btn {
            font-size: 12px;
            font-weight: 600;
            border-radius: 9px;
            padding: 10px 15px;
        }

        .table {
            font-size: 12px;
            vertical-align: middle;
            margin-bottom: 0;
        }

        .table thead th {
            background: #f8fafc;
            color: #64748b;
            font-size: 10px;
            text-transform: uppercase;
            padding: 14px;
            white-space: nowrap;
        }

        .table tbody td {
            padding: 14px;
            border-color: #f1f5f9;
        }

        .activity-icon {
            width: 33px;
            height: 33px;
            border-radius: 10px;
            background: #eff6ff;
            color: #2563eb;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .badge-role {
            background: #eff6ff;
            color: #2563eb;
            padding: 6px 9px;
            border-radius: 7px;
            font-size: 10px;
        }

        .empty-state {
            text-align: center;
            padding: 45px 15px;
            color: #94a3b8;
        }

        @media(max-width: 900px) {
            .sidebar {
                width: 75px;
                padding: 20px 10px;
            }

            .brand-name,
            .brand-sub,
            .menu-label,
            .menu-link span {
                display: none;
            }

            .brand {
                justify-content: center;
            }

            .menu-link {
                justify-content: center;
                padding: 13px;
            }

            .main {
                margin-left: 75px;
            }
        }

        @media(max-width: 576px) {
            .main {
                padding: 15px;
            }

            .profile-text {
                display: none;
            }

            .page-title {
                font-size: 19px;
            }

            .content-card {
                padding: 15px;
            }
        }

        @media print {
            .sidebar,
            .topbar .profile,
            .filter-area,
            .no-print {
                display: none !important;
            }

            .main {
                margin: 0;
                padding: 0;
            }

            body {
                background: white;
            }

            .content-card,
            .stat-card {
                border: 1px solid #ddd;
                break-inside: avoid;
            }
        }
    </style>
</head>

<body>

<aside class="sidebar">
    <div class="brand">
        <div class="brand-icon">
            <i class="bi bi-box-seam"></i>
        </div>
        <div>
            <p class="brand-name">PinjamBarang</p>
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
        <i class="bi bi-box"></i><span>Data Barang</span>
    </a>

    <a href="peminjaman.php" class="menu-link">
        <i class="bi bi-clipboard-check"></i><span>Data Peminjaman</span>
    </a>

    <a href="pengembalian.php" class="menu-link">
        <i class="bi bi-arrow-return-left"></i><span>Pengembalian Barang</span>
    </a>

    <a href="laporan.php" class="menu-link">
        <i class="bi bi-file-earmark-bar-graph"></i><span>Laporan</span>
    </a>

    <a href="backup_restore.php" class="menu-link">
        <i class="bi bi-database"></i>
        <span>Backup & Restore</span>
    </a>

    <a href="log.php" class="menu-link active">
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
            <h1 class="page-title">Log Aktivitas</h1>
            <div class="page-subtitle">Riwayat aktivitas seluruh pengguna sistem</div>
        </div>

        <div class="profile">
            <div class="profile-icon">
                <i class="bi bi-person-fill"></i>
            </div>
            <div class="profile-text">
                <div class="profile-name"><?= e($namaAdmin) ?></div>
                <div class="profile-role">Administrator</div>
            </div>
        </div>
    </div>

    <div class="row g-3">

        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon blue">
                    <i class="bi bi-clock-history"></i>
                </div>
                <div class="stat-label">Total Aktivitas</div>
                <div class="stat-number"><?= number_format($totalSemua) ?></div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon green">
                    <i class="bi bi-people"></i>
                </div>
                <div class="stat-label">Pengguna yang Beraktivitas</div>
                <div class="stat-number"><?= number_format($totalPengguna) ?></div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon orange">
                    <i class="bi bi-funnel"></i>
                </div>
                <div class="stat-label">Hasil Filter</div>
                <div class="stat-number"><?= number_format($totalLog) ?></div>
            </div>
        </div>

    </div>

    <div class="content-card">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <div class="section-title">Riwayat Aktivitas</div>
                <div class="text-secondary" style="font-size:11px">
                    Daftar aktivitas yang tercatat dalam sistem
                </div>
            </div>

            <button onclick="window.print()" class="btn btn-outline-primary no-print">
                <i class="bi bi-printer me-1"></i> Cetak
            </button>
        </div>

        <form method="GET" class="filter-area mb-4">
            <div class="row g-2">

                <div class="col-lg-4">
                    <input
                        type="text"
                        name="cari"
                        class="form-control"
                        placeholder="Cari aktivitas atau pengguna..."
                        value="<?= e($keyword) ?>"
                    >
                </div>

                <div class="col-lg-3">
                    <input
                        type="date"
                        name="dari"
                        class="form-control"
                        value="<?= e($dari) ?>"
                    >
                </div>

                <div class="col-lg-3">
                    <input
                        type="date"
                        name="sampai"
                        class="form-control"
                        value="<?= e($sampai) ?>"
                    >
                </div>

                <div class="col-lg-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-fill">
                        <i class="bi bi-search"></i>
                    </button>

                    <a href="log.php" class="btn btn-light border">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                </div>

            </div>
        </form>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Pengguna</th>
                        <th>Aktivitas</th>
                        <th>Keterangan</th>
                        <th>Waktu</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($logs) > 0): ?>

                    <?php foreach ($logs as $index => $log): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>

                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="activity-icon">
                                        <i class="bi bi-person"></i>
                                    </div>

                                    <div>
                                        <div class="fw-bold">
                                            <?= e($log['nama_lengkap'] ?? 'Pengguna tidak ditemukan') ?>
                                        </div>
                                        <small class="text-secondary">
                                            <?= e($log['username'] ?? '-') ?>
                                        </small>
                                    </div>
                                </div>
                            </td>

                            <td>
                                <span class="badge-role">
                                    <?= e($log['aktivitas']) ?>
                                </span>
                            </td>

                            <td style="min-width:180px">
                                <?= e($log['keterangan'] ?? '-') ?>
                            </td>

                            <td style="white-space:nowrap">
                                <div class="fw-semibold">
                                    <?= e(date('d-m-Y', strtotime($log['waktu']))) ?>
                                </div>
                                <small class="text-secondary">
                                    <?= e(date('H:i:s', strtotime($log['waktu']))) ?>
                                </small>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5">
                            <div class="empty-state">
                                <i class="bi bi-inbox fs-1"></i>
                                <div class="fw-bold mt-2">Belum ada aktivitas</div>
                                <div style="font-size:12px">
                                    Data aktivitas tidak ditemukan.
                                </div>
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>
        </div>

        <div class="text-secondary mt-3" style="font-size:11px">
            Menampilkan <?= count($logs) ?> dari <?= number_format($totalLog) ?> aktivitas hasil pencarian.
        </div>

    </div>

</main>

</body>
</html>
