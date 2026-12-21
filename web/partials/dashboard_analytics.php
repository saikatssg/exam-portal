<?php
declare(strict_types=1);

$periodVal = (string) ($dashFilter['period'] ?? 'month');
$isAdminView = !empty($isAdminDash);
$fyCur = (int) ($dashFilter['fy'] ?? ((int) date('n') >= 4 ? (int) date('Y') : ((int) date('Y') - 1)));
$fyOptions = range(min(2024, $fyCur - 1), max((int) date('Y') + 2, $fyCur + 1));
?>
<div class="card card-nielit mb-4">
    <div class="card-body py-3">
        <form method="get" class="row g-2 align-items-end" id="dashFilterForm">
            <div class="col-sm-6 col-md-2">
                <label class="form-label form-label-sm fw-semibold mb-1">Period</label>
                <select name="period" id="dashPeriodSelect" class="form-select form-select-sm">
                    <option value="month" <?= $periodVal === 'month' ? 'selected' : '' ?>>Monthly</option>
                    <option value="quarter" <?= $periodVal === 'quarter' ? 'selected' : '' ?>>Quarterly</option>
                    <option value="half_year" <?= $periodVal === 'half_year' ? 'selected' : '' ?>>Half-Yearly</option>
                    <option value="fy" <?= $periodVal === 'fy' ? 'selected' : '' ?>>Financial Year</option>
                    <option value="all" <?= $periodVal === 'all' ? 'selected' : '' ?>>All Time</option>
                </select>
            </div>

            <div class="col-sm-6 col-md-2" id="dashMonthWrap" style="<?= $periodVal === 'month' ? '' : 'display:none' ?>">
                <label class="form-label form-label-sm fw-semibold mb-1">Month</label>
                <input type="month" name="month" class="form-control form-control-sm" value="<?= e((string) ($dashFilter['month'] ?? date('Y-m'))) ?>">
            </div>

            <div class="col-sm-6 col-md-2" id="dashFyWrap" style="<?= in_array($periodVal, ['quarter', 'half_year', 'fy'], true) ? '' : 'display:none' ?>">
                <label class="form-label form-label-sm fw-semibold mb-1">Financial Year</label>
                <select name="fy" class="form-select form-select-sm">
                    <?php foreach ($fyOptions as $yr): ?>
                        <option value="<?= e((string) $yr) ?>" <?= $fyCur === $yr ? 'selected' : '' ?>>
                            FY <?= e((string) $yr) ?>–<?= e(str_pad((string) (($yr + 1) % 100), 2, '0', STR_PAD_LEFT)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-sm-6 col-md-2" id="dashQuarterWrap" style="<?= $periodVal === 'quarter' ? '' : 'display:none' ?>">
                <label class="form-label form-label-sm fw-semibold mb-1">Quarter</label>
                <select name="quarter" class="form-select form-select-sm">
                    <option value="Q1" <?= ($dashFilter['quarter'] ?? '') === 'Q1' ? 'selected' : '' ?>>Q1 (Apr–Jun)</option>
                    <option value="Q2" <?= ($dashFilter['quarter'] ?? '') === 'Q2' ? 'selected' : '' ?>>Q2 (Jul–Sep)</option>
                    <option value="Q3" <?= ($dashFilter['quarter'] ?? '') === 'Q3' ? 'selected' : '' ?>>Q3 (Oct–Dec)</option>
                    <option value="Q4" <?= ($dashFilter['quarter'] ?? '') === 'Q4' ? 'selected' : '' ?>>Q4 (Jan–Mar)</option>
                </select>
            </div>

            <div class="col-sm-6 col-md-2" id="dashHalfWrap" style="<?= $periodVal === 'half_year' ? '' : 'display:none' ?>">
                <label class="form-label form-label-sm fw-semibold mb-1">Half-Year</label>
                <select name="half" class="form-select form-select-sm">
                    <option value="H1" <?= ($dashFilter['half'] ?? '') === 'H1' ? 'selected' : '' ?>>H1 (Apr–Sep)</option>
                    <option value="H2" <?= ($dashFilter['half'] ?? '') === 'H2' ? 'selected' : '' ?>>H2 (Oct–Mar)</option>
                </select>
            </div>

            <div class="col-sm-6 col-md-3">
                <label class="form-label form-label-sm fw-semibold mb-1">Batch Code</label>
                <select name="batch_code" class="form-select form-select-sm">
                    <option value="">All Batches</option>
                    <?php foreach ($dashLookups['batches'] ?? [] as $b): ?>
                        <option value="<?= e($b['batch_code']) ?>" <?= ($dashFilter['batch_code'] ?? '') === $b['batch_code'] ? 'selected' : '' ?>>
                            <?= e($b['batch_code']) ?> (<?= e($b['course_code']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-sm-6 col-md-3">
                <label class="form-label form-label-sm fw-semibold mb-1">Course Code</label>
                <select name="course_code" class="form-select form-select-sm">
                    <option value="">All Courses</option>
                    <?php foreach ($dashLookups['courses'] ?? [] as $c): ?>
                        <option value="<?= e($c['course_code']) ?>" <?= ($dashFilter['course_code'] ?? '') === $c['course_code'] ? 'selected' : '' ?>>
                            <?= e($c['course_code']) ?> — <?= e((string) ($c['course_name'] ?? '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-md-auto d-flex gap-2 ms-md-auto">
                <button type="submit" class="btn btn-sm btn-teal">Apply Filter</button>
                <a href="?period=all" class="btn btn-sm btn-outline-secondary text-nowrap">All Time</a>
                <a href="?period=month" class="btn btn-sm btn-outline-secondary text-nowrap">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="kpi-tile">
            <div class="kpi-value" style="color:#0A7EA4"><?= e((string) ($kpis['registered'] ?? 0)) ?></div>
            <div class="kpi-label">Registered</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="kpi-tile amber">
            <div class="kpi-value" style="color:#D4860A"><?= e((string) ($kpis['exam_appeared'] ?? 0)) ?></div>
            <div class="kpi-label">Appeared</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="kpi-tile green">
            <div class="kpi-value" style="color:#1A7A4A"><?= e((string) ($kpis['passed'] ?? 0)) ?></div>
            <div class="kpi-label">Passed</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="kpi-tile red">
            <div class="kpi-value" style="color:#B52A2A"><?= e((string) ($kpis['failed'] ?? 0)) ?></div>
            <div class="kpi-label">Failed</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="kpi-tile red">
            <div class="kpi-value" style="color:#6c757d"><?= e((string) ($kpis['absent'] ?? 0)) ?></div>
            <div class="kpi-label">Absent</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="kpi-tile amber">
            <div class="kpi-value" style="color:#B45309"><?= e((string) ($kpis['reappear'] ?? 0)) ?></div>
            <div class="kpi-label">
                Reappear
                <div class="small text-muted" style="font-size:0.7rem;">
                    Pending: <?= e((string) ($kpis['reappear_pending'] ?? 0)) ?> · Retries: <?= e((string) ($kpis['reappear_attempts'] ?? 0)) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <?php if ($isAdminView): ?>
        <div class="col-md-6">
            <div class="kpi-tile navy">
                <div class="kpi-value" style="color:#0F2340"><?= e(format_inr((float) ($kpis['hq_claim'] ?? 0))) ?></div>
                <div class="kpi-label">NIELIT HQ Claim (Net)</div>
            </div>
        </div>
    <?php endif; ?>
    <div class="<?= $isAdminView ? 'col-md-6' : 'col-12' ?>">
        <div class="kpi-tile">
            <div class="kpi-value" style="color:#0A7EA4"><?= e(format_inr((float) ($kpis['mobilizer_payout'] ?? 0))) ?></div>
            <div class="kpi-label"><?= $isAdminView ? 'Total Mobilizer Payout' : 'Your Net Mobilizer Payout' ?></div>
        </div>
    </div>
</div>

<div class="card card-nielit mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Batch &amp; Course Examination Summary — <?= e((string) ($kpis['period_label'] ?? '')) ?></span>
        <span class="badge bg-light text-dark"><?= count($breakdownRows ?? []) ?> Batch(es)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Batch Code</th>
                    <th>Course</th>
                    <?php if ($isAdminView): ?>
                        <th>Mobilizer</th>
                    <?php endif; ?>
                    <th>Batch Month</th>
                    <th class="text-end">Registered</th>
                    <th class="text-end">Appeared</th>
                    <th class="text-end text-success">Passed</th>
                    <th class="text-end text-danger">Failed</th>
                    <th class="text-end text-secondary">Absent</th>
                    <th class="text-end text-warning-emphasis">Reappear</th>
                    <?php if ($isAdminView): ?>
                        <th class="text-end">Action</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($breakdownRows)): ?>
                    <tr>
                        <td colspan="<?= $isAdminView ? 11 : 9 ?>" class="text-center text-muted py-4">
                            No batch records match the selected period / batch / course filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php
                    $totReg = 0;
                    $totApp = 0;
                    $totPass = 0;
                    $totFail = 0;
                    $totAbs = 0;
                    $totReapp = 0;
                    foreach ($breakdownRows as $row):
                        $rReg = (int) ($row['registered'] ?? 0);
                        $rApp = (int) ($row['appeared'] ?? 0);
                        $rPass = (int) ($row['passed'] ?? 0);
                        $rFail = (int) ($row['failed'] ?? 0);
                        $rAbs = (int) ($row['absent'] ?? 0);
                        $rReappAtt = (int) ($row['reappear_attempts'] ?? 0);
                        $rReappPend = (int) ($row['reappear_pending'] ?? 0);
                        $totReg += $rReg;
                        $totApp += $rApp;
                        $totPass += $rPass;
                        $totFail += $rFail;
                        $totAbs += $rAbs;
                        $totReapp += ($rReappAtt > 0 ? $rReappAtt : $rReappPend);
                    ?>
                        <tr>
                            <td class="mono fw-semibold"><?= e($row['batch_code']) ?></td>
                            <td>
                                <span class="badge bg-light text-dark mono"><?= e($row['course_code']) ?></span>
                                <span class="small"><?= e((string) ($row['course_name'] ?? '')) ?></span>
                            </td>
                            <?php if ($isAdminView): ?>
                                <td class="small"><?= e((string) ($row['mobilizer_name'] ?? '—')) ?></td>
                            <?php endif; ?>
                            <td class="small"><?= e($row['batch_month'] ? date('M Y', strtotime($row['batch_month'])) : '—') ?></td>
                            <td class="text-end fw-semibold"><?= $rReg ?></td>
                            <td class="text-end fw-semibold"><?= $rApp ?></td>
                            <td class="text-end fw-bold text-success"><?= $rPass ?></td>
                            <td class="text-end fw-bold text-danger"><?= $rFail ?></td>
                            <td class="text-end fw-bold text-secondary"><?= $rAbs ?></td>
                            <td class="text-end">
                                <span class="badge bg-warning text-dark">Pending: <?= $rReappPend ?></span>
                                <?php if ($rReappAtt > 0): ?>
                                    <span class="badge bg-info text-dark">Retries: <?= $rReappAtt ?></span>
                                <?php endif; ?>
                            </td>
                            <?php if ($isAdminView): ?>
                                <td class="text-end">
                                    <?php if ($rReappPend > 0 || $rFail > 0 || $rAbs > 0): ?>
                                        <a href="<?= e(app_url('web/admin/exam_admit.php?tab=reappear&batch_code=' . urlencode($row['batch_code']))) ?>"
                                           class="btn btn-xs btn-outline-warning text-dark py-0 px-2 small">
                                            Reappear
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($breakdownRows)): ?>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="<?= $isAdminView ? 4 : 3 ?>">Total</td>
                        <td class="text-end"><?= $totReg ?></td>
                        <td class="text-end"><?= $totApp ?></td>
                        <td class="text-end text-success"><?= $totPass ?></td>
                        <td class="text-end text-danger"><?= $totFail ?></td>
                        <td class="text-end text-secondary"><?= $totAbs ?></td>
                        <td class="text-end"><?= $totReapp ?></td>
                        <?php if ($isAdminView): ?>
                            <td></td>
                        <?php endif; ?>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<script>
(function () {
    const sel = document.getElementById('dashPeriodSelect');
    if (!sel) return;
    function syncPeriodFields() {
        const v = sel.value;
        document.getElementById('dashMonthWrap').style.display = (v === 'month') ? '' : 'none';
        document.getElementById('dashFyWrap').style.display = (v === 'quarter' || v === 'half_year' || v === 'fy') ? '' : 'none';
        document.getElementById('dashQuarterWrap').style.display = (v === 'quarter') ? '' : 'none';
        document.getElementById('dashHalfWrap').style.display = (v === 'half_year') ? '' : 'none';
    }
    sel.addEventListener('change', syncPeriodFields);
    syncPeriodFields();
})();
</script>
