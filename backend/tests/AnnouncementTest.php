<?php

namespace Tests;

require_once __DIR__ . '/BaseTest.php';

class AnnouncementTest extends BaseTest
{
    private $testAnnouncements = [];

    protected function tearDown()
    {
        foreach ($this->testAnnouncements as $announcementId) {
            $this->db->delete('announcements', 'id = :id', ['id' => $announcementId]);
        }
        parent::tearDown();
    }

    public function testAnnouncementCreation()
    {
        $user = $this->createTestUser('testuser_ann_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        $announcementId = $this->db->insert('announcements', [
            'title' => '测试公告标题',
            'content' => '这是一条测试公告的内容',
            'type' => 0,
            'sort_order' => 0,
            'status' => 1,
            'start_at' => null,
            'end_at' => null,
            'admin_id' => $user['id'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        
        $this->testAnnouncements[] = $announcementId;
        
        $this->assertNotNull($announcementId, 'Announcement ID should not be null');
        $this->assertGreaterThan(0, $announcementId, 'Announcement ID should be greater than 0');
        
        $announcement = $this->db->fetch(
            "SELECT * FROM announcements WHERE id = :id",
            ['id' => $announcementId]
        );
        
        $this->assertNotNull($announcement, 'Announcement should exist in database');
        $this->assertEqual('测试公告标题', $announcement['title'], 'Title should match');
        $this->assertEqual('这是一条测试公告的内容', $announcement['content'], 'Content should match');
        $this->assertEqual(0, (int)$announcement['type'], 'Type should be 0 (normal)');
        $this->assertEqual(1, (int)$announcement['status'], 'Status should be 1 (active)');
    }

    public function testAnnouncementTypes()
    {
        $validTypes = [0, 1];
        
        $typeDescriptions = [
            0 => '普通',
            1 => '紧急',
        ];
        
        foreach ($validTypes as $type) {
            $this->assertTrue(in_array($type, $validTypes), "Type {$type} should be valid");
            $this->assertArrayHasKey($type, $typeDescriptions, "Type {$type} should have description");
        }
        
        $invalidTypes = [-1, 2, 3, 10];
        
        foreach ($invalidTypes as $type) {
            $this->assertFalse(in_array($type, $validTypes), "Type {$type} should be invalid");
        }
    }

    public function testAnnouncementListQuery()
    {
        $user = $this->createTestUser('testuser_ann2_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        for ($i = 1; $i <= 5; $i++) {
            $announcementId = $this->db->insert('announcements', [
                'title' => "测试公告 {$i}",
                'content' => "这是测试公告 {$i} 的内容",
                'type' => $i % 2,
                'sort_order' => $i,
                'status' => 1,
                'start_at' => null,
                'end_at' => null,
                'admin_id' => $user['id'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->testAnnouncements[] = $announcementId;
        }
        
        $announcements = $this->db->fetchAll(
            "SELECT id, title, content, type, created_at 
             FROM announcements 
             WHERE status = 1 
             ORDER BY type DESC, sort_order ASC, created_at DESC"
        );
        
        $this->assertGreaterThanOrEqual(5, count($announcements), 'Should have at least 5 announcements');
    }

    public function testAnnouncementStatus()
    {
        $user = $this->createTestUser('testuser_ann3_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        $announcementId = $this->db->insert('announcements', [
            'title' => '状态测试公告',
            'content' => '这是一条状态测试公告',
            'type' => 0,
            'sort_order' => 0,
            'status' => 1,
            'start_at' => null,
            'end_at' => null,
            'admin_id' => $user['id'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        
        $this->testAnnouncements[] = $announcementId;
        
        $announcement = $this->db->fetch("SELECT status FROM announcements WHERE id = :id", ['id' => $announcementId]);
        $this->assertEqual(1, (int)$announcement['status'], 'Status should be 1 (active)');
        
        $this->db->update('announcements', ['status' => 0, 'updated_at' => $now], 'id = :id', ['id' => $announcementId]);
        
        $announcement = $this->db->fetch("SELECT status FROM announcements WHERE id = :id", ['id' => $announcementId]);
        $this->assertEqual(0, (int)$announcement['status'], 'Status should be 0 (hidden)');
    }

    public function testAnnouncementWithTimeRange()
    {
        $user = $this->createTestUser('testuser_ann4_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        $startAt = date('Y-m-d H:i:s', strtotime('-1 day'));
        $endAt = date('Y-m-d H:i:s', strtotime('+1 day'));
        
        $announcementId = $this->db->insert('announcements', [
            'title' => '时间范围测试公告',
            'content' => '这是一条有时间范围的公告',
            'type' => 0,
            'sort_order' => 0,
            'status' => 1,
            'start_at' => $startAt,
            'end_at' => $endAt,
            'admin_id' => $user['id'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        
        $this->testAnnouncements[] = $announcementId;
        
        $announcements = $this->db->fetchAll(
            "SELECT id, title, content, type, created_at 
             FROM announcements 
             WHERE status = 1 
               AND (start_at IS NULL OR start_at <= :now1)
               AND (end_at IS NULL OR end_at >= :now2)
             ORDER BY type DESC, sort_order ASC, created_at DESC",
            ['now1' => $now, 'now2' => $now]
        );
        
        $found = false;
        foreach ($announcements as $a) {
            if ((int)$a['id'] === $announcementId) {
                $found = true;
                break;
            }
        }
        
        $this->assertTrue($found, 'Announcement should be visible within time range');
    }

    public function testAnnouncementDetailQuery()
    {
        $user = $this->createTestUser('testuser_ann5_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        $announcementId = $this->db->insert('announcements', [
            'title' => '详情测试公告',
            'content' => '这是一条详情测试公告，内容比较详细。',
            'type' => 1,
            'sort_order' => 5,
            'status' => 1,
            'start_at' => null,
            'end_at' => null,
            'admin_id' => $user['id'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        
        $this->testAnnouncements[] = $announcementId;
        
        $announcement = $this->db->fetch(
            "SELECT * FROM announcements WHERE id = :id AND status = 1",
            ['id' => $announcementId]
        );
        
        $this->assertNotNull($announcement, 'Announcement should exist');
        $this->assertEqual('详情测试公告', $announcement['title'], 'Title should match');
        $this->assertEqual(1, (int)$announcement['type'], 'Type should be 1 (urgent)');
        $this->assertEqual(5, (int)$announcement['sort_order'], 'Sort order should be 5');
    }

    public function testAnnouncementSortOrder()
    {
        $user = $this->createTestUser('testuser_ann6_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        $sortOrders = [3, 1, 5, 2, 4];
        
        foreach ($sortOrders as $i => $sortOrder) {
            $announcementId = $this->db->insert('announcements', [
                'title' => "排序测试公告 {$i}",
                'content' => "排序测试公告内容 {$i}",
                'type' => 0,
                'sort_order' => $sortOrder,
                'status' => 1,
                'start_at' => null,
                'end_at' => null,
                'admin_id' => $user['id'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->testAnnouncements[] = $announcementId;
        }
        
        $announcements = $this->db->fetchAll(
            "SELECT id, sort_order FROM announcements WHERE status = 1 ORDER BY sort_order ASC"
        );
        
        $previousSortOrder = -1;
        foreach ($announcements as $a) {
            $currentSortOrder = (int)$a['sort_order'];
            $this->assertGreaterThanOrEqual($previousSortOrder, $currentSortOrder, 'Sort order should be ascending');
            $previousSortOrder = $currentSortOrder;
        }
    }
}
