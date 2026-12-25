<?php

use PHPUnit\Framework\TestCase;

class Dj_App_Plugins_Test extends TestCase {

    private $backup_debug = false;
    private $backup_error_log_file = false;
    private $backup_options_data = [];

    protected function setUp(): void
    {
        $this->backup_debug = getenv('DJEBEL_APP_DEBUG');
        $this->backup_error_log_file = getenv('DJEBEL_APP_ERROR_LOG_FILE');

        $options_obj = Dj_App_Options::getInstance();
        $this->backup_options_data = $options_obj->load();

        // cfg() memoizes resolved values under the RAW dotted key — drop those so each test
        // resolves fresh through the conventional env keys it sets.
        Dj_App_Config::cfg('app.error_log_file', '', [ 'override' => 1, ]);
    }

    protected function tearDown(): void
    {
        // false means the variable was absent, and null is how set() removes one.
        $debug = $this->backup_debug === false ? null : $this->backup_debug;
        Dj_App_Env::set('DJEBEL_APP_DEBUG', $debug);

        $error_log_file = $this->backup_error_log_file === false ? null : $this->backup_error_log_file;
        Dj_App_Env::set('DJEBEL_APP_ERROR_LOG_FILE', $error_log_file);

        Dj_App_Config::cfg('app.error_log_file', '', [ 'override' => 1, ]);

        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData($this->backup_options_data);

        // Set only by the switched-off test; nothing sets them before it.
        Dj_App_Env::set('DJEBEL_APP_PLUGINS_III_JJJ_LOAD_IF_URL', null);
        Dj_App_Env::set('DJEBEL_APP_PLUGINS_CCC_DDD_LOAD_IF_URL', null);
    }

    /**
     * Pins that the [plugins] settings of a dashed id switch it off, by `active = 0` and by a
     * `load_if_url` this request does not match; that an empty part in the list matches nothing;
     * that the environment form names a dashed id too; and that the settings win over it.
     */
    public function testGetSwitchedOffPluginsReadsDashedIds()
    {
        $options_obj = Dj_App_Options::getInstance();
        $settings_file = DJEBEL_APP_TEST_DATA_DIR . '/plugins/switched_off.ini';
        $settings_data = $options_obj->parseIniFile($settings_file);
        $options_obj->setData($settings_data);

        $env_vars = [
            'DJEBEL_APP_PLUGINS_III_JJJ_LOAD_IF_URL' => '/nowhere',
            'DJEBEL_APP_PLUGINS_CCC_DDD_LOAD_IF_URL' => '/',
        ];

        Dj_App_Env::set($env_vars);

        $switched_off_plugins = Dj_App_Plugins::getSwitchedOffPlugins();

        $this->assertEquals('active = 0', $switched_off_plugins['aaa_bbb'], 'a dashed id is switched off by active = 0');
        $this->assertArrayHasKey('ccc_ddd', $switched_off_plugins, 'a dashed id is left off by its load_if_url, the settings winning over the environment');
        $this->assertArrayHasKey('eee', $switched_off_plugins, 'an empty part in the list matches nothing');
        $this->assertArrayHasKey('iii_jjj', $switched_off_plugins, 'the environment form names a dashed id');
        $this->assertArrayNotHasKey('fff', $switched_off_plugins, 'a list holding the request path loads the plugin');
        $this->assertArrayNotHasKey('ggg_hhh', $switched_off_plugins, 'active = 1 loads the plugin');
    }

    /**
     * Pins that the loader skips a plugin the list names, by its folder id or by the id its
     * header names, reports it with the reason, and loads the rest.
     */
    public function testLoadPluginsSkipsSwitchedOffPlugins()
    {
        $switched_off_plugins = [
            'aaa_bbb' => 'active = 0',
            'kkk_lll' => 'load_if_url does not match this request',
        ];

        $load_params = [
            'dir' => DJEBEL_APP_TEST_DATA_DIR . '/plugins/switched_off',
            'switched_off_plugins' => $switched_off_plugins,
        ];

        $load_res_obj = Dj_App_Plugins::loadPlugins($load_params);
        $skipped_reasons = [];

        foreach ($load_res_obj->skipped_plugins as $skipped_plugin) {
            $skipped_reasons[$skipped_plugin['plugin_id']] = $skipped_plugin['reason'];
        }

        $this->assertEquals('active = 0', $skipped_reasons['aaa-bbb'], 'the folder id was skipped with its reason');
        $this->assertEquals('load_if_url does not match this request', $skipped_reasons['kkk-lll'], 'the header id was skipped with its reason');
        $this->assertFalse(class_exists('Dj_App_Test_Switched_Off_Dashed', false), 'a plugin left off is never included');
        $this->assertTrue(class_exists('Dj_App_Test_Switched_On', false), 'the plugin nothing left off loaded');
    }

