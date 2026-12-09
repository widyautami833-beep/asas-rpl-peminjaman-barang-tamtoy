
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Proteksi halaman petugas
if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'petugas') {
    header('Location: ../login.php');
    exit;
}

$namaPetugas = $_SESSION['nama_lengkap'] ?? 'Petugas';

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

function tanggalIndonesia($tanggal) {
    if (!$tanggal) {
        return '-';
    }

    return date('d-m-Y', strtotime($tanggal));
}

function statusLabel($status) {
    $labels = [
        'menunggu' => 'Menunggu',
        'disetujui' => 'Disetujui',
        'ditolak' => 'Ditolak',
        'dikembalikan' => 'Dikembalikan'
    ];

    return $labels[$status] ?? ucfirst($status);
}

// Mengambil filter
$cari = trim($_GET['cari'] ?? '');
$tanggalDari = trim($_GET['dari'] ?? '');
$tanggalSampai = trim($_GET['sampai'] ?? '');
$status = trim($_GET['status'] ?? '');

$statusValid = ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'];

if (!in_array($status, $statusValid, true)) {
    $status = '';
}

// Validasi format tanggal
$formatTanggalDari = DateTime::createFromFormat('!Y-m-d', $tanggalDari);
$formatTanggalSampai = DateTime::createFromFormat('!Y-m-d', $tanggalSampai);

if (!$formatTanggalDari || $formatTanggalDari->format('Y-m-d') !== $tanggalDari) {
    $tanggalDari = '';
}

if (!$formatTanggalSampai || $formatTanggalSampai->format('Y-m-d') !== $tanggalSampai) {
    $tanggalSampai = '';
}

if ($tanggalDari && $tanggalSampai && $tanggalDari > $tanggalSampai) {
    $tanggalSampai = '';
}

// Membuat query berdasarkan filter
$where = [];
$params = [];

if ($cari !== '') {
    $where[] = "(
        u.nama_lengkap LIKE ?
        OR b.nama_barang LIKE ?
        OR b.kode_barang LIKE ?
    )";

    $keyword = '%' . $cari . '%';

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if ($tanggalDari !== '') {
    $where[] = "DATE(p.tgl_pengajuan) >= ?";
    $params[] = $tanggalDari;
}

if ($tanggalSampai !== '') {
    $where[] = "DATE(p.tgl_pengajuan) <= ?";
    $params[] = $tanggalSampai;
}

if ($status !== '') {
    $where[] = "p.status = ?";
    $params[] = $status;
}

$sql = "
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,

        u.nama_lengkap AS nama_peminjam,

        b.nama_barang,
        b.kode_barang,

        k.nama_kategori,

        petugas.nama_lengkap AS nama_petugas,

        pg.tgl_kembali,
        pg.kondisi_kembali,
        pg.hari_terlambat,
        pg.denda

    FROM peminjaman p

    JOIN users u
        ON p.id_user = u.id_user

    JOIN barang b
        ON p.id_barang = b.id_barang

    LEFT JOIN kategori k
        ON b.id_kategori = k.id_kategori

    LEFT JOIN users petugas
        ON p.id_petugas = petugas.id_user

    LEFT JOIN pengembalian pg
        ON p.id_peminjaman = pg.id_peminjaman
";

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY p.id_peminjaman DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$laporan = $stmt->fetchAll();

// Statistik berdasarkan hasil filter
$totalData = count($laporan);
$totalJumlahBarang = 0;
$totalDenda = 0;

$jumlahMenunggu = 0;
$jumlahDisetujui = 0;
$jumlahDitolak = 0;
$jumlahDikembalikan = 0;

