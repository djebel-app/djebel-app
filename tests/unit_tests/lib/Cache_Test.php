<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests for the Dj_App_Cache class — per-source-file home for all its method tests.
 */
class Dj_App_Cache_Test extends TestCase
{
    private $backup_cache_method = false;

    protected function setUp(): void
    {
        $this->backup_cache_method = getenv('DJEBEL_APP_CORE_CACHE_METHOD');
        $this->setCacheMethod(null);
    }

    protected function tearDown(): void
    {
        // false means the variable was absent, and null is how set() removes one.
        $cache_method = $this->backup_cache_method === false ? null : $this->backup_cache_method;
        $this->setCacheMethod($cache_method);
    }

    /**
     * Sets the method the way a site's .env does. cfg() remembers what it resolved under the dotted
     * key and reads that first, so the remembered value is cleared through cfg's own override.
     *
     * @param string|null $cache_method null removes the variable
     */
    public function setCacheMethod($cache_method)
    {
        Dj_App_Env::set('DJEBEL_APP_CORE_CACHE_METHOD', $cache_method);

        $cfg_attribs = [ 'override' => 1, ];
        Dj_App_Config::cfg('app.core.cache_method', '', $cfg_attribs);
    }

    /**
     * The listener the filter test registers.
     *
     * @return string
     */
    public function filterCacheMethodToJson()
    {
        return Dj_App_Cache::METHOD_JSON;
    }

    /**
     * The listener the params test registers: JSON for one plugin's entries, nothing for the rest.
     *
     * @param string $cache_method
     * @param array $ctx
     * @return string
     */
    public function filterCacheMethodForOnePlugin($cache_method, $ctx = [])
    {
        if (empty($ctx['params']['plugin']) || ($ctx['params']['plugin'] != 'plugin_on_json')) {
            return $cache_method;
        }

        return Dj_App_Cache::METHOD_JSON;
    }

    /**
     * Nothing configured means PHP serialize, so a site that never heard of the setting keeps the
     * cache files it has.
     */
    public function testGetCacheMethodDefaultsToPhpSerialize()
    {
        $cache_method = Dj_App_Cache::getCacheMethod();

        $this->assertSame(Dj_App_Cache::METHOD_PHP_SERIALIZE, $cache_method);
    }

    /**
     * The env var picks the method, forgiven the case, spaces and punctuation a hand-edited .env
     * tends to carry. A spelling it can't forgive throws instead of falling back to the default,
     * so php_serialize from a dashed spelling means the spelling was read.
     */
    public function testGetCacheMethodReadsTheEnvVar()
    {
        $spellings = [
            '  JSON ' => Dj_App_Cache::METHOD_JSON,
            'PHP-Serialize' => Dj_App_Cache::METHOD_PHP_SERIALIZE,
        ];

        foreach ($spellings as $spelling => $expected_method) {
            $this->setCacheMethod($spelling);

            $cache_method = Dj_App_Cache::getCacheMethod();

            $this->assertSame($expected_method, $cache_method, "the env var spelled '{$spelling}'");
        }
    }

    /**
     * The site's [app] cache_method picks the method when no env var sets one. The options go back
     * as they were, so no later test reads the site's json.
     */
    public function testGetCacheMethodReadsTheSiteSetting()
    {
        $options_obj = Dj_App_Options::getInstance();

        try {
            $options_data = $options_obj->toArray();
            $site_options_data = $options_data;
            $site_options_data['app']['cache_method'] = Dj_App_Cache::METHOD_JSON;
            $options_obj->setData($site_options_data);

            $cache_method = Dj_App_Cache::getCacheMethod();
        } finally {
            $options_obj->setData($options_data);
        }

        $this->assertSame(Dj_App_Cache::METHOD_JSON, $cache_method);
    }

    /**
     * The env var wins over the site's [app] cache_method, so a server can override what a site's
     * repo ships.
     */
    public function testGetCacheMethodPrefersTheEnvVarOverTheSiteSetting()
    {
        $this->setCacheMethod(Dj_App_Cache::METHOD_PHP_SERIALIZE);
        $options_obj = Dj_App_Options::getInstance();

        try {
            $options_data = $options_obj->toArray();
            $site_options_data = $options_data;
            $site_options_data['app']['cache_method'] = Dj_App_Cache::METHOD_JSON;
            $options_obj->setData($site_options_data);

            $cache_method = Dj_App_Cache::getCacheMethod();
        } finally {
            $options_obj->setData($options_data);
        }

        $this->assertSame(Dj_App_Cache::METHOD_PHP_SERIALIZE, $cache_method);
    }

