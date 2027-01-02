<?php

declare(strict_types=1);

namespace App\Proton;

// ---------------------------------------------------------------------------------
// Proton Sitemap
// ---------------------------------------------------------------------------------
class Sitemap
{
    public const SITEMAP = 'sitemap.xml';
    public const EXTS    = ['html', 'php'];

    /** How much of a file is read to look for a robots tag. A head is rarely this long. */
    private const int HEAD_BYTES = 262144;

    /** @var string[] The `sitemapExclude` patterns as regular expressions */
    private readonly array $exclude;

    public function __construct(protected Config $config, protected FilesystemManager $fsManager)
    {
        $this->exclude = array_map(self::patternToRegex(...), $this->config->settings->sitemapExclude);
    }

    public function write(): void
    {
        $dir = $this->config->settings->paths->dist;

        $assets = array_filter($this->fsManager->getAllFiles($dir), fn (string $file): bool => $this->isListed($dir, $file));

        $domain  = $this->config->settings->domain;
        $sitemap = new \samdark\sitemap\Sitemap($dir . DIRECTORY_SEPARATOR . self::SITEMAP);
        foreach ($assets as $asset) {
            $url     = $domain . '/' . preg_replace('#index\.(?:html?|php)$#', '', $asset);
            $path    = $dir . DIRECTORY_SEPARATOR . $asset;
            $lastmod = filemtime($path) ?: null;
            $sitemap->addItem($url, $lastmod);
        }
        $sitemap->write();
    }

    /**
     * Whether a file in the dist folder goes into the sitemap. Every .html and
     * .php file does, unless a `sitemapExclude` pattern matches its path or the
     * page itself says noindex.
     */
    private function isListed(string $dir, string $file): bool
    {
        if (!in_array(pathinfo($file, PATHINFO_EXTENSION), self::EXTS)) {
            return false;
        }

        $path = str_replace('\\', '/', $file);
        if (array_any($this->exclude, fn (string $regex): bool => preg_match($regex, $path) === 1)) {
            return false;
        }

        return !$this->isNoindex($dir . DIRECTORY_SEPARATOR . $file);
    }

    /**
     * Turn a `sitemapExclude` pattern into a regular expression for a path
     * relative to the dist folder, with `/` between folders.
     *
     * `*` matches within one folder name, `**` matches across folders, and `?`
     * matches one character. A pattern that matches a folder also matches all
     * that is in it, so `docs/examples` and `docs/examples/**` do the same.
     */
    private static function patternToRegex(string $pattern): string
    {
        $pattern = trim(str_replace('\\', '/', $pattern), '/');
        $length  = strlen($pattern);
        $regex   = '';

        for ($i = 0; $i < $length; $i++) {
            $char = $pattern[$i];
            $next = $pattern[$i + 1] ?? '';

            if ($char === '*' && $next === '*') {
                // `**/` also matches no folder at all: `**/draft.html` finds `draft.html`
                $withSlash = ($pattern[$i + 2] ?? '') === '/';
                $regex .= $withSlash ? '(?:.*/)?' : '.*';
                $i += $withSlash ? 2 : 1;
            } elseif ($char === '*') {
                $regex .= '[^/]*';
            } elseif ($char === '?') {
                $regex .= '[^/]';
            } else {
                $regex .= preg_quote($char, '#');
            }
        }

        return '#^' . $regex . '(?:/.*)?$#';
    }

    /**
     * Whether the head of a page has a robots meta tag that says noindex (or
     * none, which means noindex and nofollow). Such a page asks search engines
     * not to list it, so it does not belong in the sitemap.
     */
    private function isNoindex(string $path): bool
    {
        $html = @file_get_contents($path, false, null, 0, self::HEAD_BYTES);
        if ($html === false) {
            return false;
        }

        // The tag counts in the head only. A page may show one as an example in its body.
        $body = stripos($html, '<body');
        if ($body !== false) {
            $html = substr($html, 0, $body);
        }
        $html = preg_replace('/<!--.*?-->/s', '', $html) ?? $html;

        preg_match_all('/<meta\b[^>]*>/i', $html, $tags);
        foreach ($tags[0] as $tag) {
            if (strtolower(self::attribute($tag, 'name')) !== 'robots') {
                continue;
            }

            $rules = preg_split('/[\s,]+/', strtolower(self::attribute($tag, 'content')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (in_array('noindex', $rules, true) || in_array('none', $rules, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The value of an attribute in a tag, with or without quotes around it.
     */
    private static function attribute(string $tag, string $name): string
    {
        $pattern = '/\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i';
        if (preg_match($pattern, $tag, $match) !== 1) {
            return '';
        }

        return ($match[1] ?? '') . ($match[2] ?? '') . ($match[3] ?? '');
    }
}
