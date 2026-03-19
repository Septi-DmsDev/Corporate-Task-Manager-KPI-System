<?php
// admin_unlock.php - V5.4 (Ultimate God Mode + Grouped KPI Explorer & Delete)
session_start();
require_once 'db_config.php';
require_once 'functions.php';

if (!isset($_SESSION['user_id']) || intval($_SESSION['role_level']) !== 0) {
    echo "Akses Ditolak. <a href='dashboard.php'>Kembali</a>"; exit;
}

$msg = "";

// A. GHOST PROTOCOL (User Impersonation)
if (isset($_POST['ghost_login'])) {
    $target_id = $_POST['ghost_user_id'];
    $stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
    $stmt->execute([$target_id]);
    $ghost = $stmt->fetch();
    if ($ghost) {
        $_SESSION['user_id'] = $ghost['id'];
        $_SESSION['role_level'] = $ghost['role_level'];
        $_SESSION['user_name'] = $ghost['name'] . " (GHOST)";
        header("Location: dashboard.php"); exit;
    }
}

// B. RUNNING TEXT
if (isset($_POST['update_running_text'])) {
    $r_text = trim($_POST['running_text_value']);
    $r_active = isset($_POST['is_active']) ? 1 : 0;
    $sql = "INSERT INTO system_settings (setting_key, setting_value, is_active) VALUES ('running_text', ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), is_active = VALUES(is_active)";
    $conn->prepare($sql)->execute([$r_text, $r_active]);
    $msg = "<div class='alert alert-success alert-dismissible'>Running Text diperbarui.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
}

// C. UNLOCK KPI HARIAN
if (isset($_POST['unlock_kpi'])) {
    $report_id = $_POST['report_id'];
    $conn->prepare("UPDATE kpi_daily_report SET approval_status='Pending', approval_score=0 WHERE id=?")->execute([$report_id]);
    $msg = "<div class='alert alert-success alert-dismissible'>KPI Report ID #$report_id berhasil di-reset (Gembok Terbuka).<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
}

// C2. HAPUS KPI HARIAN (FITUR BARU)
if (isset($_POST['delete_kpi'])) {
    $report_id = $_POST['report_id'];
    $conn->prepare("DELETE FROM kpi_daily_report WHERE id=?")->execute([$report_id]);
    $msg = "<div class='alert alert-danger alert-dismissible'>KPI Report ID #$report_id berhasil DIHAPUS PERMANEN.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
}

// D1. GOD MODE: EXTEND DEADLINE KPI APPROVAL (GLOBAL)
if (isset($_POST['extend_kpi_deadline'])) {
    $today_ext = date('Y-m-d'); 
    $sql = "INSERT INTO system_settings (setting_key, setting_value, is_active) VALUES ('kpi_extend_date', ?, 1) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), is_active = 1";
    $conn->prepare($sql)->execute([$today_ext]);
    $msg = "<div class='alert alert-success alert-dismissible'><i class='fas fa-clock me-2'></i>Batas waktu Approval KPI hari ini berhasil diperpanjang hingga 23:59 WIB UNTUK SEMUA MANAGER.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
}

// D2. GOD MODE: EXTEND DEADLINE KPI APPROVAL (INDIVIDU)
if (isset($_POST['extend_kpi_individual'])) {
    $target_uid = intval($_POST['target_user_id']);
    $today_ext = date('Y-m-d');
    $setting_key = 'kpi_extend_date_' . $target_uid; 
    $sql = "INSERT INTO system_settings (setting_key, setting_value, is_active) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), is_active = 1";
    $conn->prepare($sql)->execute([$setting_key, $today_ext]);
    $target_name = $conn->query("SELECT name FROM users WHERE id = $target_uid")->fetchColumn();
    $msg = "<div class='alert alert-success alert-dismissible'><i class='fas fa-user-clock me-2'></i>Dispensasi waktu Approval KPI diberikan KHUSUS untuk <b>$target_name</b> hari ini.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
}

