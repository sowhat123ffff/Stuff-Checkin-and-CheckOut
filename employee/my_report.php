<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

requireEmployee();

$pdo   = db();
$empId = currentEmployeeId();
$emp   = getEmployeeById($pdo, $empId);

if (!$emp) {
    $_SESSION = [];
    session_destroy();
    header('Location: ' . loginUrl());
    exit;
}

$ym = $_GET['ym'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
    $ym = date('Y-m');
}

$summary = getMonthSummary($pdo, $empId, $ym);

$prevYm = date('Y-m', strtotime($ym . '-01 -1 month'));
$nextYm = date('Y-m', strtotime($ym . '-01 +1 month'));

$daysInMonth = (int) date('t', strtotime($ym . '-01'));
$firstWeekday = (int) date('N', strtotime($ym . '-01'));

$byDate = [];
$maxMin = 1;
foreach ($summary['records'] as $r) {
    $d = $r['work_date'];
    if (!isset($byDate[$d])) {
        $byDate[$d] = ['minutes' => 0, 'edited' => 0, 'abnormal' => 0, 'count' => 0];
    }
    $byDate[$d]['minutes'] += (int) ($r['work_minutes'] ?? 0);
    $byDate[$d]['count']   += 1;
    if ((int) $r['edited_by_admin'] === 1) $byDate[$d]['edited'] = 1;
    if ($r['status'] === 'abnormal')      $byDate[$d]['abnormal'] = 1;
    if ($byDate[$d]['minutes'] > $maxMin) $maxMin = $byDate[$d]['minutes'];
}

$chartLabels = [];
$chartData   = [];
for ($d = 1; $d <= $daysInMonth; $d++) {
    $key = sprintf('%s-%02d', $ym, $d);
    $chartLabels[] = (string) $d;
    $chartData[] = round((($byDate[$key]['minutes'] ?? 0)) / 60, 2);
}

$todayKey = date('Y-m-d');

$pageTitle = '我的月报 · 打卡系统';
$pageRole  = 'employee';
$activeNav = 'my_report';
require __DIR__ . '/../includes/header.php';
?>

<div class="row-between mb-4">
  <h1>我的月报</h1>
  <div class="row">
    <a class="btn btn-ghost btn-sm" href="?ym=<?= h($prevYm) ?>">← <?= h($prevYm) ?></a>
    <strong class="num"><?= h($ym) ?></strong>
    <a class="btn btn-ghost btn-sm" href="?ym=<?= h($nextYm) ?>"><?= h($nextYm) ?> →</a>
  </div>
</div>

<div class="bento mb-5">
  <div class="card">
    <div class="card-title">本月总工时</div>
    <div class="card-value"><?= h(fmtMinutes($summary['total_minutes'])) ?></div>
    <small class="text-muted"><?= number_format($summary['total_minutes'] / 60, 1) ?> 小时</small>
  </div>
  <div class="card">
    <div class="card-title">出勤天数</div>
    <div class="card-value"><?= (int) $summary['days_worked'] ?> <span style="font-size:1rem;color:var(--muted);">天</span></div>
  </div>
  <div class="card">
    <div class="card-title">本月预估薪水</div>
    <div class="card-value"><?= h(fmtMoney($summary['salary'])) ?></div>
    <?php if ($summary['hourly_rate'] <= 0): ?>
      <small class="text-warning">时薪未设置</small>
    <?php else: ?>
      <small class="text-muted">时薪 <?= h(fmtMoney($summary['hourly_rate'])) ?> / 小时</small>
    <?php endif; ?>
  </div>
</div>

<div class="card mb-5">
  <h2>每日工时</h2>
  <small class="text-muted">深色表示当日工时较长</small>
  <div class="calendar mt-4">
    <?php foreach (['一','二','三','四','五','六','日'] as $h): ?>
      <div class="calendar-head"><?= h($h) ?></div>
    <?php endforeach; ?>
    <?php for ($i = 1; $i < $firstWeekday; $i++): ?>
      <div class="calendar-cell is-empty"></div>
    <?php endfor; ?>
    <?php for ($d = 1; $d <= $daysInMonth; $d++):
      $key = sprintf('%s-%02d', $ym, $d);
      $info = $byDate[$key] ?? null;
      $minutes = (int) ($info['minutes'] ?? 0);
      $ratio = $maxMin > 0 ? min(1, $minutes / $maxMin) : 0;
      $classes = ['calendar-cell'];
      if (!$info) $classes[] = 'is-empty';
      if ($key === $todayKey) $classes[] = 'is-today';
      if (!empty($info['edited'])) $classes[] = 'is-edited';
      if (!empty($info['abnormal'])) $classes[] = 'is-abnormal';
      $title = $info ? "$key — " . fmtMinutes($minutes) : $key;
      if (!empty($info['edited'])) $title .= '（已被老板修改）';
      if (!empty($info['abnormal'])) $title .= '（异常）';
    ?>
      <div class="<?= h(implode(' ', $classes)) ?>"
           style="--ratio: <?= number_format($ratio, 3) ?>"
           title="<?= h($title) ?>">
        <span class="calendar-day"><?= $d ?></span>
        <?php if ($info && $minutes > 0): ?>
          <span class="calendar-hours"><?= number_format($minutes / 60, 1) ?>h</span>
        <?php endif; ?>
      </div>
    <?php endfor; ?>
  </div>
