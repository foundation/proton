<?php

declare(strict_types=1);

namespace App\Proton;

use App\Proton\Exceptions\FilesystemException;
use App\Proton\Settings\Paths;

class FilesystemManager
{
    public Paths $paths;

    /**
     * @param string $separator the separator of the system; a test can set it
     */
    public function __construct(Config $config, protected string $separator = DIRECTORY_SEPARATOR)
    {
        $this->paths = $config->settings->paths;
    }

    public function printPaths(): void
    {
        foreach ($this->getPathMap() as $name => $path) {
            echo "\t[$name] => $path" . PHP_EOL;
        }
    }

    /**
     * @return array<int, string>
     */
    public function getAllFiles(string $path, bool $includeDotFiles = false): array
    {
        $directory = new \RecursiveDirectoryIterator($path);
        $directory->setFlags(\RecursiveDirectoryIterator::SKIP_DOTS);
        $iterator = new \RecursiveIteratorIterator($directory);
        $files    = [];
        // The length of the pages folder name + /
        $dirLength = strlen($path) + 1;
        foreach ($iterator as $info) {
            // Skip dot files unless explicitly included
            if ($includeDotFiles || !str_starts_with((string)$info->getFilename(), '.')) {
                // Remove the pages folder name from the file name
                $name    = substr_replace($info->getPathname(), '', 0, $dirLength);
                $files[] = Path::forwardSlashes($name, $this->separator);
            }
        }

        return $files;
    }

    public function pathsExist(): bool
    {
        foreach ($this->getPathMap() as $name => $path) {
            if ('dist' === $name) {
                continue;
            }
            if (!file_exists($path)) {
                return false;
            }
        }

        return true;
    }

    public function deleteFromDist(string $path): bool
    {
        $filepath = $this->paths->dist . DIRECTORY_SEPARATOR . $path;
        if (file_exists($filepath)) {
            return unlink($filepath);
        }

        return true;
    }

    /**
     * Remove a folder inside dist when it has no files left. The dist folder
     * itself is never removed.
     */
    public function removeEmptyDistFolder(string $path): bool
    {
        $path = trim($path, '/' . DIRECTORY_SEPARATOR);
        if ($path === '' || $path === '.') {
            return false;
        }

        $folder  = $this->paths->dist . DIRECTORY_SEPARATOR . $path;
        $entries = is_dir($folder) ? scandir($folder) : false;
        if ($entries === false || array_diff($entries, ['.', '..']) !== []) {
            return false;
        }

        return rmdir($folder);
    }

    public function pathChecker(): bool
    {
        if ($this->pathsExist()) {
            return true;
        }
        throw new FilesystemException('Not all required paths exist to build site. You can run `proton init` to ensure everything is setup.');
    }

    public function initPaths(): void
    {
        foreach ($this->getPathMap() as $path) {
            if (!file_exists($path) && !mkdir($path, 0777, true)) {
                throw new FilesystemException("Failed to create directory: $path");
            }
        }
    }

    public function cleanupDist(): void
    {
        self::removeDirectory($this->paths->dist);
    }

    public function clearCache(): void
    {
        self::removeDirectory(PageManager::CACHEDIR);
    }

    public static function removeDirectory(string $dir): void
    {
        if (file_exists($dir)) {
            $directory = new \RecursiveDirectoryIterator($dir);
            $directory->setFlags(\RecursiveDirectoryIterator::SKIP_DOTS);
            $iterator = new \RecursiveIteratorIterator($directory, \RecursiveIteratorIterator::CHILD_FIRST);

            foreach ($iterator as $info) {
                if ($info->isDir()) {
                    rmdir($info->getPathname());
                } else {
                    unlink($info->getPathname());
                }
            }
            rmdir($dir);
        }
    }

    public static function getDirectorySize(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }

        $size       = 0;
        $directory  = new \RecursiveDirectoryIterator($dir);
        $directory->setFlags(\RecursiveDirectoryIterator::SKIP_DOTS);
        $iterator   = new \RecursiveIteratorIterator($directory);

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += $file->getSize();
            }
        }

        return $size;
    }

    /**
     * @return array<string, string>
     */
    private function getPathMap(): array
    {
        return [
            'dist'     => $this->paths->dist,
            'assets'   => $this->paths->assets,
            'data'     => $this->paths->data,
            'layouts'  => $this->paths->layouts,
            'macros'   => $this->paths->macros,
            'pages'    => $this->paths->pages,
            'partials' => $this->paths->partials,
            'watch'    => $this->paths->watch,
        ];
    }
}
