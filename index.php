<?php
/**
 * This is the Djebel bootstrap file. The app is pretty configurable via ENV or const vars, so don't modify this file.
 * @package Djebel
 */

$app_base_dir = Dj_App_Config::cfg('app.sys.app_base_dir', __DIR__); // where djebel is unpacked.
$dj_app_src_dir = Dj_App_Config::cfg('app.sys.app_src_dir', $app_base_dir . '/src');
$dj_app_core_dir = Dj_App_Config::cfg('app.sys.app_core_dir', $dj_app_src_dir . '/core');
$app_lib_dir = Dj_App_Config::cfg('app.sys.app_lib_dir', $dj_app_core_dir . '/lib');

require_once $app_lib_dir . '/env.php';
require_once $app_lib_dir . '/html.php';
require_once $app_lib_dir . '/util.php';
require_once $app_lib_dir . '/options.php';
require_once $app_lib_dir . '/string_util.php';
require_once $app_lib_dir . '/file_util.php';
require_once $app_lib_dir . '/result.php';
require_once $app_lib_dir . '/cache.php';
require_once $app_lib_dir . '/hooks.php';
require_once $app_lib_dir . '/request.php';
require_once $app_lib_dir . '/log.php';

// CLI only — a web request has no argv to parse, so it pays one stripos and no file
// read. Loaded HERE rather than by each tool: every CLI tool needs it, and several
// were already requiring it by hand.
if (Dj_App_Env::isCli()) {
    require_once $app_lib_dir . '/cli_util.php';
}

$app_conf_dir = Dj_App_Util::getCoreConfDir();
$config_env_file = Dj_App_Config::cfg('app.env_file', $app_conf_dir . '/.env');

// Env specific conf? One file per env: .env_<env> fully replaces .env when it exists.
$app_env = Dj_App_Env::getEnvConst('DJEBEL_APP_ENV');

if (!empty($app_env)) {
    $app_env_fmt = Dj_App_String_Util::formatStringId($app_env);
    $config_env_file_alt = $app_conf_dir . '/.env_' . $app_env_fmt;

    if (file_exists($config_env_file_alt)) {
        $config_env_file = $config_env_file_alt;
    }
}

$env_cfg_data = Dj_App_Config::loadIniFile($config_env_file);
Dj_App_Env::set($env_cfg_data);

// Initialize global error handlers. All three registrations land on ONE sink — PHP just
// hands the error over differently in each (Throwable / errno+message / error_get_last).
// Warnings, notices and deprecations reach the app log ONLY through the error handler;
// it is registered here so it covers the whole request, including plugin loading.
set_exception_handler(['Dj_App_Bootstrap', 'handleError']);
set_error_handler(['Dj_App_Bootstrap', 'handleError'], Dj_App_Bootstrap::ERROR_HANDLER_FLAGS);

// Register the shutdown phase FIRST so it runs before the error sink. This matters
// because rendering the fatal-error page can call Dj_App::exit(), and PHP stops the
// shutdown chain when exit() fires from inside a shutdown function. Running
// runShutdownHooks first ensures deferred work (logging, notifications) gets a chance
// even on fatal errors.
register_shutdown_function(['Dj_App_Hooks', 'runShutdownHooks']);

// Fatal-error renderer runs AFTER runShutdownHooks. Called with no args, so the sink
// reads error_get_last(); idempotent — with no FATAL recorded there this is a no-op, and
// a warning already logged by the error handler is skipped rather than logged twice.
register_shutdown_function(['Dj_App_Bootstrap', 'handleError']);

Dj_App_Util::microtime( 'dj_app_timer' );

require_once $app_lib_dir . '/page.php';
require_once $app_lib_dir . '/plugins.php';

Dj_App_Hooks::doAction( 'app.core.lib.loaded' );

$app_load_options = Dj_App_Config::cfg('app.core.options.load', true);
$options_obj = Dj_App_Options::getInstance();

if ($app_load_options) {
    $options_obj->load();
    Dj_App_Hooks::doAction( 'app.core.options.loaded' );
}

