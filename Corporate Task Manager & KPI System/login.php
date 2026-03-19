<?php
// login.php - FIXED for Super Admin (Level 0)
session_start();

// Jika user sudah login, lempar langsung ke Dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}

// Include koneksi database
require_once 'db_config.php';

$error = '';

// Cek apakah Form disubmit?
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];

    if ($email && $password) {
        // PERBAIKAN 1: Gunakan LEFT JOIN agar user dengan role_id 0 tetap terambil
        $stmt = $conn->prepare("SELECT u.*, r.level, r.role_name 
                               FROM users u 
                               LEFT JOIN roles r ON u.role_id = r.id 
                               WHERE u.email = :email LIMIT 1");
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        // Verifikasi Password
        if ($user && password_verify($password, $user['password'])) {
            // Login Sukses
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            
            // PERBAIKAN 2: Logic Fallback untuk Super Admin
            // Jika r.level (dari tabel roles) kosong/null, kita ambil dari u.role_level
            // Jika role_id = 0, kita paksa level jadi 0 dan nama jadi 'Super Admin'
            if ($user['role_id'] == 0) {
                $_SESSION['role_level'] = 0;
                $_SESSION['role_name'] = 'Super Admin';
            } else {
                $_SESSION['role_level'] = $user['level'] ?? $user['role_level']; 
                $_SESSION['role_name'] = $user['role_name'] ?? 'Staff';
            }
            
            // Redirect ke Dashboard
            header("Location: dashboard.php");
            exit;
        } else {
            $error = "Email atau Password salah!";
        }
    } else {
        $error = "Harap isi semua kolom!";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Teknos Task Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f4f6f9; display: flex; align-items: center; justify-content: center; height: 100vh; }
        .login-card { width: 100%; max-width: 400px; padding: 20px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); background: white; }
    </style>
</head>
<body>

    <div class="login-card">
        <h3 class="text-center mb-4">Teknos Task Manager</h3>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= $error ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="mb-3">
                <label>Email</label>
                <input type="email" name="email" class="form-control" required placeholder="Masukkan Email">
            </div>
            <div class="mb-3">
                <label>Password</label>
                <input type="password" name="password" class="form-control" required placeholder="Masukkan password">
            </div>
            <button type="submit" class="btn btn-primary w-100">Login</button>
        </form>
        <div class="text-center mt-3 text-muted">
            <small>Gunakan akun yang sudah disediakan untuk login</small>
        </div>
    </div>

</body>
</html>