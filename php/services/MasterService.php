<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

class MasterService
{
    public static function getOverview(): array
    {
        $pdo = getDbConnection();

        $courseAuths = $pdo->query(
            "SELECT DISTINCT mcm.mobcode, mcm.course_code, mcm.status, mcm.update_by, mcm.updated_at,
                    m.pro_name AS mobilizer_name, cm.course_name, cm.duration, cm.course_domain
             FROM mobilizer_course_master mcm
             JOIN mobilizer m ON m.mobcode = mcm.mobcode
             JOIN course_master cm ON cm.course_code = mcm.course_code
             WHERE m.mobcode IN ('02', '03', '04')
             ORDER BY mcm.mobcode ASC, mcm.course_code ASC"
        )->fetchAll();

        $mobilizers = $pdo->query(
            "SELECT m.mobcode, MIN(m.pro_name) AS pro_name, MIN(m.orgname) AS orgname,
                    MIN(m.email) AS email, MIN(m.phone1) AS phone1, MAX(m.is_active) AS is_active,
                    d.district_name, ma.city, ma.pincode
             FROM mobilizer m
             LEFT JOIN mob_addr ma ON ma.adr_id = m.adr_id
             LEFT JOIN district_master d ON d.dist_code = ma.dist_code
             WHERE m.mobcode IN ('02', '03', '04')
             GROUP BY m.mobcode, d.district_name, ma.city, ma.pincode
             ORDER BY m.mobcode ASC"
        )->fetchAll();

        $districts = $pdo->query(
            'SELECT dist_code, district_name, status FROM district_master ORDER BY dist_code ASC'
        )->fetchAll();

        $courses = $pdo->query(
            'SELECT course_code, course_domain, course_name, course_type, duration, is_active
             FROM course_master WHERE is_active = 1 ORDER BY course_code ASC'
        )->fetchAll();

        $portalUsers = $pdo->query(
            'SELECT u.username, u.name, u.mobcode, u.usercode, um.usertype, um.userstatus
             FROM userinfo u
             JOIN user_master um ON um.usercode = u.usercode
             ORDER BY u.usercode ASC, u.mobcode ASC, u.username ASC'
        )->fetchAll();

        return compact('courseAuths', 'mobilizers', 'districts', 'courses', 'portalUsers');
    }

