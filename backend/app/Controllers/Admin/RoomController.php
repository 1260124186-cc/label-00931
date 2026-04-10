<?php
namespace Controllers\Admin;

use Controllers\BaseController;
use Helpers\Request;
use Helpers\Response;
use Helpers\OperationLog;

class RoomController extends BaseController
{
    public function listRooms(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $result = $this->db->paginate(
            "SELECT r.*, u.nickname as owner_name,
                    (SELECT COUNT(*) FROM chat_room_members WHERE room_id = r.id) as member_count
             FROM chat_rooms r LEFT JOIN users u ON r.owner_id = u.id ORDER BY r.id ASC",
            [], $page, 20
        );
        Response::success($result);
    }

    public function updateStatus(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $status = (int)Request::input('status', 1);

        $room = $this->db->fetch("SELECT name FROM chat_rooms WHERE id = :id", ['id' => $id]);
        if (!$room) {
            Response::error('聊天室不存在');
        }

        $this->db->update('chat_rooms', ['status' => $status], 'id = :id', ['id' => $id]);

        $action = $status === 1 ? '开放' : '关闭';
        OperationLog::log("room_{$action}", 'admin', "{$action}聊天室: {$room['name']}");
        Response::success(null, "聊天室已{$action}");
    }
}
