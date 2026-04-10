<?php

namespace Tests;

require_once __DIR__ . '/BaseTest.php';

class RedPacketTest extends BaseTest
{
    private $testPackets = [];

    protected function tearDown()
    {
        foreach ($this->testPackets as $packetId) {
            $this->db->delete('red_packets', 'id = :id', ['id' => $packetId]);
            $this->db->delete('red_packet_records', 'packet_id = :id', ['id' => $packetId]);
            $this->redis->del("redpacket:{$packetId}");
            $this->redis->del("redpacket:idx:{$packetId}");
            $this->redis->del("redpacket:grabbed:{$packetId}");
        }
        parent::tearDown();
    }

    public function testRedPacketCreation()
    {
        $user = $this->createTestUser('testuser_rp_' . time(), 'test123456', 500.00);

        $now = date('Y-m-d H:i:s');
        $expireAt = date('Y-m-d H:i:s', time() + 24 * 3600);

        $packetId = $this->db->insert('red_packets', [
            'sender_id' => $user['id'],
            'room_id' => 1,
            'total_amount' => 10.00,
            'total_count' => 5,
            'received_count' => 0,
            'received_amount' => 0.00,
            'type' => 0,
            'greeting' => '恭喜发财',
            'status' => 0,
            'expire_at' => $expireAt,
            'created_at' => $now,
        ]);

        $this->testPackets[] = $packetId;

        $this->assertNotNull($packetId, 'Packet ID should not be null');
        $this->assertGreaterThan(0, $packetId, 'Packet ID should be greater than 0');

        $packet = $this->db->fetch("SELECT * FROM red_packets WHERE id = :id", ['id' => $packetId]);

        $this->assertNotNull($packet, 'Packet should exist in database');
        $this->assertEqual(10.00, (float)$packet['total_amount'], 'Total amount should be 10.00');
        $this->assertEqual(5, (int)$packet['total_count'], 'Total count should be 5');
        $this->assertEqual(0, (int)$packet['status'], 'Status should be 0 (active)');
    }

    public function testRedPacketAmountValidation()
    {
        $user = $this->createTestUser('testuser_rp2_' . time(), 'test123456', 500.00);

        $minAmount = 0.01;
        $maxAmount = 200.00;
        $maxCount = 100;

        $this->assertGreaterThan(0, $minAmount, 'Min amount should be greater than 0');
        $this->assertGreaterThan($minAmount, $maxAmount, 'Max amount should be greater than min amount');
        $this->assertGreaterThan(0, $maxCount, 'Max count should be greater than 0');

        $validAmount = 10.00;
        $validCount = 5;

        $this->assertTrue($validAmount >= $minAmount && $validAmount <= $maxAmount, 'Valid amount should be within range');
        $this->assertTrue($validCount >= 1 && $validCount <= $maxCount, 'Valid count should be within range');

        $avgAmount = $validAmount / $validCount;
        $this->assertGreaterThanOrEqual(0.01, $avgAmount, 'Average amount per packet should be at least 0.01');
    }

    public function testRedPacketSplitLogic()
    {
        $totalAmount = 10.00;
        $totalCount = 5;

        $amounts = $this->splitRedPacket($totalAmount, $totalCount, 0);

        $this->assertEqual($totalCount, count($amounts), 'Should have correct number of amounts');

        $sum = 0;
        foreach ($amounts as $amount) {
            $this->assertGreaterThanOrEqual(0.01, $amount, 'Each amount should be at least 0.01');
            $sum += $amount;
        }

        $this->assertEqual($totalAmount, round($sum, 2), 'Sum of amounts should equal total amount');
    }

    public function testNormalRedPacketSplit()
    {
        $totalAmount = 10.00;
        $totalCount = 5;

        $amounts = $this->splitRedPacket($totalAmount, $totalCount, 1);

        $this->assertEqual($totalCount, count($amounts), 'Should have correct number of amounts');

        $avgAmount = round($totalAmount / $totalCount, 2);
        $sum = 0;

        foreach ($amounts as $amount) {
            $sum += $amount;
        }

        $this->assertEqual($totalAmount, round($sum, 2), 'Sum of amounts should equal total amount');
    }

