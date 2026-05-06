# 员工打卡系统（Shopee 数字商品店专用）

一套基于 PHP + SQLite 的轻量级员工打卡系统，部署在 XAMPP 上，适合 1～10 人的小团队。

## 功能

### 员工
- 选名字直接登入（无需密码）
- Check In / Check Out 大按钮
- Start Break / Resume，休息时间不计入工时
- 实时显示已工作时长（秒级跳动）
- 月度日历 + 总工时 + 预估薪水 + 柱状图
- 今日 / 本周 / 本月工时三档汇总
- 账号被停用后仍可完成正在进行的打卡（带醒目警告）

### 老板（Admin）
- 实时面板：员工状态、今日 / 本月统计
- 自动每 30 秒刷新（页面隐藏时暂停，回到前台立即刷新）
- 自动扫描异常（Check In 超过 12h 未 Check Out）
- 修改 / 补登 / 软删除 / 恢复 任何记录（必填原因，写审计日志含操作者）
- 月度报表 + 一键导出 CSV（Excel 直开，中文不乱码）
- 员工管理（增 / 改 / 停用 / 改时薪）
- 修改 admin 密码（含登录失败 5 次锁定 60 秒）
- 记录列表：员工 / 月份 / 状态 / 关键字 多维筛选 + 分页 + 快速筛选

### 通用
- 主题切换：跟随系统 / 亮色 / 暗色（持久化、跨标签同步、无 FOUC）
- 键盘快捷键：`T` 切主题，`Esc` 关闭 Toast
- 完整的可访问性：ARIA 标签、焦点轮廓、跳到主内容、屏幕阅读器友好
- 移动端 / 平板 / 桌面响应式布局
- 打印友好的报表样式（隐藏导航和按钮）
- 会话超时（24 小时无操作自动登出）

## 安装步骤

### 前置条件
- XAMPP（包含 PHP 8 + Apache，**不需要 MySQL**）
- 现代浏览器（Chrome / Edge 120+，Safari 17+，Firefox 121+）

### 1. 把项目放到 htdocs

把整个 `打卡` 文件夹放到 XAMPP 的 `htdocs` 下：

```
c:\xampp3\htdocs\打卡\
```

### 2. 启动 Apache

打开 XAMPP Control Panel，启动 **Apache**（不需要启动 MySQL）。

### 3. 检查 PHP 扩展

确认 `php.ini` 已开启 `pdo_sqlite`：

```ini
extension=pdo_sqlite
```

XAMPP 默认是开的；如果不是，去掉前面的 `;` 然后重启 Apache。

### 4. 访问

浏览器打开：

```
http://localhost/打卡/
```

第一次访问时系统会自动：
- 创建 `data/app.db` 数据库文件
- 建好所有数据表
- 写入默认 admin 密码 `admin123`
- 建一名示例员工 `Ali`（时薪 0）

### 5. 首次使用

1. 点页面右下角的 **「老板登入」**
2. 用密码 **`admin123`** 登入
3. 立刻去 **设置 → 修改 Admin 密码** 改一个安全密码
4. 进 **员工管理**：把 `Ali` 改成你员工的真实名字、设好时薪
5. 退出 admin，让员工在登录页选自己的名字开始打卡

## 文件结构

```
打卡/
├── index.php              员工登入（选名字）
├── logout.php
├── README.md              本文件
├── data/                  数据库目录（自动生成，含 .htaccess 防下载）
│   ├── .htaccess          Require all denied
│   ├── .gitignore         *.db
│   └── app.db             ← 你的所有打卡数据都在这一个文件
├── config/
│   └── db.php             PDO sqlite + 自动建表 + 自动 seed
├── includes/
│   ├── auth.php
│   ├── functions.php      工时 / 薪水 / 时间工具
│   ├── header.php
│   └── footer.php
├── api/                   员工的 4 个打卡 API
│   ├── check_in.php
│   ├── check_out.php
│   ├── break_start.php
│   └── break_end.php
├── employee/
│   ├── dashboard.php      打卡主页
│   └── my_report.php      月度报表
├── admin/
│   ├── login.php
│   ├── dashboard.php      实时面板 + 异常提醒
│   ├── employees.php
│   ├── records.php        所有记录列表 + 筛选
│   ├── edit_record.php    修改 / 软删除 / 恢复 + 审计日志
│   ├── add_record.php     手动补登记录
│   ├── reports.php        月度报表
│   ├── export_csv.php     CSV 导出
│   └── settings.php       修改密码
└── assets/
    ├── css/
    │   ├── tokens.css     设计 token（颜色 / 间距 / 字号）
    │   ├── base.css       reset + 排版
    │   ├── components.css 卡片 / 按钮 / 表单 / 计时器 / 日历
    │   └── app.css        @layer 入口
    └── js/
        └── app.js         实时计时器 + Toast + 表单 fetch
```