    /**
     * A listener on app.cache.method gets the last word over the method the site set, and comes
     * off again, so no later test runs under it.
     */
    public function testGetCacheMethodLetsAFilterDecide()
    {
        $this->setCacheMethod(Dj_App_Cache::METHOD_PHP_SERIALIZE);
        Dj_App_Hooks::addFilter('app.cache.method', [ $this, 'filterCacheMethodToJson' ]);

        try {
            $cache_method = Dj_App_Cache::getCacheMethod();
        } finally {
            $is_removed = Dj_App_Hooks::removeFilter('app.cache.method', [ $this, 'filterCacheMethodToJson' ]);
        }

        $this->assertSame(Dj_App_Cache::METHOD_JSON, $cache_method);
        $this->assertTrue($is_removed, 'the test listener came off');
    }

    /**
     * A name that is neither method throws, so a typo can't leave a site on PHP serialize while
     * its owner believes JSON is on.
     */
    public function testGetCacheMethodThrowsOnUnknownName()
    {
        $this->setCacheMethod('jsn');

        $error_code = '';

        try {
            $cache_method = Dj_App_Cache::getCacheMethod();
        } catch (Dj_App_Exception $e) {
            $error_code = $e->getErrorCode();
        }

        $this->assertSame('app.core.cache.unknown_method', $error_code);
    }

    /**
     * One entry can ask for JSON on a site that doesn't use it, forgiven the same spellings a
     * site's setting is.
     */
    public function testGetCacheMethodLetsAnEntryAskForJson()
    {
        $this->setCacheMethod(Dj_App_Cache::METHOD_PHP_SERIALIZE);

        $entry_params = [ 'cache_method' => '  JSON ', ];
        $cache_method = Dj_App_Cache::getCacheMethod($entry_params);

        $this->assertSame(Dj_App_Cache::METHOD_JSON, $cache_method);
    }

    /**
     * An entry can't take a site off JSON in any spelling: a site set to JSON must never reach
     * PHP's unserialize for what sits in its cache dir.
     */
    public function testGetCacheMethodKeepsAJsonSiteOnJson()
    {
        $this->setCacheMethod(Dj_App_Cache::METHOD_JSON);

        $spellings = [ Dj_App_Cache::METHOD_PHP_SERIALIZE, 'PHP-Serialize', ];

        foreach ($spellings as $spelling) {
            $entry_params = [ 'cache_method' => $spelling, ];
            $cache_method = Dj_App_Cache::getCacheMethod($entry_params);

            $this->assertSame(Dj_App_Cache::METHOD_JSON, $cache_method, "an entry asking for '{$spelling}'");
        }
    }

    /**
     * A typo in an entry's key throws on every site, the same as one in the site's setting. A key
     * that formats to nothing throws too, instead of reading as no method and leaving JSON.
     */
    public function testGetCacheMethodThrowsOnAnUnknownEntryMethod()
    {
        $site_methods = [ Dj_App_Cache::METHOD_PHP_SERIALIZE, Dj_App_Cache::METHOD_JSON, ];
        $bad_names = [ 'jsn', '---', ];

        foreach ($site_methods as $site_method) {
            $this->setCacheMethod($site_method);

            foreach ($bad_names as $bad_name) {
                $error_code = '';
                $entry_params = [ 'cache_method' => $bad_name, ];

                try {
                    $cache_method = Dj_App_Cache::getCacheMethod($entry_params);
                } catch (Dj_App_Exception $e) {
                    $error_code = $e->getErrorCode();
                }

                $this->assertSame('app.core.cache.unknown_method', $error_code, "'{$bad_name}' on a {$site_method} site");
            }
        }
    }

