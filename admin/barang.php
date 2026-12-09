
<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/barang_images.php';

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

/* PROSES TAMBAH, EDIT, HAPUS */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $aksi = $_POST['aksi'] ?? '';

        try {
            if ($aksi === 'tambah' || $aksi === 'edit') {
                $id = (int)($_POST['id_barang'] ?? 0);
                $idKategori = (int)($_POST['id_kategori'] ?? 0);
                $kode = trim($_POST['kode_barang'] ?? '');
                $nama = trim($_POST['nama_barang'] ?? '');
                $stok = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT);
                $kondisi = trim($_POST['kondisi'] ?? '');
                $keterangan = trim($_POST['keterangan'] ?? '');
                $barcode = trim($_POST['barcode'] ?? '');

                if (
                    !$idKategori ||
                    $kode === '' ||
                    $nama === '' ||
                    $stok === false ||
                    $stok < 0 ||
                    $kondisi === ''
                ) {
                    throw new Exception('Lengkapi data barang dengan benar.');
                }

                if ($aksi === 'tambah') {
                    $stmt = $pdo->prepare("
                        INSERT INTO barang
                        (
                            id_kategori,
                            kode_barang,
                            nama_barang,
                            stok,
                            kondisi,
                            keterangan,
                            barcode
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");

                    $stmt->execute([
                        $idKategori,
                        $kode,
                        $nama,
                        $stok,
                        $kondisi,
                        $keterangan,
                        $barcode !== '' ? $barcode : null
                    ]);

                    $pesan = 'Barang berhasil ditambahkan.';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE barang
                        SET
                            id_kategori = ?,
                            kode_barang = ?,
                            nama_barang = ?,
                            stok = ?,
                            kondisi = ?,
                            keterangan = ?,
                            barcode = ?
                        WHERE id_barang = ?
                    ");

                    $stmt->execute([
                        $idKategori,
                        $kode,
                        $nama,
                        $stok,
                        $kondisi,
                        $keterangan,
                        $barcode !== '' ? $barcode : null,
                        $id
                    ]);

                    $pesan = 'Data barang berhasil diperbarui.';
                }
            } elseif ($aksi === 'hapus') {
                $id = (int)($_POST['id_barang'] ?? 0);

                $stmt = $pdo->prepare("
                    DELETE FROM barang
                    WHERE id_barang = ?
                ");

                $stmt->execute([$id]);

                $pesan = 'Barang berhasil dihapus.';
            }
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $error = 'Kode barang/barcode sudah digunakan atau barang masih memiliki riwayat peminjaman.';
            } else {
                $error = 'Terjadi kesalahan database: ' . $ex->getMessage();
            }
        } catch (Exception $ex) {
            $error = $ex->getMessage();
        }
    }
}

