<?php
// task_detail.php - V3.9.1 (Validation Lock + Note Modal + Auto Score)
session_start();
require_once 'db_config.php';
require_once 'functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: index.php"); exit; }

$task_id = isset($_GET['id']) ? $_GET['id'] : null;
$user_id = $_SESSION['user_id'];
$role_level = $_SESSION['role_level'];

if (!$task_id) { header("Location: dashboard.php"); exit; }

// Update notifikasi
$conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND link LIKE ?")->execute([$user_id, "%id=$task_id%"]);

// Ambil Data Tugas
$sql = "SELECT t.*, pemberi.name as pemberi_nama, penerima.name as penerima_nama, penerima.id as penerima_id 
        FROM tasks t
        LEFT JOIN users pemberi ON t.assigner_id = pemberi.id
        JOIN users penerima ON t.assignee_id = penerima.id
        WHERE t.id = :id";
$stmt = $conn->prepare($sql);
$stmt->execute(['id' => $task_id]);
$task = $stmt->fetch();

if (!$task) die("Tugas tidak ditemukan.");

// --- 1. LOGIKA AKSES ---
$is_superior = ($role_level == 0 || $role_level == 1 || $task['assigner_id'] == $user_id);
$is_subordinate = ($task['assignee_id'] == $user_id);

if (!$is_superior && !$is_subordinate && $role_level < 4 && $role_level != 0) {
    $sub_ids = get_subordinates_ids($conn, $user_id);
    if (in_array($task['penerima_id'], $sub_ids)) $is_superior = true;
}

if (!$is_superior && !$is_subordinate) {
    echo "<script>alert('Akses Ditolak!'); window.location='dashboard.php';</script>"; exit;
}

