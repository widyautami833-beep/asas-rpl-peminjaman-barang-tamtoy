
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Batasi akses hanya untuk admin
if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Konfigurasi database
$host = 'localhost';
$dbname = 'db_peminjaman_barang';
$username = 'root';
$password = '';

// Lokasi MySQL XAMPP
$mysqlBin = 'C:\\xampp\\mysql\\bin';
$mysqldump = $mysqlBin . '\\mysqldump.exe';
$mysql = $mysqlBin . '\\mysql.exe';

$pesan = '';
$jenisPesan = '';

// Proses backup dan restore
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validasi CSRF
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        die('Permintaan tidak valid. Silakan muat ulang halaman.');
    }

    $aksi = $_POST['aksi'] ?? '';

    // =========================
    // BACKUP DATABASE
    // =========================
    if ($aksi === 'backup') {

        if (!file_exists($mysqldump)) {
            $pesan = 'File mysqldump.exe tidak ditemukan. Periksa lokasi XAMPP.';
            $jenisPesan = 'danger';
        } else {

            $fileBackup = sys_get_temp_dir()
                . DIRECTORY_SEPARATOR
                . 'backup_peminjaman_'
                . date('Ymd_His')
                . '.sql';

            $command = escapeshellarg($mysqldump)
                . ' --host=' . escapeshellarg($host)
                . ' --user=' . escapeshellarg($username)
                . ' --default-character-set=utf8mb4'
                . ' --single-transaction'
                . ' --routines --triggers --events '
                . escapeshellarg($dbname)
                . ' > ' . escapeshellarg($fileBackup);

            exec($command, $output, $status);

            if ($status === 0 && file_exists($fileBackup) && filesize($fileBackup) > 0) {

                header('Content-Type: application/sql');
                header(
                    'Content-Disposition: attachment; filename="backup_peminjaman_'
                    . date('Ymd_His')
                    . '.sql"'
                );
                header('Content-Length: ' . filesize($fileBackup));

                readfile($fileBackup);
                unlink($fileBackup);
                exit;

            } else {
                if (file_exists($fileBackup)) {
                    unlink($fileBackup);
                }

                $pesan = 'Backup database gagal. Periksa konfigurasi MySQL XAMPP.';
                $jenisPesan = 'danger';
            }
        }
    }

    // =========================
    // RESTORE DATABASE
    // =========================
    elseif ($aksi === 'restore') {

        if (($_POST['konfirmasi'] ?? '') !== 'RESTORE') {
            $pesan = 'Ketik RESTORE untuk mengonfirmasi pemulihan database.';
            $jenisPesan = 'warning';
        } elseif (!isset($_FILES['file_backup'])) {
            $pesan = 'Silakan pilih file backup.';
            $jenisPesan = 'danger';
        } elseif ($_FILES['file_backup']['error'] !== UPLOAD_ERR_OK) {
            $pesan = 'File backup gagal diunggah.';
            $jenisPesan = 'danger';
        } else {

            $file = $_FILES['file_backup'];

            // Maksimal 100 MB
            if ($file['size'] <= 0 || $file['size'] > 100 * 1024 * 1024) {
                $pesan = 'Ukuran file harus lebih dari 0 dan maksimal 100 MB.';
                $jenisPesan = 'danger';
            } elseif (
                strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'sql'
            ) {
                $pesan = 'Format file harus .sql.';
                $jenisPesan = 'danger';
            } elseif (!file_exists($mysql)) {
                $pesan = 'File mysql.exe tidak ditemukan. Periksa lokasi XAMPP.';
                $jenisPesan = 'danger';
            } else {

                $fileTemp = sys_get_temp_dir()
                    . DIRECTORY_SEPARATOR
                    . 'restore_peminjaman_'
                    . bin2hex(random_bytes(8))
                    . '.sql';

                if (move_uploaded_file($file['tmp_name'], $fileTemp)) {

                    $command = escapeshellarg($mysql)
                        . ' --host=' . escapeshellarg($host)
                        . ' --user=' . escapeshellarg($username)
                        . ' --default-character-set=utf8mb4 '
                        . escapeshellarg($dbname)
                        . ' < ' . escapeshellarg($fileTemp);

                    exec($command, $output, $status);

                    unlink($fileTemp);

                    if ($status === 0) {
                        $pesan = 'Database berhasil dipulihkan dari file backup.';
                        $jenisPesan = 'success';
                    } else {
                        $pesan = 'Restore gagal. Periksa file SQL dan konfigurasi database.';
                        $jenisPesan = 'danger';
                    }

                } else {
                    $pesan = 'File backup tidak dapat diproses.';
                    $jenisPesan = 'danger';
                }
            }
        }
    }
}

