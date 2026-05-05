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
if ($active['status'] !== 'on_break') {
    jsonErr('你当前不在休息状态。');
}

$openBreak = getOpenBreak($pdo, (int) $active['id']);
if ($openBreak === null) {
    jsonErr('没有进行中的休息记录。');
}

$pdo->beginTransaction();
try {
    $now = nowStr();
    $stmt = $pdo->prepare('UPDATE breaks SET break_end = ? WHERE id = ?');
    $stmt->execute([$now, (int) $openBreak['id']]);

    $stmt = $pdo->prepare("UPDATE attendance SET status = 'working' WHERE id = ?");
    $stmt->execute([(int) $active['id']]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    jsonErr('结束休息失败：' . $e->getMessage(), 500);
}

jsonOk(['message' => '继续工作 🔥']);
