<?php

use App\Proton\Config;
use App\Proton\Data;
use App\Proton\LiveReload;
use App\Proton\Page;
use App\Proton\PageWriter;
use Tests\Helpers\TestFixtures;
use Twig\Environment;
use Twig\Extra\Markdown\MarkdownExtension;
use Twig\Extra\Markdown\MarkdownRuntime;
use Twig\Extra\Markdown\MichelfMarkdown;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\RuntimeLoaderInterface;

uses(TestFixtures::class);

beforeEach(function (): void {
    $this->setUpTempProject();
    $this->createDataFile('data.yml', ['title' => 'Test Site']);
});

afterEach(function (): void {
    $this->tearDownTempProject();
});

function createTwig(Config $config, Page $page): Environment
{
    $paths = $config->settings->paths;

    $templateLoader = new FilesystemLoader([
        $paths->partials,
        $paths->macros,
    ]);
    $templateLoader->addPath($paths->pages, 'pages');
    $templateLoader->addPath($paths->layouts, 'layouts');

    $pageLoader  = new ArrayLoader(["@pages/{$page->name}" => $page->content]);
    $chainLoader = new ChainLoader([$pageLoader, $templateLoader]);

    $twig = new Environment($chainLoader, ['cache' => false]);
    $twig->addExtension(new MarkdownExtension());
    $twig->addRuntimeLoader(new class implements RuntimeLoaderInterface {
        public function load(string $class): ?object
        {
            if ($class === MarkdownRuntime::class) {
                return new MarkdownRuntime(
                    new MichelfMarkdown()
                );
            }

            return null;
        }
    });

    return $twig;
}

