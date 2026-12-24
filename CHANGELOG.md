# Changelog

## 0.2.0 - 2026-12-25

### Added

- Added full-text search in the browser. The default template has a search box, and your own templates can add one with `{{search}}`. A result opens the heading that matches best.
- Added `{{toc}}`, which shows a table of contents. Choose the heading levels with a range, such as `{{toc 2-4}}`.
- Added IDs to headings with the same rule as GitHub, so links such as `setup.md#installation` work on the generated site.
- Added `match=all` and `match=any` to `{{category_list ...}}`, which list the pages in all or any of the categories as one list.
- Added warnings for links to Markdown files that do not exist or are not generated, and the `--strict` option to exit with status `1` when there is a warning.
- Added warnings for links to headings that do not exist, such as `setup.md#instal`. With `--strict`, they also set the exit status to `1`.
- Generated HTML files are now recorded. Files whose Markdown source or category no longer exists are reported and excluded from `sitemap.xml`. Use `--clean`, or the delete option in the browser, to delete them.
- Added the optional `DOCUMINT_PLANTUML_SERVER_URL` setting to choose the PlantUML server or to stop sending diagrams to an external server.

### Changed

- Renamed `_documint/config.php` to `_documint/config.sample.php` so that upgrades no longer overwrite the generation ID and password.
- Disabled browser generation while the default password is in use. Command-line generation is unchanged.
- Changed the default PlantUML server URL from HTTP to HTTPS.
- Text in two braces, such as `{{ user.name }}`, is no longer treated as an include tag.
- An invalid option in `{{category_list ...}}` is now reported as a warning. The tag was removed without a message before.

### Fixed

- Fixed `{{{ filename }}}` so that `.pu` files are rendered as PlantUML, and `.html` and `.htm` files are included as HTML fragments. They were processed as Markdown before.
- Fixed `{{{ filename }}}` so that file names may contain spaces, hyphens, underscores, and non-ASCII characters.
- Fixed Markdown tables, which had no Bootstrap style. A wide table now scrolls by itself instead of widening the page on a narrow screen.
- Fixed reference links such as `[guide][ref]` when a diagram, an `{{html}}` block, or an included HTML file is between the link and its definition. The link was displayed as text.
- Fixed headings that end with `#`, such as `# About C#`. The closing marker in `# Heading #` is no longer part of the page title.
- Fixed page titles and categories that were read from code blocks and `{{html}}` blocks, such as a `# comment` line in a shell script.
- Fixed page titles that contain `&`, `<`, `>`, `[`, or `]` in generated pages and page lists.
- Fixed category names that contain characters such as `<`, `[`, `#`, or `_` in category links and category lists.
- Fixed links in page lists and category lists, and URLs in `sitemap.xml`, for file names that contain spaces or symbols such as `&`, `#`, and `(`.
- Fixed templates that have two or more different tags on one line, such as `{{body}}` and `{{sidebar}}`. Only the first tag was replaced.
- Fixed the last line of Markdown files and templates when it is only `0` without a line break. The line was removed.
- Fixed the first line of Markdown files, templates, and included files that start with a UTF-8 byte order mark.

### Development

- Added a workflow that runs the regression tests for pull requests and pushes to `main`.

### Upgrade notes

- Release package: extract the new files over the old ones. Your existing `config.php` is kept. If you edited other files in `_documint`, such as `template.html`, back them up first.
- Git checkout: back up `_documint/config.php` before pulling, because the update removes the tracked file, then restore it. If you never edited it, copy `config.sample.php` to `config.php` and change the password.
- If you still use the default password, change it in `_documint/config.php`. You cannot generate pages from the browser until you do.
- The IDs `top` and `footer` in the default template are now `documint-top` and `documint-footer`, because a heading can have the same name. Update your own CSS or links if they use the old IDs. Your own templates are not changed.
- If you use the default template, generating the site now also writes the text of your pages to `_page_list/search-index.json`. To turn search off, use your own `template.html` without `{{search}}`.
- Markdown inside included `.html` and `.htm` files is no longer converted. For fragments written in Markdown, use another extension, such as `.txt`.
- `{{ filename }}` with two braces included a file by mistake. Use the documented `{{{ filename }}}` instead.
- A `{{{ filename }}}` tag that was ignored because of its file name now includes the file, or reports an error when the file does not exist.
- `{{title ...}}` and `{{category ...}}` inside a code block or an `{{html}}` block are now only displayed. Move them outside the block if they should apply to the page.
- HTML tags in a heading are shown as text when the heading is used as the page title. Use `{{title ...}}` to set a plain title.
- URLs in page lists and `sitemap.xml` are now percent-encoded, including non-ASCII file names. They still point to the same pages.
- HTML files left over from versions before this one are not in the record. Delete them by hand once if they are still listed in `sitemap.xml`.

## 0.1.1 - 2026-09-28

- Added per-page `{{output_extension ...}}` metadata for generating files such as `.php`.
- Updated Markdown link rewriting and sitemap discovery for custom output extensions.

## 0.1.0 - 2026-06-18

- Added the Documint public documentation pages for GitHub Pages.
- Added Markdown-to-HTML generation with templates and sidebars.
- Added page list and category page generation.
- Added multi-category support for topic, audience, importance, and author views.
- Added Mermaid, PlantUML, source block, raw HTML, and Markdown link rewriting examples.
- Added GitHub Actions deployment for the generated documentation site.
