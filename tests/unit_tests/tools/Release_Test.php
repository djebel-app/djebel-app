<?php

use PHPUnit\Framework\TestCase;

class Dj_App_Tool_Release_Test extends TestCase {
    /**
     * Pins which header field names the zip people download, for a plugin and for a theme.
     */
    public function testZipIsNamedAfterTheHeaderVersion()
    {
        $release_cases = [
            'a plugin' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_version: 1.2.3\n*/\n",
                'zip_name' => 'fixture-1.2.3.zip',
            ],
            'a theme' => [
                'type' => 'theme',
                'content' => "<?php\n/*\ndj_theme_name: Fixture\ndj_version: 1.2.3\n*/\n",
                'zip_name' => 'fixture-1.2.3.zip',
            ],
            'the stable version comes first' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_stable_version: 1.0.0\ndj_version: 1.2.3\n*/\n",
                'zip_name' => 'fixture-1.2.3.zip',
            ],
            'two numbers, one of them 0' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_version: 1.0\n*/\n",
                'zip_name' => 'fixture-1.0.zip',
            ],
            'a pre-release' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_version: 1.2.3-beta.1\n*/\n",
                'zip_name' => 'fixture-1.2.3-beta.1.zip',
            ],
            'a build number' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_version: 1.2.3+build.5\n*/\n",
                'zip_name' => 'fixture-1.2.3+build.5.zip',
            ],
        ];

        foreach ($release_cases as $case_name => $release_case) {
            $release_res = $this->runRelease($release_case);
            $zip_file = $release_res['build_dir'] . '/' . $release_case['zip_name'];

            $this->assertStringContainsString($zip_file . "\n", $release_res['output'], $case_name);
        }
    }

    /**
     * Pins that nothing is packaged without a real version number: the version goes into the zip's
     * name, where a slash can put the zip into another folder.
     */
    public function testBadHeaderVersionIsRefused()
    {
        $not_a_number_msg = 'dj_version in plugin.php must be a number such as 1.0.0';

        $release_cases = [
            'a word' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_version: latest\n*/\n",
                'error' => $not_a_number_msg,
            ],
            'a folder' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_version: ../../x\n*/\n",
                'error' => $not_a_number_msg,
            ],
            'a number, then a folder' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_version: 1.0/../../x\n*/\n",
                'error' => $not_a_number_msg,
            ],
            'one number' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_version: 1\n*/\n",
                'error' => $not_a_number_msg,
            ],
            'a space inside' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_version: 1.2.3 beta\n*/\n",
                'error' => $not_a_number_msg,
            ],
            'a Cyrillic letter' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_version: 1.0б\n*/\n",
                'error' => $not_a_number_msg,
            ],
            'a list' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_version: [1.0, 1.1]\n*/\n",
                'error' => $not_a_number_msg,
            ],
            'only the stable version' => [
                'content' => "<?php\n/*\ndj_plugin_name: Fixture\ndj_stable_version: 1.0.0\n*/\n",
                'error' => 'Could not find dj_version in plugin.php header',
            ],
            'a theme with no version' => [
                'type' => 'theme',
                'content' => "<?php\n/*\ndj_theme_name: Fixture\n*/\n",
                'error' => 'Could not find dj_version in index.php header',
            ],
            'no header' => [
                'content' => "<?php\necho 1;\n",
                'error' => 'Could not find a header in plugin.php',
            ],
            'no plugin.php' => [
                'file_name' => 'readme.txt',
                'content' => 'dj_version: 1.0.0',
                'error' => 'Could not read plugin.php',
            ],
        ];

        foreach ($release_cases as $case_name => $release_case) {
            $release_res = $this->runRelease($release_case);

            $this->assertSame(255, $release_res['exit_code'], $case_name);
            $this->assertStringContainsString($release_case['error'], $release_res['output'], $case_name);
            $this->assertStringNotContainsString('.zip', $release_res['output'], $case_name);
        }
    }

    /**
     * Writes a package of one file into a folder of its own and asks the tool, in a dry run, what
     * it would build from it.
     * @param array $params `content` of the file; `type`, plugin (default) or theme; `file_name`,
     *                      when it isn't the one that type needs
     * @return array `output`, errors included, `exit_code` and `build_dir`
     */
    private function runRelease($params)
    {
        $type = Dj_App_Util::getField('type', $params, 'plugin');
        $main_file_name = $type == 'theme' ? 'index.php' : 'plugin.php';
        $file_name = Dj_App_Util::getField('file_name', $params, $main_file_name);

        $temp_dir_opts = [
            'prefix' => 'dj_release',
            'ext' => '',
        ];

        $temp_dir = Dj_App_File_Util::generateTempFile($temp_dir_opts);
        $package_dir = $temp_dir . '/fixture';
        $build_dir = $temp_dir . '/build';
        $package_file = $package_dir . '/' . $file_name;
        $write_res = Dj_App_File_Util::write($package_file, $params['content']);
        $this->assertTrue($write_res->isSuccess(), "Failed to write the fixture: {$package_file}");

        $djebel_dir = dirname(__DIR__, 3);

        $release_cmd = [
            PHP_BINARY,
            $djebel_dir . '/tools/release.php',
            "--{$type}-dir={$package_dir}",
            "--build-dir={$build_dir}",
            '--dry-run',
        ];

        // Only the system's own programs are on this PATH, so the result doesn't depend on whether
        // this machine has the zip program: the zip is named before that is looked for.
        $child_env = [
            'PATH' => '/usr/bin:/bin',
            'HOME' => $temp_dir,
            'DJEBEL_APP_PRIVATE_DIR' => $temp_dir,
            'DJEBEL_APP_ERROR_LOGGING' => '0',
        ];

        $child_streams = [
            1 => [ 'pipe', 'w', ],
            2 => [ 'redirect', 1, ],
        ];

        $proc = proc_open($release_cmd, $child_streams, $pipes, null, $child_env);
        $this->assertIsResource($proc, 'the release tool started');

        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exit_code = proc_close($proc);

        $rmdir_res = Dj_App_File_Util::rmdir($temp_dir);
        $this->assertFalse($rmdir_res->isError(), 'the temp folder was removed');

        $release_res = [
            'output' => $output,
            'exit_code' => $exit_code,
            'build_dir' => $build_dir,
        ];

        return $release_res;
    }
}
