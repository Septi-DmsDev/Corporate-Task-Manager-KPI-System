<?php
session_start();
require_once 'db_config.php';
require_once 'functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$role_level = $_SESSION['role_level'];

$search = isset($_GET['q']) ? trim($_GET['q']) : '';
$filter_status = isset($_GET['status']) ? $_GET['status'] : ''; 
$start_date = isset($_GET['start']) ? $_GET['start'] : date('Y-m-01', strtotime('-3 months')); 
$end_date = isset($_GET['end']) ? $_GET['end'] : date('Y-m-t');

$sql = "SELECT t.*, pemberi.name as pemberi_nama, penerima.name as penerima_nama, tpl.title as template_title, DATEDIFF(t.updated_at, t.created_at) as duration_days, t.work_start_at, t.review_at, t.done_at, 
        (SELECT message FROM task_comments WHERE task_id = t.id AND message LIKE '%Melaporkan Penyelesaian%' ORDER BY created_at DESC LIMIT 1) as log_laporan,
        (SELECT message FROM task_comments WHERE task_id = t.id AND (message LIKE '%APPROVE%' OR message LIKE '%REJECT%') ORDER BY created_at DESC LIMIT 1) as log_keputusan,
        (SELECT message FROM task_comments WHERE task_id = t.id ORDER BY created_at DESC LIMIT 1) as log_terakhir
        FROM tasks t LEFT JOIN users pemberi ON t.assigner_id = pemberi.id JOIN users penerima ON t.assignee_id = penerima.id LEFT JOIN task_templates tpl ON t.task_template_id = tpl.id
        WHERE (t.status = 'Done' OR t.status = 'Hold' OR t.status = 'Review') AND t.created_at BETWEEN :start AND :end";
$params = ['start' => "$start_date 00:00:00", 'end' => "$end_date 23:59:59"];

