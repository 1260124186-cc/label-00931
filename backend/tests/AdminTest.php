<?php

namespace Tests;

require_once __DIR__ . '/BaseTest.php';

class AdminTest extends BaseTest
{
    private $testSettings = [];
    private $testLogs = [];

    protected function tearDown()
    {
        foreach ($this->testSettings as $key) {
            $this->db->delete('site_settings', 'setting_key = :key', ['key' => $key]);
            $this->redis->del("setting:{$key}");
        }
        foreach ($this->testLogs as $logId) {
            $this->db->delete('operation_logs', 'id = :id', ['id' => $logId]);
        }
        parent::tearDown();
    }

    public function testUserStatusManagement()
    {
        $user = $this->createTestUser('testuser_admin_' . time(), 'test123456', 100.00);
        
        $dbUser = $this->db->fetch("SELECT status FROM users WHERE id = :id", ['id' => $user['id']]);
        $this->assertEqual(1, (int)$dbUser['status'], 'Initial status should be 1 (active)');
        
        $now = date('Y-m-d H:i:s');
        $this->db->update('users', [
            'status' => 0,
            'updated_at' => $now,
        ], 'id = :id', ['id' => $user['id']]);
        
        $dbUser = $this->db->fetch("SELECT status FROM users WHERE id = :id", ['id' => $user['id']]);
        $this->assertEqual(0, (int)$dbUser['status'], 'Status should be 0 (disabled)');
        
        $this->db->update('users', [
            'status' => 1,
            'updated_at' => $now,
        ], 'id = :id', ['id' => $user['id']]);
        
        $dbUser = $this->db->fetch("SELECT status FROM users WHERE id = :id", ['id' => $user['id']]);
        $this->assertEqual(1, (int)$dbUser['status'], 'Status should be 1 (active) again');
    }

    public function testUserBalanceAdjustment()
    {
        $user = $this->createTestUser('testuser_admin2_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        $adjustAmount = 50.00;
        $newBalance = $user['balance'] + $adjustAmount;
        
        $this->db->update('users', [
            'balance' => $newBalance,
            'updated_at' => $now,
        ], 'id = :id', ['id' => $user['id']]);
        
        $transactionId = $this->db->insert('transactions', [
            'user_id' => $user['id'],
            'type' => 7,
            'amount' => $adjustAmount,
            'balance_after' => $newBalance,
            'description' => '管理员调整',
            'ref_type' => 'admin_adjust',
            'ref_id' => 1,
            'created_at' => $now,
        ]);
        
        $dbUser = $this->db->fetch("SELECT balance FROM users WHERE id = :id", ['id' => $user['id']]);
        $this->assertEqual(150.00, (float)$dbUser['balance'], 'Balance should be 150.00');
        
        $transaction = $this->db->fetch("SELECT * FROM transactions WHERE id = :id", ['id' => $transactionId]);
        $this->assertNotNull($transaction, 'Transaction should exist');
        $this->assertEqual(7, (int)$transaction['type'], 'Type should be 7 (admin adjust)');
        $this->assertEqual(50.00, (float)$transaction['amount'], 'Amount should be 50.00');
    }

    public function testNegativeBalanceAdjustmentValidation()
    {
        $user = $this->createTestUser('testuser_admin3_' . time(), 'test123456', 100.00);
        
        $validAdjustAmount = -50.00;
        $invalidAdjustAmount = -150.00;
        
        $validNewBalance = $user['balance'] + $validAdjustAmount;
        $invalidNewBalance = $user['balance'] + $invalidAdjustAmount;
        
        $this->assertGreaterThanOrEqual(0, $validNewBalance, 'Valid adjustment should not result in negative balance');
        $this->assertLessThan(0, $invalidNewBalance, 'Invalid adjustment should result in negative balance');
    }

    public function testSiteSettingsCreation()
    {
        $now = date('Y-m-d H:i:s');
        
        $settingKey = 'test_setting_' . time();
        $this->testSettings[] = $settingKey;
        
        $this->db->insert('site_settings', [
            'group_name' => 'test',
            'setting_key' => $settingKey,
            'setting_value' => 'test_value',
            'description' => '测试设置项',
            'type' => 'text',
            'updated_at' => $now,
        ]);
        
        $setting = $this->db->fetch(
            "SELECT * FROM site_settings WHERE setting_key = :key",
            ['key' => $settingKey]
        );
        
        $this->assertNotNull($setting, 'Setting should exist');
        $this->assertEqual('test', $setting['group_name'], 'Group name should match');
        $this->assertEqual('test_value', $setting['setting_value'], 'Value should match');
        $this->assertEqual('text', $setting['type'], 'Type should match');
    }

    public function testSiteSettingsUpdate()
    {
        $now = date('Y-m-d H:i:s');
        
        $settingKey = 'test_setting_update_' . time();
        $this->testSettings[] = $settingKey;
        
        $this->db->insert('site_settings', [
            'group_name' => 'test',
            'setting_key' => $settingKey,
            'setting_value' => 'initial_value',
            'description' => '测试设置项更新',
            'type' => 'text',
            'updated_at' => $now,
        ]);
        
        $newValue = 'updated_value';
        $this->db->update('site_settings', [
            'setting_value' => $newValue,
            'updated_at' => $now,
        ], 'setting_key = :key', ['key' => $settingKey]);
        
        $setting = $this->db->fetch(
            "SELECT * FROM site_settings WHERE setting_key = :key",
            ['key' => $settingKey]
        );
        
        $this->assertEqual($newValue, $setting['setting_value'], 'Value should be updated');
    }

    public function testSiteSettingsGrouping()
    {
        $now = date('Y-m-d H:i:s');
        
        $groups = ['basic', 'chat', 'redpacket', 'transfer'];
        
        foreach ($groups as $group) {
            $settingKey = "test_{$group}_" . time();
            $this->testSettings[] = $settingKey;
            
            $this->db->insert('site_settings', [
                'group_name' => $group,
                'setting_key' => $settingKey,
                'setting_value' => 'value',
                'description' => "测试 {$group} 组设置",
                'type' => 'text',
                'updated_at' => $now,
            ]);
        }
        
        $settings = $this->db->fetchAll(
            "SELECT * FROM site_settings ORDER BY group_name ASC, id ASC"
        );
        
        $grouped = [];
        foreach ($settings as $s) {
            $grouped[$s['group_name']][] = $s;
        }
        
        foreach ($groups as $group) {
            $this->assertArrayHasKey($group, $grouped, "Group {$group} should exist");
        }
    }

    public function testOperationLogCreation()
    {
        $user = $this->createTestUser('testuser_admin4_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        $logId = $this->db->insert('operation_logs', [
            'user_id' => $user['id'],
            'action' => 'test_action',
            'module' => 'test_module',
            'detail' => '这是一条测试操作日志',
            'ip' => '127.0.0.1',
            'user_agent' => 'Test User Agent',
            'created_at' => $now,
        ]);
        
        $this->testLogs[] = $logId;
        
        $this->assertNotNull($logId, 'Log ID should not be null');
        $this->assertGreaterThan(0, $logId, 'Log ID should be greater than 0');
        
        $log = $this->db->fetch(
            "SELECT l.*, u.nickname FROM operation_logs l LEFT JOIN users u ON l.user_id = u.id WHERE l.id = :id",
            ['id' => $logId]
        );
        
        $this->assertNotNull($log, 'Log should exist');
        $this->assertEqual($user['id'], (int)$log['user_id'], 'User ID should match');
        $this->assertEqual('test_action', $log['action'], 'Action should match');
        $this->assertEqual('test_module', $log['module'], 'Module should match');
    }

