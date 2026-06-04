<?php
/**
 * Session 与权限检查。
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * 检测请求是否为 HTTPS。
 * 兼容反向代理 / CDN（Cloudflare、Nginx 等）转发的协议头，
 * 否则 PHP 在代理后面会误判为 HTTP，导致 Secure cookie 不下发或丢失。
 */
function isHttpsRequest(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on') {
        return true;
    }
    return false;
}

/**
 * 阻止反向代理 / 浏览器缓存带有 CSRF token 或登录态的动态页面。
 * 否则代理可能把含旧 token 的 HTML 缓存给所有访客，导致 419。
 */
function noCacheHeaders(): void
{
    if (headers_sent()) {
        return;
    }
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

/**
 * 跳转到指定地址。
 *
 * 注意：线上服务器前置的反向代理 / WAF 会拦截带 Location 头的 HTTP 3xx 响应
 * （返回 444 关闭连接），导致登录成功后的跳转直接失败。为绕过该限制，
 * 这里改用 200 响应 + 客户端跳转（meta refresh + JS location.replace），
 * 行为上仍是即时跳转，并保持 POST-重定向-GET 模式（刷新不会重复提交）。
 */
function redirect(string $url): never
{
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }
    $safeAttr = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $safeJs   = json_encode($url, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
       . '<meta name="robots" content="noindex">'
       . '<meta http-equiv="refresh" content="0;url=' . $safeAttr . '">'
       . '<title>跳转中…</title>'
       . '<script>location.replace(' . $safeJs . ');</script>'
       . '</head><body style="font-family:system-ui;padding:24px">'
       . '正在跳转…如果没有自动跳转，请<a href="' . $safeAttr . '">点击这里</a>。'
       . '</body></html>';
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => isHttpsRequest(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

noCacheHeaders();

const SESSION_IDLE_LIMIT = 24 * 3600;
$now = time();
if (isset($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > SESSION_IDLE_LIMIT) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', $now - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']);
    }
    session_destroy();
    session_start();
    $_SESSION['flash_global'] = '会话已超时，请重新登录。';
}
$_SESSION['last_activity'] = $now;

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
        redirect(loginUrl());
    }
}

function requireAdmin(): void
{
    if (!isAdmin()) {
        redirect(adminLoginUrl());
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
