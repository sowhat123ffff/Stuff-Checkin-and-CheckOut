<?php
/**
 * 工时 / 薪水 / 时间工具函数
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

if (!function_exists('h')) {
    function h(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

function nowStr(): string
{
    return date('Y-m-d H:i:s');
}

function todayDate(): string
{
    return date('Y-m-d');
}

/**
 * 计算两个 datetime 字符串之间的分钟差。
 * 容错：如果输入为空或非法，返回 0。
 */
function diffMinutes(?string $start, ?string $end): int
{
    if (!$start || !$end) {
        return 0;
    }
    $s = strtotime($start);
    $e = strtotime($end);
    if ($s === false || $e === false) {
        return 0;
    }
    $diff = (int) floor(($e - $s) / 60);
    return max(0, $diff);
}

/**
 * 从 attendance.id 读出休息总分钟数（仅 break_end 已填写的部分）。
 */
function sumBreakMinutes(PDO $pdo, int $attendanceId): int
{
    $stmt = $pdo->prepare('SELECT break_start, break_end FROM breaks WHERE attendance_id = ?');
    $stmt->execute([$attendanceId]);
    $total = 0;
    foreach ($stmt->fetchAll() as $row) {
        $total += diffMinutes($row['break_start'], $row['break_end']);
    }
    return $total;
}

/**
 * 把分钟转成 "Xh Ym" 形式。
 */
function fmtMinutes(int $minutes): string
{
    $minutes = max(0, $minutes);
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    if ($h === 0) {
        return "{$m}m";
    }
    if ($m === 0) {
        return "{$h}h";
    }
    return "{$h}h {$m}m";
}

/**
 * 把分钟转成 "Xh Ym Zs"（含秒），用于实时计时器初始展示。
 */
function fmtSecondsHMS(int $sec): string
{
    $sec = max(0, $sec);
    $h = intdiv($sec, 3600);
    $m = intdiv($sec % 3600, 60);
    $s = $sec % 60;
    return sprintf('%02d:%02d:%02d', $h, $m, $s);
}

function fmtMoney(float $value): string
{
    return 'RM ' . number_format($value, 2);
}

/**
 * 取得员工当前进行中（未 done、未删除）的考勤记录。
 */
