<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';

class NavigationService
{
    /**
     * Returns dynamic navigation links based on user role/usercode.
     * ADMIN (usercode '01') has ALL privileges across every row in pageurl.
     */
    public static function getAccessiblePages(?array $user = null): array
    {
        $isAdmin = $user !== null && (($user['role'] ?? '') === 'ADMIN' || ($user['usercode'] ?? '') === '01');
        $usercode = $user !== null ? (string) ($user['usercode'] ?? '00') : '00';

        try {
            $pdo = getDbConnection();
            if ($isAdmin) {
                $rows = $pdo->query('SELECT * FROM pageurl ORDER BY pgid ASC')->fetchAll();
                return self::hydratePages($rows);
            }

            $stmt = $pdo->prepare(
                'SELECT DISTINCT p.*
                 FROM pageurl p
                 JOIN pageaccess pa ON pa.pgid = p.pgid
                 WHERE pa.usercode = :usercode
                 ORDER BY p.pgid ASC'
            );
            $stmt->execute([':usercode' => $usercode]);
            $rows = $stmt->fetchAll();

            if ($rows === [] && $usercode === '00') {
                $rows = $pdo->query(
                    "SELECT * FROM pageurl WHERE user_access_type = 'All' ORDER BY pgid ASC"
                )->fetchAll();
            }

            return self::hydratePages($rows);
        } catch (Throwable $e) {
            return self::hydratePages(self::fallbackPages($isAdmin, $usercode));
        }
    }

    /**
     * Top landing navbar links on index.php:
     * - Guest (not logged in): ONLY Home, About Us, Services, Contact Us
     * - Admin (01): ALL links from pageurl
     * - Mobilizer (02): Authorized links from pageaccess (Batches, Student Info, Results + public pages)
     */
    public static function getLandingNavbarPages(?array $user = null): array
    {
        $pages = self::getAccessiblePages($user);
        if ($user === null) {
            $publicIds = ['PG001', 'PG002', 'PG014', 'PG013'];
            $public = array_values(array_filter(
                $pages,
                static fn(array $p) => ($p['user_access_type'] ?? '') === 'All' || in_array($p['pgid'], $publicIds, true)
            ));
            usort($public, static function (array $a, array $b) use ($publicIds): int {
                $pa = array_search($a['pgid'], $publicIds, true);
                $pb = array_search($b['pgid'], $publicIds, true);
                return ($pa === false ? 99 : $pa) <=> ($pb === false ? 99 : $pb);
            });
            return $public;
        }

        // Logged-in Admin sees ALL links; logged-in Mobilizer sees all their pageaccess links
        return $pages;
    }

    /**
     * Builds the top landing navbar structure on index.php:
     * - Guest / Mobilizer: flat single-line links
     * - Admin: grouped component dropdowns (Operations, Exam & Results, Finance & Reports, Administration)
     */
    public static function getLandingNavbarTree(?array $user = null): array
    {
        $pages = self::getLandingNavbarPages($user);
        $isAdmin = $user !== null && (($user['role'] ?? '') === 'ADMIN' || ($user['usercode'] ?? '') === '01');

        if (!$isAdmin) {
            return array_map(
                static fn(array $p): array => ['type' => 'link', 'page' => $p],
                $pages
            );
        }

        $byId = [];
        foreach ($pages as $p) {
            $byId[$p['pgid']] = $p;
        }

        $groups = [
            'operations' => [
                'label' => 'Operations',
                'icon'  => 'fa-light fa-layer-group',
                'ids'   => ['PG003', 'PG015', 'PG004', 'PG005'],
            ],
            'exam' => [
                'label' => 'Exam & Results',
                'icon'  => 'fa-light fa-clipboard-check',
                'ids'   => ['PG006', 'PG007', 'PG008'],
            ],
            'finance' => [
                'label' => 'Finance & Reports',
                'icon'  => 'fa-light fa-file-invoice-dollar',
                'ids'   => ['PG009', 'PG010'],
            ],
            'admin' => [
                'label' => 'Administration',
                'icon'  => 'fa-light fa-screwdriver-wrench',
                'ids'   => ['PG012', 'PG011'],
            ],
        ];

        $consumed = ['PG001', 'PG002', 'PG013', 'PG014'];
        foreach ($groups as $g) {
            foreach ($g['ids'] as $id) {
                $consumed[] = $id;
            }
        }

        $tree = [];
        if (isset($byId['PG001'])) {
            $tree[] = ['type' => 'link', 'page' => $byId['PG001']];
        }
        if (isset($byId['PG002'])) {
            $tree[] = ['type' => 'link', 'page' => $byId['PG002']];
        }

        foreach ($groups as $key => $g) {
            $items = [];
            foreach ($g['ids'] as $id) {
                if (isset($byId[$id])) {
                    $items[] = $byId[$id];
                }
            }
            if ($key === 'admin') {
                foreach ($pages as $p) {
                    if (!in_array($p['pgid'], $consumed, true)) {
                        $items[] = $p;
                    }
                }
            }
            if ($items !== []) {
                $tree[] = [
                    'type'  => 'dropdown',
                    'id'    => 'navGrp_' . $key,
                    'label' => $g['label'],
                    'icon'  => $g['icon'],
                    'items' => $items,
                ];
            }
        }

        if (isset($byId['PG014'])) {
            $tree[] = ['type' => 'link', 'page' => $byId['PG014']];
        }
        if (isset($byId['PG013'])) {
            $tree[] = ['type' => 'link', 'page' => $byId['PG013']];
        }

        return $tree;
    }

