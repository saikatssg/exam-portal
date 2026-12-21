<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/MasterService.php';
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

        // Upgrade existing students / result / payment_items schema (drop id & student_id, normalize on reg_no)
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $hasResultSidFk = (bool) $pdo->query(
                "SELECT 1 FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'result'
                   AND CONSTRAINT_NAME = 'fk_result_sid' AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
            )->fetchColumn();
            if ($hasResultSidFk) {
                $pdo->exec('ALTER TABLE `result` DROP FOREIGN KEY `fk_result_sid`');
            }
            if ($pdo->query("SHOW COLUMNS FROM `result` LIKE 'student_id'")->fetchColumn()) {
                $resDropParts = ['DROP COLUMN `student_id`'];
                if ($pdo->query("SHOW INDEX FROM `result` WHERE Key_name = 'fk_result_sid'")->fetchColumn()) {
                    $resDropParts[] = 'DROP INDEX `fk_result_sid`';
                }
                $pdo->exec('ALTER TABLE `result` ' . implode(', ', $resDropParts));
            }
            if ($pdo->query("SHOW COLUMNS FROM `students` LIKE 'id'")->fetchColumn()) {
                $pdo->exec('ALTER TABLE `students` MODIFY `id` INT UNSIGNED NOT NULL');
                $alterParts = [];
                if ($pdo->query("SHOW INDEX FROM `students` WHERE Key_name = 'PRIMARY'")->fetchColumn()) {
                    $alterParts[] = 'DROP PRIMARY KEY';
                }
                $alterParts[] = 'DROP COLUMN `id`';
                $alterParts[] = 'ADD PRIMARY KEY (`reg_no`)';
                if ($pdo->query("SHOW INDEX FROM `students` WHERE Key_name = 'uq_students_reg_no'")->fetchColumn()) {
                    $alterParts[] = 'DROP INDEX `uq_students_reg_no`';
                }
                $pdo->exec('ALTER TABLE `students` ' . implode(', ', $alterParts));
            } elseif (!$pdo->query("SHOW INDEX FROM `students` WHERE Key_name = 'PRIMARY'")->fetchColumn()) {
                $alterParts = ['ADD PRIMARY KEY (`reg_no`)'];
                if ($pdo->query("SHOW INDEX FROM `students` WHERE Key_name = 'uq_students_reg_no'")->fetchColumn()) {
                    $alterParts[] = 'DROP INDEX `uq_students_reg_no`';
                }
                $pdo->exec('ALTER TABLE `students` ' . implode(', ', $alterParts));
            }
            if ($pdo->query("SHOW COLUMNS FROM `students` LIKE 'student_id'")->fetchColumn()) {
                $sidParts = ['DROP COLUMN `student_id`'];
                if ($pdo->query("SHOW INDEX FROM `students` WHERE Key_name = 'uq_students_student_id'")->fetchColumn()) {
                    $sidParts[] = 'DROP INDEX `uq_students_student_id`';
                }
                $pdo->exec('ALTER TABLE `students` ' . implode(', ', $sidParts));
            }
            if (!$pdo->query("SHOW COLUMNS FROM `students` LIKE 'first_name'")->fetchColumn()) {
                $pdo->exec("ALTER TABLE `students` ADD COLUMN `first_name` VARCHAR(60) NOT NULL DEFAULT '' AFTER `nielit_reg_app_no`, ADD COLUMN `last_name` VARCHAR(60) NOT NULL DEFAULT '' AFTER `first_name`");
                if ($pdo->query("SHOW COLUMNS FROM `students` LIKE 'full_name'")->fetchColumn()) {
                    $pdo->exec("UPDATE `students` SET `first_name` = SUBSTRING_INDEX(TRIM(`full_name`), ' ', 1), `last_name` = TRIM(SUBSTRING(TRIM(`full_name`), LENGTH(SUBSTRING_INDEX(TRIM(`full_name`), ' ', 1)) + 1))");
                }
            }
            if ($pdo->query("SHOW COLUMNS FROM `students` LIKE 'full_name'")->fetchColumn()) {
                $pdo->exec('ALTER TABLE `students` DROP COLUMN `full_name`');
            }
            if (!$pdo->query("SHOW COLUMNS FROM `students` LIKE 'father_name'")->fetchColumn()) {
                $pdo->exec("ALTER TABLE `students` ADD COLUMN `father_name` VARCHAR(255) NOT NULL DEFAULT '' AFTER `last_name`");
            }
            if (!$pdo->query("SHOW COLUMNS FROM `students` LIKE 'mother_name'")->fetchColumn()) {
                $pdo->exec("ALTER TABLE `students` ADD COLUMN `mother_name` VARCHAR(100) NOT NULL DEFAULT '' AFTER `father_name`");
            }
            if (!$pdo->query("SHOW COLUMNS FROM `students` LIKE 'email'")->fetchColumn()) {
                $pdo->exec("ALTER TABLE `students` ADD COLUMN `email` VARCHAR(100) NOT NULL DEFAULT '' AFTER `gender`");
            }
            if (!$pdo->query("SHOW COLUMNS FROM `students` LIKE 'district_name'")->fetchColumn()) {
                $pdo->exec('ALTER TABLE `students` ADD COLUMN `district_name` VARCHAR(100) NULL AFTER `address`');
                if ($pdo->query("SHOW COLUMNS FROM `students` LIKE 'dist_code'")->fetchColumn()) {
                    $pdo->exec('UPDATE `students` s LEFT JOIN `district_master` d ON d.`dist_code` = s.`dist_code` SET s.`district_name` = d.`district_name` WHERE s.`district_name` IS NULL');
                }
            }
            if ($pdo->query("SHOW COLUMNS FROM `students` LIKE 'dist_code'")->fetchColumn()) {
                $pdo->exec('ALTER TABLE `students` DROP COLUMN `dist_code`');
            }
            $hasPitemsRegFk = (bool) $pdo->query(
                "SELECT 1 FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_items'
                   AND CONSTRAINT_NAME = 'fk_pitems_reg' AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
            )->fetchColumn();
            if (!$hasPitemsRegFk) {
                $pitemParts = [];
                if (!$pdo->query("SHOW INDEX FROM `payment_items` WHERE Key_name = 'idx_pitems_reg'")->fetchColumn()) {
                    $pitemParts[] = 'ADD KEY `idx_pitems_reg` (`reg_no`)';
                }
                $pitemParts[] = 'ADD CONSTRAINT `fk_pitems_reg` FOREIGN KEY (`reg_no`) REFERENCES `students` (`reg_no`)';
                $pdo->exec('ALTER TABLE `payment_items` ' . implode(', ', $pitemParts));
            }
            if (!$pdo->query("SHOW COLUMNS FROM `examination` LIKE 'admit_card_no'")->fetchColumn()) {
                $pdo->exec('ALTER TABLE `examination` ADD COLUMN `admit_card_no` VARCHAR(50) NULL AFTER `roll_number`');
            }
            if (!$pdo->query("SHOW COLUMNS FROM `examination` LIKE 'exam_status'")->fetchColumn()) {
                $pdo->exec("ALTER TABLE `examination` ADD COLUMN `exam_status` ENUM('PENDING', 'VERIFIED', 'REJECTED') NOT NULL DEFAULT 'VERIFIED' AFTER `attempt_no`");
            }
            foreach (['roll_number', 'paper_score', 'total_marks'] as $dropResCol) {
                if ($pdo->query("SHOW COLUMNS FROM `result` LIKE '{$dropResCol}'")->fetchColumn()) {
                    $pdo->exec("ALTER TABLE `result` DROP COLUMN `{$dropResCol}`");
                }
            }
            if ($pdo->query("SHOW COLUMNS FROM `examination_history` LIKE 'total_marks'")->fetchColumn()) {
                $pdo->exec('ALTER TABLE `examination_history` DROP COLUMN `total_marks`');
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }

        MasterService::removeUnenrolledMobilizers();

        flash('success', 'Operational tables synced and unused records cleaned successfully.');
    } catch (Throwable $e) {
        flash('danger', 'Schema sync failed: ' . $e->getMessage());
    }
    redirect(app_url('web/admin/dashboard.php'));
}

