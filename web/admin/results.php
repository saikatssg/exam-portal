<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/BatchService.php';
require_once __DIR__ . '/../../php/services/ResultService.php';
require_once __DIR__ . '/../../php/services/ReportService.php';

requireAdmin();

$batchCode = trim((string) ($_GET['batch_code'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$attemptFilter = trim((string) ($_GET['attempt'] ?? ''));
$export = $_GET['export'] ?? '';

if ($export !== '') {
    $sums = ReportService::class;
    $summaries = ResultService::getSummaries();
    if ($export === 'batch_pdf') {
        ReportService::streamTablePdf('batch_result_summary.pdf', 'NIELIT Kolkata — Batch Result Summary',
            ['Batch Code', 'Course', 'Mobilizer', 'Appeared', 'Passed', 'Failed', 'Absent'], $summaries['by_batch']);
    } elseif ($export === 'batch_xlsx') {
        ReportService::exportArrayXlsx('batch_result_summary.xlsx', 'Batch Summary',
            ['Batch Code', 'Course', 'Mobilizer', 'Appeared', 'Passed', 'Failed', 'Absent'], $summaries['by_batch']);
    } elseif ($export === 'course_xlsx') {
        ReportService::exportArrayXlsx('course_result_summary.xlsx', 'Course Summary',
            ['Course Code', 'Course Name', 'Appeared', 'Passed', 'Failed', 'Absent'], $summaries['by_course']);
    } elseif ($export === 'mobilizer_pdf') {
        ReportService::streamTablePdf('mobilizer_result_report.pdf', 'NIELIT Kolkata — Mobilizer Result Report',
            ['Mob Code', 'Mobilizer', 'Appeared', 'Passed', 'Failed', 'Absent'], $summaries['by_mobilizer']);
    } elseif ($export === 'district_xlsx') {
        ReportService::exportArrayXlsx('district_result_summary.xlsx', 'District Summary',
            ['Dist Code', 'District', 'Appeared', 'Passed', 'Failed', 'Absent'], $summaries['by_district']);
    } elseif ($export === 'reappear_xlsx' || $export === 'reappear_pdf') {
        $reappExportRows = array_map(static fn(array $r): array => [
            $r['exam_id'],
            $r['application_number'],
            $r['nielit_reg_no'] ?? '',
            $r['reg_no'],
            $r['full_name'],
            $r['batch_code'],
            '#' . (int) $r['attempt_no'],
            $r['result_status'],
            $r['fee_paid_by'],
        ], ResultService::listResults($batchCode ?: null, $statusFilter ?: null, 'reappear'));
        $hdrs = ['Exam ID', 'Application No', 'NIELIT Regn No', 'Reg No', 'Candidate', 'Batch Code', 'Attempt', 'Result', 'Fee By'];
        if ($export === 'reappear_xlsx') {
            ReportService::exportArrayXlsx('reappear_results.xlsx', 'Reappear Results', $hdrs, $reappExportRows);
        } else {
            ReportService::streamTablePdf('reappear_results.pdf', 'NIELIT Kolkata — Reappear Results (Attempt #2+)', $hdrs, $reappExportRows);
        }
    }
}

$activeNav = 'results';
$pageTitle = 'M4 · Result Summaries & Register';
require __DIR__ . '/../partials/layout_top.php';

$batches = BatchService::listBatches();
$results = ResultService::listResults($batchCode ?: null, $statusFilter ?: null, $attemptFilter ?: null);
$reappearResults = ResultService::listResults($batchCode ?: null, null, 'reappear');
$pendingReappearResults = ResultService::listPendingResults($batchCode ?: null, true);
$summaries = ResultService::getSummaries();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M4 · Result Summaries &amp; Register</h3>
        <div class="text-muted small">Batch, Course-wise, Mobilizer-wise &amp; District-wise Pass/Fail Analytics</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(app_url('web/admin/result_import.php' . ($batchCode !== '' ? '?batch_code=' . urlencode($batchCode) : ''))) ?>" class="btn btn-sm btn-teal">+ Upload Result Excel</a>
        <a href="<?= e(app_url('web/admin/result_import.php' . ($batchCode !== '' ? '?batch_code=' . urlencode($batchCode) . '#reappear-entry' : ''))) ?>" class="btn btn-sm btn-warning text-dark fw-semibold">
            <i class="fa-light fa-rotate-right me-1"></i> Add Reappear Result<?= $pendingReappearResults !== [] ? ' (' . count($pendingReappearResults) . ')' : '' ?>
        </a>
        <a href="?export=batch_pdf" class="btn btn-sm btn-outline-danger">Batch PDF</a>
        <a href="?export=batch_xlsx" class="btn btn-sm btn-outline-success">Batch .xlsx</a>
        <a href="?export=course_xlsx" class="btn btn-sm btn-outline-primary">Course .xlsx</a>
        <a href="?export=mobilizer_pdf" class="btn btn-sm btn-outline-danger">Mobilizer PDF</a>
        <a href="?export=district_xlsx" class="btn btn-sm btn-outline-success">District .xlsx</a>
    </div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabReg" type="button">Candidate Results (<?= count($results) ?>)</button></li>
    <li class="nav-item">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabReappear" type="button">
            Reappear Results (<?= count($reappearResults) ?>)
            <?php if ($pendingReappearResults !== []): ?>
                <span class="badge bg-warning text-dark ms-1">Pending: <?= count($pendingReappearResults) ?></span>
            <?php endif; ?>
        </button>
    </li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabBatch" type="button">Batch Summary</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabCourse" type="button">Course-wise</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMob" type="button">Mobilizer-wise</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabDist" type="button">District-wise</button></li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="tabReg">
        <div class="card card-nielit">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Result Register</span>
                <form method="get" class="d-flex flex-wrap gap-2">
                    <select name="batch_code" class="form-select form-select-sm">
                        <option value="">All Batches</option>
                        <?php foreach ($batches as $b): ?>
                            <option value="<?= e($b['batch_code']) ?>" <?= $batchCode === $b['batch_code'] ? 'selected' : '' ?>><?= e($b['batch_code']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <?php foreach (['PASS', 'FAIL', 'ABSENT'] as $st): ?>
                            <option value="<?= $st ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= $st ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="attempt" class="form-select form-select-sm">
                        <option value="">All Attempts</option>
                        <option value="first" <?= $attemptFilter === 'first' ? 'selected' : '' ?>>1st Attempt (#1)</option>
                        <option value="reappear" <?= $attemptFilter === 'reappear' ? 'selected' : '' ?>>Reappear (#2+)</option>
                    </select>
                    <button type="submit" class="btn btn-sm btn-light">Filter</button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 table-nielit">
                    <thead><tr><th>Exam ID</th><th>Application No</th><th>Reg No</th><th>Candidate</th><th>Attempt / Reappear</th><th>Status</th><th>Fee By</th></tr></thead>
                    <tbody>
                        <?php if ($results === []): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No results found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($results as $r): ?>
                                <tr>
                                    <td class="mono small"><?= e($r['exam_id']) ?></td>
                                    <td class="mono small"><?= e($r['application_number']) ?></td>
                                    <td class="mono small"><?= e($r['reg_no']) ?></td>
                                    <td><?= e($r['full_name']) ?><div class="small text-muted"><?= e($r['course_name']) ?></div></td>
                                    <td class="small">#<?= (int) $r['attempt_no'] ?> (Fails: <?= (int) $r['reappear_count'] ?>)</td>
                                    <td><span class="badge bg-<?= $r['result_status'] === 'PASS' ? 'success' : 'danger' ?>"><?= e($r['result_status']) ?></span></td>
                                    <td><span class="badge bg-<?= $r['fee_paid_by'] === 'HQ' ? 'info text-dark' : 'warning text-dark' ?>"><?= e($r['fee_paid_by']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <div class="tab-pane fade" id="tabReappear">
        <?php if ($pendingReappearResults !== []): ?>
            <div class="card card-nielit mb-3 border-warning">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Pending Reappear Candidates Awaiting Result (<?= count($pendingReappearResults) ?>)</span>
                    <span class="small text-muted">Click "Add Result" to enter or upload Attempt #2+ results</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 table-nielit">
                        <thead>
                            <tr><th>Exam ID</th><th>Batch</th><th>Reg No</th><th>NIELIT Regn</th><th>Candidate</th><th>Attempt</th><th>Application No</th><th>Action</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingReappearResults as $pr): ?>
                                <?php $hasApp = (int) ($pr['has_app_no'] ?? 0) === 1; ?>
                                <tr>
                                    <td class="mono small text-primary"><?= e($pr['exam_id']) ?></td>
                                    <td class="mono small"><?= e($pr['batch_code']) ?></td>
                                    <td class="mono small"><?= e($pr['reg_no']) ?></td>
                                    <td class="mono small"><?= e($pr['nielit_reg_no'] ?: '-') ?></td>
                                    <td><?= e($pr['full_name']) ?></td>
                                    <td class="text-center"><span class="badge bg-info text-dark">#<?= (int) $pr['attempt_no'] ?></span></td>
                                    <td class="mono small"><?= $hasApp ? e($pr['application_number']) : '<span class="badge bg-secondary">Pending App No</span>' ?></td>
                                    <td>
                                        <?php if ($hasApp): ?>
                                            <a href="<?= e(app_url('web/admin/result_import.php?batch_code=' . urlencode($pr['batch_code']) . '#reappear-entry')) ?>" class="btn btn-xs btn-teal py-0 px-2 small">
                                                Add Result
                                            </a>
                                        <?php else: ?>
                                            <a href="<?= e(app_url('web/admin/exam_admit.php?tab=reappear&batch_code=' . urlencode($pr['batch_code']))) ?>" class="btn btn-xs btn-outline-warning text-dark py-0 px-2 small">
                                                Import App No
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <div class="card card-nielit">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Uploaded Reappear Results (Attempt #2+ — <?= count($reappearResults) ?>)</span>
                <?php if ($reappearResults !== []): ?>
                    <div class="d-flex gap-2">
                        <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'status' => $statusFilter, 'export' => 'reappear_xlsx']))) ?>" class="btn btn-sm btn-light">Reappear .xlsx</a>
                        <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'status' => $statusFilter, 'export' => 'reappear_pdf']))) ?>" class="btn btn-sm btn-danger">Reappear PDF</a>
                    </div>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 table-nielit">
                    <thead><tr><th>Exam ID</th><th>Application No</th><th>Reg No</th><th>Candidate</th><th>Attempt</th><th>Result</th><th>Fee By</th><th>Uploaded</th></tr></thead>
                    <tbody>
                        <?php if ($reappearResults === []): ?>
                            <tr><td colspan="8" class="text-center text-muted py-4">No uploaded reappear results yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($reappearResults as $rr): ?>
                                <tr>
                                    <td class="mono small"><?= e($rr['exam_id']) ?></td>
                                    <td class="mono small"><?= e($rr['application_number']) ?></td>
                                    <td class="mono small"><?= e($rr['reg_no']) ?></td>
                                    <td><?= e($rr['full_name']) ?><div class="small text-muted"><?= e($rr['course_name']) ?></div></td>
                                    <td class="text-center"><span class="badge bg-info text-dark">#<?= (int) $rr['attempt_no'] ?></span></td>
                                    <td><span class="badge bg-<?= $rr['result_status'] === 'PASS' ? 'success' : 'danger' ?>"><?= e($rr['result_status']) ?></span></td>
                                    <td><span class="badge bg-<?= $rr['fee_paid_by'] === 'HQ' ? 'info text-dark' : 'warning text-dark' ?>"><?= e($rr['fee_paid_by']) ?></span></td>
                                    <td class="small text-muted"><?= e($rr['uploaded_at']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tabBatch">
        <div class="card card-nielit"><div class="table-responsive"><table class="table table-sm mb-0 table-nielit">
            <thead><tr><th>Batch Code</th><th>Course</th><th>Mobilizer</th><th>Appeared</th><th>Passed</th><th>Failed</th><th>Absent</th></tr></thead>
            <tbody><?php foreach ($summaries['by_batch'] as $row): ?>
                <tr><td class="mono"><?= e($row['batch_code']) ?></td><td><?= e($row['course_name']) ?></td><td><?= e($row['mobilizer_name']) ?></td><td><?= (int) $row['appeared'] ?></td><td class="text-success fw-bold"><?= (int) $row['passed'] ?></td><td class="text-danger"><?= (int) $row['failed'] ?></td><td><?= (int) $row['absent'] ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div></div>
    </div>

    <div class="tab-pane fade" id="tabCourse">
        <div class="card card-nielit"><div class="table-responsive"><table class="table table-sm mb-0 table-nielit">
            <thead><tr><th>Code</th><th>Course</th><th>Appeared</th><th>Passed</th><th>Failed</th><th>Absent</th></tr></thead>
            <tbody><?php foreach ($summaries['by_course'] as $row): ?>
                <tr><td class="mono"><?= e($row['course_code']) ?></td><td><?= e($row['course_name']) ?></td><td><?= (int) $row['appeared'] ?></td><td class="text-success fw-bold"><?= (int) $row['passed'] ?></td><td class="text-danger"><?= (int) $row['failed'] ?></td><td><?= (int) $row['absent'] ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div></div>
    </div>

    <div class="tab-pane fade" id="tabMob">
        <div class="card card-nielit"><div class="table-responsive"><table class="table table-sm mb-0 table-nielit">
            <thead><tr><th>Code</th><th>Mobilizer</th><th>Appeared</th><th>Passed</th><th>Failed</th><th>Absent</th></tr></thead>
            <tbody><?php foreach ($summaries['by_mobilizer'] as $row): ?>
                <tr><td class="mono"><?= e($row['mobcode']) ?></td><td><?= e($row['mobilizer_name']) ?></td><td><?= (int) $row['appeared'] ?></td><td class="text-success fw-bold"><?= (int) $row['passed'] ?></td><td class="text-danger"><?= (int) $row['failed'] ?></td><td><?= (int) $row['absent'] ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div></div>
    </div>

    <div class="tab-pane fade" id="tabDist">
        <div class="card card-nielit"><div class="table-responsive"><table class="table table-sm mb-0 table-nielit">
            <thead><tr><th>Code</th><th>District</th><th>Appeared</th><th>Passed</th><th>Failed</th><th>Absent</th></tr></thead>
            <tbody><?php foreach ($summaries['by_district'] as $row): ?>
                <tr><td class="mono"><?= e($row['dist_code']) ?></td><td><?= e($row['district_name']) ?></td><td><?= (int) $row['appeared'] ?></td><td class="text-success fw-bold"><?= (int) $row['passed'] ?></td><td class="text-danger"><?= (int) $row['failed'] ?></td><td><?= (int) $row['absent'] ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div></div>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
