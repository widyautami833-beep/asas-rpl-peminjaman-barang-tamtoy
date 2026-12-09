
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

$pesan = '';
$error = '';

/* =========================================
   PROSES PERSETUJUAN DAN PENOLAKAN
========================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $aksi = $_POST['aksi'] ?? '';
        $id = (int)($_POST['id_peminjaman'] ?? 0);

        try {
            if ($id <= 0) {
                throw new Exception('Data peminjaman tidak valid.');
            }

            if ($aksi === 'setujui') {
                $pdo->beginTransaction();

                // Ambil data peminjaman dan kunci data barang
                $stmt = $pdo->prepare("
                    SELECT
                        p.*,
                        b.stok,
                        b.nama_barang
                    FROM peminjaman p
                    INNER JOIN barang b ON p.id_barang = b.id_barang
                    WHERE p.id_peminjaman = ?
                    FOR UPDATE
                ");
                $stmt->execute([$id]);
                $data = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$data) {
                    throw new Exception('Data peminjaman tidak ditemukan.');
                }

                if ($data['status'] !== 'menunggu') {
                    throw new Exception('Pengajuan ini sudah diproses.');
                }

                // Pastikan tanggal rencana kembali tidak sebelum tanggal pinjam
                if ($data['tgl_kembali_rencana'] < $data['tgl_pinjam']) {
                    throw new Exception(
                        'Tanggal kembali tidak boleh lebih awal daripada tanggal pinjam.'
                    );
                }

                // Periksa stok barang
                if ((int)$data['jumlah'] > (int)$data['stok']) {
                    throw new Exception('Stok barang tidak mencukupi.');
                }

                // Kurangi stok barang
                $stmt = $pdo->prepare("
                    UPDATE barang
                    SET stok = stok - ?
                    WHERE id_barang = ?
                      AND stok >= ?
                ");

                $stmt->execute([
                    $data['jumlah'],
                    $data['id_barang'],
                    $data['jumlah']
                ]);

                if ($stmt->rowCount() !== 1) {
                    throw new Exception('Gagal memperbarui stok barang.');
                }

                // Setujui peminjaman
                // Tanggal pinjam tetap menggunakan tanggal dari pengajuan.
                $stmt = $pdo->prepare("
                    UPDATE peminjaman
                    SET status = 'disetujui',
                        id_petugas = ?
                    WHERE id_peminjaman = ?
                      AND status = 'menunggu'
                ");

                $stmt->execute([
                    $_SESSION['id_user'],
                    $id
                ]);

                if ($stmt->rowCount() !== 1) {
                    throw new Exception(
                        'Pengajuan gagal disetujui atau sudah diproses.'
                    );
                }

                $pdo->commit();

                $pesan = 'Pengajuan peminjaman berhasil disetujui. Stok barang telah dikurangi.';
            }

            elseif ($aksi === 'tolak') {
                $stmt = $pdo->prepare("
                    UPDATE peminjaman
                    SET status = 'ditolak',
                        id_petugas = ?
                    WHERE id_peminjaman = ?
                      AND status = 'menunggu'
                ");

                $stmt->execute([
                    $_SESSION['id_user'],
                    $id
                ]);

                if ($stmt->rowCount() !== 1) {
                    throw new Exception(
                        'Pengajuan tidak ditemukan atau sudah diproses.'
                    );
                }

                $pesan = 'Pengajuan peminjaman berhasil ditolak.';
            }

            else {
                throw new Exception('Aksi tidak valid.');
            }

        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $ex->getMessage();
        }
    }
}

/* =========================================
   FILTER STATUS
========================================= */
$filter = $_GET['status'] ?? 'semua';

$statusValid = [
    'semua',
    'menunggu',
    'disetujui',
    'ditolak',
    'dikembalikan'
];

if (!in_array($filter, $statusValid, true)) {
    $filter = 'semua';
}

/* =========================================
   DATA PEMINJAMAN
========================================= */
$sql = "
    SELECT
        p.id_peminjaman,
        p.id_user,
        p.id_barang,
        p.id_petugas,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        u.nama_lengkap,
        u.username,
        b.kode_barang,
        b.nama_barang,
        pt.nama_lengkap AS nama_petugas
    FROM peminjaman p
    INNER JOIN users u ON p.id_user = u.id_user
    INNER JOIN barang b ON p.id_barang = b.id_barang
    LEFT JOIN users pt ON p.id_petugas = pt.id_user
";

if ($filter !== 'semua') {
    $sql .= " WHERE p.status = :status";
}

$sql .= " ORDER BY p.id_peminjaman DESC";

$stmt = $pdo->prepare($sql);

if ($filter !== 'semua') {
    $stmt->bindValue(':status', $filter);
}

$stmt->execute();
$peminjaman = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   STATISTIK
========================================= */
$statistik = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'menunggu'), 0) AS menunggu,
        COALESCE(SUM(status = 'disetujui'), 0) AS disetujui,
        COALESCE(SUM(status = 'ditolak'), 0) AS ditolak,
        COALESCE(SUM(status = 'dikembalikan'), 0) AS dikembalikan
    FROM peminjaman
