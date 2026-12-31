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

function freePort(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $name   = (string)stream_socket_get_name($socket, false);
    fclose($socket);

    return (int)substr((string)strrchr($name, ':'), 1);
}

function startServer(string $docRoot): DevServer
{
    $server = new DevServer($docRoot, freePort());
    ob_start();
    $server->start();
    ob_end_clean();

    return $server;
}

function makeDocRoot(): string
{
    $root = sys_get_temp_dir() . '/proton_server_' . uniqid();
    mkdir($root . '/dist', 0777, true);
    file_put_contents($root . '/dist/index.html', '<html><body><p>Home</p></body></html>');

    return $root;
}

function removeDocRoot(string $root): void
{
    App\Proton\FilesystemManager::removeDirectory($root);
}

// `php -S` writes a log line for every request. Nothing read that log, so the
// pipe filled up after about 690 requests and the server stopped answering.
// The live reload script polls twice a second, so that took about six minutes.
test('the server keeps answering when its log is drained', function (): void {
    $root   = makeDocRoot();
    $server = startServer($root . '/dist');

    try {
        $context  = stream_context_create(['http' => ['timeout' => 2]]);
        $answered = 0;
        for ($i = 1; $i <= 1200; $i++) {
            if (@file_get_contents("http://localhost:{$server->port}/__reload", false, $context) === false) {
                break;
            }
            $answered++;
            if ($i % 50 === 0) {
                $server->drainOutput();
            }
        }

        expect($answered)->toBe(1200);
    } finally {
        $server->stop();
        removeDocRoot($root);
    }
});

test('drainOutput does nothing before the server is started', function (): void {
    $server = new DevServer('dist', 8123);
    $server->drainOutput();

    expect($server->process->isStarted())->toBeFalse();
});

function rawRequest(int $port, string $path): string
{
    $socket = fsockopen('localhost', $port, $errno, $error, 2);
    if ($socket === false) {
        return '';
    }
    fwrite($socket, "GET $path HTTP/1.0\r\nHost: localhost\r\n\r\n");
    stream_set_timeout($socket, 2);
    $response = (string)stream_get_contents($socket);
    fclose($socket);

    return $response;
}

test('the server adds the live reload script to HTML pages', function (): void {
    $root   = makeDocRoot();
    $server = startServer($root . '/dist');

    try {
        $response = rawRequest($server->port, '/');

        expect($response)->toContain('<p>Home</p>');
        expect($response)->toContain('/__reload');
    } finally {
        $server->stop();
        removeDocRoot($root);
    }
});

test('the server does not serve HTML files from outside its folder', function (): void {
    $root = makeDocRoot();
    file_put_contents($root . '/secret.html', '<p>SECRET</p>');
    $server = startServer($root . '/dist');

    try {
        expect(rawRequest($server->port, '/../secret.html'))->not->toContain('SECRET');
        expect(rawRequest($server->port, '/%2e%2e/secret.html'))->not->toContain('SECRET');
        expect(rawRequest($server->port, '/sub/../../secret.html'))->not->toContain('SECRET');
    } finally {
        $server->stop();
        removeDocRoot($root);
    }
});
