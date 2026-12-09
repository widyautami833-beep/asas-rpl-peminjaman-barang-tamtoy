
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'peminjam') {
    header('Location: ../login.php');
    exit;
}

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

function tanggalIndonesia($tanggal) {
    if (!$tanggal) {
        return '-';
    }

    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April',
        'Mei', 'Juni', 'Juli', 'Agustus',
        'September', 'Oktober', 'November', 'Desember'
    ];

    $waktu = strtotime($tanggal);

    return date('d', $waktu) . ' ' .
        $bulan[(int) date('n', $waktu)] . ' ' .
        date('Y', $waktu);
}

$idPeminjaman = (int) ($_GET['id'] ?? 0);
$idUser = (int) $_SESSION['id_user'];

// Mengambil data hanya jika peminjaman milik pengguna yang login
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
        u.nama_lengkap AS nama_peminjam,
        u.username,
        petugas.nama_lengkap AS nama_petugas
    FROM peminjaman p
    INNER JOIN barang b
        ON p.id_barang = b.id_barang
    LEFT JOIN kategori k
        ON b.id_kategori = k.id_kategori
    INNER JOIN users u
        ON p.id_user = u.id_user
    LEFT JOIN users petugas
        ON p.id_petugas = petugas.id_user
    WHERE p.id_peminjaman = ?
      AND p.id_user = ?
    LIMIT 1
");

$stmt->execute([$idPeminjaman, $idUser]);
$data = $stmt->fetch();

if (!$data) {
    http_response_code(404);
    exit('Data struk peminjaman tidak ditemukan.');
}

$status = [
    'menunggu' => 'Menunggu Persetujuan',
    'disetujui' => 'Disetujui',
    'ditolak' => 'Ditolak',
    'dikembalikan' => 'Dikembalikan'
];

$statusLabel = $status[$data['status']] ?? ucfirst($data['status']);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Struk Peminjaman #<?= (int) $data['id_peminjaman'] ?></title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 35px 15px;
    background: #f4f7fc;
    font-family: 'Inter', sans-serif;
    color: #263449;
}

.struk {
    max-width: 650px;
    margin: auto;
    background: white;
    border: 1px solid #e9edf5;
    border-radius: 16px;
    padding: 35px;
    box-shadow: 0 8px 30px rgba(15, 23, 42, .05);
}

.struk-header {
    text-align: center;
    padding-bottom: 23px;
    border-bottom: 2px dashed #dbe3ef;
}

.logo {
    width: 52px;
    height: 52px;
    margin: 0 auto 12px;
    border-radius: 14px;
    background: #2563eb;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
}

.struk-header h3 {
    font-size: 19px;
    font-weight: 800;
    margin-bottom: 5px;
}

.struk-header p {
    color: #94a3b8;
    font-size: 11px;
    margin: 0;
}

.struk-title {
    text-align: center;
    margin: 23px 0;
}

.struk-title h4 {
    font-size: 15px;
    font-weight: 800;
    margin-bottom: 5px;
}

.struk-title p {
    font-size: 11px;
    color: #94a3b8;
    margin: 0;
}

.info-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 11px 0;
    border-bottom: 1px solid #f0f2f6;
    font-size: 12px;
}

.info-row span {
    color: #94a3b8;
}

.info-row strong {
    color: #263449;
    text-align: right;
    font-weight: 700;
}

.section-heading {
    font-size: 12px;
    font-weight: 800;
    margin: 24px 0 8px;
    color: #2563eb;
}

.status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    background: #edf4ff;
    color: #2563eb;
    font-size: 10px;
    font-weight: 700;
}

.note {
    margin-top: 20px;
    padding: 13px;
    background: #f7f9fc;
    border-radius: 10px;
    font-size: 11px;
    color: #64748b;
    line-height: 1.7;
}

.footer-struk {
    text-align: center;
    padding-top: 22px;
    margin-top: 23px;
    border-top: 2px dashed #dbe3ef;
    color: #94a3b8;
    font-size: 10px;
    line-height: 1.8;
}

.action-buttons {
    max-width: 650px;
    margin: 20px auto 0;
    display: flex;
    justify-content: center;
    gap: 10px;
}

