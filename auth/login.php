
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../login.php');
    exit;
}

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if ($username === '' || $password === '') {
    $_SESSION['login_error'] = 'Username dan password wajib diisi.';
    header('Location: ../login.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT id_user, nama_lengkap, username, password, role, status
    FROM users
    WHERE username = ?
    LIMIT 1
");

$stmt->execute([$username]);
$user = $stmt->fetch();

if (
    !$user ||
    $user['password'] !== $password ||
    $user['status'] !== 'aktif'
) {
    $_SESSION['login_error'] = 'Username atau password salah.';
    header('Location: ../login.php');
    exit;
}

session_regenerate_id(true);

$_SESSION['id_user'] = $user['id_user'];
$_SESSION['nama_lengkap'] = $user['nama_lengkap'];
$_SESSION['username'] = $user['username'];
$_SESSION['role'] = $user['role'];

header('Location: ../index.php');
exit;
