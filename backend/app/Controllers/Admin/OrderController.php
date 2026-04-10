<?php
namespace Controllers\Admin;

use Controllers\BaseController;
use Helpers\Request;
use Helpers\Response;

class OrderController extends BaseController
{
    public function listOrders(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $status = Request::input('status');

        $where = '1=1';
        $bindParams = [];

        if ($status !== null && $status !== '') {
            $where .= ' AND o.status = :status';
            $bindParams['status'] = (int)$status;
        }

        $result = $this->db->paginate(
            "SELECT o.*, u.nickname as user_nickname, i.name as item_name
             FROM orders o
             LEFT JOIN users u ON o.user_id = u.id
             LEFT JOIN shop_items i ON o.item_id = i.id
             WHERE {$where} ORDER BY o.created_at DESC",
            $bindParams, $page, 20
        );
        Response::success($result);
    }
}