// Lib loading — two independent options, each a variable, a constant or the [app] line below,
// and a filter of the key's name.
//   [app] load_lib_loader — require the loader class (Dj_App_Lib) so on-demand loadLib() calls work.
//   [app] load_libs        — also eager-load at bootstrap by handing its value to loadLib().
// Either one requires the loader; both default off.
$load_lib_loader = Dj_App_Config::cfg('app.core.load_lib_loader');
$load_libs = Dj_App_Config::cfg('app.core.load_libs');

$loader_enabled = Dj_App_Util::isEnabled($load_lib_loader);
$eager_load_libs = !empty($load_libs) && !Dj_App_Util::isDisabled($load_libs);

if ($loader_enabled || $eager_load_libs) {
    require_once $app_lib_dir . '/lib.php';
}

if ($eager_load_libs) {
    Dj_App_Lib::loadLib($load_libs);
}

// should we run? Run off wins, so headless is read only when run is on. Both are on/off words: an
// unset run comes back as the bool true and needs no parse, and an empty one stays off.
$run_app = Dj_App_Config::cfg('app.core.run', true);
$run_app = $run_app === true || (!empty($run_app) && !Dj_App_Util::isDisabled($run_app));
$headless = false;

if ($run_app) {
    $headless = Dj_App_Env::isHeadless();
}

// @todo should this be a plugin or a core feature?
$app_load_shortcodes = Dj_App_Config::cfg('app.core.shortcodes.load', true);

if ($app_load_shortcodes) {
    require_once $app_lib_dir . '/shortcode.php';
    $shortcode_obj = Dj_App_Shortcode::getInstance();
    $shortcode_obj->installHooks();
    Dj_App_Hooks::doAction( 'app.core.shortcodes.loaded' );
}

// Assets exist to reach a rendered page, so the default follows whether there will BE one — a
// consumer that loads the framework as a library never renders and should not pay for a queue
// nothing reads. A unit-test run is the one caller without a page that loads them, since its
// tests exercise them — and that check comes second, so an ordinary request settles on two
// memory reads and never calls it. Either way `app.core.assets.load` overrides.
$app_load_assets_default = ($run_app && !$headless) || Dj_App_Env::isInRunningUnitTests();
$app_load_assets = Dj_App_Config::cfg('app.core.assets.load', $app_load_assets_default);

if ($app_load_assets) {
    require_once $app_lib_dir . '/assets.php';
    $assets_obj = Dj_App_Assets::getInstance();
    $assets_obj->installHooks();
    Dj_App_Hooks::doAction( 'app.core.assets.loaded' );
}

// we return after the shortcodes are loaded as there could be plugins that rely on it.
// No drain here: the shutdown functions registered above still run after this return.
if (!$run_app) {
    return;
}

$boostrap_obj = Dj_App_Bootstrap::getInstance();
$boostrap_obj->installHooks();

$req_obj = Dj_App_Request::getInstance();

// if we're called about .css, .js that means it's missing but we don't need to handle them.
// Headless serves no page and its URL is the caller's: an API route may end in .jpg.
$app_process_missing_files = empty($headless) ? Dj_App_Config::cfg('app.core.process_missing_static_files', false) : true;

if (!Dj_App_Util::isEnabled($app_process_missing_files)) {
    // Early 404 check for static assets (images, CSS, JS) to avoid unnecessary processing
    $request_uri = $req_obj->getRequestUrl();

    if (!empty($request_uri)) {
        $path_info = parse_url($request_uri, PHP_URL_PATH);

        if (!empty($path_info)) {
            $extension = Dj_App_File_Util::getExt($path_info);
            $extension = Dj_App_File_Util::normalizeExt($extension);
            $static_extensions = [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'css', 'js', 'ico', 'woff', 'woff2', 'ttf', 'eot', ];

            if (in_array($extension, $static_extensions)) {
                http_response_code(404);
                header('Content-Type: text/plain');
                echo 'Djebel Error: Page Not Found (404)';
                exit;
            }
        }
    }
}

// Decided once for every plugin folder below, not once per plugin.
$switched_off_plugins = Dj_App_Plugins::getSwitchedOffPlugins();

// Loading system plugins
$sys_plugins_dir = Dj_App_Plugins::getSysPluginsDir();