$activeNav = 'dashboard';
$pageTitle = 'Admin Dashboard';
require __DIR__ . '/../partials/layout_top.php';

$dashFilter = ReportService::resolveDashboardFilter($_GET);
$dashLookups = ['batches' => [], 'courses' => []];
$breakdownRows = [];

$schemaError = null;
$legacyTables = [];
$unenrolledMobs = [];
$studentsNeedsMigration = false;
$pitemsMissingRegFk = false;
try {
    $pdoCheck = getDbConnection();
    foreach (['centers', 'mobilizer_status', 'users', 'certificates', 'batches'] as $lt) {
        if ($pdoCheck->query("SHOW TABLES LIKE '{$lt}'")->fetchColumn()) {
            $legacyTables[] = $lt;
        }
    }
    if ($pdoCheck->query("SHOW TABLES LIKE 'students'")->fetchColumn()) {
        $studentsNeedsMigration = (bool) $pdoCheck->query("SHOW COLUMNS FROM `students` LIKE 'id'")->fetchColumn()
            || (bool) $pdoCheck->query("SHOW COLUMNS FROM `students` LIKE 'student_id'")->fetchColumn()
            || (bool) $pdoCheck->query("SHOW COLUMNS FROM `students` LIKE 'full_name'")->fetchColumn()
            || (bool) $pdoCheck->query("SHOW COLUMNS FROM `students` LIKE 'dist_code'")->fetchColumn()
            || !(bool) $pdoCheck->query("SHOW COLUMNS FROM `students` LIKE 'first_name'")->fetchColumn()
            || !(bool) $pdoCheck->query("SHOW COLUMNS FROM `students` LIKE 'district_name'")->fetchColumn();
    }
    if (!$studentsNeedsMigration && $pdoCheck->query("SHOW TABLES LIKE 'result'")->fetchColumn()) {
        $studentsNeedsMigration = (bool) $pdoCheck->query("SHOW COLUMNS FROM `result` LIKE 'student_id'")->fetchColumn()
            || (bool) $pdoCheck->query("SHOW COLUMNS FROM `result` LIKE 'paper_score'")->fetchColumn()
            || (bool) $pdoCheck->query("SHOW COLUMNS FROM `result` LIKE 'total_marks'")->fetchColumn()
            || (bool) $pdoCheck->query("SHOW COLUMNS FROM `result` LIKE 'roll_number'")->fetchColumn();
    }
    if ($pdoCheck->query("SHOW TABLES LIKE 'payment_items'")->fetchColumn()) {
        $pitemsMissingRegFk = !(bool) $pdoCheck->query(
            "SELECT 1 FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_items'
               AND CONSTRAINT_NAME = 'fk_pitems_reg' AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
        )->fetchColumn();
    }
    if (!$studentsNeedsMigration && $pdoCheck->query("SHOW TABLES LIKE 'examination'")->fetchColumn()) {
        $studentsNeedsMigration = !(bool) $pdoCheck->query("SHOW COLUMNS FROM `examination` LIKE 'admit_card_no'")->fetchColumn()
            || !(bool) $pdoCheck->query("SHOW COLUMNS FROM `examination` LIKE 'exam_status'")->fetchColumn()
            || !(bool) $pdoCheck->query("SHOW TABLES LIKE 'examination_history'")->fetchColumn();
    }
    $unenrolledMobs = MasterService::findUnenrolledMobilizers();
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
        'hq_claim' => 0.0,
        'mobilizer_payout' => 0.0,
    ];
    $charts = ['districts' => [], 'mobilizers' => [], 'mobilizer_monthly' => []];
}
?>

