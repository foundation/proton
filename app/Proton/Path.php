<?php

declare(strict_types=1);

namespace App\Proton;

// ---------------------------------------------------------------------------------
// Proton Path — one form for every path that Proton compares or prints
// ---------------------------------------------------------------------------------
final class Path
{
    /**
     * A path with forward slashes only, as proton.yml, URLs and Twig write
     * them. On Windows the names below a folder come back with backslashes.
     * Where the separator is a forward slash already, a backslash is part of
     * a name and stays.
     */
    public static function forwardSlashes(string $path, string $separator = DIRECTORY_SEPARATOR): string
    {
        return $separator === '/' ? $path : str_replace($separator, '/', $path);
    }
}
