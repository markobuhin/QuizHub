<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    /** Prikaz views/<view>.php unutar views/layout.php (ili bez layouta ako je $layout = null). */
    public static function render(string $view, array $data = [], ?string $layout = 'layout'): void
    {
        extract($data, EXTR_SKIP);

        ob_start();
        require ROOT_PATH . '/views/' . $view . '.php';
        $content = ob_get_clean();

        if ($layout === null) {
            echo $content;
            return;
        }
        require ROOT_PATH . '/views/' . $layout . '.php';
    }

    /** Ponovno iskoristiv dio sučelja: views/partials/<name>.php */
    public static function partial(string $partial, array $vars = []): void
    {
        extract($vars, EXTR_SKIP);
        require ROOT_PATH . '/views/partials/' . $partial . '.php';
    }
}
