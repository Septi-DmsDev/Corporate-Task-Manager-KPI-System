<?php
// kpi_proses/kpi_education.php - V2.3 (Anti Double Submit)
session_start();
require_once '../db_config.php';
require_once '../functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../index.php"); exit; }
$user_id = $_SESSION['user_id'];
$today = date('Y-m-d');

$stmt_tgt = $conn->prepare("SELECT edu_target FROM users WHERE id = ?");
$stmt_tgt->execute([$user_id]);
$personal_target = $stmt_tgt->fetchColumn() ?: 4;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $total_points = $_POST['total_points_input'];
    if ($total_points < 1) { echo "<script>alert('Gagal: Harus ada minimal 1 aktivitas!'); window.history.back();</script>"; exit; }

    $entries = [];
    $count = count($_POST['tipe']); 
    
    for ($i = 0; $i < $count; $i++) {
        $tipe = $_POST['tipe'][$i];
        $pts = ($tipe == 'Short') ? 1 : (($tipe == 'Medium') ? 2 : 4);
        
        $foto_url = null;
        if (!empty($_FILES['bukti_foto']['name'][$i])) {
            $tmp = $_FILES['bukti_foto']['tmp_name'][$i];
            $ext = pathinfo($_FILES['bukti_foto']['name'][$i], PATHINFO_EXTENSION);
            $new_name = 'IMG_' . time() . '_' . $i . '.' . $ext;
            $dest = '../uploads/' . $new_name;
            if (move_uploaded_file($tmp, $dest)) $foto_url = $dest;
        }

        $doc_url = null;
        if ($tipe == 'Long' && !empty($_FILES['bukti_doc']['name'][$i])) {
            $tmp = $_FILES['bukti_doc']['tmp_name'][$i];
            $ext = pathinfo($_FILES['bukti_doc']['name'][$i], PATHINFO_EXTENSION);
            $new_name = 'DOC_' . time() . '_' . $i . '.' . $ext;
            $dest = '../uploads/' . $new_name;
            if (move_uploaded_file($tmp, $dest)) $doc_url = $dest;
        }

        $entries[] = [
            'type' => $tipe, 'points' => $pts, 'participants' => $_POST['peserta'][$i] ?? '-',
            'time_start' => $_POST['jam_mulai'][$i] ?? '', 'time_end' => $_POST['jam_selesai'][$i] ?? '',
            'material' => $_POST['materi'][$i] ?? '', 'file_path' => $foto_url, 'doc_path' => $doc_url     
        ];
    }

    $json_content = json_encode($entries);
    $cat_label = ($count > 1) ? 'Mixed/Combo' : $entries[0]['type'];

    $stmt = $conn->prepare("INSERT INTO kpi_education (user_id, date, category, points, content_data, file_path) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$user_id, $today, $cat_label, $total_points, $json_content, null]);
    
    header("Location: kpi_education.php?success=1"); exit;
}

