<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo  = db();
$base = basePath();

$ym = $_GET['ym'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
    $ym = date('Y-m');
}

$prevYm = date('Y-m', strtotime($ym . '-01 -1 month'));
$nextYm = date('Y-m', strtotime($ym . '-01 +1 month'));

$start = $ym . '-01';
$end   = date('Y-m-d', strtotime($start . ' +1 month'));

$stmt = $pdo->prepare(<<<SQL
    SELECT e.id AS emp_id, e.name, e.hourly_rate, e.is_active,
           COALESCE(SUM(a.work_minutes), 0) AS total_minutes,
           COUNT(DISTINCT CASE WHEN a.work_minutes > 0 THEN a.work_date END) AS days,
           SUM(CASE WHEN a.status = 'abnormal' THEN 1 ELSE 0 END) AS abnormal_count,
           SUM(CASE WHEN a.edited_by_admin = 1 THEN 1 ELSE 0 END) AS edited_count
    FROM employees e
    LEFT JOIN attendance a
      ON a.employee_id = e.id
     AND a.deleted_at IS NULL
     AND a.work_date >= ? AND a.work_date < ?
    GROUP BY e.id, e.name, e.hourly_rate, e.is_active
    ORDER BY e.is_active DESC, e.name
SQL);
$stmt->execute([$start, $end]);
$rows = $stmt->fetchAll();

$grandMin = 0;
$grandSal = 0.0;
foreach ($rows as &$r) {
    $r['total_minutes'] = (int) $r['total_minutes'];
    $r['salary'] = ($r['total_minutes'] / 60) * (float) $r['hourly_rate'];
    $grandMin += $r['total_minutes'];
    $grandSal += $r['salary'];
}
unset($r);

$pageTitle = '月度报表 · 打卡系统';
$pageRole  = 'admin';
$activeNav = 'reports';
require __DIR__ . '/../includes/header.php';
?>

<div class="row-between mb-4">
  <h1>月度报表</h1>
  <form class="row" method="get">
    <a class="btn btn-ghost btn-sm" href="?ym=<?= h($prevYm) ?>">← <?= h($prevYm) ?></a>
    <input class="form-input num" type="month" name="ym" value="<?= h($ym) ?>" style="width:160px;" onchange="this.form.submit()">
    <a class="btn btn-ghost btn-sm" href="?ym=<?= h($nextYm) ?>"><?= h($nextYm) ?> →</a>
  </form>
</div>

<div class="bento mb-5">
  <div class="card">
    <div class="card-title">月份</div>
    <div class="card-value num"><?= h($ym) ?></div>
  </div>
  <div class="card">
    <div class="card-title">总工时</div>
    <div class="card-value"><?= h(fmtMinutes($grandMin)) ?></div>
    <small class="text-muted"><?= number_format($grandMin / 60, 1) ?> 小时</small>
  </div>
  <div class="card">
    <div class="card-title">应付薪水合计</div>
    <div class="card-value"><?= h(fmtMoney($grandSal)) ?></div>
  </div>
  <div class="card">
    <div class="card-title">导出</div>
    <a class="btn btn-primary mt-3" href="<?= h($base) ?>/admin/export_csv.php?ym=<?= h($ym) ?>">下载 CSV</a>
    <small class="text-muted mt-3" style="display:block;">UTF-8 BOM · Excel 直开</small>
  </div>
</div>

<div class="card">
  <h2 class="mb-3">员工明细</h2>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>员工</th>
          <th class="num">出勤天数</th>
          <th class="num">总工时</th>
          <th class="num">时薪</th>
          <th class="num">应付薪水</th>
          <th>异常 / 修改</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr style="<?= (int) $r['is_active'] === 0 ? 'opacity:.55;' : '' ?>">
            <td>
              <strong><?= h($r['name']) ?></strong>
              <?php if ((int) $r['is_active'] === 0): ?>
                <span class="badge badge-done">已停用</span>
              <?php endif; ?>
            </td>
            <td class="num"><?= (int) $r['days'] ?></td>
            <td class="num"><?= h(fmtMinutes((int) $r['total_minutes'])) ?></td>
            <td class="num"><?= h(fmtMoney((float) $r['hourly_rate'])) ?></td>
            <td class="num"><strong><?= h(fmtMoney((float) $r['salary'])) ?></strong></td>
            <td>
              <?php if ((int) $r['abnormal_count'] > 0): ?>
                <span class="badge badge-abnormal"><?= (int) $r['abnormal_count'] ?> 异常</span>
              <?php endif; ?>
              <?php if ((int) $r['edited_count'] > 0): ?>
                <span class="badge badge-edited"><?= (int) $r['edited_count'] ?> 已修改</span>
              <?php endif; ?>
              <?php if ((int) $r['abnormal_count'] === 0 && (int) $r['edited_count'] === 0): ?>
                <span class="text-muted small">—</span>
              <?php endif; ?>
            </td>
            <td>
              <a class="btn btn-ghost btn-sm" href="<?= h($base) ?>/admin/records.php?employee_id=<?= (int) $r['emp_id'] ?>&ym=<?= h($ym) ?>">查看记录</a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
          <tr><td colspan="7" class="empty-state">没有员工</td></tr>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <th>合计</th>
          <th></th>
          <th class="num"><?= h(fmtMinutes($grandMin)) ?></th>
          <th></th>
          <th class="num"><strong><?= h(fmtMoney($grandSal)) ?></strong></th>
          <th colspan="2"></th>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
