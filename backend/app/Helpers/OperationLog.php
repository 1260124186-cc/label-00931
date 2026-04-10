<?php
namespace Helpers;

class OperationLog
{
    public static function log(string $action, string $module, ?string $detail = null): void
    {
        try {
            $db = Database::getInstance();
            $userId = $GLOBALS['auth_user']['id'] ?? 0;
            $db->insert('operation_logs', [
                'user_id' => $userId,
                'action' => $action,
                'module' => $module,
                'detail' => $detail,
                'ip' => Request::ip(),
                'user_agent' => substr(Request::userAgent(), 0, 500),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Exception $e) {
            // 日志记录失败不影响业务
            $logger = new Logger();
            $logger->error('操作日志记录失败: ' . $e->getMessage());
        }
    }
}
