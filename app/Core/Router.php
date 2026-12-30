<?php
namespace App\Core;

class Router
{
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $pattern);
        $this->routes[] = [strtoupper($method), '#^' . $regex . '$#', $handler];
    }

    public function get(string $pattern, callable $handler): void { $this->add('GET', $pattern, $handler); }
    public function post(string $pattern, callable $handler): void { $this->add('POST', $pattern, $handler); }

    /** Strip the application base (subfolder installs) from a request path. */
    public static function normalizePath(string $requestUri): string
    {
        $path = parse_url($requestUri, PHP_URL_PATH) ?? '/';
        $path = urldecode($path);
        $base = base_path();
        if ($base !== '' && strpos($path, $base) === 0) {
            $path = substr($path, strlen($base));
            if ($path === '') $path = '/';
        }
        // Direct hits on the front controller itself ("index.php" links, and
        // hosts/dev servers without rewrite rules) mean the home route.
        if ($path === '/index.php') $path = '/';
        elseif (strpos($path, '/index.php/') === 0) $path = substr($path, strlen('/index.php')) ?: '/';
        if ($path !== '/' ) $path = rtrim($path, '/');
        return $path === '' ? '/' : $path;
    }

    /** @return bool true when a route matched and was executed */
    public function dispatch(string $method, string $path): bool
    {
        foreach ($this->routes as [$m, $regex, $handler]) {
            if ($m !== strtoupper($method)) continue;
            if (preg_match($regex, $path, $matches)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                $handler($params);
                return true;
            }
        }
        return false;
    }
}
