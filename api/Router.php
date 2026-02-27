<?php
/**
 * Router Class
 * Simple REST API Router
 */

class Router {
    private $routes = [];
    
    /**
     * Add GET route
     */
    public function get($path, $callback) {
        $this->addRoute('GET', $path, $callback);
    }
    
    /**
     * Add POST route
     */
    public function post($path, $callback) {
        $this->addRoute('POST', $path, $callback);
    }
    
    /**
     * Add PUT route
     */
    public function put($path, $callback) {
        $this->addRoute('PUT', $path, $callback);
    }
    
    /**
     * Add DELETE route
     */
    public function delete($path, $callback) {
        $this->addRoute('DELETE', $path, $callback);
    }
    
    /**
     * Add route to routes array
     */
    private function addRoute($method, $path, $callback) {
        $this->routes[] = [
            'method' => $method,
            'path' => $path,
            'callback' => $callback
        ];
    }
    
    /**
     * Dispatch request to appropriate route
     */
    public function dispatch() {
        // Dispatch request to appropriate route
        $method = $_SERVER['REQUEST_METHOD'];
        $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        
        // Remove index.php from URI if present
        $uri = str_replace('/index.php', '', $uri);
        
        // Dynamic base path detection
        $scriptName = dirname($_SERVER['SCRIPT_NAME']);
        if ($scriptName !== '/' && strpos($uri, $scriptName) === 0) {
            $uri = substr($uri, strlen($scriptName));
        }
        
        // Ensure URI starts with / and remove trailing slash
        $uri = '/' . trim($uri, '/');
        
        foreach ($this->routes as $route) {
            $routePath = '/' . trim($route['path'], '/');
            if ($route['method'] !== $method) {
                continue;
            }
            
            // Convert route path to regex pattern
            $pattern = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '(?P<$1>[^/]+)', $routePath);
            $pattern = '#^' . $pattern . '$#';
            
            if (preg_match($pattern, $uri, $matches)) {
                // Extract parameters
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                
                // Call callback with parameters
                call_user_func_array($route['callback'], $params);
                return;
            }
        }
        
        // No route found
        http_response_code(404);
        echo json_encode(['error' => 'Rota não encontrada']);
    }
}
