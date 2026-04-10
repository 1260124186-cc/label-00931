<?php
/**
 * 应用入口文件
 */
define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . '/app');
define('CONFIG_PATH', ROOT_PATH . '/config');
define('STORAGE_PATH', ROOT_PATH . '/storage');

// 检查是否已安装
if (!file_exists(CONFIG_PATH . '/installed.lock')) {
    require ROOT_PATH . '/install.php';
    exit;
}

// 自动加载
spl_autoload_register(function ($class) {
    $file = APP_PATH . '/' . str_replace('\\', '/', $class) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// 加载配置
$GLOBALS['app_config'] = require CONFIG_PATH . '/app.php';
$GLOBALS['db_config'] = require CONFIG_PATH . '/database.php';

date_default_timezone_set($GLOBALS['app_config']['timezone']);

// 全局错误处理
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
});

set_exception_handler(function ($e) {
    $logger = new Helpers\Logger();
    $logger->error('Uncaught Exception: ' . $e->getMessage(), [
        'file' => $e->getFile(),
        'line' => $e->getLine(),
    ]);
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(500);
    echo json_encode([
        'code' => 500,
        'message' => '服务器内部错误',
        'data' => null
    ], JSON_UNESCAPED_UNICODE);
    exit;
});

// 初始化数据库和 Redis
Helpers\Database::getInstance($GLOBALS['db_config']);
Helpers\RedisClient::getInstance($GLOBALS['app_config']['redis']);

// CORS
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Sign, X-Timestamp, X-Requested-With');
header('Access-Control-Max-Age: 86400');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// 安全中间件
Middleware\SecurityMiddleware::check();

// 路由分发
$router = new Helpers\Router();
$routes = require CONFIG_PATH . '/routes.php';
foreach ($routes as $route) {
    $middleware = $route[3] ?? null;
    $router->addRoute($route[0], $route[1], $route[2], $middleware);
}

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

// 非 API 请求返回前端页面
// 部署时需将 frontend-user 的文件复制到 backend/public/ 下
if (strpos($uri, '/api/') !== 0) {
    // 后台管理页面
    if (strpos($uri, '/admin') === 0) {
        $adminFile = ROOT_PATH . '/public/admin/index.html';
        if (file_exists($adminFile)) {
            readfile($adminFile);
            exit;
        }
    }
    // 前台页面（排除静态资源）
    $ext = pathinfo($uri, PATHINFO_EXTENSION);
    if (empty($ext) || !in_array($ext, ['js', 'css', 'png', 'jpg', 'jpeg', 'gif', 'ico', 'svg', 'woff', 'woff2', 'ttf', 'eot', 'map'])) {
        $indexFile = ROOT_PATH . '/public/index.html';
        if (file_exists($indexFile)) {
            readfile($indexFile);
            exit;
        }
    }
}

$router->dispatch($method, $uri);
