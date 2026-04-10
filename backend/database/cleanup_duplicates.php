<?php
/**
 * 清理重复的默认数据（商品、公告、聊天室各保留一条）
 * 使用方式：在 backend 目录执行 php database/cleanup_duplicates.php
 * 或在 Docker 中：docker-compose exec backend php /var/www/html/database/cleanup_duplicates.php
 */

$configPath = dirname(__DIR__) . '/config/database.php';
if (!file_exists($configPath)) {
    echo "ERROR: config/database.php not found.\n";
    exit(1);
}

$dbConfig = require $configPath;
$dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
    $dbConfig['host'], $dbConfig['port'], $dbConfig['database'], $dbConfig['charset']);

try {
    $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
    ]);
} catch (PDOException $e) {
    echo "ERROR: DB connection failed - " . $e->getMessage() . "\n";
    exit(1);
}

echo "[Cleanup] Start removing duplicate default data...\n";

// 1. 公告：只保留一条「欢迎使用聊天室」（保留 id 最小的）
$stmt = $pdo->query("SELECT MIN(id) as keep_id FROM announcements WHERE title = '欢迎使用聊天室'");
$row = $stmt->fetch();
if ($row && $row['keep_id']) {
    $keepId = (int)$row['keep_id'];
    $del = $pdo->prepare("DELETE FROM announcements WHERE title = '欢迎使用聊天室' AND id > ?");
    $del->execute([$keepId]);
    echo "[Cleanup] Announcements: kept id={$keepId}, removed {$del->rowCount()} duplicate(s).\n";
}

// 2. 商品：每种名称只保留一条（保留 id 最小的），并把订单指向保留的商品
$items = $pdo->query("SELECT id, name FROM shop_items ORDER BY name, id")->fetchAll(PDO::FETCH_ASSOC);
$nameToKeepId = [];
foreach ($items as $item) {
    $name = $item['name'];
    if (!isset($nameToKeepId[$name])) {
        $nameToKeepId[$name] = (int)$item['id'];
    }
}
foreach ($items as $item) {
    $id = (int)$item['id'];
    $keepId = $nameToKeepId[$item['name']];
    if ($id === $keepId) continue;
    $pdo->prepare("UPDATE orders SET item_id = ? WHERE item_id = ?")->execute([$keepId, $id]);
    $pdo->prepare("DELETE FROM shop_items WHERE id = ?")->execute([$id]);
}
echo "[Cleanup] Shop items: kept one per name (VIP会员(月), 幸运礼包), removed duplicates.\n";

// 3. 聊天室：全表只保留一个（保留 id 最小的，并统一为「公共大厅」），其余删除
$stmt = $pdo->query("SELECT MIN(id) as keep_id FROM chat_rooms");
$row = $stmt->fetch();
if ($row && $row['keep_id']) {
    $keepId = (int)$row['keep_id'];
    $pdo->prepare("UPDATE chat_rooms SET name = '公共大厅', description = '欢迎来到聊天大厅，请文明聊天' WHERE id = ?")->execute([$keepId]);
    $stmt = $pdo->query("SELECT id FROM chat_rooms WHERE id != " . $keepId);
    $otherIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($otherIds)) {
        $placeholders = implode(',', array_fill(0, count($otherIds), '?'));
        $params = array_merge([$keepId], $otherIds);
        $pdo->prepare("UPDATE chat_room_members SET room_id = ? WHERE room_id IN ($placeholders)")->execute($params);
        $pdo->prepare("UPDATE chat_messages SET room_id = ? WHERE room_id IN ($placeholders)")->execute($params);
        $pdo->prepare("UPDATE red_packets SET room_id = ? WHERE room_id IN ($placeholders)")->execute($params);
        $pdo->prepare("DELETE FROM chat_rooms WHERE id IN ($placeholders)")->execute($otherIds);
    }
    echo "[Cleanup] Chat rooms: kept one room only (id={$keepId}, 公共大厅), removed all others.\n";
}

echo "[Cleanup] Done.\n";
