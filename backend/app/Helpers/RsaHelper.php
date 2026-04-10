<?php
namespace Helpers;

/**
 * RSA 密钥对管理：用于登录/注册时前端加密密码传输
 * 使用 RSA-OAEP，与前端 Web Crypto API 兼容
 */
class RsaHelper
{
    private static $keyDir;

    private static function keyDir(): string
    {
        if (self::$keyDir === null) {
            self::$keyDir = dirname(__DIR__, 2) . '/storage/keys';
            if (!is_dir(self::$keyDir)) {
                mkdir(self::$keyDir, 0750, true);
            }
        }
        return self::$keyDir;
    }

    private static function privateKeyPath(): string
    {
        return self::keyDir() . '/rsa_private.pem';
    }

    private static function publicKeyPath(): string
    {
        return self::keyDir() . '/rsa_public.pem';
    }

    /**
     * 确保密钥对存在，不存在则生成（2048 位 RSA）
     */
    public static function ensureKeys(): void
    {
        $pubPath = self::publicKeyPath();
        if (file_exists($pubPath)) {
            return;
        }

        $config = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        $key = openssl_pkey_new($config);
        if ($key === false) {
            throw new \RuntimeException('RSA key generation failed: ' . openssl_error_string());
        }

        openssl_pkey_export($key, $privatePem, null, $config);
        $details = openssl_pkey_get_details($key);
        $publicPem = $details['key'];

        file_put_contents(self::privateKeyPath(), $privatePem, LOCK_EX);
        file_put_contents(self::publicKeyPath(), $publicPem, LOCK_EX);
        chmod(self::privateKeyPath(), 0640);
        chmod(self::publicKeyPath(), 0644);
    }

    /**
     * 获取公钥 PEM 字符串（供前端加密密码）
     */
    public static function getPublicKeyPem(): string
    {
        self::ensureKeys();
        $pem = file_get_contents(self::publicKeyPath());
        if ($pem === false) {
            throw new \RuntimeException('RSA public key not found');
        }
        return trim($pem);
    }

    /**
     * 使用私钥解密（前端用公钥 RSA-OAEP 加密后的 base64）
     * @return string 明文密码
     */
    public static function decryptPassword(string $encryptedBase64): string
    {
        self::ensureKeys();
        $privatePem = file_get_contents(self::privateKeyPath());
        if ($privatePem === false) {
            throw new \RuntimeException('RSA private key not found');
        }

        $privateKey = openssl_pkey_get_private($privatePem);
        if ($privateKey === false) {
            throw new \RuntimeException('Invalid RSA private key');
        }

        $ciphertext = base64_decode($encryptedBase64, true);
        if ($ciphertext === false) {
            throw new \RuntimeException('Invalid base64');
        }

        $decrypted = '';
        $ok = openssl_private_decrypt(
            $ciphertext,
            $decrypted,
            $privateKey,
            OPENSSL_PKCS1_OAEP_PADDING
        );
        openssl_pkey_free($privateKey);

        if (!$ok || $decrypted === '') {
            throw new \RuntimeException('Decrypt failed');
        }

        return $decrypted;
    }
}
