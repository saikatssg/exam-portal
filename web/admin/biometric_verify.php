<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/BatchService.php';
require_once __DIR__ . '/../../php/services/StudentImportService.php';
require_once __DIR__ . '/../../php/services/BiometricService.php';

$admin = requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = (string) ($_POST['action'] ?? '');
    $filterBatchPost = trim((string) ($_POST['filter_batch'] ?? ''));
    $filterBioPost = trim((string) ($_POST['filter_bio'] ?? ''));
    try {
        if ($act === 'bulk_verify') {
            $targetStatus = (string) ($_POST['bulk_status'] ?? 'VERIFIED');
            $res = BiometricService::bulkVerify(
                is_array($_POST['reg_nos'] ?? null) ? $_POST['reg_nos'] : [],
                $admin['username'],
                $targetStatus
            );
            flash('success', "Updated biometric status to {$targetStatus} for {$res['updated']} student(s).");
            if ($res['skipped_no_aadhaar'] !== []) {
                flash('warning', 'Skipped (missing Aadhaar): ' . implode(', ', $res['skipped_no_aadhaar']));
            }
        } else {
            BiometricService::updateVerification(
                (string) ($_POST['reg_no'] ?? ''),
                (string) ($_POST['biometric_status'] ?? ''),
                $admin['username'],
                $_POST['aadhaar_no'] ?? null
            );
            flash('success', 'Biometric & Aadhaar verification status updated.');
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
    $qs = [];
    if ($filterBatchPost !== '') {
        $qs['batch_code'] = $filterBatchPost;
    }
    if ($filterBioPost !== '') {
        $qs['bio_status'] = $filterBioPost;
    }
    redirect(app_url('web/admin/biometric_verify.php' . ($qs !== [] ? '?' . http_build_query($qs) : '')));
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
            <select name="batch_code" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">All Batches</option>
                <?php foreach ($batches as $b): ?>
                    <option value="<?= e($b['batch_code']) ?>" <?= $filterBatch === $b['batch_code'] ? 'selected' : '' ?>>
                        <?= e($b['batch_code'] . ' — ' . $b['course_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="bio_status" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">All Status</option>
                <?php foreach (['PENDING', 'VERIFIED', 'REJECTED'] as $st): ?>
                    <option value="<?= $st ?>" <?= $filterBio === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-sm btn-light">Filter</button>
        </form>
    </div>
    <?php if ($students !== []): ?>
    <div class="card-body py-2 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <form method="post" id="bulkBioForm" class="d-flex flex-wrap align-items-center gap-2 m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="bulk_verify">
            <input type="hidden" name="filter_batch" value="<?= e($filterBatch) ?>">
            <input type="hidden" name="filter_bio" value="<?= e($filterBio) ?>">
            <button type="submit" name="bulk_status" value="VERIFIED" class="btn btn-success btn-sm">
                <i class="fa-light fa-check-double me-1"></i> Confirm Selected Biometric Passed (VERIFIED)
            </button>
            <button type="submit" name="bulk_status" value="REJECTED" class="btn btn-outline-danger btn-sm">
                Mark Selected REJECTED
            </button>
            <span class="small text-muted ms-1" id="bioSelectedCount">0 selected</span>
        </form>
        <div class="small text-muted">Check student records and confirm biometric verification in bulk, or update individual Aadhaar/status on the right.</div>
    </div>
    <?php endif; ?>
    <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0 table-nielit">
            <thead>
                <tr>
                    <th style="width:36px" class="text-center">
                        <input type="checkbox" class="form-check-input" id="bioSelectAll" title="Select all">
                    </th>
                    <th>Reg No / NIELIT Regn</th>
                    <th>Student Details</th>
                    <th>DOB / Contact</th>
                    <th>Aadhaar (Masked)</th>
                    <th>Status &amp; Audit</th>
                    <th>Manual Aadhaar / Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($students === []): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No students found<?= $filterBatch !== '' ? ' for batch ' . e($filterBatch) : '' ?>.</td></tr>
                <?php else: ?>
                    <?php foreach ($students as $idx => $s): ?>
                        <tr>
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input bio-check" form="bulkBioForm" name="reg_nos[]" value="<?= e($s['reg_no']) ?>">
                            </td>
                            <td>
                                <div class="mono fw-semibold"><?= e($s['reg_no']) ?></div>
                                <?php if (!empty($s['nielit_reg_no'])): ?>
                                    <div class="small text-muted mono"><?= e($s['nielit_reg_no']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= e(trim(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? ''))) ?></div>
                                <?php if (!empty($s['father_name']) || !empty($s['mother_name'])): ?>
                                    <div class="small text-muted">C/O <?= e($s['father_name'] ?? '') ?><?= !empty($s['mother_name']) ? ' / ' . e($s['mother_name']) : '' ?></div>
                                <?php endif; ?>
                                
                            </td>
                            <td class="small">
                                <div>DOB - <?= e($s['dob']) ?> </div>
                                <?php if (!empty($s['email'])): ?>
                                    <div class="text-muted">Email - <?= e($s['email']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($s['mobile'])): ?>
                                    <div class="text-muted">Mobile - <?= e($s['mobile'] ?? '') ?></div>
                                <?php endif; ?>
                            </td>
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
                                <div class="d-flex gap-1 align-items-center">
                                    <input type="text" name="aadhaar_no" form="bioRowForm_<?= (int) $idx ?>" maxlength="12" pattern="\d{12}"
                                           class="form-control form-control-sm mono" style="width:125px"
                                           placeholder="<?= $s['aadhaar_masked'] === 'Not Verified' ? '12-digit Aadhaar' : 'Keep / Update' ?>">
                                    <select name="biometric_status" form="bioRowForm_<?= (int) $idx ?>" class="form-select form-select-sm" style="width:110px">
                                        <option value="VERIFIED" <?= $s['biometric_status'] === 'VERIFIED' ? 'selected' : '' ?>>VERIFIED</option>
                                        <option value="PENDING" <?= $s['biometric_status'] === 'PENDING' ? 'selected' : '' ?>>PENDING</option>
                                        <option value="REJECTED" <?= $s['biometric_status'] === 'REJECTED' ? 'selected' : '' ?>>REJECTED</option>
                                    </select>
                                    <button type="submit" form="bioRowForm_<?= (int) $idx ?>" class="btn btn-navy btn-sm">Save</button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php foreach ($students as $idx => $s): ?>
        <form method="post" id="bioRowForm_<?= (int) $idx ?>" class="d-none">
            <?= csrf_field() ?>
            <input type="hidden" name="reg_no" value="<?= e($s['reg_no']) ?>">
            <input type="hidden" name="filter_batch" value="<?= e($filterBatch) ?>">
            <input type="hidden" name="filter_bio" value="<?= e($filterBio) ?>">
        </form>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
<script>
(function() {
    const selectAll = document.getElementById('bioSelectAll');
    const checks = Array.from(document.querySelectorAll('.bio-check'));
    const countEl = document.getElementById('bioSelectedCount');

    function syncCount() {
        const checked = checks.filter((c) => c.checked).length;
        if (countEl) countEl.textContent = checked + ' selected';
        if (selectAll) {
            selectAll.checked = checks.length > 0 && checked === checks.length;
            selectAll.indeterminate = checked > 0 && checked < checks.length;
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', () => {
            checks.forEach((c) => { c.checked = selectAll.checked; });
            syncCount();
        });
    }
    checks.forEach((c) => c.addEventListener('change', syncCount));
    syncCount();
})();
</script>
