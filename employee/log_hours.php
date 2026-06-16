<?php
/**
 * Self-service manual work-hours entry (fallback when the timer is unusable).
 * Pure POST + PRG: validate, insert, flash, redirect back to the dashboard.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

requireEmployee();

$pdo   = db();
$base  = basePath();
$empId = (int) currentEmployeeId();

// Only POST is meaningful here; bounce stray GETs back to the dashboard.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($base . '/employee/dashboard.php');
}

checkCsrf();

$emp = getEmployeeById($pdo, $empId);
if (!$emp) {
    $_SESSION = [];
    session_destroy();
    redirect(loginUrl());
}

try {
    $hoursRaw = trim((string) ($_POST['hours'] ?? ''));
    $workDate = trim((string) ($_POST['work_date'] ?? ''));
    $note     = trim((string) ($_POST['note'] ?? ''));

    if ($workDate === '') {
        $workDate = todayDate();
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate) || strtotime($workDate) === false) {
        throw new RuntimeException('日期格式不正确。');
    }
    if ($workDate > todayDate()) {
        throw new RuntimeException('不能填写未来日期的工时。');
    }
    // Allow back-filling recent days, but block obviously wrong dates.
    if (strtotime($workDate) < strtotime('-60 days')) {
        throw new RuntimeException('只能填写最近 60 天内的工时，更早的请联系老板补登。');
    }

    if ($hoursRaw === '' || !is_numeric($hoursRaw)) {
        throw new RuntimeException('请填写有效的工作小时数。');
    }
    $hours = (float) $hoursRaw;
    if ($hours <= 0) {
        throw new RuntimeException('工作小时数必须大于 0。');
    }
    if ($hours > 24) {
        throw new RuntimeException('单次填写不能超过 24 小时。');
    }
    if (mb_strlen($note) > 500) {
        throw new RuntimeException('备注不能超过 500 字。');
    }

    $minutes = (int) round($hours * 60);
    if ($minutes < 1) {
        throw new RuntimeException('工作时长太短，请至少填写几分钟。');
    }

    $pdo->beginTransaction();
    try {
        $newId = logManualWork($pdo, $empId, $workDate, $minutes, $note !== '' ? $note : null);

        $detail = json_encode([
            'work_date'    => $workDate,
            'work_minutes' => $minutes,
            'note'         => $note !== '' ? $note : null,
        ], JSON_UNESCAPED_UNICODE);
        writeAuditLog($pdo, $newId, 'self_log', null, $detail, '员工自助填写工时（计时器不可用时的补填）');

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $_SESSION['flash'] = [
        'type' => 'success',
        'msg'  => sprintf('已记录 %s 的工时：%s。', $workDate, fmtMinutes($minutes)),
    ];
} catch (Throwable $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
}

redirect($base . '/employee/dashboard.php');
