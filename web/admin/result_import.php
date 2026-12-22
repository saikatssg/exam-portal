<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/BatchService.php';
require_once __DIR__ . '/../../php/services/ResultService.php';

$admin = requireAdmin();

if (($_GET['download'] ?? '') === 'template') {
    ResultService::outputSampleTemplate((string) ($_GET['batch_code'] ?? ''));
}

$preview = null;
$batchCode = trim((string) ($_GET['batch_code'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? '';
    $postBatch = trim((string) ($_POST['batch_code'] ?? $batchCode));
    try {
        if ($act === 'preview_result') {
            $batchCode = $postBatch;
            $batchStatus = ResultService::getBatchResultStatus($postBatch);
            if ($batchStatus['uploaded_count'] > 0 && $batchStatus['pending_count'] === 0) {
                throw new RuntimeException("Results already uploaded for batch {$postBatch}. Upload and validation are disabled.");
            }
            $staged = ResultService::stageUploadedExcel($_FILES['result_file'] ?? []);
            try {
                $preview = ResultService::parseAndValidate($staged, $postBatch);
                $_SESSION['_pending_result_import'] = [
                    'batch_code' => $postBatch,
                    'rows' => $preview['rows'],
                ];
            } finally {
                if (is_file($staged)) {
                    @unlink($staged);
                }
            }
        } elseif ($act === 'commit_result') {
            $pending = $_SESSION['_pending_result_import'] ?? null;
            if (!$pending) {
                throw new RuntimeException('No staged result dataset found.');
            }
            $res = ResultService::commitResults($pending['batch_code'], $pending['rows'], $admin['username']);
            unset($_SESSION['_pending_result_import']);
            flash('success', "Committed {$res['inserted']} result(s).");
            redirect(app_url('web/admin/result_import.php?batch_code=' . urlencode($pending['batch_code'])));
        } elseif ($act === 'commit_reappear_manual') {
            $res = ResultService::commitManualReappearResults(
                $postBatch,
                is_array($_POST['reappear_status'] ?? null) ? $_POST['reappear_status'] : [],
                $admin['username']
            );
            flash('success', "Saved {$res['inserted']} reappear result(s) in transaction.");
            redirect(app_url('web/admin/result_import.php?batch_code=' . urlencode($postBatch) . '#reappear-entry'));
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
}

$activeNav = 'result_import';
$pageTitle = 'M4 · Result Import';
require __DIR__ . '/../partials/layout_top.php';

$batches = BatchService::listBatches();
$batchStatus = $batchCode !== '' ? ResultService::getBatchResultStatus($batchCode) : [
    'total_admitted' => 0,
    'pending_count' => 0,
    'reappear_pending_count' => 0,
    'reappear_awaiting_app_count' => 0,
    'uploaded_count' => 0,
];
$existingResults = $batchCode !== '' ? ResultService::listResults($batchCode) : [];
$pendingReappearRows = $batchCode !== '' ? ResultService::listPendingResults($batchCode, true) : [];
$readyReappearCount = count(array_filter($pendingReappearRows, static fn(array $r): bool => (int) ($r['has_app_no'] ?? 0) === 1));
$isUploadLocked = $batchCode !== '' && $batchStatus['uploaded_count'] > 0 && $batchStatus['pending_count'] === 0;
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M4 · Upload &amp; Enter NIELIT Exam Results</h3>
        <div class="text-muted small">PASS → <code>fee_paid_by=HQ</code> · FAIL/ABSENT → <code>fee_paid_by=MOBILIZER</code>, <code>reappear_flag=1</code>, increments <code>reappear_count</code></div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="?download=template<?= $batchCode ? '&batch_code=' . urlencode($batchCode) : '' ?>" class="btn btn-sm btn-outline-primary">
            <i class="fa-light fa-file-excel me-1"></i> Download <?= $batchStatus['reappear_pending_count'] > 0 ? 'Pending / Reappear ' : '' ?>Result Template .xlsx
        </a>
        <?php if ($batchCode !== ''): ?>
            <a href="<?= e(app_url('web/admin/exam_admit.php?tab=reappear&batch_code=' . urlencode($batchCode))) ?>" class="btn btn-sm btn-outline-warning text-dark">
                <i class="fa-light fa-rotate-right me-1"></i> Examination Reappear Queue
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="card card-nielit mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Upload Result Dataset (.xlsx)</span>
        <?php if ($batchCode !== ''): ?>
            <span class="small">
                Admitted: <?= (int) $batchStatus['total_admitted'] ?> ·
                Uploaded: <strong><?= (int) $batchStatus['uploaded_count'] ?></strong> ·
                Pending: <strong><?= (int) $batchStatus['pending_count'] ?></strong>
                <?php if ($batchStatus['reappear_pending_count'] > 0): ?>
                    · <span class="badge bg-warning text-dark">Reappear Pending: <?= (int) $batchStatus['reappear_pending_count'] ?></span>
                <?php endif; ?>
            </span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if ($batchStatus['reappear_awaiting_app_count'] > 0): ?>
            <div class="alert alert-warning py-2 small mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>
                    <i class="fa-light fa-triangle-exclamation me-1"></i>
                    <strong><?= (int) $batchStatus['reappear_awaiting_app_count'] ?> reappear candidate(s)</strong> in batch <strong class="mono"><?= e($batchCode) ?></strong>
                    are queued in Examination but still need their new NIELIT Exam Application Number before results can be added.
                </span>
                <a href="<?= e(app_url('web/admin/exam_admit.php?tab=reappear&batch_code=' . urlencode($batchCode))) ?>" class="btn btn-xs btn-warning text-dark fw-semibold py-0 px-2">
                    Import Reappear App Nos →
                </a>
            </div>
        <?php endif; ?>
        <?php if ($isUploadLocked): ?>
            <div class="alert alert-success py-2 small mb-3">
                <i class="fa-light fa-circle-check me-1"></i>
                Results are already uploaded for all verified candidates in batch <strong class="mono"><?= e($batchCode) ?></strong>.
                Parse &amp; Validation is disabled unless a reappear attempt with an Application Number is added.
            </div>
        <?php elseif ($batchStatus['reappear_pending_count'] > 0): ?>
            <div class="alert alert-info py-2 small mb-3">
                <i class="fa-light fa-rotate-right me-1"></i>
                <strong><?= (int) $batchStatus['reappear_pending_count'] ?> Reappear candidate(s) (Attempt #2+)</strong> are ready in this batch!
                You can upload their results via <strong>.xlsx</strong> below (use <em>Download Pending / Reappear Result Template .xlsx</em>) or enter them directly in the <strong>Reappear Result Entry</strong> card below.
            </div>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="row g-3 align-items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="preview_result">
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Batch Code</label>
                <select name="batch_code" class="form-select form-select-sm" onchange="window.location='?batch_code=' + encodeURIComponent(this.value)" required>
                    <option value="">Select Batch...</option>
                    <?php foreach ($batches as $b): ?>
                        <option value="<?= e($b['batch_code']) ?>" <?= $batchCode === $b['batch_code'] ? 'selected' : '' ?>>
                            <?= e($b['batch_code'] . ' — ' . $b['course_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Result Excel (.xlsx)</label>
                <input type="file" name="result_file" accept=".xlsx" class="form-control form-control-sm" <?= $isUploadLocked ? 'disabled' : 'required' ?>>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-teal btn-sm w-100" <?= $isUploadLocked ? 'disabled' : '' ?>>Parse &amp; Validate Preview</button>
            </div>
        </form>
    </div>
</div>

<?php if ($preview !== null): ?>
<div class="card card-nielit mb-4">
    <div class="card-header d-flex justify-content-between">
        <span>Result Validation Preview — Batch <?= e($preview['batch']['batch_code']) ?></span>
        <span>Valid: <?= (int) $preview['valid_count'] ?> | Errors/Unmatched: <?= (int) $preview['errors'] ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr><th>Row</th><th>Application No</th><th>NIELIT Regn No</th><th>Exam ID</th><th>Reg No</th><th>Student</th><th>Attempt</th><th>Result</th><th>Validation</th></tr>
            </thead>
            <tbody>
                <?php foreach ($preview['rows'] as $r): ?>
                    <tr class="<?= $r['status'] === 'OK' ? 'table-success' : 'table-danger' ?>">
                        <td><?= (int) $r['row_num'] ?></td>
                        <td class="mono small"><?= e($r['application_number']) ?></td>
                        <td class="mono small"><?= e($r['nielit_reg_no'] ?? '') ?></td>
                        <td class="mono small"><?= e($r['exam_id']) ?></td>
                        <td class="mono small"><?= e($r['reg_no']) ?></td>
                        <td><?= e($r['full_name']) ?></td>
                        <td>#<?= (int) $r['attempt_no'] ?></td>
                        <td><span class="badge bg-<?= $r['result_status'] === 'PASS' ? 'success' : 'danger' ?>"><?= e($r['result_status']) ?></span></td>
                        <td>
                            <?php if ($r['status'] === 'OK'): ?>
                                <span class="badge bg-success">OK</span>
                            <?php else: ?>
                                <span class="small text-danger"><?= e(implode('; ', $r['issues'])) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($preview['valid_count'] > 0): ?>
    <div class="card-footer text-end">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="commit_result">
            <button type="submit" class="btn btn-success btn-sm">Commit <?= (int) $preview['valid_count'] ?> Result(s) in PDO Transaction</button>
        </form>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($batchCode !== '' && $pendingReappearRows !== []): ?>
<div class="card card-nielit mb-4 border-warning" id="reappear-entry">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Reappear Result Entry (Pending Attempt #2+ — <?= count($pendingReappearRows) ?>)</span>
        <span class="small text-muted">Direct entry or Excel upload for Reappear candidates</span>
    </div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="commit_reappear_manual">
        <input type="hidden" name="batch_code" value="<?= e($batchCode) ?>">
        <div class="table-responsive">
            <table class="table table-hover table-sm align-middle mb-0 table-nielit">
                <thead>
                    <tr>
                        <th>Exam ID</th>
                        <th>Reg No</th>
                        <th>NIELIT Regn No</th>
                        <th>Candidate</th>
                        <th>Attempt</th>
                        <th>Application No</th>
                        <th>Select Result Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingReappearRows as $pr): ?>
                        <?php $hasApp = (int) ($pr['has_app_no'] ?? 0) === 1; ?>
                        <tr>
                            <td class="mono small text-primary fw-semibold"><?= e($pr['exam_id']) ?></td>
                            <td class="mono small"><?= e($pr['reg_no']) ?></td>
                            <td class="mono small"><?= e($pr['nielit_reg_no'] ?: '-') ?></td>
                            <td><?= e($pr['full_name']) ?></td>
                            <td class="text-center"><span class="badge bg-info text-dark">#<?= (int) $pr['attempt_no'] ?></span></td>
                            <td class="mono small">
                                <?php if ($hasApp): ?>
                                    <span class="text-success fw-semibold"><?= e($pr['application_number']) ?></span>
                                <?php else: ?>
                                    <a href="<?= e(app_url('web/admin/exam_admit.php?tab=reappear&batch_code=' . urlencode($batchCode))) ?>" class="badge bg-secondary text-decoration-none">
                                        Pending App No → Enter in Exam
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($hasApp): ?>
                                    <select name="reappear_status[<?= e($pr['exam_id']) ?>]" class="form-select form-select-sm" style="width:150px">
                                        <option value="">-- Skip --</option>
                                        <option value="PASS">PASS (HQ Fee)</option>
                                        <option value="FAIL">FAIL (Mob Ded.)</option>
                                        <option value="ABSENT">ABSENT (Mob Ded.)</option>
                                    </select>
                                <?php else: ?>
                                    <span class="small text-muted">Import App No first</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($readyReappearCount > 0): ?>
            <div class="card-footer text-end">
                <button type="submit" class="btn btn-navy btn-sm">
                    <i class="fa-light fa-floppy-disk me-1"></i> Save Selected Reappear Result(s)
                </button>
            </div>
        <?php endif; ?>
    </form>
</div>
<?php endif; ?>

<?php if ($batchCode !== '' && $existingResults !== []): ?>
<div class="card card-nielit">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Uploaded Results — Batch <?= e($batchCode) ?> (<?= count($existingResults) ?>)</span>
        <a href="<?= e(app_url('web/admin/results.php?batch_code=' . urlencode($batchCode))) ?>" class="btn btn-sm btn-light">Open Full Result Register</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0 table-nielit">
            <thead>
                <tr>
                    <th>Application No</th>
                    <th>NIELIT Regn No</th>
                    <th>Exam ID</th>
                    <th>Reg No</th>
                    <th>Candidate</th>
                    <th>Attempt</th>
                    <th>Status</th>
                    <th>Fee Paid By</th>
                    <th>Uploaded At</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($existingResults as $er): ?>
                    <tr>
                        <td class="mono small"><?= e($er['application_number']) ?></td>
                        <td class="mono small"><?= e($er['nielit_reg_no'] ?? '-') ?></td>
                        <td class="mono small"><?= e($er['exam_id']) ?></td>
                        <td class="mono small"><?= e($er['reg_no']) ?></td>
                        <td><?= e($er['full_name']) ?></td>
                        <td class="text-center">
                            <span class="badge bg-<?= (int) $er['attempt_no'] > 1 ? 'warning text-dark' : 'light text-dark border' ?>">
                                #<?= (int) $er['attempt_no'] ?><?= (int) $er['attempt_no'] > 1 ? ' (Reappear)' : '' ?>
                            </span>
                        </td>
                        <td><span class="badge bg-<?= $er['result_status'] === 'PASS' ? 'success' : 'danger' ?>"><?= e($er['result_status']) ?></span></td>
                        <td><span class="badge bg-<?= $er['fee_paid_by'] === 'HQ' ? 'info text-dark' : 'warning text-dark' ?>"><?= e($er['fee_paid_by']) ?></span></td>
                        <td class="small text-muted"><?= e($er['uploaded_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
