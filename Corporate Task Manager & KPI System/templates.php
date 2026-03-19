<?php
// templates.php - V3.6 (UX Improvements: Real Name & Autofocus)
date_default_timezone_set('Asia/Jakarta');
session_start();
require_once 'db_config.php';
require_once 'functions.php';

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role_level'] > 3) { header("Location: dashboard.php"); exit; }

$user_id = $_SESSION['user_id'];
$role_level = $_SESSION['role_level'];
$user_name = $_SESSION['user_name']; // Ambil nama user dari session

// 1. Data Delegasi (Atasan)
$stmt_parent = $conn->prepare("SELECT u.parent_id, p.name as parent_name FROM users u LEFT JOIN users p ON u.parent_id = p.id WHERE u.id = ?");
$stmt_parent->execute([$user_id]);
$my_parent = $stmt_parent->fetch();

// 2. Data Penerima (Strict Hierarchy)
$assignable_users = get_direct_subordinates($conn, $user_id);
array_unshift($assignable_users, ['id' => $user_id, 'name' => $user_name . ' (Saya)', 'role' => 'Me']);

// Variable View
$view_mode = isset($_GET['view']) ? $_GET['view'] : 'mine';
$edit_mode = false;
$edit_data = null;
$msg = '';

// --- HANDLE POST ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $title = trim($_POST['title']);
    $desc = trim($_POST['description']);
    $assignee = $_POST['assignee_id'];
    $assigner = $_POST['assigner_id']; // Validasi delegasi
    $allowed_assigner = [$user_id];
    if (!empty($my_parent['parent_id'])) $allowed_assigner[] = $my_parent['parent_id'];
    if (!in_array($assigner, $allowed_assigner)) $assigner = $user_id;

    $prio = $_POST['priority'];
    $freq = $_POST['frequency'];
    $dow = ($freq == 'weekly') ? $_POST['day_of_week'] : NULL;
    $dom = ($freq == 'monthly') ? $_POST['day_of_month'] : NULL;
    $due_time = $_POST['due_time']; 
    $checklists = $_POST['checklists'] ?? [];

    try {
        $conn->beginTransaction();
        if (isset($_POST['update_template_id'])) {
            $tid = $_POST['update_template_id'];
            $sql = "UPDATE task_templates SET title=?, description=?, assigner_id=?, assignee_id=?, priority=?, frequency=?, day_of_week=?, day_of_month=?, due_time=? WHERE id=?";
            $conn->prepare($sql)->execute([$title, $desc, $assigner, $assignee, $prio, $freq, $dow, $dom, $due_time, $tid]);
            $conn->prepare("DELETE FROM task_template_items WHERE template_id=?")->execute([$tid]);
            $msg_text = "Template diperbarui!";
        } else {
            $sql = "INSERT INTO task_templates (title, description, assigner_id, assignee_id, priority, frequency, day_of_week, day_of_month, due_time) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $conn->prepare($sql)->execute([$title, $desc, $assigner, $assignee, $prio, $freq, $dow, $dom, $due_time]);
            $tid = $conn->lastInsertId();
            $msg_text = "Template baru dibuat!";
        }
        if (!empty($checklists)) {
            $stmt_chk = $conn->prepare("INSERT INTO task_template_items (template_id, item) VALUES (?, ?)");
            foreach ($checklists as $item) { if (!empty(trim($item))) $stmt_chk->execute([$tid, trim($item)]); }
        }
        $conn->commit();
        $msg = "<div class='alert alert-success'>$msg_text</div>";
        if(isset($_POST['update_template_id'])) { header("Location: templates.php?view=$view_mode"); exit; }
    } catch (Exception $e) {
        $conn->rollBack();
        $msg = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
    }
}

