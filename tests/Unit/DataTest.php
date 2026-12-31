<?php

use App\Proton\Config;
use App\Proton\Data;
use Tests\Helpers\TestFixtures;

uses(TestFixtures::class);

beforeEach(function (): void {
    $this->setUpTempProject();
});

afterEach(function (): void {
    $this->tearDownTempProject();
});

test('loads data from yaml files', function (): void {
    $this->createDataFile('data.yml', ['title' => 'My Site', 'version' => '1.0']);

    $config = new Config();
    $data   = new Data($config);

    expect($data->data['title'])->toBe('My Site');
    expect($data->data['version'])->toBe('1.0');
});

test('nested data file creates hierarchy', function (): void {
    $this->createDataFile('blog/posts.yml', ['post1' => ['title' => 'First Post']]);

    $config = new Config();
    $data   = new Data($config);

    expect($data->data['blog']['posts'])->toBe(['post1' => ['title' => 'First Post']]);
});

test('getDataPath strips dir prefix and extension', function (): void {
    $this->createDataFile('data.yml', ['key' => 'value']);

    $config = new Config();
    $data   = new Data($config);

    // Data uses relative path (src/data), so SplFileInfo must match
    $file = new SplFileInfo('src/data/data.yml');
    $path = $data->getDataPath($file);

    expect($path)->toBe('data');
});

test('getDataPath preserves nested path', function (): void {
    $this->createDataFile('blog/posts.yml', ['key' => 'value']);

    $config = new Config();
    $data   = new Data($config);

    $file = new SplFileInfo('src/data/blog/posts.yml');
    $path = $data->getDataPath($file);

    expect($path)->toBe('blog/posts');
});

test('generatePageData merges data env and page', function (): void {
    $this->createDataFile('data.yml', ['title' => 'Site']);

    $config = new Config();
    $data   = new Data($config);
    $result = $data->generatePageData(['heading' => 'Hello']);

    expect($result)->toHaveKeys(['data', 'proton', 'page']);
    expect($result['data']['title'])->toBe('Site');
    expect($result['page']['heading'])->toBe('Hello');
    expect($result['proton'])->toHaveKey('environment');
});

test('refresh reloads data', function (): void {
    $this->createDataFile('data.yml', ['title' => 'Original']);

    $config = new Config();
    $data   = new Data($config);

    expect($data->data['title'])->toBe('Original');

    // Update the file
    $this->createDataFile('data.yml', ['title' => 'Updated']);
    $data->refresh();

    expect($data->data['title'])->toBe('Updated');
});

test('skips dot files', function (): void {
    $this->createDataFile('data.yml', ['title' => 'Site']);
    // Create a dot file that should be ignored
    file_put_contents($this->tempDir . '/src/data/.hidden.yml', "secret: true\n");

    $config = new Config();
    $data   = new Data($config);

    expect($data->data)->toHaveKey('title');
    expect($data->data)->not->toHaveKey('secret');
});

test('env data includes environment', function (): void {
    $this->createDataFile('data.yml', ['key' => 'value']);

    $config = new Config();
    $data   = new Data($config);

    expect($data->env)->toHaveKey('environment');
});

test('multiple data files merge at root for default name', function (): void {
    $this->createDataFile('data.yml', ['title' => 'Site', 'version' => '1.0']);

    $config = new Config();
    $data   = new Data($config);

    expect($data->data['title'])->toBe('Site');
    expect($data->data['version'])->toBe('1.0');
});

test('multiple data files coexist', function (): void {
    $this->createDataFile('data.yml', ['title' => 'Site']);
    $this->createDataFile('extra.yml', ['color' => 'blue']);

    $config = new Config();
    $data   = new Data($config);

    expect($data->data['title'])->toBe('Site');
    expect($data->data['extra'])->toBe(['color' => 'blue']);
});

test('deeply nested data files create hierarchy', function (): void {
    $this->createDataFile('a/b/c.yml', ['deep' => true]);

    $config = new Config();
    $data   = new Data($config);

    expect($data->data['a']['b']['c'])->toBe(['deep' => true]);
});

