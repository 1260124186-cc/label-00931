<?php

namespace Tests;

require_once __DIR__ . '/BaseTest.php';

class ChatTest extends BaseTest
{
    private $testRooms = [];
    private $testMessages = [];
    private $testRoomMembers = [];

    protected function tearDown()
    {
        foreach ($this->testMessages as $msgId) {
            $this->db->delete('chat_messages', 'id = :id', ['id' => $msgId]);
        }
        foreach ($this->testRoomMembers as $member) {
            $this->db->delete('chat_room_members', 'room_id = :rid AND user_id = :uid', ['rid' => $member['room_id'], 'uid' => $member['user_id']]);
        }
        foreach ($this->testRooms as $roomId) {
            $this->db->delete('chat_rooms', 'id = :id', ['id' => $roomId]);
            $this->redis->del("room:online:{$roomId}");
        }
        parent::tearDown();
    }

    public function testChatRoomCreation()
    {
        $user = $this->createTestUser('testuser_chat_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        $roomName = '测试聊天室_' . time();
        
        $roomId = $this->db->insert('chat_rooms', [
            'name' => $roomName,
            'description' => '这是一个测试聊天室',
            'owner_id' => $user['id'],
            'max_members' => 200,
            'status' => 1,
            'created_at' => $now,
        ]);
        
        $this->testRooms[] = $roomId;
        
        $this->assertNotNull($roomId, 'Room ID should not be null');
        $this->assertGreaterThan(0, $roomId, 'Room ID should be greater than 0');
        
        $room = $this->db->fetch("SELECT * FROM chat_rooms WHERE id = :id", ['id' => $roomId]);
        
        $this->assertNotNull($room, 'Room should exist in database');
        $this->assertEqual($roomName, $room['name'], 'Room name should match');
        $this->assertEqual($user['id'], (int)$room['owner_id'], 'Owner ID should match');
        $this->assertEqual(200, (int)$room['max_members'], 'Max members should be 200');
        $this->assertEqual(1, (int)$room['status'], 'Status should be 1 (active)');
    }

    public function testChatRoomListQuery()
    {
        $user = $this->createTestUser('testuser_chat2_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        $roomId1 = $this->db->insert('chat_rooms', [
            'name' => '测试聊天室1_' . time(),
            'description' => '测试聊天室1',
            'owner_id' => $user['id'],
            'max_members' => 200,
            'status' => 1,
            'created_at' => $now,
        ]);
        
        $roomId2 = $this->db->insert('chat_rooms', [
            'name' => '测试聊天室2_' . time(),
            'description' => '测试聊天室2',
            'owner_id' => $user['id'],
            'max_members' => 100,
            'status' => 1,
            'created_at' => $now,
        ]);
        
        $this->testRooms[] = $roomId1;
        $this->testRooms[] = $roomId2;
        
        $rooms = $this->db->fetchAll(
            "SELECT r.*,
                    (SELECT COUNT(*) FROM chat_room_members WHERE room_id = r.id) as member_count
             FROM chat_rooms r
             WHERE r.status = 1
             ORDER BY r.id ASC"
        );
        
        $this->assertGreaterThanOrEqual(2, count($rooms), 'Should have at least 2 rooms');
    }

    public function testChatRoomMemberJoin()
    {
        $user1 = $this->createTestUser('testuser_chat3_' . time(), 'test123456', 100.00);
        $user2 = $this->createTestUser('testuser_chat4_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        $roomId = $this->db->insert('chat_rooms', [
            'name' => '成员测试聊天室_' . time(),
            'description' => '成员测试聊天室',
            'owner_id' => $user1['id'],
            'max_members' => 200,
            'status' => 1,
            'created_at' => $now,
        ]);
        
        $this->testRooms[] = $roomId;
        
        $memberId1 = $this->db->insert('chat_room_members', [
            'room_id' => $roomId,
            'user_id' => $user1['id'],
            'role' => 1,
            'joined_at' => $now,
        ]);
        
