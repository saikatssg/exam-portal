<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/BatchService.php';
require_once __DIR__ . '/../../php/services/PaymentService.php';

$admin = requireAdmin();

if (isset($_GET['pdf'])) {
    PaymentService::streamVoucherPdf((int) $_GET['pdf']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? '';
    try {
        if ($act === 'generate') {
            PaymentService::generateDualVouchers(
                trim((string) ($_POST['batch_code'] ?? '')),
                trim((string) ($_POST['voucher_month'] ?? date('Y-m'))),
                $admin['username'],
                $admin['admin_code'] ?? '01'
            );
            flash('success', 'Dual payment vouchers (NIELIT HQ & Mobilizer) generated in transaction.');
        } elseif ($act === 'transition') {
            PaymentService::transitionStatus(
                (int) ($_POST['payment_id'] ?? 0),
                (string) ($_POST['new_status'] ?? ''),
                $admin['username']
            );
            flash('success', 'Voucher status updated.');
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
    redirect(app_url('web/admin/payments.php'));
}

$activeNav = 'payments';
$pageTitle = 'M5 · Dual Payment Vouchers';
require __DIR__ . '/../partials/layout_top.php';

$batches = BatchService::listBatches();
$vouchers = PaymentService::listVouchers($_GET['mobcode'] ?? null, $_GET['voucher_type'] ?? null);
$viewVoucher = isset($_GET['view']) ? PaymentService::getVoucherWithItems((int) $_GET['view']) : null;
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M5 · Dual Payment Voucher Engine</h3>
        <div class="text-muted small">Atomic NIELIT HQ (₹52.50/hr · 100%/30%/70%/0%) &amp; Mobilizer (₹20.00/hr − Failed Exam Fees) Vouchers</div>
    </div>
</div>

<div class="card card-nielit mb-4">
    <div class="card-header">Generate Dual Monthly Vouchers (Single Transaction)</div>
    <div class="card-body">
        <form method="post" class="row g-3 align-items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="generate">
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Batch Code</label>
                <select name="batch_code" class="form-select form-select-sm" required>
                    <option value="">Select Batch with Verified Results...</option>
                    <?php foreach ($batches as $b): ?>
                        <option value="<?= e($b['batch_code']) ?>">
                            <?= e($b['batch_code'] . ' — ' . $b['course_name'] . ' (' . $b['mobilizer_name'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Voucher Month</label>
                <input type="month" name="voucher_month" value="<?= e(date('Y-m')) ?>" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-navy btn-sm w-100">Generate Both Vouchers</button>
            </div>
        </form>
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
$isHqView = $viewVoucher['voucher_type'] === 'NIELIT';
?>
<div class="card card-nielit mb-4 border-primary">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Student-wise Breakdown &amp; Summary — <?= e($viewVoucher['payment_code']) ?> (<?= e($viewVoucher['voucher_type']) ?> · <?= $dur ?> hrs)</span>
        <a href="?pdf=<?= (int) $viewVoucher['payment_id'] ?>" class="btn btn-sm btn-danger">Download Branded PDF</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr><th>Reg No</th><th>NIELIT Regn No</th><th>Candidate</th><th>NIELIT Exam App ID</th><th>Attempt</th><th>Result</th><th>Formula Breakdown</th><th>Course Fee</th><th><?= $isHqView ? 'Reg / Exam Fee' : 'Exam Deduction' ?></th><th>Net</th></tr>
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
                        <td class="mono small">
                            <?php if ($isHqView): ?>
                                Reg: <?= e(format_inr((float) $it['reg_fee'])) ?> | Exam: <?= e(format_inr((float) $it['exam_fee'])) ?>
                            <?php else: ?>
                                <span class="text-danger">-<?= e(format_inr((float) $it['exam_deduction'])) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="mono fw-bold"><?= e(format_inr((float) $it['net_amount'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="card-body bg-light border-top">
        <div class="row g-3">
            <?php if ($isHqView): ?>
                <div class="col-md-6">
                    <div class="p-3 bg-white border rounded h-100">
                        <div class="fw-bold text-success mb-2">A. Passed Candidates Summary (<?= (int) $passedSum['count'] ?>)</div>
                        <div class="small text-muted mb-1">Per Candidate: <strong class="text-dark"><?= $dur ?>h × ₹52.50</strong> (<?= e(format_inr($rates['hq_pass_course'])) ?>) + Exam (<?= e(format_inr($rules['exam_fee'])) ?>) + Regn (<?= e(format_inr($rules['reg_fee'])) ?>) = <strong class="mono text-dark"><?= e(format_inr($rates['hq_pass_total'])) ?></strong></div>
                        <div class="small text-muted mb-1">Course Charges (<?= $dur ?>h × ₹52.50): <span class="mono text-dark"><?= e(format_inr($passedSum['course'])) ?></span></div>
                        <div class="small text-muted mb-1">+ Exam Charges: <span class="mono text-dark"><?= e(format_inr($passedSum['exam'])) ?></span></div>
                        <div class="small text-muted mb-1">+ Registration Charges: <span class="mono text-dark"><?= e(format_inr($passedSum['reg'])) ?></span></div>
                        <div class="small text-muted mb-2">Number of Candidates Passed: <strong class="text-dark"><?= (int) $passedSum['count'] ?></strong></div>
                        <div class="fw-bold border-top pt-2">Passed Subtotal Payable: <span class="mono text-success"><?= e(format_inr($passedSum['net'])) ?></span></div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 bg-white border rounded h-100">
                        <div class="fw-bold text-danger mb-2">B. Failed / Absent Candidates Summary (<?= (int) $failedSum['count'] ?>)</div>
                        <div class="small text-muted mb-1">Per Candidate: <strong class="text-dark"><?= $dur ?>h × ₹52.50 × 30%</strong> (<?= e(format_inr($rates['hq_fail_course'])) ?>) + Regn (<?= e(format_inr($rules['reg_fee'])) ?>) + Exam (₹0.00) = <strong class="mono text-dark"><?= e(format_inr($rates['hq_fail_total'])) ?></strong></div>
                        <div class="small text-muted mb-1">Course Charges (<?= $dur ?>h × ₹52.50 × 30%): <span class="mono text-dark"><?= e(format_inr($failedSum['course'])) ?></span></div>
                        <div class="small text-muted mb-1">+ Registration Charges: <span class="mono text-dark"><?= e(format_inr($failedSum['reg'])) ?></span></div>
                        <div class="small text-muted mb-1">+ Exam Fees: <span class="mono text-dark">₹0.00 (No Exam Fees)</span></div>
                        <div class="small text-muted mb-2">Number of Candidates Failed / Absent: <strong class="text-dark"><?= (int) $failedSum['count'] ?></strong></div>
                        <div class="fw-bold border-top pt-2">Failed / Absent Subtotal Payable: <span class="mono"><?= e(format_inr($failedSum['net'])) ?></span></div>
                    </div>
                </div>
            <?php else: ?>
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
            <?php endif; ?>
        </div>
        <div class="mt-3 p-2 bg-dark text-white rounded d-flex justify-content-between align-items-center px-3">
            <span class="fw-semibold">Total Payable / Net Claimable Amount</span>
            <span class="mono fs-5 fw-bold"><?= e(format_inr((float) $viewVoucher['net_claimable'])) ?></span>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card card-nielit">
    <div class="card-header">Payment Vouchers (<?= count($vouchers) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0 table-nielit">
            <thead>
                <tr>
                    <th>Voucher Code</th>
                    <th>Type</th>
                    <th>Month</th>
                    <th>Mobilizer / Course</th>
                    <th>Pass / Fail</th>
                    <th>Course Fee</th>
                    <th>Reg / Exam / Ded.</th>
                    <th>Net Claimable</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($vouchers === []): ?>
                    <tr><td colspan="10" class="text-center text-muted py-4">No payment vouchers generated yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($vouchers as $v): ?>
                        <tr>
                            <td class="mono fw-semibold"><?= e($v['payment_code']) ?></td>
                            <td><span class="badge bg-<?= $v['voucher_type'] === 'NIELIT' ? 'dark' : 'info text-dark' ?>"><?= e($v['voucher_type']) ?></span></td>
                            <td class="small"><?= e(date('M Y', strtotime($v['voucher_month']))) ?></td>
                            <td class="small"><?= e($v['mobilizer_name']) ?><div class="text-muted"><?= e($v['course_name']) ?></div></td>
                            <td class="small"><span class="text-success fw-bold"><?= (int) $v['passed_count'] ?>P</span> / <span class="text-danger fw-bold"><?= (int) $v['failed_count'] ?>F</span></td>
                            <td class="mono"><?= e(format_inr((float) $v['course_fee_total'])) ?></td>
                            <td class="mono small">
                                <?php if ($v['voucher_type'] === 'NIELIT'): ?>
                                    Reg: <?= e(format_inr((float) $v['reg_fee_total'])) ?><br>Exam: <?= e(format_inr((float) $v['exam_fee_total'])) ?>
                                <?php else: ?>
                                    <span class="text-danger">Ded: -<?= e(format_inr((float) $v['reappear_deduction'])) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="mono fw-bold"><?= e(format_inr((float) $v['net_claimable'])) ?></td>
                            <td>
                                <?php
                                $stBadge = match ($v['status']) {
                                    'APPROVED' => 'success',
                                    'SUBMITTED' => 'primary',
                                    default => 'warning text-dark',
                                };
                                ?>
                                <span class="badge bg-<?= $stBadge ?>"><?= e($v['status']) ?></span>
                            </td>
                            <td class="text-nowrap">
                                <a href="?view=<?= (int) $v['payment_id'] ?>" class="btn btn-outline-primary btn-sm">Items</a>
                                <a href="?pdf=<?= (int) $v['payment_id'] ?>" class="btn btn-outline-danger btn-sm">PDF</a>
                                <?php if ($v['status'] === 'DRAFT'): ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="transition">
                                        <input type="hidden" name="payment_id" value="<?= (int) $v['payment_id'] ?>">
                                        <input type="hidden" name="new_status" value="APPROVED">
                                        <button type="submit" class="btn btn-success btn-sm" data-confirm="Approve and lock this voucher?">Approve</button>
                                    </form>
                                <?php elseif ($v['status'] === 'APPROVED'): ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="transition">
                                        <input type="hidden" name="payment_id" value="<?= (int) $v['payment_id'] ?>">
                                        <input type="hidden" name="new_status" value="SUBMITTED">
                                        <button type="submit" class="btn btn-primary btn-sm">Submit</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
