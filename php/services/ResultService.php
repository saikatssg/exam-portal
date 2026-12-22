<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../middleware/rbac.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ResultService
{
    private const MAX_BYTES = 10 * 1024 * 1024;

    public static function stageUploadedExcel(array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Result Excel upload failed.');
        }
        if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > self::MAX_BYTES) {
            throw new RuntimeException('Result Excel file size must be between 1 byte and 10 MB.');
        }
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            throw new RuntimeException('Only .xlsx Excel files are accepted.');
        }
        if (!is_dir(UPLOAD_DIR)) {
            mkdir(UPLOAD_DIR, 0750, true);
        }
        $dest = UPLOAD_DIR . DIRECTORY_SEPARATOR . 'res_' . bin2hex(random_bytes(16)) . '.xlsx';
        if (!move_uploaded_file((string) $file['tmp_name'], $dest)) {
            throw new RuntimeException('Unable to store uploaded result Excel.');
        }
        return $dest;
    }

    public static function getBatchResultStatus(string $batchCode): array
    {
        assert_batch_access($batchCode);
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            "SELECT
                COUNT(CASE WHEN e.exam_status = 'VERIFIED' AND e.application_number NOT LIKE 'PENDING-%' THEN 1 END) AS total_admitted,
                COUNT(CASE WHEN e.exam_status = 'VERIFIED' AND e.application_number NOT LIKE 'PENDING-%' AND r.result_id IS NULL THEN 1 END) AS pending_count,
                COUNT(CASE WHEN e.attempt_no > 1 AND e.exam_status = 'VERIFIED' AND e.application_number NOT LIKE 'PENDING-%' AND r.result_id IS NULL THEN 1 END) AS reappear_pending_count,
                COUNT(CASE WHEN e.attempt_no > 1 AND e.exam_status = 'VERIFIED' AND (e.application_number = '' OR e.application_number LIKE 'PENDING-%') AND r.result_id IS NULL THEN 1 END) AS reappear_awaiting_app_count,
                COUNT(r.result_id) AS uploaded_count
             FROM examination e
             LEFT JOIN result r ON r.exam_id = e.exam_id
             WHERE e.batch_code = :bc"
        );
        $stmt->execute([':bc' => $batchCode]);
        $row = $stmt->fetch() ?: [];
        return [
            'total_admitted' => (int) ($row['total_admitted'] ?? 0),
            'pending_count' => (int) ($row['pending_count'] ?? 0),
            'reappear_pending_count' => (int) ($row['reappear_pending_count'] ?? 0),
            'reappear_awaiting_app_count' => (int) ($row['reappear_awaiting_app_count'] ?? 0),
            'uploaded_count' => (int) ($row['uploaded_count'] ?? 0),
        ];
    }

    /**
     * List verified examination rows that do not yet have a result row (optionally filtered to Attempt #2+ Reappear).
     */
    public static function listPendingResults(?string $batchCode = null, ?bool $reappearOnly = null): array
    {
        $pdo = getDbConnection();
        $params = [];
        $sql = "SELECT e.exam_id, e.reg_no, e.batch_code, e.application_number, e.admit_card_no, e.attempt_no, e.exam_status,
                       s.nielit_reg_no,
                       TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name,
                       c.course_name,
                       CASE WHEN e.application_number <> '' AND e.application_number NOT LIKE 'PENDING-%' THEN 1 ELSE 0 END AS has_app_no
                FROM examination e
                JOIN students s ON s.reg_no = e.reg_no
                JOIN batchcode_master b ON b.batch_code = e.batch_code
                LEFT JOIN course_master c ON c.course_code = b.course_code
                LEFT JOIN result r ON r.exam_id = e.exam_id
                WHERE r.result_id IS NULL
                  AND e.exam_status = 'VERIFIED'";
        if ($batchCode !== null && $batchCode !== '') {
            $sql .= ' AND e.batch_code = :bc';
            $params[':bc'] = $batchCode;
        }
        if ($reappearOnly === true) {
            $sql .= ' AND e.attempt_no > 1';
        } elseif ($reappearOnly === false) {
            $sql .= ' AND e.attempt_no = 1';
        }
        $scoped = scopeMobilizerQuery($sql, $params, 'b');
        $stmt = $pdo->prepare($scoped['sql'] . ' ORDER BY e.batch_code DESC, e.attempt_no DESC, e.reg_no ASC');
        $stmt->execute($scoped['params']);
        return $stmt->fetchAll();
    }

    public static function parseAndValidate(string $filePath, string $batchCode): array
    {
        $batch = assert_batch_access($batchCode);
        $batchStatus = self::getBatchResultStatus($batchCode);
        if ($batchStatus['uploaded_count'] > 0 && $batchStatus['pending_count'] === 0) {
            throw new RuntimeException("Results are already uploaded for all verified candidates in batch {$batchCode}.");
        }
        $spreadsheet = IOFactory::load($filePath);
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        if (count($rows) < 2) {
            throw new RuntimeException('Result Excel contains no data rows.');
        }

        $headers = array_map(static function ($h): string {
            return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(trim((string) $h))) ?? '', '_');
        }, $rows[0]);
        $colIndex = [];
        foreach ($headers as $idx => $name) {
            if ($name !== '') {
                $colIndex[$name] = $idx;
            }
        }

        $nielitRegAliases = [
            'nielit_reg_no', 'nielit_regn_number', 'student_nielit_regn_number',
            'student_nielit_reg_no', 'student_nielit_regn_no', 'regn_number',
        ];
        $hasNielitRegCol = false;
        foreach ($nielitRegAliases as $a) {
            if (isset($colIndex[$a])) {
                $hasNielitRegCol = true;
                break;
            }
        }
        if (!$hasNielitRegCol) {
            throw new RuntimeException(
                'Result Excel must contain the Student NIELIT Regn Number (nielit_reg_no) column. Detected headers: '
                . implode(', ', array_keys($colIndex))
            );
        }

        $pdo = getDbConnection();
        $examStmt = $pdo->prepare(
            "SELECT e.exam_id, e.reg_no, e.application_number, e.attempt_no, e.exam_status,
                    s.nielit_reg_no,
                    TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name, s.biometric_status,
                    r.result_id AS existing_result_id
             FROM examination e
             JOIN students s ON s.reg_no = e.reg_no
             LEFT JOIN result r ON r.exam_id = e.exam_id
             WHERE e.batch_code = :bc
             ORDER BY e.attempt_no DESC, e.reg_no ASC"
        );
        $examStmt->execute([':bc' => $batchCode]);
        $examRows = $examStmt->fetchAll();

        $byAppNo = [];
        $byNielitReg = [];
        $byNielitAttempt = [];
        $byExamId = [];
        $byRegNo = [];
        $byRegAttempt = [];
        foreach ($examRows as $er) {
            if (!empty($er['application_number']) && !str_starts_with((string) $er['application_number'], 'PENDING-')) {
                $byAppNo[strtoupper((string) $er['application_number'])] = $er;
            }
            $byExamId[strtoupper((string) $er['exam_id'])] = $er;
            $attKey = (string) ((int) $er['attempt_no']);
            if (!empty($er['nielit_reg_no'])) {
                $nrKey = strtoupper((string) $er['nielit_reg_no']);
                $byNielitAttempt[$nrKey . '#' . $attKey] = $er;
                if ($er['existing_result_id'] === null || !isset($byNielitReg[$nrKey])) {
                    $byNielitReg[$nrKey] = $er;
                }
            }
            $rgKey = strtoupper((string) $er['reg_no']);
            $byRegAttempt[$rgKey . '#' . $attKey] = $er;
            if ($er['existing_result_id'] === null || !isset($byRegNo[$rgKey])) {
                $byRegNo[$rgKey] = $er;
            }
        }

        $parsed = [];
        $errors = 0;
        for ($i = 1; $i < count($rows); $i++) {
            $r = $rows[$i];
            if (count(array_filter($r, static fn($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $get = static function (array $aliases) use ($colIndex, $r): string {
                foreach ($aliases as $a) {
                    if (isset($colIndex[$a])) {
                        return trim((string) ($r[$colIndex[$a]] ?? ''));
                    }
                }
                return '';
            };

            $appNo = $get([
                'application_number', 'nielit_exam_application_number', 'exam_application_number',
                'exam_application_id', 'application_no', 'app_no',
            ]);
            $nielitRegNo = $get($nielitRegAliases);
            $examId = $get(['exam_id', 'exid']);
            $regNo = $get(['reg_no', 'regn_no', 'registration_number']);
            $studentName = $get(['student_name', 'full_name', 'name']);
            $statusRaw = strtoupper($get(['result_status', 'pass_fail', 'status', 'result']));
            $statusNorm = match ($statusRaw) {
                'PASSED' => 'PASS',
                'FAILED' => 'FAIL',
                'ABS' => 'ABSENT',
                default => $statusRaw,
            };
            $attemptIn = $get(['attempt_no', 'attempt_number']);

            // Fetch candidate uniquely by application_number, exam_id, or attempt-aware nielit_reg_no / reg_no
            $matched = null;
            $attSuffix = ($attemptIn !== '' && is_numeric($attemptIn)) ? ('#' . (int) $attemptIn) : '';
            if ($appNo !== '' && isset($byAppNo[strtoupper($appNo)])) {
                $matched = $byAppNo[strtoupper($appNo)];
            } elseif ($examId !== '' && isset($byExamId[strtoupper($examId)])) {
                $matched = $byExamId[strtoupper($examId)];
            } elseif ($attSuffix !== '' && $nielitRegNo !== '' && isset($byNielitAttempt[strtoupper($nielitRegNo) . $attSuffix])) {
                $matched = $byNielitAttempt[strtoupper($nielitRegNo) . $attSuffix];
            } elseif ($attSuffix !== '' && $regNo !== '' && isset($byRegAttempt[strtoupper($regNo) . $attSuffix])) {
                $matched = $byRegAttempt[strtoupper($regNo) . $attSuffix];
            } elseif ($nielitRegNo !== '' && isset($byNielitReg[strtoupper($nielitRegNo)])) {
                $matched = $byNielitReg[strtoupper($nielitRegNo)];
            } elseif ($regNo !== '' && isset($byRegNo[strtoupper($regNo)])) {
                $matched = $byRegNo[strtoupper($regNo)];
            }

            $issues = [];
            if ($nielitRegNo === '') {
                $issues[] = 'Student NIELIT Regn Number (nielit_reg_no) is required';
            }
            if ($matched === null) {
                $issues[] = 'Unmatched application_number / nielit_reg_no / exam_id / reg_no in batch';
            } else {
                if (empty($matched['application_number']) || str_starts_with((string) $matched['application_number'], 'PENDING-')) {
                    $issues[] = 'NIELIT Application No is PENDING for ' . $matched['exam_id'] . ' (import in Examination Part 2 first)';
                }
                if ($nielitRegNo !== '' && !empty($matched['nielit_reg_no']) && strcasecmp($nielitRegNo, (string) $matched['nielit_reg_no']) !== 0) {
                    $issues[] = "NIELIT Regn No mismatch ({$nielitRegNo} vs {$matched['nielit_reg_no']})";
                }
                if ($matched['biometric_status'] !== 'VERIFIED') {
                    $issues[] = 'Student biometric status is not VERIFIED';
                }
                if (($matched['exam_status'] ?? 'VERIFIED') !== 'VERIFIED') {
                    $issues[] = 'Candidate exam status is ' . $matched['exam_status'];
                }
                if ($matched['existing_result_id'] !== null) {
                    $issues[] = 'Result already uploaded for ' . $matched['exam_id'];
                }
                if ($studentName !== '' && strcasecmp($studentName, $matched['full_name']) !== 0) {
                    $issues[] = "Name mismatch ({$studentName} vs {$matched['full_name']})";
                }
            }

            if (!in_array($statusNorm, ['PASS', 'FAIL', 'ABSENT'], true)) {
                $issues[] = 'result_status must be PASS, FAIL, or ABSENT';
            }

            $status = $issues === [] ? 'OK' : 'ERROR';
            if ($status === 'ERROR') {
                $errors++;
            }

            $parsed[] = [
                'row_num' => $i + 1,
                'exam_id' => $matched['exam_id'] ?? $examId,
                'reg_no' => $matched['reg_no'] ?? $regNo,
                'nielit_reg_no' => $matched['nielit_reg_no'] ?? $nielitRegNo,
                'application_number' => $matched['application_number'] ?? $appNo,
                'full_name' => $matched['full_name'] ?? $studentName,
                'attempt_no' => $attemptIn !== '' && is_numeric($attemptIn) ? (int) $attemptIn : (int) ($matched['attempt_no'] ?? 1),
                'result_status' => $statusNorm,
                'status' => $status,
                'issues' => $issues,
            ];
        }

        return [
            'batch' => $batch,
            'rows' => $parsed,
            'total' => count($parsed),
            'errors' => $errors,
            'valid_count' => count($parsed) - $errors,
        ];
    }

    /**
     * Transactional commit of results:
     * - PASS -> fee_paid_by='HQ', reappear_flag=0
     * - FAIL/ABSENT -> fee_paid_by='MOBILIZER', reappear_flag=1, increments reappear_count
     */
    public static function commitResults(string $batchCode, array $rows, string $adminUser): array
    {
        $valid = array_values(array_filter($rows, static fn(array $r) => ($r['status'] ?? '') === 'OK'));
        if ($valid === []) {
            throw new RuntimeException('No valid result rows to commit.');
        }

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $failCountStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM result WHERE reg_no = :reg_no AND result_status <> 'PASS' FOR UPDATE"
            );

            $insRes = $pdo->prepare(
                'INSERT INTO result
                 (reg_no, application_number, exam_id,
                  result_status, attempt_no, reappear_flag, reappear_count, fee_paid_by, uploaded_by)
                 VALUES
                 (:reg_no, :app_no, :exam_id,
                  :result_status, :attempt_no, :reappear_flag, :reappear_count, :fee_paid_by, :uploaded_by)'
            );

            $inserted = 0;

            foreach ($valid as $row) {
                $appNo = trim((string) $row['application_number']);

                $failCountStmt->execute([':reg_no' => $row['reg_no']]);
                $priorFails = (int) $failCountStmt->fetchColumn();

                $isPass = $row['result_status'] === 'PASS';
                $reappearCount = $isPass ? $priorFails : ($priorFails + 1);

                $insRes->execute([
                    ':reg_no' => $row['reg_no'],
                    ':app_no' => $appNo,
                    ':exam_id' => $row['exam_id'],
                    ':result_status' => $row['result_status'],
                    ':attempt_no' => $row['attempt_no'],
                    ':reappear_flag' => $isPass ? 0 : 1,
                    ':reappear_count' => $reappearCount,
                    ':fee_paid_by' => $isPass ? 'HQ' : 'MOBILIZER',
                    ':uploaded_by' => $adminUser,
                ]);
                $pdo->lastInsertId();
                $pdo->prepare(
                    'UPDATE examination_history SET result_status = :rs WHERE exam_id = :eid'
                )->execute([
                    ':rs' => $row['result_status'],
                    ':eid' => $row['exam_id'],
                ]);
                $inserted++;
            }

            $pdo->commit();
            return ['inserted' => $inserted];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Direct Reappear Result Entry: Validates pending Attempt #2+ candidates and delegates to commitResults().
     */
    public static function commitManualReappearResults(string $batchCode, array $statusesByExamId, string $adminUser): array
    {
        assert_batch_access($batchCode);
        $pending = self::listPendingResults($batchCode, true);
        $pendingByEid = [];
        foreach ($pending as $row) {
            if ((int) ($row['has_app_no'] ?? 0) === 1) {
                $pendingByEid[(string) $row['exam_id']] = $row;
            }
        }

        $rowsToCommit = [];
        foreach ($statusesByExamId as $examId => $rawStatus) {
            $status = strtoupper(trim((string) $rawStatus));
            if ($status === '') {
                continue;
            }
            if (!in_array($status, ['PASS', 'FAIL', 'ABSENT'], true)) {
                throw new InvalidArgumentException("Invalid result status '{$status}' for {$examId}.");
            }
            $examId = trim((string) $examId);
            if (!isset($pendingByEid[$examId])) {
                throw new RuntimeException("Candidate {$examId} is not ready for reappear result entry (verify App No and ensure result is not already entered).");
            }
            $p = $pendingByEid[$examId];
            $rowsToCommit[] = [
                'status' => 'OK',
                'exam_id' => $p['exam_id'],
                'reg_no' => $p['reg_no'],
                'application_number' => $p['application_number'],
                'attempt_no' => (int) $p['attempt_no'],
                'result_status' => $status,
            ];
        }

        if ($rowsToCommit === []) {
            throw new InvalidArgumentException('Select PASS, FAIL, or ABSENT for at least one reappear candidate.');
        }

        return self::commitResults($batchCode, $rowsToCommit, $adminUser);
    }

    public static function listResults(?string $batchCode = null, ?string $statusFilter = null, ?string $attemptMode = null): array
    {
        $pdo = getDbConnection();
        $params = [];
        $sql = "SELECT r.*, s.nielit_reg_no,
                       TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name,
                       s.batch_code, b.mobcode, b.course_code,
                       c.course_name, c.duration, d.district_name, m.pro_name AS mobilizer_name
                FROM result r
                JOIN students s ON s.reg_no = r.reg_no
                JOIN batchcode_master b ON b.batch_code = s.batch_code
                LEFT JOIN course_master c ON c.course_code = b.course_code
                LEFT JOIN district_master d ON d.dist_code = b.dist_code
                LEFT JOIN mobilizer m ON m.mobcode = b.mobcode
                WHERE 1=1";

        if ($batchCode !== null && $batchCode !== '') {
            $sql .= ' AND b.batch_code = :bc';
            $params[':bc'] = $batchCode;
        }
        if ($statusFilter !== null && in_array($statusFilter, ['PASS', 'FAIL', 'ABSENT'], true)) {
            $sql .= ' AND r.result_status = :rs';
            $params[':rs'] = $statusFilter;
        }
        if ($attemptMode === 'first') {
            $sql .= ' AND r.attempt_no = 1';
        } elseif ($attemptMode === 'reappear') {
            $sql .= ' AND r.attempt_no > 1';
        }

        $scoped = scopeMobilizerQuery($sql, $params, 'b');
        $stmt = $pdo->prepare($scoped['sql'] . ' ORDER BY r.uploaded_at DESC, r.reg_no ASC');
        $stmt->execute($scoped['params']);
        return $stmt->fetchAll();
    }

    /**
     * Aggregated Batch, Course-wise, Mobilizer-wise, and District-wise pass/fail summaries.
     */
    public static function getSummaries(): array
    {
        $pdo = getDbConnection();

        $runAgg = static function (string $groupCols, string $selectCols, string $orderCols) use ($pdo): array {
            $sql = "SELECT {$selectCols},
                           COUNT(r.result_id) AS appeared,
                           SUM(CASE WHEN r.result_status = 'PASS' THEN 1 ELSE 0 END) AS passed,
                           SUM(CASE WHEN r.result_status = 'FAIL' THEN 1 ELSE 0 END) AS failed,
                           SUM(CASE WHEN r.result_status = 'ABSENT' THEN 1 ELSE 0 END) AS absent
                    FROM result r
                    JOIN students s ON s.reg_no = r.reg_no
                    JOIN batchcode_master b ON b.batch_code = s.batch_code
                    JOIN course_master c ON c.course_code = b.course_code
                    JOIN mobilizer m ON m.mobcode = b.mobcode
                    JOIN district_master d ON d.dist_code = b.dist_code
                    WHERE 1=1";
            $scoped = scopeMobilizerQuery($sql, [], 'b');
            $final = $scoped['sql'] . " GROUP BY {$groupCols} ORDER BY {$orderCols}";
            $stmt = $pdo->prepare($final);
            $stmt->execute($scoped['params']);
            return $stmt->fetchAll();
        };

        return [
            'by_batch' => $runAgg('b.batch_code, c.course_name, m.pro_name', 'b.batch_code, c.course_name, m.pro_name AS mobilizer_name', 'b.batch_code DESC'),
            'by_course' => $runAgg('c.course_code, c.course_name', 'c.course_code, c.course_name', 'c.course_code ASC'),
            'by_mobilizer' => $runAgg('m.mobcode, m.pro_name', 'm.mobcode, m.pro_name AS mobilizer_name', 'm.mobcode ASC'),
            'by_district' => $runAgg('d.dist_code, d.district_name', 'd.dist_code, d.district_name', 'd.district_name ASC'),
        ];
    }

    public static function outputSampleTemplate(string $batchCode = ''): never
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Exam Results');
        $sheet->fromArray([
            'application_number', 'nielit_reg_no', 'exam_id', 'reg_no', 'student_name', 'result_status', 'attempt_no'
        ], null, 'A1');

        if ($batchCode !== '') {
            $pending = getDbConnection()->prepare(
                "SELECT e.application_number, s.nielit_reg_no, e.exam_id, e.reg_no,
                        TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name, e.attempt_no
                 FROM examination e
                 JOIN students s ON s.reg_no = e.reg_no
                 LEFT JOIN result r ON r.exam_id = e.exam_id
                 WHERE e.batch_code = :bc
                   AND e.exam_status = 'VERIFIED'
                   AND e.application_number NOT LIKE 'PENDING-%'
                   AND r.result_id IS NULL
                 ORDER BY e.reg_no ASC"
            );
            $pending->execute([':bc' => $batchCode]);
            $rNum = 2;
            foreach ($pending->fetchAll() as $row) {
                $sheet->fromArray([
                    $row['application_number'], $row['nielit_reg_no'] ?? '', $row['exam_id'], $row['reg_no'],
                    $row['full_name'], 'PASS', $row['attempt_no']
                ], null, 'A' . $rNum++);
            }
        } else {
            $sheet->fromArray([
                'EOIT0127082174', '1981571', 'EID-040101811202601001', '040101811202601/001',
                'Ananya Chatterjee', 'PASS', 1
            ], null, 'A2');
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="exam_result_template.xlsx"');
        header('Cache-Control: max-age=0');
        (new Xlsx($spreadsheet))->save('php://output');
        exit;
    }
}
