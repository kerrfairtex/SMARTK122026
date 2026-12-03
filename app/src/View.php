<?php

declare(strict_types=1);

namespace SmartCampus\App;

use RuntimeException;

final class View
{
    private const DIR = __DIR__ . '/../views/';

    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Render views/<template>.php with $vars as local variables.
     *
     * @param array<string,mixed> $vars
     */
    public static function render(string $template, array $vars = []): string
    {
        if (!preg_match('/^[a-z-]+$/', $template)) {
            throw new RuntimeException('Invalid template name.');
        }

        extract($vars, EXTR_SKIP);
        ob_start();
        require self::DIR . $template . '.php';

        return (string) ob_get_clean();
    }
}