    /**
     * Pins that a visitor learns nothing about logging from the crash box: the same sentence
     * whether or not the entry was written, the ref to quote, and never the raw message.
     */
    public function testLoadPluginsCrashBoxKeepsLoggingOffThePublicPage()
    {
        $unwritable_log_dir = $this->createUnwritableLogTarget();

        Dj_App_Env::set('DJEBEL_APP_DEBUG', 0);

        $crash_params = [
            'crash_msg' => 'secret crash detail',
            'log_file' => $unwritable_log_dir,
        ];

        $crash_res = $this->loadCrashingPlugin($crash_params);
        $crash_box = $crash_res['crash_box'];
        $req_id = Dj_App_Util::reqId();

        $this->assertStringContainsString('crashed: error', $crash_box, 'the public box names no detail');
        $this->assertStringContainsString("(ref: $req_id)", $crash_box, 'the visitor gets a ref to quote');
        $this->assertStringNotContainsString('Not written', $crash_box, 'the public box never says whether logging worked');
        $this->assertStringNotContainsString('secret crash detail', $crash_box, 'the raw message stays off the public box');

        $rmdir_res = Dj_App_File_Util::rmdir($unwritable_log_dir);
        $this->assertFalse($rmdir_res->isError(), 'the unwritable log fixture was removed');
    }

    /**
     * Pins that debug mode says when the entry missed the app error log, so a developer is not
     * left hunting for a line that was never written.
     */
    public function testLoadPluginsCrashBoxTellsDevelopersTheEntryWasNotWritten()
    {
        $unwritable_log_dir = $this->createUnwritableLogTarget();

        Dj_App_Env::set('DJEBEL_APP_DEBUG', 1);

        $crash_params = [
            'crash_msg' => 'dev crash detail',
            'log_file' => $unwritable_log_dir,
        ];

        $crash_res = $this->loadCrashingPlugin($crash_params);
        $crash_box = $crash_res['crash_box'];

        $this->assertStringContainsString('dev crash detail', $crash_box, 'debug mode shows the raw message');
        $this->assertStringContainsString('Not written to the app error log.', $crash_box, 'debug mode says the entry was not written');

        $rmdir_res = Dj_App_File_Util::rmdir($unwritable_log_dir);
        $this->assertFalse($rmdir_res->isError(), 'the unwritable log fixture was removed');
    }

    /**
     * Pins that the note depends on the write — without this case an always-on note would
     * pass the test above.
     */
    public function testLoadPluginsCrashBoxStaysQuietWhenTheEntryWasWritten()
    {
        $log_file = Dj_App_File_Util::generateTempFile();

        Dj_App_Env::set('DJEBEL_APP_DEBUG', 1);

        $crash_params = [
            'crash_msg' => 'logged crash detail',
            'log_file' => $log_file,
        ];

        $crash_res = $this->loadCrashingPlugin($crash_params);
        $crash_box = $crash_res['crash_box'];

        $this->assertStringNotContainsString('Not written', $crash_box, 'a written entry gets no note');

        $read_res = Dj_App_File_Util::read($log_file);
        $this->assertStringContainsString('logged crash detail', $read_res->output, 'the crash reached the app error log');

        $delete_res = Dj_App_File_Util::delete($log_file);
        $this->assertFalse($delete_res->isError(), 'the log fixture was removed');
    }

    /**
     * Pins that the crash box escapes a crash message exactly once: markup in it shows as text,
     * and an & is never shown as &amp; by a second pass.
     */
    public function testLoadPluginsCrashBoxEscapesTheMessageOnce()
    {
        $log_file = Dj_App_File_Util::generateTempFile();

        Dj_App_Env::set('DJEBEL_APP_DEBUG', 1);

        $crash_params = [
            'crash_msg' => '<b>bold</b> & "quoted"',
            'log_file' => $log_file,
        ];

        $crash_res = $this->loadCrashingPlugin($crash_params);
        $crash_box = $crash_res['crash_box'];

        $this->assertStringContainsString('crashed: &lt;b&gt;bold&lt;/b&gt; &amp; &quot;quoted&quot;', $crash_box, 'the message shows as text');
        $this->assertStringNotContainsString('&amp;lt;', $crash_box, 'the message was not escaped twice');
        $this->assertStringNotContainsString('<b>', $crash_box, 'no markup from the message reaches the page');

        $delete_res = Dj_App_File_Util::delete($log_file);
        $this->assertFalse($delete_res->isError(), 'the log fixture was removed');
    }

