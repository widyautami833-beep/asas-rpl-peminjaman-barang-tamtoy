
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

if (empty($_SESSION['csrf_peminjam'])) {
    $_SESSION['csrf_peminjam'] = bin2hex(random_bytes(32));
}

$pesan = '';
$jenisPesan = '';
$idBarang = (int) ($_GET['id_barang'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['csrf_peminjam'], $_POST['csrf_token'] ?? '')) {
            throw new Exception('Permintaan tidak valid. Silakan muat ulang halaman.');
        }

        $idBarang = (int) ($_POST['id_barang'] ?? 0);
        $jumlah = (int) ($_POST['jumlah'] ?? 0);
        $tglPinjam = $_POST['tgl_pinjam'] ?? '';
        $tglKembali = $_POST['tgl_kembali_rencana'] ?? '';
        $catatan = trim($_POST['catatan'] ?? '');

        if ($idBarang <= 0 || $jumlah <= 0) {
            throw new Exception('Pilih barang dan masukkan jumlah yang benar.');
        }

        if (!$tglPinjam || !$tglKembali) {
            throw new Exception('Tanggal peminjaman dan pengembalian wajib diisi.');
        }

        if ($tglPinjam < date('Y-m-d')) {
            throw new Exception('Tanggal peminjaman tidak boleh sebelum hari ini.');
        }

        if ($tglKembali < $tglPinjam) {
            throw new Exception('Tanggal pengembalian tidak boleh sebelum tanggal peminjaman.');
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT id_barang, nama_barang, stok
            FROM barang
            WHERE id_barang = ?
            FOR UPDATE
        ");
        $stmt->execute([$idBarang]);
        $barangDipilih = $stmt->fetch();

        if (!$barangDipilih) {
            throw new Exception('Barang tidak ditemukan.');
        }

        if ((int) $barangDipilih['stok'] < $jumlah) {
            throw new Exception(
                'Stok barang tidak mencukupi. Stok tersedia: ' .
                $barangDipilih['stok']
            );
        }

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM peminjaman
            WHERE id_user = ?
            AND status IN ('menunggu', 'disetujui')
        ");
        $stmt->execute([$idUser]);

        if ((int) $stmt->fetchColumn() >= 3) {
            throw new Exception('Kamu sudah memiliki 3 pengajuan atau peminjaman aktif.');
        }

        $stmt = $pdo->prepare("
            INSERT INTO peminjaman (
                id_user,
                id_barang,
                id_petugas,
                jumlah,
                tgl_pengajuan,
                tgl_pinjam,
                tgl_kembali_rencana,
                status,
                catatan
            ) VALUES (?, ?, NULL, ?, NOW(), ?, ?, 'menunggu', ?)
        ");

        $stmt->execute([
            $idUser,
            $idBarang,
            $jumlah,
            $tglPinjam,
            $tglKembali,
            $catatan
        ]);

        $idPeminjaman = $pdo->lastInsertId();

        $stmt = $pdo->prepare("
            INSERT INTO log_aktivitas (id_user, aktivitas, keterangan, waktu)
            VALUES (?, 'Mengajukan Peminjaman', ?, NOW())
        ");

        $stmt->execute([
            $idUser,
            'Mengajukan peminjaman ' . $barangDipilih['nama_barang'] .
            ' sebanyak ' . $jumlah . ' unit. ID peminjaman: ' . $idPeminjaman
        ]);

        $pdo->commit();

        $pesan = 'Pengajuan peminjaman berhasil dikirim. Silakan tunggu persetujuan petugas.';
        $jenisPesan = 'success';
        $idBarang = 0;

    } catch (Exception $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $pesan = $ex->getMessage();
        $jenisPesan = 'error';
    }
}

// Daftar barang tersedia
$stmt = $pdo->query("
    SELECT b.id_barang, b.kode_barang, b.nama_barang,
           b.stok, b.kondisi, k.nama_kategori
    FROM barang b
    LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
    WHERE b.stok > 0
    ORDER BY b.nama_barang ASC
");
$daftarBarang = $stmt->fetchAll();

// Barang yang dipilih
$barangTerpilih = null;

if ($idBarang > 0) {
    $stmt = $pdo->prepare("
        SELECT b.id_barang, b.nama_barang, b.kode_barang, b.stok
        FROM barang b
        WHERE b.id_barang = ? AND b.stok > 0
    ");
    $stmt->execute([$idBarang]);
    $barangTerpilih = $stmt->fetch();

    if (!$barangTerpilih && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $idBarang = 0;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ajukan Peminjaman | PinjamBarang</title>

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
    margin-bottom: 22px;
}

.alert-custom {
    border-radius: 11px;
    padding: 14px 17px;
    font-size: 12px;
    margin-bottom: 20px;
    border: 1px solid transparent;
}

.alert-success-custom {
    background: #e9f9f0;
    color: #15803d;
    border-color: #c8efd8;
}

.alert-error-custom {
    background: #fef2f2;
    color: #dc2626;
    border-color: #fecaca;
}

.form-label {
    font-size: 12px;
    font-weight: 700;
    color: #334155;
    margin-bottom: 8px;
}

.form-control,
.form-select {
    font-size: 12px;
    border-color: #e5eaf2;
    border-radius: 9px;
    padding: 12px 13px;
    color: #334155;
}

.form-control:focus,
.form-select:focus {
    border-color: #5590f5;
    box-shadow: 0 0 0 3px #eaf1ff;
}

textarea.form-control {
    min-height: 100px;
    resize: vertical;
}

.form-hint {
    color: #94a3b8;
    font-size: 10px;
    margin-top: 7px;
}

.btn-primary-custom {
    background: #2563eb;
    color: white;
    border: none;
    border-radius: 9px;
    padding: 12px 19px;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: .2s;
}

.btn-primary-custom:hover {
    background: #1d4ed8;
    color: white;
}

.btn-secondary-custom {
    background: #eef2f7;
    color: #64748b;
    border: none;
    border-radius: 9px;
    padding: 12px 19px;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
}

.btn-secondary-custom:hover {
    background: #e2e8f0;
    color: #475569;
}

.info-box {
    background: #f5f8ff;
    border: 1px solid #e2ebff;
    padding: 15px;
    border-radius: 11px;
    margin-bottom: 22px;
    display: flex;
    align-items: flex-start;
    gap: 11px;
}

.info-box i {
    color: #2563eb;
    font-size: 18px;
}

.info-box p {
    color: #64748b;
    font-size: 11px;
    line-height: 1.7;
    margin: 0;
}

.table-wrap {
    overflow-x: auto;
    margin-top: 20px;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 550px;
}

th {
    text-align: left;
    padding: 13px;
    background: #f7f9fc;
    color: #8290a5;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .5px;
}

td {
    padding: 14px 13px;
    border-bottom: 1px solid #f0f2f6;
    font-size: 11px;
}

.stock {
    background: #e9f9f0;
    color: #15803d;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
}

.choose-link {
    color: #2563eb;
    text-decoration: none;
    font-weight: 700;
}

.choose-link:hover {
    color: #1d4ed8;
}

.empty-state {
    text-align: center;
    padding: 35px 15px;
    color: #94a3b8;
    font-size: 12px;
}

.empty-state i {
    font-size: 35px;
    display: block;
    margin-bottom: 10px;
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

    .welcome {
        padding: 22px 18px;
    }

    .welcome i {
        right: 15px;
        font-size: 55px;
    }

    .section-card {
        padding: 17px;
    }

    .form-actions {
        flex-direction: column;
    }

    .form-actions a,
    .form-actions button {
        width: 100%;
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

    <a href="barang.php" class="menu-link">
        <i class="bi bi-box-seam"></i>
        <span>Data Barang</span>
    </a>

    <a href="ajukan.php" class="menu-link active">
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
            <h4>Ajukan Peminjaman</h4>
            <p>Lengkapi formulir untuk meminjam barang</p>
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
        <h3>Form Pengajuan Peminjaman</h3>
        <p>Pilih barang dan lengkapi data peminjaman yang dibutuhkan.</p>
        <i class="bi bi-clipboard-check"></i>
    </div>

    <?php if ($pesan): ?>
        <div class="alert-custom <?= $jenisPesan === 'success' ? 'alert-success-custom' : 'alert-error-custom' ?>">
            <i class="bi <?= $jenisPesan === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' ?> me-2"></i>
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <section class="section-card">

        <h5 class="section-title">Data Pengajuan</h5>
        <p class="section-subtitle">Isi informasi barang dan jadwal peminjaman.</p>

        <div class="info-box">
            <i class="bi bi-info-circle-fill"></i>
            <p>
                Pengajuan akan diperiksa oleh petugas. Stok barang belum dikurangi
                selama pengajuan masih menunggu persetujuan.
            </p>
        </div>

        <form method="POST" action="">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_peminjam']) ?>"
            >

            <div class="row g-3">

                <div class="col-12">
                    <label class="form-label" for="id_barang">Pilih Barang</label>

                    <select name="id_barang" id="id_barang" class="form-select" required>
                        <option value="">-- Pilih Barang --</option>

                        <?php foreach ($daftarBarang as $b): ?>
                            <option
                                value="<?= (int) $b['id_barang'] ?>"
                                data-stok="<?= (int) $b['stok'] ?>"
                                <?= $idBarang === (int) $b['id_barang'] ? 'selected' : '' ?>
                            >
                                <?= e($b['nama_barang']) ?>
                                (<?= e($b['kode_barang']) ?>) — Stok <?= (int) $b['stok'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <div class="form-hint">Pilih barang yang tersedia untuk dipinjam.</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="jumlah">Jumlah Barang</label>
                    <input
                        type="number"
                        name="jumlah"
                        id="jumlah"
                        class="form-control"
                        min="1"
                        placeholder="Masukkan jumlah"
                        required
                    >
                    <div class="form-hint" id="infoStok">Pilih barang untuk melihat stok tersedia.</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="tgl_pinjam">Tanggal Peminjaman</label>
                    <input
                        type="date"
                        name="tgl_pinjam"
                        id="tgl_pinjam"
                        class="form-control"
                        min="<?= date('Y-m-d') ?>"
                        required
                    >
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="tgl_kembali_rencana">Rencana Tanggal Pengembalian</label>
                    <input
                        type="date"
                        name="tgl_kembali_rencana"
                        id="tgl_kembali_rencana"
                        class="form-control"
                        min="<?= date('Y-m-d') ?>"
                        required
                    >
                </div>

                <div class="col-12">
                    <label class="form-label" for="catatan">Catatan (Opsional)</label>
                    <textarea
                        name="catatan"
                        id="catatan"
                        class="form-control"
                        placeholder="Tuliskan keperluan atau keterangan peminjaman..."
                    ></textarea>
                </div>

            </div>

            <div class="d-flex gap-2 mt-4 form-actions">
                <button type="submit" class="btn-primary-custom">
                    <i class="bi bi-send-fill"></i>
                    Kirim Pengajuan
                </button>

                <a href="barang.php" class="btn-secondary-custom">
                    <i class="bi bi-arrow-left"></i>
                    Kembali ke Barang
                </a>
            </div>

        </form>
    </section>

    <section class="section-card">

        <h5 class="section-title">Barang yang Tersedia</h5>
        <p class="section-subtitle">Daftar barang yang dapat dipilih untuk peminjaman.</p>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Kode Barang</th>
                        <th>Nama Barang</th>
                        <th>Kategori</th>
                        <th>Stok</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($daftarBarang): ?>
                        <?php foreach ($daftarBarang as $index => $b): ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td><?= e($b['kode_barang']) ?></td>
                                <td><strong><?= e($b['nama_barang']) ?></strong></td>
                                <td><?= e($b['nama_kategori'] ?? '-') ?></td>
                                <td>
                                    <span class="stock">
                                        <?= (int) $b['stok'] ?> tersedia
                                    </span>
                                </td>
                                <td>
                                    <a
                                        class="choose-link"
                                        href="ajukan.php?id_barang=<?= (int) $b['id_barang'] ?>"
                                    >
                                        Pilih Barang
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="empty-state">
                                <i class="bi bi-inbox"></i>
                                Belum ada barang yang tersedia.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </section>

</main>

<script>
const pilihBarang = document.getElementById('id_barang');
const inputJumlah = document.getElementById('jumlah');
const infoStok = document.getElementById('infoStok');

function updateStok() {
    const option = pilihBarang.options[pilihBarang.selectedIndex];

    if (!option || !option.value) {
        infoStok.textContent = 'Pilih barang untuk melihat stok tersedia.';
        inputJumlah.removeAttribute('max');
        return;
    }

    const stok = parseInt(option.dataset.stok || '0');

    infoStok.textContent = 'Stok tersedia: ' + stok + ' unit.';
    inputJumlah.max = stok;

    if (parseInt(inputJumlah.value || '0') > stok) {
        inputJumlah.value = stok;
    }
}

pilihBarang.addEventListener('change', updateStok);
updateStok();

const tanggalPinjam = document.getElementById('tgl_pinjam');
const tanggalKembali = document.getElementById('tgl_kembali_rencana');

tanggalPinjam.addEventListener('change', function () {
    tanggalKembali.min = this.value;

    if (tanggalKembali.value && tanggalKembali.value < this.value) {
        tanggalKembali.value = this.value;
    }
});
</script>

</body>
</html>
