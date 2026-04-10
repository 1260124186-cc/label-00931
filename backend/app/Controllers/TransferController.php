<?php
namespace Controllers;

use Helpers\Request;
use Helpers\Response;
use Helpers\OperationLog;

class TransferController extends BaseController
{
    public function send(array $params = []): void
    {
        $amount = Request::input('amount');
        if (!$amount || !is_numeric($amount)) {
            Response::error('请输入有效金额');
        }
        $amount = round((float)$amount, 2);
        $remark = htmlspecialchars(Request::input('remark', ''), ENT_QUOTES, 'UTF-8');
        $fromUserId = $this->authUserId();

        // 支持 to_username（用户名）或 to_user_id（兼容旧接口）
        $toUsername = Request::input('to_username');
        $toUserId = (int)Request::input('to_user_id', 0);

        if ($toUsername) {
            $toUser = $this->db->fetch("SELECT id, nickname, status FROM users WHERE username = :username", ['username' => $toUsername]);
            if (!$toUser) {
                Response::error('收款用户不存在，请检查用户名');
            }
            $toUserId = (int)$toUser['id'];
        } else if ($toUserId > 0) {
            $toUser = $this->db->fetch("SELECT id, nickname, status FROM users WHERE id = :id", ['id' => $toUserId]);
            if (!$toUser) {
                Response::error('收款用户不存在');
            }
        } else {
            Response::error('请输入收款用户名');
        }

        if ($toUserId === $fromUserId) {
            Response::error('不能给自己转账');
        }

        if ((int)$toUser['status'] !== 1) {
            Response::error('收款用户已被禁用');
        }

        $minAmount = (float)$this->getSetting('min_amount', '0.01');
        $maxAmount = (float)$this->getSetting('max_amount', '5000');

        if ($amount < $minAmount || $amount > $maxAmount) {
            Response::error("转账金额需在 {$minAmount} - {$maxAmount} 之间");
        }

        $this->db->beginTransaction();
        try {
            $now = date('Y-m-d H:i:s');

            // 扣除发送方余额
            $fromUser = $this->db->fetch("SELECT balance FROM users WHERE id = :id FOR UPDATE", ['id' => $fromUserId]);
            if ((float)$fromUser['balance'] < $amount) {
                $this->db->rollback();
                Response::error('余额不足');
            }

            $fromNewBalance = round((float)$fromUser['balance'] - $amount, 2);
            $this->db->update('users', ['balance' => $fromNewBalance, 'updated_at' => $now], 'id = :id', ['id' => $fromUserId]);

            // 增加接收方余额
            $toUserBalance = $this->db->fetch("SELECT balance FROM users WHERE id = :id FOR UPDATE", ['id' => $toUserId]);
            $toNewBalance = round((float)$toUserBalance['balance'] + $amount, 2);
            $this->db->update('users', ['balance' => $toNewBalance, 'updated_at' => $now], 'id = :id', ['id' => $toUserId]);

            // 创建转账记录
            $transferId = $this->db->insert('transfers', [
                'from_user_id' => $fromUserId,
                'to_user_id' => $toUserId,
                'amount' => $amount,
                'remark' => $remark,
                'status' => 1,
                'created_at' => $now,
            ]);

            // 发送方流水
            $this->db->insert('transactions', [
                'user_id' => $fromUserId,
                'type' => 4,
                'amount' => -$amount,
                'balance_after' => $fromNewBalance,
                'description' => "转账给 {$toUser['nickname']}",
                'ref_type' => 'transfer',
                'ref_id' => $transferId,
                'created_at' => $now,
            ]);

            // 接收方流水
            $fromUserInfo = $this->db->fetch("SELECT nickname FROM users WHERE id = :id", ['id' => $fromUserId]);
            $this->db->insert('transactions', [
                'user_id' => $toUserId,
                'type' => 5,
                'amount' => $amount,
                'balance_after' => $toNewBalance,
                'description' => "收到 {$fromUserInfo['nickname']} 的转账",
                'ref_type' => 'transfer',
                'ref_id' => $transferId,
                'created_at' => $now,
            ]);

            $this->db->commit();

            OperationLog::log('transfer', 'transfer', "转账 {$amount} 元给用户 {$toUserId}");

            Response::success([
                'transfer_id' => $transferId,
                'amount' => number_format($amount, 2, '.', ''),
                'balance' => number_format($fromNewBalance, 2, '.', ''),
                'to_nickname' => $toUser['nickname'],
            ], '转账成功');

        } catch (\Exception $e) {
            $this->db->rollback();
            $this->logger->error('转账失败: ' . $e->getMessage());
            Response::error('转账失败，请重试', 500);
        }
    }

    public function records(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $userId = $this->authUserId();

        $result = $this->db->paginate(
            "SELECT t.*, 
                    fu.nickname as from_nickname, 
                    tu.nickname as to_nickname
             FROM transfers t
             LEFT JOIN users fu ON t.from_user_id = fu.id
             LEFT JOIN users tu ON t.to_user_id = tu.id
             WHERE t.from_user_id = :uid1 OR t.to_user_id = :uid2
             ORDER BY t.created_at DESC",
            ['uid1' => $userId, 'uid2' => $userId],
            $page, 20
        );

        Response::success($result);
    }
}
