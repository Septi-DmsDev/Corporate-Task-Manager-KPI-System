<?php
// kpi_proses/kpi_approval.php - V4.7 (FK Error Resolved)
session_start();
require_once '../db_config.php';
require_once '../functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role_level'] > 3) { 
    echo "<script>alert('Akses Ditolak!'); window.location='../dashboard.php';</script>"; exit; 
}

$user_id = $_SESSION['user_id'];
$role_level = $_SESSION['role_level'];
$subs = get_direct_subordinates($conn, $user_id);

$selected_uid = $_GET['uid'] ?? ($subs[0]['id'] ?? 0);
$default_date = date('Y-m-d', strtotime("-1 day")); 
$selected_date = $_GET['date'] ?? $default_date;

$deadline_timestamp = strtotime($selected_date . ' +1 day 09:00:00');
$is_locked = (time() > $deadline_timestamp) && ($role_level != 0);

if ($is_locked) {
    try {
        $individual_key = 'kpi_extend_date_' . $user_id; 
        $sql_ext = "SELECT COUNT(*) FROM system_settings WHERE setting_key IN ('kpi_extend_date', ?) AND setting_value = ? AND is_active = 1";
        $stmt_ext = $conn->prepare($sql_ext);
        $stmt_ext->execute([$individual_key, date('Y-m-d')]);
        if ($stmt_ext->fetchColumn() > 0) $is_locked = false; 
    } catch (PDOException $e) {}
}

// --- 3. HANDLE KENDALI ABSENSI (LIBUR / ALPHA) ---
if (isset($_POST['mark_attendance'])) {
    if ($is_locked) { echo "<script>alert('Waktu habis.'); window.history.back();</script>"; exit; }
    
    $att_status = $_POST['attendance_status']; 
    $att_key = 'att_' . $selected_date . '_' . $selected_uid; // Format Key Unik
    
    if ($att_status == 'Libur' || $att_status == 'Alpha') {
        // Tanamkan Flag Kehadiran di system_settings
        $sql = "INSERT INTO system_settings (setting_key, setting_value, is_active) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE setting_value=?";
        $conn->prepare($sql)->execute([$att_key, $att_status, $att_status]);
        
        if ($att_status == 'Libur') {
            // Hapus laporan jobdesk (jika ada yang terlanjur masuk)
            $conn->prepare("DELETE FROM kpi_daily_report WHERE user_id=? AND date=?")->execute([$selected_uid, $selected_date]);
        } elseif ($att_status == 'Alpha') {
            // HUKUMAN: Auto-Reject (-2) untuk semua jobdesk aktif dengan ID asli
            $masters = $conn->query("SELECT id FROM kpi_jobdesk_master WHERE user_id=$selected_uid AND is_active=1")->fetchAll();
            foreach($masters as $m) {
                $jid = $m['id'];
                $cek = $conn->prepare("SELECT id FROM kpi_daily_report WHERE user_id=? AND jobdesk_id=? AND date=?");
                $cek->execute([$selected_uid, $jid, $selected_date]);
                if(!$cek->fetch()) {
                    $ins = $conn->prepare("INSERT INTO kpi_daily_report (user_id, jobdesk_id, date, status, notes, approval_status, approval_score, approved_by, approved_at) VALUES (?, ?, ?, 'Not Done', 'Auto-Reject (Mangkir/Alpha)', 'Rejected', -2, ?, NOW())");
                    $ins->execute([$selected_uid, $jid, $selected_date, $user_id]);
                } else {
                    $upd = $conn->prepare("UPDATE kpi_daily_report SET status='Not Done', notes='Auto-Reject (Mangkir/Alpha)', approval_status='Rejected', approval_score=-2, approved_by=?, approved_at=NOW() WHERE user_id=? AND jobdesk_id=? AND date=?");
                    $upd->execute([$user_id, $selected_uid, $jid, $selected_date]);
                }
            }
        }
    } else if ($att_status == 'Normal') {
        $conn->prepare("DELETE FROM system_settings WHERE setting_key=?")->execute([$att_key]);
    }
    header("Location: kpi_approval.php?uid=$selected_uid&date=$selected_date&success=1"); exit;
}

