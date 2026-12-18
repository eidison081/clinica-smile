<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class View
{
    public static function render(string $template, array $data = [], ?string $layout = null): string
    {
        $viewFile = BASE_PATH . '/views/' . str_replace('.', '/', $template) . '.php';
        if (!is_file($viewFile)) {
            throw new RuntimeException('View não encontrada: ' . $template);
        }

        extract($data, EXTR_SKIP);

        ob_start();
        require $viewFile;
        $content = (string) ob_get_clean();

        if ($layout !== null) {
            $layoutFile = BASE_PATH . '/views/layouts/' . $layout . '.php';
            if (!is_file($layoutFile)) {
                throw new RuntimeException('Layout não encontrado: ' . $layout);
            }
            ob_start();
            require $layoutFile;
            return (string) ob_get_clean();
        }

        return $content;
    }

    public static function partial(string $partial, array $data = []): string
    {
        return self::render('partials/' . $partial, $data, null);
    }
}
