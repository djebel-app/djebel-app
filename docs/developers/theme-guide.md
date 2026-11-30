# Djebel Theme Guide

The theme counterpart to [plugin-guide.md](plugin-guide.md). Themes follow the **same
tiered rule** — drop the redundant `theme` where the thing already sits inside a themes
container; keep the full `djebel-theme-` only where the identifier floats loose in a global
namespace.

## Naming Conventions (MANDATORY)

For a theme named `<name>` (e.g. `clear`):

### Tier 1 — Repo-context: `djebel-<name>`

These already live inside a themes container (a themes org, the `dj-content/themes/` dir,
the `data/app/themes/` dir, the `djebel.com/themes/` URL), so repeating `theme` is redundant.

| What | Form | Example |
|------|------|---------|
| repo / directory | `djebel-<name>` | `djebel-clear` |
| `theme_uri` slug | `https://djebel.com/themes/djebel-<name>` | `…/djebel-clear` |
| `app.ini` `theme_id` | `djebel-<name>` | `djebel-clear` |
| data subdir | `getCorePrivateDataDir(['theme' => 'djebel-<name>'])` | `…/themes/djebel-clear` |

### Tier 2 — Global namespace: `djebel-theme-<name>`

These float loose in a namespace shared with plugins, core, and the browser, so they carry
the **fully-described** prefix.

| What | Form | Example |
|------|------|---------|
| `text_domain` | `djebel-theme-<name>` | `djebel-theme-clear` |
| CSS / JS classes & ids | `djebel-theme-<name>-<descriptor>` | `djebel-theme-clear-site-header` |

### Reserved prefix — `dj-app-*`

`dj-app-*` is the **core framework** CSS prefix (e.g. `dj-app-menu-container`,
`dj-app-default-body`). Themes and plugins must **not** redefine those — use your own
`djebel-theme-<name>-*` / `djebel-plugin-<name>-*` classes and let the core ones be.

### CSS / id names must be DESCRIPTIVE

Name the element by its role, never by an abbreviation:

- ✅ `djebel-theme-clear-site-header`, `djebel-theme-clear-sidebar`, `djebel-theme-clear-nav`
- ❌ `djebel-theme-clear-h`, `djebel-theme-clear-s1`

## Official themes and everyone else's

The `djebel-` prefix is for **official** themes ONLY — the ones the djebel maintainers
publish; they live at https://github.com/djebel-app-themes/. Any other theme never takes a `djebel-` name — it carries its owner's prefix the
same way a non-official plugin does: dir, `text_domain` and CSS prefix `<owner>-<name>`,
with no `theme` in the name. (See the official plugins section in
[plugin-guide.md](plugin-guide.md).)

## Theme Header

The main file is `index.php` and opens with a header comment block. `theme_uri` is the
repo-context (Tier 1) form, `text_domain` the global (Tier 2) form:

```php
<?php
/*
theme_name: Clear
theme_uri: https://djebel.com/themes/djebel-clear
description: Clean, minimal blog theme. Large serif fonts, centered layout with sidebar.
version: 1.0.0
tags: minimal, clean, blog, serif, sidebar
stable_version: 1.0.0
min_php_ver: 5.6
min_dj_app_ver: 1.0.0
tested_with_dj_app_ver: 1.0.0
author_name: Svetoslav Marinov (Slavi)
company_name: Orbisius
author_uri: https://orbisius.com
text_domain: djebel-theme-clear
*/
?>
```

## Magic vars & shortcodes

The theme markup uses core-replaced placeholders — see `replaceMagicVars()` in core
`src/core/lib/util.php` for the authoritative list — such as `__SITE_TITLE__`,
`__SITE_WEB_PATH__`, `__SITE_URL__`, and `__THEME_URL__`. Navigation and page content are
pulled in through shortcodes like `[djebel_page_nav]`, so a theme stays pure layout/markup
and never hard-codes content.

A theme may register its own shortcodes from `functions.php` (see the section below for
enabling it) for composite blocks the markup can't express statically. Gotcha: a shortcode
renderer's OUTPUT is never re-scanned for shortcodes — don't emit `[...]` tags from a
renderer; keep plugin shortcodes literal in the template markup. That holds for text a visitor
typed too: a form drawn by a shortcode's renderer can show it again, and a `[tag]` in it stays
text. Nothing else is kept out of the search: the template's own markup, page content a plugin
sets and whatever is printed while the page content renders are all searched. So a typed value
is printed from a shortcode's renderer, never from a template or a page-content listener.

More about how tags are read:

- A tag is matched by its whole name, so `[gallery_big]` is never rendered by `gallery`.
- A registered tag written inside another tag's param is rendered, and its output takes its
  place in the value: `[box title="© [djebel_date_year] Me"]` hands `box` the title with the
  year in it, whichever of the two shortcodes was registered first. Write the inner tag's name
  the way it was registered, with underscores. That goes one level deep: a tag inside a tag
  inside a param is not rendered. What the inner
  tag printed is only ever a value: it cannot add or change another param of the outer tag,
  and a `[tag]` in it stays text. So a shortcode's renderer never runs the engine on a param
  it was handed.
