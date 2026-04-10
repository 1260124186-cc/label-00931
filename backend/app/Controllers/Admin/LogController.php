<?php
namespace Controllers\Admin;

use Controllers\BaseController;
use Helpers\Request;
use Helpers\Response;

class LogController extends BaseController
{
    public function listLogs(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $module = Request::input('module');
        $userId = Request::input('user_id');

        $where = '1=1';
        $bindParams = [];

        if (!empty($module)) {
            $where .= ' AND l.module = :module';
            $bindParams['module'] = $module;
        }
        if ($userId !== null && $userId !== '') {
            $where .= ' AND l.user_id = :uid';
            $bindParams['uid'] = (int)$userId;
        }

        $result = $this->db->paginate(
            "SELECT l.*, u.nickname FROM operation_logs l LEFT JOIN users u ON l.user_id = u.id WHERE {$where} ORDER BY l.created_at DESC",
            $bindParams, $page, 20
        );
        Response::success($result);
    }
}
