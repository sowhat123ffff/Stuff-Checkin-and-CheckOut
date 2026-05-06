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
        $empId      = (int) ($_POST['employee_id'] ?? 0);
        $checkInIn  = trim((string) ($_POST['check_in'] ?? ''));
        $checkOutIn = trim((string) ($_POST['check_out'] ?? ''));
        $reason     = trim((string) ($_POST['reason'] ?? ''));

        if (mb_strlen($reason) > 500) throw new RuntimeException('原因不能超过 500 字。');

        $emp = getEmployeeById($pdo, $empId);
        if (!$emp) throw new RuntimeException('请选择有效员工。');
        if ($checkInIn === '') throw new RuntimeException('Check In 不能为空。');
        if ($reason === '') throw new RuntimeException('请填写补登原因。');

        $checkInTs  = strtotime($checkInIn);
        $checkOutTs = $checkOutIn !== '' ? strtotime($checkOutIn) : null;

        if ($checkInTs === false) throw new RuntimeException('Check In 时间格式不正确。');
        if ($checkOutIn !== '' && $checkOutTs === false) throw new RuntimeException('Check Out 时间格式不正确。');
        if ($checkOutTs !== null && $checkOutTs <= $checkInTs) {
            throw new RuntimeException('Check Out 必须晚于 Check In。');
        }
        if ($checkInTs > time() + 60) throw new RuntimeException('Check In 不能在未来。');

        $newCheckIn  = date('Y-m-d H:i:s', $checkInTs);
        $newCheckOut = $checkOutTs !== null ? date('Y-m-d H:i:s', $checkOutTs) : null;
        $newWorkDate = date('Y-m-d', $checkInTs);

        $status = $newCheckOut !== null ? 'done' : ((time() - $checkInTs) > 12 * 3600 ? 'abnormal' : 'working');
        $workMin = null;
        if ($newCheckOut !== null) {
            $workMin = max(0, (int) floor(($checkOutTs - $checkInTs) / 60));
        }

        if ($status !== 'done') {
            $existing = getActiveAttendance($pdo, $empId);
            if ($existing !== null) {
                throw new RuntimeException('该员工已有进行中的打卡记录（id=' . (int) $existing['id'] . '），请先处理。');
            }
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(<<<SQL
                INSERT INTO attendance (employee_id, work_date, check_in, check_out, work_minutes, status, edited_by_admin)
                VALUES (?, ?, ?, ?, ?, ?, 1)
            SQL);
            $stmt->execute([$empId, $newWorkDate, $newCheckIn, $newCheckOut, $workMin, $status]);
        } catch (PDOException $ex) {
            if (str_contains((string) $ex->getMessage(), 'uq_active_attendance')) {
                throw new RuntimeException('该员工已有进行中的记录，请先处理那条记录再补登。');
            }
            throw $ex;
        }
        $newId = (int) $pdo->lastInsertId();

        $newJson = json_encode([
            'check_in' => $newCheckIn,
            'check_out' => $newCheckOut,
            'work_date' => $newWorkDate,
            'status' => $status,
        ], JSON_UNESCAPED_UNICODE);
        writeAuditLog($pdo, $newId, 'manual_add', null, $newJson, $reason);

        $pdo->commit();

        $_SESSION['flash'] = ['type' => 'success', 'msg' => '已补登记录。'];
        header('Location: ' . $base . '/admin/edit_record.php?id=' . $newId);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
    }
}

$employees = getActiveEmployees($pdo);

$pageTitle = '手动补登 · 打卡系统';
$pageRole  = 'admin';
$activeNav = 'records';
require __DIR__ . '/../includes/header.php';
?>

<div class="row-between mb-4">
  <h1>手动补登记录</h1>
  <a class="btn btn-ghost btn-sm" href="<?= h($base) ?>/admin/records.php">← 返回</a>
</div>

<?php if ($flash): ?>
  <div class="<?= $flash['type'] === 'error' ? 'form-error' : 'form-success' ?> mb-4">
    <?= h($flash['msg']) ?>
  </div>
<?php endif; ?>

<div class="card">
  <p class="text-muted mb-4">用于员工忘记打卡 / 系统故障等场景。补登的记录会自动标记为"已修改"，并记录在审计日志。</p>

  <form method="post" data-guard class="stack">
    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">

    <div class="form-group">
      <label class="form-label">员工 *</label>
      <select class="form-select" name="employee_id" required>
        <option value="">— 请选择 —</option>
        <?php foreach ($employees as $e): ?>
          <option value="<?= (int) $e['id'] ?>" <?= ((int) ($_POST['employee_id'] ?? 0) === (int) $e['id']) ? 'selected' : '' ?>>
            <?= h($e['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="row" style="gap: var(--space-4); flex-wrap:wrap;">
      <div class="form-group grow" style="min-width:240px;">
        <label class="form-label">Check In *</label>
        <input class="form-input" name="check_in" type="datetime-local" required
               value="<?= h((string) ($_POST['check_in'] ?? date('Y-m-d') . 'T09:00')) ?>">
        <small class="form-hint">默认填入今日 09:00，请按实际情况调整。</small>
      </div>
      <div class="form-group grow" style="min-width:240px;">
        <label class="form-label">Check Out（留空表示进行中）</label>
        <input class="form-input" name="check_out" type="datetime-local"
               value="<?= h((string) ($_POST['check_out'] ?? '')) ?>">
        <small class="form-hint">填了就直接标记为"完成"，留空标记"进行中"。</small>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">补登原因 *</label>
      <textarea class="form-textarea" name="reason" required maxlength="500"
                placeholder="例：员工忘记打开打卡系统"><?= h((string) ($_POST['reason'] ?? '')) ?></textarea>
    </div>

    <div class="row">
      <button class="btn btn-primary" type="submit">补登</button>
      <a class="btn btn-ghost" href="<?= h($base) ?>/admin/records.php">取消</a>
    </div>
  </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
