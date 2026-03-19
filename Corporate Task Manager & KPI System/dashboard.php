<?php
// dashboard.php - V3.8 (Final Logic: Admin God Mode, Inspect Fix & 26-25 Cut-off)
session_start();
require_once 'db_config.php';
require_once 'functions.php';

// --- 1. CEK LOGIN ---
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

$user_id = $_SESSION['user_id'];
$role_level = $_SESSION['role_level'];
$user_name = $_SESSION['user_name'] ?? 'User';
$running_text = "";
try {
    $stmt_rt = $conn->query("SELECT setting_value FROM system_settings WHERE setting_key = 'running_text' AND is_active = 1");
    if ($stmt_rt) {
        $running_text = $stmt_rt->fetchColumn();
    }
} catch (PDOException $e) {
    // Abaikan jika tabel belum siap
}

// --- 2. OTOMATISASI ---
auto_close_expired_tasks($conn); 
if (function_exists('check_late_validations')) check_late_validations($conn, $user_id);
if (function_exists('check_stagnant_reviews')) check_stagnant_reviews($conn, $user_id);

// --- 3. FITUR INSPEKSI (ADMIN BYPASS FIX) ---
$view_as_id = $user_id; 
$view_as_name = $user_name;
$is_inspecting = false;
$inspect_msg = "";

if (isset($_GET['inspect_id'])) {
    $target_id = $_GET['inspect_id'];
    
    // [FIX] Admin Level 0 Bebas Akses
    if ($role_level == 0) {
        $sql_check = "SELECT id, name FROM users WHERE id = ?";
        $stmt_check = $conn->prepare($sql_check);
        $stmt_check->execute([$target_id]);
    } else {
        // Manager hanya boleh inspect bawahan
        $sql_check = "SELECT id, name FROM users WHERE id = ? AND (parent_id = ? OR parent_id IN (SELECT id FROM users WHERE parent_id = ?))";
        $stmt_check = $conn->prepare($sql_check);
        $stmt_check->execute([$target_id, $user_id, $user_id]);
    }

    $target_user = $stmt_check->fetch();
    
    if ($target_user) {
        $view_as_id = $target_id;
        $view_as_name = $target_user['name'];
        $is_inspecting = true;
        $inspect_msg = "<div class='alert alert-warning border-0 rounded-0 mb-0 text-center fw-bold shadow-sm' style='border-bottom: 3px solid #d39e00 !important;'><div class='container d-flex justify-content-between align-items-center'><span><i class='fas fa-user-secret me-2'></i> INSPEKSI: Dashboard <u>$view_as_name</u></span><a href='dashboard.php' class='btn btn-sm btn-dark fw-bold'><i class='fas fa-times me-1'></i> Keluar</a></div></div>";
    }
}

$view_mode = isset($_GET['view']) ? $_GET['view'] : (isset($_SESSION['view_mode']) ? $_SESSION['view_mode'] : 'list');
$_SESSION['view_mode'] = $view_mode;

// --- 4. LOGIKA DATA TIM (FIXED FOR ADMIN) ---
$all_subordinates = [];

// KONDISI A: Admin Level 0 (Mode Normal) -> LIHAT SEMUA USER
if ($role_level == 0 && !$is_inspecting) {
    $sql = "SELECT u.id, u.name, r.role_name, u.edu_target 
            FROM users u
            LEFT JOIN roles r ON u.role_id = r.id
            WHERE u.id != ? 
            ORDER BY u.name ASC";
    $stmt_team = $conn->prepare($sql);
    $stmt_team->execute([$user_id]);
    $all_subordinates = $stmt_team->fetchAll(PDO::FETCH_ASSOC);
} 
// KONDISI B: Manager Biasa ATAU Admin sedang Inspect -> LIHAT BAWAHAN TARGET
else {
    $level1 = get_direct_subordinates($conn, $view_as_id);
    $level2_ids = [];
    
    foreach($level1 as $l1) {
        $all_subordinates[$l1['id']] = $l1; 
        $level2_ids[] = $l1['id'];
    }
    
    if (!empty($level2_ids)) {
        $in = str_repeat('?,', count($level2_ids) - 1) . '?';
        $sql2 = "SELECT u.id, u.name, r.role_name, u.edu_target FROM users u LEFT JOIN roles r ON u.role_id = r.id WHERE u.parent_id IN ($in) ORDER BY u.name ASC";
        $stmt2 = $conn->prepare($sql2);
        $stmt2->execute($level2_ids);
        $level2_users = $stmt2->fetchAll(PDO::FETCH_ASSOC);
        foreach($level2_users as $l2) {
            if(!isset($all_subordinates[$l2['id']])) {
                $all_subordinates[$l2['id']] = $l2;
            }
        }
    }
    $all_subordinates = array_values($all_subordinates);
}

