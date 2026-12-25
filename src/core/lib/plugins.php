<?php

/**
 *
 */
class Dj_App_Plugins {
    const ENV_LOAD_IF_URL_PREFIX = 'DJEBEL_APP_PLUGINS_';
    const ENV_LOAD_IF_URL_SUFFIX = '_LOAD_IF_URL';

    // The requires fields a plugin header may carry.
    const REQUIRES_FIELDS = [ 'dj_requires_lib', 'dj_requires_php', 'dj_requires_plugin', ];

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
     * Lists the plugins in a folder with their headers, one entry per plugin folder, in glob()'s
     * order. Only the headers are read, so no plugin code runs. What reading the files gave is
     * kept in the cache, stamped with the time and size of every plugin.php and of the code that
     * reads them, so an edited, added or removed plugin is read again on the next call. An edit
     * that keeps a file's size and lands in the same second as the one before is seen once the
     * entry expires.
     * Dj_App_Plugins::getHeaders();
     * @param array $params `dir`, the plugins folder; the rest is the context the app.plugin.dir
     *                      filter gets, as loadPlugins() passes it
     * @return Dj_App_Result `plugins`: one entry per plugin folder, with plugin_dir, plugin_file,
     *                       plugin_file_rel, dir_plugin_id (from the folder's name), plugin_id (the
     *                       header's dj_plugin_id when it has one, else dir_plugin_id), meta_info,
     *                       file_error (no plugin.php, or it couldn't be read) and header_error (no
     *                       header in it); `from_cache`: whether the headers came from the cache;
     *                       `cache_error`: why the cache could not be read or written, when it failed
     */
    public static function getHeaders($params = [])
    {
        $res_obj = new Dj_App_Result();
        $dir = empty($params['dir']) ? Dj_App_Plugins::getPluginsDir() : $params['dir'];
        $plugin_headers = [];
        $from_cache = false;
        $cache_error = '';

        try {
            if (!is_dir($dir)) {
                throw new Dj_App_Exception("Plugin folder doesn't exist or is not readable", [ "dir" => $dir, ]);
            }

            // plugins must be in folders.
            $plugins_root_dirs = glob($dir . '/*', GLOB_ONLYDIR);
            $plugin_files = [];

            // The same dir for every plugin, so it is worked out once.
            $plugins_dir = Dj_App_Plugins::getPluginsDir();
            $rel_params = [ 'base_dir' => $plugins_dir, ];

            // The names get a pass of their own: the stamp that decides whether the cache may
            // answer needs every file before any header is used.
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
                $dir_plugin_id = Dj_App_Plugins::formatId($plugin_dir_name);
                $plugin_file = $plugin_dir . '/plugin.php';
                $plugin_file_rel = Dj_App_Plugins::getRelFile($plugin_file, $rel_params);

                $plugin_headers[] = [
                    'plugin_dir' => $plugin_dir,
                    'plugin_file' => $plugin_file,
                    'plugin_file_rel' => $plugin_file_rel,
                    'dir_plugin_id' => $dir_plugin_id,
                    'plugin_id' => $dir_plugin_id,
                    'meta_info' => [],
                    'file_error' => '',
                    'header_error' => '',
                ];

                $plugin_files[] = $plugin_file;
            }

            // This file and the parser's are in the stamp too, so a djebel update that reads
            // headers another way doesn't go on answering with what the old code parsed.
            $stamp_files = $plugin_files;
            $stamp_files[] = __FILE__;
            $stamp_files[] = __DIR__ . '/util.php';
            $stamp = Dj_App_File_Util::generateFilesStamp($stamp_files);

            $dir_hash = Dj_App_Util::generateHash($dir);
            $cache_key = 'plugin_headers_' . $dir_hash;
            $cache_params = [ 'stamp' => $stamp, ];
            $parsed_headers = [];

            // A cache that can't be read costs only the reading of the headers: a bad
            // cache_method setting throws there, and must not keep every plugin from loading.
            try {
                $parsed_headers = Dj_App_Cache::get($cache_key, $cache_params);
            } catch (Dj_App_Exception $e) {
                $cache_error = $e->getMessage();
            }

            if (!empty($parsed_headers) && is_array($parsed_headers)) {
                $from_cache = true;
            } else {
                $parsed_headers = [];
                $is_cacheable = true;

                foreach ($plugin_files as $plugin_file) {
                    $parsed_header = [
                        'meta_info' => [],
                        'file_error' => '',
                        'header_error' => '',
                    ];

                    if (!file_exists($plugin_file)) {
                        $parsed_header['file_error'] = 'main plugin file not found';
                        $parsed_headers[$plugin_file] = $parsed_header;

                        continue;
                    }

                    $read_res_obj = Dj_App_File_Util::readPartially($plugin_file);

                    // A failed read can be a moment's, a writer holding its lock, so such an
                    // answer is not kept: the next call reads the file again.
                    if ($read_res_obj->isError()) {
                        $parsed_header['file_error'] = $read_res_obj->msg;
                        $parsed_headers[$plugin_file] = $parsed_header;
                        $is_cacheable = false;

                        continue;
                    }

                    $extr_res_obj = Dj_App_Util::extractMetaInfo($read_res_obj->output);

                    if ($extr_res_obj->isError()) {
                        $parsed_header['header_error'] = $extr_res_obj->msg;
                    } else {
                        $parsed_header['meta_info'] = $extr_res_obj->meta_info;
                        $fields_res_obj = Dj_App_Plugins::checkRequiresFields($extr_res_obj->meta_info);

                        // Logged here, where the header is read, so once per change of the file
                        // and not on every request the cache answers.
                        if ($fields_res_obj->isError()) {
                            $parsed_header['header_error'] = $fields_res_obj->msg;

                            $log_data = [
                                'plugin_file' => $plugin_file,
                                'reason' => $fields_res_obj->msg,
                            ];

                            Dj_App_Log::warn($log_data, __METHOD__);
                        }
                    }

                    $parsed_headers[$plugin_file] = $parsed_header;
                }

                if ($is_cacheable && !empty($parsed_headers)) {
                    try {
                        $set_res_obj = Dj_App_Cache::set($cache_key, $parsed_headers, $cache_params);

                        if ($set_res_obj->isError()) {
                            $cache_error = $set_res_obj->msg;
                        }
                    } catch (Dj_App_Exception $e) {
                        $cache_error = $e->getMessage();
                    }
                }
            }

            foreach ($plugin_headers as $header_idx => $plugin_header) {
                $plugin_file = $plugin_header['plugin_file'];

                // Kept under a stamp of these very file names, so every file has its entry; one
                // that hasn't is refused rather than loaded with no header checked.
                if (empty($parsed_headers[$plugin_file])) {
                    $plugin_header['file_error'] = 'header not read';
                    $plugin_headers[$header_idx] = $plugin_header;

                    continue;
                }

                $parsed_header = $parsed_headers[$plugin_file];
                $meta_info = $parsed_header['meta_info'];

                $plugin_header['meta_info'] = $meta_info;
                $plugin_header['file_error'] = $parsed_header['file_error'];
                $plugin_header['header_error'] = $parsed_header['header_error'];

                if (!empty($meta_info['dj_plugin_id'])) {
                    $plugin_header['plugin_id'] = Dj_App_Plugins::formatId($meta_info['dj_plugin_id']);
                }

                $plugin_headers[$header_idx] = $plugin_header;
            }

            $res_obj->status(true);
        } catch (Dj_App_Exception $e) {
            $res_obj->populate($e);
        } finally {
            $res_obj->plugins = $plugin_headers;
            $res_obj->from_cache = $from_cache;
            $res_obj->cache_error = $cache_error;
        }

        return $res_obj;
    }

