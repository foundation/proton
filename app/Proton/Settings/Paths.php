<?php

declare(strict_types=1);

namespace App\Proton\Settings;

use App\Proton\Exceptions\ConfigException;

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
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            dist: self::folder($data, 'dist', 'dist'),
            assets: self::folder($data, 'assets', 'src/assets'),
            data: self::folder($data, 'data', 'src/data'),
            layouts: self::folder($data, 'layouts', 'src/layouts'),
            macros: self::folder($data, 'macros', 'src/macros'),
            pages: self::folder($data, 'pages', 'src/pages'),
            partials: self::folder($data, 'partials', 'src/partials'),
            watch: self::folder($data, 'watch', 'src'),
        );
    }

    /**
     * A folder as Proton compares it everywhere: with forward slashes. On
     * Windows a folder may be written as src\pages; PHP reads both forms.
     *
     * @param array<string, mixed> $data
     */
    private static function folder(array $data, string $key, string $default): string
    {
        $value = $data[$key] ?? $default;
        if (!is_scalar($value)) {
            throw new ConfigException("The `paths.$key` setting in proton.yml must be a folder name.");
        }

        return str_replace('\\', '/', (string)$value);
    }
}
