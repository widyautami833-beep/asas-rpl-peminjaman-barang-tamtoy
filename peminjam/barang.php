
<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/barang_images.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'peminjam') {
    header('Location: ../login.php');
    exit;
}

$namaPeminjam = $_SESSION['nama_lengkap'] ?? 'Peminjam';

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Pencarian dan filter kategori
$keyword = trim($_GET['keyword'] ?? '');
$idKategori = $_GET['kategori'] ?? '';

$sql = "
    SELECT b.*, k.nama_kategori
    FROM barang b
    LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
    WHERE 1=1
";

$params = [];

if ($keyword !== '') {
    $sql .= " AND (b.nama_barang LIKE ? OR b.kode_barang LIKE ?)";
    $params[] = "%$keyword%";
    $params[] = "%$keyword%";
}

if ($idKategori !== '') {
    $sql .= " AND b.id_kategori = ?";
    $params[] = $idKategori;
}

$sql .= " ORDER BY b.nama_barang ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$barang = $stmt->fetchAll();

// Daftar kategori
$stmtKategori = $pdo->query("
    SELECT * FROM kategori
    ORDER BY nama_kategori ASC
");
$kategori = $stmtKategori->fetchAll();

// Statistik barang
$totalBarang = (int) $pdo->query("
    SELECT COUNT(*) FROM barang
")->fetchColumn();

$totalStok = (int) $pdo->query("
    SELECT COALESCE(SUM(stok), 0) FROM barang
")->fetchColumn();

$barangTersedia = (int) $pdo->query("
    SELECT COUNT(*) FROM barang WHERE stok > 0
")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Data Barang | PinjamBarang</title>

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

.search-form {
    display: grid;
    grid-template-columns: 1fr 220px auto auto;
    gap: 10px;
    margin-bottom: 23px;
}

.form-control,
.form-select {
    font-size: 12px;
    border-color: #e5eaf2;
    border-radius: 9px;
    padding: 11px 13px;
}

.btn-search {
    background: #2563eb;
    color: white;
    border: none;
    border-radius: 9px;
    padding: 10px 18px;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
}

.btn-search:hover {
    background: #1d4ed8;
    color: white;
}

.btn-reset {
    background: #64748b;
}

.btn-reset:hover {
    background: #475569;
}

.product-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 20px;
}

.product-card {
    background: white;
    border: 1px solid #edf0f5;
    border-radius: 14px;
    overflow: hidden;
    transition: .2s;
}

.product-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 25px rgba(15, 23, 42, .07);
}

.product-image {
    height: 185px;
    background: #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    position: relative;
}

.product-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.image-placeholder {
    font-size: 48px;
    color: #cbd5e1;
}

.stock-label {
    position: absolute;
    top: 12px;
    right: 12px;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
}

.stock-ready {
    background: #e9f9f0;
    color: #15803d;
}

.stock-empty {
    background: #fef2f2;
    color: #dc2626;
}

.product-info {
    padding: 16px;
}

.product-category {
    color: #2563eb;
    font-size: 10px;
    font-weight: 700;
    margin-bottom: 7px;
}

.product-name {
    font-size: 14px;
    font-weight: 800;
    margin-bottom: 6px;
    color: #1e293b;
}

.product-code {
    color: #94a3b8;
    font-size: 10px;
    margin-bottom: 14px;
}

.product-details {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    padding: 11px 0;
    border-top: 1px solid #f1f5f9;
    border-bottom: 1px solid #f1f5f9;
    font-size: 11px;
    color: #64748b;
}

.product-details strong {
    color: #334155;
}

.btn-ajukan {
    display: block;
    width: 100%;
    text-align: center;
    background: #edf4ff;
    color: #2563eb;
    border: none;
    padding: 10px;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
    margin-top: 13px;
    transition: .2s;
}

.btn-ajukan:hover {
    background: #2563eb;
    color: white;
}

.btn-disabled {
    display: block;
    width: 100%;
    text-align: center;
    background: #f1f5f9;
    color: #94a3b8;
    padding: 10px;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 700;
    margin-top: 13px;
}

.empty-state {
    text-align: center;
    padding: 45px 15px;
    color: #94a3b8;
    grid-column: 1 / -1;
}

.empty-state i {
    font-size: 40px;
    display: block;
    margin-bottom: 12px;
}

.empty-state p {
    font-size: 12px;
    margin: 0;
}

@media(max-width: 1100px) {
    .product-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .search-form {
        grid-template-columns: 1fr 1fr;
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

    .welcome i {
        right: 15px;
        font-size: 55px;
    }

    .section-card {
        padding: 15px;
    }

    .product-grid {
        grid-template-columns: 1fr;
        gap: 15px;
    }

    .search-form {
        grid-template-columns: 1fr;
    }

    .product-image {
        height: 210px;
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

    <a href="barang.php" class="menu-link active">
        <i class="bi bi-box-seam"></i>
        <span>Data Barang</span>
    </a>

    <a href="ajukan.php" class="menu-link">
        <i class="bi bi-clipboard-plus"></i>
        <span>Ajukan Peminjaman</span>
    </a>

    <a href="riwayat.php" class="menu-link">
        <i class="bi bi-clock-history"></i>
        <span>Riwayat Peminjaman</span>
    </a>

    <div class="menu-label">AKUN</div>

    <a href="../auth/logout.php" class="menu-link">
        <i class="bi bi-box-arrow-left"></i><span>Keluar</span>
    </a>
</aside>

<main class="main-content">

    <div class="topbar">
        <div>
            <h4>Data Barang</h4>
            <p>Lihat barang yang tersedia untuk dipinjam</p>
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

    <div class="welcome">
        <h3>Daftar Barang Sekolah</h3>
        <p>Temukan barang yang kamu butuhkan dan ajukan peminjaman dengan mudah.</p>
        <i class="bi bi-box-seam"></i>
    </div>

    <div class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="bi bi-box-seam"></i>
            </div>
            <div>
                <small>Total Jenis Barang</small>
                <h4><?= number_format($totalBarang) ?></h4>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon green">
                <i class="bi bi-check-circle"></i>
            </div>
            <div>
                <small>Barang Tersedia</small>
                <h4><?= number_format($barangTersedia) ?></h4>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon orange">
                <i class="bi bi-stack"></i>
            </div>
            <div>
                <small>Total Stok Barang</small>
                <h4><?= number_format($totalStok) ?></h4>
            </div>
        </div>

    </div>

    <section class="section-card">

        <h5 class="section-title">Katalog Barang</h5>
        <p class="section-subtitle">Pilih barang yang ingin kamu pinjam.</p>

        <form method="GET" class="search-form">

            <input
                type="text"
                name="keyword"
                class="form-control"
                placeholder="Cari nama atau kode barang..."
                value="<?= e($keyword) ?>"
            >

            <select name="kategori" class="form-select">
                <option value="">Semua Kategori</option>

                <?php foreach ($kategori as $k): ?>
                    <option
                        value="<?= e($k['id_kategori']) ?>"
                        <?= (string)$idKategori === (string)$k['id_kategori'] ? 'selected' : '' ?>
                    >
                        <?= e($k['nama_kategori']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn-search">
                <i class="bi bi-search me-1"></i> Cari
            </button>

            <a href="barang.php" class="btn-search btn-reset text-center">
                Reset
            </a>

        </form>

        <div class="product-grid">

            <?php if (count($barang) > 0): ?>

                <?php foreach ($barang as $b): ?>

                    <div class="product-card">

                        <div class="product-image">

                            <img
                                src="../assets/img/barang/<?= e(gambarBarang($b['nama_barang'])) ?>"
                                alt="Ilustrasi <?= e($b['nama_barang']) ?>"
                                loading="lazy"
                                decoding="async"
                            >

                            <?php if ((int)$b['stok'] > 0): ?>
                                <span class="stock-label stock-ready">Tersedia</span>
                            <?php else: ?>
                                <span class="stock-label stock-empty">Stok Habis</span>
                            <?php endif; ?>

                        </div>

                        <div class="product-info">

                            <div class="product-category">
                                <?= e($b['nama_kategori'] ?? 'Tanpa Kategori') ?>
                            </div>

                            <div class="product-name">
                                <?= e($b['nama_barang']) ?>
                            </div>

                            <div class="product-code">
                                Kode: <?= e($b['kode_barang']) ?>
                            </div>

                            <div class="product-details">
                                <span>
                                    Stok:
                                    <strong><?= number_format((int)$b['stok']) ?></strong>
                                </span>

                                <span>
                                    Kondisi:
                                    <strong><?= e(ucfirst($b['kondisi'])) ?></strong>
                                </span>
                            </div>

                            <?php if ((int)$b['stok'] > 0): ?>

                                <a
                                    href="ajukan.php?id_barang=<?= urlencode($b['id_barang']) ?>"
                                    class="btn-ajukan"
                                >
                                    <i class="bi bi-plus-circle me-1"></i>
                                    Ajukan Peminjaman
                                </a>

                            <?php else: ?>

                                <span class="btn-disabled">
                                    Stok Tidak Tersedia
                                </span>

                            <?php endif; ?>

                        </div>
                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty-state">
                    <i class="bi bi-search"></i>
                    <p>Barang yang kamu cari tidak ditemukan.</p>
                </div>

            <?php endif; ?>

        </div>

    </section>

</main>

</body>
</html>