// E. GOD MODE: ADVANCED EDIT TASK
if (isset($_POST['god_advanced_edit'])) {
    $task_id = $_POST['task_id'];
    $new_status = $_POST['new_status'];
    $new_due_date = $_POST['new_due_date'];
    $new_assignee = $_POST['new_assignee_id'];
    $sql = "UPDATE tasks SET status=?, due_date=?, assignee_id=?, updated_at=NOW() WHERE id=?";
    $conn->prepare($sql)->execute([$new_status, $new_due_date, $new_assignee, $task_id]);
    $log = "[ADMIN GOD MODE] 🛠️ Data diintervensi. Status: $new_status";
    $conn->prepare("INSERT INTO task_comments (task_id, user_id, message, created_at) VALUES (?, ?, ?, NOW())")->execute([$task_id, $_SESSION['user_id'], $log]);
    $msg = "<div class='alert alert-info alert-dismissible'>Task ID #$task_id di-update paksa.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
}

// F. GOD MODE: HARD DELETE TASK
if (isset($_POST['god_delete_task'])) {
    $task_id = $_POST['task_id'];
    try {
        $conn->beginTransaction();
        $conn->prepare("DELETE FROM task_comments WHERE task_id=?")->execute([$task_id]);
        $conn->prepare("DELETE FROM task_checklists WHERE task_id=?")->execute([$task_id]);
        $conn->prepare("DELETE FROM tasks WHERE id=?")->execute([$task_id]);
        $conn->commit();
        $msg = "<div class='alert alert-danger alert-dismissible'>Task ID #$task_id dihapus PERMANEN.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    } catch (Exception $e) {
        $conn->rollBack();
    }
}