// --- HANDLE POST REQUEST ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // A. CHAT SYSTEM
    if (isset($_POST['send_message'])) {
        $msg_txt = trim($_POST['message']);
        $has_file = false; $file_link = "";

        if (isset($_FILES['chat_file']) && $_FILES['chat_file']['error'] == 0) {
            $filename = time() . '_' . $_FILES['chat_file']['name'];
            $dest = 'uploads/' . $filename;
            if (!is_dir('uploads')) mkdir('uploads');
            move_uploaded_file($_FILES['chat_file']['tmp_name'], $dest);
            $conn->prepare("INSERT INTO task_attachments (task_id, user_id, file_name, file_path) VALUES (?,?,?,?)")->execute([$task_id, $user_id, $_FILES['chat_file']['name'], $dest]);
            $file_link = "<br><a href='$dest' target='_blank' class='btn btn-sm btn-light border mt-1'><i class='fas fa-paperclip'></i> {$_FILES['chat_file']['name']}</a>";
            $has_file = true;
        }

        if ($msg_txt || $has_file) {
            $conn->prepare("INSERT INTO task_comments (task_id, user_id, message) VALUES (?,?,?)")->execute([$task_id, $user_id, $msg_txt . $file_link]);
            $target = ($user_id == $task['assignee_id']) ? $task['assigner_id'] : $task['assignee_id'];
            if($target) create_notification($conn, $target, "Pesan baru di Task #$task_id", "task_detail.php?id=$task_id", $user_id);
            header("Location: task_detail.php?id=$task_id"); exit;
        }
    }

    // B. WORKFLOW ACTION
    if (isset($_POST['action_type'])) {
        $action = $_POST['action_type'];
        
        // STAFF: LAPOR TUGAS
        if ($action == 'request_review') {
            $note = isset($_POST['decision_note']) ? trim($_POST['decision_note']) : '';
            if (empty($note)) { echo "<script>alert('GAGAL: Catatan Akhir wajib diisi!'); window.history.back();</script>"; exit; }
            if (empty($_FILES['report_files']['name'][0])) { echo "<script>alert('GAGAL: Minimal 1 File Laporan!'); window.history.back();</script>"; exit; }
            
            if ($task['assigner_id'] == $task['assignee_id']) {
                $new_boss_id = $_POST['target_approver'] ?? null;
                if ($new_boss_id) {
                    $conn->prepare("UPDATE tasks SET assigner_id = ? WHERE id = ?")->execute([$new_boss_id, $task_id]);
                    $task['assigner_id'] = $new_boss_id;
                }
            }

            $uploaded_count = 0; $file_log = "";
            if (isset($_FILES['report_files'])) {
                $total_files = count($_FILES['report_files']['name']);
                $file_log .= "<div class='mt-2 d-flex flex-wrap gap-2'>";
                for($i=0; $i<$total_files; $i++) {
                    if($_FILES['report_files']['error'][$i] == 0) {
                        $raw_name = $_FILES['report_files']['name'][$i];
                        $dest = 'uploads/LAPORAN_' . time() . '_' . $i . '_' . $raw_name;
                        if(move_uploaded_file($_FILES['report_files']['tmp_name'][$i], $dest)) {
                            $conn->prepare("INSERT INTO task_attachments (task_id, user_id, file_name, file_path) VALUES (?,?,?,?)")->execute([$task_id, $user_id, "Laporan: ".$raw_name, $dest]);
                            $file_log .= "<a href='$dest' target='_blank' class='btn btn-sm btn-success text-white py-1 px-2' style='font-size:0.75rem'><i class='fas fa-file-download'></i> $raw_name</a>";
                            $uploaded_count++;
                        }
                    }
                }
                $file_log .= "</div>";
            }

            $checklist_log = "";
            if (isset($_POST['chk_notes'])) {
                $checklist_log .= "<div class='mt-2 pt-2 border-top border-light small text-start'><div class='fw-bold text-muted mb-1'>Rincian Checklist:</div><ul class='mb-0 ps-3'>";
                foreach ($_POST['chk_notes'] as $cid => $cnote) {
                    $cnote = trim($cnote);
                    if (!empty($cnote)) {
                        $conn->prepare("UPDATE task_checklists SET assignee_note = ? WHERE id = ?")->execute([$cnote, $cid]);
                        $cname = $conn->query("SELECT item FROM task_checklists WHERE id=$cid")->fetchColumn();
                        $checklist_log .= "<li><b>$cname</b>: <i>\"".nl2br(htmlspecialchars($cnote))."\"</i></li>";
                    }
                }
                $checklist_log .= "</ul></div>";
            }

            $log = "<b>MELAPORKAN PENYELESAIAN</b> ($uploaded_count File)<br>Catatan: \"".nl2br(htmlspecialchars($note))."\"" . $checklist_log . $file_log;
            
            $conn->prepare("UPDATE tasks SET status='Review', review_at=NOW(), decision_note=? WHERE id=?")->execute([$note, $task_id]);
            add_system_comment($conn, $task_id, $user_id, $log);
            
            if($task['assigner_id']) create_notification($conn, $task['assigner_id'], "Task Menunggu Review: $task[title]", "task_detail.php?id=$task_id", $user_id);
        }
         
        // MANAGER: APPROVE (DENGAN POPUP CATATAN, TANPA NILAI)
        elseif ($action == 'approve') {
            $note = $_POST['decision_note']; // Ambil catatan dari popup

            // 1. Update status ke Done dan simpan catatan dulu (Ini syarat agar calculate_task_score mau memproses)
            $sql_upd = "UPDATE tasks SET status = 'Done', done_at = NOW(), decision_note = ? WHERE id = ?";
            $conn->prepare($sql_upd)->execute([$note, $task_id]);

            // 2. Eksekusi Engine Scoring Terpusat dari functions.php
            $score_result = calculate_task_score($conn, $task_id);

            // 3. Render Log & Notifikasi jika berhasil
            if ($score_result) {
                $quality = $score_result['quality'];
                $score_sla = $score_result['sla_pct'];
                $final_score = $score_result['final'];
                $sla_desc = $score_result['sla_desc'];

                $score_msg = "<div class='mt-2 pt-2 border-top'><div class='row g-1 text-center'><div class='col-4 border-end'><small class='d-block text-muted' style='font-size:0.65rem'>Quality</small><strong>$quality</strong></div><div class='col-4 border-end'><small class='d-block text-muted' style='font-size:0.65rem'>SLA</small><strong>$score_sla%</strong></div><div class='col-4'><small class='d-block text-muted' style='font-size:0.65rem'>Final</small><strong class='text-success'>$final_score</strong></div></div><div class='text-center mt-1 small text-muted fst-italic'>$sla_desc</div></div>";
                
                add_system_comment($conn, $task_id, $user_id, "<b><i class='fas fa-check-circle text-success'></i> APPROVE (Selesai).</b>$score_msg");
                create_notification($conn, $task['assignee_id'], "Tugas DISETUJUI. Nilai Akhir: $final_score", "task_detail.php?id=$task_id", $user_id);
            }
        }
        
        // MANAGER: REJECT
        elseif ($action == 'reject') {
            $note = $_POST['decision_note'];
            $conn->prepare("UPDATE tasks SET status='In Progress' WHERE id=?")->execute([$task_id]);
            add_system_comment($conn, $task_id, $user_id, "<b><i class='fas fa-times-circle text-danger'></i> REJECT (Revisi).</b><br>Alasan: \"$note\"");
            create_notification($conn, $task['assignee_id'], "Tugas DITOLAK: $task[title]", "task_detail.php?id=$task_id", $user_id);
        }
        
        header("Location: task_detail.php?id=$task_id"); exit;
    }

    // C. MANAGE CHECKLIST
    if (isset($_POST['manage_checklist']) && $is_superior) {
        if (!empty($_POST['new_item'])) {
            $new_item = trim($_POST['new_item']);
            $conn->prepare("INSERT INTO task_checklists (task_id, item, is_checked) VALUES (?, ?, 0)")->execute([$task_id, $new_item]);
            add_system_comment($conn, $task_id, $user_id, "Menambahkan checklist item: <i>$new_item</i>");
        }
        if (isset($_POST['delete_item_id'])) {
            $del_id = $_POST['delete_item_id'];
            $nm = $conn->query("SELECT item FROM task_checklists WHERE id=$del_id")->fetchColumn();
            $conn->prepare("DELETE FROM task_checklists WHERE id=?")->execute([$del_id]);
            add_system_comment($conn, $task_id, $user_id, "Menghapus checklist item: <i>$nm</i>");
        }
        header("Location: task_detail.php?id=$task_id"); exit;
    }
}

