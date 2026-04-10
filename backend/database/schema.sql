SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS `{DB_NAME}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `{DB_NAME}`;

-- ========================================
-- 用户表
-- ========================================
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `nickname` VARCHAR(50) NOT NULL,
    `avatar` VARCHAR(255) DEFAULT '',
    `balance` DECIMAL(12,2) DEFAULT 0.00,
    `role` TINYINT DEFAULT 0 COMMENT '0普通用户 1管理员',
    `status` TINYINT DEFAULT 1 COMMENT '0禁用 1正常',
    `login_ip` VARCHAR(45) DEFAULT '',
    `login_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 聊天室表
-- ========================================
CREATE TABLE IF NOT EXISTS `chat_rooms` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `description` VARCHAR(500) DEFAULT '',
    `owner_id` INT UNSIGNED NOT NULL,
    `max_members` INT DEFAULT 500,
    `status` TINYINT DEFAULT 1 COMMENT '0关闭 1开放',
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 聊天室成员表
-- ========================================
CREATE TABLE IF NOT EXISTS `chat_room_members` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `room_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `role` TINYINT DEFAULT 0 COMMENT '0成员 1管理员',
    `joined_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_room_user` (`room_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 聊天消息表
-- ========================================
CREATE TABLE IF NOT EXISTS `chat_messages` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `room_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `msg_type` TINYINT DEFAULT 0 COMMENT '0文本 1图片 2红包 3转账 4系统',
    `content` TEXT NOT NULL,
    `extra_data` TEXT NULL,
    `status` TINYINT DEFAULT 1 COMMENT '0删除 1正常',
    `created_at` DATETIME NOT NULL,
    INDEX `idx_room_time` (`room_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 红包表
-- ========================================
CREATE TABLE IF NOT EXISTS `red_packets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `sender_id` INT UNSIGNED NOT NULL,
    `room_id` INT UNSIGNED NOT NULL,
    `total_amount` DECIMAL(12,2) NOT NULL,
    `total_count` INT NOT NULL,
    `received_count` INT DEFAULT 0,
    `received_amount` DECIMAL(12,2) DEFAULT 0.00,
    `type` TINYINT DEFAULT 0 COMMENT '0拼手气 1普通',
    `greeting` VARCHAR(100) DEFAULT '恭喜发财',
    `status` TINYINT DEFAULT 0 COMMENT '0进行中 1已抢完 2已过期',
    `expire_at` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 红包领取记录表
-- ========================================
CREATE TABLE IF NOT EXISTS `red_packet_records` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `packet_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_packet_user` (`packet_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 转账表
-- ========================================
CREATE TABLE IF NOT EXISTS `transfers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `from_user_id` INT UNSIGNED NOT NULL,
    `to_user_id` INT UNSIGNED NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `remark` VARCHAR(200) DEFAULT '',
    `status` TINYINT DEFAULT 1 COMMENT '1成功',
    `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 交易流水表
-- ========================================
CREATE TABLE IF NOT EXISTS `transactions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `type` TINYINT NOT NULL COMMENT '1充值 2红包发出 3红包收入 4转账发出 5转账收入 6购买 7管理员调整',
    `amount` DECIMAL(12,2) NOT NULL,
    `balance_after` DECIMAL(12,2) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `ref_type` VARCHAR(50) NULL,
    `ref_id` INT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_user_time` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 商品表
-- ========================================
CREATE TABLE IF NOT EXISTS `shop_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `description` TEXT,
    `image` VARCHAR(255) DEFAULT '',
    `price` DECIMAL(12,2) NOT NULL,
    `stock` INT DEFAULT -1 COMMENT '-1无限库存',
    `sort_order` INT DEFAULT 0,
    `status` TINYINT DEFAULT 1 COMMENT '0下架 1上架',
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 订单表
-- ========================================
CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `order_no` VARCHAR(32) NOT NULL UNIQUE,
    `user_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `quantity` INT DEFAULT 1,
    `total_price` DECIMAL(12,2) NOT NULL,
    `status` TINYINT DEFAULT 1 COMMENT '0取消 1已完成',
    `created_at` DATETIME NOT NULL,
    INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 公告表
-- ========================================
CREATE TABLE IF NOT EXISTS `announcements` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(200) NOT NULL,
    `content` TEXT NOT NULL,
    `type` TINYINT DEFAULT 0 COMMENT '0普通 1紧急',
    `sort_order` INT DEFAULT 0,
    `status` TINYINT DEFAULT 1 COMMENT '0隐藏 1显示',
    `start_at` DATETIME NULL,
    `end_at` DATETIME NULL,
    `admin_id` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 全局设置表
-- ========================================
CREATE TABLE IF NOT EXISTS `site_settings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `group_name` VARCHAR(50) NOT NULL,
    `setting_key` VARCHAR(100) NOT NULL UNIQUE,
    `setting_value` TEXT NOT NULL,
    `description` VARCHAR(255) DEFAULT '',
    `type` VARCHAR(20) DEFAULT 'text' COMMENT 'text/number/switch/textarea/image',
    `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 操作日志表
