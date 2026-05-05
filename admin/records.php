<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo  = db();
$base = basePath();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

scanAbnormals($pdo);

$empFilter = (int) ($_GET['employee_id'] ?? 0);
$ymFilter  = $_GET['ym'] ?? '';
$showDeleted = !empty($_GET['show_deleted']);

if ($ymFilter !== '' && !preg_match('/^\d{4}-\d{2}$/', $ymFilter)) {
    $ymFilter = '';
}

$sql = 'SELECT a.*, e.name AS emp_name FROM attendance a JOIN employees e ON e.id = a.employee_id WHERE 1=1';
$params = [];

if (!$showDeleted) {
    $sql .= ' AND a.deleted_at IS NULL';
}
if ($empFilter > 0) {
    $sql .= ' AND a.employee_id = ?';
    $params[] = $empFilter;
}
if ($ymFilter !== '') {
    $sql .= ' AND a.work_date >= ? AND a.work_date < ?';
    $params[] = $ymFilter . '-01';
    $params[] = date('Y-m-d', strtotime($ymFilter . '-01 +1 month'));
}

$sql .= ' ORDER BY a.check_in DESC, a.id DESC LIMIT 500';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$employees = getAllEmployees($pdo);

$pageTitle = '所有记录 · 打卡系统';
$pageRole  = 'admin';
$activeNav = 'records';
require __DIR__ . '/../includes/header.php';
?>

<div class="row-between mb-4">
  <h1>所有记录</h1>
  <div class="row">
    <a class="btn btn-primary" href="<?= h($base) ?>/admin/add_record.php">+ 手动补登</a>
  </div>
</div>

<?php if ($flash): ?>
  <div class="<?= $flash['type'] === 'error' ? 'form-error' : 'form-success' ?> mb-4">
    <?= h($flash['msg']) ?>
  </div>
<?php endif; ?>

<div class="card mb-5">
  <form method="get" class="row" style="align-items:flex-end;">
    <div class="form-group" style="width:200px;">
      <label class="form-label">员工</label>
      <select class="form-select" name="employee_id">
        <option value="0">全部员工</option>
        <?php foreach ($employees as $e): ?>
          <option value="<?= (int) $e['id'] ?>" <?= $empFilter === (int) $e['id'] ? 'selected' : '' ?>>
            <?= h($e['name']) ?><?= (int) $e['is_active'] === 0 ? ' (已停用)' : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group" style="width:160px;">
      <label class="form-label">月份</label>
      <input class="form-input num" name="ym" type="month" value="<?= h($ymFilter) ?>">
    </div>
    <div class="form-group">
      <label class="form-label" style="visibility:hidden;">.</label>
      <label class="row">
        <input type="checkbox" name="show_deleted" value="1" <?= $showDeleted ? 'checked' : '' ?>>
        <span class="small">显示已删除</span>
      </label>
    </div>
    <button class="btn btn-primary" type="submit">筛选</button>
    <a class="btn btn-ghost" href="<?= h($base) ?>/admin/records.php">重置</a>
  </form>
</div>

<div class="card">
  <small class="text-muted mb-3" style="display:block;">共 <?= count($rows) ?> 条记录（最多 500 条）</small>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>员工</th>
          <th>归属日</th>
          <th>Check In</th>
          <th>Check Out</th>
          <th class="num">工时</th>
          <th class="num">休息</th>
          <th>状态</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r):
          $cls = ['working' => 'badge-working', 'on_break' => 'badge-break', 'done' => 'badge-done', 'abnormal' => 'badge-abnormal'];
          $txt = ['working' => '工作中', 'on_break' => '休息中', 'done' => '完成', 'abnormal' => '异常'];
          $isDeleted = !empty($r['deleted_at']);
        ?>
          <tr style="<?= $isDeleted ? 'opacity:.45;' : '' ?>">
            <td><strong><?= h($r['emp_name']) ?></strong></td>
            <td class="num"><?= h($r['work_date']) ?></td>
            <td class="num"><?= h(date('H:i', strtotime($r['check_in']))) ?></td>
            <td class="num">
              <?= $r['check_out'] ? h(date('H:i', strtotime($r['check_out']))) : '<span class="text-muted">—</span>' ?>
            </td>
            <td class="num"><?= $r['work_minutes'] !== null ? h(fmtMinutes((int) $r['work_minutes'])) : '<span class="text-muted">—</span>' ?></td>
            <td class="num"><?= h(fmtMinutes((int) ($r['break_minutes'] ?? 0))) ?></td>
            <td>
              <span class="badge <?= h($cls[$r['status']] ?? '') ?> <?= $r['status'] === 'abnormal' ? 'status-abnormal' : '' ?>">
                <?= h($txt[$r['status']] ?? $r['status']) ?>
              </span>
              <?php if ((int) $r['edited_by_admin'] === 1): ?>
                <span class="badge badge-edited" title="已被老板修改">已修改</span>
              <?php endif; ?>
              <?php if ($isDeleted): ?>
                <span class="badge badge-abnormal">已删除</span>
              <?php endif; ?>
            </td>
            <td>
              <a class="btn btn-ghost btn-sm" href="<?= h($base) ?>/admin/edit_record.php?id=<?= (int) $r['id'] ?>">查看 / 修改</a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
          <tr><td colspan="8" class="empty-state">没有记录</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
