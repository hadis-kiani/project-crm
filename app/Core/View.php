<?php
namespace App\Core;

class View
{
    public static function render(string $template, array $data = [], bool $withLayout = true): string
    {
        $file = BASE_PATH . '/app/Views/' . $template . '.php';
        if (!is_file($file)) throw new \RuntimeException('قالب یافت نشد: ' . $template);
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        $content = (string)ob_get_clean();
        if (!$withLayout) return $content;
        extract($data, EXTR_SKIP);
        ob_start();
        require BASE_PATH . '/app/Views/layout.php';
        return (string)ob_get_clean();
    }

    public static function partial(string $template, array $data = []): string
    {
        $file = BASE_PATH . '/app/Views/' . $template . '.php';
        if (!is_file($file)) return '';
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string)ob_get_clean();
    }
}
