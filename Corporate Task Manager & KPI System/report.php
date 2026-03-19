<?php
session_start();
require_once 'db_config.php';
require_once 'functions.php';

// SECURITY: Hanya Level 1 (Manager) & 2 (SPV/Kabag)
if (!isset($_SESSION['user_id']) || $_SESSION['role_level'] > 2) {
    header("Location: dashboard.php");
    exit;
}

// 1. FILTER TANGGAL
$start_date = isset($_GET['start']) ? $_GET['start'] : date('Y-m-01');
$end_date   = isset($_GET['end']) ? $_GET['end'] : date('Y-m-t');

// 2. QUERY KPI UMUM
$sql_kpi = "SELECT 
    COUNT(*) as total_tasks,
    SUM(CASE WHEN status = 'Done' THEN 1 ELSE 0 END) as total_done,
    SUM(CASE WHEN due_date < CURDATE() AND status != 'Done' THEN 1 ELSE 0 END) as total_overdue,
    SUM(CASE WHEN task_template_id IS NOT NULL THEN 1 ELSE 0 END) as total_routine
    FROM tasks 
    WHERE created_at BETWEEN :start AND :end";

$stmt = $conn->prepare($sql_kpi);
$stmt->execute(['start' => "$start_date 00:00:00", 'end' => "$end_date 23:59:59"]);
$kpi = $stmt->fetch();

$completion_rate = $kpi['total_tasks'] > 0 ? round(($kpi['total_done'] / $kpi['total_tasks']) * 100) : 0;

// 3. QUERY LEADERBOARD (GAMIFICATION)
// A. MVP (Paling Banyak Selesai)
$sql_mvp = "SELECT u.name, COUNT(t.id) as score 
            FROM tasks t JOIN users u ON t.assignee_id = u.id 
            WHERE t.status = 'Done' AND t.created_at BETWEEN :start AND :end
            GROUP BY t.assignee_id ORDER BY score DESC LIMIT 1";
$stmt_mvp = $conn->prepare($sql_mvp);
$stmt_mvp->execute(['start' => "$start_date 00:00:00", 'end' => "$end_date 23:59:59"]);
$mvp = $stmt_mvp->fetch();

// B. THE FLASH (Rata-rata Tercepat: Done - Start)
// Hanya hitung tugas yang punya data work_start_at dan done_at
$sql_flash = "SELECT u.name, AVG(TIMESTAMPDIFF(HOUR, t.work_start_at, t.done_at)) as avg_hours
              FROM tasks t JOIN users u ON t.assignee_id = u.id
              WHERE t.status = 'Done' 
              AND t.work_start_at IS NOT NULL 
              AND t.done_at IS NOT NULL
              AND t.created_at BETWEEN :start AND :end
              GROUP BY t.assignee_id ORDER BY avg_hours ASC LIMIT 1";
$stmt_flash = $conn->prepare($sql_flash);
$stmt_flash->execute(['start' => "$start_date 00:00:00", 'end' => "$end_date 23:59:59"]);
$flash = $stmt_flash->fetch();

// 4. CHART DATA
$sql_staff = "SELECT u.name, 
              COUNT(t.id) as total,
              SUM(CASE WHEN t.status = 'Done' THEN 1 ELSE 0 END) as done
              FROM users u
              LEFT JOIN tasks t ON u.id = t.assignee_id AND t.created_at BETWEEN :start AND :end
              WHERE u.role_id != 1
              GROUP BY u.id ORDER BY total DESC LIMIT 10";
$stmt_staff = $conn->prepare($sql_staff);
$stmt_staff->execute(['start' => "$start_date 00:00:00", 'end' => "$end_date 23:59:59"]);
$staff_stats = $stmt_staff->fetchAll();

