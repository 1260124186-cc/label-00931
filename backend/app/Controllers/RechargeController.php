<?php
namespace Controllers;

use Helpers\Request;
use Helpers\Response;
use Helpers\OperationLog;

class RechargeController extends BaseController
{
    public function exchangeCard(array $params = []): void
    {
        $data = Request::validate([
            'code' => 'required|string|min:8',
        ]);

        $code = strtoupper(trim($data['code']));
        $userId = $this->authUserId();
        $now = date('Y-m-d H:i:s');

        $card = $this->db->fetch("SELECT * FROM recharge_cards WHERE code = :code", ['code' => $code]);

        if (!$card) {
            Response::error('充值卡不存在');
        }

        if ($card['status'] == 1) {
            Response::error('该充值卡已被使用');
        }

        if ($card['status'] == 2) {
            Response::error('该充值卡已过期');
        }

        if ($card['expire_at'] !== null && strtotime($card['expire_at']) < time()) {
            $this->db->update('recharge_cards', ['status' => 2, 'updated_at' => $now], 'id = :id', ['id' => $card['id']]);
            Response::error('该充值卡已过期');
        }

        $user = $this->db->fetch("SELECT balance FROM users WHERE id = :id", ['id' => $userId]);
        if (!$user) {
            Response::error('用户不存在');
        }

        $this->db->beginTransaction();

        try {
            $amount = (float)$card['amount'];
            $newBalance = round((float)$user['balance'] + $amount, 2);

            $this->db->update('users', ['balance' => $newBalance, 'updated_at' => $now], 'id = :id', ['id' => $userId]);

            $this->db->update('recharge_cards', [
                'status' => 1,
                'user_id' => $userId,
                'used_at' => $now,
                'updated_at' => $now,
            ], 'id = :id', ['id' => $card['id']]);

            $this->db->insert('transactions', [
                'user_id' => $userId,
                'type' => 1,
                'amount' => $amount,
                'balance_after' => $newBalance,
                'description' => '充值卡兑换',
                'ref_type' => 'recharge_card',
                'ref_id' => $card['id'],
                'created_at' => $now,
            ]);

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            Response::error('兑换失败: ' . $e->getMessage());
        }

        Response::success(['new_balance' => number_format($newBalance, 2, '.', ''), 'amount' => $amount], '充值卡兑换成功');
    }

    public function qrcode(array $params = []): void
    {
        $data = Request::validate([
            'amount' => 'required|numeric|min:0.01',
        ]);

        $amount = round((float)$data['amount'], 2);
        $userId = $this->authUserId();

        $orderId = 'RC' . date('YmdHis') . str_pad((string)$userId, 6, '0', STR_PAD_LEFT) . mt_rand(1000, 9999);

        $qrcodeData = [
            'order_id' => $orderId,
            'amount' => $amount,
            'user_id' => $userId,
            'type' => 'simulate_recharge',
        ];

        $this->redis->setex("recharge_order:{$orderId}", 1800, json_encode([
            'user_id' => $userId,
            'amount' => $amount,
            'created_at' => time(),
        ]));

        Response::success([
            'order_id' => $orderId,
            'amount' => $amount,
            'qrcode_content' => json_encode($qrcodeData),
            'expire_seconds' => 1800,
        ]);
    }

    public function simulatePay(array $params = []): void
    {
        $orderId = Request::input('order_id', '');
        $userId = $this->authUserId();
        $now = date('Y-m-d H:i:s');

        $cacheKey = "recharge_order:{$orderId}";
        $orderData = $this->redis->get($cacheKey);

        if (!$orderData) {
            Response::error('订单不存在或已过期');
        }

        $orderData = json_decode($orderData, true);

        if ($orderData['user_id'] != $userId) {
            Response::error('订单不属于当前用户');
        }

        $user = $this->db->fetch("SELECT balance FROM users WHERE id = :id", ['id' => $userId]);
        if (!$user) {
            Response::error('用户不存在');
        }

        $amount = (float)$orderData['amount'];
        $newBalance = round((float)$user['balance'] + $amount, 2);

        $this->db->beginTransaction();

        try {
            $this->db->update('users', ['balance' => $newBalance, 'updated_at' => $now], 'id = :id', ['id' => $userId]);

            $this->db->insert('transactions', [
                'user_id' => $userId,
                'type' => 1,
                'amount' => $amount,
                'balance_after' => $newBalance,
                'description' => '在线充值',
                'ref_type' => 'qrcode_recharge',
                'ref_id' => 0,
                'created_at' => $now,
            ]);

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            Response::error('充值失败: ' . $e->getMessage());
        }

        $this->redis->del($cacheKey);

        Response::success([
            'new_balance' => number_format($newBalance, 2, '.', ''),
            'amount' => $amount
        ], '模拟充值成功');
    }
}
