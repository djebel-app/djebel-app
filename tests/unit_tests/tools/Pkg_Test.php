<?php

use PHPUnit\Framework\TestCase;

class Dj_App_Tool_Pkg_Test extends TestCase {
    /**
     * Pins the date and the commit a source zip says it was built from, for a build started from
     * another folder: a wrong commit sends whoever debugs that zip to code it doesn't hold.
     */
    public function testSourceZipNamesItsDateAndCommit()
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('the zip extension is needed to build a zip');
        }

        $temp_dir_opts = [
            'prefix' => 'dj_pkg',
            'ext' => '',
        ];

        $temp_dir = Dj_App_File_Util::generateTempFile($temp_dir_opts);
        $build_dir = $temp_dir . '/build';
        $git_program = $temp_dir . '/bin/git';
        $djebel_dir = dirname(__DIR__, 3);

        // Stands in for git, so the test needs neither git nor a repo: its commit id is the hash
        // of the folder it is asked about, the current one unless -C names another
        $git_code = '#!' . PHP_BINARY . "\n<?php\n"
            . "\$repo_dir = \$argv[1] == '-C' ? \$argv[2] : getcwd();\n"
            . "echo sha1(\$repo_dir), \"\\n\";\n";

        $write_res = Dj_App_File_Util::write($git_program, $git_code);
        $this->assertTrue($write_res->isSuccess(), "Failed to write the fixture: {$git_program}");
        $this->assertTrue(chmod($git_program, 0700), 'the git program can be started');

        $pkg_env = [
            'PATH' => $temp_dir . '/bin:/usr/bin:/bin',
            'DJEBEL_APP_TOOL_PKG_BUILD_DIR' => $build_dir,
            'DJEBEL_APP_PRIVATE_DIR' => $temp_dir,
            'DJEBEL_APP_ERROR_LOGGING' => '0',
        ];

        $pkg_cmd = 'cd ' . escapeshellarg($temp_dir) . ' && env';

        foreach ($pkg_env as $env_name => $env_val) {
            $pkg_cmd .= ' ' . $env_name . '=' . escapeshellarg($env_val);
        }

        $pkg_cmd .= ' ' . escapeshellarg(PHP_BINARY);
        $pkg_cmd .= ' ' . escapeshellarg($djebel_dir . '/tools/pkg.php') . ' --zip 2>&1';

        $output_lines = [];
        $exit_code = 1;
        exec($pkg_cmd, $output_lines, $exit_code);
        $output = implode("\n", $output_lines);

        $zip_files = glob($build_dir . '/*.zip');
        $zip_comment = '';

        if (!empty($zip_files)) {
            $zip = new ZipArchive();
            $open_res = $zip->open($zip_files[0]);
            $this->assertTrue($open_res, 'the zip opens');
            $zip_comment = $zip->getArchiveComment();
            $zip->close();
        }

        $rmdir_res = Dj_App_File_Util::rmdir($temp_dir);
        $this->assertFalse($rmdir_res->isError(), 'the temp folder was removed');

        $this->assertSame(0, $exit_code, $output);
        $this->assertStringNotContainsString('Warning', $output);

        // Created: Fri, 25 Dec 2026 11:57:04 +0000
        $this->assertMatchesRegularExpression('#^Created: \w+, \d+ \w+ \d{4} [\d:]+#m', $zip_comment);
        $this->assertStringContainsString('Git commit: ' . sha1($djebel_dir), $zip_comment);
    }
}
