<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/ReportService.php';
require_once __DIR__ . '/../../php/helpers/format.php';

requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'sync_schema') {
    csrf_verify();
    try {
        $pdo = getDbConnection();
        $hasBatchMaster = (bool) $pdo->query("SHOW TABLES LIKE 'batchcode_master'")->fetchColumn();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['centers', 'mobilizer_status', 'users', 'certificates', 'batches'] as $obsoleteTbl) {
            $pdo->exec("DROP TABLE IF EXISTS `{$obsoleteTbl}`");
        }
        if (!$hasBatchMaster) {
            // Only replace pre-refactor operational tables when batchcode_master does not yet exist
            foreach (['payment_items', 'payments', 'result', 'examination', 'students', 'pageaccess', 'pageurl', 'status_master'] as $oldTbl) {
                $pdo->exec("DROP TABLE IF EXISTS `{$oldTbl}`");
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $sqlPath = APP_ROOT . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'schema_extended.sql';
        $rawSql = file_get_contents($sqlPath);
        if ($rawSql === false) {
            throw new RuntimeException('Unable to read db/schema_extended.sql.');
        }

        // Strip SQL single-line comments and split on statement-ending semicolons
        $cleanLines = array_filter(
            preg_split('/\r?\n/', $rawSql) ?: [],
            static fn(string $ln): bool => !str_starts_with(ltrim($ln), '--')
        );
        $cleanSql = implode("\n", $cleanLines);
        $statements = array_filter(
            array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', $cleanSql) ?: []),
            static fn(string $st): bool => $st !== ''
        );

        foreach ($statements as $stmtSql) {
            $pdo->exec($stmtSql);
        }

        flash('success', 'Operational tables (batchcode_master, students, examination, result, payments, pageurl, status_master, pageaccess) synced successfully.');
    } catch (Throwable $e) {
        flash('danger', 'Schema sync failed: ' . $e->getMessage());
    }
    redirect(app_url('web/admin/dashboard.php'));
}

$activeNav = 'dashboard';
$pageTitle = 'Admin Dashboard';
require __DIR__ . '/../partials/layout_top.php';

$selectedMonth = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
    $selectedMonth = date('Y-m');
}

$schemaError = null;
$legacyTables = [];
try {
    $pdoCheck = getDbConnection();
    foreach (['centers', 'mobilizer_status', 'users', 'certificates', 'batches'] as $lt) {
        if ($pdoCheck->query("SHOW TABLES LIKE '{$lt}'")->fetchColumn()) {
            $legacyTables[] = $lt;
        }
    }
    $kpis = ReportService::getDashboardKpis($selectedMonth);
    $charts = ReportService::getChartDatasets();
} catch (PDOException $e) {
    if ($e->getCode() !== '42S02') {
        throw $e;
    }
    $schemaError = $e->getMessage();
    $kpis = ['month' => $selectedMonth, 'registered' => 0, 'exam_appeared' => 0, 'passed' => 0, 'failed' => 0, 'hq_claim' => 0.0, 'mobilizer_payout' => 0.0];
    $charts = ['districts' => [], 'mobilizers' => [], 'mobilizer_monthly' => []];
}
?>

<?php if ($schemaError !== null || $legacyTables !== []): ?>
<div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <?php if ($legacyTables !== []): ?>
            <strong>Unused legacy table(s) detected in <code>exam_portal</code>: <code><?= e(implode(', ', $legacyTables)) ?></code>.</strong>
            These tables are not used (all partners/centers and admins are stored in <code>mobilizer</code>) and should be deleted.
        <?php else: ?>
            <strong>Extended operational tables are not yet synced in <code>exam_portal</code>.</strong>
        <?php endif; ?>
        <div class="small text-muted mt-1">
            Clicking the button removes unused tables and ensures <code>batchcode_master</code>, <code>students</code>, <code>examination</code>, <code>result</code>, <code>payments</code>, <code>pageurl</code>, <code>status_master</code>, and <code>pageaccess</code> are synced (preserving all 7 <code>exam_portal.sql</code> tables).
        </div>
        <?php if ($schemaError !== null): ?>
            <div class="small text-muted mt-1 mono"><?= e($schemaError) ?></div>
        <?php endif; ?>
    </div>
    <form method="post" class="m-0">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="sync_schema">
        <button type="submit" class="btn btn-navy btn-sm fw-semibold text-nowrap">
            Delete Unused Tables &amp; Sync Schema
        </button>
    </form>
