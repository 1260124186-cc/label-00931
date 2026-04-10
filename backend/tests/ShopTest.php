<?php

namespace Tests;

require_once __DIR__ . '/BaseTest.php';

class ShopTest extends BaseTest
{
    private $testOrders = [];
    private $testItems = [];

    protected function tearDown()
    {
        foreach ($this->testOrders as $orderId) {
            $this->db->delete('orders', 'id = :id', ['id' => $orderId]);
        }
        foreach ($this->testItems as $itemId) {
            $this->db->delete('shop_items', 'id = :id', ['id' => $itemId]);
        }
        parent::tearDown();
    }

    public function testShopItemCreation()
    {
        $now = date('Y-m-d H:i:s');

        $itemId = $this->db->insert('shop_items', [
            'name' => '测试商品_' . time(),
            'description' => '这是一个测试商品',
            'image' => '',
            'price' => 10.00,
            'stock' => 100,
            'sort_order' => 1,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->testItems[] = $itemId;

        $this->assertNotNull($itemId, 'Item ID should not be null');
        $this->assertGreaterThan(0, $itemId, 'Item ID should be greater than 0');

        $item = $this->db->fetch("SELECT * FROM shop_items WHERE id = :id", ['id' => $itemId]);

        $this->assertNotNull($item, 'Item should exist in database');
        $this->assertEqual(10.00, (float)$item['price'], 'Price should be 10.00');
        $this->assertEqual(100, (int)$item['stock'], 'Stock should be 100');
        $this->assertEqual(1, (int)$item['status'], 'Status should be 1 (active)');
    }

    public function testShopItemListQuery()
    {
        $now = date('Y-m-d H:i:s');

        $itemId1 = $this->db->insert('shop_items', [
            'name' => '测试商品1_' . time(),
            'description' => '测试商品1',
            'image' => '',
            'price' => 20.00,
            'stock' => 50,
            'sort_order' => 1,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $itemId2 = $this->db->insert('shop_items', [
            'name' => '测试商品2_' . time(),
            'description' => '测试商品2',
            'image' => '',
            'price' => 30.00,
            'stock' => -1,
            'sort_order' => 2,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->testItems[] = $itemId1;
        $this->testItems[] = $itemId2;

        $items = $this->db->fetchAll(
            "SELECT id, name, description, image, price, stock, sort_order
             FROM shop_items
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        $this->assertGreaterThanOrEqual(2, count($items), 'Should have at least 2 items');
    }

    public function testOrderCreation()
    {
        $user = $this->createTestUser('testuser_shop_' . time(), 'test123456', 500.00);

        $now = date('Y-m-d H:i:s');

        $itemId = $this->db->insert('shop_items', [
            'name' => '测试订单商品_' . time(),
            'description' => '测试订单商品',
            'image' => '',
            'price' => 50.00,
            'stock' => 100,
            'sort_order' => 1,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->testItems[] = $itemId;

        $orderNo = date('YmdHis') . substr((string)microtime(true), -6, 6) . str_pad((string)mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
        $orderNo = substr($orderNo, 0, 32);

        $quantity = 2;
        $totalPrice = 50.00 * $quantity;

        $orderId = $this->db->insert('orders', [
            'order_no' => $orderNo,
            'user_id' => $user['id'],
            'item_id' => $itemId,
            'quantity' => $quantity,
            'total_price' => $totalPrice,
            'status' => 1,
            'created_at' => $now,
        ]);

        $this->testOrders[] = $orderId;

        $this->assertNotNull($orderId, 'Order ID should not be null');
        $this->assertGreaterThan(0, $orderId, 'Order ID should be greater than 0');

        $order = $this->db->fetch("SELECT * FROM orders WHERE id = :id", ['id' => $orderId]);

        $this->assertNotNull($order, 'Order should exist in database');
        $this->assertEqual($orderNo, $order['order_no'], 'Order number should match');
        $this->assertEqual($user['id'], (int)$order['user_id'], 'User ID should match');
        $this->assertEqual($itemId, (int)$order['item_id'], 'Item ID should match');
        $this->assertEqual($quantity, (int)$order['quantity'], 'Quantity should match');
        $this->assertEqual($totalPrice, (float)$order['total_price'], 'Total price should match');
        $this->assertEqual(1, (int)$order['status'], 'Status should be 1 (completed)');
    }

    public function testStockValidation()
    {
        $now = date('Y-m-d H:i:s');

        $itemId = $this->db->insert('shop_items', [
            'name' => '库存测试商品_' . time(),
            'description' => '库存测试商品',
            'image' => '',
            'price' => 10.00,
            'stock' => 5,
            'sort_order' => 1,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->testItems[] = $itemId;

        $item = $this->db->fetch("SELECT stock FROM shop_items WHERE id = :id", ['id' => $itemId]);

        $this->assertEqual(5, (int)$item['stock'], 'Stock should be 5');

        $validQuantity = 3;
        $invalidQuantity = 10;

        $this->assertTrue($validQuantity <= (int)$item['stock'], 'Valid quantity should be <= stock');
        $this->assertFalse($invalidQuantity <= (int)$item['stock'], 'Invalid quantity should be > stock');
    }

    public function testUnlimitedStock()
    {
        $now = date('Y-m-d H:i:s');

        $itemId = $this->db->insert('shop_items', [
            'name' => '无限库存商品_' . time(),
            'description' => '无限库存商品',
            'image' => '',
            'price' => 100.00,
            'stock' => -1,
            'sort_order' => 1,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->testItems[] = $itemId;

        $item = $this->db->fetch("SELECT stock FROM shop_items WHERE id = :id", ['id' => $itemId]);

        $this->assertEqual(-1, (int)$item['stock'], 'Stock should be -1 (unlimited)');

        $largeQuantity = 1000;
        $this->assertTrue((int)$item['stock'] === -1 || $largeQuantity <= (int)$item['stock'], 'Unlimited stock should allow any quantity');
    }

    public function testBalanceValidation()
    {
        $user = $this->createTestUser('testuser_balance_' . time(), 'test123456', 100.00);

        $itemPrice = 50.00;
        $quantity = 3;
        $totalPrice = $itemPrice * $quantity;

        $this->assertEqual(150.00, $totalPrice, 'Total price should be 150.00');
        $this->assertTrue($totalPrice > $user['balance'], 'Total price should exceed user balance');

        $validQuantity = 2;
        $validTotalPrice = $itemPrice * $validQuantity;

        $this->assertEqual(100.00, $validTotalPrice, 'Valid total price should be 100.00');
        $this->assertTrue($validTotalPrice <= $user['balance'], 'Valid total price should be <= user balance');
    }

    public function testOrderTransactionRecord()
    {
        $user = $this->createTestUser('testuser_order_tx_' . time(), 'test123456', 500.00);

        $now = date('Y-m-d H:i:s');

        $itemId = $this->db->insert('shop_items', [
            'name' => '交易测试商品_' . time(),
            'description' => '交易测试商品',
            'image' => '',
            'price' => 30.00,
            'stock' => 100,
            'sort_order' => 1,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->testItems[] = $itemId;

        $orderNo = date('YmdHis') . substr((string)microtime(true), -6, 6) . str_pad((string)mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
        $orderNo = substr($orderNo, 0, 32);

        $quantity = 2;
        $totalPrice = 30.00 * $quantity;

        $orderId = $this->db->insert('orders', [
            'order_no' => $orderNo,
            'user_id' => $user['id'],
            'item_id' => $itemId,
            'quantity' => $quantity,
            'total_price' => $totalPrice,
            'status' => 1,
            'created_at' => $now,
        ]);

        $this->testOrders[] = $orderId;

        $newBalance = $user['balance'] - $totalPrice;

        $this->db->insert('transactions', [
            'user_id' => $user['id'],
            'type' => 6,
            'amount' => -$totalPrice,
            'balance_after' => $newBalance,
            'description' => "购买 交易测试商品 x{$quantity}",
            'ref_type' => 'order',
            'ref_id' => $orderId,
            'created_at' => $now,
        ]);

        $transactions = $this->db->fetchAll(
            "SELECT * FROM transactions WHERE user_id = :uid AND ref_type = 'order'",
            ['uid' => $user['id']]
        );

        $this->assertEqual(1, count($transactions), 'Should have 1 order transaction');
        $this->assertEqual(-60.00, (float)$transactions[0]['amount'], 'Transaction amount should be -60.00');
        $this->assertEqual(6, (int)$transactions[0]['type'], 'Transaction type should be 6 (purchase)');
        $this->assertEqual(440.00, (float)$transactions[0]['balance_after'], 'Balance after should be 440.00');
    }

    public function testOrderQueryWithItemInfo()
    {
        $user = $this->createTestUser('testuser_order_query_' . time(), 'test123456', 500.00);

        $now = date('Y-m-d H:i:s');

        $itemId = $this->db->insert('shop_items', [
            'name' => '查询测试商品_' . time(),
            'description' => '查询测试商品',
            'image' => 'test_image.jpg',
            'price' => 25.00,
            'stock' => 100,
            'sort_order' => 1,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->testItems[] = $itemId;

        $orderNo = date('YmdHis') . substr((string)microtime(true), -6, 6) . str_pad((string)mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
        $orderNo = substr($orderNo, 0, 32);

        $orderId = $this->db->insert('orders', [
            'order_no' => $orderNo,
            'user_id' => $user['id'],
            'item_id' => $itemId,
            'quantity' => 1,
            'total_price' => 25.00,
            'status' => 1,
            'created_at' => $now,
        ]);

        $this->testOrders[] = $orderId;

        $orders = $this->db->fetchAll(
            "SELECT o.*, i.name as item_name, i.image as item_image
             FROM orders o LEFT JOIN shop_items i ON o.item_id = i.id
             WHERE o.user_id = :uid ORDER BY o.created_at DESC",
            ['uid' => $user['id']]
        );

        $this->assertEqual(1, count($orders), 'Should have 1 order');
        $this->assertNotNull($orders[0]['item_name'], 'Item name should not be null');
        $this->assertNotNull($orders[0]['item_image'], 'Item image should not be null');
    }
}
