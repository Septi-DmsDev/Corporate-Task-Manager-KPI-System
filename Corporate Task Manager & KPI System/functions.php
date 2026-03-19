<?php
// functions.php - V3.4 (With Sender ID Support)
date_default_timezone_set('Asia/Jakarta');

/**
 * 1. Fungsi Rekursif: Ambil ID Bawahan
 */
function get_subordinates_ids($conn, $user_id) {
    $ids = []; 
    $ids[] = $user_id;
    $stmt = $conn->prepare("SELECT id FROM users WHERE parent_id = ?");
    $stmt->execute([$user_id]);
    $direct_subordinates = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($direct_subordinates as $sub_id) {
        $child_ids = get_subordinates_ids($conn, $sub_id);
        $ids = array_merge($ids, $child_ids);
    }
    return array_unique($ids);
}

/**
 * 2. Fungsi Strict: Ambil Bawahan Langsung
 */
function get_direct_subordinates($conn, $user_id) {
    // FIX: Tambahkan u.edu_target agar bisa dibaca oleh Dashboard Modal
    $sql = "SELECT u.id, u.name, u.email, u.role_id, r.role_name, u.edu_target 
            FROM users u 
            LEFT JOIN roles r ON u.role_id = r.id 
            WHERE u.parent_id = ? 
            ORDER BY u.name ASC";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$user_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * 3. Helper Warna Badge Status
 */
function get_status_badge($status) {
    switch($status) {
        case 'Pending': return 'bg-secondary';
        case 'In Progress': return 'bg-primary';
        case 'Review': return 'bg-warning text-dark';
        case 'Done': return 'bg-success';
        case 'Hold': return 'bg-danger';
        case 'Expired': return 'bg-dark text-white';
        default: return 'bg-light text-dark';
    }
}

/**
 * 4. Helper Border Status
 */
function get_status_border($st) {
    if($st=='Pending') return 'border-secondary';
    if($st=='In Progress') return 'border-primary';
    if($st=='Review') return 'border-warning';
    if($st=='Done') return 'border-success';
    if($st=='Expired') return 'border-danger'; 
    return 'border-light';
}

/**
 * 5. Sistem Notifikasi (UPDATED: Support Sender ID)
 * $sender_id = NULL artinya dikirim oleh "System"
 */
function create_notification($conn, $user_id, $message, $link = '#', $sender_id = NULL) {
    if (isset($_SESSION['user_id']) && $user_id == $_SESSION['user_id']) return; // Jangan notif ke diri sendiri
    
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, created_by, message, link, created_at) VALUES (?, ?, ?, ?, NOW())");
    $stmt->execute([$user_id, $sender_id, $message, $link]);
}

function count_unread_notifications($conn, $user_id) {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    return $stmt->fetchColumn();
}

function get_unread_notifications($conn, $user_id) {
    // Join ke tabel users untuk ambil nama pengirim (jika ada)
    $sql = "SELECT n.*, s.name as sender_name 
            FROM notifications n 
            LEFT JOIN users s ON n.created_by = s.id 
            WHERE n.user_id = ? AND n.is_read = 0 
            ORDER BY n.created_at DESC LIMIT 10";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$user_id]);
    return $stmt->fetchAll();
}

/**
 * 6. Otomatisasi: Auto Close Expired
 */
function auto_close_expired_tasks($conn) {
    $sql = "SELECT id, title, assignee_id FROM tasks 
            WHERE status IN ('Pending', 'In Progress', 'Review') 
            AND due_date < (NOW() - INTERVAL 2 DAY) 
            AND due_date IS NOT NULL";
    $stmt = $conn->query($sql);
    $expired_tasks = $stmt->fetchAll();
    if (count($expired_tasks) > 0) {
        foreach ($expired_tasks as $t) {
            $conn->prepare("UPDATE tasks SET status = 'Expired', updated_at = NOW() WHERE id = ?")->execute([$t['id']]);
            $msg = "[SYSTEM] <b>Tugas Ditutup Otomatis (Expired H+2).</b><br>Melewati batas toleransi keterlambatan 2 hari. Nilai otomatis 0.";
            $conn->prepare("INSERT INTO task_comments (task_id, user_id, message, created_at) VALUES (?, 1, ?, NOW())")->execute([$t['id'], $msg]);
            $conn->prepare("UPDATE tasks SET score_quality=0, score_sla=0, score_final=0, rated_at=NOW() WHERE id=?")->execute([$t['id']]);
            
            // Notif System (Sender NULL)
            create_notification($conn, $t['assignee_id'], "Tugas EXPIRED (H+2): " . substr($t['title'], 0, 20) . "...", "task_detail.php?id=" . $t['id'], NULL);
        }
    }
}

