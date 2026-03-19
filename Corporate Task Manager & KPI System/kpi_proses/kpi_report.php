<?php
// kpi_proses/kpi_report.php - V5.4 (Attendance from System Settings)
session_start();
require_once '../db_config.php';
require_once '../functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../login.php"); exit; }
$user_id = $_SESSION['user_id'];
$role_level = $_SESSION['role_level'];

$month_input = $_GET['month'] ?? date('Y-m'); 
$start_date = $month_input . '-01';
$end_date = date('Y-m-t', strtotime($start_date));

$selected_uid = $_GET['uid'] ?? $user_id;
if ($role_level > 3 && $selected_uid != $user_id) { $selected_uid = $user_id; }

$subs = [];
if ($role_level <= 3) {
    $subs = get_direct_subordinates($conn, $user_id);
    array_unshift($subs, ['id' => $user_id, 'name' => 'Saya Sendiri (' . $_SESSION['user_name'] . ')', 'role_name' => 'Me']);
}

$stmt_u = $conn->prepare("SELECT name, role_id, edu_target FROM users WHERE id=?");
$stmt_u->execute([$selected_uid]);
$u_data = $stmt_u->fetch();
$selected_name = $u_data['name'];
$edu_target = $u_data['edu_target'] ?: 4; 

$daily_data = [];
$stats = ['job_count' => 0, 'job_done' => 0, 'job_issue' => 0, 'job_points' => 0, 'edu_points' => 0, 'edu_count' => 0];

// A. DATA JOBDESK
$sql_job = "SELECT r.*, m.task_name, m.description FROM kpi_daily_report r JOIN kpi_jobdesk_master m ON r.jobdesk_id = m.id WHERE r.user_id = ? AND r.date BETWEEN ? AND ? ORDER BY r.date DESC";
$stmt_j = $conn->prepare($sql_job);
$stmt_j->execute([$selected_uid, $start_date, $end_date]);
$jobs = $stmt_j->fetchAll(PDO::FETCH_ASSOC);

foreach ($jobs as $j) {
    $date = $j['date'];
    if (!isset($daily_data[$date])) {
        $daily_data[$date] = ['date'=>$date, 'job_total'=>0, 'job_done'=>0, 'job_score'=>0, 'edu_score'=>0, 'jobs'=>[], 'edus'=>[], 'attendance'=>'Normal'];
    }
    $daily_data[$date]['jobs'][] = $j;
    $daily_data[$date]['job_total']++;
    $daily_data[$date]['job_score'] += $j['approval_score'];
    $stats['job_count']++;
    $stats['job_points'] += $j['approval_score'];
    if ($j['status'] == 'Done') { $daily_data[$date]['job_done']++; $stats['job_done']++; } elseif ($j['status'] == 'Issue' || $j['status'] == 'Not Done') { $stats['job_issue']++; }
}

// B. DATA EDUKASI
$sql_edu = "SELECT * FROM kpi_education WHERE user_id = ? AND date BETWEEN ? AND ? ORDER BY date DESC";
$stmt_e = $conn->prepare($sql_edu);
$stmt_e->execute([$selected_uid, $start_date, $end_date]);
$edus = $stmt_e->fetchAll(PDO::FETCH_ASSOC);

foreach ($edus as $e) {
    $date = $e['date'];
    if (!isset($daily_data[$date])) {
        $daily_data[$date] = ['date'=>$date, 'job_total'=>0, 'job_done'=>0, 'job_score'=>0, 'edu_score'=>0, 'jobs'=>[], 'edus'=>[], 'attendance'=>'Normal'];
    }
    $daily_data[$date]['edus'][] = $e;
    $daily_data[$date]['edu_score'] += $e['points'];
    $stats['edu_points'] += $e['points'];
    $stats['edu_count']++;
}

// C. DATA ABSENSI DARI SYSTEM SETTINGS (ANTI ERROR)
$sql_att = "SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE ?";
$stmt_att = $conn->prepare($sql_att);
$stmt_att->execute(["att_%_$selected_uid"]);
$attendances_raw = $stmt_att->fetchAll(PDO::FETCH_ASSOC);

foreach ($attendances_raw as $ar) {
    // Format setting_key = att_YYYY-MM-DD_UID. Kita potong 10 karakter setelah 'att_'
    $date = substr($ar['setting_key'], 4, 10);
    // Pastikan tanggalnya masuk dalam rentang bulan yang dipilih
    if ($date >= $start_date && $date <= $end_date) {
        if (!isset($daily_data[$date])) {
            $daily_data[$date] = ['date'=>$date, 'job_total'=>0, 'job_done'=>0, 'job_score'=>0, 'edu_score'=>0, 'jobs'=>[], 'edus'=>[], 'attendance'=>$ar['setting_value']];
        } else {
            $daily_data[$date]['attendance'] = $ar['setting_value'];
        }
    }
}