    /**
     * Groups module pages into logical component sections for the authenticated Admin sidebar.
     */
    public static function getGroupedSidebarSections(array $pages, bool $isAdmin): array
    {
        $filtered = [];
        foreach ($pages as $dp) {
            if (in_array($dp['pgid'], ['PG001', 'PG002', 'PG012', 'PG013', 'PG014'], true)) {
                continue;
            }
            if ($isAdmin && $dp['pgid'] === 'PG004') {
                continue;
            }
            $filtered[$dp['pgid']] = $dp;
        }

        if (!$isAdmin) {
            return [[
                'key'   => 'mobilizer',
                'label' => 'My Modules',
                'items' => array_values($filtered),
            ]];
        }

        $defs = [
            ['key' => 'admin',   'label' => 'Administration',    'ids' => ['PG011']],
            ['key' => 'ops',     'label' => 'Batch & Students',  'ids' => ['PG003', 'PG015', 'PG005']],
            ['key' => 'exam',    'label' => 'Exam & Results',    'ids' => ['PG006', 'PG007', 'PG008']],
            ['key' => 'finance', 'label' => 'Finance & Reports', 'ids' => ['PG009', 'PG010']],
        ];

        $used = [];
        $sections = [];
        foreach ($defs as $def) {
            $items = [];
            foreach ($def['ids'] as $id) {
                if (isset($filtered[$id])) {
                    $items[] = $filtered[$id];
                    $used[$id] = true;
                }
            }
            if ($items !== []) {
                $sections[] = ['key' => $def['key'], 'label' => $def['label'], 'items' => $items];
            }
        }

        $custom = [];
        foreach ($filtered as $id => $p) {
            if (!isset($used[$id])) {
                $custom[] = $p;
            }
        }
        if ($custom !== []) {
            $sections[] = ['key' => 'custom', 'label' => 'Additional Pages', 'items' => $custom];
        }

        return $sections;
    }

    /**
     * Checks whether the user (or guest '00') has access to a given pgid.
     * ADMIN always has full privilege.
     */
    public static function hasAccess(string $pgid, ?array $user = null): bool
    {
        if ($user !== null && (($user['role'] ?? '') === 'ADMIN' || ($user['usercode'] ?? '') === '01')) {
            return true;
        }

        $usercode = $user !== null ? (string) ($user['usercode'] ?? '00') : '00';
        try {
            $pdo = getDbConnection();
            $stmt = $pdo->prepare(
                'SELECT 1 FROM pageaccess WHERE pgid = :pgid AND usercode = :uc LIMIT 1'
            );
            $stmt->execute([':pgid' => $pgid, ':uc' => $usercode]);
            return (bool) $stmt->fetchColumn();
        } catch (Throwable $e) {
            // If pageaccess table has not been created yet, fall back to built-in role defaults
            $allowedFallback = array_column(self::fallbackPages(false, $usercode), 'pgid');
            return in_array($pgid, $allowedFallback, true);
        }
    }

    /**
     * Resolves an internal relative route, anchor, or external URL cleanly.
     */
    public static function resolveUrl(string $rawUrl): string
    {
        $rawUrl = trim($rawUrl);
        if ($rawUrl === '' || str_starts_with($rawUrl, '#')) {
            return $rawUrl ?: '#';
        }
        if (preg_match('#^https?://#i', $rawUrl) === 1) {
            return $rawUrl;
        }
        return app_url(ltrim($rawUrl, '/'));
    }

