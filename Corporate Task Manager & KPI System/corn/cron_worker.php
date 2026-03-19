<?php
// cron_worker.php
// Jalankan script ini via Server Cron Job (e.g., 0 8 * * * php /var/www/cron_worker.php)

// Pastikan path ini benar (sesuaikan dengan lokasi file Anda)
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

echo "[START] Task Generation: " . date('Y-m-d H:i:s') . "\n";

$today_date = date('j'); // 1-31
$today_day = date('N');  // 1 (Mon) - 7 (Sun)

try {
    // 1. Ambil Template
    $stmt = $conn->query("SELECT * FROM task_templates WHERE is_active = 1");
    $templates = $stmt->fetchAll();
    $count = 0;

    foreach ($templates as $t) {
        $should_run = false;

        // 2. Cek Jadwal
        if ($t['frequency'] == 'daily') $should_run = true;
        elseif ($t['frequency'] == 'weekly' && $t['day_of_week'] == $today_day) $should_run = true;
        elseif ($t['frequency'] == 'monthly' && $t['day_of_month'] == $today_date) $should_run = true;

        // 3. Eksekusi
        if ($should_run) {
            $conn->beginTransaction();

            // Insert Task (Gunakan Prioritas & Delegasi dari Template)
            $sql = "INSERT INTO tasks (task_template_id, title, description, assigner_id, assignee_id, priority, status, due_date, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, 'Pending', DATE_ADD(NOW(), INTERVAL 3 DAY), NOW())";
            
            $suffix = " (" . date('d M') . ")";
            $conn->prepare($sql)->execute([
                $t['id'], 
                $t['title'] . $suffix, 
                $t['description'], 
                $t['assigner_id'], // Delegasi sesuai template
                $t['assignee_id'], 
                $t['priority']     // Prioritas sesuai template
            ]);
            
            $new_id = $conn->lastInsertId();

            // Insert Checklist
            $items = $conn->prepare("SELECT item FROM task_template_items WHERE template_id = ?");
            $items->execute([$t['id']]);
            $chk = $conn->prepare("INSERT INTO task_checklists (task_id, item) VALUES (?, ?)");
            
            foreach ($items->fetchAll() as $i) {
                $chk->execute([$new_id, $i['item']]);
            }

            // Notifikasi
            create_notification($conn, $t['assignee_id'], "Tugas Rutin Masuk: " . $t['title'], "task_detail.php?id=$new_id");

            $conn->commit();
            $count++;
            echo " > Generated Task ID $new_id from Template #{$t['id']}\n";
        }
    }

    echo "[DONE] Total Tasks Generated: $count\n";

} catch (Exception $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    echo "[ERROR] " . $e->getMessage() . "\n";
}
?>