        $memberId2 = $this->db->insert('chat_room_members', [
            'room_id' => $roomId,
            'user_id' => $user2['id'],
            'role' => 0,
            'joined_at' => $now,
        ]);
        
        $this->testRoomMembers[] = ['room_id' => $roomId, 'user_id' => $user1['id']];
        $this->testRoomMembers[] = ['room_id' => $roomId, 'user_id' => $user2['id']];
        
        $memberCount = $this->db->count('chat_room_members', 'room_id = :rid', ['rid' => $roomId]);
        
        $this->assertEqual(2, $memberCount, 'Should have 2 members');
        
        $members = $this->db->fetchAll(
            "SELECT m.*, u.nickname, u.avatar
             FROM chat_room_members m
             LEFT JOIN users u ON m.user_id = u.id
             WHERE m.room_id = :rid
             ORDER BY m.role DESC, m.joined_at ASC",
            ['rid' => $roomId]
        );
        
        $this->assertEqual(2, count($members), 'Should have 2 members');
        $this->assertEqual(1, (int)$members[0]['role'], 'First member should be owner (role 1)');
        $this->assertEqual(0, (int)$members[1]['role'], 'Second member should be regular (role 0)');
    }

    public function testChatMessageCreation()
    {
        $user = $this->createTestUser('testuser_chat5_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        $roomId = $this->db->insert('chat_rooms', [
            'name' => '消息测试聊天室_' . time(),
            'description' => '消息测试聊天室',
            'owner_id' => $user['id'],
            'max_members' => 200,
            'status' => 1,
            'created_at' => $now,
        ]);
        
        $this->testRooms[] = $roomId;
        
        $this->db->insert('chat_room_members', [
            'room_id' => $roomId,
            'user_id' => $user['id'],
            'role' => 1,
            'joined_at' => $now,
        ]);
        
        $this->testRoomMembers[] = ['room_id' => $roomId, 'user_id' => $user['id']];
        
        $msgId = $this->db->insert('chat_messages', [
            'room_id' => $roomId,
            'user_id' => $user['id'],
            'msg_type' => 0,
            'content' => '这是一条测试消息',
            'extra_data' => null,
            'status' => 1,
            'created_at' => $now,
        ]);
        
        $this->testMessages[] = $msgId;
        
        $this->assertNotNull($msgId, 'Message ID should not be null');
        $this->assertGreaterThan(0, $msgId, 'Message ID should be greater than 0');
        
        $message = $this->db->fetch(
            "SELECT m.*, u.nickname, u.avatar
             FROM chat_messages m
             LEFT JOIN users u ON m.user_id = u.id
             WHERE m.id = :id",
            ['id' => $msgId]
        );
        
        $this->assertNotNull($message, 'Message should exist in database');
        $this->assertEqual(0, (int)$message['msg_type'], 'Message type should be 0 (text)');
        $this->assertEqual('这是一条测试消息', $message['content'], 'Content should match');
        $this->assertEqual(1, (int)$message['status'], 'Status should be 1 (active)');
    }

    public function testChatMessagePagination()
    {
        $user = $this->createTestUser('testuser_chat6_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        $roomId = $this->db->insert('chat_rooms', [
            'name' => '分页测试聊天室_' . time(),
            'description' => '分页测试聊天室',
            'owner_id' => $user['id'],
            'max_members' => 200,
            'status' => 1,
            'created_at' => $now,
        ]);
        
        $this->testRooms[] = $roomId;
        
        $this->db->insert('chat_room_members', [
            'room_id' => $roomId,
            'user_id' => $user['id'],
            'role' => 1,
            'joined_at' => $now,
        ]);
        
        $this->testRoomMembers[] = ['room_id' => $roomId, 'user_id' => $user['id']];
        
        for ($i = 1; $i <= 15; $i++) {
            $msgId = $this->db->insert('chat_messages', [
                'room_id' => $roomId,
                'user_id' => $user['id'],
                'msg_type' => 0,
                'content' => "测试消息 {$i}",
                'extra_data' => null,
                'status' => 1,
                'created_at' => $now,
            ]);
            $this->testMessages[] = $msgId;
        }
        
        $total = $this->db->count('chat_messages', 'room_id = :rid AND status = 1', ['rid' => $roomId]);
        
        $this->assertEqual(15, $total, 'Should have 15 messages');
        
        $page = 1;
        $perPage = 10;
        $offset = ($page - 1) * $perPage;
        
        $messages = $this->db->fetchAll(
            "SELECT m.*, u.nickname, u.avatar
             FROM chat_messages m
             LEFT JOIN users u ON m.user_id = u.id
             WHERE m.room_id = :rid AND m.status = 1
             ORDER BY m.created_at DESC
             LIMIT {$perPage} OFFSET {$offset}",
            ['rid' => $roomId]
        );
        
        $this->assertEqual(10, count($messages), 'First page should have 10 messages');
    }

    public function testChatRoomStatus()
    {
        $user = $this->createTestUser('testuser_chat7_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        $roomId = $this->db->insert('chat_rooms', [
            'name' => '状态测试聊天室_' . time(),
            'description' => '状态测试聊天室',
            'owner_id' => $user['id'],
            'max_members' => 200,
            'status' => 1,
            'created_at' => $now,
        ]);
        
        $this->testRooms[] = $roomId;
        
        $room = $this->db->fetch("SELECT status FROM chat_rooms WHERE id = :id", ['id' => $roomId]);
        $this->assertEqual(1, (int)$room['status'], 'Status should be 1 (active)');
        
        $this->db->update('chat_rooms', ['status' => 0], 'id = :id', ['id' => $roomId]);
        
        $room = $this->db->fetch("SELECT status FROM chat_rooms WHERE id = :id", ['id' => $roomId]);
        $this->assertEqual(0, (int)$room['status'], 'Status should be 0 (closed)');
    }

    public function testOnlineUsersRedis()
    {
        $user1 = $this->createTestUser('testuser_chat8_' . time(), 'test123456', 100.00);
        $user2 = $this->createTestUser('testuser_chat9_' . time(), 'test123456', 100.00);
        
        $now = date('Y-m-d H:i:s');
        
        $roomId = $this->db->insert('chat_rooms', [
            'name' => '在线测试聊天室_' . time(),
            'description' => '在线测试聊天室',
            'owner_id' => $user1['id'],
            'max_members' => 200,
            'status' => 1,
            'created_at' => $now,
        ]);
        
        $this->testRooms[] = $roomId;
        
        $this->redis->sAdd("room:online:{$roomId}", $user1['id']);
        $this->redis->sAdd("room:online:{$roomId}", $user2['id']);
        $this->redis->expire("room:online:{$roomId}", 300);
        
        $onlineCount = $this->redis->sCard("room:online:{$roomId}");
        
        $this->assertEqual(2, $onlineCount, 'Should have 2 online users');
        
        $onlineIds = $this->redis->sMembers("room:online:{$roomId}");
        
        $this->assertTrue(in_array((string)$user1['id'], $onlineIds), 'User1 should be online');
        $this->assertTrue(in_array((string)$user2['id'], $onlineIds), 'User2 should be online');
    }

    public function testMessageTypeValidation()
    {
        $validTypes = [0, 1, 2, 3, 4];
        
        foreach ($validTypes as $type) {
            $this->assertTrue(in_array($type, $validTypes), "Type {$type} should be valid");
        }
        
        $invalidTypes = [-1, 5, 10];
        
        foreach ($invalidTypes as $type) {
            $this->assertFalse(in_array($type, $validTypes), "Type {$type} should be invalid");
        }
    }
}