if (!empty($sys_plugins_dir) && is_dir($sys_plugins_dir)) {
    Dj_App_Hooks::doAction( 'app.core.system_plugins.pre_load' );

    $sys_load_params = [
        'dir' => $sys_plugins_dir,
        'is_system' => true,
        'is_headless' => $headless,
        'switched_off_plugins' => $switched_off_plugins,
    ];

    $plugin_load_res_obj = Dj_App_Plugins::loadPlugins($sys_load_params);
    Dj_App_Hooks::doAction( 'app.core.system_plugins.loaded' );
}

$ctx = [];
$plugin_dirs = [];

// these are plugins that run for all sites on the server.
$app_core_shared_plugins_dir = Dj_App_Plugins::getSharedPluginsDir();
$load_core_shared_plugins = Dj_App_Hooks::applyFilter( 'app.core.plugins.load_shared_plugins', !empty($app_core_shared_plugins_dir) );

if (Dj_App_Util::isEnabled($load_core_shared_plugins) && !empty($app_core_shared_plugins_dir)) {
    $plugin_dirs[] = $app_core_shared_plugins_dir;
}

// Add non-public plugins if enabled
$app_non_public_plugins_dir = Dj_App_Plugins::getNonPublicPluginsDir();
$load_non_public_plugins = Dj_App_Config::cfg('app.core.plugins.load_non_public_plugins', is_dir($app_non_public_plugins_dir));

if (Dj_App_Util::isEnabled($load_non_public_plugins)) {
    if (!empty($app_non_public_plugins_dir) && is_dir($app_non_public_plugins_dir)) {
        $plugin_dirs[] = $app_non_public_plugins_dir;
    }
}

$load_plugins = Dj_App_Hooks::applyFilter( 'app.core.plugins.load_plugins', true );

if ($load_plugins) {
    $plugin_dirs[] = Dj_App_Plugins::getPluginsDir();
}

// in case somebody wants to load more plugins
$plugin_dirs = Dj_App_Hooks::applyFilter( 'app.core.plugins.plugin_dirs', $plugin_dirs );

if (!empty($plugin_dirs)) {
    $ctx['plugin_dirs'] = $plugin_dirs;
    Dj_App_Hooks::doAction( 'app.core.plugins.before_load_plugins', $ctx );

    foreach ($plugin_dirs as $plugin_dir) {
        $load_params = [
            'dir' => $plugin_dir,
            'is_headless' => $headless,
            'switched_off_plugins' => $switched_off_plugins,
        ];

        $plugin_load_res_obj = Dj_App_Plugins::loadPlugins($load_params);
    }

    Dj_App_Hooks::doAction( 'app.core.plugins.loaded', $ctx );
}

// Headless serves no page, so it returns here, before the buffer, the theme and any output.
if ($headless) {
    Dj_App_Hooks::doAction( 'app.core.init' );
    Dj_App_Hooks::doAction( 'app.core.headless.init' );

    return;
}

try {
    Dj_App_Hooks::doAction( 'app.core.init' );

    $req_obj = Dj_App_Request::getInstance();

    // Hold the WHOLE response in ONE unlimited buffer — no chunk size, so PHP never
    // auto-flushes it — and leave it open to be measured and flushed at shutdown.
    // php.ini's output_buffering is size-limited: a page bigger than the chunk
    // flushes itself on the way out and leaves nothing to count, so the body length read
    // 0 and the response went out unframed. Buffering every path (theme, content, a
    // plugin echoing directly) is what makes that count the real body size.
    //
    // A plugin that STREAMS (a downloader) turns this off so its output goes straight to
    // the client instead of being held whole in memory. With no buffer there is nothing
    // to measure, so no Content-Length is emitted — correct for a stream.
    $buffer_output_env = Dj_App_Config::cfg('app.core.buffer_output', true);
    $buffer_output = Dj_App_Util::isDisabled($buffer_output_env) ? false : true;
    $buffer_output = Dj_App_Hooks::applyFilter('app.core.buffer_output', $buffer_output);

    if ($buffer_output) {
        ob_start();
    }

    $load_theme_env = Dj_App_Config::cfg('app.core.theme.load_theme', true);
    $load_theme = Dj_App_Util::isDisabled($load_theme_env) ? false : true;

    // Check if theme loading is disabled in app.ini [theme] section
    if ($load_theme) {
        $load_theme_opt = $options_obj->get('theme.load_theme');

        if (Dj_App_Util::isDisabled($load_theme_opt)) {
            $load_theme = false;
        }
    }

    // No theme configured in options = don't load theme
    if ($load_theme) {
        $theme_id = $options_obj->get('theme.theme,theme.theme_id,site.theme_id,site.theme');

        if (empty($theme_id)) {
            $load_theme = false;
        }
    }

    $load_theme = Dj_App_Hooks::applyFilter('app.core.theme.load_theme', $load_theme);

    if ($load_theme) {
        require_once $app_lib_dir . '/themes.php';
        $themes_obj = Dj_App_Themes::getInstance();
        $themes_obj->installHooks();
        $theme_load_res_obj = $themes_obj->loadTheme();
    } else {
        ob_start();
        Dj_App_Hooks::doAction( 'app.core.theme.theme_not_loaded' );
        Dj_App_Hooks::doAction( 'app.page.content.render' );
        $content = ob_get_clean();
        $content = Dj_App_Hooks::applyFilter( 'app.page.content', $content );
        $content = trim($content);

        $content = Dj_App_Hooks::applyFilter( 'app.page.full_content', $content );

        $req_obj->setContent($content);
    }

    // Here, not in the finally: the finally also runs on an exception, where this send would go
    // out empty with a 200 ahead of the error page.
    $req_obj->outputContent();
} finally {
    $exec_time = Dj_App_Util::microtime( 'dj_app_timer' ); // move this to shutdown
}

