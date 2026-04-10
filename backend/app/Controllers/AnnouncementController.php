<?php
namespace Controllers;

use Helpers\Request;
use Helpers\Response;

class AnnouncementController extends BaseController
{
    public function listAll(array $params = []): void
    {
        $now = date('Y-m-d H:i:s');
        $announcements = $this->db->fetchAll(
            "SELECT id, title, content, type, created_at 
             FROM announcements 
             WHERE status = 1 
               AND (start_at IS NULL OR start_at <= :now1)
               AND (end_at IS NULL OR end_at >= :now2)
             ORDER BY type DESC, sort_order ASC, created_at DESC",
            ['now1' => $now, 'now2' => $now]
        );
        Response::success($announcements);
    }

    public function detail(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $announcement = $this->db->fetch(
            "SELECT * FROM announcements WHERE id = :id AND status = 1",
            ['id' => $id]
        );
        if (!$announcement) {
            Response::error('公告不存在', 404);
        }
        Response::success($announcement);
    }
}
