<?php
namespace Controllers\Admin;

use Controllers\BaseController;
use Helpers\Request;
use Helpers\Response;
use Helpers\OperationLog;

class UserController extends BaseController
{
    public function listUsers(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $keyword = Request::input('keyword', '');
        $status = Request::input('status');

        $where = '1=1';
        $bindParams = [];

        if (!empty($keyword)) {
            $where .= ' AND (username LIKE :kw OR nickname LIKE :kw2)';
            $bindParams['kw'] = "%{$keyword}%";
            $bindParams['kw2'] = "%{$keyword}%";
        }
        if ($status !== null && $status !== '') {
            $where .= ' AND status = :status';
            $bindParams['status'] = (int)$status;
        }

        $result = $this->db->paginate(
            "SELECT id, username, nickname, avatar, balance, role, status, login_ip, login_at, created_at FROM users WHERE {$where} ORDER BY id DESC",
            $bindParams, $page, 20
        );
        Response::success($result);
    }

    public function updateStatus(array $params = []): void
    {
        $userId = (int)($params['id'] ?? 0);
        $status = (int)Request::input('status', 1);

        if (!in_array($status, [0, 1])) {
            Response::error('无效的状态值');
        }

        $user = $this->db->fetch("SELECT username FROM users WHERE id = :id", ['id' => $userId]);
        if (!$user) {
            Response::error('用户不存在');
        }

        $this->db->update('users', [
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = :id', ['id' => $userId]);

        $action = $status === 1 ? '启用' : '禁用';
        OperationLog::log("user_{$action}", 'admin', "{$action}用户: {$user['username']}");

        // 禁用时使其 token 失效
        if ($status === 0) {
            $this->redis->del("token:active:{$userId}");
        }

        Response::success(null, "用户已{$action}");
    }

    public function adjustBalance(array $params = []): void
    {
        $userId = (int)($params['id'] ?? 0);
        $data = Request::validate([
            'amount' => 'required|numeric',
        ]);

        $amount = round((float)$data['amount'], 2);
        $remark = Request::input('remark', '管理员调整');

        $user = $this->db->fetch("SELECT username, balance FROM users WHERE id = :id", ['id' => $userId]);
        if (!$user) {
            Response::error('用户不存在');
        }

        $newBalance = round((float)$user['balance'] + $amount, 2);
        if ($newBalance < 0) {
            Response::error('调整后余额不能为负数');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->update('users', ['balance' => $newBalance, 'updated_at' => $now], 'id = :id', ['id' => $userId]);

        $this->db->insert('transactions', [
            'user_id' => $userId,
            'type' => 7,
            'amount' => $amount,
            'balance_after' => $newBalance,
            'description' => $remark,
            'ref_type' => 'admin_adjust',
            'ref_id' => $this->authUserId(),
            'created_at' => $now,
        ]);

        OperationLog::log('adjust_balance', 'admin', "调整用户 {$user['username']} 余额: {$amount}");
        Response::success(['new_balance' => number_format($newBalance, 2, '.', '')], '余额调整成功');
    }
}