function getActiveAttendance(PDO $pdo, int $employeeId): ?array
{
    $stmt = $pdo->prepare(<<<SQL
        SELECT * FROM attendance
        WHERE employee_id = ?
          AND deleted_at IS NULL
          AND status IN ('working','on_break')
        ORDER BY check_in DESC
        LIMIT 1
    SQL);
    $stmt->execute([$employeeId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * 取得当前正在进行的休息（break_end IS NULL）。
 */
function getOpenBreak(PDO $pdo, int $attendanceId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM breaks WHERE attendance_id = ? AND break_end IS NULL ORDER BY break_start DESC LIMIT 1');
    $stmt->execute([$attendanceId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * 自动扫描异常：check_in 超过 12 小时但仍未 check_out 的记录，把 status 标记为 abnormal。
 * 不修改 check_out，留给 Admin 手动补登。
 */
function scanAbnormals(PDO $pdo): int
{
    $cutoff = date('Y-m-d H:i:s', time() - 12 * 3600);
    $stmt = $pdo->prepare(<<<SQL
        UPDATE attendance
        SET status = 'abnormal'
        WHERE deleted_at IS NULL
          AND check_out IS NULL
          AND status IN ('working','on_break')
          AND check_in <= ?
    SQL);
    $stmt->execute([$cutoff]);
    return $stmt->rowCount();
}

/**
 * 重新计算某条 attendance 的 work_minutes / break_minutes。
 * 如果 check_out 还是空，work_minutes 为 NULL。
 */
function recalcAttendance(PDO $pdo, int $attendanceId): void
{
    $stmt = $pdo->prepare('SELECT * FROM attendance WHERE id = ?');
    $stmt->execute([$attendanceId]);
    $row = $stmt->fetch();
    if (!$row) {
        return;
    }

    $breakMin = sumBreakMinutes($pdo, $attendanceId);
    $workMin  = null;

    if (!empty($row['check_out'])) {
        $gross   = diffMinutes($row['check_in'], $row['check_out']);
        $workMin = max(0, $gross - $breakMin);
    }

    $upd = $pdo->prepare('UPDATE attendance SET work_minutes = ?, break_minutes = ? WHERE id = ?');
    $upd->execute([$workMin, $breakMin, $attendanceId]);
}

/**
 * Insert a self-reported (manual) work record.
 *
 * Used as a fallback when the live Check In / Check Out timer is unavailable
 * (e.g. the worker forgot to clock in). The row is stored as a completed
 * attendance entry so it flows into every existing summary (today / week /
 * month / salary) with no special-casing.
 *
 * check_in / check_out are synthesized from work_date only to satisfy the
 * NOT NULL schema and keep recalcAttendance() consistent; the UI renders these
 * rows as "手动填报" instead of real clock times.
 *
 * @return int The new attendance row id.
 */
function logManualWork(PDO $pdo, int $employeeId, string $workDate, int $minutes, ?string $note = null): int
{
    $minutes  = max(1, $minutes);
    $checkIn  = $workDate . ' 00:00:00';
    $checkOut = date('Y-m-d H:i:s', strtotime($checkIn) + $minutes * 60);

    $stmt = $pdo->prepare(<<<SQL
        INSERT INTO attendance
            (employee_id, work_date, check_in, check_out, work_minutes, break_minutes, note, status, entry_type)
        VALUES (?, ?, ?, ?, ?, 0, ?, 'done', 'manual')
    SQL);
    $stmt->execute([$employeeId, $workDate, $checkIn, $checkOut, $minutes, $note !== '' ? $note : null]);

    return (int) $pdo->lastInsertId();
}

function getEmployeeById(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM employees WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function getActiveEmployees(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM employees WHERE is_active = 1 ORDER BY name ASC')->fetchAll();
}

function getAllEmployees(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM employees ORDER BY is_active DESC, name ASC')->fetchAll();
}

function getSetting(PDO $pdo, string $key): ?string
{
    $stmt = $pdo->prepare('SELECT v FROM settings WHERE k = ?');
    $stmt->execute([$key]);
    $v = $stmt->fetchColumn();
    return $v === false ? null : (string) $v;
}

function setSetting(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare(<<<SQL
        INSERT INTO settings (k, v) VALUES (?, ?)
        ON CONFLICT(k) DO UPDATE SET v = excluded.v
    SQL);
    $stmt->execute([$key, $value]);
}

/**
 * 本周（周一 ~ 周日）的工时合计、薪水合计。
 */
function getWeekSummary(PDO $pdo, int $employeeId): array
{
    $monday = date('Y-m-d', strtotime('monday this week'));
    $sunday = date('Y-m-d', strtotime('sunday this week'));
    $endExclusive = date('Y-m-d', strtotime($sunday . ' +1 day'));

    $stmt = $pdo->prepare(<<<SQL
        SELECT COALESCE(SUM(work_minutes), 0) AS m,
               COUNT(DISTINCT CASE WHEN work_minutes > 0 THEN work_date END) AS d
        FROM attendance
        WHERE employee_id = ?
          AND deleted_at IS NULL
          AND work_date >= ?
          AND work_date < ?
    SQL);
    $stmt->execute([$employeeId, $monday, $endExclusive]);
    $row = $stmt->fetch();

    $emp  = getEmployeeById($pdo, $employeeId);
    $rate = (float) ($emp['hourly_rate'] ?? 0);
    $totalMin = (int) ($row['m'] ?? 0);

    return [
        'total_minutes' => $totalMin,
        'days_worked'   => (int) ($row['d'] ?? 0),
        'salary'        => ($totalMin / 60) * $rate,
        'monday'        => $monday,
        'sunday'        => $sunday,
    ];
}

/**
 * 月度汇总：返回 [total_minutes, days_worked, salary, records]
 */
function getMonthSummary(PDO $pdo, int $employeeId, string $yearMonth): array
{
    $start = $yearMonth . '-01';
    $end   = date('Y-m-d', strtotime($start . ' +1 month'));

    $stmt = $pdo->prepare(<<<SQL
        SELECT * FROM attendance
        WHERE employee_id = ?
          AND deleted_at IS NULL
          AND work_date >= ?
          AND work_date < ?
        ORDER BY work_date ASC, check_in ASC
    SQL);
    $stmt->execute([$employeeId, $start, $end]);
    $records = $stmt->fetchAll();

    $totalMin = 0;
    $daySet   = [];
    foreach ($records as $r) {
        $totalMin += (int) ($r['work_minutes'] ?? 0);
        if (!empty($r['work_date'])) {
            $daySet[$r['work_date']] = true;
        }
    }

    $emp    = getEmployeeById($pdo, $employeeId);
    $rate   = (float) ($emp['hourly_rate'] ?? 0);
    $salary = ($totalMin / 60) * $rate;

    return [
        'total_minutes' => $totalMin,
        'days_worked'   => count($daySet),
        'salary'        => $salary,
        'records'       => $records,
        'hourly_rate'   => $rate,
    ];
}

/**
 * 写入审计日志。actor 为操作者标识（admin / employee 名），缺省时从 session 推断。
 */
function writeAuditLog(PDO $pdo, ?int $attendanceId, string $action, ?string $oldValue, ?string $newValue, ?string $reason, ?string $actor = null): void
{
    if ($actor === null) {
        if (!empty($_SESSION['is_admin'])) {
            $actor = (string) ($_SESSION['admin_name'] ?? '老板');
        } elseif (!empty($_SESSION['employee_name'])) {
            $actor = (string) $_SESSION['employee_name'];
        } else {
            $actor = '系统';
        }
    }
    $stmt = $pdo->prepare(<<<SQL
        INSERT INTO audit_log (attendance_id, action, old_value, new_value, reason, actor)
        VALUES (?, ?, ?, ?, ?, ?)
    SQL);
    $stmt->execute([$attendanceId, $action, $oldValue, $newValue, $reason, $actor]);
}

/**
 * 让 PHP 脚本回应 JSON。
 */
function jsonOk(array $data = []): never
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}

function jsonErr(string $message, int $httpCode = 400): never
{
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function requirePost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonErr('Method Not Allowed', 405);
    }
}
