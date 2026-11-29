<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests for the Dj_App_Config class, which is declared in the bootstrap rather than a
 * lib of its own. Per-source-file home: EVERY Dj_App_Config method's tests belong here,
 * not in new per-feature files. Fixtures live in unit_tests/data/.
 */
class Dj_App_Config_Test extends TestCase
{
    // The env names the cfg() cases set, and the keys whose value cfg() keeps in the env.
    const CFG_ENV_NAMES = [
        'APP_DJ_TEST_CFG_ORDER',
        'DJEBEL_APP_DJ_TEST_CFG_ORDER',
        'APP_DJ_TEST_CFG_BARE',
        'APP_DJ_TEST_CFG_PREFIXED',
        'DJEBEL_APP_DJ_TEST_CFG_PREFIXED',
        'DJEBEL_APP_DJ_TEST_CFG_FILTER',
        'APP_DJ_TEST_CFG_CONST',
        'DJEBEL_APP_DJ_TEST_CFG_OUTSIDE',
        'DJEBEL_DJ_TEST_CFG_OLD',
        'DJEBEL_APP_DJ_TEST_CFG_GIVEN',
    ];

    const CFG_KEYS = [
        'app.dj_test_cfg_order',
        'app.dj_test_cfg_bare',
        'app.dj_test_cfg_prefixed',
        'app.dj_test_cfg_filter',
        'dj_test_cfg_outside',
        'dj_test_cfg_old',
    ];

    protected function tearDown(): void
    {
        $env_vars = array_fill_keys(self::CFG_ENV_NAMES, null);
        Dj_App_Env::set($env_vars);

        $cfg_attribs = [ 'override' => 1, ];

        foreach (self::CFG_KEYS as $cfg_key) {
            Dj_App_Config::cfg($cfg_key, '', $cfg_attribs);
        }
    }

    public function testLoadIniFileWithMissingFile()
    {
        $missing_file = DJEBEL_APP_TEST_DATA_DIR . '/config_missing_nope.ini';
        $result = Dj_App_Config::loadIniFile($missing_file);

        $this->assertSame([], $result);
    }

    public function testLoadIniFileWithMalformedIni()
    {
        // Regression: parse_ini_file returns FALSE on a malformed file (e.g. a '#'
        // pseudo-comment with parens — '#' is NOT an ini comment); passing that to
        // array_change_key_case() was a fatal TypeError. Must bail out empty instead.
        $bad_file = DJEBEL_APP_TEST_DATA_DIR . '/config_bad.ini';
        $log_file = Dj_App_File_Util::generateTempFile();
        $backup_log_file = Dj_App_Log::file();

        // Only the window where the log destination is redirected — so an assertion that
        // fails cannot leak the redirect into whatever test runs next.
        try {
            $set_log_file = Dj_App_Log::file($log_file);

            // @ mutes parse_ini_file's own syntax warning — the fatal is what's under test.
            $result = @Dj_App_Config::loadIniFile($bad_file);

            $read_res = Dj_App_File_Util::read($log_file);
            $log_contents = $read_res->output;
        } finally {
            $restored_log_file = Dj_App_Log::file($backup_log_file);
            $delete_res = Dj_App_File_Util::delete($log_file);
        }

        $this->assertSame($log_file, $set_log_file, 'the log wrote to the fixture, not the real log');
        $this->assertSame([], $result);

        // An unparseable file loads as nothing, which reads exactly like one that set
        // nothing — so it is reported rather than returned quietly.
        $this->assertNotEmpty($log_contents, 'the loader logged the parse failure');
        $this->assertStringContainsString('could not be parsed', $log_contents);

        $this->assertSame($backup_log_file, $restored_log_file, 'the log destination was restored');
        $this->assertFalse($delete_res->isError(), 'the log fixture was removed');
    }

    public function testLoadIniFileReturnsParsedData()
    {
        $env_file = DJEBEL_APP_TEST_DATA_DIR . '/config_env.ini';

        $result = Dj_App_Config::loadIniFile($env_file);

        // Pure loader: keys come back as parsed, untouched; no env side effects —
        // applying them is Dj_App_Env::set()'s job.
        $this->assertArrayHasKey('djebel_config_test_key', $result);
        $this->assertEquals('cfg_val_1', $result['djebel_config_test_key']);

        $env_val = Dj_App_Env::getEnv('djebel_config_test_key');
        $this->assertEmpty($env_val);
    }

    /**
     * Pins that a DJEBEL_ name outranks the bare one: another app on the same server may set the
     * bare name for itself, and djebel follows its own when both are there.
     */
    public function testCfgPrefersTheDjebelNameOverTheBareOne()
    {
        $env_vars = [
            'APP_DJ_TEST_CFG_ORDER' => 'bare_val',
            'DJEBEL_APP_DJ_TEST_CFG_ORDER' => 'djebel_val',
        ];

        Dj_App_Env::set($env_vars);

        $cfg_val = Dj_App_Config::cfg('app.dj_test_cfg_order');

        $this->assertEquals('djebel_val', $cfg_val);
    }

    /**
     * Pins that the bare name still answers when no DJEBEL_ name is set, so a site that sets its
     * own keys by their bare name keeps working.
     */
    public function testCfgReadsTheBareNameAsTheLastResort()
    {
        Dj_App_Env::set('APP_DJ_TEST_CFG_BARE', 'bare_val');

        $cfg_val = Dj_App_Config::cfg('app.dj_test_cfg_bare', 'fallback_val');

        $this->assertEquals('bare_val', $cfg_val);
    }

