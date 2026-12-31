<?php

use App\Proton\Config;
use App\Proton\Data;
use App\Proton\FilesystemManager;
use App\Proton\PageManager;
use Tests\Helpers\TestFixtures;

uses(TestFixtures::class);

beforeEach(function (): void {
    $this->setUpTempProject();
});

afterEach(function (): void {
    $this->tearDownTempProject();
});

test('compilePages creates output for each page', function (): void {
    $this->createPage('index.html', '<h1>Home</h1>');
    $this->createPage('about.html', '<h1>About</h1>');

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    expect(file_exists($this->tempDir . '/dist/index.html'))->toBeTrue();
    expect(file_exists($this->tempDir . '/dist/about/index.html'))->toBeTrue();
});

test('compilePages renders twig variables', function (): void {
    $this->createDataFile('data.yml', ['title' => 'My Site']);
    $this->createPage('index.html', '<h1>{{ data.title }}</h1>');

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    expect($output)->toContain('My Site');
});

test('compilePages handles partials', function (): void {
    $this->createPartial('header.html', '<header>Site Header</header>');
    $this->createPage('index.html', '{% include "header.html" %}<h1>Home</h1>');

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    expect($output)->toContain('Site Header');
    expect($output)->toContain('Home');
});

test('compilePages applies layout', function (): void {
    $this->createPage('index.html', '<h1>Content</h1>');

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    expect($output)->toContain('<html>');
    expect($output)->toContain('<body>');
    expect($output)->toContain('Content');
});

test('compilePages handles nested page directories', function (): void {
    $this->createPage('blog/post.html', '<h1>Blog Post</h1>');

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    expect(file_exists($this->tempDir . '/dist/blog/post/index.html'))->toBeTrue();
});

test('compilePages handles markdown pages', function (): void {
    $this->createPage('page.md', '# Hello World');

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/page/index.html');
    expect($output)->toContain('<h1 id="hello-world">Hello World</h1>');
});

test('compilePages handles batch pages', function (): void {
    $this->createDataFile('data.yml', [
        'team' => [
            'alice' => ['name' => 'Alice'],
            'bob'   => ['name' => 'Bob'],
        ],
    ]);
    $this->createPage('member.html', '<h1>{{ batch.name }}</h1>', [
        'layout' => 'none',
        'batch'  => 'team',
    ]);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    expect(file_exists($this->tempDir . '/dist/alice/index.html'))->toBeTrue();
    expect(file_exists($this->tempDir . '/dist/bob/index.html'))->toBeTrue();
});

test('refreshData reloads data from disk', function (): void {
    $this->createDataFile('data.yml', ['title' => 'Original']);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);

    expect($data->data['title'])->toBe('Original');

    // Update data file
    $this->createDataFile('data.yml', ['title' => 'Updated']);
    $pageManager->refreshData();

    expect($data->data['title'])->toBe('Updated');
});

test('toc function returns empty array for html pages', function (): void {
    $this->createPage('index.html', '{{ toc()|length }}', ['layout' => 'none']);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    expect($output)->toBe('0');
});

test('toc function returns headings for markdown pages', function (): void {
    $this->createLayout('default.html', '{{ toc()|length }}{% block content %}{% endblock %}');
    $this->createPage('page.md', "## First\n\nText\n\n## Second");

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/page/index.html');
    expect($output)->toContain('2');
});

test('toc is not carried over between pages', function (): void {
    $this->createPage('a-markdown.md', "## Heading One\n\n## Heading Two");
    $this->createPage('b-html.html', '{{ toc()|length }}', ['layout' => 'none']);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/b-html/index.html');
    expect($output)->toBe('0');
});

test('proton.pages is available in templates', function (): void {
    $this->createPage('index.html', '{{ proton.pages|length }}', ['layout' => 'none']);
    $this->createPage('about.html', '<h1>About</h1>', ['layout' => 'none']);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    expect($output)->toBe('2');
});

test('proton.pages includes frontmatter fields', function (): void {
    $this->createPage('docs/install.md', '# Install', [
        'title'     => 'Installation',
        'nav_group' => 'Getting Started',
        'layout'    => 'none',
    ]);
    $this->createPage('index.html', '{% for p in proton.pages|filter(p => p.nav_group is defined) %}{{ p.nav_group }}{% endfor %}', ['layout' => 'none']);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    expect($output)->toContain('Getting Started');
});

test('compilePages provides ksort filter', function (): void {
    $this->createDataFile('data.yml', [
        'items' => ['c' => 3, 'a' => 1, 'b' => 2],
    ]);
    $this->createPage('index.html', '{% for k, v in data.items|ksort %}{{ k }}{{ v }}{% endfor %}', [
        'layout' => 'none',
    ]);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    expect($output)->toBe('a1b2c3');
});

test('compilePages provides krsort filter', function (): void {
    $this->createDataFile('data.yml', [
        'items' => ['a' => 1, 'c' => 3, 'b' => 2],
    ]);
    $this->createPage('index.html', '{% for k, v in data.items|krsort %}{{ k }}{{ v }}{% endfor %}', [
        'layout' => 'none',
    ]);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    expect($output)->toBe('c3b2a1');
});

