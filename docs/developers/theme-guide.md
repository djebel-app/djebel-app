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
| `dj_theme_uri` slug | `https://djebel.com/themes/djebel-<name>` | `…/djebel-clear` |
| `app.ini` `theme_id` | `djebel-<name>` | `djebel-clear` |
| data subdir | `getCorePrivateDataDir(['theme' => 'djebel-<name>'])` | `…/themes/djebel-clear` |

### Tier 2 — Global namespace: `djebel-theme-<name>`

These float loose in a namespace shared with plugins, core, and the browser, so they carry
the **fully-described** prefix.

| What | Form | Example |
|------|------|---------|
| `dj_text_domain` | `djebel-theme-<name>` | `djebel-theme-clear` |
| CSS / JS classes & ids | `djebel-theme-<name>-<descriptor>` | `djebel-theme-clear-site-header` |

### Tier 3: hooks, `app.theme.<name>.*`

Hook names already say `theme`, so the theme's part is the bare snake_case `<name>`, the same as
`app.plugin.<name>.*` for a plugin.

| What | Form | Example |
|------|------|---------|
| hook namespace | `app.theme.<name>.<part>_start` / `_end` | `app.theme.clear.sidebar_end` |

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

A new theme gets its repo in https://github.com/djebel-app-themes/ and its folder under
`dj-content/themes/` in the site that needs it first, following
[Start a new plugin, theme or lib](plugin-guide.md#start-a-new-plugin-theme-or-lib).

## Theme Header

The main file is `index.php` and opens with a header comment block. `dj_theme_uri` is the
repo-context (Tier 1) form, `dj_text_domain` the global (Tier 2) form:

```php
<?php
/*
dj_theme_name: Clear
dj_theme_uri: https://djebel.com/themes/djebel-clear
dj_description: Clean, minimal blog theme. Large serif fonts, centered layout with sidebar.
dj_version: 1.0.0
dj_tags: minimal, clean, blog, serif, sidebar
dj_stable_version: 1.0.0
dj_requires_php: 7.4
dj_min_dj_app_ver: 1.0.0
dj_tested_with_dj_app_ver: 1.0.0
dj_author_name: Svetoslav Marinov (Slavi)
dj_company_name: Orbisius
dj_author_uri: https://orbisius.com
dj_text_domain: djebel-theme-clear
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

## What djebel puts into the page by itself

Djebel adds these to every page a theme draws. The theme needs no code for any of them. Only djebel's
own error page, shown when the theme has none, goes out without them.

| What | Where it lands | Who changes it |
|---|---|---|
| what plugins print on `app.page.html.head` | before `</head>` | any plugin, with `addAction()` |
| what plugins print on `app.page.html.body.start` | right after the `<body>` tag | the same |
| what plugins print on `app.page.html.body.end` | before `</body>` | the same |
| CSS, JS and icons registered with `Dj_App_Assets::register()` or in the site's `[assets]` section | CSS and icons before `</head>`, JS before `</body>` | the `placement` of the asset |
| classes for the address: `/products/shoe` gives `dj-app-page-products`, `dj-app-page-shoe` and `dj-app-page-products-shoe`, among others | on `<body>`, beside the theme's own | the `app.page.body_class` filter, an array of class names |
| the `generator` meta tag | before `</head>` | `[app] output.render_generator = 0` leaves it out |

The parts a theme shows through djebel's shortcodes have their filters too, the same in every theme:

| The part | Its filters |
|---|---|
| `[djebel_page_nav]` | `app.page.menu.items`, the `<li>` of each top entry with its children inside; `app.page.menu.html`, the whole menu. Neither runs on a site with no `[page_nav]` entries |
| `[djebel_page_content]` | `app.page.content`, the content of a page file; `app.page.set_content`, the content a plugin hands over |
| `[djebel_page_footer]` | `app.page.render.footer`, the footer's text; `app.page.render.footer.powered_by`, the "Powered by" link |
| the whole page | `app.page.full_content`, see [below](#whole-buffer-manipulation-apppagefull_content) |

A plugin can also step in while the theme loads:

| Hook | Kind | What it is for |
|---|---|---|
| `app.themes.current_theme` | filter | the theme's id, so one page can use another theme; `$ctx` has `page` and `full_page` |
| `app.core.theme.setup` | action | the theme's `functions.php` is loaded and nothing is drawn yet |
| `app.themes.current_theme_page_file_candidates` | filter | the page files tried for an address, in order |
| `app.core.theme.page_file_not_found` | filter | a file to show for an address that has none, before it becomes a 404 |
| `app.core.theme.theme_loaded` | action | the theme is done, also when it failed |

- **The theme's markup has `</head>`, `<body>` and `</body>`.** Djebel looks for them, and what belongs
  at a missing one is left out, with no error.
- **A theme that wants one of the three `app.page.html.*` hooks somewhere else fires it there itself,**
  `<?php Dj_App_Hooks::doAction('app.page.html.body.end'); ?>`. Djebel then leaves that one alone, so
  nothing is printed twice.
- **What a plugin prints on those three is finished HTML.** Djebel fires them after the shortcodes and
  magic vars were replaced, so one printed there stays as text. In a theme that fires the hook itself it
  would be replaced, so a plugin counts on neither, and never prints text a visitor typed there.

## A theme opens spots for plugins

Djebel knows where the head and the body are, not where a theme keeps its sidebar. So the theme opens a
spot at the start and at the end of each part where a plugin may have something to show, and the plugin
prints its box there without anyone editing the template. The theme stays design only: what is shown in
a spot, and when, is the plugin's job. `djebel-clear` is the theme to copy.

```php
<aside class="djebel-theme-clear-sidebar">
    <?php Dj_App_Hooks::doAction('app.theme.clear.sidebar_start'); ?>
    [djebel_clear_sidebar_about]
    <?php Dj_App_Hooks::doAction('app.theme.clear.sidebar_end'); ?>
</aside>
```

| Spots | Where they are |
|---|---|
| `header_start`, `header_end` | inside `<header>` |
| `content_start`, `content_end` | inside `<main>`, around the page's content |
| `sidebar_start`, `sidebar_end` | inside the sidebar's tag |
| `footer_start`, `footer_end` | inside `<footer>` |

- **Themes share these names,** so a plugin reaches a spot in every theme that opens it, with a star for
  the theme's name:

  ```php
  Dj_App_Hooks::addAction('app.theme.*.sidebar_end', [$obj, 'renderBox']);
  ```

- **A spot is opened where it is needed.** A part the theme doesn't have, or where nobody would add
  anything, gets none. A part besides these four gets a pair of its own, `<part>_start` and
  `<part>_end`.
- **The spot is inside the part's tag,** so what a plugin prints there takes the look of that part.
- **Nothing is wrapped around a spot.** With no plugin listening the page stays as it was.
- **What is printed in a spot is part of the template:** a `[shortcode]` in it is rendered. Text a
  visitor typed is therefore never printed there (see [Magic vars &
  shortcodes](#magic-vars--shortcodes)).
- **A function in `functions.php` that gives a value or draws something** has its hook like one in a
  plugin: [Every function has its hook](plugin-guide.md#every-function-has-its-hook-mandatory).
- **A test pins where each spot is.**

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