// Trend Data
$sql_trend = "SELECT DATE(created_at) as tgl, COUNT(*) as count FROM tasks WHERE created_at BETWEEN :start AND :end GROUP BY DATE(created_at)";
$stmt_trend = $conn->prepare($sql_trend);
$stmt_trend->execute(['start' => "$start_date 00:00:00", 'end' => "$end_date 23:59:59"]);
$trend_data = $stmt_trend->fetchAll(PDO::FETCH_KEY_PAIR);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Kinerja - Teknos Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .award-card { transition: transform 0.2s; border: none; }
        .award-card:hover { transform: translateY(-5px); }
        .icon-box { width: 50px; height: 50px; display: flex; align-items: center; justify-content: center; border-radius: 50%; font-size: 1.5rem; }
        .bg-gold { background-color: #ffd700; color: #fff; }
        .bg-flash { background-color: #dc3545; color: #fff; }
    </style>
</head>
<body class="bg-light">

<div class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold"><i class="fas fa-chart-pie"></i> Laporan & Statistik</h3>
            <p class="text-muted small">Evaluasi kinerja tim berdasarkan data real-time.</p>
        </div>
        <a href="dashboard.php" class="btn btn-outline-secondary">Kembali ke Dashboard</a>
    </div>

    <div class="card shadow-sm mb-4 border-0">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Dari Tanggal</label>
                    <input type="date" name="start" class="form-control" value="<?= $start_date ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Sampai Tanggal</label>
                    <input type="date" name="end" class="form-control" value="<?= $end_date ?>">
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-filter"></i> Terapkan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card award-card shadow-sm h-100 bg-white border-start border-4 border-warning">
                <div class="card-body d-flex align-items-center">
                    <div class="icon-box bg-gold me-3 shadow-sm">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <div>
                        <small class="text-uppercase text-muted fw-bold" style="font-size: 0.7rem;">Staff Terproduktif (MVP)</small>
                        <h4 class="mb-0 fw-bold"><?= $mvp ? htmlspecialchars($mvp['name']) : '-' ?></h4>
                        <small class="text-success"><i class="fas fa-check-circle"></i> Menyelesaikan <?= $mvp ? $mvp['score'] : 0 ?> Tugas</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card award-card shadow-sm h-100 bg-white border-start border-4 border-danger">
                <div class="card-body d-flex align-items-center">
                    <div class="icon-box bg-flash me-3 shadow-sm">
                        <i class="fas fa-bolt"></i>
                    </div>
                    <div>
                        <small class="text-uppercase text-muted fw-bold" style="font-size: 0.7rem;">Penyelesaian Tercepat (The Flash)</small>
                        <h4 class="mb-0 fw-bold"><?= $flash ? htmlspecialchars($flash['name']) : '-' ?></h4>
                        <small class="text-danger"><i class="fas fa-stopwatch"></i> Avg. Speed: <?= $flash ? round($flash['avg_hours'], 1) : 0 ?> Jam/Tugas</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm text-center h-100 py-3">
                <h6 class="text-muted text-uppercase mb-1" style="font-size:0.75rem">Completion Rate</h6>
                <h2 class="fw-bold text-primary mb-0"><?= $completion_rate ?>%</h2>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm text-center h-100 py-3">
                <h6 class="text-muted text-uppercase mb-1" style="font-size:0.75rem">Total Selesai</h6>
                <h2 class="fw-bold text-success mb-0"><?= $kpi['total_done'] ?></h2>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm text-center h-100 py-3">
                <h6 class="text-muted text-uppercase mb-1" style="font-size:0.75rem">Terlambat (Overdue)</h6>
                <h2 class="fw-bold text-danger mb-0"><?= $kpi['total_overdue'] ?></h2>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm text-center h-100 py-3">
                <h6 class="text-muted text-uppercase mb-1" style="font-size:0.75rem">Tugas Rutin</h6>
                <h2 class="fw-bold text-info mb-0"><?= $kpi['total_routine'] ?></h2>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6 mb-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold">Beban Kerja vs Penyelesaian</div>
                <div class="card-body">
                    <canvas id="staffChart"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold">Tren Tugas Masuk</div>
                <div class="card-body">
                    <canvas id="trendChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// DATA STAFF
const staffLabels = <?= json_encode(array_column($staff_stats, 'name')) ?>;
const staffTotal = <?= json_encode(array_column($staff_stats, 'total')) ?>;
const staffDone = <?= json_encode(array_column($staff_stats, 'done')) ?>;

new Chart(document.getElementById('staffChart'), {
    type: 'bar',
    data: {
        labels: staffLabels,
        datasets: [{
            label: 'Total Tugas',
            data: staffTotal,
            backgroundColor: '#e9ecef',
            borderRadius: 5
        }, {
            label: 'Selesai',
            data: staffDone,
            backgroundColor: '#198754',
            borderRadius: 5
        }]
    },
    options: {
        responsive: true,
        scales: { y: { beginAtZero: true, grid: { display: false } }, x: { grid: { display: false } } },
        plugins: { legend: { position: 'bottom' } }
    }
});

// DATA TREND
const trendLabels = <?= json_encode(array_keys($trend_data)) ?>;
const trendValues = <?= json_encode(array_values($trend_data)) ?>;

new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: {
        labels: trendLabels,
        datasets: [{
            label: 'Jumlah Tugas',
            data: trendValues,
            borderColor: '#0d6efd',
            backgroundColor: 'rgba(13, 110, 253, 0.1)',
            fill: true,
            tension: 0.4
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
    }
});
</script>

</body>
</html>