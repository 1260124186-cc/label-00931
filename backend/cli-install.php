<?php
/**
 * CLI 自动安装脚本（Docker 启动时调用）
 * 功能与 install.php 相同，但适配命令行环境
 */

$lockFile = __DIR__ . '/config/installed.lock';
if (file_exists($lockFile)) {
    echo "[Install] Already installed, skipping.\n";
    exit(0);
}

try {
    $dbConfig = require __DIR__ . '/config/database.php';

    $dsn = sprintf('mysql:host=%s;port=%d;charset=%s',
        $dbConfig['host'], $dbConfig['port'], $dbConfig['charset']);

    echo "[Install] Connecting to MySQL at {$dbConfig['host']}:{$dbConfig['port']}...\n";

    $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
    ]);

    $sqlFile = __DIR__ . '/database/schema.sql';
    if (!file_exists($sqlFile)) {
        throw new Exception('SQL file not found: database/schema.sql');
    }

    echo "[Install] Executing schema.sql...\n";

    $sql = file_get_contents($sqlFile);
    $sql = str_replace('{DB_NAME}', $dbConfig['database'], $sql);

    $statements = array_filter(
        array_map('trim', explode(';', $sql)),
        function ($s) { return !empty($s) && $s !== "\n"; }
    );

    $count = 0;
    foreach ($statements as $statement) {
        if (!empty(trim($statement))) {
            $pdo->exec($statement);
            $count++;
        }
    }

    echo "[Install] Executed {$count} SQL statements.\n";

    // 创建锁文件
    $lockDir = dirname($lockFile);
    if (!is_dir($lockDir)) {
        mkdir($lockDir, 0755, true);
    }
    file_put_contents($lockFile, json_encode([
        'installed_at' => date('Y-m-d H:i:s'),
        'version' => '1.0.0',
        'php_version' => PHP_VERSION,
        'mode' => 'docker-cli',
    ]));

    // 创建目录
    foreach (['storage/uploads', 'storage/logs', 'storage/cache'] as $dir) {
        $path = __DIR__ . '/' . $dir;
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }

    echo "[Install] Installation completed successfully!\n";
    echo "[Install] Admin: admin / password\n";

} catch (Exception $e) {
    echo "[Install] ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
