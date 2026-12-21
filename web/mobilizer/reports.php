<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/middleware/rbac.php';
require_once __DIR__ . '/../../php/services/ReportService.php';
require_once __DIR__ . '/../../php/services/StudentImportService.php';
require_once __DIR__ . '/../../php/services/ResultService.php';

$user = require_page_access('PG010');
if (($user['role'] ?? '') === 'ADMIN') {
    redirect(app_url('web/admin/reports.php'));
}

$export = $_GET['export'] ?? '';
$fyYear = (int) ($_GET['fy'] ?? (date('n') >= 4 ? date('Y') : date('Y') - 1));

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
            ReportService::exportArrayXlsx('my_students.xlsx', 'My Students',
                ['Reg No', 'Batch', 'First Name', 'Last Name', 'Father Name', 'Mother Name', 'Email', 'DOB', 'Gender', 'Course', 'District', 'Biometric'], $out);

        case 'pass_fail_pdf':
            $rows = ResultService::listResults();
            $out = array_map(static fn($r) => [
                $r['reg_no'], $r['application_number'], $r['full_name'], $r['course_name'], $r['district_name'],
                $r['attempt_no'], $r['result_status']
            ], $rows);
            ReportService::streamTablePdf('my_pass_fail.pdf', 'Mobilizer ' . current_mobcode() . ' — Pass / Fail Summary',
                ['Reg No', 'Application No', 'Candidate', 'Course', 'District', 'Attempt', 'Status'], $out);

        case 'reappear_xlsx':
            $rows = ReportService::getReappearLedger();
            $out = array_map(static fn($r) => [
                $r['reg_no'], $r['full_name'], $r['batch_code'], $r['course_name'],
                $r['attempt_no'], $r['result_status'], $r['exam_fee_deduction']
            ], $rows);
            ReportService::exportArrayXlsx('my_reappear_ledger.xlsx', 'Reappear Ledger',
                ['Reg No', 'Candidate', 'Batch', 'Course', 'Attempt', 'Result', 'Exam Fee Deduction'], $out);

        case 'fy_xlsx':
            $rows = ReportService::getFinancialYearSummary($fyYear);
            ReportService::exportArrayXlsx("my_fy_{$fyYear}.xlsx", "FY {$fyYear}",
                ['Month', 'Voucher Type', 'Mobilizer', 'Passed', 'Failed', 'Course Fee', 'Reg Fee', 'Exam Fee', 'Deduction', 'Net Claimable'], $rows);
    }
}

$activeNav = 'reports';
$pageTitle = 'M6 · My Reports';
require __DIR__ . '/../partials/layout_top.php';

$fyRows = ReportService::getFinancialYearSummary($fyYear);
$charts = ReportService::getChartDatasets();
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M6 · Reports (Mobilizer <?= e(current_mobcode()) ?>)</h3>
        <div class="text-muted small">Scoped reports and analytics for your assigned batches</div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card card-nielit h-100"><div class="card-body">
            <h6 class="fw-bold">Downloads</h6>
            <div class="d-grid gap-2 mt-2">
                <a href="?export=students_xlsx" class="btn btn-sm btn-outline-primary text-start">Student Registration Report (.xlsx)</a>
                <a href="?export=pass_fail_pdf" class="btn btn-sm btn-outline-danger text-start">Pass / Fail Summary (.pdf)</a>
                <a href="?export=reappear_xlsx" class="btn btn-sm btn-outline-warning text-dark text-start">Reappear Fee Adjustment Ledger (.xlsx)</a>
                <a href="?export=fy_xlsx&fy=<?= (int) $fyYear ?>" class="btn btn-sm btn-outline-success text-start">Financial Year Apr <?= (int) $fyYear ?>–Mar <?= (int) ($fyYear + 1) ?> (.xlsx)</a>
            </div>
        </div></div>
    </div>
    <div class="col-md-6">
        <div class="card card-nielit h-100">
            <div class="card-header">Your Performance Trend</div>
            <div class="card-body"><canvas id="mobilizerLineChart" height="160"></canvas></div>
        </div>
    </div>
</div>

<div class="card card-nielit">
    <div class="card-header">Financial Year Payouts (Apr <?= (int) $fyYear ?> – Mar <?= (int) ($fyYear + 1) ?>)</div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 table-nielit">
            <thead><tr><th>Month</th><th>Pass / Fail</th><th>Course Claim</th><th>Exam Deduction</th><th>Net Claimable</th></tr></thead>
            <tbody>
                <?php if ($fyRows === []): ?>
                    <tr><td colspan="5" class="text-center text-muted py-3">No vouchers in this financial year.</td></tr>
                <?php else: ?>
                    <?php foreach ($fyRows as $fy): ?>
                        <tr>
                            <td><?= e(date('M Y', strtotime($fy['voucher_month']))) ?></td>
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
