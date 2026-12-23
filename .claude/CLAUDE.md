# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 10x PHP Engineering Philosophy

Djebel is developed by **10x PHP engineers** who live and breathe:

- **Performance optimization** — Every line of code is scrutinized for speed
- **Algorithm efficiency** — No wasteful operations, no redundant checks
- **Deep PHP knowledge** — Understanding language internals and behavior
- **Hyper-efficient code** — Simple, clean, auditable implementations

### Our Standards:
- **Zero tolerance for waste** — Removing redundant regex characters (`\w` already includes `_`!)
- **No magic, no references** — Clean, explicit code that can't be hacked
- **Professional patterns** — Always check function returns (like `preg_match`)
- **Speed-first decisions** — Explicit depth handling beats recursive calls
- **Security through simplicity** — Easy-to-audit code prevents vulnerabilities

**Result:** Djebel's core is optimized at the CPU instruction level. When you're targeting 1,000,000 sites, every microsecond counts.

**As Claude Code working on this project, I embody these principles in every line of code I write or review.**

## Development Commands

### Testing

**Read `docs/developers/testing.md` BEFORE writing a test or any test infrastructure.** It carries
the rules: one runner for the framework AND every addon (`php tools/testing/run.php [addon-dir]`,
dir optional, defaults to the cwd), an addon ships test files ONLY (never its own
`tests/bootstrap.php`), never invent a per-addon "am I testing" env var
(`Dj_App_Env::isInRunningUnitTests()` already answers it), semantic assertions, asserted
fixture writes, restored globals, and multi-byte cases.

How to RUN the suites — every flag and invocation form — is in `tests/readme_tests.md`.

**Driving `cfg()` values in a test — the framework way, never raw dotted putenv:**
- Set values through the CONVENTIONAL uppercase env keys via `Dj_App_Env::set()` —
  `Dj_App_Env::set('DJEBEL_APP_ERROR_LOG_FILE', $file);` (it takes a key => val array too).
- `cfg()` memoizes each value it resolves from a variable, a constant or its default under the RAW
  dotted key (`putenv('app.x=...')`), and the raw key is checked FIRST — so a memoized value beats
  your `DJEBEL_APP_X` var.
  Clear it with the built-in override attrib: `Dj_App_Config::cfg('app.x', '', [ 'override' => 1, ]);`
  (empty value + override REMOVES the raw env key; a non-empty value + override FORCES it).
- A value from the site's `[app]` section is never memoized: a test sets it with
  `Dj_App_Options::getInstance()->setData()`, backing the options up in `setUp()` and restoring
  them in `tearDown()` (see `Config_Test.php`).
- Do the `Dj_App_Env` backup/restore in `setUp()`/`tearDown()` (see `Env_Test.php` for the
  canonical shape) — never a per-test try/finally getenv/putenv dance.
- ❌ WRONG: `putenv('app.error_log_file=' . $file)` — drives the internal memoization key
  directly; it fights the config system instead of using its documented channels.

Quick reference:
- Framework suite the plain way: `cd tests && ./vendor/bin/phpunit`
- Anything, framework or addon: `php tools/testing/run.php [addon-dir]`
- Test configuration: `tests/phpunit.xml`

### Dependencies
- Test dependencies are managed in `tests/composer.json`
- Install test dependencies: `cd tests && composer install`

### Benchmarking — never trust the host CLI

**Read `.claude/benchmarking.md` BEFORE making or believing any perf claim.** The host
CLI has Xdebug loaded and macOS syscalls are several times slower than Linux — both
distort the *ratios*, not just the absolute numbers, so a conclusion drawn on the dev box
can be backwards. Measure in the `php:8.3-cli` container, report minimums, and
sanity-check the sign before reporting a delta.

### CLI Tools (`tools/`)

Four CLI tools live in `tools/`:
- **pkg.php** — Builds PHAR and/or source ZIP of djebel-app (uses PHP ZipArchive)
- **bundle.php** — Creates site bundles with plugins, themes, PHAR, and manifest
- **release.php** — Fast ozip-based packaging for djebel-app, plugins, and themes
- **testing/run.php** — Runs the test suite of the framework or of any addon (see Testing above)

**Every tool calls `Dj_App_Cli_Util::init()` right after loading `index.php`** — never a
hand-rolled `php_sapi_name()` check. One call refuses non-CLI (403 + die), routes errors
to stderr so stdout stays pipeable, unbuffers output, survives a dead output reader, and
bounds the run. It needs `Dj_App_Hooks`, so it goes AFTER the core load, not at the top.

**Exit codes: `$exit_code` before the `try`, `finally { exit($exit_code); }` at the end.**
Do NOT call `exit()` inside the `try` — `finally` still runs and overwrites the code with
the initial value, silently turning a failure into a success. Failure paths throw a
`Dj_App_Exception` carrying `exit_code` in its data; the catch reads it.

#### Environment Variable Prefix Convention

All tool env vars use the `DJEBEL_APP_TOOL_` prefix followed by the tool name:

| Tool | Prefix | Examples |
|------|--------|----------|
| pkg.php | `DJEBEL_APP_TOOL_PKG_` | `DJEBEL_APP_TOOL_PKG_BUILD_DIR`, `DJEBEL_APP_TOOL_PKG_PHAR_NAME`, `DJEBEL_APP_TOOL_PKG_COMPRESSION_LEVEL`, `DJEBEL_APP_TOOL_PKG_VERBOSE` |
| bundle.php | `DJEBEL_APP_TOOL_BUNDLE_` | `DJEBEL_APP_TOOL_BUNDLE_TARGET_DIR`, `DJEBEL_APP_TOOL_BUNDLE_COMPRESSION_LEVEL`, `DJEBEL_APP_TOOL_BUNDLE_VERBOSE` |
| release.php | `DJEBEL_APP_TOOL_RELEASE_` | `DJEBEL_APP_TOOL_RELEASE_PLUGIN_DIR`, `DJEBEL_APP_TOOL_RELEASE_THEME_DIR`, `DJEBEL_APP_TOOL_RELEASE_BUILD_DIR`, `DJEBEL_APP_TOOL_RELEASE_DRY_RUN` |
| testing/run.php | `DJEBEL_APP_TOOL_TESTING_` | `DJEBEL_APP_TOOL_TESTING_FILES` (the entry files it hands its bootstrap) |