// --- HANDLE DELETE / GENERATE ---
if (isset($_GET['delete'])) {
    $conn->prepare("DELETE FROM task_template_items WHERE template_id=?")->execute([$_GET['delete']]);
    $conn->prepare("DELETE FROM task_templates WHERE id=?")->execute([$_GET['delete']]);
    header("Location: templates.php?view=$view_mode"); exit;
}
if (isset($_GET['generate'])) { 
    $tid = $_GET['generate'];
    $stmt = $conn->prepare("SELECT * FROM task_templates WHERE id = ?");
    $stmt->execute([$tid]);
    $tpl = $stmt->fetch();
    if ($tpl) {
        // --- START FIX: SMART DEADLINE CALCULATOR ---
        $now = time();
        $due_time = $tpl['due_time'];
        $target_date = date('Y-m-d'); // Default: hari ini

        // 1. Kalkulasi Tanggal Sesuai Frekuensi
        if ($tpl['frequency'] == 'weekly') {
            $target_dow = $tpl['day_of_week']; 
            $current_dow = date('N');
            if ($current_dow != $target_dow) {
                // Cari hari spesifik terdekat ke depan
                $days_map = [1=>'Monday', 2=>'Tuesday', 3=>'Wednesday', 4=>'Thursday', 5=>'Friday', 6=>'Saturday', 7=>'Sunday'];
                $target_date = date('Y-m-d', strtotime("next " . $days_map[$target_dow]));
            }
        } elseif ($tpl['frequency'] == 'monthly') {
            $target_dom = $tpl['day_of_month']; 
            $current_dom = date('j');
            if ($current_dom < $target_dom) {
                // Tanggal belum lewat di bulan ini
                $target_date = date('Y-m-d', mktime(0, 0, 0, date('m'), $target_dom, date('Y')));
            } elseif ($current_dom > $target_dom) {
                // Tanggal sudah lewat, lempar ke bulan depan
                $target_date = date('Y-m-d', mktime(0, 0, 0, date('m')+1, $target_dom, date('Y')));
            }
        }

        // 2. Mencegah Time-Travel (Anti Instant-Late)
        // Jika deadline sudah lewat dari jam sekarang, dorong ke siklus jadwal berikutnya
        $due_date_str = $target_date . ' ' . $due_time;
        if (strtotime($due_date_str) <= $now) {
            if ($tpl['frequency'] == 'daily') {
                $target_date = date('Y-m-d', strtotime('+1 day')); // Besok
            } elseif ($tpl['frequency'] == 'weekly') {
                $target_date = date('Y-m-d', strtotime('+1 week', strtotime($target_date))); // Minggu depan
            } elseif ($tpl['frequency'] == 'monthly') {
                $target_date = date('Y-m-d', mktime(0, 0, 0, date('m', strtotime($target_date))+1, $tpl['day_of_month'], date('Y', strtotime($target_date)))); // Bulan depan
            }
            $due_date_str = $target_date . ' ' . $due_time;
        }
        
        try {
            $conn->beginTransaction();
            $sql_ins = "INSERT INTO tasks (task_template_id, title, description, assigner_id, assignee_id, priority, status, due_date, created_at) VALUES (?, ?, ?, ?, ?, ?, 'Pending', ?, NOW())";
            $conn->prepare($sql_ins)->execute([$tpl['id'], $tpl['title'], $tpl['description'], $tpl['assigner_id'], $tpl['assignee_id'], $tpl['priority'], $due_date_str]);
            $new_task_id = $conn->lastInsertId();
            $tpl_items = $conn->query("SELECT item FROM task_template_items WHERE template_id=$tid")->fetchAll(PDO::FETCH_COLUMN);
            if ($tpl_items) {
                $chk_ins = $conn->prepare("INSERT INTO task_checklists (task_id, item) VALUES (?, ?)");
                foreach ($tpl_items as $itm) { $chk_ins->execute([$new_task_id, $itm]); }
            }
            create_notification($conn, $tpl['assignee_id'], "Tugas Rutin Manual: " . $tpl['title'], "task_detail.php?id=$new_task_id");
            $conn->commit();
            $msg = "<div class='alert alert-success'>Tugas berhasil di-generate manual!</div>";
        } catch (Exception $e) { $conn->rollBack(); $msg = "<div class='alert alert-danger'>Gagal: " . $e->getMessage() . "</div>"; }
    }
}

