# Documint
Documint is a small PHP-based static site generator for publishing clean web pages from Markdown files.

It scans Markdown files in the project directory, converts them to HTML, applies a template, and generates supporting pages such as a page list, category pages, and a sitemap.

Japanese: [README.ja.md](README.ja.md)

<div align="center">
<p>
<a href="https://github.com/shun126/Documint/stargazers"><img src="https://img.shields.io/github/stars/shun126/Documint?style=social"></a>
<a href="https://github.com/shun126/Documint/blob/main/LICENSE"><img src="https://img.shields.io/github/license/shun126/Documint"></a>
<a href="https://github.com/shun126/Documint/releases"><img src="https://img.shields.io/github/v/release/shun126/Documint"></a>
<a href="https://github.com/shun126/Documint/releases"><img src="https://img.shields.io/github/downloads/shun126/Documint/total"></a>
</p>
</div>

## Documentation Demo

Documint's own documentation is generated with Documint, so the docs are both a guide and a live example of the output.

- [View the generated docs](https://shun126.github.io/Documint/)
- [View the Markdown source](docs/README.md)

## Features

- Convert Markdown files to HTML pages.
- Apply `template.html` with `{{title}}`, `{{body}}`, and `{{sidebar}}`.
- Resolve `sidebar.md` from the current directory or a parent directory.
- Search the full text of all pages in the browser, without a server.
- Generate `_page_list/index.html` automatically.
- Assign categories to pages and generate category index pages.
- Render Mermaid and PlantUML diagrams from fenced code blocks.
- Embed raw HTML explicitly with `{{html}} ... {{/html}}`.
- Rewrite links to `.md` files so they point to generated `.html` files.

## Getting Started

Place your Markdown files next to the `_documint` directory, then open `_documint/index.php` through a PHP web server.

For local development:

```powershell
php -S localhost:8000 -t .
```

Then open:

```text
http://localhost:8000/_documint/index.php
```

Documint will generate `.html` files beside your Markdown files, plus:

- `_page_list/index.html`
- `_page_list/category-*.html`
- `sitemap.xml`

Before generating pages, copy `_documint/config.sample.php` to `_documint/config.php`:

```bash
cp _documint/config.sample.php _documint/config.php
```

Then change the generation ID and password in `_documint/config.php`:

```php
define('DOCUMINT_AUTH_ID', 'admin');
define('DOCUMINT_AUTH_PASSWORD', 'your-password');
```

Browser generation is disabled until you change the default password. Git ignores `config.php`, and release packages contain only `config.sample.php`, so upgrading does not overwrite your settings. Do not include `config.php` in files published to a host that does not run PHP, such as GitHub Pages, because its contents would be readable.

When running from CI or another command-line environment, pass `--id`, `--password`, and `--mode` to authenticate and choose the generation mode:

```bash
php _documint/index.php --id=admin --password=your-password --mode=site
php _documint/index.php --id=admin --password=your-password --mode=readme-index
```

After a successful browser generation, authentication remains valid for one hour from login, so you do not need to re-enter the ID and password for each generation. On a shared computer, use the **Log out** button when you finish. CLI runs do not use this session and still require credentials each time.

Use `--mode=site` to generate each Markdown file as a same-named HTML file. Use `--mode=readme-index` to generate every `README.md` as `index.html` in the same directory instead of `README.html`, while generating all other Markdown files normally. A directory containing both `README.md` and `index.md` is rejected because both would produce `index.html`. You can also pass `--root-url` and `--base-path` when sitemap URLs need CI-specific values. Be careful when passing passwords on the command line because they may be saved in shell history.

CLI runs exit with status `0` on success. If any generation error occurs, the error is written to standard error and the process exits with status `1` after completing any recoverable generation work.

```bash
php _documint/index.php --id=admin --password=your-password --mode=site --root-url=https://example.com --base-path=docs
```

### Warnings

Documint reports the following problems as warnings and still generates the site:

- A link to a `.md` file that does not exist, or that is not generated as a page.
- A link to a heading that does not exist, such as `setup.md#instal` or `#nothing`. Upper and lower case are different, as in browsers. IDs in raw HTML are also accepted. Links written in raw HTML, and links to pages with another output extension such as `.php`, are not checked.
- An HTML file that Documint generated earlier, but whose Markdown source or category no longer exists. These files are excluded from `sitemap.xml`.

CLI runs write warnings to standard error. Add `--strict` to exit with status `1` when there is a warning, for example in CI:

```bash
php _documint/index.php --id=admin --password=your-password --mode=site --strict
```

To delete the outdated HTML files, add `--clean`, or select the delete option in the browser. Documint records the files it generates in `_page_list/.generated-files.json`, and deletes only recorded files whose content has not changed since then. HTML files that you wrote or edited are kept, and nothing is deleted when generation reports an error.

See the tutorial in [docs/README.md](docs/README.md).

## Template Tags

The HTML template can use these placeholders:

```text
{{title}}
{{body}}
{{sidebar}}
{{search}}
{{home_path}}
{{root_path}}
{{documint_version}}
```

- `{{title}}` is replaced with the page title.
- `{{body}}` is replaced with the converted Markdown body.
- `{{sidebar}}` is replaced with the converted `sidebar.md` content. No page is generated from `sidebar.md`, so it is not in page lists or `sitemap.xml`.
- `{{search}}` is replaced with a search box.
- `{{home_path}}` is replaced with the path to the home page: `index`, or `README` when there is no `index`, or the page list.
- `{{root_path}}` is replaced with the path to the directory of the site, such as `./` or `../`.
- `{{documint_version}}` is replaced with the version of Documint.

The paths are relative to each page, so the links work under any URL:

```html
<a href="{{home_path}}">Home</a>
<a href="{{root_path}}_page_list/index.html">Page Index</a>
<link rel="stylesheet" href="{{root_path}}style.css">
```

### Search

The default template has a search box. To add one to your own `template.html`, write `{{search}}` where it should appear, and generate the pages again. It also works on static hosting such as GitHub Pages.

- It searches titles, headings, categories, and body text. A page must contain every word separated by spaces.
- Words match any part of the text, so Japanese works. Upper and lower case, and full-width and half-width characters, are treated as the same.
- A result opens the heading whose section has the most of the words. When the page title has all of them, it opens the top of the page.
- The labels are Japanese when the template has `<html lang="ja">`, and English otherwise.

The page text is written to `_page_list/search-index.json`, which browsers load when the search box is first used. The following are not in the index:

- `sidebar.md`, diagrams, scripts, and HTML files that Documint did not generate.
- The headings and text of pages with an extension other than `.html` or `.htm`, because they can contain server-side code. Their titles and categories are searchable.

## Markdown Tags

### Page Title

Use `{{title Page Title}}` to set the page title explicitly.

```text
{{title Getting Started}}
```

When it is omitted, the title is the text of the first level-one heading, without Markdown and badges, or the file name.

Use `{{output_extension php}}` to change the generated file extension for an
individual Markdown page. A leading dot is optional, and the value may contain
ASCII letters and numbers only. When omitted, the extension is `html`.
The value `md` is rejected to protect the Markdown source. The output path
`sitemap.xml` is reserved for the generated sitemap, and `template.html` for the
HTML template.

```text
{{title Dynamic Page}}
{{output_extension php}}
```

This example generates `Dynamic Page` with the same template pipeline as usual,
but writes it beside the Markdown source using the `.php` extension. Links from
other Markdown pages to that source are rewritten to the generated `.php` path.
Generated pages with other valid extensions are included in the sitemap.

This takes priority over the first `# Heading` in the Markdown file.

### Links to Headings and Table of Contents

Headings have IDs made with the same rule as GitHub, so one link works both on GitHub and on the generated site:

```text
[Installation](setup.md#installation)
[About C#](languages.md#about-c)
```

Letters become lower case, spaces become hyphens, and symbols are removed. Japanese and other non-ASCII letters are kept. When a page has the same heading twice, the second ID ends with `-1`.

Use `{{toc}}` to show a table of contents with links to the headings of the page:

```text
{{toc}}
{{toc 2-4}}
```

The default levels are `2-3`, which means `##` and `###`. Headings printed by tags such as `{{category_list}}` are included. Headings in raw HTML are not included, and `{{toc}}` is not available in `sidebar.md`.

### Categories

Use `{{category ...}}` to assign one or more categories to a page and output links to the generated category pages.

```text
{{category Guide, Reference}}
```

Multiple categories are separated with commas.

Category pages are generated under `_page_list/category-{hash}.html`.

### Category Lists

Use `{{category_list}}` to output grouped page lists for all categories.

```text
{{category_list}}
```

You can filter categories:

```text
{{category_list Guide}}
{{category_list Guide, Reference}}
```

You can also choose the heading level:

```text
{{category_list size=3}}
{{category_list size=3, Guide, Reference}}
```

The heading level can be `1` through `6`.

Without other options, each category has its own list, so a page in two categories is listed twice. Add `match` to combine the categories into one list, where each page appears once:

```text
{{category_list match=all, Guide, Reference}}
{{category_list match=any, Guide, Reference}}
```

- `match=all` lists pages that belong to every category (AND). The heading is `Guide + Reference`.
- `match=any` lists pages that belong to at least one category (OR). The heading is `Guide / Reference`.

Options come before the category names, in any order. See [Category Filters](docs/category-filter.md) for examples.

### Page List

Use `{{page_list}}` to output links to all discovered Markdown pages.

```text
{{page_list}}
```

Documint also generates the full page list at `_page_list/index.html`.

### Include Files

Use triple braces to include another file:

```text
{{{ filename }}}
```

- `.pu` files are rendered as PlantUML.
- `.html` and `.htm` files are included as HTML fragments.
- Other files are included as Markdown.

File names may contain spaces, hyphens, underscores, and non-ASCII characters, but not braces. Generation reports an error when the file does not exist.

### Raw HTML Blocks

Use `{{html}} ... {{/html}}` when you want to write raw HTML directly in a Markdown page.

```text
{{html}}
<div class="alert alert-info">This HTML is emitted as-is.</div>
{{/html}}
```

Inside an HTML block, Markdown and Documint tags are not interpreted.

## Diagrams and Code

Documint supports these fenced blocks:

````text
```mermaid
graph TB
  Start --> End
```

```plantuml
@startuml
class Example
@enduml
```

```source
<p>This source block is emitted directly.</p>
```
````

It also supports PlantUML blocks that start with `@startuml` and end with `@enduml`.

#### PlantUML Server

PlantUML diagrams are rendered by an external server. When someone opens a page, their browser sends the diagram source to that server as part of the image URL. By default, this is the public server at `https://www.plantuml.com/plantuml`.

For confidential diagrams, set `DOCUMINT_PLANTUML_SERVER_URL` in `_documint/config.php`, then generate the pages again:

```php
// Use your own server. Specify the part of the URL before '/svg/'.
define('DOCUMINT_PLANTUML_SERVER_URL', 'https://plantuml.example.com');
```

```php
// Send nothing and show the diagram source instead.
define('DOCUMINT_PLANTUML_SERVER_URL', '');
```

The server must be reachable from the viewer's browser, so `localhost` works only on your own computer. Use an HTTPS server when the pages are published over HTTPS.

## Acknowledgements

Documint uses [Parsedown](https://github.com/erusev/parsedown) as its PHP Markdown parser.
