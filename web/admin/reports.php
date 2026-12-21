<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/ReportService.php';
require_once __DIR__ . '/../../php/services/StudentImportService.php';
require_once __DIR__ . '/../../php/services/ExamService.php';
require_once __DIR__ . '/../../php/services/ResultService.php';

requireAdmin();

$export = $_GET['export'] ?? '';
$fyYear = (int) ($_GET['fy'] ?? (date('n') >= 4 ? date('Y') : date('Y') - 1));
$calYear = (int) ($_GET['year'] ?? date('Y'));

if ($export !== '') {
    switch ($export) {
        case 'students_xlsx':
            $rows = StudentImportService::listStudents();
            $out = array_map(static fn($r) => [
                $r['reg_no'], $r['batch_code'], $r['first_name'] ?? '', $r['last_name'] ?? '',
                $r['father_name'] ?? '', $r['mother_name'] ?? '', $r['email'] ?? '',
                $r['dob'], $r['gender'], $r['course_name'],
                ($r['district_name'] ?? '') !== '' ? $r['district_name'] : ($r['batch_district_name'] ?? ''),
                $r['biometric_status']
            ], $rows);
            ReportService::exportArrayXlsx('student_registration_report.xlsx', 'Student Registration',
                ['Reg No', 'Batch', 'First Name', 'Last Name', 'Father Name', 'Mother Name', 'Email', 'DOB', 'Gender', 'Course', 'District', 'Biometric'], $out);

        case 'exam_xlsx':
            $rows = ExamService::listExaminationRows();
            $out = array_map(static fn($r) => [
                $r['exam_id'], $r['reg_no'], $r['full_name'], $r['batch_code'],
                $r['course_name'], $r['application_number'], $r['roll_number'] ?? '', $r['attempt_no']
            ], $rows);
            ReportService::exportArrayXlsx('exam_appeared_report.xlsx', 'Exam Appeared',
                ['Exam ID', 'Reg No', 'Student Name', 'Batch', 'Course', 'Application No', 'Roll No', 'Attempt'], $out);

        case 'pass_fail_pdf':
            $rows = ResultService::listResults();
            $out = array_map(static fn($r) => [
                $r['reg_no'], $r['application_number'], $r['full_name'], $r['course_name'], $r['district_name'],
                $r['attempt_no'], $r['result_status']
            ], $rows);
            ReportService::streamTablePdf('pass_fail_summary.pdf', 'NIELIT Kolkata — Pass / Fail Summary',
                ['Reg No', 'Application No', 'Candidate', 'Course', 'District', 'Attempt', 'Status'], $out);

        case 'reappear_xlsx':
            $rows = ReportService::getReappearLedger();
            $out = array_map(static fn($r) => [
                $r['reg_no'], $r['full_name'], $r['batch_code'], $r['mobilizer_name'],
                $r['course_name'], $r['attempt_no'], $r['result_status'], $r['exam_fee_deduction']
            ], $rows);
            ReportService::exportArrayXlsx('reappear_fee_ledger.xlsx', 'Reappear Ledger',
                ['Reg No', 'Student Name', 'Batch', 'Mobilizer', 'Course', 'Attempt', 'Result', 'Exam Fee Deduction'], $out);

        case 'annual_xlsx':
            $rows = ReportService::getAnnualProgress($calYear);
            ReportService::exportArrayXlsx("annual_progress_{$calYear}.xlsx", "Annual {$calYear}",
                ['Course Code', 'Course Name', 'District', 'Registered', 'Appeared', 'Passed', 'Failed'], $rows);

        case 'fy_xlsx':
            $rows = ReportService::getFinancialYearSummary($fyYear);
            ReportService::exportArrayXlsx("financial_year_{$fyYear}.xlsx", "FY {$fyYear}",
                ['Month', 'Voucher Type', 'Mobilizer', 'Passed', 'Failed', 'Course Fee', 'Reg Fee', 'Exam Fee', 'Deduction', 'Net Claimable'], $rows);

        case 'fy_pdf':
            $rows = ReportService::getFinancialYearSummary($fyYear);
            ReportService::streamTablePdf("financial_year_{$fyYear}.pdf", "Financial Year Report (Apr {$fyYear} - Mar " . ($fyYear + 1) . ")",
                ['Month', 'Type', 'Mobilizer', 'Pass', 'Fail', 'Course', 'Reg', 'Exam', 'Deduction', 'Net'], $rows);

        case 'district_xlsx':
            $charts = ReportService::getChartDatasets();
            ReportService::exportArrayXlsx('district_comparison.xlsx', 'District Comparison',
                ['District', 'Registered', 'Passed'], $charts['districts']);

        case 'mobilizer_xlsx':
            $charts = ReportService::getChartDatasets();
            ReportService::exportArrayXlsx('mobilizer_performance.xlsx', 'Mobilizer Performance',
                ['Mob Code', 'Mobilizer', 'Registered', 'Passed', 'Failed'], $charts['mobilizers']);
    }
}

