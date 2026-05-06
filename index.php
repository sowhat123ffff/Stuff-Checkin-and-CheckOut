<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$pdo = db();
$base = basePath();
$error = '';

if (isAdmin()) {
    header('Location: ' . $base . '/admin/dashboard.php');
    exit;
}
if (isEmployee()) {
    header('Location: ' . $base . '/employee/dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $employeeId = (int) ($_POST['employee_id'] ?? 0);
    $emp = getEmployeeById($pdo, $employeeId);
    if (!$emp || (int) $emp['is_active'] !== 1) {
        $error = '请选择有效的员工。';
    } else {
        session_regenerate_id(true);
        $_SESSION['employee_id']   = (int) $emp['id'];
        $_SESSION['employee_name'] = (string) $emp['name'];
        $_SESSION['csrf']          = bin2hex(random_bytes(16));
        header('Location: ' . $base . '/employee/dashboard.php');
        exit;
    }
}

$employees = getActiveEmployees($pdo);

$flashGlobal = $_SESSION['flash_global'] ?? null;
unset($_SESSION['flash_global']);

$pageTitle = '登录 · 打卡系统';
$pageRole  = 'guest';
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
  <?php require __DIR__ . '/includes/_theme_toggle.php'; ?>
</div>
<div class="login-wrap">
  <div class="card login-card">
    <div class="login-title">⏱️ 员工打卡</div>
    <p class="text-muted mb-4">选择你的名字开始打卡</p>

    <?php if (!empty($flashGlobal)): ?>
      <div class="alert alert-info mb-4" role="status">
        <div><small><?= h($flashGlobal) ?></small></div>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="form-error mb-4" role="alert"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if (empty($employees)): ?>
      <div class="alert alert-warning">
        <div>
          <strong>没有可用员工</strong><br>
          <small>请先用老板账户登入设置员工。</small>
        </div>
      </div>
    <?php else: ?>
      <form method="post" data-guard data-login-guard class="stack" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <div class="form-group">
          <label for="employee_id" class="form-label">员工</label>
          <select id="employee_id" name="employee_id" class="form-select" required autofocus>
            <option value="">— 请选择 —</option>
            <?php foreach ($employees as $emp): ?>
              <option value="<?= (int) $emp['id'] ?>"><?= h($emp['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="btn btn-primary btn-block">进入</button>
      </form>
    <?php endif; ?>

    <hr class="mt-5" style="border:none;border-top:1px solid var(--border);">
    <div class="row-between mt-4">
      <span class="text-muted small">老板入口</span>
      <a class="btn btn-ghost btn-sm" href="<?= h($base) ?>/admin/login.php">老板登入</a>
    </div>
  </div>
</div>
</body>
</html>