## 关键规则

- **归属日期**：以 Check In 当天为准（跨夜算前一天）
- **工时**：`(Check Out - Check In) - 休息总时长`
- **薪水**：`总工时小时 × 时薪`
- **异常**：Check In 后超过 12 小时仍未 Check Out → 自动标记 `abnormal`
- **审计**：每次老板修改 / 补登 / 删除 / 恢复，都会写入 `audit_log`，员工月报会显示「已修改」标签

## 数据备份

整个数据库就是一个文件 `data/app.db`，备份就是复制这个文件。

### 推荐做法
- **手动**：每周把 `data/app.db` 复制到云盘 / U 盘
- **自动**：用 Windows 任务计划程序，每天凌晨 3 点跑一次：

```bat
xcopy /Y "c:\xampp3\htdocs\打卡\data\app.db" "D:\Backup\daka\app-%date:~0,4%-%date:~5,2%-%date:~8,2%.db"
```

### 恢复
把备份文件改名为 `app.db`，覆盖到 `data/` 即可。

## 安全说明

- `data/.htaccess` 已配置 `Require all denied`，外部无法直接通过 `http://localhost/打卡/data/app.db` 下载数据库
- 所有写操作都用 PDO 预处理（防 SQL 注入）
- 所有用户输入输出都过 `htmlspecialchars`（防 XSS）
- 所有写操作都需要 CSRF token
- Admin 密码用 `password_hash`（bcrypt）存储
- Admin 登录失败 5 次自动锁定 60 秒
- 数据库部分唯一索引保证同一员工同时只有一条进行中的打卡记录（防止并发竞态）
- 会话 24 小时无活动自动失效
- Logout 检查 Referer 同源，防止恶意网站强制登出
- 审计日志记录每次修改的操作者（admin 或员工），便于追溯

## 浏览器兼容

需要现代浏览器（2024 年后版本）：
- Chrome / Edge 120+
- Safari 17+
- Firefox 121+

使用了 CSS Nesting、`light-dark()`、`@container`、`:has()`、OKLCH 色彩等现代特性。
不支持 IE / 旧 Safari。

## 默认值

| 项目 | 默认值 | 备注 |
|---|---|---|
| Admin 密码 | `admin123` | 首次登入后请立刻修改 |
| 初始员工 | `Ali` | 时薪 0，请改成实际值 |
| 数据库文件 | `data/app.db` | 首次访问时自动生成 |

## 常见问题

**Q：员工说"看不到自己的名字了"？**
A：到 admin 员工管理把员工设回 `启用中`。

**Q：员工忘记 Check Out 怎么办？**
A：到 admin 总览 → 异常提醒 → 立即处理 → 填补登 Check Out 时间和原因。原始数据会留在审计日志。

**Q：员工说工时被改了？**
A：让员工在月报上鼠标悬浮"已修改"标签，或到 admin → 记录列表 → 查看 → 看修改历史，里面有原因。

**Q：怎么换电脑？**
A：把整个 `打卡/` 文件夹（含 `data/app.db`）复制过去就行。

**Q：可以多人在同一台电脑登入吗？**
A：浏览器层面是单 session，但可以用不同的浏览器（如 Chrome + Edge）或浏览器的隐私模式让员工 + 老板同时登入。

## 后续可加功能（已留扩展空间）

- 下班时填写 Conversation / Order 数（数据库字段已留）
- Telegram / WhatsApp 通知
- 拍照打卡 / GPS 定位
- PDF 工资单
- 多语言切换
- 多管理员账号
- 双因素认证（2FA）

---

如有问题或建议，请联系系统维护者。
