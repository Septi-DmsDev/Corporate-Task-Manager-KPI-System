-- =================================================================
-- TEKNOS TASK MANAGER DATABASE SCHEMA - FINAL V2.3
-- Optimized for: Hierarki Tim, Auto-Close, & Quality Control
-- =================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0; -- Matikan cek FK sementara untuk reset

-- =================================================================
-- 2. TABEL UTAMA (MASTER DATA)
-- =================================================================

-- A. TABEL ROLES (JABATAN)
CREATE TABLE `roles` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `role_name` VARCHAR(50) NOT NULL, 
  `level` INT NOT NULL -- 1=Manager, 2=Kabag, 3=SPV, 4=Staff
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- B. TABEL USERS (PENGGUNA)
CREATE TABLE `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) UNIQUE NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(20),
  `role_id` INT NOT NULL,
  `role_level` INT NOT NULL, -- Disimpan redundan agar query permission lebih cepat
  `parent_id` INT NULL,      -- Atasan langsung (Hierarki V2.3)
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`),
  CONSTRAINT `fk_users_parent` FOREIGN KEY (`parent_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- C. TABEL TASK TEMPLATES (CETAKAN TUGAS RUTIN)
CREATE TABLE `task_templates` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(200) NOT NULL,
  `description` TEXT,
  `assigner_id` INT NULL,    -- Pemberi Tugas (Delegasi)
  `assignee_id` INT NOT NULL, -- Penerima Tugas
  `priority` ENUM('Low', 'Medium', 'High') DEFAULT 'Medium',
  
  -- LOGIKA JADWAL (CRON JOB)
  `frequency` ENUM('daily', 'weekly', 'monthly') NOT NULL DEFAULT 'weekly',
  `day_of_week` TINYINT NULL COMMENT '1=Senin ... 7=Minggu',
  `day_of_month` TINYINT NULL COMMENT '1-31',
  `due_time` TIME DEFAULT '17:00:00',
  `is_active` BOOLEAN DEFAULT 1,
  
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_tpl_assigner` FOREIGN KEY (`assigner_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tpl_assignee` FOREIGN KEY (`assignee_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- D. TABEL TASK TEMPLATE ITEMS (CHECKLIST DEFAULT)
CREATE TABLE `task_template_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `template_id` INT NOT NULL,
  `item` VARCHAR(255) NOT NULL,
  FOREIGN KEY (`template_id`) REFERENCES `task_templates`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =================================================================
-- 3. TABEL TRANSAKSI (OPERASIONAL)
-- =================================================================

-- E. TABEL TASKS (TUGAS HARIAN)
CREATE TABLE `tasks` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `task_template_id` INT NULL, -- Link ke master (NULL jika tugas manual)
  `title` VARCHAR(200) NOT NULL,
  `description` TEXT,
  
  `assigner_id` INT NULL, 
  `assignee_id` INT NOT NULL,
  
  `priority` ENUM('Low', 'Medium', 'High') DEFAULT 'Medium',
  -- Status Lengkap V2.3 (Termasuk Expired & Archive)
  `status` ENUM('Pending', 'In Progress', 'Review', 'Done', 'Hold', 'Expired', 'Archive') DEFAULT 'Pending',
  
  `due_date` DATETIME NULL, -- Menggunakan DATETIME (Tgl + Jam) agar fitur Due Time V2.3 jalan
  
  -- TIMELINE TRACKING
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `work_start_at` DATETIME NULL, -- Waktu klik mulai
  `review_at` DATETIME NULL,     -- Waktu submit laporan
  `done_at` DATETIME NULL,       -- Waktu approve atasan
  
  `decision_note` TEXT NULL,     -- Catatan Atasan (Alasan Reject/Approve)
  
  CONSTRAINT `fk_tasks_template` FOREIGN KEY (`task_template_id`) REFERENCES `task_templates`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tasks_assigner` FOREIGN KEY (`assigner_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tasks_assignee` FOREIGN KEY (`assignee_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- F. TABEL CHECKLIST (REALISASI)
CREATE TABLE `task_checklists` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `task_id` INT NOT NULL,
  `item` VARCHAR(255) NOT NULL,
  `is_checked` BOOLEAN DEFAULT 0,
  
  -- QUALITY CONTROL V2.3
  `assignee_note` TEXT NULL COMMENT 'Catatan staff per item',
  `approval_status` ENUM('Approved', 'Rejected') NULL COMMENT 'Validasi Atasan',
  
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`task_id`) REFERENCES `tasks`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- G. TABEL KOMENTAR & LOG
CREATE TABLE `task_comments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `task_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `message` TEXT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`task_id`) REFERENCES `tasks`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- H. TABEL LAMPIRAN FILE
CREATE TABLE `task_attachments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `task_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `file_name` VARCHAR(255) NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`task_id`) REFERENCES `tasks`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =================================================================
-- 4. TABEL PENDUKUNG (FITUR TAMBAHAN V2.3)
-- =================================================================