// --- GET HANDLER (Toggle & Validation) ---
if (isset($_GET['action']) && isset($_GET['item_id'])) {
    $iid = $_GET['item_id'];
    
    if ($_GET['action'] == 'toggle') {
        $check = $conn->prepare("SELECT is_checked, approval_status FROM task_checklists WHERE id=?");
        $check->execute([$iid]); $curr = $check->fetch();
        if ($curr && $curr['approval_status'] !== 'Approved') { 
            $new_val = $curr['is_checked'] ? 0 : 1;
            $conn->prepare("UPDATE task_checklists SET is_checked = ?, approval_status = NULL WHERE id=?")->execute([$new_val, $iid]);
        }
    }
    
    if ($is_superior) {
        if ($_GET['action'] == 'approve_item') $conn->prepare("UPDATE task_checklists SET approval_status='Approved' WHERE id=?")->execute([$iid]);
        if ($_GET['action'] == 'reject_item') $conn->prepare("UPDATE task_checklists SET approval_status='Rejected' WHERE id=?")->execute([$iid]);
    }
    header("Location: task_detail.php?id=$task_id"); exit;
}

function add_system_comment($conn, $tid, $uid, $msg) {
    $conn->prepare("INSERT INTO task_comments (task_id, user_id, message) VALUES (?,?,?)")->execute([$tid, $uid, "[SYSTEM] $msg"]);
}

// --- PREPARE DATA FOR VIEW ---
$checklists = $conn->prepare("SELECT * FROM task_checklists WHERE task_id=? ORDER BY id ASC");
$checklists->execute([$task_id]);
$checklists = $checklists->fetchAll();

// 1. HITUNG STATUS CHECKLIST
$total_items = count($checklists);
$checked_items = 0;
$pending_review_items = 0; 

foreach($checklists as $c) {
    if($c['is_checked']) {
        $checked_items++;
        if($c['approval_status'] === NULL) $pending_review_items++; 
    }
}

$progress = ($total_items > 0) ? round(($checked_items / $total_items) * 100) : 0;
$can_submit_report = ($total_items == 0 || $progress == 100);
$boss_work_done = ($pending_review_items == 0); // KUNCI UTAMA: Harus 0 pending

$chats = $conn->prepare("SELECT c.*, u.name as user_name FROM task_comments c JOIN users u ON c.user_id=u.id WHERE task_id=? ORDER BY c.created_at ASC");
$chats->execute([$task_id]);
$chats = $chats->fetchAll();