$activeNav = 'reports';
$pageTitle = 'M6 · Admin Reports & Analytics';
require __DIR__ . '/../partials/layout_top.php';

$ledger = ReportService::getReappearLedger();
$fyRows = ReportService::getFinancialYearSummary($fyYear);
$annualRows = ReportService::getAnnualProgress($calYear);
$charts = ReportService::getChartDatasets();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M6 · Complete Report Matrix (All 10 Reports)</h3>
        <div class="text-muted small">Monthly, Running, Calendar Year &amp; Financial Year (Apr–Mar) · Excel (.xlsx) &amp; Branded PDF</div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-6 col-lg-4">
        <div class="card card-nielit h-100">
            <div class="card-body">
                <h6 class="fw-bold">Monthly Reports (1–5)</h6>
                <div class="d-grid gap-2 mt-3">
                    <a href="?export=students_xlsx" class="btn btn-sm btn-outline-primary text-start">1. Student Registration Report (.xlsx)</a>
                    <a href="?export=exam_xlsx" class="btn btn-sm btn-outline-primary text-start">2. Exam Appeared Report (.xlsx)</a>
                    <a href="?export=pass_fail_pdf" class="btn btn-sm btn-outline-danger text-start">3. Pass / Fail Summary (.pdf)</a>
                    <a href="<?= e(app_url('web/admin/payments.php')) ?>" class="btn btn-sm btn-outline-dark text-start">4. NIELIT HQ Payment Voucher (.pdf)</a>
                    <a href="<?= e(app_url('web/admin/payments.php')) ?>" class="btn btn-sm btn-outline-info text-dark text-start">5. Mobilizer Payment Voucher (.pdf)</a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-4">
        <div class="card card-nielit h-100">
            <div class="card-body">
                <h6 class="fw-bold">Running &amp; Comparative Reports (6, 9–10)</h6>
                <div class="d-grid gap-2 mt-3">
                    <a href="?export=reappear_xlsx" class="btn btn-sm btn-outline-warning text-dark text-start">6. Reappear Fee Adjustment Ledger (.xlsx)</a>
                    <a href="?export=district_xlsx" class="btn btn-sm btn-outline-success text-start">9. District-wise Comparison (.xlsx)</a>
                    <a href="?export=mobilizer_xlsx" class="btn btn-sm btn-outline-success text-start">10. Mobilizer Performance (.xlsx)</a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-12 col-lg-4">
        <div class="card card-nielit h-100">
            <div class="card-body">
                <h6 class="fw-bold">Annual &amp; Financial Year Reports (7–8)</h6>
                <form method="get" class="row g-2 mt-1 mb-2">
                    <div class="col-6">
                        <label class="small text-muted">Calendar Year</label>
                        <input type="number" name="year" value="<?= (int) $calYear ?>" class="form-control form-control-sm">
                    </div>
                    <div class="col-6">
                        <label class="small text-muted">FY Start (Apr)</label>
                        <input type="number" name="fy" value="<?= (int) $fyYear ?>" class="form-control form-control-sm">
                    </div>
                    <div class="col-12"><button type="submit" class="btn btn-sm btn-teal w-100">Update Year</button></div>
                </form>
                <div class="d-grid gap-2">
                    <a href="?export=annual_xlsx&year=<?= (int) $calYear ?>" class="btn btn-sm btn-outline-primary text-start">7. Annual Progress <?= (int) $calYear ?> (.xlsx)</a>
                    <a href="?export=fy_xlsx&fy=<?= (int) $fyYear ?>" class="btn btn-sm btn-outline-success text-start">8a. Financial Year Apr <?= (int) $fyYear ?>–Mar <?= (int) ($fyYear + 1) ?> (.xlsx)</a>
                    <a href="?export=fy_pdf&fy=<?= (int) $fyYear ?>" class="btn btn-sm btn-outline-danger text-start">8b. Financial Year Summary (.pdf)</a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card card-nielit">
            <div class="card-header">9. 24-District Comparison Bar Chart</div>
            <div class="card-body"><canvas id="districtChart" height="140"></canvas></div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card card-nielit">
            <div class="card-header">10. Mobilizer Performance Line Chart</div>
            <div class="card-body"><canvas id="mobilizerLineChart" height="190"></canvas></div>
        </div>
    </div>
