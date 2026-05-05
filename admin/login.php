<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

$pdo  = db();
$base = basePath();
$error = '';

if (isAdmin()) {
    header('Location: ' . $base . '/admin/dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $password = (string) ($_POST['password'] ?? '');
    $stored   = getSetting($pdo, 'admin_password') ?? '';

    if ($password === '' || !password_verify($password, $stored)) {
        $error = '密码不正确。';
        usleep(500_000);
    } else {
        session_regenerate_id(true);
        $_SESSION['is_admin']   = true;
        $_SESSION['admin_name'] = '老板';
        $_SESSION['csrf']       = bin2hex(random_bytes(16));
        unset($_SESSION['employee_id'], $_SESSION['employee_name']);

        if (password_needs_rehash($stored, PASSWORD_DEFAULT)) {
            setSetting($pdo, 'admin_password', password_hash($password, PASSWORD_DEFAULT));
        }

        header('Location: ' . $base . '/admin/dashboard.php');
        exit;
    }
}

$pageTitle = '老板登入 · 打卡系统';
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#7B5CFF">
<title><?= h($pageTitle) ?></title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>⏱️</text></svg>">
<link rel="stylesheet" href="<?= h($base) ?>/assets/css/app.css">
</head>
<body>
<div class="login-wrap">
  <div class="card login-card">
    <div class="login-title">老板登入</div>
    <p class="text-muted mb-4">请输入管理员密码</p>

    <?php if ($error): ?>
      <div class="form-error mb-4"><?= h($error) ?></div>
    <?php endif; ?>

    <form method="post" data-guard class="stack" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
      <div class="form-group">
        <label for="password" class="form-label">密码</label>
        <input id="password" name="password" type="password" class="form-input" required autocomplete="current-password" autofocus>
        <small class="form-hint">默认密码：<code>admin123</code>（首次登入后请立即修改）</small>
      </div>
      <button type="submit" class="btn btn-primary btn-block">登入</button>
    </form>

    <div class="row-between mt-4">
      <a class="text-muted small" href="<?= h($base) ?>/index.php">← 返回员工登入</a>
    </div>
  </div>
</div>
<script defer src="<?= h($base) ?>/assets/js/app.js"></script>
</body>
</html>
