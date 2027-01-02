<?php

declare(strict_types=1);

namespace App\Proton;

use Twig\Loader\FilesystemLoader;

// ---------------------------------------------------------------------------------
// Proton TemplateLoader — Filesystem loader whose cache key follows file content
// ---------------------------------------------------------------------------------
class TemplateLoader extends FilesystemLoader
{
    /**
     * Twig names the compiled class of a template after its cache key. The stock
     * key is only the file path, so a layout, partial or macro that changes while
     * `proton watch` is running keeps its already loaded class and the old output.
     * Adding a hash of the file content gives a changed file a new class.
     */
    #[\Override]
    public function getCacheKey(string $name): string
    {
        $key  = parent::getCacheKey($name);
        $path = $this->findTemplate($name, false);

        if ($path === null) {
            return $key;
        }

        $hash = hash_file('xxh128', $path);

        return $hash === false ? $key : "$key:$hash";
    }
}
