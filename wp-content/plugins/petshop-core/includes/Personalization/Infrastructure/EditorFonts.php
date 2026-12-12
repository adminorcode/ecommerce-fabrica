<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\Infrastructure;

defined('ABSPATH') || exit;

/** Fonts bundled locally; no user-provided CSS or external font dependency. */
final class EditorFonts
{
    /** @return list<string> */
    public static function names(): array
    {
        return ['Nunito Sans', 'Kalam'];
    }
}
