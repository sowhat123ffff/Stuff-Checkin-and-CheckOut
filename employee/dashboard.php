<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

requireEmployee();

$pdo = db();
$empId = currentEmployeeId();
$emp   = getEmployeeById($pdo, $empId);

if (!$emp) {
    $_SESSION = [];
    session_destroy();
    header('Location: ' . loginUrl());
    exit;
}

if ((int) $emp['is_active'] !== 1) {
    $activeForCheck = getActiveAttendance($pdo, $empId);
    if ($activeForCheck === null) {
        $_SESSION = [];
        session_destroy();
        header('Location: ' . loginUrl());
        exit;
    }
}

scanAbnormals($pdo);

$active = getActiveAttendance($pdo, $empId);
$openBreak = $active ? getOpenBreak($pdo, (int) $active['id']) : null;

$todayWorkMin = 0;
$thisMonthMin = 0;
$thisMonthSalary = 0.0;

$today = todayDate();
$stmt = $pdo->prepare(<<<SQL
    SELECT COALESCE(SUM(work_minutes), 0) AS m FROM attendance
    WHERE employee_id = ? AND deleted_at IS NULL AND work_date = ?
SQL);
$stmt->execute([$empId, $today]);
$todayWorkMin = (int) $stmt->fetchColumn();

if ($active && $active['status'] === 'working') {
    $live = max(0, time() - strtotime($active['check_in']) - sumBreakMinutes($pdo, (int) $active['id']) * 60);
    if ($active['work_date'] === $today) {
        $todayWorkMin += (int) floor($live / 60);
    }
}

$ym = date('Y-m');
$summary = getMonthSummary($pdo, $empId, $ym);
$thisMonthMin    = $summary['total_minutes'];
$thisMonthSalary = $summary['salary'];

$weekSummary = getWeekSummary($pdo, $empId);
if ($active && $active['status'] === 'working') {
    $live = max(0, time() - strtotime($active['check_in']) - sumBreakMinutes($pdo, (int) $active['id']) * 60);
    $todayDate = $active['work_date'];
    if ($todayDate >= $weekSummary['monday'] && $todayDate <= $weekSummary['sunday']) {
        $weekSummary['total_minutes'] += (int) floor($live / 60);
        $weekSummary['salary']        = ($weekSummary['total_minutes'] / 60) * (float) ($emp['hourly_rate'] ?? 0);
    }
}

$startTs = $active ? strtotime($active['check_in']) : 0;
$breakSec = $active ? sumBreakMinutes($pdo, (int) $active['id']) * 60 : 0;
$breakStartTs = $openBreak ? strtotime($openBreak['break_start']) : 0;

$pageTitle = '我的打卡 · 打卡系统';
$pageRole  = 'employee';
$activeNav = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="row-between mb-4">
  <div>
    <h1>你好，<?= h($emp['name']) ?> 👋</h1>
    <p class="text-muted">今天是 <?= h(date('Y年m月d日 (l)')) ?></p>
  </div>
  <?php if ($active): ?>
    <?php if ($active['status'] === 'on_break'): ?>
      <span class="badge badge-break">休息中</span>
    <?php else: ?>
      <span class="badge badge-working">工作中</span>
    <?php endif; ?>
  <?php else: ?>
    <span class="badge badge-done">未打卡</span>
  <?php endif; ?>
</div>

<?php if ((int) $emp['is_active'] !== 1): ?>
  <div class="alert alert-warning mb-4">
    <div>
      <strong>你的账号已被停用</strong><br>
      <small>当前可以完成正在进行的打卡（Check Out / 结束休息），下班后将无法再次登录。请联系老板。</small>
    </div>
  </div>
<?php endif; ?>

<div class="stack">

  <?php if ($active): ?>
    <div class="card">
      <div class="text-center stack">
        <div class="text-muted small">已工作（已扣休息）</div>
        <div class="timer <?= $active['status'] === 'on_break' ? 'is-paused' : '' ?>"
             data-timer
             data-start-ts="<?= (int) $startTs ?>"
             data-break-sec="<?= (int) $breakSec ?>"
             data-break-start-ts="<?= (int) $breakStartTs ?>"
             data-on-break="<?= $active['status'] === 'on_break' ? '1' : '0' ?>">
          00:00:00
        </div>
        <div class="row" style="justify-content:center;">
          <span class="text-muted small">上班时间：<?= h(date('m/d H:i', strtotime($active['check_in']))) ?></span>
          <?php if ($breakSec > 0): ?>
            <span class="text-muted small">已休息：<?= h(fmtMinutes((int) ($breakSec / 60))) ?></span>
          <?php endif; ?>
        </div>
      </div>

      <div class="stack mt-5">
        <?php if ($active['status'] === 'working'): ?>
          <button class="hero-action is-checkout"
                  data-action="check_out"
                  data-confirm="确定要下班吗？这将结束今天的打卡。">
            ⏹ Check Out
          </button>
          <button class="btn btn-warning btn-block"
                  data-action="break_start"
                  data-confirm="开始休息？休息时间不计入工时。">
            ☕ Start Break
          </button>
        <?php else: /* on_break */ ?>
          <button class="hero-action is-resume"
                  data-action="break_end">
            ▶ Resume Working
          </button>
          <button class="btn btn-ghost btn-block" disabled>
            休息中，请先结束休息再下班
          </button>
        <?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <div class="card">
      <div class="text-center stack-sm" style="margin-bottom: var(--space-5);">
        <div class="text-muted">准备开始今天的工作了吗？</div>
        <div class="num" style="font-size: var(--fs-h1); font-weight: 700;">
          <?= h(date('H:i')) ?>
        </div>
      </div>
      <button class="hero-action" data-action="check_in">
        ▶ Check In
      </button>
    </div>
  <?php endif; ?>

  <div class="bento">
    <div class="card">
      <div class="card-title">今日工时</div>
      <div class="card-value"><?= h(fmtMinutes($todayWorkMin)) ?></div>
    </div>
    <div class="card">
      <div class="card-title">本周工时</div>
      <div class="card-value"><?= h(fmtMinutes($weekSummary['total_minutes'])) ?></div>
      <small class="text-muted"><?= h(date('m/d', strtotime($weekSummary['monday']))) ?> ~ <?= h(date('m/d', strtotime($weekSummary['sunday']))) ?> · <?= (int) $weekSummary['days_worked'] ?> 天</small>
    </div>
    <div class="card">
      <div class="card-title">本月工时</div>
      <div class="card-value"><?= h(fmtMinutes($thisMonthMin)) ?></div>
      <small class="text-muted">已工作 <?= (int) $summary['days_worked'] ?> 天</small>
    </div>
    <div class="card">
      <div class="card-title">本月预估薪水</div>
      <div class="card-value"><?= h(fmtMoney($thisMonthSalary)) ?></div>
      <?php if ($summary['hourly_rate'] <= 0): ?>
        <small class="text-warning">时薪未设置，请联系老板。</small>
      <?php else: ?>
        <small class="text-muted">时薪 <?= h(fmtMoney($summary['hourly_rate'])) ?> / 小时</small>
      <?php endif; ?>
    </div>
  </div>

  <div class="text-center mt-4">
    <a class="btn btn-ghost" href="<?= h(basePath()) ?>/employee/my_report.php">查看月度详情 →</a>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
