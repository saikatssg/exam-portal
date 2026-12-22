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
    public const EXAM_STATUSES = ['VERIFIED', 'PENDING', 'REJECTED'];

    /**
     * Eligible 1st-attempt candidates (biometric VERIFIED, not yet in examination).
     */
    public static function listEligibleStudents(string $batchCode): array
    {
        assert_batch_access($batchCode);
        $pdo = getDbConnection();

        $stmt = $pdo->prepare(
            "SELECT s.reg_no,
                    TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name,
                    s.father_name, s.mother_name, s.dob, s.gender, s.mobile, s.biometric_status
             FROM students s
             LEFT JOIN examination e ON e.reg_no = s.reg_no
             WHERE s.batch_code = :bc
               AND s.biometric_status = 'VERIFIED'
               AND s.reg_status = 'REGISTERED'
               AND e.exam_id IS NULL
             ORDER BY s.reg_no ASC"
        );
        $stmt->execute([':bc' => $batchCode]);
        return $stmt->fetchAll();
    }

    /**
     * Current/all examination rows with student, course, and result metadata.
     */
    public static function listExaminationRows(?string $batchCode = null, ?int $attemptFilter = null, bool $onlyOriginalAppeared = false): array
    {
        $pdo = getDbConnection();
        $params = [];
        $sql = "SELECT e.*,
                       TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name,
                       s.nielit_reg_no, s.father_name, s.mother_name, s.dob, s.gender, s.mobile, s.biometric_status,
                       b.mobcode, c.course_name, c.duration, d.district_name,
                       r.result_id, r.result_status
                FROM examination e
                JOIN students s ON s.reg_no = e.reg_no
                JOIN batchcode_master b ON b.batch_code = e.batch_code
                LEFT JOIN course_master c ON c.course_code = b.course_code
                LEFT JOIN district_master d ON d.dist_code = b.dist_code
                LEFT JOIN result r ON r.exam_id = e.exam_id
                WHERE 1=1";

        if ($batchCode !== null && $batchCode !== '') {
            $sql .= ' AND e.batch_code = :bc';
            $params[':bc'] = $batchCode;
        }
        if ($attemptFilter === 1) {
            $sql .= ' AND e.attempt_no = 1';
        } elseif ($attemptFilter !== null && $attemptFilter > 1) {
            $sql .= ' AND e.attempt_no > 1';
        }
        if ($onlyOriginalAppeared) {
            $sql .= " AND e.exam_status = 'VERIFIED' AND e.application_number <> '' AND e.application_number NOT LIKE 'PENDING-%'";
        }

        $scoped = scopeMobilizerQuery($sql, $params, 'b');
        $stmt = $pdo->prepare($scoped['sql'] . ' ORDER BY e.batch_code DESC, e.attempt_no ASC, e.reg_no ASC');
        $stmt->execute($scoped['params']);
        return $stmt->fetchAll();
    }

    /**
     * Part 1: Auto-generate Exam IDs for all verified, unadmitted students in a batch (no manual selection needed).
     */
    public static function generateBatchExamIds(string $batchCode, string $adminUser): array
    {
        assert_batch_access($batchCode);
        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $eligible = self::listEligibleStudents($batchCode);
            if ($eligible === []) {
                throw new RuntimeException('No new biometric-VERIFIED students awaiting 1st-attempt Exam ID generation in this batch.');
            }

            $ins = $pdo->prepare(
                "INSERT INTO examination (exam_id, reg_no, application_number, batch_code, attempt_no, exam_status, applied_by)
                 VALUES (:exam_id, :reg_no, :app_no, :batch_code, 1, 'VERIFIED', :applied_by)"
            );

            $created = [];
            foreach ($eligible as $st) {
                $parts = explode('/', $st['reg_no']);
                $seq = (int) end($parts);
                $examId = format_exam_id($batchCode, $seq, 1);

                $ins->execute([
                    ':exam_id' => $examId,
                    ':reg_no' => $st['reg_no'],
                    ':app_no' => 'PENDING-' . $examId,
                    ':batch_code' => $batchCode,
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

    /**
     * Part 1: Pre-export dropdown verification (VERIFIED / PENDING / REJECTED) per candidate.
     */
    public static function updateExamStatus(string $examId, string $examStatus, string $adminUser): void
    {
        if (!in_array($examStatus, self::EXAM_STATUSES, true)) {
            throw new InvalidArgumentException('Invalid exam status. Allowed: VERIFIED, PENDING, REJECTED.');
        }

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE examination SET exam_status = :st WHERE exam_id = :eid');
            $stmt->execute([':st' => $examStatus, ':eid' => $examId]);
            if ($stmt->rowCount() === 0) {
                $chk = $pdo->prepare('SELECT 1 FROM examination WHERE exam_id = :eid');
                $chk->execute([':eid' => $examId]);
                if (!$chk->fetchColumn()) {
                    throw new RuntimeException('Examination record not found.');
                }
            }
            $pdo->prepare('UPDATE examination_history SET exam_status = :st WHERE exam_id = :eid')
                ->execute([':st' => $examStatus, ':eid' => $examId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function updateApplicationNumber(string $examId, string $appNo, string $adminUser): void
    {
        $appNo = trim($appNo);
        if ($appNo === '') {
            throw new InvalidArgumentException('NIELIT Exam Application Number cannot be empty.');
        }

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE examination SET application_number = :app_no WHERE exam_id = :exam_id');
            $stmt->execute([':app_no' => $appNo, ':exam_id' => $examId]);
            $pdo->prepare('UPDATE examination_history SET application_number = :app_no WHERE exam_id = :exam_id')
                ->execute([':app_no' => $appNo, ':exam_id' => $examId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Part 1 Export: Verified exam candidates Excel template with blank/editable application_number (NO roll_number).
     */
    public static function exportCandidateApplicationSheetXlsx(string $batchCode): never
    {
        assert_batch_access($batchCode);
        $rows = array_values(array_filter(
            self::listExaminationRows($batchCode),
            static fn(array $r): bool => $r['exam_status'] === 'VERIFIED' && $r['result_id'] === null
        ));

        $data = array_map(static function (array $row): array {
            $appNo = str_starts_with((string) $row['application_number'], 'PENDING-') ? '' : (string) $row['application_number'];
            return [
                $row['exam_id'],
                $row['reg_no'],
                $row['nielit_reg_no'] ?? '',
                $row['full_name'],
                $row['father_name'] ?? '',
                $row['dob'] ?? '',
                $row['attempt_no'],
                $row['exam_status'],
                $appNo,
            ];
        }, $rows);

        self::streamXlsx(
            'exam_candidates_' . batch_code_compact($batchCode) . '.xlsx',
            'Exam Candidates',
            ['exam_id', 'reg_no', 'nielit_reg_no', 'student_name', 'father_name', 'dob', 'attempt_no', 'exam_status', 'application_number'],
            $data
        );
    }

    /**
     * Part 1 Parse & Preview: Validates uploaded Excel with exam application numbers before DB commit.
     */
    public static function parseApplicationNumbersExcel(array $file, string $batchCode = ''): array
    {
        if ($batchCode !== '') {
            assert_batch_access($batchCode);
        }
        $rows = self::readUploadedXlsxRows($file, 'app_');
        $colIndex = self::parseColIndex($rows[0]);

        $keyAliases = ['exam_id', 'exid', 'reg_no', 'registration_no', 'regn_no', 'nielit_reg_no', 'nielit_regn_number'];
        $appAliases = [
            'application_number', 'application_no', 'exam_application_number', 'exam_application_id',
            'nielit_exam_application_number', 'nielit_exam_application_id', 'nielit_application_number',
            'nielit_application_no', 'application_id', 'app_no', 'app_number',
        ];

        $hasKeyCol = self::hasAnyColumn($colIndex, $keyAliases);
        $hasAppCol = self::hasAnyColumn($colIndex, $appAliases);
        if (!$hasKeyCol || !$hasAppCol) {
            throw new RuntimeException(
                'Excel must contain a candidate column (exam_id / reg_no / nielit_reg_no) and an application_number column. Detected headers: '
                . implode(', ', array_keys($colIndex))
            );
        }

        $pdo = getDbConnection();
        $params = [];
        $sql = "SELECT e.exam_id, e.reg_no, e.batch_code, e.attempt_no, e.exam_status, e.application_number,
                       s.nielit_reg_no,
                       TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name
                FROM examination e
                JOIN students s ON s.reg_no = e.reg_no
                JOIN batchcode_master b ON b.batch_code = e.batch_code
                WHERE 1=1";
        if ($batchCode !== '') {
            $sql .= ' AND e.batch_code = :bc';
            $params[':bc'] = $batchCode;
        }
        $scoped = scopeMobilizerQuery($sql, $params, 'b');
        $stmt = $pdo->prepare($scoped['sql'] . ' ORDER BY e.attempt_no DESC');
        $stmt->execute($scoped['params']);
        $examRows = $stmt->fetchAll();

        $byExamId = [];
        $byRegNo = [];
        $byNielitReg = [];
        $usedAppNos = [];
        foreach ($examRows as $er) {
            $byExamId[strtoupper((string) $er['exam_id'])] = $er;
            if (!isset($byRegNo[strtoupper((string) $er['reg_no'])])) {
                $byRegNo[strtoupper((string) $er['reg_no'])] = $er;
            }
            if (!empty($er['nielit_reg_no']) && !isset($byNielitReg[strtoupper((string) $er['nielit_reg_no'])])) {
                $byNielitReg[strtoupper((string) $er['nielit_reg_no'])] = $er;
            }
            if (!empty($er['application_number']) && !str_starts_with((string) $er['application_number'], 'PENDING-')) {
                $usedAppNos[strtoupper((string) $er['application_number'])] = $er['exam_id'];
            }
        }

        $seenApps = [];
        $parsed = [];
        $validCount = 0;
        $errorCount = 0;

        for ($i = 1; $i < count($rows); $i++) {
            $r = $rows[$i];
            if (count(array_filter($r, static fn($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $examIdIn = self::pickCell($r, $colIndex, ['exam_id', 'exid']);
            $regNoIn = self::pickCell($r, $colIndex, ['reg_no', 'registration_no', 'regn_no']);
            $nielitRegIn = self::pickCell($r, $colIndex, ['nielit_reg_no', 'nielit_regn_number']);
            $appNo = self::pickCell($r, $colIndex, $appAliases);

            $matched = null;
            if ($examIdIn !== '' && isset($byExamId[strtoupper($examIdIn)])) {
                $matched = $byExamId[strtoupper($examIdIn)];
            } elseif ($regNoIn !== '' && isset($byRegNo[strtoupper($regNoIn)])) {
                $matched = $byRegNo[strtoupper($regNoIn)];
            } elseif ($nielitRegIn !== '' && isset($byNielitReg[strtoupper($nielitRegIn)])) {
                $matched = $byNielitReg[strtoupper($nielitRegIn)];
            }

            $issues = [];
            if ($matched === null) {
                $issues[] = 'No matching examination record found' . ($batchCode !== '' ? " in batch {$batchCode}" : '');
            } elseif ($matched['exam_status'] !== 'VERIFIED') {
                $issues[] = 'Exam status is ' . $matched['exam_status'] . ' (must be VERIFIED)';
            }

            if ($appNo === '' || str_starts_with(strtoupper($appNo), 'PENDING-')) {
                $issues[] = 'Missing / blank application_number';
            } else {
                $appUpper = strtoupper($appNo);
                if (isset($seenApps[$appUpper])) {
                    $issues[] = "Duplicate application_number in Excel ({$appNo})";
                } elseif (isset($usedAppNos[$appUpper]) && ($matched === null || $usedAppNos[$appUpper] !== $matched['exam_id'])) {
                    $issues[] = "Application number already assigned to {$usedAppNos[$appUpper]}";
                }
                $seenApps[$appUpper] = true;
            }

            $status = $issues === [] ? 'OK' : 'ERROR';
            if ($status === 'OK') {
                $validCount++;
            } else {
                $errorCount++;
            }

            $parsed[] = [
                'row_num' => $i + 1,
                'exam_id' => $matched['exam_id'] ?? $examIdIn,
                'reg_no' => $matched['reg_no'] ?? $regNoIn,
                'batch_code' => $matched['batch_code'] ?? $batchCode,
                'full_name' => $matched['full_name'] ?? self::pickCell($r, $colIndex, ['student_name', 'full_name', 'name']),
                'exam_status' => $matched['exam_status'] ?? '-',
                'application_number' => $appNo,
                'status' => $status,
                'issues' => $issues,
            ];
        }

        return [
            'batch_code' => $batchCode,
            'rows' => $parsed,
            'total' => count($parsed),
            'valid_count' => $validCount,
            'error_count' => $errorCount,
        ];
    }

    /**
     * Part 1 Commit: Saves validated application numbers into examination & examination_history inside a PDO transaction.
     */
    public static function commitApplicationNumbersExcel(array $parsedRows, string $adminUser): array
    {
        $valid = array_values(array_filter($parsedRows, static fn(array $r): bool => ($r['status'] ?? '') === 'OK'));
        if ($valid === []) {
            throw new RuntimeException('No valid rows found in Excel to import.');
        }

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $updExam = $pdo->prepare(
                "UPDATE examination SET application_number = :app_no
                 WHERE exam_id = :eid AND exam_status = 'VERIFIED'"
            );
            $updHist = $pdo->prepare(
                'UPDATE examination_history SET application_number = :app_no WHERE exam_id = :eid'
            );

            $updated = 0;
            foreach ($valid as $row) {
                if (!empty($row['batch_code'])) {
                    assert_batch_access((string) $row['batch_code']);
                }
                $updExam->execute([
                    ':app_no' => $row['application_number'],
                    ':eid' => $row['exam_id'],
                ]);
                if ($updExam->rowCount() > 0) {
                    $updated++;
                    $updHist->execute([
                        ':app_no' => $row['application_number'],
                        ':eid' => $row['exam_id'],
                    ]);
                }
            }

            $pdo->commit();
            return [
                'updated' => $updated,
                'skipped' => count($parsedRows) - count($valid),
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Part 1 Direct Import: Parses and commits application numbers from .xlsx in one call.
     */
    public static function importApplicationNumbersExcel(array $file, string $batchCode, string $adminUser): array
    {
        $preview = self::parseApplicationNumbersExcel($file, $batchCode);
        if ($preview['valid_count'] === 0) {
            $sampleErr = $preview['rows'][0]['issues'][0] ?? 'No matching VERIFIED candidate rows with valid application_number found.';
            throw new RuntimeException('Import aborted (0 valid rows): ' . $sampleErr);
        }
        $res = self::commitApplicationNumbersExcel($preview['rows'], $adminUser);
        return [
            'updated' => $res['updated'],
            'skipped' => $res['skipped'],
        ];
    }

    /**
     * Part 2: Reappear candidates list (latest result FAIL or ABSENT, no active pending reappear exam row).
     */
    public static function listReappearCandidates(?string $batchCode = null): array
    {
        $pdo = getDbConnection();
        $params = [];
        $sql = "SELECT s.reg_no, s.nielit_reg_no,
                       TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name,
                       s.father_name, s.mobile, s.batch_code,
                       b.mobcode, c.course_name, d.district_name,
                       e_last.exam_id AS prev_exam_id,
                       e_last.application_number AS prev_application_number,
                       e_last.admit_card_no AS prev_admit_card_no,
                       e_last.attempt_no AS prev_attempt_no,
                       e_last.exam_applied_at AS last_exam_applied_at,
                       r_last.result_status AS last_result_status,
                       r_last.uploaded_at AS last_result_at,
                       (SELECT COUNT(*) FROM examination e_cnt WHERE e_cnt.reg_no = s.reg_no) AS total_attempts
                FROM students s
                JOIN batchcode_master b ON b.batch_code = s.batch_code
                LEFT JOIN course_master c ON c.course_code = b.course_code
                LEFT JOIN district_master d ON d.dist_code = b.dist_code
                JOIN examination e_last ON e_last.reg_no = s.reg_no
                  AND e_last.attempt_no = (SELECT MAX(e2.attempt_no) FROM examination e2 WHERE e2.reg_no = s.reg_no)
                JOIN result r_last ON r_last.exam_id = e_last.exam_id
                WHERE s.biometric_status = 'VERIFIED'
                  AND s.reg_status = 'REGISTERED'
                  AND r_last.result_status IN ('FAIL', 'ABSENT')";

        if ($batchCode !== null && $batchCode !== '') {
            $sql .= ' AND s.batch_code = :bc';
            $params[':bc'] = $batchCode;
        }

        $scoped = scopeMobilizerQuery($sql, $params, 'b');
        $stmt = $pdo->prepare($scoped['sql'] . ' ORDER BY s.batch_code DESC, s.reg_no ASC');
        $stmt->execute($scoped['params']);
        return $stmt->fetchAll();
    }

    /**
     * Part 2 Action: Archive previous appearance record to examination_history and create new reappear examination row.
     */
    public static function createReappearApplication(string $regNo, string $newAppNo, string $adminUser): string
    {
        $regNo = trim($regNo);
        $newAppNo = trim($newAppNo);
        if ($regNo === '') {
            throw new InvalidArgumentException('Student registration number is required.');
        }

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $prevStmt = $pdo->prepare(
                "SELECT e.*, r.result_status
                 FROM examination e
                 LEFT JOIN result r ON r.exam_id = e.exam_id
                 WHERE e.reg_no = :reg_no
                 ORDER BY e.attempt_no DESC
                 LIMIT 1 FOR UPDATE"
            );
            $prevStmt->execute([':reg_no' => $regNo]);
            $prev = $prevStmt->fetch();
            if (!$prev) {
                throw new RuntimeException("No prior examination record found for {$regNo}.");
            }
            if (!in_array((string) ($prev['result_status'] ?? ''), ['FAIL', 'ABSENT'], true)) {
                throw new RuntimeException("Candidate {$regNo} is not eligible for reappear (must have FAIL or ABSENT on latest attempt).");
            }

            assert_batch_access($prev['batch_code']);

            // Save previous appear application record into examination_history before adding new attempt
            self::upsertHistorySnapshot($pdo, $prev, $adminUser, 'ARCHIVED_ON_REAPPEAR');

            $nextAttempt = ((int) $prev['attempt_no']) + 1;
            $parts = explode('/', $regNo);
            $seq = (int) end($parts);
            $newExamId = format_exam_id($prev['batch_code'], $seq, $nextAttempt);
            $appToStore = $newAppNo !== '' ? $newAppNo : ('PENDING-' . $newExamId);

            $ins = $pdo->prepare(
                "INSERT INTO examination (exam_id, reg_no, application_number, batch_code, attempt_no, exam_status, applied_by)
                 VALUES (:exam_id, :reg_no, :app_no, :batch_code, :attempt_no, 'VERIFIED', :applied_by)"
            );
            $ins->execute([
                ':exam_id' => $newExamId,
                ':reg_no' => $regNo,
                ':app_no' => $appToStore,
                ':batch_code' => $prev['batch_code'],
                ':attempt_no' => $nextAttempt,
                ':applied_by' => $adminUser,
            ]);

            $pdo->commit();
            return $newExamId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Part 2 Trace: Read previous/reappear appearance & admit card history ordered by student & attempt.
     */
    public static function listExaminationHistory(?string $batchCode = null, ?string $regNo = null): array
    {
        $pdo = getDbConnection();
        $params = [];
        $sql = "SELECT h.*,
                       TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name,
                       b.mobcode, c.course_name
                FROM examination_history h
                JOIN students s ON s.reg_no = h.reg_no
                JOIN batchcode_master b ON b.batch_code = h.batch_code
                LEFT JOIN course_master c ON c.course_code = b.course_code
                WHERE 1=1";

        if ($batchCode !== null && $batchCode !== '') {
            $sql .= ' AND h.batch_code = :bc';
            $params[':bc'] = $batchCode;
        }
        if ($regNo !== null && $regNo !== '') {
            $sql .= ' AND h.reg_no = :reg_no';
            $params[':reg_no'] = $regNo;
        }

        $scoped = scopeMobilizerQuery($sql, $params, 'b');
        $stmt = $pdo->prepare($scoped['sql'] . ' ORDER BY h.archived_at DESC, h.reg_no ASC, h.attempt_no DESC');
        $stmt->execute($scoped['params']);
        return $stmt->fetchAll();
    }

    /**
     * Part 2 Summary: Appearance & Reappear counts for selected batch (or all batches).
     */
    public static function getBatchAppearanceStats(?string $batchCode = null): array
    {
        $pdo = getDbConnection();
        $params = [];
        $whereBc = '';
        if ($batchCode !== null && $batchCode !== '') {
            $whereBc = ' AND b.batch_code = :bc';
            $params[':bc'] = $batchCode;
        }

        $sql = "SELECT
                    COUNT(DISTINCT s.reg_no) AS registered,
                    COUNT(DISTINCT CASE WHEN e.exam_status = 'VERIFIED' THEN e.reg_no END) AS appeared_candidates,
                    COUNT(DISTINCT CASE WHEN e.attempt_no = 1 AND e.exam_status = 'VERIFIED' THEN e.exam_id END) AS first_appeared,
                    COUNT(DISTINCT CASE WHEN e.attempt_no > 1 THEN e.exam_id END) AS reappear_attempts,
                    COUNT(DISTINCT CASE WHEN r.result_status = 'PASS' THEN r.reg_no END) AS passed,
                    COUNT(DISTINCT CASE WHEN r.result_status IN ('FAIL', 'ABSENT') THEN r.result_id END) AS fail_absent_results
                FROM batchcode_master b
                LEFT JOIN students s ON s.batch_code = b.batch_code
                LEFT JOIN examination e ON e.reg_no = s.reg_no
                LEFT JOIN result r ON r.exam_id = e.exam_id
                WHERE 1=1 {$whereBc}";

        $scoped = scopeMobilizerQuery($sql, $params, 'b');
        $stmt = $pdo->prepare($scoped['sql']);
        $stmt->execute($scoped['params']);
        $row = $stmt->fetch() ?: [];
        return [
            'registered' => (int) ($row['registered'] ?? 0),
            'appeared_candidates' => (int) ($row['appeared_candidates'] ?? 0),
            'first_appeared' => (int) ($row['first_appeared'] ?? 0),
            'reappear_attempts' => (int) ($row['reappear_attempts'] ?? 0),
            'passed' => (int) ($row['passed'] ?? 0),
            'fail_absent_results' => (int) ($row['fail_absent_results'] ?? 0),
        ];
    }

    /**
     * Part 2 Drilldown: Full candidate profile + complete attempt history with results.
     */
    public static function getCandidateAttemptDetails(string $regNo): array
    {
        $regNo = trim($regNo);
        $pdo = getDbConnection();

        $stuStmt = $pdo->prepare(
            "SELECT s.*,
                    TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name,
                    b.mobcode, b.start_date, b.end_date,
                    c.course_name, c.duration, d.district_name AS batch_district,
                    (SELECT m.pro_name FROM mobilizer m WHERE m.mobcode = b.mobcode LIMIT 1) AS mobilizer_name
             FROM students s
             JOIN batchcode_master b ON b.batch_code = s.batch_code
             LEFT JOIN course_master c ON c.course_code = b.course_code
             LEFT JOIN district_master d ON d.dist_code = b.dist_code
             WHERE s.reg_no = :reg_no
             LIMIT 1"
        );
        $stuStmt->execute([':reg_no' => $regNo]);
        $student = $stuStmt->fetch();
        if (!$student) {
            throw new RuntimeException("Candidate {$regNo} not found.");
        }
        assert_batch_access($student['batch_code']);

        $attStmt = $pdo->prepare(
            "SELECT e.attempt_no, e.exam_id, e.application_number, e.admit_card_no, e.roll_number,
                    e.exam_status, e.exam_applied_at,
                    r.result_status, r.fee_paid_by, r.uploaded_at, r.reappear_count
             FROM examination e
             LEFT JOIN result r ON r.exam_id = e.exam_id
             WHERE e.reg_no = :reg_no
             ORDER BY e.attempt_no ASC"
        );
        $attStmt->execute([':reg_no' => $regNo]);
        $attempts = $attStmt->fetchAll();

        $histStmt = $pdo->prepare(
            'SELECT attempt_no, exam_id, application_number, admit_card_no, roll_number,
                    exam_status, result_status, action_note, archived_at
             FROM examination_history
             WHERE reg_no = :reg_no
             ORDER BY attempt_no ASC'
        );
        $histStmt->execute([':reg_no' => $regNo]);
        $history = $histStmt->fetchAll();

        return [
            'student' => $student,
            'total_attempts' => count($attempts),
            'attempts' => $attempts,
            'history' => $history,
        ];
    }

    /**
     * Part 3 Export: Template for entering Admit Card numbers for verified candidates with Application IDs.
     */
    public static function exportAdmitCardTemplateXlsx(string $batchCode): never
    {
        assert_batch_access($batchCode);
        $rows = self::listExaminationRows($batchCode, null, true);

        $data = array_map(static fn(array $row): array => [
            $row['exam_id'],
            $row['reg_no'],
            $row['full_name'],
            $row['application_number'],
            $row['attempt_no'],
            $row['admit_card_no'] ?? '',
            $row['roll_number'] ?? '',
        ], $rows);

        self::streamXlsx(
            'admit_card_import_' . batch_code_compact($batchCode) . '.xlsx',
            'Admit Card Numbers',
            ['exam_id', 'reg_no', 'student_name', 'application_number', 'attempt_no', 'admit_card_no', 'roll_number'],
            $data
        );
    }

    /**
     * Part 3 Import: Import Admit Card numbers (and optional roll_number) into examination AND update examination_history.
     */
    public static function importAdmitCardNumbersExcel(array $file, string $batchCode, string $adminUser): int
    {
        if ($batchCode !== '') {
            assert_batch_access($batchCode);
        }
        $rows = self::readUploadedXlsxRows($file, 'admit_');
        $colIndex = self::parseColIndex($rows[0]);
        $admitAliases = ['admit_card_no', 'admit_card_number', 'admit_card', 'admit_no'];
        if (!self::hasAnyColumn($colIndex, $admitAliases)) {
            throw new RuntimeException('Missing admit_card_no column in uploaded Excel. Detected headers: ' . implode(', ', array_keys($colIndex)));
        }

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $findSql = "SELECT e.*, r.result_status
                        FROM examination e
                        JOIN students s ON s.reg_no = e.reg_no
                        LEFT JOIN result r ON r.exam_id = e.exam_id
                        WHERE (e.exam_id = :eid OR e.application_number = :app_no OR e.reg_no = :reg_no OR s.nielit_reg_no = :nielit_reg_no)";
            if ($batchCode !== '') {
                $findSql .= ' AND e.batch_code = :bc';
            }
            $findSql .= ' ORDER BY e.attempt_no DESC LIMIT 1 FOR UPDATE';

            $findStmt = $pdo->prepare($findSql);
            $updStmt = $pdo->prepare(
                'UPDATE examination SET admit_card_no = :admit_no, roll_number = COALESCE(:roll_no, roll_number) WHERE exam_id = :eid'
            );

            $updated = 0;
            for ($i = 1; $i < count($rows); $i++) {
                $r = $rows[$i];
                $examId = self::pickCell($r, $colIndex, ['exam_id', 'exid']);
                $appNo = self::pickCell($r, $colIndex, ['application_number', 'application_no', 'exam_application_number', 'exam_application_id', 'application_id']);
                $regNo = self::pickCell($r, $colIndex, ['reg_no', 'registration_no', 'regn_no']);
                $nielitRegNo = self::pickCell($r, $colIndex, ['nielit_reg_no', 'nielit_regn_number']);
                $admitNo = self::pickCell($r, $colIndex, $admitAliases);
                $rollNo = self::pickCell($r, $colIndex, ['roll_number', 'roll_no', 'roll']);
                if (($examId === '' && $appNo === '' && $regNo === '' && $nielitRegNo === '') || $admitNo === '') {
                    continue;
                }

                $findParams = [
                    ':eid' => $examId,
                    ':app_no' => $appNo,
                    ':reg_no' => $regNo,
                    ':nielit_reg_no' => $nielitRegNo,
                ];
                if ($batchCode !== '') {
                    $findParams[':bc'] = $batchCode;
                }
                $findStmt->execute($findParams);
                $existing = $findStmt->fetch();
                if (!$existing || $existing['exam_status'] !== 'VERIFIED') {
                    continue;
                }
                assert_batch_access($existing['batch_code']);

                $updStmt->execute([
                    ':admit_no' => $admitNo,
                    ':roll_no' => $rollNo !== '' ? $rollNo : null,
                    ':eid' => $existing['exam_id'],
                ]);
                $existing['admit_card_no'] = $admitNo;
                if ($rollNo !== '') {
                    $existing['roll_number'] = $rollNo;
                }
                self::upsertHistorySnapshot($pdo, $existing, $adminUser, 'ADMIT_CARD_IMPORTED');
                $updated++;
            }

            $pdo->commit();
            return $updated;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Part 1 Final Export: Original Appeared Candidate List WITHOUT Admit Card No (includes Roll Number).
     */
    public static function exportOriginalAppearedWithoutAdmitXlsx(?string $batchCode = null): never
    {
        if ($batchCode !== null && $batchCode !== '') {
            assert_batch_access($batchCode);
        }
        $rows = self::listExaminationRows($batchCode ?: null, null, true);

        $data = array_map(static fn(array $row): array => [
            $row['exam_id'],
            $row['reg_no'],
            $row['nielit_reg_no'] ?? '',
            $row['full_name'],
            $row['batch_code'],
            $row['application_number'],
            $row['roll_number'] ?? '',
            $row['attempt_no'],
            $row['exam_status'],
        ], $rows);

        $suffix = ($batchCode !== null && $batchCode !== '') ? batch_code_compact($batchCode) : 'all_batches';
        self::streamXlsx(
            'final_appeared_list_' . $suffix . '.xlsx',
            'Final Appeared List',
            ['exam_id', 'reg_no', 'nielit_reg_no', 'student_name', 'batch_code', 'application_number', 'roll_number', 'attempt_no', 'exam_status'],
            $data
        );
    }

    /**
     * Part 2A Export (.xlsx): Eligible Reappear Candidates (FAIL / ABSENT on latest attempt).
     */
    public static function exportReappearEligibleXlsx(?string $batchCode = null): never
    {
        if ($batchCode !== null && $batchCode !== '') {
            assert_batch_access($batchCode);
        }
        $rows = self::listReappearCandidates($batchCode ?: null);
        $data = array_map(static fn(array $r): array => [
            $r['reg_no'],
            $r['nielit_reg_no'] ?? '',
            $r['full_name'],
            $r['batch_code'],
            $r['course_name'] ?? '',
            $r['prev_exam_id'],
            $r['prev_application_number'],
            $r['prev_attempt_no'],
            $r['total_attempts'],
            $r['last_result_status'],
        ], $rows);

        $suffix = ($batchCode !== null && $batchCode !== '') ? batch_code_compact($batchCode) : 'all_batches';
        self::streamXlsx(
            'reappear_eligible_' . $suffix . '.xlsx',
            'Eligible Reappear',
            ['reg_no', 'nielit_reg_no', 'student_name', 'batch_code', 'course_name', 'last_exam_id', 'last_application_number', 'last_attempt_no', 'total_attempts', 'last_result_status'],
            $data
        );
    }

    /**
     * Part 2A Export (PDF): Eligible Reappear Candidates (FAIL / ABSENT on latest attempt).
     */
    public static function exportReappearEligiblePdf(?string $batchCode = null): never
    {
        $batch = ($batchCode !== null && $batchCode !== '') ? assert_batch_access($batchCode) : null;
        $rows = self::listReappearCandidates($batchCode ?: null);

        $trHtml = '';
        $i = 1;
        foreach ($rows as $r) {
            $trHtml .= '<tr>'
                . '<td>' . ($i++) . '</td>'
                . '<td class="mono">' . e($r['reg_no']) . '</td>'
                . '<td class="mono">' . e($r['nielit_reg_no'] ?? '-') . '</td>'
                . '<td>' . e($r['full_name']) . '</td>'
                . '<td class="mono">' . e($r['prev_exam_id']) . '</td>'
                . '<td class="mono">' . e($r['prev_application_number']) . '</td>'
                . '<td style="text-align:center">' . e((string) $r['total_attempts']) . '</td>'
                . '<td><strong>' . e($r['last_result_status']) . '</strong></td>'
                . '</tr>';
        }

        $html = self::buildReappearPdfHtml(
            'NIELIT KOLKATA — ELIGIBLE REAPPEAR CANDIDATES (FAIL / ABSENT)',
            $batch,
            '<th>#</th><th>Reg No</th><th>NIELIT Regn No</th><th>Candidate Name</th><th>Last Exam ID</th><th>Last Application No</th><th>Attempts</th><th>Last Result</th>',
            $trHtml,
            8,
            'No eligible reappear candidates found.'
        );
        $suffix = ($batchCode !== null && $batchCode !== '') ? batch_code_compact($batchCode) : 'all_batches';
        self::streamPdf($html, 'reappear_eligible_' . $suffix . '.pdf', 'landscape');
    }

    /**
     * Part 2B Export (.xlsx): Active Reappear Queue (Attempt #2+) ready for NIELIT Application No entry/re-import.
     */
    public static function exportReappearQueueXlsx(?string $batchCode = null): never
    {
        if ($batchCode !== null && $batchCode !== '') {
            assert_batch_access($batchCode);
        }
        $rows = self::listExaminationRows($batchCode ?: null, 2);
        $data = array_map(static function (array $row): array {
            $appNo = str_starts_with((string) $row['application_number'], 'PENDING-') ? '' : (string) $row['application_number'];
            return [
                $row['exam_id'],
                $row['reg_no'],
                $row['nielit_reg_no'] ?? '',
                $row['full_name'],
                $row['father_name'] ?? '',
                $row['dob'] ?? '',
                $row['batch_code'],
                $row['attempt_no'],
                $row['exam_status'],
                $appNo,
                $row['admit_card_no'] ?? '',
                $row['result_status'] ?? 'PENDING',
            ];
        }, $rows);

        $suffix = ($batchCode !== null && $batchCode !== '') ? batch_code_compact($batchCode) : 'all_batches';
        self::streamXlsx(
            'reappear_candidates_' . $suffix . '.xlsx',
            'Reappear Candidates',
            ['exam_id', 'reg_no', 'nielit_reg_no', 'student_name', 'father_name', 'dob', 'batch_code', 'attempt_no', 'exam_status', 'application_number', 'admit_card_no', 'result_status'],
            $data
        );
    }

    /**
     * Part 2B Export (PDF): Active Reappear Queue (Attempt #2+).
     */
    public static function exportReappearQueuePdf(?string $batchCode = null): never
    {
        $batch = ($batchCode !== null && $batchCode !== '') ? assert_batch_access($batchCode) : null;
        $rows = self::listExaminationRows($batchCode ?: null, 2);

        $trHtml = '';
        $i = 1;
        foreach ($rows as $r) {
            $appDisplay = str_starts_with((string) $r['application_number'], 'PENDING-') ? 'Pending Import' : $r['application_number'];
            $trHtml .= '<tr>'
                . '<td>' . ($i++) . '</td>'
                . '<td class="mono">' . e($r['exam_id']) . '</td>'
                . '<td class="mono">' . e($r['reg_no']) . '</td>'
                . '<td class="mono">' . e($r['nielit_reg_no'] ?? '-') . '</td>'
                . '<td>' . e($r['full_name']) . '</td>'
                . '<td style="text-align:center">#' . e((string) $r['attempt_no']) . '</td>'
                . '<td class="mono">' . e($appDisplay) . '</td>'
                . '<td class="mono">' . e($r['admit_card_no'] ?: '-') . '</td>'
                . '<td>' . e($r['result_status'] ?: 'Awaiting Result') . '</td>'
                . '</tr>';
        }

        $html = self::buildReappearPdfHtml(
            'NIELIT KOLKATA — REAPPEAR EXAMINATION LIST (ATTEMPT #2+)',
            $batch,
            '<th>#</th><th>Exam ID</th><th>Reg No</th><th>NIELIT Regn No</th><th>Candidate Name</th><th>Attempt</th><th>Application No</th><th>Admit Card No</th><th>Result Status</th>',
            $trHtml,
            9,
            'No reappear queue records found.'
        );
        $suffix = ($batchCode !== null && $batchCode !== '') ? batch_code_compact($batchCode) : 'all_batches';
        self::streamPdf($html, 'reappear_candidates_' . $suffix . '.pdf', 'landscape');
    }

    private static function buildReappearPdfHtml(string $title, ?array $batch, string $theadCols, string $trHtml, int $colspan, string $emptyMsg): string
    {
        $metaHtml = $batch
            ? '<strong>Batch:</strong> ' . e($batch['batch_code']) . ' &nbsp;|&nbsp;
               <strong>Course:</strong> ' . e($batch['course_name']) . ' (' . e((string) $batch['duration']) . ' hrs)<br>
               <strong>Mobilizer:</strong> ' . e($batch['mobilizer_name']) . ' &nbsp;|&nbsp;
               <strong>District:</strong> ' . e($batch['district_name'])
            : '<strong>Scope:</strong> All Accessible Batches';

        return '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#1A2440}
            .hdr{background:#0F2340;color:#fff;padding:12px 16px;border-bottom:4px solid #0A7EA4}
            .hdr h2{margin:0;font-size:15px}
            .meta{margin:10px 0;font-size:10.5px;background:#F0F4F9;padding:8px 12px;border-left:4px solid #0A7EA4}
            table{width:100%;border-collapse:collapse;margin-top:8px}
            th{background:#0F2340;color:#fff;padding:6px 8px;text-align:left;font-size:10px}
            td{padding:5px 8px;border-bottom:1px solid #CBD5E8;font-size:10px}
            .mono{font-family:DejaVu Sans Mono,monospace}
        </style></head><body>
        <div class="hdr"><h2>' . e($title) . '</h2></div>
        <div class="meta">' . $metaHtml . '</div>
        <table>
            <thead><tr>' . $theadCols . '</tr></thead>
            <tbody>' . ($trHtml !== '' ? $trHtml : '<tr><td colspan="' . $colspan . '">' . e($emptyMsg) . '</td></tr>') . '</tbody>
        </table>
        </body></html>';
    }

    /**
     * Part 3 Full Export: Appeared List including Admit Card No & Roll Number.
     */
    public static function exportAdmitListXlsx(?string $batchCode = null): never
    {
        if ($batchCode !== null && $batchCode !== '') {
            assert_batch_access($batchCode);
        }
        $rows = self::listExaminationRows($batchCode ?: null, null, true);

        $data = array_map(static fn(array $row): array => [
            $row['exam_id'],
            $row['reg_no'],
            $row['full_name'],
            $row['application_number'],
            $row['admit_card_no'] ?? '',
            $row['roll_number'] ?? '',
            $row['attempt_no'],
            $row['exam_status'],
        ], $rows);

        $suffix = ($batchCode !== null && $batchCode !== '') ? batch_code_compact($batchCode) : 'all_batches';
        self::streamXlsx(
            'original_appeared_list_' . $suffix . '.xlsx',
            'Appeared Candidates',
            ['exam_id', 'reg_no', 'student_name', 'application_number', 'admit_card_no', 'roll_number', 'attempt_no', 'exam_status'],
            $data
        );
    }

    public static function exportAdmitListPdf(?string $batchCode = null, bool $includeAdmitCard = false): never
    {
        $batch = null;
        if ($batchCode !== null && $batchCode !== '') {
            $batch = assert_batch_access($batchCode);
        }
        $rows = self::listExaminationRows($batchCode ?: null, null, true);

        $trHtml = '';
        $i = 1;
        foreach ($rows as $r) {
            $trHtml .= '<tr>'
                . '<td>' . ($i++) . '</td>'
                . '<td class="mono">' . e($r['exam_id']) . '</td>'
                . '<td class="mono">' . e($r['reg_no']) . '</td>'
                . '<td>' . e($r['full_name']) . '</td>'
                . '<td class="mono">' . e($r['application_number']) . '</td>'
                . ($includeAdmitCard ? '<td class="mono">' . e($r['admit_card_no'] ?: '-') . '</td>' : '')
                . '<td class="mono">' . e($r['roll_number'] ?: '-') . '</td>'
                . '<td style="text-align:center">' . e((string) $r['attempt_no']) . '</td>'
                . '</tr>';
        }

        $metaHtml = $batch
            ? '<strong>Batch:</strong> ' . e($batch['batch_code']) . ' &nbsp;|&nbsp;
               <strong>Course:</strong> ' . e($batch['course_name']) . ' (' . e((string) $batch['duration']) . ' hrs)<br>
               <strong>Mobilizer:</strong> ' . e($batch['mobilizer_name']) . ' &nbsp;|&nbsp;
               <strong>District:</strong> ' . e($batch['district_name'])
            : '<strong>Scope:</strong> All Accessible Batches';

        $theadCols = '<th>#</th><th>Exam ID</th><th>Reg No</th><th>Candidate Name</th><th>Application No</th>'
            . ($includeAdmitCard ? '<th>Admit Card No</th>' : '')
            . '<th>Roll Number</th><th>Attempt</th>';

        $colspan = $includeAdmitCard ? 8 : 7;
        $title = $includeAdmitCard
            ? 'NIELIT KOLKATA — EXAMINATION ADMIT CARD REGISTER'
            : 'NIELIT KOLKATA — FINAL APPEARED CANDIDATE LIST';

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
        <div class="hdr"><h2>' . $title . '</h2></div>
        <div class="meta">' . $metaHtml . '</div>
        <table>
            <thead><tr>' . $theadCols . '</tr></thead>
            <tbody>' . ($trHtml ?: '<tr><td colspan="' . $colspan . '">No verified candidates with Application Numbers found.</td></tr>') . '</tbody>
        </table>
        </body></html>';

        $suffix = ($batchCode !== null && $batchCode !== '') ? batch_code_compact($batchCode) : 'all_batches';
        $prefix = $includeAdmitCard ? 'admit_register_' : 'final_appeared_list_';
        self::streamPdf($html, $prefix . $suffix . '.pdf', 'landscape');
    }

    /**
     * Part 3: Individual Printable Admit Card PDF (only once admit_card_no is imported).
     */
    public static function streamSingleAdmitCardPdf(string $examId): never
    {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            "SELECT e.*,
                    TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name,
                    s.father_name, s.mother_name, s.dob, s.gender, s.mobile, s.email, s.district_name AS student_district,
                    b.mobcode, b.start_date, b.end_date,
                    c.course_name, c.duration, d.district_name,
                    (SELECT m.pro_name FROM mobilizer m WHERE m.mobcode = b.mobcode LIMIT 1) AS mobilizer_name
             FROM examination e
             JOIN students s ON s.reg_no = e.reg_no
             JOIN batchcode_master b ON b.batch_code = e.batch_code
             LEFT JOIN course_master c ON c.course_code = b.course_code
             LEFT JOIN district_master d ON d.dist_code = b.dist_code
             WHERE e.exam_id = :eid
             LIMIT 1"
        );
        $stmt->execute([':eid' => $examId]);
        $row = $stmt->fetch();
        if (!$row) {
            http_response_code(404);
            exit('Examination record not found.');
        }
        assert_batch_access($row['batch_code']);
        if (empty($row['admit_card_no'])) {
            http_response_code(400);
            exit('Admit Card Number has not been imported yet for this candidate.');
        }

        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#1A2440;margin:20px}
            .card{border:2px solid #0F2340;border-radius:6px;overflow:hidden}
            .hdr{background:#0F2340;color:#fff;padding:14px 18px;border-bottom:4px solid #0A7EA4}
            .hdr h2{margin:0;font-size:16px}
            .hdr p{margin:3px 0 0;font-size:11px;color:#CFE2FF}
            .body{padding:16px 18px}
            table{width:100%;border-collapse:collapse;margin-top:6px}
            th,td{padding:7px 10px;border:1px solid #CBD5E8;text-align:left;font-size:11px}
            th{background:#F0F4F9;width:30%;color:#0F2340}
            .mono{font-family:DejaVu Sans Mono,monospace}
            .sig{margin-top:28px;text-align:right;font-size:11px}
        </style></head><body>
        <div class="card">
            <div class="hdr">
                <h2>NIELIT KOLKATA — CANDIDATE ADMIT CARD</h2>
                <p>NSQF Examination &amp; Certification Scheme · West Bengal District Operations</p>
            </div>
            <div class="body">
                <table>
                    <tr><th>Admit Card No</th><td class="mono"><strong>' . e($row['admit_card_no']) . '</strong></td></tr>
                    <tr><th>NIELIT Application No</th><td class="mono">' . e($row['application_number']) . '</td></tr>
                    <tr><th>Portal Exam ID</th><td class="mono">' . e($row['exam_id']) . '</td></tr>
                    <tr><th>Registration No</th><td class="mono">' . e($row['reg_no']) . '</td></tr>
                    <tr><th>Candidate Name</th><td><strong>' . e($row['full_name']) . '</strong></td></tr>
                    <tr><th>Father / Mother Name</th><td>' . e(($row['father_name'] ?: '-') . ' / ' . ($row['mother_name'] ?: '-')) . '</td></tr>
                    <tr><th>Date of Birth / Gender</th><td>' . e($row['dob'] . ' (' . $row['gender'] . ')') . '</td></tr>
                    <tr><th>Course &amp; Duration</th><td>' . e(($row['course_name'] ?? '') . ' (' . (string) ($row['duration'] ?? '') . ' hrs)') . '</td></tr>
                    <tr><th>Batch / Mobilizer</th><td>' . e($row['batch_code'] . ' — ' . ($row['mobilizer_name'] ?? '')) . '</td></tr>
                    <tr><th>Attempt Number</th><td>Attempt #' . e((string) $row['attempt_no']) . '</td></tr>
                </table>
                <div class="sig"><strong>Authorized Signatory</strong><br>NIELIT Kolkata Examination Cell</div>
            </div>
        </div>
        </body></html>';

        self::streamPdf($html, 'admit_card_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $row['exam_id']) . '.pdf', 'portrait');
    }

    private static function upsertHistorySnapshot(PDO $pdo, array $examRow, string $actor, string $note): void
    {
        $stmt = $pdo->prepare(
            "INSERT INTO examination_history
             (exam_id, reg_no, batch_code, attempt_no, application_number, roll_number, admit_card_no,
              exam_status, result_status, action_note, archived_by)
             VALUES
             (:exam_id, :reg_no, :batch_code, :attempt_no, :app_no, :roll_no, :admit_no,
              :exam_status, :result_status, :note, :actor)
             ON DUPLICATE KEY UPDATE
              exam_id = VALUES(exam_id),
              application_number = VALUES(application_number),
              roll_number = COALESCE(VALUES(roll_number), roll_number),
              admit_card_no = COALESCE(VALUES(admit_card_no), admit_card_no),
              exam_status = VALUES(exam_status),
              result_status = COALESCE(VALUES(result_status), result_status),
              action_note = VALUES(action_note),
              archived_at = NOW(),
              archived_by = VALUES(archived_by)"
        );
        $stmt->execute([
            ':exam_id' => $examRow['exam_id'],
            ':reg_no' => $examRow['reg_no'],
            ':batch_code' => $examRow['batch_code'],
            ':attempt_no' => (int) $examRow['attempt_no'],
            ':app_no' => $examRow['application_number'],
            ':roll_no' => $examRow['roll_number'] ?? null,
            ':admit_no' => $examRow['admit_card_no'] ?? null,
            ':exam_status' => $examRow['exam_status'] ?? 'VERIFIED',
            ':result_status' => $examRow['result_status'] ?? null,
            ':note' => $note,
            ':actor' => $actor,
        ]);
    }

    private static function readUploadedXlsxRows(array $file, string $prefix): array
    {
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
        $tmp = UPLOAD_DIR . DIRECTORY_SEPARATOR . $prefix . bin2hex(random_bytes(12)) . '.xlsx';
        if (!move_uploaded_file((string) $file['tmp_name'], $tmp)) {
            throw new RuntimeException('Unable to store uploaded Excel file.');
        }
        try {
            $rows = IOFactory::load($tmp)->getActiveSheet()->toArray(null, true, true, false);
            if (count($rows) < 2) {
                throw new RuntimeException('Uploaded Excel sheet contains no data rows.');
            }
            return $rows;
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    private static function parseColIndex(array $headerRow): array
    {
        $colIndex = [];
        foreach ($headerRow as $idx => $h) {
            $norm = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(trim((string) $h))) ?? '', '_');
            if ($norm !== '' && !isset($colIndex[$norm])) {
                $colIndex[$norm] = $idx;
            }
        }
        return $colIndex;
    }

    private static function hasAnyColumn(array $colIndex, array $aliases): bool
    {
        foreach ($aliases as $a) {
            if (isset($colIndex[$a])) {
                return true;
            }
        }
        return false;
    }

    private static function pickCell(array $row, array $colIndex, array $aliases): string
    {
        foreach ($aliases as $a) {
            if (isset($colIndex[$a])) {
                return trim((string) ($row[$colIndex[$a]] ?? ''));
            }
        }
        return '';
    }

    private static function streamXlsx(string $filename, string $title, array $headers, array $data): never
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($title);
        $sheet->fromArray($headers, null, 'A1');

        $rNum = 2;
        foreach ($data as $row) {
            $sheet->fromArray($row, null, 'A' . $rNum++);
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        (new Xlsx($spreadsheet))->save('php://output');
        exit;
    }

    private static function streamPdf(string $html, string $filename, string $orientation = 'portrait'): never
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();
        $dompdf->stream($filename, ['Attachment' => true]);
        exit;
    }
}