class Dj_App_Config {
    const APP_ENV = 'env';
    const APP_BASE_DIR = 'base_dir';
    const APP_CONFIG_DIR = 'config_dir';
    const APP_CONFIG_ALT_DIR = 'config_alt_dir';
    const APP_CORE_DIR = 'core_dir';
    const APP_LIB_DIR = 'lib_dir';

    /**
     * The characters of a key cfg() names without its regexes: letters, digits, `_` and `.`.
     */
    const KEY_NAME_CHARS = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_.';

    /**
     * Reads a config value from the environment or a constant, else $fallback_val. For
     * app.core.foo it tries the env var app.core.foo, then DJEBEL_APP_CORE_FOO from the env, then
     * the constant DJEBEL_APP_CORE_FOO. Every djebel name starts with DJEBEL_APP_: db_prefix is
     * read as DJEBEL_APP_DB_PREFIX, and a key given as DJEBEL_APP_FOO is not prefixed again. Only a
     * key outside djebel's names, such as api.dev_url, then falls back to its bare name,
     * API_DEV_URL, from the env, then as a constant. A key under app. that none of those set is
     * then read from the site's options, once they are loaded, under its name without core.:
     * app.core.foo reads [app] foo, and app.foo reads [app] foo too.
     * The value it settles on passes through replaceSystemVars() and the
     * app.core.cfg filter, and is kept in the env var app.core.foo for the next call, unless it came
     * from the site's options.
     * There could be serialized env values, but we'll not handle that here.
     * Dj_App_Config::cfg('app.core.foo', $fallback_val);
     * @param string $key
     * @param mixed $fallback_val
     * @param array $attribs override: 1 puts $fallback_val in place of a value found in the env,
     *              and an empty $fallback_val removes the kept one; secret: 1 reads a password or a
     *              key: it is used as written, it skips app.core.cfg and runs only the filter named
     *              after the key, which a listener on a wildcard matching the key hears too, and it is
     *              never kept in the env
     * @return string
     */
    public static function cfg($key, $fallback_val = '', $attribs = [])
    {
        $key_len = strlen($key);
        $key_fmt = str_replace('.', '_', $key);

        // A key of letters, digits, `_` and `.` is named by its dots turned into `_`, uppercased:
        // app.core.foo is APP_CORE_FOO. The regexes cost about twice that, so they are left for a key
        // with other characters, and for one whose separators they would collapse or trim: two side
        // by side or one at either end. a.b_c goes the short way; a..b, a._b and _a do not.
        $needs_regexes = ($key_len == 0)
            || (strspn($key, Dj_App_Config::KEY_NAME_CHARS) != $key_len)
            || (strpos($key_fmt, '__') !== false)
            || ($key_fmt[0] == '_')
            || ($key_fmt[$key_len - 1] == '_');

        if ($needs_regexes) {
            $key_fmt = preg_replace('#[^\w]+#si', '_', $key);
            $key_fmt = preg_replace('#\_+#si', '_', $key_fmt);
            $key_fmt = trim($key_fmt, '_');
        }

        $key_fmt = strtoupper($key_fmt);

        // Outside the try: a return from inside it ran the finally on a $val never set.
        if (empty($key_fmt)) {
            return $fallback_val;
        }

        try {
            // A secret stays out of the env, where any code of the request, or a program it starts,
            // can read it; and out of the generic filter, which hears every setting.
            $is_shareable = empty($attribs['secret']);
            $is_kept = $is_shareable;

            // The key as given holds what an earlier call kept, so a repeated read stops here.
            $val = getenv($key);
            $kept_val = $val;

            if ($val === false) {
                // Every djebel name starts with DJEBEL_APP_: a key under app. gets only the DJEBEL_,
                // any other key gets both parts, and a key that has the whole prefix keeps it as it is.
                // Only a key outside djebel's names may fall back to its bare name: a bare APP_ name
                // is one other software on the same server sets for itself.
                if (strncmp($key_fmt, 'APP_', 4) == 0) {
                    $app_key_fmt = 'DJEBEL_' . $key_fmt;
                    $can_read_bare_name = false;
                } elseif (strncmp($key_fmt, 'DJEBEL_APP_', 11) == 0) {
                    $app_key_fmt = $key_fmt;
                    $can_read_bare_name = false;
                } else {
                    $app_key_fmt = 'DJEBEL_APP_' . $key_fmt;
                    $can_read_bare_name = true;
                }

                $val = getenv($app_key_fmt);
            }

            if ($val === false) {
                $is_app_const = defined($app_key_fmt);

                // A DJEBEL_APP_ constant outranks the bare name in the env.
                if ($can_read_bare_name && !$is_app_const) {
                    $val = getenv($key_fmt);
                }
            }

            // At this point:
            // - $val === false means the env var wasn't found in any form
            // - $val === '' means it exists but is empty
            // - otherwise it has the actual value (including '0')
            // No return in here: a value returned from the try is not the one the finally
            // filters, so the first read of an env value skipped the filter.
            if ($val !== false) { // was found in the env
                if (!empty($attribs['override'])) {
                    $val = $fallback_val;
                }
            } else {
                if ($is_app_const) {
                    $val = constant($app_key_fmt);
                } elseif ($can_read_bare_name && defined($key_fmt)) {
                    $val = constant($key_fmt);
                }

                // Asked only after the options loaded: the keys read before that are the ones that
                // locate the site's options, and calling getInstance() any earlier would load them.
                if ((strlen($val) == 0)
                    && (strncmp($key, 'app.', 4) == 0)
                    && class_exists('Dj_App_Hooks')
                    && Dj_App_Hooks::hasRun('app.core.options.loaded')) {
                    if (strncmp($key, 'app.core.', 9) == 0) {
                        $options_key = substr($key, 9);
                        $options_key = 'app.' . $options_key;
                    } else {
                        $options_key = $key;
                    }

                    $options_obj = Dj_App_Options::getInstance();
                    $options_val = $options_obj->get($options_key);

                    // A key that names a whole section comes back as an array, which is no setting.
                    // A value from the options is not kept: they can change after this read, through
                    // setData() or an option filter that answers per context, and get() asks them again.
                    if (is_scalar($options_val) && (strlen($options_val) > 0)) {
                        $val = $options_val;
                        $is_kept = false;
                    }
                }

                if (strlen($val) == 0) {
                    $val = $fallback_val;
                }
            }
        } finally {
            // A system var such as {home} could rewrite part of a password
            if ($is_shareable) {
                $val = Dj_App_Config::replaceSystemVars($val);
            }

            if (class_exists('Dj_App_Hooks')) { // maybe too early
                $cfg_ctx = [ 'key' => $key_fmt, ];

                if ($is_shareable) {
                    $val = Dj_App_Hooks::applyFilter( 'app.core.cfg', $val, $cfg_ctx );
                }

                // Then a filter named after the key itself, so a caller needs no filter line of its
                // own: cfg('app.core.load_libs') is filtered as app.core.load_libs.
                $val = Dj_App_Hooks::applyFilter( $key, $val, $cfg_ctx );
            }

            // We need to set this always so the consts are defined between requests
            if (!empty($val)) {
                // A value the env already holds is not put back: putenv() costs about seven getenv()
                // calls. Strict, as the env holds strings and loosely '10' == '1e1'.
                if ($is_kept && ($val !== $kept_val)) {
                    putenv($key . '=' . $val);
                }
            } elseif (!empty($attribs['override'])) {
                putenv($key); // rm env
            }
        }

        return $val;
    }

