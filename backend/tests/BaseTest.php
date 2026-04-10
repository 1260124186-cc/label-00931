<?php

namespace Tests;

use Helpers\Database;
use Helpers\RedisClient;
use Helpers\JWT;
use Helpers\RsaHelper;

abstract class BaseTest
{
    protected $db;
    protected $redis;
    protected $testUsers = [];
    protected $testTokens = [];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->redis = RedisClient::getInstance();
    }

    public function run()
    {
        $methods = get_class_methods($this);
        $testMethods = array_filter($methods, function ($method) {
            return strpos($method, 'test') === 0;
        });

        $passed = 0;
        $failed = 0;
        $results = [];

        foreach ($testMethods as $method) {
            try {
                $this->setUp();
                $this->$method();
                $passed++;
                $results[] = "✓ {$method}";
            } catch (\Exception $e) {
                $failed++;
                $results[] = "✗ {$method}: " . $e->getMessage();
            }
        }

        return [
            'passed' => $passed,
            'failed' => $failed,
            'results' => $results
        ];
    }

    protected function setUp()
    {
    }

    protected function tearDown()
    {
        foreach ($this->testUsers as $userId) {
            $this->db->delete('users', 'id = :id', ['id' => $userId]);
            $this->db->delete('transactions', 'user_id = :id', ['id' => $userId]);
            $this->db->delete('chat_room_members', 'user_id = :id', ['id' => $userId]);
            $this->db->delete('orders', 'user_id = :id', ['id' => $userId]);
            $this->db->delete('red_packet_records', 'user_id = :id', ['id' => $userId]);
            $this->db->delete('transfers', 'from_user_id = :id OR to_user_id = :id', ['id' => $userId]);
        }
    }

    protected function createTestUser($username, $password = 'test123456', $balance = 100.00)
    {
        $now = date('Y-m-d H:i:s');
        $userId = $this->db->insert('users', [
            'username' => $username,
            'password' => password_hash($password, PASSWORD_BCRYPT),
            'nickname' => 'TestUser_' . $username,
            'avatar' => '',
            'balance' => $balance,
            'role' => 0,
            'status' => 1,
            'login_ip' => '127.0.0.1',
            'login_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->testUsers[] = $userId;

        $token = JWT::encode([
            'user_id' => $userId,
            'role' => 0,
            'ip' => '127.0.0.1',
            'ua_hash' => md5('TestUserAgent'),
        ]);

        $this->testTokens[$userId] = $token;

        return [
            'id' => $userId,
            'username' => $username,
            'token' => $token,
            'balance' => $balance
        ];
    }

    protected function assertEqual($expected, $actual, $message = '')
    {
        if ($expected !== $actual) {
            throw new \Exception(
                ($message ? $message . ': ' : '') .
                "Expected " . var_export($expected, true) .
                ", got " . var_export($actual, true)
            );
        }
    }

    protected function assertTrue($condition, $message = '')
    {
        if (!$condition) {
            throw new \Exception($message ?: 'Assertion failed');
        }
    }

    protected function assertFalse($condition, $message = '')
    {
        if ($condition) {
            throw new \Exception($message ?: 'Assertion failed');
        }
    }

    protected function assertNull($value, $message = '')
    {
        if ($value !== null) {
            throw new \Exception($message ?: 'Expected null');
        }
    }

    protected function assertNotNull($value, $message = '')
    {
        if ($value === null) {
            throw new \Exception($message ?: 'Expected not null');
        }
    }

    protected function assertArrayHasKey($key, $array, $message = '')
    {
        if (!isset($array[$key])) {
            throw new \Exception($message ?: "Array does not have key: {$key}");
        }
    }

    protected function assertGreaterThan($expected, $actual, $message = '')
    {
        if ($actual <= $expected) {
            throw new \Exception(
                ($message ? $message . ': ' : '') .
                "Expected greater than {$expected}, got {$actual}"
            );
        }
    }

    protected function assertLessThan($expected, $actual, $message = '')
    {
        if ($actual >= $expected) {
            throw new \Exception(
                ($message ? $message . ': ' : '') .
                "Expected less than {$expected}, got {$actual}"
            );
        }
    }

    protected function assertGreaterThanOrEqual($expected, $actual, $message = '')
    {
        if ($actual < $expected) {
            throw new \Exception(
                ($message ? $message . ': ' : '') .
                "Expected greater than or equal to {$expected}, got {$actual}"
            );
        }
    }

    protected function assertLessThanOrEqual($expected, $actual, $message = '')
    {
        if ($actual > $expected) {
            throw new \Exception(
                ($message ? $message . ': ' : '') .
                "Expected less than or equal to {$expected}, got {$actual}"
            );
        }
    }

    protected function assertNotEqual($expected, $actual, $message = '')
    {
        if ($expected === $actual) {
            throw new \Exception(
                ($message ? $message . ': ' : '') .
                "Expected not equal to " . var_export($expected, true) .
                ", got " . var_export($actual, true)
            );
        }
    }
}
