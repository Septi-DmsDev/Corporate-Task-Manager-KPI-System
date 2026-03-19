<?php
// cron_generate_monthly_tasks.php
// Jalankan via Cron Job: 0 23 25 * * php /path/to/file.php

require_once 'db_config.php'; // Pastikan path ini benar di server

try {
    // 1. Tentukan Range Tanggal (Periode Kerja: 26 bulan ini s.d. 25 bulan depan)
    $currentDate = new DateTime(); 
    $startDate   = (clone $currentDate)->modify('+1 day'); // Mulai tgl 26
    $endDate     = (clone $startDate)->modify('+1 month')->modify('-1 day'); // Sampai tgl 25

    echo "[INFO] Start Generating tasks: " . $startDate->format('Y-m-d') . " to " . $endDate->format('Y-m-d') . "\n";

    // 2. Ambil Template Aktif
    $stmt = $conn->query("SELECT * FROM task_templates WHERE is_active = 1");
    $templates = $stmt->fetchAll();

    // 3. Iterasi per Tanggal
    $period = new DatePeriod(
         $startDate,
         new DateInterval('P1D'),
         $endDate->modify('+1 day')
    );

    $count = 0;

    foreach ($period as $date) {
        $currentDayOfWeek = $date->format('N'); // 1 (Mon) - 7 (Sun)
        $currentDayOfMonth = $date->format('j'); // 1 - 31

        foreach ($templates as $tpl) {
            $shouldCreate = false;

            // Cek Logika Frekuensi
            if ($tpl['frequency'] === 'daily') {
                $shouldCreate = true;
            } elseif ($tpl['frequency'] === 'weekly' && $tpl['day_of_week'] == $currentDayOfWeek) {
                $shouldCreate = true;
            } elseif ($tpl['frequency'] === 'monthly' && $tpl['day_of_month'] == $currentDayOfMonth) {
                $shouldCreate = true;
            }

            // 4. Siapkan Data Insert
            if ($shouldCreate) {
                // Cek Duplikasi
                $check = $conn->prepare("SELECT id FROM tasks WHERE task_template_id = ? AND due_date = ?");
                $check->execute([$tpl['id'], $date->format('Y-m-d')]);
                
                if ($check->rowCount() == 0) {
                    $insert = $conn->prepare("INSERT INTO tasks (task_template_id, title, description, assignee_id, due_date, status, assigner_id) VALUES (?, ?, ?, ?, ?, 'Pending', NULL)");
                    // assigner_id NULL karena dibuat oleh Sistem
                    
                    $insert->execute([
                        $tpl['id'], 
                        $tpl['title'], 
                        $tpl['description'],
                        $tpl['assignee_id'], // Perbaikan nama kolom
                        $date->format('Y-m-d')
                    ]);
                    
                    echo "OK: {$tpl['title']} -> {$date->format('Y-m-d')}\n";
                    $count++;
                }
            }
        }
    }
    echo "[SUCCESS] Total $count tugas berhasil dibuat.\n";

} catch (PDOException $e) {
    echo "[ERROR] Database: " . $e->getMessage() . "\n";
}
?>