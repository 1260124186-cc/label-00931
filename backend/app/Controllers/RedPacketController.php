<?php
namespace Controllers;

use Helpers\Request;
use Helpers\Response;
use Helpers\OperationLog;

class RedPacketController extends BaseController
{
    public function send(array $params = []): void
    {
        $data = Request::validate([
            'room_id' => 'required|integer',
            'total_amount' => 'required|numeric',
            'total_count' => 'required|integer',
        ]);

        $roomId = (int)$data['room_id'];
        $totalAmount = round((float)$data['total_amount'], 2);
        $totalCount = (int)$data['total_count'];
        $type = (int)Request::input('type', 0); // 0拼手气 1普通
        $greeting = htmlspecialchars(Request::input('greeting', '恭喜发财'), ENT_QUOTES, 'UTF-8');

        // 验证金额范围
        $minAmount = (float)$this->getSetting('min_amount', '0.01');
        $maxAmount = (float)$this->getSetting('max_amount', '200');
        $maxCount = (int)$this->getSetting('max_count', '100');

        if ($totalAmount < $minAmount || $totalAmount > $maxAmount) {
            Response::error("红包金额需在 {$minAmount} - {$maxAmount} 之间");
        }
        if ($totalCount < 1 || $totalCount > $maxCount) {
            Response::error("红包个数需在 1 - {$maxCount} 之间");
        }
        if ($totalAmount / $totalCount < 0.01) {
            Response::error('单个红包金额不能低于0.01元');
        }

        $userId = $this->authUserId();

        // 检查余额
        $user = $this->db->fetch("SELECT balance FROM users WHERE id = :id FOR UPDATE", ['id' => $userId]);
        if ((float)$user['balance'] < $totalAmount) {
            Response::error('余额不足');
        }

        $now = date('Y-m-d H:i:s');
        $expireHours = (int)$this->getSetting('expire_hours', '24');
        $expireAt = date('Y-m-d H:i:s', time() + $expireHours * 3600);

        $this->db->beginTransaction();
        try {
            // 扣除余额
            $newBalance = (float)$user['balance'] - $totalAmount;
            $this->db->update('users', ['balance' => $newBalance, 'updated_at' => $now], 'id = :id', ['id' => $userId]);

            // 创建红包
            $packetId = $this->db->insert('red_packets', [
                'sender_id' => $userId,
                'room_id' => $roomId,
                'total_amount' => $totalAmount,
                'total_count' => $totalCount,
                'received_count' => 0,
                'received_amount' => 0,
                'type' => $type,
                'greeting' => $greeting,
                'status' => 0,
                'expire_at' => $expireAt,
                'created_at' => $now,
            ]);

            // 记录流水
            $this->db->insert('transactions', [
                'user_id' => $userId,
                'type' => 2,
                'amount' => -$totalAmount,
                'balance_after' => $newBalance,
                'description' => "发红包 - {$greeting}",
                'ref_type' => 'red_packet',
                'ref_id' => $packetId,
                'created_at' => $now,
            ]);

            // 预分配红包金额到 Redis
            $amounts = $this->splitRedPacket($totalAmount, $totalCount, $type);
            foreach ($amounts as $i => $amt) {
                $this->redis->hSet("redpacket:{$packetId}", "amount_{$i}", $amt);
            }
            $this->redis->set("redpacket:idx:{$packetId}", 0, $expireHours * 3600);

            // 发送红包消息到聊天室
            $msgId = $this->db->insert('chat_messages', [
                'room_id' => $roomId,
                'user_id' => $userId,
                'msg_type' => 2,
                'content' => $greeting,
                'extra_data' => json_encode(['packet_id' => $packetId, 'total_count' => $totalCount, 'total_amount' => $totalAmount]),
                'status' => 1,
                'created_at' => $now,
            ]);

            $this->db->commit();

            // 通过 Redis Pub/Sub 广播红包消息到 WebSocket
            $sender = $this->db->fetch("SELECT nickname, avatar FROM users WHERE id = :id", ['id' => $userId]);
            $this->redis->publish('ws:broadcast', [
                'type' => 'new_message',
                'room_id' => $roomId,
                'data' => [
                    'id' => $msgId,
                    'room_id' => $roomId,
                    'user_id' => $userId,
                    'nickname' => $sender['nickname'] ?? '',
                    'avatar' => $sender['avatar'] ?? '',
                    'msg_type' => 2,
                    'content' => $greeting,
                    'extra_data' => ['packet_id' => $packetId, 'total_count' => $totalCount, 'total_amount' => $totalAmount],
                    'created_at' => $now,
                ],
            ]);

            OperationLog::log('send_redpacket', 'redpacket', "发红包: {$totalAmount}元/{$totalCount}个");
            Response::success(['packet_id' => $packetId], '红包发送成功');

        } catch (\Exception $e) {
            $this->db->rollback();
            $this->logger->error('发红包失败: ' . $e->getMessage());
            Response::error('发红包失败，请重试', 500);
        }
    }

