<?php
namespace Controllers;

use Helpers\Request;
use Helpers\Response;
use Helpers\JWT;
use Helpers\OperationLog;
use Helpers\RsaHelper;

class AuthController extends BaseController
{
    /**
     * 获取 RSA 公钥，供前端加密密码（避免明文传输）
     */
    public function publicKey(array $params = []): void
    {
        try {
            $pem = RsaHelper::getPublicKeyPem();
            Response::success(['public_key' => $pem]);
        } catch (\Exception $e) {
            Response::error('获取公钥失败', 500);
        }
    }

    /**
     * 从请求中解析密码：优先使用 password_encrypted（RSA 解密），否则使用明文 password
     */
    private static function resolvePassword(array $data): string
    {
        if (!empty($data['password_encrypted'])) {
            try {
                return RsaHelper::decryptPassword($data['password_encrypted']);
            } catch (\Exception $e) {
                Response::error('密码解密失败，请刷新后重试');
            }
        }
        if (isset($data['password']) && $data['password'] !== '') {
            return $data['password'];
        }
        Response::error('请提供密码或加密密码');
    }

    public function register(array $params = []): void
    {
        $allowRegister = $this->getSetting('allow_register', '1');
        if ($allowRegister !== '1') {
            Response::error('注册功能已关闭');
        }

        $data = Request::validate([
            'username' => 'required|min:3|max:20',
            'nickname' => 'required|min:2|max:20',
        ], [
            'username' => '用户名',
            'nickname' => '昵称',
        ]);

        $password = self::resolvePassword(Request::all());
        if (strlen($password) < 6 || strlen($password) > 32) {
            Response::error('密码长度需在6-32位之间');
        }
        $data['password'] = $password;

        // 检查用户名是否已存在
        $exists = $this->db->fetch("SELECT id FROM users WHERE username = :u", ['u' => $data['username']]);
        if ($exists) {
            Response::error('用户名已被注册');
        }

        $defaultBalance = (float)$this->getSetting('default_balance', '100');
        $now = date('Y-m-d H:i:s');

        $userId = $this->db->insert('users', [
            'username' => $data['username'],
            'password' => password_hash($data['password'], PASSWORD_BCRYPT),
            'nickname' => htmlspecialchars($data['nickname'], ENT_QUOTES, 'UTF-8'),
            'avatar' => '',
            'balance' => $defaultBalance,
            'role' => 0,
            'status' => 1,
            'login_ip' => Request::ip(),
            'login_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 记录赠送金额流水
        if ($defaultBalance > 0) {
            $this->db->insert('transactions', [
                'user_id' => $userId,
                'type' => 1,
                'amount' => $defaultBalance,
                'balance_after' => $defaultBalance,
                'description' => '注册赠送',
                'ref_type' => 'register',
                'ref_id' => $userId,
                'created_at' => $now,
            ]);
        }

        // 自动加入公共大厅
        $defaultRoom = $this->db->fetch("SELECT id FROM chat_rooms WHERE id = 1 AND status = 1");
        if ($defaultRoom) {
            $this->db->insert('chat_room_members', [
                'room_id' => 1,
                'user_id' => $userId,
                'role' => 0,
                'joined_at' => $now,
            ]);
        }

        // 生成 Token
        $token = JWT::encode([
            'user_id' => $userId,
            'role' => 0,
            'ip' => Request::ip(),
            'ua_hash' => md5(Request::userAgent()),
        ]);

        OperationLog::log('register', 'auth', "新用户注册: {$data['username']}");

        Response::success([
            'token' => $token,
            'user' => [
                'id' => $userId,
                'username' => $data['username'],
                'nickname' => $data['nickname'],
                'balance' => number_format($defaultBalance, 2, '.', ''),
                'role' => 0,
            ],
        ], '注册成功');
    }

    public function login(array $params = []): void
    {
        $data = Request::validate([
            'username' => 'required',
        ]);

        $password = self::resolvePassword(Request::all());
        $data['password'] = $password;

        $user = $this->db->fetch("SELECT * FROM users WHERE username = :u", ['u' => $data['username']]);
        if (!$user) {
            Response::error('用户名或密码错误');
        }

        if (!password_verify($data['password'], $user['password'])) {
            Response::error('用户名或密码错误');
        }

        if ((int)$user['status'] !== 1) {
            Response::error('账号已被禁用，请联系管理员');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->update('users', [
            'login_ip' => Request::ip(),
            'login_at' => $now,
        ], 'id = :id', ['id' => $user['id']]);

        $token = JWT::encode([
            'user_id' => $user['id'],
            'role' => (int)$user['role'],
            'ip' => Request::ip(),
            'ua_hash' => md5(Request::userAgent()),
        ]);

        // 存储 token 到 Redis（用于主动失效）
        $this->redis->set("token:active:{$user['id']}", md5($token), (int)$this->getSetting('token_expire', '86400'));

        OperationLog::log('login', 'auth', "用户登录: {$user['username']}");

        Response::success([
            'token' => $token,
            'user' => [
                'id' => (int)$user['id'],
                'username' => $user['username'],
                'nickname' => $user['nickname'],
                'avatar' => $user['avatar'],
                'balance' => $user['balance'],
                'role' => (int)$user['role'],
                'is_vip' => (bool)$this->redis->get("user:vip:{$user['id']}"),
            ],
        ], '登录成功');
    }

    public function logout(array $params = []): void
    {
        $token = $GLOBALS['auth_token'] ?? '';
        if ($token) {
            $tokenHash = md5($token);
            $this->redis->set("token:blacklist:{$tokenHash}", '1', 86400);
            $this->redis->del("token:active:{$this->authUserId()}");
        }

        OperationLog::log('logout', 'auth', '用户退出登录');
        Response::success(null, '退出成功');
    }

    public function profile(array $params = []): void
    {
        $user = $this->db->fetch(
            "SELECT id, username, nickname, avatar, balance, role, status, login_ip, login_at, created_at FROM users WHERE id = :id",
            ['id' => $this->authUserId()]
        );

        if (!$user) {
            Response::error('用户不存在', 404);
        }

        $user['is_vip'] = (bool)$this->redis->get("user:vip:{$user['id']}");

        Response::success($user);
    }

    public function updateProfile(array $params = []): void
    {
        $data = Request::all();
        $userId = $this->authUserId();
        $updateData = ['updated_at' => date('Y-m-d H:i:s')];

        if (isset($data['nickname']) && !empty($data['nickname'])) {
            $nickname = trim($data['nickname']);
            if (mb_strlen($nickname) < 2 || mb_strlen($nickname) > 20) {
                Response::error('昵称长度需在2-20个字符之间');
            }
            $updateData['nickname'] = htmlspecialchars($nickname, ENT_QUOTES, 'UTF-8');
        }

        if (isset($data['avatar']) && !empty($data['avatar'])) {
            $updateData['avatar'] = htmlspecialchars($data['avatar'], ENT_QUOTES, 'UTF-8');
        }

        if (isset($data['old_password']) && isset($data['new_password'])) {
            $user = $this->db->fetch("SELECT password FROM users WHERE id = :id", ['id' => $userId]);
            if (!password_verify($data['old_password'], $user['password'])) {
                Response::error('原密码错误');
            }
            if (strlen($data['new_password']) < 6) {
                Response::error('新密码长度不能小于6位');
            }
            $updateData['password'] = password_hash($data['new_password'], PASSWORD_BCRYPT);
        }

        $this->db->update('users', $updateData, 'id = :id', ['id' => $userId]);

        OperationLog::log('update_profile', 'auth', '更新个人信息');
        Response::success(null, '更新成功');
    }
}
