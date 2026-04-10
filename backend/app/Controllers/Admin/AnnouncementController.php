<?php
namespace Controllers\Admin;

use Controllers\BaseController;
use Helpers\Request;
use Helpers\Response;
use Helpers\OperationLog;

class AnnouncementController extends BaseController
{
    public function listAll(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $result = $this->db->paginate(
            "SELECT a.*, u.nickname as admin_name FROM announcements a LEFT JOIN users u ON a.admin_id = u.id ORDER BY a.sort_order ASC, a.created_at DESC",
            [], $page, 20
        );
        Response::success($result);
    }

    public function create(array $params = []): void
    {
        $data = Request::validate([
            'title' => 'required|min:2|max:200',
            'content' => 'required',
        ]);

        $now = date('Y-m-d H:i:s');
        $id = $this->db->insert('announcements', [
            'title' => htmlspecialchars($data['title'], ENT_QUOTES, 'UTF-8'),
            'content' => $data['content'],
            'type' => (int)Request::input('type', 0),
            'sort_order' => (int)Request::input('sort_order', 0),
            'status' => (int)Request::input('status', 1),
            'start_at' => Request::input('start_at') ?: null,
            'end_at' => Request::input('end_at') ?: null,
            'admin_id' => $this->authUserId(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        OperationLog::log('create_announcement', 'admin', "创建公告: {$data['title']}");
        Response::success(['id' => $id], '公告创建成功');
    }

    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $exists = $this->db->fetch("SELECT id FROM announcements WHERE id = :id", ['id' => $id]);
        if (!$exists) {
            Response::error('公告不存在');
        }

        $input = Request::all();
        $updateData = ['updated_at' => date('Y-m-d H:i:s')];

        if (isset($input['title'])) $updateData['title'] = htmlspecialchars($input['title'], ENT_QUOTES, 'UTF-8');
        if (isset($input['content'])) $updateData['content'] = $input['content'];
        if (isset($input['type'])) $updateData['type'] = (int)$input['type'];
        if (isset($input['sort_order'])) $updateData['sort_order'] = (int)$input['sort_order'];
        if (isset($input['status'])) $updateData['status'] = (int)$input['status'];
        if (array_key_exists('start_at', $input)) $updateData['start_at'] = $input['start_at'] ?: null;
        if (array_key_exists('end_at', $input)) $updateData['end_at'] = $input['end_at'] ?: null;

        $this->db->update('announcements', $updateData, 'id = :id', ['id' => $id]);

        OperationLog::log('update_announcement', 'admin', "更新公告 ID: {$id}");
        Response::success(null, '公告更新成功');
    }

    public function delete(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $this->db->delete('announcements', 'id = :id', ['id' => $id]);

        OperationLog::log('delete_announcement', 'admin', "删除公告 ID: {$id}");
        Response::success(null, '公告已删除');
    }
}
