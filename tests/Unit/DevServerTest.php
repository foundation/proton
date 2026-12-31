<?php

use App\Proton\DevServer;
use App\Proton\Exceptions\BuildException;

test('uses the bundled router script when it is a real file', function (): void {
    $server = new DevServer('dist', 8123);

    expect($server->router)->toBe(realpath(__DIR__ . '/../../app/bin/router.php'));
    expect($server->process->getCommandLine())->toContain('router.php');
});

// Inside the PHAR the router lives at a phar:// path, which realpath() cannot
// resolve and a separate `php -S` process cannot read. A file:// URL has the
// same property, so it stands in for the PHAR path here.
test('copies the router script to disk when its path is not a real file', function (): void {
    $source = 'file://' . realpath(__DIR__ . '/../../app/bin/router.php');
    expect(realpath($source))->toBeFalse();

    $server = new DevServer('dist', 8123, $source);

    expect($server->router)->not->toBe('');
    expect(is_file($server->router))->toBeTrue();
    expect(file_get_contents($server->router))->toBe(file_get_contents($source));
    expect($server->process->getCommandLine())->toContain($server->router);

    $server->stop();

    expect(file_exists($server->router))->toBeFalse();
});

test('fails clearly when the router script cannot be read', function (): void {
    new DevServer('dist', 8123, '/no/such/router.php');
})->throws(BuildException::class);
