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
    public static function getDashboardKpis(?string $monthYm = null): array
    {
        $pdo = getDbConnection();
        $monthYm = $monthYm ?: date('Y-m');
        $monthStart = $monthYm . '-01';

        $regScoped = scopeMobilizerQuery(
            'SELECT COUNT(*) FROM students s JOIN batchcode_master b ON b.batch_code = s.batch_code WHERE b.batch_month = :bm',
            [':bm' => $monthStart],
            'b'
        );
        $regStmt = $pdo->prepare($regScoped['sql']);
        $regStmt->execute($regScoped['params']);
        $registered = (int) $regStmt->fetchColumn();

        $exScoped = scopeMobilizerQuery(
            "SELECT COUNT(*) FROM examination e
             JOIN students s ON s.reg_no = e.reg_no
             JOIN batchcode_master b ON b.batch_code = s.batch_code
             WHERE b.batch_month = :bm AND s.biometric_status = 'VERIFIED'",
            [':bm' => $monthStart],
            'b'
        );
        $exStmt = $pdo->prepare($exScoped['sql']);
        $exStmt->execute($exScoped['params']);
        $examAppeared = (int) $exStmt->fetchColumn();

        $resScoped = scopeMobilizerQuery(
            "SELECT
                SUM(CASE WHEN r.result_status = 'PASS' THEN 1 ELSE 0 END) AS passed,
                SUM(CASE WHEN r.result_status <> 'PASS' THEN 1 ELSE 0 END) AS failed
             FROM result r
             JOIN students s ON s.reg_no = r.reg_no
             JOIN batchcode_master b ON b.batch_code = s.batch_code
             WHERE b.batch_month = :bm",
            [':bm' => $monthStart],
            'b'
        );
        $resStmt = $pdo->prepare($resScoped['sql']);
        $resStmt->execute($resScoped['params']);
        $resCounts = $resStmt->fetch() ?: ['passed' => 0, 'failed' => 0];

        $hqClaim = null;
        if (is_admin()) {
            $hqStmt = $pdo->prepare(
                "SELECT COALESCE(SUM(net_claimable), 0) FROM payments
                 WHERE voucher_type = 'NIELIT' AND voucher_month = :bm"
            );
            $hqStmt->execute([':bm' => $monthStart]);
            $hqClaim = (float) $hqStmt->fetchColumn();
        }

        $mobScoped = scopeMobilizerQuery(
            "SELECT COALESCE(SUM(p.net_claimable), 0) FROM payments p
             WHERE p.voucher_type = 'MOBILIZER' AND p.voucher_month = :bm",
            [':bm' => $monthStart],
            'p'
        );
        $mobStmt = $pdo->prepare($mobScoped['sql']);
        $mobStmt->execute($mobScoped['params']);
        $mobPayout = (float) $mobStmt->fetchColumn();

        return [
            'month' => $monthYm,
            'registered' => $registered,
            'exam_appeared' => $examAppeared,
            'passed' => (int) ($resCounts['passed'] ?? 0),
            'failed' => (int) ($resCounts['failed'] ?? 0),
            'hq_claim' => $hqClaim,
            'mobilizer_payout' => $mobPayout,
        ];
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

        // Mobilizer summary
        $mobSqlWhere = $scopedMob !== null ? " AND m.mobcode = :mobcode " : " AND m.mobcode <> '01' ";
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
        $sql = "SELECT r.result_id, r.reg_no, s.full_name, b.batch_code, b.mobcode, m.pro_name AS mobilizer_name,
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
                WHERE YEAR(b.batch_month) = :yr';

        $scoped = scopeMobilizerQuery($sql, [':yr' => $year], 'b');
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
