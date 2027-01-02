<?php

use App\Proton\Config;
use App\Proton\Exceptions\ConfigException;
use Symfony\Component\Yaml\Yaml;
use Tests\Helpers\TestFixtures;

uses(TestFixtures::class);

beforeEach(function (): void {
    $this->setUpTempProject();
});

afterEach(function (): void {
    $this->tearDownTempProject();
});

test('defaults are set when no config file exists', function (): void {
    $config = new Config();

    expect($config->settings->defaultExt)->toBe('html');
    expect($config->settings->domain)->toBe('https://www.example.com');
    expect($config->settings->autoindex)->toBeTrue();
    expect($config->settings->debug)->toBeFalse();
    expect($config->settings->pretty)->toBeTrue();
    expect($config->settings->minify)->toBeFalse();
    expect($config->settings->sitemap)->toBeTrue();
});

test('config file values override defaults', function (): void {
    $this->createConfigFile([
        'domain'     => 'https://mysite.com',
        'autoindex'  => false,
        'defaultExt' => 'php',
    ]);

    $config = new Config();

    expect($config->settings->domain)->toBe('https://mysite.com');
    expect($config->settings->autoindex)->toBeFalse();
    expect($config->settings->defaultExt)->toBe('php');
    // Defaults still present for unspecified keys
    expect($config->settings->pretty)->toBeTrue();
});

test('dot proton yml is supported', function (): void {
    file_put_contents($this->tempDir . '/.proton.yml', "domain: https://hidden.com\n");

    $config = new Config();

    expect($config->settings->domain)->toBe('https://hidden.com');
});

test('proton yml takes precedence over dot proton yml', function (): void {
    $this->createConfigFile(['domain' => 'https://primary.com']);
    file_put_contents($this->tempDir . '/.proton.yml', "domain: https://secondary.com\n");

    $config = new Config();

    expect($config->settings->domain)->toBe('https://primary.com');
});

test('configFileExists returns true when file exists', function (): void {
    $this->createConfigFile(['domain' => 'https://test.com']);

    $config = new Config();

    expect($config->configFileExists())->toBeTrue();
});

test('configFileExists returns false when no file exists', function (): void {
    $config = new Config();

    expect($config->configFileExists())->toBeFalse();
});

test('initConfigFile creates proton yml', function (): void {
    $config = new Config();
    $result = $config->initConfigFile();

    expect($result)->toBeTrue();
    expect(file_exists($this->tempDir . '/proton.yml'))->toBeTrue();
});

test('initConfigFile returns false when config already exists', function (): void {
    $this->createConfigFile(['domain' => 'https://existing.com']);

    $config = new Config();
    $result = $config->initConfigFile();

    expect($result)->toBeFalse();
});

test('default paths are configured', function (): void {
    $config = new Config();

    expect($config->settings->paths->dist)->toBe('dist');
    expect($config->settings->paths->pages)->toBe('src/pages');
    expect($config->settings->paths->layouts)->toBe('src/layouts');
    expect($config->settings->paths->data)->toBe('src/data');
    expect($config->settings->paths->assets)->toBe('src/assets');
    expect($config->settings->paths->partials)->toBe('src/partials');
    expect($config->settings->paths->macros)->toBe('src/macros');
});

test('default layouts are configured', function (): void {
    $config = new Config();

    expect($config->settings->layouts->default)->toBe('default.html');
});

test('default port is 8000', function (): void {
    $config = new Config();

    expect($config->settings->port)->toBe(8000);
});

test('port can be configured', function (): void {
    $this->createConfigFile(['port' => 3000]);

    $config = new Config();

    expect($config->settings->port)->toBe(3000);
});

// --- settings that were removed ---

test('the devserver setting no longer exists', function (): void {
    $config = new Config();

    expect(property_exists($config->settings, 'devserver'))->toBeFalse();
});

test('a new config file does not contain the devserver setting', function (): void {
    $config = new Config();
    $config->initConfigFile();

    $written = Yaml::parseFile($this->tempDir . '/proton.yml');

    expect($written)->not->toHaveKey('devserver');
    expect($written)->toHaveKey('port');
});

test('a config file that still has a removed setting loads and reports it', function (): void {
    $this->createConfigFile(['devserver' => 'browsersync', 'port' => 3000]);

    $config = new Config();

    expect($config->settings->port)->toBe(3000);
    expect($config->removedSettings())->toHaveKey('devserver');
    expect($config->removedSettings()['devserver'])->toContain('built-in server');
});

test('no removed settings are reported for a current config file', function (): void {
    $this->createConfigFile(['port' => 3000]);

    expect((new Config())->removedSettings())->toBe([]);
});

test('no removed settings are reported when there is no config file', function (): void {
    expect((new Config())->removedSettings())->toBe([]);
});

// --- externalServer: live reload when another web server serves the dist folder ---

test('externalServer is off by default', function (): void {
    $config = new Config();

    expect($config->settings->externalServer)->toBeFalse();
    expect($config->liveReloadEndpoint)->toBeNull();
});

test('externalServer can be turned on', function (): void {
    $this->createConfigFile(['externalServer' => true]);

    expect(new Config()->settings->externalServer)->toBeTrue();
});

test('a new config file lists externalServer', function (): void {
    new Config()->initConfigFile();

    expect(file_get_contents('proton.yml'))->toContain("externalServer: false\n");
});

test('reading the setting alone does not write the script into pages', function (): void {
    $this->createConfigFile(['externalServer' => true]);

    // `proton build` never calls writeLiveReloadIntoPages(), so a build stays clean
    expect(new Config()->liveReloadEndpoint)->toBeNull();
});

test('writeLiveReloadIntoPages points pages at the dev server port', function (): void {
    $this->createConfigFile(['externalServer' => true, 'port' => 3000]);

    $config = new Config();
    $config->writeLiveReloadIntoPages();

    expect($config->liveReloadEndpoint)->toBe('http://localhost:3000/__reload');
});

test('a number as a path or as the default layout is read as text', function (): void {
    $this->createConfigFile([
        'layouts' => ['default' => 404, 'rules' => ['blog' => 2024]],
        'paths'   => ['dist' => 2024],
    ]);

    $settings = new Config()->settings;

    expect($settings->layouts->default)->toBe('404');
    expect($settings->layouts->rules)->toBe(['blog' => '2024']);
    expect($settings->paths->dist)->toBe('2024');
});

test('a path written with backslashes is read with forward slashes', function (): void {
    $this->createConfigFile([
        'paths' => ['pages' => 'src\pages', 'assets' => 'src\assets\\', 'watch' => 'src'],
    ]);

    $paths = new Config()->settings->paths;

    expect($paths->pages)->toBe('src/pages');
    expect($paths->assets)->toBe('src/assets/');
    expect($paths->watch)->toBe('src');
});

test('a list as a path is a config error', function (): void {
    $this->createConfigFile(['paths' => ['dist' => ['a', 'b']]]);

    expect(fn (): Config => new Config())
        ->toThrow(ConfigException::class, 'The `paths.dist` setting in proton.yml must be a folder name.');
});