test('env data includes build time', function (): void {
    $this->createDataFile('data.yml', ['key' => 'value']);

    $config = new Config();
    $data   = new Data($config);

    expect($data->env)->toHaveKey('build_time');
    expect($data->env['build_time'])->toBeInt();
});

test('generatePageData with empty page data', function (): void {
    $this->createDataFile('data.yml', ['title' => 'Site']);

    $config = new Config();
    $data   = new Data($config);
    $result = $data->generatePageData([]);

    expect($result['page'])->toBe([]);
    expect($result['data']['title'])->toBe('Site');
});

// --- JSON data file tests ---

test('loads data from json files', function (): void {
    $this->createJsonDataFile('info.json', ['version' => '2.0', 'author' => 'Joe']);

    $config = new Config();
    $data   = new Data($config);

    expect($data->data['info'])->toBe(['version' => '2.0', 'author' => 'Joe']);
});

test('json data file named data creates root data', function (): void {
    $this->createJsonDataFile('data.json', ['title' => 'JSON Site']);

    $config = new Config();
    $data   = new Data($config);

    expect($data->data['title'])->toBe('JSON Site');
});

test('nested json data file creates hierarchy', function (): void {
    $this->createJsonDataFile('api/endpoints.json', ['users' => '/api/users']);

    $config = new Config();
    $data   = new Data($config);

    expect($data->data['api']['endpoints'])->toBe(['users' => '/api/users']);
});

test('json and yaml data files coexist', function (): void {
    $this->createDataFile('data.yml', ['title' => 'Site']);
    $this->createJsonDataFile('config.json', ['theme' => 'dark']);

    $config = new Config();
    $data   = new Data($config);

    expect($data->data['title'])->toBe('Site');
    expect($data->data['config'])->toBe(['theme' => 'dark']);
});

test('invalid json data file throws ConfigException', function (): void {
    file_put_contents($this->tempDir . '/src/data/bad.json', '{invalid json}');

    $config = new Config();

    expect(fn (): Data => new Data($config))->toThrow(App\Proton\Exceptions\ConfigException::class);
});

test('unsupported data file extensions are ignored', function (): void {
    $this->createDataFile('data.yml', ['title' => 'Site']);
    file_put_contents($this->tempDir . '/src/data/readme.txt', 'ignore me');

    $config = new Config();
    $data   = new Data($config);

    expect($data->data)->not->toHaveKey('readme');
    expect($data->data['title'])->toBe('Site');
});

test('invalid yaml data file throws ConfigException', function (): void {
    file_put_contents($this->tempDir . '/src/data/bad.yml', "invalid: yaml: content:\n  - broken\n    indentation");

    $config = new Config();

    // Invalid YAML may parse as a string or throw depending on the content
    // Use clearly broken YAML
    file_put_contents($this->tempDir . '/src/data/bad.yml', "key: value\n  bad indent: here\n    worse: there");

    expect(fn (): Data => new Data($config))->toThrow(App\Proton\Exceptions\ConfigException::class);
});

test('empty yaml data file does not crash', function (): void {
    $this->createDataFile('data.yml', ['title' => 'Site']);
    file_put_contents($this->tempDir . '/src/data/empty.yml', '');

    $config = new Config();
    $data   = new Data($config);

    // Should load without error, empty file produces no data
    expect($data->data['title'])->toBe('Site');
});

test('setPages makes pages available in env', function (): void {
    $this->createDataFile('data.yml', ['key' => 'value']);

    $config = new Config();
    $data   = new Data($config);

    $pages = [['url' => '/about/', 'title' => 'About']];
    $data->setPages($pages);

    expect($data->env['pages'])->toBe($pages);
});