    /**
     * Preserves FontAwesome Light/Thin (fa-light / fa-thin) icons via FontAwesome v6.1.2 CSS
     * and upgrades legacy fa-solid / broken fa-memo-circle-check aliases cleanly.
     */
    public static function normalizeIconClass(string $iconClass): string
    {
        $clean = trim($iconClass);
        if ($clean === '') {
            return 'fa-light fa-circle-dot';
        }
        $clean = str_replace('fa-solid ', 'fa-light ', $clean);
        $clean = str_replace('fa-memo-circle-check', 'fa-user-check', $clean);
        $clean = str_replace('fa-file-certificate', 'fa-award', $clean);
        $clean = str_replace('fa-phone-arrow-up-right', 'fa-phone', $clean);
        $clean = str_replace('fa-grid', 'fa-grip', $clean);
        return preg_replace('/\s+/', ' ', trim($clean)) ?? 'fa-light fa-circle-dot';
    }

    public static function getAdminManagementData(): array
    {
        try {
            $pdo = getDbConnection();
            $pages = $pdo->query('SELECT * FROM pageurl ORDER BY pgid ASC')->fetchAll();
            $accessRows = $pdo->query('SELECT pgid, usercode FROM pageaccess')->fetchAll();
            $userTypes = $pdo->query('SELECT usercode, usertype, userstatus FROM user_master ORDER BY usercode ASC')->fetchAll();
            $statuses = $pdo->query('SELECT status_id, status_abr, status_dts FROM status_master ORDER BY status_id ASC')->fetchAll();

            $accessMap = [];
            foreach ($accessRows as $ar) {
                $accessMap[$ar['pgid']][] = (string) $ar['usercode'];
            }

            return compact('pages', 'accessMap', 'userTypes', 'statuses');
        } catch (Throwable $e) {
            return ['pages' => [], 'accessMap' => [], 'userTypes' => [], 'statuses' => []];
        }
    }

    public static function savePage(array $data, string $actor): void
    {
        $pgid = strtoupper(trim((string) ($data['pgid'] ?? '')));
        $name = trim((string) ($data['page_name'] ?? ''));
        $icon = trim((string) ($data['page_icon'] ?? 'fa-light fa-link'));
        $url = trim((string) ($data['page_url'] ?? ''));
        $accessType = trim((string) ($data['user_access_type'] ?? 'All'));

        if ($pgid === '' || $name === '' || $url === '') {
            throw new InvalidArgumentException('Page ID, Name, and URL are required.');
        }

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO pageurl (pgid, page_name, page_icon, page_url, user_access_type, modify_by, modify_date)
                 VALUES (:pgid, :name, :icon, :url, :uat, :by, CURDATE())
                 ON DUPLICATE KEY UPDATE
                   page_name = VALUES(page_name),
                   page_icon = VALUES(page_icon),
                   page_url = VALUES(page_url),
                   user_access_type = VALUES(user_access_type),
                   modify_by = VALUES(modify_by),
                   modify_date = CURDATE()'
            );
            $stmt->execute([
                ':pgid' => $pgid,
                ':name' => $name,
                ':icon' => $icon ?: 'fa-light fa-link',
                ':url' => $url,
                ':uat' => in_array($accessType, ['All', 'Mobilizer', 'Admin'], true) ? $accessType : 'All',
                ':by' => substr($actor, 0, 10),
            ]);

