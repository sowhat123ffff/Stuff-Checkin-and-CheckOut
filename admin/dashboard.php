<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo = db();
$base = basePath();

$abnormalScanned = scanAbnormals($pdo);

$today = todayDate();
$ym    = date('Y-m');

$liveRows = $pdo->query(<<<SQL
    SELECT e.id AS emp_id, e.name AS emp_name, e.hourly_rate, e.is_active,
           a.id AS att_id, a.check_in, a.check_out, a.status, a.work_minutes, a.break_minutes,
           a.work_date
    FROM employees e
    LEFT JOIN attendance a
      ON a.employee_id = e.id
     AND a.deleted_at IS NULL
     AND a.work_date = (
       SELECT MAX(work_date) FROM attendance
       WHERE employee_id = e.id AND deleted_at IS NULL
     )
    WHERE e.is_active = 1
    ORDER BY e.name
SQL)->fetchAll();

$todayMinutes = 0;
$todayWorking = 0;
$totalEmployees = 0;
foreach ($liveRows as $row) {
    $totalEmployees++;
    if ($row['work_date'] === $today) {
        if (in_array($row['status'], ['working','on_break'], true)) {
            $todayWorking++;
            $live = max(0, time() - strtotime($row['check_in']) - sumBreakMinutes($pdo, (int) $row['att_id']) * 60);
            $todayMinutes += (int) floor($live / 60);
        } elseif ($row['status'] === 'done') {
            $todayMinutes += (int) ($row['work_minutes'] ?? 0);
        }
    }
}

$monthStart = $ym . '-01';
$monthEnd   = date('Y-m-d', strtotime($monthStart . ' +1 month'));
$stmt = $pdo->prepare(<<<SQL
    SELECT COALESCE(SUM(work_minutes),0)
    FROM attendance
    WHERE deleted_at IS NULL AND work_date >= ? AND work_date < ?
SQL);
$stmt->execute([$monthStart, $monthEnd]);
$monthMinutes = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare(<<<SQL
    SELECT a.employee_id, e.hourly_rate, COALESCE(SUM(a.work_minutes),0) AS m
    FROM attendance a
    JOIN employees e ON e.id = a.employee_id
    WHERE a.deleted_at IS NULL AND a.work_date >= ? AND a.work_date < ?
    GROUP BY a.employee_id, e.hourly_rate
SQL);
$stmt->execute([$monthStart, $monthEnd]);
$monthSalary = 0.0;
foreach ($stmt->fetchAll() as $r) {
    $monthSalary += ((float) $r['m'] / 60) * (float) $r['hourly_rate'];
}

$abStmt = $pdo->prepare(<<<SQL
    SELECT a.*, e.name AS emp_name
    FROM attendance a
    JOIN employees e ON e.id = a.employee_id
    WHERE a.deleted_at IS NULL AND a.status = 'abnormal'
    ORDER BY a.check_in DESC
    LIMIT 20
SQL);
$abStmt->execute();
$abnormals = $abStmt->fetchAll();

$pageTitle = '管理后台 · 打卡系统';
$pageRole  = 'admin';
$activeNav = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="row-between mb-4" data-auto-refresh="30">
  <div>
    <h1>总览</h1>
    <p class="text-muted"><?= h(date('Y-m-d (l) H:i:s')) ?> · 下次自动刷新 <span data-refresh-countdown class="num">30s</span></p>
  </div>
  <a class="btn btn-ghost btn-sm" href="<?= h($base) ?>/admin/dashboard.php">立即刷新</a>
</div>

<?php if (!empty($abnormals)): ?>
  <div class="alert alert-danger mb-5">
    <div class="grow">
      <strong>⚠️ <?= count($abnormals) ?> 条异常记录</strong> · 员工 Check In 后超过 12 小时未 Check Out
      <ul class="mt-3" style="padding-left:1.2rem;list-style:disc;">
        <?php foreach ($abnormals as $ab): ?>
          <li>
            <strong><?= h($ab['emp_name']) ?></strong>
            · <?= h($ab['work_date']) ?> <?= h(date('H:i', strtotime($ab['check_in']))) ?> 上班
            · <a href="<?= h($base) ?>/admin/edit_record.php?id=<?= (int) $ab['id'] ?>">立即处理 →</a>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
