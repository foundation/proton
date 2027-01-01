---
raw: true
title: "Generating a Sitemap"
description: "Proton automatically generates sitemap.xml with last-modified dates. Configure the domain and toggle sitemap generation."
nav_group: "Reference"
nav_order: 1
---

# Generating a Sitemap

By default, Proton will generate a `sitemap.xml` file for SEO. You can turn off this feature by setting the `sitemap` option in the config file to `false`.

One important setting that you will need to make sure that you set is the `domain` setting. This setting should contain the root URL of your website. For example: `https://www.example.com`.

## Leaving Pages Out

The sitemap lists every `.html` and `.php` file in the dist folder. Some of those files are not pages you want a search engine to list: example frames, fragments of HTML that another page loads, a "thank you" page. There are two ways to leave a file out.

### Mark the Page as noindex

A page that has a robots meta tag with `noindex` in its head is left out of the sitemap. You do not need to set anything in `proton.yml`.

```html
<meta name="robots" content="noindex">
```

A page that says `noindex` asks search engines not to list it, and a sitemap asks them to list it. Proton keeps the two from contradicting each other. The value `none` counts too, because it means `noindex, nofollow`. A tag for one crawler only, such as `<meta name="googlebot" content="noindex">`, does not count.

### List Files and Folders in `sitemapExclude`

For files that have no head to mark, list them in `proton.yml`. Each entry is a path in the dist folder.

```yaml
sitemapExclude:
  - docs/examples
  - partials/**
  - thanks
  - "**/draft-*"
```

| Pattern | What it leaves out |
|---|---|
| `docs/examples` | The folder `docs/examples` and all that is in it. `docs/examples/**` does the same. |
| `thanks` | The page `thanks/index.html`, and so the URL `/thanks/`. |
| `thanks/index.html` | That one file. |
| `examples/*.html` | The `.html` files directly in `examples`, but not those in its subfolders. |
| `**/draft-*` | Every file or folder whose name starts with `draft-`, in any folder. |

In a pattern, `*` matches within one file or folder name, `**` matches across folders, and `?` matches one character. A pattern matches whole names: `exam` does not leave out `examples`. Put quotes around a pattern that starts with `*`, because YAML gives a leading `*` a meaning of its own.

The files are still built and still served. `sitemapExclude` only changes what is listed in `sitemap.xml`.

## Last Modified Dates

Proton automatically includes `<lastmod>` dates in your sitemap entries based on the file modification time of each output file. This helps search engines prioritize crawling pages that have actually changed.
