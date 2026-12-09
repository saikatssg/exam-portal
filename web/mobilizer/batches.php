<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/middleware/rbac.php';
require_once __DIR__ . '/../../php/services/BatchService.php';

$user = require_page_access('PG003');
if (($user['role'] ?? '') === 'ADMIN') {
    redirect(app_url('web/admin/batches.php'));
}

if (isset($_GET['slip'])) {
    BatchService::streamBatchSlipPdf((string) $_GET['slip']);
}

$activeNav = 'batches';
$pageTitle = 'My Batches';
require __DIR__ . '/../partials/layout_top.php';

$batches = BatchService::listBatches();
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">M1 · My Assigned Batches</h3>
        <div class="text-muted small">Read-only batch directory scoped to Mobilizer Code <span class="mono fw-bold"><?= e(current_mobcode()) ?></span></div>
    </div>
</div>

<div class="card card-nielit">
    <div class="card-header">Assigned Batches (<?= count($batches) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0 table-nielit">
            <thead>
                <tr>
                    <th>Batch Code</th>
                    <th>Mobilizer</th>
                    <th>Course (Hrs)</th>
                    <th>Schedule</th>
                    <th>Students (Verified)</th>
                    <th>Status</th>
                    <th>Slip</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($batches === []): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No batches assigned to your mobilizer code yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($batches as $b): ?>
                        <tr>
                            <td class="mono fw-semibold text-primary"><?= e($b['batch_code']) ?></td>
                            <td><?= e($b['mobilizer_name']) ?> <span class="badge bg-light text-dark"><?= e($b['mobcode']) ?></span></td>
                            <td><?= e($b['course_name']) ?> <span class="badge bg-secondary"><?= e((string) $b['duration']) ?>h</span></td>
                            <td class="small"><?= e($b['start_date']) ?> → <?= e($b['end_date']) ?></td>
                            <td><?= e((string) $b['student_count']) ?> <span class="badge bg-success"><?= e((string) $b['verified_count']) ?> verified</span></td>
                            <td><span class="badge bg-<?= $b['status'] === 'ACTIVE' ? 'success' : 'secondary' ?>"><?= e($b['status']) ?></span></td>
                            <td><a href="?slip=<?= urlencode($b['batch_code']) ?>" class="btn btn-outline-danger btn-sm">Slip PDF</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