- Any other bracket in a value ends the tag at its first `]`, `name="items[]"` for one.
- Tags render in the order their shortcodes were registered, not the order they sit in the
  template, and a tag renders only when the page holds it. A tag inside a param renders with
  the tag it sits in.

## `functions.php` is OPT-IN — a theme that ships one will fatal without it

Core does NOT load a theme's `functions.php` by default. It is loaded only when the site's
`app.ini` opts in:

```ini
[site]
theme_load_functions = 1
```

This is deliberate — Djebel enables what a site actually needs rather than paying for it
everywhere. The consequence to plan for: if `index.php` (or any template) references a
class or function defined in `functions.php` and the site has NOT set the flag, core
silently skips the file and the page dies with a bare
`Class "Your_Theme_Class" not found` — with nothing pointing at the missing config key.

So, when a theme ships a `functions.php`:

- Say so in the theme's readme, and state that `theme_load_functions = 1` is REQUIRED.
- Set it in every site that uses the theme, at the same time you set `theme_id`.
- Adding a class reference to a template is a TWO-SIDED change — the flag is the other side.

`theme_load_main_file` is a separate flag with the OPPOSITE default: the theme's main file
loads unless a site sets it to `0`. Sites that render entirely from a plugin (a downloads
or API endpoint, say) turn both off and no theme file is loaded at all.

## Whole-buffer manipulation (`app.page.full_content`)

The ENTIRE rendered page passes through the `app.page.full_content` filter before output —
core itself rides it for shortcode replacement and magic-var / asset-link rewriting. When a
theme needs a site-specific tweak the static markup can't express, don't put PHP in the
template — add a focused listener in `functions.php` and change ONLY the specific case via
the filter. Templates stay static markup; the dynamic exception lives in one method.

Rules for a buffer filter:

- Cheapest checks first — early-return so the common case pays nearly nothing.
- Parse only the region you need (e.g. the first 100 chars for the `<html>` tag), then
  reassemble the buffer.
- Always return the buffer — unchanged on any no-match or `preg_*` error.

Example — the template ships static `<html lang="en">`; the theme class rewrites the
attribute only when the site's `[site] lang` config differs:

```php
// functions.php — inside the theme class's register()
Dj_App_Hooks::addFilter('app.page.full_content', [ $this, 'filterHtmlLang' ]);

public function filterHtmlLang($buff, $ctx = [])
{
    if (empty($buff)) {
        return $buff;
    }

    $options_obj = Dj_App_Options::getInstance();
    $site_lang = $options_obj->get('site.lang', 'en');

    // The theme markup already ships lang="en"
    if ($site_lang == 'en') {
        return $buff;
    }

    // The <html> tag sits at the very start — parse only the first 100 chars.
    $head_chunk = substr($buff, 0, 100);

    if (stripos($head_chunk, '<html') === false) {
        return $buff;
    }

    $site_lang_esc = Djebel_App_HTML::escAttr($site_lang);

    // Matches lang="..." inside the opening <html ...> tag; replaces only the value.
    $replacement = '${1}' . $site_lang_esc . '${2}';
    $new_head_chunk = preg_replace('#(<html\b[^>]*\blang=")[^"]*(")#i', $replacement, $head_chunk, 1);

    if (empty($new_head_chunk) || $new_head_chunk == $head_chunk) {
        return $buff;
    }

    $rest_chunk = substr($buff, 100);
    $buff = $new_head_chunk . $rest_chunk;

    return $buff;
}
```

## Error pages

A plugin or a theme that finds the address names nothing it can show marks the page as an error:

```php
$page_obj = Dj_App_Page::getInstance();

$error_params = [
    'code' => 404,
];

$page_obj->setError($error_params);
```

`code` is any HTTP error code from 400 to 599. `title` and `msg` are optional text for the visitor;
without them the visitor reads a default for the code. The response answers with the code, and
`getError()` returns what was set.

Core marks a 404 by itself when no plugin content, page file or template serves the address. The
theme's `index.php` serves only the home page: it is already rendering, so it never counts as the
page for another address.

What the visitor sees, first match wins:

1. Content a plugin set with `setContent()`, under the error's code.
2. The theme's own page for the code: `pages/404.php` for a 404, `pages/503.php` for a 503, inside
   the theme's layout. The `app.themes.error_page_file` filter can name another file; its context
   carries `code`.
3. Djebel's own page, when the theme has none. It replaces the whole theme page, so the page the
   address would normally get never goes out under an error code.

A theme needs no error page at all; djebel's page is the default.

## Legacy themes (migrate later)

The `clear` theme's `text_domain` is already on the Tier 2 form (`djebel-theme-clear`). Still
legacy and to migrate deliberately (not as a side effect of other work): the theme directory
and `app.ini` `theme_id` (`clear` → Tier 1 `djebel-clear`), and the `clear-*` CSS classes
(→ Tier 2 `djebel-theme-clear-*`).
