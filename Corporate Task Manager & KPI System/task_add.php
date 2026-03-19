<?php
// task_add.php - V3.1 FIXED (Strict Assignment)
session_start();
require_once 'db_config.php';
require_once 'functions.php';

// Cek Login
if (!isset($_SESSION['user_id'])) { header("Location: index.php"); exit; }

$user_id = $_SESSION['user_id'];
$role_level = $_SESSION['role_level'];
$error = '';

// Ambil list user untuk dropdown (Hanya Bawahan Langsung)
// Menggunakan get_direct_subordinates dari functions.php
// Tidak ada lagi pengecualian Level 1, semua harus sesuai rantai komando.
$subordinates = get_direct_subordinates($conn, $user_id);
$assignable_users = $subordinates; 

// Tambahkan diri sendiri ke dropdown
array_unshift($assignable_users, ['id' => $user_id, 'name' => $_SESSION['user_name'] . ' (Saya)', 'role_name' => 'Me']);

// PROSES SIMPAN
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $title = trim($_POST['title']);
    $priority = $_POST['priority'];
    $assignee_id = $_POST['assignee_id'];
    $description = trim($_POST['description']);
    $raw_due_date = $_POST['due_date']; 
    $due_date = !empty($raw_due_date) ? str_replace('T', ' ', $raw_due_date) . ':00' : NULL;
    $checklists = isset($_POST['checklists']) ? $_POST['checklists'] : [];

    if (empty($title) || empty($assignee_id)) {
        $error = "Judul dan Penerima Tugas wajib diisi!";
    } else {
        try {
            $conn->beginTransaction();
            $sql = "INSERT INTO tasks (title, description, assigner_id, assignee_id, priority, status, due_date, created_at) 
                    VALUES (:title, :desc, :assigner, :assignee, :prio, 'Pending', :due, NOW())";
            $stmt = $conn->prepare($sql);
            $stmt->execute([
                'title' => $title, 'desc' => $description, 'assigner' => $user_id, 
                'assignee' => $assignee_id, 'prio' => $priority, 'due' => $due_date
            ]);
            $new_task_id = $conn->lastInsertId();

            if (!empty($checklists)) {
                $sql_check = "INSERT INTO task_checklists (task_id, item, is_checked) VALUES (?, ?, 0)";
                $stmt_check = $conn->prepare($sql_check);
                foreach ($checklists as $item) {
                    if (!empty(trim($item))) $stmt_check->execute([$new_task_id, trim($item)]);
                }
            }
            create_notification($conn, $assignee_id, "Tugas Baru: " . substr($title, 0, 20) . "...", "task_detail.php?id=$new_task_id");
            $conn->commit();
            header("Location: dashboard.php"); exit;
        } catch (PDOException $e) {
            $conn->rollBack();
            $error = "Gagal menyimpan data: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Tugas Baru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-light">
    <div class="container mt-4 mb-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white py-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="mb-0 fw-bold"><i class="fas fa-plus-circle text-primary me-2"></i>Buat Tugas Baru</h5>
                            <a href="dashboard.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-times"></i> Batal</a>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <?php if ($error): ?> <div class="alert alert-danger"><i class="fas fa-exclamation-triangle me-2"></i><?= $error ?></div> <?php endif; ?>
                        <form method="POST" action="">
                            <div class="row mb-3">
                                <div class="col-md-8"><label class="form-label fw-bold">Judul Tugas <span class="text-danger">*</span></label><input type="text" name="title" class="form-control" required placeholder="Contoh: Laporan Keuangan"></div>
                                <div class="col-md-4"><label class="form-label fw-bold">Prioritas</label><select name="priority" class="form-select"><option value="Medium">Medium</option><option value="High">High (Urgent)</option><option value="Low">Low (Santai)</option></select></div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6"><label class="form-label fw-bold">Tugaskan Kepada <span class="text-danger">*</span></label>
                                    <select name="assignee_id" class="form-select" required>
                                        <option value="">-- Pilih Personil --</option>
                                        <?php foreach ($assignable_users as $user): ?>
                                            <option value="<?= $user['id'] ?>" <?= ($user['id'] == $user_id) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($user['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6"><label class="form-label fw-bold">Deadline</label><input type="datetime-local" name="due_date" class="form-control"></div>
                            </div>
                            <div class="mb-4"><label class="form-label fw-bold">Deskripsi</label><textarea name="description" class="form-control" rows="3"></textarea></div>
                            <div class="card bg-light border-0 mb-4"><div class="card-body"><label class="form-label fw-bold d-block">Checklist Pekerjaan</label><div id="checklist-container"><div class="input-group mb-2"><span class="input-group-text bg-white"><i class="fas fa-check-square text-muted"></i></span><input type="text" name="checklists[]" class="form-control" placeholder="Item 1..."></div></div><button type="button" class="btn btn-sm btn-outline-primary mt-2" onclick="addChecklist()"><i class="fas fa-plus"></i> Tambah Item</button></div></div>
                            <hr><div class="d-flex justify-content-end"><button type="submit" class="btn btn-primary px-4"><i class="fas fa-paper-plane me-1"></i> Simpan</button></div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
        function addChecklist() { const container = document.getElementById('checklist-container'); const div = document.createElement('div'); div.className = 'input-group mb-2'; div.innerHTML = `<span class="input-group-text bg-white"><i class="fas fa-check-square text-muted"></i></span><input type="text" name="checklists[]" class="form-control" placeholder="Item selanjutnya..." required><button type="button" class="btn btn-outline-danger" onclick="this.parentElement.remove()"><i class="fas fa-times"></i></button>`; container.appendChild(div); div.querySelector('input').focus(); }
    </script>
</body>
</html>