<?php

declare(strict_types=1);

namespace App\Proton;

use App\Proton\Settings\Paths;
use Twig\Environment;
use Twig\Extension\DebugExtension;
use Twig\Extra\Markdown\MarkdownExtension;
use Twig\Extra\Markdown\MarkdownRuntime;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\RuntimeLoader\RuntimeLoaderInterface;
use Twig\TwigFilter;
use Twig\TwigFunction;

class PageManager
{
    public const CACHEDIR = '.proton-cache';
    protected TemplateLoader $templateLoader;
    protected Paths $paths;

    public function __construct(
        protected Config $config,
        protected Data $data,
        protected FilesystemManager $fsManager,
        protected MarkdownConverter $markdownConverter = new MarkdownConverter(),
    ) {
        $this->paths          = $this->config->settings->paths;
        $this->templateLoader = $this->initTemplateLoader();
    }

    public function compilePages(): int
    {
        $pages = $this->fsManager->getAllFiles($this->paths->pages);

        if ($this->data->env['environment'] !== 'development') {
            $pages = $this->filterDrafts($pages);
        }

        $this->data->setPages(PageCollection::collect($pages, $this->config));
        foreach ($pages as $pageName) {
            $this->markdownConverter->resetToc();
            $page   = new Page($pageName, $this->config, $this->data);
            $loader = $this->createPageLoader($pageName, $page->content);
            if ($page->isBatch()) {
                $bathWriter = new PageBatchWriter($page, $loader, $this->config);
                $bathWriter->processBatch();
            } else {
                $pageWriter = new PageWriter($page, $loader, $this->config);
                $pageWriter->savePage();
            }
        }

        return count($pages);
    }

    private function createPageLoader(string $pageName, string $content): Environment
    {
        // Create the Twig Chain Loader
        $loader = new ArrayLoader(["@pages/$pageName" => $content]);
        $loader = new ChainLoader([$loader, $this->templateLoader]);
        $debug  = $this->config->settings->debug;
        $twig   = new Environment($loader, [
            'cache' => self::CACHEDIR,
            'debug' => $debug,
        ]);
        if ($debug) {
            $twig->addExtension(new DebugExtension());
        }
        // Markdown Support
        $twig->addExtension(new MarkdownExtension());
        $converter = $this->markdownConverter;
        $twig->addRuntimeLoader(new readonly class($converter) implements RuntimeLoaderInterface {
            public function __construct(private MarkdownConverter $converter)
            {
            }

            #[\Override]
            public function load(string $class): ?object
            {
                if ($class === MarkdownRuntime::class) {
                    return new MarkdownRuntime($this->converter);
                }

                return null;
            }
        });

        // TOC function — returns headings extracted during markdown rendering
        $twig->addFunction(new TwigFunction('toc', fn (): array => $converter->getToc()));

        // File hashing functions for cache busting and SRI
        $hasher   = new FileHasher($this->paths->dist);
        $htmlSafe = ['is_safe' => ['html']];
        $twig->addFunction(new TwigFunction('file_hash', fn (string $path): string => $hasher->hash($path)));
        $twig->addFunction(new TwigFunction('file_integrity', fn (string $path, string $algo = 'sha384'): string => $hasher->integrity($path, $algo)));
        $twig->addFunction(new TwigFunction('stylesheet', fn (string $url, bool $integrity = false): string => $hasher->stylesheet($url, $integrity), $htmlSafe));
        $twig->addFunction(new TwigFunction('stylesheetAsync', fn (string $url, bool $integrity = false): string => $hasher->stylesheetAsync($url, $integrity), $htmlSafe));
        $twig->addFunction(new TwigFunction('script', fn (string $url, bool $integrity = false): string => $hasher->script($url, $integrity), $htmlSafe));

        // ksort the twig variables
        $filter = new TwigFilter('ksort', function ($array): array {
            ksort($array);

            return $array;
        });
        $twig->addFilter($filter);

        // krsort the twig variables
        $filter = new TwigFilter('krsort', function ($array): array {
            krsort($array);

            return $array;
        });
        $twig->addFilter($filter);

        // count the twig variables
        $filter = new TwigFilter('count', fn ($array): int => count($array));
        $twig->addFilter($filter);

        return $twig;
    }

    private function initTemplateLoader(): TemplateLoader
    {
        $paths = array_filter(
            [$this->paths->partials, $this->paths->macros],
            is_dir(...),
        );
        $loader = new TemplateLoader($paths);
        $loader->addPath($this->paths->pages, 'pages');
        $loader->addPath($this->paths->layouts, 'layouts');

        return $loader;
    }

    /**
     * @param string[] $pages
     *
     * @return string[]
     */
    private function filterDrafts(array $pages): array
    {
        $pagesDir = $this->paths->pages;

        return array_values(array_filter($pages, function (string $pageName) use ($pagesDir): bool {
            $path = $pagesDir . DIRECTORY_SEPARATOR . $pageName;
            $raw  = file_get_contents($path);
            if ($raw !== false) {
                $data = FrontMatterParser::parseDataOnly($raw);
                if (($data['draft'] ?? false) === true) {
                    return false;
                }
            }

            return true;
        }));
    }

    public function refreshData(): void
    {
        $this->data->refresh();
    }
}
