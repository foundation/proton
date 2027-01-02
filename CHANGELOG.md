# Changelog

All notable changes to Proton are documented in this file.

## [0.14.3] - 2027-01-01

### Security
- `proton init --template <url>` passed the URL to a shell, so a URL with shell characters in it (`;`, `${IFS}`, `#`) ran commands as the user who ran `proton`. Every version since 0.5.0 is affected. You are only at risk if you run `init --template` with a link from someone you do not trust. Proton now gives the URL to `git` as one argument, without a shell.

## [0.14.2] - 2027-01-01

### Fixed
- `proton watch` on Windows did not rebuild when a file below the watch folder changed. Windows gives `src\pages\index.html` and `proton.yml` says `src/pages`, so Proton did not see that the file is a page, a layout, a partial, a macro, a data file or an asset. Proton now compares all paths with forward slashes. A path in `proton.yml` may be written either way.
- On Windows a page in a subfolder got backslashes in `page.url`, `page.canonical`, `page.parent`, `page.dirname`, `page.path` and in its `sitemap.xml` entry (`/docs\guide/intro/`), `page.depth` was 1 for every subfolder level, and a layout rule for a nested folder such as `docs/guide` did not match. Proton now reads all file names with forward slashes.

### Changed
- The install docs say that PHP on Windows needs the `fileinfo` extension turned on.
- CI now also smoke tests the PHAR on Windows.

## [0.14.1] - 2027-01-01

### Fixed
- `proton watch` missed a change when a file was saved twice within the same second, or in the same second as the scan before it. A file's time has whole seconds, so Proton now also compares the content of files that were saved in the last few seconds.
- `proton self-update` now ends with a message and exit code 0 after it updates. Since 0.13.0 the update itself worked, but the command then stopped with exit code 255 and printed no result: it tried to load more code from the PHAR after the file had been replaced. The fix works from the next update on: the update from 0.13.0, 0.13.1 or 0.14.0 to this version is still run by the old PHAR, so it updates and then ends the old way once more.

### Changed
- A page whose `output`, `layout` or `batch` value is a list now stops the build with a clear message, for example "The `output` value of a page must be text." A number, such as `output: 2024`, still works.
- Removed the `spatie/ray` dependency. Proton did not use it, and it ran code at the end of every command. A Composer install no longer downloads it.
- The docs say how to update each kind of install. For Composer it is `composer global require foundation/proton -W`; `composer global update` cannot move to a new 0.x version. See [Updating Proton](docs/update.md).

## [0.14.0] - 2027-01-01