    /**
     * Load an ini file and return the parsed data. Parsing only — nothing here reaches the
     * environment, so what becomes of the values is the caller's decision.
     * Dj_App_Config::loadIniFile()
     * @param string $file
     * @return array
     */
    public static function loadIniFile($file) {
        $data = [];

        if (empty($file) || !file_exists($file)) {
            return $data;
        }

        // using INI_SCANNER_RAW because so we have any special chars like | preserved in the values.
        $env_vars = parse_ini_file($file, false, INI_SCANNER_RAW);

        // A malformed ini file makes parse_ini_file return false (e.g. a '#'
        // pseudo-comment with parens — '#' is NOT an ini comment); never leak that —
        // this method always returns an array.
        //
        // Strict, because false (broken) and [] (comments only) must not read the same: an
        // install whose config does not parse keeps every key unset and looks normal, so the
        // loader says so. The NAME only — a line in here may be a secret.
        if ($env_vars === false) {
            $msg = 'Config file could not be parsed; no keys were loaded from ' . $file;
            Dj_App_Log::error($msg, 'config');

            return $data;
        }

        if (empty($env_vars)) {
            return $data;
        }

        return $env_vars;
    }

    /**
     * Replaces system variables in configuration values
     *
     * @param mixed $val
     * @param array $options
     * @return mixed
     */
    public static function replaceSystemVars($val, $options = []) {
        if (empty($val) || !is_scalar($val)) {
            return $val;
        }

        // Check if this contains any system variables
        if (strpos($val, '{') === false) {
            return $val;
        }

        $replace_vars = [];

        // Handle {home} and {user_home} variables
        if (stripos($val, 'home}') !== false) {
            $home = Dj_App_Config::getUserHome();
            $replace_vars['{home}'] = $home;
            $replace_vars['{user_home}'] = $home;
        }

        $val = str_ireplace(array_keys($replace_vars), array_values($replace_vars), $val);

        return $val;
    }