</div>

<div class="card mb-5">
  <h2>每日工时图</h2>
  <div style="position:relative;height:260px;margin-top:var(--space-4);">
    <canvas id="chart" aria-label="每日工时柱状图"></canvas>
  </div>
</div>

<div class="card">
  <h2>详细记录</h2>
  <?php if (empty($summary['records'])): ?>
    <div class="empty-state">
      <div class="icon">📋</div>
      <p>本月还没有打卡记录</p>
    </div>
  <?php else: ?>
    <div class="table-wrap mt-4">
      <table class="data-table">
        <thead>
          <tr>
            <th>日期</th>
            <th>Check In</th>
            <th>Check Out</th>
            <th class="num">工时</th>
            <th class="num">休息</th>
            <th>状态</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($summary['records'] as $r): ?>
            <tr>
              <td class="num"><?= h($r['work_date']) ?></td>
              <td class="num"><?= h(date('H:i', strtotime($r['check_in']))) ?></td>
              <td class="num">
                <?= $r['check_out'] ? h(date('H:i', strtotime($r['check_out']))) : '<span class="text-muted">—</span>' ?>
              </td>
              <td class="num"><?= h(fmtMinutes((int) ($r['work_minutes'] ?? 0))) ?></td>
              <td class="num"><?= h(fmtMinutes((int) ($r['break_minutes'] ?? 0))) ?></td>
              <td>
                <?php
                $sCls = ['done' => 'badge-done', 'working' => 'badge-working', 'on_break' => 'badge-break', 'abnormal' => 'badge-abnormal'];
                $sTxt = ['done' => '完成', 'working' => '工作中', 'on_break' => '休息中', 'abnormal' => '异常'];
                $st = $r['status'];
                ?>
                <span class="badge <?= h($sCls[$st] ?? '') ?>"><?= h($sTxt[$st] ?? $st) ?></span>
                <?php if ((int) $r['edited_by_admin'] === 1): ?>
                  <span class="badge badge-edited" title="已被老板修改">已修改</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
<script>
(function(){
  const ctx = document.getElementById('chart');
  if (!ctx) return;
  const labels = <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>;
  const data = <?= json_encode($chartData) ?>;

  function readVars() {
    const get = (n) => (window.appGetCssVar ? window.appGetCssVar(n) : getComputedStyle(document.documentElement).getPropertyValue(n).trim());
    return {
      brand:    get('--brand')      || 'oklch(70% 0.18 265)',
      brand2:   get('--brand-2')    || 'oklch(72% 0.20 295)',
      grid:     get('--grid-line')  || 'oklch(70% 0.02 265 / .18)',
      text:     get('--text')       || '#222',
      muted:    get('--muted')      || '#888',
    };
  }

  function makeChart() {
    const v = readVars();
    return new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [{
          label: '工时（小时）',
          data,
          backgroundColor: `color-mix(in oklch, ${v.brand} 70%, transparent)`,
          borderColor: v.brand,
          borderWidth: 1,
          borderRadius: 6,
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: {
            beginAtZero: true,
            grid: { color: v.grid },
            ticks: { color: v.muted }
          },
          x: {
            grid: { display: false },
            ticks: { color: v.muted }
          }
        },
        plugins: {
          legend: { display: false },
          tooltip: {
            backgroundColor: v.text,
            titleColor: v.brand,
            bodyColor: '#fff',
          }
        }
      }
    });
  }

  let chart = makeChart();

  const observer = new MutationObserver(() => {
    chart.destroy();
    chart = makeChart();
  });
  observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });

  if (window.matchMedia) {
    const mq = window.matchMedia('(prefers-color-scheme: dark)');
    const onChange = () => {
      if (!document.documentElement.hasAttribute('data-theme')) {
        chart.destroy();
        chart = makeChart();
      }
    };
    if (mq.addEventListener) mq.addEventListener('change', onChange);
    else if (mq.addListener) mq.addListener(onChange);
  }
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
