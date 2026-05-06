<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo  = db();
$base = basePath();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare('SELECT a.*, e.name AS emp_name FROM attendance a JOIN employees e ON e.id = a.employee_id WHERE a.id = ?');
$stmt->execute([$id]);
$rec = $stmt->fetch();

if (!$rec) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => '记录不存在。'];
    header('Location: ' . $base . '/admin/records.php');
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $action = $_POST['action'] ?? '';
    $reason = trim((string) ($_POST['reason'] ?? ''));

    try {
        if ($action !== 'restore' && $reason === '') {
            throw new RuntimeException('请填写修改原因。');
        }
        if (mb_strlen($reason) > 500) {
            throw new RuntimeException('修改原因不能超过 500 个字符。');
        }

        $pdo->beginTransaction();

        if ($action === 'edit_times') {
            $checkInIn  = trim((string) ($_POST['check_in'] ?? ''));
            $checkOutIn = trim((string) ($_POST['check_out'] ?? ''));

            if ($checkInIn === '') throw new RuntimeException('Check In 不能为空。');

            $checkInTs  = strtotime($checkInIn);
            $checkOutTs = $checkOutIn !== '' ? strtotime($checkOutIn) : null;

            if ($checkInTs === false) throw new RuntimeException('Check In 时间格式不正确。');
            if ($checkOutIn !== '' && $checkOutTs === false) throw new RuntimeException('Check Out 时间格式不正确。');
            if ($checkOutTs !== null && $checkOutTs <= $checkInTs) {
                throw new RuntimeException('Check Out 必须晚于 Check In。');
            }
            if ($checkInTs > time() + 60) throw new RuntimeException('Check In 不能在未来。');

            $brStmt = $pdo->prepare('SELECT break_start, break_end FROM breaks WHERE attendance_id = ? ORDER BY break_start');
            $brStmt->execute([$id]);
            foreach ($brStmt->fetchAll() as $br) {
                $bs = strtotime($br['break_start']);
                if ($bs < $checkInTs) {
                    throw new RuntimeException('修改后的 Check In 晚于已有休息记录的开始时间，请先调整休息记录或保持 Check In 不晚于该休息开始。');
                }
                if (!empty($br['break_end']) && $checkOutTs !== null && strtotime($br['break_end']) > $checkOutTs) {
                    throw new RuntimeException('修改后的 Check Out 早于已有休息记录的结束时间，请检查后再保存。');
                }
            }

            $newCheckIn  = date('Y-m-d H:i:s', $checkInTs);
            $newCheckOut = $checkOutTs !== null ? date('Y-m-d H:i:s', $checkOutTs) : null;
            $newWorkDate = date('Y-m-d', $checkInTs);
            $newStatus   = $newCheckOut !== null
                ? 'done'
                : ($rec['status'] === 'on_break' ? 'on_break' : ($rec['status'] === 'working' ? 'working' : 'working'));

            if ($newCheckOut === null && (time() - $checkInTs) > 12 * 3600) {
                $newStatus = 'abnormal';
            }

            $oldJson = json_encode([
                'check_in' => $rec['check_in'],
                'check_out' => $rec['check_out'],
                'status' => $rec['status'],
                'work_date' => $rec['work_date'],
            ], JSON_UNESCAPED_UNICODE);
            $newJson = json_encode([
                'check_in' => $newCheckIn,
                'check_out' => $newCheckOut,
                'status' => $newStatus,
                'work_date' => $newWorkDate,
            ], JSON_UNESCAPED_UNICODE);

            try {
                $upd = $pdo->prepare(<<<SQL
                    UPDATE attendance
                    SET check_in = ?, check_out = ?, work_date = ?, status = ?, edited_by_admin = 1
                    WHERE id = ?
                SQL);
                $upd->execute([$newCheckIn, $newCheckOut, $newWorkDate, $newStatus, $id]);
            } catch (PDOException $ex) {
                if (str_contains((string) $ex->getMessage(), 'uq_active_attendance')) {
                    throw new RuntimeException('该员工已有另一条进行中的记录，无法把当前记录变成进行中状态。请先把另一条记录补 Check Out。');
                }
                throw $ex;
            }

            recalcAttendance($pdo, $id);

            writeAuditLog($pdo, $id, 'edit_times', $oldJson, $newJson, $reason);

            $msg = '已保存修改。';
        }
        elseif ($action === 'soft_delete') {
            if (!empty($rec['deleted_at'])) {
                throw new RuntimeException('该记录已经是删除状态。');
            }
            $now = nowStr();
            $upd = $pdo->prepare('UPDATE attendance SET deleted_at = ? WHERE id = ?');
            $upd->execute([$now, $id]);

            writeAuditLog($pdo, $id, 'soft_delete', null, $now, $reason);
            $msg = '记录已标记删除（可在记录列表勾选"显示已删除"找回）。';
        }
        elseif ($action === 'restore') {
            if (empty($rec['deleted_at'])) {
                throw new RuntimeException('该记录不是删除状态。');
            }
            try {
                $upd = $pdo->prepare('UPDATE attendance SET deleted_at = NULL WHERE id = ?');
                $upd->execute([$id]);
            } catch (PDOException $ex) {
                if (str_contains((string) $ex->getMessage(), 'uq_active_attendance')) {
                    throw new RuntimeException('恢复失败：该员工已有另一条进行中的记录。请先处理那条再恢复本记录。');
                }
                throw $ex;
            }
            writeAuditLog($pdo, $id, 'restore', $rec['deleted_at'], null, $reason ?: null);
            $msg = '记录已恢复。';
        }
        else {
            throw new RuntimeException('未知操作。');
        }

        $pdo->commit();
        $_SESSION['flash'] = ['type' => 'success', 'msg' => $msg];
        header('Location: ' . $base . '/admin/edit_record.php?id=' . $id);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        header('Location: ' . $base . '/admin/edit_record.php?id=' . $id);
        exit;
    }
}

