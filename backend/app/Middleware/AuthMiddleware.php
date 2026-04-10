<?php
namespace Middleware;

use Helpers\Request;
use Helpers\Response;
use Helpers\JWT;
use Helpers\RedisClient;

class AuthMiddleware
{
    public static function handle(): void
    {
        $token = Request::bearerToken();
        if (empty($token)) {
            Response::error('请先登录', 401);
        }

        // 检查 Redis 黑名单
        $redis = RedisClient::getInstance();
        $tokenHash = md5($token);
        if ($redis->exists("token:blacklist:{$tokenHash}")) {
            Response::error('登录已过期，请重新登录', 401);
        }

        // 解码 JWT
        $payload = JWT::decode($token);
        if (!$payload) {
            Response::error('登录凭证无效或已过期', 401);
        }

        if (empty($payload['user_id'])) {
            Response::error('登录凭证无效', 401);
        }

        // 存储认证信息到全局
        $GLOBALS['auth_user'] = [
            'id' => (int)$payload['user_id'],
            'role' => (int)($payload['role'] ?? 0),
        ];
        $GLOBALS['auth_token'] = $token;
    }
}
