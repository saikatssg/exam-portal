<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../middleware/rbac.php';

use Dompdf\Dompdf;
use Dompdf\Options;

class BatchService
{
    public static function listBatches(?string $mobcode = null, array $filters = []): array
    {
        $pdo = getDbConnection();
        $params = [];
        $sql = 'SELECT b.*, m.pro_name AS mobilizer_name, m.orgname,
                       d.district_name, c.course_name, c.duration, c.course_domain,
                       (SELECT COUNT(*) FROM students s WHERE s.batch_code = b.batch_code) AS student_count,
                       (SELECT COUNT(*) FROM students s WHERE s.batch_code = b.batch_code AND s.biometric_status = "VERIFIED") AS verified_count
                FROM batchcode_master b
                JOIN mobilizer m ON m.mobcode = b.mobcode
                JOIN district_master d ON d.dist_code = b.dist_code
                JOIN course_master c ON c.course_code = b.course_code
                WHERE 1=1';

        if (!is_mobilizer() && $mobcode !== null && trim($mobcode) !== '') {
            $sql .= ' AND b.mobcode = :mobcode';
            $params[':mobcode'] = trim($mobcode);
        }
        if (!empty($filters['dist_code'])) {
            $sql .= ' AND b.dist_code = :dist_code';
            $params[':dist_code'] = $filters['dist_code'];
        }
        if (!empty($filters['course_code'])) {
            $sql .= ' AND b.course_code = :course_code';
            $params[':course_code'] = $filters['course_code'];
        }
        if (!empty($filters['status']) && in_array($filters['status'], ['ACTIVE', 'CLOSED'], true)) {
            $sql .= ' AND b.status = :status';
            $params[':status'] = $filters['status'];
        }
        if (!empty($filters['month'])) {
            $sql .= ' AND b.batch_month = :batch_month';
            $params[':batch_month'] = $filters['month'] . '-01';
        }

        $scoped = scopeMobilizerQuery($sql, $params, 'b');
        $finalSql = $scoped['sql'] . ' ORDER BY b.created_at DESC';

        $stmt = $pdo->prepare($finalSql);
        $stmt->execute($scoped['params']);
        return $stmt->fetchAll();
    }

    public static function getFormLookups(): array
    {
        $pdo = getDbConnection();

        $mobilizers = $pdo->query(
            "SELECT m.mobcode, MIN(m.pro_name) AS pro_name, MIN(m.orgname) AS orgname
             FROM mobilizer m
             WHERE m.is_active = 1 AND m.mobcode IN ('02', '03', '04')
             GROUP BY m.mobcode
             ORDER BY m.mobcode"
        )->fetchAll();

        $districts = $pdo->query(
            "SELECT LPAD(dist_code, 2, '0') AS dist_code, district_name
             FROM district_master
             WHERE status = 1
             ORDER BY district_name"
        )->fetchAll();

        $mobDistRows = $pdo->query(
            "SELECT DISTINCT m.mobcode, LPAD(ma.dist_code, 2, '0') AS dist_code
             FROM mobilizer m
             JOIN mob_addr ma ON ma.adr_id = m.adr_id
             WHERE m.is_active = 1 AND m.mobcode IN ('02', '03', '04')
               AND ma.dist_code IS NOT NULL AND ma.dist_code <> ''
             ORDER BY m.mobcode, dist_code"
        )->fetchAll();

        $distMap = [];
        foreach ($mobDistRows as $row) {
            $distMap[$row['mobcode']][] = $row['dist_code'];
        }

        $courses = $pdo->query(
            'SELECT course_code, course_domain, course_name, course_type, duration
             FROM course_master WHERE is_active = 1 ORDER BY course_code'
        )->fetchAll();

        $authCourses = $pdo->query(
            'SELECT DISTINCT mobcode, course_code FROM mobilizer_course_master WHERE status = 1'
        )->fetchAll();

        $authMap = [];
        foreach ($authCourses as $row) {
            $authMap[$row['mobcode']][] = $row['course_code'];
        }

        return [
            'mobilizers' => $mobilizers,
            'districts' => $districts,
            'courses' => $courses,
            'authorized_districts' => $distMap,
            'authorized_courses' => $authMap,
        ];
    }

