<?php
namespace Controllers\Admin;

use Controllers\BaseController;
use Helpers\Request;
use Helpers\Response;
use Helpers\OperationLog;

class RechargeController extends BaseController
{
    /**
     * 充值卡列表
     */
    public function listCards(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $status = Request::input('status');
        $keyword = Request::input('keyword', '');

        $where = '1=1';
        $bindParams = [];

        if ($status !== null && $status !== '') {
            $where .= ' AND c.status = :status';
            $bindParams['status'] = (int)$status;
        }

        if (!empty($keyword)) {
            $where .= ' AND (c.code LIKE :kw OR u.nickname LIKE :kw2)';
            $bindParams['kw'] = "%{$keyword}%";
            $bindParams['kw2'] = "%{$keyword}%";
        }

        $result = $this->db->paginate(
            "SELECT c.*, u.nickname as used_by_name, a.nickname as created_by_name
             FROM recharge_cards c
             LEFT JOIN users u ON c.user_id = u.id
             LEFT JOIN users a ON c.created_by = a.id
             WHERE {$where}
             ORDER BY c.created_at DESC",
            $bindParams, $page, 20
        );

        Response::success($result);
    }

    /**
     * 批量生成充值卡
     */
    public function generateCards(array $params = []): void
    {
        $data = Request::validate([
            'amount' => 'required|numeric|min:0.01',
            'count' => 'required|integer|min:1|max:100',
            'expire_days' => 'integer|min:0',
        ]);

        $amount = round((float)$data['amount'], 2);
        $count = (int)$data['count'];
        $expireDays = (int)($data['expire_days'] ?? 0);
        $adminId = $this->authUserId();

        $now = date('Y-m-d H:i:s');
        $expireAt = $expireDays > 0 ? date('Y-m-d H:i:s', strtotime("+{$expireDays} days")) : null;

        $codes = [];
        $generatedCodes = [];

        // 生成唯一兑换码
        for ($i = 0; $i < $count; $i++) {
            $attempts = 0;
            do {
                $code = $this->generateUniqueCode();
                $attempts++;
                // 检查是否已存在
                $exists = $this->db->fetch("SELECT 1 FROM recharge_cards WHERE code = :code", ['code' => $code]);
            } while ($exists && $attempts < 10);

            if ($attempts >= 10) {
                Response::error('生成兑换码失败，请重试');
            }

            $cardId = $this->db->insert('recharge_cards', [
                'code' => $code,
                'amount' => $amount,
                'status' => 0,
                'created_by' => $adminId,
                'created_at' => $now,
                'expire_at' => $expireAt,
            ]);

            $generatedCodes[] = [
                'id' => $cardId,
                'code' => $code,
                'amount' => $amount,
            ];
        }

        OperationLog::log('generate_recharge_cards', 'admin', "批量生成 {$count} 张充值卡，面值 ¥{$amount}");

        Response::success([
            'count' => $count,
            'amount' => $amount,
            'codes' => $generatedCodes,
        ], '充值卡生成成功');
    }

    /**
     * 禁用/启用充值卡
     */
    public function updateStatus(array $params = []): void
    {
        $cardId = (int)($params['id'] ?? 0);
        $status = (int)Request::input('status', 0);

        if (!in_array($status, [0, 2])) {
            Response::error('无效的状态值');
        }

        $card = $this->db->fetch("SELECT code, status FROM recharge_cards WHERE id = :id", ['id' => $cardId]);
        if (!$card) {
            Response::error('充值卡不存在');
        }

        if ($card['status'] == 1) {
            Response::error('已使用的充值卡不能修改状态');
        }

        $this->db->update('recharge_cards', [
            'status' => $status,
        ], 'id = :id', ['id' => $cardId]);

        $action = $status === 0 ? '启用' : '禁用';
        OperationLog::log('update_card_status', 'admin', "{$action}充值卡: {$card['code']}");

        Response::success(null, "充值卡已{$action}");
    }

    /**
     * 删除充值卡
     */
    public function deleteCard(array $params = []): void
    {
        $cardId = (int)($params['id'] ?? 0);

        $card = $this->db->fetch("SELECT code, status FROM recharge_cards WHERE id = :id", ['id' => $cardId]);
        if (!$card) {
            Response::error('充值卡不存在');
        }

        if ($card['status'] == 1) {
            Response::error('已使用的充值卡不能删除');
        }

        $this->db->delete('recharge_cards', 'id = :id', ['id' => $cardId]);

        OperationLog::log('delete_recharge_card', 'admin', "删除充值卡: {$card['code']}");

        Response::success(null, '充值卡已删除');
    }

    /**
     * 充值统计
     */
    public function statistics(array $params = []): void
    {
        // 总充值金额
        $totalRecharge = $this->db->fetch(
            "SELECT SUM(amount) as total FROM recharge_records WHERE status = 1"
        );

        // 今日充值
        $todayRecharge = $this->db->fetch(
            "SELECT SUM(amount) as total FROM recharge_records WHERE status = 1 AND DATE(created_at) = CURDATE()"
        );

        // 充值卡统计
        $cardStats = $this->db->fetch(
            "SELECT
                COUNT(*) as total,
                SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as unused,
                SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as used,
                SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) as disabled
             FROM recharge_cards"
        );

        // 最近充值记录
        $recentRecords = $this->db->fetchAll(
            "SELECT r.*, u.nickname as user_name
             FROM recharge_records r
             LEFT JOIN users u ON r.user_id = u.id
             WHERE r.status = 1
             ORDER BY r.created_at DESC
             LIMIT 10"
        );

        Response::success([
            'total_amount' => $totalRecharge['total'] ?? 0,
            'today_amount' => $todayRecharge['total'] ?? 0,
            'card_stats' => $cardStats,
            'recent_records' => $recentRecords,
        ]);
    }

    /**
     * 生成唯一兑换码
     */
    private function generateUniqueCode(): string
    {
        // 生成16位兑换码: 前缀(2位) + 随机字符(14位)
        $prefix = 'RC';
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // 去除易混淆字符
        $length = 14;
        $code = $prefix;

        for ($i = 0; $i < $length; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return $code;
    }
}