    /**
     * Pins that a crash reaches the Result as well — the box tells the visitor, this tells
     * whatever called the loader, including whether the entry reached the app error log.
     */
    public function testCrashedPluginIsReportedOnTheResult()
    {
        $log_file = Dj_App_File_Util::generateTempFile();

        Dj_App_Env::set('DJEBEL_APP_DEBUG', 0);

        $crash_params = [
            'crash_msg' => 'result crash detail',
            'log_file' => $log_file,
        ];

        $crash_res = $this->loadCrashingPlugin($crash_params);
        $crashed_plugins = $crash_res['load_res_obj']->crashed_plugins;

        $this->assertCount(1, $crashed_plugins, 'the crash was reported');
        $this->assertEquals('crash-fixture', $crashed_plugins[0]['plugin_id'], 'the entry names the plugin');
        $this->assertEquals('result crash detail', $crashed_plugins[0]['reason'], 'the entry carries the reason');
        $this->assertTrue($crashed_plugins[0]['logged'], 'the entry says the crash reached the app error log');

        $delete_res = Dj_App_File_Util::delete($log_file);
        $this->assertFalse($delete_res->isError(), 'the log fixture was removed');
    }

    /**
     * Pins that a caller with no page gets no box, while the crash still reaches the Result.
     */
    public function testLoadPluginsInHeadlessPrintsNoCrashBox()
    {
        $log_file = Dj_App_File_Util::generateTempFile();

        Dj_App_Env::set('DJEBEL_APP_DEBUG', 0);

        $crash_params = [
            'crash_msg' => 'headless crash detail',
            'log_file' => $log_file,
            'is_headless' => true,
        ];

        $crash_res = $this->loadCrashingPlugin($crash_params);

        $this->assertEmpty($crash_res['crash_box'], 'headless printed no box');
        $this->assertCount(1, $crash_res['load_res_obj']->crashed_plugins, 'the crash still reached the Result');

        $delete_res = Dj_App_File_Util::delete($log_file);
        $this->assertFalse($delete_res->isError(), 'the log fixture was removed');
    }

    /**
     * Pins that a plugin the run refused is reported as an entry naming it and the reason, so a
     * caller can answer "what did not load, and why" without parsing strings.
     */
    public function testSkippedPluginIsReportedWithItsReason()
    {
        $plugins_dir_opts = [
            'prefix' => 'dj_skip_plugins',
            'ext' => '',
        ];

        $plugins_dir = Dj_App_File_Util::generateTempFile($plugins_dir_opts);

        // A plugin dir with no plugin.php in it — nothing to load.
        $marker_file = $plugins_dir . '/no-main-file/readme.md';

        $write_res = Dj_App_File_Util::write($marker_file, "no plugin.php here\n");
        $this->assertTrue($write_res->isSuccess(), 'Failed to write the plugin dir fixture');

        $load_params = [
            'dir' => $plugins_dir,
        ];

        $load_res_obj = Dj_App_Plugins::loadPlugins($load_params);
        $skipped_plugins = $load_res_obj->skipped_plugins;

        $this->assertCount(1, $skipped_plugins, 'the one unusable dir was reported');
        $this->assertEquals('no-main-file', $skipped_plugins[0]['plugin_id'], 'the entry names the plugin');
        $this->assertEquals('main plugin file not found', $skipped_plugins[0]['reason'], 'the entry carries the reason');
        $this->assertEmpty($load_res_obj->plugins, 'nothing loaded');

        $rmdir_res = Dj_App_File_Util::rmdir($plugins_dir);
        $this->assertFalse($rmdir_res->isError(), 'the plugins fixture was removed');
    }

    /**
     * Pins that a plugin whose lib is missing is reported with the lib's name, and one whose
     * dj_requires_lib holds a bad id with that reason, since the entry is what tells a site owner
     * what to add.
     */
    public function testMissingLibIsReportedWithItsName()
    {
        $plugins_dir_opts = [
            'prefix' => 'dj_lib_plugins',
            'ext' => '',
        ];

        $plugins_dir = Dj_App_File_Util::generateTempFile($plugins_dir_opts);

        $requires_lib_lines = [
            'bad-lib-id' => '../some-lib',
            'missing-lib' => 'djebel-absent-lib, djebel-absent-lib-two',
        ];

        foreach ($requires_lib_lines as $plugin_id => $requires_lib) {
            $plugin_file = $plugins_dir . '/' . $plugin_id . '/plugin.php';
            $plugin_src = "<?php\n/*\ndj_plugin_name: {$plugin_id}\ndj_requires_lib: {$requires_lib}\n*/\n";

            $write_res = Dj_App_File_Util::write($plugin_file, $plugin_src);
            $this->assertTrue($write_res->isSuccess(), 'Failed to write the plugin fixture');
        }

        $load_params = [
            'dir' => $plugins_dir,
        ];

        $load_res_obj = Dj_App_Plugins::loadPlugins($load_params);
        $skipped_reasons = [];

        foreach ($load_res_obj->skipped_plugins as $skipped_plugin) {
            $skipped_reasons[$skipped_plugin['plugin_id']] = $skipped_plugin['reason'];
        }

        $this->assertTrue($load_res_obj->isSuccess(), 'the loader ran to its end');
        $this->assertEmpty($load_res_obj->plugins, 'neither plugin loaded');
        $this->assertEquals('dj_requires_lib is not valid: Invalid lib id', $skipped_reasons['bad-lib-id'], 'the bad id is the reason');
        $this->assertEquals('Required lib is missing: djebel-absent-lib, djebel-absent-lib-two', $skipped_reasons['missing-lib'], 'both missing libs are named');

        $rmdir_res = Dj_App_File_Util::rmdir($plugins_dir);
        $this->assertFalse($rmdir_res->isError(), 'the plugins fixture was removed');
    }