test('savePage creates output file', function (): void {
    $this->createPage('index.html', '<h1>Hello</h1>', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('index.html', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    // autoindex is on by default, but index pages don't get double-indexed
    expect(file_exists($this->tempDir . '/dist/index.html'))->toBeTrue();
});

test('autoindex creates subdirectory for non-index pages', function (): void {
    $this->createPage('about.html', '<h1>About</h1>', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('about.html', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    expect(file_exists($this->tempDir . '/dist/about/index.html'))->toBeTrue();
});

test('autoindex disabled writes flat files', function (): void {
    $this->createConfigFile(['autoindex' => false]);
    $this->createPage('about.html', '<h1>About</h1>', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('about.html', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    expect(file_exists($this->tempDir . '/dist/about.html'))->toBeTrue();
});

test('markdown extension maps to default ext', function (): void {
    $this->createPage('post.md', '# Hello', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('post.md', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    // md → html (defaultExt), with autoindex: post/index.html
    expect(file_exists($this->tempDir . '/dist/post/index.html'))->toBeTrue();
});

test('twig extension maps to default ext', function (): void {
    $this->createPage('page.twig', '<p>Twig page</p>', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('page.twig', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    expect(file_exists($this->tempDir . '/dist/page/index.html'))->toBeTrue();
});

test('custom output name from page data', function (): void {
    $this->createPage('feed.html', '<rss></rss>', ['layout' => 'none', 'output' => 'feed.xml']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('feed.html', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    expect(file_exists($this->tempDir . '/dist/feed.xml'))->toBeTrue();
});

test('nested page preserves directory', function (): void {
    $this->createPage('blog/post.html', '<p>Post</p>', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('blog/post.html', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    expect(file_exists($this->tempDir . '/dist/blog/post/index.html'))->toBeTrue();
});

test('pretty output indents html', function (): void {
    $this->createPage('index.html', '<html><body><div><p>Hello</p></div></body></html>', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('index.html', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    // Pretty output should contain indentation
    expect($output)->toContain("\n");
});

test('minified output removes whitespace', function (): void {
    $this->createConfigFile(['minify' => true, 'pretty' => false]);
    $this->createDataFile('data.yml', ['title' => 'Test Site']);
    $this->createPage('index.html', "<html>\n<body>\n  <div>\n    <p>Hello</p>\n  </div>\n</body>\n</html>", ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('index.html', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    // Minified output should not have leading indentation
    expect($output)->not->toContain('  <div>');
});

test('pretty output preserves newlines inside pre blocks', function (): void {
    $preContent = "<html><body><pre><code>line1\nline2\nline3</code></pre></body></html>";
    $this->createPage('index.html', $preContent, ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('index.html', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    expect($output)->toContain("line1\nline2\nline3");
});

test('non-pretty non-minified output passes through unchanged', function (): void {
    $this->createConfigFile(['minify' => false, 'pretty' => false]);
    $this->createDataFile('data.yml', ['title' => 'Test Site']);
    $this->createPage('index.html', '<p>Hello</p>', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('index.html', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    expect($output)->toBe('<p>Hello</p>');
});

test('custom extension is preserved in output path', function (): void {
    $this->createConfigFile(['autoindex' => false]);
    $this->createDataFile('data.yml', ['title' => 'Test Site']);
    $this->createPage('robots.txt', 'User-agent: *', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('robots.txt', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    expect(file_exists($this->tempDir . '/dist/robots.txt'))->toBeTrue();
});

test('pug extension maps to default ext', function (): void {
    $this->createPage('page.pug', '<p>Pug page</p>', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('page.pug', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    expect(file_exists($this->tempDir . '/dist/page/index.html'))->toBeTrue();
});

test('deeply nested page preserves full directory path', function (): void {
    $this->createPage('docs/api/v2/endpoints.html', '<p>Endpoints</p>', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('docs/api/v2/endpoints.html', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    expect(file_exists($this->tempDir . '/dist/docs/api/v2/endpoints/index.html'))->toBeTrue();
});

test('index page is not double-indexed with autoindex', function (): void {
    $this->createPage('blog/index.html', '<h1>Blog</h1>', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('blog/index.html', $config, $data);
    $twig   = createTwig($config, $page);

    $writer = new PageWriter($page, $twig, $config);
    $writer->savePage();

    expect(file_exists($this->tempDir . '/dist/blog/index.html'))->toBeTrue();
    // Should NOT create blog/index/index.html
    expect(file_exists($this->tempDir . '/dist/blog/index/index.html'))->toBeFalse();
});

// --- pages that are not HTML (robots.txt, feeds, JSON) ---

test('a non-HTML page is not wrapped in an index folder', function (): void {
    $this->createPage('robots.txt', 'User-agent: *', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('robots.txt', $config, $data);

    $writer = new PageWriter($page, createTwig($config, $page), $config);
    $writer->savePage();

    expect(file_exists($this->tempDir . '/dist/robots.txt'))->toBeTrue();
    expect(file_exists($this->tempDir . '/dist/robots/index.txt'))->toBeFalse();
});

test('a non-HTML page is written as rendered, without HTML indenting', function (): void {
    $robots = "User-agent: *\nDisallow: /admin\n\nSitemap: https://example.com/sitemap.xml\n";
    $this->createPage('robots.txt', $robots, ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('robots.txt', $config, $data);

    $writer = new PageWriter($page, createTwig($config, $page), $config);
    $writer->savePage();

    expect(file_get_contents($this->tempDir . '/dist/robots.txt'))->toBe($robots);
});

test('a non-HTML page is not minified', function (): void {
    $this->createConfigFile(['minify' => true]);
    $feed = '<rss version="2.0"><channel><link>https://example.com</link><description><![CDATA[<p>hi</p>]]></description></channel></rss>';
    $this->createPage('feed.xml', $feed, ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('feed.xml', $config, $data);

    $writer = new PageWriter($page, createTwig($config, $page), $config);
    $writer->savePage();

    expect(file_get_contents($this->tempDir . '/dist/feed.xml'))->toBe($feed);
});

test('a page with a non-HTML output name is written as rendered', function (): void {
    $feed = "<rss>\n<channel>\n<title>A  B</title>\n</channel>\n</rss>";
    $this->createPage('feed.html', $feed, ['layout' => 'none', 'output' => 'feed.xml']);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('feed.html', $config, $data);

    $writer = new PageWriter($page, createTwig($config, $page), $config);
    $writer->savePage();

    expect(file_get_contents($this->tempDir . '/dist/feed.xml'))->toBe($feed);
});

test('HTML and PHP pages still get an index folder', function (): void {
    $this->createPage('about.html', '<p>About</p>', ['layout' => 'none']);
    $this->createPage('contact.php', '<p>Contact</p>', ['layout' => 'none']);

    $config = new Config();
    $data   = new Data($config);
    foreach (['about.html', 'contact.php'] as $name) {
        $page   = new Page($name, $config, $data);
        $writer = new PageWriter($page, createTwig($config, $page), $config);
        $writer->savePage();
    }

    expect(file_exists($this->tempDir . '/dist/about/index.html'))->toBeTrue();
    expect(file_exists($this->tempDir . '/dist/contact/index.php'))->toBeTrue();
});

// --- pretty output and HTML comments ---
// The indenter does not know what a comment is: it read the tags inside one as
// real tags. A script tag in a comment lost its attributes and its code.

function prettyPage(object $test, string $content): string
{
    return (function () use ($content): string {
        $this->createPage('index.html', $content, ['layout' => 'none']);

        $config = new Config();
        $page   = new Page('index.html', $config, new Data($config));
        $writer = new PageWriter($page, createTwig($config, $page), $config);
        $writer->savePage();

        return (string)file_get_contents($this->tempDir . '/dist/index.html');
    })->call($test);
}

test('pretty output keeps a script tag that is inside a comment', function (): void {
    $comment = '<!-- <script type="module" src="/js/toc.js"></script> -->';
    $output  = prettyPage($this, "<html><head>$comment<title>T</title></head><body><p>Hi</p></body></html>");

    expect($output)->toContain($comment);
});

test('pretty output keeps a real script and a commented script apart', function (): void {
    $output = prettyPage($this, '<html><head><script src="/a.js"></script><!-- <script src="/b.js"></script> --><script>run(1);</script></head><body></body></html>');

    expect($output)->toContain('<script src="/a.js"></script>');
    expect($output)->toContain('<!-- <script src="/b.js"></script> -->');
    expect($output)->toContain('<script>run(1);</script>');
});

test('a comment with tags in it does not change the indentation after it', function (): void {
    $plain  = prettyPage($this, '<html><body><!-- note --><main><p>Hi</p></main></body></html>');
    $tagged = prettyPage($this, '<html><body><!-- <div><p>old</p></div> --><main><p>Hi</p></main></body></html>');

    expect($tagged)->toBe(str_replace('<!-- note -->', '<!-- <div><p>old</p></div> -->', $plain));
});

test('pretty output keeps a comment of several lines as written', function (): void {
    $comment = "<!--\n  To do:\n    <ul> is wrong here\n-->";
    $output  = prettyPage($this, "<html><body>$comment<p>Hi</p></body></html>");

    expect($output)->toContain($comment);
});

test('pretty output keeps a conditional comment', function (): void {
    $comment = '<!--[if lt IE 9]><script src="/old.js"></script><![endif]-->';
    $output  = prettyPage($this, "<html><head>$comment</head><body><p>Hi</p></body></html>");

    expect($output)->toContain($comment);
});

test('pretty output does not take comment marks inside a script for a comment', function (): void {
    $script = '<script>var a = "<!-- x -->"; if (a > 1) { run(); }</script>';
    $output = prettyPage($this, "<html><body>$script<p>Hi</p></body></html>");

    expect($output)->toContain($script);
    expect($output)->toContain('<p>Hi</p>');
});

test('pretty output keeps a comment inside a pre block and a pre block inside a comment', function (): void {
    $pre     = "<pre>one\n<!-- two -->\nthree</pre>";
    $comment = "<!-- <pre>a\nb</pre> -->";
    $output  = prettyPage($this, "<html><body>$pre$comment<p>Hi</p></body></html>");

    expect($output)->toContain($pre);
    expect($output)->toContain($comment);
});

// --- live reload script in the built page (externalServer) ---

function writtenPage(object $test, string $name, string $content, bool $liveReload, array $settings = []): string
{
    return (function () use ($name, $content, $liveReload, $settings): string {
        if ($settings !== []) {
            $this->createConfigFile($settings);
        }
        $this->createPage($name, $content, ['layout' => 'none']);

        $config = new Config();
        if ($liveReload) {
            $config->writeLiveReloadIntoPages();
        }
        $page   = new Page($name, $config, new Data($config));
        $writer = new PageWriter($page, createTwig($config, $page), $config);
        $writer->savePage();

        $files = glob($this->tempDir . '/dist/{*,*/*}', GLOB_BRACE) ?: [];
        $files = array_values(array_filter($files, is_file(...)));

        return (string)file_get_contents($files[0]);
    })->call($test);
}

test('a page has no live reload script by default', function (): void {
    $output = writtenPage($this, 'index.html', '<html><body><p>Hi</p></body></html>', false);

    expect($output)->not->toContain('__reload');
});

test('a page gets the live reload script when watch asks for it', function (): void {
    $output = writtenPage($this, 'index.html', '<html><body><p>Hi</p></body></html>', true);

    expect($output)->toContain('<script ' . LiveReload::MARKER . '>');
    expect($output)->toContain('localhost:8000');
    expect($output)->toMatch('#</script>\s*</body>#');
});

test('a minified page gets the live reload script', function (): void {
    $output = writtenPage($this, 'index.html', '<html><body><p>Hi</p></body></html>', true, ['minify' => true, 'pretty' => false]);

    expect($output)->toContain(LiveReload::MARKER);
    expect($output)->toContain('localhost:8000');
});

test('a page that is not HTML never gets the live reload script', function (): void {
    $output = writtenPage($this, 'robots.txt', "User-agent: *\nAllow: /\n", true);

    expect($output)->toBe("User-agent: *\nAllow: /\n");
});

test('a page with a number as its output name is written under that name', function (): void {
    $this->createLayout('default.html', '<html><body>{% block content %}{% endblock %}</body></html>');
    $this->createPage('year.html', '<p>Year</p>', ['output' => 2024]);

    $config = new Config();
    $data   = new Data($config);
    $page   = new Page('year.html', $config, $data);
    new PageWriter($page, createTwig($config, $page), $config)->savePage();

    expect(file_exists($this->tempDir . '/dist/2024'))->toBeTrue();
});
