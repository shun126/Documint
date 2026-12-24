{{title Feature Reference}}

# Feature Reference

![Feature Reference](images/feature-reference.png)

This page is a working reference for Documint-specific syntax. It is intentionally detailed so it can also be used as a generation check.

{{toc 2}}

## Page Title

Use `{{title ...}}` to set the generated HTML title and page-list title.

```text
{{title Feature Reference}}
```

If the title tag is omitted, Documint uses the text of the first `# Heading`, without Markdown and badges.

## Heading Links and Table of Contents

Headings have IDs made with the same rule as GitHub. Link to a heading with its ID:

```text
[Category Lists](#category-lists)
[Workflow example](category-workflow.md#example)
```

- [Category Lists](#category-lists)
- [Workflow example](category-workflow.md#example)

A link to a heading that does not exist is reported as a warning when the site is generated.

Use `{{toc}}` to show links to the headings of a page. The list at the top of this page is an example. The default levels are 2 and 3, and you can choose others:

```text
{{toc}}
{{toc 2-4}}
{{toc 2}}
```

## Output extension metadata

The generated extension defaults to `html`. Set it per page with
`{{output_extension ...}}`; for example, the following page is written as a
`.php` file:

```text
{{output_extension php}}
```

The leading dot is optional. Only ASCII letters and numbers are accepted, and
links to the Markdown source are rewritten to use the selected extension.
The `md` extension is rejected to protect the source, and `sitemap.xml` is
reserved for the generated sitemap. Pages with other valid output extensions
are included in that sitemap.

## Categories

Use `{{category ...}}` to assign one or more categories and print links to the generated category pages.

```text
{{category Reference, GenerationCheck, Moriya}}
```

Categories can describe topic, audience, importance, owner, or author signature.

{{category Reference, GenerationCheck, Moriya}}

## Category Lists

Use `{{category_list}}` to show all category groups:

{{category_list size=3}}

You can also filter to specific categories:

{{category_list size=3, Required, Reference, Moriya}}

Add `match=all` or `match=any` to combine categories into one list. See [Category Filters](category-filter.md).

{{category_list size=3, match=all, Reference, Guide}}

## Search

Write `{{search}}` in `template.html` to show a search box. The box at the top of this page is an example. It searches titles, headings, categories, and body text without a server. A result opens the heading that matches best.

```text
{{search}}
```

## Page List

Use `{{page_list}}` to show every Markdown page discovered by Documint:

{{page_list}}

Documint also generates the full list at `_page_list/index.html`.

## Sidebar

The sidebar is loaded from the nearest `sidebar.md`. This site includes `docs/sidebar.md`, so pages under `docs/` use that sidebar. A sidebar is not a page, so it is not in page lists.

## Mermaid

```mermaid
graph TB
  Markdown[Markdown files] --> Generator[_documint/index.php]
  Generator --> Html[HTML pages]
  Generator --> Lists[Page and category lists]
```

## PlantUML

```plantuml
@startuml
interface MarkdownSource
class Documint
class HtmlPage

MarkdownSource --> Documint
Documint --> HtmlPage
@enduml
```

The viewer's browser sends the diagram source to a PlantUML server. Set `DOCUMINT_PLANTUML_SERVER_URL` in `_documint/config.php` to use your own server, or set it to an empty string to show the source without sending it.

## Code

```php
<?php
echo "Hello from Documint";
```

## Raw HTML

Use `{{html}} ... {{/html}}` for raw HTML that should be emitted as-is.

{{html}}
<div class="alert alert-info">
  This block is raw HTML inside a Markdown page.
</div>
{{/html}}
