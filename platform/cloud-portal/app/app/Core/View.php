<?php
declare(strict_types=1);
namespace DCP\Core;

final class View
{
    public static function render(string $template, array $data = [], string $layout = 'layouts/main'): never
    {
        $root = dirname(__DIR__, 2) . '/views/';
        $viewFile = $root . $template . '.php';
        $layoutFile = $root . $layout . '.php';
        if (!is_file($viewFile) || !is_file($layoutFile)) throw new \RuntimeException('View not found.');
        extract($data, EXTR_SKIP);
        ob_start(); require $viewFile; $content = (string) ob_get_clean();
        require $layoutFile; exit;
    }
}
