<?php
// profile.php - V3.1 (Removed Phone Field & Fixed Boolean Error)
session_start();
require_once 'db_config.php';
require_once 'functions.php';

// 1. Cek Sesi Login
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$success_msg = "";
$error_msg = "";

// 2. Ambil Data User
$stmt = $conn->prepare("SELECT users.*, roles.role_name FROM users LEFT JOIN roles ON users.role_id = roles.id WHERE users.id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// [SAFETY CHECK] Jika user tidak ditemukan/terhapus, logout paksa
if (!$user) {
    session_destroy();
    echo "<script>alert('Sesi tidak valid. Silakan login ulang.'); window.location='index.php';</script>";
    exit;
}

// 3. Handle Form Submit
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // A. Update Profil (Hanya Nama)
    if (isset($_POST['update_profile'])) {
        $name = trim($_POST['name']);
        
        // Update hanya nama, phone dihapus sesuai permintaan
        $upd = $conn->prepare("UPDATE users SET name = ? WHERE id = ?");
        if ($upd->execute([$name, $user_id])) {
            $_SESSION['user_name'] = $name; // Update sesi nama
            $success_msg = "Profil berhasil diperbarui.";
            // Refresh tampilan nama
            $user['name'] = $name;
        } else {
            $error_msg = "Gagal memperbarui profil.";
        }
    }

    // B. Ganti Password
    if (isset($_POST['change_password'])) {
        $new_pass = $_POST['new_password'];
        
        if (!empty($new_pass)) {
            // Cek fungsi change_user_password di functions.php
            if (function_exists('change_user_password')) {
                if (change_user_password($conn, $user_id, $new_pass)) {
                    $success_msg = "Password berhasil diubah.";
                } else {
                    $error_msg = "Gagal mengubah password.";
                }
            } else {
                // Fallback manual jika fungsi belum ada
                $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
                $conn->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hashed, $user_id]);
                $success_msg = "Password berhasil diubah.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Profil Saya</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f8f9fa; }
        .profile-card { border: none; border-radius: 15px; overflow: hidden; }
        .profile-header { background: linear-gradient(135deg, #0d6efd 0%, #0043a8 100%); padding: 40px 20px; text-align: center; color: white; }
        .avatar-lg { width: 100px; height: 100px; background: white; color: #0d6efd; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2.5rem; font-weight: bold; margin: 0 auto 15px; border: 4px solid rgba(255,255,255,0.3); }
    </style>
</head>
<body>

<div class="container mt-5 mb-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            
            <a href="dashboard.php" class="text-decoration-none text-muted fw-bold mb-3 d-inline-block"><i class="fas fa-arrow-left"></i> Kembali ke Dashboard</a>

            <?php if ($success_msg): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i> <?= $success_msg ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($error_msg): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i> <?= $error_msg ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card profile-card shadow">
                <div class="profile-header">
                    <div class="avatar-lg"><?= substr($user['name'], 0, 1) ?></div>
                    <h4 class="fw-bold mb-0"><?= htmlspecialchars($user['name']) ?></h4>
                    <span class="badge bg-warning text-dark mt-2 px-3 rounded-pill"><?= htmlspecialchars($user['role_name'] ?? 'Staff') ?></span>
                </div>
                <div class="card-body p-4">
                    
                    <ul class="nav nav-tabs nav-fill mb-4" id="profileTab" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link active fw-bold" id="info-tab" data-bs-toggle="tab" data-bs-target="#info" type="button">Data Diri</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link fw-bold text-danger" id="pass-tab" data-bs-toggle="tab" data-bs-target="#pass" type="button">Ganti Password</button>
                        </li>
                    </ul>

                    <div class="tab-content" id="profileTabContent">
                        
                        <div class="tab-pane fade show active" id="info" role="tabpanel">
                            <form method="POST">
                                <div class="mb-3">
                                    <label class="form-label text-muted small fw-bold">Email (Login)</label>
                                    <input type="text" class="form-control bg-light" value="<?= htmlspecialchars($user['email']) ?>" readonly disabled>
                                    <div class="form-text">Email tidak dapat diubah.</div>
                                </div>
                                <div class="mb-4">
                                    <label class="form-label text-muted small fw-bold">Nama Lengkap</label>
                                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($user['name']) ?>" required>
                                </div>
                                
                                <button type="submit" name="update_profile" class="btn btn-primary w-100 fw-bold py-2">
                                    <i class="fas fa-save me-2"></i> Simpan Perubahan
                                </button>
                            </form>
                        </div>

                        <div class="tab-pane fade" id="pass" role="tabpanel">
                            <form method="POST">
                                <div class="alert alert-warning small">
                                    <i class="fas fa-lock me-1"></i> Biarkan kosong jika tidak ingin mengganti password.
                                </div>
                                <div class="mb-4">
                                    <label class="form-label text-muted small fw-bold">Password Baru</label>
                                    <input type="password" name="new_password" class="form-control" placeholder="Masukan password baru..." required>
                                </div>
                                <button type="submit" name="change_password" class="btn btn-danger w-100 fw-bold py-2">
                                    <i class="fas fa-key me-2"></i> Update Password
                                </button>
                            </form>
                        </div>

                    </div>
                </div>
            </div>
            
            <div class="text-center mt-4">
                <a href="logout.php" class="btn btn-outline-danger px-4 rounded-pill">Logout</a>
            </div>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>