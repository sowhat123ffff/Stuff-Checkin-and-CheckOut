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
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $rate = (float) ($_POST['hourly_rate'] ?? 0);

            if ($name === '') throw new RuntimeException('请输入员工姓名。');
            if (mb_strlen($name) > 50) throw new RuntimeException('姓名不能超过 50 个字符。');
            if ($rate < 0) throw new RuntimeException('时薪不能为负。');

            $stmt = $pdo->prepare('INSERT INTO employees (name, hourly_rate, is_active) VALUES (?, ?, 1)');
            $stmt->execute([$name, $rate]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => '员工已添加：' . $name];
        }
        elseif ($action === 'update') {
            $id   = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $rate = (float) ($_POST['hourly_rate'] ?? 0);

            $emp = getEmployeeById($pdo, $id);
            if (!$emp) throw new RuntimeException('员工不存在。');
            if ($name === '') throw new RuntimeException('姓名不能为空。');
            if (mb_strlen($name) > 50) throw new RuntimeException('姓名不能超过 50 个字符。');
            if ($rate < 0) throw new RuntimeException('时薪不能为负。');

            $stmt = $pdo->prepare('UPDATE employees SET name = ?, hourly_rate = ? WHERE id = ?');
            $stmt->execute([$name, $rate, $id]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => '已保存：' . $name];
        }
        elseif ($action === 'toggle') {
            $id = (int) ($_POST['id'] ?? 0);
            $emp = getEmployeeById($pdo, $id);
            if (!$emp) throw new RuntimeException('员工不存在。');
            $newActive = (int) $emp['is_active'] === 1 ? 0 : 1;

            if ($newActive === 0) {
                $active = getActiveAttendance($pdo, $id);
                if ($active !== null) {
                    throw new RuntimeException('该员工还有进行中的打卡记录，请先 Check Out 或处理记录后再停用。');
                }
            }

            $stmt = $pdo->prepare('UPDATE employees SET is_active = ? WHERE id = ?');
            $stmt->execute([$newActive, $id]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => $newActive ? '已启用：' . $emp['name'] : '已停用：' . $emp['name']];
        }
        else {
            throw new RuntimeException('未知操作。');
        }
    } catch (Throwable $e) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
    }

    header('Location: ' . $base . '/admin/employees.php');
    exit;
}

$employees = getAllEmployees($pdo);

$pageTitle = '员工管理 · 打卡系统';
$pageRole  = 'admin';
$activeNav = 'employees';
require __DIR__ . '/../includes/header.php';
?>

<div class="row-between mb-4">
  <h1>员工管理</h1>
</div>

<?php if ($flash): ?>
  <div class="<?= $flash['type'] === 'error' ? 'form-error' : 'form-success' ?> mb-4">
    <?= h($flash['msg']) ?>
  </div>
<?php endif; ?>

<div class="card mb-5">
  <h2 class="mb-3">添加员工</h2>
  <form method="post" data-guard class="row" style="align-items:flex-end;">
    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="add">
    <div class="form-group grow" style="min-width:200px;">
      <label class="form-label">姓名</label>
      <input class="form-input" name="name" required maxlength="50" placeholder="如 Ali">
    </div>
    <div class="form-group" style="width:160px;">
      <label class="form-label">时薪 (RM)</label>
      <input class="form-input num" name="hourly_rate" type="number" step="0.01" min="0" value="0" required>
    </div>
    <button class="btn btn-primary" type="submit">添加</button>
  </form>
</div>

<div class="card">
  <h2 class="mb-3">员工列表</h2>

  <?php foreach ($employees as $emp): ?>
    <form id="fupd_<?= (int) $emp['id'] ?>" method="post" data-guard hidden>
      <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" value="<?= (int) $emp['id'] ?>">
    </form>
    <form id="ftog_<?= (int) $emp['id'] ?>" method="post" data-guard hidden>
      <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="action" value="toggle">
      <input type="hidden" name="id" value="<?= (int) $emp['id'] ?>">
    </form>
  <?php endforeach; ?>

  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>姓名</th>
          <th class="num">时薪</th>
          <th>状态</th>
          <th>加入时间</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($employees as $emp):
          $upd = 'fupd_' . (int) $emp['id'];
          $tog = 'ftog_' . (int) $emp['id'];
        ?>
          <tr>
            <td>
              <input class="form-input" form="<?= $upd ?>" name="name" value="<?= h($emp['name']) ?>" required maxlength="50">
            </td>
            <td class="num">
              <input class="form-input num" form="<?= $upd ?>" name="hourly_rate" type="number" step="0.01" min="0"
                     value="<?= h(number_format((float) $emp['hourly_rate'], 2, '.', '')) ?>" required style="width:120px;">
            </td>
            <td>
              <?php if ((int) $emp['is_active'] === 1): ?>
                <span class="badge badge-working">启用中</span>
              <?php else: ?>
                <span class="badge badge-done">已停用</span>
              <?php endif; ?>
            </td>
            <td class="num"><?= h(date('Y-m-d', strtotime((string) $emp['created_at']))) ?></td>
            <td>
              <div class="row" style="gap:.4rem;">
                <button class="btn btn-primary btn-sm" type="submit" form="<?= $upd ?>">保存</button>
                <button class="btn btn-ghost btn-sm" type="submit" form="<?= $tog ?>"
                        onclick="return confirm('<?= (int) $emp['is_active'] === 1 ? '确定停用此员工？停用后该员工无法登入。' : '确定重新启用此员工？' ?>')">
                  <?= (int) $emp['is_active'] === 1 ? '停用' : '启用' ?>
                </button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($employees)): ?>
          <tr><td colspan="5" class="text-center text-muted" style="padding: var(--space-6);">还没有员工</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