if ($role_level > 1) { 
    $sub_ids = get_subordinates_ids($conn, $user_id);
    $sub_ids_str = implode(',', $sub_ids);
    $sql .= " AND (t.assignee_id IN ($sub_ids_str) OR t.assigner_id = $user_id)";
}
if ($search) { $sql .= " AND (t.title LIKE :q OR t.description LIKE :q)"; $params['q'] = "%$search%"; }
if ($filter_status) { $sql .= " AND t.status = :status"; $params['status'] = $filter_status; }
$sql .= " ORDER BY t.updated_at DESC"; 
$stmt = $conn->prepare($sql); $stmt->execute($params); $histories = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Decision History - Knowledge Base</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .log-box { font-size: 0.8rem; border-radius: 6px; padding: 6px 10px; margin-bottom: 4px; border-left: 3px solid; }
        .log-laporan { background: #fff8e1; border-color: #ffc107; color: #856404; } 
        .log-approve { background: #e8f5e9; border-color: #2e7d32; color: #1b5e20; } 
        .log-reject { background: #ffebee; border-color: #c62828; color: #b71c1c; } 
        .log-manual { background: #f5f5f5; border-color: #9e9e9e; color: #616161; }
        .timeline-date { font-size: 0.75rem; display: block; color: #666; margin-bottom: 2px; }
    </style>
</head>
<body class="bg-light">
<div class="container-fluid mt-4 mb-5 px-4">
    <div class="d-flex justify-content-between align-items-center mb-4"><div><h3><i class="fas fa-book-reader"></i> Riwayat Keputusan</h3><p class="text-muted small mb-0">Arsip laporan staff dan keputusan atasan.</p></div><a href="dashboard.php" class="btn btn-outline-secondary">Kembali ke Dashboard</a></div>
    <div class="card shadow-sm mb-4"><div class="card-body bg-white p-3 rounded"><form method="GET" class="row g-2 align-items-end"><div class="col-md-3"><label class="small fw-bold">Cari Kasus</label><input type="text" name="q" class="form-control form-control-sm" placeholder="Keyword..." value="<?= htmlspecialchars($search) ?>"></div><div class="col-md-2"><label class="small fw-bold">Status Akhir</label><select name="status" class="form-select form-select-sm"><option value="">Semua</option><option value="Done" <?= $filter_status=='Done'?'selected':'' ?>>Done</option><option value="Review" <?= $filter_status=='Review'?'selected':'' ?>>Review</option><option value="Hold" <?= $filter_status=='Hold'?'selected':'' ?>>Hold</option></select></div><div class="col-md-2"><label class="small fw-bold">Dari</label><input type="date" name="start" class="form-control form-control-sm" value="<?= $start_date ?>"></div><div class="col-md-2"><label class="small fw-bold">Sampai</label><input type="date" name="end" class="form-control form-control-sm" value="<?= $end_date ?>"></div><div class="col-md-1"><button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-search"></i></button></div></form></div></div>
    <div class="card shadow-sm"><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th width="20%">Tugas</th><th width="15%">Aktor</th><th width="15%">Timeline</th><th width="40%">Alur (Log)</th><th width="10%" class="text-center">Aksi</th></tr></thead><tbody>
        <?php if (count($histories) > 0): foreach ($histories as $row): ?>
        <tr>
            <td><div class="fw-bold text-dark"><?= htmlspecialchars($row['title']) ?></div><small class="text-muted d-block text-truncate" style="max-width: 200px;"><?= strip_tags($row['description']) ?></small></td>
            <td><div class="d-flex flex-column small"><span class="text-secondary"><i class="fas fa-user-tie"></i> <?= $row['pemberi_nama'] ?: 'SYSTEM' ?></span><span class="text-muted ps-2"><i class="fas fa-arrow-down"></i></span><span class="text-dark"><i class="fas fa-user"></i> <?= $row['penerima_nama'] ?></span></div></td>
            <td class="bg-light bg-opacity-50"><?php if($row['status'] == 'Done'): ?><div class="text-success fw-bold small mb-1"><i class="fas fa-check-circle"></i> Selesai</div><?php else: ?><span class="badge <?= get_status_badge($row['status']) ?> mb-1"><?= $row['status'] ?></span><?php endif; ?>
                <div class="border-top pt-1 mt-1">
                    <?php if($row['work_start_at']): ?> <span class="timeline-date text-primary" title="Mulai"><i class="fas fa-play"></i> <?= date('d/m H:i', strtotime($row['work_start_at'])) ?></span> <?php endif; ?>
                    <?php if($row['review_at']): ?> <span class="timeline-date text-warning text-dark" title="Review"><i class="fas fa-flag"></i> <?= date('d/m H:i', strtotime($row['review_at'])) ?></span> <?php endif; ?>
                    <?php if($row['done_at']): ?> <span class="timeline-date text-success" title="Selesai"><i class="fas fa-check-double"></i> <?= date('d/m H:i', strtotime($row['done_at'])) ?></span> <?php endif; ?>
                </div>
            </td>
            <td>
                <?php 
                    $has_log = false;
                    if ($row['log_laporan']) { $clean = str_replace(['[SYSTEM]', 'Melaporkan Penyelesaian.'], '', $row['log_laporan']); echo '<div class="log-box log-laporan"><i class="fas fa-file-alt me-1"></i> <b>Staff:</b> ' . mb_strimwidth(strip_tags($clean), 0, 90, "...") . '</div>'; $has_log = true; }
                    if ($row['log_keputusan']) { 
                        $style = (strpos($row['log_keputusan'], 'REJECT') !== false) ? 'log-reject' : 'log-approve';
                        $clean = str_replace(['[SYSTEM]', 'APPROVE (Selesai).', 'REJECT (Revisi).'], '', $row['log_keputusan']);
                        echo '<div class="log-box '.$style.'"><i class="fas fa-gavel me-1"></i> <b>SPV:</b> ' . mb_strimwidth(strip_tags($clean), 0, 90, "...") . '</div>'; $has_log = true; 
                    }
                    if (!$has_log) { $clean = str_replace('[SYSTEM]', '', $row['log_terakhir']); echo '<div class="log-box log-manual text-muted"><i class="fas fa-info-circle me-1"></i> ' . mb_strimwidth(strip_tags($clean), 0, 80, "...") . '</div>'; }
                ?>
            </td>
            <td class="text-center"><a href="task_detail.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-external-link-alt"></i></a></td>
        </tr>
        <?php endforeach; else: ?><tr><td colspan="5" class="text-center py-5 text-muted">Belum ada data history.</td></tr><?php endif; ?>
    </tbody></table></div></div><div class="card-footer bg-white small text-muted">Menampilkan <?= count($histories) ?> data.</div></div>
</div>
</body>
</html>