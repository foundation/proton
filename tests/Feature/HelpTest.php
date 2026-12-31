<?php

use Symfony\Component\Process\Process;

function runProton(string ...$args): Process
{
    $process = new Process([PHP_BINARY, dirname(__DIR__, 2) . '/proton', ...$args]);
    $process->run();

    return $process;
}

test('help lists the proton commands', function (): void {
    $process = runProton('help');

    expect($process->getExitCode())->toBe(0);
    expect($process->getOutput())->toContain('Available Commands:');
    expect($process->getOutput())->toContain('watch');
});

test('help <command> describes that command', function (): void {
    $process = runProton('help', 'build');

    expect($process->getExitCode())->toBe(0);
    expect($process->getOutput())->toContain('Build all pages');
    expect($process->getOutput())->toContain('--clean');
});

test('<command> --help describes that command', function (): void {
    $process = runProton('build', '--help');

    expect($process->getExitCode())->toBe(0);
    expect($process->getOutput())->toContain('Build all pages');
    expect($process->getOutput())->toContain('--clean');
});

test('<command> --help works next to options of that command', function (): void {
    $process = runProton('build', '--clean', '--help');

    expect($process->getExitCode())->toBe(0);
    expect($process->getOutput())->toContain('Build all pages');
});
