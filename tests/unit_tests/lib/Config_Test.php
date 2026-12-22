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
        'DJ_TEST_CFG_ORDER',
        'DJEBEL_APP_DJ_TEST_CFG_ORDER',
        'DJ_TEST_CFG_BARE',
        'APP_DJ_TEST_CFG_OWN',
        'DJEBEL_APP_DJ_TEST_CFG_FILTER',
        'DJ_TEST_CFG_CONST',
        'DJEBEL_APP_DJ_TEST_CFG_OUTSIDE',
        'DJEBEL_DJ_TEST_CFG_OLD',
        'DJEBEL_APP_DJ_TEST_CFG_GIVEN',
        'DJEBEL_APP_CORE_DJ_TEST_CFG_INI_ENV',
        'DJEBEL_APP_CORE_DJ_TEST_FMT',
        'DJEBEL_APP_DJ_TEST_CFG_SECRET_HOME',
    ];

    // Spellings of one key: the first two take cfg()'s short way, the rest its regexes
    const FMT_KEYS = [
        'app.core.dj_test_fmt',
        'App.Core.Dj_Test_Fmt',
        'app..core.dj_test_fmt',
        'app._core.dj_test_fmt',
        '.app.core.dj_test_fmt.',
        'app-core dj_test_fmt',
    ];

    const CFG_KEYS = [
        'dj_test_cfg_order',
        'dj_test_cfg_bare',
        'app.dj_test_cfg_own',
        'app.dj_test_cfg_filter',
        'dj_test_cfg_outside',
        'dj_test_cfg_old',
        'app.core.dj_test_cfg_ini',
        'app.dj_test_cfg_ini',
        'app.core.dj_test_cfg_ini_env',
        'dj_test_cfg_ini_outside',
        'DJEBEL_APP_DJ_TEST_CFG_INI_GIVEN',
        'dj_test_cfg_secret',
        'dj_test_cfg_secret_home',
    ];

    private $backup_options_data = [];

    protected function setUp(): void
    {
        $options_obj = Dj_App_Options::getInstance();
        $this->backup_options_data = $options_obj->getAll();
    }

    protected function tearDown(): void
    {
        // The site's options go back first: the cleanup below reads them for a key it finds unset
        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData($this->backup_options_data);

        $env_vars = array_fill_keys(self::CFG_ENV_NAMES, null);
        Dj_App_Env::set($env_vars);

        $cfg_attribs = [ 'override' => 1, ];
        $cfg_keys = array_merge(self::CFG_KEYS, self::FMT_KEYS);

        foreach ($cfg_keys as $cfg_key) {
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
     * Pins that for a key outside djebel's names the DJEBEL_APP_ name outranks the bare one, when
     * both are set.
     */
    public function testCfgPrefersTheDjebelNameOverTheBareOne()
    {
        $env_vars = [
            'DJ_TEST_CFG_ORDER' => 'bare_val',
            'DJEBEL_APP_DJ_TEST_CFG_ORDER' => 'djebel_val',
        ];

        Dj_App_Env::set($env_vars);

        $cfg_val = Dj_App_Config::cfg('dj_test_cfg_order');

        $this->assertEquals('djebel_val', $cfg_val);
    }

    /**
     * Pins that a key outside djebel's names still falls back to its bare name, so a site that
     * sets its own keys that way, such as API_DEV_URL, keeps working.
     */
    public function testCfgReadsTheBareNameAsTheLastResort()
    {
        Dj_App_Env::set('DJ_TEST_CFG_BARE', 'bare_val');

        $cfg_val = Dj_App_Config::cfg('dj_test_cfg_bare', 'fallback_val');

        $this->assertEquals('bare_val', $cfg_val);
    }

    /**
     * Pins that a DJEBEL_APP_ constant outranks a bare name set in the env, the order the docs give.
     */
    public function testCfgPrefersTheDjebelConstantOverTheBareEnvName()
    {
        $is_const_defined = define('DJEBEL_APP_DJ_TEST_CFG_CONST', 'const_val');
        Dj_App_Env::set('DJ_TEST_CFG_CONST', 'bare_val');

        $cfg_val = Dj_App_Config::cfg('dj_test_cfg_const');

        $this->assertTrue($is_const_defined, 'the constant was defined');
        $this->assertEquals('const_val', $cfg_val);
    }

    /**
     * Pins that a key under app. never falls back to its bare name: a bare APP_ name, such as
     * APP_DEBUG or APP_SITE_ROOT_DIR, is one other software on the same server sets for itself.
     */
    public function testCfgNeverReadsTheBareNameOfADjebelKey()
    {
        Dj_App_Env::set('APP_DJ_TEST_CFG_OWN', 'bare_val');

        $cfg_val = Dj_App_Config::cfg('app.dj_test_cfg_own', 'fallback_val');

        $this->assertEquals('fallback_val', $cfg_val);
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
     * Pins that cfg() runs a filter named after the key, so a caller that reads the key needs no
     * filter line of its own.
     */
    public function testCfgFiltersAValueByTheKeysOwnName()
    {
        Dj_App_Env::set('DJEBEL_APP_DJ_TEST_CFG_FILTER', 'env_val');
        Dj_App_Hooks::addFilter('app.dj_test_cfg_filter', ['Dj_App_Config_Test', 'filterCfgToUpper']);

        try {
            $cfg_val = Dj_App_Config::cfg('app.dj_test_cfg_filter');
        } finally {
            $is_filter_removed = Dj_App_Hooks::removeFilter('app.dj_test_cfg_filter', ['Dj_App_Config_Test', 'filterCfgToUpper']);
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
     * Pins that a key given by its full DJEBEL_APP_ name reads that variable, the way the debug
     * switch is read.
     */
    public function testCfgReadsAKeyGivenByItsFullDjebelAppName()
    {
        Dj_App_Env::set('DJEBEL_APP_DJ_TEST_CFG_GIVEN', 'given_val');

        $cfg_val = Dj_App_Config::cfg('DJEBEL_APP_DJ_TEST_CFG_GIVEN', 'fallback_val');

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
     * Pins that a key under app. that no variable or constant sets is read from the site's
     * options, under its name without core., so one [app] line serves both spellings of the key.
     */
    public function testCfgReadsAnAppKeyFromTheSiteOptions()
    {
        $site_options = [ 'app' => [ 'dj_test_cfg_ini' => 'ini_val', ], ];
        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData($site_options);

        $core_val = Dj_App_Config::cfg('app.core.dj_test_cfg_ini', 'fallback_val');

        $this->assertEquals('ini_val', $core_val, 'app.core.x reads [app] x');

        $plain_val = Dj_App_Config::cfg('app.dj_test_cfg_ini', 'fallback_val');

        $this->assertEquals('ini_val', $plain_val, 'app.x reads [app] x');
    }

    /**
     * Pins that a variable outranks the site's options: a server can override what a site's repo
     * ships.
     */
    public function testCfgPrefersTheDjebelVariableOverTheSiteOptions()
    {
        $site_options = [ 'app' => [ 'dj_test_cfg_ini_env' => 'ini_val', ], ];
        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData($site_options);
        Dj_App_Env::set('DJEBEL_APP_CORE_DJ_TEST_CFG_INI_ENV', 'env_val');

        $cfg_val = Dj_App_Config::cfg('app.core.dj_test_cfg_ini_env', 'fallback_val');

        $this->assertEquals('env_val', $cfg_val);
    }

    /**
     * Pins that the site's options are never read for a key outside app.: the debug switch is one,
     * read by its full DJEBEL_APP_ name, so a file committed with the site can't turn it on.
     */
    public function testCfgNeverReadsTheSiteOptionsForAKeyOutsideApp()
    {
        $site_options = [
            'dj_test_cfg_ini_outside' => 'ini_val',
            'DJEBEL_APP_DJ_TEST_CFG_INI_GIVEN' => 'ini_val',
        ];

        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData($site_options);

        $outside_val = Dj_App_Config::cfg('dj_test_cfg_ini_outside', 'fallback_val');

        $this->assertEquals('fallback_val', $outside_val, 'a key outside app.');

        $given_val = Dj_App_Config::cfg('DJEBEL_APP_DJ_TEST_CFG_INI_GIVEN', 'fallback_val');

        $this->assertEquals('fallback_val', $given_val, 'a key given by its full DJEBEL_APP_ name');
    }

    /**
     * Pins that a value from the site's options is not kept: the second read sees the options as
     * they are by then.
     */
    public function testCfgDoesNotKeepAValueFromTheSiteOptions()
    {
        $options_obj = Dj_App_Options::getInstance();

        $first_options = [ 'app' => [ 'dj_test_cfg_ini' => 'first_val', ], ];
        $options_obj->setData($first_options);

        $first_val = Dj_App_Config::cfg('app.dj_test_cfg_ini', 'fallback_val');

        $this->assertEquals('first_val', $first_val);

        $second_options = [ 'app' => [ 'dj_test_cfg_ini' => 'second_val', ], ];
        $options_obj->setData($second_options);

        $second_val = Dj_App_Config::cfg('app.dj_test_cfg_ini', 'fallback_val');

        $this->assertEquals('second_val', $second_val);
    }

    /**
     * Pins that a key gets the same env name whether cfg() names it the short way or through its
     * regexes, a doubled separator or one at either end included: each spelling reads one variable.
     */
    public function testCfgNamesAKeyTheSameEitherWay()
    {
        Dj_App_Env::set('DJEBEL_APP_CORE_DJ_TEST_FMT', 'fmt_val');

        foreach (self::FMT_KEYS as $fmt_key) {
            $cfg_val = Dj_App_Config::cfg($fmt_key, 'fallback_val');

            $this->assertEquals('fmt_val', $cfg_val, "the key spelled '{$fmt_key}'");
        }
    }

    /**
     * Pins that a key naming a whole section of the site's options gets the fallback, not the
     * section's array.
     */
    public function testCfgSkipsAnOptionsSection()
    {
        $site_options = [ 'app' => [ 'dj_test_cfg_ini' => [ 'nested' => 'ini_val', ], ], ];
        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData($site_options);

        $cfg_val = Dj_App_Config::cfg('app.dj_test_cfg_ini', 'fallback_val');

        $this->assertEquals('fallback_val', $cfg_val);
    }

    /**
     * Pins that a secret read from a constant is not kept in the env, where any code of the
     * request, or a program it starts, could read it.
     */
    public function testCfgKeepsASecretOutOfTheEnv()
    {
        $is_const_defined = define('DJEBEL_APP_DJ_TEST_CFG_SECRET', 'const_secret');
        $cfg_attribs = [ 'secret' => 1, ];

        $cfg_val = Dj_App_Config::cfg('dj_test_cfg_secret', '', $cfg_attribs);
        $kept_val = getenv('dj_test_cfg_secret');

        $this->assertTrue($is_const_defined, 'the constant was defined');
        $this->assertEquals('const_secret', $cfg_val);
        $this->assertFalse($kept_val, 'the secret was not written to the env');
    }

    /**
     * Pins that a secret reaches the filter named after its key, where a site can supply it, and
     * not the generic app.core.cfg filter, which hears every setting.
     */
    public function testCfgShowsASecretOnlyToItsOwnFilter()
    {
        Dj_App_Env::set('DJEBEL_APP_DJ_TEST_CFG_FILTER', 'env_val');
        Dj_App_Hooks::addFilter('app.core.cfg', ['Dj_App_Config_Test', 'filterCfgAppendGeneric']);
        Dj_App_Hooks::addFilter('app.dj_test_cfg_filter', ['Dj_App_Config_Test', 'filterCfgToUpper']);
        $cfg_attribs = [ 'secret' => 1, ];

        try {
            $cfg_val = Dj_App_Config::cfg('app.dj_test_cfg_filter', '', $cfg_attribs);
        } finally {
            $is_generic_removed = Dj_App_Hooks::removeFilter('app.core.cfg', ['Dj_App_Config_Test', 'filterCfgAppendGeneric']);
            $is_own_removed = Dj_App_Hooks::removeFilter('app.dj_test_cfg_filter', ['Dj_App_Config_Test', 'filterCfgToUpper']);
        }

        $this->assertTrue($is_generic_removed, 'the generic filter was removed');
        $this->assertTrue($is_own_removed, "the key's own filter was removed");
        $this->assertEquals('ENV_VAL', $cfg_val);
    }

    /**
     * Pins that a secret is used as written: a password holding {home} keeps it, where any other
     * setting has it replaced by the home dir.
     */
    public function testCfgUsesASecretAsWritten()
    {
        Dj_App_Env::set('DJEBEL_APP_DJ_TEST_CFG_SECRET_HOME', 'pass{home}word');
        $cfg_attribs = [ 'secret' => 1, ];

        $cfg_val = Dj_App_Config::cfg('dj_test_cfg_secret_home', '', $cfg_attribs);

        $this->assertEquals('pass{home}word', $cfg_val);
    }

    /**
     * Appends a marker to the value of the one key the filter case reads, so a test sees whether
     * the generic filter ran.
     * @param string $cur_val
     * @param array $ctx
     * @return string
     */
    public static function filterCfgAppendGeneric($cur_val, $ctx = [])
    {
        if ($ctx['key'] == 'APP_DJ_TEST_CFG_FILTER') {
            $filtered_val = $cur_val . '_generic';
        } else {
            $filtered_val = $cur_val;
        }

        return $filtered_val;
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
