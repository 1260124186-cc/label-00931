<?php
return [
    'host' => getenv('DB_HOST') ?: 'localhost',
    'port' => (int)(getenv('DB_PORT') ?: 3306),
    'database' => getenv('DB_DATABASE') ?: 'gg_gmpanai_com',
    'username' => getenv('DB_USERNAME') ?: 'gg_gmpanai_com',
    'password' => getenv('DB_PASSWORD') ?: 'Rhky9aA8ryyNZzzF',
    'charset' => 'utf8mb4',
    'prefix' => '',
];