    public static function assignCourse(string $mobcode, string $courseCode, string $actor): void
    {
        $mobcode = str_pad(trim($mobcode), 2, '0', STR_PAD_LEFT);
        $courseCode = str_pad(trim($courseCode), 3, '0', STR_PAD_LEFT);
        if ($mobcode === '' || $courseCode === '') {
            throw new InvalidArgumentException('Mobilizer and Course are required.');
        }

        $pdo = getDbConnection();
        $exists = $pdo->prepare(
            'SELECT 1 FROM mobilizer_course_master WHERE mobcode = :mobcode AND course_code = :course_code LIMIT 1'
        );
        $exists->execute([':mobcode' => $mobcode, ':course_code' => $courseCode]);

        if ($exists->fetchColumn()) {
            $upd = $pdo->prepare(
                'UPDATE mobilizer_course_master
                 SET status = 1, update_by = :actor, updated_at = NOW()
                 WHERE mobcode = :mobcode AND course_code = :course_code'
            );
            $upd->execute([':actor' => $actor, ':mobcode' => $mobcode, ':course_code' => $courseCode]);
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO mobilizer_course_master (mobcode, course_code, regn_by, update_by, status)
                 VALUES (:mobcode, :course_code, :regn_by, :update_by, 1)'
            );
            $ins->execute([
                ':mobcode' => $mobcode,
                ':course_code' => $courseCode,
                ':regn_by' => $actor,
                ':update_by' => $actor,
            ]);
        }
    }

    public static function toggleCourseAuth(string $mobcode, string $courseCode, int $status, string $actor): void
    {
        $stmt = getDbConnection()->prepare(
            'UPDATE mobilizer_course_master
             SET status = :status, update_by = :actor, updated_at = NOW()
             WHERE mobcode = :mobcode AND course_code = :course_code'
        );
        $stmt->execute([
            ':status' => $status ? 1 : 0,
            ':actor' => $actor,
            ':mobcode' => $mobcode,
            ':course_code' => $courseCode,
        ]);
    }

    /**
     * Returns any unenrolled mobilizer records (mobcode 05/06 or sample names) still in `mobilizer`.
     */
    public static function findUnenrolledMobilizers(): array
    {
        $pdo = getDbConnection();
        $rows = $pdo->query(
            "SELECT DISTINCT pro_name, mobcode
             FROM mobilizer
             WHERE mobcode IN ('05', '06')
                OR pro_name IN ('North Bengal Skill Hub', 'Rarh Skill Foundation')
             ORDER BY mobcode ASC"
        )->fetchAll();

        if ($rows !== []) {
            return $rows;
        }

        // Also detect orphaned 05/06 records in related tables
        $orphanMcm = (int) $pdo->query("SELECT COUNT(*) FROM mobilizer_course_master WHERE mobcode IN ('05', '06')")->fetchColumn();
        $orphanUsr = (int) $pdo->query("SELECT COUNT(*) FROM userinfo WHERE mobcode IN ('05', '06')")->fetchColumn();
        if ($orphanMcm > 0 || $orphanUsr > 0) {
            return [['pro_name' => 'Orphaned 05/06 records', 'mobcode' => '05/06']];
        }

        return [];
    }

    /**
     * Removes all data belonging to mobcode 05 & 06 (and North Bengal Skill Hub / Rarh Skill Foundation)
     * across payment_items, payments, result, examination, students, batchcode_master,
     * mobilizer_course_master, userinfo, mobilizer, and mob_addr in a single transaction.
     */
    public static function removeUnenrolledMobilizers(): int
    {
        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $adrRows = $pdo->query(
                "SELECT DISTINCT adr_id FROM mobilizer
                 WHERE mobcode IN ('05', '06')
                    OR pro_name IN ('North Bengal Skill Hub', 'Rarh Skill Foundation')"
            )->fetchAll(PDO::FETCH_COLUMN);

            $deletedCount = 0;

            // Clean operational tables safely if they exist
            $tableExists = static fn(string $t): bool => (bool) $pdo->query("SHOW TABLES LIKE '{$t}'")->fetchColumn();

            if ($tableExists('payment_items') && $tableExists('payments')) {
                $pdo->exec("DELETE pi FROM payment_items pi JOIN payments p ON p.payment_id = pi.payment_id WHERE p.mobcode IN ('05', '06')");
            }
            if ($tableExists('payments')) {
                $deletedCount += $pdo->exec("DELETE FROM payments WHERE mobcode IN ('05', '06')");
            }
            if ($tableExists('result') && $tableExists('students') && $tableExists('batchcode_master')) {
                $pdo->exec("DELETE r FROM result r JOIN students s ON s.reg_no = r.reg_no JOIN batchcode_master b ON b.batch_code = s.batch_code WHERE b.mobcode IN ('05', '06')");
            }
            if ($tableExists('examination') && $tableExists('batchcode_master')) {
                $pdo->exec("DELETE e FROM examination e JOIN batchcode_master b ON b.batch_code = e.batch_code WHERE b.mobcode IN ('05', '06')");
            }
            if ($tableExists('students') && $tableExists('batchcode_master')) {
                $pdo->exec("DELETE s FROM students s JOIN batchcode_master b ON b.batch_code = s.batch_code WHERE b.mobcode IN ('05', '06')");
            }
            if ($tableExists('batchcode_master')) {
                $deletedCount += $pdo->exec("DELETE FROM batchcode_master WHERE mobcode IN ('05', '06')");
            }

            $deletedCount += $pdo->exec("DELETE FROM mobilizer_course_master WHERE mobcode IN ('05', '06')");
            $deletedCount += $pdo->exec("DELETE FROM userinfo WHERE mobcode IN ('05', '06')");
            $deletedCount += $pdo->exec(
                "DELETE FROM mobilizer WHERE mobcode IN ('05', '06') OR pro_name IN ('North Bengal Skill Hub', 'Rarh Skill Foundation')"
            );
            $pdo->exec("DELETE FROM mob_addr WHERE adr_id IN (5, 6) OR address_line1 IN ('North Bengal Skill Hub', 'Rarh Skill Foundation')");

            $adrIds = array_values(array_filter(array_map('intval', $adrRows), static fn(int $id): bool => $id > 4));
            if ($adrIds !== []) {
                $inList = implode(',', $adrIds);
                $pdo->exec("DELETE FROM mob_addr WHERE adr_id IN ({$inList})");
            }

            $pdo->commit();
            return $deletedCount;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
