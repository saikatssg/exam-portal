<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../middleware/csrf.php';
require_once __DIR__ . '/../helpers/response.php';

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $cfg = app_config()['session'];
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => $cfg['lifetime'],
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_name('NIELIT_EXAM_SID');
    session_start();

    if (!empty($_SESSION['user'])) {
        $now = time();
        $last = (int) ($_SESSION['user']['last_activity'] ?? $now);
        if (($now - $last) > $cfg['idle_timeout']) {
            logoutUser();
            startSecureSession();
            flash('warning', 'Your session expired due to inactivity. Please sign in again.');
            return;
        }
        $_SESSION['user']['last_activity'] = $now;
    }
}

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

function roleHomeUrl(array $user): string
{
    return ($user['role'] ?? '') === 'ADMIN'
        ? app_url('web/admin/dashboard.php')
        : app_url('web/mobilizer/dashboard.php');
}

/**
 * Authenticates directly against exam_portal.sql tables: userinfo + user_master + mobilizer.
 */
function attemptLogin(string $username, string $plainPassword): array
{
    $username = trim($username);
    if ($username === '' || $plainPassword === '') {
        return ['ok' => false, 'error' => 'Username and password are required.'];
    }

    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT u.username, u.name, u.mobcode, u.password, u.usercode,
                um.usertype, um.userstatus
         FROM userinfo u
         JOIN user_master um ON um.usercode = u.usercode
         WHERE u.username = :username
         LIMIT 1'
    );
    $stmt->execute([':username' => $username]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['ok' => false, 'error' => 'Invalid username or password.'];
    }

    $storedPass = (string) $row['password'];
    $algoInfo = password_get_info($storedPass);
    $passwordOk = (($algoInfo['algo'] ?? 0) !== 0 && ($algoInfo['algoName'] ?? 'unknown') !== 'unknown')
        ? password_verify($plainPassword, $storedPass)
        : hash_equals($storedPass, $plainPassword);

    if (!$passwordOk) {
        return ['ok' => false, 'error' => 'Invalid username or password.'];
    }

    if ((int) $row['userstatus'] !== 1) {
        return ['ok' => false, 'error' => 'Your user role is inactive. Contact NIELIT Kolkata Admin.'];
    }

    $role = match ((string) $row['usercode']) {
        '01' => 'ADMIN',
        '02' => 'MOBILIZER',
        default => 'GUEST',
    };
    if (!in_array($role, ['ADMIN', 'MOBILIZER'], true)) {
        return ['ok' => false, 'error' => 'Your user type is not authorized to access this portal.'];
    }

    $mobStmt = $pdo->prepare('SELECT pro_name, orgname, is_active FROM mobilizer WHERE mobcode = :mc AND is_active = 1 LIMIT 1');
    $mobStmt->execute([':mc' => $row['mobcode']]);
    $mob = $mobStmt->fetch();
    if (!$mob) {
        return ['ok' => false, 'error' => 'Associated mobilizer account is inactive. Contact NIELIT Kolkata Admin.'];
    }

    session_regenerate_id(true);
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['user'] = [
        'username' => (string) $row['username'],
        'name' => (string) $row['name'],
        'mobcode' => (string) $row['mobcode'],
        'usercode' => (string) $row['usercode'],
        'admin_code' => $role === 'ADMIN' ? (string) $row['mobcode'] : '01',
        'role' => $role,
        'orgname' => (string) ($mob['pro_name'] ?? $mob['orgname'] ?? 'NIELIT Kolkata'),
        'logged_in_at' => time(),
        'last_activity' => time(),
    ];

    return ['ok' => true, 'user' => $_SESSION['user']];
}

function logoutUser(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function requireAuth(bool $isAjax = false): array
{
    startSecureSession();
    $user = currentUser();
    if ($user === null) {
        if ($isAjax) {
            json_response(['error' => 'Authentication required.'], 401);
        }
        flash('warning', 'Please log in to continue.');
        redirect(app_url('index.php?login=1'));
    }
    return $user;
}

function requireAdmin(bool $isAjax = false): array
{
    $user = requireAuth($isAjax);
    if (($user['role'] ?? '') !== 'ADMIN') {
        if ($isAjax) {
            json_response(['error' => 'Forbidden: Admin access required.'], 403);
        }
        http_response_code(403);
        exit('403 Forbidden: Admin access required.');
    }
    return $user;
}

/**
 * Enforces strict mobcode isolation for MOBILIZER users on any SQL query.
 */
function scopeMobilizerQuery(string $sql, array $params = [], string $alias = 'b'): array
{
    $user = currentUser();
    if ($user !== null && ($user['role'] ?? '') === 'MOBILIZER') {
        $clause = preg_match('/\bWHERE\b/i', $sql) ? ' AND ' : ' WHERE ';
        $sql .= $clause . $alias . '.mobcode = :scoped_mobcode';
        $params[':scoped_mobcode'] = (string) $user['mobcode'];
    }
    return ['sql' => $sql, 'params' => $params];
}