foreach ($laporan as $item) {

    $totalJumlahBarang += (int)$item['jumlah'];
    $totalDenda += (int)($item['denda'] ?? 0);

    switch ($item['status']) {
        case 'menunggu':
            $jumlahMenunggu++;
            break;

        case 'disetujui':
            $jumlahDisetujui++;
            break;

        case 'ditolak':
            $jumlahDitolak++;
            break;

        case 'dikembalikan':
            $jumlahDikembalikan++;
            break;
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Laporan Peminjaman | Petugas</title>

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
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            font-size: 19px;
            margin-bottom: 15px;
        }

        .blue {
            background: #eaf2ff;
            color: #2563eb;
        }

        .green {
            background: #e8f8ef;
            color: #16a34a;
        }

        .orange {
            background: #fff4e5;
            color: #ea8a12;
        }

        .purple {
            background: #f1eaff;
            color: #7c3aed;
        }

        .stat-number {
            font-size: 25px;
            font-weight: 800;
            margin: 0;
        }

        .stat-title {
            font-size: 11px;
            color: #94a3b8;
            margin-top: 5px;
        }

        .section-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 15px;
            padding: 22px;
            margin-top: 23px;
        }

        .section-title {
            font-size: 15px;
            font-weight: 700;
            margin: 0;
        }

        .filter-label {
            font-size: 11px;
            font-weight: 700;
            color: #475569;
            margin-bottom: 7px;
        }

        .form-control,
        .form-select {
            font-size: 12px;
            padding: 11px 12px;
            border-radius: 9px;
            border-color: #e2e8f0;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(59,130,246,.10);
        }

        .table {
            font-size: 11px;
            vertical-align: middle;
            white-space: nowrap;
        }

        .table thead th {
            background: #f8fafc;
            color: #64748b;
            font-weight: 700;
            padding: 14px;
            border-bottom: none;
        }

        .table tbody td {
            padding: 14px;
            color: #475569;
        }

        .badge-status {
            padding: 7px 10px;
            border-radius: 7px;
            font-size: 10px;
            font-weight: 600;
        }

        .status-menunggu {
            background: #fff4e5;
            color: #d97706;
        }

        .status-disetujui {
            background: #e8f8ef;
            color: #15803d;
        }

        .status-ditolak {
            background: #feecec;
            color: #dc2626;
        }

        .status-dikembalikan {
            background: #eaf2ff;
            color: #2563eb;
        }

        .btn-filter {
            background: #2563eb;
            color: white;
            border: none;
            border-radius: 9px;
            padding: 11px 16px;
            font-size: 12px;
            font-weight: 600;
        }

        .btn-filter:hover {
            background: #1d4ed8;
            color: white;
        }

        .btn-reset {
            background: #f1f5f9;
            color: #475569;
            border: none;
            border-radius: 9px;
            padding: 11px 16px;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
        }

        .btn-reset:hover {
            background: #e2e8f0;
            color: #334155;
        }

        .btn-pdf {
            background: #dc2626;
            color: white;
            border: none;
            border-radius: 9px;
            padding: 11px 16px;
            font-size: 12px;
            font-weight: 600;
        }

        .btn-pdf:hover {
            background: #b91c1c;
            color: white;
        }

        /* TOTAL DENDA */
        .total-denda-box {
            margin-bottom: 20px;
            padding: 20px 22px;
            background: #fff7ed;
            border: 1px solid #fed7aa;
            border-radius: 13px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .total-denda-label {
            font-size: 12px;
            color: #9a3412;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .total-denda-nominal {
            font-size: 25px;
            font-weight: 800;
            color: #ea580c;
            margin: 0;
        }

        .total-denda-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: #ffedd5;
            color: #ea580c;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 23px;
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

            .section-card {
                padding: 15px;
            }

            .total-denda-nominal {
                font-size: 21px;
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

    <a href="pengajuan.php" class="menu-link">
        <i class="bi bi-clipboard-check"></i>
        <span>Data Pengajuan</span>
    </a>

    <a href="pengembalian.php" class="menu-link">
        <i class="bi bi-arrow-counterclockwise"></i>
        <span>Pengembalian Barang</span>
    </a>

    <a href="laporan.php" class="menu-link active">
        <i class="bi bi-file-earmark-bar-graph"></i>
        <span>Laporan Peminjaman</span>
    </a>

    <div class="menu-label">AKUN</div>

    <a href="../auth/logout.php" class="menu-link logout-link">
        <i class="bi bi-box-arrow-left"></i>
        <span>Keluar</span>
    </a>

</aside>

<!-- MAIN CONTENT -->
<main class="main-content">

    <div class="topbar">

        <div>
            <h2 class="page-title">Laporan Peminjaman</h2>
            <p class="page-subtitle">
                Lihat dan kelola laporan riwayat peminjaman barang
            </p>
        </div>

        <div class="profile">

            <div class="profile-icon">
                <?= e(strtoupper(substr($namaPetugas, 0, 1))) ?>
            </div>

            <div class="profile-text">
                <div class="profile-name"><?= e($namaPetugas) ?></div>
                <div class="profile-role">Petugas</div>
            </div>

        </div>

    </div>

    <!-- STATISTIK -->
    <div class="row g-3">

        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon blue">
                    <i class="bi bi-clipboard-data"></i>
                </div>

                <h3 class="stat-number">
                    <?= number_format($totalData) ?>
                </h3>

                <div class="stat-title">Total Peminjaman</div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon orange">
                    <i class="bi bi-hourglass-split"></i>
                </div>

                <h3 class="stat-number">
                    <?= number_format($jumlahMenunggu) ?>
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
                    <?= number_format($jumlahDisetujui + $jumlahDikembalikan) ?>
                </h3>

                <div class="stat-title">Disetujui / Dikembalikan</div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon purple">
                    <i class="bi bi-box-seam"></i>
                </div>

                <h3 class="stat-number">
                    <?= number_format($totalJumlahBarang) ?>
                </h3>

                <div class="stat-title">Total Unit Barang Dipinjam</div>
            </div>
        </div>

    </div>

    <!-- FILTER -->
    <section class="section-card">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

            <div>
                <h5 class="section-title">Filter Laporan</h5>
                <small class="text-secondary">
                    Sesuaikan data berdasarkan tanggal, status, atau kata kunci
                </small>
            </div>

        </div>

        <form method="GET">

            <div class="row g-3">

                <div class="col-12 col-lg-4">

                    <label class="filter-label">Cari Data</label>

                    <input
                        type="text"
                        name="cari"
                        class="form-control"
                        placeholder="Nama peminjam, barang, atau kode..."
                        value="<?= e($cari) ?>">

                </div>

                <div class="col-6 col-lg-2">

                    <label class="filter-label">Tanggal Dari</label>

                    <input
                        type="date"
                        name="dari"
                        class="form-control"
                        value="<?= e($tanggalDari) ?>">

                </div>

                <div class="col-6 col-lg-2">

                    <label class="filter-label">Tanggal Sampai</label>

                    <input
                        type="date"
                        name="sampai"
                        class="form-control"
                        value="<?= e($tanggalSampai) ?>">

                </div>

                <div class="col-12 col-lg-2">

                    <label class="filter-label">Status Peminjaman</label>

                    <select name="status" class="form-select">

                        <option value="">Semua Status</option>

                        <option value="menunggu" <?= $status === 'menunggu' ? 'selected' : '' ?>>
                            Menunggu
                        </option>

                        <option value="disetujui" <?= $status === 'disetujui' ? 'selected' : '' ?>>
                            Disetujui
                        </option>

                        <option value="ditolak" <?= $status === 'ditolak' ? 'selected' : '' ?>>
                            Ditolak
                        </option>

                        <option value="dikembalikan" <?= $status === 'dikembalikan' ? 'selected' : '' ?>>
                            Dikembalikan
                        </option>

                    </select>

                </div>

                <div class="col-12 col-lg-2 d-flex align-items-end gap-2">

                    <button type="submit" class="btn-filter flex-grow-1">
                        <i class="bi bi-search me-1"></i>
                        Filter
                    </button>

                    <a href="laporan.php" class="btn-reset">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>

                </div>

            </div>

        </form>

    </section>

    <!-- TABEL LAPORAN -->
    <section class="section-card">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

            <div>
                <h5 class="section-title">Riwayat Peminjaman</h5>

                <small class="text-secondary">
                    Menampilkan <?= number_format($totalData) ?> data peminjaman
                </small>
            </div>

            <button
                type="button"
                class="btn-pdf"
                id="btnExportPDF">

                <i class="bi bi-file-earmark-pdf me-1"></i>
                Export PDF
            </button>

        </div>

        <!-- TOTAL DENDA DI ATAS TABEL -->
        <div class="total-denda-box">

            <div>
                <div class="total-denda-label">
                    TOTAL DENDA KESELURUHAN
                </div>

                <h3 class="total-denda-nominal">
                    Rp<?= number_format($totalDenda, 0, ',', '.') ?>
                </h3>

                <small class="text-secondary">
                    Akumulasi denda berdasarkan data sesuai filter
                </small>
            </div>

            <div class="total-denda-icon">
                <i class="bi bi-cash-stack"></i>
            </div>

        </div>

        <div class="table-responsive">

            <table class="table" id="tabelLaporan">

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>ID</th>
                        <th>Peminjam</th>
                        <th>Nama Barang</th>
                        <th>Kode</th>
                        <th>Jumlah</th>
                        <th>Tgl. Pengajuan</th>
                        <th>Tgl. Pinjam</th>
                        <th>Batas Kembali</th>
                        <th>Status</th>
                        <th>Tgl. Dikembalikan</th>
                        <th>Denda</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!empty($laporan)): ?>

                    <?php foreach ($laporan as $no => $row): ?>

                        <tr>

                            <td><?= $no + 1 ?></td>

                            <td>#<?= (int)$row['id_peminjaman'] ?></td>

                            <td class="fw-semibold">
                                <?= e($row['nama_peminjam']) ?>
                            </td>

                            <td>
                                <?= e($row['nama_barang']) ?>
                            </td>

                            <td>
                                <?= e($row['kode_barang']) ?>
                            </td>

                            <td>
                                <?= (int)$row['jumlah'] ?> unit
                            </td>

                            <td>
                                <?= tanggalIndonesia($row['tgl_pengajuan']) ?>
                            </td>

                            <td>
                                <?= tanggalIndonesia($row['tgl_pinjam']) ?>
                            </td>

                            <td>
                                <?= tanggalIndonesia($row['tgl_kembali_rencana']) ?>
                            </td>

                            <td>
                                <span class="badge-status status-<?= e($row['status']) ?>">
                                    <?= e(statusLabel($row['status'])) ?>
                                </span>
                            </td>

                            <td>
                                <?= tanggalIndonesia($row['tgl_kembali']) ?>
                            </td>

                            <td>
                                Rp<?= number_format((int)($row['denda'] ?? 0), 0, ',', '.') ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="12" class="text-center py-5 text-secondary">
                            <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                            Tidak ada data peminjaman yang ditemukan
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <div class="mt-3 text-secondary" style="font-size:11px;">
            <i class="bi bi-info-circle me-1"></i>
            Data laporan mengikuti filter yang sedang diterapkan.
        </div>

    </section>

    <footer class="text-center text-secondary small mt-4">
        Sistem Informasi Peminjaman Barang &copy; 2026
    </footer>

</main>

<!-- LIBRARY PDF -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.4/jspdf.plugin.autotable.min.js"></script>

<script>
document.getElementById('btnExportPDF').addEventListener('click', function () {

    const { jsPDF } = window.jspdf;

    const dataLaporan = <?= json_encode([
        'total' => $totalData,
        'dari' => $tanggalDari,
        'sampai' => $tanggalSampai,
        'status' => $status ? statusLabel($status) : 'Semua Status',
        'cari' => $cari,
        'totalDenda' => $totalDenda
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

    if (dataLaporan.total === 0) {
        alert('Tidak ada data untuk diekspor.');
        return;
    }

    const doc = new jsPDF({
        orientation: 'landscape',
        unit: 'mm',
        format: 'a4'
    });

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(17);
    doc.text('LAPORAN PEMINJAMAN BARANG', 148, 17, {
        align: 'center'
    });

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9);

    doc.text('Sistem Informasi Peminjaman Barang', 148, 23, {
        align: 'center'
    });

    doc.setDrawColor(210, 220, 235);
    doc.line(12, 28, 285, 28);

    let informasi = 'Status: ' + dataLaporan.status;

    if (dataLaporan.dari) {
        informasi += ' | Dari: ' + dataLaporan.dari;
    }

    if (dataLaporan.sampai) {
        informasi += ' | Sampai: ' + dataLaporan.sampai;
    }

    if (dataLaporan.cari) {
        informasi += ' | Pencarian: ' + dataLaporan.cari;
    }

    doc.text(informasi, 12, 35);
    doc.text('Total data: ' + dataLaporan.total, 12, 41);

    doc.autoTable({
        html: '#tabelLaporan',
        startY: 47,
        theme: 'grid',

        styles: {
            font: 'helvetica',
            fontSize: 7,
            cellPadding: 2,
            overflow: 'linebreak'
        },

        headStyles: {
            fillColor: [37, 99, 235],
            textColor: [255, 255, 255],
            fontStyle: 'bold'
        },

        alternateRowStyles: {
            fillColor: [245, 248, 252]
        },

        margin: {
            left: 12,
            right: 12
        }
    });

    // Total denda di bawah tabel PDF
    const posisiY = doc.lastAutoTable.finalY + 12;

    // Jika mendekati batas halaman, buat halaman baru
    if (posisiY + 12 > 195) {
        doc.addPage();
    }

    const posisiDenda = (posisiY + 12 > 195) ? 20 : posisiY;

    doc.setFillColor(255, 247, 237);
    doc.roundedRect(12, posisiDenda - 7, 273, 18, 3, 3, 'F');

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(10);
    doc.setTextColor(154, 52, 18);

    doc.text('TOTAL DENDA KESELURUHAN', 17, posisiDenda + 1);

    doc.text(
        'Rp' + Number(dataLaporan.totalDenda).toLocaleString('id-ID'),
        280,
        posisiDenda + 1,
        { align: 'right' }
    );

    const tanggal = new Date().toISOString().slice(0, 10);

    doc.save('laporan-peminjaman-' + tanggal + '.pdf');

});
</script>

</body>
</html>