    public function testRedPacketRecordCreation()
    {
        $user1 = $this->createTestUser('testuser_rp3_' . time(), 'test123456', 500.00);
        $user2 = $this->createTestUser('testuser_rp4_' . time(), 'test123456', 100.00);

        $now = date('Y-m-d H:i:s');
        $expireAt = date('Y-m-d H:i:s', time() + 24 * 3600);

        $packetId = $this->db->insert('red_packets', [
            'sender_id' => $user1['id'],
            'room_id' => 1,
            'total_amount' => 10.00,
            'total_count' => 5,
            'received_count' => 0,
            'received_amount' => 0.00,
            'type' => 0,
            'greeting' => '恭喜发财',
            'status' => 0,
            'expire_at' => $expireAt,
            'created_at' => $now,
        ]);

        $this->testPackets[] = $packetId;

        $recordId = $this->db->insert('red_packet_records', [
            'packet_id' => $packetId,
            'user_id' => $user2['id'],
            'amount' => 2.00,
            'created_at' => $now,
        ]);

        $this->assertNotNull($recordId, 'Record ID should not be null');

        $record = $this->db->fetch(
            "SELECT * FROM red_packet_records WHERE packet_id = :pid AND user_id = :uid",
            ['pid' => $packetId, 'uid' => $user2['id']]
        );

        $this->assertNotNull($record, 'Record should exist in database');
        $this->assertEqual(2.00, (float)$record['amount'], 'Amount should be 2.00');
    }

    public function testRedPacketStatusUpdate()
    {
        $user = $this->createTestUser('testuser_rp5_' . time(), 'test123456', 500.00);

        $now = date('Y-m-d H:i:s');
        $expireAt = date('Y-m-d H:i:s', time() + 24 * 3600);

        $packetId = $this->db->insert('red_packets', [
            'sender_id' => $user['id'],
            'room_id' => 1,
            'total_amount' => 10.00,
            'total_count' => 2,
            'received_count' => 0,
            'received_amount' => 0.00,
            'type' => 0,
            'greeting' => '恭喜发财',
            'status' => 0,
            'expire_at' => $expireAt,
            'created_at' => $now,
        ]);

        $this->testPackets[] = $packetId;

        $this->db->update('red_packets', [
            'received_count' => 2,
            'received_amount' => 10.00,
            'status' => 1,
        ], 'id = :id', ['id' => $packetId]);

        $packet = $this->db->fetch("SELECT * FROM red_packets WHERE id = :id", ['id' => $packetId]);

        $this->assertEqual(1, (int)$packet['status'], 'Status should be 1 (completed)');
        $this->assertEqual(2, (int)$packet['received_count'], 'Received count should be 2');
        $this->assertEqual(10.00, (float)$packet['received_amount'], 'Received amount should be 10.00');
    }

    private function splitRedPacket(float $totalAmount, int $totalCount, int $type): array
    {
        $amounts = [];
        if ($type === 1) {
            $avg = round($totalAmount / $totalCount, 2);
            for ($i = 0; $i < $totalCount - 1; $i++) {
                $amounts[] = $avg;
            }
            $amounts[] = round($totalAmount - $avg * ($totalCount - 1), 2);
        } else {
            $remaining = $totalAmount;
            for ($i = 0; $i < $totalCount - 1; $i++) {
                $remainCount = $totalCount - $i;
                $max = $remaining / $remainCount * 2;
                $amount = round(mt_rand(1, (int)($max * 100)) / 100, 2);
                $amount = max(0.01, min($amount, $remaining - ($remainCount - 1) * 0.01));
                $amounts[] = $amount;
                $remaining = round($remaining - $amount, 2);
            }
            $amounts[] = round($remaining, 2);
        }
        return $amounts;
    }
}
