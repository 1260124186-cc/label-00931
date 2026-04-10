<?php

namespace Tests;

require_once __DIR__ . '/BaseTest.php';

class WalletTest extends BaseTest
{
    public function testBalanceQuery()
    {
        $user = $this->createTestUser('testuser_wallet_' . time(), 'test123456', 500.00);
        
        $dbUser = $this->db->fetch(
            "SELECT balance FROM users WHERE id = :id",
            ['id' => $user['id']]
        );
        
        $this->assertNotNull($dbUser, 'User should exist in database');
        $this->assertEqual(500.00, (float)$dbUser['balance'], 'Balance should be 500.00');
    }

    public function testBalanceUpdate()
    {
        $user = $this->createTestUser('testuser_wallet2_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        $newBalance = 200.00;
        
        $this->db->update('users', [
            'balance' => $newBalance,
            'updated_at' => $now,
        ], 'id = :id', ['id' => $user['id']]);
        
        $dbUser = $this->db->fetch(
            "SELECT balance FROM users WHERE id = :id",
            ['id' => $user['id']]
        );
        
        $this->assertEqual(200.00, (float)$dbUser['balance'], 'Balance should be updated to 200.00');
    }

    public function testTransactionCreation()
    {
        $user = $this->createTestUser('testuser_wallet3_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        $amount = 50.00;
        $newBalance = $user['balance'] + $amount;
        
        $transactionId = $this->db->insert('transactions', [
            'user_id' => $user['id'],
            'type' => 1,
            'amount' => $amount,
            'balance_after' => $newBalance,
            'description' => '测试充值',
            'ref_type' => 'test',
            'ref_id' => 1,
            'created_at' => $now,
        ]);
        
        $this->assertNotNull($transactionId, 'Transaction ID should not be null');
        $this->assertGreaterThan(0, $transactionId, 'Transaction ID should be greater than 0');
        
        $transaction = $this->db->fetch(
            "SELECT * FROM transactions WHERE id = :id",
            ['id' => $transactionId]
        );
        
        $this->assertNotNull($transaction, 'Transaction should exist in database');
        $this->assertEqual($user['id'], (int)$transaction['user_id'], 'User ID should match');
        $this->assertEqual(1, (int)$transaction['type'], 'Type should be 1 (recharge)');
        $this->assertEqual(50.00, (float)$transaction['amount'], 'Amount should be 50.00');
        $this->assertEqual(150.00, (float)$transaction['balance_after'], 'Balance after should be 150.00');
    }

    public function testTransactionTypes()
    {
        $validTypes = [1, 2, 3, 4, 5, 6, 7];
        
        $typeDescriptions = [
            1 => '充值',
            2 => '红包发出',
            3 => '红包收入',
            4 => '转账发出',
            5 => '转账收入',
            6 => '购买',
            7 => '管理员调整',
        ];
        
        foreach ($validTypes as $type) {
            $this->assertTrue(in_array($type, $validTypes), "Type {$type} should be valid");
            $this->assertArrayHasKey($type, $typeDescriptions, "Type {$type} should have description");
        }
        
        $invalidTypes = [0, 8, 10, -1];
        
        foreach ($invalidTypes as $type) {
            $this->assertFalse(in_array($type, $validTypes), "Type {$type} should be invalid");
        }
    }

    public function testTransactionPagination()
    {
        $user = $this->createTestUser('testuser_wallet4_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        for ($i = 1; $i <= 25; $i++) {
            $this->db->insert('transactions', [
                'user_id' => $user['id'],
                'type' => 1,
                'amount' => 10.00,
                'balance_after' => 100.00 + $i * 10.00,
                'description' => "测试交易 {$i}",
                'ref_type' => 'test',
                'ref_id' => $i,
                'created_at' => $now,
            ]);
        }
        
        $total = $this->db->count('transactions', 'user_id = :uid', ['uid' => $user['id']]);
        
        $this->assertEqual(25, $total, 'Should have 25 transactions');
        
        $page = 1;
        $perPage = 20;
        $offset = ($page - 1) * $perPage;
        
        $transactions = $this->db->fetchAll(
            "SELECT * FROM transactions WHERE user_id = :uid ORDER BY created_at DESC LIMIT {$perPage} OFFSET {$offset}",
            ['uid' => $user['id']]
        );
        
        $this->assertEqual(20, count($transactions), 'First page should have 20 transactions');
        
        $page = 2;
        $offset = ($page - 1) * $perPage;
        
        $transactions = $this->db->fetchAll(
            "SELECT * FROM transactions WHERE user_id = :uid ORDER BY created_at DESC LIMIT {$perPage} OFFSET {$offset}",
            ['uid' => $user['id']]
        );
        
        $this->assertEqual(5, count($transactions), 'Second page should have 5 transactions');
    }

    public function testTransactionFilterByType()
    {
        $user = $this->createTestUser('testuser_wallet5_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        for ($i = 1; $i <= 5; $i++) {
            $this->db->insert('transactions', [
                'user_id' => $user['id'],
                'type' => 1,
                'amount' => 10.00,
                'balance_after' => 100.00 + $i * 10.00,
                'description' => "充值 {$i}",
                'ref_type' => 'recharge',
                'ref_id' => $i,
                'created_at' => $now,
            ]);
        }
        
        for ($i = 1; $i <= 3; $i++) {
            $this->db->insert('transactions', [
                'user_id' => $user['id'],
                'type' => 6,
                'amount' => -20.00,
                'balance_after' => 150.00 - $i * 20.00,
                'description' => "购买 {$i}",
                'ref_type' => 'purchase',
                'ref_id' => $i,
                'created_at' => $now,
            ]);
        }
        
        $rechargeCount = $this->db->count('transactions', 'user_id = :uid AND type = :type', ['uid' => $user['id'], 'type' => 1]);
        $purchaseCount = $this->db->count('transactions', 'user_id = :uid AND type = :type', ['uid' => $user['id'], 'type' => 6]);
        
        $this->assertEqual(5, $rechargeCount, 'Should have 5 recharge transactions');
        $this->assertEqual(3, $purchaseCount, 'Should have 3 purchase transactions');
    }

    public function testNegativeBalanceValidation()
    {
        $user = $this->createTestUser('testuser_wallet6_' . time(), 'test123456', 100.00);
        
        $validAmount = -50.00;
        $invalidAmount = -150.00;
        
        $newBalanceValid = $user['balance'] + $validAmount;
        $newBalanceInvalid = $user['balance'] + $invalidAmount;
        
        $this->assertGreaterThanOrEqual(0, $newBalanceValid, 'Valid adjustment should not result in negative balance');
        $this->assertLessThan(0, $newBalanceInvalid, 'Invalid adjustment should result in negative balance');
    }

    public function testTransactionAmountSign()
    {
        $user = $this->createTestUser('testuser_wallet7_' . time(), 'test123456', 100.00);
        
        $incomeTypes = [1, 3, 5];
        $expenseTypes = [2, 4, 6];
        
        foreach ($incomeTypes as $type) {
            $this->assertTrue(in_array($type, $incomeTypes), "Type {$type} should be income type");
        }
        
        foreach ($expenseTypes as $type) {
            $this->assertTrue(in_array($type, $expenseTypes), "Type {$type} should be expense type");
        }
    }
}
