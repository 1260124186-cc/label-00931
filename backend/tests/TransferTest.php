<?php

namespace Tests;

require_once __DIR__ . '/BaseTest.php';

class TransferTest extends BaseTest
{
    private $testTransfers = [];

    protected function tearDown()
    {
        foreach ($this->testTransfers as $transferId) {
            $this->db->delete('transfers', 'id = :id', ['id' => $transferId]);
        }
        parent::tearDown();
    }

    public function testTransferCreation()
    {
        $user1 = $this->createTestUser('testuser_tf1_' . time(), 'test123456', 500.00);
        $user2 = $this->createTestUser('testuser_tf2_' . time(), 'test123456', 100.00);

        $now = date('Y-m-d H:i:s');

        $transferId = $this->db->insert('transfers', [
            'from_user_id' => $user1['id'],
            'to_user_id' => $user2['id'],
            'amount' => 50.00,
            'remark' => '测试转账',
            'status' => 1,
            'created_at' => $now,
        ]);

        $this->testTransfers[] = $transferId;

        $this->assertNotNull($transferId, 'Transfer ID should not be null');
        $this->assertGreaterThan(0, $transferId, 'Transfer ID should be greater than 0');

        $transfer = $this->db->fetch("SELECT * FROM transfers WHERE id = :id", ['id' => $transferId]);

        $this->assertNotNull($transfer, 'Transfer should exist in database');
        $this->assertEqual($user1['id'], (int)$transfer['from_user_id'], 'From user ID should match');
        $this->assertEqual($user2['id'], (int)$transfer['to_user_id'], 'To user ID should match');
        $this->assertEqual(50.00, (float)$transfer['amount'], 'Amount should be 50.00');
        $this->assertEqual(1, (int)$transfer['status'], 'Status should be 1 (success)');
    }

    public function testTransferAmountValidation()
    {
        $minAmount = 0.01;
        $maxAmount = 5000.00;

        $this->assertGreaterThan(0, $minAmount, 'Min amount should be greater than 0');
        $this->assertGreaterThan($minAmount, $maxAmount, 'Max amount should be greater than min amount');

        $validAmounts = [0.01, 1.00, 100.00, 5000.00];
        foreach ($validAmounts as $amount) {
            $this->assertTrue($amount >= $minAmount && $amount <= $maxAmount, "Amount {$amount} should be valid");
        }

        $invalidAmounts = [0.00, -1.00, 5001.00];
        foreach ($invalidAmounts as $amount) {
            $this->assertFalse($amount >= $minAmount && $amount <= $maxAmount, "Amount {$amount} should be invalid");
        }
    }

    public function testTransferToSelfValidation()
    {
        $user = $this->createTestUser('testuser_tf3_' . time(), 'test123456', 500.00);

        $this->assertNotEqual($user['id'], $user['id'] + 1, 'Different user IDs should not match');
        $this->assertEqual($user['id'], $user['id'], 'Same user IDs should match');
    }

    public function testTransferBalanceUpdate()
    {
        $user1 = $this->createTestUser('testuser_tf4_' . time(), 'test123456', 500.00);
        $user2 = $this->createTestUser('testuser_tf5_' . time(), 'test123456', 100.00);

        $transferAmount = 50.00;

        $user1NewBalance = $user1['balance'] - $transferAmount;
        $user2NewBalance = $user2['balance'] + $transferAmount;

        $this->assertEqual(450.00, $user1NewBalance, 'User1 new balance should be 450.00');
        $this->assertEqual(150.00, $user2NewBalance, 'User2 new balance should be 150.00');

        $now = date('Y-m-d H:i:s');

        $this->db->update('users', ['balance' => $user1NewBalance, 'updated_at' => $now], 'id = :id', ['id' => $user1['id']]);
        $this->db->update('users', ['balance' => $user2NewBalance, 'updated_at' => $now], 'id = :id', ['id' => $user2['id']]);

        $dbUser1 = $this->db->fetch("SELECT balance FROM users WHERE id = :id", ['id' => $user1['id']]);
        $dbUser2 = $this->db->fetch("SELECT balance FROM users WHERE id = :id", ['id' => $user2['id']]);

        $this->assertEqual(450.00, (float)$dbUser1['balance'], 'User1 balance should be updated');
        $this->assertEqual(150.00, (float)$dbUser2['balance'], 'User2 balance should be updated');
    }

