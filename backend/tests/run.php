<?php

namespace Tests;

error_reporting(E_ALL);
ini_set('display_errors', 1);

define('APP_ROOT', dirname(__DIR__));

$GLOBALS['app_config'] = require APP_ROOT . '/config/app.php';
$dbConfig = require APP_ROOT . '/config/database.php';

require_once APP_ROOT . '/app/Helpers/Database.php';
require_once APP_ROOT . '/app/Helpers/RedisClient.php';
require_once APP_ROOT . '/app/Helpers/JWT.php';
require_once APP_ROOT . '/app/Helpers/Response.php';
require_once APP_ROOT . '/app/Helpers/Request.php';
require_once APP_ROOT . '/app/Helpers/Logger.php';
require_once APP_ROOT . '/app/Helpers/OperationLog.php';
require_once APP_ROOT . '/app/Helpers/RsaHelper.php';
require_once APP_ROOT . '/app/Helpers/RsaKey.php';

use Helpers\Database;
use Helpers\RedisClient;

try {
    Database::getInstance($dbConfig);
} catch (\PDOException $e) {
    echo "数据库连接失败: " . $e->getMessage() . "\n";
    echo "请确保数据库已启动并且配置正确。\n";
    exit(1);
}

try {
    RedisClient::getInstance($GLOBALS['app_config']['redis']);
} catch (\Exception $e) {
    echo "Redis连接失败: " . $e->getMessage() . "\n";
    echo "请确保Redis已启动并且配置正确。\n";
    exit(1);
}

require_once __DIR__ . '/BaseTest.php';
require_once __DIR__ . '/AuthTest.php';
require_once __DIR__ . '/RedPacketTest.php';
require_once __DIR__ . '/TransferTest.php';
require_once __DIR__ . '/ShopTest.php';
require_once __DIR__ . '/ChatTest.php';
require_once __DIR__ . '/WalletTest.php';
require_once __DIR__ . '/AnnouncementTest.php';
require_once __DIR__ . '/AdminTest.php';

echo "========================================\n";
echo "聊天室系统自动化测试\n";
echo "========================================\n\n";

$testClasses = [
    'AuthTest' => '认证模块测试',
    'RedPacketTest' => '红包模块测试',
    'TransferTest' => '转账模块测试',
    'ShopTest' => '商城模块测试',
    'ChatTest' => '聊天模块测试',
    'WalletTest' => '钱包模块测试',
    'AnnouncementTest' => '公告模块测试',
    'AdminTest' => '后台管理模块测试',
];

$totalPassed = 0;
$totalFailed = 0;
$allResults = [];

foreach ($testClasses as $className => $description) {
    echo "【{$description}】\n";
    echo str_repeat('-', 40) . "\n";

    $fullClassName = "Tests\\{$className}";
    $test = new $fullClassName();
    $result = $test->run();

    foreach ($result['results'] as $r) {
        echo "  {$r}\n";
    }

    echo "  通过: {$result['passed']}, 失败: {$result['failed']}\n\n";

    $totalPassed += $result['passed'];
    $totalFailed += $result['failed'];
    $allResults[$description] = $result;
}

echo "========================================\n";
echo "测试汇总\n";
echo "========================================\n";
echo "总通过: {$totalPassed}\n";
echo "总失败: {$totalFailed}\n";
echo "总计: " . ($totalPassed + $totalFailed) . "\n";

if ($totalFailed === 0) {
    echo "\n✓ 所有测试通过！\n";
    exit(0);
} else {
    echo "\n✗ 有 {$totalFailed} 个测试失败\n";
    exit(1);
}