    public static function createBatch(array $data, string $createdBy): array
    {
        $mobcode = str_pad(trim((string) ($data['mobcode'] ?? '')), 2, '0', STR_PAD_LEFT);
        $distCode = str_pad(trim((string) ($data['dist_code'] ?? '')), 2, '0', STR_PAD_LEFT);
        $courseCode = str_pad(trim((string) ($data['course_code'] ?? '')), 3, '0', STR_PAD_LEFT);
        $courseMonth = trim((string) ($data['course_month'] ?? ''));
        $startDate = trim((string) ($data['start_date'] ?? ''));
        $endDate = trim((string) ($data['end_date'] ?? ''));

        if (!in_array($mobcode, ['02', '03', '04'], true) || $distCode === '' || $courseCode === '' || $startDate === '' || $endDate === '') {
            throw new InvalidArgumentException('Partner mobilizer (02, 03, or 04), district, course, start date, and end date are required.');
        }

        $startDt = DateTimeImmutable::createFromFormat('Y-m-d', $startDate);
        $endDt = DateTimeImmutable::createFromFormat('Y-m-d', $endDate);
        if (!$startDt || !$endDt || $endDt < $startDt) {
            throw new InvalidArgumentException('Invalid start or end date.');
        }

        if ($courseMonth !== '') {
            if (preg_match('/^(0?[1-9]|1[0-2])$/', $courseMonth)) {
                $mm = str_pad($courseMonth, 2, '0', STR_PAD_LEFT);
                $monthDt = DateTimeImmutable::createFromFormat('Y-m-d', $startDt->format('Y') . '-' . $mm . '-01');
            } elseif (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $courseMonth)) {
                $monthDt = DateTimeImmutable::createFromFormat('Y-m-d', $courseMonth . '-01');
            } else {
                $monthDt = false;
            }
            if (!$monthDt) {
                throw new InvalidArgumentException('Invalid Course Month selected.');
            }
        } else {
            $monthDt = $startDt;
        }

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $mStmt = $pdo->prepare(
                'SELECT mobcode, is_active FROM mobilizer WHERE mobcode = :mobcode AND is_active = 1 LIMIT 1'
            );
            $mStmt->execute([':mobcode' => $mobcode]);
            if (!$mStmt->fetch()) {
                throw new RuntimeException('Selected mobilizer is not active.');
            }

            $mdStmt = $pdo->prepare(
                "SELECT 1
                 FROM mobilizer m
                 JOIN mob_addr ma ON ma.adr_id = m.adr_id
                 WHERE m.mobcode = :mobcode AND m.is_active = 1
                   AND LPAD(ma.dist_code, 2, '0') = :dist_code
                 LIMIT 1"
            );
            $mdStmt->execute([':mobcode' => $mobcode, ':dist_code' => $distCode]);
            if (!$mdStmt->fetchColumn()) {
                throw new RuntimeException("Mobilizer {$mobcode} is not assigned to district {$distCode}.");
            }

            $acStmt = $pdo->prepare(
                'SELECT 1 FROM mobilizer_course_master
                 WHERE mobcode = :mobcode AND course_code = :course_code AND status = 1 LIMIT 1'
            );
            $acStmt->execute([':mobcode' => $mobcode, ':course_code' => $courseCode]);
            if (!$acStmt->fetchColumn()) {
                throw new RuntimeException("Mobilizer {$mobcode} is not authorized for course {$courseCode}.");
            }

            $mmyyyy = $monthDt->format('mY');
            $batchMonth = $monthDt->format('Y-m-01');

