<?php

declare(strict_types=1);

namespace App\Commands;

use App\Proton\AssetManager;
use App\Proton\Builder;
use App\Proton\Config;
use App\Proton\ConsoleOutput;
use App\Proton\Data;
use App\Proton\DevServer;
use App\Proton\FileScanner;
use App\Proton\FilesystemManager;
use App\Proton\PageManager;
use App\Proton\Watcher;
use LaravelZero\Framework\Commands\Command;

class Watch extends Command
{
    /**
     * The signature of the command.
     *
     * @var string
     */
    protected $signature = 'watch';

    /**
     * The description of the command.
     *
     * @var string
     */
    protected $description = 'Watch the template folders for changes and rebuild';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $output       = new ConsoleOutput($this, $this->getOutput()->isVerbose(), $this->getOutput()->isQuiet());
        $config       = app(Config::class);

        foreach ($config->removedSettings() as $name => $reason) {
            $this->warn("The `$name` setting is no longer used. $reason You can remove it from your config file.");
        }

        if ($config->settings->externalServer) {
            // Set before anything is built, so that the first build has the script too
            $config->writeLiveReloadIntoPages();
            $dist = $config->settings->paths->dist;
            $this->info("externalServer is on: the live reload script is written into the pages in `$dist`.");
            $this->info('Serve that folder with your own web server. Run `proton build` before you publish the site.');
        }

        $data         = app(Data::class);
        $fsManager    = app(FilesystemManager::class);
        $pageManager  = app(PageManager::class);
        $assetManager = app(AssetManager::class);

        $builder = new Builder($output, $config, $data, $fsManager, $pageManager, $assetManager);
        $scanner = new FileScanner([$config->settings->paths->watch]);
        $server  = new DevServer($config->settings->paths->dist, $config->settings->port);

        $watcher = new Watcher($output, $config, $builder, $fsManager, $scanner, $server);
        $watcher->watch();
    }
}
