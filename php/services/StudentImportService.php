<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/crypto.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../middleware/rbac.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class StudentImportService
{
    private const MAX_BYTES = 10 * 1024 * 1024;
    private const ALLOWED_MIMES = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/octet-stream',
        'application/zip',
    ];

    private const REQUIRED_HEADERS = [
        'nielit_regn_number' => ['nielit_regn_number', 'nielit_reg_no', 'regn_no', 'registration_no', 'registration_number'],
        'nielit_registration_application_number' => ['nielit_registration_application_number', 'nielit_reg_app_no', 'reg_app_no', 'application_no', 'application_number'],
        'first_name' => ['first_name', 'student_first_name', 'full_name', 'student_name'],
        'aadhaar_number' => ['aadhaar_number', 'aadhaar_no', 'aadhaar', 'aadhar_no'],
        'dob' => ['dob', 'date_of_birth'],
        'gender' => ['gender', 'sex'],
        'educational_qualification' => ['educational_qualification', 'qualification', 'education'],
        'mobile' => ['mobile', 'phone', 'mobile_no', 'mobile_number', 'phone_no'],
        'address' => ['address', 'address_line1'],
        'district' => ['district', 'district_name', 'dist_name', 'dist_code'],
        'po' => ['po', 'post_office'],
        'ps' => ['ps', 'police_station'],
        'state' => ['state'],
        'pin' => ['pin', 'pincode', 'pin_code', 'postal_code'],
    ];

    public static function stageUploadedExcel(array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('File upload failed (error code ' . ($file['error'] ?? -1) . ').');
        }
        if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > self::MAX_BYTES) {
            throw new RuntimeException('Excel file size must be between 1 byte and 10 MB.');
        }

        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            throw new RuntimeException('Only .xlsx Excel files are accepted.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file((string) $file['tmp_name']);
        if (!in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new RuntimeException("Invalid file MIME type ({$mime}).");
        }

        if (!is_dir(UPLOAD_DIR)) {
            mkdir(UPLOAD_DIR, 0750, true);
        }

        $dest = UPLOAD_DIR . DIRECTORY_SEPARATOR . 'stu_' . bin2hex(random_bytes(16)) . '.xlsx';
        if (!move_uploaded_file((string) $file['tmp_name'], $dest)) {
            throw new RuntimeException('Unable to store uploaded Excel file.');
        }

        return $dest;
    }

    public static function parseAndValidate(string $filePath, string $batchCode): array
    {
        $batch = assert_batch_access($batchCode);
        if ($batch['status'] !== 'ACTIVE') {
            throw new RuntimeException("Batch {$batchCode} is CLOSED. Reopen it before importing students.");
        }

        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);

        if (count($rows) < 2) {
            throw new RuntimeException('Excel sheet contains no data rows.');
        }

        $rawHeaders = array_map(static function ($h): string {
            $norm = strtolower(trim((string) $h));
            return trim(preg_replace('/[^a-z0-9]+/', '_', $norm) ?? '', '_');
        }, $rows[0]);

        $colIndex = [];
        foreach ($rawHeaders as $idx => $name) {
            if ($name !== '') {
                $colIndex[$name] = $idx;
            }
        }

        $missingCols = [];
        foreach (self::REQUIRED_HEADERS as $label => $aliases) {
            $found = false;
            foreach ($aliases as $a) {
                if (isset($colIndex[$a])) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $missingCols[] = $label;
            }
        }
        if ($missingCols !== []) {
            throw new RuntimeException('Missing required Excel column(s): ' . implode(', ', $missingCols));
        }

        $pdo = getDbConnection();
        $existingBatchStmt = $pdo->prepare(
            'SELECT aadhaar_hash FROM students WHERE batch_code = :bc AND aadhaar_hash IS NOT NULL'
        );
        $existingBatchStmt->execute([':bc' => $batchCode]);
        $existingBatchHashes = array_flip($existingBatchStmt->fetchAll(PDO::FETCH_COLUMN));

        $existingGlobalStmt = $pdo->query(
            'SELECT aadhaar_hash FROM students WHERE aadhaar_hash IS NOT NULL'
        );
        $existingGlobalHashes = array_flip($existingGlobalStmt->fetchAll(PDO::FETCH_COLUMN));

        $seenInFile = [];
        $parsed = [];
        $errorCount = 0;
        $dupCount = 0;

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

            $nielitRegNo = $get(['nielit_regn_number', 'nielit_reg_no', 'regn_no', 'registration_no', 'registration_number']);
            $nielitAppNo = $get(['nielit_registration_application_number', 'nielit_reg_app_no', 'reg_app_no', 'application_no', 'application_number']);
            $firstName = $get(['first_name', 'student_first_name']);
            $lastName = $get(['last_name', 'surname']);
            if ($firstName === '') {
                $fallbackFull = $get(['full_name', 'student_name']);
                if ($fallbackFull !== '') {
                    $parts = preg_split('/\s+/', $fallbackFull, 2) ?: [];
                    $firstName = $parts[0] ?? '';
                    $lastName = $lastName !== '' ? $lastName : ($parts[1] ?? '');
                }
            }
            $fullName = trim($firstName . ' ' . $lastName);
            $fatherName = $get(['father_name', 'fathers_name', 'father_s_name', 'father']);
            $motherName = $get(['mother_name', 'mothers_name', 'mother_s_name', 'mother']);

            $rawDob = $get(['dob', 'date_of_birth']);
            $dob = self::normalizeDate($rawDob);
            $gender = strtoupper(substr($get(['gender', 'sex']), 0, 1));
            if (!in_array($gender, ['M', 'F', 'O'], true)) {
                $gender = '';
            }
            $email = $get(['email', 'email_id', 'e_mail', 'email_address']);
            $mobile = preg_replace('/\D+/', '', $get(['mobile', 'phone', 'mobile_no', 'mobile_number', 'phone_no'])) ?? '';
            $qualification = $get(['educational_qualification', 'qualification', 'education']);
            $address = $get(['address', 'address_line1']);
            $districtName = $get(['district', 'district_name', 'dist_name', 'dist_code']);
            $po = $get(['po', 'post_office']);
            $ps = $get(['ps', 'police_station']);
            $state = $get(['state']) ?: 'West Bengal';
            $pincode = preg_replace('/\D+/', '', $get(['pin', 'pincode', 'pin_code', 'postal_code'])) ?? '';
            $aadhaarRaw = normalize_aadhaar($get(['aadhaar_number', 'aadhaar_no', 'aadhaar', 'aadhar_no']));

            $issues = [];
            $status = 'OK';

            if ($nielitRegNo === '' || $nielitAppNo === '') {
                $issues[] = 'NIELIT Regn/App No required';
            }
            if ($firstName === '') {
                $issues[] = 'First name required';
            }
            if ($dob === null) {
                $issues[] = 'Invalid/missing DOB';
            } else {
                $age = (new DateTimeImmutable($dob))->diff(new DateTimeImmutable($batch['start_date']))->y;
                if ($age < 14 || $age > 65) {
                    $issues[] = "Age ({$age}) outside NSQF eligibility (14-65 yrs)";
                }
            }
            if ($gender === '') {
                $issues[] = 'Gender must be M, F, or O';
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $issues[] = 'Invalid email format';
            }
            if ($qualification === '' || $address === '' || $districtName === '' || $po === '' || $ps === '' || $pincode === '') {
                $issues[] = 'Qualification/Address/District/PO/PS/PIN required';
            }
            if ($mobile === '' || !preg_match('/^\d{10,12}$/', $mobile)) {
                $issues[] = 'Invalid 10-digit mobile';
            }

            $aadhaarHash = null;
            $aadhaarMasked = 'Missing';
            if (!is_valid_aadhaar($aadhaarRaw)) {
                $issues[] = 'Aadhaar must be 12 digits';
            } else {
                $aadhaarHash = hash_aadhaar($aadhaarRaw);
                $aadhaarMasked = mask_aadhaar($aadhaarRaw);
                if (isset($existingBatchHashes[$aadhaarHash]) || isset($seenInFile[$aadhaarHash])) {
                    $status = 'DUPLICATE';
                    $issues[] = 'Duplicate Aadhaar in batch/file';
                    $dupCount++;
                } elseif (isset($existingGlobalHashes[$aadhaarHash])) {
                    $status = 'DUPLICATE';
                    $issues[] = 'Aadhaar already registered in system';
                    $dupCount++;
                }
                $seenInFile[$aadhaarHash] = true;
            }

            if ($issues !== [] && $status !== 'DUPLICATE') {
                $status = 'ERROR';
                $errorCount++;
            }

            $parsed[] = [
                'row_num' => $i + 1,
                'nielit_reg_no' => $nielitRegNo,
                'nielit_reg_app_no' => $nielitAppNo,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'full_name' => $fullName,
                'father_name' => $fatherName,
                'mother_name' => $motherName,
                'dob' => $dob ?? $rawDob,
                'gender' => $gender ?: 'M',
                'email' => $email,
                'mobile' => $mobile,
                'qualification' => $qualification,
                'address' => $address,
                'district_name' => $districtName,
                'po' => $po,
                'ps' => $ps,
                'state' => $state,
                'pincode' => $pincode,
                'aadhaar_raw' => $aadhaarRaw,
                'aadhaar_hash' => $aadhaarHash,
                'aadhaar_masked' => $aadhaarMasked,
                'status' => $status,
                'issues' => $issues,
            ];
        }

        return [
            'batch' => $batch,
            'rows' => $parsed,
            'total' => count($parsed),
            'errors' => $errorCount,
            'duplicates' => $dupCount,
            'valid_count' => count($parsed) - $errorCount - $dupCount,
        ];
    }

    /**
     * Commits valid rows inside a PDO transaction:
     * assigns reg_no (PRIMARY KEY), encrypts aadhaar_no with AES-256-CBC, sets PENDING & REGISTERED.
     */
    public static function commitImport(string $batchCode, array $rows, string $actor): array
    {
        $validRows = array_values(array_filter($rows, static fn(array $r) => ($r['status'] ?? '') === 'OK'));
        if ($validRows === []) {
            throw new RuntimeException('No valid rows available to import.');
        }

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $batchStmt = $pdo->prepare('SELECT batch_code, dist_code, status FROM batchcode_master WHERE batch_code = :bc FOR UPDATE');
            $batchStmt->execute([':bc' => $batchCode]);
            $batch = $batchStmt->fetch();
            if (!$batch || $batch['status'] !== 'ACTIVE') {
                throw new RuntimeException('Target batch is missing or CLOSED.');
            }

            $seqStmt = $pdo->prepare(
                "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(reg_no, '/', -1) AS UNSIGNED)), 0)
                 FROM students WHERE batch_code = :bc FOR UPDATE"
            );
            $seqStmt->execute([':bc' => $batchCode]);
            $seq = (int) $seqStmt->fetchColumn();

            $ins = $pdo->prepare(
                'INSERT INTO students
                 (reg_no, batch_code, nielit_reg_no, nielit_reg_app_no,
                  first_name, last_name, father_name, mother_name, dob, gender, email, mobile, qualification,
                  address, district_name, po, ps, state, pincode,
                  reg_status, aadhaar_no, aadhaar_hash, biometric_status)
                 VALUES
                 (:reg_no, :batch_code, :nielit_reg_no, :nielit_reg_app_no,
                  :first_name, :last_name, :father_name, :mother_name, :dob, :gender, :email, :mobile, :qualification,
                  :address, :district_name, :po, :ps, :state, :pincode,
                  "REGISTERED", :aadhaar_no, :aadhaar_hash, "PENDING")'
            );

            $inserted = [];
            foreach ($validRows as $row) {
                $seq++;
                $regNo = format_reg_no($batchCode, $seq);
                $encAadhaar = !empty($row['aadhaar_raw']) ? encrypt_aadhaar((string) $row['aadhaar_raw']) : null;
                $hashAadhaar = !empty($row['aadhaar_raw']) ? hash_aadhaar((string) $row['aadhaar_raw']) : null;

                $ins->execute([
                    ':reg_no' => $regNo,
                    ':batch_code' => $batchCode,
                    ':nielit_reg_no' => $row['nielit_reg_no'] ?: null,
                    ':nielit_reg_app_no' => $row['nielit_reg_app_no'] ?: null,
                    ':first_name' => $row['first_name'],
                    ':last_name' => $row['last_name'] ?? '',
                    ':father_name' => $row['father_name'] ?? '',
                    ':mother_name' => $row['mother_name'] ?? '',
                    ':dob' => $row['dob'],
                    ':gender' => $row['gender'],
                    ':email' => $row['email'] ?? '',
                    ':mobile' => $row['mobile'],
                    ':qualification' => $row['qualification'] ?: null,
                    ':address' => $row['address'] ?: null,
                    ':district_name' => ($row['district_name'] ?? '') !== '' ? $row['district_name'] : null,
                    ':po' => $row['po'] ?: null,
                    ':ps' => $row['ps'] ?: null,
                    ':state' => $row['state'] ?: 'West Bengal',
                    ':pincode' => $row['pincode'] ?: null,
                    ':aadhaar_no' => $encAadhaar,
                    ':aadhaar_hash' => $hashAadhaar,
                ]);
                $inserted[] = $regNo;
            }

            $pdo->commit();
            return ['inserted_count' => count($inserted), 'reg_nos' => $inserted];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function listStudents(?string $batchCode = null, ?string $mobcode = null, ?string $bioStatus = null): array
    {
        $pdo = getDbConnection();
        $params = [];
        $sql = "SELECT s.*,
                       TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))) AS full_name,
                       b.mobcode, b.course_code, c.course_name, d.district_name AS batch_district_name,
                       (SELECT m.pro_name FROM mobilizer m WHERE m.mobcode = b.mobcode LIMIT 1) AS mobilizer_name
                FROM students s
                JOIN batchcode_master b ON b.batch_code = s.batch_code
                LEFT JOIN course_master c ON c.course_code = b.course_code
                LEFT JOIN district_master d ON d.dist_code = b.dist_code
                WHERE 1=1";

        if (!is_mobilizer() && $mobcode !== null && trim($mobcode) !== '') {
            $sql .= ' AND b.mobcode = :mobcode';
            $params[':mobcode'] = trim($mobcode);
        }
        if ($batchCode !== null && $batchCode !== '') {
            $sql .= ' AND s.batch_code = :batch_code';
            $params[':batch_code'] = $batchCode;
        }
        if ($bioStatus !== null && in_array($bioStatus, ['PENDING', 'VERIFIED', 'REJECTED'], true)) {
            $sql .= ' AND s.biometric_status = :bio_status';
            $params[':bio_status'] = $bioStatus;
        }

        $scoped = scopeMobilizerQuery($sql, $params, 'b');
        $stmt = $pdo->prepare($scoped['sql'] . ' ORDER BY s.batch_code DESC, s.reg_no ASC');
        $stmt->execute($scoped['params']);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $plain = decrypt_aadhaar($row['aadhaar_no'] ?? null);
            $row['aadhaar_masked'] = mask_aadhaar($plain);
            unset($row['aadhaar_no']);
        }
        return $rows;
    }

    public static function outputSampleTemplate(): never
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Student Registration');

        $headers = [
            'NIELIT Regn Number',
            'NIELIT Registration Application Number',
            'First Name',
            'Last Name',
            'Father Name',
            'Mother Name',
            'Aadhaar Number',
            'DOB',
            'Gender',
            'Email',
            'Educational Qualification',
            'Mobile',
            'Address',
            'District',
            'PO',
            'PS',
            'State',
            'PIN',
        ];
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray([
            '10362751', 'REGAPP2026001', 'Ananya', 'Chatterjee', 'Subrata Chatterjee', 'Mita Chatterjee',
            '234567890123', '2003-05-14', 'F', 'ananya.chatterjee@example.com', '12th Pass', '9876543210',
            '14 Station Road', 'South 24 Parganas', 'Baruipur', 'Baruipur', 'West Bengal', '700144'
        ], null, 'A2');

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="student_registration_template.xlsx"');
        header('Cache-Control: max-age=0');

        (new Xlsx($spreadsheet))->save('php://output');
        exit;
    }

    private static function normalizeDate(string $val): ?string
    {
        if ($val === '') {
            return null;
        }
        if (is_numeric($val)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $val)->format('Y-m-d');
            } catch (Throwable) {
                return null;
            }
        }
        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y', 'Y/m/d', 'm/d/Y'] as $fmt) {
            $dt = DateTimeImmutable::createFromFormat($fmt, $val);
            if ($dt instanceof DateTimeImmutable && $dt->format($fmt) === $val) {
                return $dt->format('Y-m-d');
            }
        }
        $ts = strtotime($val);
        return $ts !== false ? date('Y-m-d', $ts) : null;
    }
}
