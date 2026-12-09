
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$namaAdmin = $_SESSION['nama_lengkap'] ?? 'Administrator';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_kategori'])) {
    $_SESSION['csrf_kategori'] = bin2hex(random_bytes(32));
}

$pesan = '';
$error = '';

/* TAMBAH KATEGORI */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tambah') {
    if (!hash_equals($_SESSION['csrf_kategori'], $_POST['csrf'] ?? '')) {
        $error = 'Permintaan tidak valid.';
    } else {
        $nama = trim($_POST['nama_kategori'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        if ($nama === '') {
            $error = 'Nama kategori wajib diisi.';
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO kategori (nama_kategori, deskripsi)
                    VALUES (?, ?)
                ");
                $stmt->execute([$nama, $deskripsi ?: null]);

                header('Location: kategori.php?pesan=tambah');
                exit;
            } catch (PDOException $ex) {
                $error = 'Gagal menambahkan kategori. Periksa apakah nama kategori sudah digunakan.';
            }
        }
    }
}

/* EDIT KATEGORI */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'edit') {
    if (!hash_equals($_SESSION['csrf_kategori'], $_POST['csrf'] ?? '')) {
        $error = 'Permintaan tidak valid.';
    } else {
        $id = (int)($_POST['id_kategori'] ?? 0);
        $nama = trim($_POST['nama_kategori'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        if ($id <= 0 || $nama === '') {
            $error = 'Data kategori belum lengkap.';
        } else {
            try {
                $stmt = $pdo->prepare("
                    UPDATE kategori
                    SET nama_kategori = ?, deskripsi = ?
                    WHERE id_kategori = ?
                ");
                $stmt->execute([$nama, $deskripsi ?: null, $id]);

                header('Location: kategori.php?pesan=edit');
                exit;
            } catch (PDOException $ex) {
                $error = 'Gagal memperbarui kategori. Periksa nama kategori.';
            }
        }
    }
}

/* HAPUS KATEGORI */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hapus') {
    if (!hash_equals($_SESSION['csrf_kategori'], $_POST['csrf'] ?? '')) {
        $error = 'Permintaan tidak valid.';
    } else {
        $id = (int)($_POST['id_kategori'] ?? 0);

        if ($id <= 0) {
            $error = 'Kategori tidak valid.';
        } else {
            try {
                $stmt = $pdo->prepare("
                    DELETE FROM kategori
                    WHERE id_kategori = ?
                ");
                $stmt->execute([$id]);

                header('Location: kategori.php?pesan=hapus');
                exit;
            } catch (PDOException $ex) {
                $error = 'Kategori tidak dapat dihapus karena masih digunakan oleh data barang.';
            }
        }
    }
}

/* NOTIFIKASI */
$daftarPesan = [
    'tambah' => 'Kategori berhasil ditambahkan.',
    'edit' => 'Kategori berhasil diperbarui.',
    'hapus' => 'Kategori berhasil dihapus.'
];

if (isset($_GET['pesan'])) {
    $pesan = $daftarPesan[$_GET['pesan']] ?? '';
}

/* AMBIL DATA KATEGORI */
$stmt = $pdo->query("
    SELECT
        k.id_kategori,
        k.nama_kategori,
        k.deskripsi,
        COUNT(b.id_barang) AS jumlah_barang
    FROM kategori k
    LEFT JOIN barang b ON k.id_kategori = b.id_kategori
    GROUP BY k.id_kategori, k.nama_kategori, k.deskripsi
    ORDER BY k.id_kategori DESC
");

$kategori = $stmt->fetchAll();

$totalKategori = count($kategori);
$totalBarang = 0;

foreach ($kategori as $k) {
    $totalBarang += (int)$k['jumlah_barang'];
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Kategori Barang | PinjamBarang</title>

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
    overflow-y: auto;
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
    flex-shrink: 0;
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

.logout-link {
    color: #dc2626;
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

.blue { background: #eaf2ff; color: #2563eb; }
.green { background: #e8f8ef; color: #16a34a; }
.purple { background: #f2eaff; color: #9333ea; }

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

.btn-primary {
    background: #2563eb;
    border-color: #2563eb;
}

.btn-primary:hover {
    background: #1d4ed8;
    border-color: #1d4ed8;
}

.modal-content {
    border: 0;
    border-radius: 15px;
}

.modal-header,
.modal-footer {
    padding: 18px 22px;
}

.modal-body {
    padding: 20px 22px;
}

.form-label {
    font-size: 12px;
    font-weight: 600;
    color: #475569;
}

.form-control {
    font-size: 13px;
    padding: 10px 12px;
    border-color: #e2e8f0;
    border-radius: 9px;
}

.logout-link:hover {
    background: #fff0f0;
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

    <a href="users.php" class="menu-link">
        <i class="bi bi-people"></i>
        <span>Data Pengguna</span>
    </a>

    <a href="kategori.php" class="menu-link active">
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
            <h2 class="page-title">Kategori Barang</h2>
            <p class="page-subtitle">
                Kelola kategori barang dalam sistem inventaris
            </p>
        </div>

        <div class="profile">
            <div class="profile-icon">
                <?= e(strtoupper(substr($namaAdmin, 0, 1))) ?>
            </div>

            <div class="profile-text">
                <div class="profile-name"><?= e($namaAdmin) ?></div>
                <div class="profile-role">Administrator</div>
            </div>
        </div>
    </div>

    <?php if ($pesan): ?>
        <div class="alert alert-success alert-dismissible fade show small">
            <i class="bi bi-check-circle me-2"></i>
            <?= e($pesan) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show small">
            <i class="bi bi-exclamation-circle me-2"></i>
            <?= e($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <div class="row g-3">

        <div class="col-6 col-xl-4">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon blue">
                        <i class="bi bi-tags"></i>
                    </div>
                </div>
                <h3 class="stat-number"><?= number_format($totalKategori) ?></h3>
                <div class="stat-title">Total Kategori</div>
            </div>
        </div>

        <div class="col-6 col-xl-4">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon green">
                        <i class="bi bi-box-seam"></i>
                    </div>
                </div>
                <h3 class="stat-number"><?= number_format($totalBarang) ?></h3>
                <div class="stat-title">Total Barang Terdaftar</div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="stat-card">
                <div class="stat-top">
                    <div class="stat-icon purple">
                        <i class="bi bi-collection"></i>
                    </div>
                </div>
                <h3 class="stat-number">
                    <?= $totalKategori > 0 ? number_format($totalBarang / $totalKategori, 1) : '0' ?>
                </h3>
                <div class="stat-title">Rata-rata Barang per Kategori</div>
            </div>
        </div>

    </div>

    <!-- TABEL KATEGORI -->
    <section class="section-card">

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h5 class="section-title">Daftar Kategori</h5>
                <small class="text-secondary">
                    Daftar kategori barang yang tersedia
                </small>
            </div>

            <button class="btn btn-primary btn-sm px-3"
                    data-bs-toggle="modal"
                    data-bs-target="#modalTambah">
                <i class="bi bi-plus-lg me-1"></i>
                Tambah Kategori
            </button>
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Nama Kategori</th>
                        <th>Deskripsi</th>
                        <th>Jumlah Barang</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($kategori): ?>
                    <?php foreach ($kategori as $i => $k): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>

                            <td class="fw-semibold">
                                <?= e($k['nama_kategori']) ?>
                            </td>

                            <td>
                                <?= e($k['deskripsi'] ?: '-') ?>
                            </td>

                            <td>
                                <span class="badge text-bg-primary">
                                    <?= (int)$k['jumlah_barang'] ?> Barang
                                </span>
                            </td>

                            <td>
                                <div class="d-flex gap-1">
                                    <button
                                        class="btn btn-sm btn-outline-primary"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalEdit"
                                        data-id="<?= (int)$k['id_kategori'] ?>"
                                        data-nama="<?= e($k['nama_kategori']) ?>"
                                        data-deskripsi="<?= e($k['deskripsi']) ?>">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>

                                    <form method="POST"
                                          onsubmit="return confirm('Yakin ingin menghapus kategori ini?')">
                                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_kategori']) ?>">
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="id_kategori" value="<?= (int)$k['id_kategori'] ?>">

                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="text-center py-5 text-secondary">
                            <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                            Belum ada kategori barang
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

<!-- MODAL TAMBAH -->
<div class="modal fade" id="modalTambah" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content">

            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_kategori']) ?>">
            <input type="hidden" name="aksi" value="tambah">

            <div class="modal-header">
                <h5 class="modal-title fw-bold">Tambah Kategori</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <div class="mb-3">
                    <label class="form-label">Nama Kategori</label>
                    <input type="text"
                           name="nama_kategori"
                           class="form-control"
                           placeholder="Masukkan nama kategori"
                           required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Deskripsi</label>
                    <textarea name="deskripsi"
                              class="form-control"
                              rows="3"
                              placeholder="Masukkan deskripsi kategori"></textarea>
                </div>

            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                    Batal
                </button>
                <button type="submit" class="btn btn-primary">
                    Simpan Kategori
                </button>
            </div>

        </form>
    </div>
</div>

<!-- MODAL EDIT -->
<div class="modal fade" id="modalEdit" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content">

            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_kategori']) ?>">
            <input type="hidden" name="aksi" value="edit">
            <input type="hidden" name="id_kategori" id="edit_id">

            <div class="modal-header">
                <h5 class="modal-title fw-bold">Edit Kategori</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <div class="mb-3">
                    <label class="form-label">Nama Kategori</label>
                    <input type="text"
                           name="nama_kategori"
                           id="edit_nama"
                           class="form-control"
                           required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Deskripsi</label>
                    <textarea name="deskripsi"
                              id="edit_deskripsi"
                              class="form-control"
                              rows="3"></textarea>
                </div>

            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                    Batal
                </button>
                <button type="submit" class="btn btn-primary">
                    Simpan Perubahan
                </button>
            </div>

        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
const modalEdit = document.getElementById('modalEdit');

modalEdit.addEventListener('show.bs.modal', function(event) {
    const button = event.relatedTarget;

    document.getElementById('edit_id').value = button.dataset.id;
    document.getElementById('edit_nama').value = button.dataset.nama;
    document.getElementById('edit_deskripsi').value = button.dataset.deskripsi;
});
</script>

</body>
</html>