$bosses = $conn->query("SELECT id, name FROM users WHERE role_id < 4 AND id != $user_id")->fetchAll();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Detail Task - <?= htmlspecialchars($task['title']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .chat-box { height: 400px; overflow-y: auto; background: #e5ddd5; padding: 15px; border-radius: 8px; }
        .bubble { padding: 8px 12px; border-radius: 8px; margin-bottom: 8px; max-width: 80%; font-size: 0.9rem; position: relative; box-shadow: 0 1px 2px rgba(0,0,0,0.1); }
        .me { background: #dcf8c6; align-self: flex-end; margin-left: auto; }
        .other { background: white; align-self: flex-start; }
        .sys { background: #fff; border-left: 4px solid #ffc107; padding: 10px 15px; border-radius: 4px; max-width: 85%; font-size: 0.85rem; color: #495057; text-align: left; box-shadow: 0 2px 4px rgba(0,0,0,0.05); margin-bottom: 12px; }
        .sys-alert { background: #fff0f0; border-left: 4px solid #dc3545; padding: 10px 15px; border-radius: 4px; max-width: 85%; font-size: 0.85rem; color: #b02a37; text-align: left; box-shadow: 0 2px 4px rgba(0,0,0,0.05); margin-bottom: 12px; }
        .check-row { transition: 0.2s; border-bottom: 1px solid #f0f0f0; }
        .check-row:hover { background: #f9f9f9; }
        .rejected { background: #ffebee !important; border-left: 4px solid #dc3545; color: #aaa; }
        .approved { background: #e8f5e9 !important; border-left: 4px solid #198754; }
        .task-header { border-left: 5px solid #0d6efd; background: white; }
        .timeline-badge { font-size: 0.75rem; padding: 4px 10px; background: #f8f9fa; border: 1px solid #eee; border-radius: 15px; margin-right: 5px; color: #555; }
        .timeline-badge.done { background: #d1e7dd; color: #0f5132; border-color: #c3e6cb; }
        .score-card { background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); color: white; border-radius: 10px; }
    </style>
</head>
<body class="bg-light">

<div class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <a href="dashboard.php" class="text-decoration-none fw-bold text-secondary"><i class="fas fa-arrow-left"></i> Dashboard</a>
        <span class="badge rounded-pill <?= get_status_badge($task['status']) ?> fs-6"><?= $task['status'] ?></span>
    </div>

    <?php if($task['status'] == 'Done'): ?>
    <div class="card shadow-sm border-0 mb-3 score-card">
        <div class="card-body py-3">
            <div class="row text-center align-items-center">
                <div class="col-4 border-end border-light">
                    <small class="text-uppercase opacity-75">Quality</small>
                    <h3 class="fw-bold mb-0"><?= $task['score_quality'] ?></h3>
                </div>
                <div class="col-4 border-end border-light">
                    <small class="text-uppercase opacity-75">SLA Factor</small>
                    <h3 class="fw-bold mb-0"><?= $task['score_sla'] ?>%</h3>
                </div>
                <div class="col-4">
                    <small class="text-uppercase text-warning fw-bold">Final Score</small>
                    <h2 class="fw-bold mb-0 text-warning"><?= $task['score_final'] ?></h2>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0 mb-4 task-header">
        <div class="card-body">
            <div class="row mb-3">
                <div class="col-md-4"><small class="text-muted fw-bold text-uppercase" style="font-size:0.7rem"><i class="fas fa-user-tie"></i> Assigner</small><div class="fw-bold text-dark"><?= $task['pemberi_nama'] ?: 'SYSTEM' ?></div></div>
                <div class="col-md-4"><small class="text-muted fw-bold text-uppercase" style="font-size:0.7rem"><i class="fas fa-user"></i> Assignee</small><div class="fw-bold text-primary"><?= $task['penerima_nama'] ?></div></div>
                <div class="col-md-4"><small class="text-muted fw-bold text-uppercase" style="font-size:0.7rem"><i class="far fa-clock"></i> Due Date</small><div class="fw-bold text-danger"><?= date('Y-m-d H:i', strtotime($task['due_date'])) ?></div></div>
            </div>
            
            <div class="mb-3">
                <small class="text-muted fw-bold text-uppercase" style="font-size:0.7rem">Timeline:</small><br>
                <span class="timeline-badge"><i class="fas fa-plus-circle"></i> Buat: <?= date('d/m H:i', strtotime($task['created_at'])) ?></span>
                <?php if($task['work_start_at']): ?><span class="timeline-badge"><i class="fas fa-play"></i> Mulai: <?= date('d/m H:i', strtotime($task['work_start_at'])) ?></span><?php endif; ?>
                <?php if($task['review_at']): ?><span class="timeline-badge"><i class="fas fa-flag"></i> Lapor: <?= date('d/m H:i', strtotime($task['review_at'])) ?></span><?php endif; ?>
                <?php if($task['done_at']): ?><span class="timeline-badge done"><i class="fas fa-check-double"></i> Selesai: <?= date('d/m H:i', strtotime($task['done_at'])) ?></span><?php endif; ?>
            </div>
            <hr>
            <h4 class="fw-bold"><?= htmlspecialchars($task['title']) ?></h4>
            <p class="text-muted"><?= nl2br(htmlspecialchars($task['description'])) ?></p>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-7">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center"><span><i class="fas fa-tasks text-primary"></i> Checklist</span><span class="badge bg-secondary"><?= $checked_items ?>/<?= $total_items ?></span></div>
                <?php if($is_superior && $task['status'] != 'Done'): ?>
                <div class="bg-light p-2 border-bottom">
                    <form method="POST" class="d-flex gap-2"><input type="hidden" name="manage_checklist" value="1"><input type="text" name="new_item" class="form-control form-control-sm" placeholder="+ Tambah item checklist baru..."><button class="btn btn-sm btn-outline-primary"><i class="fas fa-plus"></i></button></form>
                </div>
                <?php endif; ?>
                <div class="card-body p-0">
                    <div class="progress" style="height: 4px;"><div class="progress-bar bg-success" style="width: <?= $progress ?>%"></div></div>
                    <ul class="list-group list-group-flush">
                        <?php foreach($checklists as $c): 
                            $bg = ''; 
                            if($c['approval_status']=='Approved') $bg='approved'; 
                            if($c['approval_status']=='Rejected') $bg='rejected'; 
                        ?>
                            <li class="list-group-item check-row <?= $bg ?> py-3">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div class="d-flex gap-3 w-100">
                                        <div class="mt-1"><input type="checkbox" class="form-check-input" onclick="location.href='?id=<?= $task_id ?>&action=toggle&item_id=<?= $c['id'] ?>'" <?= $c['is_checked']?'checked':'' ?> <?= ($c['approval_status']!==NULL)?'disabled':'' ?>></div>
                                        <div class="w-100">
                                            <div class="<?= $c['is_checked']?'text-decoration-line-through text-muted':'' ?>"><?= htmlspecialchars($c['item']) ?></div>
                                            <?php if(!empty($c['assignee_note'])): ?><div class="small text-primary mt-1 fst-italic bg-light p-1 rounded border border-light d-inline-block"><i class="fas fa-pen-alt me-1"></i> "<?= nl2br(htmlspecialchars($c['assignee_note'])) ?>"</div><?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 ms-2">
                                        <?php if($is_superior && $c['is_checked'] && $c['approval_status']===NULL): ?>
                                            <div class="btn-group btn-group-sm">
                                                <a href="?id=<?= $task_id ?>&action=approve_item&item_id=<?= $c['id'] ?>" class="btn btn-outline-success" title="Benar"><i class="fas fa-check"></i></a>
                                                <a href="?id=<?= $task_id ?>&action=reject_item&item_id=<?= $c['id'] ?>" class="btn btn-outline-danger" title="Salah/Revisi"><i class="fas fa-times"></i></a>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if($c['approval_status']=='Approved'): ?><i class="fas fa-check-double text-success"></i><?php endif; ?>
                                        <?php if($c['approval_status']=='Rejected'): ?><i class="fas fa-ban text-danger"></i><?php endif; ?>
                                        
                                        <?php if($is_superior && $task['status'] != 'Done'): ?>
                                            <form method="POST" onsubmit="return confirm('Hapus item ini?')"><input type="hidden" name="manage_checklist" value="1"><input type="hidden" name="delete_item_id" value="<?= $c['id'] ?>"><button class="btn btn-link text-muted btn-sm p-0 ms-2"><i class="fas fa-trash"></i></button></form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card shadow border-primary mb-3">
                <div class="card-body">
                    <h6 class="fw-bold mb-3"><i class="fas fa-gavel"></i> Panel Aksi</h6>
                    <?php 
                    // LOGIKA STAFF
                    if($is_subordinate && $task['status']!='Done' && $task['status']!='Review' && $task['status']!='Expired') {
                        if($can_submit_report) echo '<button onclick="openReportModal()" class="btn btn-warning w-100 fw-bold shadow-sm"><i class="fas fa-paper-plane"></i> Selesai & Lapor</button>';
                        else echo '<button disabled class="btn btn-secondary w-100"><i class="fas fa-lock"></i> Checklist Belum 100%</button>';
                    }
                    // LOGIKA ATASAN (VALIDASI & APPROVE)
                    elseif($is_superior && $task['status']=='Review') {
                        if ($boss_work_done) {
                            // TOMBOL BUKA MODAL CATATAN
                            echo '<div class="d-grid gap-2">';
                            echo '<button onclick="openApproveModal()" class="btn btn-success fw-bold text-white shadow-sm"><i class="fas fa-check-circle me-2"></i> Approve & Nilai</button>';
                            echo '</div>';
                        } else {
                            // TOMBOL MATI JIKA BELUM VALIDASI
                            echo '<div class="d-grid gap-2"><button disabled class="btn btn-secondary fw-bold"><i class="fas fa-lock me-2"></i> Approve & Nilai</button></div>';
                            echo '<div class="alert alert-warning small mt-2 mb-0"><i class="fas fa-exclamation-triangle"></i> <b>Validasi Wajib!</b><br>Mohon validasi (Centang/Silang) semua checklist di sebelah kiri terlebih dahulu. (Sisa: '.$pending_review_items.' item)</div>';
                        }
                    }
                    else echo '<div class="text-center text-muted small p-2 bg-light rounded">Status: <b>'.$task['status'].'</b></div>';
                    ?>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-white fw-bold"><i class="far fa-comments"></i> Diskusi & Log</div>
                <div class="card-body p-0 d-flex flex-column">
                    <div class="chat-box flex-grow-1" id="chatBox">
                        <?php foreach($chats as $c): ?>
                            <?php if(strpos($c['message'], '[SYSTEM ALERT]')!==false): ?><div class="d-flex justify-content-center"><div class="sys-alert"><div class="fw-bold small text-uppercase mb-1 opacity-75"><i class="fas fa-exclamation-triangle"></i> MANAGER ALERT</div><?= str_replace('[SYSTEM ALERT]','',$c['message']) ?><div class="text-end mt-1 opacity-75" style="font-size:0.65rem"><?= date('d M H:i', strtotime($c['created_at'])) ?></div></div></div>
                            <?php elseif(strpos($c['message'], '[SYSTEM]')!==false): ?><div class="d-flex justify-content-center"><div class="sys"><div class="fw-bold small text-uppercase mb-1 opacity-50"><i class="fas fa-info-circle"></i> System Log</div><?= str_replace('[SYSTEM]','',$c['message']) ?><div class="text-end text-muted mt-1" style="font-size:0.65rem"><?= date('d M H:i', strtotime($c['created_at'])) ?></div></div></div>
                            <?php else: ?><div class="d-flex flex-column <?= ($c['user_id']==$user_id)?'align-items-end':'align-items-start' ?>"><div class="bubble <?= ($c['user_id']==$user_id)?'me':'other' ?>"><small class="fw-bold d-block mb-1 <?= ($c['user_id']==$user_id)?'text-end text-success':'text-start text-primary' ?>"><?= htmlspecialchars($c['user_name']) ?></small><?= $c['message'] ?><small class="d-block text-end text-muted mt-1" style="font-size:0.6rem"><?= date('H:i', strtotime($c['created_at'])) ?></small></div></div><?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                    <div class="p-3 border-top bg-white">
                        <form method="POST" enctype="multipart/form-data" class="d-flex gap-2 align-items-center">
                            <input type="hidden" name="send_message" value="1">
                            <input type="file" name="chat_file" id="chatFile" class="d-none" onchange="this.form.submit()">
                            <button type="button" class="btn btn-light text-secondary border rounded-circle" style="width:40px;height:40px" onclick="document.getElementById('chatFile').click()"><i class="fas fa-paperclip"></i></button>
                            <input type="text" name="message" class="form-control rounded-pill px-3" placeholder="Tulis pesan..." autocomplete="off">
                            <button class="btn btn-primary rounded-circle" style="width:40px;height:40px"><i class="fas fa-paper-plane"></i></button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="reportModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-header bg-warning"><h5 class="modal-title fw-bold">Laporan Penyelesaian</h5></div>
                <div class="modal-body">
                    <input type="hidden" name="action_type" value="request_review">
                    <?php if($task['assigner_id'] == $task['assignee_id']): ?><div class="alert alert-info small mb-3"><i class="fas fa-info-circle"></i> Ini tugas mandiri. Pilih Atasan untuk mereview pekerjaan Anda.</div><div class="mb-3"><label class="fw-bold small">Kirim Laporan Ke:</label><select name="target_approver" class="form-select" required><option value="">-- Pilih Atasan --</option><?php foreach($bosses as $b): ?><option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
                    <div class="mb-3"><label class="fw-bold small">Upload Bukti (Bisa Pilih Banyak)</label><input type="file" name="report_files[]" class="form-control" multiple><div class="form-text" style="font-size:0.7rem">Tekan Ctrl + Klik untuk memilih lebih dari 1 file.</div></div>
                    <div class="mb-3 bg-light p-2 rounded border"><label class="fw-bold small mb-2 d-block">Catatan per Item Checklist <span class="text-danger">*</span>:</label><?php foreach($checklists as $c): ?><div class="mb-2"><small class="text-muted d-block"><i class="fas fa-check-square"></i> <?= htmlspecialchars($c['item']) ?></small><textarea name="chk_notes[<?= $c['id'] ?>]" class="form-control form-control-sm" rows="2" placeholder="Keterangan hasil (Bisa enter)..." required><?= htmlspecialchars($c['assignee_note']??'') ?></textarea></div><?php endforeach; ?></div>
                    <div class="mb-3"><label class="fw-bold small">Catatan Akhir <span class="text-danger">*</span></label><textarea name="decision_note" class="form-control" rows="2" placeholder="Rangkuman singkat pengerjaan..." required></textarea></div>
                </div>
                <div class="modal-footer"><button class="btn btn-primary w-100">Kirim Laporan</button></div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="approveModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title fw-bold"><i class="fas fa-check-circle me-2"></i> Konfirmasi Approval</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action_type" value="approve">
                    
                    <div class="alert alert-success bg-opacity-10 border-success small mb-3">
                        <i class="fas fa-info-circle me-1"></i> Nilai akan dihitung <b>otomatis</b> berdasarkan jumlah item checklist yang Anda validasi (Approve).
                    </div>

                    <div class="mb-3">
                        <label class="fw-bold small text-uppercase text-muted">Catatan Feedback / Apresiasi</label>
                        <textarea name="decision_note" class="form-control" rows="3" placeholder="Contoh: Kerja bagus, tingkatkan lagi..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success fw-bold px-4">
                        <i class="fas fa-save me-1"></i> Simpan & Selesai
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-danger text-white"><h5 class="modal-title fw-bold">Tolak / Revisi</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <input type="hidden" name="action_type" value="reject">
                    <label class="fw-bold small">Alasan Penolakan <span class="text-danger">*</span></label>
                    <textarea name="decision_note" class="form-control" rows="3" required placeholder="Jelaskan bagian mana yang perlu diperbaiki..."></textarea>
                </div>
                <div class="modal-footer"><button class="btn btn-danger w-100">Kirim Revisi</button></div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    var chatBox = document.getElementById('chatBox'); chatBox.scrollTop = chatBox.scrollHeight;
    
    var rModal = new bootstrap.Modal(document.getElementById('reportModal'));
    var aModal = new bootstrap.Modal(document.getElementById('approveModal'));
    var jModal = new bootstrap.Modal(document.getElementById('rejectModal'));
    
    function openReportModal() { rModal.show(); }
    function openApproveModal() { aModal.show(); }
    function openRejectModal() { jModal.show(); }
</script>
</body>
</html>