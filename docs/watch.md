---
raw: true
title: "Watch & Live Reload"
description: "Run proton watch to build your site, serve it locally, rebuild when files change, and reload the browser automatically."
nav_group: "Getting Started"
nav_order: 3
---

# Watch & Live Reload

The `watch` command builds your site, starts a local web server, and rebuilds whenever you change a file. Open pages reload in the browser after each rebuild.

```sh
$ proton watch
```

Then open <http://localhost:8000> in your browser. Press `Ctrl+C` to stop.

Watch needs nothing beyond Proton itself. The server is PHP's built-in web server, so the only requirement is that `php` is on your `PATH`. You do not need Node, BrowserSync, or any NPM package.

## What Happens When You Run It

1. Proton deletes the `dist` folder and runs a full build.
2. It starts a web server that serves the `dist` folder.
3. It checks the watch folder for changes twice a second and rebuilds what changed.

Because step 1 deletes `dist`, do not keep files there that the build does not create.

## What Gets Rebuilt

Proton looks at where the changed file lives and does the least work it can.

| You change a file in | Proton does this |
|---|---|
| `paths.pages`, `paths.layouts`, `paths.partials`, `paths.macros` | Recompiles all pages. |
| `paths.data` | Reloads the data files, then recompiles all pages. |
| `paths.assets` | Copies the assets to `dist`. |
| Anywhere else in the watch folder | Runs your `npmBuild` command. |

The last row is how CSS and JavaScript sources fit in. If your Sass lives in `src/scss`, saving a file there runs `npmBuild`, and your bundler writes the result to `dist`.

When you save several files at once, Proton waits for the changes to settle and then runs each step once.

When you delete a page or an asset, Proton removes its output from `dist`.

## Build Errors

If a rebuild fails, for example because a template has a syntax error, Proton prints the error and keeps watching. The browser keeps showing the last good build. Fix the file and save it again.

Files and folders whose names start with a dot are ignored.

## Live Reload

The server adds a small script to every HTML page it serves. The script asks the server whether a rebuild has finished and reloads the page when one has.

The script is added only by the dev server. It is never written to the files in `dist`, so your build output stays clean.

A page needs a closing `</body>` tag to get the script. Pages without one are served as they are and do not reload on their own.

## Settings

These `proton.yml` settings control watch. See [Configuration](/proton/configuration/) for the full list.

| Setting | Default | What it does |
|---|---|---|
| `port` | `8000` | The port the server listens on. |
| `paths.watch` | `src` | The folder Proton watches for changes. |
| `paths.dist` | `dist` | The folder the server serves. |
| `npmBuild` | `yarn build` | The command run for changes outside the template, data, and asset folders. Set it to an empty string to turn it off. |

To use a different port:

```yaml
port: 3000
```

## Draft Pages

Watch runs in the `development` environment unless you set `PROTON_ENV`, so pages marked `draft: true` are built and served. See [Data Overview](/proton/data/) for how drafts work.

## Output Options

Watch accepts the same output flags as `build`:

```sh
$ proton watch -v
$ proton watch -q
```

## Troubleshooting

**The port is already in use.** Proton prints `Failed to listen on localhost:8000 (reason: Address already in use)` and no site loads. Another program is using the port. Set a different `port` in `proton.yml`.

**A change does not trigger a rebuild.** Check that the file is inside the folder set in `paths.watch` and that its name does not start with a dot.

**The page does not reload.** Check that the page has a closing `</body>` tag.