$all_valid_ids = array_column($all_subordinates, 'id'); 

// Filter Dashboard
$stmt_filter = $conn->prepare("SELECT view_user_id FROM dashboard_filters WHERE user_id = ?");
$stmt_filter->execute([$user_id]);
$saved_filters = $stmt_filter->fetchAll(PDO::FETCH_COLUMN);

if ($is_inspecting) {
    $display_ids = $all_valid_ids;
} else {
    $display_ids = !empty($saved_filters) ? array_intersect($saved_filters, $all_valid_ids) : $all_valid_ids;
    if (empty($display_ids) && !empty($all_valid_ids)) $display_ids = $all_valid_ids;
}

if (!in_array($view_as_id, $display_ids)) $display_ids[] = $view_as_id;

// --- LOGIKA CUT-OFF SIKLUS 26 - 25 UNTUK DASHBOARD ---
$today_d = (int)date('d');
$today_m = (int)date('m');
$today_y = (int)date('Y');

if ($today_d >= 26) {
    // Siklus: tgl 26 bulan ini s/d 25 bulan depan
    $cycle_start = date('Y-m-26 00:00:00');
    $cycle_end = date('Y-m-25 23:59:59', mktime(0, 0, 0, $today_m + 1, 25, $today_y));
} else {
    // Siklus: tgl 26 bulan lalu s/d 25 bulan ini
    $cycle_start = date('Y-m-26 00:00:00', mktime(0, 0, 0, $today_m - 1, 26, $today_y));
    $cycle_end = date('Y-m-25 23:59:59');
}

// --- 5. QUERY TASK (DENGAN FILTER SIKLUS) ---
$in_query_ids = implode(',', $display_ids);
if(empty($in_query_ids)) $in_query_ids = $view_as_id;

$sql = "SELECT t.*, penerima.name as penerima_nama, pemberi.name as pemberi_nama, t.task_template_id 
        FROM tasks t 
        JOIN users penerima ON t.assignee_id = penerima.id 
        LEFT JOIN users pemberi ON t.assigner_id = pemberi.id
        WHERE (t.assignee_id IN ($in_query_ids) OR t.assigner_id = $view_as_id)
        AND t.status != 'Archive' 
        -- ATURAN CUT-OFF: Tampilkan tugas aktif, ATAU tugas Done yang diselesaikan pada siklus ini
        AND (t.status != 'Done' OR (t.status = 'Done' AND t.updated_at BETWEEN '$cycle_start' AND '$cycle_end'))
        ORDER BY t.status = 'Expired' DESC, t.priority = 'High' DESC, t.due_date ASC";

$stmt = $conn->prepare($sql);
$stmt->execute();
$tasks = $stmt->fetchAll();

// --- 6. GROUPING & STATS ---
$grouped = [];
foreach ($tasks as $t) {
    if (!in_array($t['assignee_id'], $display_ids)) continue;
    $uid = $t['assignee_id'];
    if (!isset($grouped[$uid])) {
        $grouped[$uid] = ['name' => $t['penerima_nama'], 'tasks' => [], 'stats' => ['total'=>0, 'done'=>0, 'expired'=>0]];
    }
    $grouped[$uid]['tasks'][] = $t;
    $grouped[$uid]['stats']['total']++;
    if ($t['status'] == 'Done') $grouped[$uid]['stats']['done']++;
    if ($t['status'] == 'Expired') $grouped[$uid]['stats']['expired']++;
}