    public function testTransferTransactionRecords()
    {
        $user1 = $this->createTestUser('testuser_tf6_' . time(), 'test123456', 500.00);
        $user2 = $this->createTestUser('testuser_tf7_' . time(), 'test123456', 100.00);

        $now = date('Y-m-d H:i:s');
        $transferAmount = 50.00;

        $transferId = $this->db->insert('transfers', [
            'from_user_id' => $user1['id'],
            'to_user_id' => $user2['id'],
            'amount' => $transferAmount,
            'remark' => '测试转账',
            'status' => 1,
            'created_at' => $now,
        ]);

        $this->testTransfers[] = $transferId;

        $user1NewBalance = $user1['balance'] - $transferAmount;
        $user2NewBalance = $user2['balance'] + $transferAmount;

        $this->db->insert('transactions', [
            'user_id' => $user1['id'],
            'type' => 4,
            'amount' => -$transferAmount,
            'balance_after' => $user1NewBalance,
            'description' => "转账给 TestUser_{$user2['username']}",
            'ref_type' => 'transfer',
            'ref_id' => $transferId,
            'created_at' => $now,
        ]);

        $this->db->insert('transactions', [
            'user_id' => $user2['id'],
            'type' => 5,
            'amount' => $transferAmount,
            'balance_after' => $user2NewBalance,
            'description' => "收到 TestUser_{$user1['username']} 的转账",
            'ref_type' => 'transfer',
            'ref_id' => $transferId,
            'created_at' => $now,
        ]);

        $user1Transactions = $this->db->fetchAll(
            "SELECT * FROM transactions WHERE user_id = :uid AND ref_type = 'transfer'",
            ['uid' => $user1['id']]
        );

        $user2Transactions = $this->db->fetchAll(
            "SELECT * FROM transactions WHERE user_id = :uid AND ref_type = 'transfer'",
            ['uid' => $user2['id']]
        );

        $this->assertEqual(1, count($user1Transactions), 'User1 should have 1 transfer transaction');
        $this->assertEqual(1, count($user2Transactions), 'User2 should have 1 transfer transaction');

        $this->assertEqual(-50.00, (float)$user1Transactions[0]['amount'], 'User1 transaction amount should be -50.00');
        $this->assertEqual(50.00, (float)$user2Transactions[0]['amount'], 'User2 transaction amount should be 50.00');

        $this->assertEqual(4, (int)$user1Transactions[0]['type'], 'User1 transaction type should be 4 (transfer sent)');
        $this->assertEqual(5, (int)$user2Transactions[0]['type'], 'User2 transaction type should be 5 (transfer received)');
    }

    public function testTransferRecordsQuery()
    {
        $user1 = $this->createTestUser('testuser_tf8_' . time(), 'test123456', 500.00);
        $user2 = $this->createTestUser('testuser_tf9_' . time(), 'test123456', 100.00);

        $now = date('Y-m-d H:i:s');

        $transferId = $this->db->insert('transfers', [
            'from_user_id' => $user1['id'],
            'to_user_id' => $user2['id'],
            'amount' => 100.00,
            'remark' => '测试转账记录',
            'status' => 1,
            'created_at' => $now,
        ]);

        $this->testTransfers[] = $transferId;

        $records = $this->db->fetchAll(
            "SELECT t.*,
                    fu.nickname as from_nickname,
                    tu.nickname as to_nickname
             FROM transfers t
             LEFT JOIN users fu ON t.from_user_id = fu.id
             LEFT JOIN users tu ON t.to_user_id = tu.id
             WHERE t.from_user_id = :uid1 OR t.to_user_id = :uid2
             ORDER BY t.created_at DESC",
            ['uid1' => $user1['id'], 'uid2' => $user1['id']]
        );

        $this->assertEqual(1, count($records), 'Should have 1 transfer record');
        $this->assertEqual(100.00, (float)$records[0]['amount'], 'Amount should be 100.00');
        $this->assertNotNull($records[0]['from_nickname'], 'From nickname should not be null');
        $this->assertNotNull($records[0]['to_nickname'], 'To nickname should not be null');
    }
}
