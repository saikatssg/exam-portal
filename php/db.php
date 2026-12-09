<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

/**
 * Backwards-compatible PDO accessor delegating to php/config/database.php.
 */
function db(): PDO
{
    return getDbConnection();
}
