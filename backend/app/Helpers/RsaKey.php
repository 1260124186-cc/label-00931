<?php
namespace Helpers;

/**
 * RSA 密钥对管理：用于登录/注册时前端加密密码，后端解密
 * 使用 RSA-OAEP（与 Web Crypto API 兼容）
 */
class RsaKey
{
    private static $keyDir;

    private static function keyDir(): string
    {
        if (self::$keyDir === null) {
            self::$keyDir = defined('ROOT_PATH') ? (ROOT_PATH . '/storage/keys') : (dirname(__DIR__, 2) . '/storage/keys');
        }
        return self::$keyDir;
    }

    /**
     * 获取或生成公钥 PEM，供前端加密密码
     */
    public static function getPublicKey(): string
    {
        $dir = self::keyDir();
        $pubFile = $dir . '/rsa_public.pem';
        $privFile = $dir . '/rsa_private.pem';

        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        if (!file_exists($privFile) || !file_exists($pubFile)) {
            self::generateKeyPair($privFile, $pubFile);
        }

        return file_get_contents($pubFile);
    }

    /**
     * 使用私钥解密（RSA-OAEP，与前端 Web Crypto API 一致）
     */
    public static function decryptPassword(string $base64Encrypted): string
    {
        $dir = self::keyDir();
        $privFile = $dir . '/rsa_private.pem';
        if (!file_exists($privFile)) {
            throw new \RuntimeException('RSA 私钥不存在');
        }

        $privateKey = openssl_pkey_get_private(file_get_contents($privFile));
        if ($privateKey === false) {
            throw new \RuntimeException('RSA 私钥无效');
        }

        $encrypted = base64_decode($base64Encrypted, true);
        if ($encrypted === false || strlen($encrypted) === 0) {
            throw new \RuntimeException('加密数据格式错误');
        }

        $decrypted = '';
        $ok = openssl_private_decrypt(
            $encrypted,
            $decrypted,
            $privateKey,
            OPENSSL_PKCS1_OAEP_PADDING
        );
        openssl_pkey_free($privateKey);

        if (!$ok || $decrypted === '') {
            throw new \RuntimeException('解密失败');
        }

        return $decrypted;
    }

    private static function generateKeyPair(string $privFile, string $pubFile): void
    {
        $config = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        $key = openssl_pkey_new($config);
        if ($key === false) {
            throw new \RuntimeException('生成 RSA 密钥失败: ' . openssl_error_string());
        }

        if (!openssl_pkey_export($key, $privPem, null, $config)) {
            openssl_pkey_free($key);
            throw new \RuntimeException('导出私钥失败');
        }

        $details = openssl_pkey_get_details($key);
        openssl_pkey_free($key);
        if ($details === false || empty($details['key'])) {
            throw new \RuntimeException('导出公钥失败');
        }

        file_put_contents($privFile, $privPem, LOCK_EX);
        chmod($privFile, 0640);
        file_put_contents($pubFile, $details['key'], LOCK_EX);
        chmod($pubFile, 0644);
    }
}
