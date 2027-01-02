<?php

use App\Proton\Config;
use App\Proton\FilesystemManager;
use App\Proton\Sitemap;
use Tests\Helpers\TestFixtures;

uses(TestFixtures::class);

beforeEach(function (): void {
    $this->setUpTempProject();
});

afterEach(function (): void {
    $this->tearDownTempProject();
});

test('generates sitemap xml', function (): void {
    // Create some files in dist
    file_put_contents($this->tempDir . '/dist/index.html', '<html></html>');
    mkdir($this->tempDir . '/dist/about', 0777, true);
    file_put_contents($this->tempDir . '/dist/about/index.html', '<html></html>');

    $config  = new Config();
    $sitemap = new Sitemap($config, new FilesystemManager($config));
    $sitemap->write();

    expect(file_exists($this->tempDir . '/dist/sitemap.xml'))->toBeTrue();
    $content = file_get_contents($this->tempDir . '/dist/sitemap.xml');
    // index.html should be stripped to clean URLs
    expect($content)->not->toContain('index.html');
    expect($content)->toContain('example.com/');
    expect($content)->toContain('example.com/about/');
});

test('sitemap only includes html and php files', function (): void {
    file_put_contents($this->tempDir . '/dist/index.html', '<html></html>');
    file_put_contents($this->tempDir . '/dist/style.css', 'body{}');
    file_put_contents($this->tempDir . '/dist/app.js', 'var x;');
    mkdir($this->tempDir . '/dist/api', 0777, true);
    file_put_contents($this->tempDir . '/dist/api/data.php', '<?php');

    $config  = new Config();
    $sitemap = new Sitemap($config, new FilesystemManager($config));
    $sitemap->write();

    $content = file_get_contents($this->tempDir . '/dist/sitemap.xml');
    expect($content)->toContain('example.com/');
    expect($content)->toContain('api/data.php');
    expect($content)->not->toContain('style.css');
    expect($content)->not->toContain('app.js');
});

test('sitemap strips index.php from URLs', function (): void {
    mkdir($this->tempDir . '/dist/contact', 0777, true);
    file_put_contents($this->tempDir . '/dist/contact/index.php', '<?php');

    $config  = new Config();
    $sitemap = new Sitemap($config, new FilesystemManager($config));
    $sitemap->write();

    $content = file_get_contents($this->tempDir . '/dist/sitemap.xml');
    expect($content)->not->toContain('index.php');
    expect($content)->toContain('contact/');
});

test('sitemap uses configured domain', function (): void {
    $this->createConfigFile(['domain' => 'https://mysite.com']);
    file_put_contents($this->tempDir . '/dist/index.html', '<html></html>');

    $config  = new Config();
    $sitemap = new Sitemap($config, new FilesystemManager($config));
    $sitemap->write();

    $content = file_get_contents($this->tempDir . '/dist/sitemap.xml');
    expect($content)->toContain('https://mysite.com');
});

test('sitemap includes lastmod from dist file mtime', function (): void {
    file_put_contents($this->tempDir . '/dist/index.html', '<html></html>');
    // Set a known mtime in the past
    touch($this->tempDir . '/dist/index.html', mktime(0, 0, 0, 6, 15, 2025));

    $config  = new Config();
    $sitemap = new Sitemap($config, new FilesystemManager($config));
    $sitemap->write();

    $content = file_get_contents($this->tempDir . '/dist/sitemap.xml');
    expect($content)->toContain('<lastmod>');
    expect($content)->toContain('2025-06-15');
});

// --- leaving files out of the sitemap ---
// The sitemap lists every .html and .php file in dist. Example frames and
// fragments of HTML are files like any other, but they are not pages.

/**
 * Write the files into dist, build the sitemap, and return the paths it lists.
 *
 * @param array<string, string> $files    path in dist => content
 * @param array<string, mixed>  $settings
 *
 * @return string[] URL paths, sorted, without the domain
 */
function sitemapPaths(object $test, array $files, array $settings = []): array
{
    return (function () use ($files, $settings): array {
        if ($settings !== []) {
            $this->createConfigFile($settings);
        }
        foreach ($files as $path => $content) {
            $file = $this->tempDir . '/dist/' . $path;
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0777, true);
            }
            file_put_contents($file, $content);
        }

        $config = new Config();
        new Sitemap($config, new FilesystemManager($config))->write();

        preg_match_all('#<loc>https://www\.example\.com(/[^<]*)</loc>#', (string)file_get_contents($this->tempDir . '/dist/sitemap.xml'), $found);
        $paths = $found[1];
        sort($paths);

        return $paths;
    })->call($test);
}

const PAGE    = '<!doctype html><html><head><title>T</title></head><body><p>Hi</p></body></html>';
const NOINDEX = '<!doctype html><html><head><meta name="robots" content="noindex"><title>T</title></head><body></body></html>';

test('sitemapExclude is empty by default', function (): void {
    expect(new Config()->settings->sitemapExclude)->toBe([]);
});

