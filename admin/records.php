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
$statusFilter = (string) ($_GET['status'] ?? '');
$qFilter   = trim((string) ($_GET['q'] ?? ''));

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

if ($ymFilter !== '' && !preg_match('/^\d{4}-\d{2}$/', $ymFilter)) {
    $ymFilter = '';
}
$validStatuses = ['working', 'on_break', 'done', 'abnormal'];
if ($statusFilter !== '' && !in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = '';
}

$baseSql = ' FROM attendance a JOIN employees e ON e.id = a.employee_id WHERE 1=1';
$params = [];
if (!$showDeleted) {
    $baseSql .= ' AND a.deleted_at IS NULL';
}
if ($empFilter > 0) {
    $baseSql .= ' AND a.employee_id = ?';
    $params[] = $empFilter;
}
if ($ymFilter !== '') {
    $baseSql .= ' AND a.work_date >= ? AND a.work_date < ?';
    $params[] = $ymFilter . '-01';
    $params[] = date('Y-m-d', strtotime($ymFilter . '-01 +1 month'));
}
if ($statusFilter !== '') {
    $baseSql .= ' AND a.status = ?';
    $params[] = $statusFilter;
}
if ($qFilter !== '') {
    $baseSql .= ' AND (e.name LIKE ? OR a.note LIKE ?)';
    $params[] = '%' . $qFilter . '%';
    $params[] = '%' . $qFilter . '%';
}

$countStmt = $pdo->prepare('SELECT COUNT(*) ' . $baseSql);
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$sql = 'SELECT a.*, e.name AS emp_name ' . $baseSql . ' ORDER BY a.check_in DESC, a.id DESC LIMIT ? OFFSET ?';
$stmt = $pdo->prepare($sql);
$bindIdx = 1;
foreach ($params as $p) {
    $stmt->bindValue($bindIdx++, $p);
}
$stmt->bindValue($bindIdx++, $perPage, PDO::PARAM_INT);
$stmt->bindValue($bindIdx++, $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$employees = getAllEmployees($pdo);

function pageQuery(array $extra): string
{
    $merged = array_merge($_GET, $extra);
    return http_build_query(array_filter($merged, fn ($v) => $v !== '' && $v !== null && $v !== 0 && $v !== '0'));
}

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
  <form method="get" class="row" style="align-items:flex-end;flex-wrap:wrap;gap:var(--space-3);">
    <div class="form-group" style="width:180px;">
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
    <div class="form-group" style="width:140px;">
      <label class="form-label">月份</label>
      <input class="form-input num" name="ym" type="month" value="<?= h($ymFilter) ?>">
    </div>
    <div class="form-group" style="width:140px;">
      <label class="form-label">状态</label>
      <select class="form-select" name="status">
        <option value="">全部</option>
        <option value="working"  <?= $statusFilter === 'working' ? 'selected' : '' ?>>工作中</option>
        <option value="on_break" <?= $statusFilter === 'on_break' ? 'selected' : '' ?>>休息中</option>
        <option value="done"     <?= $statusFilter === 'done' ? 'selected' : '' ?>>完成</option>
        <option value="abnormal" <?= $statusFilter === 'abnormal' ? 'selected' : '' ?>>异常</option>
      </select>
    </div>
    <div class="form-group grow" style="min-width:160px;">
      <label class="form-label">搜索（员工名 / 备注）</label>
      <input class="form-input" name="q" type="search" value="<?= h($qFilter) ?>" placeholder="关键字">
    </div>
    <div class="form-group">
      <label class="form-label" style="visibility:hidden;">.</label>
      <label class="row" style="gap:var(--space-2);">
        <input type="checkbox" name="show_deleted" value="1" <?= $showDeleted ? 'checked' : '' ?>>
        <span class="small">显示已删除</span>
      </label>
    </div>
    <button class="btn btn-primary" type="submit">筛选</button>
    <a class="btn btn-ghost" href="<?= h($base) ?>/admin/records.php">重置</a>
  </form>

  <div class="row mt-4" style="gap:var(--space-2);flex-wrap:wrap;">
    <span class="text-muted small">快速筛选：</span>
    <a class="btn btn-ghost btn-sm" href="?ym=<?= h(date('Y-m')) ?>">本月</a>
    <a class="btn btn-ghost btn-sm" href="?status=abnormal">异常</a>
    <a class="btn btn-ghost btn-sm" href="?status=working">工作中</a>
    <a class="btn btn-ghost btn-sm" href="?status=on_break">休息中</a>
    <a class="btn btn-ghost btn-sm" href="?show_deleted=1">已删除</a>
  </div>
</div>

<div class="card">
  <div class="row-between mb-3">
    <small class="text-muted">共 <strong class="num"><?= (int) $total ?></strong> 条记录 · 当前第 <strong class="num"><?= (int) $page ?>/<?= (int) $totalPages ?></strong> 页（每页 <?= (int) $perPage ?> 条）</small>
  </div>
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

  <?php if ($totalPages > 1): ?>
    <nav class="row-between mt-4" aria-label="分页">
      <div class="row" style="gap:var(--space-2);">
        <?php if ($page > 1): ?>
          <a class="btn btn-ghost btn-sm" href="?<?= h(pageQuery(['page' => $page - 1])) ?>">← 上一页</a>
        <?php else: ?>
          <button class="btn btn-ghost btn-sm" disabled>← 上一页</button>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
          <a class="btn btn-ghost btn-sm" href="?<?= h(pageQuery(['page' => $page + 1])) ?>">下一页 →</a>
        <?php else: ?>
          <button class="btn btn-ghost btn-sm" disabled>下一页 →</button>
        <?php endif; ?>
      </div>
      <small class="text-muted">第 <?= (int) $page ?> / <?= (int) $totalPages ?> 页</small>
    </nav>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