Pattern: `DJEBEL_APP_TOOL_{TOOL_NAME}_{VARIABLE}`

CLI args always take priority over env vars. Internal PHP constants (embedded in PHAR stubs) also use this prefix: `DJEBEL_APP_TOOL_PKG_PHAR_BUILD_DATE`, `DJEBEL_APP_TOOL_PKG_PHAR_BUILD_GIT_COMMIT`.

### Planning docs never go into this repo

djebel-app is open source. PRDs, build prompts and TODO notes are internal planning and are kept
outside this repo — never here, `.claude/` included (owner, 2026-09-16).

- Never create, stage or commit a PRD, a build prompt or a TODO note in this repo, and never list
  one in a commit hand-off.
- `.claude/` holds only the rules that ship with the public repo.
- Nothing public — docs, comments, commit messages — says where planning docs are kept.
- Nothing here names a project that uses djebel: its code, tests, docs and commit messages
  describe djebel alone, and a change that also reaches the sites and plugins that call it is
  described here only for its djebel part (owner, 2026-12-15).
  ❌ `cache: drop the old key so site X stops showing stale pages` ·
  ✅ `cache: a changed entry replaces the old one under the same key`
- No doc here describes one maintainer's own machine: a workspace layout, a local path or host,
  a checkout of a site. Every developer and maintainer of djebel reads these docs, and one
  machine's setup would only confuse them, so a doc shows djebel's own layout and a made-up name
  where it needs a site (`mysite/`). The same holds for the docs of djebel's plugins, themes and
  libs. A note that only that machine needs can be kept with the planning docs (owner,
  2026-12-23).
  ❌ a tree of `~/code/djebel-app/` beside `~/code/sites/client-x/` · ✅ `mysite/public/dj-content/`

## Coding Standards (10x PHP Developer Rules)

Djebel is developed with **hyper-efficient 10x PHP engineering standards**. Every line is optimized for performance, readability, and security.

### Code Style Rules

**Opening braces on SAME line** - K&R style, NEVER on new line:
```php
// ✅ CORRECT - Brace on same line with space before it
if ($condition) {
    // code
}

foreach ($items as $item) {
    // code
}

function doSomething() {
    // code
}

// ❌ WRONG - Brace on new line (Allman style forbidden!)
if ($condition)
{
    // code
}

// ❌ WRONG - No space before brace
if ($condition){
    // code
}
```

### Performance & Optimization Rules

1. **Use proper regex character classes**: Always use shorthand character classes - they're faster and more readable
   - ✅ CORRECT: `\d` for digits - matches `[0-9]`
   - ✅ CORRECT: `\w` for word chars - matches `[A-Za-z0-9_]`
   - ✅ CORRECT: `\s` for whitespace - matches `[ \t\n\r\f\v]`
   - ❌ WRONG: `[0-9]` instead of `\d`
   - ❌ WRONG: `[a-zA-Z0-9]` instead of `\w`
   - ❌ WRONG: `[a-zA-Z0-9_]` instead of `\w` (and NEVER add `_` redundantly!)

   Examples:
   ```php
   // ✅ CORRECT - Using proper character classes
   if (preg_match('/^\d+\.\d+\.\d+$/si', $version)) {
       // \d for digits
   }

   // ✅ CORRECT - Using proper character classes
   if (preg_match('/^[\w\-\.]+\.phar$/si', $filename)) {
       // \w for word chars
   }

   // ❌ WRONG - Verbose character ranges
   if (preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/si', $version)) {
       // verbose
   }

   // ❌ WRONG - Verbose character ranges
   if (preg_match('/^[a-zA-Z0-9_\-\.]+\.phar$/si', $filename)) {
       // verbose
   }
   ```

2. **No recursion for performance-critical code**: Explicit depth handling beats recursive calls
   - For a framework targeting 1,000,000 sites, function call overhead matters
   - Use explicit if/elseif chains for known depths (2-4 levels)

3. **Inline operations when faster**: Only normalize slashes when key contains them
   ```php
   if (strpos($key, '/') !== false) {
       $key = str_replace('/', '__SLASH__', $key);
   }
   ```

### Variable Naming Standards

4. **Use descriptive variable names that reflect what the variable holds**:
   - ✅ CORRECT: `$private_dir` for a private directory path
   - ✅ CORRECT: `$matches` for preg_match results
   - ✅ CORRECT: `$redirect_url` for a URL used in a redirect
   - ❌ WRONG: `$found_dir` - too generic, doesn't say what was found
   - ❌ WRONG: `$m`, `$result`, `$data`, `$tmp` - vague, non-descriptive
   - ❌ WRONG: `$found`, `$value`, `$item` - generic names that don't convey meaning
   - Name the variable after **what it represents**, not how it was obtained
   - When shown an example, use EXACTLY that variable name

5. **Consistent naming**: Follow existing codebase patterns religiously

5a. **Type casting at assignment, not at use**: Cast types when assigning the value so it's clear what type you're working with:
   - ❌ WRONG: `$val = microtime(true); $parts = explode('.', (string) $val);` (cast at use)
   - ✅ CORRECT: `$val = (string) microtime(true); $parts = explode('.', $val);` (cast at assignment)
   - Always add a space after the cast operator: `(string) $value`, `(int) $result`, `(array) $data`
   - This makes it immediately clear what data type the variable holds

5c. **No redundant unit suffix in names**: drop `_secs` / `_bytes` when the unit is already
   fixed by convention or by the API the value feeds:
   - ❌ WRONG: `cache_ttl_secs`, `TIME_LIMIT_SECS`, `STREAM_CHUNK_SIZE_BYTES`
   - ✅ CORRECT: `cache_ttl`, `TIME_LIMIT`, `STREAM_CHUNK_SIZE`
   - TTLs, timeouts, `expires`, `max_age` are seconds everywhere; `set_time_limit()` and
     `fread()` accept nothing else — the suffix restates what the name already implies
   - KEEP the suffix only when the unit is a real choice the name must settle:
     `retry_delay_ms`, `max_upload_mb`, `interval_days`
   - Renaming a const is TWO-SIDED — grep every reference including readme/docs

