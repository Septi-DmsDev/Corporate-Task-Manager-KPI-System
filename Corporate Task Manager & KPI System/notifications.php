<?php
// notifications.php - V3.1 (Sender Info + Smart UI)
session_start();
require_once 'db_config.php';
require_once 'functions.php'; 

if (!isset($_SESSION['user_id'])) { header("Location: index.php"); exit; }

$user_id = $_SESSION['user_id'];

// --- 1. HANDLE "TANDAI SEMUA DIBACA" ---
if (isset($_GET['mark_all_read'])) {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $stmt->execute([$user_id]);
    header("Location: notifications.php"); exit;
}

// --- 2. AMBIL NOTIFIKASI DENGAN NAMA PENGIRIM ---
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15; 
$offset = ($page - 1) * $limit;

// Hitung Total
$stmt_count = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ?");
$stmt_count->execute([$user_id]);
$total_rows = $stmt_count->fetchColumn();
$total_pages = ceil($total_rows / $limit);

// Query Data + Join ke User (Sender)
$sql = "SELECT n.*, s.name as sender_name, s.role_id as sender_role 
        FROM notifications n 
        LEFT JOIN users s ON n.created_by = s.id 
        WHERE n.user_id = ? 
        ORDER BY n.created_at DESC LIMIT $limit OFFSET $offset";
$stmt = $conn->prepare($sql);
$stmt->execute([$user_id]);
$notifs = $stmt->fetchAll();

// --- 3. HELPER: SMART ICON & COLOR ---
function get_notif_style($msg) {
    if (stripos($msg, 'SYSTEM ALERT') !== false) return ['icon'=>'fa-exclamation-triangle', 'bg'=>'bg-danger-subtle', 'text'=>'text-danger', 'label'=>'Peringatan'];
    if (stripos($msg, 'Tugas Baru') !== false)   return ['icon'=>'fa-plus-circle',        'bg'=>'bg-primary-subtle', 'text'=>'text-primary', 'label'=>'Tugas'];
    if (stripos($msg, 'Nilai') !== false)        return ['icon'=>'fa-star',               'bg'=>'bg-warning-subtle', 'text'=>'text-warning', 'label'=>'Nilai'];
    if (stripos($msg, 'Disetujui') !== false)    return ['icon'=>'fa-check-circle',       'bg'=>'bg-success-subtle', 'text'=>'text-success', 'label'=>'Approved'];
    if (stripos($msg, 'Ditolak') !== false)      return ['icon'=>'fa-times-circle',       'bg'=>'bg-danger-subtle',  'text'=>'text-danger',  'label'=>'Revisi'];
    if (stripos($msg, 'Review') !== false)       return ['icon'=>'fa-search',             'bg'=>'bg-info-subtle',    'text'=>'text-info',    'label'=>'Review'];
    if (stripos($msg, 'Pesan') !== false)        return ['icon'=>'fa-comment-alt',        'bg'=>'bg-secondary-subtle','text'=>'text-secondary','label'=>'Chat'];
    
    return ['icon'=>'fa-bell', 'bg'=>'bg-light', 'text'=>'text-dark', 'label'=>'Info'];
}

