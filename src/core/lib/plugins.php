<?php

/**
 *
 */
class Dj_App_Plugins {
    const ENV_LOAD_IF_URL_PREFIX = 'DJEBEL_APP_PLUGINS_';
    const ENV_LOAD_IF_URL_SUFFIX = '_LOAD_IF_URL';

    /**
     * Lists the plugins this request leaves off, each with its reason: `active = 0`, or a
     * `load_if_url` the request path does not match. It reads the [plugins] settings once, and
     * for a plugin with no `load_if_url` there, DJEBEL_APP_PLUGINS_<ID>_LOAD_IF_URL from the
     * environment (the id uppercased, dashes as underscores). The keys are an id's options key,
     * its dashes as underscores. The app.core.plugins.switched_off filter gets the last word.
     * Dj_App_Plugins::getSwitchedOffPlugins();
     * @return array options key => reason
     */
    public static function getSwitchedOffPlugins()
    {
        $options_obj = Dj_App_Options::getInstance();
        $plugins_options = $options_obj->get('plugins');
        $plugins_options = empty($plugins_options) ? [] : (array) $plugins_options;

        $env_vars = getenv();
        $env_prefix_len = strlen(Dj_App_Plugins::ENV_LOAD_IF_URL_PREFIX);
        $env_suffix_len = strlen(Dj_App_Plugins::ENV_LOAD_IF_URL_SUFFIX);

        foreach ($env_vars as $env_name => $env_val) {
            if (strpos($env_name, Dj_App_Plugins::ENV_LOAD_IF_URL_PREFIX) !== 0) {
                continue;
            }

            if (substr($env_name, -$env_suffix_len) != Dj_App_Plugins::ENV_LOAD_IF_URL_SUFFIX) {
                continue;
            }

            $options_key = substr($env_name, $env_prefix_len, -$env_suffix_len);
            $options_key = strtolower($options_key);

            // The [plugins] settings win over the environment.
            if (empty($options_key) || !empty($plugins_options[$options_key]['load_if_url'])) {
                continue;
            }

            $plugins_options[$options_key]['load_if_url'] = $env_val;
        }

        $switched_off_plugins = [];
        $req_obj = null;
        $req_path = '';

        foreach ($plugins_options as $options_key => $plugin_options) {
            if (empty($plugin_options) || !is_array($plugin_options)) {
                continue;
            }

            if (isset($plugin_options['active']) && empty($plugin_options['active'])) {
                $switched_off_plugins[$options_key] = 'active = 0';
                continue;
            }

            if (empty($plugin_options['load_if_url'])) {
                continue;
            }

            // A list nobody can match against keeps the plugin off rather than on everywhere.
            if (!is_scalar($plugin_options['load_if_url'])) {
                $switched_off_plugins[$options_key] = 'load_if_url is not text';
                continue;
            }

            // The path without its query string: matched against the full URI, ?x=/faq on any
            // page would switch a plugin on.
            if (is_null($req_obj)) {
                $req_obj = Dj_App_Request::getInstance();
                $req_path = $req_obj->getCleanRequestUrl();
            }

            if (!$req_obj->requestUrlMatches($plugin_options['load_if_url'], $req_path)) {
                $switched_off_plugins[$options_key] = 'load_if_url does not match this request';
            }
        }

        if (Dj_App_Hooks::hasFilter('app.core.plugins.switched_off')) {
            $switched_off_plugins = Dj_App_Hooks::applyFilter('app.core.plugins.switched_off', $switched_off_plugins);
        }

        return $switched_off_plugins;
    }

    /**
     * @return string
     */
    public static function getPluginsDir()
    {
        $dir = Dj_App_Util::getContentDir() . '/plugins';
        $dir = Dj_App_Hooks::applyFilter( 'app.config.plugins_dir', $dir );
        return $dir;
    }

    /**
     * @return string
     */
    public static function getSysPluginsDir()
    {
        $dir = Dj_App_Util::getContentDir() . '/system_plugins';
        $dir = Dj_App_Hooks::applyFilter( 'app.core.system_plugins_dir', $dir );
        return $dir;
    }

    /**
     * Gets the plugins directory that we have for all sites /zzz_qs/djebel-app/app/shared_plugins/
     * Dj_App_Plugins::getSharedPluginsDir();
     * @return string
     */
    public static function getSharedPluginsDir()
    {
        $dir = Dj_App_Config::cfg('app.sys.plugins.shared_plugins_dir');
        $dir = Dj_App_Hooks::applyFilter( 'app.core.plugins.shared_plugins_dir', $dir );
        return $dir;
    }

