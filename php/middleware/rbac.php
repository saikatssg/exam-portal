<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function is_admin(): bool
{
    $user = currentUser();
    return $user !== null && ($user['role'] ?? '') === 'ADMIN';
}

function is_mobilizer(): bool
{
    $user = currentUser();
    return $user !== null && ($user['role'] ?? '') === 'MOBILIZER';
}

function current_mobcode(): string
{
    $user = currentUser();
    return (string) ($user['mobcode'] ?? '');
}

function require_role(array $allowedRoles, bool $isAjax = false): array
{
    $user = requireAuth($isAjax);
    if (!in_array($user['role'], $allowedRoles, true)) {
        if ($isAjax) {
            json_response(['error' => 'Forbidden: insufficient permissions.'], 403);
        }
        http_response_code(403);
        exit('403 Forbidden: You do not have permission to access this resource.');
    }
    return $user;
}

function scope_mobcode(?string $requestedMobcode = null): ?string
{
    if (is_mobilizer()) {
        return current_mobcode();
    }
    $clean = trim((string) $requestedMobcode);
    return $clean !== '' ? $clean : null;
}

function assert_batch_access(string $batchCode): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT b.*, m.pro_name AS mobilizer_name, m.orgname, d.district_name,
                c.course_name, c.duration, c.course_domain
         FROM batchcode_master b
         JOIN mobilizer m ON m.mobcode = b.mobcode
         JOIN district_master d ON d.dist_code = b.dist_code
         JOIN course_master c ON c.course_code = b.course_code
         WHERE b.batch_code = :batch_code
         LIMIT 1'
    );
    $stmt->execute([':batch_code' => $batchCode]);
    $batch = $stmt->fetch();

    if (!$batch) {
        http_response_code(404);
        exit('Batch not found.');
    }

    if (is_mobilizer() && $batch['mobcode'] !== current_mobcode()) {
        http_response_code(403);
        exit('403 Forbidden: Batch does not belong to your mobilizer code.');
    }

    return $batch;
}

function require_page_access(string $pgid): array
{
    require_once __DIR__ . '/../services/NavigationService.php';
    $user = requireAuth();
    if (!NavigationService::hasAccess($pgid, $user)) {
        http_response_code(403);
        exit('403 Forbidden: Your role does not have access to this page.');
    }
    return $user;
}
