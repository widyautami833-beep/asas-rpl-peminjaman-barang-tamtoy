
<?php
session_start();

if (isset($_SESSION['id_user'])) {
    switch ($_SESSION['role']) {
        case 'admin':
            header('Location: admin/dashboard.php');
            exit;

        case 'petugas':
            header('Location: petugas/dashboard.php');
            exit;

        case 'peminjam':
            header('Location: peminjam/dashboard.php');
            exit;
    }
}

header('Location: login.php');
exit;