krsort($daily_data);

// D. LOGIKA FINAL
$active_days = 0;
foreach ($daily_data as $d) {
    if ($d['attendance'] !== 'Libur') {
        if ($d['job_total'] > 0 || !empty($d['edus']) || $d['attendance'] === 'Alpha' || $d['attendance'] === 'Hadir') {
            $active_days++;
        }
    }
}

$max_job = $stats['job_count']; 
$max_edu = $active_days * $edu_target; 
$total_score = $stats['job_points'] + $stats['edu_points'];
$total_max = $max_job + $max_edu;
$final_kpi = ($total_max > 0) ? round(($total_score / $total_max) * 100, 1) : 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Bulanan KPI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="kpi_style.css">
    <style>
        .bg-soft-success { background-color: rgba(25, 135, 84, 0.15); color: #198754; }
        .accordion-button:not(.collapsed) { background-color: #f8f9fa; color: #0d6efd; box-shadow: none; }
        .img-thumb { width: 60px; height: 60px; object-fit: cover; border-radius: 8px; cursor: pointer; transition: transform 0.2s; border: 1px solid #dee2e6; }
        .img-thumb:hover { transform: scale(1.1); z-index: 2; }
    </style>
</head>
<body class="bg-light">

<div class="container mt-4 mb-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h4 class="fw-bold text-dark mb-0">Laporan Kinerja Bulanan</h4>
            <p class="text-muted small mb-0">Periode: <b><?= date('F Y', strtotime($start_date)) ?></b> &bull; Personil: <b><?= htmlspecialchars($selected_name) ?></b></p>
        </div>
        
        <form method="GET" class="d-flex gap-2 bg-white p-2 rounded shadow-sm border">
            <?php if($role_level <= 3): ?>
            <select name="uid" class="form-select form-select-sm border-0 bg-light fw-bold" onchange="this.form.submit()">
                <?php foreach($subs as $s): ?>
                    <option value="<?= $s['id'] ?>" <?= $selected_uid == $s['id'] ? 'selected' : '' ?>><?= htmlspecialchars($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="vr"></div>
            <?php else: ?>
                <input type="hidden" name="uid" value="<?= $user_id ?>">
            <?php endif; ?>
            <input type="month" name="month" class="form-control form-control-sm border-0" value="<?= $month_input ?>" onchange="this.form.submit()">
            <a href="index.php" class="btn btn-sm btn-light text-secondary"><i class="fas fa-arrow-left"></i></a>
        </form>
    </div>

    <div class="card shadow-sm border-0 mb-4 bg-dark text-light" style="border-radius: 15px; overflow: hidden;">
        <div class="card-body p-4 p-md-5">
            <h5 class="fw-bold text-warning mb-4"><i class="fas fa-calculator me-2"></i> Formula Perhitungan KPI Akhir</h5>
            
            <div class="row align-items-center g-4">
                <div class="col-md-7">
                    <ul class="list-unstyled mb-0" style="font-size: 1.1rem; line-height: 2;">
                        <li><i class="fas fa-circle text-primary me-2" style="font-size: 0.6rem;"></i> <b>Indikator 1 (Jobdesk Rutin)</b>: Dapat <b class="text-info fs-5"><?= $stats['job_points'] ?></b> <span class="text-muted">(dari max <?= $max_job ?>)</span></li>
                        <li><i class="fas fa-circle text-success me-2" style="font-size: 0.6rem;"></i> <b>Indikator 2 (Edukasi Harian)</b>: Dapat <b class="text-info fs-5"><?= $stats['edu_points'] ?></b> <span class="text-muted">(dari max <?= $max_edu ?>)</span> <br><span class="small text-muted fst-italic ms-4">&rdsh; <?= $active_days ?> Hari Kerja Aktif &times; <?= $edu_target ?> Target Poin</span></li>
                        <li><hr class="border-secondary my-2"></li>
                        <li><i class="fas fa-check me-2 text-warning"></i> <b>Total Skor</b>: (<?= $stats['job_points'] ?> + <?= $stats['edu_points'] ?>) = <b class="text-warning fs-5"><?= $total_score ?></b></li>
                        <li><i class="fas fa-bullseye me-2 text-warning"></i> <b>Total Max</b>: (<?= $max_job ?> + <?= $max_edu ?>) = <b class="text-warning fs-5"><?= $total_max ?></b></li>
                    </ul>
                </div>
                
                <div class="col-md-5 text-center border-md-start border-secondary">
                    <p class="text-muted mb-2 ls-1 text-uppercase small">Hasil Akhir</p>
                    <div class="text-muted small mb-2">(<?= $total_score ?> &divide; <?= $total_max ?>) &times; 100</div>
                    <?php 
                        $color = 'text-danger'; $badge = 'bg-danger'; $label = 'Underperforming';
                        if($final_kpi >= 80) { $color = 'text-success'; $badge = 'bg-success'; $label = 'Excellent'; }
                        elseif($final_kpi >= 50) { $color = 'text-warning'; $badge = 'bg-warning text-dark'; $label = 'Needs Improvement'; }
                    ?>
                    <h1 class="display-2 fw-bold <?= $color ?> mb-2"><?= $final_kpi ?><span class="fs-4">%</span></h1>
                    <span class="badge <?= $badge ?> rounded-pill px-4 py-2 fs-6 shadow-sm"><?= $label ?></span>
                </div>
            </div>
        </div>
    </div>

    <?php if(empty($daily_data)): ?>
        <div class="text-center py-5"><img src="https://cdn-icons-png.flaticon.com/512/7486/7486754.png" width="100" class="mb-3 opacity-50"><h6 class="text-muted">Belum ada data laporan di periode ini.</h6></div>
    <?php else: ?>
    
    <h6 class="text-uppercase text-muted small fw-bold mb-3 ms-1">Rincian Harian</h6>
    <div class="accordion shadow-sm rounded-3 overflow-hidden" id="reportAccordion">
        <?php $idx = 0; foreach($daily_data as $date => $data): $idx++; 
            $day_total_score = $data['job_score'] + $data['edu_score'];
            $date_display = date('d', strtotime($date));
            $month_display = date('M', strtotime($date));
            $day_name = date('l', strtotime($date));
            
            $indicator_color = 'border-primary';
            $badge_att = '';
            
            if ($data['attendance'] == 'Libur') {
                $indicator_color = 'border-info opacity-50';
                $badge_att = '<span class="badge bg-info ms-2"><i class="fas fa-umbrella-beach"></i> Libur</span>';
            } elseif ($data['attendance'] == 'Alpha') {
                $indicator_color = 'border-danger';
                $badge_att = '<span class="badge bg-danger ms-2"><i class="fas fa-user-times"></i> Alpha (Mangkir)</span>';
            } else {
                if ($data['job_total'] > 0) {
                    if ($data['job_done'] == $data['job_total']) $indicator_color = 'border-success'; else $indicator_color = 'border-warning'; 
                } elseif (!empty($data['edus'])) { $indicator_color = 'border-primary'; }
            }
        ?>
        
        <div class="accordion-item border-0 border-bottom">
            <h2 class="accordion-header" id="heading<?= $idx ?>">
                <button class="accordion-button collapsed py-3" type="button" data-bs-toggle="collapse" data-bs-target="#collapse<?= $idx ?>">
                    <div class="d-flex w-100 align-items-center pe-3">
                        <div class="bg-white rounded p-2 text-center border shadow-sm me-3 <?= $indicator_color ?>" style="width: 55px; border-left-width: 5px !important;"><span class="d-block fw-bold fs-5 text-dark lh-1"><?= $date_display ?></span><span class="d-block small text-muted text-uppercase" style="font-size:0.6rem"><?= $month_display ?></span></div>
                        <div class="flex-grow-1">
                            <div class="fw-bold text-dark"><?= $day_name ?> <?= $badge_att ?></div>
                            <div class="d-flex align-items-center gap-3 text-muted small mt-1">
                                <?php if($data['attendance'] == 'Libur'): ?><span>Tidak ada aktivitas yang dinilai.</span>
                                <?php else: ?>
                                    <?php if($data['job_total'] > 0): ?><span><i class="fas fa-check-square text-success me-1"></i> <?= $data['job_done'] ?>/<?= $data['job_total'] ?> Done</span><?php endif; ?>
                                    <?php if(!empty($data['edus'])): ?><span><i class="fas fa-book text-info me-1"></i> <?= count($data['edus']) ?> Edu</span><?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="text-end"><h5 class="fw-bold <?= $day_total_score < 0 ? 'text-danger' : 'text-primary' ?> mb-0"><?= ($day_total_score > 0 ? '+' : '') . $day_total_score ?></h5><small class="text-muted" style="font-size:0.7rem">Poin</small></div>
                    </div>
                </button>
            </h2>
            
            <div id="collapse<?= $idx ?>" class="accordion-collapse collapse" data-bs-parent="#reportAccordion">
                <div class="accordion-body bg-light p-3">
                    <?php if($data['attendance'] == 'Libur'): ?>
                        <div class="text-center py-4 text-muted fst-italic"><i class="fas fa-cocktail fa-2x mb-2 text-info opacity-50"></i><br>Hari libur. Tidak ada target KPI yang dibebankan pada hari ini.</div>
                    <?php else: ?>
                        <?php if(!empty($data['jobs'])): ?>
                        <div class="card border-0 shadow-sm mb-3">
                            <div class="card-header bg-white border-bottom-0 pt-3"><h6 class="fw-bold text-primary small mb-0"><i class="fas fa-briefcase me-2"></i>PEKERJAAN HARIAN</h6></div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0" style="font-size:0.9rem">
                                    <thead class="table-light text-secondary small"><tr><th class="ps-3">Nama Tugas</th><th>Status & Catatan</th><th class="text-center">Validasi</th><th class="text-center">Nilai</th></tr></thead>
                                    <tbody>
                                        <?php foreach($data['jobs'] as $job): ?>
                                        <tr>
                                            <td class="ps-3"><div class="fw-bold text-dark"><?= htmlspecialchars($job['task_name']) ?></div><div class="text-muted small text-truncate" style="max-width: 200px;"><?= htmlspecialchars($job['description']) ?></div></td>
                                            <td>
                                                <?php $st_cls = match($job['status']) { 'Done'=>'bg-success', 'Issue'=>'bg-danger', default=>'bg-warning text-dark' }; ?>
                                                <span class="badge <?= $st_cls ?> rounded-pill mb-1"><?= $job['status'] ?></span>
                                                <?php if($job['notes']): ?><div class="small fst-italic text-muted"><i class="fas fa-quote-left me-1" style="font-size:0.6rem"></i> <?= htmlspecialchars($job['notes']) ?></div><?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <?php if($job['approval_status'] == 'Approved'): ?><i class="fas fa-check-circle text-success fs-5" title="Disetujui"></i>
                                                <?php elseif($job['approval_status'] == 'Rejected'): ?><i class="fas fa-times-circle text-danger fs-5" title="Ditolak"></i>
                                                <?php else: ?><i class="fas fa-clock text-secondary fs-5" title="Menunggu"></i><?php endif; ?>
                                            </td>
                                            <td class="text-center fw-bold <?= $job['approval_score'] < 0 ? 'text-danger' : 'text-dark' ?>"><?= $job['approval_score'] ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php if(!empty($data['edus'])): ?>
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white border-bottom-0 pt-3"><h6 class="fw-bold text-info small mb-0"><i class="fas fa-graduation-cap me-2"></i>EDUKASI & PENGEMBANGAN</h6></div>
                            <div class="card-body pt-0">
                                <?php foreach($data['edus'] as $edu): $details = json_decode($edu['content_data'], true); ?>
                                <div class="border rounded p-3 mb-2 bg-white position-relative overflow-hidden">
                                    <div class="position-absolute top-0 end-0 mt-2 me-2"><span class="badge bg-soft-success text-success">+<?= $edu['points'] ?> Poin</span></div>
                                    <div class="mb-2"><span class="badge bg-info"><?= $edu['category'] ?></span></div>
                                    <div class="row g-3">
                                        <?php if($details): foreach($details as $item): ?>
                                        <div class="col-md-6">
                                            <div class="d-flex align-items-start gap-2 p-2 rounded border-light bg-light">
                                                <?php if(!empty($item['file_path'])): ?><a href="<?= htmlspecialchars($item['file_path']) ?>" target="_blank"><img src="<?= htmlspecialchars($item['file_path']) ?>" class="img-thumb shadow-sm"></a>
                                                <?php else: ?><div class="img-thumb bg-white d-flex align-items-center justify-content-center text-muted small"><i class="fas fa-image"></i></div><?php endif; ?>
                                                <div class="flex-grow-1 small">
                                                    <div class="fw-bold text-dark mb-1"><?= htmlspecialchars($item['material'] ?? $item) ?></div>
                                                    <?php if(is_array($item)): ?><div class="text-muted"><i class="far fa-clock"></i> <?= $item['time_start']??'' ?>-<?= $item['time_end']??'' ?> | <i class="fas fa-users"></i> <?= $item['participants']??'' ?></div><?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endforeach; endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>