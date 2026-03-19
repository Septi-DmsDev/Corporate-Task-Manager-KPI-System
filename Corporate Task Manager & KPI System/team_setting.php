<?php
// team_setting.php - V2 (Filter Dashboard & Update Edu Target)
session_start();
require_once 'db_config.php';
require_once 'functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_team_filter'])) {
    $selected_ids = isset($_POST['filter_ids']) ? $_POST['filter_ids'] : [];
    $edu_targets = isset($_POST['edu_targets']) ? $_POST['edu_targets'] : []; // Tangkap data target

    try {
        $conn->beginTransaction();

        // 1. UPDATE DASHBOARD FILTER
        $stmt_del = $conn->prepare("DELETE FROM dashboard_filters WHERE user_id = ?");
        $stmt_del->execute([$user_id]);

        if (!empty($selected_ids)) {
            $stmt_ins = $conn->prepare("INSERT INTO dashboard_filters (user_id, view_user_id) VALUES (?, ?)");
            foreach ($selected_ids as $view_id) {
                if (is_numeric($view_id)) $stmt_ins->execute([$user_id, $view_id]);
            }
        }

        // 2. UPDATE EDU TARGET KE TABEL USERS
        if (!empty($edu_targets)) {
            $stmt_tgt = $conn->prepare("UPDATE users SET edu_target = ? WHERE id = ?");
            foreach ($edu_targets as $uid => $target_val) {
                // Pastikan nilai minimal 1 agar tidak ada target 0 atau minus
                $safe_target = max(1, intval($target_val)); 
                $stmt_tgt->execute([$safe_target, $uid]);
            }
        }

        $conn->commit();
        header("Location: dashboard.php?msg=filter_saved"); exit;
    } catch (PDOException $e) {
        $conn->rollBack();
        die("Gagal menyimpan pengaturan: " . $e->getMessage());
    }
}
header("Location: dashboard.php"); exit;
?>