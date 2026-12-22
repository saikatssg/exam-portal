<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/BatchService.php';
require_once __DIR__ . '/../../php/services/ExamService.php';

$admin = requireAdmin();
$batchCode = trim((string) ($_GET['batch_code'] ?? ''));
$activeTab = (string) ($_GET['tab'] ?? 'current');
if (!in_array($activeTab, ['current', 'reappear', 'admit'], true)) {
    $activeTab = 'current';
}

if (isset($_GET['admit_card']) && trim((string) $_GET['admit_card']) !== '') {
    ExamService::streamSingleAdmitCardPdf(trim((string) $_GET['admit_card']));
}

if (isset($_GET['export'])) {
    match ($_GET['export']) {
        'candidate_sheet' => $batchCode !== '' ? ExamService::exportCandidateApplicationSheetXlsx($batchCode) : null,
        'admit_template' => $batchCode !== '' ? ExamService::exportAdmitCardTemplateXlsx($batchCode) : null,
        'reappear_xlsx' => ExamService::exportReappearQueueXlsx($batchCode ?: null),
        'reappear_pdf' => ExamService::exportReappearQueuePdf($batchCode ?: null),
        'reappear_eligible_xlsx' => ExamService::exportReappearEligibleXlsx($batchCode ?: null),
        'reappear_eligible_pdf' => ExamService::exportReappearEligiblePdf($batchCode ?: null),
        'final_xlsx' => ExamService::exportOriginalAppearedWithoutAdmitXlsx($batchCode ?: null),
        'final_pdf' => ExamService::exportAdmitListPdf($batchCode ?: null, false),
        'xlsx' => ExamService::exportAdmitListXlsx($batchCode ?: null),
        'pdf' => ExamService::exportAdmitListPdf($batchCode ?: null, true),
        default => null,
    };
}

$appPreview = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = (string) ($_POST['action'] ?? '');
    $postBatch = trim((string) ($_POST['batch_code'] ?? $batchCode));
    $postTab = (string) ($_POST['tab'] ?? 'current');
    if (!in_array($postTab, ['current', 'reappear', 'admit'], true)) {
        $postTab = 'current';
    }

    $shouldRedirect = true;
    try {
        if ($act === 'generate_batch_eids') {
            $created = ExamService::generateBatchExamIds($postBatch, $admin['username']);
            flash('success', 'Generated ' . count($created) . ' Exam ID(s) (EID-) for all biometric-verified candidates in batch.');
            $postTab = 'current';
        } elseif ($act === 'update_exam_status') {
            ExamService::updateExamStatus(
                (string) ($_POST['exam_id'] ?? ''),
                (string) ($_POST['exam_status'] ?? ''),
                $admin['username']
            );
            flash('success', 'Candidate exam verification status updated.');
            $postTab = 'current';
        } elseif ($act === 'preview_app_xlsx') {
            $appPreview = ExamService::parseApplicationNumbersExcel($_FILES['app_file'] ?? [], $postBatch);
            $_SESSION['_pending_exam_app_import'] = [
                'batch_code' => $postBatch,
                'rows' => $appPreview['rows'],
            ];
            $batchCode = $postBatch;
            $activeTab = $postTab === 'reappear' ? 'reappear' : 'current';
            $shouldRedirect = false;
        } elseif ($act === 'commit_app_xlsx') {
            $pending = $_SESSION['_pending_exam_app_import'] ?? null;
            if (!$pending) {
                throw new RuntimeException('No staged Excel preview found. Please upload the .xlsx file again.');
            }
            $res = ExamService::commitApplicationNumbersExcel($pending['rows'], $admin['username']);
            unset($_SESSION['_pending_exam_app_import']);
            flash('success', "Imported Exam Application Numbers for {$res['updated']} verified candidate(s).");
            if ($res['skipped'] > 0) {
                flash('warning', "Skipped {$res['skipped']} invalid/unverified row(s).");
            }
            $postTab = $postTab === 'reappear' ? 'reappear' : 'current';
        } elseif ($act === 'import_app_xlsx') {
            $res = ExamService::importApplicationNumbersExcel($_FILES['app_file'] ?? [], $postBatch, $admin['username']);
            flash('success', "Imported Exam Application Numbers for {$res['updated']} verified candidate(s).");
            if ($res['skipped'] > 0) {
                flash('warning', "Skipped {$res['skipped']} invalid/unverified row(s).");
            }
            $postTab = $postTab === 'reappear' ? 'reappear' : 'current';
        } elseif ($act === 'reappear_update_app') {
            ExamService::updateApplicationNumber(
                (string) ($_POST['exam_id'] ?? ''),
                (string) ($_POST['application_number'] ?? ''),
                $admin['username']
            );
            flash('success', 'Saved NIELIT Exam Application Number for reappear candidate.');
            $postTab = 'reappear';
        } elseif ($act === 'reappear_add') {
            $newEid = ExamService::createReappearApplication(
                (string) ($_POST['reg_no'] ?? ''),
                (string) ($_POST['new_application_number'] ?? ''),
                $admin['username']
            );
            flash('success', "Previous attempt archived to examination_history & new Reappear Exam ID generated: {$newEid}");
            $postTab = 'reappear';
        } elseif ($act === 'reappear_bulk') {
            $selected = is_array($_POST['reappear_reg_nos'] ?? null) ? $_POST['reappear_reg_nos'] : [];
            if ($selected === []) {
                throw new InvalidArgumentException('Select at least one candidate to schedule for reappear.');
            }
            $createdIds = [];
            foreach ($selected as $rNo) {
                $createdIds[] = ExamService::createReappearApplication((string) $rNo, '', $admin['username']);
            }
            flash('success', 'Archived previous attempts & generated ' . count($createdIds) . ' Reappear Exam ID(s).');
            $postTab = 'reappear';
        } elseif ($act === 'import_admit_xlsx') {
            $count = ExamService::importAdmitCardNumbersExcel($_FILES['admit_file'] ?? [], $postBatch, $admin['username']);
            flash('success', "Imported Admit Card Numbers for {$count} candidate(s) and synced examination history.");
            $postTab = 'admit';
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }

    if ($shouldRedirect) {
        $qs = ['tab' => $postTab];
        if (($postBatch ?: $batchCode) !== '') {
            $qs['batch_code'] = $postBatch ?: $batchCode;
        }
        redirect(app_url('web/admin/exam_admit.php?' . http_build_query($qs)));
    }
}