    /**
     * A listener is told the params of the entry, so a site can pick the method per plugin, and an
     * entry it has no opinion on keeps the site's method.
     */
    public function testGetCacheMethodGivesTheFilterTheParams()
    {
        $this->setCacheMethod(Dj_App_Cache::METHOD_PHP_SERIALIZE);
        Dj_App_Hooks::addFilter('app.cache.method', [ $this, 'filterCacheMethodForOnePlugin' ]);

        try {
            $plugin_params = [ 'plugin' => 'plugin_on_json', ];
            $plugin_method = Dj_App_Cache::getCacheMethod($plugin_params);
            $other_method = Dj_App_Cache::getCacheMethod();
        } finally {
            $is_removed = Dj_App_Hooks::removeFilter('app.cache.method', [ $this, 'filterCacheMethodForOnePlugin' ]);
        }

        $this->assertSame(Dj_App_Cache::METHOD_JSON, $plugin_method);
        $this->assertSame(Dj_App_Cache::METHOD_PHP_SERIALIZE, $other_method);
        $this->assertTrue($is_removed, 'the test listener came off');
    }

    /**
     * An entry written as JSON on a PHP serialize site comes back through a get() that names no
     * method. The write is the thing under test, so this test writes a file.
     */
    public function testSetWritesOneEntryAsJsonOnAPhpSerializeSite()
    {
        $file_listener = [ $this, 'filterBackendToFile', ];
        Dj_App_Hooks::addFilter('app.cache.backend', $file_listener);

        $this->setCacheMethod(Dj_App_Cache::METHOD_PHP_SERIALIZE);

        $data = [ 'title' => 'Здравей', ];
        $cache_params = [ 'plugin' => 'dj-app-cache-test', ];
        $json_params = $cache_params;
        $json_params['cache_method'] = Dj_App_Cache::METHOD_JSON;

        $set_res = Dj_App_Cache::set('one_entry_json', $data, $json_params);

        $this->assertTrue($set_res->isSuccess(), "set() failed: {$set_res->msg}");

        $cache_dir = Dj_App_Cache::getCacheDir($cache_params);
        $read_res = Dj_App_File_Util::read($cache_dir . '/one_entry_json.php');

        $this->assertStringContainsString('// ::dj_end::{"meta":', $read_res->output);

        $cached_data = Dj_App_Cache::get('one_entry_json', $cache_params);

        $this->assertSame($data, $cached_data);

        $is_listener_removed = Dj_App_Hooks::removeFilter('app.cache.backend', $file_listener);

        $this->assertTrue($is_listener_removed, 'the file-backend listener is removed');
    }

    /**
     * A value written under each method comes back identical, Cyrillic, floats, booleans, a NUL
     * byte and nesting included, from a file in that method's format. The NUL byte sits inside a
     * serialized string, where a trim that strips every NUL would break the read. The write is the
     * thing under test, so this test writes a file.
     */
    public function testSetGetRoundTripsInBothMethods()
    {
        $file_listener = [ $this, 'filterBackendToFile', ];
        Dj_App_Hooks::addFilter('app.cache.backend', $file_listener);

        $data = [
            'title' => 'Здравей, свят',
            'url' => '/blog/hello-dj-abc123def456',
            'sort_order' => 3,
            'rating' => 1.0,
            'tags' => [ 'php', 'cache', ],
            'is_draft' => false,
            'binary_note' => "a\0b",
        ];

        $cache_params = [ 'plugin' => 'dj-app-cache-test', ];
        $cache_dir = Dj_App_Cache::getCacheDir($cache_params);

        $file_starts = [
            Dj_App_Cache::METHOD_PHP_SERIALIZE => '// ::dj_end::a:2:{s:4:"meta";',
            Dj_App_Cache::METHOD_JSON => '// ::dj_end::{"meta":',
        ];

        foreach ($file_starts as $cache_method => $file_start) {
            $this->setCacheMethod($cache_method);
            $cache_key = 'round_trip_' . $cache_method;

            $set_res = Dj_App_Cache::set($cache_key, $data, $cache_params);

            $this->assertTrue($set_res->isSuccess(), "set() failed under {$cache_method}: {$set_res->msg}");

            $read_res = Dj_App_File_Util::read($cache_dir . '/' . $cache_key . '.php');

            $this->assertStringContainsString($file_start, $read_res->output, "{$cache_method} file format");

            $cached_data = Dj_App_Cache::get($cache_key, $cache_params);

            $this->assertSame($data, $cached_data, "{$cache_method} round trip");
        }

        $is_listener_removed = Dj_App_Hooks::removeFilter('app.cache.backend', $file_listener);

        $this->assertTrue($is_listener_removed, 'the file-backend listener is removed');
    }

