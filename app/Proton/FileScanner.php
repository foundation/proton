<?php

declare(strict_types=1);

namespace App\Proton;

// ---------------------------------------------------------------------------------
// Proton FileScanner — Pure PHP file watcher using mtime polling
//
// A file's time has whole seconds, so a file that is saved twice within one second
// keeps its time. For a file that was saved in the last few seconds the scanner
// also compares the content. Older files are compared by their time only, so a
// scan does not read the whole site.
//
// Every path is reported with forward slashes, as proton.yml writes them. On
// Windows the folders below a watched folder come back with backslashes.
// ---------------------------------------------------------------------------------
class FileScanner
{
    public const EVENT_FILE_CREATED = 'fileCreated';
    public const EVENT_FILE_UPDATED = 'fileUpdated';
    public const EVENT_FILE_DELETED = 'fileDeleted';

    /**
     * Seconds. A file saved this recently can be saved again without a change
     * of its time. One second is the minimum; the rest allows for a coarse
     * file system clock.
     */
    protected const RECENT_SECONDS = 2;

    /** @var array<string, int> path => mtime */
    protected array $mtimes = [];

    /** @var array<string, string> path => content hash, only for recently saved files */
    protected array $hashes = [];

    /**
     * @param string[] $paths     the folders to watch
     * @param string   $separator the separator of the system; a test can set it
     */
    public function __construct(
        protected array $paths,
        protected string $separator = DIRECTORY_SEPARATOR,
    ) {
    }

    /**
     * Build the initial mtime snapshot.
     */
    public function snapshot(): void
    {
        $now          = $this->now();
        $this->mtimes = $this->buildMtimeMap();
        $this->hashes = [];

        foreach ($this->mtimes as $path => $mtime) {
            if ($this->isRecent($mtime, $now)) {
                $this->hashes[$path] = $this->hash($path);
            }
        }
    }

    /**
     * Scan for changes since the last snapshot/scan.
     *
     * @return array<int, array{type: string, path: string}>
     */
    public function scan(): array
    {
        // Read the clock first: a file saved while the scan runs then counts as recent
        $now     = $this->now();
        $current = $this->buildMtimeMap();
        $changes = [];
        $hashes  = [];

        // Check for new or updated files
        foreach ($current as $path => $mtime) {
            $recent    = $this->isRecent($mtime, $now);
            $knownHash = $this->hashes[$path] ?? null;
            $sameTime  = ($this->mtimes[$path] ?? null) === $mtime;

            // The content is read only when it can tell something the time cannot
            $hash = null;
            if ($recent) {
                $hash = $hashes[$path] = $this->hash($path);
            } elseif ($sameTime && $knownHash !== null) {
                // No longer recent: compare the content one last time
                $hash = $this->hash($path);
            }

            if (!isset($this->mtimes[$path])) {
                $changes[] = ['type' => self::EVENT_FILE_CREATED, 'path' => $path];
            } elseif (!$sameTime || ($knownHash !== null && $hash !== $knownHash)) {
                $changes[] = ['type' => self::EVENT_FILE_UPDATED, 'path' => $path];
            }
        }

        // Check for deleted files
        foreach (array_keys($this->mtimes) as $path) {
            if (!isset($current[$path])) {
                $changes[] = ['type' => self::EVENT_FILE_DELETED, 'path' => $path];
            }
        }

        $this->mtimes = $current;
        $this->hashes = $hashes;

        return $changes;
    }

    /**
     * Can this file be saved again without a change of its time?
     */
    protected function isRecent(int $mtime, int $now): bool
    {
        return $mtime >= $now - self::RECENT_SECONDS;
    }

    /**
     * A hash of the content. Empty when the file cannot be read, for example
     * because it was deleted after the scan listed it.
     */
    protected function hash(string $path): string
    {
        return (string)@hash_file('xxh3', $path);
    }

    /**
     * The time now, in whole seconds. A method of its own so a test can set it.
     */
    protected function now(): int
    {
        return time();
    }

    /**
     * Build a map of file path => mtime for all watched paths.
     *
     * @return array<string, int>
     */
    protected function buildMtimeMap(): array
    {
        $map = [];

        foreach ($this->paths as $watchPath) {
            if (!is_dir($watchPath)) {
                continue;
            }

            $directory = new \RecursiveDirectoryIterator($watchPath);
            $directory->setFlags(\RecursiveDirectoryIterator::SKIP_DOTS);
            $iterator = new \RecursiveIteratorIterator($directory);

            foreach ($iterator as $info) {
                // Skip dot files (matching existing convention)
                if (str_starts_with((string)$info->getFilename(), '.')) {
                    continue;
                }

                if ($info->isFile()) {
                    $map[Path::forwardSlashes($info->getPathname(), $this->separator)] = $info->getMTime();
                }
            }
        }

        return $map;
    }
}