-- I. TABEL NOTIFIKASI
CREATE TABLE `notifications` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `message` TEXT NOT NULL,
  `link` VARCHAR(255) NULL,
  `is_read` BOOLEAN DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- J. TABEL FILTER DASHBOARD (PERSISTENT VIEW)
-- Menyimpan preferensi tim mana yang ingin dilihat Manager/Kabag
CREATE TABLE `dashboard_filters` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL COMMENT 'Pemilik Akun',
  `view_user_id` INT NOT NULL COMMENT 'Staff yang dipilih',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`view_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `tasks`
ADD COLUMN `score_quality` DECIMAL(5,2) DEFAULT 0 COMMENT 'Nilai base checklist (0-100)',
ADD COLUMN `score_sla` DECIMAL(5,2) DEFAULT 100 COMMENT 'Faktor ketepatan waktu (100, 50, 0)',
ADD COLUMN `score_final` DECIMAL(5,2) DEFAULT 0 COMMENT 'Nilai Akhir (Quality x SLA Factor)',
ADD COLUMN `rated_at` DATETIME NULL COMMENT 'Waktu penilaian sistem';


-- =================================================================
-- 5. TABEL KPI EDUKASI & JOBDESK

-- 1. TABEL LOG EDUKASI HARIAN
CREATE TABLE `kpi_education` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `date` DATE NOT NULL,
  `category` ENUM('Short', 'Medium', 'Long') NOT NULL,
  `points` INT NOT NULL COMMENT '1, 2, atau 4',
  `content_data` TEXT NOT NULL COMMENT 'JSON: Isi text area',
  `file_path` TEXT NULL COMMENT 'JSON: Path file (khusus Long)',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. TABEL MASTER JOBDESK (TEMPLATE PER USER)
-- Ini di-set oleh Atasan, berlaku "selamanya" sampai diubah
CREATE TABLE `kpi_jobdesk_master` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL COMMENT 'Pemilik Jobdesk (Bawahan)',
  `assigner_id` INT NOT NULL COMMENT 'Pembuat (Atasan)',
  `task_name` VARCHAR(255) NOT NULL,
  `description` TEXT NULL,
  `is_active` BOOLEAN DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. TABEL LAPORAN HARIAN (MONITORING)
-- User mengisi ini setiap hari berdasarkan Master Jobdesk
CREATE TABLE `kpi_daily_report` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `jobdesk_id` INT NOT NULL, -- Link ke Master
  `date` DATE NOT NULL,
  `status` ENUM('Done', 'Not Done', 'Issue') DEFAULT 'Done',
  `notes` TEXT NULL, -- Kendala/Catatan
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`jobdesk_id`) REFERENCES `kpi_jobdesk_master`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Mengubah kolom category agar bisa menampung string bebas (misal: "Mixed")
ALTER TABLE `kpi_education` MODIFY `category` VARCHAR(50) NOT NULL DEFAULT 'Mixed';

-- Memastikan kolom content_data cukup besar untuk menampung JSON detail yang panjang
ALTER TABLE `kpi_education` MODIFY `content_data` LONGTEXT NOT NULL;

-- Menambah kolom approval di tabel laporan harian
ALTER TABLE `kpi_daily_report`
ADD COLUMN `approval_status` ENUM('Pending', 'Approved', 'Rejected', 'Neutral') DEFAULT 'Pending',
ADD COLUMN `approval_score` INT DEFAULT 0 COMMENT '+1, -2, or 0',
ADD COLUMN `approved_by` INT NULL,
ADD COLUMN `approved_at` DATETIME NULL;

-- Mempercepat pencarian bawahan (Hierarki)
ALTER TABLE `users` ADD INDEX `idx_parent` (`parent_id`);
ALTER TABLE `users` ADD INDEX `idx_role` (`role_id`);

-- Mempercepat filter tugas di Dashboard
ALTER TABLE `tasks` ADD INDEX `idx_assignee` (`assignee_id`);
ALTER TABLE `tasks` ADD INDEX `idx_status` (`status`);

-- Mempercepat laporan KPI Bulanan
ALTER TABLE `kpi_daily_report` ADD INDEX `idx_kpi_user_date` (`user_id`, `date`);
-- Tambahkan kolom target edukasi di tabel users
ALTER TABLE `users` 
ADD COLUMN `edu_target` INT NOT NULL DEFAULT 4 COMMENT 'Target edukasi harian khusus user ini';

-- Contoh update: Misal user dengan ID 12 dan 15 targetnya cuma 2 poin
-- Silakan sesuaikan ID-nya dengan data real tim Anda
UPDATE `users` SET `edu_target` = 2 WHERE `id` IN (12, 15);

SET FOREIGN_KEY_CHECKS = 1; -- Nyalakan kembali cek FK