$activeNav = 'examination';
$pageTitle = 'M3 · Examination Management';
require __DIR__ . '/../partials/layout_top.php';

$batches = BatchService::listBatches();
$eligibleCount = $batchCode !== '' ? count(ExamService::listEligibleStudents($batchCode)) : 0;
$currentExamRows = ExamService::listExaminationRows($batchCode ?: null, 1);
$allExamRows = ExamService::listExaminationRows($batchCode ?: null);
$originalAppearedRows = $batchCode !== '' ? ExamService::listExaminationRows($batchCode, null, true) : ExamService::listExaminationRows(null, null, true);
$reappearCandidates = ExamService::listReappearCandidates($batchCode ?: null);
$activeReappearRows = ExamService::listExaminationRows($batchCode ?: null, 2);
$appearanceStats = ExamService::getBatchAppearanceStats($batchCode ?: null);
$examHistory = ExamService::listExaminationHistory($batchCode ?: null);
$detailRegNo = trim((string) ($_GET['detail_reg_no'] ?? ''));
$candidateDetail = $detailRegNo !== '' ? ExamService::getCandidateAttemptDetails($detailRegNo) : null;

$pendingAppCount = count(array_filter(
    $currentExamRows,
    static fn(array $r): bool => $r['exam_status'] === 'VERIFIED'
        && $r['result_id'] === null
        && (empty($r['application_number']) || str_starts_with((string) $r['application_number'], 'PENDING-'))
));
$appImportLocked = $batchCode !== '' && $currentExamRows !== [] && $pendingAppCount === 0;

$pendingAdmitCount = count(array_filter(
    $originalAppearedRows,
    static fn(array $r): bool => $r['result_id'] === null && empty($r['admit_card_no'])
));
$admitImportLocked = $batchCode !== '' && $originalAppearedRows !== [] && $pendingAdmitCount === 0;
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 display-4 fw-normal text-primary" style="color:#0F2340">Examination Portal</h3>
         
    </div>
    <form method="get" class="d-flex gap-2 align-items-center">
        <input type="hidden" name="tab" value="<?= e($activeTab) ?>">
        <select name="batch_code" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All Batches</option>
            <?php foreach ($batches as $b): ?>
                <option value="<?= e($b['batch_code']) ?>" <?= $batchCode === $b['batch_code'] ? 'selected' : '' ?>>
                    <?= e('Batch Code: ' . $b['batch_code'] . ' — ' . $b['course_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<ul class="nav nav-tabs mb-3" role="tablist" style="outline: none !important;">
    <li class="nav-item" role="presentation">
        <a class="nav-link <?= $activeTab === 'current' ? 'active fw-semibold' : '' ?>"
           href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'tab' => 'current']))) ?>">
            <i class="fa-light fa-users-viewfinder me-1"></i> Part 1 · Current Candidates
            <span class="badge bg-primary ms-1"><?= count($currentExamRows) ?></span>
        </a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link <?= $activeTab === 'reappear' ? 'active fw-semibold' : '' ?>"
           href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'tab' => 'reappear']))) ?>">
            <i class="fa-light fa-rotate-right me-1"></i> Part 2 · Reappear &amp; Attempt History
            <span class="badge bg-warning text-dark ms-1"><?= count($reappearCandidates) ?></span>
        </a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link <?= $activeTab === 'admit' ? 'active fw-semibold' : '' ?>"
           href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'tab' => 'admit']))) ?>">
            <i class="fa-light fa-id-card me-1"></i> Part 3 · Admit Card Generation
            <span class="badge bg-success ms-1"><?= count($originalAppearedRows) ?></span>
        </a>
    </li>
