<?php
// archives.php - V2.1 (Auto-Archive, Group by Individual & 26-25 Cycle Filter)
session_start();
require_once 'db_config.php';
require_once 'functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$role_level = $_SESSION['role_level'];

// --- 1. FUNGSI OTOMATISASI ARCHIVE ---
// Sistem akan otomatis memindahkan tugas berstatus 'Done' yang umurnya > 30 hari ke 'Archive'
try {
    $sql_auto_archive = "UPDATE tasks SET status = 'Archive' WHERE status = 'Done' AND updated_at < DATE_SUB(NOW(), INTERVAL 30 DAY)";
    $conn->exec($sql_auto_archive);
} catch (PDOException $e) {
    // Abaikan jika ada error pada koneksi/eksekusi
}

// --- 2. FILTER & PENCARIAN (SIKLUS 26 - 25) ---
$search = isset($_GET['q']) ? trim($_GET['q']) : '';
$filter_status = isset($_GET['status']) ? $_GET['status'] : ''; 

// Logika Cut-Off Dinamis
$today_d = (int)date('d');
$today_m = (int)date('m');
$today_y = (int)date('Y');

if ($today_d >= 26) {
    // Jika hari ini tgl 26 ke atas: Siklus adalah tgl 26 bulan ini s/d 25 bulan depan
    $default_start = date('Y-m-26');
    $default_end = date('Y-m-25', mktime(0, 0, 0, $today_m + 1, 25, $today_y));
} else {
    // Jika hari ini tgl 1-25: Siklus adalah tgl 26 bulan lalu s/d 25 bulan ini
    $default_start = date('Y-m-26', mktime(0, 0, 0, $today_m - 1, 26, $today_y));
    $default_end = date('Y-m-25');
}

$start_date = isset($_GET['start']) ? $_GET['start'] : $default_start; 
$end_date = isset($_GET['end']) ? $_GET['end'] : $default_end;

// --- 3. QUERY UTAMA ---
$sql = "SELECT t.*, pemberi.name as pemberi_nama, penerima.name as penerima_nama, tpl.title as template_title, DATEDIFF(t.updated_at, t.created_at) as duration_days, t.work_start_at, t.review_at, t.done_at, 
        (SELECT message FROM task_comments WHERE task_id = t.id AND message LIKE '%Melaporkan Penyelesaian%' ORDER BY created_at DESC LIMIT 1) as log_laporan,
        (SELECT message FROM task_comments WHERE task_id = t.id AND (message LIKE '%APPROVE%' OR message LIKE '%REJECT%') ORDER BY created_at DESC LIMIT 1) as log_keputusan,
        (SELECT message FROM task_comments WHERE task_id = t.id ORDER BY created_at DESC LIMIT 1) as log_terakhir
        FROM tasks t 
        LEFT JOIN users pemberi ON t.assigner_id = pemberi.id 
        JOIN users penerima ON t.assignee_id = penerima.id 
        LEFT JOIN task_templates tpl ON t.task_template_id = tpl.id
        WHERE t.status IN ('Done', 'Hold', 'Review', 'Archive') AND t.created_at BETWEEN :start AND :end";
$params = ['start' => "$start_date 00:00:00", 'end' => "$end_date 23:59:59"];

// Filter hak akses (Bawahan)
if ($role_level > 1) { 
    $sub_ids = get_subordinates_ids($conn, $user_id);
    $sub_ids_str = implode(',', $sub_ids);
    if (!empty($sub_ids_str)) {
        $sql .= " AND (t.assignee_id IN ($sub_ids_str) OR t.assigner_id = $user_id)";
    } else {
        $sql .= " AND (t.assignee_id = $user_id OR t.assigner_id = $user_id)";
    }
}

if ($search) { $sql .= " AND (t.title LIKE :q OR t.description LIKE :q)"; $params['q'] = "%$search%"; }
if ($filter_status) { $sql .= " AND t.status = :status"; $params['status'] = $filter_status; }
$sql .= " ORDER BY penerima.name ASC, t.updated_at DESC"; 

$stmt = $conn->prepare($sql); 
$stmt->execute($params); 
$histories = $stmt->fetchAll();