    /**
     * Pins that a DJEBEL_ constant outranks a bare name set in the env, the order the docs give.
     */
    public function testCfgPrefersTheDjebelConstantOverTheBareEnvName()
    {
        $is_const_defined = define('DJEBEL_APP_DJ_TEST_CFG_CONST', 'const_val');
        Dj_App_Env::set('APP_DJ_TEST_CFG_CONST', 'bare_val');

        $cfg_val = Dj_App_Config::cfg('app.dj_test_cfg_const');

        $this->assertTrue($is_const_defined, 'the constant was defined');
        $this->assertEquals('const_val', $cfg_val);
    }

    /**
     * Pins that a prefixed_only read never takes the bare name, not even the value an earlier read
     * without the flag kept: that is what keeps another app's APP_DEBUG off the error page.
     */
    public function testCfgPrefixedOnlySkipsTheBareName()
    {
        Dj_App_Env::set('APP_DJ_TEST_CFG_PREFIXED', 'bare_val');

        $cfg_attribs = [ 'prefixed_only' => 1, ];
        $kept_val = Dj_App_Config::cfg('app.dj_test_cfg_prefixed');
        $prefixed_val = Dj_App_Config::cfg('app.dj_test_cfg_prefixed', 'fallback_val', $cfg_attribs);

        $this->assertEquals('bare_val', $kept_val, 'a read without the flag took the bare name and kept it');
        $this->assertEquals('fallback_val', $prefixed_val, 'the flag read neither the bare name nor the kept value');

        Dj_App_Env::set('DJEBEL_APP_DJ_TEST_CFG_PREFIXED', 'djebel_val');
        $prefixed_val = Dj_App_Config::cfg('app.dj_test_cfg_prefixed', 'fallback_val', $cfg_attribs);

        $this->assertEquals('djebel_val', $prefixed_val, 'the flag reads the DJEBEL_ name');
    }

    /**
     * Pins that a value found in the env passes through the app.core.cfg filter on its first read,
     * as the docs promise, and not only on the reads after it.
     */
    public function testCfgFiltersAnEnvValueOnTheFirstRead()
    {
        Dj_App_Env::set('DJEBEL_APP_DJ_TEST_CFG_FILTER', 'env_val');
        Dj_App_Hooks::addFilter('app.core.cfg', ['Dj_App_Config_Test', 'filterCfgToUpper']);

        try {
            $cfg_val = Dj_App_Config::cfg('app.dj_test_cfg_filter');
        } finally {
            $is_filter_removed = Dj_App_Hooks::removeFilter('app.core.cfg', ['Dj_App_Config_Test', 'filterCfgToUpper']);
        }

        $this->assertTrue($is_filter_removed, 'the filter was removed');
        $this->assertEquals('ENV_VAL', $cfg_val);
    }

    /**
     * Pins that a key outside app. is read under its DJEBEL_APP_ name, like every other djebel
     * setting, and that the DJEBEL_ name without the APP_ is never read.
     */
    public function testCfgReadsTheDjebelAppNameForAKeyOutsideApp()
    {
        $env_vars = [
            'DJEBEL_APP_DJ_TEST_CFG_OUTSIDE' => 'djebel_app_val',
            'DJEBEL_DJ_TEST_CFG_OLD' => 'old_val',
        ];

        Dj_App_Env::set($env_vars);

        $outside_val = Dj_App_Config::cfg('dj_test_cfg_outside', 'fallback_val');

        $this->assertEquals('djebel_app_val', $outside_val, 'the DJEBEL_APP_ name is read');

        $old_val = Dj_App_Config::cfg('dj_test_cfg_old', 'fallback_val');

        $this->assertEquals('fallback_val', $old_val, 'the DJEBEL_ name without APP_ is not read');
    }

    /**
     * Pins that a key given as its DJEBEL_APP_ name is not prefixed again, so even a prefixed_only
     * read of it finds the value instead of the fallback.
     */
    public function testCfgKeyGivenAsItsDjebelAppNameIsNotPrefixedAgain()
    {
        Dj_App_Env::set('DJEBEL_APP_DJ_TEST_CFG_GIVEN', 'given_val');

        $cfg_attribs = [ 'prefixed_only' => 1, ];
        $cfg_val = Dj_App_Config::cfg('DJEBEL_APP_DJ_TEST_CFG_GIVEN', 'fallback_val', $cfg_attribs);

        $this->assertEquals('given_val', $cfg_val);
    }

    /**
     * Pins that a key with nothing usable in it gets the fallback and raises no warning: djebel
     * never emits one, and the suite reports any this case triggers.
     */
    public function testCfgKeyWithNothingUsableGetsTheFallback()
    {
        $cfg_val = Dj_App_Config::cfg('...', 'fallback_val');

        $this->assertEquals('fallback_val', $cfg_val);
    }

    /**
     * Uppercases the value of the one key the filter case reads, and leaves every other key alone.
     * @param string $cur_val
     * @param array $ctx
     * @return string
     */
    public static function filterCfgToUpper($cur_val, $ctx = [])
    {
        if ($ctx['key'] == 'APP_DJ_TEST_CFG_FILTER') {
            $filtered_val = strtoupper($cur_val);
        } else {
            $filtered_val = $cur_val;
        }

        return $filtered_val;
    }
}
