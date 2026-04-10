<?php
namespace Controllers;

use Helpers\Request;
use Helpers\Response;

class WalletController extends BaseController
{
    public function balance(array $params = []): void
    {
        $user = $this->db->fetch(
            "SELECT balance FROM users WHERE id = :id",
            ['id' => $this->authUserId()]
        );
        Response::success(['balance' => $user ? $user['balance'] : '0.00']);
    }

    public function transactions(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $type = Request::input('type');

        $where = 'user_id = :uid';
        $bindParams = ['uid' => $this->authUserId()];

        if ($type !== null && $type !== '') {
            $where .= ' AND type = :type';
            $bindParams['type'] = (int)$type;
        }

        $result = $this->db->paginate(
            "SELECT * FROM transactions WHERE {$where} ORDER BY created_at DESC",
            $bindParams,
            $page, 20
        );
        Response::success($result);
    }
}
