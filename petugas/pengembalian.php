
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Proteksi halaman petugas
if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'petugas') {
    header('Location: ../login.php');
    exit;
}

$namaPetugas = $_SESSION['nama_lengkap'] ?? 'Petugas';

// Fungsi keamanan output
if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

// Token CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$pesan = '';
$error = '';

// Proses pengembalian
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $error = 'Permintaan tidak valid.';
    } else {

        $idPeminjaman = (int)($_POST['id_peminjaman'] ?? 0);
        $kondisi = $_POST['kondisi_kembali'] ?? '';
        $catatan = trim($_POST['catatan'] ?? '');

        if (
            $idPeminjaman <= 0 ||
            !in_array($kondisi, ['baik', 'rusak', 'hilang'], true)
        ) {
            $error = 'Data pengembalian tidak valid.';
        } else {

            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    SELECT p.*, b.nama_barang
                    FROM peminjaman p
                    JOIN barang b ON p.id_barang = b.id_barang
                    WHERE p.id_peminjaman = ?
                    FOR UPDATE
                ");

                $stmt->execute([$idPeminjaman]);
                $pinjaman = $stmt->fetch();

                if (!$pinjaman || $pinjaman['status'] !== 'disetujui') {
                    throw new Exception('Data peminjaman tidak ditemukan atau sudah diproses.');
                }

                $tanggalKembali = date('Y-m-d');

                $tanggalRencana = new DateTime($pinjaman['tgl_kembali_rencana']);
                $tanggalAktual = new DateTime($tanggalKembali);

                $hariTerlambat = max(
                    0,
                    (int)$tanggalRencana->diff($tanggalAktual)->format('%r%a')
                );

                $denda = $hariTerlambat * 2000 * (int)$pinjaman['jumlah'];

                // Simpan data pengembalian
                $stmt = $pdo->prepare("
                    INSERT INTO pengembalian
                    (
                        id_peminjaman,
                        id_petugas,
                        tgl_kembali,
                        kondisi_kembali,
                        hari_terlambat,
                        denda,
                        catatan
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $idPeminjaman,
                    $_SESSION['id_user'],
                    $tanggalKembali,
                    $kondisi,
                    $hariTerlambat,
                    $denda,
                    $catatan
                ]);

                // Stok hanya bertambah jika kondisi barang baik
                if ($kondisi === 'baik') {
                    $stmt = $pdo->prepare("
                        UPDATE barang
                        SET stok = stok + ?
                        WHERE id_barang = ?
                    ");

                    $stmt->execute([
                        $pinjaman['jumlah'],
                        $pinjaman['id_barang']
                    ]);
                }

                // Update status peminjaman
                $stmt = $pdo->prepare("
                    UPDATE peminjaman
                    SET status = 'dikembalikan'
                    WHERE id_peminjaman = ?
                ");

                $stmt->execute([$idPeminjaman]);

                // Catat aktivitas
                $stmt = $pdo->prepare("
                    INSERT INTO log_aktivitas
                    (id_user, aktivitas, keterangan, waktu)
                    VALUES (?, ?, ?, NOW())
                ");

                $stmt->execute([
                    $_SESSION['id_user'],
                    'Pengembalian barang',
                    'Memproses pengembalian barang ' . $pinjaman['nama_barang']
                ]);

                $pdo->commit();

                $pesan = 'Pengembalian barang berhasil diproses.';

            } catch (Throwable $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = 'Gagal memproses pengembalian: ' . $ex->getMessage();
            }
        }
    }
}

// Mengambil data peminjaman yang belum dikembalikan
$stmt = $pdo->query("
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        u.nama_lengkap,
        b.kode_barang,
        b.nama_barang
    FROM peminjaman p
    JOIN users u ON p.id_user = u.id_user
    JOIN barang b ON p.id_barang = b.id_barang
    WHERE p.status = 'disetujui'
    ORDER BY p.tgl_kembali_rencana ASC
");

$daftarPengembalian = $stmt->fetchAll();

// Mengambil riwayat pengembalian
$stmt = $pdo->query("
    SELECT
        pg.*,
        p.jumlah,
        p.id_peminjaman,
        u.nama_lengkap,
        b.nama_barang
    FROM pengembalian pg
    JOIN peminjaman p ON pg.id_peminjaman = p.id_peminjaman
    JOIN users u ON p.id_user = u.id_user
    JOIN barang b ON p.id_barang = b.id_barang
    ORDER BY pg.id_pengembalian DESC
    LIMIT 10
");

$riwayat = $stmt->fetchAll();

// Statistik
$totalMenunggu = count($daftarPengembalian);
$totalRiwayat = count($riwayat);

$totalDenda = 0;

foreach ($riwayat as $item) {
    $totalDenda += (int)$item['denda'];
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Pengembalian Barang | Petugas</title>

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

        .btn-struk {
            white-space: nowrap;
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

    <a href="pengajuan.php" class="menu-link">
        <i class="bi bi-clipboard-check"></i>
        <span>Data Pengajuan</span>
    </a>

    <a href="pengembalian.php" class="menu-link active">
        <i class="bi bi-arrow-counterclockwise"></i>
        <span>Pengembalian Barang</span>
    </a>

    <a href="laporan.php" class="menu-link">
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
            <h2 class="page-title">Pengembalian Barang</h2>
            <p class="page-subtitle">
                Kelola proses pengembalian barang dari peminjam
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

    <?php if ($pesan): ?>
        <div class="alert alert-success small">
            <i class="bi bi-check-circle me-2"></i>
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger small">
            <i class="bi bi-exclamation-circle me-2"></i>
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <div class="row g-3">

        <div class="col-6 col-xl-4">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon orange">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                </div>

                <h3 class="stat-number"><?= number_format($totalMenunggu) ?></h3>
                <div class="stat-title">Belum Dikembalikan</div>
            </div>
        </div>

        <div class="col-6 col-xl-4">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon blue">
                        <i class="bi bi-clock-history"></i>
                    </div>
                </div>

                <h3 class="stat-number"><?= number_format($totalRiwayat) ?></h3>
                <div class="stat-title">Riwayat Pengembalian</div>
            </div>
        </div>

        <div class="col-6 col-xl-4">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon green">
                        <i class="bi bi-cash-stack"></i>
                    </div>
                </div>

                <h3 class="stat-number" style="font-size:20px">
                    Rp<?= number_format($totalDenda, 0, ',', '.') ?>
                </h3>

                <div class="stat-title">Total Denda 10 Riwayat Terbaru</div>
            </div>
        </div>

    </div>

    <!-- DAFTAR PEMINJAMAN AKTIF -->
    <section class="section-card">

        <div class="mb-4">
            <h5 class="section-title">Daftar Peminjaman Aktif</h5>
            <small class="text-secondary">
                Peminjaman yang telah disetujui dan menunggu pengembalian barang
            </small>
        </div>

        <div class="table-responsive">

            <table class="table">

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Peminjam</th>
                        <th>Nama Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pinjam</th>
                        <th>Batas Kembali</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($daftarPengembalian) > 0): ?>

                    <?php foreach ($daftarPengembalian as $row): ?>

                        <tr>
                            <td>#<?= e($row['id_peminjaman']) ?></td>

                            <td class="fw-semibold">
                                <?= e($row['nama_lengkap']) ?>
                            </td>

                            <td>
                                <?= e($row['nama_barang']) ?>
                                <br>
                                <small class="text-secondary">
                                    <?= e($row['kode_barang']) ?>
                                </small>
                            </td>

                            <td><?= e($row['jumlah']) ?> unit</td>

                            <td>
                                <?= date('d-m-Y', strtotime($row['tgl_pinjam'])) ?>
                            </td>

                            <td>
                                <?= date('d-m-Y', strtotime($row['tgl_kembali_rencana'])) ?>
                            </td>

                            <td>
                                <div class="d-flex flex-wrap gap-1">

                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-primary"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalKembali<?= (int)$row['id_peminjaman'] ?>">

                                        <i class="bi bi-arrow-counterclockwise"></i>
                                        Proses
                                    </button>

                                    <a
                                        href="struk.php?id=<?= (int)$row['id_peminjaman'] ?>"
                                        target="_blank"
                                        class="btn btn-sm btn-outline-success btn-struk">

                                        <i class="bi bi-receipt"></i>
                                        Struk
                                    </a>

                                </div>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7" class="text-center py-5 text-secondary">
                            <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                            Tidak ada peminjaman yang menunggu pengembalian
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <!-- RIWAYAT PENGEMBALIAN -->
    <section class="section-card">

        <div class="mb-4">
            <h5 class="section-title">Riwayat Pengembalian</h5>
            <small class="text-secondary">
                Sepuluh data pengembalian barang terbaru
            </small>
        </div>

        <div class="table-responsive">

            <table class="table">

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Peminjam</th>
                        <th>Nama Barang</th>
                        <th>Tanggal Kembali</th>
                        <th>Kondisi</th>
                        <th>Terlambat</th>
                        <th>Denda</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($riwayat) > 0): ?>

                    <?php foreach ($riwayat as $no => $row): ?>

                        <tr>
                            <td><?= $no + 1 ?></td>

                            <td class="fw-semibold">
                                <?= e($row['nama_lengkap']) ?>
                            </td>

                            <td><?= e($row['nama_barang']) ?></td>

                            <td>
                                <?= date('d-m-Y', strtotime($row['tgl_kembali'])) ?>
                            </td>

                            <td>
                                <?php
                                $warna = $row['kondisi_kembali'] === 'baik'
                                    ? 'success'
                                    : 'danger';
                                ?>

                                <span class="badge text-bg-<?= $warna ?>">
                                    <?= e(ucfirst($row['kondisi_kembali'])) ?>
                                </span>
                            </td>

                            <td>
                                <?= (int)$row['hari_terlambat'] ?> hari
                            </td>

                            <td>
                                Rp<?= number_format((int)$row['denda'], 0, ',', '.') ?>
                            </td>

                            <td>
                                <a
                                    href="struk.php?id=<?= (int)$row['id_peminjaman'] ?>"
                                    target="_blank"
                                    class="btn btn-sm btn-outline-success btn-struk">

                                    <i class="bi bi-receipt"></i>
                                    Struk
                                </a>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8" class="text-center py-5 text-secondary">
                            <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                            Belum ada riwayat pengembalian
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

<!-- MODAL PENGEMBALIAN -->
<?php foreach ($daftarPengembalian as $row): ?>

<div
    class="modal fade"
    id="modalKembali<?= (int)$row['id_peminjaman'] ?>"
    tabindex="-1">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content border-0 rounded-4">

            <form method="POST">

                <div class="modal-header border-0">

                    <h5 class="modal-title fw-bold">
                        Proses Pengembalian
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                    </button>

                </div>

                <div class="modal-body">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>">

                    <input
                        type="hidden"
                        name="id_peminjaman"
                        value="<?= (int)$row['id_peminjaman'] ?>">

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">
                            Nama Peminjam
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            value="<?= e($row['nama_lengkap']) ?>"
                            readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">
                            Nama Barang
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            value="<?= e($row['nama_barang']) ?>"
                            readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">
                            Kondisi Barang
                        </label>

                        <select
                            name="kondisi_kembali"
                            class="form-select"
                            required>

                            <option value="">-- Pilih Kondisi --</option>
                            <option value="baik">Baik</option>
                            <option value="rusak">Rusak</option>
                            <option value="hilang">Hilang</option>

                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">
                            Catatan
                        </label>

                        <textarea
                            name="catatan"
                            class="form-control"
                            rows="3"
                            placeholder="Masukkan catatan jika diperlukan"></textarea>
                    </div>

                    <div class="alert alert-info small mb-0">
                        <i class="bi bi-info-circle me-1"></i>
                        Denda keterlambatan sebesar Rp2.000 per hari per unit.
                    </div>

                </div>

                <div class="modal-footer border-0">

                    <button
                        type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-circle me-1"></i>
                        Simpan Pengembalian
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<?php endforeach; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
