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

$stmt = $pdo->prepare(<<<SQL
    INSERT INTO attendance (employee_id, work_date, check_in, status)
    VALUES (?, ?, ?, 'working')
SQL);
$stmt->execute([$empId, $workDate, $now]);

jsonOk(['message' => '上班打卡成功！开始工作 💪']);
