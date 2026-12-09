<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

class MasterService
{
    public static function getOverview(): array
    {
        $pdo = getDbConnection();

        $courseAuths = $pdo->query(
            'SELECT DISTINCT mcm.mobcode, mcm.course_code, mcm.status, mcm.update_by, mcm.updated_at,
                    m.pro_name AS mobilizer_name, cm.course_name, cm.duration, cm.course_domain
             FROM mobilizer_course_master mcm
             JOIN mobilizer m ON m.mobcode = mcm.mobcode
             JOIN course_master cm ON cm.course_code = mcm.course_code
             ORDER BY mcm.mobcode ASC, mcm.course_code ASC'
        )->fetchAll();

        $mobilizers = $pdo->query(
            "SELECT m.mobcode, MIN(m.pro_name) AS pro_name, MIN(m.orgname) AS orgname,
                    MIN(m.email) AS email, MIN(m.phone1) AS phone1, MAX(m.is_active) AS is_active,
                    d.district_name, ma.city, ma.pincode
             FROM mobilizer m
             LEFT JOIN mob_addr ma ON ma.adr_id = m.adr_id
             LEFT JOIN district_master d ON d.dist_code = ma.dist_code
             WHERE m.mobcode <> '01'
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
}
