<?php
namespace Controllers\Admin;

use Controllers\BaseController;
use Helpers\Request;
use Helpers\Response;
use Helpers\OperationLog;

class RechargeCardController extends BaseController
{
    public function listCards(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $status = Request::input('status');
        $code = Request::input('code', '');

        $where = '1=1';
        $bindParams = [];

        if ($status !== null && $status !== '') {
            $where .= ' AND status = :status';
            $bindParams['status'] = (int)$status;
        }
        if (!empty($code)) {
            $where .= ' AND code LIKE :code';
            $bindParams['code'] = "%{$code}%";
        }

        $result = $this->db->paginate(
            "SELECT rc.*, u.nickname as user_nickname, u.username as user_username 
             FROM recharge_cards rc 
             LEFT JOIN users u ON rc.user_id = u.id 
             WHERE {$where} ORDER BY rc.id DESC",
            $bindParams, $page, 20
        );
        Response::success($result);
    }

    public function generate(array $params = []): void
    {
        $data = Request::validate([
            'amount' => 'required|numeric|min:0.01',
            'count' => 'required|integer|min:1|max:100',
            'expire_days' => 'integer|min:0',
        ]);

        $amount = round((float)$data['amount'], 2);
        $count = (int)$data['count'];
        $expireDays = isset($data['expire_days']) ? (int)$data['expire_days'] : 0;
        $adminId = $this->authUserId();
        $now = date('Y-m-d H:i:s');

        $cards = [];
        for ($i = 0; $i < $count; $i++) {
            $code = $this->generateUniqueCode();
            $expireAt = $expireDays > 0 ? date('Y-m-d H:i:s', strtotime("+{$expireDays} days")) : null;

            $this->db->insert('recharge_cards', [
                'code' => $code,
                'amount' => $amount,
                'status' => 0,
                'expire_at' => $expireAt,
                'admin_id' => $adminId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $cards[] = [
                'code' => $code,
                'amount' => $amount,
                'expire_at' => $expireAt,
            ];
        }

        OperationLog::log('generate_recharge_card', 'admin', "生成{$count}张面值{$amount}元的充值卡");
        Response::success(['cards' => $cards], '充值卡生成成功');
    }

    public function delete(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);

        $card = $this->db->fetch("SELECT * FROM recharge_cards WHERE id = :id", ['id' => $id]);
        if (!$card) {
            Response::error('充值卡不存在');
        }

        if ($card['status'] == 1) {
            Response::error('已使用的充值卡不能删除');
        }

        $this->db->delete('recharge_cards', 'id = :id', ['id' => $id]);

        OperationLog::log('delete_recharge_card', 'admin', "删除充值卡: {$card['code']}");
        Response::success(null, '删除成功');
    }

    private function generateUniqueCode(): string
    {
        do {
            $code = strtoupper(bin2hex(random_bytes(8)));
            $exists = $this->db->fetch("SELECT id FROM recharge_cards WHERE code = :code", ['code' => $code]);
        } while ($exists);

        return $code;
    }
}