// Notif
$unread_count = count_unread_notifications($conn, $user_id);
$notifications = get_unread_notifications($conn, $user_id);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?= $is_inspecting ? "Inspeksi: $view_as_name" : "Teknos Manager" ?></title>
     <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#0f172a">
    <link rel="apple-touch-icon" href="assets/LOGO-WHITE-ROUND.png">
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('sw.js').catch(error => { console.error('PWA SW failed:', error); });
            });
        }
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .avatar-circle { width: 32px; height: 32px; background: #e9ecef; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 0.85rem; color: #495057; }
        .border-left-indicator { border-left: 5px solid; }
        .indicator-good { border-left-color: #198754; } 
        .indicator-warning { border-left-color: #ffc107; } 
        .indicator-bad { border-left-color: #dc3545; }
        .badge-priority-High { background-color: #dc3545; color: white; }
        .badge-priority-Medium { background-color: #ffc107; color: black; }
        .badge-priority-Low { background-color: #198754; color: white; }
        .text-expired { color: #b02a37; font-weight: bold; }
        .row-expired { background-color: #fff5f5; }
        .kanban-col { min-height: 400px; background: #f8f9fa; border-radius: 8px; padding: 10px; }
        .kanban-card { cursor: pointer; transition: transform 0.15s; }
        .kanban-card:hover { transform: translateY(-3px); box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
        .score-display { font-weight: bold; font-size: 0.9rem; color: #198754; }
        /* --- MODERN BROADCAST BANNER --- */
        .broadcast-banner {
            background: linear-gradient(90deg, #fff8e6 0%, #ffeeba 100%);
            border-bottom: 1px solid #ffdf7e;
            color: #856404;
            padding: 8px 20px;
            overflow: hidden;
            white-space: nowrap;
            position: relative;
            z-index: 999;
            font-size: 0.95rem;
            box-shadow: 0 2px 5px rgba(0,0,0,0.04);
        }
        .broadcast-content {
            display: inline-block;
            padding-left: 100%;
            /* Ubah angka 25s untuk mengatur kecepatan lambat/cepatnya teks */
            animation: marquee-scroll 60s linear infinite;
        }
        .broadcast-content:hover {
            animation-play-state: paused;
            cursor: pointer;
        }
        .broadcast-text {
            font-weight: 600;
            letter-spacing: 0.3px;
        }
        .broadcast-text .fw-normal {
            color: #533f03;
        }
        @keyframes marquee-scroll {
            0%   { transform: translate3d(0, 0, 0); }
            100% { transform: translate3d(-100%, 0, 0); }
        }
    </style>
</head>
<body class="bg-light">

<?= $inspect_msg ?>

<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4 px-3 sticky-top shadow-sm">
    <a class="navbar-brand fw-bold" href="dashboard.php"><i class="fas fa-tasks me-2"></i>Teknos Manager</a>
    <div class="ms-auto d-flex align-items-center gap-3">
        <button id="btn-enable-notif" class="btn btn-warning btn-sm fw-bold d-none" onclick="requestNotifPermission()"><i class="fas fa-bell"></i> Aktifkan Notif</button>
        <div class="dropdown">
            <a class="text-white position-relative me-3" href="#" data-bs-toggle="dropdown">
                <i class="fas fa-bell fa-lg"></i>
                <?php if($unread_count > 0): ?><span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.6rem;"><?= $unread_count ?></span><?php endif; ?>
            </a>
            <div class="dropdown-menu dropdown-menu-end shadow" style="width: 350px; max-height: 400px; overflow-y: auto;">
                <h6 class="dropdown-header fw-bold sticky-top bg-white border-bottom">Notifikasi Anda</h6>
                <?php if ($notifications): foreach ($notifications as $n): ?>
                    <a href="<?= $n['link'] ?>" class="dropdown-item small border-bottom py-2 text-wrap">
                        <?= htmlspecialchars($n['message']) ?>
                        <div class="text-muted" style="font-size:0.65rem"><?= date('d/m H:i', strtotime($n['created_at'])) ?></div>
                    </a>
                <?php endforeach; else: ?><div class="text-center py-3 small text-muted">Tidak ada notifikasi.</div><?php endif; ?>
                <a href="notifications.php" class="dropdown-item text-center small text-primary sticky-bottom bg-white border-top">Lihat Semua</a>
            </div>
        </div>
        <div class="dropdown">
            <a href="#" class="text-white text-decoration-none dropdown-toggle border-start ps-3" data-bs-toggle="dropdown">
                <i class="fas fa-user-circle"></i> <?= htmlspecialchars($user_name) ?>
            </a>
            <ul class="dropdown-menu dropdown-menu-end shadow">
                <li><h6 class="dropdown-header">Level: <?= $role_level ?></h6></li>
                <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user-cog me-2"></i> Profil Saya</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item text-danger" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
            </ul>
        </div>
    </div>
</nav>
<?php if (!empty($running_text)): ?>
<div class="broadcast-banner">
    <div class="broadcast-content">
        <span class="broadcast-text">
            <i class="fas fa-bullhorn text-danger me-2"></i> 
            PENGUMUMAN: <span class="fw-normal ms-1"><?= htmlspecialchars($running_text) ?></span>
        </span>
    </div>
</div>
<?php endif; ?>
<div class="container-fluid px-4 mb-5">
    
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body py-3">
            <div class="row align-items-center g-3">
                <div class="col-md-5">
                    <h4 class="fw-bold mb-0">
                        <?php if($is_inspecting): ?>
                             Dashboard: <?= htmlspecialchars($view_as_name) ?>
                        <?php else: ?>
                             Dashboard & Kontrol
                        <?php endif; ?>
                    </h4>
                    <p class="text-muted small mb-0">
                        Memantau <b><?= count($display_ids) ?> Personil</b> 
                        <?php if(!empty($saved_filters) && !$is_inspecting): ?><span class="badge bg-info text-dark ms-1">Custom View</span><?php endif; ?>
                    </p>
                </div>
                
                <div class="col-md-7 text-end">
                    <div class="d-flex justify-content-end gap-2 flex-wrap">
                        <a href="archives.php" class="btn btn-outline-secondary"><i class="fas fa-archive me-1"></i> Arsip</a>
                        <a href="reports.php" class="btn btn-outline-success"><i class="fas fa-file-excel me-1"></i> Laporan</a>
                        <a href="kpi_proses/index.php" class="btn btn-info fw-bold text-white"><i class="fas fa-chart-line me-1"></i> KPI Proses</a>
                        
                        <?php if ($_SESSION['role_level'] == 0): ?>
                            <a href="admin_unlock.php" class="btn btn-danger fw-bold shadow-sm" title="Admin Unlocker Tools"><i class="fas fa-key me-1"></i> Unlocker</a>
                        <?php endif; ?>

                        <?php if(!$is_inspecting && $role_level <= 3): ?> 
                            <div class="btn-group">
                                <button type="button" class="btn btn-outline-dark fw-bold dropdown-toggle" data-bs-toggle="dropdown"><i class="fas fa-users me-1"></i> Tim Saya</button>
                                <ul class="dropdown-menu dropdown-menu-end shadow" style="max-height: 300px; overflow-y: auto;">
                                    <li><a class="dropdown-item py-2" href="users.php"><i class="fas fa-user-plus text-primary me-2"></i> Kelola Anggota</a></li>
                                    <?php if(!empty($all_subordinates)): ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item py-2" href="#" data-bs-toggle="modal" data-bs-target="#teamFilterModal"><i class="fas fa-filter text-secondary me-2"></i> Filter Tampilan & Target</a></li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <div class="btn-group shadow-sm ms-1">
                            <a href="?view=list<?= $is_inspecting ? '&inspect_id='.$view_as_id : '' ?>" class="btn btn-outline-primary <?= $view_mode=='list'?'active':'' ?>"><i class="fas fa-list"></i></a>
                            <a href="?view=board<?= $is_inspecting ? '&inspect_id='.$view_as_id : '' ?>" class="btn btn-outline-primary <?= $view_mode=='board'?'active':'' ?>"><i class="fas fa-columns"></i></a>
                        </div>
                        
                        <?php if(!$is_inspecting): ?>
                            <div class="d-inline-flex gap-2 ms-1">
                                <a href="task_add.php" class="btn btn-success fw-bold"><i class="fas fa-plus-circle me-1"></i> Tambahan</a>
                                <a href="templates.php" class="btn btn-primary fw-bold"><i class="fas fa-sync me-1"></i> Rutin</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($view_mode == 'list'): ?>
        <?php if (count($grouped) > 0): ?>
            <div class="accordion" id="accordionMain">
                <?php $idx=0; foreach ($grouped as $uid => $g): $idx++; 
                    $percent = ($g['stats']['total'] > 0) ? round(($g['stats']['done'] / $g['stats']['total']) * 100) : 0;
                    $border_cls = ($percent >= 80) ? 'indicator-good' : (($percent >= 50) ? 'indicator-warning' : 'indicator-bad');
                    if ($g['stats']['expired'] > 0) $border_cls = 'indicator-bad'; 
                ?>
                    <div class="card mb-3 border-0 shadow-sm border-left-indicator <?= $border_cls ?>">
                        <div class="card-header bg-white py-3 d-flex align-items-center justify-content-between">
                            <div class="d-flex align-items-center gap-3 flex-grow-1" style="cursor:pointer" data-bs-toggle="collapse" data-bs-target="#collapse<?= $idx ?>">
                                <div class="avatar-circle"><?= substr($g['name'], 0, 1) ?></div>
                                <div><h6 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($g['name']) ?></h6><small class="text-muted"><?= $g['stats']['total'] ?> Tugas (Bulan Ini)</small></div>
                            </div>
                            <div class="d-flex align-items-center gap-3">
                                <div class="progress d-none d-md-flex" style="width: 100px; height: 6px;"><div class="progress-bar bg-success" style="width: <?= $percent ?>%"></div></div>
                                <?php if($uid != $user_id): ?>
                                    <a href="?inspect_id=<?= $uid ?>" class="btn btn-sm btn-outline-dark" title="Inspect" onclick="return confirm('Masuk ke dashboard <?= $g['name'] ?>?')"><i class="fas fa-binoculars"></i></a>
                                <?php endif; ?>
                                <i class="fas fa-chevron-down text-muted" data-bs-toggle="collapse" data-bs-target="#collapse<?= $idx ?>" style="cursor:pointer"></i>
                            </div>
                        </div>
                        <div id="collapse<?= $idx ?>" class="collapse" data-bs-parent="#accordionMain">
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead class="table-light small text-muted text-uppercase"><tr><th class="ps-4">Judul Tugas</th><th>Deadline</th><th>Prioritas</th><th>Status</th><th>Nilai</th><th class="text-end pe-4">Detail</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($g['tasks'] as $t): 
                                                $tolerance_time = strtotime($t['updated_at']) + (6 * 3600); 
                                                $is_stagnant = ($t['status'] == 'Review' && time() > $tolerance_time); 
                                            ?>
                                                <tr class="<?= $t['status']=='Expired' ? 'row-expired' : '' ?>">
                                                    <td class="ps-4"><div class="fw-bold text-dark"><?= htmlspecialchars($t['title']) ?></div><small class="text-muted">Dari: <?= htmlspecialchars($t['pemberi_nama']?:'System') ?></small></td>
                                                    <td><?php $due = strtotime($t['due_date']); $is_late = (time() > $due && $t['status']!='Done'); echo "<div class='".(($is_late||$t['status']=='Expired')?'text-expired':'text-dark')."'>".date('d M H:i', $due)."</div>"; ?></td>
                                                    <td><span class="badge badge-priority-<?= $t['priority'] ?> rounded-pill px-2"><?= $t['priority'] ?></span></td>
                                                    <td><span class="badge rounded-pill <?= get_status_badge($t['status']) ?>"><?= $t['status'] ?></span><?php if($is_stagnant): ?><span class="badge bg-danger ms-1" title="Telat"><i class="fas fa-stopwatch"></i></span><?php endif; ?></td>
                                                    <td><?php if($t['status']=='Done'&&!empty($t['task_template_id'])): ?><div class="score-display"><i class="fas fa-star text-warning"></i> <?= $t['score_final'] ?></div><?php else: ?>-<?php endif; ?></td>
                                                    <td class="text-end pe-4"><a href="task_detail.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-light border"><i class="fas fa-arrow-right text-primary"></i></a></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?><div class="text-center py-5 text-muted"><i class="fas fa-clipboard-check fa-3x mb-3 text-light"></i><p>Tidak ada tugas aktif di dashboard ini.</p></div><?php endif; ?>
    <?php else: ?>
        <div class="row g-3 flex-nowrap overflow-auto pb-4">
            <?php $statuses = ['Pending', 'In Progress', 'Review', 'Done', 'Expired']; foreach ($statuses as $st): $col_tasks = array_filter($tasks, function($k) use ($st) { return $k['status'] == $st; }); ?>
            <div class="col-md-3" style="min-width: 300px;"> 
                <div class="kanban-col border-top border-3 <?= get_status_border($st) ?>">
                    <h6 class="text-uppercase fw-bold text-muted mb-3 d-flex justify-content-between align-items-center"><?= $st ?> <span class="badge bg-white text-dark border"><?= count($col_tasks) ?></span></h6>
                    <?php foreach ($col_tasks as $t): $tolerance_time = strtotime($t['updated_at']) + (6 * 3600); $is_stagnant = ($t['status'] == 'Review' && time() > $tolerance_time); ?>
                        <div class="card kanban-card mb-2 border-0 shadow-sm" onclick="location.href='task_detail.php?id=<?= $t['id'] ?>'">
                            <div class="card-body p-3">
                                <div class="d-flex justify-content-between mb-2">
                                    <span class="badge badge-priority-<?= $t['priority'] ?>" style="font-size:0.6rem"><?= $t['priority'] ?></span>
                                    <?php if($is_stagnant): ?><span class="badge bg-danger" style="font-size:0.6rem"><i class="fas fa-stopwatch"></i> Late</span><?php endif; ?>
                                </div>
                                <h6 class="card-title fw-bold text-dark mb-1 text-truncate"><?= htmlspecialchars($t['title']) ?></h6>
                                <div class="d-flex align-items-center mt-2 justify-content-between">
                                    <div class="d-flex align-items-center gap-1"><div class="avatar-circle" style="width:20px;height:20px;font-size:0.6rem"><?= substr($t['penerima_nama'],0,1) ?></div><small class="text-muted" style="font-size:0.7rem"><?= explode(' ',$t['penerima_nama'])[0] ?></small></div>
                                    <small class="<?= ($t['status']=='Expired') ? 'text-expired' : 'text-danger' ?> fw-bold" style="font-size:0.7rem"><?= $t['due_date'] ? date('d M H:i', strtotime($t['due_date'])) : '-' ?></small>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if(!$is_inspecting && !empty($all_subordinates)): ?>
<div class="modal fade" id="teamFilterModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form method="POST" action="team_setting.php">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold">Pengaturan Tim & Target</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="bg-light p-2 border-bottom">
                        <label class="form-check-label fw-bold"><input class="form-check-input me-1" type="checkbox" id="checkAll" onclick="toggleAll(this)"> Tampilkan Semua di Dashboard</label>
                    </div>
                    <div style="max-height: 400px; overflow-y: auto;">
                        <ul class="list-group list-group-flush">
                            <?php foreach($all_subordinates as $sub): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <input class="form-check-input me-2 team-check" type="checkbox" name="filter_ids[]" value="<?= $sub['id'] ?>" <?= in_array($sub['id'], $display_ids) ? 'checked' : '' ?>> 
                                    <span class="fw-bold"><?= htmlspecialchars($sub['name']) ?></span>
                                </div>
                                <div class="d-flex align-items-center">
                                    <label class="small text-muted me-2 mb-0">Target Edukasi:</label>
                                    <div class="input-group input-group-sm" style="width: 100px;">
                                        <input type="number" name="edu_targets[<?= $sub['id'] ?>]" class="form-control text-center fw-bold" value="<?= $sub['edu_target'] ?? 4 ?>" min="0" title="Target Poin KPI Edukasi Harian">
                                        <span class="input-group-text">Poin</span>
                                    </div>
                                </div>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="submit" name="save_team_filter" class="btn btn-primary px-4 fw-bold">Simpan Pengaturan</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function toggleAll(source) { const checkboxes = document.querySelectorAll('.team-check'); for(let i=0; i<checkboxes.length; i++) checkboxes[i].checked = source.checked; }
    document.addEventListener('DOMContentLoaded', function() { if ("Notification" in window) { const btn = document.getElementById('btn-enable-notif'); if (Notification.permission === 'default') { btn.classList.remove('d-none'); btn.classList.add('btn-warning'); btn.onclick = requestNotifPermission; } else if (Notification.permission === 'granted') { startNotificationPolling(); } } });
    function requestNotifPermission() { Notification.requestPermission().then(permission => { if (permission === "granted") { document.getElementById('btn-enable-notif').classList.add('d-none'); startNotificationPolling(); } }); }
    function startNotificationPolling() { setInterval(() => { fetch('api_check_notif.php').then(response => response.json()).then(data => { if (data.status === 'success' && data.has_unread) { const lastSeenId = localStorage.getItem('last_notif_id'); if (data.latest_id != lastSeenId) { new Notification("Teknos Task Manager", { body: data.message, icon: "https://cdn-icons-png.flaticon.com/512/1827/1827349.png" }); localStorage.setItem('last_notif_id', data.latest_id); } } }).catch(err => console.error(err)); }, 10000); }
</script>
</body>
</html>