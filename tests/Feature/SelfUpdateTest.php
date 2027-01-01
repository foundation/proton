<?php

use App\Commands\SelfUpdate;
use Humbug\SelfUpdate\Updater as PharUpdater;
use Illuminate\Contracts\Console\Kernel;
use LaravelZero\Framework\Components\Updater\Updater;

// The updater replaces the PHAR that is running. After that, PHP cannot load
// another class from it: it reads the new file at the places of the old one.
// So the command says all it has to say before the swap, and after it writes
// one plain line and stops.

/**
 * An updater that downloads nothing and records whether it was asked to update.
 */
function fakeUpdater(?string $old, string|false|null $new): PharUpdater
{
    return new class($old, $new) extends PharUpdater {
        public int $updates = 0;

        public function __construct(?string $old, string|false|null $new)
        {
            $this->oldVersion = $old;
            $this->newVersion = $new;
        }

        public function hasUpdate(): bool
        {
            return !empty($this->newVersion) && $this->newVersion !== $this->oldVersion;
        }

        public function update(): bool
        {
            $this->updates++;

            return true;
        }
    };
}

/**
 * Register a self-update command that records its last line and does not end the test run.
 */
function selfUpdateWith(object $test, PharUpdater $updater): SelfUpdate
{
    $command = new class extends SelfUpdate {
        /** @var string[] */
        public array $finished = [];

        protected function finish(string $message): void
        {
            $this->finished[] = $message;
        }
    };

    (function () use ($updater, $command): void {
        $this->app->singleton(Updater::class, fn (): Updater => new Updater($updater));
        $this->app->make(Kernel::class)->registerCommand($command);
    })->call($test);

    return $command;
}

test('self-update outside the PHAR says that it cannot update', function (): void {
    $this->artisan('self-update')
        ->expectsOutputToContain('only works in the PHAR')
        ->assertExitCode(1);
});

test('self-update is not in the command list outside the PHAR', function (): void {
    expect(new SelfUpdate()->isHidden())->toBeTrue();
});

test('self-update says so when the latest version is installed', function (): void {
    $updater = fakeUpdater('v1.2.0', 'v1.2.0');
    $command = selfUpdateWith($this, $updater);

    $this->artisan('self-update')
        ->expectsOutputToContain('You have the latest version installed.')
        ->assertExitCode(0);

    expect($updater->updates)->toBe(0);
    expect($command->finished)->toBe([]);
});

test('self-update says so when no version can be found', function (): void {
    $updater = fakeUpdater('v1.2.0', false);
    selfUpdateWith($this, $updater);

    $this->artisan('self-update')
        ->expectsOutputToContain('There are no stable versions available.')
        ->assertExitCode(0);

    expect($updater->updates)->toBe(0);
});

test('self-update names both versions before it replaces the PHAR, then ends with one plain line', function (): void {
    $updater = fakeUpdater('v1.2.0', 'v1.3.0');
    $command = selfUpdateWith($this, $updater);

    $this->artisan('self-update')
        ->expectsOutputToContain('Updating from v1.2.0 to v1.3.0')
        ->assertExitCode(0);

    expect($updater->updates)->toBe(1);
    expect($command->finished)->toBe(['Updated from version v1.2.0 to v1.3.0.']);
});