### Added
- `sitemapExclude` setting: a list of files and folders in the dist folder that the sitemap leaves out, for example `docs/examples` or `"**/draft-*"`. See [Leaving Pages Out](docs/sitemap.md#leaving-pages-out).

### Changed
- A page with `<meta name="robots" content="noindex">` in its head is no longer listed in `sitemap.xml`. A sitemap that lists a page which asks not to be indexed sends search engines two opposite signals.

## [0.13.1] - 2026-12-31

### Added
- `externalServer` setting for `proton watch`. Turn it on when your own web server (Apache, nginx, WAMP, MAMP) serves the `dist` folder. Watch then writes the live reload script into the pages, so they reload on that server too. `proton build` never writes the script. See [Use Your Own Web Server](docs/watch.md#use-your-own-web-server).

### Fixed
- Live reload in `proton watch` now works with `minify: true`. The minifier leaves out the closing `</body>` tag, and the dev server added its script only where it found that tag.
- With `pretty: true`, an HTML comment is now written to the page as it is in the template. Previously the tags inside a comment were indented as real tags, which shifted the indentation of the rest of the page, and a `<script>` tag inside a comment lost its attributes and its code (it came out as `<script>1</script>`).
- The data docs showed data variables without the `data` prefix. `{{ project }}` prints nothing; it is `{{ data.project }}`.

## [0.13.0] - 2026-12-31

### Fixed
- `proton watch` now picks up changes to layouts, partials, and macros. Previously only changes to pages showed up until you restarted watch. ([#23](https://github.com/foundation/proton/issues/23))
- The `proton watch` dev server now works when Proton runs from the PHAR (Homebrew, Composer, and direct download installs). Previously every request returned a PHP fatal error because the server could not find its router script. ([#25](https://github.com/foundation/proton/issues/25))
- `proton <command> --help` now shows the help for that command. In 0.12.2 it crashed.
- `proton self-update` now exists in release builds. The PHAR was built in development mode, which left the command out and exposed Laravel Zero's development commands.
- The `proton watch` dev server no longer stops answering after a few minutes. Nothing read the server's request log, so it filled up after about 690 requests and every later request hung.
- A build error during `proton watch`, such as a typo in a template, no longer ends the watch session. The error is printed and Proton keeps watching, so you can fix the file and save again.
- Deleting a page during `proton watch` now removes its output from `dist`. Previously the built page stayed until the next full build. Deleted assets are also removed correctly when `paths.assets` is not the default.
- Pages that are not HTML, such as `robots.txt`, `feed.xml`, or a JSON file, are now written exactly as rendered. Previously they went through the HTML indenter or minifier, which collapsed their lines.
- `proton init --template` no longer deletes a `.git` folder that was already there. It now refuses to run in a folder that is not empty, and stops with an error if the clone fails.
- The `proton watch` dev server no longer serves `.html` files from outside the `dist` folder for a URL that contains `..`.
- Block tags in a page now work in every form Twig accepts. A Markdown page that closed a block with a name (`{% endblock content %}`) failed to build, and one that used whitespace control (`{%- block content -%}`) or no spaces (`{%block content%}`) was not converted to HTML.
- A page that has the word "endblock" in its text no longer fails to build. Proton took the word for a block tag and did not add the default content block.
- Data files that describe the same part of the data are now merged, and the result is the same on every machine. Previously `blog.yml` and a `blog` folder could overwrite each other, depending on the order the filesystem listed them. Where two files set the same value, the more specific file wins: a file in a subfolder over a named file, and a named file over `data.yml`.

### Added
- Documentation for the `watch` command and live reload. ([#16](https://github.com/foundation/proton/issues/16))

### Changed
- Installation docs now explain how to find the Composer global bin directory, which differs between macOS and Linux. ([#17](https://github.com/foundation/proton/issues/17))
- A Markdown page with `raw: true` now keeps `{% block %}` and `{% endblock %}` tags as text, like all other template syntax on the page. Previously they were removed, so a code example lost them. If a raw Markdown page used block tags to fill other blocks of its layout, those tags now show as text.
- `autoindex` now applies only to HTML and PHP pages. A page such as `robots.txt` is written to `dist/robots.txt` and has the URL `/robots.txt`. Previously it was written to `dist/robots/index.txt`. If your site links to one of the old paths, update the link.
- The PHAR is about half the size: 4.4 MB, was 9.1 MB. It no longer carries a copy of the Box build tool, desktop notification programs, and the test files of a CSS library, none of which Proton runs.
- Proton now requires PHP 8.4.1 or later (was 8.4.0). Symfony 8.2 already needed 8.4.1, so this only makes the stated requirement match.
- Updated dependencies: Laravel Zero 13, Symfony 8.2, `samdark/sitemap` 3.1, Pest 5, and PHPMD 3.

### Removed
- The `devserver` setting. It chose between BrowserSync and PHP's built-in server, and has done nothing since BrowserSync support was removed in 0.7.0. A config file that still has it keeps working, and `proton watch` tells you that you can remove it.

## [0.12.2] - 2026-04-01

### Changed
- Asset helper functions (`stylesheet()`, `stylesheetAsync()`, `script()`) no longer include SRI `integrity` attributes by default. Pass `true` as the second argument to opt in.

## [0.12.1] - 2026-04-01

### Fixed
- Batch pages now recompute all `page.*` metadata per item. Previously, fields like `title`, `outputPath`, `filename`, and `isIndex` leaked from the template page instead of being derived from each batch key.
- Custom frontmatter fields (e.g., `nav_group`) are now preserved through batch processing. Previously, recomputing metadata discarded all non-computed frontmatter.
- Batch pages with an `index` key no longer produce a double-indexed output path (`index/index.html`).

## [0.12.0] - 2026-04-01

### Added
- Rich page metadata: every page now exposes `page.canonical`, `page.path`, `page.outputPath`, `page.depth`, `page.isIndex`, `page.parent`, and `page.slug` in templates and layouts.
- Pages collection (`proton.pages`) now includes all page metadata fields for full parity with per-page `page.*` variables.
- New "Page Variables" reference section in the data documentation with a complete table of all `page.*` variables and usage examples.

### Changed
- Moved `buildUrl()` from `PageCollection` to `Page`, centralizing all page metadata computation in a single `Page::computeMetadata()` method shared by both `Page` and `PageCollection`.

### Fixed
- Index page detection now uses exact filename match (`index`) instead of substring matching. Previously, pages like `reindex.html` were incorrectly treated as index pages in both URL generation and output path building.

## [0.11.0] - 2026-04-01

### Added
- Asset helper Twig functions: `stylesheet()`, `stylesheetAsync()`, and `script()` generate complete HTML tags with cache-busting query strings and SRI `integrity` attributes.
- Lower-level `file_hash()` and `file_integrity()` Twig functions for custom asset tags.
- `stylesheetAsync()` uses the `media="print"` pattern with a `<noscript>` fallback for non-render-blocking CSS loading.
- Sitemap now includes `<lastmod>` dates based on output file modification times.
- Build summary printed after each build showing page count, asset count, output size, and elapsed time.

### Changed
- Build order: assets are now copied and `npmBuild` runs before page compilation. This allows asset helper functions to hash files generated by NPM build tools.
- `AssetManager::copyAssets()` now returns the count of copied assets.

## [0.10.3] - 2026-03-30

### Fixed
- No longer crash when `src/macros` or `src/partials` directories don't exist in a project.

## [0.10.2] - 2026-03-30

### Fixed
- Asset copying now includes dot files (e.g., `.htaccess`). Previously all dot-prefixed files were skipped.
- Sitemap URLs now use clean paths, stripping `index.html`, `index.htm`, and `index.php` suffixes.

## [0.10.1] - 2026-03-30

### Changed
- Extracted `FrontMatterParser` utility class, consolidating duplicated YAML front matter parsing from `Page`, `PageCollection`, and `PageManager` into a single location.
- Extracted `PageWriter::TEMPLATE_EXTENSIONS` constant, shared with `PageCollection`, eliminating duplicated extension resolution logic.

### Added
- Expanded test suite from 225 to 232 tests covering front matter edge cases, draft filtering variations, watcher change processing, data loading errors, and page writer path building.

## [0.10.0] - 2026-03-30

### Added
- Build-time syntax highlighting for fenced code blocks in Markdown using [Tempest Highlight](https://github.com/tempestphp/highlight). Supports PHP, JavaScript, HTML, CSS, Twig, YAML, JSON, SQL, Python, and more.
- Draft pages: add `draft: true` to front matter to exclude a page from the build output, sitemap, and `proton.pages` in non-development environments.

## [0.9.1] - 2026-03-29

### Fixed
- Build configuration fix.

## [0.9.0] - 2026-03-29

### Added
- Pages collection (`proton.pages`) providing metadata for all pages, enabling dynamic navigation without hardcoding links.
- `toc()` Twig function that returns H2 headings extracted from the current page's Markdown content for on-page navigation.
- New documentation site structure with front matter metadata (`nav_group`, `nav_order`).

## [0.8.0] - 2026-03-20

### Added
- Homebrew tap for installation (`brew install foundation/proton/proton`).
- Auto-update Homebrew tap on release.

### Changed
- Updated installation docs to recommend Homebrew as the default method.

## [0.7.7] - 2026-03-20

### Added
- JSON data file support (`.json`) alongside YAML.
- Configurable dev server port via `port` setting.
- Verbose (`-v`) and quiet (`-q`) CLI output modes for the build command.
- Architecture tests and final Settings DTOs.
- Auto-generated GitHub Release notes in release script.

### Changed
- Moved docs to foundationcss.com/proton.
- New `Config` class with better error handling and dependency injection.
- Code quality improvements: PHPStan fixes, PHP tooling setup, dead code removal.

## [0.7.6] - 2026-03-19

### Added
- Cache busting via `proton.build_time` variable for asset URLs.

## [0.7.5] - 2026-03-19

### Fixed
- Raw mode now correctly preserves the `extends` tag when wrapping content in `verbatim`.

## [0.7.4] - 2026-03-19

### Added
- `raw: true` front matter option for pages containing literal template syntax (e.g., documentation about Twig).

## [0.7.3] - 2026-03-19

### Fixed
- Build process fixes.
