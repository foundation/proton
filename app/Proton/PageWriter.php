<?php

declare(strict_types=1);

namespace App\Proton;

use Gajus\Dindent\Indenter;
use Twig\Environment;
use WyriHaximus\HtmlCompress\Factory;

// ---------------------------------------------------------------------------------
// Proton Distributor
// ---------------------------------------------------------------------------------
class PageWriter
{
    /** @var array<int, string|null> Extensions that map to the configured defaultExt */
    public const TEMPLATE_EXTENSIONS = ['md', 'pug', 'twig', null];

    /**
     * What the indenter must not change. Matched in one pass, so that whichever
     * starts first wins: a comment mark inside a script belongs to the script,
     * and a script or <pre> inside a comment belongs to the comment.
     */
    private const string KEEP_AS_WRITTEN = '/<!--.*?-->|<pre\b[^>]*>.*?<\/pre>|<script\b[^>]*>.*?<\/script>/si';

    protected string $output;
    protected string $path;

    public function __construct(protected Page $page, protected Environment $twig, protected Config $config)
    {
        $this->output = $this->render($this->page->data);
        $this->path   = $this->buildPagePath();
        $this->formatOutput();
        $this->addLiveReload();
    }

    public function savePage(): void
    {
        $dest    = $this->config->settings->paths->dist . DIRECTORY_SEPARATOR . $this->path;
        $destDir = dirname($dest);
        if (!file_exists($destDir) && !mkdir($destDir, 0777, true)) {
            throw new Exceptions\FilesystemException("Failed to create directory: $destDir");
        }
        $result = file_put_contents($dest, $this->output);
        if ($result === false) {
            throw new Exceptions\FilesystemException("Failed to write page: $dest");
        }
    }

    /**
     * Minify or indent the output. Only HTML is formatted: the HTML tools
     * would damage a page such as robots.txt, an XML feed or a JSON file.
     */
    protected function formatOutput(): void
    {
        if (!Page::isHtmlExtension(pathinfo($this->path, PATHINFO_EXTENSION))) {
            return;
        }

        if ($this->config->settings->minify) {
            $parser       = Factory::constructSmallest();
            $this->output = $parser->compress($this->output);
        } elseif ($this->config->settings->pretty) {
            $this->output = $this->indentHtml($this->output);
        }
    }

    /**
     * Write the live reload script into an HTML page when `proton watch` asked
     * for it (the `externalServer` setting). It goes in after the page is
     * minified or indented, so that neither can change it.
     */
    protected function addLiveReload(): void
    {
        $endpoint = $this->config->liveReloadEndpoint;
        if ($endpoint === null || !Page::isHtmlExtension(pathinfo($this->path, PATHINFO_EXTENSION))) {
            return;
        }

        $this->output = LiveReload::addTo($this->output, $endpoint);
    }

    /**
     * Indent HTML. The indenter reads every `<` as the start of a tag and joins
     * lines, so comments and <pre> blocks are taken out first and put back as
     * they were written. Without that, a tag inside a comment is indented as a
     * real tag, and a script tag inside a comment loses its attributes and code.
     */
    private function indentHtml(string $html): string
    {
        $kept = [];
        $html = preg_replace_callback(self::KEEP_AS_WRITTEN, function (array $match) use (&$kept): string {
            // The indenter keeps a script as written by itself
            if (stripos($match[0], '<script') === 0) {
                return $match[0];
            }

            $placeholder        = '<!--PROTON_KEEP_' . count($kept) . '-->';
            $kept[$placeholder] = $match[0];

            return $placeholder;
        }, $html) ?? $html;

        $indenter = new Indenter();
        // Set headers to inline style for nicer pretty output
        $inline = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];
        foreach ($inline as $tag) {
            $indenter->setElementType($tag, Indenter::ELEMENT_TYPE_INLINE); // @phpstan-ignore argument.type (library PHPDoc incorrectly types the constant)
        }

        return str_replace(array_keys($kept), array_values($kept), $indenter->indent($html));
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function render(array $data): string
    {
        // Render the page template
        return $this->twig->render('@pages/' . $this->page->name, $data);
    }

    protected function buildPagePath(): string
    {
        // If output name defined in page data, return that
        $name = $this->page->getPageData(Page::OUTPUTKEY);
        if ($name) {
            return Page::text($name, Page::OUTPUTKEY);
        }

        $filePath = [];

        // Directory
        if ($this->page->dirname) {
            $filePath[] = $this->page->dirname;
        }

        // Filename
        $filePath[] = $this->page->filename;

        // Auto Index
        if (Page::usesIndexFolder($this->page->filename, $this->page->ext, $this->config)) {
            $filePath[] = 'index';
        }

        // Extension
        $ext = $this->findExtension();

        return implode(DIRECTORY_SEPARATOR, $filePath) . ".$ext";
    }

    protected function findExtension(): string
    {
        return Page::outputExtension($this->page->ext, $this->config);
    }
}