$brStmt = $pdo->prepare('SELECT * FROM breaks WHERE attendance_id = ? ORDER BY break_start');
$brStmt->execute([$id]);
$breaks = $brStmt->fetchAll();

$logStmt = $pdo->prepare('SELECT * FROM audit_log WHERE attendance_id = ? ORDER BY changed_at DESC');
$logStmt->execute([$id]);
$logs = $logStmt->fetchAll();

$cls = ['working' => 'badge-working', 'on_break' => 'badge-break', 'done' => 'badge-done', 'abnormal' => 'badge-abnormal'];
$txt = ['working' => '工作中', 'on_break' => '休息中', 'done' => '完成', 'abnormal' => '异常'];

function dtToInput(?string $dt): string {
    if (!$dt) return '';
    $ts = strtotime($dt);
    if ($ts === false) return '';
    return date('Y-m-d\TH:i', $ts);
}

$pageTitle = '修改记录 · 打卡系统';
$pageRole  = 'admin';
$activeNav = 'records';
require __DIR__ . '/../includes/header.php';
?>

<div class="row-between mb-4">
  <div>
    <h1>修改记录 #<?= (int) $rec['id'] ?></h1>
    <p class="text-muted">员工 <strong><?= h($rec['emp_name']) ?></strong> · 归属日 <?= h($rec['work_date']) ?></p>
  </div>
  <a class="btn btn-ghost btn-sm" href="<?= h($base) ?>/admin/records.php">← 返回记录列表</a>
</div>

<?php if ($flash): ?>
  <div class="<?= $flash['type'] === 'error' ? 'form-error' : 'form-success' ?> mb-4">
    <?= h($flash['msg']) ?>
  </div>
<?php endif; ?>

<?php if (!empty($rec['deleted_at'])): ?>
  <div class="alert alert-warning mb-4">
    <div class="grow">
      <strong>该记录已删除</strong> · 删除时间 <?= h($rec['deleted_at']) ?>
    </div>
    <form method="post" data-guard>
      <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="action" value="restore">
      <input type="hidden" name="id" value="<?= (int) $rec['id'] ?>">
      <button class="btn btn-success btn-sm" type="submit">恢复</button>
    </form>
  </div>
<?php endif; ?>

<div class="bento mb-5">
  <div class="card">
    <div class="card-title">当前状态</div>
    <div>
      <span class="badge <?= h($cls[$rec['status']] ?? '') ?>"><?= h($txt[$rec['status']] ?? $rec['status']) ?></span>
      <?php if ((int) $rec['edited_by_admin'] === 1): ?>
        <span class="badge badge-edited">已修改</span>
      <?php endif; ?>
    </div>
  </div>
  <div class="card">
    <div class="card-title">工时（已扣休息）</div>
    <div class="card-value"><?= $rec['work_minutes'] !== null ? h(fmtMinutes((int) $rec['work_minutes'])) : '<span style="color:var(--muted)">—</span>' ?></div>
    <small class="text-muted">休息合计 <?= h(fmtMinutes((int) ($rec['break_minutes'] ?? 0))) ?></small>
  </div>
  <div class="card">
    <div class="card-title">休息次数</div>
    <div class="card-value"><?= count($breaks) ?></div>
  </div>
</div>

