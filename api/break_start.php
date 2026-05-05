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
    jsonErr('请先 Check In 才能开始休息。');
}
if ($active['status'] === 'on_break') {
    jsonErr('你已经在休息中。');
}

$pdo->beginTransaction();
try {
    $now = nowStr();
    $stmt = $pdo->prepare('INSERT INTO breaks (attendance_id, break_start) VALUES (?, ?)');
    $stmt->execute([(int) $active['id'], $now]);

    $stmt = $pdo->prepare("UPDATE attendance SET status = 'on_break' WHERE id = ?");
    $stmt->execute([(int) $active['id']]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    jsonErr('开始休息失败：' . $e->getMessage(), 500);
}

jsonOk(['message' => '开始休息 ☕']);
