---
raw: true
title: "Getting Started"
description: "Create your first Proton site. Scaffold the project structure, add pages, and build static HTML output."
nav_group: "Getting Started"
nav_order: 2
---

# Getting Started

You can see an example of how to setup proton in the [sample folder](https://github.com/foundation/proton/tree/master/sample). You can also create a [proton.yml](https://github.com/foundation/proton/blob/master/proton.yml) configuration file.

You can use the following command to create the default structure needed for proton. You can optionally add the `--config` option to generate a config file as well.

```sh
$ proton init --config
```

Then you can run the following command to build your site.

```sh
$ proton build
```

Use `-v` for verbose output (page counts and build timing) or `-q` for silent builds:

```sh
$ proton build -v
$ proton build -q
```

While you work, use the watch command instead. It builds your site, serves it at <http://localhost:8000>, and rebuilds when you change a file. See [Watch & Live Reload](/proton/watch/).

```sh
$ proton watch
```
