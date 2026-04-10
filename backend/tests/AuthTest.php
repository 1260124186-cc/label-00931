<?php

namespace Tests;

require_once __DIR__ . '/BaseTest.php';

class AuthTest extends BaseTest
{
    public function testCreateTestUser()
    {
        $user = $this->createTestUser('testuser_' . time());

        $this->assertNotNull($user['id'], 'User ID should not be null');
        $this->assertGreaterThan(0, $user['id'], 'User ID should be greater than 0');
        $this->assertNotNull($user['token'], 'Token should not be null');
    }

    public function testUserBalance()
    {
        $user = $this->createTestUser('testuser_balance_' . time(), 'test123456', 500.00);

        $dbUser = $this->db->fetch("SELECT balance FROM users WHERE id = :id", ['id' => $user['id']]);

        $this->assertNotNull($dbUser, 'User should exist in database');
        $this->assertEqual(500.00, (float)$dbUser['balance'], 'User balance should be 500.00');
    }

    public function testUserStatus()
    {
        $user = $this->createTestUser('testuser_status_' . time());

        $dbUser = $this->db->fetch("SELECT status FROM users WHERE id = :id", ['id' => $user['id']]);

        $this->assertNotNull($dbUser, 'User should exist in database');
        $this->assertEqual(1, (int)$dbUser['status'], 'User status should be 1 (active)');
    }

    public function testUserRole()
    {
        $user = $this->createTestUser('testuser_role_' . time());

        $dbUser = $this->db->fetch("SELECT role FROM users WHERE id = :id", ['id' => $user['id']]);

        $this->assertNotNull($dbUser, 'User should exist in database');
        $this->assertEqual(0, (int)$dbUser['role'], 'User role should be 0 (regular user)');
    }

    public function testPasswordHashing()
    {
        $password = 'test123456';
        $user = $this->createTestUser('testuser_pass_' . time(), $password);

        $dbUser = $this->db->fetch("SELECT password FROM users WHERE id = :id", ['id' => $user['id']]);

        $this->assertNotNull($dbUser, 'User should exist in database');
        $this->assertTrue(password_verify($password, $dbUser['password']), 'Password should verify correctly');
    }

    public function testJWTTokenGeneration()
    {
        $user = $this->createTestUser('testuser_jwt_' . time());

        $this->assertNotNull($user['token'], 'Token should not be null');
        $this->assertGreaterThan(0, strlen($user['token']), 'Token should not be empty');
    }

    public function testMultipleUsers()
    {
        $user1 = $this->createTestUser('testuser_multi1_' . time());
        $user2 = $this->createTestUser('testuser_multi2_' . time());

        $this->assertNotEqual($user1['id'], $user2['id'], 'Users should have different IDs');
        $this->assertNotEqual($user1['username'], $user2['username'], 'Users should have different usernames');
    }

    public function testUserNickname()
    {
        $username = 'testuser_nick_' . time();
        $user = $this->createTestUser($username);

        $dbUser = $this->db->fetch("SELECT nickname FROM users WHERE id = :id", ['id' => $user['id']]);

        $this->assertNotNull($dbUser, 'User should exist in database');
        $this->assertTrue(strpos($dbUser['nickname'], $username) !== false, 'Nickname should contain username');
    }
}
