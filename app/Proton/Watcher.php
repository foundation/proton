<?php

declare(strict_types=1);

namespace App\Proton;

// ---------------------------------------------------------------------------------
// Proton Watcher
// ---------------------------------------------------------------------------------
class Watcher
{
    protected bool $running = true;

    /** Debounce wait in microseconds (200ms) */
    protected int $debounceInterval = 200_000;

    /** Poll interval in microseconds (500ms) */
    protected int $pollInterval = 500_000;

    public function __construct(
        protected Output $output,
        protected Config $config,
        protected Builder $builder,
        protected FilesystemManager $fsManager,
        protected FileScanner $scanner,
        protected DevServer $server,
    ) {
        $this->installSignalHandlers();
    }

    public function watch(): void
    {
        // Initial build
        $this->builder->clean(true);
        $this->builder->build();

        // Start the dev server
        $this->output->info('Starting Server...');
        $this->server->start();

        // Take initial snapshot after build
        $this->scanner->snapshot();

        $this->output->info('Watching...');

        try {
            while ($this->running) {
                $this->dispatchSignals();
                $this->server->drainOutput();

                $changes = $this->scanner->scan();

                if ($changes !== []) {
                    // Debounce: wait and re-scan until stable
                    $changes = $this->debounce($changes);
                    if ($this->rebuild($changes)) {
                        $this->server->notifyRebuild();
                    }
                }

                usleep($this->pollInterval);
            }
        } finally {
            $this->output->info('Stopping server...');
            $this->server->stop();
        }
    }

    /**
     * Rebuild for a batch of changes. A failed build, such as a template with
     * a syntax error, is reported and the watcher keeps running.
     *
     * @param array<int, array{type: string, path: string}> $changes
     */
    protected function rebuild(array $changes): bool
    {
        try {
            $this->processBatch($changes);
        } catch (\Throwable $e) {
            $this->output->error('Build failed: ' . $e->getMessage());
            $this->output->info('Still watching. Fix the error and save the file again.');

            return false;
        }

        return true;
    }

    /**
     * Debounce: after detecting changes, wait and re-scan until no new changes appear.
     *
     * @param array<int, array{type: string, path: string}> $initial
     *
     * @return array<int, array{type: string, path: string}>
     */
    protected function debounce(array $initial): array
    {
        $all  = [];
        $seen = [];

        // Collect initial changes
        foreach ($initial as $change) {
            $key = $change['type'] . ':' . $change['path'];
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $all[]      = $change;
            }
        }

