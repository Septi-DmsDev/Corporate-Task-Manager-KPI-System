<?php
// api_check_notif.php - Sistem Notifikasi Terpadu (Task Manager + KPI)
session_start();
require_once 'db_config.php';
require_once 'functions.php';

header('Content-Type: application/json');

// 1. Validasi Login
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$user_id = $_SESSION['user_id'];
$response = ['status' => 'success', 'has_unread' => false, 'latest_id' => 0, 'message' => ''];

// ----------------------------------------------------------------------
// PRIORITAS 1: CEK NOTIFIKASI TASK MANAGER (Tabel notifications)
// ----------------------------------------------------------------------
$stmt = $conn->prepare("SELECT id, message FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 1");
$stmt->execute([$user_id]);
$notif = $stmt->fetch(PDO::FETCH_ASSOC);

if ($notif) {
    // Jika ada notif tugas, tampilkan ini dulu
    $response['has_unread'] = true;
    $response['latest_id'] = $notif['id']; // ID Integer biasa
    $response['message'] = $notif['message'];
} 
else {
    // ----------------------------------------------------------------------
    // PRIORITAS 2: CEK NOTIFIKASI KPI (Tabel kpi_daily_report)
    // Hanya berjalan jika tidak ada notifikasi tugas yang menumpuk
    // ----------------------------------------------------------------------
    
    // 1. Ambil daftar bawahan langsung (Function ini ada di functions.php)
    $subs = get_direct_subordinates($conn, $user_id);
    
    if (!empty($subs)) {
        // Ambil ID semua bawahan
        $sub_ids = array_column($subs, 'id');
        
        if (!empty($sub_ids)) {
            // Siapkan placeholder untuk query IN (?,?,?)
            $in  = str_repeat('?,', count($sub_ids) - 1) . '?';
            
            // Tanggal hari ini (Fokus notifikasi hari ini saja biar relevan)
            $today = date('Y-m-d');
            
            // 2. Query Cari Laporan Bawahan yang Statusnya 'Pending'
            $sql = "SELECT k.id, u.name 
                    FROM kpi_daily_report k
                    JOIN users u ON k.user_id = u.id
                    WHERE k.user_id IN ($in) 
                    AND k.date = ? 
                    AND k.approval_status = 'Pending'
                    ORDER BY k.created_at DESC LIMIT 1";
                    
            // Gabungkan parameter ID bawahan + Tanggal Hari Ini
            $params = array_merge($sub_ids, [$today]);
            
            $stmt_kpi = $conn->prepare($sql);
            $stmt_kpi->execute($params);
            $kpi_notif = $stmt_kpi->fetch(PDO::FETCH_ASSOC);
            
            if ($kpi_notif) {
                // 3. Buat Fake ID & Pesan
                // Kita tambahkan prefix 'KPI_' agar browser menganggap ini ID baru yang unik
                $response['has_unread'] = true;
                $response['latest_id'] = 'KPI_' . $kpi_notif['id']; 
                $response['message'] = "KPI: " . $kpi_notif['name'] . " menunggu validasi laporan harian.";
            }
        }
    }
}

echo json_encode($response);
?>