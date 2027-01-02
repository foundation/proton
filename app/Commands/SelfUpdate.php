<?php

declare(strict_types=1);

namespace App\Commands;

use Humbug\SelfUpdate\Updater as PharUpdater;
use LaravelZero\Framework\Commands\Command;
use LaravelZero\Framework\Components\Updater\Updater;

// ---------------------------------------------------------------------------------
// Proton Self-Update
// ---------------------------------------------------------------------------------
// Takes the place of Laravel Zero's own self-update command, which has the same
// name. That command prints its result after the PHAR has been replaced. By
// then PHP cannot load another class from the PHAR: it reads the new file at
// the places of the old one. The update worked, but the command ended with an
// error and no message.
class SelfUpdate extends Command
{
    /**
     * The signature of the command.
     *
     * @var string
     */
    protected $signature = 'self-update';

    /**
     * The description of the command.
     *
     * @var string
     */
    protected $description = 'Update Proton to the latest version';

    /**
     * Only the PHAR can update itself, so the command is listed only there.
     */
    #[\Override]
    public function isHidden(): bool
    {
        return \Phar::running() === '';
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $updater = $this->updater();
        if (!$updater instanceof PharUpdater) {
            $this->error('self-update only works in the PHAR build of Proton.');

            return self::FAILURE;
        }

        $this->output->title('Checking for a new version...');

        if (!$updater->hasUpdate()) {
            $this->output->success(
                $updater->getNewVersion()
                    ? 'You have the latest version installed.'
                    : 'There are no stable versions available.'
            );

            return self::SUCCESS;
        }

        $old = $updater->getOldVersion();
        $new = $updater->getNewVersion();

        // Say everything now: after the update nothing more can be loaded.
        $this->line("Updating from $old to $new...");

        $updater->update();
        $this->finish("Updated from version $old to $new.");

        return self::SUCCESS;
    }

    /**
     * The updater that Laravel Zero sets up for the PHAR, or null outside it.
     */
    protected function updater(): ?PharUpdater
    {
        if (!$this->laravel->bound(Updater::class)) {
            return null;
        }

        // Laravel Zero's wrapper can only update and print. Use the updater inside it.
        return (fn (): PharUpdater => $this->updater)->call($this->laravel->make(Updater::class));
    }

    /**
     * Write the last line and stop. The PHAR on disk is now the new version,
     * so this must not use any class that is not loaded yet.
     *
     * @SuppressWarnings("PHPMD.ExitExpression")
     */
    protected function finish(string $message): void
    {
        fwrite(STDOUT, PHP_EOL . ' [OK] ' . $message . PHP_EOL . PHP_EOL);

        exit(0);
    }
}