5b. **Arrays MUST have trailing comma and spaces**: Always add a trailing comma after the last element and spaces inside brackets:
   - ❌ WRONG: `$items = ['.', '..']` (no trailing comma, no spaces)
   - ❌ WRONG: `$data = ['key' => 'value']` (no trailing comma, no spaces)
   - ✅ CORRECT: `$items = [ '.', '..', ]` (trailing comma + spaces)
   - ✅ CORRECT: `$data = [ 'key' => 'value', ]` (trailing comma + spaces)
   - ✅ CORRECT: Multi-line arrays:
   ```php
   $config = [
       'host' => 'localhost',
       'port' => 3306,
       'user' => 'root',
   ];
   ```
   - Space after opening bracket `[` and before closing bracket `]`
   - Makes diffs cleaner when adding new elements
   - Prevents syntax errors when reordering elements

### Code Quality Rules

6. **Use `isset()` ONLY for array key existence checks** - when checking if an array element exists, use `isset()` as it's the fastest method. For getting values or checking if a field has data, use `empty()` instead:
   - ✅ CORRECT: `if (!isset($data[$key]))` - checking array key existence
   - ✅ CORRECT: `if (empty($options->field))` - checking if field has data
   - ❌ WRONG: `if (isset($options->field) && !empty($options->field))` - redundant!

7. **ALWAYS use curly braces `{}`** - even for single-line if statements

8. **NO nested function calls** and **NO complex ternary operators**:
   - ❌ WRONG: `formatKey(substr($key, 0, $pos))`
   - ❌ WRONG: `foreach (explode('.', $key) as $part)`
   - ❌ WRONG: `$keys[] = strpos($x, '__SLASH__') !== false ? str_replace('__SLASH__', '/', $x) : formatKey($x);`
   - ✅ CORRECT: Use local variables and clear if/else:
   ```php
   // Function calls
   $main_key = substr($key, 0, $pos);
   $main_key = Dj_App_String_Util::formatKey($main_key);

   // Loops
   $parts = explode('.', $matches[1]);

   foreach ($parts as $part) {
       $keys[] = Dj_App_String_Util::formatKey($part);
   }

   // Conditionals
   $key2 = $matches[2];

   if (strpos($key2, '__SLASH__') !== false) {
       $key2 = str_replace('__SLASH__', '/', $key2);
   } else {
       $key2 = Dj_App_String_Util::formatKey($key2);
   }

   $keys[] = $key2;
   ```

8a. **Use empty() pattern for ternary operators** - Always use `empty()` (not `!empty()`) with default value first:
   - ✅ CORRECT: `$val = empty($params['key']) ? '' : $params['key'];`
   - ✅ CORRECT: `$status = empty($meta['status']) ? self::STATUS_PUBLISHED : $meta['status'];`
   - ✅ CORRECT: `$hash_id = empty($data['hash_id']) ? '' : $data['hash_id'];`
   - ❌ WRONG: `$val = !empty($params['key']) ? $params['key'] : '';` (reversed logic)
   - ❌ WRONG: `$value = $params['key'] ?? '';` (null coalescing operator forbidden)
   - **Why**: Default value first makes it immediately visible what the fallback is

9. **Breathing room - vertical spacing for readability**: Add blank lines to separate logical chunks within code blocks. Code should "breathe" and not be cramped:

   ✅ CORRECT - Good breathing room:
   ```php
   if (!empty($config['smtp_secure'])) {
       $secure = strtolower($config['smtp_secure']);

       // Only accept valid values (tls or ssl)
       if (!in_array($secure, ['tls', 'ssl'])) {
           throw new Exception('Invalid smtp_secure value. Must be "tls" or "ssl"');
       }

       $this->mailer->SMTPSecure = $secure;
   }
   ```

   ❌ WRONG - Too cramped:
   ```php
   if (!empty($config['smtp_secure'])) {
       $secure = strtolower($config['smtp_secure']);
       // Only accept valid values (tls or ssl)
       if (!in_array($secure, ['tls', 'ssl'])) {
           throw new Exception('Invalid smtp_secure value. Must be "tls" or "ssl"');
       }
       $this->mailer->SMTPSecure = $secure;
   }
   ```

   **Spacing Guidelines:**
   - Blank line after variable assignments/setup before logic
   - Blank line before inline comments that describe the following code
   - Blank line after validation/checks before the actual operation
   - Blank line between distinct logical operations within a block

10. **Use local variables for array operations** - NEVER do inline array operations with str_replace:
    - ❌ WRONG: `str_replace(['/plugins/', '/themes/'], ['/plugin/', '/theme/'], $str)` (inline arrays)
    - ❌ WRONG: `str_replace(array_keys($map), array_values($map), $str)` (inline function calls)
    - ❌ WRONG: `strpbrk($str, implode('', $chars))` (inline implode)
    - ✅ CORRECT: Use local variables for clarity and performance:
    ```php
    // Define the mapping once
    $replace_vars = [
        '/plugins/' => '/plugin/',
        '/themes/' => '/theme/',
        '/apps/' => '/app/',
    ];
    $hook_name = str_replace(array_keys($replace_vars), array_values($replace_vars), $hook_name);
    ```
    ```php
    // For strpbrk optimization
    $separator_chars = [' ', "\t", "\n", "\r", ':', '.'];
    $separator_chars_str = implode('', $separator_chars);

    if (strpbrk($hook_name, $separator_chars_str) !== false) {
        $hook_name = str_replace($separator_chars, '/', $hook_name);
    }
    ```

11. **Blank line before return statements**: When a block has complex logic, add blank line before return for clarity
    ```php
    if (preg_match('/pattern/', $key, $matches)) {
        $main_key = $matches[1];
        $main_key = Dj_App_String_Util::formatKey($main_key);

        if (!empty($section)) {
            $data[$section][$main_key] = [];
            $data[$section][$main_key][] = $val;
        } else {
            $data[$main_key] = [];
            $data[$main_key][] = $val;
        }

        return $data;  // Blank line above for visual clarity
    }
    ```

11a. **Use local variables for function parameters** - NEVER pass function results or arrays inline to functions:
    - ❌ WRONG: `$files = array_diff(scandir($dir), ['.', '..']);` (inline function call + inline array)
    - ❌ WRONG: `Dj_App_File_Util::write($file, json_encode($data), ['flags' => FILE_APPEND]);` (inline function + inline array)
    - ✅ CORRECT: Define parameters as local variables first:
    ```php
    // Example 1: array_diff
    $scan_result = scandir($dir);
    $exclude_items = ['.', '..'];
    $files = array_diff($scan_result, $exclude_items);

    // Example 2: write with params
    $json_data = json_encode($data);
    $write_params = ['flags' => FILE_APPEND];
    Dj_App_File_Util::write($file, $json_data, $write_params);
    ```

