<?php

use App\Proton\LiveReload;

const RELOAD_URL = 'http://localhost:8000/__reload';

test('the endpoint is on the port of the dev server', function (): void {
    expect(LiveReload::endpoint(3000))->toBe('http://localhost:3000/__reload');
});

test('the script polls the endpoint and carries the marker', function (): void {
    $script = LiveReload::script(RELOAD_URL);

    expect($script)->toStartWith('<script ' . LiveReload::MARKER . '>');
    expect($script)->toContain('fetch("http://localhost:8000/__reload")');
    expect($script)->toEndWith('</script>');
});

test('the script goes before the closing body tag', function (): void {
    $html = LiveReload::addTo('<html><body><p>Hi</p></body></html>', RELOAD_URL);

    expect($html)->toMatch('#<p>Hi</p><script ' . LiveReload::MARKER . '>.*</script>\s*</body></html>$#s');
});

test('the closing body tag is found in any case, and the last one is used', function (): void {
    $html = LiveReload::addTo('<BODY><code>&lt;/body&gt;</code><script>var s = "</body>";</script><p>Hi</p></BODY>', RELOAD_URL);

    expect($html)->toMatch('#<p>Hi</p><script ' . LiveReload::MARKER . '>.*</script>\s*</BODY>$#s');
    expect(substr_count($html, LiveReload::MARKER))->toBe(1);
});

test('the script goes at the end of a page that has no closing body tag', function (): void {
    // A minified page: the minifier leaves out the closing tags
    $html = LiveReload::addTo('<html><head><title>T</title><body><p>Hi', RELOAD_URL);

    expect($html)->toStartWith('<html><head><title>T</title><body><p>Hi');
    expect($html)->toEndWith('</script>');
    expect(substr_count($html, LiveReload::MARKER))->toBe(1);
});

test('a page that has the script does not get it again', function (): void {
    $once  = LiveReload::addTo('<html><body><p>Hi</p></body></html>', RELOAD_URL);
    $twice = LiveReload::addTo($once, '/__reload');

    expect($twice)->toBe($once);
});

test('a fragment of HTML does not get the script', function (): void {
    // A piece of a page that another page loads: it has no html or body tag
    $fragment = '<li>One</li><li>Two</li>';

    expect(LiveReload::addTo($fragment, RELOAD_URL))->toBe($fragment);
});

test('a page counts as a whole page by its doctype, html tag or body tag', function (): void {
    foreach (['<!DOCTYPE html><title>T</title><p>Hi', '<HTML lang="en"><p>Hi', '<body class="x"><p>Hi'] as $page) {
        expect(LiveReload::addTo($page, RELOAD_URL))->toContain(LiveReload::MARKER);
    }
});
