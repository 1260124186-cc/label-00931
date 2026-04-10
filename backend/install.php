<?php
/**
 * 聊天室系统 - 自动安装脚本
 * 访问域名时自动检测并执行数据库初始化
 */

// 检查是否已安装
$lockFile = __DIR__ . '/config/installed.lock';
if (file_exists($lockFile)) {
    header('Location: /');
    exit;
}

$error = '';
$success = false;

// 自动执行安装
try {
    // 加载数据库配置
    $dbConfig = require __DIR__ . '/config/database.php';

    // 连接数据库（先不选择数据库）
    $dsn = sprintf('mysql:host=%s;port=%d;charset=%s',
        $dbConfig['host'], $dbConfig['port'], $dbConfig['charset']);

    $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
    ]);

    // 读取 SQL 文件
    $sqlFile = __DIR__ . '/database/schema.sql';
    if (!file_exists($sqlFile)) {
        throw new Exception('数据库脚本文件不存在: database/schema.sql');
    }

    $sql = file_get_contents($sqlFile);
    $sql = str_replace('{DB_NAME}', $dbConfig['database'], $sql);

    // 按分号分割并逐条执行
    $statements = array_filter(
        array_map('trim', explode(';', $sql)),
        function($s) { return !empty($s) && $s !== "\n"; }
    );

    foreach ($statements as $statement) {
        if (!empty(trim($statement))) {
            $pdo->exec($statement);
        }
    }

    // 创建锁文件
    $lockDir = dirname($lockFile);
    if (!is_dir($lockDir)) {
        mkdir($lockDir, 0755, true);
    }
    file_put_contents($lockFile, json_encode([
        'installed_at' => date('Y-m-d H:i:s'),
        'version' => '1.0.0',
        'php_version' => PHP_VERSION,
    ]));

    // 创建上传目录
    $uploadDir = __DIR__ . '/storage/uploads';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    // 创建日志目录
    $logDir = __DIR__ . '/storage/logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }

    // 创建缓存目录
    $cacheDir = __DIR__ . '/storage/cache';
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0755, true);
    }

    $success = true;

} catch (Exception $e) {
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>聊天室 - 系统安装</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'PingFang SC', 'Microsoft YaHei', -apple-system, sans-serif;
            background: linear-gradient(135deg, #1a365d 0%, #2B6CB0 50%, #4299E1 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.2);
            padding: 48px 40px;
            max-width: 480px;
            width: 100%;
            text-align: center;
        }
        .icon {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 24px;
            font-size: 36px;
        }
        .icon-success { background: #f0fff4; color: #38A169; }
        .icon-error { background: #fff5f5; color: #E53E3E; }
        h1 {
            font-size: 24px;
            color: #2D3748;
            margin-bottom: 8px;
        }
        .subtitle {
            color: #718096;
            font-size: 14px;
            margin-bottom: 32px;
        }
        .info-box {
            background: #F7FAFC;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 24px;
            text-align: left;
        }
        .info-box h3 {
            font-size: 14px;
            color: #4A5568;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px dashed #E2E8F0;
            font-size: 14px;
        }
        .info-row:last-child { border-bottom: none; }
        .info-label { color: #718096; }
        .info-value { color: #2D3748; font-weight: 600; font-family: 'Fira Code', monospace; }
        .warning {
            background: #FFFBEB;
            border: 1px solid #F6E05E;
            border-radius: 8px;
            padding: 12px 16px;
            font-size: 13px;
            color: #975A16;
            margin-bottom: 24px;
            text-align: left;
        }
        .btn {
            display: inline-block;
            padding: 12px 32px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s;
            cursor: pointer;
            border: none;
        }
        .btn-primary {
            background: #2B6CB0;
            color: #fff;
        }
        .btn-primary:hover { background: #2c5282; transform: translateY(-1px); }
        .error-msg {
            background: #FFF5F5;
            border: 1px solid #FEB2B2;
            border-radius: 8px;
            padding: 16px;
            color: #C53030;
            font-size: 14px;
            margin-bottom: 24px;
            text-align: left;
            word-break: break-all;
        }
        .version { color: #A0AEC0; font-size: 12px; margin-top: 24px; }
    </style>
</head>
<body>
    <div class="card">
        <?php if ($success): ?>
            <div class="icon icon-success">✓</div>
            <h1>安装成功</h1>
            <p class="subtitle">聊天室系统已成功初始化，数据库已自动导入</p>

            <div class="info-box">
                <h3>🔑 管理员账号</h3>
                <div class="info-row">
                    <span class="info-label">用户名</span>
                    <span class="info-value">admin</span>
                </div>
                <div class="info-row">
                    <span class="info-label">密码</span>
                    <span class="info-value">password</span>
                </div>
            </div>

            <div class="info-box">
                <h3>📊 系统信息</h3>
                <div class="info-row">
                    <span class="info-label">PHP 版本</span>
                    <span class="info-value"><?php echo PHP_VERSION; ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">数据库</span>
                    <span class="info-value"><?php echo $dbConfig['database']; ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">安装时间</span>
                    <span class="info-value"><?php echo date('Y-m-d H:i'); ?></span>
                </div>
            </div>

            <div class="warning">
                ⚠️ 请立即登录后台修改默认管理员密码！后台地址：<strong>/admin</strong>
            </div>

            <a href="/" class="btn btn-primary">进入聊天室</a>

        <?php else: ?>
            <div class="icon icon-error">✕</div>
            <h1>安装失败</h1>
            <p class="subtitle">数据库初始化过程中遇到错误</p>

            <div class="error-msg">
                <?php echo htmlspecialchars($error); ?>
            </div>

            <div class="info-box">
                <h3>🔧 排查建议</h3>
                <div style="font-size:13px;color:#4A5568;line-height:1.8;">
                    1. 检查 config/database.php 中的数据库配置<br>
                    2. 确认 MySQL 服务已启动<br>
                    3. 确认数据库用户有建库建表权限<br>
                    4. 检查 database/schema.sql 文件是否存在
                </div>
            </div>

            <a href="javascript:location.reload()" class="btn btn-primary">重试安装</a>
        <?php endif; ?>

        <p class="version">ChatRoom v1.0.0</p>
    </div>
</body>
</html>
