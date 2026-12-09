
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

    <title>Login | PinjamBarang</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            font-family: 'Inter', sans-serif;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            margin: 0;
            background: #f3f6fc;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 25px;
            color: #1e293b;
        }

        .login-wrapper {
            width: 100%;
            max-width: 1050px;
            min-height: 620px;
            background: #fff;
            border-radius: 25px;
            overflow: hidden;
            display: grid;
            grid-template-columns: 1fr 1fr;
            box-shadow: 0 25px 70px rgba(30, 64, 120, .10);
        }

        /* BAGIAN KIRI */
        .login-banner {
            position: relative;
            background: linear-gradient(145deg, #1749b5, #2563eb 55%, #5593f7);
            padding: 55px 48px;
            color: white;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            overflow: hidden;
        }

        .login-banner::before {
            content: "";
            position: absolute;
            width: 370px;
            height: 370px;
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 50%;
            right: -150px;
            top: -100px;
        }

        .login-banner::after {
            content: "";
            position: absolute;
            width: 300px;
            height: 300px;
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 50%;
            left: -130px;
            bottom: -130px;
        }

        .banner-content,
        .banner-footer,
        .banner-brand {
            position: relative;
            z-index: 2;
        }

        .banner-brand {
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .brand-icon {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            background: rgba(255,255,255,.17);
            border: 1px solid rgba(255,255,255,.2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 23px;
        }

        .brand-name {
            font-size: 19px;
            font-weight: 800;
            margin: 0;
        }

        .brand-subtitle {
            font-size: 11px;
            color: rgba(255,255,255,.72);
            margin-top: 3px;
        }

        .banner-content {
            margin-top: 55px;
            margin-bottom: 45px;
        }

        .banner-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 13px;
            border-radius: 30px;
            background: rgba(255,255,255,.13);
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 23px;
        }

        .banner-title {
            font-size: 35px;
            line-height: 1.35;
            font-weight: 800;
            margin-bottom: 18px;
            letter-spacing: -.8px;
        }

        .banner-description {
            font-size: 13px;
            line-height: 1.9;
            color: rgba(255,255,255,.78);
            max-width: 360px;
        }

        .illustration {
            margin-top: 35px;
            min-height: 140px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
        }

        .illustration-card {
            width: 115px;
            height: 115px;
            background: rgba(255,255,255,.13);
            border: 1px solid rgba(255,255,255,.18);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 42px;
            backdrop-filter: blur(8px);
        }

        .illustration-card:nth-child(2) {
            transform: translateY(-15px);
            background: rgba(255,255,255,.21);
        }

        .banner-footer {
            font-size: 11px;
            color: rgba(255,255,255,.65);
        }

        /* BAGIAN KANAN */
        .login-form-area {
            padding: 65px 55px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .form-heading {
            margin-bottom: 35px;
        }

        .form-heading h2 {
            font-size: 27px;
            font-weight: 800;
            margin-bottom: 10px;
            color: #172554;
        }

        .form-heading p {
            font-size: 13px;
            color: #94a3b8;
            margin: 0;
            line-height: 1.7;
        }

        .form-label {
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            margin-bottom: 9px;
        }

        .input-group {
            border: 1px solid #e2e8f0;
            border-radius: 11px;
            overflow: hidden;
            transition: .2s;
            background: #fff;
        }

        .input-group:focus-within {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59,130,246,.10);
        }

        .input-group-text {
            background: #fff;
            border: none;
            color: #94a3b8;
            padding-left: 15px;
        }

        .input-group .form-control {
            border: none;
            box-shadow: none;
            padding: 13px 12px;
            font-size: 13px;
        }

        .input-group .form-control::placeholder {
            color: #b0bac8;
        }

        .password-toggle {
            border: none;
            background: white;
            color: #94a3b8;
            padding: 0 15px;
            cursor: pointer;
        }

        .password-toggle:hover {
            color: #2563eb;
        }

        .btn-login {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 11px;
            background: linear-gradient(110deg, #2563eb, #397cf1);
            color: white;
            font-size: 13px;
            font-weight: 700;
            margin-top: 8px;
            transition: .25s;
            box-shadow: 0 7px 18px rgba(37,99,235,.20);
        }

        .btn-login:hover {
            background: linear-gradient(110deg, #1d4ed8, #2563eb);
            transform: translateY(-2px);
            box-shadow: 0 10px 22px rgba(37,99,235,.25);
        }

        .login-info {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 13px 15px;
            border-radius: 11px;
            background: #f4f8ff;
            color: #64748b;
            font-size: 11px;
            line-height: 1.6;
            margin-top: 25px;
        }

        .login-info i {
            font-size: 18px;
            color: #3b82f6;
        }

        .copyright {
            margin-top: 40px;
            text-align: center;
            color: #a0aec0;
            font-size: 10px;
        }

        /* RESPONSIVE */
        @media(max-width: 850px) {
            .login-wrapper {
                max-width: 500px;
                grid-template-columns: 1fr;
            }

            .login-banner {
                padding: 30px;
                min-height: 300px;
            }

            .banner-content {
                margin: 35px 0 10px;
            }

            .banner-title {
                font-size: 27px;
            }

            .banner-description {
                max-width: 100%;
            }

            .illustration {
                display: none;
            }

            .banner-footer {
                margin-top: 25px;
            }

            .login-form-area {
                padding: 40px 35px;
            }
        }

        @media(max-width: 480px) {
            body {
                padding: 14px;
            }

            .login-wrapper {
                border-radius: 19px;
            }

            .login-banner {
                padding: 25px;
                min-height: 265px;
            }

            .banner-title {
                font-size: 24px;
            }

            .banner-content {
                margin-top: 30px;
            }

            .login-form-area {
                padding: 35px 24px;
            }

            .form-heading h2 {
                font-size: 24px;
            }
        }
    </style>
</head>

<body>

<div class="login-wrapper">

    <!-- BAGIAN KIRI -->
    <section class="login-banner">

        <div class="banner-brand">
            <div class="brand-icon">
                <i class="bi bi-box-seam"></i>
            </div>

            <div>
                <p class="brand-name">PinjamBarang</p>
                <div class="brand-subtitle">Sistem Informasi Inventaris</div>
            </div>
        </div>

        <div class="banner-content">

            <div class="banner-label">
                <i class="bi bi-shield-check"></i>
                Sistem Peminjaman Barang
            </div>

            <h1 class="banner-title">
                Kelola Peminjaman Barang dengan Lebih Mudah.
            </h1>

            <p class="banner-description">
                Platform pengelolaan inventaris dan peminjaman barang
                yang membantu proses pencatatan, persetujuan,
                hingga pengembalian menjadi lebih terorganisir.
            </p>

            <div class="illustration">
                <div class="illustration-card">
                    <i class="bi bi-box-seam"></i>
                </div>

                <div class="illustration-card">
                    <i class="bi bi-clipboard-check"></i>
                </div>

                <div class="illustration-card">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </div>
            </div>

        </div>

        <div class="banner-footer">
            <i class="bi bi-lock me-1"></i>
            Sistem pengelolaan inventaris barang
        </div>

    </section>

    <!-- BAGIAN KANAN -->
    <section class="login-form-area">

        <div class="form-heading">

            <div class="mb-3 text-primary">
                <i class="bi bi-person-circle fs-2"></i>
            </div>

            <h2>Selamat Datang!</h2>

            <p>
                Silakan masuk menggunakan akun yang telah terdaftar
                untuk melanjutkan ke aplikasi.
            </p>

        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger small rounded-3">
                <i class="bi bi-exclamation-circle me-2"></i>
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form action="auth/login.php" method="POST">

            <div class="mb-4">

                <label class="form-label">Username</label>

                <div class="input-group">

                    <span class="input-group-text">
                        <i class="bi bi-person"></i>
                    </span>

                    <input
                        type="text"
                        name="username"
                        class="form-control"
                        placeholder="Masukkan username"
                        autocomplete="username"
                        required
                    >

                </div>

            </div>

            <div class="mb-4">

                <label class="form-label">Password</label>

                <div class="input-group">

                    <span class="input-group-text">
                        <i class="bi bi-lock"></i>
                    </span>

                    <input
                        type="password"
                        name="password"
                        id="password"
                        class="form-control"
                        placeholder="Masukkan password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        id="togglePassword"
                        aria-label="Tampilkan password">

                        <i class="bi bi-eye" id="eyeIcon"></i>

                    </button>

                </div>

            </div>

            <button type="submit" class="btn-login">
                Masuk ke Aplikasi
                <i class="bi bi-arrow-right ms-2"></i>
            </button>

        </form>

        <div class="login-info">
            <i class="bi bi-info-circle"></i>
            <span>
                Gunakan username dan password sesuai akun
                yang telah diberikan oleh administrator.
            </span>
        </div>

        <div class="copyright">
            Sistem Informasi Peminjaman Barang &copy; 2026
        </div>

    </section>

</div>

<script>
    const passwordInput = document.getElementById('password');
    const togglePassword = document.getElementById('togglePassword');
    const eyeIcon = document.getElementById('eyeIcon');

    togglePassword.addEventListener('click', function () {

        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            eyeIcon.classList.remove('bi-eye');
            eyeIcon.classList.add('bi-eye-slash');
        } else {
            passwordInput.type = 'password';
            eyeIcon.classList.remove('bi-eye-slash');
            eyeIcon.classList.add('bi-eye');
        }

    });
</script>

</body>
</html>
