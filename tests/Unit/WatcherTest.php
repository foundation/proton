<?php

use App\Proton\AssetManager;
use App\Proton\Builder;
use App\Proton\Config;
use App\Proton\Data;
use App\Proton\DevServer;
use App\Proton\FileScanner;
use App\Proton\FilesystemManager;
use App\Proton\NullOutput;
use App\Proton\Output;
use App\Proton\PageManager;
use App\Proton\Watcher;
use Tests\Helpers\TestFixtures;

uses(TestFixtures::class);

beforeEach(function (): void {
    $this->setUpTempProject();

    $this->output       = new NullOutput();
    $this->config       = new Config();
    $this->fsManager    = new FilesystemManager($this->config);
    $this->data         = new Data($this->config);
    $this->pageManager  = new PageManager($this->config, $this->data, $this->fsManager);
    $this->assetManager = new AssetManager($this->config, $this->fsManager);
    $this->builder      = new Builder($this->output, $this->config, $this->data, $this->fsManager, $this->pageManager, $this->assetManager);
    $this->scanner      = new FileScanner([$this->config->settings->paths->watch]);
    $this->server       = new DevServer($this->config->settings->paths->dist);
});

afterEach(function (): void {
    $this->tearDownTempProject();
});

test('isDataPath matches data directory', function (): void {
    $watcher = new Watcher($this->output, $this->config, $this->builder, $this->fsManager, $this->scanner, $this->server);

    expect($watcher->isDataPath('src/data/file.yml'))->toBeTrue();
    expect($watcher->isDataPath('src/pages/index.html'))->toBeFalse();
});

test('isAssetsPath matches assets directory', function (): void {
    $watcher = new Watcher($this->output, $this->config, $this->builder, $this->fsManager, $this->scanner, $this->server);

    expect($watcher->isAssetsPath('src/assets/style.css'))->toBeTrue();
    expect($watcher->isAssetsPath('src/pages/index.html'))->toBeFalse();
});

test('isPagesPath matches pages directory', function (): void {
    $watcher = new Watcher($this->output, $this->config, $this->builder, $this->fsManager, $this->scanner, $this->server);

    expect($watcher->isPagesPath('src/pages/index.html'))->toBeTrue();
    expect($watcher->isPagesPath('src/data/file.yml'))->toBeFalse();
});

test('isLayoutsPath matches layouts directory', function (): void {
    $watcher = new Watcher($this->output, $this->config, $this->builder, $this->fsManager, $this->scanner, $this->server);

    expect($watcher->isLayoutsPath('src/layouts/default.html'))->toBeTrue();
    expect($watcher->isLayoutsPath('src/pages/index.html'))->toBeFalse();
});

test('isPartialsPath matches partials directory', function (): void {
    $watcher = new Watcher($this->output, $this->config, $this->builder, $this->fsManager, $this->scanner, $this->server);

    expect($watcher->isPartialsPath('src/partials/header.html'))->toBeTrue();
    expect($watcher->isPartialsPath('src/pages/index.html'))->toBeFalse();
});

test('isMacrosPath matches macros directory', function (): void {
    $watcher = new Watcher($this->output, $this->config, $this->builder, $this->fsManager, $this->scanner, $this->server);

    expect($watcher->isMacrosPath('src/macros/helpers.html'))->toBeTrue();
    expect($watcher->isMacrosPath('src/pages/index.html'))->toBeFalse();
});

test('isTemplatesPath matches all template directories', function (): void {
    $watcher = new Watcher($this->output, $this->config, $this->builder, $this->fsManager, $this->scanner, $this->server);

    expect($watcher->isTemplatesPath('src/pages/index.html'))->toBeTrue();
    expect($watcher->isTemplatesPath('src/layouts/default.html'))->toBeTrue();
    expect($watcher->isTemplatesPath('src/partials/header.html'))->toBeTrue();
    expect($watcher->isTemplatesPath('src/macros/helpers.html'))->toBeTrue();
    expect($watcher->isTemplatesPath('src/data/file.yml'))->toBeTrue();
});

test('isTemplatesPath returns false for non-template paths', function (): void {
    $watcher = new Watcher($this->output, $this->config, $this->builder, $this->fsManager, $this->scanner, $this->server);

    expect($watcher->isTemplatesPath('package.json'))->toBeFalse();
    expect($watcher->isTemplatesPath('node_modules/foo.js'))->toBeFalse();
    expect($watcher->isTemplatesPath('webpack.config.js'))->toBeFalse();
});

