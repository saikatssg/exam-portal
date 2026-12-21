<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/crypto.php';
require_once __DIR__ . '/../middleware/rbac.php';

class BiometricService
{
    /**
     * Manual Admin-only Aadhaar & biometric verification toggle.
     */
    public static function updateVerification(string $regNo, string $status, string $adminUser, ?string $plainAadhaar = null): void
    {
        if (!in_array($status, ['PENDING', 'VERIFIED', 'REJECTED'], true)) {
            throw new InvalidArgumentException('Invalid biometric status.');
        }

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT reg_no, batch_code, aadhaar_no, aadhaar_hash FROM students WHERE reg_no = :reg_no FOR UPDATE'
            );
            $stmt->execute([':reg_no' => $regNo]);
            $student = $stmt->fetch();
            if (!$student) {
                throw new RuntimeException('Student record not found.');
            }

            $aadhaarCipher = $student['aadhaar_no'];
            $aadhaarHash = $student['aadhaar_hash'];

            if ($plainAadhaar !== null && trim($plainAadhaar) !== '') {
                $digits = normalize_aadhaar($plainAadhaar);
                if (!is_valid_aadhaar($digits)) {
                    throw new InvalidArgumentException('Aadhaar number must be exactly 12 digits.');
                }
                $aadhaarHash = hash_aadhaar($digits);

                $dup = $pdo->prepare(
                    'SELECT reg_no FROM students
                     WHERE batch_code = :bc AND aadhaar_hash = :ah AND reg_no <> :reg_no LIMIT 1'
                );
                $dup->execute([
                    ':bc' => $student['batch_code'],
                    ':ah' => $aadhaarHash,
                    ':reg_no' => $regNo,
                ]);
                if ($dup->fetchColumn()) {
                    throw new RuntimeException('Another student in this batch already holds this Aadhaar number.');
                }

                $aadhaarCipher = encrypt_aadhaar($digits);
            } elseif ($status === 'VERIFIED' && empty($aadhaarCipher)) {
                throw new InvalidArgumentException('12-digit Aadhaar number is required before marking VERIFIED.');
            }

            $upd = $pdo->prepare(
                'UPDATE students
                 SET biometric_status = :status,
                     aadhaar_no = :aadhaar_no,
                     aadhaar_hash = :aadhaar_hash,
                     biometric_updated_at = NOW(),
                     biometric_updated_by = :updated_by
                 WHERE reg_no = :reg_no'
            );
            $upd->execute([
                ':status' => $status,
                ':aadhaar_no' => $aadhaarCipher,
                ':aadhaar_hash' => $aadhaarHash,
                ':updated_by' => $adminUser,
                ':reg_no' => $regNo,
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Bulk update biometric status for selected student checkboxes inside a transaction.
     */
    public static function bulkVerify(array $regNos, string $adminUser, string $status = 'VERIFIED'): array
    {
        if (!in_array($status, ['PENDING', 'VERIFIED', 'REJECTED'], true)) {
            throw new InvalidArgumentException('Invalid biometric status.');
        }

        $cleanIds = array_values(array_unique(array_filter(array_map(
            static fn($v): string => trim((string) $v),
            $regNos
        ), static fn(string $v): bool => $v !== '')));

        if ($cleanIds === []) {
            throw new InvalidArgumentException('Please check at least one student record first.');
        }

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $sel = $pdo->prepare('SELECT reg_no, aadhaar_no FROM students WHERE reg_no = :reg_no FOR UPDATE');
            $upd = $pdo->prepare(
                'UPDATE students
                 SET biometric_status = :status,
                     biometric_updated_at = NOW(),
                     biometric_updated_by = :updated_by
                 WHERE reg_no = :reg_no'
            );

            $updated = 0;
            $skippedNoAadhaar = [];
            foreach ($cleanIds as $regNo) {
                $sel->execute([':reg_no' => $regNo]);
                $row = $sel->fetch();
                if (!$row) {
                    continue;
                }
                if ($status === 'VERIFIED' && empty($row['aadhaar_no'])) {
                    $skippedNoAadhaar[] = $regNo;
                    continue;
                }
                $upd->execute([
                    ':status' => $status,
                    ':updated_by' => $adminUser,
                    ':reg_no' => $regNo,
                ]);
                $updated++;
            }

            $pdo->commit();
            return [
                'updated' => $updated,
                'skipped_no_aadhaar' => $skippedNoAadhaar,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
