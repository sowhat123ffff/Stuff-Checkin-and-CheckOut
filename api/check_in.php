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

scanAbnormals($pdo);

if (getActiveAttendance($pdo, $empId) !== null) {
    jsonErr('你当前已经在上班中，请先 Check Out 或继续工作。');
}

$now = nowStr();
$workDate = date('Y-m-d');

try {
    $stmt = $pdo->prepare(<<<SQL
        INSERT INTO attendance (employee_id, work_date, check_in, status)
        VALUES (?, ?, ?, 'working')
    SQL);
    $stmt->execute([$empId, $workDate, $now]);
} catch (PDOException $e) {
    if (str_contains((string) $e->getMessage(), 'uq_active_attendance')) {
        jsonErr('打卡冲突：你已在另一处打开了一条进行中的记录。请刷新页面后再试。', 409);
    }
    throw $e;
}

jsonOk(['message' => '上班打卡成功！开始工作 💪']);
