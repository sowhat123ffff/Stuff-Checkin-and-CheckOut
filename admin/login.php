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

$lockUntil = (int) ($_SESSION['admin_login_lock'] ?? 0);
$attempts  = (int) ($_SESSION['admin_login_attempts'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    if ($lockUntil > time()) {
        $remaining = $lockUntil - time();
        $error = "登录尝试次数过多，请等待 {$remaining} 秒后再试。";
    } else {
        $password = (string) ($_POST['password'] ?? '');
        $stored   = getSetting($pdo, 'admin_password') ?? '';

        if ($password === '' || !password_verify($password, $stored)) {
            $attempts++;
            $_SESSION['admin_login_attempts'] = $attempts;
            $delay = min(800_000, 200_000 * $attempts);
            usleep($delay);

            if ($attempts >= 5) {
                $_SESSION['admin_login_lock'] = time() + 60;
                $_SESSION['admin_login_attempts'] = 0;
                $error = '失败次数过多，已锁定 60 秒后再试。';
            } else {
                $left = 5 - $attempts;
                $error = "密码不正确（再失败 {$left} 次将锁定 60 秒）。";
            }
        } else {
            session_regenerate_id(true);
            $_SESSION['is_admin']   = true;
            $_SESSION['admin_name'] = '老板';
            $_SESSION['csrf']       = bin2hex(random_bytes(16));
            unset($_SESSION['employee_id'], $_SESSION['employee_name']);
            unset($_SESSION['admin_login_attempts'], $_SESSION['admin_login_lock']);

            if (password_needs_rehash($stored, PASSWORD_DEFAULT)) {
                setSetting($pdo, 'admin_password', password_hash($password, PASSWORD_DEFAULT));
            }

            header('Location: ' . $base . '/admin/dashboard.php');
            exit;
        }
    }
}

$storedPwd = getSetting($pdo, 'admin_password') ?? '';
$defaultPwdActive = $storedPwd !== '' && password_verify('admin123', $storedPwd);

$flashGlobal = $_SESSION['flash_global'] ?? null;
unset($_SESSION['flash_global']);

$pageTitle = '老板登入 · 打卡系统';
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#7B5CFF">
<title><?= h($pageTitle) ?></title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>⏱️</text></svg>">
<script>
  (function () {
    try {
      var t = localStorage.getItem('daka.theme');
      if (t === 'light' || t === 'dark') {
        document.documentElement.setAttribute('data-theme', t);
      }
    } catch (e) {}
  })();
</script>
<link rel="stylesheet" href="<?= h($base) ?>/assets/css/app.css">
<script defer src="<?= h($base) ?>/assets/js/app.js"></script>
</head>
<body>
<div class="theme-toggle-floating">
  <?php require __DIR__ . '/../includes/_theme_toggle.php'; ?>
</div>
<div class="login-wrap">
  <div class="card login-card">
    <div class="login-title">老板登入</div>
    <p class="text-muted mb-4">请输入管理员密码</p>

    <?php if (!empty($flashGlobal)): ?>
      <div class="alert alert-info mb-4" role="status">
        <div><small><?= h($flashGlobal) ?></small></div>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="form-error mb-4" role="alert"><?= h($error) ?></div>
    <?php endif; ?>

    <form method="post" data-guard class="stack" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
      <div class="form-group">
        <label for="password" class="form-label">密码</label>
        <input id="password" name="password" type="password" class="form-input" required autocomplete="current-password" autofocus>
        <?php if ($defaultPwdActive): ?>
          <small class="form-hint">默认密码：<code>admin123</code>（首次登入后请立即修改）</small>
        <?php endif; ?>
      </div>
      <button type="submit" class="btn btn-primary btn-block">登入</button>
    </form>

    <div class="row-between mt-4">
      <a class="text-muted small" href="<?= h($base) ?>/index.php">← 返回员工登入</a>
    </div>
  </div>
</div>
</body>
</html>
