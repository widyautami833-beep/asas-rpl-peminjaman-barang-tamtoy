
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'peminjam') {
    header('Location: ../login.php');
    exit;
}

$namaPeminjam = $_SESSION['nama_lengkap'] ?? 'Peminjam';
$idUser = (int) $_SESSION['id_user'];

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

function formatTanggal($tanggal) {
    if (!$tanggal) {
        return '-';
    }

    return date('d-m-Y', strtotime($tanggal));
}

function formatRupiah($angka) {
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function statusLabel($status) {
    $labels = [
        'menunggu' => ['Menunggu Persetujuan', 'warning'],
        'disetujui' => ['Disetujui', 'success'],
        'ditolak' => ['Ditolak', 'danger'],
        'dikembalikan' => ['Dikembalikan', 'primary']
    ];

    return $labels[$status] ?? [ucfirst($status), 'secondary'];
}

// Mengambil riwayat peminjaman
$stmt = $pdo->prepare("
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        b.kode_barang,
        b.nama_barang,
        k.nama_kategori,
        petugas.nama_lengkap AS nama_petugas,
        pg.tgl_kembali,
        pg.kondisi_kembali,
        pg.hari_terlambat,
        pg.denda,
        pg.catatan AS catatan_pengembalian
    FROM peminjaman p
    INNER JOIN barang b
        ON p.id_barang = b.id_barang
    LEFT JOIN kategori k
        ON b.id_kategori = k.id_kategori
    LEFT JOIN users petugas
        ON p.id_petugas = petugas.id_user
    LEFT JOIN pengembalian pg
        ON p.id_peminjaman = pg.id_peminjaman
    WHERE p.id_user = ?
    ORDER BY p.tgl_pengajuan DESC, p.id_peminjaman DESC
");

$stmt->execute([$idUser]);
$riwayat = $stmt->fetchAll();

// Statistik
$totalRiwayat = count($riwayat);
$totalMenunggu = 0;
$totalDisetujui = 0;
$totalDikembalikan = 0;

foreach ($riwayat as $item) {
    if ($item['status'] === 'menunggu') {
        $totalMenunggu++;
    } elseif ($item['status'] === 'disetujui') {
        $totalDisetujui++;
    } elseif ($item['status'] === 'dikembalikan') {
        $totalDikembalikan++;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Riwayat Peminjaman | PinjamBarang</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f4f7fc;
    font-family: 'Inter', sans-serif;
    color: #263449;
}

.sidebar {
    width: 255px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: #fff;
    border-right: 1px solid #e9edf5;
    padding: 25px 17px;
    z-index: 100;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 10px;
    margin-bottom: 38px;
}

.brand-icon {
    width: 42px;
    height: 42px;
    background: #2563eb;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 21px;
}

.brand h5 {
    font-size: 17px;
    font-weight: 800;
    margin: 0;
    color: #1e293b;
}

.brand small {
    color: #94a3b8;
    font-size: 11px;
}

.menu-label {
    color: #a0aabc;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1px;
    padding: 0 12px;
    margin: 25px 0 10px;
}

.menu-link {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 12px 14px;
    margin-bottom: 5px;
    text-decoration: none;
    color: #64748b;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 600;
    transition: .2s;
}

.menu-link i {
    font-size: 18px;
}

.menu-link:hover,
.menu-link.active {
    background: #edf4ff;
    color: #2563eb;
}

.main-content {
    margin-left: 255px;
    padding: 28px 32px;
    min-height: 100vh;
}

.topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 27px;
}

.topbar h4 {
    font-size: 21px;
    font-weight: 800;
    margin: 0;
}

.topbar p {
    color: #94a3b8;
    font-size: 12px;
    margin: 5px 0 0;
}

.profile {
    display: flex;
    align-items: center;
    gap: 10px;
    background: white;
    padding: 9px 14px;
    border-radius: 12px;
    border: 1px solid #edf0f5;
}

.profile-icon {
    width: 34px;
    height: 34px;
    background: #edf4ff;
    color: #2563eb;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.profile strong {
    font-size: 12px;
}

.profile small {
    display: block;
    color: #94a3b8;
    font-size: 10px;
}

.welcome {
    background: linear-gradient(120deg, #2563eb, #4f8df7);
    color: white;
    border-radius: 17px;
    padding: 25px 28px;
    margin-bottom: 25px;
    position: relative;
    overflow: hidden;
}

.welcome h3 {
    font-size: 20px;
    font-weight: 800;
    margin-bottom: 8px;
}

.welcome p {
    font-size: 12px;
    margin: 0;
    opacity: .85;
}

.welcome i {
    position: absolute;
    right: 35px;
    top: 15px;
    font-size: 75px;
    opacity: .15;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 17px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    border: 1px solid #edf0f5;
    border-radius: 15px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
}

.stat-icon {
    width: 45px;
    height: 45px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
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
    background: #fff5e8;
    color: #ea8a16;
}

.stat-card small {
    color: #94a3b8;
    font-size: 11px;
}

.stat-card h4 {
    font-size: 22px;
    font-weight: 800;
    margin: 3px 0 0;
}

.section-card {
    background: white;
    border: 1px solid #edf0f5;
    border-radius: 15px;
    padding: 23px;
    margin-bottom: 22px;
}

.section-title {
    font-size: 15px;
    font-weight: 800;
    margin: 0 0 5px;
}

.section-subtitle {
    color: #94a3b8;
    font-size: 11px;
    margin-bottom: 20px;
}

.btn-ajukan {
    display: inline-block;
    background: #edf4ff;
    color: #2563eb;
    border: none;
    padding: 10px 15px;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
    transition: .2s;
    white-space: nowrap;
}

.btn-ajukan:hover {
    background: #2563eb;
    color: white;
}

.table-responsive {
    width: 100%;
}

.table {
    font-size: 12px;
    vertical-align: middle;
    min-width: 930px;
    margin-bottom: 0;
}

.table thead th {
    background: #f7f9fc;
    color: #718096;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .4px;
    padding: 14px 12px;
    border-bottom: 1px solid #edf0f5;
    white-space: nowrap;
}

.table tbody td {
    padding: 14px 12px;
    border-color: #f0f2f6;
    color: #64748b;
}

.item-name {
    color: #1e293b;
    font-weight: 700;
    margin-bottom: 4px;
}

.item-code {
    color: #94a3b8;
    font-size: 10px;
}

.badge-status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.badge-warning {
    color: #a16207;
    background: #fef3c7;
}

.badge-success {
    color: #15803d;
    background: #dcfce7;
}

.badge-danger {
    color: #b91c1c;
    background: #fee2e2;
}

.badge-primary {
    color: #1d4ed8;
    background: #dbeafe;
}

.badge-secondary {
    color: #475569;
    background: #e2e8f0;
}

.aksi-buttons {
    display: flex;
    align-items: center;
    gap: 7px;
}

.btn-detail {
    background: #edf4ff;
    color: #2563eb;
    border: none;
    padding: 8px 12px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
    transition: .2s;
}

.btn-detail:hover {
    background: #2563eb;
    color: white;
}

.btn-struk {
    display: inline-block;
    background: #e9f9f0;
    color: #15803d;
    border: none;
    padding: 8px 12px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    transition: .2s;
}

.btn-struk:hover {
    background: #15803d;
    color: white;
}

.empty-state {
    text-align: center;
    padding: 45px 15px;
    color: #94a3b8;
}

.empty-state i {
    font-size: 40px;
    display: block;
    margin-bottom: 12px;
    color: #cbd5e1;
}

.empty-state h6 {
    color: #334155;
    font-size: 14px;
    font-weight: 800;
    margin-bottom: 7px;
}

.empty-state p {
    font-size: 12px;
    margin-bottom: 18px;
}

.modal-content {
    border: none;
    border-radius: 15px;
}

.modal-header {
    border-bottom: 1px solid #edf0f5;
    padding: 20px 23px;
}

.modal-title {
    font-size: 15px;
    font-weight: 800;
}

.modal-body {
    padding: 23px;
}

.detail-label {
    color: #94a3b8;
    font-size: 10px;
    font-weight: 700;
    margin-bottom: 5px;
}

.detail-value {
    color: #263449;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 17px;
    overflow-wrap: anywhere;
}

@media(max-width: 1100px) {
    .table {
        min-width: 930px;
    }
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
    .menu-link span,
    .menu-label {
        display: none;
    }

    .menu-link {
        justify-content: center;
        padding: 13px 5px;
    }

    .menu-link i {
        font-size: 20px;
    }

    .main-content {
        margin-left: 75px;
        padding: 22px;
    }
}

@media(max-width: 600px) {
    .main-content {
        padding: 17px 13px;
    }

    .topbar {
        align-items: flex-start;
        gap: 10px;
    }

    .topbar h4 {
        font-size: 17px;
    }

    .profile {
        padding: 7px;
    }

    .profile div:last-child {
        display: none;
    }

    .stats-grid {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .welcome {
        padding: 22px 18px;
    }

    .welcome h3 {
        font-size: 17px;
    }

    .welcome i {
        right: 15px;
        font-size: 55px;
    }

    .section-card {
        padding: 15px;
    }

    .table {
        min-width: 930px;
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
            <h5>PinjamBarang</h5>
            <small>Sistem Peminjaman Barang</small>
        </div>
    </div>

    <div class="menu-label">MENU UTAMA</div>

    <a href="dashboard.php" class="menu-link">
        <i class="bi bi-grid"></i>
        <span>Dashboard</span>
    </a>

    <a href="barang.php" class="menu-link">
        <i class="bi bi-box-seam"></i>
        <span>Data Barang</span>
    </a>

    <a href="ajukan.php" class="menu-link">
        <i class="bi bi-clipboard-plus"></i>
        <span>Ajukan Peminjaman</span>
    </a>

    <a href="riwayat.php" class="menu-link active">
        <i class="bi bi-clock-history"></i>
        <span>Riwayat Peminjaman</span>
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
            <h4>Riwayat Peminjaman</h4>
            <p>Lihat seluruh aktivitas peminjaman barang Anda</p>
        </div>

        <div class="profile">
            <div class="profile-icon">
                <i class="bi bi-person-fill"></i>
            </div>

            <div>
                <strong><?= e($namaPeminjam) ?></strong>
                <small>Peminjam</small>
            </div>
        </div>
    </div>

    <!-- BANNER -->
    <div class="welcome">
        <h3>Riwayat Peminjaman Barang</h3>
        <p>Pantau status pengajuan dan riwayat pengembalian barang yang pernah kamu pinjam.</p>
        <i class="bi bi-clock-history"></i>
    </div>

    <!-- STATISTIK -->
    <div class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="bi bi-journal-text"></i>
            </div>
            <div>
                <small>Total Peminjaman</small>
                <h4><?= number_format($totalRiwayat) ?></h4>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon orange">
                <i class="bi bi-hourglass-split"></i>
            </div>
            <div>
                <small>Menunggu Persetujuan</small>
                <h4><?= number_format($totalMenunggu) ?></h4>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon green">
                <i class="bi bi-check-circle"></i>
            </div>
            <div>
                <small>Disetujui</small>
                <h4><?= number_format($totalDisetujui) ?></h4>
            </div>
        </div>

    </div>

    <!-- DAFTAR RIWAYAT -->
    <section class="section-card">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

            <div>
                <h5 class="section-title">Daftar Riwayat Peminjaman</h5>
                <p class="section-subtitle mb-0">
                    Seluruh data pengajuan peminjaman yang pernah kamu lakukan.
                </p>
            </div>

            <a href="ajukan.php" class="btn-ajukan">
                <i class="bi bi-plus-circle me-1"></i>
                Ajukan Peminjaman
            </a>

        </div>

        <?php if (count($riwayat) > 0): ?>

            <div class="table-responsive">
                <table class="table">

                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Nama Barang</th>
                            <th>Jumlah</th>
                            <th>Tgl. Pengajuan</th>
                            <th>Tgl. Pinjam</th>
                            <th>Rencana Kembali</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($riwayat as $index => $item): ?>
                            <?php
                                [$labelStatus, $warnaStatus] = statusLabel($item['status']);
                            ?>

                            <tr>
                                <td><?= $index + 1 ?></td>

                                <td>
                                    <div class="item-name">
                                        <?= e($item['nama_barang']) ?>
                                    </div>
                                    <div class="item-code">
                                        Kode: <?= e($item['kode_barang']) ?>
                                    </div>
                                </td>

                                <td><?= (int) $item['jumlah'] ?> unit</td>

                                <td><?= formatTanggal($item['tgl_pengajuan']) ?></td>

                                <td><?= formatTanggal($item['tgl_pinjam']) ?></td>

                                <td><?= formatTanggal($item['tgl_kembali_rencana']) ?></td>

                                <td>
                                    <span class="badge-status badge-<?= e($warnaStatus) ?>">
                                        <?= e($labelStatus) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="aksi-buttons">

                                        <button
                                            type="button"
                                            class="btn-detail"
                                            data-bs-toggle="modal"
                                            data-bs-target="#detail<?= (int) $item['id_peminjaman'] ?>">
                                            <i class="bi bi-eye me-1"></i>
                                            Detail
                                        </button>

                    <?php if (in_array($item['status'], ['disetujui', 'dikembalikan'], true)): ?>
                    <a href="struk.php?id=<?= (int) $item['id_peminjaman'] ?>"
                    target="_blank" class="btn-struk">
                    <i class="bi bi-receipt me-1"></i> Struk
                    </a>
                                <?php endif; ?>

                                    </div>
                                </td>
                            </tr>

                        <?php endforeach; ?>
                    </tbody>

                </table>
            </div>

        <?php else: ?>

            <div class="empty-state">
                <i class="bi bi-clock-history"></i>
                <h6>Belum Ada Riwayat Peminjaman</h6>
                <p>Kamu belum pernah mengajukan peminjaman barang.</p>

                <a href="ajukan.php" class="btn-ajukan">
                    <i class="bi bi-plus-circle me-1"></i>
                    Ajukan Peminjaman
                </a>
            </div>

        <?php endif; ?>

    </section>

    <div class="text-center mt-4 mb-2" style="font-size:10px;color:#a0aabc;">
        © <?= date('Y') ?> PinjamBarang. Sistem Informasi Peminjaman Barang.
    </div>

</main>

<!-- MODAL DETAIL -->
<?php foreach ($riwayat as $item): ?>
    <?php
        [$labelStatus, $warnaStatus] = statusLabel($item['status']);
    ?>

    <div class="modal fade"
         id="detail<?= (int) $item['id_peminjaman'] ?>"
         tabindex="-1"
         aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">

                <div class="modal-header">
                    <div>
                        <h5 class="modal-title">Detail Peminjaman</h5>
                        <small class="text-secondary" style="font-size:10px;">
                            ID Peminjaman #<?= (int) $item['id_peminjaman'] ?>
                        </small>
                    </div>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <div class="mb-3">
                        <div class="detail-label">STATUS PEMINJAMAN</div>
                        <span class="badge-status badge-<?= e($warnaStatus) ?>">
                            <?= e($labelStatus) ?>
                        </span>
                    </div>

                    <div class="row">

                        <div class="col-6">
                            <div class="detail-label">NAMA BARANG</div>
                            <div class="detail-value"><?= e($item['nama_barang']) ?></div>
                        </div>

                        <div class="col-6">
                            <div class="detail-label">KODE BARANG</div>
                            <div class="detail-value"><?= e($item['kode_barang']) ?></div>
                        </div>

                        <div class="col-6">
                            <div class="detail-label">KATEGORI</div>
                            <div class="detail-value"><?= e($item['nama_kategori'] ?? '-') ?></div>
                        </div>

                        <div class="col-6">
                            <div class="detail-label">JUMLAH</div>
                            <div class="detail-value"><?= (int) $item['jumlah'] ?> unit</div>
                        </div>

                        <div class="col-6">
                            <div class="detail-label">TANGGAL PENGAJUAN</div>
                            <div class="detail-value"><?= formatTanggal($item['tgl_pengajuan']) ?></div>
                        </div>

                        <div class="col-6">
                            <div class="detail-label">TANGGAL PINJAM</div>
                            <div class="detail-value"><?= formatTanggal($item['tgl_pinjam']) ?></div>
                        </div>

                        <div class="col-6">
                            <div class="detail-label">RENCANA KEMBALI</div>
                            <div class="detail-value"><?= formatTanggal($item['tgl_kembali_rencana']) ?></div>
                        </div>

                        <div class="col-6">
                            <div class="detail-label">TANGGAL DIKEMBALIKAN</div>
                            <div class="detail-value"><?= formatTanggal($item['tgl_kembali']) ?></div>
                        </div>

                        <div class="col-6">
                            <div class="detail-label">PETUGAS</div>
                            <div class="detail-value"><?= e($item['nama_petugas'] ?? '-') ?></div>
                        </div>

                        <div class="col-6">
                            <div class="detail-label">KETERLAMBATAN</div>
                            <div class="detail-value">
                                <?= (int) ($item['hari_terlambat'] ?? 0) ?> hari
                            </div>
                        </div>

                    </div>

                    <div class="detail-label">CATATAN PENGAJUAN</div>
                    <div class="detail-value">
                        <?= nl2br(e($item['catatan'] ?: '-')) ?>
                    </div>

                    <?php if (!empty($item['tgl_kembali'])): ?>

                        <hr>

                        <div class="detail-label">KONDISI BARANG SAAT DIKEMBALIKAN</div>
                        <div class="detail-value">
                            <?= e($item['kondisi_kembali'] ?? '-') ?>
                        </div>

                        <div class="detail-label">DENDA</div>
                        <div class="detail-value">
                            <?= formatRupiah($item['denda'] ?? 0) ?>
                        </div>

                        <div class="detail-label">CATATAN PENGEMBALIAN</div>
                        <div class="detail-value">
                            <?= nl2br(e($item['catatan_pengembalian'] ?: '-')) ?>
                        </div>

                    <?php endif; ?>

                </div>

                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">
                        Tutup
                    </button>
                </div>

            </div>
        </div>
    </div>

<?php endforeach; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