            // Ensure Admin ('01') always keeps access privilege
            $insAdm = $pdo->prepare("INSERT IGNORE INTO pageaccess (pgid, usercode) VALUES (:pgid, '01')");
            $insAdm->execute([':pgid' => $pgid]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function updatePageAccess(string $pgid, array $usercodes): void
    {
        $pgid = strtoupper(trim($pgid));
        if ($pgid === '') {
            throw new InvalidArgumentException('Page ID is required.');
        }

        // Admin ('01') always retains all privileges
        $cleanCodes = array_unique(array_merge(['01'], array_map('strval', $usercodes)));

        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $del = $pdo->prepare('DELETE FROM pageaccess WHERE pgid = :pgid');
            $del->execute([':pgid' => $pgid]);

            $ins = $pdo->prepare('INSERT IGNORE INTO pageaccess (pgid, usercode) VALUES (:pgid, :uc)');
            foreach ($cleanCodes as $uc) {
                $uc = trim($uc);
                if ($uc !== '') {
                    $ins->execute([':pgid' => $pgid, ':uc' => $uc]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function hydratePages(array $rows): array
    {
        return array_map(static function (array $r): array {
            $rawUrl = (string) ($r['page_url'] ?? '');
            $isExternal = preg_match('#^https?://#i', $rawUrl) === 1
                && !str_starts_with($rawUrl, app_url(''));
            $r['resolved_url'] = self::resolveUrl($rawUrl);
            $r['icon_class'] = self::normalizeIconClass((string) ($r['page_icon'] ?? ''));
            $r['is_external'] = $isExternal;
            return $r;
        }, $rows);
    }

    private static function fallbackPages(bool $isAdmin, string $usercode): array
    {
        $all = [
            ['pgid' => 'PG001', 'page_name' => 'Home', 'page_icon' => 'fa-light fa-house', 'page_url' => 'index.php', 'user_access_type' => 'All'],
            ['pgid' => 'PG002', 'page_name' => 'About Us', 'page_icon' => 'fa-light fa-address-card', 'page_url' => 'https://nielit.gov.in/kolkata/content/introduction-12', 'user_access_type' => 'All'],
            ['pgid' => 'PG003', 'page_name' => 'Batches', 'page_icon' => 'fa-light fa-layer-group', 'page_url' => 'web/batches/index.php', 'user_access_type' => 'Mobilizer'],
            ['pgid' => 'PG004', 'page_name' => 'Student Info', 'page_icon' => 'fa-light fa-user-check', 'page_url' => 'web/students/index.php', 'user_access_type' => 'Mobilizer'],
            ['pgid' => 'PG005', 'page_name' => 'Biometric', 'page_icon' => 'fa-light fa-fingerprint', 'page_url' => 'web/admin/biometric_verify.php', 'user_access_type' => 'Admin'],
            ['pgid' => 'PG006', 'page_name' => 'Examination', 'page_icon' => 'fa-light fa-clipboard-question', 'page_url' => 'web/examination/index.php', 'user_access_type' => 'Admin'],
            ['pgid' => 'PG007', 'page_name' => 'Result Upload', 'page_icon' => 'fa-light fa-upload', 'page_url' => 'web/admin/result_import.php', 'user_access_type' => 'Admin'],
            ['pgid' => 'PG008', 'page_name' => 'Results', 'page_icon' => 'fa-light fa-square-poll-vertical', 'page_url' => 'web/results/index.php', 'user_access_type' => 'Mobilizer'],
            ['pgid' => 'PG009', 'page_name' => 'Payments', 'page_icon' => 'fa-light fa-file-invoice-dollar', 'page_url' => 'web/payments/index.php', 'user_access_type' => 'Admin'],
            ['pgid' => 'PG010', 'page_name' => 'Reports', 'page_icon' => 'fa-light fa-chart-column', 'page_url' => 'web/reports/index.php', 'user_access_type' => 'Admin'],
            ['pgid' => 'PG011', 'page_name' => 'Masters', 'page_icon' => 'fa-light fa-sliders', 'page_url' => 'web/admin/masters.php', 'user_access_type' => 'Admin'],
            ['pgid' => 'PG012', 'page_name' => 'Admin', 'page_icon' => 'fa-light fa-screwdriver-wrench', 'page_url' => 'web/admin/dashboard.php', 'user_access_type' => 'Admin'],
            ['pgid' => 'PG013', 'page_name' => 'Contact Us', 'page_icon' => 'fa-light fa-phone', 'page_url' => 'https://nielit.gov.in/kolkata/content/contact-us-4', 'user_access_type' => 'All'],
            ['pgid' => 'PG014', 'page_name' => 'Services', 'page_icon' => 'fa-light fa-grip', 'page_url' => 'index.php#services', 'user_access_type' => 'All'],
            ['pgid' => 'PG015', 'page_name' => 'Student Import', 'page_icon' => 'fa-light fa-file-excel', 'page_url' => 'web/admin/student_import.php', 'user_access_type' => 'Admin'],
        ];

        if ($isAdmin) {
            return $all;
        }
        if ($usercode === '02') {
            $mobIds = ['PG001', 'PG002', 'PG003', 'PG004', 'PG008', 'PG013', 'PG014'];
            return array_values(array_filter($all, static fn(array $r) => in_array($r['pgid'], $mobIds, true)));
        }
        return array_values(array_filter($all, static fn(array $r) => $r['user_access_type'] === 'All'));
    }
}