<?php endif; ?>

<div class="bento mb-5">
  <div class="card">
    <div class="card-title">今日在线</div>
    <div class="card-value"><?= (int) $todayWorking ?> <span style="font-size:1rem;color:var(--muted);">/ <?= (int) $totalEmployees ?></span></div>
    <small class="text-muted">正在工作 / 在职员工</small>
  </div>
  <div class="card">
    <div class="card-title">今日总工时</div>
    <div class="card-value"><?= h(fmtMinutes($todayMinutes)) ?></div>
  </div>
  <div class="card">
    <div class="card-title">本月总工时</div>
    <div class="card-value"><?= h(fmtMinutes($monthMinutes)) ?></div>
    <small class="text-muted"><?= h($ym) ?></small>
  </div>
  <div class="card">
    <div class="card-title">本月应付薪水</div>
    <div class="card-value"><?= h(fmtMoney($monthSalary)) ?></div>
    <small class="text-muted">按当前时薪计算</small>
  </div>
</div>

<div class="card mb-5">
  <div class="row-between mb-3">
    <h2>员工实时状态</h2>
    <div class="row">
      <a class="btn btn-ghost btn-sm" href="<?= h($base) ?>/admin/records.php">查看所有记录</a>
      <a class="btn btn-ghost btn-sm" href="<?= h($base) ?>/admin/employees.php">员工管理</a>
    </div>
  </div>

  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>员工</th>
          <th>状态</th>
          <th>最近上班</th>
          <th>最近下班</th>
          <th class="num">最近工时</th>
          <th class="num">时薪</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($liveRows as $r):
          $status = $r['status'] ?? null;
          $cls = ['working' => 'badge-working', 'on_break' => 'badge-break', 'done' => 'badge-done', 'abnormal' => 'badge-abnormal'];
          $txt = ['working' => '工作中', 'on_break' => '休息中', 'done' => '已下班', 'abnormal' => '异常'];
        ?>
          <tr<?= $status === 'abnormal' ? ' class="status-abnormal"' : '' ?>>
            <td><strong><?= h($r['emp_name']) ?></strong></td>
            <td>
              <?php if ($status): ?>
                <span class="badge <?= h($cls[$status] ?? '') ?> <?= $status === 'abnormal' ? 'status-abnormal' : '' ?>">
                  <?= h($txt[$status] ?? $status) ?>
                </span>
              <?php else: ?>
                <span class="text-muted small">从未打卡</span>
              <?php endif; ?>
            </td>
            <td class="num"><?= $r['check_in'] ? h(date('m/d H:i', strtotime($r['check_in']))) : '<span class="text-muted">—</span>' ?></td>
            <td class="num"><?= $r['check_out'] ? h(date('m/d H:i', strtotime($r['check_out']))) : '<span class="text-muted">—</span>' ?></td>
            <td class="num">
              <?php if (in_array($status, ['working','on_break'], true)): ?>
                <span class="text-success small">进行中</span>
              <?php elseif ($r['work_minutes'] !== null): ?>
                <?= h(fmtMinutes((int) $r['work_minutes'])) ?>
              <?php else: ?>
                <span class="text-muted">—</span>
              <?php endif; ?>
            </td>
            <td class="num"><?= h(fmtMoney((float) $r['hourly_rate'])) ?></td>
            <td>
              <?php if ($r['att_id']): ?>
                <a class="btn btn-ghost btn-sm" href="<?= h($base) ?>/admin/edit_record.php?id=<?= (int) $r['att_id'] ?>">修改</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($liveRows)): ?>
          <tr>
            <td colspan="7" class="text-center text-muted" style="padding: var(--space-6);">
              没有活跃员工。请到 <a href="<?= h($base) ?>/admin/employees.php">员工管理</a> 添加。
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="row mb-5">
  <a class="btn btn-primary" href="<?= h($base) ?>/admin/reports.php">月度报表</a>
  <a class="btn btn-ghost" href="<?= h($base) ?>/admin/add_record.php">手动补登</a>
  <a class="btn btn-ghost" href="<?= h($base) ?>/admin/settings.php">修改密码</a>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