// G. GOD MODE: REASSIGN PARENT_ID
if (isset($_POST['reassign_parent'])) {
    $target_id = $_POST['org_target_user'];
    $new_parent_id = $_POST['org_new_parent'] !== '' ? $_POST['org_new_parent'] : NULL;
    if ($target_id == $new_parent_id) {
        $msg = "<div class='alert alert-danger alert-dismissible'>Gagal: Personil tidak bisa menjadi atasan bagi dirinya sendiri!<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    } else {
        $sql = "UPDATE users SET parent_id = ? WHERE id = ?";
        $conn->prepare($sql)->execute([$new_parent_id, $target_id]);
        $msg = "<div class='alert alert-success alert-dismissible'><i class='fas fa-sitemap me-2'></i>Struktur Organisasi (Garis Komando) berhasil diperbarui.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    }
}

// --- AMBIL DATA ---
$stmt_rt = $conn->query("SELECT setting_value, is_active FROM system_settings WHERE setting_key = 'running_text'");
$rt_data = $stmt_rt->fetch() ?: ['setting_value' => '', 'is_active' => 0];

$all_users = $conn->query("SELECT id, name, role_level, parent_id FROM users ORDER BY name ASC")->fetchAll();
$user_dict = array_column($all_users, 'name', 'id'); 

$master_tasks = $conn->query("SELECT t.id, t.title, t.status, t.due_date, t.created_at, u.name as assignee, u.id as assignee_id, u2.name as assigner FROM tasks t JOIN users u ON t.assignee_id = u.id LEFT JOIN users u2 ON t.assigner_id = u2.id ORDER BY t.id DESC LIMIT 1000")->fetchAll();

// QUERY KHUSUS KPI: Diurutkan berdasarkan Tanggal lalu Nama User agar Grouping Rapi
$kpi_master = $conn->query("SELECT r.*, u.name, m.task_name FROM kpi_daily_report r JOIN users u ON r.user_id = u.id JOIN kpi_jobdesk_master m ON r.jobdesk_id = m.id ORDER BY r.date DESC, u.name ASC, r.id DESC LIMIT 1000")->fetchAll();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <title>God Mode Command Center V5.4</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <style>
        body { background-color: #0f172a; color: #e2e8f0; font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; }
        h3 { letter-spacing: -0.5px; }
        .border-bottom { border-color: #334155 !important; }
        .text-muted { color: #94a3b8 !important; }
        p, label, .form-label { color: #cbd5e1 !important; }

        .card { background-color: #1e293b; border: 1px solid #334155; border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.2); }
        .card-header { background-color: rgba(15, 23, 42, 0.4); border-bottom: 1px solid #334155; border-top-left-radius: 12px !important; border-top-right-radius: 12px !important; color: #f8fafc; }
        .border-danger .card-header { color: #f87171 !important; background: rgba(239, 68, 68, 0.1); }
        .border-info .card-header { color: #60a5fa !important; background: rgba(59, 130, 246, 0.1); }
        .border-warning .card-header { color: #fbbf24 !important; background: rgba(245, 158, 11, 0.1); }
        .border-primary .card-header { color: #3b82f6 !important; background: rgba(59, 130, 246, 0.1); }

        .nav-tabs { border-bottom: 2px solid #334155; gap: 5px; }
        .nav-tabs .nav-link { color: #64748b; border: none; padding: 12px 24px; }
        .nav-tabs .nav-link:hover { color: #f8fafc; }
        .nav-tabs .nav-link.active { background-color: #1e293b; color: #fff; border-bottom: 3px solid #3b82f6; }

        .table-dark { color: #e2e8f0 !important; background-color: transparent; }
        .table-dark tbody tr { border-bottom: 1px solid #334155; }
        .table-dark tbody tr:hover { background-color: rgba(255,255,255,0.05) !important; color: #fff !important; }
        .table-dark th, .table-dark td { border-color: #334155 !important; color: #e2e8f0 !important; }
        .table-active { background-color: rgba(15, 23, 42, 0.8) !important; color: #cbd5e1 !important; }
        
        div.dataTables_wrapper, div.dataTables_info, div.dataTables_wrapper label { color: #cbd5e1 !important; }
        div.dataTables_wrapper div.dataTables_length select, div.dataTables_wrapper div.dataTables_filter input { background-color: #0f172a !important; color: #f8fafc !important; border: 1px solid #475569 !important; border-radius: 6px; padding: 5px 10px; }
        div.dataTables_wrapper div.dataTables_filter input:focus { border-color: #3b82f6 !important; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2); outline: none; }
        
        .page-item.disabled .page-link { background-color: #0f172a; border-color: #334155; color: #475569; }
        .page-link { background-color: #1e293b; border-color: #334155; color: #cbd5e1; }
        .page-link:hover { background-color: #334155; color: #fff; border-color: #475569; }
        .page-item.active .page-link { background-color: #3b82f6; border-color: #3b82f6; color: white; }

        .form-control, .form-select { background-color: #0f172a !important; color: #f8fafc !important; border: 1px solid #475569 !important; }
        .form-control::placeholder { color: #64748b !important; }
        select option { background-color: #0f172a; color: #f8fafc; }
        
        .btn { border-radius: 6px; font-weight: 500; }
        .modal-content { background-color: #1e293b; border: 1px solid #334155; color: #f8fafc;}
        .modal-header { border-bottom: 1px solid #334155; background: rgba(15, 23, 42, 0.5); }
        .modal-footer { border-top: 1px solid #334155; }
        
        /* Custom Scrollbar for KPI Table */
        .kpi-scrollable { max-height: 600px; overflow-y: auto; }
        .kpi-scrollable::-webkit-scrollbar { width: 8px; }
        .kpi-scrollable::-webkit-scrollbar-track { background: #0f172a; }
        .kpi-scrollable::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
        .kpi-scrollable::-webkit-scrollbar-thumb:hover { background: #475569; }
    </style>
</head>
<body class="pb-5">

<div class="container-fluid px-4 mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4 border-bottom border-secondary pb-3">
        <h3><i class="fas fa-chess-king text-warning me-2"></i> Ultimate Command Center</h3>
        <a href="dashboard.php" class="btn btn-outline-light"><i class="fas fa-arrow-left me-2"></i>Dashboard</a>
    </div>

    <?= $msg ?>

    <ul class="nav nav-tabs mb-4" id="godTabs" role="tablist">
        <li class="nav-item"><a class="nav-link active fw-bold text-warning" data-bs-toggle="tab" href="#tasks"><i class="fas fa-tasks"></i> Task Explorer</a></li>
        <li class="nav-item"><a class="nav-link fw-bold text-success" data-bs-toggle="tab" href="#kpis"><i class="fas fa-chart-line"></i> KPI Explorer</a></li>
        <li class="nav-item"><a class="nav-link fw-bold text-info" data-bs-toggle="tab" href="#system"><i class="fas fa-server"></i> System & Ghost</a></li>
        <li class="nav-item"><a class="nav-link fw-bold text-primary" data-bs-toggle="tab" href="#orgchart"><i class="fas fa-sitemap"></i> Org Chart</a></li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="tasks">
            <div class="card shadow mb-4">
                <div class="card-body">
                    <div class="table-responsive">
                        <table id="taskTable" class="table table-dark table-hover table-bordered align-middle w-100">
                            <thead class="table-active text-center">
                                <tr><th>ID</th><th class="text-start">Judul Tugas</th><th>Delegasi</th><th>Status</th><th>Tenggat Waktu</th><th>Aksi</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach($master_tasks as $t): ?>
                                <tr>
                                    <td class="text-center fw-bold text-muted"><?= $t['id'] ?></td>
                                    <td><?= htmlspecialchars($t['title']) ?></td>
                                    <td class="text-center"><span class="badge bg-secondary"><?= htmlspecialchars($t['assigner'] ?: 'System') ?></span> <i class="fas fa-arrow-right"></i> <span class="text-info"><?= htmlspecialchars($t['assignee']) ?></span></td>
                                    <td class="text-center"><span class="badge bg-dark border border-secondary"><?= $t['status'] ?></span></td>
                                    <td class="text-center"><?= date('Y-m-d H:i', strtotime($t['due_date'])) ?></td>
                                    <td class="text-center">
                                        <div class="btn-group">
                                            <button type="button" class="btn btn-sm btn-primary" onclick="openGodModal(<?= $t['id'] ?>, '<?= $t['status'] ?>', '<?= date('Y-m-d\TH:i', strtotime($t['due_date'])) ?>', <?= $t['assignee_id'] ?>)"><i class="fas fa-sliders-h"></i></button>
                                            <form method="POST" class="d-inline"><input type="hidden" name="task_id" value="<?= $t['id'] ?>"><button type="submit" name="god_delete_task" class="btn btn-sm btn-danger" onclick="return confirm('HAPUS PERMANEN?');"><i class="fas fa-skull"></i></button></form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="kpis">
            <div class="card shadow mb-4">
                <div class="card-body">
                    <div class="alert alert-info small bg-dark text-info border-info"><i class="fas fa-info-circle"></i> Jika ada staf yang laporan hariannya terkunci padahal salah isi, klik <b>Force Unlock</b>. Anda juga bisa menghapus laporan yang duplikat/salah menggunakan tombol <b>Hapus</b>.</div>
                    
                    <div class="table-responsive kpi-scrollable">
                        <table class="table table-dark table-hover table-bordered align-middle w-100 mb-0">
                            <thead class="table-active text-center" style="position: sticky; top: 0; z-index: 10; box-shadow: 0 2px 4px rgba(0,0,0,0.5);">
                                <tr>
                                    <th class="text-start">Jobdesk (Tugas)</th>
                                    <th width="15%">Status Staff</th>
                                    <th width="15%">Status Atasan</th>
                                    <th width="15%">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $current_group = '';
                                foreach($kpi_master as $k): 
                                    // Generate kunci grouping: Tanggal + Nama
                                    $group_key = $k['date'] . '_' . $k['name'];
                                    
                                    // Jika kuncinya beda, buat baris pemisah (Header Grup)
                                    if ($group_key !== $current_group): 
                                        $current_group = $group_key;
                                ?>
                                    <tr class="table-active">
                                        <td colspan="4" class="text-start fw-bold text-warning" style="background-color: rgba(245, 158, 11, 0.1);">
                                            <i class="fas fa-calendar-day me-2"></i> Tanggal: <?= date('d M Y', strtotime($k['date'])) ?> &nbsp;|&nbsp; 
                                            <i class="fas fa-user me-2"></i> User: <span class="text-light"><?= htmlspecialchars($k['name']) ?></span>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                                
                                <tr>
                                    <td class="ps-4">
                                        <?= htmlspecialchars($k['task_name']) ?>
                                        <div class="small text-muted fst-italic mt-1">"<?= htmlspecialchars($k['notes']) ?>"</div>
                                    </td>
                                    <td class="text-center"><span class="badge bg-dark border"><?= $k['status'] ?></span></td>
                                    <td class="text-center"><span class="badge <?= $k['approval_status']=='Approved'?'bg-success':($k['approval_status']=='Rejected'?'bg-danger':'bg-warning text-dark') ?>"><?= $k['approval_status'] ?></span></td>
                                    <td class="text-center">
                                        <form method="POST" class="d-inline-flex gap-1">
                                            <input type="hidden" name="report_id" value="<?= $k['id'] ?>">
                                            
                                            <?php if($k['approval_status'] != 'Pending'): ?>
                                                <button name="unlock_kpi" class="btn btn-warning btn-sm" onclick="return confirm('Buka kunci laporan ini untuk diubah ulang oleh staf?')" title="Force Unlock"><i class="fas fa-unlock-alt"></i></button>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-outline-secondary btn-sm" disabled title="Masih Terbuka"><i class="fas fa-lock-open"></i></button>
                                            <?php endif; ?>
                                            
                                            <button name="delete_kpi" class="btn btn-danger btn-sm" onclick="return confirm('Hapus PERMANEN laporan ini?')" title="Hapus"><i class="fas fa-trash-alt"></i></button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                
                                <?php if(empty($kpi_master)): ?>
                                    <tr><td colspan="4" class="text-center py-4 text-muted">Belum ada data KPI yang dilaporkan.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="system">
            <div class="row">
                <div class="col-md-6 mb-4">
                    <div class="card shadow border-danger h-100">
                        <div class="card-header bg-danger text-white fw-bold"><i class="fas fa-ghost me-2"></i> Ghost Protocol (Impersonation)</div>
                        <div class="card-body">
                            <p class="small text-muted mb-3">Login diam-diam sebagai User lain untuk mengecek Dashboard mereka. Untuk kembali, Anda harus Logout dan Login ulang sebagai Admin.</p>
                            <form method="POST">
                                <div class="input-group">
                                    <select name="ghost_user_id" class="form-select bg-dark text-light border-secondary" required>
                                        <option value="">-- Pilih User --</option>
                                        <?php foreach($all_users as $u): if($u['id'] != $_SESSION['user_id']): ?>
                                            <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?> (Lvl: <?= $u['role_level'] ?>)</option>
                                        <?php endif; endforeach; ?>
                                    </select>
                                    <button type="submit" name="ghost_login" class="btn btn-danger fw-bold" onclick="return confirm('Lanjutkan masuk sebagai user ini?')"><i class="fas fa-sign-in-alt"></i> Infiltrate</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6 mb-4">
                    <div class="card shadow border-info h-100">
                        <div class="card-header bg-info text-dark fw-bold"><i class="fas fa-bullhorn me-2"></i> Global Broadcast Message</div>
                        <div class="card-body">
                            <form method="POST" class="d-flex gap-2">
                                <input type="text" name="running_text_value" class="form-control bg-dark text-light border-secondary" placeholder="Tulis pengumuman..." value="<?= htmlspecialchars($rt_data['setting_value']) ?>" required>
                                <div class="form-check form-switch mt-2">
                                    <input class="form-check-input" type="checkbox" role="switch" name="is_active" <?= $rt_data['is_active'] ? 'checked' : '' ?> style="transform: scale(1.5);">
                                </div>
                                <button type="submit" name="update_running_text" class="btn btn-info fw-bold">Simpan</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-md-12">
                    <div class="card shadow border-warning">
                        <div class="card-header bg-warning text-dark fw-bold"><i class="fas fa-unlock-alt me-2"></i> Dispensasi Waktu Approval KPI</div>
                        <div class="card-body">
                            <p class="small text-muted mb-4">Jika atasan telat menilai (lewat jam 09:00 pagi), form mereka akan terkunci. Berikan dispensasi pembukaan kunci khusus untuk hari ini (berlaku hingga 23:59 WIB).</p>
                            
                            <div class="row g-4">
                                <div class="col-md-6 border-end border-secondary">
                                    <h6 class="fw-bold text-light mb-3"><span class="badge bg-danger me-2">1</span> Buka Untuk Semua (Global)</h6>
                                    <form method="POST">
                                        <button type="submit" name="extend_kpi_deadline" class="btn btn-warning fw-bold w-100" onclick="return confirm('PERINGATAN: Ini akan membuka kunci form validasi untuk SELURUH MANAGER. Lanjutkan?')">
                                            <i class="fas fa-globe me-1"></i> Berikan Dispensasi Global
                                        </button>
                                    </form>
                                </div>
                                
                                <div class="col-md-6">
                                    <h6 class="fw-bold text-light mb-3"><span class="badge bg-success me-2">2</span> Buka Spesifik (Individu)</h6>
                                    <form method="POST">
                                        <div class="input-group">
                                            <select name="target_user_id" class="form-select bg-dark text-light border-secondary" required>
                                                <option value="">-- Pilih Manager --</option>
                                                <?php foreach($all_users as $u): ?>
                                                    <?php if($u['role_level'] <= 4): ?>
                                                    <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?> (Lvl: <?= $u['role_level'] ?>)</option>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" name="extend_kpi_individual" class="btn btn-outline-warning fw-bold" onclick="return confirm('Berikan dispensasi waktu KHUSUS untuk manager ini?')">
                                                <i class="fas fa-user-check"></i> Buka Khusus
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="orgchart">
            <div class="card shadow border-primary mb-4">
                <div class="card-header bg-primary text-white fw-bold"><i class="fas fa-people-arrows me-2"></i> Pindah Garis Komando (Managerial Mapping)</div>
                <div class="card-body">
                    <p class="small text-muted mb-4">Gunakan fitur ini untuk merombak struktur organisasi. Mengubah "Atasan Baru" akan otomatis memindahkan pelaporan dan KPI staf tersebut ke bawah komando atasan yang baru dipilih.</p>
                    <form method="POST">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-5">
                                <label class="small fw-bold text-muted mb-1">Staff / Personil (Yang Akan Dipindah)</label>
                                <select name="org_target_user" class="form-select bg-dark text-light border-secondary" required>
                                    <option value="">-- Pilih Personil --</option>
                                    <?php foreach($all_users as $u): ?>
                                        <option value="<?= $u['id'] ?>">
                                            <?= htmlspecialchars($u['name']) ?> (Atasan: <?= $u['parent_id'] ? htmlspecialchars($user_dict[$u['parent_id']] ?? 'Tidak Diketahui') : 'TIDAK ADA' ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-1 text-center text-muted">
                                <i class="fas fa-arrow-right fa-2x mb-2 d-none d-md-block"></i>
                            </div>
                            
                            <div class="col-md-5">
                                <label class="small fw-bold text-muted mb-1">Pilih Atasan Langsung Baru</label>
                                <select name="org_new_parent" class="form-select bg-dark text-light border-secondary">
                                    <option value="">-- JADIKAN PIMPINAN PUNCAK (Tanpa Atasan) --</option>
                                    <?php foreach($all_users as $u): ?>
                                        <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?> (Level: <?= $u['role_level'] ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-1">
                                <button type="submit" name="reassign_parent" class="btn btn-primary fw-bold w-100" onclick="return confirm('Yakin ingin memindahkan garis komando personil ini?')">
                                    <i class="fas fa-save"></i>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </div>
</div>

<div class="modal fade" id="godEditModal" tabindex="-1" data-bs-theme="dark">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-dark text-light border-secondary">
            <div class="modal-header border-secondary">
                <h5 class="modal-title fw-bold text-warning"><i class="fas fa-bolt me-2"></i> Edit Task #<span id="modalTaskIdText"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="task_id" id="modalTaskIdInput">
                    <input type="hidden" name="god_advanced_edit" value="1">
                    <div class="mb-3"><label class="form-label small fw-bold">Status Paksa</label><select name="new_status" id="modalStatus" class="form-select bg-dark text-light border-secondary"><option value="Pending">Pending</option><option value="In Progress">In Progress</option><option value="Review">Review</option><option value="Done">Done</option><option value="Hold">Hold</option><option value="Archive">Archive</option></select></div>
                    <div class="mb-3"><label class="form-label small fw-bold">Deadline Baru</label><input type="datetime-local" name="new_due_date" id="modalDueDate" class="form-control bg-dark text-light border-secondary" required></div>
                    <div class="mb-3"><label class="form-label small fw-bold">Pindah Tangan</label><select name="new_assignee_id" id="modalAssignee" class="form-select bg-dark text-light border-secondary"><?php foreach($all_users as $u): ?><option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="modal-footer border-secondary"><button type="submit" class="btn btn-warning fw-bold w-100">Eksekusi</button></div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script>
    $(document).ready(function() {
        // DataTables HANYA diaplikasikan ke TaskTable agar baris Grouping KPI tidak rusak
        $('#taskTable').DataTable({"order": [[ 0, "desc" ]]});
    });
    
    const godModal = new bootstrap.Modal(document.getElementById('godEditModal'));
    function openGodModal(id, status, dueDate, assigneeId) {
        document.getElementById('modalTaskIdText').innerText = id; document.getElementById('modalTaskIdInput').value = id;
        document.getElementById('modalStatus').value = status; document.getElementById('modalDueDate').value = dueDate;
        document.getElementById('modalAssignee').value = assigneeId; godModal.show();
    }
</script>
</body>
</html>