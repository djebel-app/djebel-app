<?php

use PHPUnit\Framework\TestCase;

class Dj_App_File_Util_Test extends TestCase {
    private $test_dir;

    public function setUp() : void {
        $this->test_dir = sys_get_temp_dir() . '/djebel_file_util_test_' . uniqid();
        mkdir($this->test_dir, 0755, true);
    }

    public function tearDown() : void {
        if (is_dir($this->test_dir)) {
            $this->removeDirectory($this->test_dir);
        }
    }

    private function removeDirectory($dir) {
        if (!is_dir($dir)) {
            return false;
        }

        $scan_result = scandir($dir);
        $exclude_items = [ '.', '..', ];
        $files = array_diff($scan_result, $exclude_items);

        foreach ($files as $file) {
            $path = $dir . '/' . $file;

            if (is_dir($path)) {
                $remove_res = $this->removeDirectory($path);

                if (!$remove_res) {
                    return false;
                }
            } else {
                $unlink_res = unlink($path);

                if (!$unlink_res) {
                    return false;
                }
            }
        }

        $rmdir_res = rmdir($dir);

        return $rmdir_res;
    }

    public function testReadPartiallySmallFile()
    {
        $test_file = $this->test_dir . '/small.txt';
        $content = 'Hello World';
        file_put_contents($test_file, $content);

        $read_params = [ 'len_bytes' => 1024, ];
        $res_obj = Dj_App_File_Util::readPartially($test_file, $read_params);

        $this->assertTrue($res_obj->status);
        $this->assertEquals($content, $res_obj->output);
    }

    public function testReadPartiallyLargeFile()
    {
        $test_file = $this->test_dir . '/large.txt';
        $content = str_repeat('A', 50000); // 50KB
        file_put_contents($test_file, $content);

        $read_params = [ 'len_bytes' => 1024 * 1024, ]; // 1MB limit
        $res_obj = Dj_App_File_Util::readPartially($test_file, $read_params);

        $this->assertTrue($res_obj->status);
        $this->assertEquals($content, $res_obj->output);
        $this->assertEquals(50000, strlen($res_obj->output));
    }

    public function testReadPartiallyWithLimit()
    {
        $test_file = $this->test_dir . '/limited.txt';
        $content = str_repeat('B', 20000); // 20KB
        file_put_contents($test_file, $content);

        $read_params = [ 'len_bytes' => 10000, ]; // Read only 10KB
        $res_obj = Dj_App_File_Util::readPartially($test_file, $read_params);

        $this->assertTrue($res_obj->status);
        $this->assertEquals(10000, strlen($res_obj->output));
        $this->assertEquals(str_repeat('B', 10000), $res_obj->output);
    }

    public function testReadPartiallyWithSeek()
    {
        $test_file = $this->test_dir . '/seek.txt';
        $content = '0123456789ABCDEFGHIJ';
        file_put_contents($test_file, $content);

        $read_params = [ 'len_bytes' => 5, 'seek_bytes' => 10, ];
        $res_obj = Dj_App_File_Util::readPartially($test_file, $read_params);

        $this->assertTrue($res_obj->status);
        $this->assertEquals('ABCDE', $res_obj->output);
    }

    public function testReadPartiallyFileNotFound()
    {
        $test_file = $this->test_dir . '/nonexistent.txt';

        $read_params = [ 'len_bytes' => 1024, ];
        $res_obj = Dj_App_File_Util::readPartially($test_file, $read_params);

        $this->assertTrue($res_obj->isError());
    }

    /**
     * Pins that a file this user can't read is an error with its own message and no PHP warning,
     * since djebel never prints one, while a missing file keeps its own message.
     */
    public function testReadPartiallyReportsAnUnreadableFileWithoutAWarning()
    {
        $test_file = $this->test_dir . '/unreadable.txt';
        $write_res = Dj_App_File_Util::write($test_file, 'not for this user');
        $this->assertTrue($write_res->isSuccess(), 'Failed to write the unreadable fixture');

        $chmod_res = chmod($test_file, 0000);
        $this->assertTrue($chmod_res, 'Failed to make the fixture unreadable');

        if (is_readable($test_file)) {
            $restore_res = chmod($test_file, 0644);
            $this->assertTrue($restore_res, 'Failed to make the fixture readable again');
            $this->markTestSkipped('This user can read a file with no permissions, root for example');
        }

        try {
            set_error_handler([$this, 'throwWarning']);
            $res_obj = Dj_App_File_Util::readPartially($test_file);
        } finally {
            restore_error_handler();
            $restore_res = chmod($test_file, 0644);
        }

        $this->assertTrue($restore_res, 'Failed to make the fixture readable again');
        $this->assertTrue($res_obj->isError(), 'the read failed');
        $this->assertEquals("File can't be read", $res_obj->msg, 'the reason says the file is there but not readable');

        $missing_file = $this->test_dir . '/missing.txt';
        $missing_res_obj = Dj_App_File_Util::readPartially($missing_file);

        $this->assertEquals('File not found', $missing_res_obj->msg, 'a missing file keeps its own reason');
    }

    /**
     * Turns a PHP warning into an exception the code under test doesn't catch, so a warning fails
     * the test that raised it.
     */
    public function throwWarning($errno, $errstr)
    {
        throw new ErrorException($errstr, 0, $errno);
    }

    /**
     * The block size the until tests read with: a few bytes, so a small committed fixture spans
     * several blocks.
     * @param int $buff_size
     * @return int
     */
    public function filterTinyReadBuffer($buff_size)
    {
        return 8;
    }

    /**
     * Pins the defaults every plugin header read relies on: the first 2 KB, from the file's start.
     */
    public function testReadPartiallyReadsTheFirst2KbByDefault()
    {
        $res_obj = Dj_App_File_Util::readPartially(__FILE__);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertSame(2048, strlen($res_obj->output));
        $this->assertStringStartsWith("<?php\n", $res_obj->output, 'the read starts at the first byte');
    }

    /**
     * Pins that until stops the read with the block that completes the text, including text that
     * starts at the end of one block and finishes in the next, which a search of the newest block
     * alone would miss.
     */
    public function testReadPartiallyStopsAfterTheBlockThatHoldsUntil()
    {
        $fixture_file = dirname(__DIR__) . '/data/file_util/read_until_split.txt';
        $read_params = [ 'len_bytes' => 1024, 'until' => "\n---", ];

        Dj_App_Hooks::addFilter('app.core.file_util.read_buffer_size', [$this, 'filterTinyReadBuffer']);

        try {
            $res_obj = Dj_App_File_Util::readPartially($fixture_file, $read_params);
        } finally {
            $is_filter_removed = Dj_App_Hooks::removeFilter('app.core.file_util.read_buffer_size', [$this, 'filterTinyReadBuffer']);
        }

        $this->assertTrue($is_filter_removed, 'the block size filter came off');
        $this->assertTrue($res_obj->isSuccess());
        $this->assertSame("abcdef\n---ghijkl", $res_obj->output);
    }

    /**
     * Pins len_bytes as the cap when until never shows up, so a file without the text is not read
     * whole.
     */
    public function testReadPartiallyStopsAtLenBytesWhenUntilIsMissing()
    {
        $fixture_file = dirname(__DIR__) . '/data/file_util/read_until_split.txt';
        $read_params = [ 'len_bytes' => 12, 'until' => 'zzz', ];
        $res_obj = Dj_App_File_Util::readPartially($fixture_file, $read_params);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertSame("abcdef\n---gh", $res_obj->output);
    }

    /**
     * Pins that a read gives up with the busy code while another handle holds the file's exclusive
     * lock, instead of waiting with no limit, and reads again once it is let go. The read retries
     * before it gives up, so this test takes about 2 seconds.
     */
    public function testReadPartiallyReportsAFileAWriterHoldsLocked()
    {
        $fixture_file = dirname(__DIR__) . '/data/file_util/read_until_split.txt';
        $writer_handle = fopen($fixture_file, 'rb');

        $this->assertNotEmpty($writer_handle, 'the fixture opens');

        try {
            $is_writer_locked = flock($writer_handle, LOCK_EX);
            $res_obj = Dj_App_File_Util::readPartially($fixture_file);
        } finally {
            $is_writer_closed = fclose($writer_handle);
        }

        $this->assertTrue($is_writer_locked, 'the writer holds the exclusive lock');
        $this->assertTrue($is_writer_closed, 'the writer let go');
        $this->assertTrue($res_obj->isError());
        $this->assertSame(Dj_App_File_Util::CODE_LOCK_BUSY, $res_obj->code);

        $after_res_obj = Dj_App_File_Util::readPartially($fixture_file);

        $this->assertTrue($after_res_obj->isSuccess(), 'the read works once the writer lets go');
    }

    /**
     * Pins that a byte count passed the old way is refused, so a caller not yet updated fails
     * loudly instead of getting 2 KB of a file it meant to read whole.
     */
    public function testReadPartiallyRefusesOptionsThatAreNotAnArray()
    {
        $res_obj = Dj_App_File_Util::readPartially(__FILE__, 1024);

        $this->assertTrue($res_obj->isError());
        $this->assertSame('app.core.file_util.read_partially.bad_params', $res_obj->code);
        $this->assertEmpty($res_obj->output);
    }

