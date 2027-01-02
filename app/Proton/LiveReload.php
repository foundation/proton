<?php

declare(strict_types=1);

namespace App\Proton;

/**
 * The live reload script that `proton watch` writes into built pages when the
 * `externalServer` setting is on. The page then reloads itself whichever web
 * server it comes from, because the script asks Proton's dev server, by its
 * full address, when the site was last built.
 *
 * Proton's own dev server adds the same script as it serves a page. That copy
 * is in app/bin/router.php, which runs outside the application and cannot load
 * this class: keep the two in step.
 */
final class LiveReload
{
    /** The attribute that marks the script, so that a page never gets it twice. */
    public const string MARKER = 'data-proton-reload';

    public static function endpoint(int $port): string
    {
        return "http://localhost:$port/__reload";
    }

    public static function script(string $endpoint): string
    {
        $url    = json_encode($endpoint, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $marker = self::MARKER;

        return <<<SCRIPT
            <script $marker>
            (function(){
              var lastTs = null;
              setInterval(function(){
                fetch($url).then(function(r){return r.json()}).then(function(d){
                  if(lastTs === null){lastTs = d.ts; return;}
                  if(d.ts !== lastTs){location.reload();}
                }).catch(function(){});
              }, 500);
            })();
            </script>
            SCRIPT;
    }

    /**
     * Put the script before the closing body tag. A page without one gets it
     * at the end, because the minifier leaves the closing tags out. A fragment
     * of HTML, with no doctype, html tag or body tag, is left as it is.
     */
    public static function addTo(string $html, string $endpoint): string
    {
        if (str_contains($html, self::MARKER)) {
            return $html;
        }

        $script = self::script($endpoint);
        $at     = strripos($html, '</body>');

        if ($at === false) {
            $wholePage = preg_match('/<!doctype\b|<html\b|<body\b/i', $html) === 1;

            return $wholePage ? $html . "\n" . $script : $html;
        }

        return substr($html, 0, $at) . $script . "\n" . substr($html, $at);
    }
}
