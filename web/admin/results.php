<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/BatchService.php';
require_once __DIR__ . '/../../php/services/ResultService.php';
require_once __DIR__ . '/../../php/services/ReportService.php';

requireAdmin();

$batchCode = trim((string) ($_GET['batch_code'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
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
    }
}

$activeNav = 'results';
$pageTitle = 'M4 · Result Summaries & Register';
require __DIR__ . '/../partials/layout_top.php';

$batches = BatchService::listBatches();
$results = ResultService::listResults($batchCode ?: null, $statusFilter ?: null);
$summaries = ResultService::getSummaries();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M4 · Result Summaries &amp; Register</h3>
        <div class="text-muted small">Batch, Course-wise, Mobilizer-wise &amp; District-wise Pass/Fail Analytics</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(app_url('web/admin/result_import.php')) ?>" class="btn btn-sm btn-teal">+ Upload Result Excel</a>
        <a href="?export=batch_pdf" class="btn btn-sm btn-outline-danger">Batch PDF</a>
        <a href="?export=batch_xlsx" class="btn btn-sm btn-outline-success">Batch .xlsx</a>
        <a href="?export=course_xlsx" class="btn btn-sm btn-outline-primary">Course .xlsx</a>
        <a href="?export=mobilizer_pdf" class="btn btn-sm btn-outline-danger">Mobilizer PDF</a>
        <a href="?export=district_xlsx" class="btn btn-sm btn-outline-success">District .xlsx</a>
    </div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabReg" type="button">Candidate Results (<?= count($results) ?>)</button></li>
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
                <form method="get" class="d-flex gap-2">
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