    /**
     * Checks a plugin header's fields for one that looks like a requires field but isn't one,
     * such as dj_require_lib or dj_requries_php. Nothing reads such a field, so it would let the
     * plugin load as if it required nothing.
     * Dj_App_Plugins::checkRequiresFields($meta_info);
     * @param array $meta_info the header's fields, as extractMetaInfo() gives them
     * @return Dj_App_Result an error naming the field in `field` and the requires field it is
     *                       closest to in `closest_field`; a success when no field is near one
     */
    public static function checkRequiresFields($meta_info = [])
    {
        $res_obj = new Dj_App_Result();

        foreach ($meta_info as $field => $field_value) {
            // A field without djebel's dj_ prefix is ignored, like every such field.
            if ((strpos($field, 'dj_') !== 0) || in_array($field, Dj_App_Plugins::REQUIRES_FIELDS)) {
                continue;
            }

            $closest_field = '';
            $closest_distance = PHP_INT_MAX;

            foreach (Dj_App_Plugins::REQUIRES_FIELDS as $requires_field) {
                $distance = levenshtein($field, $requires_field);

                if ($distance < $closest_distance) {
                    $closest_distance = $distance;
                    $closest_field = $requires_field;
                }
            }

            // Two edits catch a dropped, an added or two swapped letters (dj_requries_php), and a
            // dj_require name farther off is a requires field djebel doesn't know yet.
            if (($closest_distance > 2) && (strpos($field, 'dj_require') !== 0)) {
                continue;
            }

            $res_obj->field = $field;
            $res_obj->closest_field = $closest_field;

            if ($closest_distance <= 2) {
                $res_obj->msg("Unknown field {$field}. Did you mean {$closest_field}?");
            } else {
                $requires_fields_str = implode(', ', Dj_App_Plugins::REQUIRES_FIELDS);
                $res_obj->msg("Unknown field {$field}. The requires fields are {$requires_fields_str}.");
            }

            return $res_obj;
        }

        $res_obj->status(true);

        return $res_obj;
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
            $headers_params = $params;
            $headers_params['dir'] = $dir;
            $headers_res_obj = Dj_App_Plugins::getHeaders($headers_params);

            if ($headers_res_obj->isError()) {
                throw new Dj_App_Exception($headers_res_obj->msg, [ "dir" => $dir, ]);
            }

            // The headers may come from the cache; whether this request loads each plugin is
            // decided here, every time, since it hangs on the request and the site's settings.
            foreach ($headers_res_obj->plugins as $plugin_header) {
                $plugin_id = $plugin_header['dir_plugin_id'];
                $plugin_file = $plugin_header['plugin_file'];
                $plugin_file_rel = $plugin_header['plugin_file_rel'];
                $meta_info = $plugin_header['meta_info'];

                // Checked first, by the folder's id. The list is keyed by options key, an id's
                // dashes as underscores.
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

                // No main file, or one that couldn't be read
                if (!empty($plugin_header['file_error'])) {
                    // @todo log error
                    $skipped_plugins[] = [
                        'plugin_id' => $plugin_id,
                        'plugin_file' => $plugin_file_rel,
                        'reason' => $plugin_header['file_error'],
                    ];

                    continue;
                }

                // missing meta info in a system plugin file is not an error.
                if (empty($ctx['is_system']) && !empty($plugin_header['header_error'])) {
                    // @todo log error
                    $skipped_plugins[] = [
                        'plugin_id' => $plugin_id,
                        'plugin_file' => $plugin_file_rel,
                        'reason' => $plugin_header['header_error'],
                    ];

                    continue;
                }

                if (!empty($meta_info['dj_plugin_id'])) {
                    $plugin_id = $plugin_header['plugin_id'];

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
                if (!empty($meta_info['dj_requires_php']) && version_compare(PHP_VERSION, $meta_info['dj_requires_php'], '<')) {
                    $skipped_plugins[] = [
                        'plugin_id' => $plugin_id,
                        'plugin_file' => $plugin_file_rel,
                        'reason' => "PHP version is too low. Required: {$meta_info['dj_requires_php']}",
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
                if (!empty($meta_info['dj_requires_lib'])) {
                    // The site may have left the loader off, and the plugin can't load its libs without it.
                    require_once __DIR__ . '/lib.php';

                    $lib_opts = [ 'dry_run' => true, ];
                    $skip_reason = '';

                    // Caught per plugin: a bad id in one header must not stop the plugins after it.
                    try {
                        $lib_res_obj = Dj_App_Lib::loadLib($meta_info['dj_requires_lib'], $lib_opts);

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

                $plugin_meta_info = $meta_info;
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
     * A file relative to a dir: the plugins dir, unless `base_dir` names another. A caller with
     * many files passes the dir it worked out once, since working it out runs a filter.
     * Dj_App_Plugins::getRelFile($file);
     * Dj_App_Plugins::getRelFile($file, [ 'base_dir' => $plugins_dir, ]);
     * @param string $file
     * @param array $params base_dir
     * @return string
     */
    public static function getRelFile($file, $params = [])
    {
        $base_dir = empty($params['base_dir']) ? Dj_App_Plugins::getPluginsDir() : $params['base_dir'];
        $rel_file = str_replace($base_dir, '', $file);

        return $rel_file;
    }
}
