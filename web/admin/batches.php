<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/BatchService.php';

$admin = requireAdmin();

if (isset($_GET['slip'])) {
    BatchService::streamBatchSlipPdf((string) $_GET['slip']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? '';
    try {
        if ($act === 'create') {
            $res = BatchService::createBatch($_POST, $admin['username']);
            $_SESSION['_last_batch_code'] = $res['batch_code'];
            flash('success', 'Batch generated successfully: ' . $res['batch_code']);
        } elseif ($act === 'toggle_status') {
            BatchService::updateStatus((string) ($_POST['batch_code'] ?? ''), (string) ($_POST['status'] ?? ''));
            flash('success', 'Batch status updated.');
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
    redirect(app_url('web/admin/batches.php'));
}

$activeNav = 'batches';
$pageTitle = 'M1 · Batch Code Generation';
require __DIR__ . '/../partials/layout_top.php';

$lastBatchCode = $_SESSION['_last_batch_code'] ?? null;
unset($_SESSION['_last_batch_code']);

$lookups = BatchService::getFormLookups();
$batches = BatchService::listBatches($_GET['mobcode'] ?? null, [
    'dist_code' => $_GET['dist_code'] ?? '',
    'status' => $_GET['status'] ?? '',
]);
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">Batch Creation Portal</h3>
        
    </div>
</div>

<?php if ($lastBatchCode !== null): ?>
<div class="alert alert-success d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <strong>Generated Batch Code:</strong>
        <span class="mono fs-5 ms-2" id="generatedBatchCode"><?= e($lastBatchCode) ?></span>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-outline-success" id="copyBatchBtn">
            <i class="fa-light fa-copy me-1"></i> Copy Code
        </button>
        <a href="?slip=<?= urlencode($lastBatchCode) ?>" class="btn btn-sm btn-danger">
            <i class="fa-light fa-file-pdf me-1"></i> Download Batch Slip
        </a>
    </div>
</div>
<?php endif; ?>

<div class="card card-nielit mb-4">
    <div class="card-header">Create New Batch Code (Admin Only)</div>
    <div class="card-body">
        <form method="post" class="row g-3" id="batchCreateForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="col-md-4">
                <label class="form-label small fw-semibold">1. Mobilizer</label>
                <select name="mobcode" id="mobSelect" class="form-select form-select-sm" required>
                    <option value="">Select Mobilizer...</option>
                    <?php foreach ($lookups['mobilizers'] as $m): ?>
                        <option value="<?= e($m['mobcode']) ?>">
                            <?= e($m['mobcode'] . ' — ' . $m['pro_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">2. District (WB)</label>
                <select name="dist_code" id="distSelect" class="form-select form-select-sm" required>
                    <option value="">Select Mobilizer first...</option>
                    <?php foreach ($lookups['districts'] as $d): ?>
                        <option value="<?= e($d['dist_code']) ?>"><?= e($d['dist_code'] . ' — ' . $d['district_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">3. Authorized NSQF Course</label>
                <select name="course_code" id="courseSelect" class="form-select form-select-sm" required>
                    <option value="">Select Course...</option>
                    <?php foreach ($lookups['courses'] as $c): ?>
                        <option value="<?= e($c['course_code']) ?>">
                            <?= e($c['course_code'] . ' — ' . $c['course_name'] . ' (' . $c['duration'] . 'h)') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">4. Course Month</label>
                <select name="course_month" id="courseMonthSelect" class="form-select form-select-sm" required>
                    <option value="">Select Course Month...</option>
                    <option value="1">January</option>
                    <option value="2">February</option>
                    <option value="3">March</option>
                    <option value="4">April</option>
                    <option value="5">May</option>
                    <option value="6">June</option>
                    <option value="7">July</option>
                    <option value="8">August</option>
                    <option value="9">September</option>
                    <option value="10">October</option>
                    <option value="11">November</option>
                    <option value="12">December</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">5. Start Date</label>
                <input type="date" name="start_date" id="startDateInput" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">6. End Date</label>
                <input type="date" name="end_date" class="form-control form-control-sm" required>
            </div>
            <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2 pt-1">
                
                <button type="submit" class="btn btn-success btn-sm px-5 py-3">Generate Batch Code</button>
            </div>
        </form>
    </div>
</div>

<div class="card card-nielit">
    <div class="card-header">Batch Directory (<?= count($batches) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0 table-nielit">
            <thead>
                <tr>
                    <th>Batch Code</th>
                    <th>Mobilizer</th>
                    <th>District</th>
                    <th>Course (Hrs)</th>
                    <th>Schedule</th>
                    <th>Students (Verified)</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($batches === []): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No batches found.</td></tr>
                <?php else: ?>
                    <?php foreach ($batches as $b): ?>
                        <tr>
                            <td class="mono fw-semibold text-primary"><?= e($b['batch_code']) ?></td>
                            <td><?= e($b['mobilizer_name']) ?> <span class="badge bg-light text-dark"><?= e($b['mobcode']) ?></span></td>
                            <td><?= e($b['district_name']) ?></td>
                            <td><?= e($b['course_name']) ?> <span class="badge bg-secondary"><?= e((string) $b['duration']) ?>h</span></td>
                            <td class="small">
                                <span class="badge bg-light text-dark border me-1"><?= e(date('M Y', strtotime($b['batch_month']))) ?></span>
                                <?= e($b['start_date']) ?> → <?= e($b['end_date']) ?>
                            </td>
                            <td><?= e((string) $b['student_count']) ?> <span class="badge bg-success"><?= e((string) $b['verified_count']) ?> verified</span></td>
                            <td><span class="badge bg-<?= $b['status'] === 'ACTIVE' ? 'success' : 'secondary' ?>"><?= e($b['status']) ?></span></td>
                            <td class="text-nowrap">
                                <a href="?slip=<?= urlencode($b['batch_code']) ?>" class="btn btn-outline-danger btn-sm">Slip PDF</a>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="batch_code" value="<?= e($b['batch_code']) ?>">
                                    <input type="hidden" name="status" value="<?= $b['status'] === 'ACTIVE' ? 'CLOSED' : 'ACTIVE' ?>">
                                    <button type="submit" class="btn btn-outline-secondary btn-sm"><?= $b['status'] === 'ACTIVE' ? 'Close' : 'Reopen' ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
<script>
(function() {
    const mobDistricts = <?= json_encode($lookups['authorized_districts'], JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const authCourses = <?= json_encode($lookups['authorized_courses'], JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const mobSelect = document.getElementById('mobSelect');
    const distSelect = document.getElementById('distSelect');
    const courseSelect = document.getElementById('courseSelect');
    const monthSelect = document.getElementById('courseMonthSelect');
    const startDateInput = document.getElementById('startDateInput');
    const previewEl = document.getElementById('batchPreviewText');

    function updateBatchPreview() {
        if (!previewEl) return;
        const m = (mobSelect && mobSelect.value) ? mobSelect.value.padStart(2, '0') : 'MM';
        const d = (distSelect && distSelect.value) ? distSelect.value.padStart(2, '0') : 'DD';
        const c = (courseSelect && courseSelect.value) ? courseSelect.value.padStart(3, '0') : 'CCC';
        const mo = (monthSelect && monthSelect.value) ? monthSelect.value.padStart(2, '0') : 'MM';
        const yr = (startDateInput && startDateInput.value && startDateInput.value.length >= 4)
            ? startDateInput.value.slice(0, 4)
            : '<?= e(date('Y')) ?>';
        previewEl.textContent = m + d + c + mo + yr + 'XX';
    }

    function applyMobilizerFilters() {
        const mob = mobSelect ? mobSelect.value : '';

        if (distSelect) {
            const allowedDists = mob ? (mobDistricts[mob] || []) : [];
            const placeholder = distSelect.options[0];
            if (placeholder) {
                placeholder.textContent = mob ? 'Select District...' : 'Select Mobilizer first...';
            }
            Array.from(distSelect.options).forEach((opt) => {
                if (!opt.value) return;
                const show = mob !== '' && allowedDists.includes(opt.value);
                opt.hidden = !show;
                opt.disabled = !show;
            });
            if (mob !== '' && allowedDists.length === 1) {
                distSelect.value = allowedDists[0];
            } else if (distSelect.selectedOptions[0]?.hidden || mob === '') {
                distSelect.value = '';
            }
        }

        if (courseSelect) {
            const allowedCourses = mob ? (authCourses[mob] || []) : [];
            Array.from(courseSelect.options).forEach((opt) => {
                if (!opt.value) return;
                const show = mob === '' || allowedCourses.includes(opt.value);
                opt.hidden = !show;
                opt.disabled = !show;
            });
            if (courseSelect.selectedOptions[0]?.hidden) courseSelect.value = '';
        }

        updateBatchPreview();
    }

    if (mobSelect) {
        mobSelect.addEventListener('change', applyMobilizerFilters);
        applyMobilizerFilters();
    }
    [distSelect, courseSelect, monthSelect, startDateInput].forEach((el) => {
        if (el) el.addEventListener('change', updateBatchPreview);
    });

    const copyBtn = document.getElementById('copyBatchBtn');
    const codeEl = document.getElementById('generatedBatchCode');
    if (copyBtn && codeEl && navigator.clipboard) {
        copyBtn.addEventListener('click', () => {
            navigator.clipboard.writeText(codeEl.textContent.trim());
            copyBtn.textContent = 'Copied!';
        });
    }
})();
</script>
