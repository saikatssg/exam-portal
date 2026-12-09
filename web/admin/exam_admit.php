<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/BatchService.php';
require_once __DIR__ . '/../../php/services/ExamService.php';

$admin = requireAdmin();
$batchCode = trim((string) ($_GET['batch_code'] ?? ''));

if (isset($_GET['export']) && $batchCode !== '') {
    if ($_GET['export'] === 'xlsx') {
        ExamService::exportAdmitListXlsx($batchCode);
    } elseif ($_GET['export'] === 'pdf') {
        ExamService::exportAdmitListPdf($batchCode);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? '';
    $postBatch = trim((string) ($_POST['batch_code'] ?? ''));
    try {
        if ($act === 'admit') {
            $created = ExamService::admitStudents($postBatch, $_POST['reg_nos'] ?? [], $_POST['app_no'] ?? [], $admin['username']);
            flash('success', 'Generated ' . count($created) . ' Exam ID(s) (EID-) in transaction.');
        } elseif ($act === 'update_app_no') {
            ExamService::updateApplicationNumber(
                (string) ($_POST['exam_id'] ?? ''),
                (string) ($_POST['application_number'] ?? ''),
                $_POST['roll_number'] ?? null
            );
            flash('success', 'NIELIT Exam Application & Roll Number updated.');
        } elseif ($act === 'import_app_xlsx') {
            $count = ExamService::importApplicationNumbersExcel($_FILES['app_file'] ?? [], $postBatch);
            flash('success', "Updated {$count} examination record(s) with external NIELIT Application/Roll numbers.");
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
    redirect(app_url('web/admin/exam_admit.php?batch_code=' . urlencode($postBatch ?: $batchCode)));
}

$activeNav = 'examination';
$pageTitle = 'M3 · Exam Admit & EID Generation';
require __DIR__ . '/../partials/layout_top.php';

$batches = BatchService::listBatches();
$eligible = $batchCode !== '' ? ExamService::listEligibleStudents($batchCode) : [];
$examRows = ExamService::listExaminationRows($batchCode ?: null);
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M3 · Exam Admit List &amp; <code>EID-</code> Generation</h3>
        <div class="text-muted small">Strictly filters <code>biometric_status = 'VERIFIED'</code> + eligible reappear candidates</div>
    </div>
    <form method="get" class="d-flex gap-2">
        <select name="batch_code" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All Batches (View Exam List)</option>
            <?php foreach ($batches as $b): ?>
                <option value="<?= e($b['batch_code']) ?>" <?= $batchCode === $b['batch_code'] ? 'selected' : '' ?>>
                    <?= e($b['batch_code'] . ' — ' . $b['course_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php if ($batchCode !== ''): ?>
            <a href="?batch_code=<?= urlencode($batchCode) ?>&export=xlsx" class="btn btn-sm btn-outline-success">Export .xlsx</a>
            <a href="?batch_code=<?= urlencode($batchCode) ?>&export=pdf" class="btn btn-sm btn-outline-danger">Export PDF</a>
        <?php endif; ?>
    </form>
</div>

<?php if ($batchCode !== ''): ?>
<div class="card card-nielit mb-4">
    <div class="card-header">Step 1 · Select Verified / Reappear Students — Batch <?= e($batchCode) ?></div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="admit">
        <input type="hidden" name="batch_code" value="<?= e($batchCode) ?>">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:40px"><input type="checkbox" id="selectAllRows" class="form-check-input"></th>
                        <th>Reg No</th>
                        <th>Student Name</th>
                        <th>Eligibility / Attempt</th>
                        <th>External NIELIT Application No (Optional now)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($eligible === []): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">No VERIFIED students in this batch.</td></tr>
                    <?php else: ?>
                        <?php foreach ($eligible as $st): ?>
                            <tr>
                                <td><input type="checkbox" name="reg_nos[]" value="<?= e($st['reg_no']) ?>" class="form-check-input row-check" <?= $st['eligible'] ? '' : 'disabled' ?>></td>
                                <td class="mono"><?= e($st['reg_no']) ?></td>
                                <td><?= e($st['full_name']) ?></td>
                                <td><span class="badge bg-<?= $st['eligible'] ? 'success' : 'secondary' ?>"><?= e($st['eligibility_note']) ?></span></td>
                                <td><input type="text" name="app_no[<?= e($st['reg_no']) ?>]" class="form-control form-control-sm mono" placeholder="e.g. EOIT0127082174" <?= $st['eligible'] ? '' : 'disabled' ?>></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($eligible !== []): ?>
        <div class="card-footer text-end">
            <button type="submit" class="btn btn-navy btn-sm">Generate <code>EID-</code> Exam IDs in Transaction</button>
        </div>
        <?php endif; ?>
    </form>
</div>

<div class="card card-nielit mb-4">
    <div class="card-header">Step 2 · Bulk Import NIELIT Application &amp; Roll Numbers (.xlsx)</div>
    <div class="card-body">
        <form method="post" enctype="multipart/form-data" class="row g-2 align-items-center">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="import_app_xlsx">
            <input type="hidden" name="batch_code" value="<?= e($batchCode) ?>">
            <div class="col-md-6">
                <input type="file" name="app_file" accept=".xlsx" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-6">
                <button type="submit" class="btn btn-teal btn-sm">Import Application &amp; Roll Numbers</button>
                <span class="small text-muted ms-2">Export .xlsx above, fill <code>application_number</code>, and re-upload.</span>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card card-nielit">
    <div class="card-header">Examination Admit Register (<?= count($examRows) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0 table-nielit">
            <thead>
                <tr>
                    <th>Exam ID</th>
                    <th>Reg No</th>
                    <th>Candidate</th>
                    <th>Course</th>
                    <th>Attempt</th>
                    <th>NIELIT Application No &amp; Roll No</th>
                    <th>Result</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($examRows === []): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No examination records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($examRows as $ex): ?>
                        <tr>
                            <td class="mono fw-semibold text-primary"><?= e($ex['exam_id']) ?></td>
                            <td class="mono"><?= e($ex['reg_no']) ?></td>
                            <td><?= e($ex['full_name']) ?></td>
                            <td class="small"><?= e($ex['course_name']) ?></td>
                            <td class="text-center"><span class="badge bg-info text-dark">#<?= (int) $ex['attempt_no'] ?></span></td>
                            <td>
                                <?php if ($ex['result_id'] === null): ?>
                                    <form method="post" class="d-flex gap-1">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_app_no">
                                        <input type="hidden" name="batch_code" value="<?= e($ex['batch_code']) ?>">
                                        <input type="hidden" name="exam_id" value="<?= e($ex['exam_id']) ?>">
                                        <input type="text" name="application_number" value="<?= e($ex['application_number']) ?>" class="form-control form-control-sm mono" style="width:155px" required>
                                        <input type="text" name="roll_number" value="<?= e($ex['roll_number'] ?? '') ?>" class="form-control form-control-sm mono" style="width:110px" placeholder="Roll No">
                                        <button type="submit" class="btn btn-outline-primary btn-sm">Save</button>
                                    </form>
                                <?php else: ?>
                                    <span class="mono"><?= e($ex['application_number']) ?></span>
                                    <?php if (!empty($ex['roll_number'])): ?><div class="small text-muted mono">Roll: <?= e($ex['roll_number']) ?></div><?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($ex['result_status'] === null): ?>
                                    <span class="badge bg-warning text-dark">Awaiting Result</span>
                                <?php else: ?>
                                    <span class="badge bg-<?= $ex['result_status'] === 'PASS' ? 'success' : 'danger' ?>"><?= e($ex['result_status']) ?> (<?= e((string) $ex['total_marks']) ?>)</span>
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
