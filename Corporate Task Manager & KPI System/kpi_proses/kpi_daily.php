<?php
// kpi_proses/kpi_daily.php - V4.4 (Foreign Key Error Fix)
session_start();
require_once '../db_config.php';
require_once '../functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../index.php"); exit; }
$user_id = $_SESSION['user_id'];
$today = date('Y-m-d');

// --- 0. SILENT AJAX: CATAT KOMITMEN KEHADIRAN (FIXED) ---
if (isset($_POST['set_hadir'])) {
    $att_key = 'att_' . $today . '_' . $user_id;
    // Simpan ke system_settings untuk menghindari Foreign Key Error
    $sql = "INSERT INTO system_settings (setting_key, setting_value, is_active) VALUES (?, 'Hadir', 1) ON DUPLICATE KEY UPDATE setting_value='Hadir'";
    $conn->prepare($sql)->execute([$att_key]);
    exit;
}

$msg = $_SESSION['flash_msg'] ?? "";
unset($_SESSION['flash_msg']);

// --- 1. HANDLE SUBMIT ---
if (isset($_POST['submit_report'])) {
    $jid = $_POST['job_id'];
    $stat = $_POST['status'];
    $note = trim($_POST['notes']);
    
    $cek = $conn->prepare("SELECT id, status, notes, approval_status FROM kpi_daily_report WHERE user_id=? AND jobdesk_id=? AND date=?");
    $cek->execute([$user_id, $jid, $today]);
    $existing = $cek->fetch();
    
    if ($existing && $existing['approval_status'] != 'Pending') {
        $_SESSION['flash_msg'] = "<div class='alert alert-danger py-2 small mb-3'>🔒 Data sudah dinilai atasan, tidak bisa diubah.</div>";
    } else {
        if($existing) {
            if ($existing['status'] === $stat && $existing['notes'] === $note) {
                $_SESSION['flash_msg'] = "<div class='alert alert-warning py-2 small mb-3 border-0'>⚠ Tidak ada perubahan data.</div>";
            } else {
                $conn->prepare("UPDATE kpi_daily_report SET status=?, notes=?, created_at=NOW() WHERE id=?")->execute([$stat, $note, $existing['id']]);
                $_SESSION['flash_msg'] = "<div class='alert alert-success py-2 small mb-3 border-0'>✅ Data diperbarui!</div>";
            }
        } else {
            $conn->prepare("INSERT INTO kpi_daily_report (user_id, jobdesk_id, date, status, notes) VALUES (?, ?, ?, ?, ?)")->execute([$user_id, $jid, $today, $stat, $note]);
            $_SESSION['flash_msg'] = "<div class='alert alert-success py-2 small mb-3 border-0'>✅ Laporan tersimpan!</div>";
        }
    }
    header("Location: kpi_daily.php"); exit;
}

// --- 2. AMBIL DATA ---
$masters = $conn->query("SELECT * FROM kpi_jobdesk_master WHERE user_id=$user_id AND is_active=1")->fetchAll();
// Ambil Status Absensi
$att_key = 'att_' . $today . '_' . $user_id;
$stmt_att = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key=?");
$stmt_att->execute([$att_key]);
$attendance_today = $stmt_att->fetchColumn();