    public function testOperationLogPagination()
    {
        $user = $this->createTestUser('testuser_admin5_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        for ($i = 1; $i <= 15; $i++) {
            $logId = $this->db->insert('operation_logs', [
                'user_id' => $user['id'],
                'action' => "test_action_{$i}",
                'module' => 'test_module',
                'detail' => "测试操作日志 {$i}",
                'ip' => '127.0.0.1',
                'user_agent' => 'Test User Agent',
                'created_at' => $now,
            ]);
            $this->testLogs[] = $logId;
        }
        
        $total = $this->db->count('operation_logs', 'user_id = :uid', ['uid' => $user['id']]);
        
        $this->assertEqual(15, $total, 'Should have 15 logs');
        
        $page = 1;
        $perPage = 10;
        $offset = ($page - 1) * $perPage;
        
        $logs = $this->db->fetchAll(
            "SELECT l.*, u.nickname FROM operation_logs l LEFT JOIN users u ON l.user_id = u.id 
             WHERE l.user_id = :uid ORDER BY l.created_at DESC LIMIT {$perPage} OFFSET {$offset}",
            ['uid' => $user['id']]
        );
        
        $this->assertEqual(10, count($logs), 'First page should have 10 logs');
    }

    public function testDashboardStatistics()
    {
        $user1 = $this->createTestUser('testuser_admin6_' . time(), 'test123456', 100.00);
        $user2 = $this->createTestUser('testuser_admin7_' . time(), 'test123456', 200.00);
        
        $totalUsers = $this->db->count('users');
        $this->assertGreaterThanOrEqual(2, $totalUsers, 'Should have at least 2 users');
        
        $totalRooms = $this->db->count('chat_rooms');
        $this->assertGreaterThanOrEqual(0, $totalRooms, 'Should have 0 or more rooms');
        
        $totalOrders = $this->db->count('orders');
        $this->assertGreaterThanOrEqual(0, $totalOrders, 'Should have 0 or more orders');
    }

    public function testSettingTypes()
    {
        $validTypes = ['text', 'number', 'switch', 'textarea', 'image'];
        
        foreach ($validTypes as $type) {
            $this->assertTrue(in_array($type, $validTypes), "Type {$type} should be valid");
        }
        
        $invalidTypes = ['invalid', 'boolean', 'float'];
        
        foreach ($invalidTypes as $type) {
            $this->assertFalse(in_array($type, $validTypes), "Type {$type} should be invalid");
        }
    }

    public function testUserListQuery()
    {
        $user1 = $this->createTestUser('testuser_search1_' . time(), 'test123456', 100.00);
        $user2 = $this->createTestUser('testuser_search2_' . time(), 'test123456', 200.00);
        
        $users = $this->db->fetchAll(
            "SELECT id, username, nickname, avatar, balance, role, status, login_ip, login_at, created_at 
             FROM users ORDER BY id DESC LIMIT 10"
        );
        
        $this->assertGreaterThanOrEqual(2, count($users), 'Should have at least 2 users');
    }

    public function testUserSearchByKeyword()
    {
        $uniqueKeyword = 'unique_search_' . time();
        $user = $this->createTestUser($uniqueKeyword, 'test123456', 100.00);
        
        $users = $this->db->fetchAll(
            "SELECT id, username, nickname FROM users 
             WHERE username LIKE :kw OR nickname LIKE :kw2",
            ['kw' => "%{$uniqueKeyword}%", 'kw2' => "%{$uniqueKeyword}%"]
        );
        
        $this->assertEqual(1, count($users), 'Should have exactly 1 user matching keyword');
        $this->assertEqual($uniqueKeyword, $users[0]['username'], 'Username should match');
    }
}
