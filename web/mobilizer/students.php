<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/middleware/rbac.php';
require_once __DIR__ . '/../../php/services/BatchService.php';
require_once __DIR__ . '/../../php/services/StudentImportService.php';

$user = require_page_access('PG004');
if (($user['role'] ?? '') === 'ADMIN') {
    redirect(app_url('web/admin/biometric_verify.php'));
}

$activeNav = 'students';
$pageTitle = 'My Students';
require __DIR__ . '/../partials/layout_top.php';

$batches = BatchService::listBatches();
$filterBatch = $_GET['batch_code'] ?? '';
$filterBio = $_GET['bio_status'] ?? '';
$students = StudentImportService::listStudents($filterBatch ?: null, null, $filterBio ?: null);
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M2 · Registered Students</h3>
        <div class="text-muted small">Read-only view scoped to Mobilizer Code <span class="mono fw-bold"><?= e(current_mobcode()) ?></span></div>
    </div>
</div>

<div class="card card-nielit">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Student Directory (<?= count($students) ?>)</span>
        <form method="get" class="d-flex gap-2">
            <select name="batch_code" class="form-select form-select-sm">
                <option value="">All My Batches</option>
                <?php foreach ($batches as $b): ?>
                    <option value="<?= e($b['batch_code']) ?>" <?= $filterBatch === $b['batch_code'] ? 'selected' : '' ?>>
                        <?= e($b['batch_code']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="bio_status" class="form-select form-select-sm">
                <option value="">All Biometric Status</option>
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
                    <th>Full Name</th>
                    <th>DOB / Gender</th>
                    <th>Course</th>
                    <th>Aadhaar (Masked)</th>
                    <th>Biometric Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($students === []): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No students registered under your batches yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($students as $s): ?>
                        <tr>
                            <td class="mono fw-semibold"><?= e($s['reg_no']) ?></td>
                            <td>
                                <?= e(trim(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? ''))) ?>
                                <?php if (!empty($s['father_name']) || !empty($s['mother_name'])): ?>
                                    <div class="small text-muted">C/O <?= e($s['father_name'] ?? '') ?><?= !empty($s['mother_name']) ? ' / ' . e($s['mother_name']) : '' ?></div>
                                <?php endif; ?>
                                <div class="small text-muted"><?= e($s['mobile'] ?? '') ?><?= !empty($s['email']) ? ' · ' . e($s['email']) : '' ?></div>
                            </td>
                            <td class="small"><?= e($s['dob']) ?> (<?= e($s['gender']) ?>)<?= !empty($s['district_name']) ? '<div class="text-muted">' . e($s['district_name']) . '</div>' : '' ?></td>
                            <td class="small"><?= e($s['course_name']) ?></td>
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
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
