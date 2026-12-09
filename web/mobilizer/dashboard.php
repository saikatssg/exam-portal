<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/ReportService.php';
require_once __DIR__ . '/../../php/helpers/format.php';

$user = requireAuth();
if (($user['role'] ?? '') === 'ADMIN') {
    redirect(app_url('web/admin/dashboard.php'));
}

$activeNav = 'dashboard';
$pageTitle = 'Mobilizer Dashboard';
require __DIR__ . '/../partials/layout_top.php';

$selectedMonth = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
    $selectedMonth = date('Y-m');
}

$schemaError = null;
try {
    $kpis = ReportService::getDashboardKpis($selectedMonth);
    $charts = ReportService::getChartDatasets();
} catch (PDOException $e) {
    if ($e->getCode() !== '42S02') {
        throw $e;
    }
    $schemaError = $e->getMessage();
    $kpis = ['month' => $selectedMonth, 'registered' => 0, 'exam_appeared' => 0, 'passed' => 0, 'failed' => 0, 'hq_claim' => null, 'mobilizer_payout' => 0.0];
    $charts = ['districts' => [], 'mobilizers' => [], 'mobilizer_monthly' => []];
}
?>

<?php if ($schemaError !== null): ?>
<div class="alert alert-warning">
    <strong>Database setup pending:</strong> Operational tables (<code>batchcode_master</code>) are not yet created in <code>exam_portal</code>. Ask NIELIT Admin to import <code>db/schema_extended.sql</code>.
</div>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">Mobilizer Dashboard</h3>
        <div class="text-muted small">
            Monthly Snapshot (<?= e(date('F Y', strtotime($selectedMonth . '-01'))) ?>) ·
            Mobilizer Code <span class="mono fw-bold"><?= e(current_mobcode()) ?></span> (<?= e($user['orgname']) ?>)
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
    <div class="col-md-8 col-xl-4">
        <div class="kpi-tile">
            <div class="kpi-value" style="color:#0A7EA4"><?= e(format_inr((float) $kpis['mobilizer_payout'])) ?></div>
            <div class="kpi-label">Your Net Mobilizer Payout</div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card card-nielit h-100">
            <div class="card-header">Your District-wise Registration vs Pass</div>
            <div class="card-body">
                <canvas id="districtChart" height="140"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card card-nielit h-100">
            <div class="card-header">Your Monthly Performance Trend</div>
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