// --- processBatch tests ---

test('processBatch triggers data refresh for data changes', function (): void {
    $this->createPage('index.html', '<h1>Home</h1>');
    $this->createDataFile('data.yml', ['title' => 'Site']);

    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('refreshData')->once();
    $builder->shouldNotReceive('compilePages');
    $builder->shouldNotReceive('copyAssets');
    $builder->shouldNotReceive('buildSitemap');
    $builder->shouldNotReceive('runNPMBuild');

    $watcher = new Watcher($this->output, $this->config, $builder, $this->fsManager, $this->scanner, $this->server);

    $changes = [
        ['type' => FileScanner::EVENT_FILE_UPDATED, 'path' => 'src/data/data.yml'],
    ];

    $reflection = new ReflectionMethod($watcher, 'processBatch');
    $reflection->invoke($watcher, $changes);
});

test('processBatch triggers asset copy for asset changes', function (): void {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('copyAssets')->once();
    $builder->shouldNotReceive('refreshData');
    $builder->shouldNotReceive('compilePages');
    $builder->shouldNotReceive('buildSitemap');
    $builder->shouldNotReceive('runNPMBuild');

    $watcher = new Watcher($this->output, $this->config, $builder, $this->fsManager, $this->scanner, $this->server);

    $changes = [
        ['type' => FileScanner::EVENT_FILE_UPDATED, 'path' => 'src/assets/style.css'],
    ];

    $reflection = new ReflectionMethod($watcher, 'processBatch');
    $reflection->invoke($watcher, $changes);
});

test('processBatch triggers page compile for template changes', function (): void {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('compilePages')->once();
    $builder->shouldNotReceive('refreshData');
    $builder->shouldNotReceive('copyAssets');
    $builder->shouldNotReceive('buildSitemap');
    $builder->shouldNotReceive('runNPMBuild');

    $watcher = new Watcher($this->output, $this->config, $builder, $this->fsManager, $this->scanner, $this->server);

    $changes = [
        ['type' => FileScanner::EVENT_FILE_UPDATED, 'path' => 'src/layouts/default.html'],
    ];

    $reflection = new ReflectionMethod($watcher, 'processBatch');
    $reflection->invoke($watcher, $changes);
});

test('processBatch triggers page compile for page update', function (): void {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('compilePages')->once();
    $builder->shouldNotReceive('refreshData');
    $builder->shouldNotReceive('copyAssets');
    $builder->shouldNotReceive('buildSitemap');
    $builder->shouldNotReceive('runNPMBuild');

    $watcher = new Watcher($this->output, $this->config, $builder, $this->fsManager, $this->scanner, $this->server);

    $changes = [
        ['type' => FileScanner::EVENT_FILE_UPDATED, 'path' => 'src/pages/index.html'],
    ];

    $reflection = new ReflectionMethod($watcher, 'processBatch');
    $reflection->invoke($watcher, $changes);
});

test('processBatch triggers sitemap rebuild for new page', function (): void {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('compilePages')->once();
    $builder->shouldReceive('buildSitemap')->once();
    $builder->shouldNotReceive('refreshData');
    $builder->shouldNotReceive('copyAssets');
    $builder->shouldNotReceive('runNPMBuild');

    $watcher = new Watcher($this->output, $this->config, $builder, $this->fsManager, $this->scanner, $this->server);

    $changes = [
        ['type' => FileScanner::EVENT_FILE_CREATED, 'path' => 'src/pages/new-page.html'],
    ];

    $reflection = new ReflectionMethod($watcher, 'processBatch');
    $reflection->invoke($watcher, $changes);
});

