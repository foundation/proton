<?php

declare(strict_types=1);

namespace App\Commands;

use App\Proton\Config;
use App\Proton\FilesystemManager;
use App\Proton\TerminalCommand;
use LaravelZero\Framework\Commands\Command;

class Init extends Command
{
    /**
     * The signature of the command.
     *
     * @var string
     */
    protected $signature = 'init

                            {--config : Init a config file with default values (optional)}
                            {--template= : Clone a Proton template via `sites` or Github *.git URL (optional)}';

    /**
     * The description of the command.
     *
     * @var string
     */
    protected $description = 'Create the folders needed to build with proton';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $config    = app(Config::class);
        $fsManager = app(FilesystemManager::class);

        $templateOption = $this->option('template');
        if (is_string($templateOption)) {
            $clone = Config::SITES_TEMPLATE;
            if ($templateOption !== 'sites') {
                $clone = $templateOption;
            }
            if (preg_match("/^http\S+git$/", $clone)) {
                // The template is cloned into this folder and its .git folder is then
                // removed. In a folder with content, that could be the user's own .git.
                if (!$this->currentFolderIsEmpty()) {
                    $this->error('The current folder is not empty. Run `proton init --template` in an empty folder.');

                    return self::FAILURE;
                }

                $this->info("Cloning $clone");
                // A list, so the URL is one argument for git and never passes
                // through a shell. `--` stops git from reading it as an option.
                $process = new TerminalCommand(['git', 'clone', '--', $clone, '.']);
                $process->start();

                if (!$process->isSuccessful()) {
                    $this->error("Could not clone $clone");

                    return self::FAILURE;
                }

                FilesystemManager::removeDirectory('.git');
            }
        }

        // Create config file
        if ($this->option('config')) {
            $this->info('Initiating Proton config');
            if (!$config->initConfigFile()) {
                $this->info('Config already exists');
            }
            $this->info('Configuration:');
            $config->dump();
        }

        // Setup Folders
        $this->info('Initiating Proton Folders');
        $fsManager->initPaths();
        $this->info('Folders Created:');
        $fsManager->printPaths();

        $this->info('Init Complete');

        return self::SUCCESS;
    }

    private function currentFolderIsEmpty(): bool
    {
        $entries = scandir('.');

        return $entries !== false && array_diff($entries, ['.', '..']) === [];
    }
}
