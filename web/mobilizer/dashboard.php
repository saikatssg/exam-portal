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

$dashFilter = ReportService::resolveDashboardFilter($_GET);
$dashLookups = ['batches' => [], 'courses' => []];
$breakdownRows = [];

$schemaError = null;
try {
    $dashLookups = ReportService::getDashboardLookups();
    $kpis = ReportService::getDashboardKpis($dashFilter);
    $breakdownRows = ReportService::getDashboardBreakdown($dashFilter);
    $charts = ReportService::getChartDatasets();
} catch (PDOException $e) {
    if ($e->getCode() !== '42S02') {
        throw $e;
    }
    $schemaError = $e->getMessage();
    $kpis = [
        'month' => $dashFilter['month'],
        'period_label' => $dashFilter['label'],
        'registered' => 0,
        'exam_appeared' => 0,
        'passed' => 0,
        'failed' => 0,
        'absent' => 0,
        'reappear' => 0,
        'reappear_attempts' => 0,
        'reappear_pending' => 0,
        'hq_claim' => null,
        'mobilizer_payout' => 0.0,
    ];
    $charts = ['districts' => [], 'mobilizers' => [], 'mobilizer_monthly' => []];
}
?>

<?php if ($schemaError !== null): ?>
<div class="alert alert-warning">
    <strong>Database setup pending:</strong> Operational tables (<code>batchcode_master</code>) are not yet created in <code>exam_portal</code>. Ask NIELIT Admin to import <code>db/schema_extended.sql</code>.
</div>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">Mobilizer Dashboard</h3>
        <div class="text-muted small">
            <?= e((string) ($kpis['period_label'] ?? $dashFilter['label'])) ?> ·
            Mobilizer Code <span class="mono fw-bold"><?= e(current_mobcode()) ?></span> (<?= e($user['orgname']) ?>)
        </div>
    </div>
</div>

<?php
$isAdminDash = false;
require __DIR__ . '/../partials/dashboard_analytics.php';
?>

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