    /**
     * Under JSON a value it can't hold as written is not cached at all: set() reports why and get()
     * finds nothing, so no entry comes back with a byte replaced or a number turned into a string.
     * A byte that isn't valid UTF-8 is refused in a key as much as in a value, since a replaced one
     * in a key or a file name points the caller at something that was never stored. Each key is
     * new on every run, so no file from an earlier run can answer for it.
     */
    public function testJsonCacheRefusesAValueItCannotHold()
    {
        $file_listener = [ $this, 'filterBackendToFile', ];
        Dj_App_Hooks::addFilter('app.cache.backend', $file_listener);

        $this->setCacheMethod(Dj_App_Cache::METHOD_JSON);

        $data_cases = [
            'infinity' => [ 'rating' => INF, 'sort_order' => 5, ],
            'not_a_number' => [ 'rating' => NAN, 'sort_order' => 5, ],
            'invalid_byte_in_value' => [ 'file' => "/blog/Здравей_\xC2_свят.md", 'sort_order' => 5, ],
            'invalid_byte_in_key' => [ "caf\xE9" => 'Чист текст', 'sort_order' => 5, ],
        ];

        $cache_params = [ 'plugin' => 'dj-app-cache-test', ];

        foreach ($data_cases as $case_name => $data) {
            $cache_key = $case_name . '_' . uniqid();
            $set_res = Dj_App_Cache::set($cache_key, $data, $cache_params);

            $this->assertSame(Dj_App_Cache::CODE_ENCODE_FAILED, $set_res->code, "set() reports the {$case_name} case by its code");
            $this->assertNotEmpty($set_res->error_detail, "the {$case_name} case says why");

            $cached_data = Dj_App_Cache::get($cache_key, $cache_params);

            $this->assertNull($cached_data, "get() finds nothing for the {$case_name} case");
        }

        $is_listener_removed = Dj_App_Hooks::removeFilter('app.cache.backend', $file_listener);

        $this->assertTrue($is_listener_removed, 'the file-backend listener is removed');
    }

    /**
     * Data JSON can't hold leaves a line in the app log with the reason, since the page then
     * builds that data on every request and nothing else says why. Only what the write appends is
     * read back, so the test creates and removes no file.
     */
    public function testWriteLogsDataItCannotEncode()
    {
        $file_listener = [ $this, 'filterBackendToFile', ];
        Dj_App_Hooks::addFilter('app.cache.backend', $file_listener);

        $this->setCacheMethod(Dj_App_Cache::METHOD_JSON);

        $log_file = Dj_App_Log::file();
        $log_size_before = is_file($log_file) ? filesize($log_file) : 0;

        $data = [ 'rating' => INF, ];
        $cache_params = [ 'plugin' => 'dj-app-cache-test', ];
        $set_res = Dj_App_Cache::set('cannot_encode_' . uniqid(), $data, $cache_params);

        $this->assertSame(Dj_App_Cache::CODE_ENCODE_FAILED, $set_res->code, 'set() reports the value it cannot encode by its code');
        $this->assertNotEmpty($set_res->error_detail, 'set() carries the reason');

        $read_params = [ 'len_bytes' => 4096, 'seek_bytes' => $log_size_before, ];
        $read_res = Dj_App_File_Util::readPartially($log_file, $read_params);
        $code_entry = 'code=' . Dj_App_Cache::CODE_ENCODE_FAILED;

        $this->assertStringContainsString($code_entry, $read_res->output, 'the log line carries the code');
        $this->assertStringContainsString('error_detail=', $read_res->output, 'the log line carries the reason');

        $is_listener_removed = Dj_App_Hooks::removeFilter('app.cache.backend', $file_listener);

        $this->assertTrue($is_listener_removed, 'the file-backend listener is removed');
    }

    /**
     * A ttl that isn't a number of seconds is refused at the write, so it can never become a file
     * that no read can tell the age of.
     */
    public function testSetRefusesATtlThatIsNotANumber()
    {
        $cache_params = [ 'plugin' => 'dj-app-cache-test', 'ttl' => '4 hours', ];
        $cache_key = 'bad_ttl_' . uniqid();
        $data = [ 'title' => 'hello', ];

        $set_res = Dj_App_Cache::set($cache_key, $data, $cache_params);

        $this->assertSame(Dj_App_Cache::CODE_BAD_TTL, $set_res->code, 'set() reports a ttl that is not a number by its code');

        $cached_data = Dj_App_Cache::get($cache_key, $cache_params);

        $this->assertNull($cached_data);
    }

