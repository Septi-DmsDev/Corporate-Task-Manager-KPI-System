<?php
// kpi_proses/kpi_setup.php - V2.2 (UI Original + Fixed URL Redirect)
session_start();
require_once '../db_config.php';
require_once '../functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../login.php"); exit; }
$user_id = $_SESSION['user_id'];

// Ambil Bawahan Langsung
$subs = get_direct_subordinates($conn, $user_id);

// --- 1. HANDLE TAMBAH JOBDESK ---
if (isset($_POST['add_job'])) {
    $target_uid = $_POST['target_user'];
    $task_name = $_POST['task_name'];
    $desc = $_POST['description'];
    
    $conn->prepare("INSERT INTO kpi_jobdesk_master (user_id, assigner_id, task_name, description) VALUES (?, ?, ?, ?)")
         ->execute([$target_uid, $user_id, $task_name, $desc]);
    
    // FIX: Redirect kembali ke user yang sedang diedit
    header("Location: kpi_setup.php?uid=$target_uid"); exit;
}

// --- 2. HANDLE HAPUS JOBDESK ---
if (isset($_GET['del'])) {
    // Ambil UID dari URL sebelum dihapus agar bisa redirect balik
    $return_uid = $_GET['uid'] ?? '';
    
    $conn->prepare("DELETE FROM kpi_jobdesk_master WHERE id=? AND assigner_id=?")->execute([$_GET['del'], $user_id]);
    
    // FIX: Redirect kembali ke user yang sedang diedit menggunakan parameter uid
    $redirect_url = "kpi_setup.php" . ($return_uid ? "?uid=$return_uid" : "");
    header("Location: $redirect_url"); exit;
}

$selected_uid = $_GET['uid'] ?? ($subs[0]['id'] ?? 0);
$jobdesks = [];
if($selected_uid) {
    // Gunakan Prepare Statement untuk keamanan
    $stmt_jobs = $conn->prepare("SELECT * FROM kpi_jobdesk_master WHERE user_id=? ORDER BY id DESC");
    $stmt_jobs->execute([$selected_uid]);
    $jobdesks = $stmt_jobs->fetchAll();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Setup Jobdesk Tim</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="kpi_style.css">
</head>
<body>
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold text-dark"><i class="fas fa-cogs text-secondary me-2"></i> Setup Jobdesk Tim</h3>
        <a href="index.php" class="btn btn-outline-secondary btn-modern rounded-pill"><i class="fas fa-arrow-left me-1"></i> Kembali</a>
    </div>

    <div class="row g-4">
        <div class="col-md-4">
            <div class="kpi-card h-100">
                <div class="card-header-clean bg-white">
                    <span class="text-uppercase small text-muted fw-bold ls-1">Daftar Personil</span>
                </div>
                <div class="p-2">
                    <div class="list-group list-group-flush">
                        <?php foreach($subs as $s): ?>
                            <a href="?uid=<?= $s['id'] ?>" class="list-group-item list-group-item-action user-list-item d-flex justify-content-between align-items-center <?= ($selected_uid==$s['id'])?'active':'' ?>">
                                <div>
                                    <div class="fw-bold"><?= htmlspecialchars($s['name']) ?></div>
                                    <small style="font-size:0.75rem; opacity:0.8;"><?= htmlspecialchars($s['role_name'] ?? 'Staff') ?></small>
                                </div>
                                <i class="fas fa-chevron-right small opacity-50"></i>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-8">
            <?php if($selected_uid): ?>
            
            <div class="kpi-card mb-4">
                <div class="card-body p-4">
                    <form method="POST">
                        <input type="hidden" name="target_user" value="<?= $selected_uid ?>">
                        <h6 class="fw-bold text-primary mb-3"><i class="fas fa-plus-circle me-2"></i> Tambah Jobdesk Baru</h6>
                        <div class="row g-3">
                            <div class="col-md-12">
                                <label class="small text-muted fw-bold">Nama Jobdesk</label>
                                <input type="text" name="task_name" class="form-control" placeholder="Contoh: Cek Server Pagi" required>
                            </div>
                            <div class="col-md-12">
                                <label class="small text-muted fw-bold">Instruksi Detail</label>
                                <textarea name="description" class="form-control" placeholder="Jelaskan apa yang harus dilakukan..." rows="2"></textarea>
                            </div>
                            <div class="col-12 text-end">
                                <button name="add_job" class="btn btn-primary btn-modern shadow-sm">Simpan Jobdesk</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="kpi-card">
                <div class="card-header-clean d-flex justify-content-between align-items-center">
                    <span>Jobdesk Aktif</span>
                    <span class="badge bg-light text-dark border"><?= count($jobdesks) ?> Item</span>
                </div>
                <div class="card-body p-0">
                    <table class="table table-hover mb-0 align-middle">
                        <?php foreach($jobdesks as $j): ?>
                        <tr>
                            <td class="ps-4 py-3">
                                <div class="fw-bold text-dark"><?= htmlspecialchars($j['task_name']) ?></div>
                                <small class="text-muted"><?= htmlspecialchars($j['description']) ?></small>
                            </td>
                            <td class="text-end pe-4">
                                <a href="?del=<?= $j['id'] ?>&uid=<?= $selected_uid ?>" class="btn btn-sm btn-light text-danger border rounded-circle" style="width:32px; height:32px; padding:0; display:inline-flex; align-items:center; justify-content:center;" onclick="return confirm('Hapus jobdesk ini selamanya?')" title="Hapus">
                                    <i class="fas fa-trash-alt"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(empty($jobdesks)): ?>
                            <tr><td colspan="2" class="text-center py-4 text-muted small">Belum ada jobdesk untuk user ini.</td></tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <?php else: ?>
                <div class="alert alert-info border-0 shadow-sm rounded-3 p-4 text-center">
                    <i class="fas fa-user-friends fa-3x mb-3 text-info opacity-50"></i>
                    <h5>Silakan Pilih Personil</h5>
                    <p class="text-muted">Pilih anggota tim di sebelah kiri untuk mengatur jobdesk mereka.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>