    public function testReadFullFile()
    {
        $test_file = $this->test_dir . '/full.txt';
        $content = 'Full file content';
        file_put_contents($test_file, $content);

        $result = Dj_App_File_Util::read($test_file);

        $this->assertTrue($result->isSuccess());
        $this->assertEquals($content, $result->output);
    }

    public function testReadFileNotFound()
    {
        $test_file = $this->test_dir . '/missing.txt';

        $result = Dj_App_File_Util::read($test_file);

        $this->assertTrue($result->isError());
    }

    public function testReadLargeFileWithChunking()
    {
        $test_file = $this->test_dir . '/chunked.txt';
        $content = str_repeat('X', 100000); // 100KB
        file_put_contents($test_file, $content);

        $result = Dj_App_File_Util::read($test_file);

        $this->assertTrue($result->isSuccess());
        $this->assertEquals($content, $result->output);
        $this->assertEquals(100000, strlen($result->output));
    }

    public function testWriteNewFile()
    {
        $test_file = $this->test_dir . '/write_new.txt';
        $content = 'New file content';

        $res_obj = Dj_App_File_Util::write($test_file, $content);

        $this->assertTrue($res_obj->status);
        $this->assertFileExists($test_file);
        $this->assertEquals($content, file_get_contents($test_file));
    }

    public function testWriteExistingFile()
    {
        $test_file = $this->test_dir . '/write_existing.txt';
        file_put_contents($test_file, 'Original content');
        chmod($test_file, 0644);

        $new_content = 'Updated content';
        $res_obj = Dj_App_File_Util::write($test_file, $new_content);

        $this->assertTrue($res_obj->status);
        $this->assertEquals($new_content, file_get_contents($test_file));

        // Verify permissions preserved
        $perms = fileperms($test_file) & 0777;
        $this->assertEquals(0644, $perms);
    }

    public function testWriteAppendMode()
    {
        $test_file = $this->test_dir . '/write_append.txt';
        file_put_contents($test_file, 'Line 1' . "\n");

        $append_content = 'Line 2' . "\n";
        $write_params = ['flags' => FILE_APPEND];
        $res_obj = Dj_App_File_Util::write($test_file, $append_content, $write_params);

        $this->assertTrue($res_obj->status);
        $expected = 'Line 1' . "\n" . 'Line 2' . "\n";
        $this->assertEquals($expected, file_get_contents($test_file));
    }

    /**
     * Pins that an append keeps what others append at the same moment: every line of every
     * process stays, whether the file is already there or they all create it together. Most of
     * them used to be lost while the write reported success.
     */
    public function testWriteAppendAtOnceFromSeveralProcessesKeepsEveryLine()
    {
        $bootstrap_file = dirname(__DIR__, 2) . '/bootstrap.php';
        $child_file = dirname(__DIR__) . '/data/file_util/append_lines.php';
        $process_count = 8;
        $lines_per_process = 5;
        $expected_count = $process_count * $lines_per_process;
        $initial_contents = [ 'new_file' => '', 'existing_file' => "ред 0\n", ];

        $quiet_streams = [
            1 => [ 'file', '/dev/null', 'w', ],
            2 => [ 'file', '/dev/null', 'w', ],
        ];

        foreach ($initial_contents as $case => $initial_content) {
            $go_file = $this->test_dir . '/go_' . $case;
            $shared_file = $this->test_dir . '/' . $case . '.txt';
            $initial_lines_count = 0;
            $procs = [];

            if (!empty($initial_content)) {
                $initial_lines_count = 1;
                $write_res_obj = Dj_App_File_Util::write($shared_file, $initial_content);

                $this->assertTrue($write_res_obj->isSuccess(), 'the shared file was written');
            }

            for ($child_num = 0; $child_num < $process_count; $child_num++) {
                $child_cmd = [ PHP_BINARY, $child_file, $bootstrap_file, $go_file, $shared_file, $lines_per_process, ];
                $proc = proc_open($child_cmd, $quiet_streams, $pipes);

                $this->assertIsResource($proc, 'a child process started');

                $procs[] = $proc;
            }

            // Every child is booted and waiting by now, so they all start writing together.
            usleep(400000);

            $is_touched = touch($go_file);

            $this->assertTrue($is_touched, 'the start file was made');

            foreach ($procs as $proc) {
                $child_exit_code = proc_close($proc);

                $this->assertSame(0, $child_exit_code, "$case: every append reports success");
            }

            $stored_lines = file($shared_file, FILE_IGNORE_NEW_LINES);
            $unique_lines = array_unique($stored_lines);

            $this->assertCount($initial_lines_count + $expected_count, $stored_lines, "$case: no line is lost");
            $this->assertCount($initial_lines_count + $expected_count, $unique_lines, "$case: no line is cut or doubled");
        }
    }

    /**
     * Pins the permissions after an append: the file keeps its own, unless the write is a secure
     * one, which makes it the owner's alone.
     */
    public function testWriteAppendKeepsThePermissions()
    {
        $test_file = $this->test_dir . '/write_append_perms.txt';
        $write_res_obj = Dj_App_File_Util::write($test_file, "Line 1\n");

        $this->assertTrue($write_res_obj->isSuccess(), 'the fixture file was written');

        $chmod_res = chmod($test_file, 0640);

        $this->assertTrue($chmod_res, 'the fixture file got its own permissions');

        $write_params = [ 'flags' => FILE_APPEND, ];
        $append_res_obj = Dj_App_File_Util::write($test_file, "Line 2\n", $write_params);

        $this->assertTrue($append_res_obj->isSuccess());

        clearstatcache(true, $test_file);
        $perms = fileperms($test_file) & 0777;

        $this->assertSame(0640, $perms, 'an append keeps the permissions of the file');

        $write_params['secure'] = 1;
        $secure_res_obj = Dj_App_File_Util::write($test_file, "Line 3\n", $write_params);

        $this->assertTrue($secure_res_obj->isSuccess());

        clearstatcache(true, $test_file);
        $secure_perms = fileperms($test_file) & 0777;

        $this->assertSame(Dj_App_File_Util::SECURE_FILE_PERM, $secure_perms, 'a secure append makes it owner-only');
        $this->assertStringEqualsFile($test_file, "Line 1\nLine 2\nLine 3\n");
    }

    public function testWriteArrayData()
    {
        $test_file = $this->test_dir . '/write_array.json';
        $data = ['key1' => 'value1', 'key2' => 'value2'];

        $res_obj = Dj_App_File_Util::write($test_file, $data);

        $this->assertTrue($res_obj->status);
        $content = file_get_contents($test_file);
        $decoded = json_decode($content, true);
        $this->assertEquals($data, $decoded);
    }

    public function testWriteCreatesDirectory()
    {
        $test_subdir = $this->test_dir . '/subdir/nested';
        $test_file = $test_subdir . '/file.txt';
        $content = 'Content in nested dir';

        $res_obj = Dj_App_File_Util::write($test_file, $content);

        $this->assertTrue($res_obj->status);
        $this->assertDirectoryExists($test_subdir);
        $this->assertFileExists($test_file);
        $this->assertEquals($content, file_get_contents($test_file));
    }

    public function testWriteTempFileCleanup()
    {
        $test_file = $this->test_dir . '/temp_cleanup.txt';
        file_put_contents($test_file, 'Original');

        $content = 'Updated';
        $res_obj = Dj_App_File_Util::write($test_file, $content);

        $this->assertTrue($res_obj->status);

        // Verify no temp files left behind
        $temp_files = glob($this->test_dir . '/*.dj_tmp.*');
        $this->assertEmpty($temp_files, 'Temp files should be cleaned up');
    }

    public function testWriteEmptyContentSucceeds()
    {
        $file = $this->test_dir . '/empty_write.txt';

        // A new file takes the direct path. file_put_contents answers with a BYTE COUNT, so
        // empty content writes 0 bytes — a success that a truthiness check calls a failure.
        $res_obj = Dj_App_File_Util::write($file, '');

        $this->assertFalse($res_obj->isError(), 'writing empty content to a new file succeeds');
        $this->assertFileExists($file);

        $res_obj = Dj_App_File_Util::write($file, 'now it has content');

        $this->assertFalse($res_obj->isError());

        // An existing file takes the temp-then-rename path, which counts bytes of its own.
        $res_obj = Dj_App_File_Util::write($file, '');

        $this->assertFalse($res_obj->isError(), 'emptying an existing file succeeds');

        // Reads the file itself, so an unreadable file fails here rather than answering
        // empty and passing for the wrong reason.
        $this->assertStringEqualsFile($file, '', 'the file was truncated to empty');
    }

    public function testMkdirNewDirectory()
    {
        $test_subdir = $this->test_dir . '/new_dir';

        $res_obj = Dj_App_File_Util::mkdir($test_subdir);

        $this->assertTrue($res_obj->status);
        $this->assertDirectoryExists($test_subdir);
    }