test('yaml extension variants are supported', function (): void {
    $this->createDataFile('data.yml', ['from_yml' => true]);
    // Create a .yaml file manually
    file_put_contents($this->tempDir . '/src/data/extra.yaml', "from_yaml: true\n");

    $config = new Config();
    $data   = new Data($config);

    expect($data->data['from_yml'])->toBeTrue();
    expect($data->data['extra'])->toBe(['from_yaml' => true]);
});

// --- data files that describe the same part of the data ---
// The docs show three ways to write the same hierarchy: inside data.yml, in a
// file named after the key, and in a folder. Used together they must merge,
// and the result must not depend on the order the filesystem lists the files.

test('a named file and a folder with the same name are merged', function (): void {
    $this->createDataFile('blog.yml', ['title' => 'Blog']);
    $this->createDataFile('blog/post1.yml', ['name' => 'One']);
    $this->createDataFile('blog/post2.yml', ['name' => 'Two']);

    $data = new Data(new Config());

    expect($data->data['blog'])->toBe([
        'title' => 'Blog',
        'post1' => ['name' => 'One'],
        'post2' => ['name' => 'Two'],
    ]);
});

test('the same merge holds for names that sort the other way round', function (): void {
    foreach (['a', 'm', 'z', 'Blog', 'x-y', 'x_y', 'n1'] as $name) {
        $this->createDataFile("$name.yml", ['title' => $name]);
        $this->createDataFile("$name/child.yml", ['name' => 'Child']);
    }

    $data = new Data(new Config());

    foreach (['a', 'm', 'z', 'Blog', 'x-y', 'x_y', 'n1'] as $name) {
        expect($data->data[$name])->toBe(['title' => $name, 'child' => ['name' => 'Child']]);
    }
});

test('data.yml and a named file are merged and the named file wins', function (): void {
    $this->createDataFile('data.yml', ['site' => ['name' => 'From data', 'url' => 'https://example.com']]);
    $this->createDataFile('site.yml', ['name' => 'From site']);

    $data = new Data(new Config());

    expect($data->data['site'])->toBe(['name' => 'From site', 'url' => 'https://example.com']);
});

test('a file in a folder wins over a named file and over data.yml', function (): void {
    $this->createDataFile('data.yml', ['level1' => ['level2' => ['prop' => 'data', 'a' => 1]]]);
    $this->createDataFile('level1.yml', ['level2' => ['prop' => 'named', 'b' => 2]]);
    $this->createDataFile('level1/level2.yml', ['prop' => 'folder', 'c' => 3]);

    $data = new Data(new Config());

    expect($data->data['level1']['level2'])->toBe(['prop' => 'folder', 'a' => 1, 'b' => 2, 'c' => 3]);
});

test('a list from a more specific file replaces the list, it is not merged by position', function (): void {
    $this->createDataFile('data.yml', ['site' => ['tags' => ['a', 'b', 'c']]]);
    $this->createDataFile('site.yml', ['tags' => ['x']]);

    $data = new Data(new Config());

    expect($data->data['site']['tags'])->toBe(['x']);
});

test('a folder can extend a key that data.yml holds as plain text', function (): void {
    $this->createDataFile('data.yml', ['blog' => 'plain text']);
    $this->createDataFile('blog/post1.yml', ['name' => 'One']);

    $data = new Data(new Config());

    expect($data->data['blog'])->toBe(['post1' => ['name' => 'One']]);
});

test('data.json and data.yml are merged at the root', function (): void {
    $this->createJsonDataFile('data.json', ['title' => 'From json', 'json' => true]);
    $this->createDataFile('data.yml', ['title' => 'From yml', 'yml' => true]);

    $data = new Data(new Config());

    expect($data->data['json'])->toBeTrue();
    expect($data->data['yml'])->toBeTrue();
    expect($data->data['title'])->toBe('From yml');
});

test('an empty data file does not remove the data of another file', function (): void {
    $this->createDataFile('data.yml', ['blog' => ['title' => 'Blog']]);
    file_put_contents($this->tempDir . '/src/data/blog.yml', '');

    $data = new Data(new Config());

    expect($data->data['blog'])->toBe(['title' => 'Blog']);
});