11b. **More than 1 parameter → use array**: If a method requires more than 1 parameter, use an array parameter instead:
    - ❌ WRONG: `logDownload($file, $size, $manifest, $type);` (multiple parameters)
    - ✅ CORRECT: Use array parameter for multiple params:
    ```php
    // Multiple parameters
    $log_params = [
        'file' => $file,
        'file_size' => $size,
        'manifest' => $manifest,
        'type' => $type,
    ];
    $this->logDownload($log_params);
    ```

    **Exception**: Standard accepted patterns like `write($file, $data, $params = [])` are allowed:
    - ✅ CORRECT: `Dj_App_File_Util::write($file, $data, $params)` - standard file write pattern (file → buffer → flags/params)
    - ✅ CORRECT: `read($file)` - accepts ONE param only
    - ✅ CORRECT: `readPartially($file, $params)` - the file, then its options (`len_bytes`, `seek_bytes`, `until`)
    - This applies when the pattern is logical, widely accepted, and the order is intuitive
    - File operations follow natural flow: file → data → options
    - The last parameter should be an optional array for flexibility

11c. **NEVER pass default parameter values** - If a function has a default, don't pass it:
    - ❌ WRONG: `$hash_id = $this->parseHashId([]);` (passing default value)
    - ❌ WRONG: `$result = $this->process('', []);` (passing empty defaults)
    - ✅ CORRECT: `$hash_id = $this->parseHashId();` (use the default)
    - ✅ CORRECT: `$result = $this->process();` (use the defaults)
    - If `$params = []` is the default, calling `func([])` is redundant waste
    - Only pass a value when it differs from the default
    - **Methods MUST have smart defaults** - design functions so callers only pass core/essential arguments
    - Optional params should have sensible defaults that work for 90% of cases

12. **Prefer str_replace over regex** - Use `str_replace()` instead of `preg_replace()` for simple character replacements:
    - ❌ WRONG: `preg_replace('#[\s:\.]+#si', '/', $str)` (regex overhead)
    - ✅ CORRECT: `str_replace([' ', "\t", "\n", "\r", ':', '.'], '/', $str)` (faster)
    - Only use regex when pattern matching is actually needed
    - Simple character replacements are much faster with `str_replace()`

### Professional Patterns

13. **ALWAYS check function return values**:
    ```php
    if (preg_match('/pattern/', $key, $matches)) {
        // Use $matches here
    }
    ```

13a. **Functions MUST return values** - All functions must return at least a boolean to indicate success/failure:
    - ❌ WRONG: `function removeDirectory($dir) { ... }` (no return value)
    - ✅ CORRECT: Always return bool, result object, or data:
    ```php
    // Return bool for success/failure
    function removeDirectory($dir) {
        if (!is_dir($dir)) {
            return false;
        }

        // ... operations ...
        $rmdir_res = rmdir($dir);

        return $rmdir_res;
    }

    // Check return values
    $remove_res = $this->removeDirectory($path);

    if (!$remove_res) {
        return false;
    }
    ```

14. **NO references (`&`) anywhere**:
    - Not in function parameters
    - Not in variable assignments
    - Explicit code is secure code - easy to audit and impossible to hack

15. **Support whitespace and quotes in user input**:
    - Use `[\s\'\"]*` in regex patterns for brackets
    - Example: `/\[[\s\'\"]*(\w+)[\s\'\"]*\]/`

16. **Self-documenting code with minimal comments**:
    - Write code that explains itself through clear structure and naming
    - Use descriptive variable names and clear patterns
    - Only comment complex logic to explain WHY, not WHAT
    - **NEVER add obvious comments** - if the code is self-explanatory, don't comment it
    - Format: `// [Action]: [explanation]`
    - Example:
    ```php
    // Handle array notation with auto-increment: var[] = value
    if (preg_match('/^([\w\-]+)\[\s*\]$/si', $key, $matches)) {

    // Good self-documenting code with inline comments
    $check_dirs = [
        dirname(__DIR__) => 1,      // Same level as public/
        dirname(__DIR__, 2) => 1,   // One level up
        dirname(__DIR__, 3) => 0,   // Two levels up
    ];
    ```

    **Examples of useless obvious comments to NEVER add**:
    - ❌ WRONG: `// Output content` before `echo $content;`
    - ❌ WRONG: `// Get instance` before `$req_obj = Dj_App_Request::getInstance();`
    - ❌ WRONG: `// Set header` before `$req_obj->setHeader('ETag', $etag);`
    - ❌ WRONG: `// Store content` before `$req_obj->setContent($buff);`
    - ❌ WRONG: `// Output headers and content` before `$req_obj->outputContent();`
    - ✅ CORRECT: No comment - the code is self-explanatory

    **CRITICAL: Never delete existing comments unless**:
    - The code containing the comment is being modified/refactored
    - Specifically asked by the user to remove it
    - ✅ KEEP: `// move this to shutdown` - TODO/reminder comments
    - ✅ KEEP: `// jic` (just in case), `// FIXME`, `// TODO` - intention markers
    - ❌ REMOVE ONLY IF: Refactoring that code or user asks
    - When in doubt, KEEP the comment - don't delete existing comments

17. **NO side effects in getter methods**: NEVER load data or modify state in `__get()`
    - ❌ WRONG: Calling `load()` inside `__get()` method
    - ❌ WRONG: Calling `setData()` inside `__get()` method
    - ❌ WRONG: Creating new objects with `new static()` inside `__get()`
    - ❌ WRONG: Type checking with `is_array()`, `is_object()`, etc. inside `__get()`
    - ✅ CORRECT: `__get()` only reads and returns existing data
    - ✅ CORRECT: Simple return: `return $data[$name]` or `return ''`
    - Getters should be pure functions without state modifications, type checks, or object creation

### Options Class Pattern

**Use get() method with dot notation** - NOT property chaining!

Options is a **singleton** - don't create new instances unnecessarily. The `get()` method supports dot notation for nested keys:

```php
// ✅ CORRECT: Use get() method with dot notation
$site_url = $options_obj->get('site.site_url');
$meta_title = $options_obj->get('meta.default.title');

// ❌ WRONG: Property chaining creates warnings when keys don't exist
$site_url = $options_obj->site->site_url;  // WARNING if 'site' doesn't exist!
```

