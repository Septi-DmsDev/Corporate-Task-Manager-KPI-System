<?php
session_start();
require_once 'db_config.php';
require_once 'functions.php';

// SECURITY: Hanya Level 1 (GM), 2 (Manager), atau HR (jika ada role khusus)
// Di sini kita set Level 1 & 2 boleh lihat.
if (!isset($_SESSION['user_id']) || $_SESSION['role_level'] > 2) { 
    header("Location: dashboard.php"); exit; 
}

// 1. FILTER BULAN & TAHUN
$month = isset($_GET['month']) ? $_GET['month'] : date('n');
$year  = isset($_GET['year']) ? $_GET['year'] : date('Y');

// 2. QUERY DATA KINERJA
// Logika: Ambil semua user (kecuali GM), join dengan task yang SELESAI di bulan tsb.
$sql = "SELECT u.id, u.name, r.role_name, 
        COUNT(t.id) as total_done,
        SUM(CASE WHEN t.score_sla < 100 THEN 1 ELSE 0 END) as total_late,
        AVG(t.score_final) as avg_score
        FROM users u 
        JOIN roles r ON u.role_id = r.id
        LEFT JOIN tasks t ON t.assignee_id = u.id 
             AND t.status = 'Done' 
             AND MONTH(t.done_at) = :m 
             AND YEAR(t.done_at) = :y
        WHERE u.role_level > 1 -- GM tidak perlu dinilai
        GROUP BY u.id
        ORDER BY avg_score DESC";

$stmt = $conn->prepare($sql);
$stmt->execute(['m' => $month, 'y' => $year]);
$report_data = $stmt->fetchAll();

// 3. EXPORT KE EXCEL (Simple HTML Table Method)
if (isset($_GET['export']) && $_GET['export'] == 'xls') {
    $filename = "Laporan_Kinerja_" . date('F_Y', mktime(0, 0, 0, $month, 10)) . ".xls";
    
    header("Content-Type: application/vnd.ms-excel");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    
    echo "
    <table border='1'>
        <thead>
            <tr style='background-color:#f2f2f2;'>
                <th>Rank</th>
                <th>Nama Karyawan</th>
                <th>Jabatan</th>
                <th>Total Tugas Selesai</th>
                <th>Terlambat (Late)</th>
                <th>Rata-rata Nilai</th>
                <th>Predikat</th>
            </tr>
        </thead>
        <tbody>";
    
    $rank = 1;
    foreach ($report_data as $row) {
        $avg = number_format((float)$row['avg_score'], 2);
        $predikat = get_predicate($row['avg_score']);
        echo "
        <tr>
            <td>$rank</td>
            <td>{$row['name']}</td>
            <td>{$row['role_name']}</td>
            <td>{$row['total_done']}</td>
            <td>{$row['total_late']}</td>
            <td>$avg</td>
            <td>$predikat</td>
        </tr>";
        $rank++;
    }
    echo "</tbody></table>";
    exit;
}

// Helper Predikat
function get_predicate($score) {
    if ($score == 0 && $score == NULL) return '-';
    if ($score >= 90) return 'Excellent';
    if ($score >= 75) return 'Good';
    if ($score >= 60) return 'Fair';
    return 'Poor';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Kinerja - Teknos Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .badge-rank-1 { background: #FFD700; color: #000; } /* Gold */
        .badge-rank-2 { background: #C0C0C0; color: #000; } /* Silver */
        .badge-rank-3 { background: #CD7F32; color: #fff; } /* Bronze */
    </style>
</head>
<body class="bg-light">

<div class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold"><i class="fas fa-chart-line text-primary me-2"></i>Laporan Kinerja</h3>
            <p class="text-muted small mb-0">Rekapitulasi performa tim berdasarkan skor tugas.</p>
        </div>
        <a href="dashboard.php" class="btn btn-outline-secondary">Kembali ke Dashboard</a>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-center">
                <div class="col-auto"><label class="fw-bold small">Periode:</label></div>
                <div class="col-auto">
                    <select name="month" class="form-select form-select-sm">
                        <?php 
                        for ($m=1; $m<=12; $m++) {
                            $sel = ($m == $month) ? 'selected' : '';
                            echo "<option value='$m' $sel>" . date('F', mktime(0,0,0,$m, 10)) . "</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="col-auto">
                    <select name="year" class="form-select form-select-sm">
                        <?php 
                        $cur_year = date('Y');
                        for ($y=$cur_year; $y>=$cur_year-2; $y--) {
                            $sel = ($y == $year) ? 'selected' : '';
                            echo "<option value='$y' $sel>$y</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Tampilkan</button>
                </div>
                
                <div class="col ms-auto text-end">
                    <a href="?month=<?= $month ?>&year=<?= $year ?>&export=xls" target="_blank" class="btn btn-success btn-sm fw-bold">
                        <i class="fas fa-file-excel me-1"></i> Download Excel
                    </a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark text-center">
                        <tr>
                            <th width="5%">#</th>
                            <th width="25%" class="text-start ps-3">Nama Karyawan</th>
                            <th width="15%">Jabatan</th>
                            <th width="15%">Tugas Selesai</th>
                            <th width="15%">Terlambat (x)</th>
                            <th width="15%">Rata-rata Nilai</th>
                            <th width="10%">Predikat</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($report_data) > 0): ?>
                            <?php $rank = 1; foreach ($report_data as $row): ?>
                            <tr class="text-center">
                                <td>
                                    <?php if($rank <= 3 && $row['avg_score'] > 0): ?>
                                        <span class="badge rounded-pill badge-rank-<?= $rank ?>"><?= $rank ?></span>
                                    <?php else: ?>
                                        <?= $rank ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-start ps-3 fw-bold"><?= htmlspecialchars($row['name']) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= $row['role_name'] ?></span></td>
                                
                                <td>
                                    <?php if($row['total_done'] > 0): ?>
                                        <span class="fw-bold text-success"><?= $row['total_done'] ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                
                                <td>
                                    <?php if($row['total_late'] > 0): ?>
                                        <span class="badge bg-danger"><?= $row['total_late'] ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                
                                <td>
                                    <?php if($row['avg_score'] !== NULL): ?>
                                        <span class="fs-5 fw-bold <?= $row['avg_score'] >= 75 ? 'text-primary' : 'text-danger' ?>">
                                            <?= number_format($row['avg_score'], 1) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">Belum ada nilai</span>
                                    <?php endif; ?>
                                </td>
                                
                                <td>
                                    <?php 
                                        $val = $row['avg_score'];
                                        if($val === NULL || $row['total_done'] == 0) {
                                            echo '<span class="text-muted small">-</span>';
                                        } elseif($val >= 90) {
                                            echo '<span class="badge bg-success">Excellent</span>';
                                        } elseif($val >= 75) {
                                            echo '<span class="badge bg-primary">Good</span>';
                                        } elseif($val >= 60) {
                                            echo '<span class="badge bg-warning text-dark">Fair</span>';
                                        } else {
                                            echo '<span class="badge bg-danger">Poor</span>';
                                        }
                                    ?>
                                </td>
                            </tr>
                            <?php $rank++; endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="text-center py-5 text-muted">Belum ada data kinerja di periode ini.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

</body>
</html>