    public function testMkdirExistingDirectory()
    {
        $test_subdir = $this->test_dir . '/existing_dir';
        $mkdir_res = mkdir($test_subdir, 0755);

        $this->assertTrue($mkdir_res, 'the fixture dir was created');

        $res_obj = Dj_App_File_Util::mkdir($test_subdir);

        $this->assertTrue($res_obj->status);
        $this->assertDirectoryExists($test_subdir);

        // A dir that was already there keeps ITS permissions. write() calls mkdir() for the
        // parent of every file, so re-applying the default here would narrow a shared dir to
        // owner-only on an ordinary write.
        $perms = fileperms($test_subdir) & 0777;

        $this->assertEquals(0755, $perms, 'an existing dir keeps its own permissions');
    }

    public function testMkdirNestedDirectories()
    {
        $test_nested = $this->test_dir . '/level1/level2/level3';

        $res_obj = Dj_App_File_Util::mkdir($test_nested);

        $this->assertTrue($res_obj->status);
        $this->assertDirectoryExists($test_nested);
    }

    /**
     * Pins that a file standing where a parent dir should be is refused with a code before
     * PHP's mkdir() runs, so no "Not a directory" warning reaches the log.
     */
    public function testMkdirBlockedByFileAnswersCode()
    {
        $blocking_file = $this->test_dir . '/taken';
        $write_res_obj = Dj_App_File_Util::write($blocking_file, 'x');

        $this->assertTrue($write_res_obj->isSuccess(), 'the blocking file was written');

        $res_obj = Dj_App_File_Util::mkdir($blocking_file . '/sub');

        $this->assertTrue($res_obj->isError());
        $this->assertSame('app.core.file_util.mkdir.blocked_by_file', $res_obj->code());
    }

    /**
     * Pins that a parent dir without write access is refused with a code before PHP's mkdir()
     * runs, so no "Permission denied" warning reaches the log.
     */
    public function testMkdirUnderUnwritableDirAnswersCode()
    {
        $is_root = function_exists('posix_geteuid') && posix_geteuid() == 0;

        if ($is_root) {
            $this->markTestSkipped('root can write to any dir');
        }

        $locked_dir = $this->test_dir . '/locked';
        $mkdir_res = mkdir($locked_dir, 0755);

        $this->assertTrue($mkdir_res, 'the fixture dir was created');

        $chmod_res = chmod($locked_dir, 0555);

        $this->assertTrue($chmod_res, 'the fixture dir was made read-only');

        try {
            $res_obj = Dj_App_File_Util::mkdir($locked_dir . '/sub');

            $this->assertTrue($res_obj->isError());
            $this->assertSame('app.core.file_util.mkdir.not_writable', $res_obj->code());
        } finally {
            $restore_res = chmod($locked_dir, 0755);

            $this->assertTrue($restore_res, 'the fixture dir was made writable again');
        }
    }

    public function testMkdirWithPermissions()
    {
        $test_subdir = $this->test_dir . '/perm_dir';

        $res_obj = Dj_App_File_Util::mkdir($test_subdir, 0755);

        $this->assertTrue($res_obj->status);
        $this->assertDirectoryExists($test_subdir);

        $perms = fileperms($test_subdir) & 0777;
        $this->assertEquals(0755, $perms);
    }

    /**
     * Pins what a caller asks of mkdir(): the folder exists afterwards. Several processes making
     * one new folder at the same moment all get success, though only one of them created it; a
     * caller that lost the race between the existence check and PHP's mkdir() used to be told
     * it failed, and its write was lost.
     */
    public function testMkdirAtOnceFromSeveralProcessesAllSucceed()
    {
        $bootstrap_file = dirname(__DIR__, 2) . '/bootstrap.php';
        $child_file = $this->test_dir . '/make_dir_child.php';
        $child_code = "<?php\nrequire \$argv[1];\n\nwhile (!is_file(\$argv[2])) {\n    usleep(200);\n}\n\n\$res_obj = Dj_App_File_Util::mkdir(\$argv[3]);\n\nexit(\$res_obj->status ? 0 : 1);\n";
        $write_res_obj = Dj_App_File_Util::write($child_file, $child_code);

        $this->assertTrue($write_res_obj->isSuccess(), 'the child script was written');

        $quiet_streams = [
            1 => [ 'file', '/dev/null', 'w', ],
            2 => [ 'file', '/dev/null', 'w', ],
        ];

        $failed_cnt = 0;

        for ($round_num = 1; $round_num <= 10; $round_num++) {
            $go_file = $this->test_dir . '/go_' . $round_num;
            $shared_dir = $this->test_dir . '/race_' . $round_num . '/a/b';
            $procs = [];

            for ($child_num = 0; $child_num < 8; $child_num++) {
                $child_cmd = [ PHP_BINARY, $child_file, $bootstrap_file, $go_file, $shared_dir, ];
                $proc = proc_open($child_cmd, $quiet_streams, $pipes);

                $this->assertIsResource($proc, 'a child process started');

                $procs[] = $proc;
            }

            // Every child is booted and waiting by now, so they all reach mkdir() together.
            usleep(400000);

            $is_touched = touch($go_file);

            $this->assertTrue($is_touched, 'the start file was made');

            foreach ($procs as $proc) {
                if (proc_close($proc) != 0) {
                    $failed_cnt++;
                }
            }
        }

        $this->assertSame(0, $failed_cnt, 'every process making the same new folder gets success');
    }

    public function testNormalizePathBackslashes()
    {
        $path = 'C:\\Users\\test\\file.txt';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('C:/Users/test/file.txt', $result);
    }

    public function testNormalizePathMultipleSlashes()
    {
        $path = '/path//to///file.txt';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('/path/to/file.txt', $result);
    }

    public function testNormalizePathEmptyString()
    {
        $path = '';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEmpty($result);
    }

    public function testNormalizePathNull()
    {
        $path = null;
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEmpty($result);
    }

    public function testNormalizePathTrimSpaces()
    {
        $path = '  /path/to/file.txt  ';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('/path/to/file.txt', $result);
    }

    public function testNormalizePathRemoveTrailingSlash()
    {
        $path = '/path/to/directory/';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('/path/to/directory', $result);
    }

    public function testNormalizePathRootSlash()
    {
        $path = '/';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('/', $result);
    }

    public function testNormalizePathMixedSlashes()
    {
        $path = 'C:\\path/to\\file.txt';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('C:/path/to/file.txt', $result);
    }

    /**
     * DEFECT — the backslash rewrite is unconditional, but a backslash is a LEGAL
     * character in a POSIX filename. On Linux/macOS a dir literally named `a\b` is
     * rewritten to `a/b`, so the caller gets back a different path that does not
     * exist. The rewrite is correct on Windows and wrong everywhere else.
     * @return void
     */
    public function testNormalizePathKeepsBackslashInPosixFilename()
    {
        if (DIRECTORY_SEPARATOR == '\\') {
            $this->markTestSkipped('A backslash is a separator on Windows, not a filename character.');
        }

        $path = '/tmp/dir/a\\b';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('/tmp/dir/a\\b', $result);
    }

    /**
     * The same defect proven against the FILESYSTEM rather than a literal: the dir is
     * created, so a normalizer that changes the name is demonstrably wrong.
     * @return void
     */
    public function testNormalizePathBackslashDirStillResolves()
    {
        if (DIRECTORY_SEPARATOR == '\\') {
            $this->markTestSkipped('Cannot create a backslash-named dir on Windows.');
        }

        $backslash_dir = $this->test_dir . '/a\\b';
        $made = mkdir($backslash_dir);
        $this->assertTrue($made, 'A backslash dir name is legal on POSIX');

        $result = Dj_App_File_Util::normalizePath($backslash_dir);
        $this->assertDirectoryExists($result, 'normalizePath must not rename an existing dir');
    }

    /**
     * The Windows behavior must SURVIVE the fix — a drive path is still canonicalized.
     * @return void
     */
    public function testNormalizePathWindowsDrivePathAlwaysConverts()
    {
        $path = 'C:\\Users\\test';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('C:/Users/test', $result);
    }

    public function testNormalizePathLeadingWhitespace()
    {
        $path = "   /path/to/file.txt";
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('/path/to/file.txt', $result);
    }

    public function testNormalizePathTabsAndNewlines()
    {
        $path = "\t/path/to/file.txt\n";
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('/path/to/file.txt', $result);
    }

    public function testNormalizePathWhitespaceOnly()
    {
        $path = '   ';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEmpty($result);
    }

    public function testNormalizePathManyConsecutiveSlashes()
    {
        $path = '/a/////b//////c';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('/a/b/c', $result);
    }

    public function testNormalizePathMultipleTrailingSlashes()
    {
        $path = '/path/to/dir///';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('/path/to/dir', $result);
    }

    public function testNormalizePathRelativePath()
    {
        $path = 'relative/dir/';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('relative/dir', $result);
    }

    public function testNormalizePathSingleCharDirIsNotStripped()
    {
        $path = '0';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('0', $result, "a dir literally named '0' must survive");
    }

    public function testNormalizePathUnicodeName()
    {
        $path = '/tmp/папка/файл.txt';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('/tmp/папка/файл.txt', $result);
    }