    /**
     * Pins that the flags a caller passes survive into the per-plugin checks. A system plugin
     * carries no meta header, so it loads only while 'is_system' is still there to be read.
     */
    public function testSystemPluginWithoutMetaHeaderLoads()
    {
        $plugins_dir_opts = [
            'prefix' => 'dj_sys_plugins',
            'ext' => '',
        ];

        $plugins_dir = Dj_App_File_Util::generateTempFile($plugins_dir_opts);
        $plugin_file = $plugins_dir . '/no-meta/plugin.php';

        $write_res = Dj_App_File_Util::write($plugin_file, "<?php\n");
        $this->assertTrue($write_res->isSuccess(), 'Failed to write the system plugin fixture');

        $load_params = [
            'dir' => $plugins_dir,
            'is_system' => true,
        ];

        $load_res = Dj_App_Plugins::loadPlugins($load_params);

        $this->assertTrue($load_res->isSuccess(), 'the loader ran');
        $this->assertArrayHasKey($plugin_file, $load_res->plugins, 'a system plugin without a meta header still loads');

        $rmdir_res = Dj_App_File_Util::rmdir($plugins_dir);
        $this->assertFalse($rmdir_res->isError(), 'the plugins fixture was removed');
    }

    /**
     * Pins that the headers come back without any plugin's code running, since a tool lists a
     * site's plugins this way, with the id the header names, and with a reason for a folder that
     * has no main file or a main file with no header.
     */
    public function testGetHeadersReadsHeadersWithoutRunningPlugins()
    {
        $plugins_dir = $this->createPluginsDir('dj_header_plugins');

        $plugin_src = "<?php\n/*\ndj_plugin_name: Header Only\ndj_version: 2.5.0\ndj_plugin_id: header-named-id\n*/\n\nclass Dj_App_Test_Header_Only_Ran {}\n";
        $this->writePluginFixture($plugins_dir . '/header-only/plugin.php', $plugin_src);
        $this->writePluginFixture($plugins_dir . '/no-header/plugin.php', "<?php\n");
        $this->writePluginFixture($plugins_dir . '/no-main-file/readme.md', "no main file here\n");

        $headers_params = [ 'dir' => $plugins_dir, ];
        $headers_res_obj = Dj_App_Plugins::getHeaders($headers_params);
        $plugin_headers = [];

        foreach ($headers_res_obj->plugins as $plugin_header) {
            $plugin_headers[$plugin_header['dir_plugin_id']] = $plugin_header;
        }

        $this->assertTrue($headers_res_obj->isSuccess(), 'the headers were listed');
        $this->assertCount(3, $plugin_headers, 'one entry per plugin folder');
        $this->assertFalse(class_exists('Dj_App_Test_Header_Only_Ran', false), 'no plugin code ran');
        $this->assertEquals('header-named-id', $plugin_headers['header-only']['plugin_id'], 'the id the header names');
        $this->assertEquals('2.5.0', $plugin_headers['header-only']['meta_info']['dj_version'], 'the header was read');
        $this->assertEmpty($plugin_headers['header-only']['file_error'], 'a readable plugin has no file error');
        $this->assertNotEmpty($plugin_headers['no-header']['header_error'], 'a main file with no header says so');
        $this->assertEquals('main plugin file not found', $plugin_headers['no-main-file']['file_error'], 'a folder with no main file says so');

        $rmdir_res = Dj_App_File_Util::rmdir($plugins_dir);
        $this->assertFalse($rmdir_res->isError(), 'the plugins fixture was removed');
    }