test('compilePages provides count filter', function (): void {
    $this->createDataFile('data.yml', [
        'items' => ['one', 'two', 'three'],
    ]);
    $this->createPage('index.html', '{{ data.items|count }}', [
        'layout' => 'none',
    ]);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    expect($output)->toBe('3');
});

test('draft pages are excluded in production', function (): void {
    $originalEnv = getenv('PROTON_ENV');
    putenv('PROTON_ENV=production');

    $this->createPage('index.html', '<h1>Home</h1>', ['layout' => 'none']);
    $this->createPage('secret.html', '<h1>Secret</h1>', ['layout' => 'none', 'draft' => true]);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $count       = $pageManager->compilePages();

    expect($count)->toBe(1);
    expect(file_exists($this->tempDir . '/dist/index.html'))->toBeTrue();
    expect(file_exists($this->tempDir . '/dist/secret/index.html'))->toBeFalse();

    putenv($originalEnv !== false ? "PROTON_ENV=$originalEnv" : 'PROTON_ENV');
});

test('draft pages are included in development', function (): void {
    $originalEnv = getenv('PROTON_ENV');
    putenv('PROTON_ENV=development');

    $this->createPage('index.html', '<h1>Home</h1>', ['layout' => 'none']);
    $this->createPage('secret.html', '<h1>Secret</h1>', ['layout' => 'none', 'draft' => true]);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $count       = $pageManager->compilePages();

    expect($count)->toBe(2);

    putenv($originalEnv !== false ? "PROTON_ENV=$originalEnv" : 'PROTON_ENV');
});

test('draft false pages are not filtered in production', function (): void {
    $originalEnv = getenv('PROTON_ENV');
    putenv('PROTON_ENV=production');

    $this->createPage('index.html', '<h1>Home</h1>', ['layout' => 'none']);
    $this->createPage('visible.html', '<h1>Visible</h1>', ['layout' => 'none', 'draft' => false]);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $count       = $pageManager->compilePages();

    expect($count)->toBe(2);

    putenv($originalEnv !== false ? "PROTON_ENV=$originalEnv" : 'PROTON_ENV');
});

test('non-boolean draft values are not treated as drafts', function (): void {
    $originalEnv = getenv('PROTON_ENV');
    putenv('PROTON_ENV=production');

    $this->createPage('index.html', '<h1>Home</h1>', ['layout' => 'none']);
    $this->createPage('truthy.html', '<h1>Truthy</h1>', ['layout' => 'none', 'draft' => 'yes']);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $count       = $pageManager->compilePages();

    expect($count)->toBe(2);

    putenv($originalEnv !== false ? "PROTON_ENV=$originalEnv" : 'PROTON_ENV');
});

test('pages without front matter are not filtered as drafts', function (): void {
    $originalEnv = getenv('PROTON_ENV');
    putenv('PROTON_ENV=production');

    $this->createPage('index.html', '<h1>Home</h1>');
    $this->createPage('plain.html', '<h1>No front matter</h1>');

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $count       = $pageManager->compilePages();

    expect($count)->toBe(2);

    putenv($originalEnv !== false ? "PROTON_ENV=$originalEnv" : 'PROTON_ENV');
});

test('debug mode enables dump function', function (): void {
    $this->createConfigFile(['debug' => true]);
    $this->createDataFile('data.yml', ['title' => 'Test']);
    $this->createPage('index.html', '{{ dump() }}', ['layout' => 'none']);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    // dump() should produce some output (array representation)
    expect($output)->not->toBeEmpty();
});

test('draft pages are excluded from proton.pages in production', function (): void {
    $originalEnv = getenv('PROTON_ENV');
    putenv('PROTON_ENV=production');

    $this->createPage('index.html', '{{ proton.pages|length }}', ['layout' => 'none']);
    $this->createPage('draft-post.html', '<h1>Draft</h1>', ['layout' => 'none', 'draft' => true]);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    $output = file_get_contents($this->tempDir . '/dist/index.html');
    expect($output)->toBe('1');

    putenv($originalEnv !== false ? "PROTON_ENV=$originalEnv" : 'PROTON_ENV');
});

// Regression tests for #23: `proton watch` recompiles in one long-running process.
// Twig names a compiled template class after its file path, so a class that is
// already loaded must not be reused once the source file has changed.
test('recompiling picks up a changed partial in the same process', function (): void {
    $this->createPartial('header.html', '<header>Old Header</header>');
    $this->createPage('index.html', '{% include "header.html" %}', ['layout' => 'none']);

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    expect(file_get_contents($this->tempDir . '/dist/index.html'))->toContain('Old Header');

    $this->createPartial('header.html', '<header>New Header</header>');
    $pageManager->compilePages();

    expect(file_get_contents($this->tempDir . '/dist/index.html'))->toContain('New Header');
});