.btn-print {
    background: #2563eb;
    color: white;
    border: none;
    padding: 11px 20px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
}

.btn-print:hover {
    background: #1d4ed8;
    color: white;
}

.btn-back {
    background: white;
    color: #64748b;
    border: 1px solid #e2e8f0;
    padding: 11px 20px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
}

@media print {
    body {
        background: white;
        padding: 0;
    }

    .struk {
        max-width: 100%;
        border: none;
        box-shadow: none;
        border-radius: 0;
    }

    .action-buttons {
        display: none !important;
    }
}

@media(max-width: 500px) {
    .struk {
        padding: 22px 17px;
    }

    .info-row {
        font-size: 11px;
    }
}
</style>
</head>

<body>

<div class="struk">

    <div class="struk-header">
        <div class="logo">
            <i class="bi bi-box-seam"></i>
        </div>

        <h3>PinjamBarang</h3>
        <p>Sistem Informasi Peminjaman Barang Sekolah</p>
    </div>

    <div class="struk-title">
        <h4>BUKTI PEMINJAMAN BARANG</h4>
        <p>Nomor: PB-<?= str_pad((string) $data['id_peminjaman'], 5, '0', STR_PAD_LEFT) ?></p>
    </div>

    <div class="section-heading">INFORMASI PEMINJAM</div>

    <div class="info-row">
        <span>Nama Peminjam</span>
        <strong><?= e($data['nama_peminjam']) ?></strong>
    </div>

    <div class="info-row">
        <span>Username</span>
        <strong><?= e($data['username']) ?></strong>
    </div>

    <div class="info-row">
        <span>Tanggal Pengajuan</span>
        <strong><?= tanggalIndonesia($data['tgl_pengajuan']) ?></strong>
    </div>

    <div class="section-heading">INFORMASI BARANG</div>

    <div class="info-row">
        <span>Nama Barang</span>
        <strong><?= e($data['nama_barang']) ?></strong>
    </div>

    <div class="info-row">
        <span>Kode Barang</span>
        <strong><?= e($data['kode_barang']) ?></strong>
    </div>

    <div class="info-row">
        <span>Kategori</span>
        <strong><?= e($data['nama_kategori'] ?? '-') ?></strong>
    </div>

    <div class="info-row">
        <span>Jumlah</span>
        <strong><?= (int) $data['jumlah'] ?> unit</strong>
    </div>

    <div class="section-heading">JADWAL PEMINJAMAN</div>

    <div class="info-row">
        <span>Tanggal Pinjam</span>
        <strong><?= tanggalIndonesia($data['tgl_pinjam']) ?></strong>
    </div>

    <div class="info-row">
        <span>Rencana Pengembalian</span>
        <strong><?= tanggalIndonesia($data['tgl_kembali_rencana']) ?></strong>
    </div>

    <div class="section-heading">STATUS PENGAJUAN</div>

    <div class="info-row">
        <span>Status</span>
        <strong>
            <span class="status"><?= e($statusLabel) ?></span>
        </strong>
    </div>

    <div class="info-row">
        <span>Petugas</span>
        <strong><?= e($data['nama_petugas'] ?? 'Belum ditentukan') ?></strong>
    </div>

    <div class="note">
        <strong>Catatan:</strong><br>
        <?= nl2br(e($data['catatan'] ?: 'Tidak ada catatan.')) ?>
    </div>

    <div class="footer-struk">
        Dokumen ini merupakan bukti pengajuan peminjaman barang.<br>
        Status persetujuan mengikuti proses pemeriksaan petugas.<br><br>
        Dicetak pada <?= date('d-m-Y H:i') ?>
        <br>
        <strong>PinjamBarang</strong>
    </div>

</div>

<div class="action-buttons">
    <a href="riwayat.php" class="btn-back">
        <i class="bi bi-arrow-left me-1"></i>
        Kembali
    </a>

    <button onclick="window.print()" class="btn-print">
        <i class="bi bi-printer me-1"></i>
        Cetak Struk
    </button>
</div>

</body>
</html>