    /**
     * Get user home directory for system variable replacement
     * This is a simplified version that works during bootstrap
     * 
     * @return string
     */
    private static function getUserHome() {
        $home = '';
        
        // Try environment variable first
        if (!empty(getenv('HOME'))) {
            $home = getenv('HOME');
        }
        // Try $_SERVER superglobal
        elseif (!empty($_SERVER['HOME'])) {
            $home = $_SERVER['HOME'];
        }
        // Windows-specific home directory detection
        elseif (!empty($_SERVER['HOMEDRIVE']) && !empty($_SERVER['HOMEPATH'])) {
            $home = $_SERVER['HOMEDRIVE'] . $_SERVER['HOMEPATH'];
        }

        if (!empty($home)) {
            $home = rtrim($home, '/\\');
        }

        return $home;
    }
}

class Dj_App_Bootstrap {

    /**
     * Singleton pattern i.e. we have only one instance of this obj
     *
     * @staticvar static $instance
     * @return static
     */
    public static function getInstance() {
        static $instance = null;

        // This will make the calling class to be instantiated.
        // no need each sub class to define this method.
        if (is_null($instance)) {
            $instance = new static();
        }

        return $instance;
    }

    // Diagnostics the error handler collects. E_ERROR / E_PARSE / E_CORE_ERROR /
    // E_COMPILE_ERROR are absent ON PURPOSE — PHP never hands a fatal to a userland
    // handler, so listing them would be dead flags; those arrive on the shutdown call.
    const ERROR_HANDLER_FLAGS = E_WARNING | E_NOTICE | E_USER_ERROR | E_USER_WARNING
        | E_USER_NOTICE | E_RECOVERABLE_ERROR | E_DEPRECATED | E_USER_DEPRECATED;

    // The types that END the request, so they get the error page as well as a log line.
    const FATAL_ERROR_TYPES = [ E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, ];

