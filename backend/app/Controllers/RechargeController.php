<?php
namespace Controllers;

use Helpers\Request;
use Helpers\Response;

class RechargeController extends BaseController
{
    public function createQrOrder(array $params = []): void
    {
        $data = Request::validate([
            'amount' => 'required|numeric|min:0.01|max:10000',
        ]);

        $amount = round((float)$data['amount'], 2);
        $userId = $this->authUserId();
        $now = date('Y-m-d H:i:s');
        $orderNo = date('YmdHis') . str_pad((string)random_int(1, 99999), 5, '0', STR_PAD_LEFT);

        $this->db->insert('recharge_orders', [
            'order_no' => $orderNo,
            'user_id' => $userId,
            'amount' => $amount,
            'pay_method' => 0,
            'status' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $qrCodeData = [
            'order_no' => $orderNo,
            'amount' => $amount,
            'pay_url' => "https://example.com/pay/{$orderNo}",
            'expire_seconds' => 300,
        ];

        Response::success([
            'order_no' => $orderNo,
            'amount' => $amount,
            'qr_code_data' => base64_encode(json_encode($qrCodeData)),
            'check_url' => "/api/recharge/check/{$orderNo}",
        ], '充值订单已创建');
    }

    public function checkOrder(array $params = []): void
    {
        $orderNo = $params['order_no'] ?? '';

        $order = $this->db->fetch(
            "SELECT * FROM recharge_orders WHERE order_no = :no AND user_id = :uid",
            ['no' => $orderNo, 'uid' => $this->authUserId()]
        );

        if (!$order) {
            Response::error('订单不存在');
        }

        if ($order['status'] == 0 && random_int(1, 10) > 7) {
            $this->processRecharge($order);
            $order['status'] = 1;
        }

        Response::success([
            'order_no' => $order['order_no'],
            'amount' => $order['amount'],
            'status' => $order['status'],
            'paid_at' => $order['paid_at'],
        ]);
    }

    public function simulatePay(array $params = []): void
    {
        $orderNo = $params['order_no'] ?? '';

        $order = $this->db->fetch(
            "SELECT * FROM recharge_orders WHERE order_no = :no AND user_id = :uid AND status = 0",
            ['no' => $orderNo, 'uid' => $this->authUserId()]
        );

        if (!$order) {
            Response::error('订单不存在或已支付');
        }

        $this->processRecharge($order);

        Response::success(null, '模拟支付成功');
    }

    public function redeemCard(array $params = []): void
    {
        $data = Request::validate([
            'code' => 'required|string|min:8|max:50',
        ]);

        $code = strtoupper(trim($data['code']));
        $userId = $this->authUserId();

        $card = $this->db->fetch("SELECT * FROM recharge_cards WHERE code = :code FOR UPDATE", ['code' => $code]);

        if (!$card) {
            Response::error('兑换码无效');
        }

        if ($card['status'] != 0) {
            Response::error('兑换码已使用或已过期');
        }

        if ($card['expire_at'] && strtotime($card['expire_at']) < time()) {
            $this->db->update('recharge_cards', [
                'status' => 2,
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = :id', ['id' => $card['id']]);
            Response::error('兑换码已过期');
        }

        $now = date('Y-m-d H:i:s');
        $orderNo = 'RC' . date('YmdHis') . str_pad((string)random_int(1, 99999), 5, '0', STR_PAD_LEFT);

        $this->db->insert('recharge_orders', [
            'order_no' => $orderNo,
            'user_id' => $userId,
            'amount' => $card['amount'],
            'pay_method' => 1,
            'status' => 1,
            'paid_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->db->update('recharge_cards', [
            'status' => 1,
            'user_id' => $userId,
            'used_at' => $now,
            'updated_at' => $now,
        ], 'id = :id', ['id' => $card['id']]);

        $user = $this->db->fetch("SELECT balance FROM users WHERE id = :id", ['id' => $userId]);
        $newBalance = round((float)$user['balance'] + (float)$card['amount'], 2);

        $this->db->update('users', [
            'balance' => $newBalance,
            'updated_at' => $now,
        ], 'id = :id', ['id' => $userId]);

        $this->db->insert('transactions', [
            'user_id' => $userId,
            'type' => 1,
            'amount' => $card['amount'],
            'balance_after' => $newBalance,
            'description' => "充值卡兑换: {$code}",
            'ref_type' => 'recharge_card',
            'ref_id' => $card['id'],
            'created_at' => $now,
        ]);

        Response::success([
            'amount' => $card['amount'],
            'new_balance' => number_format($newBalance, 2, '.', ''),
        ], '兑换成功，余额已到账');
    }

    private function processRecharge(array $order): void
    {
        $now = date('Y-m-d H:i:s');
        $userId = $order['user_id'];
        $amount = $order['amount'];

        $this->db->update('recharge_orders', [
            'status' => 1,
            'paid_at' => $now,
            'updated_at' => $now,
        ], 'id = :id', ['id' => $order['id']]);

        $user = $this->db->fetch("SELECT balance FROM users WHERE id = :id", ['id' => $userId]);
        $newBalance = round((float)$user['balance'] + (float)$amount, 2);

        $this->db->update('users', [
            'balance' => $newBalance,
            'updated_at' => $now,
        ], 'id = :id', ['id' => $userId]);

        $this->db->insert('transactions', [
            'user_id' => $userId,
            'type' => 1,
            'amount' => $amount,
            'balance_after' => $newBalance,
            'description' => "在线充值: {$order['order_no']}",
            'ref_type' => 'recharge_order',
            'ref_id' => $order['id'],
            'created_at' => $now,
        ]);
    }

    public function orderList(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $userId = $this->authUserId();

        $result = $this->db->paginate(
            "SELECT order_no, amount, pay_method, status, paid_at, created_at 
             FROM recharge_orders 
             WHERE user_id = :uid 
             ORDER BY id DESC",
            ['uid' => $userId],
            $page,
            20
        );

        Response::success($result);
    }
}