    public function testNormalizePathSpacesInsideNameSurvive()
    {
        $path = '/tmp/my dir/my file.txt';
        $result = Dj_App_File_Util::normalizePath($path);
        $this->assertEquals('/tmp/my dir/my file.txt', $result);
    }

    public function testNormalizePathIsIdempotent()
    {
        $path = '  /a//b/c/  ';
        $once = Dj_App_File_Util::normalizePath($path);
        $twice = Dj_App_File_Util::normalizePath($once);
        $this->assertEquals($once, $twice);
    }

    public function testRemoveExtSimpleFilename()
    {
        $path = 'file.md';
        $result = Dj_App_File_Util::removeExt($path);
        $this->assertEquals('file', $result);
    }

    public function testRemoveExtFullPath()
    {
        $path = '/path/to/file.php';
        $result = Dj_App_File_Util::removeExt($path);
        $this->assertEquals('/path/to/file', $result);
    }

    public function testRemoveExtMultipleDots()
    {
        $path = 'file.tar.gz';
        $result = Dj_App_File_Util::removeExt($path);
        $this->assertEquals('file.tar', $result);
    }

    public function testRemoveExtNoExtension()
    {
        $path = 'file';
        $result = Dj_App_File_Util::removeExt($path);
        $this->assertEquals('file', $result);
    }

    public function testRemoveExtEmptyString()
    {
        $path = '';
        $result = Dj_App_File_Util::removeExt($path);
        $this->assertEmpty($result);
    }

    public function testRemoveExtDotFile()
    {
        $path = '.htaccess';
        $result = Dj_App_File_Util::removeExt($path);
        $this->assertEmpty($result);
    }

    public function testRemoveExtPathWithDotFile()
    {
        $path = '/etc/.htaccess';
        $result = Dj_App_File_Util::removeExt($path);
        $this->assertEquals('/etc/', $result);
    }

    public function testRemoveExtDifferentExtensions()
    {
        $test_cases = [
            'script.js' => 'script',
            'style.css' => 'style',
            'image.png' => 'image',
            'doc.pdf' => 'doc',
            'archive.zip' => 'archive',
        ];

        foreach ($test_cases as $input => $expected) {
            $result = Dj_App_File_Util::removeExt($input);
            $this->assertEquals($expected, $result, "Failed for: {$input}");
        }
    }

    public function testGetExtSimpleFilename()
    {
        $path = 'file.md';
        $result = Dj_App_File_Util::getExt($path);
        $this->assertEquals('md', $result);
    }

    public function testGetExtKeepsTheCase()
    {
        $path = 'file.MD';
        $result = Dj_App_File_Util::getExt($path);
        $this->assertSame('MD', $result);
    }

    public function testGetExtFullPath()
    {
        $path = '/path/to/file.PHP';
        $result = Dj_App_File_Util::getExt($path);
        $this->assertSame('PHP', $result);
    }

    public function testGetExtMultipleDots()
    {
        $path = 'file.tar.gz';
        $result = Dj_App_File_Util::getExt($path);
        $this->assertEquals('gz', $result);
    }

    public function testGetExtNoExtension()
    {
        $path = 'file';
        $result = Dj_App_File_Util::getExt($path);
        $this->assertEmpty($result);
    }

    public function testGetExtEmptyString()
    {
        $path = '';
        $result = Dj_App_File_Util::getExt($path);
        $this->assertEmpty($result);
    }

    public function testGetExtDotFile()
    {
        $path = '.htaccess';
        $result = Dj_App_File_Util::getExt($path);
        $this->assertEquals('htaccess', $result);
    }

    /**
     * Pins both forms a caller relies on, the extension as written and its comparable form,
     * so a caller that compares still treats `page.PHP` as php.
     */
    public function testGetExtDifferentExtensions()
    {
        $test_cases = [
            'script.JS' => [ 'JS', 'js', ],
            'style.CSS' => [ 'CSS', 'css', ],
            'image.PNG' => [ 'PNG', 'png', ],
            'doc.Pdf' => [ 'Pdf', 'pdf', ],
            'archive.ZIP' => [ 'ZIP', 'zip', ],
            'photo.JPEG' => [ 'JPEG', 'jpg', ],
            'page.PHP' => [ 'PHP', 'php', ],
        ];

        foreach ($test_cases as $input => $expected_exts) {
            $ext = Dj_App_File_Util::getExt($input);
            $this->assertSame($expected_exts[0], $ext, "getExt() for: {$input}");

            $normalized_ext = Dj_App_File_Util::normalizeExt($ext);
            $this->assertSame($expected_exts[1], $normalized_ext, "normalizeExt() for: {$input}");
        }
    }

    public function testGetBasenameFullPath()
    {
        $path = '/path/to/file.php';
        $result = Dj_App_File_Util::getBasename($path);
        $this->assertEquals('file.php', $result);
    }

    public function testGetBasenameFilenameOnly()
    {
        $path = 'file.md';
        $result = Dj_App_File_Util::getBasename($path);
        $this->assertEquals('file.md', $result);
    }

    public function testGetBasenameTrailingSlash()
    {
        $path = '/path/to/';
        $result = Dj_App_File_Util::getBasename($path);
        $this->assertEquals('to', $result);
    }

    public function testGetBasenameEmptyString()
    {
        $path = '';
        $result = Dj_App_File_Util::getBasename($path);
        $this->assertEmpty($result);
    }

    public function testGetBasenameDotFile()
    {
        $path = '/etc/.htaccess';
        $result = Dj_App_File_Util::getBasename($path);
        $this->assertEquals('.htaccess', $result);
    }

    public function testGetBasenameWindowsPath()
    {
        $path = 'C:\\Users\\test\\file.txt';
        $result = Dj_App_File_Util::getBasename($path);
        $this->assertEquals('file.txt', $result);
    }

    /**
     * Pins that a name keeps its non-Latin letters. On PHP 7.4, basename() follows the locale and
     * cut Отчет.pdf down to .pdf; this suite runs on a PHP where it never did, so the test pins the
     * output for any PHP that runs it, and a run on 7.4 is what showed the old failure.
     */
    public function testGetBasenameKeepsNonLatinName()
    {
        $bare_name = Dj_App_File_Util::getBasename('Отчет.pdf');

        $this->assertSame('Отчет.pdf', $bare_name);

        $nested_name = Dj_App_File_Util::getBasename('/docs/2026/Отчет.pdf');

        $this->assertSame('Отчет.pdf', $nested_name);

        $drive_name = Dj_App_File_Util::getBasename('C:\\Users\\Иван\\файл.txt');

        $this->assertSame('файл.txt', $drive_name);

        $dir_name = Dj_App_File_Util::getBasename('/docs/Отчети/');

        $this->assertSame('Отчети', $dir_name);

        $root_name = Dj_App_File_Util::getBasename('/');

        $this->assertSame('', $root_name);
    }

    public function testNormalizeExtJpeg()
    {
        $ext = 'jpeg';
        $result = Dj_App_File_Util::normalizeExt($ext);
        $this->assertEquals('jpg', $result);
    }

    public function testNormalizeExtJpegUppercase()
    {
        $ext = 'JPEG';
        $result = Dj_App_File_Util::normalizeExt($ext);
        $this->assertEquals('jpg', $result);
    }

    public function testNormalizeExtJpg()
    {
        $ext = 'jpg';
        $result = Dj_App_File_Util::normalizeExt($ext);
        $this->assertEquals('jpg', $result);
    }

    public function testNormalizeExtOther()
    {
        $ext = 'png';
        $result = Dj_App_File_Util::normalizeExt($ext);
        $this->assertEquals('png', $result);
    }

    public function testNormalizeExtEmpty()
    {
        $ext = '';
        $result = Dj_App_File_Util::normalizeExt($ext);
        $this->assertEmpty($result);
    }

    public function testNormalizeExtMixedCase()
    {
        $ext = 'JpEg';
        $result = Dj_App_File_Util::normalizeExt($ext);
        $this->assertEquals('jpg', $result);
    }

    public function testFormatSizeBytes() {
        $this->assertEquals('0 B', Dj_App_File_Util::formatSize(0));
        $this->assertEquals('512 B', Dj_App_File_Util::formatSize(512));
        $this->assertEquals('1023 B', Dj_App_File_Util::formatSize(1023));
    }

    public function testFormatSizeKilobytes() {
        // Exact unit boundary.
        $this->assertEquals('1 KB', Dj_App_File_Util::formatSize(1024));
        $this->assertEquals('1.5 KB', Dj_App_File_Util::formatSize(1536));
        $this->assertEquals('8 KB', Dj_App_File_Util::formatSize(8192));
    }

    public function testFormatSizeMegabytes() {
        // Exact unit boundary.
        $this->assertEquals('1 MB', Dj_App_File_Util::formatSize(1048576));
        $this->assertEquals('10 MB', Dj_App_File_Util::formatSize(10485760));

        // A typical desktop build artifact lands in the tens of MB.
        $this->assertEquals('36.9 MB', Dj_App_File_Util::formatSize(38700000));
    }