            $seqStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM batchcode_master
                 WHERE mobcode = :mobcode AND dist_code = :dist_code
                   AND course_code = :course_code AND batch_month = :batch_month
                 FOR UPDATE'
            );
            $seqStmt->execute([
                ':mobcode' => $mobcode,
                ':dist_code' => $distCode,
                ':course_code' => $courseCode,
                ':batch_month' => $batchMonth,
            ]);
            $nextSeq = ((int) $seqStmt->fetchColumn()) + 1;
            $batchCode = format_batch_code($mobcode, $distCode, $courseCode, $mmyyyy, $nextSeq);

            $dupStmt = $pdo->prepare('SELECT 1 FROM batchcode_master WHERE batch_code = :bc LIMIT 1');
            while (true) {
                $dupStmt->execute([':bc' => $batchCode]);
                if (!$dupStmt->fetchColumn()) {
                    break;
                }
                $nextSeq++;
                $batchCode = format_batch_code($mobcode, $distCode, $courseCode, $mmyyyy, $nextSeq);
            }

            $ins = $pdo->prepare(
                'INSERT INTO batchcode_master
                 (batch_code, mobcode, dist_code, course_code, batch_month, start_date, end_date, status, created_by)
                 VALUES
                 (:batch_code, :mobcode, :dist_code, :course_code, :batch_month, :start_date, :end_date, "ACTIVE", :created_by)'
            );
            $ins->execute([
                ':batch_code' => $batchCode,
                ':mobcode' => $mobcode,
                ':dist_code' => $distCode,
                ':course_code' => $courseCode,
                ':batch_month' => $batchMonth,
                ':start_date' => $startDate,
                ':end_date' => $endDate,
                ':created_by' => $createdBy,
            ]);

            $pdo->commit();
            return ['batch_code' => $batchCode];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function updateStatus(string $batchCode, string $status): void
    {
        if (!in_array($status, ['ACTIVE', 'CLOSED'], true)) {
            throw new InvalidArgumentException('Invalid batch status.');
        }
        $stmt = getDbConnection()->prepare('UPDATE batchcode_master SET status = :status WHERE batch_code = :batch_code');
        $stmt->execute([':status' => $status, ':batch_code' => $batchCode]);
    }

    public static function streamBatchSlipPdf(string $batchCode): never
    {
        $b = assert_batch_access($batchCode);
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#1A2440}
            .hdr{background:#0F2340;color:#fff;padding:14px 18px;border-bottom:4px solid #0A7EA4}
            table{width:100%;border-collapse:collapse;margin-top:14px}
            td{padding:8px 10px;border:1px solid #CBD5E8}
            .lbl{background:#F0F4F9;font-weight:bold;width:32%}
            .mono{font-family:DejaVu Sans Mono,monospace;font-size:14px;color:#0A7EA4;font-weight:bold}
        </style></head><body>
            <div class="hdr"><h2 style="margin:0">NIELIT KOLKATA — BATCH CODE CONFIRMATION SLIP</h2></div>
            <table>
                <tr><td class="lbl">Batch Code</td><td class="mono">' . e($b['batch_code']) . '</td></tr>
                <tr><td class="lbl">Mobilizer</td><td>' . e($b['mobilizer_name']) . ' (Code: ' . e($b['mobcode']) . ')</td></tr>
                <tr><td class="lbl">District</td><td>' . e($b['district_name']) . ' (' . e($b['dist_code']) . ')</td></tr>
                <tr><td class="lbl">Course</td><td>' . e($b['course_name']) . ' (' . e($b['course_code']) . ', ' . e((string) $b['duration']) . ' hrs)</td></tr>
                <tr><td class="lbl">Schedule</td><td>' . e($b['start_date']) . ' to ' . e($b['end_date']) . '</td></tr>
                <tr><td class="lbl">Status</td><td>' . e($b['status']) . '</td></tr>
                <tr><td class="lbl">Created By</td><td>' . e($b['created_by']) . ' on ' . e($b['created_at']) . '</td></tr>
            </table>
        </body></html>';

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $dompdf->stream('batch_' . batch_code_compact($batchCode) . '.pdf', ['Attachment' => true]);
        exit;
    }
}
