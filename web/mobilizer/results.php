<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/middleware/rbac.php';
require_once __DIR__ . '/../../php/services/BatchService.php';
require_once __DIR__ . '/../../php/services/ResultService.php';
require_once __DIR__ . '/../../php/services/ReportService.php';

$user = require_page_access('PG008');
if (($user['role'] ?? '') === 'ADMIN') {
    redirect(app_url('web/admin/results.php'));
}

if (($_GET['export'] ?? '') === 'batch_pdf') {
    $summaries = ResultService::getSummaries();
    ReportService::streamTablePdf('my_batch_results.pdf', 'Mobilizer ' . current_mobcode() . ' — Batch Result Summary',
        ['Batch Code', 'Course', 'Mobilizer', 'Appeared', 'Passed', 'Failed', 'Absent'], $summaries['by_batch']);
}

$activeNav = 'results';
$pageTitle = 'My Results';
require __DIR__ . '/../partials/layout_top.php';

$batchCode = trim((string) ($_GET['batch_code'] ?? ''));
$batches = BatchService::listBatches();
$results = ResultService::listResults($batchCode ?: null);
$summaries = ResultService::getSummaries();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M4 · My Exam Results</h3>
        <div class="text-muted small">Scoped to Mobilizer Code <span class="mono fw-bold"><?= e(current_mobcode()) ?></span></div>
    </div>
    <a href="?export=batch_pdf" class="btn btn-sm btn-outline-danger">Export Batch Summary PDF</a>
</div>

<div class="card card-nielit mb-4">
    <div class="card-header">Batch-wise Summary</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0 table-nielit">
            <thead><tr><th>Batch Code</th><th>Course</th><th>Appeared</th><th>Passed</th><th>Failed</th><th>Absent</th></tr></thead>
            <tbody>
                <?php if ($summaries['by_batch'] === []): ?>
                    <tr><td colspan="6" class="text-center text-muted py-3">No result summaries yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($summaries['by_batch'] as $row): ?>
                        <tr>
                            <td class="mono"><?= e($row['batch_code']) ?></td>
                            <td><?= e($row['course_name']) ?></td>
                            <td><?= (int) $row['appeared'] ?></td>
                            <td class="text-success fw-bold"><?= (int) $row['passed'] ?></td>
                            <td class="text-danger"><?= (int) $row['failed'] ?></td>
                            <td><?= (int) $row['absent'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card card-nielit">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Student Result Details (<?= count($results) ?>)</span>
        <form method="get" class="d-flex gap-2">
            <select name="batch_code" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">All My Batches</option>
                <?php foreach ($batches as $b): ?>
                    <option value="<?= e($b['batch_code']) ?>" <?= $batchCode === $b['batch_code'] ? 'selected' : '' ?>><?= e($b['batch_code']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 table-nielit">
            <thead><tr><th>Exam ID</th><th>Application No</th><th>Reg No</th><th>Candidate</th><th>Course</th><th>Attempt</th><th>Result</th></tr></thead>
            <tbody>
                <?php if ($results === []): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No results found.</td></tr>
                <?php else: ?>
                    <?php foreach ($results as $r): ?>
                        <tr>
                            <td class="mono small"><?= e($r['exam_id']) ?></td>
                            <td class="mono small"><?= e($r['application_number']) ?></td>
                            <td class="mono small"><?= e($r['reg_no']) ?></td>
                            <td><?= e($r['full_name']) ?></td>
                            <td class="small"><?= e($r['course_name']) ?></td>
                            <td class="text-center">#<?= (int) $r['attempt_no'] ?></td>
                            <td><span class="badge bg-<?= $r['result_status'] === 'PASS' ? 'success' : 'danger' ?>"><?= e($r['result_status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
