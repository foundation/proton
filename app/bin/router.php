<?php

declare(strict_types=1);

// Router script for PHP built-in server with live reload support.
// Used by DevServer — not meant to be run directly.

/**
 * Add the live reload script to a page. The script is the one that
 * App\Proton\LiveReload writes into built pages for the `externalServer`
 * setting, with this server's own address: keep the two in step.
 */
function proton_add_reload_script(string $html): string
{
    // `proton watch` already wrote the script into the page (externalServer)
    if (str_contains($html, 'data-proton-reload')) {
        return $html;
    }

    $script = <<<'SCRIPT'
<script data-proton-reload>
(function(){
  var lastTs = null;
  setInterval(function(){
    fetch('/__reload').then(function(r){return r.json()}).then(function(d){
      if(lastTs === null){lastTs = d.ts; return;}
      if(d.ts !== lastTs){location.reload();}
    }).catch(function(){});
  }, 500);
})();
</script>
SCRIPT;

    // A minified page has no closing body tag: the script then goes at the end.
    // A fragment of HTML, with no doctype, html tag or body tag, is left as it is.
    $at = strripos($html, '</body>');
    if ($at === false) {
        $wholePage = preg_match('/<!doctype\b|<html\b|<body\b/i', $html) === 1;

        return $wholePage ? $html . "\n" . $script : $html;
    }

    return substr($html, 0, $at) . $script . "\n" . substr($html, $at);
}

$reloadFile = getenv('PROTON_RELOAD_FILE');
$uri        = $_SERVER['REQUEST_URI'];

// 1. /__reload endpoint — returns last build timestamp
if ($uri === '/__reload') {
    header('Content-Type: application/json');
    header('Cache-Control: no-cache');
    // A page that another web server serves may ask too (the `externalServer`
    // setting). The answer is only the time of the last build.
    header('Access-Control-Allow-Origin: *');
    $timestamp = '0';
    if ($reloadFile && file_exists($reloadFile)) {
        $contents  = file_get_contents($reloadFile);
        $timestamp = $contents !== false ? trim($contents) : '0';
    }
    echo json_encode(['ts' => $timestamp]);

    return true;
}

// 2. Let PHP serve static files normally for non-HTML requests
$path    = rawurldecode((string)parse_url((string)$uri, PHP_URL_PATH));
$docRoot = $_SERVER['DOCUMENT_ROOT'];
$file    = $docRoot . $path;

// Never read a file from outside the served folder (for example /../notes.html).
// The check is on the requested path, so a symlink inside the folder still works.
if (preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $path) === 1) {
    http_response_code(404);
    echo 'Not Found';

    return true;
}

// If file exists and is not a directory, check if it's HTML
if (is_file($file)) {
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if ($ext === 'html' || $ext === 'htm') {
        // Inject live reload script into HTML
        $html = file_get_contents($file);
        if ($html === false) {
            return false;
        }
        $html = proton_add_reload_script($html);
        header('Content-Type: text/html; charset=UTF-8');
        echo $html;

        return true;
    }

    // Non-HTML file — let PHP serve it
    return false;
}

// Directory request — check for index.html
if (is_dir($file)) {
    $index = rtrim($file, '/') . '/index.html';
    if (is_file($index)) {
        $html = file_get_contents($index);
        if ($html === false) {
            return false;
        }
        $html = proton_add_reload_script($html);
        header('Content-Type: text/html; charset=UTF-8');
        echo $html;

        return true;
    }
}

// File not found — let PHP handle the 404
return false;