// --- 4. HANDLE SUBMIT NILAI JOBDESK NORMAL ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_approval'])) {
    if ($is_locked) { echo "<script>alert('Waktu habis.'); window.history.back();</script>"; exit; }
    $scores = $_POST['score'] ?? []; 
    foreach ($scores as $jid => $val) {
        $status_text = 'Neutral'; if ($val == 1) $status_text = 'Approved'; if ($val == -2) $status_text = 'Rejected';
        $cek = $conn->prepare("SELECT id FROM kpi_daily_report WHERE user_id=? AND jobdesk_id=? AND date=?");
        $cek->execute([$selected_uid, $jid, $selected_date]);
        $row = $cek->fetch();
        if($row) {
            $conn->prepare("UPDATE kpi_daily_report SET approval_status=?, approval_score=?, approved_by=?, approved_at=NOW() WHERE id=?")->execute([$status_text, $val, $user_id, $row['id']]);
        }
    }
    header("Location: kpi_approval.php?uid=$selected_uid&date=$selected_date&success=1"); exit;
}

// --- 5. AMBIL DATA ---
$attendance_flag = 'Belum Ada Info';
if ($selected_uid) {
    // Cek Flag Kehadiran di system_settings
    $att_key = 'att_' . $selected_date . '_' . $selected_uid;
    $stmt_att = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key=?");
    $stmt_att->execute([$att_key]);
    $att_val = $stmt_att->fetchColumn();
    if ($att_val) $attendance_flag = $att_val;

    $masters = $conn->query("SELECT * FROM kpi_jobdesk_master WHERE user_id=$selected_uid AND is_active=1")->fetchAll();
    // Tarik data normal
    $reports = $conn->query("SELECT jobdesk_id, status, notes, approval_status, approval_score, created_at FROM kpi_daily_report WHERE user_id=$selected_uid AND date='$selected_date'")->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_UNIQUE);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Approval KPI Harian</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="kpi_style.css">
    <style>
        .staff-report-box { background: #f8f9fa; padding: 12px; border-radius: 8px; border-left: 4px solid #0d6efd; font-size: 0.9rem; margin-top: 10px; }
        .locked-overlay { position: relative; opacity: 0.6; pointer-events: none; filter: grayscale(100%); }
        .btn-check:checked + .btn-outline-success, .btn-check:active + .btn-outline-success { background-color: #198754 !important; color: white !important; box-shadow: 0 4px 6px rgba(25, 135, 84, 0.3); transform: scale(1.05); }
        .btn-check:checked + .btn-outline-danger, .btn-check:active + .btn-outline-danger { background-color: #dc3545 !important; color: white !important; box-shadow: 0 4px 6px rgba(220, 53, 69, 0.3); transform: scale(1.05); }
        .btn-group .btn { border-radius: 50px; margin: 0 2px; border-width: 1px; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; }
    </style>
</head>
<body class="bg-light">

<div class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div><h3 class="fw-bold text-dark"><i class="fas fa-check-double text-primary me-2"></i> Approval KPI</h3><p class="text-muted mb-0">Validasi kinerja harian tim Anda.</p></div>
        <a href="index.php" class="btn btn-outline-secondary btn-modern rounded-pill"><i class="fas fa-arrow-left me-1"></i> Dashboard</a>
    </div>

    <?php if($is_locked): ?>
        <div class="alert alert-danger shadow-sm border-0 d-flex align-items-center mb-4"><i class="fas fa-lock fa-2x me-3"></i><div><h5 class="fw-bold mb-0">Penilaian Terkunci!</h5><small>Batas waktu validasi telah lewat. Hubungi <b>Super Admin</b>.</small></div></div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-md-4">
            <div class="kpi-card mb-3">
                <div class="card-header-clean bg-white"><span class="text-uppercase small text-muted fw-bold ls-1">Filter</span></div>
                <div class="card-body">
                    <form method="GET">
                        <input type="hidden" name="uid" value="<?= $selected_uid ?>">
                        <label class="small fw-bold mb-1">Tanggal Laporan</label>
                        <input type="date" name="date" class="form-control mb-2" value="<?= $selected_date ?>" onchange="this.form.submit()" max="<?= date('Y-m-d') ?>">
                    </form>
                </div>
            </div>

            <div class="kpi-card">
                <div class="card-header-clean bg-white"><span class="text-uppercase small text-muted fw-bold ls-1">Tim Saya</span></div>
                <div class="list-group list-group-flush">
                    <?php foreach($subs as $s): ?>
                        <a href="?uid=<?= $s['id'] ?>&date=<?= $selected_date ?>" class="list-group-item list-group-item-action user-list-item d-flex justify-content-between align-items-center <?= ($selected_uid==$s['id'])?'active':'' ?>">
                            <div><div class="fw-bold"><?= htmlspecialchars($s['name']) ?></div><small style="font-size:0.75rem; opacity:0.8;"><?= htmlspecialchars($s['role_name'] ?? 'Staff') ?></small></div>
                            <i class="fas fa-chevron-right small opacity-50"></i>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="col-md-8">
            <?php if($selected_uid && !empty($masters)): ?>
            
            <div class="card mb-4 shadow-sm border-0 <?= $is_locked ? 'locked-overlay' : '' ?>">
                <div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div>
                        <h6 class="fw-bold mb-1"><i class="fas fa-calendar-check me-2 text-primary"></i> Status Presensi: 
                            <?php if($attendance_flag == 'Libur'): ?><span class="badge bg-info">🏖️ Libur (Dikecualikan)</span>
                            <?php elseif($attendance_flag == 'Alpha'): ?><span class="badge bg-danger">🚨 Alpha (Mangkir)</span>
                            <?php elseif($attendance_flag == 'Hadir'): ?><span class="badge bg-success">Hadir (Isi Komitmen)</span>
                            <?php else: ?><span class="badge bg-secondary">Normal / Belum Ada Info</span><?php endif; ?>
                        </h6>
                        <small class="text-muted" style="font-size: 0.8rem;">Gunakan tombol di samping jika staf tidak mengisi laporan harian.</small>
                    </div>
                    <form method="POST" class="d-flex gap-2 flex-wrap">
                        <input type="hidden" name="attendance_status" id="att_status_val" value="">
                        <?php if($attendance_flag != 'Libur'): ?>
                            <button type="submit" name="mark_attendance" class="btn btn-outline-info btn-sm" onclick="document.getElementById('att_status_val').value='Libur'; return confirm('Tandai sebagai Hari Libur? Ini akan menghapus kewajiban poin KPI staf hari ini.');"><i class="fas fa-umbrella-beach"></i> Liburkan</button>
                        <?php endif; ?>
                        <?php if($attendance_flag != 'Alpha'): ?>
                            <button type="submit" name="mark_attendance" class="btn btn-outline-danger btn-sm" onclick="document.getElementById('att_status_val').value='Alpha'; return confirm('Tandai Alpha? Seluruh jobdesk akan di-Reject (-2) secara otomatis.');"><i class="fas fa-user-times"></i> Alpha</button>
                        <?php endif; ?>
                        <?php if($attendance_flag == 'Libur' || $attendance_flag == 'Alpha'): ?>
                            <button type="submit" name="mark_attendance" class="btn btn-outline-secondary btn-sm" onclick="document.getElementById('att_status_val').value='Normal'; return confirm('Kembalikan status hari ini menjadi Normal?');"><i class="fas fa-undo"></i> Reset</button>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <?php if($attendance_flag == 'Libur'): ?>
                <div class="alert alert-info border-0 shadow-sm p-5 text-center rounded-3">
                    <i class="fas fa-cocktail fa-3x mb-3 text-info opacity-75"></i>
                    <h5 class="fw-bold">Hari Libur Ditetapkan</h5>
                    <p class="text-muted mb-0">Tidak ada validasi jobdesk yang perlu dilakukan. Sistem tidak akan menghitung hari ini ke dalam rapor KPI bulanan staf bersangkutan.</p>
                </div>
            <?php else: ?>
                <form method="POST">
                    <div class="<?= $is_locked ? 'locked-overlay' : '' ?>">
                        <div class="kpi-card mb-4 shadow-sm">
                            <div class="card-header-clean bg-white d-flex justify-content-between align-items-center py-3">
                                <span class="fw-bold text-primary"><i class="fas fa-list-alt me-2"></i> Form Validasi Pekerjaan</span>
                                <span class="badge bg-light text-dark border"><?= count($masters) ?> Jobdesk</span>
                            </div>
                            
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="bg-light"><tr><th class="ps-4 py-3">Detail Pekerjaan</th><th class="text-center" width="180">Keputusan</th></tr></thead>
                                    <tbody>
                                        <?php 
                                        $total_potential = count($masters) * 1; $current_score = 0;
                                        foreach($masters as $m): 
                                            $rpt = $reports[$m['id']] ?? null;
                                            $val = $rpt ? $rpt['approval_score'] : 0;
                                            $current_score += ($val > 0 ? $val : 0); 
                                        ?>
                                        <tr>
                                            <td class="ps-4 py-3">
                                                <div class="fw-bold text-dark"><?= htmlspecialchars($m['task_name']) ?></div>
                                                <small class="text-muted d-block mb-2"><?= htmlspecialchars($m['description']) ?></small>
                                                
                                                <div class="staff-report-box">
                                                    <?php if($rpt): ?>
                                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                                            <span class="badge <?= ($rpt['status']=='Done')?'bg-success':(($rpt['status']=='Issue')?'bg-danger':'bg-warning text-dark') ?> rounded-pill px-2" style="font-size:0.7rem"><?= $rpt['status'] ?></span>
                                                            <small class="text-muted" style="font-size:0.7rem"><i class="far fa-clock me-1"></i> <?= date('H:i', strtotime($rpt['created_at'])) ?></small>
                                                        </div>
                                                        <div class="text-dark fst-italic">"<?= htmlspecialchars($rpt['notes'] ?: '-') ?>"</div>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary opacity-50"><i class="fas fa-exclamation-circle me-1"></i> Belum Lapor</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <?php if($rpt): ?>
                                                    <div class="btn-group" role="group">
                                                        <input type="radio" class="btn-check" name="score[<?= $m['id'] ?>]" id="approve_<?= $m['id'] ?>" value="1" <?= $val == 1 ? 'checked' : '' ?> autocomplete="off">
                                                        <label class="btn btn-outline-success" for="approve_<?= $m['id'] ?>" data-bs-toggle="tooltip" title="Terima (+1)"><i class="fas fa-check"></i></label>
                                                        <input type="radio" class="btn-check d-none" name="score[<?= $m['id'] ?>]" id="neutral_<?= $m['id'] ?>" value="0" <?= $val == 0 ? 'checked' : '' ?> autocomplete="off">
                                                        <input type="radio" class="btn-check" name="score[<?= $m['id'] ?>]" id="reject_<?= $m['id'] ?>" value="-2" <?= $val == -2 ? 'checked' : '' ?> autocomplete="off">
                                                        <label class="btn btn-outline-danger" for="reject_<?= $m['id'] ?>" data-bs-toggle="tooltip" title="Tolak (-2)"><i class="fas fa-times"></i></label>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="badge bg-light text-muted border px-3 py-2 shadow-sm"><i class="fas fa-user-clock me-1"></i> Tunggu Laporan</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <div class="card-footer bg-white p-4 sticky-bottom border-top">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div><small class="text-muted d-block text-uppercase fw-bold ls-1" style="font-size:0.7rem">Estimasi Skor:</small><span class="fw-bold fs-4 text-primary"><?= $current_score ?></span> <span class="text-muted">/ <?= $total_potential ?></span></div>
                                    <button type="submit" name="save_approval" class="btn btn-primary btn-modern shadow px-5 py-2 fw-bold rounded-pill" <?= $is_locked?'disabled':'' ?>><i class="fas fa-save me-2"></i> Simpan Penilaian</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
            
            <?php else: ?>
                <div class="kpi-card p-5 text-center shadow-sm"><div class="bg-light d-inline-block rounded-circle p-4 mb-3"><i class="fas fa-user-clock fa-3x text-secondary"></i></div><h5 class="fw-bold text-dark">Siap Menilai?</h5><p class="text-muted">Silakan pilih personil di samping kiri untuk memulai validasi.</p></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) { return new bootstrap.Tooltip(tooltipTriggerEl) })
</script>
</body>
</html>