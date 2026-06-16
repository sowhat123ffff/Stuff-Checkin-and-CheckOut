<?php
/**
 * Admin quick fill: record "specialist worked X hours on date Y".
 * Pure POST + PRG, reuses logManualWork(); flagged as admin-entered and audited.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo  = db();
$base = basePath();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($base . '/admin/add_record.php');
}

checkCsrf();

try {
    $empId    = (int) ($_POST['employee_id'] ?? 0);
    $hoursRaw = trim((string) ($_POST['hours'] ?? ''));
    $workDate = trim((string) ($_POST['work_date'] ?? ''));
    $reason   = trim((string) ($_POST['reason'] ?? ''));

    $emp = getEmployeeById($pdo, $empId);
    if (!$emp) {
        throw new RuntimeException('请选择有效员工。');
    }
    if ($workDate === '') {
        $workDate = todayDate();
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate) || strtotime($workDate) === false) {
        throw new RuntimeException('日期格式不正确。');
    }
    if ($workDate > todayDate()) {
        throw new RuntimeException('不能补填未来日期的工时。');
    }
    if ($hoursRaw === '' || !is_numeric($hoursRaw)) {
        throw new RuntimeException('请填写有效的工作小时数。');
    }
    $hours = (float) $hoursRaw;
    if ($hours <= 0) {
        throw new RuntimeException('工作小时数必须大于 0。');
    }
    if ($hours > 24) {
        throw new RuntimeException('单次补填不能超过 24 小时。');
    }
    if ($reason === '') {
        throw new RuntimeException('请填写补登原因。');
    }
    if (mb_strlen($reason) > 500) {
        throw new RuntimeException('原因不能超过 500 字。');
    }

    $minutes = (int) round($hours * 60);
    if ($minutes < 1) {
        throw new RuntimeException('工作时长太短，请至少填写几分钟。');
    }

    $pdo->beginTransaction();
    try {
        $newId = logManualWork($pdo, $empId, $workDate, $minutes, null);
        // Mark as admin-entered so the record carries the "已修改" provenance badge.
        $pdo->prepare('UPDATE attendance SET edited_by_admin = 1 WHERE id = ?')->execute([$newId]);

        $detail = json_encode([
            'work_date'    => $workDate,
            'work_minutes' => $minutes,
        ], JSON_UNESCAPED_UNICODE);
        writeAuditLog($pdo, $newId, 'manual_add_hours', null, $detail, $reason);

        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }

    $_SESSION['flash'] = [
        'type' => 'success',
        'msg'  => sprintf('已为 %s 补填 %s 的工时：%s。', $emp['name'], $workDate, fmtMinutes($minutes)),
    ];
    redirect($base . '/admin/edit_record.php?id=' . $newId);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
    redirect($base . '/admin/add_record.php');
}