test('recompiling picks up a changed macro in the same process', function (): void {
    file_put_contents(
        $this->tempDir . '/src/macros/ui.html',
        '{% macro badge(text) %}<span>old {{ text }}</span>{% endmacro %}'
    );
    $this->createPage(
        'index.html',
        '{% import "ui.html" as ui %}{{ ui.badge("hi") }}',
        ['layout' => 'none']
    );

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    expect(file_get_contents($this->tempDir . '/dist/index.html'))->toContain('old hi');

    file_put_contents(
        $this->tempDir . '/src/macros/ui.html',
        '{% macro badge(text) %}<span>new {{ text }}</span>{% endmacro %}'
    );
    $pageManager->compilePages();

    expect(file_get_contents($this->tempDir . '/dist/index.html'))->toContain('new hi');
});

test('recompiling picks up a changed layout in the same process', function (): void {
    $this->createLayout('default.html', '<html><body>old {% block content %}{% endblock %}</body></html>');
    $this->createPage('index.html', '<h1>Home</h1>');

    $config      = new Config();
    $data        = new Data($config);
    $fsManager   = new FilesystemManager($config);
    $pageManager = new PageManager($config, $data, $fsManager);
    $pageManager->compilePages();

    expect(file_get_contents($this->tempDir . '/dist/index.html'))->toContain('old');

    $this->createLayout('default.html', '<html><body>new {% block content %}{% endblock %}</body></html>');
    $pageManager->compilePages();

    expect(file_get_contents($this->tempDir . '/dist/index.html'))->toContain('new');
});

// --- block tags in pages: every form Twig accepts ---

function compileOnePage(object $test, string $name, string $content, array $frontMatter = []): string
{
    return (function () use ($name, $content, $frontMatter): string {
        $this->createLayout('default.html', '<main>{% block content %}{% endblock %}</main><aside>{% block sidebar %}none{% endblock %}</aside>');
        $this->createPage($name, $content, $frontMatter);

        $config      = new Config();
        $data        = new Data($config);
        $fsManager   = new FilesystemManager($config);
        $pageManager = new PageManager($config, $data, $fsManager);
        $pageManager->compilePages();

        return (string)file_get_contents($this->tempDir . '/dist/index.html');
    })->call($test);
}

test('a markdown page can close its block with a named endblock', function (): void {
    $output = compileOnePage($this, 'index.md', "{% block content %}\n# Title\n{% endblock content %}");

    expect($output)->toMatch('#<main>\s*<h1[^>]*>Title</h1>#');
});

test('a markdown page can use whitespace control on its block tags', function (): void {
    $output = compileOnePage($this, 'index.md', "{%- block content -%}\n# Title\n{%- endblock -%}");

    expect($output)->toMatch('#<main>\s*<h1[^>]*>Title</h1>#');
});

test('a markdown page can write its block tags without spaces', function (): void {
    $output = compileOnePage($this, 'index.md', "{%block content%}\n# Title\n{%endblock%}");

    expect($output)->toMatch('#<main>\s*<h1[^>]*>Title</h1>#');
});

test('a markdown page with two named blocks renders markdown in both', function (): void {
    $output = compileOnePage($this, 'index.md', "{% block content %}\n# Title\n{% endblock content %}\n{% block sidebar %}\n*Side*\n{% endblock sidebar %}");

    expect($output)->toMatch('#<main>\s*<h1[^>]*>Title</h1>#');
    expect($output)->toMatch('#<aside>\s*<p><em>Side</em></p>#');
});

test('a markdown page that mentions the word endblock still gets its content block', function (): void {
    $output = compileOnePage($this, 'index.md', "# Title\n\nUse the endblock tag to close a block.");

    expect($output)->toMatch('#<main>\s*<h1[^>]*>Title</h1>#');
    expect($output)->toContain('Use the endblock tag');
});

test('an html page that mentions the word endblock still gets its content block', function (): void {
    $output = compileOnePage($this, 'index.html', '<p>Use the endblock tag to close a block.</p>');

    expect($output)->toMatch('#<main>\s*<p>Use the endblock tag#');
});

test('a raw markdown page keeps block tags that are part of its text', function (): void {
    $output = compileOnePage($this, 'index.md', "# Blocks\n\n`{% block content %}Hello{% endblock %}`", ['raw' => true]);

    expect($output)->toMatch('#<main>\s*<h1[^>]*>Blocks</h1>#');
    expect($output)->toContain('<code>{% block content %}Hello{% endblock %}</code>');
});

test('a raw markdown page keeps block tags in a fenced code example', function (): void {
    $output = compileOnePage($this, 'index.md', "Example:\n\n```\n{% block title %}My title{% endblock title %}\n```\n", ['raw' => true]);

    expect($output)->toContain('{% block title %}My title{% endblock title %}');
});

test('a raw markdown page without a layout keeps block tags too', function (): void {
    $output = compileOnePage($this, 'index.md', '`{% block content %}Hello{% endblock %}`', ['raw' => true, 'layout' => 'none']);

    expect($output)->toContain('<code>{% block content %}Hello{% endblock %}</code>');
});

test('a raw html page can close its block with a named endblock', function (): void {
    $output = compileOnePage($this, 'index.html', '{% block content %}<p>{{ literal }}</p>{% endblock content %}', ['raw' => true]);

    expect($output)->toMatch('#<main>\s*<p>\{\{ literal \}\}</p>#');
});
