<?php
namespace Controllers;

use Helpers\Request;
use Helpers\Response;

class RechargeController extends BaseController
{
    /**
     * 获取充值二维码（模拟）
     */
    public function getQrCode(array $params = []): void
    {
        $data = Request::validate([
            'amount' => 'required|numeric|min:0.01',
        ]);

        $amount = round((float)$data['amount'], 2);
        $userId = $this->authUserId();

        // 生成唯一订单号
        $orderNo = 'RC' . date('YmdHis') . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);

        // 创建待支付记录
        $now = date('Y-m-d H:i:s');
        $this->db->insert('recharge_records', [
            'user_id' => $userId,
            'type' => 2,
            'amount' => $amount,
            'pay_order_no' => $orderNo,
            'status' => 2, // 待支付
            'created_at' => $now,
        ]);

        // 模拟生成二维码数据（实际项目中这里应该调用支付接口）
        $qrData = [
            'order_no' => $orderNo,
            'amount' => $amount,
            'expire_at' => date('Y-m-d H:i:s', strtotime('+5 minutes')),
        ];

        // 模拟二维码内容（Base64编码的JSON）
        $qrCodeContent = base64_encode(json_encode($qrData));

        Response::success([
            'order_no' => $orderNo,
            'amount' => $amount,
            'qr_code' => $qrCodeContent,
            'expire_at' => $qrData['expire_at'],
        ], '请使用支付宝/微信扫描二维码完成支付');
    }

    /**
     * 模拟支付回调（用于测试）
     */
    public function mockPayCallback(array $params = []): void
    {
        $data = Request::validate([
            'order_no' => 'required|string',
        ]);

        $orderNo = $data['order_no'];
        $userId = $this->authUserId();

        // 查找待支付记录
        $record = $this->db->fetch(
            "SELECT * FROM recharge_records WHERE pay_order_no = :order_no AND user_id = :uid AND status = 2",
            ['order_no' => $orderNo, 'uid' => $userId]
        );

        if (!$record) {
            Response::error('订单不存在或已处理');
        }

        $now = date('Y-m-d H:i:s');

        try {
            $this->db->beginTransaction();

            // 更新充值记录状态
            $this->db->update('recharge_records', [
                'status' => 1,
                'completed_at' => $now,
            ], 'id = :id', ['id' => $record['id']]);

            // 获取用户当前余额
            $user = $this->db->fetch("SELECT balance FROM users WHERE id = :id", ['id' => $userId]);
            $newBalance = round((float)$user['balance'] + (float)$record['amount'], 2);

            // 更新用户余额
            $this->db->update('users', [
                'balance' => $newBalance,
                'updated_at' => $now,
            ], 'id = :id', ['id' => $userId]);

            // 添加交易流水
            $this->db->insert('transactions', [
                'user_id' => $userId,
                'type' => 1,
                'amount' => $record['amount'],
                'balance_after' => $newBalance,
                'description' => '二维码充值',
                'ref_type' => 'recharge_qrcode',
                'ref_id' => $record['id'],
                'created_at' => $now,
            ]);

            $this->db->commit();

            Response::success([
                'amount' => $record['amount'],
                'balance' => $newBalance,
            ], '支付成功');
        } catch (\Exception $e) {
            $this->db->rollback();
            Response::error('支付处理失败: ' . $e->getMessage());
        }
    }

    /**
     * 使用兑换码充值
     */
    public function redeemCard(array $params = []): void
    {
        $data = Request::validate([
            'code' => 'required|string|min:6|max:32',
        ]);

        $code = strtoupper(trim($data['code']));
        $userId = $this->authUserId();

        // 查找充值卡
        $card = $this->db->fetch(
            "SELECT * FROM recharge_cards WHERE code = :code",
            ['code' => $code]
        );

        if (!$card) {
            Response::error('兑换码不存在');
        }

        if ($card['status'] == 1) {
            Response::error('该兑换码已被使用');
        }

        if ($card['status'] == 2) {
            Response::error('该兑换码已被禁用');
        }

        if ($card['expire_at'] && strtotime($card['expire_at']) < time()) {
            Response::error('该兑换码已过期');
        }

        $now = date('Y-m-d H:i:s');

        try {
            $this->db->beginTransaction();

            // 更新充值卡状态
            $this->db->update('recharge_cards', [
                'status' => 1,
                'user_id' => $userId,
                'used_at' => $now,
            ], 'id = :id', ['id' => $card['id']]);

            // 获取用户当前余额
            $user = $this->db->fetch("SELECT balance FROM users WHERE id = :id", ['id' => $userId]);
            $newBalance = round((float)$user['balance'] + (float)$card['amount'], 2);

            // 更新用户余额
            $this->db->update('users', [
                'balance' => $newBalance,
                'updated_at' => $now,
            ], 'id = :id', ['id' => $userId]);

            // 添加充值记录
            $recordId = $this->db->insert('recharge_records', [
                'user_id' => $userId,
                'type' => 1,
                'amount' => $card['amount'],
                'card_id' => $card['id'],
                'card_code' => $card['code'],
                'status' => 1,
                'created_at' => $now,
                'completed_at' => $now,
            ]);

            // 添加交易流水
            $this->db->insert('transactions', [
                'user_id' => $userId,
                'type' => 1,
                'amount' => $card['amount'],
                'balance_after' => $newBalance,
                'description' => '充值卡兑换: ' . $card['code'],
                'ref_type' => 'recharge_card',
                'ref_id' => $recordId,
                'created_at' => $now,
            ]);

            $this->db->commit();

            Response::success([
                'amount' => $card['amount'],
                'balance' => $newBalance,
            ], '充值成功');
        } catch (\Exception $e) {
            $this->db->rollback();
            Response::error('充值失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取充值记录
     */
    public function records(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $userId = $this->authUserId();

        $result = $this->db->paginate(
            "SELECT * FROM recharge_records WHERE user_id = :uid ORDER BY created_at DESC",
            ['uid' => $userId],
            $page, 20
        );

        Response::success($result);
    }
}