// FETCH EDIT
if (isset($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM task_templates WHERE id=?");
    $stmt->execute([$edit_id]);
    $edit_data = $stmt->fetch();
    if($edit_data) { $edit_mode = true; $edit_items = $conn->query("SELECT item FROM task_template_items WHERE template_id=$edit_id")->fetchAll(PDO::FETCH_COLUMN); }
}

// --- LIST FILTER ---
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 5; 
$offset = ($page - 1) * $limit;
$search = isset($_GET['q']) ? trim($_GET['q']) : '';

$team_ids_array = array_column($assignable_users, 'id');
$team_ids_str = !empty($team_ids_array) ? implode(',', $team_ids_array) : '0';

$where = " WHERE 1=1 ";
if ($view_mode == 'team') {
    $where .= " AND (t.assignee_id IN ($team_ids_str) OR t.assigner_id IN ($team_ids_str)) ";
} else {
    $where .= " AND (t.assignee_id = $user_id OR t.assigner_id = $user_id) ";
}
if ($search) $where .= " AND (t.title LIKE :q OR u_to.name LIKE :q) ";

$sql_count = "SELECT COUNT(*) FROM task_templates t JOIN users u_to ON t.assignee_id = u_to.id $where";
$stmt_c = $conn->prepare($sql_count);
if ($search) $stmt_c->bindValue(':q', "%$search%");
$stmt_c->execute();
$total_rows = $stmt_c->fetchColumn();
$total_pages = ceil($total_rows / $limit);

$sql = "SELECT t.*, u_to.name as to_name, u_from.name as from_name, (SELECT COUNT(*) FROM task_template_items WHERE template_id = t.id) as total_items
        FROM task_templates t JOIN users u_to ON t.assignee_id = u_to.id LEFT JOIN users u_from ON t.assigner_id = u_from.id 
        $where ORDER BY t.created_at DESC LIMIT $limit OFFSET $offset";
$stmt = $conn->prepare($sql);
if ($search) $stmt->bindValue(':q', "%$search%");
$stmt->execute();
$templates = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Master Rutinitas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-light">

<div class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div><h3 class="fw-bold"><i class="fas fa-sync text-warning me-2"></i>Master Rutinitas</h3><p class="text-muted small mb-0">Kelola jadwal otomatisasi tugas.</p></div>
        <a href="dashboard.php" class="btn btn-outline-secondary">Kembali</a>
    </div>

    <?= $msg ?>

    <div class="row">
        <div class="col-lg-4 mb-4">
            <div class="card shadow-sm border-top border-3 border-primary">
                <div class="card-header bg-white fw-bold d-flex justify-content-between">
                    <span><?= $edit_mode ? 'Edit Template' : 'Buat Baru' ?></span>
                    <?php if($edit_mode): ?><a href="templates.php" class="btn btn-sm btn-light text-danger">Batal</a><?php endif; ?>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?php if($edit_mode): ?><input type="hidden" name="update_template_id" value="<?= $edit_data['id'] ?>"><?php endif; ?>
                        
                        <div class="mb-2"><label class="small fw-bold">Judul Tugas</label><input type="text" name="title" class="form-control" required value="<?= $edit_mode ? htmlspecialchars($edit_data['title']) : '' ?>" placeholder="Contoh: Audit Bulanan"></div>
                        <div class="mb-2"><label class="small fw-bold">Deskripsi</label><textarea name="description" class="form-control form-control-sm" rows="2"><?= $edit_mode ? htmlspecialchars($edit_data['description']) : '' ?></textarea></div>
                        
                        <div class="row g-2 mb-2">
                            <div class="col-12"><label class="small fw-bold">Pemberi Tugas</label>
                                <select name="assigner_id" class="form-select form-select-sm bg-light">
                                    <option value="<?= $user_id ?>" <?= ($edit_mode && $edit_data['assigner_id']==$user_id)?'selected':'' ?>>
                                        <?= htmlspecialchars($user_name) ?> (Saya)
                                    </option>
                                    <?php if(!empty($my_parent['parent_id'])): ?>
                                        <option value="<?= $my_parent['parent_id'] ?>" <?= ($edit_mode && $edit_data['assigner_id']==$my_parent['parent_id'])?'selected':'' ?>>Atasan Saya (<?= htmlspecialchars($my_parent['parent_name']) ?>)</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="col-12"><label class="small fw-bold">Penerima</label>
                                <select name="assignee_id" class="form-select" required>
                                    <option value="">-- Pilih --</option>
                                    <?php foreach($assignable_users as $u): ?>
                                        <option value="<?= $u['id'] ?>" <?= ($edit_mode && $edit_data['assignee_id']==$u['id']) ? 'selected' : '' ?>><?= htmlspecialchars($u['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="mb-2"><label class="small fw-bold">Prioritas</label><select name="priority" class="form-select"><?php $p = $edit_mode ? $edit_data['priority'] : 'Medium'; ?><option value="Medium" <?= $p=='Medium'?'selected':'' ?>>Medium</option><option value="High" <?= $p=='High'?'selected':'' ?>>High</option><option value="Low" <?= $p=='Low'?'selected':'' ?>>Low</option></select></div>

                        <div class="p-2 bg-light border rounded mb-2">
                            <label class="small fw-bold text-primary">Jadwal & Deadline</label>
                            
                            <div class="mb-2">
                                <label class="small text-muted">Frekuensi:</label>
                                <select name="frequency" id="freqSelect" class="form-select form-select-sm" onchange="toggleInputs()" required>
                                    <?php $f = $edit_mode ? $edit_data['frequency'] : 'daily'; ?>
                                    <option value="daily" <?= $f=='daily'?'selected':'' ?>>Harian (Setiap Hari)</option>
                                    <option value="weekly" <?= $f=='weekly'?'selected':'' ?>>Mingguan (Hari Tertentu)</option>
                                    <option value="monthly" <?= $f=='monthly'?'selected':'' ?>>Bulanan (Tanggal Tertentu)</option>
                                </select>
                            </div>

                            <div class="mb-2 <?= ($f!='weekly')?'d-none':'' ?>" id="weeklyInput">
                                <label class="small text-muted">Pilih Hari:</label>
                                <select name="day_of_week" class="form-select form-select-sm">
                                    <?php $dw = $edit_mode ? $edit_data['day_of_week'] : 1; ?>
                                    <option value="1" <?= $dw==1?'selected':'' ?>>Senin</option>
                                    <option value="2" <?= $dw==2?'selected':'' ?>>Selasa</option>
                                    <option value="3" <?= $dw==3?'selected':'' ?>>Rabu</option>
                                    <option value="4" <?= $dw==4?'selected':'' ?>>Kamis</option>
                                    <option value="5" <?= $dw==5?'selected':'' ?>>Jumat</option>
                                    <option value="6" <?= $dw==6?'selected':'' ?>>Sabtu</option>
                                    <option value="7" <?= $dw==7?'selected':'' ?>>Minggu</option>
                                </select>
                            </div>

                            <div class="mb-2 <?= ($f!='monthly')?'d-none':'' ?>" id="monthlyInput">
                                <label class="small text-muted">Tanggal (1-31):</label>
                                <input type="number" name="day_of_month" class="form-control form-control-sm" min="1" max="31" placeholder="Contoh: 25" value="<?= $edit_mode ? $edit_data['day_of_month'] : '' ?>">
                                <div class="form-text" style="font-size:0.6rem">Tugas akan muncul setiap tanggal ini.</div>
                            </div>
                            
                            <div class="mb-2">
                                <label class="small text-muted">Jam Deadline:</label>
                                <input type="time" name="due_time" class="form-control form-control-sm" value="<?= $edit_mode ? date('H:i', strtotime($edit_data['due_time'])) : '17:00' ?>" required>
                            </div>
                        </div>

                        <div class="mb-2">
                            <label class="small fw-bold">Checklist</label>
                            <div id="tpl-checklist-container">
                                <?php if($edit_mode && !empty($edit_items)): ?><?php foreach($edit_items as $item): ?><div class="input-group mb-1"><input type="text" name="checklists[]" class="form-control form-control-sm" value="<?= htmlspecialchars($item) ?>"><button type="button" class="btn btn-outline-danger btn-sm" onclick="this.parentElement.remove()">x</button></div><?php endforeach; ?><?php endif; ?>
                            </div>
                            <button type="button" class="btn btn-sm btn-secondary w-100 mt-1" onclick="addChecklist()"><i class="fas fa-plus"></i> Item</button>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 fw-bold"><?= $edit_mode ? 'Simpan' : 'Buat Template' ?></button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white pt-3 px-3 pb-0 border-bottom-0 d-flex justify-content-between">
                    <ul class="nav nav-tabs card-header-tabs">
                        <li class="nav-item"><a class="nav-link <?= $view_mode=='mine'?'active fw-bold':'' ?>" href="?view=mine">Pribadi</a></li>
                        <li class="nav-item"><a class="nav-link <?= $view_mode=='team'?'active fw-bold':'' ?>" href="?view=team">Tim Saya</a></li>
                    </ul>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small text-muted"><tr><th class="ps-3">Jadwal</th><th>Template</th><th>Target</th><th class="text-center">Aksi</th></tr></thead>
                            <tbody>
                                <?php if(count($templates) > 0): foreach($templates as $t): ?>
                                <tr>
                                    <td class="ps-3 small"><div class="fw-bold"><?= strtoupper($t['frequency']) ?></div><span class="text-muted"><?= date('H:i', strtotime($t['due_time'])) ?></span></td>
                                    <td>
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($t['title']) ?></div>
                                        <small class="text-primary"><?= $t['total_items'] ?> items checklist</small>
                                        <?php if($t['assigner_id'] != $user_id && !empty($my_parent['parent_id']) && $t['assigner_id'] == $my_parent['parent_id']): ?><div class="mt-1"><span class="badge bg-warning text-dark" style="font-size:0.6rem">Delegasi: <?= htmlspecialchars($my_parent['parent_name']) ?></span></div><?php endif; ?>
                                    </td>
                                    <td class="small"><div><i class="fas fa-arrow-right text-muted"></i> <?= htmlspecialchars($t['to_name']) ?></div></td>
                                    <td class="text-center"><div class="btn-group"><a href="?view=<?= $view_mode ?>&generate=<?= $t['id'] ?>" class="btn btn-sm btn-success"><i class="fas fa-play"></i></a><a href="?view=<?= $view_mode ?>&edit=<?= $t['id'] ?>" class="btn btn-sm btn-outline-warning"><i class="fas fa-edit"></i></a><a href="?view=<?= $view_mode ?>&delete=<?= $t['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus?')"><i class="fas fa-trash"></i></a></div></td>
                                </tr>
                                <?php endforeach; else: ?><tr><td colspan="4" class="text-center py-4 text-muted">Belum ada template.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="p-3"><?= get_pagination_links($page, $total_pages, "?view=$view_mode&q=$search") ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function toggleInputs() {
    const val = document.getElementById('freqSelect').value;
    const weeklyDiv = document.getElementById('weeklyInput');
    const monthlyDiv = document.getElementById('monthlyInput');

    weeklyDiv.classList.add('d-none');
    monthlyDiv.classList.add('d-none');

    if(val === 'weekly') weeklyDiv.classList.remove('d-none');
    if(val === 'monthly') monthlyDiv.classList.remove('d-none');
}

// MODIFIKASI 2: Auto Focus saat tambah checklist
function addChecklist() {
    const container = document.getElementById('tpl-checklist-container');
    const div = document.createElement('div');
    div.className = 'input-group mb-1';
    div.innerHTML = `<input type="text" name="checklists[]" class="form-control form-control-sm" placeholder="Item..."><button type="button" class="btn btn-outline-danger btn-sm" onclick="this.parentElement.remove()">x</button>`;
    container.appendChild(div);
    
    // Auto focus ke input yang baru dibuat
    div.querySelector('input').focus();
}

document.addEventListener('DOMContentLoaded', function() {
    toggleInputs();
});
</script>
</body>
</html>