    /**
     * Logs any PHP diagnostic, and renders the 500 page for the ones that end the request.
     *
     * A warning, notice or deprecation is logged and the request carries on. An uncaught
     * exception or a FATAL is logged AND gets the error page.
     *
     * Takes the error in whichever form the caller holds it: a Throwable, or a PHP errno
     * followed by the message / file / line. With NO arguments it reads error_get_last()
     * and acts only on a FATAL there — anything else has already been logged on its way
     * through, so it is skipped rather than recorded twice.
     * Dj_App_Bootstrap::handleError($error, $err_str, $err_file, $err_line);
     * @param Throwable|int $error Throwable, or a PHP errno (0 reads error_get_last())
     * @param string $err_str
     * @param string $err_file
     * @param int $err_line
     * @return bool false, so PHP's normal handling still runs and whatever logs today
     *              keeps logging.
     */
    public static function handleError($error = 0, $err_str = '', $err_file = '', $err_line = 0) {
        $exception = $error instanceof Throwable ? $error : null;
        $err_no = empty($exception) ? $error : 0;

        // Shutdown call: no args, so take whatever PHP recorded last. Only a FATAL is new
        // here — a warning already arrived through the error-handler registration and was
        // logged there, so re-reading it would log every notice twice.
        if (empty($exception) && empty($err_no)) {
            $last_error = error_get_last();

            if (empty($last_error['type']) || !in_array($last_error['type'], Dj_App_Bootstrap::FATAL_ERROR_TYPES)) {
                return false;
            }

            $err_no = $last_error['type'];
            $err_str = $last_error['message'];
            $err_file = $last_error['file'];
            $err_line = $last_error['line'];
        }

        $is_fatal = !empty($err_no) && in_array($err_no, Dj_App_Bootstrap::FATAL_ERROR_TYPES);
        $ends_request = !empty($exception) || $is_fatal;

        // Honor the active error_reporting level for the recoverable diagnostics — one the
        // site chose not to report must not reach the log either. Anything that ends the
        // request is always worth recording.
        if (!$ends_request) {
            $reporting_level = error_reporting();

            if (empty($reporting_level) || !($reporting_level & $err_no)) {
                return false;
            }
        }

        // The logger owns the entry format; it labels an array from the errno under 'type'.
        $log_payload = $exception;

        if (empty($exception)) {
            $log_payload = [
                'type' => $err_no,
                'message' => $err_str,
                'file' => $err_file,
                'line' => $err_line,
            ];
        }

        $log_res = Dj_App_Log::logAppError($log_payload);

        // A warning / notice is logged and the request carries on.
        if (!$ends_request) {
            return false;
        }

        $render_params = [
            'exception' => $exception,
            'message' => empty($exception) ? $err_str : $exception->getMessage(),
            'file' => empty($exception) ? $err_file : $exception->getFile(),
            'line' => empty($exception) ? $err_line : $exception->getLine(),
            'log_ok' => $log_res,
        ];

        Dj_App_Bootstrap::renderErrorPage($render_params);

        return false;
    }