    /**
     * Pins that the cache answers a second call, and that an edited, added or removed plugin is
     * read again on the very next call, which is what keeps a cached header from going stale.
     */
    public function testGetHeadersAnswersFromTheCacheUntilAPluginChanges()
    {
        $plugins_dir = $this->createPluginsDir('dj_cached_plugins');
        $first_file = $plugins_dir . '/cached-a/plugin.php';
        $this->writePluginFixture($first_file, "<?php\n/*\ndj_plugin_name: Cached A\ndj_version: 1.0.0\n*/\n");

        $headers_params = [ 'dir' => $plugins_dir, ];
        $cold_res_obj = Dj_App_Plugins::getHeaders($headers_params);
        $warm_res_obj = Dj_App_Plugins::getHeaders($headers_params);

        $this->assertFalse($cold_res_obj->from_cache, 'the first call reads the files');
        $this->assertEmpty($cold_res_obj->cache_error, 'the headers were kept in the cache');
        $this->assertTrue($warm_res_obj->from_cache, 'the second call is answered from the cache');
        $this->assertEquals($cold_res_obj->plugins, $warm_res_obj->plugins, 'the cache gives the same entries');

        $this->writePluginFixture($first_file, "<?php\n/*\ndj_plugin_name: Cached A\ndj_version: 2.0.10\n*/\n");
        $edited_res_obj = Dj_App_Plugins::getHeaders($headers_params);

        $this->assertFalse($edited_res_obj->from_cache, 'an edited plugin is read again');
        $this->assertEquals('2.0.10', $edited_res_obj->plugins[0]['meta_info']['dj_version'], 'the edit shows');

        $second_file = $plugins_dir . '/cached-b/plugin.php';
        $this->writePluginFixture($second_file, "<?php\n/*\ndj_plugin_name: Cached B\n*/\n");
        $added_res_obj = Dj_App_Plugins::getHeaders($headers_params);

        $this->assertFalse($added_res_obj->from_cache, 'an added plugin is read');
        $this->assertCount(2, $added_res_obj->plugins, 'the added plugin is listed');

        $second_dir = dirname($second_file);
        $rmdir_res = Dj_App_File_Util::rmdir($second_dir);
        $this->assertFalse($rmdir_res->isError(), 'the second plugin fixture was removed');

        $removed_res_obj = Dj_App_Plugins::getHeaders($headers_params);

        $this->assertFalse($removed_res_obj->from_cache, 'a removed plugin is noticed');
        $this->assertCount(1, $removed_res_obj->plugins, 'the removed plugin is gone');

        $rmdir_res = Dj_App_File_Util::rmdir($plugins_dir);
        $this->assertFalse($rmdir_res->isError(), 'the plugins fixture was removed');
    }

    /**
     * Pins that a main file that can't be read is reported and never kept, so the plugin is read
     * again once it can be, instead of staying skipped until the cache entry expires.
     */
    public function testGetHeadersKeepsNoFailedRead()
    {
        $plugins_dir = $this->createPluginsDir('dj_unreadable_plugins');
        $plugin_file = $plugins_dir . '/locked-out/plugin.php';
        $this->writePluginFixture($plugin_file, "<?php\n/*\ndj_plugin_name: Locked Out\n*/\n");

        $chmod_res = chmod($plugin_file, 0000);
        $this->assertTrue($chmod_res, 'Failed to make the plugin fixture unreadable');

        if (is_readable($plugin_file)) {
            $restore_res = chmod($plugin_file, 0644);
            $this->assertTrue($restore_res, 'Failed to make the plugin fixture readable again');
            $this->markTestSkipped('This user can read a file with no permissions, root for example');
        }

        $headers_params = [ 'dir' => $plugins_dir, ];
        $failed_res_obj = Dj_App_Plugins::getHeaders($headers_params);
        $again_res_obj = Dj_App_Plugins::getHeaders($headers_params);

        $chmod_res = chmod($plugin_file, 0644);
        $this->assertTrue($chmod_res, 'Failed to make the plugin fixture readable again');

        $readable_res_obj = Dj_App_Plugins::getHeaders($headers_params);

        $this->assertNotEmpty($failed_res_obj->plugins[0]['file_error'], 'the failed read is reported');
        $this->assertFalse($again_res_obj->from_cache, 'the failed read was not kept');
        $this->assertEmpty($readable_res_obj->plugins[0]['file_error'], 'the file is read once it can be');
        $this->assertEquals('Locked Out', $readable_res_obj->plugins[0]['meta_info']['dj_plugin_name'], 'its header shows');

        $rmdir_res = Dj_App_File_Util::rmdir($plugins_dir);
        $this->assertFalse($rmdir_res->isError(), 'the plugins fixture was removed');
    }

