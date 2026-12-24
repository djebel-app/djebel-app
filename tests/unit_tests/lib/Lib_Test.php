<?php

use PHPUnit\Framework\TestCase;

class Dj_App_Lib_Test extends TestCase {

    private function getLibDir()
    {
        $lib_dir = DJEBEL_APP_TEST_DATA_DIR . '/lib';

        return $lib_dir;
    }

    public function testLoadLibLoadsPresentLib()
    {
        $lib_dir = $this->getLibDir();
        $load_opts = [ 'dir' => $lib_dir, ];
        $res_obj = Dj_App_Lib::loadLib('djebel-test-lib', $load_opts);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertTrue(class_exists('Djebel_Test_Lib'));
    }

    public function testLoadLibSoftSkipsAbsentLib()
    {
        // Valid id, but no such lib on disk — the "load it if it's there" case: no throw.
        $lib_dir = $this->getLibDir();
        $load_opts = [ 'dir' => $lib_dir, ];
        $res_obj = Dj_App_Lib::loadLib('djebel-absent-lib', $load_opts);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertFalse(class_exists('Djebel_Absent_Lib'));
    }

    /**
     * Pins that the ids that did not load come back named, so a caller answers "which one was
     * missing" from the Result instead of from the log or a diff of its own request.
     */
    public function testLoadLibNamesTheMissingLibs()
    {
        $lib_dir = $this->getLibDir();
        $lib_ids = [ 'djebel-test-lib', 'djebel-absent-lib', ];
        $load_opts = [ 'dir' => $lib_dir, ];

        $res_obj = Dj_App_Lib::loadLib($lib_ids, $load_opts);

        $this->assertFalse($res_obj->loaded, 'a named lib was missing');
        $this->assertEquals([ 'djebel-absent-lib', ], $res_obj->missing_libs, 'the missing id is named');
        $this->assertContains('djebel-test-lib', $res_obj->loaded_libs, 'the present one still loaded');
    }

    /**
     * Pins that a dry run only looks: the lib's file never runs, the missing one is named, and
     * the Result doesn't claim that anything loaded.
     */
    public function testLoadLibDryRunLoadsNothing()
    {
        $lib_dir_opts = [
            'prefix' => 'dj_dry_run_libs',
            'ext' => '',
        ];

        $lib_dir = Dj_App_File_Util::generateTempFile($lib_dir_opts);
        $lib_file = $lib_dir . '/dry-run-lib/lib.php';

        $write_res = Dj_App_File_Util::write($lib_file, "<?php\nclass Dj_App_Test_Dry_Run_Lib {}\n");
        $this->assertTrue($write_res->isSuccess(), 'Failed to write the lib fixture');

        $load_opts = [ 'dir' => $lib_dir, 'dry_run' => true, ];
        $res_obj = Dj_App_Lib::loadLib('dry-run-lib, djebel-absent-lib', $load_opts);

        $this->assertEquals([ 'djebel-absent-lib', ], $res_obj->missing_libs, 'only the absent lib is missing');

        $res_obj = Dj_App_Lib::loadLib('dry-run-lib', $load_opts);

        $this->assertEmpty($res_obj->missing_libs, 'the lib is there');
        $this->assertFalse($res_obj->loaded, 'a dry run never reports a load');
        $this->assertEmpty($res_obj->loaded_libs, 'no lib is listed as loaded');
        $this->assertFalse(class_exists('Dj_App_Test_Dry_Run_Lib', false), 'the lib file did not run');

        $rmdir_res = Dj_App_File_Util::rmdir($lib_dir);
        $this->assertFalse($rmdir_res->isError(), 'the lib fixture was removed');
    }

    public function testLoadLibAcceptsArrayOfIds()
    {
        $lib_dir = $this->getLibDir();
        $lib_ids = [ 'djebel-test-lib', 'djebel-absent-lib', ];
        $load_opts = [ 'dir' => $lib_dir, ];
        $res_obj = Dj_App_Lib::loadLib($lib_ids, $load_opts);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertTrue(class_exists('Djebel_Test_Lib'));
    }

