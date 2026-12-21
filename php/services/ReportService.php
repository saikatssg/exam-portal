<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../middleware/rbac.php';

use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportService
{
    public static function resolveDashboardFilter(array|string|null $input = null): array
    {
        if (is_string($input) || $input === null) {
            $monthVal = ($input === null || $input === '') ? date('Y-m') : $input;
            $input = $monthVal === 'all' ? ['period' => 'all'] : ['period' => 'month', 'month' => $monthVal];
        }

        $period = (string) ($input['period'] ?? 'month');
        if (!in_array($period, ['month', 'quarter', 'half_year', 'fy', 'all'], true)) {
            $period = 'month';
        }

        $curMonthNum = (int) date('n');
        $defaultFy = $curMonthNum >= 4 ? (int) date('Y') : ((int) date('Y') - 1);
        $defaultQuarter = match (true) {
            $curMonthNum >= 4 && $curMonthNum <= 6 => 'Q1',
            $curMonthNum >= 7 && $curMonthNum <= 9 => 'Q2',
            $curMonthNum >= 10 && $curMonthNum <= 12 => 'Q3',
            default => 'Q4',
        };
        $defaultHalf = ($curMonthNum >= 4 && $curMonthNum <= 9) ? 'H1' : 'H2';

        $month = trim((string) ($input['month'] ?? date('Y-m')));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = date('Y-m');
        }
        $fy = (int) ($input['fy'] ?? $defaultFy);
        if ($fy < 2020 || $fy > 2099) {
            $fy = $defaultFy;
        }
        $quarter = in_array((string) ($input['quarter'] ?? ''), ['Q1', 'Q2', 'Q3', 'Q4'], true)
            ? (string) $input['quarter']
            : $defaultQuarter;
        $half = in_array((string) ($input['half'] ?? ''), ['H1', 'H2'], true)
            ? (string) $input['half']
            : $defaultHalf;

        $batchCode = trim((string) ($input['batch_code'] ?? ''));
        $courseCode = trim((string) ($input['course_code'] ?? ''));

        $rangeStart = null;
        $rangeEnd = null;
        $voucherStart = null;
        $voucherEnd = null;
        $label = 'All Time (Overall)';

        if ($period === 'month') {
            $voucherStart = $month . '-01';
            $voucherEnd = $voucherStart;
            $rangeStart = $voucherStart . ' 00:00:00';
            $rangeEnd = date('Y-m-01 00:00:00', strtotime($voucherStart . ' +1 month'));
            $label = 'Monthly (' . date('F Y', strtotime($voucherStart)) . ')';
        } elseif ($period === 'quarter') {
            [$qStartMonth, $qEndMonth, $qEndExclusive, $qDesc] = match ($quarter) {
                'Q1' => ["{$fy}-04-01", "{$fy}-06-01", "{$fy}-07-01", "Apr–Jun {$fy}"],
                'Q2' => ["{$fy}-07-01", "{$fy}-09-01", "{$fy}-10-01", "Jul–Sep {$fy}"],
                'Q3' => ["{$fy}-10-01", "{$fy}-12-01", ($fy + 1) . '-01-01', "Oct–Dec {$fy}"],
                'Q4' => [($fy + 1) . '-01-01', ($fy + 1) . '-03-01', ($fy + 1) . '-04-01', 'Jan–Mar ' . ($fy + 1)],
            };
            $voucherStart = $qStartMonth;
            $voucherEnd = $qEndMonth;
            $rangeStart = $qStartMonth . ' 00:00:00';
            $rangeEnd = $qEndExclusive . ' 00:00:00';
            $label = "Quarterly ({$quarter}: {$qDesc})";
        } elseif ($period === 'half_year') {
            if ($half === 'H1') {
                $voucherStart = "{$fy}-04-01";
                $voucherEnd = "{$fy}-09-01";
                $rangeStart = "{$fy}-04-01 00:00:00";
                $rangeEnd = "{$fy}-10-01 00:00:00";
                $label = "Half-Yearly (H1: Apr–Sep {$fy})";
            } else {
                $voucherStart = "{$fy}-10-01";
                $voucherEnd = ($fy + 1) . '-03-01';
                $rangeStart = "{$fy}-10-01 00:00:00";
                $rangeEnd = ($fy + 1) . '-04-01 00:00:00';
                $label = "Half-Yearly (H2: Oct {$fy}–Mar " . ($fy + 1) . ')';
            }
        } elseif ($period === 'fy') {
            $voucherStart = "{$fy}-04-01";
            $voucherEnd = ($fy + 1) . '-03-01';
            $rangeStart = "{$fy}-04-01 00:00:00";
            $rangeEnd = ($fy + 1) . '-04-01 00:00:00';
            $label = sprintf('Financial Year (FY %d–%02d)', $fy, ($fy + 1) % 100);
        }

        return [
            'period' => $period,
            'month' => $month,
            'fy' => $fy,
            'quarter' => $quarter,
            'half' => $half,
            'batch_code' => $batchCode,
            'course_code' => $courseCode,
            'range_start' => $rangeStart,
            'range_end' => $rangeEnd,
            'voucher_start' => $voucherStart,
            'voucher_end' => $voucherEnd,
            'label' => $label,
        ];
    }

    public static function getDashboardLookups(): array
    {
        $pdo = getDbConnection();
        $batchScoped = scopeMobilizerQuery(
            'SELECT b.batch_code, b.course_code, c.course_name
             FROM batchcode_master b
             LEFT JOIN course_master c ON c.course_code = b.course_code
             WHERE 1=1',
            [],
            'b'
        );
        $bStmt = $pdo->prepare($batchScoped['sql'] . ' ORDER BY b.created_at DESC, b.batch_code ASC');
        $bStmt->execute($batchScoped['params']);

        $courseScoped = scopeMobilizerQuery(
            'SELECT DISTINCT c.course_code, c.course_name
             FROM course_master c
             JOIN batchcode_master b ON b.course_code = c.course_code
             WHERE 1=1',
            [],
            'b'
        );
        $cStmt = $pdo->prepare($courseScoped['sql'] . ' ORDER BY c.course_code ASC');
        $cStmt->execute($courseScoped['params']);

        return [
            'batches' => $bStmt->fetchAll(),
            'courses' => $cStmt->fetchAll(),
        ];
    }

    private static function buildBatchCourseWhere(array $f, string $alias, array &$params): string
    {
        $w = '';
        if ($f['batch_code'] !== '') {
            $w .= " AND {$alias}.batch_code = :f_bc";
            $params[':f_bc'] = $f['batch_code'];
        }
        if ($f['course_code'] !== '') {
            $w .= " AND {$alias}.course_code = :f_cc";
            $params[':f_cc'] = $f['course_code'];
        }
        return $w;
    }

    private static function buildDateWhere(array $f, string $tsCol, string $batchAlias, array &$params): string
    {
        if ($f['period'] === 'all') {
            return '';
        }
        $params[':d_ms'] = $f['range_start'];
        $params[':d_me'] = $f['range_end'];
        $params[':d_vs'] = $f['voucher_start'];
        $params[':d_ve'] = $f['voucher_end'];
        return " AND (({$tsCol} >= :d_ms AND {$tsCol} < :d_me) OR ({$batchAlias}.batch_month BETWEEN :d_vs AND :d_ve))";
    }

    public static function getDashboardKpis(array|string|null $filterInput = null): array
    {
        $pdo = getDbConnection();
        $f = self::resolveDashboardFilter($filterInput);

        $regParams = [];
        $regSql = 'SELECT COUNT(*) FROM students s JOIN batchcode_master b ON b.batch_code = s.batch_code WHERE 1=1'
            . self::buildBatchCourseWhere($f, 'b', $regParams)
            . self::buildDateWhere($f, 's.imported_at', 'b', $regParams);
        $regScoped = scopeMobilizerQuery($regSql, $regParams, 'b');
        $regStmt = $pdo->prepare($regScoped['sql']);
        $regStmt->execute($regScoped['params']);
        $registered = (int) $regStmt->fetchColumn();

        $exParams = [];
        $exSql = "SELECT
                    COUNT(DISTINCT CASE WHEN s.biometric_status = 'VERIFIED' AND e.exam_status = 'VERIFIED' THEN e.exam_id END) AS exam_appeared,
                    COUNT(DISTINCT CASE WHEN e.attempt_no > 1 THEN e.exam_id END) AS reappear_attempts
                  FROM examination e
                  JOIN students s ON s.reg_no = e.reg_no
                  JOIN batchcode_master b ON b.batch_code = s.batch_code
                  WHERE 1=1"
            . self::buildBatchCourseWhere($f, 'b', $exParams)
            . self::buildDateWhere($f, 'e.exam_applied_at', 'b', $exParams);
        $exScoped = scopeMobilizerQuery($exSql, $exParams, 'b');
        $exStmt = $pdo->prepare($exScoped['sql']);
        $exStmt->execute($exScoped['params']);
        $exCounts = $exStmt->fetch() ?: ['exam_appeared' => 0, 'reappear_attempts' => 0];

        $resParams = [];
        $resSql = "SELECT
                    SUM(CASE WHEN r.result_status = 'PASS' THEN 1 ELSE 0 END) AS passed,
                    SUM(CASE WHEN r.result_status = 'FAIL' THEN 1 ELSE 0 END) AS failed,
                    SUM(CASE WHEN r.result_status = 'ABSENT' THEN 1 ELSE 0 END) AS absent,
                    SUM(CASE WHEN r.reappear_flag = 1 THEN 1 ELSE 0 END) AS fail_absent_reappear
                   FROM result r
                   JOIN students s ON s.reg_no = r.reg_no
                   JOIN batchcode_master b ON b.batch_code = s.batch_code
                   WHERE 1=1"
            . self::buildBatchCourseWhere($f, 'b', $resParams)
            . self::buildDateWhere($f, 'r.uploaded_at', 'b', $resParams);
        $resScoped = scopeMobilizerQuery($resSql, $resParams, 'b');
        $resStmt = $pdo->prepare($resScoped['sql']);
        $resStmt->execute($resScoped['params']);
        $resCounts = $resStmt->fetch() ?: ['passed' => 0, 'failed' => 0, 'absent' => 0, 'fail_absent_reappear' => 0];

        $payDateCond = $f['period'] === 'all' ? '' : ' AND p.voucher_month BETWEEN :p_vs AND :p_ve';
        $hqClaim = null;
        if (is_admin()) {
            $hqParams = [];
            if ($f['period'] !== 'all') {
                $hqParams[':p_vs'] = $f['voucher_start'];
                $hqParams[':p_ve'] = $f['voucher_end'];
            }
            $hqSql = "SELECT COALESCE(SUM(p.net_claimable), 0)
                      FROM payments p
                      JOIN batchcode_master b ON b.batch_code = p.batch_code
                      WHERE p.voucher_type = 'NIELIT' {$payDateCond}"
                . self::buildBatchCourseWhere($f, 'b', $hqParams);
            $hqStmt = $pdo->prepare($hqSql);
            $hqStmt->execute($hqParams);
            $hqClaim = (float) $hqStmt->fetchColumn();
        }

        $mobParams = [];
        if ($f['period'] !== 'all') {
            $mobParams[':p_vs'] = $f['voucher_start'];
            $mobParams[':p_ve'] = $f['voucher_end'];
        }
        $mobSql = "SELECT COALESCE(SUM(p.net_claimable), 0)
                   FROM payments p
                   JOIN batchcode_master b ON b.batch_code = p.batch_code
                   WHERE p.voucher_type = 'MOBILIZER' {$payDateCond}"
            . self::buildBatchCourseWhere($f, 'b', $mobParams);
        $mobScoped = scopeMobilizerQuery($mobSql, $mobParams, 'p');
        $mobStmt = $pdo->prepare($mobScoped['sql']);
        $mobStmt->execute($mobScoped['params']);
        $mobPayout = (float) $mobStmt->fetchColumn();

        $reappearAttempts = (int) ($exCounts['reappear_attempts'] ?? 0);
        $reappearPending = (int) ($resCounts['fail_absent_reappear'] ?? 0);

        return [
            'month' => $f['month'],
            'period_label' => $f['label'],
            'registered' => $registered,
            'exam_appeared' => (int) ($exCounts['exam_appeared'] ?? 0),
            'passed' => (int) ($resCounts['passed'] ?? 0),
            'failed' => (int) ($resCounts['failed'] ?? 0),
            'absent' => (int) ($resCounts['absent'] ?? 0),
            'reappear' => $reappearAttempts > 0 ? $reappearAttempts : $reappearPending,
            'reappear_attempts' => $reappearAttempts,
            'reappear_pending' => $reappearPending,
            'hq_claim' => $hqClaim,
            'mobilizer_payout' => $mobPayout,
        ];
    }

    public static function getDashboardBreakdown(array|string|null $filterInput = null): array
    {
        $pdo = getDbConnection();
        $f = self::resolveDashboardFilter($filterInput);
        $params = [];
        $bcWhere = self::buildBatchCourseWhere($f, 'b', $params);
        $dateWhere = '';
        if ($f['period'] !== 'all') {
            $params[':d_vs'] = $f['voucher_start'];
            $params[':d_ve'] = $f['voucher_end'];
            $params[':d_ms1'] = $f['range_start'];
            $params[':d_me1'] = $f['range_end'];
            $params[':d_ms2'] = $f['range_start'];
            $params[':d_me2'] = $f['range_end'];
            $dateWhere = ' AND (b.batch_month BETWEEN :d_vs AND :d_ve
                OR EXISTS (SELECT 1 FROM students sx WHERE sx.batch_code = b.batch_code AND sx.imported_at >= :d_ms1 AND sx.imported_at < :d_me1)
                OR EXISTS (SELECT 1 FROM result rx JOIN students sr ON sr.reg_no = rx.reg_no WHERE sr.batch_code = b.batch_code AND rx.uploaded_at >= :d_ms2 AND rx.uploaded_at < :d_me2))';
        }

        $sql = "SELECT b.batch_code, b.course_code, c.course_name, b.batch_month,
                       (SELECT m.pro_name FROM mobilizer m WHERE m.mobcode = b.mobcode LIMIT 1) AS mobilizer_name,
                       COUNT(DISTINCT s.reg_no) AS registered,
                       COUNT(DISTINCT CASE WHEN s.biometric_status = 'VERIFIED' AND e.exam_status = 'VERIFIED' THEN e.exam_id END) AS appeared,
                       SUM(CASE WHEN r.result_status = 'PASS' THEN 1 ELSE 0 END) AS passed,
                       SUM(CASE WHEN r.result_status = 'FAIL' THEN 1 ELSE 0 END) AS failed,
                       SUM(CASE WHEN r.result_status = 'ABSENT' THEN 1 ELSE 0 END) AS absent,
                       COUNT(DISTINCT CASE WHEN e.attempt_no > 1 THEN e.exam_id END) AS reappear_attempts,
                       SUM(CASE WHEN r.reappear_flag = 1 THEN 1 ELSE 0 END) AS reappear_pending
                FROM batchcode_master b
                LEFT JOIN course_master c ON c.course_code = b.course_code
                LEFT JOIN students s ON s.batch_code = b.batch_code
                LEFT JOIN examination e ON e.reg_no = s.reg_no
                LEFT JOIN result r ON r.exam_id = e.exam_id
                WHERE 1=1 {$bcWhere} {$dateWhere}";

        $scoped = scopeMobilizerQuery($sql, $params, 'b');
        $stmt = $pdo->prepare($scoped['sql'] . ' GROUP BY b.batch_code, b.course_code, c.course_name, b.batch_month, b.mobcode ORDER BY b.batch_month DESC, b.batch_code DESC');
        $stmt->execute($scoped['params']);
        return $stmt->fetchAll();
    }

    public static function getChartDatasets(): array
    {
        $pdo = getDbConnection();
        $scopedMob = scope_mobcode();
        $mobJoinFilter = $scopedMob !== null ? ' AND b.mobcode = :mobcode ' : '';
        $params = $scopedMob !== null ? [':mobcode' => $scopedMob] : [];

        // All 24 WB Districts
        $distStmt = $pdo->prepare(
            "SELECT d.district_name,
                    COUNT(DISTINCT s.reg_no) AS registered,
                    SUM(CASE WHEN r.result_status = 'PASS' THEN 1 ELSE 0 END) AS passed
             FROM district_master d
             LEFT JOIN batchcode_master b ON b.dist_code = d.dist_code {$mobJoinFilter}
             LEFT JOIN students s ON s.batch_code = b.batch_code
             LEFT JOIN result r ON r.reg_no = s.reg_no
             WHERE d.status = 1
             GROUP BY d.dist_code, d.district_name
             ORDER BY d.dist_code ASC"
        );
        $distStmt->execute($params);
        $districtRows = $distStmt->fetchAll();

        // Mobilizer summary (only enrolled partner mobilizers 02, 03, 04)
        $mobSqlWhere = $scopedMob !== null ? " AND m.mobcode = :mobcode " : " AND m.mobcode IN ('02', '03', '04') ";
        $mobStmt = $pdo->prepare(
            "SELECT m.mobcode, m.pro_name,
                    COUNT(DISTINCT s.reg_no) AS registered,
                    SUM(CASE WHEN r.result_status = 'PASS' THEN 1 ELSE 0 END) AS passed,
                    SUM(CASE WHEN r.result_status <> 'PASS' AND r.result_id IS NOT NULL THEN 1 ELSE 0 END) AS failed
             FROM mobilizer m
             LEFT JOIN batchcode_master b ON b.mobcode = m.mobcode
             LEFT JOIN students s ON s.batch_code = b.batch_code
             LEFT JOIN result r ON r.reg_no = s.reg_no
             WHERE m.is_active = 1 {$mobSqlWhere}
             GROUP BY m.mobcode, m.pro_name
             ORDER BY m.mobcode ASC"
        );
        $mobStmt->execute($params);
        $mobilizerRows = $mobStmt->fetchAll();

        // Monthly comparative line series per mobilizer
        $lineStmt = $pdo->prepare(
            "SELECT DATE_FORMAT(b.batch_month, '%Y-%m') AS ym,
                    m.mobcode, m.pro_name,
                    SUM(CASE WHEN r.result_status = 'PASS' THEN 1 ELSE 0 END) AS passed
             FROM batchcode_master b
             JOIN mobilizer m ON m.mobcode = b.mobcode
             LEFT JOIN students s ON s.batch_code = b.batch_code
             LEFT JOIN result r ON r.reg_no = s.reg_no
             WHERE 1=1 {$mobSqlWhere}
             GROUP BY ym, m.mobcode, m.pro_name
             ORDER BY ym ASC, m.mobcode ASC"
        );
        $lineStmt->execute($params);
        $mobilizerMonthly = $lineStmt->fetchAll();

        return [
            'districts' => $districtRows,
            'mobilizers' => $mobilizerRows,
            'mobilizer_monthly' => $mobilizerMonthly,
        ];
    }

    public static function getReappearLedger(?string $mobcode = null): array
    {
        $pdo = getDbConnection();
        $params = [];
        $sql = "SELECT r.result_id, r.reg_no, TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name, b.batch_code, b.mobcode, m.pro_name AS mobilizer_name,
                       c.course_name, c.duration, r.attempt_no, r.result_status, r.uploaded_at,
                       IF(c.duration > 300, 1300.00, 800.00) AS exam_fee_deduction
                FROM result r
                JOIN students s ON s.reg_no = r.reg_no
                JOIN batchcode_master b ON b.batch_code = s.batch_code
                JOIN mobilizer m ON m.mobcode = b.mobcode
                JOIN course_master c ON c.course_code = b.course_code
                WHERE r.result_status <> 'PASS'";

        if (!is_mobilizer() && $mobcode !== null && $mobcode !== '') {
            $sql .= ' AND b.mobcode = :mobcode';
            $params[':mobcode'] = $mobcode;
        }

        $scoped = scopeMobilizerQuery($sql, $params, 'b');
        $stmt = $pdo->prepare($scoped['sql'] . ' ORDER BY r.uploaded_at DESC');
        $stmt->execute($scoped['params']);
        return $stmt->fetchAll();
    }

    public static function getFinancialYearSummary(int $fyStartYear): array
    {
        $fyStart = sprintf('%04d-04-01', $fyStartYear);
        $fyEnd = sprintf('%04d-03-01', $fyStartYear + 1);
        $pdo = getDbConnection();

        $sql = 'SELECT p.voucher_month, p.voucher_type, m.pro_name AS mobilizer_name,
                       SUM(p.passed_count) AS passed_count, SUM(p.failed_count) AS failed_count,
                       SUM(p.course_fee_total) AS course_fee_total, SUM(p.reg_fee_total) AS reg_fee_total,
                       SUM(p.exam_fee_total) AS exam_fee_total, SUM(p.reappear_deduction) AS reappear_deduction,
                       SUM(p.net_claimable) AS net_claimable
                FROM payments p
                JOIN mobilizer m ON m.mobcode = p.mobcode
                WHERE p.voucher_month BETWEEN :start AND :end';
        if (is_mobilizer()) {
            $sql .= " AND p.voucher_type = 'MOBILIZER'";
        }

        $scoped = scopeMobilizerQuery($sql, [':start' => $fyStart, ':end' => $fyEnd], 'p');
        $stmt = $pdo->prepare($scoped['sql'] . ' GROUP BY p.voucher_month, p.voucher_type, m.pro_name ORDER BY p.voucher_month ASC, p.voucher_type ASC');
        $stmt->execute($scoped['params']);
        return $stmt->fetchAll();
    }

    public static function getAnnualProgress(int $year): array
    {
        $pdo = getDbConnection();
        $sql = 'SELECT c.course_code, c.course_name, d.district_name,
                       COUNT(DISTINCT s.reg_no) AS registered,
                       COUNT(DISTINCT e.exam_id) AS appeared,
                       SUM(CASE WHEN r.result_status = "PASS" THEN 1 ELSE 0 END) AS passed,
                       SUM(CASE WHEN r.result_status <> "PASS" AND r.result_id IS NOT NULL THEN 1 ELSE 0 END) AS failed
                FROM batchcode_master b
                JOIN course_master c ON c.course_code = b.course_code
                JOIN district_master d ON d.dist_code = b.dist_code
                LEFT JOIN students s ON s.batch_code = b.batch_code
                LEFT JOIN examination e ON e.reg_no = s.reg_no
                LEFT JOIN result r ON r.exam_id = e.exam_id
                WHERE (YEAR(b.batch_month) = :yr1 OR YEAR(s.imported_at) = :yr2 OR YEAR(r.uploaded_at) = :yr3)';

        $scoped = scopeMobilizerQuery($sql, [':yr1' => $year, ':yr2' => $year, ':yr3' => $year], 'b');
        $stmt = $pdo->prepare($scoped['sql'] . ' GROUP BY c.course_code, c.course_name, d.district_name ORDER BY d.district_name ASC, c.course_name ASC');
        $stmt->execute($scoped['params']);
        return $stmt->fetchAll();
    }

    public static function exportArrayXlsx(string $filename, string $title, array $headers, array $rows): never
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr(preg_replace('/[^A-Za-z0-9 ]/', '', $title) ?: 'Report', 0, 31));
        $sheet->fromArray($headers, null, 'A1');

        $rNum = 2;
        foreach ($rows as $row) {
            $sheet->fromArray(array_values($row), null, 'A' . $rNum++);
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        (new Xlsx($spreadsheet))->save('php://output');
        exit;
    }

    public static function streamTablePdf(string $filename, string $title, array $headers, array $rows): never
    {
        $th = '';
        foreach ($headers as $h) {
            $th .= '<th>' . e($h) . '</th>';
        }
        $tbody = '';
        foreach ($rows as $r) {
            $tbody .= '<tr>';
            foreach ($r as $val) {
                $tbody .= '<td>' . e((string) $val) . '</td>';
            }
            $tbody .= '</tr>';
        }

        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#1A2440}
            .hdr{background:#0F2340;color:#fff;padding:12px 16px;border-bottom:4px solid #0A7EA4}
            table{width:100%;border-collapse:collapse;margin-top:10px}
            th{background:#0F2340;color:#fff;padding:6px;text-align:left}
            td{padding:5px 6px;border-bottom:1px solid #CBD5E8}
        </style></head><body>
            <div class="hdr"><h2 style="margin:0">' . e($title) . '</h2></div>
            <table><thead><tr>' . $th . '</tr></thead><tbody>'
            . ($tbody ?: '<tr><td colspan="' . count($headers) . '">No records found.</td></tr>')
            . '</tbody></table></body></html>';

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $dompdf->stream($filename, ['Attachment' => true]);
        exit;
    }
}