</div>

<div class="card card-nielit mb-4">
    <div class="card-header">6. Reappear Fee Adjustment Ledger (<?= count($ledger) ?>)</div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 table-nielit">
            <thead><tr><th>Reg No</th><th>Candidate</th><th>Mobilizer</th><th>Course</th><th>Attempt</th><th>Status</th><th>Exam Fee Deduction</th></tr></thead>
            <tbody>
                <?php if ($ledger === []): ?>
                    <tr><td colspan="7" class="text-center text-muted py-3">No failed/absent deductions recorded.</td></tr>
                <?php else: ?>
                    <?php foreach ($ledger as $l): ?>
                        <tr>
                            <td class="mono small"><?= e($l['reg_no']) ?></td>
                            <td><?= e($l['full_name']) ?></td>
                            <td><?= e($l['mobilizer_name']) ?></td>
                            <td class="small"><?= e($l['course_name']) ?></td>
                            <td>#<?= (int) $l['attempt_no'] ?></td>
                            <td><span class="badge bg-danger"><?= e($l['result_status']) ?></span></td>
                            <td class="mono text-danger fw-semibold">-<?= e(format_inr((float) $l['exam_fee_deduction'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card card-nielit">
    <div class="card-header">8. Financial Year Summary (Apr <?= (int) $fyYear ?> – Mar <?= (int) ($fyYear + 1) ?>)</div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 table-nielit">
            <thead><tr><th>Month</th><th>Voucher Type</th><th>Mobilizer</th><th>Pass / Fail</th><th>Course Fee</th><th>Deduction</th><th>Net Claimable</th></tr></thead>
            <tbody>
                <?php if ($fyRows === []): ?>
                    <tr><td colspan="7" class="text-center text-muted py-3">No vouchers in this financial year.</td></tr>
                <?php else: ?>
                    <?php foreach ($fyRows as $fy): ?>
                        <tr>
                            <td><?= e(date('M Y', strtotime($fy['voucher_month']))) ?></td>
                            <td><span class="badge bg-dark"><?= e($fy['voucher_type']) ?></span></td>
                            <td><?= e($fy['mobilizer_name']) ?></td>
                            <td><?= (int) $fy['passed_count'] ?>P / <?= (int) $fy['failed_count'] ?>F</td>
                            <td class="mono"><?= e(format_inr((float) $fy['course_fee_total'])) ?></td>
                            <td class="mono text-danger">-<?= e(format_inr((float) $fy['reappear_deduction'])) ?></td>
                            <td class="mono fw-bold"><?= e(format_inr((float) $fy['net_claimable'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
<script src="<?= e(app_url('js/dashboard.js')) ?>"></script>
<script>
renderPortalCharts(
    <?= json_encode($charts['districts'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>,
    <?= json_encode($charts['mobilizers'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>,
    <?= json_encode($charts['mobilizer_monthly'] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>
);
</script>
