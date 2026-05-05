<?php
/**
 * Session 与权限检查。
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function basePath(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $projectRoot = realpath(dirname(__DIR__));
    $scriptFile  = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
    $scriptName  = $_SERVER['SCRIPT_NAME'] ?? '';

    if ($projectRoot !== false && $scriptFile !== false && str_starts_with($scriptFile, $projectRoot)) {
        $rel = str_replace('\\', '/', substr($scriptFile, strlen($projectRoot)));
        $relSegments = count(array_filter(explode('/', trim($rel, '/')), 'strlen'));

        $scriptParts = array_values(array_filter(explode('/', trim($scriptName, '/')), 'strlen'));
        $baseParts   = array_slice($scriptParts, 0, max(0, count($scriptParts) - $relSegments));

        $cached = $baseParts ? '/' . implode('/', $baseParts) : '';
        return $cached;
    }

    $cached = '';
    return $cached;
}

function loginUrl(): string
{
    return basePath() . '/index.php';
}

function adminLoginUrl(): string
{
    return basePath() . '/admin/login.php';
}

function isEmployee(): bool
{
    return !empty($_SESSION['employee_id']);
}

function isAdmin(): bool
{
    return !empty($_SESSION['is_admin']);
}

function currentEmployeeId(): ?int
{
    return isset($_SESSION['employee_id']) ? (int) $_SESSION['employee_id'] : null;
}

function currentEmployeeName(): ?string
{
    return $_SESSION['employee_name'] ?? null;
}

function requireEmployee(): void
{
    if (!isEmployee()) {
        header('Location: ' . loginUrl());
        exit;
    }
}

function requireAdmin(): void
{
    if (!isAdmin()) {
        header('Location: ' . adminLoginUrl());
        exit;
    }
}

/**
 * CSRF token 简单实现（一次性会话 token，覆盖所有写操作）。
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function checkCsrf(): void
{
    $sent = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string) $sent)) {
        http_response_code(419);
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            jsonErr('CSRF token 不正确，请刷新页面重试', 419);
        }
        die('CSRF token 不正确，请刷新页面重试');
    }
}
