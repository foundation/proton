<?php

use App\Proton\TerminalCommand;
use Tests\Helpers\TestFixtures;

uses(TestFixtures::class);

beforeEach(function (): void {
    $this->setUpTempProject();
});

afterEach(function (): void {
    $this->tearDownTempProject();
});

test('a command given as a list passes each argument as it is, without a shell', function (): void {
    $argument = 'a;touch${IFS}INJECTED;#b';
    $command  = new TerminalCommand([PHP_BINARY, '-r', 'echo $argv[1];', $argument]);

    ob_start();
    $command->start();
    $output = ob_get_clean();

    expect($output)->toBe($argument)
        ->and($command->isSuccessful())->toBeTrue()
        ->and(file_exists($this->tempDir . '/INJECTED'))->toBeFalse();
});

test('a command given as text runs in a shell, as npmBuild needs', function (): void {
    $command = new TerminalCommand('echo one && echo two');

    ob_start();
    $command->start();
    $output = ob_get_clean();

    expect($output)->toContain('one')->toContain('two')
        ->and($command->isSuccessful())->toBeTrue();
});