// --- 4. HELPER: TIME AGO ---
function time_ago($datetime, $full = false) {
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);
    $diff->w = floor($diff->d / 7); $diff->d -= $diff->w * 7;
    $string = array('y'=>'thn', 'm'=>'bln', 'w'=>'mgg', 'd'=>'hr', 'h'=>'jam', 'i'=>'mnt', 's'=>'dtk');
    foreach ($string as $k => &$v) { if ($diff->$k) $v = $diff->$k . ' ' . $v; else unset($string[$k]); }
    if (!$full) $string = array_slice($string, 0, 1);
    return $string ? implode(', ', $string) . ' lalu' : 'Baru saja';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Pusat Notifikasi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .notif-item { transition: all 0.2s; border-left: 4px solid transparent; }
        .notif-item:hover { background-color: #f8f9fa; transform: translateX(5px); }
        .notif-unread { background-color: #fff; border-left-color: #0d6efd; }
        .notif-read { background-color: #fcfcfc; border-left-color: #e9ecef; opacity: 0.85; }
        .icon-box { width: 45px; height: 45px; display: flex; align-items: center; justify-content: center; border-radius: 50%; font-size: 1.2rem; }
        .sender-badge { font-size: 0.7rem; font-weight: bold; margin-right: 5px; }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4 px-3 shadow-sm">
    <a class="navbar-brand fw-bold" href="dashboard.php"><i class="fas fa-arrow-left me-2"></i> Kembali ke Dashboard</a>
</nav>

<div class="container mb-5" style="max-width: 800px;">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div><h3 class="fw-bold mb-0"><i class="fas fa-bell text-warning me-2"></i>Pusat Notifikasi</h3><p class="text-muted small">Riwayat aktivitas dan pemberitahuan.</p></div>
        <?php if($total_rows > 0): ?><a href="?mark_all_read=1" class="btn btn-sm btn-outline-secondary"><i class="fas fa-check-double me-1"></i> Tandai Semua Dibaca</a><?php endif; ?>
    </div>

    <div class="card shadow-sm border-0">
        <div class="list-group list-group-flush">
            <?php if (count($notifs) > 0): ?>
                <?php foreach ($notifs as $n): 
                    $style = get_notif_style($n['message']); 
                    $read_class = $n['is_read'] ? 'notif-read' : 'notif-unread';
                    
                    // Logic Nama Pengirim
                    if ($n['sender_name']) {
                        $sender = htmlspecialchars($n['sender_name']);
                        $sender_html = "<span class='text-dark fw-bold'><i class='fas fa-user-circle text-muted me-1'></i> $sender</span>";
                    } else {
                        $sender_html = "<span class='text-muted fst-italic'><i class='fas fa-robot me-1'></i> System</span>";
                    }
                ?>
                <a href="<?= $n['link'] ?>" class="list-group-item list-group-item-action p-3 notif-item <?= $read_class ?>">
                    <div class="d-flex gap-3 align-items-start">
                        <div class="icon-box flex-shrink-0 <?= $style['bg'] ?> <?= $style['text'] ?>">
                            <i class="fas <?= $style['icon'] ?>"></i>
                        </div>
                        
                        <div class="flex-grow-1">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <div>
                                    <span class="badge rounded-pill <?= $style['bg'] ?> <?= $style['text'] ?> border border-light me-1"><?= $style['label'] ?></span>
                                    <small class="text-muted" style="font-size:0.75rem;">Dari: <?= $sender_html ?></small>
                                </div>
                                <small class="text-muted" style="font-size: 0.75rem;"><?= time_ago($n['created_at']) ?></small>
                            </div>
                            
                            <div class="text-dark mb-1" style="font-size: 0.95rem; line-height: 1.4;">
                                <?= $n['message'] ?>
                            </div>
                        </div>
                        
                        <?php if(!$n['is_read']): ?><div class="align-self-center"><span class="badge bg-primary rounded-circle p-1" title="Belum dibaca"> </span></div><?php endif; ?>
                    </div>
                </a>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="text-center py-5"><i class="far fa-bell-slash fa-4x text-muted mb-3 opacity-25"></i><h5 class="text-muted">Tidak ada notifikasi</h5></div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($total_pages > 1): ?>
    <div class="d-flex justify-content-center mt-4">
        <nav><ul class="pagination"><li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>"><a class="page-link" href="?page=<?= $page - 1 ?>">Sebelumnya</a></li><?php for ($i = 1; $i <= $total_pages; $i++): ?><li class="page-item <?= ($page == $i) ? 'active' : '' ?>"><a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a></li><?php endfor; ?><li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>"><a class="page-link" href="?page=<?= $page + 1 ?>">Selanjutnya</a></li></ul></nav>
    </div>
    <?php endif; ?>
</div>
</body>
</html>