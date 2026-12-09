
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Proteksi halaman khusus petugas
if (
    !isset($_SESSION['id_user']) ||
    ($_SESSION['role'] ?? '') !== 'petugas'
) {
    header('Location: ../login.php');
    exit;
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function tanggal($value) {
    return $value
        ? date('d-m-Y', strtotime($value))
        : '-';
}

function rupiah($value) {
    return 'Rp' . number_format((float) $value, 0, ',', '.');
}

$idPeminjaman = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idPeminjaman) {
    die('ID peminjaman tidak valid.');
}

// Ambil data peminjaman dan pengembalian
$stmt = $pdo->prepare("
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,

        u.nama_lengkap AS nama_peminjam,
        u.username,

        b.kode_barang,
        b.nama_barang,

        k.nama_kategori,

        petugas.nama_lengkap AS nama_petugas,

        pg.tgl_kembali,
        pg.kondisi_kembali,
        pg.hari_terlambat,
        pg.denda,
        pg.catatan AS catatan_pengembalian,
        petugas_kembali.nama_lengkap AS petugas_pengembalian

    FROM peminjaman p

    INNER JOIN users u
        ON p.id_user = u.id_user

    INNER JOIN barang b
        ON p.id_barang = b.id_barang

    LEFT JOIN kategori k
        ON b.id_kategori = k.id_kategori

    LEFT JOIN users petugas
        ON p.id_petugas = petugas.id_user

    LEFT JOIN pengembalian pg
        ON p.id_peminjaman = pg.id_peminjaman

    LEFT JOIN users petugas_kembali
        ON pg.id_petugas = petugas_kembali.id_user

    WHERE p.id_peminjaman = ?
    AND p.status IN ('disetujui', 'dikembalikan')

    LIMIT 1
");

$stmt->execute([$idPeminjaman]);
$data = $stmt->fetch();

if (!$data) {
    die('Struk tidak ditemukan atau status peminjaman belum disetujui.');
}

$statusLabel = $data['status'] === 'disetujui'
    ? 'Disetujui'
    : 'Dikembalikan';

$statusClass = $data['status'] === 'disetujui'
    ? 'approved'
    : 'returned';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Struk Peminjaman #<?= (int) $data['id_peminjaman'] ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
        * {
            font-family: 'Inter', sans-serif;
            box-sizing: border-box;
        }

        body {
            background: #f1f5f9;
            color: #263449;
            padding: 30px 15px;
        }

        .receipt {
            max-width: 650px;
            margin: auto;
            background: white;
            padding: 38px;
            border-radius: 16px;
            box-shadow: 0 8px 30px rgba(15, 23, 42, .07);
        }

        .receipt-header {
            text-align: center;
            padding-bottom: 25px;
            border-bottom: 2px dashed #dbe3ef;
        }

        .receipt-logo {
            width: 55px;
            height: 55px;
            margin: 0 auto 13px;
            border-radius: 15px;
            background: #2563eb;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
        }

        .receipt-title {
            font-size: 21px;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .receipt-subtitle {
            color: #94a3b8;
            font-size: 12px;
        }

        .receipt-number {
            margin-top: 18px;
            font-size: 13px;
            font-weight: 700;
        }

        .status {
            display: inline-block;
            margin-top: 10px;
            padding: 7px 13px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
        }

        .approved {
            background: #dcfce7;
            color: #15803d;
        }

        .returned {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .receipt-section {
            margin-top: 25px;
        }

        .section-heading {
            font-size: 12px;
            font-weight: 800;
            color: #2563eb;
            margin-bottom: 14px;
            text-transform: uppercase;
            letter-spacing: .5px;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 9px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 12px;
        }

        .detail-label {
            color: #94a3b8;
        }

        .detail-value {
            font-weight: 600;
            text-align: right;
        }

        .info-box {
            margin-top: 20px;
            padding: 13px 15px;
            border-radius: 10px;
            background: #eff6ff;
            color: #1d4ed8;
            font-size: 11px;
            line-height: 1.7;
        }

        .receipt-footer {
            text-align: center;
            border-top: 2px dashed #dbe3ef;
            margin-top: 28px;
            padding-top: 20px;
            color: #94a3b8;
            font-size: 11px;
            line-height: 1.8;
        }

        .receipt-actions {
            max-width: 650px;
            margin: 18px auto 0;
            display: flex;
            justify-content: center;
            gap: 10px;
        }

        @media(max-width: 576px) {
            .receipt {
                padding: 23px 17px;
            }

            .detail-row {
                font-size: 11px;
            }
        }

        @media print {
            @page {
                size: A4;
                margin: 15mm;
            }

            body {
                padding: 0;
                background: white;
            }

            .receipt {
                max-width: 100%;
                padding: 15px;
                box-shadow: none;
                border-radius: 0;
            }

            .receipt-actions {
                display: none !important;
            }
        }
    </style>
</head>

<body>

<div class="receipt">

    <div class="receipt-header">

        <div class="receipt-logo">
            <i class="bi bi-box-seam"></i>
        </div>

        <h1 class="receipt-title">PINJAMBARANG</h1>

        <div class="receipt-subtitle">
            Sistem Informasi Peminjaman Barang
        </div>

        <div class="receipt-number">
            STRUK PEMINJAMAN #<?= (int) $data['id_peminjaman'] ?>
        </div>

        <span class="status <?= $statusClass ?>">
            <?= e($statusLabel) ?>
        </span>

    </div>

    <section class="receipt-section">

        <h6 class="section-heading">Informasi Peminjam</h6>

        <div class="detail-row">
            <span class="detail-label">Nama Peminjam</span>
            <span class="detail-value"><?= e($data['nama_peminjam']) ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Username</span>
            <span class="detail-value"><?= e($data['username']) ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Tanggal Pengajuan</span>
            <span class="detail-value"><?= tanggal($data['tgl_pengajuan']) ?></span>
        </div>

    </section>

    <section class="receipt-section">

        <h6 class="section-heading">Informasi Barang</h6>

        <div class="detail-row">
            <span class="detail-label">Kode Barang</span>
            <span class="detail-value"><?= e($data['kode_barang']) ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Nama Barang</span>
            <span class="detail-value"><?= e($data['nama_barang']) ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Kategori</span>
            <span class="detail-value"><?= e($data['nama_kategori'] ?? '-') ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Jumlah</span>
            <span class="detail-value"><?= (int) $data['jumlah'] ?> unit</span>
        </div>

    </section>

    <section class="receipt-section">

        <h6 class="section-heading">Informasi Peminjaman</h6>

        <div class="detail-row">
            <span class="detail-label">Tanggal Pinjam</span>
            <span class="detail-value"><?= tanggal($data['tgl_pinjam']) ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Batas Pengembalian</span>
            <span class="detail-value"><?= tanggal($data['tgl_kembali_rencana']) ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Disetujui Oleh</span>
            <span class="detail-value"><?= e($data['nama_petugas'] ?? '-') ?></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Catatan Pengajuan</span>
            <span class="detail-value"><?= e($data['catatan'] ?: '-') ?></span>
        </div>

    </section>

    <section class="receipt-section">

        <h6 class="section-heading">Informasi Pengembalian</h6>

        <?php if ($data['status'] === 'dikembalikan'): ?>

            <div class="detail-row">
                <span class="detail-label">Tanggal Kembali</span>
                <span class="detail-value"><?= tanggal($data['tgl_kembali']) ?></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Kondisi Barang</span>
                <span class="detail-value"><?= e(ucfirst($data['kondisi_kembali'] ?? '-')) ?></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Hari Terlambat</span>
                <span class="detail-value"><?= (int) ($data['hari_terlambat'] ?? 0) ?> hari</span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Denda</span>
                <span class="detail-value"><?= rupiah($data['denda'] ?? 0) ?></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Petugas Pengembalian</span>
                <span class="detail-value"><?= e($data['petugas_pengembalian'] ?? '-') ?></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Catatan Pengembalian</span>
                <span class="detail-value"><?= e($data['catatan_pengembalian'] ?: '-') ?></span>
            </div>

        <?php else: ?>

            <div class="info-box">
                <i class="bi bi-info-circle me-1"></i>
                Peminjaman telah disetujui. Barang belum tercatat dikembalikan.
            </div>

        <?php endif; ?>

    </section>

    <div class="receipt-footer">
        Terima kasih telah menggunakan layanan PinjamBarang.<br>
        Struk ini merupakan bukti administrasi peminjaman barang.
    </div>

</div>

<div class="receipt-actions">

    <button onclick="window.print()" class="btn btn-primary">
        <i class="bi bi-printer me-1"></i> Cetak Struk
    </button>

    <button onclick="window.close()" class="btn btn-light">
        Tutup
    </button>

</div>

</body>
</html>
