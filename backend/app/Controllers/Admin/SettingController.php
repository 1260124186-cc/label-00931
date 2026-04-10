<?php
namespace Controllers\Admin;

use Controllers\BaseController;
use Helpers\Request;
use Helpers\Response;
use Helpers\OperationLog;

class SettingController extends BaseController
{
    public function listSettings(array $params = []): void
    {
        $settings = $this->db->fetchAll("SELECT * FROM site_settings ORDER BY group_name ASC, id ASC");

        // 按分组整理
        $grouped = [];
        foreach ($settings as $s) {
            $grouped[$s['group_name']][] = $s;
        }

        Response::success($grouped);
    }

    public function update(array $params = []): void
    {
        $data = Request::input('settings');
        if (!is_array($data) || empty($data)) {
            Response::error('请提供要更新的设置项');
        }

        $now = date('Y-m-d H:i:s');
        $updated = 0;

        foreach ($data as $key => $value) {
            $exists = $this->db->fetch("SELECT id FROM site_settings WHERE setting_key = :key", ['key' => $key]);
            if ($exists) {
                $this->db->update('site_settings', [
                    'setting_value' => (string)$value,
                    'updated_at' => $now,
                ], 'setting_key = :key', ['key' => $key]);
                $updated++;

                // 清除缓存
                $this->redis->del("setting:{$key}");
            }
        }

        OperationLog::log('update_settings', 'admin', "更新了 {$updated} 项设置");
        Response::success(null, "已更新 {$updated} 项设置");
    }
}