    /**
     * Gets the non-public plugins directory (outside of document root)
     * Dj_App_Plugins::getNonPublicPluginsDir();
     * @return string
     */
    public static function getNonPublicPluginsDir()
    {
        $dir = Dj_App_Util::getCorePrivateDir(['app' => 'plugins']);
        $dir = Dj_App_Hooks::applyFilter( 'app.core.plugins.non_public_plugins_dir', $dir );
        return $dir;
    }

    /**
     * Loads regular or system plugins from a folder.
     * Dj_App_Plugins::loadPlugins();
     * @param array $params Associative array with 'dir' and optional context params; `is_headless`
     *                      means the caller serves no page, so a crash prints no box;
     *                      `switched_off_plugins` is the list getSwitchedOffPlugins() returns, and
     *                      a plugin in it is skipped with its reason
     * @return Dj_App_Result what this run did, each under its own key: `plugins` (the ones that
     *                       loaded, meta keyed by file), `skipped_plugins` and `crashed_plugins`
     *                       (id, file and the reason, one entry each), `plugin_load_times`.
     * @throws Dj_App_Exception
     */
    public static function loadPlugins($params = [])
    {
        $dir = empty($params['dir']) ? Dj_App_Plugins::getPluginsDir() : $params['dir'];
        $ctx = empty($params) ? [] : $params;

        $timer_id = __METHOD__ . sha1($dir.serialize($ctx));
        Dj_App_Util::microtime($timer_id);
        $res_obj = new Dj_App_Result();
        $plugins = [];
        $plugin_load_times = [];

        // Every plugin this run did NOT load, one entry each: which plugin, and what stopped it.
        // Built here and handed over under its own key, so a caller reads the answer instead of
        // parsing it out of strings.
        $skipped_plugins = [];
        $crashed_plugins = [];
        $switched_off_plugins = empty($params['switched_off_plugins']) ? [] : $params['switched_off_plugins'];

        try {
            if (!is_dir($dir)) {
                throw new Dj_App_Exception("Plugin folder doesn't exist or is not readable", [ "dir" => $dir, ]);
            }

            // plugins must be in folders.
            $plugins_root_dirs = glob($dir . '/*', GLOB_ONLYDIR);

            foreach ($plugins_root_dirs as $plugin_dir) {
                // Fresh per plugin, but starting from what the CALLER passed: the flags that
                // decide how a plugin is treated (is_system, active_plugins) ride in there, and
                // an empty start silently dropped every one of them.
                $ctx = empty($params) ? [] : $params;
                $ctx['plugin_dir'] = $plugin_dir;
                $plugin_dir = Dj_App_Hooks::applyFilter( 'app.plugin.dir', $plugin_dir, $ctx );

                // the plugin must be named exactly plugin.php file no need to check for other stuff.
                // for now the plugin is determined by the folder name.
                $plugin_dir_name = basename($plugin_dir);
                $plugin_id = Dj_App_Plugins::formatId($plugin_dir_name);
                $ctx['plugin_id'] = $plugin_id;

                $plugin_file = $plugin_dir . '/plugin.php';
                $plugin_file_rel = Dj_App_Plugins::getRelFile($plugin_file);

                // Checked before the file is read, so a plugin left off costs no read. The list is
                // keyed by options key, an id's dashes as underscores.
                if (!empty($switched_off_plugins)) {
                    $options_key = str_replace('-', '_', $plugin_id);

                    if (!empty($switched_off_plugins[$options_key])) {
                        $skipped_plugins[] = [
                            'plugin_id' => $plugin_id,
                            'plugin_file' => $plugin_file_rel,
                            'reason' => $switched_off_plugins[$options_key],
                        ];

                        continue;
                    }
                }

                if (!file_exists($plugin_file)) {
                    // @todo log error
                    $skipped_plugins[] = [
                        'plugin_id' => $plugin_id,
                        'plugin_file' => $plugin_file_rel,
                        'reason' => 'main plugin file not found',
                    ];

                    continue;
                }

                $partial_plugin_header_res_obj = Dj_App_File_Util::readPartially($plugin_file);

                if ($partial_plugin_header_res_obj->isError()) {
                    // @todo log error
                    $skipped_plugins[] = [
                        'plugin_id' => $plugin_id,
                        'plugin_file' => $plugin_file_rel,
                        'reason' => $partial_plugin_header_res_obj->msg,
                    ];

                    continue;
                }

                $buff = $partial_plugin_header_res_obj->output;
                $extr_res_obj = Dj_App_Util::extractMetaInfo($buff);

                // missing meta info in a system plugin file is not an error.
                if (empty($ctx['is_system']) && $extr_res_obj->isError()) {
                    // @todo log error
                    $skipped_plugins[] = [
                        'plugin_id' => $plugin_id,
                        'plugin_file' => $plugin_file_rel,
                        'reason' => $extr_res_obj->msg,
                    ];

                    continue;
                }

                if (!empty($extr_res_obj->dj_plugin_id)) {
                    $plugin_id = Dj_App_Plugins::formatId($extr_res_obj->dj_plugin_id);

                    // The id the header names can be left off too.
                    if (!empty($switched_off_plugins)) {
                        $options_key = str_replace('-', '_', $plugin_id);

                        if (!empty($switched_off_plugins[$options_key])) {
                            $skipped_plugins[] = [
                                'plugin_id' => $plugin_id,
                                'plugin_file' => $plugin_file_rel,
                                'reason' => $switched_off_plugins[$options_key],
                            ];

                            continue;
                        }
                    }
                }

                // if the plugin requires a higher version of the php skip it.
                if (!empty($extr_res_obj->dj_min_php_ver) && version_compare(PHP_VERSION, $extr_res_obj->dj_min_php_ver, '<')) {
                    $skipped_plugins[] = [
                        'plugin_id' => $plugin_id,
                        'plugin_file' => $plugin_file_rel,
                        'reason' => "PHP version is too low. Required: {$extr_res_obj->dj_min_php_ver}",
                    ];

                    continue;
                }

                // core, system, or non-public plugins don't need to be active to be loaded.
                if (!empty($ctx['is_system']) || !empty($ctx['is_core']) || !empty($ctx['is_nonpublic'])) {
                    // ok
                } else {
                    // Check for active plugins
                    $active_plugins = empty($ctx['active_plugins']) ? [] : $ctx['active_plugins'];

                    if (!empty($active_plugins) && empty($active_plugins[$plugin_file_rel])) {
                        continue;
                    }
                }

                // A dry run: the plugin loads its libs itself, when it needs them, so a request that
                // never uses one doesn't pay for it.
                if (!empty($extr_res_obj->dj_requires_lib)) {
                    // The site may have left the loader off, and the plugin can't load its libs without it.
                    require_once __DIR__ . '/lib.php';

                    $lib_opts = [ 'dry_run' => true, ];
                    $skip_reason = '';

                    // Caught per plugin: a bad id in one header must not stop the plugins after it.
                    try {
                        $lib_res_obj = Dj_App_Lib::loadLib($extr_res_obj->dj_requires_lib, $lib_opts);

                        if (!empty($lib_res_obj->missing_libs)) {
                            $missing_libs = implode(', ', $lib_res_obj->missing_libs);
                            $skip_reason = "Required lib is missing: {$missing_libs}";
                        }
                    } catch (Dj_App_Exception $e) {
                        $error_msg = $e->getMessage();
                        $skip_reason = "dj_requires_lib is not valid: {$error_msg}";
                    }

                    if (!empty($skip_reason)) {
                        $skipped_plugin = [
                            'plugin_id' => $plugin_id,
                            'plugin_file' => $plugin_file_rel,
                            'reason' => $skip_reason,
                        ];

                        $skipped_plugins[] = $skipped_plugin;
                        Dj_App_Log::warn($skipped_plugin, __METHOD__);

                        continue;
                    }
                }

                $plugin_meta_info = $extr_res_obj->meta_info;
                $plugin_meta_info['plugin_file'] = $plugin_file;

                // Carried so the load loop names a plugin the same way the switched-off check
                // does, instead of deriving a second id of its own.
                $plugin_meta_info['plugin_id'] = $plugin_id;

                $plugins[$plugin_file] = $plugin_meta_info;
            }

            // sort by (load) priority
            uasort( $plugins, 'Dj_App_Util::sortByPriority' );

            // Read ONCE: it cannot change between two plugins, and re-reading it per plugin
            // spends a config lookup on every one of them to learn the same answer.
            $continue_after_crash = Dj_App_Config::cfg('app.core.plugins.continue_loading', true);

            foreach ($plugins as $plugin_file => $plugin_meta_info) {
                $plugin_crashed = false;

                try {
                    $load_time = Dj_App_Util::microtime($plugin_file);
                    include_once $plugin_file;
                } catch (Throwable $e) {
                    $plugin_crashed = true;

                    // A crashed plugin must leave a trace — full detail (message,
                    // file, line, trace) goes to the app error log. The page shows
                    // the raw message only on a dev/debug setup.
                    $is_logged = Dj_App_Log::logAppError($e);

                    // The id resolved during discovery — the same string the switched-off check
                    // uses, so what the box names is what a site owner would put in config.
                    // Every plugin's main file carries the same name, so that name on its own
                    // identifies nothing.
                    $plugin_id = Dj_App_Util::getField('plugin_id', $plugin_meta_info);
                    $crash_msg = $e->getMessage();

                    $crashed_plugins[] = [
                        'plugin_id' => $plugin_id,
                        'plugin_file' => $plugin_file,
                        'reason' => $crash_msg,
                        'logged' => $is_logged,
                    ];
                } finally {
                    $load_time = Dj_App_Util::microtime($plugin_file);
                    $plugin_load_times[$plugin_file] = $load_time;
                }

                // A caller with no page (is_headless) gets no box: the crash is logged and on
                // the Result, and a box would land in that caller's own output.
                if ($plugin_crashed && empty($params['is_headless'])) {
                    $is_debug = Dj_App_Env::isDebug();

                    if (empty($is_debug)) {
                        // The same sentence whether or not the entry was written: a visitor
                        // reading two different ones learns only how the site is configured.
                        $msg = 'error';
                    } else {
                        $msg = $crash_msg;
                    }

                    $error_msg = sprintf('Plugin [%s] crashed: %s', $plugin_id, $msg);

                    // Shown so the visitor has something to quote when reporting the crash.
                    // Always, because it names THIS request either way.
                    $req_id = Dj_App_Util::reqId();
                    $error_msg = sprintf('%s (ref: %s)', $error_msg, $req_id);

                    if (!empty($is_debug) && empty($is_logged)) {
                        $error_msg .= ' Not written to the app error log.';
                    }

                    // The whole line goes THROUGH msg(), not beside it — the prefix used to be
                    // echoed as bare text next to the box, leaving half the sentence unstyled.
                    // It goes as plain text: escaped here as well, an & would show as &amp;.
                    echo Dj_App_Util::msg($error_msg);
                }
                
                // The config decides what happens AFTER a crash — that is the whole question
                // it answers. Consulted only when one actually happened, so a clean run is
                // never cut short by it.
                if ($plugin_crashed && !$continue_after_crash) {
                    break;
                }

                // A plugin can stop the run for reasons of its own, so the filter is asked
                // after every load — but ONLY when something is listening. Its context costs
                // a search plus a slice plus two key-scans of the whole list, per plugin,
                // and with no listener every bit of that is thrown away.
                if (!Dj_App_Hooks::hasFilter('app.core.plugins.continue_loading')) {
                    continue;
                }

                $plugin_names = array_keys($plugins);
                $plugin_idx = array_search($plugin_file, $plugin_names);
                $remaining_plugins = array_slice($plugin_names, $plugin_idx + 1);

                $load_ctx = [];
                $load_ctx['current_plugin'] = $plugin_file;
                $load_ctx['current_plugin_meta'] = $plugin_meta_info;
                $load_ctx['loaded_plugins'] = array_keys($plugin_load_times);
                $load_ctx['remaining_plugins'] = $remaining_plugins;

                $continue_loading = Dj_App_Hooks::applyFilter('app.core.plugins.continue_loading', true, $load_ctx);

                if (!$continue_loading) {
                    break;
                }
            }

            $res_obj->status(1);
        } catch (Dj_App_Exception $e) {
            $res_obj->populate($e);
        } finally {
            $res_obj->plugins = $plugins;
            $res_obj->skipped_plugins = $skipped_plugins;
            $res_obj->crashed_plugins = $crashed_plugins;
            $res_obj->exec_time = Dj_App_Util::microtime( $timer_id );
            $res_obj->plugin_load_times = $plugin_load_times;
        }

        return $res_obj;
    }

    /**
     * Format an ID allowing hyphens using formatStringId from String_util
     * @param string $id
     * @return string
     */
    public static function formatId($id) {
        return Dj_App_String_Util::formatStringId($id, Dj_App_String_Util::KEEP_DASH);
    }

    /**
     * Dj_App_Plugins::getRelFile
     * @param string $file
     * @return string
     */
    public static function getRelFile($file)
    {
        $plugins_dir = Dj_App_Plugins::getPluginsDir();
        $rel_file = $file;
        $rel_file = str_replace($plugins_dir, '', $rel_file);

        return $rel_file;
    }
}