    /**
     * A cache file holding an object in its data reads as a miss, and the object's class never
     * wakes up: its __wakeup throws, so a wake would fail this test with that exception.
     */
    public function testReadRefusesAnObjectInTheData()
    {
        $cache_file = DJEBEL_APP_TEST_DATA_DIR . '/cache/object_in_data.php';

        $cached_data = Dj_App_Cache::read($cache_file);

        $this->assertNull($cached_data);
    }

    /**
     * A file that decodes but is not the meta + data array write() makes reads as a miss, instead
     * of reaching the caller with no TTL ever checked.
     */
    public function testReadRefusesAFileWriteDidNotMake()
    {
        $cache_file = DJEBEL_APP_TEST_DATA_DIR . '/cache/plain_array.php';

        $cached_data = Dj_App_Cache::read($cache_file);

        $this->assertNull($cached_data);
    }

    /**
     * A file whose created_at isn't a number reads as a miss, instead of failing the expiry sum on
     * every request that reads it.
     */
    public function testReadRefusesAMetaThatIsNotANumber()
    {
        $cache_file = DJEBEL_APP_TEST_DATA_DIR . '/cache/meta_not_a_number.php';

        $cached_data = Dj_App_Cache::read($cache_file);

        $this->assertNull($cached_data);
    }

    /**
     * The file says how it was written: JSON reads on any site, since one entry may be JSON on a
     * site that isn't, and PHP serialize only on a site set to php_serialize, so a site set to JSON
     * never runs unserialize().
     */
    public function testReadPicksTheDecoderFromTheFile()
    {
        $serialize_file = DJEBEL_APP_TEST_DATA_DIR . '/cache/php_serialize.php';
        $json_file = DJEBEL_APP_TEST_DATA_DIR . '/cache/json.php';
        $expected_data = [ 'title' => 'hello', ];

        $this->setCacheMethod(Dj_App_Cache::METHOD_PHP_SERIALIZE);

        $serialize_read = Dj_App_Cache::read($serialize_file);

        $this->assertSame($expected_data, $serialize_read, 'php_serialize reads its own file');

        $json_read = Dj_App_Cache::read($json_file);

        $this->assertSame($expected_data, $json_read, 'php_serialize also reads a JSON file');

        $this->setCacheMethod(Dj_App_Cache::METHOD_JSON);

        $json_read = Dj_App_Cache::read($json_file);

        $this->assertSame($expected_data, $json_read, 'json reads its own file');

        $serialize_read = Dj_App_Cache::read($serialize_file);

        $this->assertNull($serialize_read, 'json leaves a PHP serialize file alone');
    }

    /**
     * The listener the concurrency test registers.
     *
     * @return string
     */
    public function filterBackendToFile()
    {
        return Dj_App_Cache::BACKEND_FILE;
    }

    /**
     * The listener the fallback test registers.
     *
     * @return string
     */
    public function filterBackendToApcu()
    {
        return Dj_App_Cache::BACKEND_APCU;
    }

    /**
     * The listener the fallback test registers: a store nobody set up.
     *
     * @return string
     */
    public function filterBackendToUnknown()
    {
        return 'valkey_not_set_up';
    }

    /**
     * A PHP warning is taken as handled, so the code that raised it runs on and a test can check
     * what it returned.
     */
    public function swallowWarning($errno, $errstr)
    {
        return true;
    }

    /**
     * Pins the counter's contract on whichever backend this PHP has: nothing stored counts from 0,
     * each increment reports the new count, and get() reads the same number back.
     */
    public function testIncrementCountsUpFromNothing()
    {
        $key = 'increment_test_' . uniqid();
        $params = [ 'plugin' => 'cache_test', 'ttl' => 60, ];

        $first_res_obj = Dj_App_Cache::increment($key, $params);

        $this->assertTrue($first_res_obj->isSuccess(), 'the first increment works');
        $this->assertSame(1, $first_res_obj->count, 'a counter starts at 1');

        $second_res_obj = Dj_App_Cache::increment($key, $params);

        $this->assertSame(2, $second_res_obj->count, 'the next increment adds one');

        $stored_count = Dj_App_Cache::get($key, $params);

        $this->assertEquals(2, $stored_count, 'get() reads the count back');

        $remove_res_obj = Dj_App_Cache::remove($key, $params);

        $this->assertTrue($remove_res_obj->isSuccess(), 'the counter is gone');
        $this->assertTrue($remove_res_obj->removed, 'the counter was there and is removed');
    }

