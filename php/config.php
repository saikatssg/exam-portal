<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('UPLOAD_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'uploads');

$composerAutoload = APP_ROOT . DIRECTORY_SEPARATOR . 'others' . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
}

/**
 * Load key=value pairs from .env outside web/ once per request.
 */
function load_env(string $path): array
{
    static $env = null;
    if ($env !== null) {
        return $env;
    }

    $env = [];
    if (!is_file($path) || !is_readable($path)) {
        return $env;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return $env;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
            (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            $val = substr($val, 1, -1);
        }
        $env[$key] = $val;
    }

    return $env;
}

function env_val(string $key, string $default = ''): string
{
    $env = load_env(APP_ROOT . DIRECTORY_SEPARATOR . '.env');
    if (array_key_exists($key, $env)) {
        return $env[$key];
    }
    $sys = getenv($key);
    return $sys !== false ? (string) $sys : $default;
}

function app_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $cfg = [
        'app_name' => env_val('APP_NAME', 'NIELIT Kolkata Student Exam Portal'),
        'app_env' => env_val('APP_ENV', 'local'),
        'app_debug' => env_val('APP_DEBUG', 'false') === 'true',
        'db' => [
            'host' => env_val('DB_HOST', '127.0.0.1'),
            'port' => env_val('DB_PORT', '3307'),
            'name' => env_val('DB_NAME', 'exam_portal'),
            'user' => env_val('DB_USER', 'root'),
            'pass' => env_val('DB_PASS', ''),
            'charset' => env_val('DB_CHARSET', 'utf8mb4'),
        ],
        'crypto' => [
            'aadhaar_enc_key_hex' => env_val('AADHAAR_ENC_KEY', ''),
            'aadhaar_hmac_key_hex' => env_val('AADHAAR_HMAC_KEY', ''),
        ],
        'session' => [
            'lifetime' => (int) env_val('SESSION_LIFETIME', '3600'),
            'idle_timeout' => (int) env_val('SESSION_IDLE_TIMEOUT', '1800'),
        ],
    ];

    return $cfg;
}
