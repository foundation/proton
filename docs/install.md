---
raw: true
title: "Installation"
description: "Install Proton via Homebrew or Composer. Available on macOS and Linux with automatic updates."
nav_group: "Getting Started"
nav_order: 1
---

# Installation

## Homebrew (recommended)

The easiest way to install Proton on macOS or Linux is via Homebrew.

```sh
brew tap foundation/proton
brew install proton
```

To upgrade to the latest version:

```sh
brew upgrade proton
```

## Download the PHAR

You can download the latest `proton` PHAR binary directly from the [GitHub Releases](https://github.com/foundation/proton/releases) page. Place it somewhere in your `PATH` and make it executable:

```sh
chmod +x proton
mv proton /usr/local/bin/
```

To update a PHAR you downloaded:

```sh
proton self-update
```

## Composer

You can also install Proton globally via [Composer](https://getcomposer.org):

```sh
composer global require foundation/proton
```

Composer needs PHP 8.4.1 or later to install Proton.

On Windows, Proton also needs the `fileinfo` extension of PHP, which is off in a new PHP install. To turn it on, remove the `;` in front of `extension=fileinfo` in your `php.ini`. This applies to the PHAR download too.

Make sure the Composer global bin directory is in your `PATH`. Its location depends on your system. To find it, run:

```sh
composer global config bin-dir --absolute
```

Common locations are `~/.composer/vendor/bin` on macOS and `~/.config/composer/vendor/bin` on Linux. To add the directory to your `PATH`:

```sh
export PATH="$(composer global config bin-dir --absolute):$PATH"
```

Run Proton with the `proton` command from that directory. Do not run the files inside `vendor/foundation/proton` directly.

To update to the latest version:

```sh
composer global require foundation/proton -W
```

`composer global update` does not move Proton to a new 0.x version. [Updating Proton](update.md#composer) explains why.