<?php if ($schemaError !== null || $legacyTables !== [] || $unenrolledMobs !== [] || $studentsNeedsMigration || $pitemsMissingRegFk): ?>
<div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <?php if ($legacyTables !== []): ?>
            <strong>Unused legacy table(s) detected in <code>exam_portal</code>: <code><?= e(implode(', ', $legacyTables)) ?></code>.</strong>
            These tables are not used (all partners/centers and admins are stored in <code>mobilizer</code>) and should be deleted.
        <?php elseif ($studentsNeedsMigration || $pitemsMissingRegFk): ?>
            <strong>Schema update required on <code>students</code> / <code>result</code> / <code>payment_items</code>:</strong>
            Normalize student keys on <code>reg_no</code> (<code>PRIMARY KEY</code>), drop redundant <code>id</code> / <code>student_id</code> columns, and enforce <code>payment_items.reg_no</code> foreign key.
        <?php elseif ($unenrolledMobs !== []): ?>
            <strong>Unenrolled mobilizer record(s) found:</strong>
            <code><?= e(implode(', ', array_map(static fn(array $r) => $r['pro_name'] . ' (' . $r['mobcode'] . ')', $unenrolledMobs))) ?></code>.
        <?php else: ?>
            <strong>Extended operational tables are not yet synced in <code>exam_portal</code>.</strong>
        <?php endif; ?>
        <div class="small text-muted mt-1">
            Clicking the button removes unused tables/unenrolled records and ensures <code>batchcode_master</code>, <code>students</code>, <code>examination</code>, <code>result</code>, <code>payments</code>, <code>pageurl</code>, <code>status_master</code>, and <code>pageaccess</code> are synced.
        </div>
        <?php if ($schemaError !== null): ?>
            <div class="small text-muted mt-1 mono"><?= e($schemaError) ?></div>
        <?php endif; ?>
    </div>
    <form method="post" class="m-0">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="sync_schema">
        <button type="submit" class="btn btn-navy btn-sm fw-semibold text-nowrap">
            Clean &amp; Sync Database
        </button>
    </form>
</div>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">NIELIT Kolkata — Admin Dashboard</h3>
        <div class="text-muted small">
            <?= e((string) ($kpis['period_label'] ?? $dashFilter['label'])) ?> · West Bengal District Operations
        </div>
    </div>
</div>

<?php
$isAdminDash = true;
require __DIR__ . '/../partials/dashboard_analytics.php';
?>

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
