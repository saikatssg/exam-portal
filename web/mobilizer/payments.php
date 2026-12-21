<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/middleware/rbac.php';
require_once __DIR__ . '/../../php/services/PaymentService.php';
require_once __DIR__ . '/../../php/services/ReportService.php';

$user = require_page_access('PG009');
if (($user['role'] ?? '') === 'ADMIN') {
    redirect(app_url('web/admin/payments.php'));
}

if (isset($_GET['pdf'])) {
    PaymentService::streamVoucherPdf((int) $_GET['pdf']);
}

$activeNav = 'payments';
$pageTitle = 'My Vouchers & Reappear Ledger';
require __DIR__ . '/../partials/layout_top.php';

$vouchers = PaymentService::listVouchers();
$ledger = ReportService::getReappearLedger();
$viewVoucher = isset($_GET['view']) ? PaymentService::getVoucherWithItems((int) $_GET['view']) : null;
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M5 · My Payment Vouchers &amp; Reappear Ledger</h3>
        <div class="text-muted small">Read-only view strictly scoped to Mobilizer Code <span class="mono fw-bold"><?= e(current_mobcode()) ?></span></div>
    </div>
</div>

<?php if ($viewVoucher !== null): ?>
<?php
$sum = $viewVoucher['summary'];
$dur = (int) $sum['duration'];
$rules = $sum['rules'];
$rates = $sum['rates'];
$passedSum = $sum['passed'];
$failedSum = $sum['failed'];
?>
<div class="card card-nielit mb-4 border-primary">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Student-wise Breakdown &amp; Summary — <?= e($viewVoucher['payment_code']) ?> (<?= $dur ?> hrs)</span>
        <a href="?pdf=<?= (int) $viewVoucher['payment_id'] ?>" class="btn btn-sm btn-danger">Download PDF</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr><th>Reg No</th><th>NIELIT Regn No</th><th>Candidate</th><th>NIELIT Exam App ID</th><th>Attempt</th><th>Result</th><th>Formula Breakdown</th><th>Course Fee</th><th>Exam Deduction</th><th>Net</th></tr>
            </thead>
            <tbody>
                <?php foreach ($viewVoucher['items'] as $it): ?>
                    <tr>
                        <td class="mono small"><?= e($it['reg_no']) ?></td>
                        <td class="mono small"><?= e($it['nielit_reg_no'] ?: '-') ?></td>
                        <td><?= e($it['full_name']) ?></td>
                        <td class="mono small"><?= e($it['application_number'] ?: '-') ?></td>
                        <td>#<?= (int) $it['attempt_no'] ?></td>
                        <td><span class="badge bg-<?= $it['result_status'] === 'PASS' ? 'success' : 'danger' ?>"><?= e($it['result_status']) ?></span></td>
                        <td class="small text-muted"><?= e($it['formula']) ?></td>
                        <td class="mono"><?= e(format_inr((float) $it['course_fee'])) ?></td>
                        <td class="mono text-danger">-<?= e(format_inr((float) $it['exam_deduction'])) ?></td>
                        <td class="mono fw-bold"><?= e(format_inr((float) $it['net_amount'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="card-body bg-light border-top">
        <div class="row g-3">
            <div class="col-md-6">
                <div class="p-3 bg-white border rounded h-100">
                    <div class="fw-bold text-success mb-2">A. Passed Candidates Summary (<?= (int) $passedSum['count'] ?>)</div>
                    <div class="small text-muted mb-1">Per Candidate: <strong class="text-dark"><?= $dur ?>h × ₹20.00</strong> = <strong class="mono text-dark"><?= e(format_inr($rates['mob_pass_course'])) ?></strong></div>
                    <div class="small text-muted mb-2">Number of Candidates Passed: <strong class="text-dark"><?= (int) $passedSum['count'] ?></strong></div>
                    <div class="fw-bold border-top pt-2">Total Passed Course Claim: <span class="mono text-success"><?= e(format_inr($passedSum['course'])) ?></span></div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="p-3 bg-white border rounded h-100">
                    <div class="fw-bold text-danger mb-2">B. Failed / Absent Deductions (<?= (int) $failedSum['count'] ?>)</div>
                    <div class="small text-muted mb-1">Course Claim: <span class="mono text-dark">₹0.00 (No Claim)</span></div>
                    <div class="small text-muted mb-2">Exam Fee Deduction: <strong class="text-dark"><?= (int) $failedSum['count'] ?> × <?= e(format_inr($rules['exam_fee'])) ?></strong></div>
                    <div class="fw-bold border-top pt-2 text-danger">Total Exam Fees Deduction: <span class="mono">-<?= e(format_inr($failedSum['deduction'])) ?></span></div>
                </div>
            </div>
        </div>
        <div class="mt-3 p-2 bg-dark text-white rounded d-flex justify-content-between align-items-center px-3">
            <span class="fw-semibold">Total Payable / Net Claimable Amount</span>
            <span class="mono fs-5 fw-bold"><?= e(format_inr((float) $viewVoucher['net_claimable'])) ?></span>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card card-nielit mb-4">
    <div class="card-header">My Mobilizer Payment Vouchers (<?= count($vouchers) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0 table-nielit">
            <thead>
                <tr><th>Voucher Code</th><th>Month</th><th>Course</th><th>Pass / Fail</th><th>Course Claim</th><th>Exam Deduction</th><th>Net Claimable</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if ($vouchers === []): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No payment vouchers generated for your mobilizer code yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($vouchers as $v): ?>
                        <tr>
                            <td class="mono fw-semibold"><?= e($v['payment_code']) ?></td>
                            <td class="small"><?= e(date('M Y', strtotime($v['voucher_month']))) ?></td>
                            <td class="small"><?= e($v['course_name']) ?></td>
                            <td class="small"><span class="text-success fw-bold"><?= (int) $v['passed_count'] ?>P</span> / <span class="text-danger fw-bold"><?= (int) $v['failed_count'] ?>F</span></td>
                            <td class="mono"><?= e(format_inr((float) $v['course_fee_total'])) ?></td>
                            <td class="mono text-danger">-<?= e(format_inr((float) $v['reappear_deduction'])) ?></td>
                            <td class="mono fw-bold"><?= e(format_inr((float) $v['net_claimable'])) ?></td>
                            <td><span class="badge bg-<?= $v['status'] === 'APPROVED' ? 'success' : ($v['status'] === 'SUBMITTED' ? 'primary' : 'warning text-dark') ?>"><?= e($v['status']) ?></span></td>
                            <td class="text-nowrap">
                                <a href="?view=<?= (int) $v['payment_id'] ?>" class="btn btn-outline-primary btn-sm">Items</a>
                                <a href="?pdf=<?= (int) $v['payment_id'] ?>" class="btn btn-outline-danger btn-sm">PDF</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card card-nielit">
    <div class="card-header">Reappear / Failure Exam Fee Deduction Ledger (<?= count($ledger) ?>)</div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 table-nielit">
            <thead><tr><th>Reg No</th><th>Candidate</th><th>Batch</th><th>Course</th><th>Attempt</th><th>Status</th><th>Exam Fee Deduction</th></tr></thead>
            <tbody>
                <?php if ($ledger === []): ?>
                    <tr><td colspan="7" class="text-center text-muted py-3">No failed/absent deductions recorded.</td></tr>
                <?php else: ?>
                    <?php foreach ($ledger as $l): ?>
                        <tr>
                            <td class="mono small"><?= e($l['reg_no']) ?></td>
                            <td><?= e($l['full_name']) ?></td>
                            <td class="mono small"><?= e($l['batch_code']) ?></td>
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

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