    public function testFormatSizeGigabytes() {
        // Exact unit boundary.
        $this->assertEquals('1 GB', Dj_App_File_Util::formatSize(1073741824));
        $this->assertEquals('1.5 GB', Dj_App_File_Util::formatSize(1610612736));
        $this->assertEquals('2 GB', Dj_App_File_Util::formatSize(2147483648));
    }

    public function testFormatSizeCastsNumericStrings() {
        // Sizes read from JSON/config may arrive as numeric strings.
        $this->assertEquals('2 KB', Dj_App_File_Util::formatSize('2048'));
        $this->assertEquals('512 B', Dj_App_File_Util::formatSize('512'));
    }

    public function testRmdirRemovesNestedTree() {
        $dir = $this->test_dir . '/tree';
        mkdir($dir . '/a/b', 0755, true);
        file_put_contents($dir . '/top.txt', 'x');
        file_put_contents($dir . '/a/mid.txt', 'x');
        file_put_contents($dir . '/a/b/deep.txt', 'x');

        $res_obj = Dj_App_File_Util::rmdir($dir);

        $this->assertTrue($res_obj->isSuccess(), $res_obj->msg());
        $this->assertTrue($res_obj->deleted);
        $this->assertDirectoryDoesNotExist($dir);
    }

    public function testRmdirOnMissingDirReportsSuccessWithNothingDeleted() {
        $dir = $this->test_dir . '/never_existed';

        $res_obj = Dj_App_File_Util::rmdir($dir);

        // "make sure it is gone" is satisfied by it already being gone.
        $this->assertTrue($res_obj->isSuccess(), $res_obj->msg());
        $this->assertFalse($res_obj->deleted);
    }

    public function testRmdirUnlinksSymlinkWithoutDeletingItsTarget() {
        $keep_dir = $this->test_dir . '/keep';
        mkdir($keep_dir, 0755, true);
        file_put_contents($keep_dir . '/precious.txt', 'do not delete me');

        $doomed_dir = $this->test_dir . '/doomed';
        mkdir($doomed_dir, 0755, true);
        symlink($keep_dir, $doomed_dir . '/link_to_keep');

        $res_obj = Dj_App_File_Util::rmdir($doomed_dir);

        $this->assertTrue($res_obj->isSuccess(), $res_obj->msg());
        $this->assertDirectoryDoesNotExist($doomed_dir);

        // THE point of the test: following the link would have wiped this.
        $this->assertDirectoryExists($keep_dir);
        $this->assertFileExists($keep_dir . '/precious.txt');
    }

    public function testRmdirRefusesEmptyDir() {
        $res_obj = Dj_App_File_Util::rmdir('');

        $this->assertFalse($res_obj->isSuccess());
    }

    public function testRmdirRefusesFilesystemRoot() {
        $res_obj = Dj_App_File_Util::rmdir('/');

        $this->assertFalse($res_obj->isSuccess());
        $this->assertDirectoryExists('/');
    }

    public function testRmdirRefusesAFile() {
        $file = $this->test_dir . '/a_file.txt';
        file_put_contents($file, 'x');

        $res_obj = Dj_App_File_Util::rmdir($file);

        $this->assertFalse($res_obj->isSuccess());
        $this->assertFileExists($file);
    }

    /**
     * A dir holding one of each thing the filters have to tell apart.
     */
    private function seedListFilesDir() {
        mkdir($this->test_dir . '/1.0.0');
        mkdir($this->test_dir . '/2.1.0-rc.1');
        mkdir($this->test_dir . '/zzz_1.0.0.old.20260802-174338');

        file_put_contents($this->test_dir . '/a.zip', 'x');
        file_put_contents($this->test_dir . '/b.TXT', 'x');
        file_put_contents($this->test_dir . '/c.tar.xz', 'x');
        file_put_contents($this->test_dir . '/.hidden', 'x');
        file_put_contents($this->test_dir . '/d.zip.dj_upload.tmp', 'x');
    }

    /**
     * Named, because a closure is not allowed as a callback here.
     */
    public static function skipUploadTemps($name, $file) {
        $is_temp = strpos($name, '.dj_upload.') !== false;

        return $is_temp;
    }

    public function testListFilesReturnsEveryEntryKeyedByName() {
        $this->seedListFilesDir();

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertArrayHasKey('1.0.0', $res_obj->files);
        $this->assertArrayHasKey('a.zip', $res_obj->files);
        $this->assertSame($this->test_dir . '/a.zip', $res_obj->files['a.zip']);
    }

    /**
     * The distinction a plain array could not make: nothing to list is a SUCCESS, while
     * a dir that is not there is an ERROR. Confusing them hides a typo'd path.
     */
    public function testListFilesSeparatesEmptyFromMissing() {
        $empty_dir = $this->test_dir . '/empty';
        mkdir($empty_dir);

        $empty_res_obj = Dj_App_File_Util::listFiles($empty_dir);

        $this->assertTrue($empty_res_obj->isSuccess());
        $this->assertEmpty($empty_res_obj->files);

        $missing_res_obj = Dj_App_File_Util::listFiles($this->test_dir . '/nope');

        $this->assertFalse($missing_res_obj->isSuccess());
        $this->assertEmpty($missing_res_obj->files);

        $empty_arg_res_obj = Dj_App_File_Util::listFiles('');

        $this->assertFalse($empty_arg_res_obj->isSuccess());
    }

    public function testListFilesDirsOnly() {
        $this->seedListFilesDir();

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir, [ 'dirs_only' => 1, ]);

