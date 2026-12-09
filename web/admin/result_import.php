<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/BatchService.php';
require_once __DIR__ . '/../../php/services/ResultService.php';

$admin = requireAdmin();

if (($_GET['download'] ?? '') === 'template') {
    ResultService::outputSampleTemplate((string) ($_GET['batch_code'] ?? ''));
}

$activeNav = 'result_import';
$pageTitle = 'M4 · Result Import';
require __DIR__ . '/../partials/layout_top.php';

$preview = null;
$batchCode = trim((string) ($_GET['batch_code'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? '';
    try {
        if ($act === 'preview_result') {
            $postBatch = trim((string) ($_POST['batch_code'] ?? ''));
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
            redirect(app_url('web/admin/results.php?batch_code=' . urlencode($pending['batch_code'])));
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
}

$batches = BatchService::listBatches();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M4 · Upload NIELIT Exam Result (.xlsx)</h3>
        <div class="text-muted small">PASS → <code>fee_paid_by=HQ</code> · FAIL/ABSENT → <code>fee_paid_by=MOBILIZER</code>, <code>reappear_flag=1</code>, increments <code>reappear_count</code></div>
    </div>
    <a href="?download=template<?= $batchCode ? '&batch_code=' . urlencode($batchCode) : '' ?>" class="btn btn-sm btn-outline-primary">
        <i class="bi bi-file-earmark-excel"></i> Download Result Template .xlsx
    </a>
</div>

<div class="card card-nielit mb-4">
    <div class="card-header">Upload Result Dataset (.xlsx)</div>
    <div class="card-body">
        <form method="post" enctype="multipart/form-data" class="row g-3 align-items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="preview_result">
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Batch Code</label>
                <select name="batch_code" class="form-select form-select-sm" required>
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
                <input type="file" name="result_file" accept=".xlsx" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-teal btn-sm w-100">Parse &amp; Validate Preview</button>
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
                <tr><th>Row</th><th>Exam ID</th><th>App No</th><th>Roll No</th><th>Student</th><th>Attempt</th><th>Total</th><th>Result</th><th>Validation</th></tr>
            </thead>
            <tbody>
                <?php foreach ($preview['rows'] as $r): ?>
                    <tr class="<?= $r['status'] === 'OK' ? 'table-success' : 'table-danger' ?>">
                        <td><?= (int) $r['row_num'] ?></td>
                        <td class="mono small"><?= e($r['exam_id']) ?></td>
                        <td class="mono small"><?= e($r['application_number']) ?></td>
                        <td class="mono small"><?= e($r['roll_number']) ?></td>
                        <td><?= e($r['full_name']) ?></td>
                        <td>#<?= (int) $r['attempt_no'] ?></td>
                        <td class="mono"><?= e((string) $r['total_marks']) ?></td>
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

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
