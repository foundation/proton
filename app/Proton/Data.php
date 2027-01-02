<?php

declare(strict_types=1);

namespace App\Proton;

use App\Proton\Exceptions\ConfigException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/** @phpstan-type DataArray array<string, mixed> */

// ---------------------------------------------------------------------------------
// Proton Configuration
// ---------------------------------------------------------------------------------
class Data
{
    public const DEFAULTDATA = 'data';

    /** @var array<string, mixed> */
    public array $data = [];
    /** @var array<string, mixed> */
    public array $env  = [];
    public string $dir;
    public string $domain;

    public function __construct(Config $config)
    {
        $this->dir    = $config->settings->paths->data;
        $this->domain = $config->settings->domain;
        $this->initData();
    }

    public function dump(): void
    {
        print_r($this->data);
    }

    public function refresh(): void
    {
        $this->data = [];
        $this->env  = [];
        $this->initData();
    }

    private function initData(): void
    {
        $this->initDataFiles();
        $this->initEnvData();
    }

    private function initEnvData(): void
    {
        $this->env = [
            'environment' => getenv('PROTON_ENV') ?: 'development',
            'build_time'  => time(),
            'domain'      => rtrim($this->domain, '/'),
        ];
    }

    private function initDataFiles(): void
    {
        $directory = new \RecursiveDirectoryIterator($this->dir);
        $directory->setFlags(\RecursiveDirectoryIterator::SKIP_DOTS);
        $iterator = new \RecursiveIteratorIterator($directory);

        $files = [];
        foreach ($iterator as $file) {
            // Skip dot files and unsupported extensions
            if (!str_starts_with((string)$file->getFilename(), '.') && $this->isSupportedDataFile($file)) {
                $files[] = $file;
            }
        }

        // The filesystem lists files in no fixed order. Sort them so that the
        // result is the same on every machine.
        usort($files, $this->compareDataFiles(...));

        foreach ($files as $file) {
            $this->mergeDataFile($file);
        }
    }

    /**
     * Order data files from general to specific: the default data file, then
     * files in the data folder, then files in subfolders. Files are merged in
     * this order, so where two files set the same value the more specific
     * file wins.
     */
    private function compareDataFiles(\SplFileInfo $a, \SplFileInfo $b): int
    {
        $pathA = $this->getDataPath($a);
        $pathB = $this->getDataPath($b);

        return [$pathA !== self::DEFAULTDATA, substr_count($pathA, DIRECTORY_SEPARATOR), $a->getPathname()]
            <=> [$pathB !== self::DEFAULTDATA, substr_count($pathB, DIRECTORY_SEPARATOR), $b->getPathname()];
    }

    private function isSupportedDataFile(\SplFileInfo $file): bool
    {
        return in_array(strtolower($file->getExtension()), ['yml', 'yaml', 'json'], true);
    }

    /**
     * @return array<string, mixed>
     */
    private function parseDataFile(\SplFileInfo $file): array
    {
        $path = $file->getPathname();
        $ext  = strtolower($file->getExtension());

        if ($ext === 'json') {
            $contents = file_get_contents($path);
            if ($contents === false) {
                throw new ConfigException("Failed to read data file '$path'");
            }
            $data = json_decode($contents, true);
            if (!is_array($data)) {
                throw new ConfigException("Failed to parse JSON data file '$path': " . json_last_error_msg());
            }

            return $data;
        }

        try {
            $data = Yaml::parseFile($path);
        } catch (ParseException $e) {
            throw new ConfigException("Failed to parse data file '$path': " . $e->getMessage(), 0, $e);
        }

        return is_array($data) ? $data : [];
    }

    private function mergeDataFile(\SplFileInfo $file): void
    {
        $fileData = $this->parseDataFile($file);
        $dataPath = $this->getDataPath($file);

        // If default data file, add it to root of data
        if (self::DEFAULTDATA === $dataPath) {
            $this->data = self::mergeData($this->data, $fileData);

            return;
        }

        // Get hierarchy of the data path
        $parts = explode(DIRECTORY_SEPARATOR, $dataPath);

        // Dynamically setup the same heirarchy in the data
        $node = &$this->data;
        foreach ($parts as $key) {
            // A more general file may hold plain text or a list here
            if (!isset($node[$key]) || !is_array($node[$key])) {
                $node[$key] = [];
            }
            $node = &$node[$key];
        }
        $node = self::mergeData($node, $fileData);
        unset($node);
    }

    /**
     * Merge the data of a more specific file into what is already loaded.
     * Maps are merged key by key. Any other value, a list included, is replaced.
     *
     * @param array<mixed> $base
     * @param array<mixed> $over
     *
     * @return array<mixed>
     */
    private static function mergeData(array $base, array $over): array
    {
        if ($over === []) {
            return $base;
        }

        if ($base === [] || array_is_list($base) || array_is_list($over)) {
            return $over;
        }

        foreach ($over as $key => $value) {
            $base[$key] = is_array($value) && isset($base[$key]) && is_array($base[$key])
                ? self::mergeData($base[$key], $value)
                : $value;
        }

        return $base;
    }

    // Generate the path heirarchy for the data based on the heirarchy of the file path
    public function getDataPath(\SplFileInfo $file): string
    {
        // Remove the data folder name from the path
        $dirLength = strlen($this->dir) + 1; // The length of the data folder name + 1
        $dataPath  = substr_replace($file->getPathname(), '', 0, $dirLength);

        // Remove the extension
        $extLength = strlen($file->getExtension()) + 1;

        return substr_replace($dataPath, '', $extLength * -1, $extLength);
    }

    /**
     * @param array<int, array<string, mixed>> $pages
     */
    public function setPages(array $pages): void
    {
        $this->env['pages'] = $pages;
    }

    /**
     * @param array<string, mixed> $pageData
     *
     * @return array<string, mixed>
     */
    public function generatePageData(array $pageData): array
    {
        return [
            'data'   => $this->data,
            'proton' => $this->env,
            'page'   => $pageData,
        ];
    }
}
