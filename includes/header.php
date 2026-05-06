<?php
/**
 * 共用页面头部 - 期望调用前已设置：
 *   $pageTitle (string)
 *   $pageRole  ('employee' | 'admin' | 'guest')
 *   $activeNav (string|null)  // 当前高亮的导航 key
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$pageTitle ??= '打卡系统';
$pageRole  ??= 'guest';
$activeNav ??= null;

$base   = basePath();
$cssUrl = $base . '/assets/css/app.css';
$jsUrl  = $base . '/assets/js/app.js';
$csrf   = csrfToken();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#7B5CFF">
<meta name="csrf" content="<?= h($csrf) ?>">
<meta name="base-url" content="<?= h($base) ?>">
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
<link rel="stylesheet" href="<?= h($cssUrl) ?>">
<script defer src="<?= h($jsUrl) ?>"></script>
</head>
<body>
<a href="#main" class="skip-link">跳到主内容</a>
<?php if ($pageRole !== 'guest'): ?>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="<?= h($base) ?>/<?= $pageRole === 'admin' ? 'admin/dashboard.php' : 'employee/dashboard.php' ?>" aria-label="打卡系统首页">⏱️ 打卡系统</a>
    <nav aria-label="主导航">
      <?php if ($pageRole === 'employee'): ?>
        <a href="<?= h($base) ?>/employee/dashboard.php" class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>">打卡</a>
        <a href="<?= h($base) ?>/employee/my_report.php" class="<?= $activeNav === 'my_report' ? 'active' : '' ?>">月报</a>
        <a href="<?= h($base) ?>/logout.php">登出 (<?= h(currentEmployeeName() ?? '') ?>)</a>
      <?php elseif ($pageRole === 'admin'): ?>
        <a href="<?= h($base) ?>/admin/dashboard.php" class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>">总览</a>
        <a href="<?= h($base) ?>/admin/records.php" class="<?= $activeNav === 'records' ? 'active' : '' ?>">记录</a>
        <a href="<?= h($base) ?>/admin/employees.php" class="<?= $activeNav === 'employees' ? 'active' : '' ?>">员工</a>
        <a href="<?= h($base) ?>/admin/reports.php" class="<?= $activeNav === 'reports' ? 'active' : '' ?>">月报</a>
        <a href="<?= h($base) ?>/admin/settings.php" class="<?= $activeNav === 'settings' ? 'active' : '' ?>">设置</a>
        <a href="<?= h($base) ?>/logout.php">登出</a>
      <?php endif; ?>
      <?php require __DIR__ . '/_theme_toggle.php'; ?>
    </nav>
  </div>
</header>
<?php endif; ?>
<main class="container" id="main">
