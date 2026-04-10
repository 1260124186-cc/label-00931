<?php
namespace Middleware;

use Helpers\Request;
use Helpers\Response;
use Helpers\RedisClient;
use Helpers\Database;

class SecurityMiddleware
{
    public static function check(): void
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

        // 非 API 请求跳过
        if (strpos($uri, '/api/') !== 0) {
            return;
        }

        // 频率限制
        self::rateLimit();

        // 签名验证（部分接口豁免）
        $exemptPaths = ['/api/auth/login', '/api/auth/register', '/api/auth/public-key', '/api/announcement/list'];
        $exempt = false;
        foreach ($exemptPaths as $path) {
            if (strpos($uri, $path) === 0) {
                $exempt = true;
                break;
            }
        }

        // 已带 Bearer 的请求由 Auth 中间件校验，不再做签名校验，避免前后端时间/密钥不一致导致 403
        $hasBearer = !empty(trim((string) Request::header('Authorization')));

        if (!$exempt && !$hasBearer) {
            self::checkSign();
        }
    }

    private static function checkSign(): void
    {
        $sign = Request::header('X-Sign');
        $timestamp = Request::header('X-Timestamp');

        if (empty($sign) || empty($timestamp)) {
            // 宽松模式：如果没有签名头，跳过验证（方便开发调试）
            // 生产环境可以取消此 return
            return;
        }

        // 时间戳验证（5 分钟内有效，减少客户端时间偏差导致 403）
        if (abs(time() - (int)$timestamp) > 300) {
            Response::error('请求已过期', 403);
        }

        // 获取签名密钥
        $signKey = self::getSignKey();
        $token = Request::bearerToken() ?? '';
        $expectedSign = md5($timestamp . $token . $signKey);

        if (!hash_equals($expectedSign, $sign)) {
            Response::error('签名验证失败', 403);
        }
    }

    private static function rateLimit(): void
    {
        try {
            $redis = RedisClient::getInstance();
            $ip = Request::ip();
            $key = "rate_limit:{$ip}";
            $limit = self::getRateLimit();

            $current = $redis->incr($key);
            if ($current === 1) {
                $redis->expire($key, 60);
            }

            if ($current > $limit) {
                Response::error('请求过于频繁，请稍后再试', 429);
            }
        } catch (\Exception $e) {
            // Redis 不可用时跳过限流
        }
    }

    private static function getSignKey(): string
    {
        try {
            $db = Database::getInstance();
            $row = $db->fetch("SELECT setting_value FROM site_settings WHERE setting_key = :key", ['key' => 'api_sign_key']);
            return $row['setting_value'] ?? 'ChatRoom2024SecretKey_X7m9Pq';
        } catch (\Exception $e) {
            return 'ChatRoom2024SecretKey_X7m9Pq';
        }
    }

    private static function getRateLimit(): int
    {
        try {
            $db = Database::getInstance();
            $row = $db->fetch("SELECT setting_value FROM site_settings WHERE setting_key = :key", ['key' => 'rate_limit']);
            return (int)($row['setting_value'] ?? 60);
        } catch (\Exception $e) {
            return 60;
        }
    }
}
