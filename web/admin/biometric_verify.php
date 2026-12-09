<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/BatchService.php';
require_once __DIR__ . '/../../php/services/StudentImportService.php';
require_once __DIR__ . '/../../php/services/BiometricService.php';

$admin = requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    try {
        BiometricService::updateVerification(
            (string) ($_POST['reg_no'] ?? ''),
            (string) ($_POST['biometric_status'] ?? ''),
            $admin['username'],
            $_POST['aadhaar_no'] ?? null
        );
        flash('success', 'Biometric & Aadhaar verification status updated.');
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
    redirect(app_url('web/admin/biometric_verify.php?batch_code=' . urlencode((string) ($_POST['filter_batch'] ?? ''))));
}

$activeNav = 'biometric_verify';
$pageTitle = 'M2 · Biometric Verification';
require __DIR__ . '/../partials/layout_top.php';

$batches = BatchService::listBatches();
$filterBatch = $_GET['batch_code'] ?? '';
$filterBio = $_GET['bio_status'] ?? '';
$students = StudentImportService::listStudents($filterBatch ?: null, null, $filterBio ?: null);
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M2 · Manual Aadhaar &amp; Biometric Verification</h3>
        <div class="text-muted small">Manual Admin toggle only (<code>PENDING</code> / <code>VERIFIED</code> / <code>REJECTED</code>) · Only <code>VERIFIED</code> students can enter Exam Admit</div>
    </div>
    <a href="<?= e(app_url('web/admin/student_import.php')) ?>" class="btn btn-sm btn-teal">+ Import More Students</a>
</div>

<div class="card card-nielit">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Student Verification Queue (<?= count($students) ?>)</span>
        <form method="get" class="d-flex gap-2">
            <select name="batch_code" class="form-select form-select-sm">
                <option value="">All Batches</option>
                <?php foreach ($batches as $b): ?>
                    <option value="<?= e($b['batch_code']) ?>" <?= $filterBatch === $b['batch_code'] ? 'selected' : '' ?>>
                        <?= e($b['batch_code']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="bio_status" class="form-select form-select-sm">
                <option value="">All Status</option>
                <?php foreach (['PENDING', 'VERIFIED', 'REJECTED'] as $st): ?>
                    <option value="<?= $st ?>" <?= $filterBio === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-sm btn-light">Filter</button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0 table-nielit">
            <thead>
                <tr>
                    <th>Reg No</th>
                    <th>Student ID</th>
                    <th>Full Name</th>
                    <th>DOB / Mobile</th>
                    <th>Aadhaar (Masked)</th>
                    <th>Status &amp; Audit</th>
                    <th>Toggle Biometric Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($students === []): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No students found.</td></tr>
                <?php else: ?>
                    <?php foreach ($students as $s): ?>
                        <tr>
                            <td class="mono fw-semibold"><?= e($s['reg_no']) ?></td>
                            <td class="mono text-muted"><?= e($s['student_id']) ?></td>
                            <td><?= e($s['full_name']) ?><div class="small text-muted"><?= e($s['course_name']) ?></div></td>
                            <td class="small"><?= e($s['dob']) ?> · <?= e($s['mobile'] ?? '') ?></td>
                            <td class="mono"><?= e($s['aadhaar_masked']) ?></td>
                            <td>
                                <?php
                                $badge = match ($s['biometric_status']) {
                                    'VERIFIED' => 'success',
                                    'REJECTED' => 'danger',
                                    default => 'warning text-dark',
                                };
                                ?>
                                <span class="badge bg-<?= $badge ?>"><?= e($s['biometric_status']) ?></span>
                                <?php if (!empty($s['biometric_updated_by'])): ?>
                                    <div class="small text-muted">by <?= e($s['biometric_updated_by']) ?> (<?= e($s['biometric_updated_at']) ?>)</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" class="d-flex gap-1 align-items-center">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="reg_no" value="<?= e($s['reg_no']) ?>">
                                    <input type="hidden" name="filter_batch" value="<?= e($filterBatch) ?>">
                                    <input type="text" name="aadhaar_no" maxlength="12" pattern="\d{12}"
                                           class="form-control form-control-sm mono" style="width:125px"
                                           placeholder="<?= $s['aadhaar_masked'] === 'Not Verified' ? '12-digit Aadhaar' : 'Keep / Update' ?>">
                                    <select name="biometric_status" class="form-select form-select-sm" style="width:110px">
                                        <option value="VERIFIED" <?= $s['biometric_status'] === 'VERIFIED' ? 'selected' : '' ?>>VERIFIED</option>
                                        <option value="PENDING" <?= $s['biometric_status'] === 'PENDING' ? 'selected' : '' ?>>PENDING</option>
                                        <option value="REJECTED" <?= $s['biometric_status'] === 'REJECTED' ? 'selected' : '' ?>>REJECTED</option>
                                    </select>
                                    <button type="submit" class="btn btn-navy btn-sm">Save</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