        // Keep re-scanning until stable
        while (true) {
            usleep($this->debounceInterval);
            $more = $this->scanner->scan();

            if ($more === []) {
                break;
            }

            foreach ($more as $change) {
                $key = $change['type'] . ':' . $change['path'];
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $all[]      = $change;
                }
            }
        }

        return $all;
    }

    /**
     * Process a batch of changes, executing each rebuild action at most once.
     *
     * @param array<int, array{type: string, path: string}> $changes
     */
    protected function processBatch(array $changes): void
    {
        $needsDataRefresh = false;
        $needsPageCompile = false;
        $needsAssetCopy   = false;
        $needsSitemap     = false;
        $needsNpmBuild    = false;
        $deletedPages     = [];
        $deletedAssets    = [];

        foreach ($changes as $change) {
            $type = $change['type'];
            $path = $change['path'];

            if ($this->isDataPath($path)) {
                $needsDataRefresh = true;
                continue;
            }

            if ($type === FileScanner::EVENT_FILE_DELETED) {
                if ($this->isPagesPath($path)) {
                    $deletedPages[] = $path;
                    $needsSitemap   = true;
                } elseif ($this->isAssetsPath($path)) {
                    $deletedAssets[] = $path;
                } elseif ($this->isTemplatesPath($path)) {
                    $needsPageCompile = true;
                } else {
                    $needsNpmBuild = true;
                }
            } elseif ($type === FileScanner::EVENT_FILE_UPDATED) {
                if ($this->isAssetsPath($path)) {
                    $this->output->info("Asset Updated: $path");
                    $needsAssetCopy = true;
                } elseif ($this->isTemplatesPath($path)) {
                    $this->output->info("Template Updated: $path");
                    $needsPageCompile = true;
                } else {
                    $needsNpmBuild = true;
                }
            } elseif ($type === FileScanner::EVENT_FILE_CREATED) {
                if ($this->isAssetsPath($path)) {
                    $this->output->info("Asset Created: $path");
                    $needsAssetCopy = true;
                } elseif ($this->isTemplatesPath($path)) {
                    $this->output->info("Template Created: $path");
                    $needsPageCompile = true;
                    if ($this->isPagesPath($path)) {
                        $needsSitemap = true;
                    }
                } else {
                    $needsNpmBuild = true;
                }
            }
        }

        // Execute each action at most once
        if ($needsDataRefresh) {
            $this->output->info('Data changed, refreshing...');
            $this->builder->refreshData();
        }

        foreach ($deletedPages as $path) {
            $this->output->info("Page Deleted: $path");
            $this->deletePage($path);
        }

        foreach ($deletedAssets as $path) {
            $this->output->info("Asset Deleted: $path");
            $this->deleteAsset($path);
        }

        if ($needsAssetCopy) {
            $this->builder->copyAssets();
        }

        if ($needsPageCompile) {
            $this->builder->compilePages();
        }

        if ($needsSitemap) {
            $this->builder->buildSitemap();
        }

        if ($needsNpmBuild) {
            $this->builder->runNPMBuild();
        }
    }

    protected function installSignalHandlers(): void
    {
        if (!function_exists('pcntl_signal')) {
            return;
        }

        pcntl_signal(SIGINT, function (): void {
            $this->running = false;
        });
        pcntl_signal(SIGTERM, function (): void {
            $this->running = false;
        });
    }

    protected function dispatchSignals(): void
    {
        if (function_exists('pcntl_signal_dispatch')) {
            pcntl_signal_dispatch();
        }
    }

    protected function deleteAsset(string $path): void
    {
        // Assets keep their path below the assets folder when copied to dist
        $this->fsManager->deleteFromDist($this->relativeTo($path, $this->config->settings->paths->assets));
    }

    /**
     * Remove the built output of a deleted page. The output path follows the
     * same rules as the build (extension mapping and autoindex folders). An
     * `output` name set in the page's front matter is unknown once the file is gone.
     */
    protected function deletePage(string $path): void
    {
        $info    = pathinfo($this->relativeTo($path, $this->config->settings->paths->pages));
        $dirname = !isset($info['dirname']) || $info['dirname'] === '.' ? null : $info['dirname'];
        $ext     = $info['extension'] ?? null;

        $output = Page::buildOutputPath($info['filename'], $dirname, $ext, [], $this->config);
        $this->fsManager->deleteFromDist($output);

        // An autoindex page had a folder of its own; remove it when nothing is left in it
        if (Page::usesIndexFolder($info['filename'], $ext, $this->config)) {
            $this->fsManager->removeEmptyDistFolder(dirname($output));
        }
    }

    /**
     * The part of a watched file path below one of the configured folders.
     */
    protected function relativeTo(string $path, string $folder): string
    {
        $folder   = rtrim($folder, '/' . DIRECTORY_SEPARATOR);
        $position = strpos($path, $folder);
        if ($position === false) {
            return $path;
        }

        return ltrim(substr($path, $position + strlen($folder)), '/' . DIRECTORY_SEPARATOR);
    }

    protected function isInPath(string $path, string $pathKey): bool
    {
        return str_contains($path, $pathKey);
    }

    public function isDataPath(string $path): bool
    {
        return $this->isInPath($path, $this->config->settings->paths->data);
    }

    public function isAssetsPath(string $path): bool
    {
        return $this->isInPath($path, $this->config->settings->paths->assets);
    }

    public function isPagesPath(string $path): bool
    {
        return $this->isInPath($path, $this->config->settings->paths->pages);
    }

    public function isLayoutsPath(string $path): bool
    {
        return $this->isInPath($path, $this->config->settings->paths->layouts);
    }

    public function isPartialsPath(string $path): bool
    {
        return $this->isInPath($path, $this->config->settings->paths->partials);
    }

    public function isMacrosPath(string $path): bool
    {
        return $this->isInPath($path, $this->config->settings->paths->macros);
    }

    public function isTemplatesPath(string $path): bool
    {
        return
            $this->isDataPath($path)
            || $this->isLayoutsPath($path)
            || $this->isPagesPath($path)
            || $this->isMacrosPath($path)
            || $this->isPartialsPath($path);
    }
}