The `__get()` method is SIMPLE - just return the value:

```php
public function __get($name) {
    $data = $this->data;

    if (!empty($data) && isset($data[$name])) {
        return $data[$name];  // Return the value directly
    }

    return '';  // Return empty string if not found
}
```

Combined with `__toString()` for string contexts:
```php
public function __toString() {
    if (empty($this->data)) {
        return '';
    }

    if (is_scalar($this->data)) {
        $data_str = (string) $this->data;

        return $data_str;
    }

    return '';
}
```

**Why this is correct**:
- ✅ NO type checking - just return the value
- ✅ NO object creation - respects singleton pattern
- ✅ NO side effects - pure getter
- ✅ Use `get()` method for nested access - it's designed for dot notation!
- ✅ Clean, simple, ZERO hacks

**Boolean options: `$options_obj->isEnabled($key)` — never nest `isEnabled(get())`**

`Dj_App_Options` already ships `isEnabled($key, $default = false)` and
`isDisabled($key, $default = true)`; each is exactly
`Dj_App_Util::isEnabled($this->get($key, $default))`. Nesting the two violates rule 8
(no nested function calls) and reads worse:

```php
// ✅ CORRECT
$load_theme_func_file = $options_obj->isEnabled('site.theme_load_functions');

// ❌ WRONG - nested call
$load_theme_func_file = Dj_App_Util::isEnabled($options_obj->get('site.theme_load_functions'));
```

Rule 24 ("call utilities directly - NO wrapper methods!") forbids *creating* new
forwarding wrappers. It does NOT mean bypassing a convenience method that already
exists on the object that holds the data.

Speed is not a reason to nest. Measured 2026-11-30 in Docker (php 8.3, opcache, 200k
iterations x 9 rounds, minimums, seven passes on a busy machine): `get()` alone 2.0 µs, nested
form 2.1 µs, convenience method 2.2 µs. The three stay within about 10% of each other in six of
the seven passes and swap places between them, so the extra call frame is lost in the noise.
`get()` remembers each key's parse, so about half of a lookup (49-55% in every pass) is its 4
`applyFilter` dispatches, two of them under a name built per key. Optimize `get()`, not the call
shape.

Use the `$default` param for "on unless the site says otherwise" — it distinguishes
an ABSENT key from an explicit `0`, which `get()` alone cannot (both come back falsy).

### JSON responses go through `Dj_App_Result` + `Dj_App_Request::json()`

Every JSON/API response is the Result struct — `{status, msg, code, data}` — with the
payload under `data`. Build a Result, hand it to `json()`:
```php
$res_obj = new Dj_App_Result();
$res_obj->status(true);
$res_obj->data($payload);
$req_obj->json($res_obj);
```
- `json()` serializes a Result (any `JsonSerializable`) via `jsonSerialize()` — the
  strict struct ONLY. It must NEVER `(array)`-cast the object: that exports mangled
  PRIVATE properties (`\0Dj_App_Result\0expected_system_keys_regex`, an internal regex)
  straight onto the wire.
- `Dj_App_Result::jsonSerialize()` is a WHITELIST (`status/msg/code/data`) — not
  `get_object_vars($this)` + `unset`. A `private` prop is already excluded by
  `json_encode`; `get_object_vars($this)` re-includes it, so the whitelist is the only
  reliable "don't export this field" — no per-field maintenance, nothing leaks.
- No raw-echo of a payload, no ad-hoc envelope, no per-endpoint exception — data in `data`.

### Security Through Simplicity

18. **Clean, auditable code**: No magic, no hidden behavior
    - Every array access should be visible and traceable
    - Explicit depth handling over dynamic loops
    - Simple code prevents security vulnerabilities

19. **Zero tolerance for waste**: Every character in code must have a purpose
    - Remove redundant checks
    - Eliminate duplicate branches
    - Optimize regex patterns

20. **Check before processing** - Use `strpos()` or `strpbrk()` to check if characters exist before doing replacements:
    - ❌ WRONG: Always doing `str_replace()` even when no matches exist
    - ✅ CORRECT: Check first, then replace:
    ```php
    // Single character check
    if (strpos($str, '__') !== false) {
        while (strpos($str, '__') !== false) {
            $str = str_replace('__', '_', $str);
        }
    }

    // Multiple character check with strpbrk
    $separator_chars = [' ', "\t", "\n", "\r", ':', '.'];
    $separator_chars_str = implode('', $separator_chars);

    if (strpbrk($str, $separator_chars_str) !== false) {
        $str = str_replace($separator_chars, '/', $str);
    }
    ```

21. **One method, not variants** - Never create `doSomething()` AND `doSomethingWithFilters()`. One clear, performant method:
    - ❌ WRONG: `findTemplate()` + `findTemplateWithFilters()`
    - ❌ WRONG: `loadContent()` + `loadContentCached()`
    - ❌ WRONG: Creating `detectPrivateBaseDir()` when `getCorePrivateDir()` already exists and can be enhanced
    - ✅ CORRECT: One method that handles all cases efficiently
    - ✅ CORRECT: Enhance the existing method with the new logic instead of creating a helper
    - If filters/options needed, pass as parameter - don't duplicate methods
    - **ALWAYS flag partially-done functions** - if an existing function already does 80% of what's needed, tell the user and enhance it instead of creating a new one

22. **Cheap checks first, lazy expensive operations** - Order matters for performance:
    ```php
    // ✅ CORRECT - empty() is cheap, is_dir() is filesystem call
    if (empty($path)) {
        return [];
    }

    // Direct file check first (most common case)
    foreach ($extensions as $ext) {
        $file_path = $dir . '/' . $path . '.' . $ext;
        if (file_exists($file_path)) {
            return $file_path;
        }
    }

    // is_dir() only called if direct file not found (lazy)
    if (is_dir($dir . '/' . $path)) {
        // check index files...
    }
    ```

    **22a. Guard-clause ordering — `empty()` BEFORE `is_scalar()` (and other function calls)**:
    Inside a single `if (A || B)` guard, put the cheapest, most-short-circuiting check first. `empty()` is a zero-overhead language construct AND it catches the most common rejection inputs (`null`, `false`, `0`, `''`, empty array). `is_scalar()` / `is_array()` / `is_string()` are function calls that should only run AFTER the cheap rejection failed.
    ```php
    // ✅ CORRECT - empty() short-circuits the common case, is_scalar() only runs on non-empty input
    public static function isEmail($str)
    {
        if (empty($str) || !is_scalar($str)) {
            return false;
        }

        // ... real work ...
    }

    // ❌ WRONG - function call runs even for null/false/0/'' (the most common rejections)
    public static function isEmail($str)
    {
        if (!is_scalar($str) || empty($str)) {
            return false;
        }
    }
    ```
    Same principle applies to ANY ordered guard: cheap equality / `empty()` / `isset()` before `preg_match`, `filter_var`, DB lookups, hook calls, file I/O. Ask "which check rejects most inputs AND costs the least?" → that one goes first.