/**
 * 7. Scoring Engine (Fair Logic + Manager Alert)
 */
function calculate_task_score($conn, $task_id) {
    $stmt = $conn->prepare("SELECT * FROM tasks WHERE id = ?");
    $stmt->execute([$task_id]);
    $task = $stmt->fetch();

    if (!$task || $task['status'] != 'Done') return false;
    
    $staff_finish_time = !empty($task['review_at']) ? $task['review_at'] : $task['done_at'];
    $manager_finish_time = $task['done_at'];

    // Quality Score
    $stmt_chk = $conn->prepare("SELECT * FROM task_checklists WHERE task_id = ?");
    $stmt_chk->execute([$task_id]);
    $items = $stmt_chk->fetchAll();
    
    $quality_score = 0;
    if (count($items) > 0) {
        $weight_per_item = 100 / count($items);
        foreach ($items as $item) {
            if ($item['approval_status'] == 'Approved') $quality_score += $weight_per_item; 
            elseif ($item['approval_status'] == 'Rejected') $quality_score += ($weight_per_item * 0.70); 
        }
    } else {
        $quality_score = 100;
    }

    // SLA Factor
    $sla_factor = 1.0; 
    $sla_desc = "Tepat Waktu (100%)";

    if ($task['due_date']) {
        $due = strtotime($task['due_date']);
        $submitted = strtotime($staff_finish_time);
        $diff_seconds = $submitted - $due;
        
        if ($diff_seconds > 0) {
            $hours_late = $diff_seconds / 3600;
            if ($hours_late <= 24) { 
                $sla_factor = 0.75; $sla_desc = "Telat Submit < 24 Jam (Potong 35%)"; 
            } else { 
                $sla_factor = 0; $sla_desc = "Telat Submit > 24 Jam (0%)"; 
            }
        }
    }

    $final_score = $quality_score * $sla_factor;

    $upd = $conn->prepare("UPDATE tasks SET score_quality = ?, score_sla = ?, score_final = ?, rated_at = NOW() WHERE id = ?");
    $upd->execute([round($quality_score, 2), ($sla_factor * 100), round($final_score, 2), $task_id]);

    // MANAGER ALERT
    if (!empty($task['review_at'])) {
        $mgr_start = strtotime($task['review_at']);
        $mgr_end = strtotime($manager_finish_time);
        $delay_seconds = $mgr_end - $mgr_start;
        
        if ($delay_seconds > 86400) {
            $hours_delay = round($delay_seconds / 3600, 1);
            $msg = "[SYSTEM ALERT] ⚠️ <b>Perhatian untuk Atasan:</b><br>Staff sudah melaporkan tugas, namun baru di-approve setelah <b>{$hours_delay} Jam</b>.<br>Sistem mengamankan nilai Staff berdasarkan waktu pelaporan.";
            $conn->prepare("INSERT INTO task_comments (task_id, user_id, message, created_at) VALUES (?, 1, ?, NOW())")->execute([$task_id, $msg]);
        }
    }

    return ['quality' => round($quality_score, 2), 'sla_pct' => ($sla_factor * 100), 'sla_desc' => $sla_desc, 'final' => round($final_score, 2)];
}

/**
 * 8. Helper Pagination
 */
function get_pagination_links($current_page, $total_pages, $base_url) {
    if ($total_pages <= 1) return '';
    $html = '<nav><ul class="pagination justify-content-center">';
    $disabled_prev = ($current_page <= 1) ? 'disabled' : '';
    $prev_page = $current_page - 1;
    $html .= "<li class='page-item $disabled_prev'><a class='page-link' href='$base_url&page=$prev_page'>&laquo;</a></li>";
    for ($i = 1; $i <= $total_pages; $i++) {
        $active = ($i == $current_page) ? 'active' : '';
        $html .= "<li class='page-item $active'><a class='page-link' href='$base_url&page=$i'>$i</a></li>";
    }
    $disabled_next = ($current_page >= $total_pages) ? 'disabled' : '';
    $next_page = $current_page + 1;
    $html .= "<li class='page-item $disabled_next'><a class='page-link' href='$base_url&page=$next_page'>&raquo;</a></li>";
    $html .= '</ul></nav>';
    return $html;
}

