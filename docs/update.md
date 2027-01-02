---
raw: true
title: "Updating Proton"
description: "Update Proton with Homebrew, Composer or the built-in self-update command, depending on how you installed it."
nav_group: "Reference"
nav_order: 2
---

# Updating Proton

Update Proton the same way you installed it. To see which version you have, run:

```sh
proton --version
```

## Homebrew

```sh
brew upgrade proton
```

## Composer

```sh
composer global require foundation/proton -W
```

Run this command to update, not `composer global update`. Here is why.

When you installed Proton, Composer wrote a version rule such as `^0.12` into its global `composer.json`. For a version below 1.0, that rule only allows patch releases: `^0.12` allows 0.12.3, but not 0.13.0. So `composer global update foundation/proton` reports that there is nothing to update, even when a newer version exists.

`composer global require foundation/proton` picks the newest version and writes a new rule. The `-W` option lets Composer also update the packages that Proton depends on. Without it, Composer keeps those packages as they are and stays on the version you have.

If Composer still does not install the newest version, ask it what stands in the way. Put in the version you want:

```sh
composer global why-not foundation/proton 0.14.0
```

A common cause is the PHP version. Proton 0.13.0 and later need PHP 8.4.1 or later.

## A PHAR You Downloaded

```sh
proton self-update
```

The command downloads the newest version and puts it in the place of the `proton` file. It keeps the version you had next to it, as `proton-old.phar`.

Proton 0.12.2 and earlier do not have this command. Download the newest PHAR once, as described in [Installation](install.md#download-the-phar).

Use `self-update` only for a PHAR you downloaded. Homebrew and Composer keep their own record of the version they installed, and `self-update` does not change that record.
