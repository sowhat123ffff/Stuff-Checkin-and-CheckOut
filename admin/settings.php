<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo  = db();
$base = basePath();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    try {
        $current = (string) ($_POST['current'] ?? '');
        $new     = (string) ($_POST['new'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');

        $stored = getSetting($pdo, 'admin_password') ?? '';
        if (!password_verify($current, $stored)) {
            usleep(400_000);
            throw new RuntimeException('当前密码不正确。');
        }
        if ($new === '') throw new RuntimeException('新密码不能为空。');
        if (strlen($new) < 6) throw new RuntimeException('新密码至少 6 位。');
        if (strlen($new) > 200) throw new RuntimeException('新密码过长。');
        if ($new !== $confirm) throw new RuntimeException('两次输入的新密码不一致。');
        if ($new === $current) throw new RuntimeException('新密码不能与当前密码相同。');

        setSetting($pdo, 'admin_password', password_hash($new, PASSWORD_DEFAULT));
        $_SESSION['flash'] = ['type' => 'success', 'msg' => '密码已修改。'];
    } catch (Throwable $e) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
    }
    header('Location: ' . $base . '/admin/settings.php');
    exit;
}

$pageTitle = '设置 · 打卡系统';
$pageRole  = 'admin';
$activeNav = 'settings';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-4">设置</h1>

<?php if ($flash): ?>
  <div class="<?= $flash['type'] === 'error' ? 'form-error' : 'form-success' ?> mb-4">
    <?= h($flash['msg']) ?>
  </div>
<?php endif; ?>

<div class="card mb-5" style="max-width:560px;">
  <h2 class="mb-3">修改 Admin 密码</h2>
  <p class="text-muted small mb-4">修改成功后下次登入需要使用新密码。</p>

  <form method="post" data-guard class="stack" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">

    <div class="form-group">
      <label class="form-label">当前密码</label>
      <input class="form-input" type="password" name="current" required autocomplete="current-password">
    </div>
    <div class="form-group">
      <label class="form-label">新密码（至少 6 位）</label>
      <input class="form-input" type="password" name="new" required minlength="6" maxlength="200" autocomplete="new-password">
    </div>
    <div class="form-group">
      <label class="form-label">确认新密码</label>
      <input class="form-input" type="password" name="confirm" required minlength="6" maxlength="200" autocomplete="new-password">
    </div>

    <button class="btn btn-primary" type="submit">保存</button>
  </form>
</div>

<div class="card" style="max-width:560px;">
  <h2 class="mb-3">数据备份</h2>
  <p class="text-muted small">
    所有打卡数据保存在 <code>data/app.db</code>。要备份只需复制这个文件到安全位置。
    要恢复，把备份文件改名替换原 <code>app.db</code> 即可。
  </p>
  <p class="text-muted small mt-3">
    建议每周复制一次备份到云盘 / 移动硬盘。
  </p>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
