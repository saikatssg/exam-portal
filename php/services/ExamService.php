<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../middleware/rbac.php';

use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ExamService
{
    public static function listEligibleStudents(string $batchCode): array
    {
        assert_batch_access($batchCode);
        $pdo = getDbConnection();

        $stmt = $pdo->prepare(
            "SELECT s.reg_no, s.student_id, s.full_name, s.dob, s.gender, s.mobile, s.biometric_status,
                    COALESCE(MAX(e.attempt_no), 0) AS last_attempt_no,
                    (SELECT r.result_status
                     FROM result r
                     WHERE r.reg_no = s.reg_no
                     ORDER BY r.attempt_no DESC, r.result_id DESC
                     LIMIT 1) AS last_result_status,
                    (SELECT e2.exam_id
                     FROM examination e2
                     LEFT JOIN result r2 ON r2.exam_id = e2.exam_id
                     WHERE e2.reg_no = s.reg_no AND r2.result_id IS NULL
                     LIMIT 1) AS pending_exam_id
             FROM students s
             LEFT JOIN examination e ON e.reg_no = s.reg_no
             WHERE s.batch_code = :bc
               AND s.biometric_status = 'VERIFIED'
               AND s.reg_status = 'REGISTERED'
             GROUP BY s.reg_no, s.student_id, s.full_name, s.dob, s.gender, s.mobile, s.biometric_status
             ORDER BY s.reg_no ASC"
        );
        $stmt->execute([':bc' => $batchCode]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $lastAttempt = (int) $row['last_attempt_no'];
            $lastStatus = $row['last_result_status'];
            $hasPending = !empty($row['pending_exam_id']);

            if ($hasPending) {
                $row['eligible'] = false;
                $row['eligibility_note'] = 'Already in active exam list (' . $row['pending_exam_id'] . ')';
                $row['next_attempt_no'] = $lastAttempt;
            } elseif ($lastAttempt === 0) {
                $row['eligible'] = true;
                $row['eligibility_note'] = '1st Attempt Eligible';
                $row['next_attempt_no'] = 1;
            } elseif ($lastStatus === 'PASS') {
                $row['eligible'] = false;
                $row['eligibility_note'] = 'Already PASSED';
                $row['next_attempt_no'] = $lastAttempt;
            } else {
                $row['eligible'] = true;
                $row['eligibility_note'] = 'Reappear Eligible (Attempt #' . ($lastAttempt + 1) . ')';
                $row['next_attempt_no'] = $lastAttempt + 1;
            }
        }

        return $rows;
    }

    public static function listExaminationRows(?string $batchCode = null): array
    {
        $pdo = getDbConnection();
        $params = [];
        $sql = 'SELECT e.*, s.student_id, s.full_name, s.biometric_status,
                       b.mobcode, c.course_name, c.duration,
                       r.result_id, r.result_status, r.total_marks
                FROM examination e
                JOIN students s ON s.reg_no = e.reg_no
                JOIN batchcode_master b ON b.batch_code = e.batch_code
                JOIN course_master c ON c.course_code = b.course_code
                LEFT JOIN result r ON r.exam_id = e.exam_id
                WHERE 1=1';

        if ($batchCode !== null && $batchCode !== '') {
            $sql .= ' AND e.batch_code = :bc';
            $params[':bc'] = $batchCode;
        }

        $scoped = scopeMobilizerQuery($sql, $params, 'b');
        $stmt = $pdo->prepare($scoped['sql'] . ' ORDER BY e.batch_code DESC, e.attempt_no ASC, e.exam_id ASC');
        $stmt->execute($scoped['params']);
        return $stmt->fetchAll();
    }

    public static function admitStudents(string $batchCode, array $regNos, array $applicationNumbers, string $adminUser): array
    {
        if ($regNos === []) {
            throw new InvalidArgumentException('Select at least one VERIFIED student to admit.');
        }

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $eligible = self::listEligibleStudents($batchCode);
            $eligibleMap = [];
            foreach ($eligible as $e) {
                $eligibleMap[$e['reg_no']] = $e;
            }

            $ins = $pdo->prepare(
                'INSERT INTO examination (exam_id, reg_no, application_number, batch_code, attempt_no, applied_by)
                 VALUES (:exam_id, :reg_no, :app_no, :batch_code, :attempt_no, :applied_by)'
            );

            $created = [];
            foreach ($regNos as $regNo) {
                $regNo = trim((string) $regNo);
                if (!isset($eligibleMap[$regNo]) || !$eligibleMap[$regNo]['eligible']) {
                    throw new RuntimeException("Student {$regNo} is not eligible for exam admission.");
                }

                $parts = explode('/', $regNo);
                $seq = (int) end($parts);
                $attemptNo = (int) $eligibleMap[$regNo]['next_attempt_no'];
                $examId = format_exam_id($batchCode, $seq, $attemptNo);

                $appNo = trim((string) ($applicationNumbers[$regNo] ?? ''));
                if ($appNo === '') {
                    $appNo = 'PENDING-' . $examId;
                }

                $ins->execute([
                    ':exam_id' => $examId,
                    ':reg_no' => $regNo,
                    ':app_no' => $appNo,
                    ':batch_code' => $batchCode,
                    ':attempt_no' => $attemptNo,
                    ':applied_by' => $adminUser,
                ]);
                $created[] = $examId;
            }

            $pdo->commit();
            return $created;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function updateApplicationNumber(string $examId, string $appNo, ?string $rollNo = null): void
    {
        $appNo = trim($appNo);
        if ($appNo === '') {
            throw new InvalidArgumentException('NIELIT Application Number cannot be empty.');
        }
        $stmt = getDbConnection()->prepare(
            'UPDATE examination SET application_number = :app_no, roll_number = :roll_no WHERE exam_id = :exam_id'
        );
        $stmt->execute([
            ':app_no' => $appNo,
            ':roll_no' => trim((string) $rollNo) ?: null,
            ':exam_id' => $examId,
        ]);
    }

    /**
     * Bulk import external NIELIT application_number & roll_number from .xlsx keyed by exam_id or reg_no.
     */
    public static function importApplicationNumbersExcel(array $file, string $batchCode): int
    {
        assert_batch_access($batchCode);
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Excel upload failed.');
        }
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            throw new RuntimeException('Only .xlsx files are accepted.');
        }
        if (!is_dir(UPLOAD_DIR)) {
            mkdir(UPLOAD_DIR, 0750, true);
        }
        $tmp = UPLOAD_DIR . DIRECTORY_SEPARATOR . 'app_' . bin2hex(random_bytes(12)) . '.xlsx';
        if (!move_uploaded_file((string) $file['tmp_name'], $tmp)) {
            throw new RuntimeException('Unable to store uploaded Excel.');
        }

        $pdo = getDbConnection();
        try {
            $rows = IOFactory::load($tmp)->getActiveSheet()->toArray(null, true, true, false);
            if (count($rows) < 2) {
                throw new RuntimeException('Application Excel contains no rows.');
            }
            $headers = array_map(static fn($h) => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(trim((string) $h))) ?? '', '_'), $rows[0]);
            $idx = array_flip(array_filter($headers));

            $pdo->beginTransaction();
            $updByExam = $pdo->prepare(
                'UPDATE examination SET application_number = :app_no, roll_number = :roll_no
                 WHERE exam_id = :exam_id AND batch_code = :bc'
            );
            $updated = 0;
            for ($i = 1; $i < count($rows); $i++) {
                $r = $rows[$i];
                $examId = isset($idx['exam_id']) ? trim((string) ($r[$idx['exam_id']] ?? '')) : '';
                $appNo = isset($idx['application_number']) ? trim((string) ($r[$idx['application_number']] ?? '')) : '';
                $rollNo = isset($idx['roll_number']) ? trim((string) ($r[$idx['roll_number']] ?? '')) : '';
                if ($examId === '' || $appNo === '') {
                    continue;
                }
                $updByExam->execute([
                    ':app_no' => $appNo,
                    ':roll_no' => $rollNo ?: null,
                    ':exam_id' => $examId,
                    ':bc' => $batchCode,
                ]);
                $updated += $updByExam->rowCount();
            }
            $pdo->commit();
            return $updated;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    public static function exportAdmitListXlsx(string $batchCode): never
    {
        assert_batch_access($batchCode);
        $rows = self::listExaminationRows($batchCode);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Exam Admit List');
        $sheet->fromArray([
            'exam_id', 'reg_no', 'student_id', 'student_name',
            'application_number', 'roll_number', 'attempt_no', 'biometric_status'
        ], null, 'A1');

        $rNum = 2;
        foreach ($rows as $row) {
            $sheet->fromArray([
                $row['exam_id'], $row['reg_no'], $row['student_id'], $row['full_name'],
                $row['application_number'], $row['roll_number'] ?? '', $row['attempt_no'], $row['biometric_status'],
            ], null, 'A' . $rNum++);
        }

        $safeName = 'admit_list_' . batch_code_compact($batchCode) . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Cache-Control: max-age=0');
        (new Xlsx($spreadsheet))->save('php://output');
        exit;
    }

    public static function exportAdmitListPdf(string $batchCode): never
    {
        $batch = assert_batch_access($batchCode);
        $rows = self::listExaminationRows($batchCode);

        $trHtml = '';
        $i = 1;
        foreach ($rows as $r) {
            $trHtml .= '<tr>'
                . '<td>' . ($i++) . '</td>'
                . '<td class="mono">' . e($r['exam_id']) . '</td>'
                . '<td class="mono">' . e($r['reg_no']) . '</td>'
                . '<td>' . e($r['full_name']) . '</td>'
                . '<td class="mono">' . e($r['application_number']) . '</td>'
                . '<td class="mono">' . e($r['roll_number'] ?? '-') . '</td>'
                . '<td style="text-align:center">' . e((string) $r['attempt_no']) . '</td>'
                . '</tr>';
        }

        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#1A2440}
            .hdr{background:#0F2340;color:#fff;padding:12px 16px;border-bottom:4px solid #0A7EA4}
            .hdr h2{margin:0;font-size:15px}
            .meta{margin:10px 0;font-size:10.5px;background:#F0F4F9;padding:8px 12px;border-left:4px solid #0A7EA4}
            table{width:100%;border-collapse:collapse;margin-top:8px}
            th{background:#0F2340;color:#fff;padding:6px 8px;text-align:left;font-size:10px}
            td{padding:5px 8px;border-bottom:1px solid #CBD5E8;font-size:10px}
            .mono{font-family:DejaVu Sans Mono,monospace}
        </style></head><body>
        <div class="hdr"><h2>NIELIT KOLKATA — EXAMINATION ADMIT LIST</h2></div>
        <div class="meta">
            <strong>Batch:</strong> ' . e($batch['batch_code']) . ' &nbsp;|&nbsp;
            <strong>Course:</strong> ' . e($batch['course_name']) . ' (' . e((string) $batch['duration']) . ' hrs)<br>
            <strong>Mobilizer:</strong> ' . e($batch['mobilizer_name']) . ' &nbsp;|&nbsp;
            <strong>District:</strong> ' . e($batch['district_name']) . '
        </div>
        <table>
            <thead><tr><th>#</th><th>Exam ID</th><th>Reg No</th><th>Candidate Name</th><th>Application No</th><th>Roll No</th><th>Attempt</th></tr></thead>
            <tbody>' . ($trHtml ?: '<tr><td colspan="7">No admitted candidates found.</td></tr>') . '</tbody>
        </table>
        </body></html>';

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $dompdf->stream('admit_list_' . batch_code_compact($batchCode) . '.pdf', ['Attachment' => true]);
        exit;
    }
}
