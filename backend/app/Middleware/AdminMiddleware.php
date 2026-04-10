<?php
namespace Middleware;

use Helpers\Response;
use Helpers\Database;

class AdminMiddleware
{
    public static function handle(): void
    {
        // 先执行认证
        AuthMiddleware::handle();

        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) {
            Response::error('无管理员权限', 403);
        }

        $role = (int)$authUser['role'];
        // 若 JWT 里 role 非管理员，以数据库为准（避免 JWT 签发后用户被提升为管理员却仍 403）
        if ($role !== 1) {
            $db = Database::getInstance();
            $row = $db->fetch("SELECT role FROM users WHERE id = :id", ['id' => $authUser['id']]);
            if ($row && (int)$row['role'] === 1) {
                $GLOBALS['auth_user']['role'] = 1;
                return;
            }
            Response::error('无管理员权限', 403);
        }
    }
}