23. **Consistent return types** - Always return same type from a function:
    - ❌ WRONG: Return `[]` on success, `''` on failure (mixed types!)
    - ❌ WRONG: Return `array` on success, `false` on failure
    - ✅ CORRECT: Always return `[]` (empty array = failure, populated = success)
    - ✅ CORRECT: Always return `Dj_App_Result` object

24. **ALWAYS reuse existing code** - NEVER create new methods when utilities exist:
    - ❌ WRONG: Creating `normalizeExtension()` to trim dots
    - ❌ WRONG: Creating wrapper `isDisabled()` method that just calls `Dj_App_Util::isDisabled()`
    - ❌ WRONG: Creating local helper when core lib has the same functionality
    - ❌ WRONG: Creating a new function when an existing one can be enhanced with a few lines
    - ✅ CORRECT: `Dj_App_String_Util::trim($extensions, '.')` - already handles arrays + extra chars
    - ✅ CORRECT: `Dj_App_Util::isDisabled($val)` - checks 0, false, 'no', 'off', 'disabled'
    - ✅ CORRECT: `Dj_App_Util::isEnabled($val)` - checks 1, true, 'yes', 'on', 'enabled'
    - ✅ CORRECT: Folding scan logic into `getCorePrivateDir()` instead of creating `detectPrivateBaseDir()`
    - ❌ WRONG: `md5($x)` — **`md5` is BANNED**; djebel hashes with `sha1` only
    - ❌ WRONG: `substr(sha1($x), 0, 12)` — hand-rolled partial hash; the helper already exists
    - ✅ CORRECT: `Dj_App_Util::generateHash($x, $length = 12)` — SHA1-based, 12-char default
    - **BEFORE writing ANY new method**, search `src/core/lib/*` files first!
    - **READ THE WHOLE FILE + know its DESIGN before editing a byte** — is it a **singleton**? then `Class::getInstance()`, NEVER `new Class()` (real miss: `new Dj_App_Request()` in a test — it's a singleton, use `getInstance()`). Note existing helpers/consts + conventions (`sha1`, never `md5`) FIRST — partial reads cause reinvented helpers + copied bad patterns.
    - **BEFORE creating a new function**, check if an existing function already partially does the job — enhance it instead
    - Call utilities directly - NO wrapper methods!
    - Goal: LEAST possible code, secure and fast

25. **Required files don't need file_exists()** - Skip checks for required files:
    ```php
    // Theme index.php is REQUIRED - don't waste a file_exists() call
    $result = [
        'file' => $theme_dir . '/index.php',
        'ext' => 'php',
    ];
    ```

26. **Cache computed values in properties** - Avoid recomputing:
    ```php
    private $site_content_dir = '';
    private $content_extensions = [];

    private function getSiteContentDir() {
        if (!empty($this->site_content_dir)) {
            return $this->site_content_dir;  // Cached
        }
        // Compute once...
    }
    ```

27. **One loop, not build-then-iterate** - Don't build arrays just to loop again:
    - ❌ WRONG: Build `$candidates[]` array, then `foreach ($candidates)`
    - ✅ CORRECT: Check `file_exists()` immediately in the loop, return on first match

28. **NEVER use closures** - Always use class methods for callbacks:
    - ❌ WRONG: `Dj_App_Hooks::addFilter('hook', function($v) { return $v; });`
    - ❌ WRONG: `array_filter($items, fn($x) => $x !== 'php');`
    - ❌ WRONG: `array_map('trim', $items);` - use `Dj_App_String_Util::trim($items)` instead!
    - ✅ CORRECT: `Dj_App_Hooks::addFilter('hook', [$obj, 'methodName']);`
    - ✅ CORRECT: `$items = Dj_App_String_Util::trim($items);` - handles arrays natively!
    - Closures are hard to debug, test, and audit. Class methods are traceable.
    - Always check if framework utilities handle arrays before using array_map/array_filter.

28b. **ALWAYS trim via `Dj_App_String_Util::trim()` — NEVER native `trim()`**:
    - ❌ WRONG: `$title = trim($params['title']);`
    - ❌ WRONG: `array_map('trim', $items);` (see rule 28)
    - ✅ CORRECT: `$title = Dj_App_String_Util::trim($params['title']);`
    - ✅ Extra chars: `Dj_App_String_Util::trim($val, '#');` trims `#` plus the whitespace set.
    - It is the single source of truth for trimming: handles scalars AND arrays natively,
      strips the standard set (` \t\n\r\0\x0B`) plus any `$extra_chars`, and removes null
      bytes first. Native `trim()` handles only scalars and forks the project's behavior.
    - Applies everywhere — shortcode attributes, config values, parsed/markdown input,
      request data. (For one-sided trims, native `ltrim`/`rtrim` stay — there is no
      one-sided project helper.)

28a. **Callbacks are LITERALS — inline them, never name a one-use callback variable**:
    - A callable passed to `addFilter`/`addAction`/`removeFilter`/`array_map`/`usort`/
      `set_error_handler` etc. is a literal used on the spot — inline it at EVERY call
      site, even when the SAME callback is registered/removed on multiple hooks.
      Repeat the literal; NEVER extract it to a `$callback`/`$cb`/`$cb_a` variable.
    - A callable literal (`['Class', 'method']`, `[$this, 'method']`, `'Class::method'`)
      has nothing to inspect/var_dump, so the "name the function-call result" rule
      does NOT apply to it.
    - **No trailing comma inside the callable pair** — it's a fixed `[target, method]`
      pair that never grows, so the grow-friendly trailing-comma rule (5b) doesn't
      apply: `[$obj, 'method']`, never `[ $obj, 'method', ]`.
    - ❌ WRONG:
      ```php
      $callback = [ 'Dj_App_Hooks_Test', 'deferredCallback', ];
      Dj_App_Hooks::addDeferredAction('app/test/hook', $callback, 50);
      Dj_App_Hooks::removeAction('app/test/hook', $callback, 50);
      ```
    - ✅ CORRECT:
      ```php
      Dj_App_Hooks::addDeferredAction('app/test/hook', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);
      Dj_App_Hooks::removeAction('app/test/hook', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);
      ```

29. **Loose plugin coupling** - Plugins should NOT know about each other tightly:
    - ❌ WRONG: `Dj_App_Hooks::applyFilter('app.plugins.markdown.convert_markdown', $content);`
    - ✅ CORRECT: `Dj_App_Hooks::applyFilter('app.page.content', $content, $ctx);`
    - Use generic filters with context (e.g., `$ctx['ext']`). Any plugin can hook in and check context.
    - This allows plugins to work independently - markdown plugin hooks into `app.page.content` and checks `$ctx['ext'] === 'md'`

29a. **Listener signatures are FIXED — an action takes `$ctx = []`, a filter takes
    `($cur_val, $ctx = [])`, two at most**:
    - What the dispatcher PASSES is not what you DECLARE. `doAction()` calls
      `$callback($params, $executed_hook)`, but PHP discards extra args for a user-defined
      function — so declare only what the body reads and drop an unused param entirely
      rather than keeping it "for symmetry".
    - A third parameter (`$event`, `$hook_name`, `$priority`) is noise the caller never
      needed. It gets copied in from a sibling method; it is never required.
    - ❌ WRONG: `public function renderAssets($ctx = [], $event = '')`
    - ✅ CORRECT: `public function renderAssets($ctx = [])`
    - ✅ CORRECT: `public function filterLogoutLink($cur_val, $ctx = [])`
    - **Name a listener for what it DOES, not when it fires** — `renderAssets()`, never
      `onFormAfter()`. The hook name already records the timing; the method name is where a
      reader learns it writes output. (`on*` is fine when reacting IS the job — recording,
      invalidating, dispatching — and no better verb exists.)

29b. **One plugin contributes to another's output through a SEAM — never by rendering into
    it**:
    - The side that renders FIRES an action at the spot; the contributing side ECHOES from a
      listener. Fire a `before` AND an `after` seam when the region has an inside/outside —
      two lines, and the next contribution needs no edit at all.
    - ❌ WRONG: `$html = $other_obj->renderSomethingHtml();` then `<?php echo $html; ?>` —
      the host now names what belongs there, so every later addition edits the host.
    - ✅ CORRECT: `<?php Dj_App_Hooks::doAction('app.core.plugin.login.action.form.after'); ?>`
    - ✅ EQUALLY CORRECT: `<?php Dj_App_Hooks::doAction('app/core/plugin/login/action/form/after'); ?>`
    - **Dots and slashes are the SAME hook.** `formatHookName()` normalizes `.`, `:`, spaces,
      tabs and newlines to `/`, lowercases, collapses repeats and singularizes (`/plugins/` →
      `/plugin/`) — so `App.Page.Content`, `app.page.content` and `app/page/content` all
      resolve to one registry key. Slash is the canonical form (it is what everything
      normalizes TO); pick one spelling per project and stay with it rather than mixing.
    - **The host fires a plain STRING, not the other class's constant.** A hook name is a
      string; `Other_Class::ACTION_FORM_AFTER` makes the host hard-depend on a class that may
      not be loaded at all — deactivate that plugin and the page fatals on a missing class,
      for a hook nobody was listening to anyway. The CONSTANT is for the owning plugin, which
      uses it when registering (`addAction(self::ACTION_FORM_AFTER, ...)`) and publishes it as
      documentation; everyone else fires the string. Same reasoning as 29 — a host must work
      with the plugin absent.
    - The listener ECHOES; it does not return. The host is already inside its own
      `ob_start()`, so the listener writes into that buffer — no `ob_start` /
      `ob_get_clean` / `return` in the listener, and no variable at the call site.
    - **The hook-name constants belong to the plugin that owns the contract**, declared beside
      its other contract constants (field names, option keys). If the HOST names the hook, a
      generic plugin has to know about that host in order to listen — backwards, and the next
      app inherits nothing.

30. **Don't modify files without authorization** - ALWAYS ask before touching files outside the current task scope:
    - If asked to add feature X to plugin A, don't touch plugin B
    - Ask: "Should I update plugin B to support this?"
    - Core files, other plugins, and shared libraries need explicit permission

31. **File wiring goes at the TOP, right after `<?php`** — `class_alias()`, singleton
    instantiation (`$obj = Class::getInstance();`), and hook registration sit at the top
    of the file, BEFORE the class declaration (the established plugin-file shape). A
    reader sees what the file wires up without scrolling; nothing important hides below
    hundreds of lines.
    - ✅ CORRECT: `class_alias('Dj_App_HTML', 'Djebel_App_HTML');` at the top of html.php
    - ❌ WRONG: the same alias appended at the END of the file (invisible to readers)
    - Works because PHP **early-binds** a class that extends/implements nothing — it
      exists at compile time, before the file's top-level code runs.
    - **Caveat:** a class that `extends`/`implements` is NOT early-bound — there the
      alias/instantiation must come AFTER the declaration; leave a one-line `// NOTE:`
      saying why it can't sit at the top.

32. **Singleton instance lives in a function-local `static` INSIDE getInstance() —
    NEVER in a class property.** This is how EVERY core singleton does it (request,
    options, db, page, themes, shortcode, bootstrap):
    ```php
    public static function getInstance() {
        static $instance = null;

        if (is_null($instance)) {
            $instance = new static();
        }

        return $instance;
    }
    ```
    - ❌ WRONG: `protected static $instance;` + `self::$instance` — widens the class
      surface (a property anything in-class can poke), adds a member the reader must
      track, and forks the codebase's one canonical shape.
    - The function-local static is invisible outside getInstance() — the instance has
      exactly one owner and one access path.

### Target: 1,000,000 Sites

When code runs on 1,000,000 sites:
- Every microsecond matters
- Every redundant operation costs real money
- Clean code prevents security incidents
- Simple code is maintainable code

**Remember**: You're a 10x PHP developer. Act like one. Know your language. Optimize ruthlessly. Write clean, fast, secure code.

## High-Level Architecture

This is **Djebel**, a PHP-based CMS framework (v0.0.1) with a plugin-based architecture.

### Core Components

**Bootstrap System** (`index.php`):
- Main entry point that configures the application environment
- Loads configuration from `.env` files with environment-specific overrides
- Implements singleton pattern for core services
- Sets up global exception and error handlers

**Configuration System** (`Dj_App_Config`):
- Environment variable management with fallback support
- Supports nested configuration keys (e.g., `app.sys.app_base_dir`)
- Auto-formats keys to uppercase under the `DJEBEL_APP_` prefix every djebel env var carries
- System variable replacement (e.g., `{home}` expansion)

**Hook System** (`src/core/lib/hooks.php`):
- WordPress-inspired actions and filters system
- Supports priority-based hook execution
- Tracks executed hooks for debugging
- Core integration points: `app.core.init`, `app.page.content.render`, `app.core.theme.theme_loaded`
- `app.page.full_content` — the ENTIRE rendered page buffer as a filter; core rides it for
  shortcode replacement + magic-var/asset rewriting, and themes/plugins tweak specific cases
  there (see `docs/developers/theme-guide.md` → Whole-buffer manipulation)

**Plugin Architecture** (`src/core/lib/plugins.php`):
- Multi-tier plugin loading: system → shared → regular
- Plugin directories: `/plugins`, `/system_plugins`, `/shared_plugins`
- Conditional plugin loading based on URL patterns
- Safe loading with `include_once` to prevent crashes

**Plugin distribution model — the core stays pristine:**
- **djebel-app itself never gains feature code.** Every feature ships as a plugin; do NOT add a feature into the core repo, ever.
- A **distributable** plugin lives in its OWN git repo and is pulled into each site as a git submodule — never tracked in the consuming site's repo. Decide by *is it distributable / generic?*, not *who needed it first* ("created for site X" ≠ "belongs to site X").
- Mechanics, naming tiers, and the fix-once-pull-everywhere workflow live once, in `docs/developers/plugin-guide.md` (Official plugins and everyone else's → Distribution). Don't restate them here.

**Theme System** (`src/core/lib/themes.php`):
- Dynamic theme loading and switching
- Hook integration for theme lifecycle events
- Fallback rendering when themes are disabled

### Key Patterns

- **Singleton Pattern**: Core services (`Dj_App_Bootstrap`, `Dj_App_Request`, etc.)
- **Hook-Driven**: Extensive use of actions/filters for extensibility
- **Environment-Aware**: Support for development/production configurations
- **Safe Loading**: Uses `include_once` for plugins/themes to prevent fatal errors
- **Hierarchical Configuration**: Environment → constants → config files

### Directory Structure

```
src/core/lib/          # Core library files
├── hooks.php         # Actions/filters system
├── plugins.php       # Plugin management
├── themes.php        # Theme system
├── util.php          # Utility functions
├── page.php          # Page handling
├── options.php       # Options management
└── ...

tests/                # PHPUnit test suite
├── unit_tests/       # Unit tests
├── phpunit.xml       # Test configuration
└── composer.json     # Test dependencies

tools/                # CLI tools, the test runner among them (testing/run.php)

docs/
├── developers/       # Building plugins, themes, libs and sites; the config reference
└── install/          # Laying out and deploying a site
```

### Configuration Management

The system uses a cascading configuration approach:
1. Environment variables (with the `DJEBEL_APP_` prefix)
2. PHP constants
3. For a key under `app.` read after `app.ini` loads, its `[app]` line, the key without `core.`
   (`app.core.load_libs` is `[app] load_libs`); `docs/developers/config.md`
4. Default values
5. Hook filters for dynamic modification

Key configuration points:
- `DJEBEL_APP_DEBUG`: debug mode, read as an on/off word; code asks `Dj_App_Env::isDebug()`
- `env`: the environment's name, from the server's `DJEBEL_APP_ENV` (variable or constant), read
  on each request; never a line in `app.ini`, which is in git and reaches every install; code
  asks the `Dj_App_Env` predicates (`docs/developers/config.md`)
- `app.core.run`: off = core only, no plugin and no page (tests, tools); off wins over headless
- `app.core.headless`: on = plugins load and nothing is served (an API, a worker);
  `app.core.init` fires, then `app.core.headless.init`; code asks `Dj_App_Env::isHeadless()`
  (`docs/developers/config.md`)
- the `app.core.plugins.load_plugins` filter: plugin system toggle; a filter only, no config key
- `app.core.load_lib_loader`: make the on-demand lib loader (`Dj_App_Lib`) available (`[app] load_lib_loader`)
- `app.core.load_libs`: eager-load libs at bootstrap — `1`/`true`/`*` = every lib, or a list of ids/globs like `orbisius*` (`[app] load_libs`)
- `app.core.theme.load_theme`: Theme system toggle
- `app.core.theme.load_theme_functions`: overrides the site's `theme_load_functions`
- `app.core.assets.load`: load the asset queue (`Dj_App_Assets`) so plugins/themes can
  register CSS/JS in one call (default on)
- `app.core.assets.use_min`: serve `name.min.js` / `name.min.css` when one sits beside the
  file a plugin registered (`[app] assets.use_min`). Defaults to `Dj_App_Env::isLive()`,
  which is TRUE on staging as well as live; `app.core.assets.filter.use_min` gets the last
  word and runs per asset. Only js/css are probed, and only on a file already found
- `app.core.cache_method`: how `Dj_App_Cache` encodes its files, `php_serialize` (default) or
  `json` (`[app] cache_method`); the `app.cache.method` filter gets the last word, an unknown
  name throws, and one entry can ask for JSON with `cache_method` in `set()`'s params
- `app.core.shortcodes.full_page_replace`: replace shortcodes in the whole buffer, not
  just from `<body>` (default off)
- `app.core.shortcodes.process_all`: call the callback for EVERY occurrence instead of
  rendering once and reusing the result (`[app] shortcodes.process_all`).
  **Off by default and should stay off** — same tag + same params yields the same output,
  so N identical tags normally cost ONE call. Turn it on only for a shortcode that must
  differ per occurrence (a counter, a random pick) and accept N calls for every shortcode
  on the site.

There is NO admin area — it was removed from index.php ("lean and mean web app"), so
there is no `app.core.load_admin` to configure.