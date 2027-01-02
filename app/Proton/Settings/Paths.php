<?php

declare(strict_types=1);

namespace App\Proton\Settings;

final class Paths
{
    public function __construct(
        public string $dist = 'dist',
        public string $assets = 'src/assets',
        public string $data = 'src/data',
        public string $layouts = 'src/layouts',
        public string $macros = 'src/macros',
        public string $pages = 'src/pages',
        public string $partials = 'src/partials',
        public string $watch = 'src',
    ) {
    }

    /**
     * @param array<string, string> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            dist: (string)($data['dist'] ?? 'dist'),
            assets: (string)($data['assets'] ?? 'src/assets'),
            data: (string)($data['data'] ?? 'src/data'),
            layouts: (string)($data['layouts'] ?? 'src/layouts'),
            macros: (string)($data['macros'] ?? 'src/macros'),
            pages: (string)($data['pages'] ?? 'src/pages'),
            partials: (string)($data['partials'] ?? 'src/partials'),
            watch: (string)($data['watch'] ?? 'src'),
        );
    }
}