</ul>

<?php if ($appPreview !== null && in_array($activeTab, ['current', 'reappear'], true)): ?>
<div class="card card-nielit mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Excel Application Number Import Preview</span>
        <span class="small">
            Total: <?= (int) $appPreview['total'] ?> |
            Valid: <strong class="text-info"><?= (int) $appPreview['valid_count'] ?></strong> |
            Errors/Skipped: <strong class="text-warning"><?= (int) $appPreview['error_count'] ?></strong>
        </span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Row</th>
                    <th>Exam ID</th>
                    <th>Reg No</th>
                    <th>Candidate</th>
                    <th>Exam Status</th>
                    <th>Application No</th>
                    <th>Validation</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($appPreview['rows'] as $pr): ?>
                    <tr class="<?= $pr['status'] === 'OK' ? 'table-success' : 'table-danger' ?>">
                        <td><?= (int) $pr['row_num'] ?></td>
                        <td class="mono small"><?= e($pr['exam_id']) ?></td>
                        <td class="mono small"><?= e($pr['reg_no']) ?></td>
                        <td><?= e($pr['full_name']) ?></td>
                        <td class="small"><?= e($pr['exam_status']) ?></td>
                        <td class="mono fw-semibold"><?= e($pr['application_number']) ?></td>
                        <td>
                            <?php if ($pr['status'] === 'OK'): ?>
                                <span class="badge bg-success">READY</span>
                            <?php else: ?>
                                <span class="badge bg-danger">SKIP / ERROR</span>
                                <span class="small text-danger"><?= e(implode('; ', $pr['issues'])) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($appPreview['valid_count'] > 0): ?>
    <div class="card-footer d-flex justify-content-end">
        <form method="post" class="m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="commit_app_xlsx">
            <input type="hidden" name="batch_code" value="<?= e($batchCode) ?>">
            <input type="hidden" name="tab" value="<?= e($activeTab) ?>">
            <button type="submit" class="btn btn-success btn-sm">
                Confirm &amp; Import <?= (int) $appPreview['valid_count'] ?> Application Number(s)
            </button>
        </form>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($activeTab === 'current'): ?>
    <div class="row g-3 mb-4">
        <div class="col-lg-5">
            <div class="card card-nielit h-100">
                <div class="card-header">1A · Auto-Generate Batch Exam IDs (No Selection Required)</div>
                <div class="card-body d-flex flex-column justify-content-between gap-2">
                    <?php if ($batchCode !== ''): ?>
                        <div class="small text-muted">
                            Biometric-verified 1st-attempt students awaiting Exam ID in batch <strong class="mono"><?= e($batchCode) ?></strong>:
                            <span class="badge bg-info text-dark"><?= (int) $eligibleCount ?></span>
                        </div>
                        <form method="post" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="generate_batch_eids">
                            <input type="hidden" name="batch_code" value="<?= e($batchCode) ?>">
                            <input type="hidden" name="tab" value="current">
                            <button type="submit" class="btn btn-navy btn-sm w-100" <?= $eligibleCount === 0 ? 'disabled' : '' ?>>
                                <i class="fa-light fa-bolt me-1"></i> Generate Exam IDs for All Verified Candidates (<?= (int) $eligibleCount ?>)
                            </button>
                        </form>
                    <?php else: ?>
                        <div class="small text-muted">Select a batch in the top-right dropdown to auto-generate Exam IDs for all biometric-verified candidates.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card card-nielit h-100">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>1B · Export Candidate List &amp; Import Application Numbers (.xlsx)</span>
                    <?php if ($batchCode !== ''): ?>
                        <a href="?batch_code=<?= urlencode($batchCode) ?>&export=candidate_sheet" class="btn btn-sm btn-light">
                            <i class="fa-light fa-file-excel me-1"></i> Export Verified Candidate List (.xlsx)
                        </a>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if ($appImportLocked): ?>
                        <div class="alert alert-success py-2 small mb-2">
                            All verified candidates in batch <strong class="mono"><?= e($batchCode) ?></strong> already have Application Numbers imported.
                        </div>
                    <?php endif; ?>
                    <form method="post" enctype="multipart/form-data" class="row g-2 align-items-center">
                        <?= csrf_field() ?>
                        <input type="hidden" name="batch_code" value="<?= e($batchCode) ?>">
                        <input type="hidden" name="tab" value="current">
                        <div class="col-sm-6">
                            <input type="file" name="app_file" accept=".xlsx" class="form-control form-control-sm" <?= $appImportLocked ? 'disabled' : 'required' ?>>
                        </div>
                        <div class="col-sm-3">
                            <button type="submit" name="action" value="preview_app_xlsx" class="btn btn-outline-primary btn-sm w-100" <?= $appImportLocked ? 'disabled' : '' ?>>Preview Excel</button>
                        </div>
                        <div class="col-sm-3">
                            <button type="submit" name="action" value="import_app_xlsx" class="btn btn-teal btn-sm w-100" <?= $appImportLocked ? 'disabled' : '' ?>>Import Excel</button>
                        </div>
                        <div class="col-12 small text-muted">
                            Verify/reject absent candidates below, export the Excel sheet, fill <code>application_number</code> (no roll number), and upload here to populate the Original Appeared List.
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-nielit mb-4">
        <div class="card-header">Current Batch Candidates — Pre-Export Verification &amp; Application Status (<?= count($currentExamRows) ?>)</div>
        <div class="table-responsive">
            <table class="table table-hover table-sm align-middle mb-0 table-nielit">
                <thead>
                    <tr>
                        <th>Exam ID</th>
                        <th>Reg No</th>
                        <th>Candidate Name</th>
                        <th>Course</th>
                        <th>Verify Status (Pre-Export)</th>
                        <th>NIELIT Exam Application No</th>
                        <th>Result</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($currentExamRows === []): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No current-attempt candidates generated yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($currentExamRows as $ex): ?>
                            <?php
                            $stBadge = match ($ex['exam_status']) {
                                'VERIFIED' => 'success',
                                'REJECTED' => 'danger',
                                default => 'warning text-dark',
                            };
                            $hasRealAppNo = !empty($ex['application_number']) && !str_starts_with((string) $ex['application_number'], 'PENDING-');
                            ?>
                            <tr>
                                <td class="mono fw-semibold text-primary"><?= e($ex['exam_id']) ?></td>
                                <td class="mono"><?= e($ex['reg_no']) ?></td>
                                <td>
                                    <?= e($ex['full_name']) ?>
                                    <?php if (!empty($ex['father_name'])): ?>
                                        <div class="small text-muted">C/O <?= e($ex['father_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?= e($ex['course_name'] ?? '') ?></td>
                                <td>
                                    <?php if ($ex['result_id'] === null): ?>
                                        <form method="post" class="d-flex gap-1 align-items-center m-0">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="update_exam_status">
                                            <input type="hidden" name="batch_code" value="<?= e($ex['batch_code']) ?>">
                                            <input type="hidden" name="tab" value="current">
                                            <input type="hidden" name="exam_id" value="<?= e($ex['exam_id']) ?>">
                                            <select name="exam_status" class="form-select form-select-sm" style="width:120px" onchange="this.form.submit()">
                                                <?php foreach (ExamService::EXAM_STATUSES as $st): ?>
                                                    <option value="<?= $st ?>" <?= $ex['exam_status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </form>
                                    <?php else: ?>
                                        <span class="badge bg-<?= $stBadge ?>"><?= e($ex['exam_status']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($hasRealAppNo): ?>
                                        <span class="mono fw-semibold text-success"><?= e($ex['application_number']) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border">Pending Excel Import</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($ex['result_status'] === null): ?>
                                        <span class="badge bg-<?= $stBadge ?>"><?= e($ex['exam_status']) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-<?= $ex['result_status'] === 'PASS' ? 'success' : 'danger' ?>">
                                            <?= e($ex['result_status']) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card card-nielit">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>Original List of Candidates to Appear (<?= count($originalAppearedRows) ?>)</span>
            <?php if ($originalAppearedRows !== []): ?>
                <div class="d-flex flex-wrap gap-2">
                    <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'export' => 'final_xlsx']))) ?>" class="btn btn-sm btn-light">
                        <i class="fa-light fa-file-excel me-1"></i> Export Final Data .xlsx (Without Admit Card No)
                    </a>
                    <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'export' => 'final_pdf']))) ?>" class="btn btn-sm btn-danger">
                        <i class="fa-light fa-file-pdf me-1"></i> Export Final Data PDF (Without Admit Card No)
                    </a>
                </div>
            <?php endif; ?>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-sm align-middle mb-0 table-nielit">
                <thead>
                    <tr>
                        <th>Exam ID</th>
                        <th>Reg No</th>
                        <th>Candidate Name</th>
                        <th>Application Number</th>
                        <th>Admit Card No</th>
                        <th>Roll Number</th>
                        <th>Attempt</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($originalAppearedRows === []): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No verified candidates with imported Application Numbers yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($originalAppearedRows as $oa): ?>
                            <tr>
                                <td class="mono fw-semibold text-primary"><?= e($oa['exam_id']) ?></td>
                                <td class="mono"><?= e($oa['reg_no']) ?></td>
                                <td><?= e($oa['full_name']) ?></td>
                                <td class="mono fw-semibold"><?= e($oa['application_number']) ?></td>
                                <td class="mono"><?= e($oa['admit_card_no'] ?: '-') ?></td>
                                <td class="mono"><?= e($oa['roll_number'] ?: '-') ?></td>
                                <td class="text-center"><span class="badge bg-info text-dark">#<?= (int) $oa['attempt_no'] ?></span></td>
                                <td><span class="badge bg-success">READY TO APPEAR</span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($activeTab === 'reappear'): ?>
    <div class="row g-3 mb-3">
        <div class="col-md-3 col-6">
            <div class="kpi-tile py-2 px-3">
                <div class="kpi-value fs-4" style="color:#0A7EA4"><?= (int) $appearanceStats['registered'] ?></div>
                <div class="kpi-label">Registered<?= $batchCode !== '' ? ' (Batch)' : '' ?></div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="kpi-tile amber py-2 px-3">
                <div class="kpi-value fs-4" style="color:#D4860A"><?= (int) $appearanceStats['appeared_candidates'] ?></div>
                <div class="kpi-label">Candidates Appeared</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="kpi-tile green py-2 px-3">
                <div class="kpi-value fs-4" style="color:#1A7A4A"><?= (int) $appearanceStats['passed'] ?></div>
                <div class="kpi-label">Passed Candidates</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="kpi-tile red py-2 px-3">
                <div class="kpi-value fs-4" style="color:#B52A2A"><?= count($reappearCandidates) ?></div>
                <div class="kpi-label">Eligible for Reappear</div>
            </div>
        </div>
    </div>

    <?php if ($candidateDetail !== null): ?>
        <?php $stu = $candidateDetail['student']; ?>
        <div class="card card-nielit mb-4 border-primary">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>
                    <i class="fa-light fa-user-clock me-1"></i>
                    Candidate Attempt &amp; Result Details — <span class="mono"><?= e($stu['reg_no']) ?></span> (<?= e($stu['full_name']) ?>)
                </span>
                <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'tab' => 'reappear']))) ?>" class="btn btn-sm btn-light">Close Details</a>
            </div>
            <div class="card-body">
                <div class="row g-2 small mb-3 bg-light p-2 rounded border">
                    <div class="col-md-3"><strong>NIELIT Regn No:</strong> <span class="mono"><?= e($stu['nielit_reg_no'] ?: '-') ?></span></div>
                    <div class="col-md-3"><strong>Batch:</strong> <span class="mono"><?= e($stu['batch_code']) ?></span></div>
                    <div class="col-md-3"><strong>Course:</strong> <?= e($stu['course_name'] ?? '') ?></div>
                    <div class="col-md-3"><strong>Total Attempts:</strong> <span class="badge bg-navy"><?= (int) $candidateDetail['total_attempts'] ?></span></div>
                    <div class="col-md-3"><strong>Father / Mother:</strong> <?= e(($stu['father_name'] ?: '-') . ' / ' . ($stu['mother_name'] ?: '-')) ?></div>
                    <div class="col-md-3"><strong>Mobile / Email:</strong> <?= e(($stu['mobile'] ?: '-') . ($stu['email'] ? ' · ' . $stu['email'] : '')) ?></div>
                    <div class="col-md-3"><strong>Mobilizer:</strong> <?= e($stu['mobilizer_name'] ?? '') ?></div>
                    <div class="col-md-3"><strong>District:</strong> <?= e($stu['district_name'] ?: ($stu['batch_district'] ?? '-')) ?></div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Attempt #</th>
                                <th>Exam ID</th>
                                <th>Application No</th>
                                <th>Admit Card No</th>
                                <th>Exam Status</th>
                                <th>Applied On</th>
                                <th>Result Status</th>
                                <th>Fee By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($candidateDetail['attempts'] as $att): ?>
                                <tr>
                                    <td class="text-center"><span class="badge bg-info text-dark">Attempt #<?= (int) $att['attempt_no'] ?></span></td>
                                    <td class="mono small"><?= e($att['exam_id']) ?></td>
                                    <td class="mono small"><?= e($att['application_number']) ?></td>
                                    <td class="mono small"><?= e($att['admit_card_no'] ?: '-') ?></td>
                                    <td><span class="badge bg-<?= $att['exam_status'] === 'VERIFIED' ? 'success' : 'secondary' ?>"><?= e($att['exam_status']) ?></span></td>
                                    <td class="small text-muted"><?= e($att['exam_applied_at']) ?></td>
                                    <td>
                                        <?php if (!empty($att['result_status'])): ?>
                                            <span class="badge bg-<?= $att['result_status'] === 'PASS' ? 'success' : 'danger' ?>"><?= e($att['result_status']) ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">Awaiting Result</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small"><?= e($att['fee_paid_by'] ?? '-') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card card-nielit mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>2A · Reappear Candidates (FAIL / ABSENT on Latest Attempt — <?= count($reappearCandidates) ?>)</span>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($reappearCandidates !== []): ?>
                    <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'export' => 'reappear_eligible_xlsx']))) ?>" class="btn btn-sm btn-light">
                        <i class="fa-light fa-file-excel me-1"></i> Export Eligible .xlsx
                    </a>
                    <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'export' => 'reappear_eligible_pdf']))) ?>" class="btn btn-sm btn-danger">
                        <i class="fa-light fa-file-pdf me-1"></i> Export Eligible PDF
                    </a>
                    <form method="post" id="bulkReappearForm" class="m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="reappear_bulk">
                        <input type="hidden" name="batch_code" value="<?= e($batchCode) ?>">
                        <input type="hidden" name="tab" value="reappear">
                        <button type="submit" class="btn btn-sm btn-warning text-dark fw-semibold">
                            <i class="fa-light fa-rotate-right me-1"></i> Reappear Selected Checkboxes
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-sm align-middle mb-0 table-nielit">
                <thead>
                    <tr>
                        <th style="width:36px" class="text-center"><input type="checkbox" id="reappearSelectAll" class="form-check-input"></th>
                        <th>Reg No / NIELIT Regn</th>
                        <th>Candidate Name</th>
                        <th>Last Appear (Exam ID &amp; App No)</th>
                        <th>Attempts &amp; Details</th>
                        <th>Last Result</th>
                        <th>Individual Reappear Selection</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($reappearCandidates === []): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No FAIL/ABSENT candidates awaiting reappear<?= $batchCode !== '' ? ' for batch ' . e($batchCode) : '' ?>.</td></tr>
                    <?php else: ?>
                        <?php foreach ($reappearCandidates as $idx => $rc): ?>
                            <tr>
                                <td class="text-center">
                                    <input type="checkbox" class="form-check-input reappear-check" form="bulkReappearForm" name="reappear_reg_nos[]" value="<?= e($rc['reg_no']) ?>">
                                </td>
                                <td>
                                    <div class="mono fw-semibold"><?= e($rc['reg_no']) ?></div>
                                    <?php if (!empty($rc['nielit_reg_no'])): ?>
                                        <div class="small text-muted mono"><?= e($rc['nielit_reg_no']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= e($rc['full_name']) ?>
                                    <div class="small text-muted"><?= e($rc['course_name'] ?? '') ?></div>
                                </td>
                                <td class="small">
                                    <div class="mono text-primary"><?= e($rc['prev_exam_id']) ?></div>
                                    <div class="mono"><?= e($rc['prev_application_number']) ?></div>
                                    <div class="text-muted">Admit: <?= e($rc['prev_admit_card_no'] ?: '-') ?> · <?= e(substr((string) ($rc['last_exam_applied_at'] ?? ''), 0, 10)) ?></div>
                                </td>
                                <td class="text-center">
                                    <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'tab' => 'reappear', 'detail_reg_no' => $rc['reg_no']]))) ?>"
                                       class="btn btn-outline-primary btn-sm text-nowrap">
                                        <i class="fa-light fa-eye me-1"></i> Attempts: <?= (int) $rc['total_attempts'] ?> (View)
                                    </a>
                                </td>
                                <td>
                                    <span class="badge bg-danger"><?= e($rc['last_result_status']) ?></span>
                                </td>
                                <td>
                                    <div class="d-flex gap-1 align-items-center">
                                        <input type="text" name="new_application_number" form="reappearRowForm_<?= (int) $idx ?>" class="form-control form-control-sm mono" style="width:155px" placeholder="New App No (Optional)">
                                        <button type="submit" form="reappearRowForm_<?= (int) $idx ?>" class="btn btn-navy btn-sm text-nowrap">Reappear</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php foreach ($reappearCandidates as $idx => $rc): ?>
            <form method="post" id="reappearRowForm_<?= (int) $idx ?>" class="d-none">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reappear_add">
                <input type="hidden" name="batch_code" value="<?= e($rc['batch_code']) ?>">
                <input type="hidden" name="tab" value="reappear">
                <input type="hidden" name="reg_no" value="<?= e($rc['reg_no']) ?>">
            </form>
        <?php endforeach; ?>
    </div>

    <div class="card card-nielit mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>2B · Active Reappear Queue (Attempt #2+ — <?= count($activeReappearRows) ?>)</span>
            <?php if ($activeReappearRows !== []): ?>
                <div class="d-flex flex-wrap gap-2">
                    <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'export' => 'reappear_xlsx']))) ?>" class="btn btn-sm btn-light">
                        <i class="fa-light fa-file-excel me-1"></i> Export Reappear List .xlsx
                    </a>
                    <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'export' => 'reappear_pdf']))) ?>" class="btn btn-sm btn-danger">
                        <i class="fa-light fa-file-pdf me-1"></i> Export Reappear List PDF
                    </a>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($activeReappearRows !== []): ?>
            <div class="card-body border-bottom py-2 bg-light">
                <form method="post" enctype="multipart/form-data" class="row g-2 align-items-center">
                    <?= csrf_field() ?>
                    <input type="hidden" name="batch_code" value="<?= e($batchCode) ?>">
                    <input type="hidden" name="tab" value="reappear">
                    <div class="col-md-5 small text-muted">
                        Export <strong>Reappear List .xlsx</strong>, fill new <code>application_number</code> for Attempt #2+, and import here (or enter inline below) before uploading Reappear Results.
                    </div>
                    <div class="col-md-3">
                        <input type="file" name="app_file" accept=".xlsx" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" name="action" value="preview_app_xlsx" class="btn btn-outline-primary btn-sm w-100">Preview Excel</button>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" name="action" value="import_app_xlsx" class="btn btn-teal btn-sm w-100">Import App Nos</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="table table-hover table-sm align-middle mb-0 table-nielit">
                <thead>
                    <tr>
                        <th>Exam ID</th>
                        <th>Reg No</th>
                        <th>NIELIT Regn</th>
                        <th>Candidate Name</th>
                        <th>Attempt</th>
                        <th>NIELIT Exam Application No</th>
                        <th>Status / Result</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($activeReappearRows === []): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No active reappear queue records yet. Select FAIL/ABSENT candidates in 2A above to schedule reappear.</td></tr>
                    <?php else: ?>
                        <?php foreach ($activeReappearRows as $ar): ?>
                            <?php $isPendingApp = empty($ar['application_number']) || str_starts_with((string) $ar['application_number'], 'PENDING-'); ?>
                            <tr>
                                <td class="mono fw-semibold text-primary"><?= e($ar['exam_id']) ?></td>
                                <td class="mono"><?= e($ar['reg_no']) ?></td>
                                <td class="mono small"><?= e($ar['nielit_reg_no'] ?: '-') ?></td>
                                <td><?= e($ar['full_name']) ?></td>
                                <td class="text-center"><span class="badge bg-info text-dark">#<?= (int) $ar['attempt_no'] ?></span></td>
                                <td>
                                    <?php if ($isPendingApp): ?>
                                        <form method="post" class="d-flex gap-1 align-items-center m-0">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="reappear_update_app">
                                            <input type="hidden" name="batch_code" value="<?= e($ar['batch_code']) ?>">
                                            <input type="hidden" name="tab" value="reappear">
                                            <input type="hidden" name="exam_id" value="<?= e($ar['exam_id']) ?>">
                                            <input type="text" name="application_number" class="form-control form-control-sm mono" style="width:155px" placeholder="Enter App No..." required>
                                            <button type="submit" class="btn btn-teal btn-sm">Save</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="mono fw-semibold text-success"><?= e($ar['application_number']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($ar['result_status'])): ?>
                                        <span class="badge bg-<?= $ar['result_status'] === 'PASS' ? 'success' : 'danger' ?>"><?= e($ar['result_status']) ?></span>
                                    <?php elseif ($isPendingApp): ?>
                                        <span class="badge bg-secondary">Needs App No</span>
                                    <?php else: ?>
                                        <a href="<?= e(app_url('web/admin/result_import.php?batch_code=' . urlencode($ar['batch_code']) . '#reappear-entry')) ?>" class="badge bg-warning text-dark text-decoration-none">
                                            Awaiting Result → Add
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'tab' => 'reappear', 'detail_reg_no' => $ar['reg_no']]))) ?>"
                                       class="btn btn-outline-primary btn-sm">View Attempts</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card card-nielit">
        <div class="card-header">2C · Previous Appearance &amp; Admit Card Trace History (<code>examination_history</code> — <?= count($examHistory) ?>)</div>
        <div class="table-responsive">
            <table class="table table-hover table-sm align-middle mb-0 table-nielit">
                <thead>
                    <tr>
                        <th>Reg No</th>
                        <th>Candidate Name</th>
                        <th>Attempt #</th>
                        <th>Exam ID</th>
                        <th>Application No</th>
                        <th>Admit Card No</th>
                        <th>Result Status</th>
                        <th>Note / Updated</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($examHistory === []): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No archived attempt history records yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($examHistory as $h): ?>
                            <tr>
                                <td class="mono fw-semibold">
                                    <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'tab' => 'reappear', 'detail_reg_no' => $h['reg_no']]))) ?>" class="text-decoration-none">
                                        <?= e($h['reg_no']) ?>
                                    </a>
                                </td>
                                <td><?= e($h['full_name']) ?></td>
                                <td class="text-center"><span class="badge bg-info text-dark">#<?= (int) $h['attempt_no'] ?></span></td>
                                <td class="mono small"><?= e($h['exam_id']) ?></td>
                                <td class="mono"><?= e($h['application_number']) ?></td>
                                <td class="mono"><?= e($h['admit_card_no'] ?: '-') ?></td>
                                <td>
                                    <?php if (!empty($h['result_status'])): ?>
                                        <span class="badge bg-<?= $h['result_status'] === 'PASS' ? 'success' : 'danger' ?>">
                                            <?= e($h['result_status']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-dark border">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?= e($h['action_note']) ?> · <?= e($h['archived_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <script>
    (function() {
        const allChk = document.getElementById('reappearSelectAll');
        const chks = Array.from(document.querySelectorAll('.reappear-check'));
        if (allChk) {
            allChk.addEventListener('change', () => chks.forEach((c) => { c.checked = allChk.checked; }));
        }
    })();
    </script>

<?php else: ?>
    <div class="card card-nielit mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>3A · Import Admit Card Numbers (.xlsx)</span>
            <?php if ($batchCode !== ''): ?>
                <a href="?batch_code=<?= urlencode($batchCode) ?>&export=admit_template" class="btn btn-sm btn-light">
                    <i class="fa-light fa-file-excel me-1"></i> Export Admit Card Template (.xlsx)
                </a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <?php if ($admitImportLocked): ?>
                <div class="alert alert-success py-2 small mb-2">
                    All appeared candidates in batch <strong class="mono"><?= e($batchCode) ?></strong> already have Admit Card Numbers imported.
                </div>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" class="row g-2 align-items-center">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="import_admit_xlsx">
                <input type="hidden" name="batch_code" value="<?= e($batchCode) ?>">
                <input type="hidden" name="tab" value="admit">
                <div class="col-md-6">
                    <input type="file" name="admit_file" accept=".xlsx" class="form-control form-control-sm" <?= $admitImportLocked ? 'disabled' : 'required' ?>>
                </div>
                <div class="col-md-6">
                    <button type="submit" class="btn btn-teal btn-sm" <?= $admitImportLocked ? 'disabled' : '' ?>>Import Admit Card Numbers &amp; Sync History</button>
                    <span class="small text-muted ms-2">Updates <code>examination.admit_card_no</code> and <code>examination_history</code>.</span>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-nielit">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>3B · Admit Card Register &amp; Printable Admit Cards (<?= count($allExamRows) ?>)</span>
            <?php if ($allExamRows !== []): ?>
                <div class="d-flex gap-2">
                    <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'export' => 'xlsx']))) ?>" class="btn btn-sm btn-light">Appeared List .xlsx</a>
                    <a href="?<?= e(http_build_query(array_filter(['batch_code' => $batchCode, 'export' => 'pdf']))) ?>" class="btn btn-sm btn-danger">Appeared List PDF</a>
                </div>
            <?php endif; ?>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-sm align-middle mb-0 table-nielit">
                <thead>
                    <tr>
                        <th>Exam ID</th>
                        <th>Reg No</th>
                        <th>Candidate Name</th>
                        <th>Application No</th>
                        <th>Attempt</th>
                        <th>Admit Card No</th>
                        <th>Roll Number</th>
                        <th>Admit Card PDF</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($allExamRows === []): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No examination records found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($allExamRows as $ex): ?>
                            <tr>
                                <td class="mono fw-semibold text-primary"><?= e($ex['exam_id']) ?></td>
                                <td class="mono"><?= e($ex['reg_no']) ?></td>
                                <td><?= e($ex['full_name']) ?></td>
                                <td class="mono"><?= e($ex['application_number']) ?></td>
                                <td class="text-center"><span class="badge bg-info text-dark">#<?= (int) $ex['attempt_no'] ?></span></td>
                                <td class="mono fw-semibold"><?= e($ex['admit_card_no'] ?: 'Pending Import') ?></td>
                                <td class="mono"><?= e($ex['roll_number'] ?: '-') ?></td>
                                <td>
                                    <?php if (!empty($ex['admit_card_no'])): ?>
                                        <a href="?admit_card=<?= urlencode($ex['exam_id']) ?>" class="btn btn-outline-danger btn-sm">
                                            <i class="fa-light fa-file-pdf me-1"></i> Admit Card PDF
                                        </a>
                                    <?php else: ?>
                                        <span class="small text-muted">Import admit card no first</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