    /**
     * Pins the file backend's lock: 8 processes adding to one counter at once lose no count. Each
     * child runs with APCu off, so all of them count in the same file even where APCu is on.
     */
    public function testIncrementFromSeveralProcessesCountsEveryOne()
    {
        $filter_listener = [ $this, 'filterBackendToFile', ];
        Dj_App_Hooks::addFilter('app.cache.backend', $filter_listener);

        $is_filter_removed = false;
        $child_dir = sys_get_temp_dir() . '/djebel_cache_test_' . uniqid();
        $child_file = $child_dir . '/increment_child.php';

        try {
            $key = 'increment_race_' . uniqid();
            $params = [ 'plugin' => 'cache_test', 'ttl' => 60, ];
            $bootstrap_file = dirname(__DIR__, 2) . '/bootstrap.php';
            $child_code = "<?php\nrequire \$argv[1];\n\n\$params = [ 'plugin' => 'cache_test', 'ttl' => 60, ];\n\nfor (\$i = 0; \$i < 25; \$i++) {\n    \$res_obj = Dj_App_Cache::increment(\$argv[2], \$params);\n\n    if (\$res_obj->isError()) {\n        exit(1);\n    }\n}\n\nexit(0);\n";
            $write_res_obj = Dj_App_File_Util::write($child_file, $child_code);

            $this->assertTrue($write_res_obj->isSuccess(), 'the child script was written');

            $quiet_streams = [
                1 => [ 'file', '/dev/null', 'w', ],
                2 => [ 'file', '/dev/null', 'w', ],
            ];

            $procs = [];

            for ($child_num = 0; $child_num < 8; $child_num++) {
                $child_cmd = [ PHP_BINARY, '-d', 'apc.enable_cli=0', $child_file, $bootstrap_file, $key, ];
                $proc = proc_open($child_cmd, $quiet_streams, $pipes);

                $this->assertIsResource($proc, 'a child process started');

                $procs[] = $proc;
            }

            $failed_cnt = 0;

            foreach ($procs as $proc) {
                if (proc_close($proc) != 0) {
                    $failed_cnt++;
                }
            }

            $this->assertSame(0, $failed_cnt, 'every child counted all its hits');

            $stored_count = Dj_App_Cache::get($key, $params);

            $this->assertEquals(200, $stored_count, '8 processes adding 25 each count 200');

            $remove_res_obj = Dj_App_Cache::remove($key, $params);

            $this->assertTrue($remove_res_obj->isSuccess(), 'the counter is gone');
            $this->assertTrue($remove_res_obj->removed, 'the counter was there and is removed');
        } finally {
            $is_filter_removed = Dj_App_Hooks::removeFilter('app.cache.backend', $filter_listener);
            $child_delete_res_obj = Dj_App_Cache::delete($child_file);
            $is_child_dir_removed = rmdir($child_dir);
        }

        $this->assertTrue($is_filter_removed, 'the backend listener is removed');
        $this->assertTrue($child_delete_res_obj->removed, 'the child script is removed');
        $this->assertTrue($is_child_dir_removed, 'the child script\'s dir is removed');
    }

    /**
     * Pins the fallback: a backend name nothing answers to, or APCu where this PHP has it off,
     * keeps the cache in files rather than losing it.
     */
    public function testBackendFallsBackToFiles()
    {
        $is_apcu_on = function_exists('apcu_enabled') && apcu_enabled();
        $unknown_listener = [ $this, 'filterBackendToUnknown', ];
        $apcu_listener = [ $this, 'filterBackendToApcu', ];

        Dj_App_Hooks::addFilter('app.cache.backend', $unknown_listener);
        $unknown_backend = Dj_App_Cache::getBackend();
        $is_unknown_removed = Dj_App_Hooks::removeFilter('app.cache.backend', $unknown_listener);

        $this->assertSame(Dj_App_Cache::BACKEND_FILE, $unknown_backend, 'an unknown backend means files');
        $this->assertTrue($is_unknown_removed, 'the unknown-backend listener is removed');

        Dj_App_Hooks::addFilter('app.cache.backend', $apcu_listener);
        $apcu_backend = Dj_App_Cache::getBackend();
        $is_apcu_removed = Dj_App_Hooks::removeFilter('app.cache.backend', $apcu_listener);

        $this->assertTrue($is_apcu_removed, 'the APCu listener is removed');

        if ($is_apcu_on) {
            $this->assertSame(Dj_App_Cache::BACKEND_APCU, $apcu_backend, 'APCu is used where it is on');
        } else {
            $this->assertSame(Dj_App_Cache::BACKEND_FILE, $apcu_backend, 'APCu asked for where it is off means files');
        }
    }