    /**
     * Pins that every rule the loader applies decides the same with the headers from the cache as
     * with headers it read: the switch by folder id and by the header's id, the PHP version, a
     * missing lib, a missing header or main file, the load order, and a list value in a header.
     */
    public function testLoadPluginsDecidesTheSameWithCachedHeaders()
    {
        $plugins_dir = $this->createPluginsDir('dj_rule_plugins');

        $plugin_sources = [
            'aaa-off' => "<?php\n/*\ndj_plugin_name: Off By Folder\n*/\n",
            'bbb-header-id' => "<?php\n/*\ndj_plugin_name: Off By Header Id\ndj_plugin_id: renamed-id\n*/\n",
            'ccc-newer-php' => "<?php\n/*\ndj_plugin_name: Newer PHP\ndj_requires_php: 99.0\n*/\n",
            'ddd-missing-lib' => "<?php\n/*\ndj_plugin_name: Missing Lib\ndj_requires_lib: djebel-absent-lib\n*/\n",
            'eee-no-header' => "<?php\n",
            'ggg-late' => "<?php\n/*\ndj_plugin_name: Late\ndj_load_priority: 90\ndj_tags: [one, two]\n*/\n",
            'hhh-early' => "<?php\n/*\ndj_plugin_name: Early\ndj_load_priority: 5\n*/\n",
        ];

        foreach ($plugin_sources as $plugin_folder => $plugin_src) {
            $this->writePluginFixture($plugins_dir . '/' . $plugin_folder . '/plugin.php', $plugin_src);
        }

        $this->writePluginFixture($plugins_dir . '/fff-no-main-file/readme.md', "no main file here\n");

        $switched_off_plugins = [
            'aaa_off' => 'active = 0',
            'renamed_id' => 'load_if_url does not match this request',
        ];

        $load_params = [
            'dir' => $plugins_dir,
            'switched_off_plugins' => $switched_off_plugins,
        ];

        $cold_res_obj = Dj_App_Plugins::loadPlugins($load_params);
        $warm_headers_res_obj = Dj_App_Plugins::getHeaders($load_params);
        $warm_res_obj = Dj_App_Plugins::loadPlugins($load_params);

        $skipped_reasons = [];

        foreach ($warm_res_obj->skipped_plugins as $skipped_plugin) {
            $skipped_reasons[$skipped_plugin['plugin_id']] = $skipped_plugin['reason'];
        }

        $expected_reasons = [
            'aaa-off' => 'active = 0',
            'renamed-id' => 'load_if_url does not match this request',
            'ccc-newer-php' => 'PHP version is too low. Required: 99.0',
            'ddd-missing-lib' => 'Required lib is missing: djebel-absent-lib',
            'eee-no-header' => 'Missing field separator : in meta data',
            'fff-no-main-file' => 'main plugin file not found',
        ];

        $loaded_files = array_keys($warm_res_obj->plugins);
        $early_file = $plugins_dir . '/hhh-early/plugin.php';
        $late_file = $plugins_dir . '/ggg-late/plugin.php';

        $this->assertTrue($warm_headers_res_obj->from_cache, 'the second run has the headers from the cache');
        $this->assertEquals($cold_res_obj->skipped_plugins, $warm_res_obj->skipped_plugins, 'the same plugins are skipped, for the same reasons');
        $this->assertSame($cold_res_obj->plugins, $warm_res_obj->plugins, 'the same plugins load, in the same order, with the same headers');
        $this->assertEquals($expected_reasons, $skipped_reasons, 'each rule skipped its plugin with its reason');
        $this->assertSame([ $early_file, $late_file, ], $loaded_files, 'the load order follows dj_load_priority');
        $this->assertSame([ 'one', 'two', ], $warm_res_obj->plugins[$late_file]['dj_tags'], 'a list value comes back from the cache as a list');

        $rmdir_res = Dj_App_File_Util::rmdir($plugins_dir);
        $this->assertFalse($rmdir_res->isError(), 'the plugins fixture was removed');
    }

    /**
     * Pins that a file is made relative to the plugins dir when no dir is given and to the one
     * given otherwise, and that getHeaders(), which works the dir out once for all its
     * plugins, reports each file the way the one-file call does.
     */
    public function testGetRelFileStripsTheDirItIsGiven()
    {
        $plugins_dir = Dj_App_Plugins::getPluginsDir();
        $default_rel = Dj_App_Plugins::getRelFile($plugins_dir . '/some-plugin/plugin.php');

        $this->assertEquals('/some-plugin/plugin.php', $default_rel, 'the plugins dir comes off when no dir is given');

        $rel_params = [ 'base_dir' => '/srv/site/extra', ];
        $given_rel = Dj_App_Plugins::getRelFile('/srv/site/extra/other-plugin/plugin.php', $rel_params);

        $this->assertEquals('/other-plugin/plugin.php', $given_rel, 'the given dir comes off');

        $scan_dir = $this->createPluginsDir('dj_rel_plugins');
        $plugin_file = $scan_dir . '/rel-plugin/plugin.php';
        $this->writePluginFixture($plugin_file, "<?php\n/*\ndj_plugin_name: Rel Plugin\n*/\n");

        $headers_params = [ 'dir' => $scan_dir, ];
        $headers_res_obj = Dj_App_Plugins::getHeaders($headers_params);
        $one_file_rel = Dj_App_Plugins::getRelFile($plugin_file);

        $this->assertEquals($one_file_rel, $headers_res_obj->plugins[0]['plugin_file_rel'], 'the listing reports the file as the one-file call does');

        $rmdir_res = Dj_App_File_Util::rmdir($scan_dir);
        $this->assertFalse($rmdir_res->isError(), 'the plugins fixture was removed');
    }