test('processBatch triggers sitemap rebuild and page delete for deleted page', function (): void {
    // The built output of src/pages/old.html (autoindex is on by default)
    mkdir($this->tempDir . '/dist/old', 0777, true);
    file_put_contents($this->tempDir . '/dist/old/index.html', '<h1>Old</h1>');

    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('buildSitemap')->once();
    $builder->shouldNotReceive('refreshData');
    $builder->shouldNotReceive('compilePages');
    $builder->shouldNotReceive('copyAssets');
    $builder->shouldNotReceive('runNPMBuild');

    $watcher = new Watcher($this->output, $this->config, $builder, $this->fsManager, $this->scanner, $this->server);

    $changes = [
        ['type' => FileScanner::EVENT_FILE_DELETED, 'path' => 'src/pages/old.html'],
    ];

    $reflection = new ReflectionMethod($watcher, 'processBatch');
    $reflection->invoke($watcher, $changes);

    expect(file_exists($this->tempDir . '/dist/old/index.html'))->toBeFalse();
    expect(is_dir($this->tempDir . '/dist/old'))->toBeFalse();
});

test('processBatch triggers npm build for unknown file changes', function (): void {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('runNPMBuild')->once();
    $builder->shouldNotReceive('refreshData');
    $builder->shouldNotReceive('compilePages');
    $builder->shouldNotReceive('copyAssets');
    $builder->shouldNotReceive('buildSitemap');

    $watcher = new Watcher($this->output, $this->config, $builder, $this->fsManager, $this->scanner, $this->server);

    $changes = [
        ['type' => FileScanner::EVENT_FILE_UPDATED, 'path' => 'webpack.config.js'],
    ];

    $reflection = new ReflectionMethod($watcher, 'processBatch');
    $reflection->invoke($watcher, $changes);
});

test('processBatch deduplicates actions for multiple changes of same type', function (): void {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('compilePages')->once(); // only once despite 3 template changes
    $builder->shouldNotReceive('refreshData');
    $builder->shouldNotReceive('copyAssets');
    $builder->shouldNotReceive('buildSitemap');
    $builder->shouldNotReceive('runNPMBuild');

    $watcher = new Watcher($this->output, $this->config, $builder, $this->fsManager, $this->scanner, $this->server);

    $changes = [
        ['type' => FileScanner::EVENT_FILE_UPDATED, 'path' => 'src/layouts/default.html'],
        ['type' => FileScanner::EVENT_FILE_UPDATED, 'path' => 'src/partials/header.html'],
        ['type' => FileScanner::EVENT_FILE_UPDATED, 'path' => 'src/pages/index.html'],
    ];

    $reflection = new ReflectionMethod($watcher, 'processBatch');
    $reflection->invoke($watcher, $changes);
});

test('processBatch handles mixed change types', function (): void {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('refreshData')->once();
    $builder->shouldReceive('copyAssets')->once();
    $builder->shouldNotReceive('compilePages');
    $builder->shouldNotReceive('buildSitemap');
    $builder->shouldNotReceive('runNPMBuild');

    $watcher = new Watcher($this->output, $this->config, $builder, $this->fsManager, $this->scanner, $this->server);

    $changes = [
        ['type' => FileScanner::EVENT_FILE_UPDATED, 'path' => 'src/data/data.yml'],
        ['type' => FileScanner::EVENT_FILE_CREATED, 'path' => 'src/assets/new.css'],
    ];

    $reflection = new ReflectionMethod($watcher, 'processBatch');
    $reflection->invoke($watcher, $changes);
});

// A typo in a template or data file must not end the watch session.
test('rebuild reports a failed build and keeps the watcher alive', function (): void {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('compilePages')->once()->andThrow(new RuntimeException('Unexpected end of template in "header.html" at line 1.'));

    $output = new class implements Output {
        /** @var string[] */
        public array $errors = [];

        public function info(string $message): void
        {
        }

        public function detail(string $message): void
        {
        }

        public function error(string $message): void
        {
            $this->errors[] = $message;
        }
    };

    $watcher = new Watcher($output, $this->config, $builder, $this->fsManager, $this->scanner, $this->server);

    $changes = [
        ['type' => FileScanner::EVENT_FILE_UPDATED, 'path' => 'src/partials/header.html'],
    ];

    $reflection = new ReflectionMethod($watcher, 'rebuild');

    expect($reflection->invoke($watcher, $changes))->toBeFalse();
    expect($output->errors)->toHaveCount(1);
    expect($output->errors[0])->toContain('header.html');
});

test('rebuild returns true when the build succeeds', function (): void {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('compilePages')->once();

    $watcher = new Watcher($this->output, $this->config, $builder, $this->fsManager, $this->scanner, $this->server);

    $changes = [
        ['type' => FileScanner::EVENT_FILE_UPDATED, 'path' => 'src/partials/header.html'],
    ];

    $reflection = new ReflectionMethod($watcher, 'rebuild');

    expect($reflection->invoke($watcher, $changes))->toBeTrue();
});