<div class="card mb-5">
  <h2 class="mb-3">修改打卡时间</h2>
  <form method="post" data-guard class="stack">
    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="edit_times">
    <input type="hidden" name="id" value="<?= (int) $rec['id'] ?>">

    <div class="row" style="gap: var(--space-4); flex-wrap:wrap;">
      <div class="form-group grow" style="min-width:240px;">
        <label class="form-label">Check In 时间 *</label>
        <input class="form-input" name="check_in" type="datetime-local"
               value="<?= h(dtToInput($rec['check_in'])) ?>" required>
        <small class="form-hint">原值：<?= h($rec['check_in']) ?></small>
      </div>
      <div class="form-group grow" style="min-width:240px;">
        <label class="form-label">Check Out 时间</label>
        <input class="form-input" name="check_out" type="datetime-local"
               value="<?= h(dtToInput($rec['check_out'])) ?>">
        <small class="form-hint">
          原值：<?= $rec['check_out'] ? h($rec['check_out']) : '（未填写）' ?>
          <?php if (!$rec['check_out']): ?>
            <br>建议：员工大约下班时间（参考最后操作）
          <?php endif; ?>
        </small>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">修改原因 *</label>
      <textarea class="form-textarea" name="reason" required maxlength="500" placeholder="例：员工忘记 Check Out，依员工口述补登"></textarea>
    </div>

    <div class="row">
      <button class="btn btn-primary" type="submit">保存修改</button>
      <a class="btn btn-ghost" href="<?= h($base) ?>/admin/edit_record.php?id=<?= (int) $rec['id'] ?>">取消</a>
    </div>
  </form>
</div>

<?php if (!empty($breaks)): ?>
<div class="card mb-5">
  <h2 class="mb-3">休息记录</h2>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>开始</th><th>结束</th><th class="num">时长</th></tr></thead>
      <tbody>
        <?php foreach ($breaks as $br): ?>
          <tr>
            <td class="num"><?= h($br['break_start']) ?></td>
            <td class="num"><?= $br['break_end'] ? h($br['break_end']) : '<span class="text-muted">—</span>' ?></td>
            <td class="num"><?= h(fmtMinutes(diffMinutes($br['break_start'], $br['break_end']))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php if (empty($rec['deleted_at'])): ?>
<div class="card mb-5">
  <h2 class="mb-3 text-danger">删除记录</h2>
  <p class="text-muted small mb-3">软删除：该记录从员工月报与统计中消失，但仍可在"显示已删除"中找回。</p>
  <form method="post" data-guard class="stack">
    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="soft_delete">
    <input type="hidden" name="id" value="<?= (int) $rec['id'] ?>">
    <div class="form-group">
      <label class="form-label">删除原因 *</label>
      <textarea class="form-textarea" name="reason" required maxlength="500" placeholder="例：误操作打卡 / 重复记录"></textarea>
    </div>
    <button class="btn btn-danger"
            type="submit"
            onclick="return confirm('确定删除这条记录？删除后该记录不会出现在统计中。');">
      软删除此记录
    </button>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2 class="mb-3">修改历史</h2>
  <?php if (empty($logs)): ?>
    <p class="text-muted">暂无修改记录。</p>
  <?php else: ?>
    <div class="stack">
      <?php foreach ($logs as $log):
        $actionTxt = ['edit_times' => '修改时间', 'soft_delete' => '软删除', 'restore' => '恢复', 'manual_add' => '手动补登'][$log['action']] ?? $log['action'];
      ?>
        <div class="card" style="background: var(--surface-2);">
          <div class="row-between">
            <div>
              <strong><?= h($actionTxt) ?></strong>
              <?php if (!empty($log['actor'])): ?>
                <span class="text-muted small">· 操作人 <?= h($log['actor']) ?></span>
              <?php endif; ?>
            </div>
            <small class="text-muted num"><?= h($log['changed_at']) ?></small>
          </div>
          <?php if (!empty($log['reason'])): ?>
            <p class="mt-3"><?= nl2br(h($log['reason'])) ?></p>
          <?php endif; ?>
          <?php if (!empty($log['old_value']) || !empty($log['new_value'])): ?>
            <details class="mt-3">
              <summary class="text-muted small" style="cursor:pointer;">查看原值 / 新值</summary>
              <div class="row mt-3" style="align-items:flex-start;gap:var(--space-3);">
                <div class="grow">
                  <div class="text-muted small">原值</div>
                  <pre style="font-size:.78rem;background:var(--surface);padding:.5rem;border-radius:.5rem;overflow:auto;max-height:200px;"><?= h((string) $log['old_value']) ?></pre>
                </div>
                <div class="grow">
                  <div class="text-muted small">新值</div>
                  <pre style="font-size:.78rem;background:var(--surface);padding:.5rem;border-radius:.5rem;overflow:auto;max-height:200px;"><?= h((string) $log['new_value']) ?></pre>
                </div>
              </div>
            </details>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