// --- 4. GROUPING DATA BERDASARKAN INDIVIDU (STAFF) ---
$grouped_data = [];
$total_tasks = 0;
foreach ($histories as $row) {
    $staff_name = $row['penerima_nama'];
    $grouped_data[$staff_name][] = $row;
    $total_tasks++;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Arsip & History - Teknos Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .log-box { font-size: 0.8rem; border-radius: 6px; padding: 6px 10px; margin-bottom: 4px; border-left: 3px solid; }
        .log-laporan { background: #fff8e1; border-color: #ffc107; color: #856404; } 
        .log-approve { background: #e8f5e9; border-color: #2e7d32; color: #1b5e20; } 
        .log-reject { background: #ffebee; border-color: #c62828; color: #b71c1c; } 
        .log-manual { background: #f5f5f5; border-color: #9e9e9e; color: #616161; }
        .timeline-date { font-size: 0.75rem; display: block; color: #666; margin-bottom: 2px; }
        .staff-header { background-color: #343a40; color: #fff; border-radius: 8px 8px 0 0; padding: 12px 20px; }
    </style>
</head>
<body class="bg-light pb-5">

<div class="container-fluid mt-4 px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold"><i class="fas fa-archive text-secondary me-2"></i> Arsip & History Tim</h3>
            <p class="text-muted small mb-0">Tugas yang berstatus Selesai (Done) akan otomatis masuk ke Arsip setelah 30 hari.</p>
        </div>
        <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill fw-bold"><i class="fas fa-arrow-left me-1"></i> Dashboard</a>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body bg-white p-3 rounded">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="small fw-bold text-muted">Cari Kasus / Judul</label>
                    <input type="text" name="q" class="form-control form-control-sm bg-light" placeholder="Keyword..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-md-2">
                    <label class="small fw-bold text-muted">Status Akhir</label>
                    <select name="status" class="form-select form-select-sm bg-light">
                        <option value="">Semua Status</option>
                        <option value="Done" <?= $filter_status=='Done'?'selected':'' ?>>Done (Selesai Baru)</option>
                        <option value="Archive" <?= $filter_status=='Archive'?'selected':'' ?>>Archive (Arsip Lama)</option>
                        <option value="Review" <?= $filter_status=='Review'?'selected':'' ?>>Review</option>
                        <option value="Hold" <?= $filter_status=='Hold'?'selected':'' ?>>Hold</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="small fw-bold text-muted">Tanggal (Dari)</label>
                    <input type="date" name="start" class="form-control form-control-sm bg-light" value="<?= $start_date ?>">
                </div>
                <div class="col-md-2">
                    <label class="small fw-bold text-muted">Tanggal (Sampai)</label>
                    <input type="date" name="end" class="form-control form-control-sm bg-light" value="<?= $end_date ?>">
                </div>
                <div class="col-md-1">
                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold"><i class="fas fa-search"></i> Cari</button>
                </div>
            </form>
        </div>
    </div>

    <?php if (count($grouped_data) > 0): ?>
        <?php foreach ($grouped_data as $staff_name => $tasks): ?>
            <div class="card shadow-sm border-0 mb-4">
                <div class="staff-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold"><i class="fas fa-user-circle me-2 text-info"></i> <?= htmlspecialchars($staff_name) ?></h5>
                    <span class="badge bg-light text-dark shadow-sm px-3 py-2"><?= count($tasks) ?> Tugas Ditemukan</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th width="25%" class="ps-4">Detail Tugas</th>
                                    <th width="15%">Timeline</th>
                                    <th width="50%">Jejak Evaluasi (Log)</th>
                                    <th width="10%" class="text-center pe-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tasks as $row): ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($row['title']) ?></div>
                                        <small class="text-muted d-block text-truncate mb-1" style="max-width: 250px;"><?= strip_tags($row['description']) ?></small>
                                        <span class="badge bg-secondary" style="font-size: 0.65rem;">Pemberi Tugas: <?= htmlspecialchars($row['pemberi_nama'] ?: 'SYSTEM') ?></span>
                                    </td>
                                    <td class="bg-light bg-opacity-50">
                                        <?php if($row['status'] == 'Done'): ?>
                                            <div class="text-success fw-bold small mb-1"><i class="fas fa-check-circle"></i> Done</div>
                                        <?php elseif($row['status'] == 'Archive'): ?>
                                            <div class="text-secondary fw-bold small mb-1"><i class="fas fa-archive"></i> Archived</div>
                                        <?php else: ?>
                                            <span class="badge <?= get_status_badge($row['status']) ?> mb-1"><?= $row['status'] ?></span>
                                        <?php endif; ?>
                                        
                                        <div class="border-top pt-1 mt-1">
                                            <?php if($row['work_start_at']): ?> <span class="timeline-date text-primary" title="Mulai"><i class="fas fa-play"></i> <?= date('d/m H:i', strtotime($row['work_start_at'])) ?></span> <?php endif; ?>
                                            <?php if($row['review_at']): ?> <span class="timeline-date text-warning text-dark" title="Review"><i class="fas fa-flag"></i> <?= date('d/m H:i', strtotime($row['review_at'])) ?></span> <?php endif; ?>
                                            <?php if($row['done_at']): ?> <span class="timeline-date text-success" title="Selesai"><i class="fas fa-check-double"></i> <?= date('d/m H:i', strtotime($row['done_at'])) ?></span> <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php 
                                            $has_log = false;
                                            if ($row['log_laporan']) { 
                                                $clean = str_replace(['[SYSTEM]', 'Melaporkan Penyelesaian.'], '', $row['log_laporan']); 
                                                echo '<div class="log-box log-laporan"><i class="fas fa-file-alt me-1"></i> <b>Staff:</b> ' . mb_strimwidth(strip_tags($clean), 0, 90, "...") . '</div>'; 
                                                $has_log = true; 
                                            }
                                            if ($row['log_keputusan']) { 
                                                $style = (strpos($row['log_keputusan'], 'REJECT') !== false) ? 'log-reject' : 'log-approve';
                                                $clean = str_replace(['[SYSTEM]', 'APPROVE (Selesai).', 'REJECT (Revisi).'], '', $row['log_keputusan']);
                                                echo '<div class="log-box '.$style.'"><i class="fas fa-gavel me-1"></i> <b>SPV:</b> ' . mb_strimwidth(strip_tags($clean), 0, 90, "...") . '</div>'; 
                                                $has_log = true; 
                                            }
                                            if (!$has_log) { 
                                                $clean = str_replace('[SYSTEM]', '', $row['log_terakhir']); 
                                                echo '<div class="log-box log-manual text-muted"><i class="fas fa-info-circle me-1"></i> ' . mb_strimwidth(strip_tags($clean), 0, 80, "...") . '</div>'; 
                                            }
                                        ?>
                                    </td>
                                    <td class="text-center pe-3">
                                        <a href="task_detail.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-primary shadow-sm" title="Lihat Detail"><i class="fas fa-external-link-alt"></i> Detail</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="alert alert-info text-center shadow-sm py-5 border-0">
            <i class="fas fa-folder-open fa-3x mb-3 text-info opacity-50"></i>
            <h5 class="fw-bold">Belum Ada Data Arsip</h5>
            <p class="text-muted mb-0">Tidak ditemukan tugas dengan filter pencarian saat ini.</p>
        </div>
    <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>