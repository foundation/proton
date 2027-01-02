<?php

declare(strict_types=1);

namespace App\Proton;

// ---------------------------------------------------------------------------------
// Proton Page
// ---------------------------------------------------------------------------------
class Page
{
    public const NOLAYOUT  = 'none';
    public const LAYOUTKEY = 'layout';
    public const BATCHKEY  = 'batch';
    public const OUTPUTKEY = 'output';

    /**
     * A page's own block tags, in every form Twig accepts: `{% block name %}`,
     * `{%- block name -%}`, `{%block name%}`, `{% endblock %}`, `{% endblock name %}`.
     * The short form `{% block title 'text' %}` has no content to wrap and is not matched.
     */
    private const string BLOCK_OPEN  = '/\{%[-~]?\s*block\s+(\w+)\s*[-~]?%\}/';
    private const string BLOCK_CLOSE = '/\{%[-~]?\s*endblock(?:\s+\w+)?\s*[-~]?%\}/';

    /** Output extensions that are web pages. Only these get autoindex folders and HTML formatting. */
    public const HTML_EXTENSIONS = ['html', 'htm', 'php'];

    /** @var array<string, mixed> */
    public array $data;
    public string $content;
    public string $filename;
    public ?string $ext;
    public ?string $dirname;

    public function __construct(public string $name, protected Config $config, Data $data)
    {
        $info           = pathinfo($this->name);
        $this->filename = $info['filename'];
        $this->ext      = $info['extension'] ?? null;
        $this->dirname  = !isset($info['dirname']) || '.' === $info['dirname'] ? null : $info['dirname'];

        // Setup $data + $content
        $this->processPage($data);
        // Inject computed page metadata (frontmatter values take precedence)
        $this->injectPageMetadata();
        // Apply Layout macros
        $this->applyLayout();
        $this->formatMarkdown();
        $this->formatRaw();
    }

    public function isBatch(): bool
    {
        return array_key_exists(self::BATCHKEY, $this->data['page']);
    }

    public function getPageData(string $key): mixed
    {
        if (array_key_exists($key, $this->data['page'])) {
            return $this->data['page'][$key];
        }

        return null;
    }

    public function getProtonData(string $key): mixed
    {
        if (array_key_exists($key, $this->data['proton'])) {
            return $this->data['proton'][$key];
        }

        return null;
    }

    public function getData(string $key): mixed
    {
        if (array_key_exists($key, $this->data['data'])) {
            return $this->data['data'][$key];
        }

        return null;
    }

    public function dumpData(): void
    {
        print_r($this->data);
    }

    private function processPage(Data $data): void
    {
        $path = $this->config->settings->paths->pages . DIRECTORY_SEPARATOR . $this->name;
        if (!file_exists($path)) {
            throw new Exceptions\BuildException("Error reading in page: $path");
        }
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new Exceptions\BuildException("Error reading in page: $path");
        }

        $result   = FrontMatterParser::parseWithContent($raw);
        $pageData = $result['data'];
        $content  = $result['content'];