    /**
     * Pins APCu's keys and removeAll(): one plugin dir's entries are cleared, and another's stay.
     * Runs only where APCu is on, such as `php -d apc.enable_cli=1`.
     */
    public function testRemoveAllClearsOnlyItsOwnDirInMemory()
    {
        $is_apcu_on = function_exists('apcu_enabled') && apcu_enabled();

        if (empty($is_apcu_on)) {
            $this->markTestSkipped('APCu is off for this PHP');
        }

        $key = 'memory_test_' . uniqid();
        $plugin_a_params = [ 'plugin' => 'cache_test_a', ];
        $plugin_b_params = [ 'plugin' => 'cache_test_b', ];

        $set_a_res_obj = Dj_App_Cache::set($key, 'value a', $plugin_a_params);

        $this->assertTrue($set_a_res_obj->isSuccess(), 'plugin a\'s entry is stored');

        $set_b_res_obj = Dj_App_Cache::set($key, 'value b', $plugin_b_params);

        $this->assertTrue($set_b_res_obj->isSuccess(), 'plugin b\'s entry is stored');
        $this->assertSame('value a', Dj_App_Cache::get($key, $plugin_a_params), 'plugin a reads its own entry');
        $this->assertSame('value b', Dj_App_Cache::get($key, $plugin_b_params), 'the same key in plugin b is its own entry');

        $is_cleared = Dj_App_Cache::removeAll($plugin_a_params);

        $this->assertTrue($is_cleared, 'removeAll reports success');
        $this->assertNull(Dj_App_Cache::get($key, $plugin_a_params), 'plugin a\'s entry is gone');
        $this->assertSame('value b', Dj_App_Cache::get($key, $plugin_b_params), 'plugin b\'s entry stays');

        $remove_b_res_obj = Dj_App_Cache::remove($key, $plugin_b_params);

        $this->assertTrue($remove_b_res_obj->isSuccess(), 'plugin b\'s entry is gone');
        $this->assertTrue($remove_b_res_obj->removed, 'plugin b\'s entry was there and is removed');
    }

    /**
     * Pins that an entry answers only the get() that names the stamp it was stored with: another
     * stamp, or an entry stored before there was one, is a miss, long before its ttl. 0e12 and 0e34
     * are such a pair, though PHP's == reads both as zero. Run on files and, where this PHP has it,
     * on APCu.
     */
    public function testGetTakesOnlyAnEntryWithTheSameStamp()
    {
        $backend_methods = [ 'filterBackendToFile', 'filterBackendToApcu', ];
        $data = [ 'title' => 'Здравей', ];

        foreach ($backend_methods as $backend_method) {
            Dj_App_Hooks::addFilter('app.cache.backend', [$this, $backend_method]);

            try {
                $key = 'stamp_test_' . uniqid();
                $params = [ 'plugin' => 'cache_test', 'ttl' => 60, ];
                $first_params = $params;
                $first_params['stamp'] = '0e12';
                $second_params = $params;
                $second_params['stamp'] = '0e34';

                $plain_set = Dj_App_Cache::set($key, $data, $params);
                $plain_read = Dj_App_Cache::get($key, $params);
                $no_stamp_read = Dj_App_Cache::get($key, $first_params);

                $first_set = Dj_App_Cache::set($key, $data, $first_params);
                $first_read = Dj_App_Cache::get($key, $first_params);
                $second_read = Dj_App_Cache::get($key, $second_params);
                $any_read = Dj_App_Cache::get($key, $params);

                $second_set = Dj_App_Cache::set($key, $data, $second_params);
                $replaced_read = Dj_App_Cache::get($key, $first_params);
                $remove_res_obj = Dj_App_Cache::remove($key, $params);
            } finally {
                $is_listener_removed = Dj_App_Hooks::removeFilter('app.cache.backend', [$this, $backend_method]);
            }

            $this->assertTrue($is_listener_removed, 'the backend listener is removed');
            $this->assertTrue($plain_set->isSuccess(), "{$backend_method}: an entry with no stamp is stored");
            $this->assertSame($data, $plain_read, "{$backend_method}: no stamp on either side");
            $this->assertNull($no_stamp_read, "{$backend_method}: an entry stored with no stamp");
            $this->assertTrue($first_set->isSuccess(), "{$backend_method}: an entry with a stamp is stored");
            $this->assertSame($data, $first_read, "{$backend_method}: the same stamp");
            $this->assertNull($second_read, "{$backend_method}: another stamp");
            $this->assertSame($data, $any_read, "{$backend_method}: a get() that names no stamp");
            $this->assertTrue($second_set->isSuccess(), "{$backend_method}: the entry is stored again");
            $this->assertNull($replaced_read, "{$backend_method}: the new entry took the old one's place");
            $this->assertTrue($remove_res_obj->removed, "{$backend_method}: one entry was there to remove");
        }
    }

