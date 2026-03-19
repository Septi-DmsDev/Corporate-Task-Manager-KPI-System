<?php
// users.php - V3.4 FIXED (Static Role + Delete Subordinate Feature)
session_start();
require_once 'db_config.php';
require_once 'functions.php';

// SECURITY: Hanya Role Level 1, 2, 3
if (!isset($_SESSION['user_id']) || $_SESSION['role_level'] > 3) {
    header("Location: dashboard.php"); exit;
}

$user_id = $_SESSION['user_id'];
$role_level = $_SESSION['role_level'];
$msg = '';

// Ambil parent_id pembuat akun
$stmt_myparent = $conn->prepare("SELECT parent_id FROM users WHERE id = ?");
$stmt_myparent->execute([$user_id]);
$my_parent_id = $stmt_myparent->fetchColumn();

// --- 1. PROSES HAPUS USER ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_user'])) {
    $target_id = $_POST['target_id'];
    
    // VALIDASI KEAMANAN: Pastikan yang dihapus benar-benar bawahan langsungnya
    $stmt_cek = $conn->prepare("SELECT name FROM users WHERE id = ? AND parent_id = ?");
    $stmt_cek->execute([$target_id, $user_id]);
    $target_user = $stmt_cek->fetch();

    if ($target_user) {
        try {
            $conn->prepare("DELETE FROM users WHERE id = ?")->execute([$target_id]);
            $msg = "<div class='alert alert-warning alert-dismissible fade show'>User <b>" . htmlspecialchars($target_user['name']) . "</b> berhasil dihapus dari sistem.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
        } catch (PDOException $e) {
            // Jika gagal (misal karena constraint relasi tabel Tasks/KPI)
            $msg = "<div class='alert alert-danger alert-dismissible fade show'><b>Gagal Menghapus!</b> User ini sudah memiliki riwayat tugas atau KPI yang terikat di database. Hubungi Super Admin. <br><small>(".$e->getMessage().")</small><button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
        }
    } else {
        $msg = "<div class='alert alert-danger alert-dismissible fade show'><b>Akses Ditolak.</b> Anda hanya diizinkan menghapus bawahan langsung Anda.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    }
}

// --- 2. PROSES TAMBAH USER ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_user'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = $_POST['password']; 
    $role_id = $_POST['role_id'];
    
    $stmt_role_cek = $conn->prepare("SELECT level FROM roles WHERE id = ?");
    $stmt_role_cek->execute([$role_id]);
    $new_level = $stmt_role_cek->fetchColumn();

    $is_valid_role = false;
    if ($role_level == 3) {
        if (in_array($role_id, [4, 5, 13])) $is_valid_role = true;
    } else {
        if ($new_level && $new_level >= $role_level) $is_valid_role = true;
    }

    if (!$is_valid_role) {
        $msg = "<div class='alert alert-danger alert-dismissible fade show'>Aksi ditolak. Role tidak valid.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    } else {
        $cek = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $cek->execute([$email]);
        if ($cek->rowCount() > 0) {
            $msg = "<div class='alert alert-danger alert-dismissible fade show'>Email sudah terdaftar!<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $parent_id = ($new_level == $role_level) ? $my_parent_id : $user_id; 

            try {
                $sql = "INSERT INTO users (name, email, password, role_id, role_level, parent_id) VALUES (?, ?, ?, ?, ?, ?)";
                $conn->prepare($sql)->execute([$name, $email, $hash, $role_id, $new_level, $parent_id]);
                $msg = "<div class='alert alert-success alert-dismissible fade show'>User <b>$name</b> berhasil ditambahkan.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            } catch (Exception $e) {
                $msg = "<div class='alert alert-danger alert-dismissible fade show'>Gagal: ".$e->getMessage()."<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            }
        }
    }
}

// --- 3. AMBIL DATA TIM SAYA (STRICT) ---
$my_team = get_direct_subordinates($conn, $user_id);

// --- 4. LOAD ROLES UNTUK DROPDOWN ---
if ($role_level == 3) {
    $sql_roles = "SELECT * FROM roles WHERE id IN (4, 5, 13) ORDER BY level ASC";
    $stmt_roles = $conn->prepare($sql_roles);
    $stmt_roles->execute();
} else {
    $sql_roles = "SELECT * FROM roles WHERE level >= ? ORDER BY level ASC";
    $stmt_roles = $conn->prepare($sql_roles);
    $stmt_roles->execute([$role_level]);
}
$allowed_roles = $stmt_roles->fetchAll();

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Manajemen Tim - V3.4</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-light">

<div class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div><h3 class="fw-bold"><i class="fas fa-users-cog text-primary"></i> Manajemen Tim</h3><p class="text-muted small mb-0">Tambah dan kelola anggota tim Anda.</p></div>
        <a href="dashboard.php" class="btn btn-outline-secondary">Kembali</a>
    </div>

    <?= $msg ?>

    <div class="row">
        <div class="col-md-4 mb-4">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white fw-bold">Tambah Anggota Baru</div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3"><label class="form-label small fw-bold">Nama Lengkap</label><input type="text" name="name" class="form-control" required placeholder="Nama Staff"></div>
                        <div class="mb-3"><label class="form-label small fw-bold">Email Login</label><input type="email" name="email" class="form-control" required placeholder="email@teknos.id"></div>
                        <div class="mb-3"><label class="form-label small fw-bold">Password Awal</label><input type="text" name="password" class="form-control" value="123456" required><div class="form-text">Default: 123456</div></div>
                        <div class="mb-3"><label class="form-label small fw-bold">Posisi / Role</label>
                            <select name="role_id" class="form-select" required>
                                <?php foreach($allowed_roles as $r): ?>
                                    <option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['role_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" name="add_user" class="btn btn-primary w-100 fw-bold">Buat Akun</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-8">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white fw-bold">Daftar Tim Bawahan Langsung (<?= count($my_team) ?> Orang)</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Nama</th>
                                    <th>Role</th>
                                    <th>Email</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(count($my_team) > 0): ?>
                                    <?php foreach($my_team as $u): ?>
                                    <tr>
                                        <td class="ps-3 fw-bold">
                                            <?= htmlspecialchars($u['name']) ?>
                                            <div class="small text-muted fw-normal">ID: <?= $u['id'] ?></div>
                                        </td>
                                        <td><span class="badge bg-secondary"><?= htmlspecialchars($u['role_name']) ?></span></td>
                                        <td><?= htmlspecialchars($u['email']) ?></td>
                                        <td class="text-center">
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                                                <button type="submit" name="delete_user" class="btn btn-sm btn-outline-danger" onclick="return confirm('Yakin ingin menghapus user <?= htmlspecialchars($u['name']) ?>? Data tidak bisa dikembalikan.');" title="Hapus User">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="4" class="text-center py-4 text-muted">Belum ada anggota tim langsung.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <div class="alert alert-info mt-3 small shadow-sm border-0">
                <i class="fas fa-info-circle me-1"></i> <b>Catatan:</b> Jika Anda membuat akun untuk rekan sejajar (level yang sama), akun tersebut dikelola oleh atasan Anda dan tidak akan muncul di sini.
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>