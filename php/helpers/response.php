<?php
declare(strict_types=1);

function e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_base_path(): string
{
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    // Support running from /exam-portal/... or root virtual host
    if (preg_match('#^(/exam-portal)(?:/|$)#', $script, $m)) {
        return $m[1];
    }
    return '';
}

function app_url(string $path = ''): string
{
    $base = app_base_path();
    $path = ltrim($path, '/');
    return $base . ($path !== '' ? '/' . $path : '/');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(string $type, string $message): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
    }
}

function consume_flashes(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['_flashes'])) {
        return [];
    }
    $items = $_SESSION['_flashes'];
    unset($_SESSION['_flashes']);
    return $items;
}

function json_response(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}
