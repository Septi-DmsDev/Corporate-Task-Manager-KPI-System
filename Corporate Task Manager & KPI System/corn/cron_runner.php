<?php
// cron_runner.php - V3.0 HYBRID (SMART CHECK)
// Mengecek jadwal HARI INI (untuk yang telat) DAN BESOK (untuk persiapan)
// Validasi duplikat menggunakan Due Date agar tidak double.

date_default_timezone_set('Asia/Jakarta');
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

echo "[".date('Y-m-d H:i:s')."] START CRON JOB (HYBRID CHECK)...\n";

try {
    $stmt = $conn->query("SELECT * FROM task_templates");
    $templates = $stmt->fetchAll();
    $count = 0;

    // KITA CEK 2 TANGGAL: HARI INI (H+0) DAN BESOK (H+1)
    $dates_to_check = [
        'today' => strtotime('today'),      // Cek kalau ada yang terlewat
        'tomorrow' => strtotime('+1 day')   // Cek untuk persiapan besok
    ];

    foreach ($dates_to_check as $label => $timestamp) {
        
        $check_date_str = date('Y-m-d', $timestamp); // Format YYYY-MM-DD
        $check_dow      = date('N', $timestamp);     // 1-7
        $check_dom      = date('j', $timestamp);     // 1-31
        
        echo "--> Checking Schedule for: $label ($check_date_str)\n";

        foreach ($templates as $tpl) {
            $should_run = false;
            
            // --- 1. COCOKKAN JADWAL ---
            if ($tpl['frequency'] == 'daily') {
                $should_run = true;
            } elseif ($tpl['frequency'] == 'weekly') {
                if ($check_dow == $tpl['day_of_week']) $should_run = true;
            } elseif ($tpl['frequency'] == 'monthly') {
                if ($check_dom == $tpl['day_of_month']) $should_run = true;
            }

            if ($should_run) {
                // Hitung Target Deadline
                $target_due_date = $check_date_str . ' ' . $tpl['due_time'];

                // --- 2. CEK DUPLIKASI BERDASARKAN DEADLINE (PENTING!) ---
                // "Apakah sudah ada tugas dari template ini yang deadline-nya TANGGAL SEKIAN?"
                // Kita pakai DATE(due_date) agar jam yang sedikit geser tidak masalah
                $cek = $conn->prepare("SELECT id FROM tasks WHERE task_template_id = ? AND DATE(due_date) = ?");
                $cek->execute([$tpl['id'], $check_date_str]);
                
                if ($cek->rowCount() > 0) {
                    // Sudah ada, Skip (Diam-diam saja)
                    // echo "   - Template {$tpl['title']} already exists for $check_date_str. SKIP.\n";
                } else {
                    // BELUM ADA -> GENERATE!
                    $conn->beginTransaction();
                    
                    // Insert Task
                    $sql_ins = "INSERT INTO tasks (task_template_id, title, description, assigner_id, assignee_id, priority, status, due_date, created_at) 
                                VALUES (?, ?, ?, ?, ?, ?, 'Pending', ?, NOW())";
                    
                    $conn->prepare($sql_ins)->execute([
                        $tpl['id'],
                        $tpl['title'],
                        $tpl['description'],
                        $tpl['assigner_id'],
                        $tpl['assignee_id'],
                        $tpl['priority'],
                        $target_due_date
                    ]);
                    
                    $new_task_id = $conn->lastInsertId();

                    // Copy Checklist
                    $tpl_items = $conn->query("SELECT item FROM task_template_items WHERE template_id={$tpl['id']}")->fetchAll(PDO::FETCH_COLUMN);
                    if ($tpl_items) {
                        $chk_ins = $conn->prepare("INSERT INTO task_checklists (task_id, item) VALUES (?, ?)");
                        foreach ($tpl_items as $itm) {
                            $chk_ins->execute([$new_task_id, $itm]);
                        }
                    }
                    
                    // Notifikasi (Bedakan pesannya)
                    $prefix = ($label == 'tomorrow') ? "[Persiapan Besok] " : "[Tugas Baru] ";
                    create_notification($conn, $tpl['assignee_id'], $prefix . $tpl['title'], "task_detail.php?id=$new_task_id");
                    
                    $conn->commit();
                    echo "   [SUCCESS] Generated Task ID $new_task_id for $check_date_str\n";
                    $count++;
                }
            }
        }
    }
    
    echo "[".date('Y-m-d H:i:s')."] FINISHED. Total generated: $count task(s).\n";

} catch (Exception $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    echo "ERROR: " . $e->getMessage() . "\n";
}
?>  