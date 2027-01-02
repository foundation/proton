<?php

use App\Proton\FileScanner;
use App\Proton\Path;
use Tests\Helpers\TestFixtures;

uses(TestFixtures::class);

beforeEach(function (): void {
    $this->setUpTempProject();
});

afterEach(function (): void {
    $this->tearDownTempProject();
});

test('snapshot captures current files', function (): void {
    $this->createPage('index.html', '<h1>Home</h1>');

    $scanner = new FileScanner([$this->tempDir . '/src/pages']);
    $scanner->snapshot();

    // No changes immediately after snapshot
    $changes = $scanner->scan();
    expect($changes)->toBe([]);
});

test('scan detects new file', function (): void {
    $scanner = new FileScanner([$this->tempDir . '/src/pages']);
    $scanner->snapshot();

    $this->createPage('about.html', '<h1>About</h1>');

    $changes = $scanner->scan();
    expect($changes)->toHaveCount(1);
    expect($changes[0]['type'])->toBe(FileScanner::EVENT_FILE_CREATED);
    expect($changes[0]['path'])->toContain('about.html');
});

test('scan detects updated file', function (): void {
    $this->createPage('index.html', '<h1>Home</h1>');

    $scanner = new FileScanner([$this->tempDir . '/src/pages']);
    $scanner->snapshot();

    // Touch with future mtime to ensure change is detected
    sleep(1);
    file_put_contents($this->tempDir . '/src/pages/index.html', '<h1>Updated</h1>');

    $changes = $scanner->scan();
    expect($changes)->toHaveCount(1);
    expect($changes[0]['type'])->toBe(FileScanner::EVENT_FILE_UPDATED);
    expect($changes[0]['path'])->toContain('index.html');
});

test('scan detects deleted file', function (): void {
    $this->createPage('index.html', '<h1>Home</h1>');

    $scanner = new FileScanner([$this->tempDir . '/src/pages']);
    $scanner->snapshot();

    unlink($this->tempDir . '/src/pages/index.html');

    $changes = $scanner->scan();
    expect($changes)->toHaveCount(1);
    expect($changes[0]['type'])->toBe(FileScanner::EVENT_FILE_DELETED);
    expect($changes[0]['path'])->toContain('index.html');
});

test('scan detects multiple changes', function (): void {
    $this->createPage('index.html', '<h1>Home</h1>');
    $this->createPage('about.html', '<h1>About</h1>');

    $scanner = new FileScanner([$this->tempDir . '/src/pages']);
    $scanner->snapshot();

    // Delete one, create another
    unlink($this->tempDir . '/src/pages/about.html');
    $this->createPage('contact.html', '<h1>Contact</h1>');

    $changes = $scanner->scan();
    $types   = array_column($changes, 'type');

    expect($changes)->toHaveCount(2);
    expect($types)->toContain(FileScanner::EVENT_FILE_DELETED);
    expect($types)->toContain(FileScanner::EVENT_FILE_CREATED);
});

test('scan returns empty when no changes', function (): void {
    $this->createPage('index.html', '<h1>Home</h1>');

    $scanner = new FileScanner([$this->tempDir . '/src/pages']);
    $scanner->snapshot();

    $changes = $scanner->scan();
    expect($changes)->toBe([]);
});

test('scan watches multiple paths', function (): void {
    $scanner = new FileScanner([
        $this->tempDir . '/src/pages',
        $this->tempDir . '/src/assets',
    ]);
    $scanner->snapshot();

    $this->createPage('new.html', '<h1>New</h1>');
    $this->createAsset('new.css', 'body {}');

    $changes = $scanner->scan();
    expect($changes)->toHaveCount(2);
});

test('scan skips dot files', function (): void {
    $scanner = new FileScanner([$this->tempDir . '/src/pages']);
    $scanner->snapshot();

    file_put_contents($this->tempDir . '/src/pages/.hidden', 'secret');

    $changes = $scanner->scan();
    expect($changes)->toBe([]);
});

test('scan handles non-existent watch path gracefully', function (): void {
    $scanner = new FileScanner([$this->tempDir . '/nonexistent']);
    $scanner->snapshot();

    $changes = $scanner->scan();
    expect($changes)->toBe([]);
});

