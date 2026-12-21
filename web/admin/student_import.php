<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/BatchService.php';
require_once __DIR__ . '/../../php/services/StudentImportService.php';

$admin = requireAdmin();

if (($_GET['download'] ?? '') === 'template') {
    StudentImportService::outputSampleTemplate();
}

$preview = null;
$selectedBatch = trim((string) ($_GET['batch_code'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? '';
    try {
        if ($act === 'preview_excel') {
            $batchCode = trim((string) ($_POST['batch_code'] ?? ''));
            $selectedBatch = $batchCode;
            $stagedPath = StudentImportService::stageUploadedExcel($_FILES['excel_file'] ?? []);
            try {
                $preview = StudentImportService::parseAndValidate($stagedPath, $batchCode);
                $_SESSION['_pending_student_import'] = [
                    'batch_code' => $batchCode,
                    'rows' => $preview['rows'],
                ];
            } finally {
                if (is_file($stagedPath)) {
                    @unlink($stagedPath);
                }
            }
        } elseif ($act === 'commit_import') {
            $pending = $_SESSION['_pending_student_import'] ?? null;
            if (!$pending) {
                throw new RuntimeException('No staged student import found. Please upload the .xlsx file again.');
            }
            $res = StudentImportService::commitImport($pending['batch_code'], $pending['rows'], $admin['username']);
            $committedBatch = $pending['batch_code'];
            unset($_SESSION['_pending_student_import']);
            flash('success', "Committed {$res['inserted_count']} student(s) into batch {$committedBatch} with reg_no and AES-256 encrypted Aadhaar.");
            redirect(app_url('web/admin/student_import.php?batch_code=' . urlencode($committedBatch)));
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
}

$activeNav = 'student_import';
$pageTitle = 'M2 · Student Excel Import';
require __DIR__ . '/../partials/layout_top.php';

$batches = BatchService::listBatches();
$registeredStudents = StudentImportService::listStudents($selectedBatch !== '' ? $selectedBatch : null);
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M2 · Student Excel Dataset Import</h3>
        <div class="text-muted small">Upload NIELIT Online Registration <code>.xlsx</code> · Assigns <code>reg_no</code> (<code>BatchCode/001</code>) · AES-256 Aadhaar Encryption</div>
    </div>
    <a href="?download=template" class="btn btn-sm btn-outline-primary">
        <i class="fa-light fa-file-excel me-1"></i> Download Registration Template .xlsx
    </a>
</div>

<div class="card card-nielit mb-4">
    <div class="card-header">Upload Student Registration Excel (.xlsx)</div>
    <div class="card-body">
        <form method="post" enctype="multipart/form-data" class="row g-3 align-items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="preview_excel">
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Target ACTIVE Batch</label>
                <select name="batch_code" class="form-select form-select-sm" required>
                    <option value="">Select Active Batch...</option>
                    <?php foreach ($batches as $b): if ($b['status'] !== 'ACTIVE') continue; ?>
                        <option value="<?= e($b['batch_code']) ?>" <?= $selectedBatch === $b['batch_code'] ? 'selected' : '' ?>>
                            <?= e($b['batch_code'] . ' — ' . $b['course_name'] . ' (' . $b['mobilizer_name'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">NIELIT Registration Excel (.xlsx)</label>
                <input type="file" name="excel_file" accept=".xlsx" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-teal btn-sm w-100">Parse &amp; Validate Preview</button>
            </div>
        </form>
    </div>
</div>

<?php if ($preview !== null): ?>
<div class="card card-nielit mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Import Preview — Batch <?= e($preview['batch']['batch_code']) ?></span>
        <span class="small">
            Total: <?= (int) $preview['total'] ?> |
            Valid: <strong class="text-info"><?= (int) $preview['valid_count'] ?></strong> |
            Duplicates: <strong class="text-warning"><?= (int) $preview['duplicates'] ?></strong> |
            Errors: <strong class="text-danger"><?= (int) $preview['errors'] ?></strong>
        </span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Row</th>
                    <th>NIELIT Regn No</th>
                    <th>First &amp; Last Name</th>
                    <th>Father / Mother</th>
                    <th>DOB / Gender</th>
                    <th>Email / Mobile</th>
                    <th>District</th>
                    <th>Aadhaar (Masked)</th>
                    <th>Status / Issues</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($preview['rows'] as $r): ?>
                    <tr class="<?= $r['status'] === 'OK' ? 'table-success' : 'table-danger' ?>">
                        <td><?= (int) $r['row_num'] ?></td>
                        <td class="mono small"><?= e($r['nielit_reg_no']) ?></td>
                        <td><?= e(trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''))) ?></td>
                        <td class="small">
                            <div><?= e($r['father_name'] ?: '-') ?></div>
                            <div class="text-muted"><?= e($r['mother_name'] ?: '-') ?></div>
                        </td>
                        <td class="small"><?= e($r['dob']) ?> (<?= e($r['gender']) ?>)</td>
                        <td class="small">
                            <div><?= e($r['email'] ?: '-') ?></div>
                            <div class="mono text-muted"><?= e($r['mobile']) ?></div>
                        </td>
                        <td class="small"><?= e($r['district_name'] ?? '') ?></td>
                        <td class="mono"><?= e($r['aadhaar_masked']) ?></td>
                        <td>
                            <?php if ($r['status'] === 'OK'): ?>
                                <span class="badge bg-success">VALID</span>
                            <?php else: ?>
                                <span class="badge bg-danger"><?= e($r['status']) ?></span>
                                <span class="small text-danger"><?= e(implode('; ', $r['issues'])) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($preview['valid_count'] > 0): ?>
    <div class="card-footer d-flex justify-content-end">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="commit_import">
            <button type="submit" class="btn btn-success btn-sm">
                Commit <?= (int) $preview['valid_count'] ?> Valid Student(s) in PDO Transaction
            </button>
        </form>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card card-nielit">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Registered Students <?= $selectedBatch !== '' ? '— Batch ' . e($selectedBatch) : '(All Batches)' ?> (<?= count($registeredStudents) ?>)</span>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <form method="get" class="d-flex gap-2 align-items-center m-0">
                <select name="batch_code" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Batches</option>
                    <?php foreach ($batches as $b): ?>
                        <option value="<?= e($b['batch_code']) ?>" <?= $selectedBatch === $b['batch_code'] ? 'selected' : '' ?>>
                            <?= e($b['batch_code'] . ' — ' . $b['course_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-sm btn-light">View Batch</button>
            </form>
            <a href="<?= e(app_url('web/admin/biometric_verify.php' . ($selectedBatch !== '' ? '?batch_code=' . urlencode($selectedBatch) : ''))) ?>" class="btn btn-sm btn-navy">
                <i class="fa-light fa-fingerprint me-1"></i> Verify Biometrics
            </a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0 table-nielit">
            <thead>
                <tr>
                    <th>Reg No</th>
                    <th>NIELIT Regn / App No</th>
                    <th>First &amp; Last Name</th>
                    <th>Father / Mother</th>
                    <th>DOB / Gender</th>
                    <th>Email / Mobile</th>
                    <th>District / Address</th>
                    <th>Aadhaar (Masked)</th>
                    <th>Biometric</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($registeredStudents === []): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No registered students found<?= $selectedBatch !== '' ? ' for batch ' . e($selectedBatch) : '' ?>.</td></tr>
                <?php else: ?>
                    <?php foreach ($registeredStudents as $s): ?>
                        <tr>
                            <td class="mono fw-semibold text-primary"><?= e($s['reg_no']) ?></td>
                            <td class="small">
                                <div class="mono"><?= e($s['nielit_reg_no'] ?? '-') ?></div>
                                <div class="text-muted mono"><?= e($s['nielit_reg_app_no'] ?? '-') ?></div>
                            </td>
                            <td>
                                <?= e(trim(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? ''))) ?>
                                <div class="small text-muted"><?= e($s['course_name'] ?? '') ?></div>
                            </td>
                            <td class="small">
                                <div><?= e($s['father_name'] ?: '-') ?></div>
                                <div class="text-muted"><?= e($s['mother_name'] ?: '-') ?></div>
                            </td>
                            <td class="small"><?= e($s['dob']) ?> (<?= e($s['gender']) ?>)</td>
                            <td class="small">
                                <div><?= e($s['email'] ?: '-') ?></div>
                                <div class="mono text-muted"><?= e($s['mobile'] ?? '') ?></div>
                            </td>
                            <td class="small">
                                <div><?= e($s['district_name'] ?: ($s['batch_district_name'] ?? '-')) ?></div>
                                <div class="text-muted"><?= e($s['address'] ?? '') ?><?= !empty($s['pincode']) ? ' · ' . e($s['pincode']) : '' ?></div>
                            </td>
                            <td class="mono small"><?= e($s['aadhaar_masked']) ?></td>
                            <td>
                                <?php
                                $bioBadge = match ($s['biometric_status']) {
                                    'VERIFIED' => 'success',
                                    'REJECTED' => 'danger',
                                    default => 'warning text-dark',
                                };
                                ?>
                                <span class="badge bg-<?= $bioBadge ?>"><?= e($s['biometric_status']) ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
