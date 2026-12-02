<?php
declare(strict_types=1);

namespace Dcp\Http\Routing;

final class Router
{
    /** @var array<string, callable> */
    private array $routes = [];

    public function add(string $method, string $path, callable $handler): self
    {
        $key = strtoupper($method) . ' ' . $path;
        if (isset($this->routes[$key])) throw new \LogicException('Duplicate route: ' . $key);
        $this->routes[$key] = $handler;
        return $this;
    }

    public function get(string $path, callable $handler): self
    {
        return $this->add('GET', $path, $handler);
    }

    public function delete(string $path, callable $handler): self
    {
        return $this->add('DELETE', $path, $handler);
    }

    public function dispatch(string $method, string $path): bool
    {
        $verb = strtoupper($method);
        $handler = $this->routes[$verb . ' ' . $path] ?? null;
        if ($handler !== null) { $handler(); return true; }
        foreach ($this->routes as $key => $candidate) {
            [$routeMethod, $routePath] = explode(' ', $key, 2);
            if ($routeMethod !== $verb || !str_contains($routePath, '{')) continue;
            $pattern = preg_replace('/\{[A-Za-z][A-Za-z0-9_]*\}/', '([^/]+)', $routePath);
            if (!preg_match('#^' . $pattern . '$#D', $path, $matches)) continue;
            array_shift($matches);
            $candidate(...array_map('rawurldecode', $matches));
            return true;
        }
        return false;
    }

    public function count(): int
    {
        return count($this->routes);
    }
}