test('subsequent scans update baseline', function (): void {
    $scanner = new FileScanner([$this->tempDir . '/src/pages']);
    $scanner->snapshot();

    // First change
    $this->createPage('first.html', '<h1>First</h1>');
    $changes1 = $scanner->scan();
    expect($changes1)->toHaveCount(1);

    // Second scan with no new changes
    $changes2 = $scanner->scan();
    expect($changes2)->toBe([]);

    // Third change
    $this->createPage('second.html', '<h1>Second</h1>');
    $changes3 = $scanner->scan();
    expect($changes3)->toHaveCount(1);
    expect($changes3[0]['path'])->toContain('second.html');
});

// --- saves within the same second ---
// A file's time has whole seconds. A file saved twice in one second keeps its
// time, so the scanner also compares the content of files that were saved recently.

/**
 * A scanner with a clock the test sets.
 *
 * @param string[] $paths
 */
function scannerWithClock(array $paths, int $time): FileScanner
{
    return new class($paths, $time) extends FileScanner {
        public function __construct(array $paths, public int $clock)
        {
            parent::__construct($paths);
        }

        #[Override]
        protected function now(): int
        {
            return $this->clock;
        }
    };
}

test('scan detects a second save within the same second', function (): void {
    $file = $this->createPage('index.html', '<h1>Home</h1>');
    $time = time();
    touch($file, $time);

    $scanner = scannerWithClock([$this->tempDir . '/src/pages'], $time);
    $scanner->snapshot();

    // Same length and same time: only the content tells
    file_put_contents($file, '<h1>Hume</h1>');
    touch($file, $time);

    $changes = $scanner->scan();
    expect($changes)->toHaveCount(1);
    expect($changes[0]['type'])->toBe(FileScanner::EVENT_FILE_UPDATED);
    expect($changes[0]['path'])->toContain('index.html');

    // And it is reported once
    expect($scanner->scan())->toBe([]);
});

test('scan detects a save in the same second as the scan before it', function (): void {
    $file = $this->createPage('index.html', '<h1>One</h1>');
    $time = time();
    touch($file, $time - 60);

    $scanner = scannerWithClock([$this->tempDir . '/src/pages'], $time);
    $scanner->snapshot();

    file_put_contents($file, '<h1>Two</h1>');
    touch($file, $time);
    expect($scanner->scan())->toHaveCount(1);

    file_put_contents($file, '<h1>Six</h1>');
    touch($file, $time);
    expect($scanner->scan())->toHaveCount(1);
});

test('a recently saved file is not reported when it gets older', function (): void {
    $file = $this->createPage('index.html', '<h1>Home</h1>');
    $time = time();
    touch($file, $time);

    $scanner = scannerWithClock([$this->tempDir . '/src/pages'], $time);
    $scanner->snapshot();

    expect($scanner->scan())->toBe([]);

    $scanner->clock = $time + 60;
    expect($scanner->scan())->toBe([]);
    expect($scanner->scan())->toBe([]);
});

test('scan does not read files that were not saved recently', function (): void {
    $file = $this->createPage('index.html', '<h1>Home</h1>');
    $time = time();
    touch($file, $time - 60);

    $scanner = scannerWithClock([$this->tempDir . '/src/pages'], $time);
    $scanner->snapshot();

    // Cannot happen on its own: a save now gives the file the time of now.
    // It shows that an old file is compared by its time only.
    file_put_contents($file, '<h1>Hume</h1>');
    touch($file, $time - 60);

    expect($scanner->scan())->toBe([]);
});

// --- Windows paths ---
// On Windows the folders below the watched folder come back with backslashes
// (src\pages\index.html), and proton.yml has forward slashes (src/pages).
// The scanner reports every path with forward slashes.

test('forwardSlashes turns the separators of a Windows path into forward slashes', function (): void {
    expect(Path::forwardSlashes('src\pages\times.html', '\\'))->toBe('src/pages/times.html');
    expect(Path::forwardSlashes('src/pages\times.html', '\\'))->toBe('src/pages/times.html');
});

test('forwardSlashes leaves a path alone where a backslash is part of a name', function (): void {
    expect(Path::forwardSlashes('src/pages/a\b.html', '/'))->toBe('src/pages/a\b.html');
});

test('scan reports a Windows path with forward slashes', function (): void {
    // A file with backslashes in its name stands in for a Windows path
    $scanner = new FileScanner([$this->tempDir], '\\');
    $scanner->snapshot();

    file_put_contents($this->tempDir . '/src\pages\times.html', '<h1>Times</h1>');

    $changes = $scanner->scan();
    expect($changes)->toHaveCount(1);
    expect($changes[0]['path'])->toBe($this->tempDir . '/src/pages/times.html');
});
