
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Proteksi halaman khusus petugas
if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'petugas') {
    header('Location: ../login.php');
    exit;
}

$namaPetugas = $_SESSION['nama_lengkap'] ?? 'Petugas';
$idPetugas = (int) $_SESSION['id_user'];

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Fungsi keamanan
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Pesan notifikasi
$pesan = $_SESSION['flash_pesan'] ?? '';
$jenisPesan = $_SESSION['flash_jenis'] ?? 'success';

unset($_SESSION['flash_pesan'], $_SESSION['flash_jenis']);

// =====================================
// PROSES PERSETUJUAN DAN PENOLAKAN
// =====================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        die('Permintaan tidak valid. Silakan muat ulang halaman.');
    }

    $idPeminjaman = filter_var(
        $_POST['id_peminjaman'] ?? null,
        FILTER_VALIDATE_INT
    );

    $aksi = $_POST['aksi'] ?? '';

    try {

        if (!$idPeminjaman || !in_array($aksi, ['setujui', 'tolak'], true)) {
            throw new Exception('Data permintaan tidak valid.');
        }

        $pdo->beginTransaction();

        // Mengunci data peminjaman dan barang
        $stmt = $pdo->prepare("
            SELECT
                p.id_peminjaman,
                p.id_barang,
                p.jumlah,
                p.status,
                p.tgl_pinjam,
                p.tgl_kembali_rencana,
                b.nama_barang,
                b.stok
            FROM peminjaman p
            INNER JOIN barang b ON p.id_barang = b.id_barang
            WHERE p.id_peminjaman = ?
            FOR UPDATE
        ");

        $stmt->execute([$idPeminjaman]);
        $data = $stmt->fetch();

        if (!$data) {
            throw new Exception('Data pengajuan tidak ditemukan.');
        }

        if ($data['status'] !== 'menunggu') {
            throw new Exception('Pengajuan ini sudah diproses sebelumnya.');
        }

        // =========================
        // SETUJUI PENGAJUAN
        // =========================
        if ($aksi === 'setujui') {

            if (
                empty($data['tgl_pinjam']) ||
                empty($data['tgl_kembali_rencana'])
            ) {
                throw new Exception('Tanggal peminjaman belum lengkap.');
            }

            if ($data['tgl_kembali_rencana'] < $data['tgl_pinjam']) {
                throw new Exception('Tanggal kembali tidak boleh sebelum tanggal pinjam.');
            }

            if ((int) $data['jumlah'] <= 0) {
                throw new Exception('Jumlah peminjaman tidak valid.');
            }

            if ((int) $data['stok'] < (int) $data['jumlah']) {
                throw new Exception(
                    'Stok ' . $data['nama_barang'] . ' tidak mencukupi.'
                );
            }

            // Kurangi stok barang
            $stmtStok = $pdo->prepare("
                UPDATE barang
                SET stok = stok - ?
                WHERE id_barang = ?
                AND stok >= ?
            ");

            $stmtStok->execute([
                $data['jumlah'],
                $data['id_barang'],
                $data['jumlah']
            ]);

            if ($stmtStok->rowCount() !== 1) {
                throw new Exception('Gagal memperbarui stok barang.');
            }

            // Ubah status menjadi disetujui
            $stmtUpdate = $pdo->prepare("
                UPDATE peminjaman
                SET status = 'disetujui',
                    id_petugas = ?
                WHERE id_peminjaman = ?
                AND status = 'menunggu'
            ");

            $stmtUpdate->execute([
                $idPetugas,
                $idPeminjaman
            ]);

            if ($stmtUpdate->rowCount() !== 1) {
                throw new Exception('Gagal menyetujui pengajuan.');
            }

            $pesanBerhasil = 'Pengajuan peminjaman berhasil disetujui.';
        }

        // =========================
        // TOLAK PENGAJUAN
        // =========================
        else {

            $stmtUpdate = $pdo->prepare("
                UPDATE peminjaman
                SET status = 'ditolak',
                    id_petugas = ?
                WHERE id_peminjaman = ?
                AND status = 'menunggu'
            ");

            $stmtUpdate->execute([
                $idPetugas,
                $idPeminjaman
            ]);

            if ($stmtUpdate->rowCount() !== 1) {
                throw new Exception('Gagal menolak pengajuan.');
            }

            $pesanBerhasil = 'Pengajuan peminjaman berhasil ditolak.';
        }

        $pdo->commit();

        $_SESSION['flash_pesan'] = $pesanBerhasil;
        $_SESSION['flash_jenis'] = 'success';

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $_SESSION['flash_pesan'] = $e->getMessage();
        $_SESSION['flash_jenis'] = 'danger';
    }

    header('Location: pengajuan.php');
    exit;
}

// =====================================
// FILTER STATUS
// =====================================
$filterStatus = $_GET['status'] ?? 'semua';

$statusValid = [
    'semua',
    'menunggu',
    'disetujui',
    'ditolak',
    'dikembalikan'
];

if (!in_array($filterStatus, $statusValid, true)) {
    $filterStatus = 'semua';
}

// =====================================
// STATISTIK PENGAJUAN
// =====================================
$totalPengajuan = $pdo->query("
    SELECT COUNT(*) FROM peminjaman
")->fetchColumn();

$totalMenunggu = $pdo->query("
    SELECT COUNT(*) FROM peminjaman
    WHERE status = 'menunggu'
")->fetchColumn();

$totalDisetujui = $pdo->query("
    SELECT COUNT(*) FROM peminjaman
    WHERE status = 'disetujui'
")->fetchColumn();

$totalDitolak = $pdo->query("
    SELECT COUNT(*) FROM peminjaman
    WHERE status = 'ditolak'
")->fetchColumn();

// =====================================
// DATA PENGAJUAN
// =====================================
$sql = "
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        u.nama_lengkap,
        b.kode_barang,
        b.nama_barang,
        b.stok
    FROM peminjaman p
    INNER JOIN users u ON p.id_user = u.id_user
    INNER JOIN barang b ON p.id_barang = b.id_barang
";

if ($filterStatus !== 'semua') {
    $sql .= " WHERE p.status = :status ";
}

$sql .= " ORDER BY p.id_peminjaman DESC";

$stmt = $pdo->prepare($sql);

if ($filterStatus !== 'semua') {
    $stmt->bindValue(':status', $filterStatus);
}

$stmt->execute();
$dataPengajuan = $stmt->fetchAll();

// Badge status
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

    <title>Data Pengajuan | Petugas</title>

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
            margin-bottom: 27px;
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

        .stat-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 15px;
            padding: 20px;
            height: 100%;
        }

        .stat-icon {
            width: 42px;
            height: 42px;
            display: flex;
            justify-content: center;
            align-items: center;
            border-radius: 12px;
            font-size: 20px;
            margin-bottom: 15px;
        }

        .blue { background: #eaf2ff; color: #2563eb; }
        .green { background: #e8f8ef; color: #16a34a; }
        .orange { background: #fff4e5; color: #ea8a12; }
        .red { background: #fff0f0; color: #dc2626; }

        .stat-number {
            font-size: 25px;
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

        .btn-action {
            font-size: 11px;
            padding: 7px 10px;
            border-radius: 7px;
        }

        .filter-select {
            max-width: 200px;
            font-size: 12px;
            padding: 9px 12px;
        }

        .empty-icon {
            font-size: 35px;
            color: #cbd5e1;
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

            .section-card {
                padding: 15px;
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

    <a href="dashboard.php" class="menu-link">
        <i class="bi bi-grid"></i>
        <span>Dashboard</span>
    </a>

    <a href="pengajuan.php" class="menu-link active">
        <i class="bi bi-clipboard-check"></i>
        <span>Data Pengajuan</span>
    </a>

    <a href="pengembalian.php" class="menu-link">
        <i class="bi bi-arrow-counterclockwise"></i>
        <span>Pengembalian Barang</span>
    </a>

<a href="laporan.php" class="menu-link">
    <i class="bi bi-file-earmark-bar-graph"></i>
    <span>Laporan Peminjaman</span>
</a>

    <div class="menu-label">AKUN</div>

    <a href="../auth/logout.php" class="menu-link">
        <i class="bi bi-box-arrow-left"></i>
        <span>Keluar</span>
    </a>

</aside>

<!-- MAIN CONTENT -->
<main class="main-content">

    <div class="topbar">

        <div>
            <h2 class="page-title">Data Pengajuan</h2>

            <p class="page-subtitle">
                Kelola pengajuan peminjaman barang dari peminjam
            </p>
        </div>

        <div class="profile">

            <div class="profile-icon">
                <?= strtoupper(substr($namaPetugas, 0, 1)) ?>
            </div>

            <div class="profile-text">
                <div class="profile-name"><?= e($namaPetugas) ?></div>
                <div class="profile-role">Petugas</div>
            </div>

        </div>

    </div>

    <!-- NOTIFIKASI -->
    <?php if ($pesan !== ''): ?>

        <div class="alert alert-<?= e($jenisPesan) ?> alert-dismissible fade show">

            <?= e($pesan) ?>

            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

        </div>

    <?php endif; ?>

    <!-- STATISTIK -->
    <div class="row g-3">

        <div class="col-6 col-xl-3">

            <div class="stat-card">

                <div class="stat-icon blue">
                    <i class="bi bi-clipboard-data"></i>
                </div>

                <h3 class="stat-number">
                    <?= number_format($totalPengajuan) ?>
                </h3>

                <div class="stat-title">Total Pengajuan</div>

            </div>

        </div>

        <div class="col-6 col-xl-3">

            <div class="stat-card">

                <div class="stat-icon orange">
                    <i class="bi bi-hourglass-split"></i>
                </div>

                <h3 class="stat-number">
                    <?= number_format($totalMenunggu) ?>
                </h3>

                <div class="stat-title">Menunggu</div>

            </div>

        </div>

        <div class="col-6 col-xl-3">

            <div class="stat-card">

                <div class="stat-icon green">
                    <i class="bi bi-check-circle"></i>
                </div>

                <h3 class="stat-number">
                    <?= number_format($totalDisetujui) ?>
                </h3>

                <div class="stat-title">Disetujui</div>

            </div>

        </div>

        <div class="col-6 col-xl-3">

            <div class="stat-card">

                <div class="stat-icon red">
                    <i class="bi bi-x-circle"></i>
                </div>

                <h3 class="stat-number">
                    <?= number_format($totalDitolak) ?>
                </h3>

                <div class="stat-title">Ditolak</div>

            </div>

        </div>

    </div>

    <!-- TABEL PENGAJUAN -->
    <section class="section-card">

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

            <div>
                <h5 class="section-title">Daftar Pengajuan Peminjaman</h5>

                <small class="text-secondary">
                    Informasi dan status pengajuan barang
                </small>
            </div>

            <form method="GET">

                <select name="status"
                    class="form-select filter-select"
                    onchange="this.form.submit()">

                    <option value="semua"
                        <?= $filterStatus === 'semua' ? 'selected' : '' ?>>
                        Semua Status
                    </option>

                    <option value="menunggu"
                        <?= $filterStatus === 'menunggu' ? 'selected' : '' ?>>
                        Menunggu
                    </option>

                    <option value="disetujui"
                        <?= $filterStatus === 'disetujui' ? 'selected' : '' ?>>
                        Disetujui
                    </option>

                    <option value="ditolak"
                        <?= $filterStatus === 'ditolak' ? 'selected' : '' ?>>
                        Ditolak
                    </option>

                    <option value="dikembalikan"
                        <?= $filterStatus === 'dikembalikan' ? 'selected' : '' ?>>
                        Dikembalikan
                    </option>

                </select>

            </form>

        </div>

        <div class="table-responsive">

            <table class="table">

                <thead>

                    <tr>
                        <th>No.</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pengajuan</th>
                        <th>Tanggal Pinjam</th>
                        <th>Tanggal Kembali</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (count($dataPengajuan) > 0): ?>

                    <?php foreach ($dataPengajuan as $i => $row): ?>

                        <tr>

                            <td><?= $i + 1 ?></td>

                            <td class="fw-semibold">
                                <?= e($row['nama_lengkap']) ?>
                            </td>

                            <td>
                                <div class="fw-semibold">
                                    <?= e($row['nama_barang']) ?>
                                </div>

                                <small class="text-secondary">
                                    <?= e($row['kode_barang']) ?>
                                </small>
                            </td>

                            <td>
                                <?= e($row['jumlah']) ?> unit
                            </td>

                            <td>
                                <?= $row['tgl_pengajuan']
                                    ? e(date('d-m-Y', strtotime($row['tgl_pengajuan'])))
                                    : '-' ?>
                            </td>

                            <td>
                                <?= $row['tgl_pinjam']
                                    ? e(date('d-m-Y', strtotime($row['tgl_pinjam'])))
                                    : '-' ?>
                            </td>

                            <td>
                                <?= $row['tgl_kembali_rencana']
                                    ? e(date('d-m-Y', strtotime($row['tgl_kembali_rencana'])))
                                    : '-' ?>
                            </td>

                            <td>
                                <?= badgeStatus($row['status']) ?>
                            </td>

                            <td>

                                <?php if ($row['status'] === 'menunggu'): ?>

                                    <div class="d-flex gap-1">

                                        <form method="POST"
                                            onsubmit="return confirm('Yakin ingin menyetujui pengajuan ini? Stok barang akan dikurangi.')">

                                            <input type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION['csrf_token']) ?>">

                                            <input type="hidden"
                                                name="id_peminjaman"
                                                value="<?= (int) $row['id_peminjaman'] ?>">

                                            <input type="hidden"
                                                name="aksi"
                                                value="setujui">

                                            <button type="submit"
                                                class="btn btn-success btn-action">
                                                <i class="bi bi-check-lg"></i>
                                                Setujui
                                            </button>

                                        </form>

                                        <form method="POST"
                                            onsubmit="return confirm('Yakin ingin menolak pengajuan ini?')">

                                            <input type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION['csrf_token']) ?>">

                                            <input type="hidden"
                                                name="id_peminjaman"
                                                value="<?= (int) $row['id_peminjaman'] ?>">

                                            <input type="hidden"
                                                name="aksi"
                                                value="tolak">

                                            <button type="submit"
                                                class="btn btn-danger btn-action">
                                                <i class="bi bi-x-lg"></i>
                                                Tolak
                                            </button>

                                        </form>

                                    </div>

                                <?php else: ?>

    <div class="d-flex flex-wrap gap-1">

        <span class="text-secondary small align-self-center me-1">
            Sudah diproses
        </span>

        <?php if (in_array($row['status'], ['disetujui', 'dikembalikan'], true)): ?>

            <a href="struk.php?id=<?= (int) $row['id_peminjaman'] ?>"
               target="_blank"
               class="btn btn-sm btn-outline-success">
                <i class="bi bi-receipt"></i> Struk
            </a>

        <?php endif; ?>

    </div>

<?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="9" class="text-center py-5">

                            <i class="bi bi-inbox empty-icon d-block mb-2"></i>

                            <span class="text-secondary">
                                Belum ada data pengajuan peminjaman.
                            </span>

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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