")->fetch(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Data Peminjaman | PinjamBarang</title>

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

        .orange {
            background: #fff4e8;
            color: #ea580c;
        }

        .green {
            background: #e9f9f0;
            color: #16a34a;
        }

        .red {
            background: #fff0f0;
            color: #dc2626;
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

        .badge {
            font-size: 10px;
            padding: 7px 9px;
        }

        .btn {
            font-size: 12px;
            font-weight: 600;
        }

        .filter-link {
            display: inline-block;
            text-decoration: none;
            color: #64748b;
            background: #f8fafc;
            padding: 9px 13px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 600;
        }

        .filter-link.active {
            color: white;
            background: #2563eb;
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
    </style>
</head>

<body>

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

    <a href="peminjaman.php" class="menu-link active">
        <i class="bi bi-arrow-left-right"></i>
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

    <div class="menu-label">Akun</div>

    <a href="../auth/logout.php" class="menu-link">
        <i class="bi bi-box-arrow-left"></i>
        <span>Keluar</span>
    </a>

</aside>

<main class="main">

    <div class="topbar">
        <div>
            <div class="page-title">Data Peminjaman</div>
            <div class="page-subtitle">
                Kelola pengajuan peminjaman barang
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

    <?php if ($pesan): ?>
        <div class="alert alert-success">
            <i class="bi bi-check-circle me-1"></i>
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <i class="bi bi-exclamation-circle me-1"></i>
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <div class="row g-3">

        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="stat-icon blue">
                    <i class="bi bi-clipboard-data"></i>
                </div>

                <div class="stat-number">
                    <?= (int)$statistik['total'] ?>
                </div>

                <div class="stat-label">Total Pengajuan</div>
            </div>
        </div>

        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="stat-icon orange">
                    <i class="bi bi-hourglass-split"></i>
                </div>

                <div class="stat-number">
                    <?= (int)$statistik['menunggu'] ?>
                </div>

                <div class="stat-label">Menunggu</div>
            </div>
        </div>

        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="stat-icon green">
                    <i class="bi bi-check-circle"></i>
                </div>

                <div class="stat-number">
                    <?= (int)$statistik['disetujui'] ?>
                </div>

                <div class="stat-label">Disetujui</div>
            </div>
        </div>

        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="stat-icon red">
                    <i class="bi bi-x-circle"></i>
                </div>

                <div class="stat-number">
                    <?= (int)$statistik['ditolak'] ?>
                </div>

                <div class="stat-label">Ditolak</div>
            </div>
        </div>

    </div>

    <!-- DAFTAR PEMINJAMAN -->
    <div class="content-card">

        <div class="mb-4">
            <div class="section-title">
                Daftar Pengajuan Peminjaman
            </div>

            <div class="section-subtitle">
                Periksa dan proses pengajuan dari pengguna
            </div>
        </div>

        <!-- FILTER STATUS -->
        <div class="d-flex flex-wrap gap-2 mb-4">

            <?php
            $filterNama = [
                'semua' => 'Semua',
                'menunggu' => 'Menunggu',
                'disetujui' => 'Disetujui',
                'ditolak' => 'Ditolak',
                'dikembalikan' => 'Dikembalikan'
            ];
            ?>

            <?php foreach ($filterNama as $key => $label): ?>
                <a
                    href="?status=<?= e($key) ?>"
                    class="filter-link <?= $filter === $key ? 'active' : '' ?>"
                >
                    <?= e($label) ?>
                </a>
            <?php endforeach; ?>

        </div>

        <div class="table-responsive">

            <table class="table table-hover align-middle">

                <thead>
                    <tr>
                        <th>No</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pengajuan</th>
                        <th>Tanggal Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Status</th>
                        <th>Petugas</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$peminjaman): ?>
                    <tr>
                        <td colspan="10" class="text-center text-muted py-4">
                            Belum ada data peminjaman.
                        </td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($peminjaman as $i => $p): ?>

                    <tr>
                        <td><?= $i + 1 ?></td>

                        <td>
                            <strong><?= e($p['nama_lengkap']) ?></strong>
                            <div class="text-muted small">
                                @<?= e($p['username']) ?>
                            </div>
                        </td>

                        <td>
                            <strong><?= e($p['nama_barang']) ?></strong>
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
                            <?= e($p['tgl_pinjam']) ?>
                        </td>

                        <td>
                            <?= e($p['tgl_kembali_rencana']) ?>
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

                        <td>

                            <?php if ($p['status'] === 'menunggu'): ?>

                                <div class="d-flex gap-1">

                                    <!-- TOMBOL SETUJUI -->
                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Setujui pengajuan peminjaman ini?')"
                                    >
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="aksi"
                                            value="setujui"
                                        >

                                        <input
                                            type="hidden"
                                            name="id_peminjaman"
                                            value="<?= (int)$p['id_peminjaman'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn btn-sm btn-success"
                                            title="Setujui"
                                        >
                                            <i class="bi bi-check-lg"></i>
                                        </button>
                                    </form>

                                    <!-- TOMBOL TOLAK -->
                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Tolak pengajuan peminjaman ini?')"
                                    >
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="aksi"
                                            value="tolak"
                                        >

                                        <input
                                            type="hidden"
                                            name="id_peminjaman"
                                            value="<?= (int)$p['id_peminjaman'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn btn-sm btn-danger"
                                            title="Tolak"
                                        >
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    </form>

                                </div>

                            <?php else: ?>

                                <span class="text-muted">
                                    Sudah diproses
                                </span>

                            <?php endif; ?>

                        </td>
                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
