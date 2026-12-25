<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/tools/bundle.php';

class Dj_App_Tool_Bundle_Test extends TestCase {
    /**
     * Pins what a bundle lists for a site: each plugin by its id, with its name and version, from
     * the headers alone, so making a bundle runs no plugin's code. A folder with no main file and a
     * site plugin with no header stay off the list, while a system plugin may carry no header.
     */
    public function testPluginListComesFromTheHeadersAlone()
    {
        $site_dir_opts = [
            'prefix' => 'dj_bundle_site',
            'ext' => '',
        ];

        $site_dir = Dj_App_File_Util::generateTempFile($site_dir_opts);
        $site_plugin_src = "<?php\n/*\ndj_plugin_name: Site One\ndj_version: 2.1.0\ndj_plugin_id: named-site-one\n*/\n\nclass Dj_App_Test_Bundle_Site_Ran {}\n";

        $fixture_files = [
            $site_dir . '/dj-content/plugins/site-one/plugin.php' => $site_plugin_src,
            $site_dir . '/dj-content/plugins/no-header/plugin.php' => "<?php\n",
            $site_dir . '/dj-content/plugins/no-main-file/readme.md' => "no main file here\n",
            $site_dir . '/.ht_djebel/app/plugins/sys-one/plugin.php' => "<?php\n",
        ];

        foreach ($fixture_files as $fixture_file => $fixture_src) {
            $write_res = Dj_App_File_Util::write($fixture_file, $fixture_src);
            $this->assertTrue($write_res->isSuccess(), "Failed to write the fixture: {$fixture_file}");
        }

        $tool = new Djebel_Tool_Bundle();
        $plugins = $tool->getPluginList($site_dir);
        $listed_plugins = [];

        foreach ($plugins as $plugin) {
            $listed_plugins[$plugin['id']] = [ $plugin['name'], $plugin['version'], ];
        }

        $expected_plugins = [
            'named-site-one' => [ 'Site One', '2.1.0', ],
            'sys-one' => [ '', '1.0.0', ],
        ];

        $this->assertEquals($expected_plugins, $listed_plugins, 'each plugin by its id, with its name and version');
        $this->assertFalse(class_exists('Dj_App_Test_Bundle_Site_Ran', false), 'no plugin code ran');

        $rmdir_res = Dj_App_File_Util::rmdir($site_dir);
        $this->assertFalse($rmdir_res->isError(), 'the site fixture was removed');
    }
}
