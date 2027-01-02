<?php

use Tests\Helpers\TestFixtures;

uses(TestFixtures::class);

beforeEach(function (): void {
    $this->setUpTempProject();
});

afterEach(function (): void {
    $this->tearDownTempProject();
});

test('init command creates folders', function (): void {
    // Remove a directory to verify init recreates it
    rmdir($this->tempDir . '/src/macros');

    $this->artisan('init')
         ->expectsOutputToContain('Init Complete')
         ->assertExitCode(0);

    expect(is_dir($this->tempDir . '/src/macros'))->toBeTrue();
});

test('init with config flag creates config file', function (): void {
    $this->artisan('init', ['--config' => true])
         ->expectsOutputToContain('Initiating Proton config')
         ->assertExitCode(0);

    expect(file_exists($this->tempDir . '/proton.yml'))->toBeTrue();
});

test('init with config flag reports existing config', function (): void {
    $this->createConfigFile(['domain' => 'https://test.com']);

    $this->artisan('init', ['--config' => true])
         ->expectsOutputToContain('Config already exists')
         ->assertExitCode(0);
});

// `init --template` clones into the current folder and then removes the
// template's .git folder. It must never remove a .git folder that was already there.
test('init with template refuses a folder that is not empty and keeps its .git', function (): void {
    mkdir($this->tempDir . '/.git');
    file_put_contents($this->tempDir . '/.git/HEAD', 'ref: refs/heads/main');

    $this->artisan('init', ['--template' => 'https://example.com/template.git'])
         ->expectsOutputToContain('not empty')
         ->assertExitCode(1);

    expect(file_exists($this->tempDir . '/.git/HEAD'))->toBeTrue();
});

test('init with template stops when the clone fails', function (): void {
    $empty = $this->tempDir . '/empty';
    mkdir($empty);
    chdir($empty);

    // Nothing listens on this port, so the clone fails at once without a network.
    // The buffer keeps git's own error text out of the test output.
    ob_start();
    $this->artisan('init', ['--template' => 'http://127.0.0.1:9/template.git'])
         ->expectsOutputToContain('Could not clone')
         ->assertExitCode(1)
         ->run();
    ob_end_clean();

    expect(is_dir($empty . '/src'))->toBeFalse();
});

// The template URL is one argument for git. It must never reach a shell, where
// `;`, `${IFS}` and `#` in a URL would run other commands as the user.
test('init with template does not run shell commands that are inside the URL', function (): void {
    $empty = $this->tempDir . '/empty';
    mkdir($empty);
    chdir($empty);

    ob_start();
    $this->artisan('init', ['--template' => 'http://127.0.0.1:9/x;touch${IFS}INJECTED;#git'])
         ->expectsOutputToContain('Could not clone')
         ->assertExitCode(1)
         ->run();
    ob_end_clean();

    expect(file_exists($empty . '/INJECTED'))->toBeFalse()
        ->and(is_dir($empty . '/src'))->toBeFalse();
});