$reports = $conn->query("SELECT jobdesk_id, status, notes, id, approval_status FROM kpi_daily_report WHERE user_id=$user_id AND date='$today'")->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_UNIQUE);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Monitoring Harian</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="kpi_style.css">
    <style>
        .row-todo { background-color: #fff9e6; border-left: 5px solid #ffc107 !important; }
        .row-done { background-color: #f0fff4; border-left: 5px solid #198754 !important; }
        .row-issue { background-color: #fff5f5; border-left: 5px solid #dc3545 !important; }
        .row-notdone { background-color: #f8f9fa; border-left: 5px solid #6c757d !important; }
        .locked-row { opacity: 0.7; pointer-events: none; background-color: #e9ecef; }
    </style>
</head>
<body>

<div class="modal fade" id="affirmationModal" data-bs-backdrop="static" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-body text-center p-5">
                <i class="fas fa-rocket fa-4x text-primary mb-3"></i>
                <h4 class="fw-bold">Siap Produktif Hari Ini?</h4>
                <p class="text-muted mb-4">Pastikan Anda mengisi laporan jobdesk dengan jujur dan tepat waktu (sebelum 24:00).</p>
                <button id="btnCommit" type="button" class="btn btn-primary w-100 rounded-pill fw-bold py-2" data-bs-dismiss="modal">🚀 Saya Siap & Berkomitmen</button>
            </div>
        </div>
    </div>
</div>

<div class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-end mb-4">
        <div>
            <h3 class="fw-bold text-dark"><i class="fas fa-clipboard-check text-success me-2"></i> Monitoring Harian</h3>
            <p class="text-muted mb-0"><i class="far fa-calendar-alt me-1"></i> Tanggal: <span class="fw-bold text-dark"><?= date('d F Y') ?></span></p>
        </div>
        <a href="index.php" class="btn btn-outline-secondary btn-modern rounded-pill"><i class="fas fa-arrow-left me-1"></i> Kembali</a>
    </div>

    <?= $msg ?>

    <?php if($attendance_today == 'Libur'): ?>
        <div class="alert alert-info text-center py-5 shadow-sm border-0 rounded-4">
            <i class="fas fa-umbrella-beach fa-4x text-info opacity-50 mb-3"></i>
            <h4 class="fw-bold">Hari Libur</h4>
            <p class="text-muted mb-0">Atasan Anda menetapkan hari ini sebagai hari libur. Selamat beristirahat!</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <?php foreach($masters as $m): ?>
                <form id="form_kpi_<?= $m['id'] ?>" method="POST"><input type="hidden" name="job_id" value="<?= $m['id'] ?>"></form>
            <?php endforeach; ?>

            <table class="table table-custom w-100">
                <thead>
                    <tr style="background: transparent;">
                        <th class="ps-3 text-muted text-uppercase small ls-1">Jobdesk</th>
                        <th width="200" class="text-muted text-uppercase small ls-1">Status Anda</th>
                        <th class="text-muted text-uppercase small ls-1">Keterangan</th>
                        <th width="80" class="text-end pe-3 text-muted text-uppercase small ls-1">Simpan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($masters) > 0): foreach($masters as $m): 
                        $rpt = $reports[$m['id']] ?? null;
                        $row_class = 'row-todo'; $current_status = 'Not Done'; $is_locked = false;

                        if($rpt) {
                            $current_status = $rpt['status'];
                            if($rpt['status']=='Done') $row_class = 'row-done';
                            elseif($rpt['status']=='Not Done') $row_class = 'row-notdone';
                            elseif($rpt['status']=='Issue') $row_class = 'row-issue';

                            if($rpt['approval_status'] != 'Pending') $is_locked = true;
                        }
                    ?>
                        <tr class="<?= $row_class ?> <?= $is_locked ? 'locked-row' : '' ?>">
                            <td class="ps-3 py-3">
                                <div class="fw-bold text-dark"><?= htmlspecialchars($m['task_name']) ?></div>
                                <small class="text-muted d-block mt-1"><i class="fas fa-info-circle me-1" style="font-size:0.7rem"></i><?= htmlspecialchars($m['description']) ?></small>
                                <?php if(!$rpt): ?><span class="badge bg-warning text-dark mt-2 shadow-sm">Belum Lapor</span>
                                <?php else: ?>
                                    <?php if($rpt['approval_status'] == 'Approved'): ?><span class="badge bg-success mt-2"><i class="fas fa-check-double"></i> Dinilai: +1</span>
                                    <?php elseif($rpt['approval_status'] == 'Rejected'): ?><span class="badge bg-danger mt-2"><i class="fas fa-times-circle"></i> Dinilai: -2</span>
                                    <?php elseif($rpt['approval_status'] == 'Neutral'): ?><span class="badge bg-secondary mt-2"><i class="fas fa-minus-circle"></i> Dinilai: 0</span>
                                    <?php else: ?><span class="badge bg-info text-dark mt-2">Menunggu Review</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            
                            <td class="align-middle">
                                <select name="status" form="form_kpi_<?= $m['id'] ?>" class="form-select form-select-sm shadow-sm border-0 fw-bold" <?= $is_locked ? 'disabled' : '' ?>>
                                    <option value="Not Done" <?= ($current_status=='Not Done')?'selected':'' ?>>⏳ Belum / Proses</option>
                                    <option value="Done" <?= ($current_status=='Done')?'selected':'' ?>>✅ Selesai</option>
                                    <option value="Issue" <?= ($current_status=='Issue')?'selected':'' ?>>⚠️ Ada Kendala</option>
                                </select>
                            </td>
                            <td class="align-middle"><input type="text" name="notes" form="form_kpi_<?= $m['id'] ?>" class="form-control form-control-sm border-0 shadow-sm" placeholder="Catatan..." value="<?= htmlspecialchars($rpt['notes']??'') ?>" <?= $is_locked ? 'readonly' : '' ?>></td>
                            <td class="text-end align-middle pe-3">
                                <?php if(!$is_locked): ?>
                                <button type="submit" name="submit_report" form="form_kpi_<?= $m['id'] ?>" class="btn btn-primary btn-sm rounded-circle shadow hover-scale" style="width: 40px; height: 40px;" onclick="this.innerHTML='<i class=\'fas fa-spinner fa-spin\'></i>';"><i class="fas fa-save"></i></button>
                                <?php else: ?><i class="fas fa-lock text-muted opacity-50"></i><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="4" class="text-center py-5 text-muted">Tidak ada jobdesk aktif.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const today = new Date().toISOString().split('T')[0]; 
        const lastSeen = localStorage.getItem('kpi_affirmation_date');
        if (lastSeen !== today) {
            var myModal = new bootstrap.Modal(document.getElementById('affirmationModal'));
            myModal.show();
        }
        const btn = document.getElementById('btnCommit');
        if(btn) {
            btn.addEventListener('click', function() { 
                localStorage.setItem('kpi_affirmation_date', today); 
                fetch('kpi_daily.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'set_hadir=1' });
            });
        }
    });
</script>
</body>
</html>