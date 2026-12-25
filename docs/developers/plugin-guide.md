# Djebel Plugin Guide

How to build a Djebel plugin, and — most importantly — the **naming conventions** every
plugin MUST follow. Consistency is the #1 rule: a reader should be able to guess a plugin's
dir, CSS classes, hooks, and option keys from its name alone, with zero surprises.

## Keep it lean — one job per plugin

Djebel plugins are **lean**: 0% body fat, only what's truly needed. A plugin does **one job**
and exposes hooks so *other* plugins can extend it — it never absorbs adjacent concerns.

- `djebel-contact` renders a contact form and emails it. That's all — it does **not** log
  submissions, write a DB row, or ping Slack.
- Persistence, notifications, analytics, and the like are **separate add-on plugins** that
  listen on the hooks the core plugin fires (see [Extend via hooks](#extend-via-hooks--add-on-plugins)).

The test: if a responsibility could be peeled off and the plugin still does its core job, it
doesn't belong inside the plugin — it's an add-on.

Code another plugin or a CLI tool could reuse is not a plugin's job either: it goes into a lib
(`lib-guide.md`), and the plugin calls it.

## Naming Conventions (MANDATORY)

A plugin's name appears in several places, and the prefix it carries depends on **where** it
appears. The rule is one idea: **drop the redundant `plugin` wherever the thing already sits
inside a "this is a plugin" container; keep the full `djebel-plugin-` only where the
identifier floats loose in a global namespace.** There are three tiers.

For a plugin named `<name>` (e.g. `contact`):

### Tier 1 — Repo-context: `djebel-<name>`

These already live inside a plugins container (a plugins org, the `app/plugins/` dir, the
`data/app/plugins/` dir, the `djebel.com/plugins/` URL, the `plugins.` options section), so the
container already says "plugin" — repeating it is redundant.

| What | Form | Example |
|------|------|---------|
| repo / directory | `djebel-<name>` | `djebel-contact` |
| data subdir | `getCorePrivateDataDir(['plugin' => 'djebel-<name>'])` | `…/plugins/djebel-contact` |
| option keys | `plugins.djebel-<name>.<key>` | `plugins.djebel-contact.to_email` |

### Tier 2 — Global namespace: `djebel-plugin-<name>`

These float loose in a namespace shared with the theme, every other plugin, core, and the
browser. They carry the **fully-described** prefix so two plugins can never collide.

| What | Form | Example |
|------|------|---------|
| CSS / JS classes & ids | `djebel-plugin-<name>-<descriptor>` | `djebel-plugin-contact-email-input` |
| form field names | `djebel_plugin_<name>_<field>` | `djebel_plugin_contact_email` |
| PHP class | `Djebel_Plugin_<Name>` | `Djebel_Plugin_Contact` |

### Tier 3 — Hooks: `app.plugin.<name>.*`

Hook names are already namespaced under `app.plugin.`, so the plugin segment is just the
bare snake_case `<name>`. Repeating `djebel_plugin_` would be redundant.

| What | Form | Example |
|------|------|---------|
| hook namespace | `app.plugin.<name>.<action>` | `app.plugin.contact.message_processed` |

### CSS / id names must be DESCRIPTIVE

The `<descriptor>` names the element by its **role**, never by an abbreviation or index:

- ✅ `djebel-plugin-contact-email-input`, `djebel-plugin-contact-submit-btn`,
  `djebel-plugin-contact-message-textarea`
- ❌ `djebel-plugin-contact-e1`, `djebel-plugin-contact-f2`, `djebel-plugin-contact-x`

## Official plugins and everyone else's

The `djebel-` prefix is for **official** plugins ONLY — the ones the djebel maintainers
publish. Every other plugin never takes a `djebel-` name, whether it stays private to its
owner's sites, is written for one site, or is shared with other people: it carries its
**owner's prefix** in the same place, through the same tiers. A `djebel-` name then always
means "official".

The official ones each live in their own GitHub organization:

- Plugins — https://github.com/djebel-app-plugins/
- Themes — https://github.com/djebel-app-themes/
- Libs — https://github.com/djebel-app-libs/

| Tier | Official | Everyone else |
|------|----------|---------------|
| repo-context | `djebel-<name>` | `<owner>-<name>` |
| global namespace | `djebel-plugin-<name>` | `<owner>-<name>` |
| hooks | `app.plugin.<name>.*` | `app.plugin.<name>.*` (same) |

An owner-prefixed name never includes the word `plugin` or `theme`.

Example: a download plugin named `dl`, owned by Orbisius, has the dir and CSS prefix
`orbisius-dl` and the class `Orbisius_Dl`.

## Distribution — one plugin, one repo, many sites

A **distributable** plugin lives in its **own git repo** — never inside a
site's repo, and never inside djebel-app itself. **djebel-app stays pristine: the core never
gains feature code.** Each site that uses the plugin pulls it in as a **git submodule** under
that site's plugin dir (`dj-content/system_plugins/<plugin>` for a system plugin,
`.../plugins/<plugin>` for a regular one), so every site shares one source of truth and no
plugin code is ever committed into the site's own repo.

- Decide the home by *is it distributable?*, not *who needed it first*. A plugin first built
  because one site needed it is still distributable if it's generic — give it its own repo.
  A repo of its own does not make a plugin official: it keeps its owner's prefix unless the
  djebel maintainers publish it.
- **A new plugin, theme or lib starts in the site that needs it,** never in a checkout of its own:
  [Start a new plugin, theme or lib](#start-a-new-plugin-theme-or-lib) has the steps.
- **Fix once, pull everywhere:** edit + commit + push from inside any site's submodule
  checkout (the commit lands in the **plugin** repo); every other site then runs
  `git submodule update --remote <plugin>` and bumps its pinned pointer.
- Two gotchas: a submodule checks out **detached** — run `git checkout main` inside it before
  committing, or the commit is orphaned; and each change is **two commits** — one in the
  plugin repo (the fix), one in the site repo (the moved pointer). A site only sees the fix
  once its pointer is bumped — that's the feature: each site pins a known-good version.
- A **private** plugin (`<owner>-<name>`) is the exception — nothing to distribute, so it
  can stay in its site's repo.

### Start a new plugin, theme or lib

An official one gets its repo in the GitHub organization of its kind, and its folder in the site
that needs it first:

| Kind | Organization | Folder in the site |
|------|--------------|--------------------|
| plugin | https://github.com/djebel-app-plugins/ | `.ht_djebel/app/plugins/<name>`, or `dj-content/plugins/<name>` |
| theme | https://github.com/djebel-app-themes/ | `dj-content/themes/<name>` |
| lib | https://github.com/djebel-app-libs/ | `.ht_djebel/app/lib/<lib_id>` |

Anyone else's goes under its owner's account, with its owner's prefix
([Official plugins and everyone else's](#official-plugins-and-everyone-elses)).

1. Create the repo on GitHub, empty: no readme, licence or `.gitignore`, so the first push has
   nothing to merge.
2. Make the site's folder its checkout. This works whether the folder is empty or already holds
   the first files:

   ```bash
   cd <site root>/.ht_djebel/app/plugins/djebel-<name>
   git init -b main
   git remote add origin https://github.com/djebel-app-plugins/djebel-<name>.git
   ```

3. Commit, then push the branch once with `-u`, which pairs it with its branch on GitHub, so the
   pushes after it need nothing more: `git push -u origin main`.
4. From the site root, register the folder as a submodule. It takes the checkout that is already
   there, with nothing to clone. Then commit `.gitmodules` and the folder in the site's repo:

   ```bash
   cd <site root>
   git submodule add https://github.com/djebel-app-plugins/djebel-<name>.git .ht_djebel/app/plugins/djebel-<name>
   ```

A **public** repo takes its **https** address (`https://github.com/<org>/<repo>.git`), so any
server clones it with no key: ssh to GitHub always needs a key the server holds, even for a public
repo. Only a **private** repo takes the **ssh** address (`git@github.com:<org>/<repo>.git`), which
a server pulls with its deploy key. An anonymous request to `https://github.com/<org>/<repo>`
tells them apart (200 public, 404 private); the form of the entries already in `.gitmodules` does
not.

## Plugin Header

The main file is `plugin.php` and opens with a header comment block. A plugin carries only the
fields it needs:

```php
<?php
/*
dj_plugin_name: Djebel Contact
dj_description: Contact form plugin
dj_version: 1.0.0
dj_license: GPL-2.0-or-later
dj_requires_lib: djebel-core-lib-mailer
*/
```

Every field starts with `dj_`, which tells a reader that the field is djebel's. Its name is the same
in the header and in the code. Djebel ignores a field without the prefix, `version` for example.

Every plugin has these four:

- `dj_plugin_name`: the name people see; it also marks the file as a plugin.
- `dj_description`: one line on what the plugin does.
- `dj_version`: the release tool names the zip after it, and a bundle lists it.
- `dj_license`: `GPL-2.0-or-later`.

The others go in only where they change something:

- `dj_load_priority`: a lower number loads first; a plugin without it loads at 50.
- `dj_requires_php`: a plain version, `8.1`, meaning that one or newer. On an older PHP the plugin is
  skipped. A range such as `^8.1` or `>=8.1` is not understood, and the check then stops nothing.
  The version djebel itself needs, 7.4, changes nothing.
- `dj_requires_lib`: the ids of the libs the plugin can't work without, separated by commas. When one
  is missing from the site's lib dir, the plugin is skipped and the log names the lib. A lib the
  plugin can do without stays off the list.
- `dj_requires_plugin`: the ids of the plugins it can't work without, separated by commas. Djebel
  does not check them yet.
- `dj_plugin_id`: the plugin's id, when it isn't the folder's name.

A misspelled requires field is never read as no requirement at all. A field one or two letters off
one of the three, `dj_require_lib` or `dj_requries_php` for example, or a `dj_require` name djebel
doesn't know, skips the plugin, and the reason names the field and the one it is closest to:
"Unknown field dj_require_lib. Did you mean dj_requires_lib?". The log gets the same line when
djebel reads the header. A system plugin, which may have no header, still loads.

`dj_requires_lib` only checks that the libs are there. The plugin still loads each one where it needs
it, with `Dj_App_Lib::loadLib('<lib_id>')`, so a request that never uses a lib doesn't pay for it.
The call works even when the site left `load_lib_loader` off.

Djebel keeps what it read from the headers in its cache and reads a header again when its
`plugin.php` changes time or size, so an edit shows on the next request. An edit that keeps the
file's size and lands in the same second as the one before shows once the entry expires, after 4
hours. Code that needs the headers without running any plugin, a tool listing a site's plugins for
example, calls `Dj_App_Plugins::getHeaders()`, which answers from the same cache.

## Bootstrapping

Grab the singleton and hook `app.core.init`. Use a named-method callable — never a closure:

```php
$obj = Djebel_Plugin_Contact::getInstance();
Dj_App_Hooks::addAction('app.core.init', [$obj, 'init']);
```

Register the plugin's own hooks/shortcodes inside `init()`.

### Headless: a caller with no page

An API or a worker can boot djebel with `app.core.headless` on (`config.md`): plugins load and
nothing is served. `app.core.init` fires there as on a page, so a plugin sets itself up as usual;
its shortcodes and page filters simply never run, since no page is drawn. Right after it,
`app.core.headless.init` fires for a plugin written for headless:

```php
$obj = Djebel_Plugin_Example::getInstance();
Dj_App_Hooks::addAction('app.core.headless.init', [$obj, 'checkRequest']);
```

A plugin that must act, or stay quiet, only in headless asks `Dj_App_Env::isHeadless()` from its
`init()`. On a djebel older than this mode the method is missing, so a plugin that may run there
checks `method_exists('Dj_App_Env', 'isHeadless')` first.

With no theme, a plugin that has to answer first, a limiter refusing a request say, answers with
`Dj_App_Request::json()`, which sends the Result and exits. A crash in headless prints no box; it
is logged with its ref.

### After the response: how the request went

Every request, a page, a JSON answer or a headless one, keeps one Result for its outcome, a
success until something marks it: `$req_obj->getResult()` on `Dj_App_Request`. A failure the
response code does not carry, such as a refused sign-in shown as a page, is marked on it
(`$res_obj->status(false)`); `json()` copies its answer's status in. A listener added with
`Dj_App_Hooks::addShutdownAction()` runs once the client has the response and gets `$ctx`:
`res_obj`, that Result, false once the response carries an error code, and `http_code`. A listener
may add its own fields to the Result for the listeners after it.

```php
Dj_App_Hooks::addShutdownAction([$obj, 'countRequest']);

public function countRequest($ctx = [])
{
    $is_success = $ctx['res_obj']->isSuccess();
    // ...
}
```

## Reading config

Plugin settings come from `app.ini` via the Options class, keyed by the Tier 1 slug, the same key
djebel's own `active` and `load_if_url` switches use for the plugin:

```php
$options_obj = Dj_App_Options::getInstance();
$to_email = $options_obj->get('plugins.djebel-contact.to_email', 'admin@localhost');
```

A plugin that stores data (CSV exports, caches, etc.) gets its data dir from the Tier 1
helper, keyed by its **own** slug — so data never lands in another plugin's tree:

```php
$params = [
    'plugin' => 'djebel-contact-log-csv',
];

$dir = Dj_App_Util::getCorePrivateDataDir($params);
```

## Every function has its hook (MANDATORY)

Give nearly every function of a plugin, 99% of them, a filter or an action of its own under the
plugin's namespace, `app.plugin.<name>.*`. Other code then extends or changes what the plugin does as
needed, with a listener, and nobody has to edit the plugin: an edited copy is lost at the next update.
`djebel-cache` is the plugin to copy.

| The function | Its hook | Example |
|---|---|---|
| returns a value | a filter over the finished value; only the check of what comes back follows it | `getOptions()`: `app.plugin.cache.options` |
| answers yes or no | a filter over the answer | `isShareable()`: `app.plugin.cache.is_shareable` |
| does some work | a filter over each thing it decides or sends, before it is used, and an action when the work is done | `handleHttpCache()`: the filters `app.plugin.cache.tag_content` and `app.plugin.cache.headers`, then the action `app.plugin.cache.page_handled` |
| saves, sends or deletes | also an action before it, where a listener refuses by throwing; the function catches it and tells the visitor | `app.plugin.contact.validate_data`, then `app.plugin.contact.message_processed` |
| prints HTML | an action at its start, its end or both | `app.plugin.contact.form_start`, `app.plugin.contact.form_end` |

```php
public function isShareable()
{
    $sent_fields = [];

    // ... adds each request field that makes the page one visitor's own, such as HTTP_COOKIE

    $ctx = [ 'personal_fields' => $sent_fields, ];

    $is_shareable = empty($sent_fields);
    $is_shareable = Dj_App_Hooks::applyFilter('app.plugin.cache.is_shareable', $is_shareable, $ctx);

    // No check needed: a listener that forgets its return gives null, which reads as no, the safe answer
    return $is_shareable;
}
```

- **Think of what another site would want to change:** the headers sent, the text of an email, the
  file written to, the fields of a record, the query, the HTML. Each of those gets a filter.
- **The hook says what the function gives or what happened,** so whoever knows the function can guess
  it: `options`, `is_shareable`, `headers`, `page_handled`.
- **`$ctx` carries the facts behind the value,** every one a listener needs to decide without working
  them out again.
- **Options share one filter,** `app.plugin.<name>.options`, over all of them as one array, so a
  listener changes several at once or only for one page. An option needs no filter of its own: djebel
  already runs one for each it reads with `get()`, `isEnabled()` or `isDisabled()` (not with
  `getSection()`), `app.core.filter.option_<key>`. For `djebel-cache.proxy_ttl` that is
  `app.core.filter.option_proxy_ttl`. It runs for every option of that name, whatever its section:
  `$ctx['level1']` is the section (`plugins`) and `$ctx['level2']` says whose it is (`djebel_cache`).
- **The value is checked after the filter, not before:** a listener can return anything, or forget to
  return. A wrong value never breaks the page and never opens what was closed: the plugin's own value
  stays, or the safe answer is taken.
- **An action fires before the function can end the request,** or its listeners never hear of it.
- **A rule that protects the visitors or the site stays out of the filter:** the function returns before
  the filter runs, and its docblock says so. The answer to a submitted form is never cached, for
  example, and no filter is asked about it. For a function whose whole job is protection, decide first
  what a listener may change there at all.
- **A function that cleans or escapes a value does it last,** after its filter. A listener may take more
  out; what it returns is cleaned like everything else, so it can't let anything through.
- **A secret never goes through a plugin's hook,** neither as the value nor in `$ctx`: a password, a salt,
  an API key. A listener that logs what it is given would write it into a file. So a secret stays out of
  the array of options too and is read where it is used. Djebel's own option filters still see it, so a
  listener on those never logs a value.
- **A hook changes nothing by itself:** with no listener the value comes back as it was. So a function
  that has no hook yet gets one the next time somebody works on it.
- **The other 1%** is a constructor, `getInstance()` and a function that only registers hooks.
- **Each hook has a test that fails without it, and a line in the plugin's readme.**

## Extend via hooks — add-on plugins

A plugin's job is fixed; its **extension points** are open. [Every function has its
hook](#every-function-has-its-hook-mandatory), so optional concerns live in their own tiny plugins that
listen to those hooks, and the core plugin never grows and never changes when you add a feature.

**The core plugin fires the event** (it owns the data, so it passes it along):

```php
$ctx = [
    'email' => $email,
    'message' => $message,
    'data' => $data,
];

Dj_App_Hooks::doAction('app.plugin.contact.message_processed', $ctx);
```

**An add-on plugin listens** — a separate, lean plugin (`djebel-contact-log-csv`) that does
nothing but persist:

```php
public function init()
{
    Dj_App_Hooks::addAction('app.plugin.contact.message_processed', [ $this, 'saveToCsv' ]);
}

public function saveToCsv($ctx)
{
    if (empty($ctx['data'])) {
        return;
    }
    // ...write $ctx['data'] to its OWN data dir (see Reading config)...
}
```

- The add-on writes to **its own** data dir — never the core plugin's dir or code.
- Delete the add-on and the core plugin still works; it just loses that one feature.
- Want a second sink (DB, webhook, a Google Sheet)? Another small plugin on the **same
  hook** — the core plugin never changes.
- A hook name shared by the firing plugin and its listeners is a **contract**: change one
  side, grep the other.

## Put something into the page

A plugin never asks the site owner to edit the theme. It prints into the page from a listener, and
djebel puts the output where it belongs:

```php
public function init()
{
    // Before </head>, in every theme
    Dj_App_Hooks::addAction('app.page.html.head', [$this, 'renderMetaTag']);

    // At the end of the sidebar, in every theme that opens that spot
    Dj_App_Hooks::addAction('app.theme.*.sidebar_end', [$this, 'renderBox']);

    // CSS before </head>; a .js file would go before </body>
    if (class_exists('Dj_App_Assets')) {
        Dj_App_Assets::register([ 'plugin' => 'my-plugin', 'file' => '/assets/main.css', ]);
    }
}
```

- `Dj_App_Assets` is there only when djebel draws a page: not in headless, and not with
  `[app] assets.load = 0`. Without the check the plugin would stop the request there.
- The places djebel fills by itself, and the filters over the menu, the content and the footer, are in
  the theme guide: [What djebel puts into the page by
  itself](theme-guide.md#what-djebel-puts-into-the-page-by-itself).
- The spots a theme opens are there too: [A theme opens spots for
  plugins](theme-guide.md#a-theme-opens-spots-for-plugins).
- A listener on an action prints with `echo`; what it returns is ignored.
- A box that a page's author places by hand is a shortcode, registered in `init()`.

## Turn a listener off for a moment — park it, don't remove it

Removing a listener to silence it briefly means putting it back **exactly** as it was: same
callback, same priority. Get the priority wrong on the way back and it returns in the wrong
place in the order, with nothing to tell you. Djebel keeps the entry and parks it instead:

```php
try {
    Dj_App_Hooks::disableFilter('app.page.content', [ $this, 'addBanner' ], 20);
    // ...render something this listener must not touch...
} finally {
    Dj_App_Hooks::enableFilter('app.page.content', [ $this, 'addBanner' ], 20);
}
```

A parked entry keeps its priority, so enabling puts it back where it was — nothing to
remember, nothing to re-derive.

**Omit the callback to park the WHOLE hook:**

```php
Dj_App_Hooks::disableAction('app.plugin.contact.message_processed');
```

A fully parked hook is invisible rather than empty: `hasFilter()` / `hasAction()` answer
false and `applyFilter()` hands the value straight back, so nothing downstream needs a
special case for it.

- `disableFilter` / `enableFilter` for filters; `disableAction` / `enableAction` for actions.
- Parking an action parks its deferred entry with it, so nothing replays after the response
  either — and enabling brings both back.
- Each returns **true** when at least one entry moved, so a mistyped hook name answers
  `false` instead of pretending it parked something.
- Re-enable in a `finally`. A parked hook stays parked for the rest of the request, and a
  listener that throws would otherwise leave it that way.
- Parking is for a **moment**; `removeFilter()` / `removeAction()` are for good.

## Legacy plugins (migrate later)

The sibling plugins' **dirs** already conform to Tier 1 (`djebel-utm`, `djebel-seo`,
`djebel-markdown`, `djebel-external-links`, `djebel-static-content`,
`djebel-simple-newsletter`), and so do their option keys. What's legacy is their **Tier 2** CSS,
which still uses the short `djebel-<name>` instead of `djebel-plugin-<name>`. Migrate it later,
and do **not** rename it as a side effect of other work.

`djebel-contact` is the reference implementation of the current naming convention, except its option
keys, which still read `plugins.djebel-plugin-contact.*` and move to `plugins.djebel-contact.*`
later.