test('sitemapExclude takes a list of patterns, or one pattern', function (): void {
    $this->createConfigFile(['sitemapExclude' => ['examples/**', 'drafts']]);
    expect(new Config()->settings->sitemapExclude)->toBe(['examples/**', 'drafts']);

    $this->createConfigFile(['sitemapExclude' => 'examples/**']);
    expect(new Config()->settings->sitemapExclude)->toBe(['examples/**']);
});

test('a pattern with two stars leaves out a folder and everything under it', function (): void {
    $paths = sitemapPaths($this, [
        'index.html'                  => PAGE,
        'docs/index.html'             => PAGE,
        'docs/examples/one.html'      => PAGE,
        'docs/examples/deep/two.html' => PAGE,
    ], ['sitemapExclude' => ['docs/examples/**']]);

    expect($paths)->toBe(['/', '/docs/']);
});

test('the name of a folder leaves out the folder, with or without a slash', function (): void {
    foreach (['docs/examples', 'docs/examples/', '/docs/examples'] as $pattern) {
        $paths = sitemapPaths($this, [
            'index.html'                  => PAGE,
            'docs/examples/one.html'      => PAGE,
            'docs/examples/deep/two.html' => PAGE,
            'docs/examples-more.html'     => PAGE,
        ], ['sitemapExclude' => [$pattern]]);

        expect($paths)->toBe(['/', '/docs/examples-more.html']);
    }
});

test('one star stays inside one folder', function (): void {
    $paths = sitemapPaths($this, [
        'examples/one.html'      => PAGE,
        'examples/two.php'       => PAGE,
        'examples/deep/two.html' => PAGE,
    ], ['sitemapExclude' => ['examples/*.html']]);

    expect($paths)->toBe(['/examples/deep/two.html', '/examples/two.php']);
});

test('two stars at the start match in any folder, the top one included', function (): void {
    $paths = sitemapPaths($this, [
        'index.html'            => PAGE,
        'draft-a.html'          => PAGE,
        'blog/draft-b.html'     => PAGE,
        'blog/2026/draft-c.php' => PAGE,
        'blog/undrafted.html'   => PAGE,
    ], ['sitemapExclude' => ['**/draft-*']]);

    expect($paths)->toBe(['/', '/blog/undrafted.html']);
});

test('a page made with autoindex is left out by its name or by its file', function (): void {
    $files = ['index.html' => PAGE, 'thanks/index.html' => PAGE, 'thanks-a-lot/index.html' => PAGE];

    expect(sitemapPaths($this, $files, ['sitemapExclude' => ['thanks']]))->toBe(['/', '/thanks-a-lot/']);
    expect(sitemapPaths($this, $files, ['sitemapExclude' => ['thanks/index.html']]))->toBe(['/', '/thanks-a-lot/']);
});

test('a pattern is not a regular expression and does not match part of a name', function (): void {
    $paths = sitemapPaths($this, [
        'a.b/index.html'  => PAGE,
        'axb/index.html'  => PAGE,
        'examples/x.html' => PAGE,
    ], ['sitemapExclude' => ['a.b', 'exam', 'x.html']]);

    expect($paths)->toBe(['/axb/', '/examples/x.html']);
});

test('a page marked noindex is left out of the sitemap', function (): void {
    $paths = sitemapPaths($this, [
        'index.html'   => PAGE,
        'plain.html'   => NOINDEX,
        'both.html'    => '<html><head><meta name="robots" content="noindex, nofollow"></head><body></body></html>',
        'order.html'   => "<html><head><META CONTENT='NOINDEX' NAME='ROBOTS'></head><body></body></html>",
        'none.html'    => '<html><head><meta name="robots" content="none"></head><body></body></html>',
        'bare.html'    => '<html><head><meta name=robots content=noindex></head><body></body></html>',
        'frame.php'    => '<?php $x = 1; ?>' . NOINDEX,
    ]);

    expect($paths)->toBe(['/']);
});

test('a page is kept when noindex is not what its robots tag says', function (): void {
    $paths = sitemapPaths($this, [
        'follow.html'    => '<html><head><meta name="robots" content="index, follow"></head><body></body></html>',
        'comment.html'   => '<html><head><!-- <meta name="robots" content="noindex"> --></head><body></body></html>',
        'text.html'      => '<html><head><title>noindex</title></head><body><p>Add &lt;meta name="robots" content="noindex"&gt;</p><pre><meta name="robots" content="noindex"></pre></body></html>',
        'other.html'     => '<html><head><meta name="description" content="noindex"><meta name="googlebot-news" content="noindex"></head><body></body></html>',
        'nosnippet.html' => '<html><head><meta name="robots" content="nosnippet, noarchive"></head><body></body></html>',
    ]);

    expect($paths)->toBe(['/comment.html', '/follow.html', '/nosnippet.html', '/other.html', '/text.html']);
});

test('sitemapExclude and noindex work together', function (): void {
    $paths = sitemapPaths($this, [
        'index.html'          => PAGE,
        'examples/frame.html' => NOINDEX,
        'partials/list.html'  => '<li>One</li><li>Two</li>',
    ], ['sitemapExclude' => ['partials']]);

    expect($paths)->toBe(['/']);
});