    /**
     * Pins what remove() reports on whichever backend this PHP has: an entry that is there is
     * removed, and one that was never there, or is already gone, is a success with nothing removed.
     * A caller that counts what it removed must not count a key that held nothing.
     */
    public function testRemoveReportsWhetherAnEntryWasThere()
    {
        $key = 'remove_test_' . uniqid();
        $params = [ 'plugin' => 'cache_test', ];

        $missing_res_obj = Dj_App_Cache::remove($key, $params);

        $this->assertTrue($missing_res_obj->isSuccess(), 'an entry never there is gone');
        $this->assertFalse($missing_res_obj->removed, 'nothing was there to remove');

        $set_res_obj = Dj_App_Cache::set($key, 'value', $params);

        $this->assertTrue($set_res_obj->isSuccess(), 'the entry is stored');

        $present_res_obj = Dj_App_Cache::remove($key, $params);

        $this->assertTrue($present_res_obj->isSuccess(), 'the entry is gone');
        $this->assertTrue($present_res_obj->removed, 'the entry was there and is removed');

        $again_res_obj = Dj_App_Cache::remove($key, $params);

        $this->assertTrue($again_res_obj->isSuccess(), 'the entry is still gone');
        $this->assertFalse($again_res_obj->removed, 'a second remove finds nothing');
    }

    /**
     * Pins a cache file that is there but cannot be deleted reported as a failure with its code,
     * never as gone. Its dir is made read-only for the call; a user who can write there anyway,
     * such as root, cannot run this.
     */
    public function testDeleteOfAFileThatCannotGoFails()
    {
        $locked_dir = sys_get_temp_dir() . '/djebel_cache_test_' . uniqid();
        $locked_file = $locked_dir . '/entry.php';
        $write_res_obj = Dj_App_File_Util::write($locked_file, '<?php exit;');

        $this->assertTrue($write_res_obj->isSuccess(), 'the cache file is written');

        $is_locked = chmod($locked_dir, 0555);
        clearstatcache();
        $is_still_writable = is_writable($locked_dir);

        try {
            if ($is_still_writable) {
                $this->markTestSkipped('This user can write to a read-only dir');
            }

            set_error_handler([ $this, 'swallowWarning', ]);

            try {
                $delete_res_obj = Dj_App_Cache::delete($locked_file);
            } finally {
                restore_error_handler();
            }
        } finally {
            $is_unlocked = chmod($locked_dir, 0755);
            $cleanup_res_obj = Dj_App_Cache::delete($locked_file);
            $is_dir_removed = rmdir($locked_dir);
        }

        $this->assertTrue($is_locked, 'the dir was made read-only');
        $this->assertFalse($delete_res_obj->isSuccess(), 'a file that stays is not reported gone');
        $this->assertFalse($delete_res_obj->removed, 'nothing was removed');
        $this->assertSame(Dj_App_Cache::CODE_DELETE_FAILED, $delete_res_obj->code);
        $this->assertTrue($is_unlocked, 'the dir is writable again');
        $this->assertTrue($cleanup_res_obj->removed, 'the file goes once the dir is writable');
        $this->assertTrue($is_dir_removed, 'the test dir is removed');
    }
}

/**
 * Wakes only if unserialize() builds it, and then fails the test that read it.
 */
class Dj_App_Cache_Test_Wakeup_Probe
{
    /**
     * @throws RuntimeException always
     */
    public function __wakeup()
    {
        throw new RuntimeException('Dj_App_Cache_Test_Wakeup_Probe was built by unserialize()');
    }
}
