# Corporate Task Manager & KPI System (PWA Ready)

Sistem informasi internal berbasis web untuk mengelola penugasan karyawan, melacak produktivitas harian, dan menghitung metrik *Key Performance Indicator* (KPI). Aplikasi ini dirancang dengan arsitektur *Progressive Web App* (PWA) agar dapat diakses seperti aplikasi *native* melalui perangkat *mobile* karyawan.

## 🚀 Alur Kerja Sistem (Workflow)

1. **Task Management:** Admin atau sistem (via *Cron*) membuat daftar tugas (Harian/Bulanan). Karyawan memperbarui progres tugas tersebut (To-Do -> In Progress -> Done).
2. **KPI Daily Input:** Setiap akhir hari, karyawan wajib mengisi laporan metrik harian (KPI Daily) berdasarkan tugas yang diselesaikan.
3. **Manager Approval:** Atasan (Manager/Lead) meninjau dan menyetujui (*approve*) atau menolak (*reject*) laporan KPI harian bawahan mereka.
4. **Performance Report:** Sistem akan mengkalkulasi skor KPI secara otomatis dan menampilkannya dalam bentuk laporan bulanan di dasbor.

## 🧩 Detail Fitur

**1. Modul Task & Produktivitas**
* `task_add.php` & `task_detail.php`: Form pembuatan tugas dengan parameter *deadline*, prioritas, dan *assignee*.
* Otomatisasi Tugas Bulanan: *Generate* tugas rutin secara otomatis tanpa input manual (`cron_generate_monthly_tasks.php`).
* *Real-time Notifications*: Polling notifikasi via API (`api_check_notif.php`) untuk *update* tugas.

**2. Modul KPI & Evaluasi**
* `kpi_daily.php`: Antarmuka input pencapaian harian karyawan.
* `kpi_approval.php`: Antarmuka persetujuan berjenjang oleh atasan.
* `kpi_report.php` & `tools_recalculate.php`: Kalkulator metrik dan *generate* laporan performa.

**3. Infrastruktur & PWA**
* `sw.js` (Service Worker): Menangani *caching* aset agar aplikasi tetap bisa memuat antarmuka dasar saat koneksi lambat/putus (*offline support*).
* `manifest.json`: Konfigurasi metadata agar web dapat di-*install* ke *home screen* HP karyawan (Ikon, Nama Aplikasi, Tema Warna).

## 🛠️ Tech Stack & Spesifikasi

* **Front-End:** HTML5, CSS3, Vanilla JS, PWA (Service Workers, Web App Manifest).
* **Back-End:** PHP Native.
* **Database:** MySQL/MariaDB.
* **Background Process:** Linux Cron Jobs.

## 📂 Struktur Direktori Lengkap

```text
├── assets/                     # Aset statis (CSS, JS, Images, Icons untuk PWA)
├── kpi_proses/                 # Core logic untuk perhitungan dan form KPI
│   ├── kpi_style.css           # Styling khusus modul KPI
│   ├── kpi_daily.php           
│   ├── kpi_approval.php        
│   └── kpi_report.php          
│
├── db_config.php               # Konfigurasi kredensial koneksi Database
├── index.html                  # Entry point / Landing Page (PWA shell)
├── dashboard.php               # Dasbor utama karyawan
├── profile.php                 # Manajemen profil karyawan
│
├── team_setting.php            # Pengaturan struktur hierarki tim (Lead -> Staff)
├── users.php                   # Manajemen CRUD data karyawan/user
│
├── task_add.php                # Penambahan tugas baru
├── task_detail.php             # Rincian dan log aktivitas tugas
│
├── api_check_notif.php         # Endpoint JSON untuk polling notifikasi
├── notifications.php           # Halaman daftar notifikasi
│
├── cron_runner.php                 # Master file pengeksekusi job otomatis
├── cron_generate_monthly_tasks.php # Logic pembuatan task bulanan
├── tools_recalculate.php           # Script kalkulasi ulang skor KPI
│
├── sw.js                       # Service Worker untuk fitur Offline/PWA
├── manifest.json               # Web App Manifest untuk fitur Add to Homescreen
└── code tabel utama.sql        # Skema struktur tabel database (DDL)
⚙️ Panduan Instalasi (Server & Local)
1. Setup Database & Aplikasi

Buat database di MySQL (misal: db_task_kpi).

Lakukan import struktur tabel dari file code tabel utama.sql.

Sesuaikan parameter koneksi (DB_HOST, DB_USER, DB_PASS, DB_NAME) pada file db_config.php.

Pindahkan seluruh file ke document root server (htdocs atau /var/www/html).

2. Setup PWA (Penting)

Syarat wajib PWA: Sistem harus dijalankan di atas protokol HTTPS (kecuali localhost untuk development). Jika di-deploy ke production, pastikan SSL/TLS sudah aktif agar sw.js bisa bekerja.

3. Konfigurasi Cron Jobs (Linux Production Server)
Agar tugas rutin dan kalkulasi KPI berjalan otomatis, tambahkan script berikut ke dalam konfigurasi crontab server Anda. Buka terminal server dan ketik crontab -e:

Bash
# Jalankan cron_runner.php setiap jam 00:00 (Tengah Malam)
0 0 * * * /usr/bin/php /var/www/html/path-ke-proyek/cron_runner.php >> /var/log/cron_task_manager.log 2>&1
(Sesuaikan path /usr/bin/php dan /var/www/html/... dengan konfigurasi environment server Anda).