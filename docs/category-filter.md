{{title Category Filters}}

# Category Filters

![Three ways to list the Required and Engineer categories: one list per category, only pages in both, and all pages without duplicates](images/category-filter.svg)

A page can belong to several categories. `{{category_list ...}}` can list those categories one by one, or combine them to answer a question such as "What must engineers read?"

## At a Glance

| Tag | Pages in the list | Condition |
| --- | --- | --- |
| `{{category_list Required, Engineer}}` | One list for each category | Separate |
| `{{category_list match=all, Required, Engineer}}` | Pages in every category | AND |
| `{{category_list match=any, Required, Engineer}}` | Pages in at least one category | OR |

The lists below are generated from the pages of this site, including this page.

## One List per Category

Without `match`, each category has its own heading. A page that belongs to both categories is listed twice.

```text
{{category_list size=3, Required, Engineer}}
```

{{category_list size=3, Required, Engineer}}

## Pages in Every Category

`match=all` keeps only the pages that belong to all of the categories. The names in the heading are joined with `+`.

```text
{{category_list size=3, match=all, Required, Engineer}}
```

{{category_list size=3, match=all, Required, Engineer}}

## Pages in Any Category

`match=any` lists the pages that belong to at least one of the categories, and each page appears once. The names in the heading are joined with `/`.

```text
{{category_list size=3, match=any, Required, Engineer}}
```

{{category_list size=3, match=any, Required, Engineer}}

## Which One to Use

| You want to show | Use |
| --- | --- |
| An index with a section for each topic | No `match` |
| A reading list for one audience, such as required pages for engineers | `match=all` |
| One list for related topics, such as setup and troubleshooting | `match=any` |

## Rules

- Write the options before the category names. `size` and `match` can be in either order.
- You can combine two or more categories.
- When no page matches, only the heading is displayed.
- An invalid option, such as `match=both`, is reported as a warning, and the list is not displayed.
- Links from `{{category ...}}` are not affected. Each link opens the list of one category.

See [Category Workflow](category-workflow.md) for ways to choose categories.

{{category Engineer, Reference, Guide, Moriya}}