/**
 * 9. KPI Late Validator Checker (Untuk Atasan dari Atasan)
 */
function check_late_validations($conn, $user_id) {
    // 1. Cek Waktu: Hanya jalan jika sudah lewat jam 09:00
    if (date('H') < 9) return; 
    
    $yesterday = date('Y-m-d', strtotime("-1 day"));
    
    // 2. Ambil Bawahan Langsung (Para Manager/SPV)
    $managers = get_direct_subordinates($conn, $user_id);
    
    foreach ($managers as $mgr) {
        $mgr_id = $mgr['id'];
        
        // 3. Cek apakah Manager ini punya bawahan (Staff)?
        $staffs = get_direct_subordinates($conn, $mgr_id);
        if (empty($staffs)) continue; 
        
        // 4. Cek apakah ada laporan staff kemarin yang status approvalnya masih 'Pending'?
        $sql = "SELECT COUNT(*) FROM kpi_daily_report r
                JOIN users u ON r.user_id = u.id
                WHERE u.parent_id = ?        
                AND r.date = ?               
                AND r.approval_status = 'Pending'"; 
        
        $stmt = $conn->prepare($sql);
        $stmt->execute([$mgr_id, $yesterday]);
        $pending_count = $stmt->fetchColumn();
        
        if ($pending_count > 0) {
            // 5. Kirim Notifikasi ke Saya (Big Boss)
            $msg = "⚠️ <b>Kelalaian Manager:</b> Sdr. {$mgr['name']} belum memvalidasi $pending_count laporan timnya untuk tanggal $yesterday. Deadline jam 09:00 terlewati.";
            
            // Cek duplikat notif hari ini biar gak spam
            $cek_notif = $conn->prepare("SELECT id FROM notifications WHERE user_id=? AND message LIKE ? AND DATE(created_at) = CURDATE()");
            $cek_notif->execute([$user_id, "%Kelalaian Manager: Sdr. {$mgr['name']}%"]);
            
            if ($cek_notif->rowCount() == 0) {
                // Pastikan fungsi create_notification mendukung 5 parameter di functions.php Anda
                // Jika error parameter, hapus NULL yang terakhir.
                create_notification($conn, $user_id, $msg, "kpi_approval.php?inspect_id=$mgr_id", NULL);
            }
        }
    }
}

/**
 * 10. Task Manager Late Approval Monitor (ACUAN: Waktu Setor + 6 Jam)
 */
function check_stagnant_reviews($conn, $user_id) {
    $my_subordinates = get_direct_subordinates($conn, $user_id);
    if (empty($my_subordinates)) return;
    
    $sub_ids = array_column($my_subordinates, 'id');
    $in_ids = implode(',', $sub_ids);
    
    // GANTI ACUAN KE updated_at (Waktu Setor)
    $sql = "SELECT t.id, t.title, u.name as assigner_name 
            FROM tasks t
            JOIN users u ON t.assigner_id = u.id
            WHERE t.assigner_id IN ($in_ids)
            AND t.status = 'Review'
            AND NOW() > DATE_ADD(t.updated_at, INTERVAL 6 HOUR) -- Telat jika > 6 jam sejak disetor
            LIMIT 5";
            
    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $stuck_tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($stuck_tasks as $task) {
        $msg = "⚠️ <b>Telat Approval:</b> Tugas '{$task['title']}' sudah disetor > 6 jam lalu tapi belum divalidasi.";
        
        $cek = $conn->prepare("SELECT id FROM notifications WHERE user_id=? AND message LIKE ? AND DATE(created_at) = CURDATE()");
        $cek->execute([$user_id, "%{$task['title']}%"]);
        
        if ($cek->rowCount() == 0) {
            create_notification($conn, $user_id, $msg, "task_detail.php?id={$task['id']}", NULL);
        }
    }
}
/**
 * Fungsi untuk mengganti password user
 * Digunakan di profile.php
 */
function change_user_password($conn, $user_id, $new_password) {
    // 1. Hash password baru agar aman (Enkripsi)
    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
    
    // 2. Update ke database
    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
    
    if ($stmt->execute([$hashed_password, $user_id])) {
        return true; // Berhasil
    } else {
        return false; // Gagal
    }
}
?>