-- ========================================
CREATE TABLE IF NOT EXISTS `operation_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT 0,
    `action` VARCHAR(50) NOT NULL,
    `module` VARCHAR(50) NOT NULL,
    `detail` TEXT NULL,
    `ip` VARCHAR(45) NOT NULL,
    `user_agent` VARCHAR(500) DEFAULT '',
    `created_at` DATETIME NOT NULL,
    INDEX `idx_user` (`user_id`),
    INDEX `idx_time` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 充值卡表
-- ========================================
CREATE TABLE IF NOT EXISTS `recharge_cards` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(32) NOT NULL UNIQUE COMMENT '兑换码',
    `amount` DECIMAL(12,2) NOT NULL COMMENT '面值',
    `status` TINYINT DEFAULT 0 COMMENT '0未使用 1已使用 2已禁用',
    `user_id` INT UNSIGNED DEFAULT NULL COMMENT '使用用户ID',
    `used_at` DATETIME NULL COMMENT '使用时间',
    `created_by` INT UNSIGNED NOT NULL COMMENT '创建管理员ID',
    `created_at` DATETIME NOT NULL,
    `expire_at` DATETIME NULL COMMENT '过期时间',
    INDEX `idx_code` (`code`),
    INDEX `idx_status` (`status`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 充值记录表
-- ========================================
CREATE TABLE IF NOT EXISTS `recharge_records` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL COMMENT '充值用户ID',
    `type` TINYINT NOT NULL COMMENT '1充值卡 2二维码支付',
    `amount` DECIMAL(12,2) NOT NULL COMMENT '充值金额',
    `card_id` INT UNSIGNED DEFAULT NULL COMMENT '充值卡ID',
    `card_code` VARCHAR(32) DEFAULT NULL COMMENT '充值卡兑换码',
    `pay_order_no` VARCHAR(64) DEFAULT NULL COMMENT '支付订单号（二维码支付）',
    `status` TINYINT DEFAULT 1 COMMENT '0失败 1成功 2待支付',
    `created_at` DATETIME NOT NULL,
    `completed_at` DATETIME NULL COMMENT '完成时间',
    INDEX `idx_user` (`user_id`),
    INDEX `idx_type` (`type`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 默认数据
-- ========================================

-- 管理员账号 (密码: password)
INSERT IGNORE INTO `users` (`username`, `password`, `nickname`, `avatar`, `balance`, `role`, `status`, `login_ip`, `login_at`, `created_at`, `updated_at`)
VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '管理员', '', 10000.00, 1, 1, '', NULL, NOW(), NOW());

-- 默认聊天室
INSERT IGNORE INTO `chat_rooms` (`name`, `description`, `owner_id`, `max_members`, `status`, `created_at`)
VALUES ('公共大厅', '欢迎来到聊天大厅，请文明聊天', 1, 500, 1, NOW());

-- 默认公告（仅当表中无数据时插入，避免重复执行产生多条）
INSERT INTO `announcements` (`title`, `content`, `type`, `sort_order`, `status`, `admin_id`, `created_at`, `updated_at`)
SELECT '欢迎使用聊天室', '欢迎来到聊天室系统！这里是一个功能丰富的在线聊天平台，支持红包、转账、商城购买等功能。请遵守社区规范，文明聊天。如有问题请联系管理员。', 0, 0, 1, 1, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `announcements` LIMIT 1);

-- 全局设置
INSERT IGNORE INTO `site_settings` (`group_name`, `setting_key`, `setting_value`, `description`, `type`, `updated_at`) VALUES
('basic', 'site_name', '聊天室', '网站名称', 'text', NOW()),
('basic', 'site_logo', '', '网站Logo URL', 'image', NOW()),
('basic', 'site_description', '一个功能丰富的在线聊天室', '网站描述', 'textarea', NOW()),
('basic', 'site_keywords', '聊天室,在线聊天,红包,转账', '网站关键词', 'text', NOW()),
('chat', 'max_message_length', '500', '单条消息最大长度', 'number', NOW()),
('chat', 'message_rate_limit', '10', '每分钟消息发送限制', 'number', NOW()),
('chat', 'history_limit', '100', '历史消息加载条数', 'number', NOW()),
('redpacket', 'min_amount', '0.01', '红包最小金额', 'number', NOW()),
('redpacket', 'max_amount', '200.00', '红包最大金额', 'number', NOW()),
('redpacket', 'max_count', '100', '单个红包最大个数', 'number', NOW()),
('redpacket', 'expire_hours', '24', '红包过期时间(小时)', 'number', NOW()),
('transfer', 'min_amount', '0.01', '转账最小金额', 'number', NOW()),
('transfer', 'max_amount', '5000.00', '转账最大金额', 'number', NOW()),
('register', 'default_balance', '100.00', '新用户注册赠送金额', 'number', NOW()),
('register', 'allow_register', '1', '是否开放注册 0关闭 1开放', 'switch', NOW()),
('security', 'api_sign_key', 'ChatRoom2024SecretKey_X7m9Pq', 'API接口签名密钥', 'text', NOW()),
('security', 'token_expire', '86400', 'Token有效期(秒)', 'number', NOW()),
('security', 'rate_limit', '60', 'API频率限制(次/分钟)', 'number', NOW());

-- 默认商品
INSERT IGNORE INTO `shop_items` (`name`, `description`, `image`, `price`, `stock`, `sort_order`, `status`, `created_at`, `updated_at`) VALUES
('VIP会员(月)', '尊享VIP会员特权，专属标识、优先发言', '', 30.00, -1, 1, 1, NOW(), NOW()),
('幸运礼包', '随机获得1-50元余额奖励', '', 5.00, 100, 2, 1, NOW(), NOW());