</div>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">NIELIT Kolkata — Admin Dashboard</h3>
        <div class="text-muted small">
            Monthly Snapshot (<?= e(date('F Y', strtotime($selectedMonth . '-01'))) ?>) · West Bengal District Operations
        </div>
    </div>
    <form method="get" class="d-flex gap-2 align-items-center">
        <input type="month" name="month" class="form-control form-control-sm" value="<?= e($selectedMonth) ?>">
        <button type="submit" class="btn btn-sm btn-teal">Filter</button>
    </form>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4 col-xl-2">
        <div class="kpi-tile">
            <div class="kpi-value" style="color:#0A7EA4"><?= e((string) $kpis['registered']) ?></div>
            <div class="kpi-label">Students Registered</div>
        </div>
    </div>
    <div class="col-md-4 col-xl-2">
        <div class="kpi-tile amber">
            <div class="kpi-value" style="color:#D4860A"><?= e((string) $kpis['exam_appeared']) ?></div>
            <div class="kpi-label">Exam Appeared (Verified)</div>
        </div>
    </div>
    <div class="col-md-4 col-xl-2">
        <div class="kpi-tile green">
            <div class="kpi-value" style="color:#1A7A4A"><?= e((string) $kpis['passed']) ?></div>
            <div class="kpi-label">Passed This Month</div>
        </div>
    </div>
    <div class="col-md-4 col-xl-2">
        <div class="kpi-tile red">
            <div class="kpi-value" style="color:#B52A2A"><?= e((string) $kpis['failed']) ?></div>
            <div class="kpi-label">Failed / Reappear Pending</div>
        </div>
    </div>
    <div class="col-md-4 col-xl-2">
        <div class="kpi-tile navy">
            <div class="kpi-value" style="color:#0F2340"><?= e(format_inr((float) ($kpis['hq_claim'] ?? 0))) ?></div>
            <div class="kpi-label">NIELIT HQ Claim (Net)</div>
        </div>
    </div>
    <div class="col-md-4 col-xl-2">
        <div class="kpi-tile">
            <div class="kpi-value" style="color:#0A7EA4"><?= e(format_inr((float) $kpis['mobilizer_payout'])) ?></div>
            <div class="kpi-label">Total Mobilizer Payout</div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card card-nielit">
            <div class="card-body d-flex flex-wrap gap-2 align-items-center justify-content-between py-2">
                <span class="small fw-semibold text-muted">Quick Actions:</span>
                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= e(app_url('web/admin/masters.php')) ?>" class="btn btn-sm btn-outline-secondary">Masters Setup</a>
                    <a href="<?= e(app_url('web/admin/batches.php')) ?>" class="btn btn-sm btn-navy">+ Create Batch</a>
                    <a href="<?= e(app_url('web/admin/student_import.php')) ?>" class="btn btn-sm btn-teal">Import Students (.xlsx)</a>
                    <a href="<?= e(app_url('web/admin/biometric_verify.php')) ?>" class="btn btn-sm btn-outline-warning text-dark">Biometric Verify</a>
                    <a href="<?= e(app_url('web/admin/exam_admit.php')) ?>" class="btn btn-sm btn-outline-primary">Exam Admit</a>
                    <a href="<?= e(app_url('web/admin/result_import.php')) ?>" class="btn btn-sm btn-outline-success">Upload Results</a>
                    <a href="<?= e(app_url('web/admin/payments.php')) ?>" class="btn btn-sm btn-outline-danger">Generate Vouchers</a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card card-nielit h-100">
            <div class="card-header">District-wise Comparison (24 WB Districts)</div>
            <div class="card-body">
                <canvas id="districtChart" height="140"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card card-nielit h-100">
            <div class="card-header">Mobilizer Performance Comparison</div>
            <div class="card-body">
                <canvas id="mobilizerLineChart" height="190"></canvas>
            </div>
        </div>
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
