<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pdo = db();

$ym = $_GET['ym'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
    $ym = date('Y-m');
}

$start = $ym . '-01';
$end   = date('Y-m-d', strtotime($start . ' +1 month'));

$stmt = $pdo->prepare(<<<SQL
    SELECT a.*, e.name AS emp_name, e.hourly_rate
    FROM attendance a
    JOIN employees e ON e.id = a.employee_id
    WHERE a.deleted_at IS NULL
      AND a.work_date >= ? AND a.work_date < ?
    ORDER BY e.name, a.work_date, a.check_in
SQL);
$stmt->execute([$start, $end]);
$rows = $stmt->fetchAll();

$summaryStmt = $pdo->prepare(<<<SQL
    SELECT e.name, e.hourly_rate,
           COALESCE(SUM(a.work_minutes), 0) AS total_min,
           COUNT(DISTINCT CASE WHEN a.work_minutes > 0 THEN a.work_date END) AS days
    FROM employees e
    LEFT JOIN attendance a
      ON a.employee_id = e.id
     AND a.deleted_at IS NULL
     AND a.work_date >= ? AND a.work_date < ?
    GROUP BY e.id, e.name, e.hourly_rate
    ORDER BY e.name
SQL);
$summaryStmt->execute([$start, $end]);
$summary = $summaryStmt->fetchAll();

$filename = "attendance-{$ym}.csv";

while (ob_get_level() > 0) ob_end_clean();

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');

fputcsv($out, ['== 月度汇总 ' . $ym . ' ==']);
fputcsv($out, ['员工', '时薪 (RM)', '出勤天数', '总分钟', '总小时', '应付薪水 (RM)']);
$grandMin = 0;
$grandSal = 0.0;
foreach ($summary as $s) {
    $min = (int) $s['total_min'];
    $sal = ($min / 60) * (float) $s['hourly_rate'];
    $grandMin += $min;
    $grandSal += $sal;
    fputcsv($out, [
        $s['name'],
        number_format((float) $s['hourly_rate'], 2, '.', ''),
        (int) $s['days'],
        $min,
        number_format($min / 60, 2, '.', ''),
        number_format($sal, 2, '.', ''),
    ]);
}
fputcsv($out, ['合计', '', '', $grandMin, number_format($grandMin / 60, 2, '.', ''), number_format($grandSal, 2, '.', '')]);
fputcsv($out, []);

fputcsv($out, ['== 详细记录 ==']);
fputcsv($out, ['员工', '归属日', 'Check In', 'Check Out', '工时(分)', '工时(小时)', '休息(分)', '状态', '是否被修改', '时薪 (RM)', '当日工资 (RM)']);

$statusMap = ['working' => '工作中', 'on_break' => '休息中', 'done' => '完成', 'abnormal' => '异常'];

foreach ($rows as $r) {
    $min = (int) ($r['work_minutes'] ?? 0);
    $sal = ($min / 60) * (float) $r['hourly_rate'];
    fputcsv($out, [
        $r['emp_name'],
        $r['work_date'],
        $r['check_in'],
        $r['check_out'] ?? '',
        $min,
        number_format($min / 60, 2, '.', ''),
        (int) ($r['break_minutes'] ?? 0),
        $statusMap[$r['status']] ?? $r['status'],
        ((int) $r['edited_by_admin'] === 1) ? '是' : '否',
        number_format((float) $r['hourly_rate'], 2, '.', ''),
        number_format($sal, 2, '.', ''),
    ]);
}

fclose($out);
exit;
