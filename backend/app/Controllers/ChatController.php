<?php
namespace Controllers;

use Helpers\Request;
use Helpers\Response;
use Helpers\OperationLog;

class ChatController extends BaseController
{
    public function rooms(array $params = []): void
    {
        $rooms = $this->db->fetchAll(
            "SELECT r.*,
                    (SELECT COUNT(*) FROM chat_room_members WHERE room_id = r.id) as member_count,
                    (SELECT nickname FROM users WHERE id = r.owner_id) as owner_name
             FROM chat_rooms r
             WHERE r.status = 1
               AND r.id = (SELECT MIN(r2.id) FROM chat_rooms r2 WHERE r2.name = r.name AND r2.status = 1)
             ORDER BY r.id ASC"
        );

        // 标记当前用户是否已加入
        $userId = $this->authUserId();
        foreach ($rooms as &$room) {
            $member = $this->db->fetch(
                "SELECT id FROM chat_room_members WHERE room_id = :rid AND user_id = :uid",
                ['rid' => $room['id'], 'uid' => $userId]
            );
            $room['joined'] = $member ? true : false;
            // 在线人数（Redis）
            $room['online_count'] = (int)$this->redis->sCard("room:online:{$room['id']}");
        }

        Response::success($rooms);
    }

    public function createRoom(array $params = []): void
    {
        $data = Request::validate([
            'name' => 'required|min:2|max:50',
        ]);

        $description = htmlspecialchars(Request::input('description', ''), ENT_QUOTES, 'UTF-8');
        $maxMembers = (int)Request::input('max_members', 200);
        $maxMembers = max(10, min(1000, $maxMembers));

        // 检查聊天室名称是否已存在
        $roomName = htmlspecialchars($data['name'], ENT_QUOTES, 'UTF-8');
        $exists = $this->db->fetch("SELECT id FROM chat_rooms WHERE name = :name", ['name' => $roomName]);
        if ($exists) {
            Response::error('聊天室名称已存在');
        }

        $roomId = $this->db->insert('chat_rooms', [
            'name' => $roomName,
            'description' => $description,
            'owner_id' => $this->authUserId(),
            'max_members' => $maxMembers,
            'status' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // 创建者自动加入
        $this->db->insert('chat_room_members', [
            'room_id' => $roomId,
            'user_id' => $this->authUserId(),
            'role' => 1,
            'joined_at' => date('Y-m-d H:i:s'),
        ]);

        OperationLog::log('create_room', 'chat', "创建聊天室: {$data['name']}");
        Response::success(['id' => $roomId], '创建成功');
    }

    public function messages(array $params = []): void
    {
        $roomId = (int)($params['id'] ?? 0);
        $this->checkRoomAccess($roomId);

        $page = (int)Request::input('page', 1);
        $perPage = (int)Request::input('per_page', 50);
        $perPage = min(100, max(10, $perPage));

        $result = $this->db->paginate(
            "SELECT m.*, u.nickname, u.avatar
             FROM chat_messages m
             LEFT JOIN users u ON m.user_id = u.id
             WHERE m.room_id = :rid AND m.status = 1
             ORDER BY m.created_at DESC",
            ['rid' => $roomId],
            $page,
            $perPage
        );

        // 反转消息顺序（最新的在最后）
        $result['list'] = array_reverse($result['list']);

        Response::success($result);
    }

    public function sendMessage(array $params = []): void
    {
        $roomId = (int)($params['id'] ?? 0);
        $this->checkRoomAccess($roomId);

        $data = Request::validate(['content' => 'required']);
        $msgType = (int)Request::input('msg_type', 0);
        $maxLen = (int)$this->getSetting('max_message_length', '500');

        if ($msgType === 0 && mb_strlen($data['content']) > $maxLen) {
            Response::error("消息长度不能超过{$maxLen}个字符");
        }

        // 消息频率限制
        $rateKey = "msg_rate:{$this->authUserId()}";
        $msgLimit = (int)$this->getSetting('message_rate_limit', '10');
        $current = $this->redis->incr($rateKey);
        if ($current === 1) {
            $this->redis->expire($rateKey, 60);
        }
        if ($current > $msgLimit) {
            Response::error('发言过于频繁，请稍后再试');
        }

        $content = $msgType === 0
            ? htmlspecialchars($data['content'], ENT_QUOTES, 'UTF-8')
            : $data['content'];

        $extraData = Request::input('extra_data');

        $msgId = $this->db->insert('chat_messages', [
            'room_id' => $roomId,
            'user_id' => $this->authUserId(),
            'msg_type' => $msgType,
            'content' => $content,
            'extra_data' => $extraData ? json_encode($extraData, JSON_UNESCAPED_UNICODE) : null,
            'status' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $user = $this->db->fetch("SELECT nickname, avatar FROM users WHERE id = :id", ['id' => $this->authUserId()]);

        $messageData = [
            'id' => $msgId,
            'room_id' => $roomId,
            'user_id' => $this->authUserId(),
            'nickname' => $user['nickname'] ?? '',
            'avatar' => $user['avatar'] ?? '',
            'msg_type' => $msgType,
            'content' => $content,
            'extra_data' => $extraData,
            'created_at' => date('Y-m-d H:i:s'),
        ];

        // 通过 Redis Pub/Sub 广播到 WebSocket 服务
        $this->redis->publish('ws:broadcast', [
            'type' => 'new_message',
            'room_id' => $roomId,
            'data' => $messageData,
        ]);

        Response::success($messageData, '发送成功');
    }

    public function members(array $params = []): void
    {
        $roomId = (int)($params['id'] ?? 0);
        $members = $this->db->fetchAll(
            "SELECT m.*, u.nickname, u.avatar, u.status as user_status
             FROM chat_room_members m
             LEFT JOIN users u ON m.user_id = u.id
             WHERE m.room_id = :rid
             ORDER BY m.role DESC, m.joined_at ASC",
            ['rid' => $roomId]
        );

        // 标记在线状态
        foreach ($members as &$member) {
            $member['is_online'] = $this->redis->sIsMember("room:online:{$roomId}", $member['user_id']);
        }

        Response::success($members);
    }

    public function join(array $params = []): void
    {
        $roomId = (int)($params['id'] ?? 0);
        $userId = $this->authUserId();

        $room = $this->db->fetch("SELECT * FROM chat_rooms WHERE id = :id AND status = 1", ['id' => $roomId]);
        if (!$room) {
            Response::error('聊天室不存在或已关闭');
        }

        $exists = $this->db->fetch(
            "SELECT id FROM chat_room_members WHERE room_id = :rid AND user_id = :uid",
            ['rid' => $roomId, 'uid' => $userId]
        );
        if ($exists) {
            Response::error('已在该聊天室中');
        }

        $memberCount = $this->db->count('chat_room_members', 'room_id = :rid', ['rid' => $roomId]);
        if ($memberCount >= (int)$room['max_members']) {
            Response::error('聊天室已满');
        }

        $this->db->insert('chat_room_members', [
            'room_id' => $roomId,
            'user_id' => $userId,
            'role' => 0,
            'joined_at' => date('Y-m-d H:i:s'),
        ]);

        Response::success(null, '加入成功');
    }

    public function leave(array $params = []): void
    {
        $roomId = (int)($params['id'] ?? 0);
        $userId = $this->authUserId();

        // 不能离开自己创建的聊天室
        $room = $this->db->fetch("SELECT owner_id FROM chat_rooms WHERE id = :id", ['id' => $roomId]);
        if ($room && (int)$room['owner_id'] === $userId) {
            Response::error('房主不能离开自己的聊天室');
        }

        $this->db->delete('chat_room_members', 'room_id = :rid AND user_id = :uid', ['rid' => $roomId, 'uid' => $userId]);
        $this->redis->sRem("room:online:{$roomId}", $userId);

        Response::success(null, '已离开聊天室');
    }

    public function online(array $params = []): void
    {
        $roomId = (int)($params['id'] ?? 0);

        // 将当前用户标记为在线
        $this->redis->sAdd("room:online:{$roomId}", $this->authUserId());
        $this->redis->expire("room:online:{$roomId}", 300);

        $onlineIds = $this->redis->sMembers("room:online:{$roomId}");
        $count = count($onlineIds);

        Response::success([
            'count' => $count,
            'user_ids' => $onlineIds,
        ]);
    }

    private function checkRoomAccess(int $roomId): void
    {
        $room = $this->db->fetch("SELECT id, status FROM chat_rooms WHERE id = :id", ['id' => $roomId]);
        if (!$room) {
            Response::error('聊天室不存在', 404);
        }
        if ((int)$room['status'] !== 1) {
            Response::error('聊天室已关闭');
        }

        $member = $this->db->fetch(
            "SELECT id FROM chat_room_members WHERE room_id = :rid AND user_id = :uid",
            ['rid' => $roomId, 'uid' => $this->authUserId()]
        );
        if (!$member) {
            Response::error('请先加入聊天室');
        }
    }
}
