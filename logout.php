<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$base = basePath();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') {
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host    = $_SERVER['HTTP_HOST'] ?? '';
    $sameOrigin = $referer !== '' && $host !== '' && (
        str_contains($referer, '://' . $host . '/') || str_starts_with($referer, '/')
    );
    if (!$sameOrigin) {
        header('Location: ' . $base . '/index.php');
        exit;
    }
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], $params['httponly']
    );
}
session_destroy();

header('Location: ' . $base . '/index.php');
exit;
