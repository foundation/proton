<?php

declare(strict_types=1);

namespace App\Proton\Settings;

final class Settings
{
    /**
     * @param string[] $sitemapExclude Patterns for files in the dist folder that the sitemap leaves out
     */
    public function __construct(
        public string $defaultExt = 'html',
        public string $domain = 'https://www.example.com',
        public bool $autoindex = true,
        public bool $debug = false,
        public bool $pretty = true,
        public bool $minify = false,
        public bool $sitemap = true,
        public array $sitemapExclude = [],
        public string $npmBuild = 'yarn build',
        public int $port = 8000,
        public bool $externalServer = false,
        public Layouts $layouts = new Layouts(),
        public Paths $paths = new Paths(),
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            defaultExt: (string)($data['defaultExt'] ?? 'html'),
            domain: (string)($data['domain'] ?? 'https://www.example.com'),
            autoindex: (bool)($data['autoindex'] ?? true),
            debug: (bool)($data['debug'] ?? false),
            pretty: (bool)($data['pretty'] ?? true),
            minify: (bool)($data['minify'] ?? false),
            sitemap: (bool)($data['sitemap'] ?? true),
            sitemapExclude: self::stringList($data['sitemapExclude'] ?? []),
            npmBuild: (string)($data['npmBuild'] ?? 'yarn build'),
            port: (int)($data['port'] ?? 8000),
            externalServer: (bool)($data['externalServer'] ?? false),
            layouts: Layouts::fromArray((array)($data['layouts'] ?? [])),
            paths: Paths::fromArray((array)($data['paths'] ?? [])),
        );
    }

    /**
     * A setting that is a list of strings. One string is a list of one.
     *
     * @return string[]
     */
    private static function stringList(mixed $value): array
    {
        $list = [];
        foreach ((array)$value as $item) {
            if (is_scalar($item) && (string)$item !== '') {
                $list[] = (string)$item;
            }
        }

        return $list;
    }
}