        $this->assertArrayHasKey('1.0.0', $res_obj->files);
        $this->assertArrayNotHasKey('a.zip', $res_obj->files);
    }

    public function testListFilesFilesOnly() {
        $this->seedListFilesDir();

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir, [ 'files_only' => 1, ]);

        $this->assertArrayHasKey('a.zip', $res_obj->files);
        $this->assertArrayNotHasKey('1.0.0', $res_obj->files);
    }

    /**
     * The extension is matched case-insensitively, and takes a list as readily as one.
     */
    public function testListFilesFiltersByExtension() {
        $this->seedListFilesDir();

        $zip_res_obj = Dj_App_File_Util::listFiles($this->test_dir, [ 'ext' => 'zip', ]);

        $this->assertArrayHasKey('a.zip', $zip_res_obj->files);
        $this->assertArrayNotHasKey('c.tar.xz', $zip_res_obj->files);

        $many_res_obj = Dj_App_File_Util::listFiles($this->test_dir, [ 'ext' => [ 'zip', 'XZ', ], ]);

        $this->assertArrayHasKey('a.zip', $many_res_obj->files);
        $this->assertArrayHasKey('c.tar.xz', $many_res_obj->files);

        // Upper-case ON DISK, lower-case in the filter.
        $txt_res_obj = Dj_App_File_Util::listFiles($this->test_dir, [ 'ext' => 'txt', ]);

        $this->assertArrayHasKey('b.TXT', $txt_res_obj->files);

        // A CSV spec with dots and mixed case lands as the same clean filter.
        $csv_res_obj = Dj_App_File_Util::listFiles($this->test_dir, [ 'ext' => 'zip, .XZ', ]);

        $this->assertArrayHasKey('a.zip', $csv_res_obj->files);
        $this->assertArrayHasKey('c.tar.xz', $csv_res_obj->files);
        $this->assertArrayNotHasKey('b.TXT', $csv_res_obj->files);

        $dotted_exclude_res_obj = Dj_App_File_Util::listFiles($this->test_dir, [ 'exclude_ext' => '.ZIP', ]);

        $this->assertArrayNotHasKey('a.zip', $dotted_exclude_res_obj->files);
        $this->assertArrayHasKey('b.TXT', $dotted_exclude_res_obj->files);
    }

    /**
     * The extension SPEC arrives as CSV, arrays, dotted and mixed-case — one list.
     */
    public function testNormalizeExtList() {
        $this->assertEquals([ 'sha256', ], Dj_App_File_Util::normalizeExtList('sha256'));
        $this->assertEquals([ 'zip', ], Dj_App_File_Util::normalizeExtList('.ZIP'));
        $this->assertEquals([ 'deb', 'zip', 'tar', ], Dj_App_File_Util::normalizeExtList('deb, .zip , TAR '));
        $this->assertEquals([ 'zip', 'deb', ], Dj_App_File_Util::normalizeExtList([ '.Zip', 'DEB', ]));
        $this->assertEquals([ 'tar.xz', ], Dj_App_File_Util::normalizeExtList('.tar.xz'));
        $this->assertEquals([ 'zip', 'xz', 'deb', ], Dj_App_File_Util::normalizeExtList('zip|.XZ;deb'));
        $this->assertEquals([], Dj_App_File_Util::normalizeExtList(''));
        $this->assertEquals([], Dj_App_File_Util::normalizeExtList([]));

        // Alias spellings EXPAND — either one makes BOTH available.
        $this->assertEquals([ 'jpeg', 'jpg', ], Dj_App_File_Util::normalizeExtList('jpeg'));
        $this->assertEquals([ 'jpg', 'jpeg', ], Dj_App_File_Util::normalizeExtList('.JPG'));
        $this->assertEquals([ 'png', ], Dj_App_File_Util::normalizeExtList('png'));
    }


    /**
     * The deny counterpart of ext. Both together is the real case: "artifacts, but not
     * their .sha256 sidecars".
     */
    public function testListFilesExcludesByExtension() {
        $this->seedListFilesDir();
        file_put_contents($this->test_dir . '/a.zip.sha256', 'x');

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir, [ 'exclude_ext' => 'sha256', ]);

        $this->assertArrayHasKey('a.zip', $res_obj->files);
        $this->assertArrayNotHasKey('a.zip.sha256', $res_obj->files);

        $both_res_obj = Dj_App_File_Util::listFiles($this->test_dir, [
            'ext' => [ 'zip', 'sha256', ],
            'exclude_ext' => 'sha256',
        ]);

        $this->assertArrayHasKey('a.zip', $both_res_obj->files);
        $this->assertArrayNotHasKey('a.zip.sha256', $both_res_obj->files);
    }

    /**
     * Regression guard for the bug this was built for: a directory whose name merely
     * CONTAINS a version — a parked `zzz_1.0.0.old.<ts>` — was treated as a release and
     * published, because the old test only asked whether the name held safe characters.
     */
    public function testListFilesNamePatternRejectsALookalike() {
        $this->seedListFilesDir();

        $filters = [
            'dirs_only' => 1,
            'name_pattern' => '#^\d+\.\d+\.\d+(-[\w.]+)?$#',
        ];

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir, $filters);

        $this->assertArrayHasKey('1.0.0', $res_obj->files);
        $this->assertArrayHasKey('2.1.0-rc.1', $res_obj->files);
        $this->assertArrayNotHasKey('zzz_1.0.0.old.20260802-174338', $res_obj->files);
    }

    public function testListFilesSkipsDotFilesUnlessAsked() {
        $this->seedListFilesDir();

        $default_res_obj = Dj_App_File_Util::listFiles($this->test_dir);

        $this->assertArrayNotHasKey('.hidden', $default_res_obj->files);

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir, [ 'skip_dot_files' => 0, ]);

        $this->assertArrayHasKey('.hidden', $res_obj->files);
    }

    /**
     * For what the built-in filters cannot express — here, an in-flight upload temp.
     */
    public function testListFilesSkipCallbackDropsEntries() {
        $this->seedListFilesDir();

        $filters = [
            'files_only' => 1,
            'skip_callback' => [ __CLASS__, 'skipUploadTemps', ],
        ];

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir, $filters);

        $this->assertArrayNotHasKey('d.zip.dj_upload.tmp', $res_obj->files);
        $this->assertArrayHasKey('a.zip', $res_obj->files);
    }

    /**
     * Flat by default: a nested file is not reported unless recursion is asked for.
     */
    public function testListFilesDoesNotRecurse() {
        mkdir($this->test_dir . '/outer');
        file_put_contents($this->test_dir . '/outer/inner.txt', 'x');

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir);

        $this->assertArrayHasKey('outer', $res_obj->files);
        $this->assertArrayNotHasKey('inner.txt', $res_obj->files);
    }

    public function testListFilesRecursiveReachesNestedEntries() {
        mkdir($this->test_dir . '/outer/deeper', 0755, true);
        file_put_contents($this->test_dir . '/top.txt', 'x');
        file_put_contents($this->test_dir . '/outer/inner.txt', 'x');
        file_put_contents($this->test_dir . '/outer/deeper/deep.txt', 'x');

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir, [ 'recursive' => 1, ]);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertArrayHasKey('top.txt', $res_obj->files);
        $this->assertArrayHasKey('outer/inner.txt', $res_obj->files);
        $this->assertArrayHasKey('outer/deeper/deep.txt', $res_obj->files);
    }

    /**
     * The reason a recursive listing cannot key by basename: the same name in two
     * directories would collide and one would be lost without a word.
     */
    public function testListFilesRecursiveKeepsSameNamedFilesApart() {
        mkdir($this->test_dir . '/a');
        mkdir($this->test_dir . '/b');
        file_put_contents($this->test_dir . '/a/dup.txt', 'from a');
        file_put_contents($this->test_dir . '/b/dup.txt', 'from b');

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir, [ 'recursive' => 1, ]);

        $this->assertArrayHasKey('a/dup.txt', $res_obj->files);
        $this->assertArrayHasKey('b/dup.txt', $res_obj->files);
        $this->assertSame('from a', file_get_contents($res_obj->files['a/dup.txt']));
        $this->assertSame('from b', file_get_contents($res_obj->files['b/dup.txt']));
    }

    /**
     * A dot DIRECTORY must not be descended into, not merely dropped from the result.
     * It leaked the other way: `.git` was skipped by name while the walk still entered
     * it, so `.git/config` — whose own name starts with no dot — came back anyway.
     */
    public function testListFilesRecursivePrunesDotDirs() {
        mkdir($this->test_dir . '/.git');
        mkdir($this->test_dir . '/normal');
        file_put_contents($this->test_dir . '/.git/config', 'x');
        file_put_contents($this->test_dir . '/normal/ok.txt', 'x');

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir, [ 'recursive' => 1, ]);

        $this->assertArrayHasKey('normal/ok.txt', $res_obj->files);
        $this->assertArrayNotHasKey('.git/config', $res_obj->files);
    }

    /**
     * ...and the other way round: asking for dot files must reach INSIDE a dot dir too.
     */
    public function testListFilesRecursiveReachesIntoDotDirsWhenAsked() {
        mkdir($this->test_dir . '/.git');
        file_put_contents($this->test_dir . '/.git/config', 'x');

        $filters = [
            'recursive' => 1,
            'skip_dot_files' => 0,
        ];

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir, $filters);

        $this->assertArrayHasKey('.git/config', $res_obj->files);
    }

    /**
     * The base dir's OWN name is irrelevant — only the names of the entries are tested,
     * so a dot-named dir lists its contents normally.
     */
    public function testListFilesListsInsideADotNamedDir() {
        $dot_dir = $this->test_dir . '/.config';
        mkdir($dot_dir);
        file_put_contents($dot_dir . '/settings.ini', 'x');

        $res_obj = Dj_App_File_Util::listFiles($dot_dir);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertArrayHasKey('settings.ini', $res_obj->files);
    }

    /**
     * Filters still apply at depth — recursion widens WHAT is looked at, not what passes.
     */
    public function testListFilesRecursiveStillHonoursFilters() {
        mkdir($this->test_dir . '/nested');
        file_put_contents($this->test_dir . '/nested/keep.zip', 'x');
        file_put_contents($this->test_dir . '/nested/drop.txt', 'x');

        $filters = [
            'recursive' => 1,
            'ext' => 'zip',
        ];

        $res_obj = Dj_App_File_Util::listFiles($this->test_dir, $filters);

        $this->assertArrayHasKey('nested/keep.zip', $res_obj->files);
        $this->assertArrayNotHasKey('nested/drop.txt', $res_obj->files);
    }

    public function testDeleteFile() {
        $test_file = $this->test_dir . '/doomed.txt';
        file_put_contents($test_file, 'x');

        $res_obj = Dj_App_File_Util::delete($test_file);

        $this->assertTrue($res_obj->status);
        $this->assertTrue($res_obj->deleted);
        $this->assertFileDoesNotExist($test_file);
    }

    /**
     * Already gone is success — the point is that the name is free.
     */
    public function testDeleteMissingTargetIsSuccess() {
        $test_file = $this->test_dir . '/never_existed.txt';

        $res_obj = Dj_App_File_Util::delete($test_file);

        $this->assertTrue($res_obj->status);
        $this->assertFalse($res_obj->deleted);
    }

    /**
     * Deleting a symlink removes the LINK — what it points at stays untouched.
     */
    public function testDeleteSymlinkRemovesLinkNotTarget() {
        $target_file = $this->test_dir . '/link_target.txt';
        file_put_contents($target_file, 'precious');

        $link_file = $this->test_dir . '/the_link';
        symlink($target_file, $link_file);

        $res_obj = Dj_App_File_Util::delete($link_file);

        $this->assertTrue($res_obj->status);
        $this->assertFalse(is_link($link_file));
        $this->assertFileExists($target_file);
    }

    public function testDeleteDirectory() {
        $doomed_dir = $this->test_dir . '/doomed_dir';
        mkdir($doomed_dir . '/nested', 0755, true);
        file_put_contents($doomed_dir . '/nested/entry.txt', 'x');

        $res_obj = Dj_App_File_Util::delete($doomed_dir);

        $this->assertTrue($res_obj->status);
        $this->assertDirectoryDoesNotExist($doomed_dir);
    }

    /**
     * A symlink INSIDE the deleted tree is unlinked, never followed — content
     * it points at outside the tree survives.
     */
    public function testDeleteDirUnlinksInnerSymlinkWithoutFollowing() {
        $outside_file = $this->test_dir . '/outside.txt';
        file_put_contents($outside_file, 'must survive');

        $doomed_dir = $this->test_dir . '/doomed_with_link';
        mkdir($doomed_dir);
        symlink($outside_file, $doomed_dir . '/escape_link');

        $res_obj = Dj_App_File_Util::delete($doomed_dir);

        $this->assertTrue($res_obj->status);
        $this->assertDirectoryDoesNotExist($doomed_dir);
        $this->assertFileExists($outside_file);
    }

    public function testDeleteDirWithinAllowedRoot() {
        $doomed_dir = $this->test_dir . '/inside';
        mkdir($doomed_dir);

        $extra_opts = [
            'within_dir' => $this->test_dir,
        ];

        $res_obj = Dj_App_File_Util::delete($doomed_dir, $extra_opts);

        $this->assertTrue($res_obj->status);
        $this->assertDirectoryDoesNotExist($doomed_dir);
    }

    public function testDeleteDirOutsideAllowedRootRefused() {
        $allowed_dir = $this->test_dir . '/allowed';
        mkdir($allowed_dir);

        $victim_dir = $this->test_dir . '/victim';
        mkdir($victim_dir);

        $extra_opts = [
            'within_dir' => $allowed_dir,
        ];

        $res_obj = Dj_App_File_Util::delete($victim_dir, $extra_opts);

        $this->assertTrue($res_obj->isError());
        $this->assertDirectoryExists($victim_dir);
    }

    /**
     * An allowed root that does not resolve refuses the removal — never falls
     * through to an unconfined delete.
     */
    public function testDeleteDirBadWithinRootRefused() {
        $victim_dir = $this->test_dir . '/victim_bad_root';
        mkdir($victim_dir);

        $extra_opts = [
            'within_dir' => $this->test_dir . '/no_such_root',
        ];

        $res_obj = Dj_App_File_Util::delete($victim_dir, $extra_opts);

        $this->assertTrue($res_obj->isError());
        $this->assertDirectoryExists($victim_dir);
    }

    /**
     * The name lands in the system temp dir and carries the default extension — the
     * no-argument call has to be usable, or every caller ends up passing options.
     */
    public function testGenerateTempFileDefaults() {
        $file = Dj_App_File_Util::generateTempFile();

        $this->assertStringStartsWith(sys_get_temp_dir(), $file);
        $this->assertEquals('tmp', Dj_App_File_Util::getExt($file));
    }

    /**
     * Nothing is created — the caller writes it when ready.
     */
    public function testGenerateTempFileCreatesNothing() {
        $file = Dj_App_File_Util::generateTempFile();

        $this->assertFileDoesNotExist($file);
    }

    /**
     * Two calls in the same process must not collide, or a second write clobbers the
     * first — which is exactly what a temp name exists to prevent.
     */
    public function testGenerateTempFileIsUniquePerCall() {
        $first_file = Dj_App_File_Util::generateTempFile();
        $second_file = Dj_App_File_Util::generateTempFile();

        $this->assertNotEquals($first_file, $second_file);
    }

    public function testGenerateTempFileHonorsPrefixExtAndDir() {
        $extra_opts = [
            'prefix' => 'dj_log',
            'ext' => 'log',
            'dir' => $this->test_dir,
        ];

        $file = Dj_App_File_Util::generateTempFile($extra_opts);
        $name = Dj_App_File_Util::getBasename($file);

        $this->assertStringStartsWith($this->test_dir . '/', $file);
        $this->assertStringStartsWith('dj_log_', $name);
        $this->assertEquals('log', Dj_App_File_Util::getExt($file));
    }

    /**
     * A dotted ext is the same request as an undotted one, so the name never grows '..'.
     */
    public function testGenerateTempFileAcceptsDottedExt() {
        $extra_opts = [
            'ext' => '.log',
        ];

        $file = Dj_App_File_Util::generateTempFile($extra_opts);

        $this->assertEquals('log', Dj_App_File_Util::getExt($file));
        $this->assertStringNotContainsString('..', $file);
    }

    /**
     * An EMPTY ext is a request for no extension — that is how a caller asks for a
     * directory-shaped name, so one generator serves files and dirs alike.
     */
    public function testGenerateTempFileEmptyExtYieldsDirShapedName() {
        $extra_opts = [
            'ext' => '',
        ];

        $file = Dj_App_File_Util::generateTempFile($extra_opts);
        $name = Dj_App_File_Util::getBasename($file);

        $this->assertEmpty(Dj_App_File_Util::getExt($file));
        $this->assertStringNotContainsString('.', $name);
    }

    /**
     * A COMPOUND extension survives whole — only a LEADING dot is stripped, so a caller
     * asking for tar.gz gets tar.gz. Note getExt() reports the last segment only ('gz'),
     * which is its documented behavior, so the name is what has to be asserted here.
     */
    public function testGenerateTempFileKeepsCompoundExt() {
        $extra_opts = [
            'ext' => 'tar.gz',
        ];

        $file = Dj_App_File_Util::generateTempFile($extra_opts);

        $this->assertStringEndsWith('.tar.gz', $file);
        $this->assertStringNotContainsString('..', $file);
    }

    /**
     * A trailing slash on the dir must not double up in the result.
     */
    public function testGenerateTempFileNormalizesTrailingSlashOnDir() {
        $extra_opts = [
            'dir' => $this->test_dir . '/',
        ];

        $file = Dj_App_File_Util::generateTempFile($extra_opts);

        $this->assertStringNotContainsString('//', $file);
    }

    /**
     * The stamp is the same while the files are, in whatever order they are listed, and another one
     * after each kind of change: a size, a time alone, a name, a file more, a file less. A listed
     * file that is gone, and an empty list, have a stamp too.
     */
    public function testGenerateFilesStampChangesWithTheFiles() {
        $first_file = $this->test_dir . '/first.md';
        $second_file = $this->test_dir . '/втори.md';
        $renamed_file = $this->test_dir . '/renamed.md';
        $first_write = Dj_App_File_Util::write($first_file, 'one');
        $second_write = Dj_App_File_Util::write($second_file, 'two');
        $this->assertTrue($first_write->isSuccess());
        $this->assertTrue($second_write->isSuccess());

        $files = [ $first_file, $second_file, ];
        $reversed_files = [ $second_file, $first_file, ];
        $start_stamp = Dj_App_File_Util::generateFilesStamp($files);
        $reversed_stamp = Dj_App_File_Util::generateFilesStamp($reversed_files);

        $this->assertNotEmpty($start_stamp);
        $this->assertSame($start_stamp, $reversed_stamp, 'the order does not matter');

        $stamps = [ $start_stamp, ];

        $first_files = [ $first_file, ];
        $stamps['a file less'] = Dj_App_File_Util::generateFilesStamp($first_files);

        $first_time = filemtime($first_file);
        $is_time_set = touch($first_file, $first_time - 60);
        $this->assertTrue($is_time_set);
        $stamps['another time'] = Dj_App_File_Util::generateFilesStamp($files);

        $longer_write = Dj_App_File_Util::write($first_file, 'one more');
        $this->assertTrue($longer_write->isSuccess());
        $is_time_set = touch($first_file, $first_time);
        $this->assertTrue($is_time_set);
        $stamps['another size'] = Dj_App_File_Util::generateFilesStamp($files);

        $is_renamed = rename($second_file, $renamed_file);
        $this->assertTrue($is_renamed);
        $stamps['a listed file is gone'] = Dj_App_File_Util::generateFilesStamp($files);

        $renamed_files = [ $first_file, $renamed_file, ];
        $stamps['another name'] = Dj_App_File_Util::generateFilesStamp($renamed_files);

        $no_files = [];
        $stamps['no files'] = Dj_App_File_Util::generateFilesStamp($no_files);
        $no_files_again = Dj_App_File_Util::generateFilesStamp($no_files);

        $unique_stamps = array_unique($stamps);

        $this->assertSame($stamps, $unique_stamps, 'every change gives a stamp of its own');
        $this->assertSame($stamps['no files'], $no_files_again, 'an empty list has one stamp');
    }

    /**
     * The lock is a file of its own beside the one it guards, and the guarded file is not
     * created or touched by taking it.
     */
    public function testAcquireLockOpensASidecarBesideTheFile() {
        $file = $this->test_dir . '/state.json';
        $lock_params = [ 'file' => $file, ];

        $lock_res_obj = Dj_App_File_Util::acquireLock($lock_params);

        $this->assertTrue($lock_res_obj->isSuccess());
        $this->assertEquals($file . '.lock', $lock_res_obj->lock_file);
        $this->assertFileExists($lock_res_obj->lock_file);
        $this->assertFileDoesNotExist($file, 'taking a lock never creates the file it guards');

        $release_res_obj = Dj_App_File_Util::releaseLock($lock_res_obj);

        $this->assertTrue($release_res_obj->isSuccess());
    }

    /**
     * The dir is made when it is missing, so a caller does not have to prepare one.
     */
    public function testAcquireLockCreatesTheDir() {
        $file = $this->test_dir . '/aa/bb/state.json';
        $lock_params = [ 'file' => $file, ];

        $lock_res_obj = Dj_App_File_Util::acquireLock($lock_params);

        $this->assertTrue($lock_res_obj->isSuccess());
        $this->assertDirectoryExists($this->test_dir . '/aa/bb');

        $release_res_obj = Dj_App_File_Util::releaseLock($lock_res_obj);

        $this->assertTrue($release_res_obj->isSuccess());
    }

    /**
     * A second exclusive lock on the same file is refused rather than waited on, and says
     * so with a code the caller can act on. Pins the retry too: with the wait dialled down
     * the call still returns instead of parking the process.
     */
    public function testAcquireLockRefusesAFileAlreadyHeld() {
        $file = $this->test_dir . '/busy.json';
        $lock_params = [ 'file' => $file, ];

        $first_res_obj = Dj_App_File_Util::acquireLock($lock_params);

        $this->assertTrue($first_res_obj->isSuccess());

        $second_params = [
            'file' => $file,
            'retry_count' => 2,
            'retry_wait_ms' => 1,
        ];

        $second_res_obj = Dj_App_File_Util::acquireLock($second_params);

        $this->assertTrue($second_res_obj->isError());
        $this->assertEquals(Dj_App_File_Util::CODE_LOCK_BUSY, $second_res_obj->code());
        $this->assertEmpty($second_res_obj->lock_handle, 'a refused lock hands back no handle');
        $this->assertEmpty($second_res_obj->lock_owner, 'who holds it is read only for a caller that asked');

        $release_res_obj = Dj_App_File_Util::releaseLock($first_res_obj);

        $this->assertTrue($release_res_obj->isSuccess());

        $third_res_obj = Dj_App_File_Util::acquireLock($second_params);

        $this->assertTrue($third_res_obj->isSuccess(), 'the file is free once the first holder gives it back');

        $third_release_res_obj = Dj_App_File_Util::releaseLock($third_res_obj);

        $this->assertTrue($third_release_res_obj->isSuccess());
    }

    /**
     * Two shared locks coexist, which is what lets several readers work at once.
     */
    public function testAcquireLockLetsSharedReadersCoexist() {
        $file = $this->test_dir . '/shared.json';

        $shared_params = [
            'file' => $file,
            'shared' => 1,
            'retry_count' => 2,
            'retry_wait_ms' => 1,
        ];

        $first_res_obj = Dj_App_File_Util::acquireLock($shared_params);

        $this->assertTrue($first_res_obj->isSuccess());

        $second_res_obj = Dj_App_File_Util::acquireLock($shared_params);

        $this->assertTrue($second_res_obj->isSuccess());

        $first_release_res_obj = Dj_App_File_Util::releaseLock($first_res_obj);

        $this->assertTrue($first_release_res_obj->isSuccess());

        $second_release_res_obj = Dj_App_File_Util::releaseLock($second_res_obj);

        $this->assertTrue($second_release_res_obj->isSuccess());
    }

    /**
     * Releasing twice, or releasing something that never held a lock, is quiet — a
     * caller's finally can run whatever happened inside the try.
     */
    public function testReleaseLockIsSafeToCallTwice() {
        $file = $this->test_dir . '/twice.json';
        $lock_params = [ 'file' => $file, ];

        $lock_res_obj = Dj_App_File_Util::acquireLock($lock_params);
        $first_release_res_obj = Dj_App_File_Util::releaseLock($lock_res_obj);

        $this->assertTrue($first_release_res_obj->isSuccess());

        $second_release_res_obj = Dj_App_File_Util::releaseLock($lock_res_obj);

        $this->assertTrue($second_release_res_obj->isError(), 'nothing was held, so nothing was released');

        $never_held_res_obj = new Dj_App_Result();
        $empty_release_res_obj = Dj_App_File_Util::releaseLock($never_held_res_obj);

        $this->assertTrue($empty_release_res_obj->isError());
    }

    /**
     * A refused lock says WHO holds it, so a log line names the holder instead of only
     * reporting that something was busy.
     */
    public function testAcquireLockReportsWhoHoldsABusyFile() {
        $file = $this->test_dir . '/owned.json';

        $first_data = [ 'operation' => 'first holder', ];

        $first_params = [
            'file' => $file,
            'data' => $first_data,
        ];

        $first_res_obj = Dj_App_File_Util::acquireLock($first_params);

        $this->assertTrue($first_res_obj->isSuccess());
        $this->assertStringContainsString('first holder', $first_res_obj->lock_owner);

        $second_params = [
            'file' => $file,
            'retry_count' => 2,
            'retry_wait_ms' => 1,
            'read_lock' => 1,
        ];

        $second_res_obj = Dj_App_File_Util::acquireLock($second_params);

        $this->assertTrue($second_res_obj->isError());

        $owner_rec = Dj_App_String_Util::jsonDecode($second_res_obj->lock_owner);

        $this->assertEquals('first holder', $owner_rec['data']['operation'], 'what the caller passed comes back under data');
        $this->assertEquals(getmypid(), $owner_rec['meta']['pid'], 'the system half is always there');
        $this->assertNotEmpty($owner_rec['meta']['taken_at']);

        $req_id = Dj_App_Util::reqId();

        $this->assertEquals($req_id, $owner_rec['meta']['req_id'], 'a stuck lock leads back to the request that took it');

        $release_res_obj = Dj_App_File_Util::releaseLock($first_res_obj);

        $this->assertTrue($release_res_obj->isSuccess());
    }

    /**
     * A later, shorter owner must not read back with the previous one's tail still on the
     * end of it.
     */
    public function testAcquireLockReplacesTheWholePreviousOwner() {
        $file = $this->test_dir . '/reused.json';

        $long_data = [ 'operation' => 'a considerably longer operation name than the one that follows it', ];

        $long_params = [
            'file' => $file,
            'data' => $long_data,
        ];

        $long_res_obj = Dj_App_File_Util::acquireLock($long_params);
        $long_release_res_obj = Dj_App_File_Util::releaseLock($long_res_obj);

        $this->assertTrue($long_release_res_obj->isSuccess());

        $short_data = [ 'operation' => 'short', ];

        $short_params = [
            'file' => $file,
            'data' => $short_data,
        ];

        $short_res_obj = Dj_App_File_Util::acquireLock($short_params);

        $this->assertTrue($short_res_obj->isSuccess());

        // Read it back while the short holder still HAS the lock, so what comes back is
        // the file as that holder left it.
        $busy_params = [
            'file' => $file,
            'retry_count' => 1,
            'retry_wait_ms' => 1,
            'read_lock' => 1,
        ];

        $reader_res_obj = Dj_App_File_Util::acquireLock($busy_params);

        $this->assertTrue($reader_res_obj->isError());

        $owner_rec = Dj_App_String_Util::jsonDecode($reader_res_obj->lock_owner);

        $this->assertEquals('short', $owner_rec['data']['operation'], 'the longer value left no tail behind');

        $short_release_res_obj = Dj_App_File_Util::releaseLock($short_res_obj);

        $this->assertTrue($short_release_res_obj->isSuccess());
    }

    /**
     * Recording the holder is several times the cost of taking the lock, so a caller that
     * wants nothing but mutual exclusion must not pay for it. Passing an empty array is
     * still asking, and gets the system half.
     */
    public function testAcquireLockOnlyRecordsTheHolderWhenAsked() {
        $file = $this->test_dir . '/quiet.json';
        $quiet_params = [ 'file' => $file, ];

        $quiet_res_obj = Dj_App_File_Util::acquireLock($quiet_params);

        $this->assertTrue($quiet_res_obj->isSuccess());
        $this->assertEmpty($quiet_res_obj->lock_owner, 'no data param means no owner was written');

        clearstatcache(true, $quiet_res_obj->lock_file);

        $this->assertEquals(0, filesize($quiet_res_obj->lock_file), 'the lock file was never written to');

        $quiet_release_res_obj = Dj_App_File_Util::releaseLock($quiet_res_obj);

        $this->assertTrue($quiet_release_res_obj->isSuccess());

        $bare_params = [
            'file' => $file,
            'data' => [],
        ];

        $bare_res_obj = Dj_App_File_Util::acquireLock($bare_params);

        $this->assertTrue($bare_res_obj->isSuccess());

        $owner_rec = Dj_App_String_Util::jsonDecode($bare_res_obj->lock_owner);

        $this->assertEquals(getmypid(), $owner_rec['meta']['pid'], 'an empty data array still asks for the system half');
        $this->assertEmpty($owner_rec['data']);

        $bare_release_res_obj = Dj_App_File_Util::releaseLock($bare_res_obj);

        $this->assertTrue($bare_release_res_obj->isSuccess());
    }

    /**
     * Without a file there is nothing to guard, and the caller is told rather than handed
     * a lock on a made-up name.
     */
    public function testAcquireLockRefusesAnEmptyFile() {
        $lock_params = [ 'file' => '', ];
        $lock_res_obj = Dj_App_File_Util::acquireLock($lock_params);

        $this->assertTrue($lock_res_obj->isError());
        $this->assertEquals(Dj_App_File_Util::CODE_LOCK_FAILED, $lock_res_obj->code());
        $this->assertEmpty($lock_res_obj->lock_handle);
    }
}