    public function testLoadLibThrowsOnTraversalId()
    {
        $lib_dir = $this->getLibDir();
        $load_opts = [ 'dir' => $lib_dir, ];

        $this->expectException(Dj_App_Exception::class);

        $res_obj = Dj_App_Lib::loadLib('../../etc/passwd', $load_opts);
    }

    public function testLoadLibIsIdempotent()
    {
        // require_once — loading twice must not fatal and stays successful.
        $lib_dir = $this->getLibDir();
        $load_opts = [ 'dir' => $lib_dir, ];
        $first_res_obj = Dj_App_Lib::loadLib('djebel-test-lib', $load_opts);
        $res_obj = Dj_App_Lib::loadLib('djebel-test-lib', $load_opts);

        $this->assertTrue($first_res_obj->isSuccess());
        $this->assertTrue($res_obj->isSuccess());
    }

    public function testLoadLibResolvesTheDefaultLibDirWhenNoneGiven()
    {
        // Default use — NO 'dir' passed. loadLib figures the dir out itself (getCorePrivateDir
        // app/lib, the smart default), so real callers never hand it a dir. The probe lib isn't
        // installed in that resolved dir here, so it soft-skips — the point is the default path
        // resolves with no caller-supplied dir and still succeeds.
        $res_obj = Dj_App_Lib::loadLib('djebel-default-probe-lib');

        $this->assertTrue($res_obj->isSuccess());
    }

    public function testLoadLibSplitsSeparatorDelimitedList()
    {
        // A separator-delimited string is split into ids — NOT treated as one id (which, holding a
        // pipe/space, would fail the id validation and throw). Success proves the split happened.
        $lib_dir = $this->getLibDir();
        $res_obj = Dj_App_Lib::loadLib('djebel-test-lib | djebel-absent-lib', [ 'dir' => $lib_dir, ]);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertTrue(class_exists('Djebel_Test_Lib'));
    }

    public function testLoadLibWildcardLoadsEveryLibInDir()
    {
        // '*' expands to every lib in the dir (unexpanded it would fail id validation and throw).
        $lib_dir = $this->getLibDir();
        $res_obj = Dj_App_Lib::loadLib('*', [ 'dir' => $lib_dir, ]);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertTrue(class_exists('Djebel_Test_Lib'));
    }

    public function testLoadLibGlobPrefixMatchesLibIds()
    {
        // "djebel-*" is a glob (the "*" would fail id validation if it were NOT expanded), so a
        // successful load proves the prefix match ran and resolved to djebel-test-lib.
        $lib_dir = $this->getLibDir();
        $res_obj = Dj_App_Lib::loadLib('djebel-*', [ 'dir' => $lib_dir, ]);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertTrue(class_exists('Djebel_Test_Lib'));

        // A glob that matches nothing is harmless — no ids resolved, no throw.
        $no_match_res = Dj_App_Lib::loadLib('zzz-no-such-lib*', [ 'dir' => $lib_dir, ]);

        $this->assertTrue($no_match_res->isSuccess());
    }

    public function testLoadLibEnableFlagLoadsEveryLib()
    {
        // An enable flag ("1") is shorthand for the "*" glob → loads every lib in the dir.
        $lib_dir = $this->getLibDir();
        $res_obj = Dj_App_Lib::loadLib('1', [ 'dir' => $lib_dir, ]);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertTrue(class_exists('Djebel_Test_Lib'));
    }

    public function testLoadLibSkipsZzzSkipPrefixedLibs()
    {
        // A "*" bulk load must leave a parked (zzz_skip_-prefixed) lib out — its class stays
        // undefined even though a real lib in the same dir loads.
        $lib_dir = $this->getLibDir();
        $res_obj = Dj_App_Lib::loadLib('*', [ 'dir' => $lib_dir, ]);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertTrue(class_exists('Djebel_Test_Lib'));
        $this->assertFalse(class_exists('Djebel_Zzz_Skip_Disabled_Lib'));
    }

}
