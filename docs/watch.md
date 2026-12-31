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

The script is added only by the dev server. It is not written to the files in `dist`, so your build output stays clean. The one exception is the `externalServer` setting, described below.

A file that is only a fragment of HTML, with no doctype, `<html>` tag or `<body>` tag, is served as it is and does not get the script.

## Use Your Own Web Server

You may already have a web server for local work: Apache, nginx, or a package such as WAMP or MAMP, perhaps with a virtual host like `http://mysite/`. You can keep it. Point it at the `dist` folder, and turn on `externalServer` so that live reload works there too:

```yaml
externalServer: true
```

Then:

1. Make your web server serve the `dist` folder of the site. Either set the document root of the virtual host to that folder, or set `paths.dist` to the folder your web server already serves.
2. Run `proton watch`.
3. Open the site at the address of your own server, for example `http://mysite/`.

Without this setting, only Proton's own server adds the live reload script, as it serves a page. With it, watch writes the script into the HTML pages in `dist`, so a page reloads whichever server it comes from.

Keep `proton watch` running. The script in the page asks Proton's server, at `http://localhost:8000/__reload`, when the site was last built. Proton's server uses the `port` setting, so set `port` if another program has port 8000.

**Run `proton build` before you publish the site.** While watch runs with this setting, the pages in `dist` contain the live reload script. `proton build` never writes it, whatever the setting.

## Settings

These `proton.yml` settings control watch. See [Configuration](/proton/configuration/) for the full list.

| Setting | Default | What it does |
|---|---|---|
| `port` | `8000` | The port the server listens on. |
| `externalServer` | `false` | Writes the live reload script into the pages, for when your own web server serves `dist`. |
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

**The page does not reload.** Check that the page is a whole HTML page, with a doctype, an `<html>` tag or a `<body>` tag. If your own web server serves the page, turn on `externalServer` and keep `proton watch` running.
