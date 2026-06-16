<?php
/**
 * SQLite 数据库连接 + 自动建表 + 自动 seed
 *
 * 使用方式：require __DIR__ . '/../config/db.php';
 * 然后通过 db() 函数获取 PDO 实例。
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Kuala_Lumpur');

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dataDir = __DIR__ . '/../data';
    $dbPath  = $dataDir . '/app.db';

    if (!is_dir($dataDir)) {
        if (!mkdir($dataDir, 0775, true) && !is_dir($dataDir)) {
            throw new RuntimeException("无法创建 data 目录: {$dataDir}");
        }
    }

    $isFresh = !file_exists($dbPath);

    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA journal_mode = WAL;');

    initSchema($pdo);
    seedDefaults($pdo);

    return $pdo;
}

function initSchema(PDO $pdo): void
{
    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS employees (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          name TEXT NOT NULL,
          hourly_rate REAL DEFAULT 0,
          is_active INTEGER DEFAULT 1,
          created_at TEXT DEFAULT (datetime('now','localtime'))
        );
    SQL);

    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS settings (
          k TEXT PRIMARY KEY,
          v TEXT
        );
    SQL);

    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS attendance (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          employee_id INTEGER NOT NULL,
          work_date TEXT NOT NULL,
          check_in TEXT NOT NULL,
          check_out TEXT,
          work_minutes INTEGER,
          break_minutes INTEGER DEFAULT 0,
          conversations INTEGER DEFAULT 0,
          orders_handled INTEGER DEFAULT 0,
          note TEXT,
          status TEXT DEFAULT 'working'
            CHECK (status IN ('working','on_break','done','abnormal')),
          -- 'clock' = live check in/out timer, 'manual' = self-reported hours
          entry_type TEXT NOT NULL DEFAULT 'clock',
          edited_by_admin INTEGER DEFAULT 0,
          deleted_at TEXT,
          FOREIGN KEY (employee_id) REFERENCES employees(id)
        );
    SQL);

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_emp_date ON attendance(employee_id, work_date);');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_status ON attendance(status);');
    /* 同一个员工在任意时刻只能有 1 条进行中的考勤记录（部分唯一索引）。
     * 这是数据库层面的保护，防止用户在两个标签页同时点 Check In 造成的竞态。
     */
    $pdo->exec(<<<SQL
        CREATE UNIQUE INDEX IF NOT EXISTS uq_active_attendance
        ON attendance(employee_id)
        WHERE deleted_at IS NULL AND status IN ('working','on_break');
    SQL);

    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS breaks (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          attendance_id INTEGER NOT NULL,
          break_start TEXT NOT NULL,
          break_end TEXT,
          FOREIGN KEY (attendance_id) REFERENCES attendance(id) ON DELETE CASCADE
        );
    SQL);

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_break_att ON breaks(attendance_id);');

    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS audit_log (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          attendance_id INTEGER,
          action TEXT,
          old_value TEXT,
          new_value TEXT,
          reason TEXT,
          actor TEXT,
          changed_at TEXT DEFAULT (datetime('now','localtime'))
        );
    SQL);

    runMigrations($pdo);
}

/**
 * 老库平滑升级：补充新字段。
 */
function runMigrations(PDO $pdo): void
{
    $auditCols = $pdo->query("PRAGMA table_info(audit_log)")->fetchAll();
    $auditNames = array_map(static fn ($r) => (string) $r['name'], $auditCols);
    if (!in_array('actor', $auditNames, true)) {
        $pdo->exec('ALTER TABLE audit_log ADD COLUMN actor TEXT');
    }

    $attCols = $pdo->query("PRAGMA table_info(attendance)")->fetchAll();
    $attNames = array_map(static fn ($r) => (string) $r['name'], $attCols);
    if (!in_array('entry_type', $attNames, true)) {
        $pdo->exec("ALTER TABLE attendance ADD COLUMN entry_type TEXT NOT NULL DEFAULT 'clock'");
    }
}

function seedDefaults(PDO $pdo): void
{
    $cnt = (int) $pdo->query('SELECT COUNT(*) FROM employees')->fetchColumn();
    if ($cnt === 0) {
        $stmt = $pdo->prepare('INSERT INTO employees (name, hourly_rate, is_active) VALUES (?, ?, 1)');
        $stmt->execute(['Ali', 0]);
    }

    $hasPwd = (int) $pdo->query("SELECT COUNT(*) FROM settings WHERE k = 'admin_password'")->fetchColumn();
    if ($hasPwd === 0) {
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)');
        $stmt->execute(['admin_password', $hash]);
    }
}
