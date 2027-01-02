<?php

declare(strict_types=1);

namespace App\Proton;

use App\Proton\Exceptions\ConfigException;
use App\Proton\Settings\Settings;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

class Config
{
    public const SITES_TEMPLATE = 'https://github.com/foundation/proton-sites-template.git';
    public const CONFIGFILES    = [
        'proton.yml',
        '.proton.yml',
    ];

    /**
     * Settings that Proton no longer reads, with the reason. A config file
     * that still has one keeps working; `proton watch` tells the user.
     */
    public const REMOVED_SETTINGS = [
        'devserver' => 'Proton always uses its built-in server.',
    ];

    public Settings $settings;

    /**
     * Where a built page asks whether the site was rebuilt. Null unless
     * `proton watch` runs with the `externalServer` setting on: `proton build`
     * never sets it, so a build has no live reload script in its pages.
     */
    public ?string $liveReloadEndpoint = null;

    /** @var array<string, string> */
    private readonly array $removedSettings;

    public function __construct()
    {
        $config = self::readConfigFile();

        $this->settings        = Settings::fromArray($config);
        $this->removedSettings = array_intersect_key(self::REMOVED_SETTINGS, $config);
    }

    /**
     * The removed settings that the config file still contains.
     *
     * @return array<string, string> setting name => why it is no longer used
     */
    public function removedSettings(): array
    {
        return $this->removedSettings;
    }

    /**
     * Make every HTML page that is written from now on carry the live reload
     * script, so that live reload works when another web server serves the pages.
     */
    public function writeLiveReloadIntoPages(): void
    {
        $this->liveReloadEndpoint = LiveReload::endpoint($this->settings->port);
    }

    public function initConfigFile(): bool
    {
        if (!$this->configFileExists()) {
            $yaml   = Yaml::dump($this->toArray($this->settings), 2, 4, Yaml::DUMP_OBJECT_AS_MAP);
            $result = file_put_contents(self::CONFIGFILES[0], $yaml);
            if ($result === false) {
                throw new ConfigException('Failed to write config file: ' . self::CONFIGFILES[0]);
            }

            return true;
        }

        return false;
    }

    public function configFileExists(): bool
    {
        return array_any(self::CONFIGFILES, fn (string $configFile): bool => file_exists($configFile));
    }

    public function dump(): void
    {
        print_r($this->settings);
    }

    public static function getSettings(): Settings
    {
        return Settings::fromArray(self::readConfigFile());
    }

    /**
     * @return array<string, mixed>
     */
    private static function readConfigFile(): array
    {
        $config = [];

        foreach (self::CONFIGFILES as $configFile) {
            if (file_exists($configFile)) {
                try {
                    $parsed = Yaml::parseFile($configFile);
                } catch (ParseException $e) {
                    throw new ConfigException("Failed to parse config file '$configFile': " . $e->getMessage(), 0, $e);
                }
                if (is_array($parsed)) {
                    $config = $parsed;
                }
                break;
            }
        }

        return $config;
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(Settings $settings): array
    {
        return [
            'defaultExt'     => $settings->defaultExt,
            'domain'         => $settings->domain,
            'autoindex'      => $settings->autoindex,
            'debug'          => $settings->debug,
            'pretty'         => $settings->pretty,
            'minify'         => $settings->minify,
            'sitemap'        => $settings->sitemap,
            'sitemapExclude' => $settings->sitemapExclude,
            'npmBuild'       => $settings->npmBuild,
            'port'           => $settings->port,
            'externalServer' => $settings->externalServer,
            'layouts'        => [
                'default' => $settings->layouts->default,
                'rules'   => $settings->layouts->rules,
            ],
            'paths' => [
                'dist'     => $settings->paths->dist,
                'assets'   => $settings->paths->assets,
                'data'     => $settings->paths->data,
                'layouts'  => $settings->paths->layouts,
                'macros'   => $settings->paths->macros,
                'pages'    => $settings->paths->pages,
                'partials' => $settings->paths->partials,
                'watch'    => $settings->paths->watch,
            ],
        ];
    }
}