    /**
     * Pins which fields count as a misspelled requires field: one or two letters off a requires
     * name, or another dj_require name; and that every field djebel reads, and a field without the
     * dj_ prefix, pass, so no plugin spelled right is refused.
     */
    public function testCheckRequiresFieldsFindsAFieldThatLooksLikeOne()
    {
        $known_fields = [
            'type' => 'plugin',
            'dj_plugin_name' => 'Known Fields',
            'dj_description' => 'Every field djebel reads',
            'dj_version' => '1.0.0',
            'dj_license' => 'GPL-2.0-or-later',
            'dj_load_priority' => '10',
            'dj_plugin_id' => 'known-fields',
            'dj_requires_lib' => 'lib-one',
            'dj_requires_php' => '7.4',
            'dj_requires_plugin' => 'plugin-one',
            'require_lib' => "not djebel's",
        ];

        $known_res_obj = Dj_App_Plugins::checkRequiresFields($known_fields);

        $this->assertTrue($known_res_obj->isSuccess(), 'the fields djebel reads, and one without dj_, pass');

        $misspelled_cases = [
            'dj_require_lib' => 'Unknown field dj_require_lib. Did you mean dj_requires_lib?',
            'dj_requries_php' => 'Unknown field dj_requries_php. Did you mean dj_requires_php?',
            'dj_requires_plugins' => 'Unknown field dj_requires_plugins. Did you mean dj_requires_plugin?',
            'dj_requires_djebel' => 'Unknown field dj_requires_djebel. The requires fields are dj_requires_lib, dj_requires_php, dj_requires_plugin.',
        ];

        foreach ($misspelled_cases as $misspelled_field => $expected_msg) {
            $header_fields = $known_fields;
            $header_fields[$misspelled_field] = 'some-value';

            $fields_res_obj = Dj_App_Plugins::checkRequiresFields($header_fields);

            $this->assertTrue($fields_res_obj->isError(), "$misspelled_field is refused");
            $this->assertEquals($misspelled_field, $fields_res_obj->field, "the error names $misspelled_field");
            $this->assertEquals($expected_msg, $fields_res_obj->msg, "the reason for $misspelled_field");
        }
    }

    /**
     * Pins that a plugin whose header misspells a requires field is refused with the reason in
     * the header list and by the loader, that the reason is logged when the header is read, and
     * that a plugin spelled right beside it still loads. A fresh dir keeps the header from being
     * answered by the cache.
     */
    public function testGetHeadersRefusesAMisspelledRequiresField()
    {
        $plugins_dir = $this->createPluginsDir('dj_requires_plugins');
        $misspelled_src = "<?php\n/*\ndj_plugin_name: Misspelled\ndj_require_lib: djebel-absent-lib\n*/\n";
        $this->writePluginFixture($plugins_dir . '/aaa-misspelled/plugin.php', $misspelled_src);

        $spelled_file = $plugins_dir . '/bbb-spelled-right/plugin.php';
        $spelled_src = "<?php\n/*\ndj_plugin_name: Spelled Right\ndj_requires_plugin: djebel-markdown\n*/\n";
        $this->writePluginFixture($spelled_file, $spelled_src);

        $headers_params = [ 'dir' => $plugins_dir, ];
        $expected_reason = 'Unknown field dj_require_lib. Did you mean dj_requires_lib?';
        $log_file = '';

        // Only the window where the log destination is redirected, so an assertion that fails
        // cannot leak the redirect into whatever test runs next.
        try {
            $backup_log_file = Dj_App_Log::file();
            $log_file = Dj_App_File_Util::generateTempFile();
            $set_log_file = Dj_App_Log::file($log_file);
            $headers_res_obj = Dj_App_Plugins::getHeaders($headers_params);
            $read_res = Dj_App_File_Util::read($log_file);
        } finally {
            $restored_log_file = Dj_App_Log::file($backup_log_file);
            $delete_res = Dj_App_File_Util::delete($log_file);
        }

        $this->assertSame($log_file, $set_log_file, 'the log wrote to the fixture, not the real log');
        $this->assertSame($backup_log_file, $restored_log_file, 'the log destination was restored');
        $this->assertFalse($delete_res->isError(), 'the log fixture was removed');

        $this->assertTrue($read_res->isSuccess(), 'the log fixture was read');
        $this->assertStringContainsString($expected_reason, $read_res->output, 'the refusal was logged');

        $plugin_headers = [];

        foreach ($headers_res_obj->plugins as $plugin_header) {
            $plugin_headers[$plugin_header['dir_plugin_id']] = $plugin_header;
        }

        $this->assertEquals($expected_reason, $plugin_headers['aaa-misspelled']['header_error'], 'the misspelled field refuses its plugin');
        $this->assertEmpty($plugin_headers['bbb-spelled-right']['header_error'], 'a field spelled right passes');

        $load_res_obj = Dj_App_Plugins::loadPlugins($headers_params);
        $skipped_reasons = [];

        foreach ($load_res_obj->skipped_plugins as $skipped_plugin) {
            $skipped_reasons[$skipped_plugin['plugin_id']] = $skipped_plugin['reason'];
        }

        $this->assertEquals($expected_reason, $skipped_reasons['aaa-misspelled'], 'the loader skips it with the reason');

        $loaded_files = array_keys($load_res_obj->plugins);

        $this->assertSame([ $spelled_file, ], $loaded_files, 'the plugin spelled right loads');

        $rmdir_res = Dj_App_File_Util::rmdir($plugins_dir);
        $this->assertFalse($rmdir_res->isError(), 'the plugins fixture was removed');
    }