        $this->data    = $data->generatePageData($pageData);
        $this->content = $content ?: 'No Content Found';
    }

    /**
     * The extension a page is written with. Template extensions (md, pug, twig)
     * and pages without an extension become the configured default.
     */
    public static function outputExtension(?string $ext, Config $config): string
    {
        if (in_array($ext, PageWriter::TEMPLATE_EXTENSIONS, true)) {
            return $config->settings->defaultExt;
        }

        return $ext ?? $config->settings->defaultExt;
    }

    public static function isHtmlExtension(string $ext): bool
    {
        return in_array(strtolower($ext), self::HTML_EXTENSIONS, true);
    }

    /**
     * Whether a page is written to its own folder as an index file, for a clean
     * URL. A page such as robots.txt or feed.xml keeps its file name.
     */
    public static function usesIndexFolder(string $filename, ?string $ext, Config $config): bool
    {
        return $config->settings->autoindex
            && $filename !== 'index'
            && self::isHtmlExtension(self::outputExtension($ext, $config));
    }

    /**
     * @param array<string, mixed> $pageData
     */
    public static function buildUrl(
        string $filename,
        ?string $dirname,
        ?string $ext,
        array $pageData,
        Config $config,
    ): string {
        // If output name defined in page data, use that
        if (isset($pageData[self::OUTPUTKEY])) {
            return '/' . ltrim(self::text($pageData[self::OUTPUTKEY], self::OUTPUTKEY), '/');
        }

        $parts = [];
        if ($dirname) {
            $parts[] = $dirname;
        }

        $outputExt = self::outputExtension($ext, $config);

        if (self::usesIndexFolder($filename, $ext, $config)) {
            // autoindex: /dir/page/ (clean URL)
            $parts[] = $filename;

            return '/' . implode('/', $parts) . '/';
        }

        // For index pages, provide clean URL: /dir/ instead of /dir/index.html
        if ($filename === 'index' && self::isHtmlExtension($outputExt)) {
            return '/' . ($dirname ? $dirname . '/' : '');
        }

        // Non-autoindex pages and pages that are not HTML
        $parts[] = $filename;

        return '/' . implode('/', $parts) . '.' . $outputExt;
    }

    /**
     * @param array<string, mixed> $pageData
     */
    public static function buildOutputPath(
        string $filename,
        ?string $dirname,
        ?string $ext,
        array $pageData,
        Config $config,
    ): string {
        if (isset($pageData[self::OUTPUTKEY])) {
            return self::text($pageData[self::OUTPUTKEY], self::OUTPUTKEY);
        }

        $parts = [];
        if ($dirname) {
            $parts[] = $dirname;
        }
        $parts[] = $filename;

        if (self::usesIndexFolder($filename, $ext, $config)) {
            $parts[] = 'index';
        }

        return implode('/', $parts) . '.' . self::outputExtension($ext, $config);
    }

    /**
     * @param array<string, mixed> $pageData
     *
     * @return array<string, mixed>
     */
    public static function computeMetadata(
        string $name,
        string $filename,
        ?string $dirname,
        ?string $ext,
        array $pageData,
        Config $config,
    ): array {
        $url        = $pageData['url'] ?? self::buildUrl($filename, $dirname, $ext, $pageData, $config);
        $domain     = rtrim($config->settings->domain, '/');
        $isIndex    = $filename === 'index';
        $depth      = $dirname ? substr_count($dirname, '/') + 1 : 0;

        return [
            'url'        => $url,
            'canonical'  => $domain . $url,
            'title'      => $pageData['title'] ?? ucfirst(str_replace('-', ' ', $filename)),
            'filename'   => $filename,
            'dirname'    => $dirname,
            'ext'        => $ext,
            'path'       => $name,
            'outputPath' => self::buildOutputPath($filename, $dirname, $ext, $pageData, $config),
            'depth'      => $depth,
            'isIndex'    => $isIndex,
            'parent'     => $dirname ? '/' . $dirname . '/' : '/',
            'slug'       => strtolower((string)preg_replace('/[^a-z0-9]+/i', '-', $filename)),
        ];
    }

    private function injectPageMetadata(): void
    {
        $page = &$this->data['page'];

        $computed = self::computeMetadata(
            $this->name,
            $this->filename,
            $this->dirname,
            $this->ext,
            $page,
            $this->config,
        );

        // Frontmatter values take precedence over computed values
        foreach ($computed as $key => $value) {
            if (!isset($page[$key])) {
                $page[$key] = $value;
            }
        }

        // These are always set from source, not overridable
        $page['filename'] = $this->filename;
        $page['dirname']  = $this->dirname;
        $page['ext']      = $this->ext;
        $page['path']     = $this->name;
    }

    private function applyLayout(): void
    {
        // Local page Data vs Layout Rules vs Default
        $layout = $this->getPageData(self::LAYOUTKEY) ??
                  $this->findLayoutRule() ??
                  $this->config->settings->layouts->default;

        // Setup page layout unless set to none
        if (self::NOLAYOUT !== $layout) {
            // Content Block Wrapper
            $this->addContentBlockWrapper();
            $this->addContentLayout(self::text($layout, self::LAYOUTKEY));
        }
    }

    /**
     * A value from front matter or proton.yml as text. YAML reads `output: 2024`
     * as a number, and a name is always text.
     */
    public static function text(mixed $value, string $key): string
    {
        if (!is_scalar($value)) {
            throw new Exceptions\BuildException("The `$key` value of a page must be text.");
        }

        return (string)$value;
    }

    private function addContentLayout(string $layout): void
    {
        $this->content = "{% extends \"@layouts/$layout\" %}" . $this->content;
    }

    private function addContentBlockWrapper(): void
    {
        // All of a raw markdown page is text. formatMarkdown() gives it its block.
        if ($this->isRawMarkdown()) {
            return;
        }

        // Assign default content block if none defined in page template. Look for
        // a real block tag: the word "endblock" in the text of a page is not one.
        if (preg_match(self::BLOCK_OPEN, $this->content) !== 1) {
            $this->content = '{% block content %}' . $this->content . '{% endblock %}';
        }
    }

    private function isRawMarkdown(): bool
    {
        return 'md' === $this->ext && $this->getPageData('raw') === true;
    }

    private function findLayoutRule(): ?string
    {
        foreach ($this->config->settings->layouts->rules as $ruleMatch => $ruleLayout) {
            if (str_starts_with($this->name, $ruleMatch)) {
                return $ruleLayout;
            }
        }

        return null;
    }

    private function formatMarkdown(): void
    {
        if ('md' === $this->ext) {
            if ($this->isRawMarkdown()) {
                // In raw mode, the entire content is treated as literal markdown,
                // block tags included: a page may show them as an example.
                // Extract the {% extends %} tag (added by applyLayout) before
                // wrapping the content in verbatim + markdown.
                $extends = '';
                if (preg_match('/^(\{\%\s+extends\s+[^%]+\%\})/', $this->content, $m)) {
                    $extends       = $m[1];
                    $this->content = substr($this->content, strlen($m[0]));
                }
                $this->content = $extends
                    . '{% block content %}{% apply markdown_to_html %}{% verbatim %}'
                    . $this->content
                    . '{% endverbatim %}{% endapply %}{% endblock %}';
            } else {
                // Start markdown filter after all start blocks. $0 keeps each tag as written.
                $this->content = preg_replace(self::BLOCK_OPEN, '$0{% apply markdown_to_html %}', $this->content) ?? $this->content;
                // End markdown filter before all endblocks
                $this->content = preg_replace(self::BLOCK_CLOSE, '{% endapply %}$0', $this->content) ?? $this->content;
            }
        }
    }

    private function formatRaw(): void
    {
        // For non-markdown files, wrap block content in verbatim when raw: true
        if ('md' !== $this->ext && $this->getPageData('raw') === true) {
            $this->content = preg_replace(self::BLOCK_OPEN, '$0{% verbatim %}', $this->content) ?? $this->content;
            $this->content = preg_replace(self::BLOCK_CLOSE, '{% endverbatim %}$0', $this->content) ?? $this->content;
        }
    }
}
