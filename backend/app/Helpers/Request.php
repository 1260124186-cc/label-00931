<?php
namespace Helpers;

class Request
{
    private static $inputCache = null;

    public static function input(?string $key = null, $default = null)
    {
        $data = self::all();
        if ($key === null) {
            return $data;
        }
        return $data[$key] ?? $default;
    }

    public static function all(): array
    {
        if (self::$inputCache !== null) {
            return self::$inputCache;
        }

        $data = $_GET;

        // POST 表单数据
        if (!empty($_POST)) {
            $data = array_merge($data, $_POST);
        }

        // JSON body
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($contentType, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            $json = json_decode($raw, true);
            if (is_array($json)) {
                $data = array_merge($data, $json);
            }
        }

        self::$inputCache = $data;
        return $data;
    }

    public static function header(string $key): ?string
    {
        $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $key));
        return $_SERVER[$serverKey] ?? null;
    }

    public static function ip(): string
    {
        $keys = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
        foreach ($keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = trim(explode(',', $_SERVER[$key])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function bearerToken(): ?string
    {
        $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (empty($auth)) {
            // 兼容 Apache
            $headers = function_exists('getallheaders') ? getallheaders() : [];
            $auth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        }
        if (preg_match('/Bearer\s+(.+)$/i', $auth, $matches)) {
            return trim($matches[1]);
        }
        return null;
    }

    /**
     * @param array $rules 字段 => 规则，如 ['username' => 'required|min:3|max:20']
     * @param array $labels 可选，字段 => 中文名，如 ['username' => '用户名']，用于错误提示
     */
    public static function validate(array $rules, array $labels = []): array
    {
        $data = self::all();
        $errors = [];

        foreach ($rules as $field => $ruleStr) {
            $ruleList = explode('|', $ruleStr);
            $value = $data[$field] ?? null;
            $label = $labels[$field] ?? $field;

            foreach ($ruleList as $rule) {
                if ($rule === 'required') {
                    if ($value === null || $value === '') {
                        $errors[] = "{$label} 不能为空";
                        break;
                    }
                }

                if ($value === null || $value === '') {
                    continue;
                }

                if (strpos($rule, 'min:') === 0) {
                    $min = (int)substr($rule, 4);
                    // 字符串按字符长度校验，非字符串且为数字时按数值校验
                    if (is_string($value)) {
                        if (mb_strlen($value) < $min) {
                            $errors[] = "{$label} 长度不能小于 {$min}";
                        }
                    } elseif (is_numeric($value) && $value < $min) {
                        $errors[] = "{$label} 不能小于 {$min}";
                    }
                }

                if (strpos($rule, 'max:') === 0) {
                    $max = (int)substr($rule, 4);
                    // 字符串按字符长度校验（避免 "123" 等被当作数字误判），非字符串且为数字时按数值校验
                    if (is_string($value)) {
                        if (mb_strlen($value) > $max) {
                            $errors[] = "{$label} 长度不能超过 {$max}";
                        }
                    } elseif (is_numeric($value) && $value > $max) {
                        $errors[] = "{$label} 不能超过 {$max}";
                    }
                }

                if ($rule === 'numeric') {
                    if (!is_numeric($value)) {
                        $errors[] = "{$label} 必须是数字";
                    }
                }

                if ($rule === 'integer') {
                    if (!ctype_digit((string)$value) && !is_int($value)) {
                        $errors[] = "{$label} 必须是整数";
                    }
                }

                if ($rule === 'email') {
                    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $errors[] = "{$label} 格式不正确";
                    }
                }
            }
        }

        if (!empty($errors)) {
            Response::error(implode('; ', $errors), 422);
        }

        return $data;
    }

    public static function userAgent(): string
    {
        return $_SERVER['HTTP_USER_AGENT'] ?? '';
    }
}
