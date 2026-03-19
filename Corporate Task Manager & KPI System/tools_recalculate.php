<?php
// tools_recalculate.php
session_start();
require_once 'db_config.php';
require_once 'functions.php';

// SECURITY: Hanya Level 1 (Manager/GM) yang boleh akses
if (!isset($_SESSION['user_id']) || $_SESSION['role_level'] > 1) {
    die("<h3>Akses Ditolak.</h3><p>Hanya Manager yang bisa melakukan kalibrasi ulang nilai.</p><a href='dashboard.php'>Kembali</a>");
}

echo "<h2><i class='fas fa-sync'></i> Recalculating Scores (Strict Mode)...</h2><hr>";

// 1. Ambil semua tugas yang statusnya 'Done'
$sql = "SELECT id, title, due_date, done_at, score_final FROM tasks WHERE status = 'Done' ORDER BY id ASC";
$stmt = $conn->prepare($sql);
$stmt->execute();
$tasks = $stmt->fetchAll();

$count = 0;
$updated = 0;

echo "<table border='1' cellpadding='5' cellspacing='0' style='border-collapse:collapse; width:100%; font-family:sans-serif; font-size:12px;'>";
echo "<tr style='background:#eee'><th>ID</th><th>Judul</th><th>Timeline</th><th>Nilai Lama</th><th>Nilai Baru (Strict)</th><th>Status</th></tr>";

foreach ($tasks as $t) {
    $old_score = $t['score_final'];
    
    // 2. Panggil fungsi hitung ulang (Fungsi ini sudah Anda update ke versi STRICT di functions.php)
    // Fungsi ini otomatis melakukan UPDATE ke database
    $result = calculate_task_score($conn, $t['id']);
    
    if ($result) {
        $new_score = $result['final'];
        $style = "";
        $status = "Tetap";
        
        // Cek selisih untuk highlighting
        if ($new_score < $old_score) {
            $style = "background-color: #ffebee; color: #c62828;"; // Merah (Turun)
            $status = "TURUN (Kena Penalti)";
        } elseif ($new_score > $old_score) {
            $style = "background-color: #e8f5e9; color: #2e7d32;"; // Hijau (Naik - jarang terjadi di strict mode)
            $status = "Naik";
        }

        echo "<tr style='$style'>";
        echo "<td>#{$t['id']}</td>";
        echo "<td>" . htmlspecialchars($t['title']) . "</td>";
        echo "<td>Due: {$t['due_date']}<br>Done: {$t['done_at']}</td>";
        echo "<td><b>{$old_score}</b></td>";
        echo "<td><b>{$new_score}</b></td>";
        echo "<td>{$status}</td>";
        echo "</tr>";
        
        $updated++;
    }
    $count++;
}

echo "</table>";
echo "<hr>";
echo "<h3>Selesai! $updated dari $count tugas berhasil dinilai ulang.</h3>";
echo "<p><a href='dashboard.php'>&laquo; Kembali ke Dashboard</a></p>";
?>