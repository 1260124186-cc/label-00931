<?php
namespace Helpers;

class Router
{
    private $routes = [];

    public function addRoute(string $method, string $pattern, string $handler, ?string $middleware = null): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $pattern,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(string $method, string $uri): void
    {
        $method = strtoupper($method);
        $uri = rtrim($uri, '/') ?: '/';

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            $params = $this->matchRoute($route['pattern'], $uri);
            if ($params !== false) {
                // 执行中间件
                $this->runMiddleware($route['middleware']);
                // 执行控制器
                $this->callHandler($route['handler'], $params);
                return;
            }
        }

        // 检查是否是静态文件请求（前端页面）
        if (strpos($uri, '/api/') !== 0 && strpos($uri, '/admin') !== 0) {
            $publicFile = ROOT_PATH . '/public' . $uri;
            if ($uri === '/' || $uri === '') {
                $indexFile = ROOT_PATH . '/public/index.html';
                if (file_exists($indexFile)) {
                    readfile($indexFile);
                    return;
                }
            }
        }

        // 后台页面
        if (strpos($uri, '/admin') === 0 && strpos($uri, '/api/') !== 0) {
            $adminFile = ROOT_PATH . '/public/admin/index.html';
            if (file_exists($adminFile)) {
                readfile($adminFile);
                return;
            }
        }

        Response::error('接口不存在', 404);
    }

    private function matchRoute(string $pattern, string $uri)
    {
        // 将 {param} 转为正则
        $regex = preg_replace('/\{(\w+)\}/', '(?P<$1>[^/]+)', $pattern);
        $regex = '#^' . $regex . '$#';

        if (preg_match($regex, $uri, $matches)) {
            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }
            return $params;
        }

        return false;
    }

    private function runMiddleware(?string $middleware): void
    {
        if ($middleware === null) {
            return;
        }

        switch ($middleware) {
            case 'auth':
                \Middleware\AuthMiddleware::handle();
                break;
            case 'admin':
                \Middleware\AdminMiddleware::handle();
                break;
        }
    }

    private function callHandler(string $handler, array $params): void
    {
        list($controllerName, $method) = explode('@', $handler);

        // 如果控制器名已包含命名空间（如 Admin\XXX），则直接使用
        if (strpos($controllerName, '\\') !== false) {
            $className = 'Controllers\\' . $controllerName;
        } else {
            $className = 'Controllers\\' . $controllerName;
        }

        if (!class_exists($className)) {
            Response::error("控制器 {$className} 不存在", 500);
        }

        $controller = new $className();

        if (!method_exists($controller, $method)) {
            Response::error("方法 {$method} 不存在", 500);
        }

        $controller->$method($params);
    }
}