// Informasi database
$stmt = $pdo->query('SELECT DATABASE() AS nama_database');
$databaseAktif = $stmt->fetch()['nama_database'] ?? '-';

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup & Restore Database</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body {
            background: #f5f6fa;
            font-family: Arial, sans-serif;
            color: #252b36;
        }

        .container-main {
            max-width: 1050px;
            margin: 35px auto;
            padding: 0 18px;
        }

        .page-title {
            font-weight: 700;
            margin-bottom: 7px;
        }

        .subtitle {
            color: #7b8493;
            margin-bottom: 28px;
        }

        .feature-card {
            background: white;
            border: 1px solid #e8eaf0;
            border-radius: 14px;
            padding: 26px;
            height: 100%;
            box-shadow: 0 5px 20px rgba(0,0,0,.035);
        }

        .feature-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 23px;
            margin-bottom: 18px;
        }

        .backup-icon {
            background: #e8f1ff;
            color: #2865bd;
        }

        .restore-icon {
            background: #fff0e5;
            color: #c46b27;
        }

        .btn-backup {
            background: #315f9e;
            color: white;
            border: none;
        }

        .btn-backup:hover {
            background: #244b80;
            color: white;
        }

        .btn-restore {
            background: #a64e38;
            color: white;
            border: none;
        }

        .btn-restore:hover {
            background: #883b2a;
            color: white;
        }

        .info-box {
            background: #edf4ff;
            border: 1px solid #d7e6ff;
            border-radius: 12px;
            padding: 17px;
        }

        .form-control {
            padding: 11px;
        }
    </style>
</head>

<body>

<div class="container-main">

    <div class="mb-4">
        <h3 class="page-title">Backup & Restore Database</h3>
        <p class="subtitle">
            Kelola pencadangan dan pemulihan data aplikasi peminjaman barang.
        </p>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="alert alert-<?= e($jenisPesan) ?> alert-dismissible fade show">
            <?= e($pesan) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="info-box mb-4">
        <strong>Database aktif:</strong>
        <?= e($databaseAktif) ?>
        <br>
        <strong>Pengguna:</strong>
        <?= e($_SESSION['nama_lengkap'] ?? 'Administrator') ?>
    </div>

    <div class="row g-4">

        <!-- BACKUP -->
        <div class="col-md-6">
            <div class="feature-card">

                <div class="feature-icon backup-icon">
                    &#8681;
                </div>

                <h5 class="fw-bold">Backup Database</h5>

                <p class="text-secondary">
                    Buat salinan seluruh database beserta struktur tabel,
                    data, trigger, dan prosedur yang didukung.
                </p>

                <ul class="text-secondary small">
                    <li>Format file SQL</li>
                    <li>Dapat disimpan di komputer</li>
                    <li>Dapat digunakan untuk pemulihan data</li>
                </ul>

                <form method="POST">
                    <input type="hidden" name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>">

                    <input type="hidden" name="aksi" value="backup">

                    <button type="submit" class="btn btn-backup w-100 py-2">
                        Unduh Backup Database
                    </button>
                </form>

            </div>
        </div>

        <!-- RESTORE -->
        <div class="col-md-6">
            <div class="feature-card">

                <div class="feature-icon restore-icon">
                    &#8635;
                </div>

                <h5 class="fw-bold">Restore Database</h5>

                <p class="text-secondary">
                    Pulihkan database menggunakan file backup SQL
                    yang sebelumnya telah dibuat.
                </p>

                <div class="alert alert-warning small">
                    <strong>Perhatian:</strong>
                    Restore dapat mengubah atau menimpa data yang ada.
                    Buat backup terbaru sebelum melanjutkan.
                </div>

                <form method="POST" enctype="multipart/form-data"
                    onsubmit="return confirm('Pastikan file backup benar. Restore dapat mengubah data database saat ini. Lanjutkan?');">

                    <input type="hidden" name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>">

                    <input type="hidden" name="aksi" value="restore">

                    <div class="mb-3">
                        <label class="form-label fw-semibold">
                            Pilih File Backup (.sql)
                        </label>

                        <input type="file" name="file_backup"
                            class="form-control" accept=".sql" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">
                            Ketik RESTORE untuk konfirmasi
                        </label>

                        <input type="text" name="konfirmasi"
                            class="form-control"
                            placeholder="Ketik RESTORE"
                            autocomplete="off" required>
                    </div>

                    <button type="submit" class="btn btn-restore w-100 py-2">
                        Pulihkan Database
                    </button>

                </form>

            </div>
        </div>

    </div>

    <div class="mt-4">
        <a href="dashboard.php" class="btn btn-outline-secondary">
            Kembali ke Dashboard
        </a>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