    /**
     * A fresh plugins dir, empty.
     * @param string $prefix
     * @return string
     */
    private function createPluginsDir($prefix)
    {
        $plugins_dir_opts = [
            'prefix' => $prefix,
            'ext' => '',
        ];

        $plugins_dir = Dj_App_File_Util::generateTempFile($plugins_dir_opts);

        return $plugins_dir;
    }

    /**
     * Writes one fixture file of a plugins dir, its folders included.
     * @param string $file
     * @param string $src
     * @return void
     */
    private function writePluginFixture($file, $src)
    {
        $write_res = Dj_App_File_Util::write($file, $src);
        $this->assertTrue($write_res->isSuccess(), 'Failed to write the plugin fixture ' . $file);
    }

    /**
     * An existing DIRECTORY to point the app error log at, so the write must fail.
     * @return string
     */
    private function createUnwritableLogTarget()
    {
        $log_dir_opts = [
            'prefix' => 'dj_plugins_bad_log',
            'ext' => '',
        ];

        $log_dir = Dj_App_File_Util::generateTempFile($log_dir_opts);

        $mkdir_res = Dj_App_File_Util::mkdir($log_dir);
        $this->assertFalse($mkdir_res->isError(), 'Failed to create the unwritable log fixture');

        return $log_dir;
    }

    /**
     * Loads a plugins dir holding one plugin that throws.
     * @param array $params crash_msg, log_file (where the app error log is pointed), is_headless
     * @return array crash_box (what the box printed), load_res_obj (the loader's Result)
     */
    private function loadCrashingPlugin($params)
    {
        $plugins_dir_opts = [
            'prefix' => 'dj_plugins',
            'ext' => '',
        ];

        $plugins_dir = Dj_App_File_Util::generateTempFile($plugins_dir_opts);
        $fallback_file = Dj_App_File_Util::generateTempFile();

        // Written fresh for every test: a file that was already included does not run again, so
        // a shared fixture would crash only in whichever test happened to run first.
        $crash_msg_src = var_export($params['crash_msg'], true);
        $plugin_src = "<?php\n/*\ndj_plugin_name: Crash Fixture\n*/\n\nthrow new Exception($crash_msg_src);\n";
        $plugin_file = $plugins_dir . '/crash-fixture/plugin.php';

        $write_res = Dj_App_File_Util::write($plugin_file, $plugin_src);
        $this->assertTrue($write_res->isSuccess(), 'Failed to write the crashing plugin fixture');

        Dj_App_Env::set('DJEBEL_APP_ERROR_LOG_FILE', $params['log_file']);

        $is_headless = !empty($params['is_headless']);

        $load_params = [
            'dir' => $plugins_dir,
            'is_headless' => $is_headless,
        ];

        try {
            $prior_error_log = ini_get('error_log');
            $prior_error_reporting = error_reporting();

            // Both PHP's own log and the failing write's warnings are captured here, so neither
            // lands in the run's output.
            ini_set('error_log', $fallback_file);
            error_reporting(0);

            ob_start();
            $load_res_obj = Dj_App_Plugins::loadPlugins($load_params);
        } finally {
            $crash_box = ob_get_clean();
            error_reporting($prior_error_reporting);
            ini_set('error_log', $prior_error_log);
        }

        $this->assertTrue($load_res_obj->isSuccess(), 'the loader carried on past the crash');

        if (!$is_headless) {
            $this->assertStringContainsString('Plugin [crash-fixture] crashed:', $crash_box, 'the crash box was printed');
        }

        $rmdir_res = Dj_App_File_Util::rmdir($plugins_dir);
        $this->assertFalse($rmdir_res->isError(), 'the plugins fixture was removed');

        $delete_res = Dj_App_File_Util::delete($fallback_file);
        $this->assertFalse($delete_res->isError(), 'the fallback log fixture was removed');

        $crash_result = [
            'crash_box' => $crash_box,
            'load_res_obj' => $load_res_obj,
        ];

        return $crash_result;
    }
}
