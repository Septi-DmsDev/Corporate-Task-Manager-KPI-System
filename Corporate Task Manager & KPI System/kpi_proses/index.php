<?php
// kpi_proses/index.php - V2.0 Dashboard Khusus KPI
session_start();
require_once '../db_config.php'; 
require_once '../functions.php'; 

if (!isset($_SESSION['user_id'])) { header("Location: ../index.html"); exit; }

$user_id = $_SESSION['user_id'];
$role_level = $_SESSION['role_level'];
$today = date('Y-m-d');
$running_text = "";
try {
    $stmt_rt = $conn->query("SELECT setting_value FROM system_settings WHERE setting_key = 'running_text' AND is_active = 1");
    if ($stmt_rt) {
        $running_text = $stmt_rt->fetchColumn();
    }
} catch (PDOException $e) {
    // Abaikan jika tabel belum siap
}

// --- FIX: Ambil Target Edukasi Dinamis ---
$stmt_tgt = $conn->prepare("SELECT edu_target FROM users WHERE id = ?");
$stmt_tgt->execute([$user_id]);
$edu_target = $stmt_tgt->fetchColumn() ?: 4; // Default 4

// 1. DATA EDUKASI HARI INI
$edu_logs = $conn->query("SELECT SUM(points) as total FROM kpi_education WHERE user_id=$user_id AND date='$today'")->fetch();
$edu_score = $edu_logs['total'] ?? 0;
$edu_percent = ($edu_score / $edu_target) * 100;
if($edu_percent > 100) $edu_percent = 100;

// 2. DATA JOBDESK HARI INI
$job_master = $conn->query("SELECT COUNT(*) FROM kpi_jobdesk_master WHERE user_id=$user_id AND is_active=1")->fetchColumn();
$job_done = $conn->query("SELECT COUNT(*) FROM kpi_daily_report WHERE user_id=$user_id AND date='$today' AND status='Done'")->fetchColumn();
$job_percent = ($job_master > 0) ? round(($job_done / $job_master) * 100) : 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KPI Proses</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .kpi-card { transition: transform 0.2s; cursor: pointer; border: none; }
        .kpi-card:hover { transform: translateY(-5px); }
        .progress-ring { height: 10px; border-radius: 5px; }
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
            animation: marquee-scroll 25s linear infinite;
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

<nav class="navbar navbar-expand-lg navbar-dark bg-info mb-4 px-3 shadow-sm" style="background: linear-gradient(45deg, #11998e, #38ef7d);">
    <a class="navbar-brand fw-bold" href="#"><i class="fas fa-chart-line me-2"></i> KPI Proses</a>
    <div class="ms-auto">
        <a href="../dashboard.php" class="btn btn-sm btn-light text-success fw-bold"><i class="fas fa-arrow-left"></i> Kembali</a>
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
<div class="container mb-5">
    
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold text-secondary mb-0"><i class="fas fa-book-reader text-warning me-2"></i> Skor Edukasi</h6>
                        <span class="badge bg-warning text-dark"><?= $edu_score ?> / <?= $edu_target ?> Poin</span>
                    </div>
                    <div class="progress progress-ring mb-2">
                        <div class="progress-bar bg-warning" style="width: <?= $edu_percent ?>%"></div>
                    </div>
                    <small class="text-muted">Target Anda: <?= $edu_target ?> Poin. <?= ($edu_score >= $edu_target) ? '<i class="fas fa-check-circle text-success"></i> Tuntas' : 'Kurang ' . ($edu_target - $edu_score) . ' poin lagi.' ?></small>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold text-secondary mb-0"><i class="fas fa-tasks text-primary me-2"></i> Jobdesk Harian</h6>
                        <span class="badge bg-primary"><?= $job_done ?> / <?= $job_master ?> Selesai</span>
                    </div>
                    <div class="progress progress-ring mb-2">
                        <div class="progress-bar bg-primary" style="width: <?= $job_percent ?>%"></div>
                    </div>
                    <small class="text-muted">
                        <?php if($job_master == 0): ?> Belum ada jobdesk.
                        <?php else: ?> <?= ($job_done >= $job_master) ? '<i class="fas fa-check-circle text-success"></i> Semua beres!' : 'Selesaikan kewajiban Anda.' ?>
                        <?php endif; ?>
                    </small>
                </div>
            </div>
        </div>
    </div>

    <h5 class="fw-bold text-muted mb-3">Menu Aplikasi</h5>
    <div class="row g-3">
        <div class="col-md-4">
            <div class="card kpi-card shadow-sm h-100" onclick="location.href='kpi_education.php'">
                <div class="card-body text-center py-4">
                    <div class="display-4 text-warning mb-3"><i class="fas fa-book-open"></i></div>
                    <h5 class="fw-bold text-dark">Lapor Edukasi</h5>
                    <p class="text-muted small">Input poin belajar harian (Short/Medium/Long).</p>
                    <button class="btn btn-outline-warning w-100 rounded-pill">Buka Menu</button>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card kpi-card shadow-sm h-100" onclick="location.href='kpi_daily.php'">
                <div class="card-body text-center py-4">
                    <div class="display-4 text-primary mb-3"><i class="fas fa-clipboard-check"></i></div>
                    <h5 class="fw-bold text-dark">Monitoring Jobdesk</h5>
                    <p class="text-muted small">Ceklis pekerjaan rutin harian Anda di sini.</p>
                    <button class="btn btn-outline-primary w-100 rounded-pill">Buka Menu</button>
                </div>
            </div>
        </div>

        <?php if($role_level <= 4): ?>
        <div class="col-md-4">
            <div class="card kpi-card shadow-sm h-100 bg-primary text-white" onclick="location.href='kpi_approval.php'">
                <div class="card-body text-center py-4">
                    <div class="display-4 text-white mb-3"><i class="fas fa-check-double"></i></div>
                    <h5 class="fw-bold text-white">Approval Harian</h5>
                    <p class="text-white-50 small">Validasi & Nilai laporan jobdesk tim</p>
                    <button class="btn btn-light text-primary fw-bold w-100 rounded-pill">Buka Approval</button>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="col-md-4">
            <div class="card kpi-card shadow-sm h-100" onclick="location.href='kpi_report.php'">
                <div class="card-body text-center py-4">
                    <div class="display-4 text-success mb-3"><i class="fas fa-history"></i></div>
                    <h5 class="fw-bold text-dark">Laporan Bulanan</h5>
                    <p class="text-muted small">Lihat rekam jejak & riwayat kinerja</p>
                    <button class="btn btn-outline-success w-100 rounded-pill">Buka History</button>
                </div>
            </div>
        </div>

        <?php if($role_level <= 4): ?>
        <div class="col-md-4">
            <div class="card kpi-card shadow-sm h-100 bg-dark text-white" onclick="location.href='kpi_setup.php'">
                <div class="card-body text-center py-4">
                    <div class="display-4 text-info mb-3"><i class="fas fa-cogs"></i></div>
                    <h5 class="fw-bold text-white">Setup Tim</h5>
                    <p class="text-white-50 small">Atur Jobdesk Tim Anda.</p>
                    <button class="btn btn-info w-100 rounded-pill fw-bold">Kelola Tim</button>
                </div>
            </div>
        </div>
        <?php endif; ?> 
    </div>
</div>
</body>
</html>