    /**
     * The 500 page shared by every request-ending failure. Drains partial output first so
     * the page renders alone, and never lets its own rendering fail silently. In headless
     * there is no page: the 500 goes out as JSON for an AJAX call, as plain text otherwise.
     * Dj_App_Bootstrap::renderErrorPage($params);
     * @param array $params exception (Throwable|null), message, file, line, log_ok
     * @return bool
     */
    public static function renderErrorPage($params = []) {
        $exception = empty($params['exception']) ? null : $params['exception'];
        $is_debug = Dj_App_Env::isDebug();

        // Discard any partially rendered output so the error page renders alone.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $title = empty($exception) ? 'Fatal Error' : 'Uncaught Exception';

        // The raw message can leak internals (SQL, dirs) — the public page shows a
        // generic line; the real message is in the log and on the dev page.
        $display_msg = empty($is_debug) ? 'Something went wrong.' : $params['message'];
        $echo_prefix = empty($exception) ? 'Djebel Fatal Error: ' : 'Djebel Error: ';

        // Every visitor gets a ref to quote when reporting the failure. Whether the entry
        // was written stays off the public page: a visitor comparing two different pages
        // learns only how the site is configured.
        $req_id = Dj_App_Util::reqId();

        // Headless serves no page, so an API or a worker never gets one inside its answer.
        if (Dj_App_Env::isHeadless()) {
            $req_obj = Dj_App_Request::getInstance();

            if ($req_obj->isAjax()) {
                $res_obj = new Dj_App_Result();
                $res_obj->msg($display_msg);
                $res_obj->req_id = $req_id;

                $json_params = [
                    'http_code' => 500,
                ];

                $req_obj->json($res_obj, $json_params);
            } else {
                if (!headers_sent()) {
                    http_response_code(500);
                    header('Content-Type: text/plain; charset=UTF-8');
                }

                $error_text = sprintf("%s%s (ref: %s)\n", $echo_prefix, $display_msg, $req_id);
                echo $error_text;
            }

            return true;
        }

        $display_msg_esc = dj_esc_html($display_msg);
        $title_esc = dj_esc_html($title);

        $content = sprintf("<h1 class='djebel-app-error-title'>%s</h1>\n", $title_esc);
        $content .= sprintf("<div class='djebel-app-error-message'>%s</div>\n", $display_msg_esc);

        $req_id_esc = dj_esc_html($req_id);

        $content .= sprintf("<div class='djebel-app-error-message'>Ref: %s</div>\n", $req_id_esc);

        if ($is_debug) {
            // label => value; every row renders through the ONE format below. A fatal
            // carries no class or code, so those rows only exist for an exception.
            $detail_rows = [];

            if (!empty($exception)) {
                $detail_rows['Exception'] = get_class($exception);
            }

            $detail_rows['File'] = $params['file'];
            $detail_rows['Line'] = $params['line'];

            // getCode() is mixed — a custom exception can return a string, so it is
            // escaped like every other value here.
            if (!empty($exception)) {
                $detail_rows['Code'] = $exception->getCode();
            }

            if (empty($params['log_ok'])) {
                $detail_rows['App error log'] = 'Not written';
            }

            $content .= "<div class='djebel-app-error-details'>\n";

            foreach ($detail_rows as $detail_label => $detail_value) {
                $detail_label_esc = dj_esc_html($detail_label);
                $detail_value_esc = dj_esc_html($detail_value);

                $content .= sprintf(
                    "<div class='djebel-app-detail-item'><div class='djebel-app-detail-label'>%s:</div><div class='djebel-app-detail-value'>%s</div></div>\n",
                    $detail_label_esc,
                    $detail_value_esc
                );
            }

            $content .= "</div>\n";

            if (!empty($exception)) {
                $trace_esc = dj_esc_html($exception->getTraceAsString());

                $content .= sprintf("<div class='djebel-app-trace'>%s</div>\n", $trace_esc);
            }
        }

        $content .= "<div class='djebel-app-back-link'><a href='javascript:history.back()'>← Go Back</a></div>\n";

        $page_title = empty($exception) ? 'Fatal Error - ' . Dj_App::NAME : 'Error - DjebelApp';

        $options = [
            'status_code' => 500,
        ];

        // Last resort: the error page itself must never fail silently.
        try {
            Dj_App_HTML::renderPage($content, $page_title, $options);
        } catch (Throwable $render_exception) {
            echo $echo_prefix . $display_msg_esc;
        }

        return true;
    }

    public function installHooks()
    {
        $render_gen = Dj_App_Config::cfg('app.core.output.render_generator', true);

        if ($render_gen) {
            Dj_App_Hooks::addAction( 'app.page.html.head', [ $this, 'injectGenerator' ], 100 );
        }

        Dj_App_Hooks::addFilter( 'app.page.full_content', 'Dj_App_Util::injectBodyClasses', 100 );
        Dj_App_Hooks::addFilter( 'app.page.full_content', 'Dj_App_Util::autoInjectSysHookContent', 125 );

        // Output headers via system hook
        $req_obj = Dj_App_Request::getInstance();

        Dj_App_Hooks::addAction( 'app.page.output_http_headers', [ $req_obj, 'outputHeaders'] );

        // run this again in case new headers were added by the functions.php
        Dj_App_Hooks::addAction( 'app.core.theme.functions_loaded', [ $req_obj, 'outputHeaders'] );
    }

    /**
     * Directly outputs the generator meta tag.
     * @return void
     */
    public function injectGenerator()
    {
        $generator = sprintf( '<meta name="generator" content="%s" />' . "\n", Dj_App::NAME );
        echo $generator;
    }
}