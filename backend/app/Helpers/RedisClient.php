<?php
namespace Helpers;

class RedisClient
{
    private static $instance = null;
    private $redis;
    private $prefix;

    private function __construct(array $config)
    {
        $this->redis = new \Redis();
        try {
            $this->redis->connect($config['host'], $config['port'], 5);
            $this->redis->setOption(\Redis::OPT_READ_TIMEOUT, 10);
            if (!empty($config['password'])) {
                $this->redis->auth($config['password']);
            }
            if (isset($config['database'])) {
                $this->redis->select($config['database']);
            }
        } catch (\Exception $e) {
            error_log("Redis connection warning: " . $e->getMessage());
        }
        $this->prefix = $config['prefix'] ?? '';
    }

    public static function getInstance(array $config = []): self
    {
        if (self::$instance === null) {
            self::$instance = new self($config);
        }
        return self::$instance;
    }

    private function key(string $key): string
    {
        return $this->prefix . $key;
    }

    public function get(string $key)
    {
        $val = $this->redis->get($this->key($key));
        return $val === false ? null : $val;
    }

    public function set(string $key, $value, int $ttl = 0): bool
    {
        $k = $this->key($key);
        if ($ttl > 0) {
            return $this->redis->setex($k, $ttl, $value);
        }
        return $this->redis->set($k, $value);
    }

    public function del(string $key): int
    {
        return $this->redis->del($this->key($key));
    }

    public function exists(string $key): bool
    {
        return (bool)$this->redis->exists($this->key($key));
    }

    public function incr(string $key): int
    {
        return $this->redis->incr($this->key($key));
    }

    public function decr(string $key): int
    {
        return $this->redis->decr($this->key($key));
    }

    public function expire(string $key, int $ttl): bool
    {
        return $this->redis->expire($this->key($key), $ttl);
    }

    public function ttl(string $key): int
    {
        return $this->redis->ttl($this->key($key));
    }

    public function hGet(string $key, string $field)
    {
        $val = $this->redis->hGet($this->key($key), $field);
        return $val === false ? null : $val;
    }

    public function hSet(string $key, string $field, $value): bool
    {
        return (bool)$this->redis->hSet($this->key($key), $field, $value);
    }

    public function hGetAll(string $key): array
    {
        return $this->redis->hGetAll($this->key($key)) ?: [];
    }

    public function hDel(string $key, string $field): int
    {
        return $this->redis->hDel($this->key($key), $field);
    }

    public function sAdd(string $key, $value): int
    {
        return $this->redis->sAdd($this->key($key), $value);
    }

    public function sMembers(string $key): array
    {
        return $this->redis->sMembers($this->key($key)) ?: [];
    }

    public function sIsMember(string $key, $value): bool
    {
        return $this->redis->sIsMember($this->key($key), $value);
    }

    public function sRem(string $key, $value): int
    {
        return $this->redis->sRem($this->key($key), $value);
    }

    public function sCard(string $key): int
    {
        return $this->redis->sCard($this->key($key));
    }

    public function keys(string $pattern): array
    {
        return $this->redis->keys($this->key($pattern)) ?: [];
    }

    public function publish(string $channel, $data): int
    {
        $message = is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE);
        return $this->redis->publish($this->key($channel), $message);
    }

    public function getRedis(): \Redis
    {
        return $this->redis;
    }
}