    public function grab(array $params = []): void
    {
        $packetId = (int)($params['id'] ?? 0);
        $userId = $this->authUserId();

        // Redis 原子检查是否已抢过
        $grabbed = $this->redis->hGet("redpacket:grabbed:{$packetId}", $userId);
        if ($grabbed !== null) {
            Response::error('您已经抢过这个红包了');
        }

        $packet = $this->db->fetch("SELECT * FROM red_packets WHERE id = :id", ['id' => $packetId]);
        if (!$packet) {
            Response::error('红包不存在');
        }
        if ((int)$packet['status'] !== 0) {
            Response::error((int)$packet['status'] === 1 ? '红包已被抢完' : '红包已过期');
        }
        if (strtotime($packet['expire_at']) < time()) {
            $this->db->update('red_packets', ['status' => 2], 'id = :id', ['id' => $packetId]);
            Response::error('红包已过期');
        }

        // 检查是否已抢过（数据库层面）
        $record = $this->db->fetch(
            "SELECT id FROM red_packet_records WHERE packet_id = :pid AND user_id = :uid",
            ['pid' => $packetId, 'uid' => $userId]
        );
        if ($record) {
            Response::error('您已经抢过这个红包了');
        }

        $this->db->beginTransaction();
        try {
            // 从 Redis 获取预分配金额
            $idx = $this->redis->incr("redpacket:idx:{$packetId}") - 1;
            $amount = (float)$this->redis->hGet("redpacket:{$packetId}", "amount_{$idx}");

            if ($amount <= 0) {
                $this->db->rollback();
                Response::error('红包已被抢完');
            }

            // 记录抢红包
            $now = date('Y-m-d H:i:s');
            $this->db->insert('red_packet_records', [
                'packet_id' => $packetId,
                'user_id' => $userId,
                'amount' => $amount,
                'created_at' => $now,
            ]);

            // 更新红包状态
            $newReceivedCount = (int)$packet['received_count'] + 1;
            $newReceivedAmount = round((float)$packet['received_amount'] + $amount, 2);
            $newStatus = $newReceivedCount >= (int)$packet['total_count'] ? 1 : 0;

            $this->db->update('red_packets', [
                'received_count' => $newReceivedCount,
                'received_amount' => $newReceivedAmount,
                'status' => $newStatus,
            ], 'id = :id', ['id' => $packetId]);

            // 增加用户余额
            $user = $this->db->fetch("SELECT balance FROM users WHERE id = :id FOR UPDATE", ['id' => $userId]);
            $newBalance = round((float)$user['balance'] + $amount, 2);
            $this->db->update('users', ['balance' => $newBalance, 'updated_at' => $now], 'id = :id', ['id' => $userId]);

            // 记录流水
            $this->db->insert('transactions', [
                'user_id' => $userId,
                'type' => 3,
                'amount' => $amount,
                'balance_after' => $newBalance,
                'description' => '抢红包',
                'ref_type' => 'red_packet',
                'ref_id' => $packetId,
                'created_at' => $now,
            ]);

            // Redis 标记已抢
            $this->redis->hSet("redpacket:grabbed:{$packetId}", $userId, $amount);

            $this->db->commit();

            Response::success([
                'amount' => number_format($amount, 2, '.', ''),
                'balance' => number_format($newBalance, 2, '.', ''),
            ], '抢到红包啦！');

        } catch (\Exception $e) {
            $this->db->rollback();
            $this->logger->error('抢红包失败: ' . $e->getMessage());
            Response::error('抢红包失败，请重试', 500);
        }
    }

    public function detail(array $params = []): void
    {
        $packetId = (int)($params['id'] ?? 0);

        $packet = $this->db->fetch(
            "SELECT p.*, u.nickname as sender_name, u.avatar as sender_avatar
             FROM red_packets p LEFT JOIN users u ON p.sender_id = u.id
             WHERE p.id = :id",
            ['id' => $packetId]
        );
        if (!$packet) {
            Response::error('红包不存在', 404);
        }

        $records = $this->db->fetchAll(
            "SELECT r.*, u.nickname, u.avatar
             FROM red_packet_records r LEFT JOIN users u ON r.user_id = u.id
             WHERE r.packet_id = :pid ORDER BY r.amount DESC",
            ['pid' => $packetId]
        );

        // 找出手气最佳
        $bestLuck = null;
        if (!empty($records)) {
            $maxAmount = 0;
            foreach ($records as $r) {
                if ((float)$r['amount'] > $maxAmount) {
                    $maxAmount = (float)$r['amount'];
                    $bestLuck = $r['user_id'];
                }
            }
        }

        $packet['records'] = $records;
        $packet['best_luck_user_id'] = $bestLuck;

        // 当前用户是否已抢
        $myRecord = $this->db->fetch(
            "SELECT amount FROM red_packet_records WHERE packet_id = :pid AND user_id = :uid",
            ['pid' => $packetId, 'uid' => $this->authUserId()]
        );
        $packet['my_amount'] = $myRecord ? $myRecord['amount'] : null;

        Response::success($packet);
    }

    public function mySent(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $result = $this->db->paginate(
            "SELECT * FROM red_packets WHERE sender_id = :uid ORDER BY created_at DESC",
            ['uid' => $this->authUserId()],
            $page, 20
        );
        Response::success($result);
    }

    public function myReceived(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $result = $this->db->paginate(
            "SELECT r.*, p.greeting, p.type as packet_type, u.nickname as sender_name
             FROM red_packet_records r
             LEFT JOIN red_packets p ON r.packet_id = p.id
             LEFT JOIN users u ON p.sender_id = u.id
             WHERE r.user_id = :uid ORDER BY r.created_at DESC",
            ['uid' => $this->authUserId()],
            $page, 20
        );
        Response::success($result);
    }

    private function splitRedPacket(float $totalAmount, int $totalCount, int $type): array
    {
        $amounts = [];
        if ($type === 1) {
            // 普通红包：平均分配
            $avg = round($totalAmount / $totalCount, 2);
            for ($i = 0; $i < $totalCount - 1; $i++) {
                $amounts[] = $avg;
            }
            $amounts[] = round($totalAmount - $avg * ($totalCount - 1), 2);
        } else {
            // 拼手气红包：二倍均值法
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
