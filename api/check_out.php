<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

requirePost();
checkCsrf();

if (!isEmployee()) {
    jsonErr('请先登录', 401);
}

$pdo = db();
$empId = currentEmployeeId();

$active = getActiveAttendance($pdo, $empId);
if ($active === null) {
    jsonErr('当前没有进行中的打卡记录。');
}

$pdo->beginTransaction();
try {
    $openBreak = getOpenBreak($pdo, (int) $active['id']);
    if ($openBreak !== null) {
        $stmt = $pdo->prepare('UPDATE breaks SET break_end = ? WHERE id = ?');
        $stmt->execute([nowStr(), (int) $openBreak['id']]);
    }

    $now = nowStr();
    $stmt = $pdo->prepare("UPDATE attendance SET check_out = ?, status = 'done' WHERE id = ?");
    $stmt->execute([$now, (int) $active['id']]);

    recalcAttendance($pdo, (int) $active['id']);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    jsonErr('下班失败：' . $e->getMessage(), 500);
}

$row = $pdo->prepare('SELECT work_minutes FROM attendance WHERE id = ?');
$row->execute([(int) $active['id']]);
$mins = (int) ($row->fetchColumn() ?: 0);

jsonOk([
    'message' => '下班成功！今日工时 ' . fmtMinutes($mins),
    'work_minutes' => $mins,
]);
