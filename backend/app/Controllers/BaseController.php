<?php
namespace Controllers;

use Helpers\Database;
use Helpers\RedisClient;
use Helpers\Request;
use Helpers\Response;
use Helpers\Logger;
use Helpers\OperationLog;

abstract class BaseController
{
    protected $db;
    protected $redis;
    protected $logger;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->redis = RedisClient::getInstance();
        $this->logger = new Logger();
    }

    protected function authUser(): array
    {
        return $GLOBALS['auth_user'] ?? ['id' => 0, 'role' => 0];
    }

    protected function authUserId(): int
    {
        return (int)($GLOBALS['auth_user']['id'] ?? 0);
    }

    protected function getSetting(string $key, $default = null)
    {
        $cacheKey = "setting:{$key}";
        $cached = $this->redis->get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }
        $row = $this->db->fetch("SELECT setting_value FROM site_settings WHERE setting_key = :key", ['key' => $key]);
        $value = $row ? $row['setting_value'] : $default;
        if ($value !== null) {
            $this->redis->set($cacheKey, $value, 300);
        }
        return $value;
    }
}