// --- deleted source files are removed from dist ---

function deleteDuringWatch(object $test, string $path): void
{
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('buildSitemap');

    $watcher    = new Watcher($test->output, $test->config, $builder, $test->fsManager, $test->scanner, $test->server);
    $reflection = new ReflectionMethod($watcher, 'processBatch');
    $reflection->invoke($watcher, [['type' => FileScanner::EVENT_FILE_DELETED, 'path' => $path]]);
}

test('a deleted markdown page in a subfolder is removed from dist', function (): void {
    mkdir($this->tempDir . '/dist/blog/post', 0777, true);
    file_put_contents($this->tempDir . '/dist/blog/post/index.html', '<h1>Post</h1>');
    file_put_contents($this->tempDir . '/dist/blog/index.html', '<h1>Blog</h1>');

    deleteDuringWatch($this, 'src/pages/blog/post.md');

    expect(file_exists($this->tempDir . '/dist/blog/post/index.html'))->toBeFalse();
    expect(is_dir($this->tempDir . '/dist/blog/post'))->toBeFalse();
    expect(file_exists($this->tempDir . '/dist/blog/index.html'))->toBeTrue();
});

test('a deleted page keeps its folder when other files are in it', function (): void {
    mkdir($this->tempDir . '/dist/about', 0777, true);
    file_put_contents($this->tempDir . '/dist/about/index.html', '<h1>About</h1>');
    file_put_contents($this->tempDir . '/dist/about/team.jpg', 'image');

    deleteDuringWatch($this, 'src/pages/about.html');

    expect(file_exists($this->tempDir . '/dist/about/index.html'))->toBeFalse();
    expect(file_exists($this->tempDir . '/dist/about/team.jpg'))->toBeTrue();
});

test('a deleted non-HTML page is removed from dist', function (): void {
    file_put_contents($this->tempDir . '/dist/robots.txt', 'User-agent: *');

    deleteDuringWatch($this, 'src/pages/robots.txt');

    expect(file_exists($this->tempDir . '/dist/robots.txt'))->toBeFalse();
});

test('a deleted asset is removed from dist', function (): void {
    mkdir($this->tempDir . '/dist/css', 0777, true);
    file_put_contents($this->tempDir . '/dist/css/style.css', 'body{}');

    deleteDuringWatch($this, 'src/assets/css/style.css');

    expect(file_exists($this->tempDir . '/dist/css/style.css'))->toBeFalse();
});

test('a deleted asset is removed from dist when the assets folder is not two levels deep', function (): void {
    $this->createConfigFile(['paths' => ['assets' => 'assets']]);
    mkdir($this->tempDir . '/assets');
    mkdir($this->tempDir . '/dist/css', 0777, true);
    file_put_contents($this->tempDir . '/dist/css/style.css', 'body{}');

    $config    = new Config();
    $fsManager = new FilesystemManager($config);
    $builder   = Mockery::mock(Builder::class);
    $watcher   = new Watcher($this->output, $config, $builder, $fsManager, $this->scanner, $this->server);

    $reflection = new ReflectionMethod($watcher, 'processBatch');
    $reflection->invoke($watcher, [['type' => FileScanner::EVENT_FILE_DELETED, 'path' => 'assets/css/style.css']]);

    expect(file_exists($this->tempDir . '/dist/css/style.css'))->toBeFalse();
});

// --- Windows paths ---

test('a page the scanner finds below the watch folder on Windows is a page', function (): void {
    // Windows: watch is "src", the scanner finds src\pages\times.html
    $scanner = new FileScanner([$this->tempDir], '\\');
    $scanner->snapshot();
    file_put_contents($this->tempDir . '/src\pages\times.html', '<h1>Times</h1>');
    $path = $scanner->scan()[0]['path'];

    $watcher = new Watcher($this->output, $this->config, $this->builder, $this->fsManager, $scanner, $this->server);

    expect($watcher->isPagesPath($path))->toBeTrue();
    expect($watcher->isTemplatesPath($path))->toBeTrue();
    expect($watcher->isAssetsPath($path))->toBeFalse();
});