// Logika Kalkulasi Poin yang lebih akurat
$logs = $conn->query("SELECT * FROM kpi_education WHERE user_id=$user_id AND date='$today'")->fetchAll();
$total_score_today = 0;
foreach($logs as $l) {
    $parsed = json_decode($l['content_data'], true);
    if($parsed) { foreach($parsed as $item) { $total_score_today += (int)$item['points']; } }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>KPI Edukasi Harian</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="kpi_style.css"> 
    <style>
        .preview-img { width: 100%; max-height: 350px; object-fit: cover; border-radius: 8px; display: none; margin-top: 10px; border: 1px solid #ddd; }
        .edu-item { transition: all 0.3s; border-left: 5px solid #ccc; }
        .btn-remove { position: absolute; top: 10px; right: 10px; }
        .border-short { border-left-color: #0d6efd !important; }
        .border-medium { border-left-color: #198754 !important; }
        .border-long { border-left-color: #ffc107 !important; background-color: #fffbf0; }
    </style>
</head>
<body>

<div class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold text-dark"><i class="fas fa-book-reader text-info me-2"></i> Edukasi Harian</h3>
        <a href="index.php" class="btn btn-outline-secondary btn-modern rounded-pill"><i class="fas fa-arrow-left me-1"></i> Kembali</a>
    </div>

    <div class="score-widget mb-4">
        <div class="d-flex justify-content-between align-items-center position-relative" style="z-index: 2;">
            <div>
                <h5 class="target-text mb-1 text-white-50">Target Personal</h5>
                <h3 class="fw-bold mb-0"><?= $personal_target ?> Poin</h3>
                <small class="text-white-50"><i class="far fa-calendar-alt me-1"></i> <?= date('d F Y') ?></small>
            </div>
            <div class="text-end">
                <div class="score-big"><?= $total_score_today ?><span style="font-size:1.5rem; opacity:0.6;">/<?= $personal_target ?></span></div>
                <div class="badge <?= ($total_score_today >= $personal_target) ? 'bg-white text-success' : 'bg-warning text-dark' ?> rounded-pill px-3 py-2 mt-2">
                    <?= ($total_score_today >= $personal_target) ? 'Target Tercapai! 🎉' : 'Sedang Berjalan (Bisa Dicicil)' ?>
                </div>
            </div>
        </div>
        <i class="fas fa-trophy position-absolute text-white" style="font-size: 10rem; right: -20px; bottom: -20px; opacity: 0.1;"></i>
    </div>

    <div class="kpi-card mb-4">
        <div class="card-header-clean bg-white d-flex justify-content-between align-items-center">
            <span><i class="fas fa-plus-circle me-2 text-primary"></i> Input Cicilan Edukasi</span>
            <span class="badge bg-primary" id="currentTotalBadge">Siap Kirim: 0 Poin</span>
        </div>
        <div class="card-body p-4">
            <form method="POST" enctype="multipart/form-data" id="eduForm" onsubmit="document.getElementById('btnSubmit').disabled=true; document.getElementById('btnSubmit').innerHTML='<i class=\'fas fa-spinner fa-spin me-2\'></i> Sedang Mengunggah...';">
                <input type="hidden" name="total_points_input" id="totalPointsInput" value="0">
                
                <div id="eduContainer"></div>

                <div class="d-grid gap-2 d-md-flex justify-content-md-center mb-3 pt-2">
                    <button type="button" class="btn btn-outline-primary rounded-pill px-4" onclick="addActivity('Short')"><i class="fas fa-bolt me-1"></i> Short (1 Poin)</button>
                    <button type="button" class="btn btn-outline-success rounded-pill px-4" onclick="addActivity('Medium')"><i class="fas fa-book-open me-1"></i> Medium (2 Poin)</button>
                    <button type="button" class="btn btn-outline-warning rounded-pill px-4" onclick="addActivity('Long')"><i class="fas fa-graduation-cap me-1"></i> Long (4 Poin)</button>
                </div>

                <div class="alert alert-info small text-center mb-2"><i class="fas fa-info-circle"></i> Anda sekarang dapat mensubmit aktivitas satu per satu secara cicilan.</div>

                <button type="submit" class="btn btn-secondary btn-modern w-100 shadow" id="btnSubmit" disabled>
                    <i class="fas fa-paper-plane me-2"></i> Pilih Aktivitas Dulu
                </button>
            </form>
        </div>
    </div>

    <div class="kpi-card">
        <div class="card-header-clean"><i class="fas fa-history me-2 text-secondary"></i> Riwayat Cicilan Hari Ini</div>
        <div class="card-body p-0">
            <ul class="list-group list-group-flush">
                <?php if(empty($logs)): ?>
                    <li class="list-group-item p-4 text-center text-muted">Belum ada aktivitas dilaporkan hari ini.</li>
                <?php endif; ?>
                <?php foreach($logs as $l): $entries = json_decode($l['content_data'], true); ?>
                    <?php if($entries): foreach($entries as $item): ?>
                    <li class="list-group-item p-4 border-bottom">
                        <div class="row">
                            <div class="col-md-8">
                                <div class="d-flex align-items-center mb-2">
                                    <span class="badge bg-dark me-2"><?= $item['type'] ?></span>
                                    <span class="fw-bold text-dark"><?= htmlspecialchars($item['material']) ?></span>
                                </div>
                                <div class="text-muted small mb-1"><i class="fas fa-users me-2 text-secondary" style="width:20px"></i> Peserta: <?= htmlspecialchars($item['participants']) ?></div>
                                <div class="text-muted small mb-1"><i class="far fa-clock me-2 text-secondary" style="width:20px"></i> Jam: <?= htmlspecialchars($item['time_start']) ?> - <?= htmlspecialchars($item['time_end']) ?></div>
                                
                                <?php if(!empty($item['doc_path'])): ?>
                                    <div class="mt-2"><a href="<?= $item['doc_path'] ?>" target="_blank" class="text-decoration-none small fw-bold text-danger border border-danger px-2 py-1 rounded"><i class="fas fa-file-pdf me-1"></i> Download Materi</a></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-4 text-end">
                                <span class="fw-bold text-warning fs-5">+<?= $item['points'] ?> Poin</span>
                                <?php if(!empty($item['file_path'])): ?>
                                    <div class="mt-2"><a href="<?= $item['file_path'] ?>" target="_blank" class="btn btn-sm btn-outline-info rounded-pill"><i class="fas fa-image me-1"></i> Bukti Foto</a></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                    <?php endforeach; endif; ?>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<script>
let rowCount = 0;
let currentTotal = 0;

function addActivity(type) {
    let points = 0; let colorClass = ''; let docInputHTML = ''; 
    if(type === 'Short') { points = 1; colorClass = 'border-short'; } 
    else if(type === 'Medium') { points = 2; colorClass = 'border-medium'; } 
    else { points = 4; colorClass = 'border-long'; docInputHTML = `<div class="col-md-12 mt-2 p-2 bg-warning bg-opacity-10 rounded border border-warning"><label class="small fw-bold text-dark"><i class="fas fa-file-alt me-1"></i> Upload Dokumen Materi (PDF/PPT)</label><input type="file" name="bukti_doc[]" class="form-control form-control-sm mt-1" accept=".pdf,.ppt,.pptx,.doc,.docx" required></div>`; }

    rowCount++;
    const hiddenDocInput = (type !== 'Long') ? `<div class="d-none"><input type="file" name="bukti_doc[]"></div>` : docInputHTML;

    const html = `
    <div class="card mb-3 shadow-sm edu-item ${colorClass}" id="row_${rowCount}">
        <div class="card-body position-relative">
            <button type="button" class="btn-close btn-remove" onclick="removeActivity(${rowCount}, ${points})" aria-label="Close"></button>
            <h6 class="fw-bold mb-3 text-uppercase text-muted small ls-1">${type === 'Long' ? '<i class="fas fa-star text-warning"></i> ' : ''}${type} Activity (${points} Poin)</h6>
            <input type="hidden" name="tipe[]" value="${type}">
            <div class="row g-2">
                <div class="col-md-6"><label class="small fw-bold">Materi Edukasi</label><input type="text" name="materi[]" class="form-control form-control-sm" required></div>
                <div class="col-md-6"><label class="small fw-bold">Peserta</label><input type="text" name="peserta[]" class="form-control form-control-sm" required></div>
                <div class="col-md-3"><label class="small fw-bold">Mulai</label><input type="time" name="jam_mulai[]" class="form-control form-control-sm" required></div>
                <div class="col-md-3"><label class="small fw-bold">Selesai</label><input type="time" name="jam_selesai[]" class="form-control form-control-sm" required></div>
                <div class="col-md-12"><label class="small fw-bold">Bukti Foto</label><input type="file" name="bukti_foto[]" class="form-control form-control-sm" accept="image/*" required onchange="previewImage(this, 'preview_${rowCount}')"><img id="preview_${rowCount}" class="preview-img"></div>
                ${hiddenDocInput}
            </div>
        </div>
    </div>`;

    document.getElementById('eduContainer').insertAdjacentHTML('beforeend', html);
    updateTotal(points);
}

function removeActivity(id, points) { document.getElementById(`row_${id}`).remove(); updateTotal(-points); }

function updateTotal(points) {
    currentTotal += points;
    document.getElementById('totalPointsInput').value = currentTotal;
    document.getElementById('currentTotalBadge').innerText = `Siap Kirim: ${currentTotal} Poin`;
    const btn = document.getElementById('btnSubmit');
    if(currentTotal > 0) { btn.disabled = false; btn.innerHTML = `<i class="fas fa-paper-plane me-2"></i> Kirim Laporan (${currentTotal} Poin)`; btn.classList.remove('btn-secondary'); btn.classList.add('btn-primary'); } 
    else { btn.disabled = true; btn.innerHTML = `<i class="fas fa-paper-plane me-2"></i> Pilih Aktivitas Dulu`; btn.classList.add('btn-secondary'); btn.classList.remove('btn-primary'); }
}

function previewImage(input, previewId) {
    const preview = document.getElementById(previewId);
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) { preview.src = e.target.result; preview.style.display = 'block'; }
        reader.readAsDataURL(input.files[0]);
    } else { preview.style.display = 'none'; }
}
</script>
</body>
</html>