/* DATA KATEGORI */
$kategori = $pdo->query("
    SELECT id_kategori, nama_kategori
    FROM kategori
    ORDER BY nama_kategori ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* PENCARIAN BARANG */
$keyword = trim($_GET['q'] ?? '');

/* DATA SELURUH BARANG UNTUK STATISTIK */
$semuaBarang = $pdo->query("
    SELECT id_barang, stok
    FROM barang
")->fetchAll(PDO::FETCH_ASSOC);

/* DATA BARANG */
$sql = "
    SELECT b.*, k.nama_kategori
    FROM barang b
    LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
";

if ($keyword !== '') {
    $sql .= "
        WHERE b.nama_barang LIKE :nama
        OR b.barcode LIKE :barcode
        OR b.kode_barang LIKE :kode
    ";
}

$sql .= " ORDER BY b.id_barang DESC";

$stmtBarang = $pdo->prepare($sql);

if ($keyword !== '') {
    $stmtBarang->execute([
        ':nama' => '%' . $keyword . '%',
        ':barcode' => '%' . $keyword . '%',
        ':kode' => '%' . $keyword . '%'
    ]);
} else {
    $stmtBarang->execute();
}

$barang = $stmtBarang->fetchAll(PDO::FETCH_ASSOC);

/* DATA BARANG UNTUK PDF BARCODE */
$barangPDF = $pdo->query("
    SELECT kode_barang, nama_barang, barcode, stok
    FROM barang
    WHERE stok > 0
    ORDER BY nama_barang ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* STATISTIK */
$totalBarang = count($semuaBarang);
$totalStok = array_sum(array_column($semuaBarang, 'stok'));

$stokHabis = count(array_filter(
    $semuaBarang,
    fn($b) => (int)$b['stok'] === 0
));

$jumlahKategori = count($kategori);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Data Barang | PinjamBarang</title>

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

        .admin-product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 18px;
        }

        .admin-product-card {
            min-width: 0;
            overflow: hidden;
            background: #fff;
            border: 1px solid #edf0f5;
            border-radius: 14px;
            transition: transform .2s, box-shadow .2s;
        }

        .admin-product-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 24px rgba(15, 23, 42, .08);
        }

        .admin-product-image {
            position: relative;
            height: 170px;
            overflow: hidden;
            background: #f1f5f9;
        }

        .admin-product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .admin-stock-badge {
            position: absolute;
            top: 12px;
            right: 12px;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }

        .admin-product-info {
            padding: 15px;
        }

        .admin-product-category {
            margin-bottom: 5px;
            color: #2563eb;
            font-size: 10px;
            font-weight: 700;
        }

        .admin-product-name {
            margin-bottom: 8px;
            color: #1e293b;
            font-size: 14px;
            font-weight: 800;
        }

        .admin-product-meta {
            display: grid;
            gap: 5px;
            padding: 10px 0;
            border-top: 1px solid #f1f5f9;
            color: #64748b;
            font-size: 11px;
        }

        .admin-product-meta strong {
            color: #334155;
        }

        .admin-product-actions {
            display: flex;
            gap: 7px;
            padding-top: 11px;
            border-top: 1px solid #f1f5f9;
        }

        .admin-product-actions form {
            margin: 0;
        }

        .admin-empty-state {
            grid-column: 1 / -1;
            padding: 40px 15px;
            color: #94a3b8;
            text-align: center;
        }

        .form-label {
            font-size: 12px;
            font-weight: 600;
        }

        .form-control,
        .form-select {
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

        .search-box .input-group-text {
            border-color: #e2e8f0;
            color: #64748b;
        }

        .search-box .form-control {
            border-left: 0;
        }

        .search-box .form-control:focus {
            box-shadow: none;
            border-color: #2563eb;
        }

        .search-box .input-group:focus-within .input-group-text {
            border-color: #2563eb;
        }

        .barcode-info {
            font-size: 11px;
            color: #64748b;
            margin-top: 9px;
        }

        .barcode-preview-box {
            background: white;
            border: 1px dashed #cbd5e1;
            border-radius: 12px;
            padding: 20px;
            min-height: 140px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        #previewBarcode {
            max-width: 100%;
            height: auto;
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

            .content-card {
                padding: 15px;
            }

            .admin-product-grid {
                grid-template-columns: 1fr;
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

    <a href="barang.php" class="menu-link active">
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
            <div class="page-title">Data Barang</div>
            <div class="page-subtitle">Kelola seluruh inventaris barang</div>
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
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <div class="row g-3">

        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="stat-icon blue">
                    <i class="bi bi-box-seam"></i>
                </div>
                <div class="stat-number"><?= $totalBarang ?></div>
                <div class="stat-label">Jenis Barang</div>
            </div>
        </div>

        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="stat-icon green">
                    <i class="bi bi-boxes"></i>
                </div>
                <div class="stat-number"><?= $totalStok ?></div>
                <div class="stat-label">Total Stok</div>
            </div>
        </div>

        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="stat-icon orange">
                    <i class="bi bi-exclamation-circle"></i>
                </div>
                <div class="stat-number"><?= $stokHabis ?></div>
                <div class="stat-label">Stok Habis</div>
            </div>
        </div>

        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="stat-icon purple">
                    <i class="bi bi-tags"></i>
                </div>
                <div class="stat-number"><?= $jumlahKategori ?></div>
                <div class="stat-label">Kategori</div>
            </div>
        </div>

    </div>

    <!-- DAFTAR BARANG -->
    <div class="content-card">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

            <div>
                <div class="section-title">Daftar Barang</div>
                <div class="section-subtitle">
                    Data inventaris yang tersedia
                </div>
            </div>

            <div class="d-flex gap-2 flex-wrap">

                <button
                    type="button"
                    class="btn btn-danger"
                    id="btnCetakBarcode"
                    onclick="cetakBarcodePDF()"
                >
                    <i class="bi bi-file-earmark-pdf me-1"></i>
                    Cetak Barcode PDF
                </button>

                <button
                    class="btn btn-primary"
                    data-bs-toggle="modal"
                    data-bs-target="#modalTambah"
                >
                    <i class="bi bi-plus-lg me-1"></i>
                    Tambah Barang
                </button>

            </div>

        </div>

        <!-- PENCARIAN -->
        <form method="GET" class="mb-4" id="formPencarian">

            <div class="row g-2">

                <div class="col-md-8">
                    <div class="input-group search-box">

                        <span class="input-group-text bg-white">
                            <i class="bi bi-upc-scan"></i>
                        </span>

                        <input
                            type="text"
                            name="q"
                            id="inputPencarian"
                            class="form-control"
                            placeholder="Cari nama barang atau scan barcode..."
                            value="<?= e($keyword) ?>"
                            autocomplete="off"
                            autofocus
                        >

                    </div>

                    <div class="barcode-info">
                        <i class="bi bi-info-circle me-1"></i>
                        Ketik nama barang atau scan barcode menggunakan USB Scanner 2D.
                        Pastikan kolom pencarian aktif sebelum melakukan scan.
                    </div>
                </div>

                <div class="col-md-auto">
                    <button type="submit" class="btn btn-primary w-100 py-2">
                        <i class="bi bi-search me-1"></i>
                        Cari
                    </button>
                </div>

                <div class="col-md-auto">
                    <a href="barang.php" class="btn btn-light border w-100 py-2">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>
                        Reset
                    </a>
                </div>

            </div>

        </form>

        <?php if ($keyword !== ''): ?>
            <div class="alert alert-info py-2 mb-3">
                <i class="bi bi-search me-1"></i>
                Hasil pencarian:
                <strong><?= e($keyword) ?></strong>
                — ditemukan <?= count($barang) ?> barang.
            </div>
        <?php endif; ?>

        <div class="admin-product-grid">

            <?php if (!$barang): ?>
                <div class="admin-empty-state">
                    <i class="bi bi-search fs-3 d-block mb-2"></i>
                    <?php if ($keyword !== ''): ?>
                        Barang dengan nama atau barcode tersebut tidak ditemukan.
                    <?php else: ?>
                        Belum ada data barang.
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php foreach ($barang as $b): ?>
                <article class="admin-product-card">
                    <div class="admin-product-image">
                        <img
                            src="../assets/img/barang/<?= e(gambarBarang($b['nama_barang'])) ?>"
                            alt="Ilustrasi <?= e($b['nama_barang']) ?>"
                            loading="lazy"
                            decoding="async"
                        >

                        <?php if ((int)$b['stok'] > 0): ?>
                            <span class="admin-stock-badge bg-success-subtle text-success-emphasis">
                                <?= (int)$b['stok'] ?> unit tersedia
                            </span>
                        <?php else: ?>
                            <span class="admin-stock-badge bg-danger-subtle text-danger-emphasis">
                                Stok habis
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="admin-product-info">
                        <div class="admin-product-category">
                            <?= e($b['nama_kategori'] ?? '-') ?>
                        </div>
                        <div class="admin-product-name"><?= e($b['nama_barang']) ?></div>

                        <div class="admin-product-meta">
                            <span>Kode: <strong><?= e($b['kode_barang']) ?></strong></span>
                            <span>Kondisi: <strong><?= e(ucfirst($b['kondisi'])) ?></strong></span>
                            <span>Barcode: <strong><?= e($b['barcode'] ?: $b['kode_barang']) ?></strong></span>
                        </div>

                        <div class="admin-product-actions">
                            <button
                                type="button"
                                class="btn btn-sm btn-primary"
                                title="Lihat Barcode"
                                aria-label="Lihat barcode <?= e($b['nama_barang']) ?>"
                                data-bs-toggle="modal"
                                data-bs-target="#modalBarcode"
                                data-kode="<?= e($b['barcode'] ?: $b['kode_barang']) ?>"
                                data-nama="<?= e($b['nama_barang']) ?>"
                                data-stok="<?= (int)$b['stok'] ?>"
                            >
                                <i class="bi bi-upc-scan"></i>
                            </button>

                            <button
                                type="button"
                                class="btn btn-sm btn-warning"
                                title="Edit Barang"
                                aria-label="Edit <?= e($b['nama_barang']) ?>"
                                data-bs-toggle="modal"
                                data-bs-target="#modalEdit"
                                data-id="<?= (int)$b['id_barang'] ?>"
                                data-kategori="<?= (int)$b['id_kategori'] ?>"
                                data-kode="<?= e($b['kode_barang']) ?>"
                                data-nama="<?= e($b['nama_barang']) ?>"
                                data-stok="<?= (int)$b['stok'] ?>"
                                data-kondisi="<?= e($b['kondisi']) ?>"
                                data-keterangan="<?= e($b['keterangan']) ?>"
                                data-barcode="<?= e($b['barcode']) ?>"
                            >
                                <i class="bi bi-pencil"></i>
                            </button>

                            <form method="POST" onsubmit="return confirm('Yakin ingin menghapus barang ini?')">
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($_SESSION['csrf_token']) ?>"
                                >
                                <input type="hidden" name="aksi" value="hapus">
                                <input
                                    type="hidden"
                                    name="id_barang"
                                    value="<?= (int)$b['id_barang'] ?>"
                                >
                                <button
                                    class="btn btn-sm btn-danger"
                                    type="submit"
                                    title="Hapus Barang"
                                    aria-label="Hapus <?= e($b['nama_barang']) ?>"
                                >
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>

        </div>
    </div>

</main>

<!-- MODAL TAMBAH -->
<div class="modal fade" id="modalTambah" tabindex="-1">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content border-0 rounded-4">

            <form method="POST">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Tambah Barang</h5>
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

                    <input type="hidden" name="aksi" value="tambah">

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="form-label">Kategori</label>

                            <select name="id_kategori" class="form-select" required>
                                <option value="">Pilih kategori</option>

                                <?php foreach ($kategori as $k): ?>
                                    <option value="<?= (int)$k['id_kategori'] ?>">
                                        <?= e($k['nama_kategori']) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Kode Barang</label>
                            <input
                                type="text"
                                name="kode_barang"
                                class="form-control"
                                placeholder="Contoh: BRG-010"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Nama Barang</label>
                            <input
                                type="text"
                                name="nama_barang"
                                class="form-control"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Stok</label>
                            <input
                                type="number"
                                name="stok"
                                class="form-control"
                                min="0"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Kondisi</label>
                            <input
                                type="text"
                                name="kondisi"
                                class="form-control"
                                placeholder="Contoh: baik"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Barcode Dasar</label>
                            <input
                                type="text"
                                name="barcode"
                                class="form-control"
                                placeholder="Scan atau masukkan barcode"
                            >
                            <small class="text-muted">
                                Nomor unit akan ditambahkan otomatis saat dicetak.
                            </small>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Keterangan</label>
                            <textarea
                                name="keterangan"
                                class="form-control"
                                rows="3"
                            ></textarea>
                        </div>

                    </div>

                </div>

                <div class="modal-footer">
                    <button
                        type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal"
                    >
                        Batal
                    </button>

                    <button type="submit" class="btn btn-primary">
                        Simpan Barang
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

<!-- MODAL EDIT -->
<div class="modal fade" id="modalEdit" tabindex="-1">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content border-0 rounded-4">

            <form method="POST">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Edit Barang</h5>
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

                    <input type="hidden" name="aksi" value="edit">

                    <input
                        type="hidden"
                        name="id_barang"
                        id="edit_id"
                    >

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="form-label">Kategori</label>

                            <select
                                name="id_kategori"
                                id="edit_kategori"
                                class="form-select"
                                required
                            >
                                <?php foreach ($kategori as $k): ?>
                                    <option value="<?= (int)$k['id_kategori'] ?>">
                                        <?= e($k['nama_kategori']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Kode Barang</label>
                            <input
                                type="text"
                                name="kode_barang"
                                id="edit_kode"
                                class="form-control"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Nama Barang</label>
                            <input
                                type="text"
                                name="nama_barang"
                                id="edit_nama"
                                class="form-control"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Stok</label>
                            <input
                                type="number"
                                name="stok"
                                id="edit_stok"
                                class="form-control"
                                min="0"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Kondisi</label>
                            <input
                                type="text"
                                name="kondisi"
                                id="edit_kondisi"
                                class="form-control"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Barcode Dasar</label>
                            <input
                                type="text"
                                name="barcode"
                                id="edit_barcode"
                                class="form-control"
                            >
                        </div>

                        <div class="col-12">
                            <label class="form-label">Keterangan</label>
                            <textarea
                                name="keterangan"
                                id="edit_keterangan"
                                class="form-control"
                                rows="3"
                            ></textarea>
                        </div>

                    </div>

                </div>

                <div class="modal-footer">
                    <button
                        type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal"
                    >
                        Batal
                    </button>

                    <button type="submit" class="btn btn-primary">
                        Simpan Perubahan
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

<!-- MODAL BARCODE -->
<div class="modal fade" id="modalBarcode" tabindex="-1">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content border-0 rounded-4">

            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-upc-scan me-2 text-primary"></i>
                    Barcode Barang
                </h5>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                ></button>
            </div>

            <div class="modal-body text-center p-4">

                <h6 class="fw-bold mb-1" id="previewNamaBarang">
                    Nama Barang
                </h6>

                <div class="text-muted small mb-3">
                    Kode dasar: <span id="previewKodeBarang"></span>
                </div>

                <div class="barcode-preview-box mb-3">
                    <svg id="previewBarcode"></svg>
                </div>

                <div class="badge bg-success fs-6 mb-3">
                    Stok:
                    <span id="previewStokBarang">0</span> unit
                </div>

                <p class="text-muted small mb-0">
                    Setiap unit akan mendapatkan nomor barcode berbeda.
                    Contoh: kode dasar BRG-005 menjadi BRG-0051, BRG-0052, dan seterusnya.
                </p>

            </div>

            <div class="modal-footer">
                <button
                    type="button"
                    class="btn btn-light"
                    data-bs-dismiss="modal"
                >
                    Tutup
                </button>

                <button
                type="button"
                class="btn btn-danger"
                id="btnCetakBarcodeBarang"
                onclick="cetakBarcodeBarangPDF()"
                ><i class="bi bi-file-earmark-pdf me-1"></i>
                 Cetak Barcode PDF
                </button>
            </div>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.2/dist/jspdf.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>

<script>
/* ISI FORM EDIT */
document.getElementById('modalEdit').addEventListener('show.bs.modal', function(event) {
    const button = event.relatedTarget;

    document.getElementById('edit_id').value = button.dataset.id;
    document.getElementById('edit_kategori').value = button.dataset.kategori;
    document.getElementById('edit_kode').value = button.dataset.kode;
    document.getElementById('edit_nama').value = button.dataset.nama;
    document.getElementById('edit_stok').value = button.dataset.stok;
    document.getElementById('edit_kondisi').value = button.dataset.kondisi;
    document.getElementById('edit_keterangan').value = button.dataset.keterangan;
    document.getElementById('edit_barcode').value = button.dataset.barcode;
});

/* PENCARIAN DENGAN USB BARCODE SCANNER */
const inputPencarian = document.getElementById('inputPencarian');
const formPencarian = document.getElementById('formPencarian');

inputPencarian.addEventListener('keydown', function(event) {
    if (event.key === 'Enter') {
        event.preventDefault();
        formPencarian.submit();
    }
});

/* OTOMATIS FOKUS KE KOLOM PENCARIAN */
window.addEventListener('load', function() {
    inputPencarian.focus();
    inputPencarian.select();
});

/* DATA BARANG UNTUK PDF */
const dataBarangPDF = <?= json_encode(
    $barangPDF,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

/* BARANG YANG SEDANG DIPILIH */
let barcodeTerpilih = {
    kode: '',
    nama: '',
    stok: 0
};

/* PREVIEW BARCODE */
document.getElementById('modalBarcode').addEventListener('show.bs.modal', function(event) {
    const tombol = event.relatedTarget;

    barcodeTerpilih = {
        kode: tombol.dataset.kode || '',
        nama: tombol.dataset.nama || '',
        stok: parseInt(tombol.dataset.stok || '0', 10)
    };

    document.getElementById('previewNamaBarang').textContent =
        barcodeTerpilih.nama;

    document.getElementById('previewKodeBarang').textContent =
        barcodeTerpilih.kode;

    document.getElementById('previewStokBarang').textContent =
        barcodeTerpilih.stok;

    const svg = document.getElementById('previewBarcode');
    svg.innerHTML = '';

    if (!barcodeTerpilih.kode) return;

    try {
        // Preview menggunakan nomor barcode unit pertama.
        JsBarcode(svg, barcodeTerpilih.kode + '1', {
            format: 'CODE128',
            width: 2,
            height: 75,
            displayValue: true,
            fontSize: 14,
            margin: 8,
            background: '#ffffff',
            lineColor: '#000000'
        });
    } catch (error) {
        console.error(error);
        alert('Kode barcode tidak valid.');
    }

    document.getElementById('btnCetakBarcodeBarang').disabled =
        barcodeTerpilih.stok <= 0;
});


/* CETAK BARCODE PDF PER BARANG */
async function cetakBarcodeBarangPDF() {
    const barang = barcodeTerpilih;

    if (!barang.kode) {
        alert('Kode barcode tidak tersedia.');
        return;
    }

    if (barang.stok <= 0) {
        alert('Stok barang kosong. Tidak ada barcode yang dapat dicetak.');
        return;
    }

    if (!window.jspdf || typeof JsBarcode === 'undefined') {
        alert('Library PDF atau Barcode belum berhasil dimuat.');
        return;
    }

    const tombol = document.getElementById('btnCetakBarcodeBarang');
    const teksAwal = tombol.innerHTML;

    tombol.disabled = true;
    tombol.innerHTML =
        '<span class="spinner-border spinner-border-sm me-1"></span> Membuat PDF...';

    try {
        const { jsPDF } = window.jspdf;

        const pdf = new jsPDF({
            orientation: 'portrait',
            unit: 'mm',
            format: 'a4'
        });

        const kolom = 3;
        const lebarLabel = 63;
        const tinggiLabel = 33;
        const jarakX = 3;
        const jarakY = 3;
        const marginX = 7.5;
        const marginY = 6;
        const perHalaman = 24;

        pdf.setProperties({
            title: 'Barcode ' + barang.nama,
            subject: 'Barcode Inventaris Barang',
            author: 'PinjamBarang'
        });

        let nomorLabel = 0;

        for (let unit = 1; unit <= barang.stok; unit++) {
            const nomorBarcodeUnit = barang.kode + unit;

            if (nomorLabel > 0 && nomorLabel % perHalaman === 0) {
                pdf.addPage();
            }

            const posisi = nomorLabel % perHalaman;
            const baris = Math.floor(posisi / kolom);
            const kolomKe = posisi % kolom;

            const x = marginX + kolomKe * (lebarLabel + jarakX);
            const y = marginY + baris * (tinggiLabel + jarakY);

            pdf.setDrawColor(210, 215, 225);
            pdf.setLineWidth(0.2);
            pdf.roundedRect(x, y, lebarLabel, tinggiLabel, 1, 1);

            pdf.setFont('helvetica', 'bold');
            pdf.setFontSize(8);

            const namaBaris = pdf.splitTextToSize(
                barang.nama,
                lebarLabel - 6
            ).slice(0, 2);

            pdf.text(
                namaBaris,
                x + lebarLabel / 2,
                y + 5,
                { align: 'center' }
            );

            const svg = document.createElementNS(
                'http://www.w3.org/2000/svg',
                'svg'
            );

            JsBarcode(svg, nomorBarcodeUnit, {
                format: 'CODE128',
                width: 1.5,
                height: 45,
                displayValue: false,
                margin: 2,
                background: '#ffffff',
                lineColor: '#000000'
            });

            const svgData = new XMLSerializer().serializeToString(svg);
            const svgBlob = new Blob(
                [svgData],
                { type: 'image/svg+xml;charset=utf-8' }
            );

            const svgUrl = URL.createObjectURL(svgBlob);

            try {
                const img = new Image();

                await new Promise((resolve, reject) => {
                    img.onload = resolve;
                    img.onerror = reject;
                    img.src = svgUrl;
                });

                const canvas = document.createElement('canvas');
                canvas.width = 600;
                canvas.height = 150;

                const ctx = canvas.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

                pdf.addImage(
                    canvas.toDataURL('image/png'),
                    'PNG',
                    x + 7,
                    y + 10,
                    lebarLabel - 14,
                    14
                );
            } finally {
                URL.revokeObjectURL(svgUrl);
            }

            pdf.setFont('helvetica', 'bold');
            pdf.setFontSize(8);
            pdf.text(
                nomorBarcodeUnit,
                x + lebarLabel / 2,
                y + 27,
                { align: 'center' }
            );

            pdf.setFont('helvetica', 'normal');
            pdf.setFontSize(6);
            pdf.text(
                'Unit ' + unit + ' dari ' + barang.stok,
                x + lebarLabel / 2,
                y + 29,
                { align: 'center' }
            );

            pdf.text(
                'PinjamBarang - Inventaris',
                x + lebarLabel / 2,
                y + 32,
                { align: 'center' }
            );

            nomorLabel++;
        }

        const namaFile = barang.nama
            .replace(/[^a-zA-Z0-9_-]/g, '_')
            .substring(0, 50);

        pdf.save('barcode-' + namaFile + '.pdf');

    } catch (error) {
        console.error(error);
        alert('Gagal membuat PDF barcode. Silakan coba kembali.');
    } finally {
        tombol.disabled = false;
        tombol.innerHTML = teksAwal;
    }
}

/* CETAK SELURUH BARCODE KE PDF */
async function cetakBarcodePDF() {
    if (!dataBarangPDF.length) {
        alert('Belum ada barang dengan stok tersedia.');
        return;
    }

    if (!window.jspdf || typeof JsBarcode === 'undefined') {
        alert('Library PDF atau Barcode belum berhasil dimuat.');
        return;
    }

    const tombol = document.getElementById('btnCetakBarcode');
    const teksAwal = tombol.innerHTML;

    tombol.disabled = true;
    tombol.innerHTML =
        '<span class="spinner-border spinner-border-sm me-1"></span> Membuat PDF...';

    try {
        const { jsPDF } = window.jspdf;

        const pdf = new jsPDF({
            orientation: 'portrait',
            unit: 'mm',
            format: 'a4'
        });

        const kolom = 3;
        const lebarLabel = 63;
        const tinggiLabel = 33;
        const jarakX = 3;
        const jarakY = 3;
        const marginX = 7.5;
        const marginY = 6;
        const perHalaman = 24;

        pdf.setProperties({
            title: 'Barcode Inventaris Barang',
            subject: 'Label Barcode Barang',
            author: 'PinjamBarang'
        });

        let nomorLabel = 0;

        for (const barang of dataBarangPDF) {
            const stok = parseInt(barang.stok, 10) || 0;

            if (stok <= 0) continue;

            const kodeBarcode = String(
                barang.barcode || barang.kode_barang || ''
            );

            if (!kodeBarcode) continue;

            for (let unit = 1; unit <= stok; unit++) {
                // NOMOR BARCODE UNIK UNTUK SETIAP UNIT
                const nomorBarcodeUnit = kodeBarcode + unit;

                if (nomorLabel > 0 && nomorLabel % perHalaman === 0) {
                    pdf.addPage();
                }

                const posisi = nomorLabel % perHalaman;
                const baris = Math.floor(posisi / kolom);
                const kolomKe = posisi % kolom;

                const x = marginX + kolomKe * (lebarLabel + jarakX);
                const y = marginY + baris * (tinggiLabel + jarakY);

                pdf.setDrawColor(210, 215, 225);
                pdf.setLineWidth(0.2);

                pdf.roundedRect(
                    x,
                    y,
                    lebarLabel,
                    tinggiLabel,
                    1,
                    1
                );

                pdf.setFont('helvetica', 'bold');
                pdf.setFontSize(8);

                const namaBaris = pdf.splitTextToSize(
                    String(barang.nama_barang || '-'),
                    lebarLabel - 6
                ).slice(0, 2);

                pdf.text(
                    namaBaris,
                    x + lebarLabel / 2,
                    y + 5,
                    { align: 'center' }
                );

                const svg = document.createElementNS(
                    'http://www.w3.org/2000/svg',
                    'svg'
                );

                // BARCODE YANG DIKODEKAN ADALAH NOMOR UNIT
                JsBarcode(svg, nomorBarcodeUnit, {
                    format: 'CODE128',
                    width: 1.5,
                    height: 45,
                    displayValue: false,
                    margin: 2,
                    background: '#ffffff',
                    lineColor: '#000000'
                });

                const svgData = new XMLSerializer().serializeToString(svg);

                const svgBlob = new Blob(
                    [svgData],
                    { type: 'image/svg+xml;charset=utf-8' }
                );

                const svgUrl = URL.createObjectURL(svgBlob);

                try {
                    const img = new Image();

                    await new Promise((resolve, reject) => {
                        img.onload = resolve;
                        img.onerror = reject;
                        img.src = svgUrl;
                    });

                    const canvas = document.createElement('canvas');
                    canvas.width = 600;
                    canvas.height = 150;

                    const ctx = canvas.getContext('2d');

                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(0, 0, canvas.width, canvas.height);

                    ctx.drawImage(
                        img,
                        0,
                        0,
                        canvas.width,
                        canvas.height
                    );

                    pdf.addImage(
                        canvas.toDataURL('image/png'),
                        'PNG',
                        x + 7,
                        y + 10,
                        lebarLabel - 14,
                        14
                    );

                } finally {
                    URL.revokeObjectURL(svgUrl);
                }

                // CETAK NOMOR BARCODE UNIT DI BAWAH GAMBAR
                pdf.setFont('helvetica', 'bold');
                pdf.setFontSize(8);

                pdf.text(
                    nomorBarcodeUnit,
                    x + lebarLabel / 2,
                    y + 27,
                    { align: 'center' }
                );

                pdf.setFont('helvetica', 'normal');
                pdf.setFontSize(6);

                pdf.text(
                    'Unit ' + unit + ' dari ' + stok,
                    x + lebarLabel / 2,
                    y + 29,
                    { align: 'center' }
                );

                pdf.text(
                    'PinjamBarang - Inventaris',
                    x + lebarLabel / 2,
                    y + 32,
                    { align: 'center' }
                );

                nomorLabel++;
            }
        }

        if (nomorLabel === 0) {
            alert('Tidak ada barcode yang dapat dibuat.');
            return;
        }

        pdf.save('barcode-inventaris.pdf');

    } catch (error) {
        console.error(error);
        alert('Gagal membuat PDF barcode. Silakan coba kembali.');
    } finally {
        tombol.disabled = false;
        tombol.innerHTML = teksAwal;
    }
}
</script>

</body>
</html>
