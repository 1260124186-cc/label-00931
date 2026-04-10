<?php
namespace Controllers\Admin;

use Controllers\BaseController;
use Helpers\Response;

class DashboardController extends BaseController
{
    public function index(array $params = []): void
    {
        $today = date('Y-m-d');
        $todayStart = $today . ' 00:00:00';
        $todayEnd = $today . ' 23:59:59';

        $data = [
            'total_users' => $this->db->count('users'),
            'today_users' => $this->db->count('users', 'created_at BETWEEN :s AND :e', ['s' => $todayStart, 'e' => $todayEnd]),
            'online_users' => (int)$this->redis->sCard('room:online:1'),
            'total_rooms' => $this->db->count('chat_rooms'),
            'total_messages' => $this->db->count('chat_messages'),
            'today_messages' => $this->db->count('chat_messages', 'created_at BETWEEN :s AND :e', ['s' => $todayStart, 'e' => $todayEnd]),
            'total_redpackets' => $this->db->count('red_packets'),
            'today_redpackets' => $this->db->count('red_packets', 'created_at BETWEEN :s AND :e', ['s' => $todayStart, 'e' => $todayEnd]),
            'total_transfers' => $this->db->count('transfers'),
            'total_orders' => $this->db->count('orders'),
            'total_redpacket_amount' => $this->db->fetch("SELECT COALESCE(SUM(total_amount),0) as total FROM red_packets")['total'],
            'total_transfer_amount' => $this->db->fetch("SELECT COALESCE(SUM(amount),0) as total FROM transfers")['total'],
            'total_order_amount' => $this->db->fetch("SELECT COALESCE(SUM(total_price),0) as total FROM orders WHERE status=1")['total'],
            'recent_logs' => $this->db->fetchAll(
                "SELECT l.*, u.nickname FROM operation_logs l LEFT JOIN users u ON l.user_id = u.id ORDER BY l.created_at DESC LIMIT 10"
            ),
        ];

        Response::success($data);
    }
}
