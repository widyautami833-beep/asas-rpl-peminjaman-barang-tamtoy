
<?php
session_start();

if (isset($_SESSION['id_user'])) {
    header('Location: index.php');
    exit;
}

$error = $_SESSION['login_error'] ?? '';
unset($_SESSION['login_error']);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | Sistem Peminjaman Barang</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            font-family: 'Inter', sans-serif;
        }

        body {
            min-height: 100vh;
            background: #f1f5fb;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .login-card {
            width: 100%;
            max-width: 430px;
            background: white;
            padding: 38px;
            border-radius: 20px;
            box-shadow: 0 15px 45px rgba(30, 64, 120, .08);
        }

        .brand-icon {
            width: 55px;
            height: 55px;
            background: #e7f0ff;
            color: #2563eb;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 25px;
            margin-bottom: 22px;
        }

        .form-control {
            padding: 12px 14px;
            border-radius: 10px;
        }

        .btn-primary {
            padding: 12px;
            border-radius: 10px;
            background: #2563eb;
            border: none;
            font-weight: 600;
        }

        .btn-primary:hover {
            background: #1d4ed8;
        }
    </style>
</head>

<body>

<div class="login-card">

    <div class="brand-icon">▦</div>

    <h4 class="fw-bold mb-2">Selamat Datang</h4>

    <p class="text-secondary mb-4">
        Sistem Informasi Peminjaman Barang
    </p>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form action="auth/login.php" method="POST">

        <div class="mb-3">
            <label class="form-label fw-semibold">Username</label>
            <input
                type="text"
                name="username"
                class="form-control"
                placeholder="Masukkan username"
                required
            >
        </div>

        <div class="mb-4">
            <label class="form-label fw-semibold">Password</label>
            <input
                type="password"
                name="password"
                class="form-control"
                placeholder="Masukkan password"
                required
            >
        </div>

        <button type="submit" class="btn btn-primary w-100">
            Masuk ke Aplikasi
        </button>

    </form>

    <p class="text-center text-secondary small mt-4 mb-0">
        Sistem Peminjaman Barang &copy; 2026
    </p>

</div>

</body>
</html>
