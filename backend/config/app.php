<?php
return [
    'name' => '聊天室',
    'version' => '1.0.0',
    'debug' => false,
    'timezone' => 'Asia/Shanghai',
    'domain' => getenv('APP_DOMAIN') ?: 'gg.gmpanai.com',
    'jwt_secret' => 'ChatRoom_JWT_Secret_2024_Kx9mP2vL!@#$',
    'jwt_expire' => 86400,
    'upload_dir' => __DIR__ . '/../storage/uploads/',
    'log_dir' => __DIR__ . '/../storage/logs/',
    'redis' => [
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int)(getenv('REDIS_PORT') ?: 6379),
        'password' => getenv('REDIS_PASSWORD') ?: '',
        'database' => 0,
        'prefix' => 'chatroom:',
    ],
];
