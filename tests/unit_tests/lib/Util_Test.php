<?php

use PHPUnit\Framework\TestCase;

class Dj_App_Util_Test extends TestCase {
    private $result;
    
    public function setUp() : void {
    }

    public function tearDown() : void {
    }

    /**
     * Pins the run's id shared through DJEBEL_APP_REQ_ID both ways: an id a host put there before
     * the first ask is the one the framework answers with, and an id set later lands there too, so
     * code outside the framework reads the same id. The run's own id is put back afterwards.
     */
    public function testReqIdSharesTheIdThroughItsEnvVar()
    {
        // Captured above the try: the read resolves through a filter and can throw, and a
        // finally firing with this undefined would restore null over a live id.
        $saved_req_id = Dj_App_Util::reqId();

        try {
            $cleared_req_id = Dj_App_Util::reqId('');

            $this->assertEmpty($cleared_req_id, 'the run starts the test with no id');

            $is_host_set = Dj_App_Env::set(Dj_App_Util::REQ_ID_ENV_KEY, 'host_req_id');

            $this->assertTrue($is_host_set);

            $host_req_id = Dj_App_Util::reqId();

            $this->assertEquals('host_req_id', $host_req_id, 'a host id set before the first ask wins');

            $caller_req_id = Dj_App_Util::reqId('caller_req_id');

            $this->assertEquals('caller_req_id', $caller_req_id);

            $env_req_id = Dj_App_Env::getEnv(Dj_App_Util::REQ_ID_ENV_KEY);

            $this->assertEquals('caller_req_id', $env_req_id, 'a set id lands in the env var');
        } finally {
            $restored_req_id = Dj_App_Util::reqId($saved_req_id);

            $this->assertEquals($saved_req_id, $restored_req_id, 'the test id leaked out of the test');
        }
    }

    public function testinjectContent() {
        $buff = '<html><head></head><body></body></html>';
        $inject_content = '__CONTENT__';
        $exp_buff = "<html><head>$inject_content</head><body></body></html>";

        // must be injected after the tag
        $new_buff = Dj_App_Util::injectContent(
            $inject_content,
            $buff,
            '<head'
        );

        $this->assertEquals($exp_buff, $new_buff);

        // must be injected before the tag
        $inject_content = '__CONTENT__';
        $exp_buff = "<html><head>$inject_content</head><body></body></html>";

        $new_buff = Dj_App_Util::injectContent(
            $inject_content,
            $buff,
            '</head'
        );

        $this->assertEquals($exp_buff, $new_buff);
    }

    /**
     * Pins the page check that every rendered page goes through before content is injected: a
     * page is HTML by its <html, <head or <body, while a fragment, plain text or a value that is
     * not text is not.
     */
    public function testIsHtmlFindsAWholePage() {
        $is_page_html = Dj_App_Util::isHTML('<!DOCTYPE html><html><head></head><body></body></html>');

        $this->assertTrue($is_page_html, 'a page is HTML');

        $late_body_buff = str_repeat("\n", 2048) . '<body>Hi</body>';
        $is_late_body_html = Dj_App_Util::isHTML($late_body_buff);

        $this->assertTrue($is_late_body_html, '<body> past the first 1 KB is still found');

        $is_fragment_html = Dj_App_Util::isHTML('<p>Hi</p>');

        $this->assertFalse($is_fragment_html, 'a fragment is not a page');

        $is_text_html = Dj_App_Util::isHTML('Hello, this is plain text.');

        $this->assertFalse($is_text_html);

        $is_empty_html = Dj_App_Util::isHTML('');

        $this->assertFalse($is_empty_html);

        $list_buff = [ '<html>', ];
        $is_list_html = Dj_App_Util::isHTML($list_buff);

        $this->assertFalse($is_list_html, 'a value that is not text is not HTML');
    }

    /**
     * Pins any_tag, which a mail sender uses to decide whether a body it was given is HTML: any
     * tag in the window counts, a fragment included, while an address or a link in angle brackets
     * and a lone less-than sign do not, and nothing past len_bytes is read.
     */
    public function testIsHtmlAnyTagFindsATagAtTheStart() {
        $tag_params = [
            'len_bytes' => 100,
            'any_tag' => 1,
        ];

        $is_fragment_html = Dj_App_Util::isHTML('<p>Hi</p>', $tag_params);

        $this->assertTrue($is_fragment_html, 'a fragment counts');

        $is_break_html = Dj_App_Util::isHTML('Hello<br/>world', $tag_params);

        $this->assertTrue($is_break_html, 'a self-closing tag counts');

        $is_link_tag_html = Dj_App_Util::isHTML('<a href="https://example.com">Example</a>', $tag_params);

        $this->assertTrue($is_link_tag_html, 'a tag with attributes counts');

        $xhtml_buff = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" '
            . '"http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">' . "\n" . '<html>';

        $is_xhtml_html = Dj_App_Util::isHTML($xhtml_buff, $tag_params);

        $this->assertTrue($is_xhtml_html, 'a doctype counts, though <html> starts past byte 100');

        $is_comment_html = Dj_App_Util::isHTML('<!-- note --> text', $tag_params);

        $this->assertTrue($is_comment_html, 'a comment counts');

        $is_address_html = Dj_App_Util::isHTML('Write to John <john@example.com> today', $tag_params);

        $this->assertFalse($is_address_html, 'an address in angle brackets is not a tag');

        $is_url_html = Dj_App_Util::isHTML('See <https://example.com> for more', $tag_params);

        $this->assertFalse($is_url_html, 'a link in angle brackets is not a tag');

        $is_less_than_html = Dj_App_Util::isHTML('if a < b then c', $tag_params);

        $this->assertFalse($is_less_than_html, 'a lone less-than sign is not a tag');

        $late_tag_buff = str_repeat('a', 100) . '<p>Hi</p>';
        $is_late_tag_html = Dj_App_Util::isHTML($late_tag_buff, $tag_params);

        $this->assertFalse($is_late_tag_html, 'a tag past len_bytes is not read');

        $is_page_tag_html = Dj_App_Util::isHTML('<p>Hi</p>');

        $this->assertFalse($is_page_tag_html, 'without any_tag a fragment is still not a page');
    }

    /**
     * Pins len_bytes on the page check: it replaces both windows, so a page marker past it is not
     * read, and the same buffer is still a page without the key.
     */
    public function testIsHtmlLenBytesLimitsThePageCheck() {
        $late_html_buff = str_repeat(' ', 200) . '<html><body></body></html>';
        $len_params = [ 'len_bytes' => 100, ];

        $is_capped_html = Dj_App_Util::isHTML($late_html_buff, $len_params);

        $this->assertFalse($is_capped_html, 'a page marker past len_bytes is not read');

        $is_full_html = Dj_App_Util::isHTML($late_html_buff);

        $this->assertTrue($is_full_html, 'without len_bytes the page is found');
    }

    public function testReplaceTagContent()
    {
        // Test replacing existing content
        $buff = '<html><head><title>Old Title</title></head></html>';
        $new_buff = Dj_App_Util::replaceTagContent('title', 'New Title', $buff);
        $this->assertEquals('<html><head><title>New Title</title></head></html>', $new_buff);

        // Test with tag having attributes
        $buff = '<html><head><title class="main">Old Title</title></head></html>';
        $new_buff = Dj_App_Util::replaceTagContent('title', 'New Title', $buff);
        $this->assertEquals('<html><head><title class="main">New Title</title></head></html>', $new_buff);

        // Test adding new tag when not found
        $buff = '<html><head></head></html>';
        $new_buff = Dj_App_Util::replaceTagContent('title', 'Added Title', $buff);
        $this->assertEquals("<html><head><title>Added Title</title>\n</head></html>", $new_buff);

        // Test with tag passed with brackets
        $buff = '<html><head><title>Old Title</title></head></html>';
        $new_buff = Dj_App_Util::replaceTagContent('<title>', 'New Title', $buff);
        $this->assertEquals('<html><head><title>New Title</title></head></html>', $new_buff);

        // Test with empty buffer
        $new_buff = Dj_App_Util::replaceTagContent('title', 'New Title', '');
        $this->assertEmpty($new_buff);

        // Test with empty tag
        $buff = '<html><head><title>Old Title</title></head></html>';
        $new_buff = Dj_App_Util::replaceTagContent('', 'New Title', $buff);
        $this->assertEquals($buff, $new_buff);

        // Test with malformed HTML (no end tag)
        $buff = '<html><head><title>Old Title</head></html>';
        $new_buff = Dj_App_Util::replaceTagContent('title', 'New Title', $buff);
        $this->assertEquals($buff, $new_buff);

        // Test adding title tag specifically to head section
        $buff = '<html><head></head><body></body></html>';
        $new_buff = Dj_App_Util::replaceTagContent('title', 'New Title', $buff);
        
        $this->assertEquals('<html><head><title>New Title</title>' . "\n" . '</head><body></body></html>', $new_buff);

        // Test adding title when no head tag exists
        $buff = '<html><body></body></html>';
        $new_buff = Dj_App_Util::replaceTagContent('title', 'New Title', $buff);
        $this->assertEquals("<html><body></body></html>\n<title>New Title</title>", $new_buff);
    }

    public function testreplaceTagContent2()
    {
        $buff = <<<BUFF_EOF
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>aaaaaa</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="__theme_url__/css/style.css" />
</head>
<body class="dj-app-default-body">
    Content
</body>
</html>
BUFF_EOF;

        $new_title = 'test_dj_dir';
        $params['theme_url'] = 'https://djebel.com/test_dj_dir';
        $buff1 = Dj_App_Util::replaceTagContent('title', $new_title, $buff);
        $this->assertStringContainsString("<title>$new_title</title>", $buff1);

        $buff = <<<BUFF_EOF
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="____theme_uri____/css/style.css" />
</head>
<body class="dj-app-default-body">
    Content
</body>
</html>
BUFF_EOF;
        $buff2 = Dj_App_Util::replaceTagContent('title', $new_title, $buff); // auto add the tag
        $this->assertStringContainsString("<title>$new_title</title>", $buff2);
    }

    public function testreplaceMagicVars()
    {
        $buff = <<<BUFF_EOF
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>aaaaaa</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="__theme_url__/css/style.css" />
</head>
<body class="dj-app-default-body">
    Content
</body>
</html>
BUFF_EOF;

        $params['theme_dir'] = 'test_dj_dir';
        $params['theme_url'] = 'https://djebel.com/test_dj_dir';
        $buff = Dj_App_Util::replaceMagicVars($buff, $params);
        $this->assertStringContainsString($params['theme_url'], $buff);

        $buff = <<<BUFF_EOF
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>aaaaaa</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="____theme_uri____/css/style.css" />
    <link rel="stylesheet" href="____theme_url____/css/style2.css" />
    <link rel="stylesheet" href="____---theme_url____---/css/style3.css" />
</head>
<body class="dj-app-default-body">
    Content
</body>
</html>
BUFF_EOF;

        $buff = Dj_App_Util::cleanMagicVars($buff, $params);
        $this->assertStringContainsStringIgnoringCase('__theme_url__/css/style.css', $buff);
        $this->assertStringContainsStringIgnoringCase('__theme_url__/css/style2.css', $buff);
        $this->assertStringContainsStringIgnoringCase('__theme_url__/css/style3.css', $buff);
    }

    public function testReplaceMagicVarsThemeUrlVersionsExistingAsset()
    {
        $params = [
            'theme_dir' => DJEBEL_APP_TEST_DATA_DIR . '/theme',
            'theme_url' => 'https://djebel.example/theme',
        ];

        $buff = '<link href="__THEME_URL__/style.css">';
        $result = Dj_App_Util::replaceMagicVars($buff, $params);

        // The fixture exists → its URL carries a ?v=<filemtime> cache buster.
        $this->assertStringContainsString('https://djebel.example/theme/style.css?v=', $result);
        $this->assertStringNotContainsString('__THEME_URL__', $result);
    }

    public function testReplaceMagicVarsThemeUrlMissingAssetStaysUnversioned()
    {
        $params = [
            'theme_dir' => DJEBEL_APP_TEST_DATA_DIR . '/theme',
            'theme_url' => 'https://djebel.example/theme',
        ];

        $buff = '<img src="__THEME_URL__/missing.png">';
        $result = Dj_App_Util::replaceMagicVars($buff, $params);

        $this->assertStringContainsString('https://djebel.example/theme/missing.png', $result);
        $this->assertStringNotContainsString('missing.png?v=', $result);
    }

    public function testReplaceMagicVarsThemeUrlReplacesDuplicateRefs()
    {
        $params = [
            'theme_dir' => DJEBEL_APP_TEST_DATA_DIR . '/theme',
            'theme_url' => 'https://djebel.example/theme',
        ];

        $buff = '<link href="__THEME_URL__/style.css"><link href="__THEME_URL__/style.css">';
        $result = Dj_App_Util::replaceMagicVars($buff, $params);

        $this->assertEquals(2, substr_count($result, 'style.css?v='));
    }

    public function testReplaceMagicVarsWithoutMagicTokensReturnsUnchanged()
    {
        $buff = '<p>plain content</p>';
        $result = Dj_App_Util::replaceMagicVars($buff);

        $this->assertEquals($buff, $result);
    }

    public function testReplaceTags()
    {
        $tags = [
            'YYYY' => '2026',
            'MM' => '07',
            'DD' => '03',
        ];

        // {TAG} form
        $out = Dj_App_Util::replaceTags('data_{YYYY}-{MM}-{DD}.csv', $tags);
        $this->assertEquals('data_2026-07-03.csv', $out);

        // %%TAG%% form
        $out = Dj_App_Util::replaceTags('data_%%YYYY%%-%%MM%%-%%DD%%.csv', $tags);
        $this->assertEquals('data_2026-07-03.csv', $out);

        // both delimiter forms in one string, with a repeated tag
        $out = Dj_App_Util::replaceTags('{YYYY}/%%MM%%/x_{DD}-%%YYYY%%.csv', $tags);
        $this->assertEquals('2026/07/x_03-2026.csv', $out);

        // %TAG% form (single percent)
        $out = Dj_App_Util::replaceTags('data_%YYYY%-%MM%-%DD%.csv', $tags);
        $this->assertEquals('data_2026-07-03.csv', $out);

        // all three delimiter forms in one string
        $out = Dj_App_Util::replaceTags('{YYYY}/%%MM%%/%DD%.csv', $tags);
        $this->assertEquals('2026/07/03.csv', $out);

        // ORDER GUARD: %%TAG%% must be consumed before %TAG%, or the single-% form eats the
        // inner part and leaves a stray % on each side ('%2026%' instead of '2026').
        $out = Dj_App_Util::replaceTags('%%YYYY%%', $tags);
        $this->assertEquals('2026', $out);
        $out = Dj_App_Util::replaceTags('a_%%YYYY%%_b_%MM%_c', $tags);
        $this->assertEquals('a_2026_b_07_c', $out);

        // a lone % that isn't a known tag is left alone
        $out = Dj_App_Util::replaceTags('100% done in {YYYY}', $tags);
        $this->assertEquals('100% done in 2026', $out);

        // case-insensitive (str_ireplace) — a lowercase tag in the template still matches
        $out = Dj_App_Util::replaceTags('y={yyyy} m=%%mm%% d=%dd%', $tags);
        $this->assertEquals('y=2026 m=07 d=03', $out);

        // no matching tag -> buffer returned unchanged
        $out = Dj_App_Util::replaceTags('nothing here', $tags);
        $this->assertEquals('nothing here', $out);

        // empty tags -> buffer returned unchanged
        $out = Dj_App_Util::replaceTags('data_{YYYY}.csv', []);
        $this->assertEquals('data_{YYYY}.csv', $out);

        // empty buffer -> empty
        $out = Dj_App_Util::replaceTags('', $tags);
        $this->assertEmpty($out);
    }

    public function testIsEnabled()
    {
        // Test empty values - should return false
        $this->assertFalse(Dj_App_Util::isEnabled(''));
        $this->assertFalse(Dj_App_Util::isEnabled(null));
        $this->assertFalse(Dj_App_Util::isEnabled(0));
        $this->assertFalse(Dj_App_Util::isEnabled('0'));
        $this->assertFalse(Dj_App_Util::isEnabled(false));
        $this->assertFalse(Dj_App_Util::isEnabled([]));

        // Test boolean true - should return true
        $this->assertTrue(Dj_App_Util::isEnabled(true));

        // Test numeric values - positive numbers should return true
        $this->assertTrue(Dj_App_Util::isEnabled(1));
        $this->assertTrue(Dj_App_Util::isEnabled('1'));
        $this->assertTrue(Dj_App_Util::isEnabled(42));
        $this->assertTrue(Dj_App_Util::isEnabled('42'));
        $this->assertTrue(Dj_App_Util::isEnabled(1000));

        // Test numeric values - zero should return false
        $this->assertFalse(Dj_App_Util::isEnabled(0));
        $this->assertFalse(Dj_App_Util::isEnabled('0'));

        // Test string values - 'true' should return true (case insensitive)
        $this->assertTrue(Dj_App_Util::isEnabled('true'));
        $this->assertTrue(Dj_App_Util::isEnabled('TRUE'));
        $this->assertTrue(Dj_App_Util::isEnabled('True'));
        $this->assertTrue(Dj_App_Util::isEnabled('tRuE'));

        // Test string values - 'yes' should return true (case insensitive)
        $this->assertTrue(Dj_App_Util::isEnabled('yes'));
        $this->assertTrue(Dj_App_Util::isEnabled('YES'));
        $this->assertTrue(Dj_App_Util::isEnabled('Yes'));
        $this->assertTrue(Dj_App_Util::isEnabled('yEs'));

        // Test string values - 'on' should return true (case insensitive)
        $this->assertTrue(Dj_App_Util::isEnabled('on'));
        $this->assertTrue(Dj_App_Util::isEnabled('ON'));
        $this->assertTrue(Dj_App_Util::isEnabled('On'));
        $this->assertTrue(Dj_App_Util::isEnabled('oN'));

        // Test string values - 'enabled' should return true (case insensitive)
        $this->assertTrue(Dj_App_Util::isEnabled('enabled'));
        $this->assertTrue(Dj_App_Util::isEnabled('ENABLED'));
        $this->assertTrue(Dj_App_Util::isEnabled('Enabled'));
        $this->assertTrue(Dj_App_Util::isEnabled('eNaBlEd'));

        // Test other string values - should return false
        $this->assertFalse(Dj_App_Util::isEnabled('false'));
        $this->assertFalse(Dj_App_Util::isEnabled('no'));
        $this->assertFalse(Dj_App_Util::isEnabled('maybe'));
        $this->assertTrue(Dj_App_Util::isEnabled('enabled')); // now supported
        $this->assertFalse(Dj_App_Util::isEnabled('disabled'));

        // Test edge cases
        $this->assertTrue(Dj_App_Util::isEnabled('true ')); // trailing space - now trimmed
        $this->assertTrue(Dj_App_Util::isEnabled(' true')); // leading space - now trimmed
        $this->assertFalse(Dj_App_Util::isEnabled('truee')); // extra character
        $this->assertFalse(Dj_App_Util::isEnabled('yess')); // extra character
    }

    public function testIsDisabled()
    {
        // Test core disabled values - 0, false, 'no', boolean false
        $this->assertTrue(Dj_App_Util::isDisabled(0));           // numeric zero
        $this->assertTrue(Dj_App_Util::isDisabled('0'));         // string zero
        $this->assertTrue(Dj_App_Util::isDisabled(false));       // boolean false
        $this->assertTrue(Dj_App_Util::isDisabled('no'));        // string 'no'
        $this->assertTrue(Dj_App_Util::isDisabled('NO'));        // uppercase 'no'
        $this->assertTrue(Dj_App_Util::isDisabled('No'));        // mixed case 'no'

        // Test empty values - should return false: an empty value says nothing
        $this->assertFalse(Dj_App_Util::isDisabled('')); // empty string should NOT be disabled. Need specific value
        $this->assertFalse(Dj_App_Util::isDisabled(null));
        $this->assertFalse(Dj_App_Util::isDisabled([])); // array is not scalar, should be NOT disabled

        // Test boolean true - should return false
        $this->assertFalse(Dj_App_Util::isDisabled(true));

        // Test numeric values - positive numbers should return false
        $this->assertFalse(Dj_App_Util::isDisabled(1));
        $this->assertFalse(Dj_App_Util::isDisabled('1'));
        $this->assertFalse(Dj_App_Util::isDisabled(42));
        $this->assertFalse(Dj_App_Util::isDisabled('42'));
        $this->assertFalse(Dj_App_Util::isDisabled(1000));

        // Test string values - 'false' should return true (case insensitive)
        $this->assertTrue(Dj_App_Util::isDisabled('false'));
        $this->assertTrue(Dj_App_Util::isDisabled('FALSE'));
        $this->assertTrue(Dj_App_Util::isDisabled('False'));
        $this->assertTrue(Dj_App_Util::isDisabled('fAlSe'));

        // Test string values - 'off' should return true (case insensitive)
        $this->assertTrue(Dj_App_Util::isDisabled('off'));
        $this->assertTrue(Dj_App_Util::isDisabled('OFF'));
        $this->assertTrue(Dj_App_Util::isDisabled('Off'));
        $this->assertTrue(Dj_App_Util::isDisabled('oFf'));

        // Test string values - 'disabled' should return true (case insensitive)
        $this->assertTrue(Dj_App_Util::isDisabled('disabled'));
        $this->assertTrue(Dj_App_Util::isDisabled('DISABLED'));
        $this->assertTrue(Dj_App_Util::isDisabled('Disabled'));
        $this->assertTrue(Dj_App_Util::isDisabled('dIsAbLeD'));

        // Test other string values - should return false
        $this->assertFalse(Dj_App_Util::isDisabled('true'));
        $this->assertFalse(Dj_App_Util::isDisabled('yes'));
        $this->assertFalse(Dj_App_Util::isDisabled('on'));
        $this->assertFalse(Dj_App_Util::isDisabled('enabled'));
        $this->assertFalse(Dj_App_Util::isDisabled('maybe'));
        $this->assertFalse(Dj_App_Util::isDisabled('unknown'));

        // Test edge cases with whitespace
        $this->assertTrue(Dj_App_Util::isDisabled('false ')); // trailing space - now trimmed
        $this->assertTrue(Dj_App_Util::isDisabled(' false')); // leading space - now trimmed
        $this->assertTrue(Dj_App_Util::isDisabled('no ')); // trailing space - now trimmed
        $this->assertTrue(Dj_App_Util::isDisabled(' no')); // leading space - now trimmed
        $this->assertFalse(Dj_App_Util::isDisabled('falsee')); // extra character
        $this->assertFalse(Dj_App_Util::isDisabled('nno')); // extra character
    }

    /**
     * Test replaceMetaTagContent method - basic replacement functionality
     */
    public function testReplaceMetaTagContentBasicReplacement() {
        $html = '<!DOCTYPE html>
<html>
<head>
    <title>Test</title>
    <meta name="author" content="Old Author">
    <meta name="description" content="Test page">
</head>
<body></body>
</html>';

        $expected = '<!DOCTYPE html>
<html>
<head>
    <title>Test</title>
    <meta name="author" content="New Author">
    <meta name="description" content="Test page">
</head>
<body></body>
</html>';

        $result = Dj_App_Util::replaceMetaTagContent('author', 'New Author', $html);
        $this->assertEquals($expected, $result);
    }

    /**
     * Test replaceMetaTagContent method - adding new meta tag when it doesn't exist
     */
    public function testReplaceMetaTagContentAddNewTag() {
        $html = '<!DOCTYPE html>
<html>
<head>
    <title>Test</title>
    <meta charset="utf-8">
</head>
<body></body>
</html>';

        $result = Dj_App_Util::replaceMetaTagContent('keywords', 'php, web, development', $html);
        
        $this->assertStringContainsString('<meta name="keywords" content="php, web, development">', $result);
        $this->assertStringContainsString('<meta charset="utf-8">', $result);
    }

    /**
     * Test replaceMetaTagContent method - no change when content already matches
     */
    public function testReplaceMetaTagContentNoChangeNeeded() {
        $html = '<!DOCTYPE html>
<html>
<head>
    <title>Test</title>
    <meta name="author" content="John Doe">
</head>
<body></body>
</html>';

        $result = Dj_App_Util::replaceMetaTagContent('author', 'John Doe', $html);
        $this->assertEquals($html, $result);
    }

    /**
     * Test replaceMetaTagContent method - special characters are properly encoded
     */
    public function testReplaceMetaTagContentSpecialCharacters() {
        $html = '<!DOCTYPE html>
<html>
<head>
    <title>Test</title>
    <meta name="description" content="Old description">
</head>
<body></body>
</html>';

        $special_content = 'A "quoted" description & special chars <script>';
        $result = Dj_App_Util::replaceMetaTagContent('description', $special_content, $html);
        
        $this->assertStringContainsString('&quot;', $result);
        $this->assertStringContainsString('&amp;', $result);
        $this->assertStringContainsString('&lt;', $result);
    }

    /**
     * Test replaceMetaTagContent method - non-HTML content returns unchanged
     */
    public function testReplaceMetaTagContentNonHtmlContent() {
        $text = 'This is just plain text without any HTML tags';
        $result = Dj_App_Util::replaceMetaTagContent('author', 'John Doe', $text);
        $this->assertEquals($text, $result);
    }

    /**
     * Test replaceMetaTagContent method - HTML without head section returns unchanged
     */
    public function testReplaceMetaTagContentNoHeadSection() {
        $html = '<html><body><h1>No Head Tag</h1></body></html>';
        $result = Dj_App_Util::replaceMetaTagContent('author', 'John Doe', $html);
        $this->assertEquals($html, $result);
    }

    /**
     * Test replaceMetaTagContent method - complex attributes are preserved
     */
    public function testReplaceMetaTagContentComplexAttributes() {
        $html = '<!DOCTYPE html>
<html>
<head>
    <title>Test</title>
    <meta name="description" content="Old description" property="og:description" data-test="value">
</head>
<body></body>
</html>';

        $result = Dj_App_Util::replaceMetaTagContent('description', 'New description', $html);
        
        $this->assertStringContainsString('property="og:description"', $result);
        $this->assertStringContainsString('data-test="value"', $result);
        $this->assertStringContainsString('content="New description"', $result);
    }

    /**
     * Test replaceMetaTagContent method - empty inputs
     */
    public function testReplaceMetaTagContentEmptyInputs() {
        $html = '<!DOCTYPE html><html><head><title>Test</title></head><body></body></html>';
        
        // Empty tag name
        $result1 = Dj_App_Util::replaceMetaTagContent('', 'content', $html);
        $this->assertEquals($html, $result1);
        
        // Empty buffer
        $result2 = Dj_App_Util::replaceMetaTagContent('author', 'content', '');
        $this->assertEmpty($result2);
    }

    /**
     * Test replaceSystemVars method - various scenarios for system variable replacement
     */
    public function testReplaceSystemVars() {
        // Test with empty/null values
        $this->assertEmpty(Dj_App_Config::replaceSystemVars(''));
        $this->assertEquals(null, Dj_App_Config::replaceSystemVars(null));
        $this->assertEquals(0, Dj_App_Config::replaceSystemVars(0));
        
        // Test with non-scalar values
        $this->assertEquals([], Dj_App_Config::replaceSystemVars([]));
        $this->assertEquals((object)[], Dj_App_Config::replaceSystemVars((object)[]));
        
        // Test with values without system variables
        $this->assertEquals('plain text', Dj_App_Config::replaceSystemVars('plain text'));
        $this->assertEquals('text with {brackets}', Dj_App_Config::replaceSystemVars('text with {brackets}'));
        $this->assertEquals('text with {other_var}', Dj_App_Config::replaceSystemVars('text with {other_var}'));
        
        // Test with {home} variable
        $home = Dj_App_Config::replaceSystemVars('{home}');
        $this->assertEquals($home, Dj_App_Config::replaceSystemVars('{home}'));
        $this->assertEquals("Path: $home", Dj_App_Config::replaceSystemVars('Path: {home}'));
        $this->assertEquals("$home/path/to/file", Dj_App_Config::replaceSystemVars('{home}/path/to/file'));
        
        // Test with {user_home} variable
        $this->assertEquals($home, Dj_App_Config::replaceSystemVars('{user_home}'));
        $this->assertEquals("User home: $home", Dj_App_Config::replaceSystemVars('User home: {user_home}'));
        
        // Test case sensitivity
        $this->assertEquals($home, Dj_App_Config::replaceSystemVars('{HOME}'));
        $this->assertEquals($home, Dj_App_Config::replaceSystemVars('{Home}'));
        $this->assertEquals($home, Dj_App_Config::replaceSystemVars('{USER_HOME}'));
        
        // Test mixed content with system variables
        $this->assertEquals("Config: $home/config.ini", Dj_App_Config::replaceSystemVars('Config: {home}/config.ini'));
        $this->assertEquals("$home/docs and $home/src", Dj_App_Config::replaceSystemVars('{home}/docs and {user_home}/src'));
        
        // Test with options parameter (should be ignored as per current implementation)
        $this->assertEquals($home, Dj_App_Config::replaceSystemVars('{home}', ['some_option' => 'value']));
        
        // Test with complex string containing multiple system variables
        $complex_string = "Project structure:\n- {home}/src\n- {user_home}/docs\n- {home}/tests";
        $expected = "Project structure:\n- $home/src\n- $home/docs\n- $home/tests";
        $this->assertEquals($expected, Dj_App_Config::replaceSystemVars($complex_string));
    }

    /**
     * Test addSlash method with different flag combinations
     */
    public function testAddSlash() {
        // Test empty URL
        $this->assertEquals('/', Dj_App_Util::addSlash(''));
        $this->assertEquals('/', Dj_App_Util::addSlash(null));
        
        // Test FLAG_TRAILING (default)
        $this->assertEquals('path/', Dj_App_Util::addSlash('path'));
        $this->assertEquals('path/', Dj_App_Util::addSlash('path/'));
        $this->assertEquals('/path/', Dj_App_Util::addSlash('/path'));
        $this->assertEquals('/path/', Dj_App_Util::addSlash('/path/'));
        
        // Test FLAG_LEADING
        $this->assertEquals('/path', Dj_App_Util::addSlash('path', Dj_App_Util::FLAG_LEADING));
        $this->assertEquals('/path', Dj_App_Util::addSlash('/path', Dj_App_Util::FLAG_LEADING));
        $this->assertEquals('/path/', Dj_App_Util::addSlash('path/', Dj_App_Util::FLAG_LEADING));
        $this->assertEquals('/path/', Dj_App_Util::addSlash('/path/', Dj_App_Util::FLAG_LEADING));
        
        // Test FLAG_BOTH
        $this->assertEquals('/path/', Dj_App_Util::addSlash('path', Dj_App_Util::FLAG_BOTH));
        $this->assertEquals('/path/', Dj_App_Util::addSlash('/path', Dj_App_Util::FLAG_BOTH));
        $this->assertEquals('/path/', Dj_App_Util::addSlash('path/', Dj_App_Util::FLAG_BOTH));
        $this->assertEquals('/path/', Dj_App_Util::addSlash('/path/', Dj_App_Util::FLAG_BOTH));
        
        // Test single slash
        $this->assertEquals('/', Dj_App_Util::addSlash('/'));
        $this->assertEquals('/', Dj_App_Util::addSlash('/', Dj_App_Util::FLAG_LEADING));
        $this->assertEquals('/', Dj_App_Util::addSlash('/', Dj_App_Util::FLAG_BOTH));
        
        // Test empty flags
        $this->assertEquals('path', Dj_App_Util::addSlash('path', 0));
        $this->assertEquals('/', Dj_App_Util::addSlash('', 0));
    }

    /**
     * Test removeSlash method with different flag combinations
     */
    public function testRemoveSlash() {
        // Test empty URL
        $this->assertEmpty(Dj_App_Util::removeSlash(''));
        $this->assertEmpty(Dj_App_Util::removeSlash(null));
        
        // Test FLAG_TRAILING (default)
        $this->assertEquals('path', Dj_App_Util::removeSlash('path'));
        $this->assertEquals('path', Dj_App_Util::removeSlash('path/'));
        $this->assertEquals('/path', Dj_App_Util::removeSlash('/path'));
        $this->assertEquals('/path', Dj_App_Util::removeSlash('/path/'));
        
        // Test FLAG_LEADING
        $this->assertEquals('path', Dj_App_Util::removeSlash('path', Dj_App_Util::FLAG_LEADING));
        $this->assertEquals('path', Dj_App_Util::removeSlash('/path', Dj_App_Util::FLAG_LEADING));
        $this->assertEquals('path/', Dj_App_Util::removeSlash('path/', Dj_App_Util::FLAG_LEADING));
        $this->assertEquals('path/', Dj_App_Util::removeSlash('/path/', Dj_App_Util::FLAG_LEADING));
        
        // Test FLAG_BOTH
        $this->assertEquals('path', Dj_App_Util::removeSlash('path', Dj_App_Util::FLAG_BOTH));
        $this->assertEquals('path', Dj_App_Util::removeSlash('/path', Dj_App_Util::FLAG_BOTH));
        $this->assertEquals('path', Dj_App_Util::removeSlash('path/', Dj_App_Util::FLAG_BOTH));
        $this->assertEquals('path', Dj_App_Util::removeSlash('/path/', Dj_App_Util::FLAG_BOTH));
        
        // Test single slash
        $this->assertEmpty(Dj_App_Util::removeSlash('/'));
        $this->assertEmpty(Dj_App_Util::removeSlash('/', Dj_App_Util::FLAG_LEADING));
        $this->assertEmpty(Dj_App_Util::removeSlash('/', Dj_App_Util::FLAG_BOTH));
        
        // Test empty flags
        $this->assertEquals('path', Dj_App_Util::removeSlash('path', 0));
        $this->assertEmpty(Dj_App_Util::removeSlash('', 0));
        
        // Test multiple slashes (removes all consecutive slashes)
        $this->assertEquals('path', Dj_App_Util::removeSlash('path///', Dj_App_Util::FLAG_TRAILING));
        $this->assertEquals('path///', Dj_App_Util::removeSlash('///path///', Dj_App_Util::FLAG_LEADING));
        $this->assertEquals('path', Dj_App_Util::removeSlash('///path///', Dj_App_Util::FLAG_BOTH));
    }

    /**
     * Test getCoreCacheDir method - basic functionality
     */
    public function testGetCoreCacheDir() {
        // Test basic cache directory
        $cache_dir = Dj_App_Util::getCoreCacheDir();
        $this->assertNotEmpty($cache_dir);
        $this->assertStringEndsWith('/cache', $cache_dir);
        
        // Test with plugin parameter
        $plugin_cache_dir = Dj_App_Util::getCoreCacheDir(['plugin' => 'test-plugin']);
        $this->assertNotEmpty($plugin_cache_dir);
        $this->assertStringEndsWith('/cache/plugins/test-plugin', $plugin_cache_dir);
        
        // Test with different plugin names
        $plugin_cache_dir2 = Dj_App_Util::getCoreCacheDir(['plugin' => 'my-awesome-plugin']);
        $this->assertStringEndsWith('/cache/plugins/my-awesome-plugin', $plugin_cache_dir2);
        
        // Test with empty parameters
        $empty_cache_dir = Dj_App_Util::getCoreCacheDir([]);
        $this->assertEquals($cache_dir, $empty_cache_dir);
        
        // Test with null parameters
        $null_cache_dir = Dj_App_Util::getCoreCacheDir(null);
        $this->assertEquals($cache_dir, $null_cache_dir);
    }

    /**
     * Test getCoreTempDir method - basic functionality
     */
    public function testGetCoreTempDir() {
        // Test basic temp directory
        $temp_dir = Dj_App_Util::getCoreTempDir();
        $this->assertNotEmpty($temp_dir);
        $this->assertStringEndsWith('/tmp', $temp_dir);
        
        // Test with plugin parameter
        $plugin_temp_dir = Dj_App_Util::getCoreTempDir(['plugin' => 'test-plugin']);
        $this->assertNotEmpty($plugin_temp_dir);
        $this->assertStringEndsWith('/tmp/plugins/test-plugin', $plugin_temp_dir);
        
        // Test with different plugin names
        $plugin_temp_dir2 = Dj_App_Util::getCoreTempDir(['plugin' => 'my-awesome-plugin']);
        $this->assertStringEndsWith('/tmp/plugins/my-awesome-plugin', $plugin_temp_dir2);
        
        // Test with empty parameters
        $empty_temp_dir = Dj_App_Util::getCoreTempDir([]);
        $this->assertEquals($temp_dir, $empty_temp_dir);
        
        // Test with null parameters
        $null_temp_dir = Dj_App_Util::getCoreTempDir(null);
        $this->assertEquals($temp_dir, $null_temp_dir);
    }

    /**
     * Test getCoreCacheDir method - plugin name formatting
     */
    public function testGetCoreCacheDirPluginFormatting() {
        // Test with spaces and special characters
        $plugin_cache_dir = Dj_App_Util::getCoreCacheDir(['plugin' => 'My Awesome Plugin!']);
        $this->assertStringEndsWith('/cache/plugins/my_awesome_plugin', $plugin_cache_dir);
        
        // Test with uppercase
        $plugin_cache_dir2 = Dj_App_Util::getCoreCacheDir(['plugin' => 'UPPERCASE_PLUGIN']);
        $this->assertStringEndsWith('/cache/plugins/uppercase_plugin', $plugin_cache_dir2);
        
        // Test with numbers
        $plugin_cache_dir3 = Dj_App_Util::getCoreCacheDir(['plugin' => 'plugin123']);
        $this->assertStringEndsWith('/cache/plugins/plugin123', $plugin_cache_dir3);
    }

    /**
     * Test getCoreTempDir method - plugin name formatting
     */
    public function testGetCoreTempDirPluginFormatting() {
        // Test with spaces and special characters
        $plugin_temp_dir = Dj_App_Util::getCoreTempDir(['plugin' => 'My Awesome Plugin!']);
        $this->assertStringEndsWith('/tmp/plugins/my_awesome_plugin', $plugin_temp_dir);
        
        // Test with uppercase
        $plugin_temp_dir2 = Dj_App_Util::getCoreTempDir(['plugin' => 'UPPERCASE_PLUGIN']);
        $this->assertStringEndsWith('/tmp/plugins/uppercase_plugin', $plugin_temp_dir2);
        
        // Test with numbers
        $plugin_temp_dir3 = Dj_App_Util::getCoreTempDir(['plugin' => 'plugin123']);
        $this->assertStringEndsWith('/tmp/plugins/plugin123', $plugin_temp_dir3);
    }

    /**
     * Test getCoreCacheDir method - consistency with getCorePrivateDataDir
     */
    public function testGetCoreCacheDirConsistency() {
        // Both should use the same base directory
        $cache_dir = Dj_App_Util::getCoreCacheDir();
        $data_dir = Dj_App_Util::getCorePrivateDataDir();
        
        $this->assertStringContainsString('/cache', $cache_dir);
        $this->assertStringContainsString('/data', $data_dir);
        
        // Both should have the same base path structure
        $cache_base = dirname($cache_dir);
        $data_base = dirname($data_dir);
        $this->assertEquals($cache_base, $data_base);
    }

    /**
     * Test getCoreTempDir method - consistency with other directory methods
     */
    public function testGetCoreTempDirConsistency() {
        // Temp dir should use the same base directory as other methods
        $temp_dir = Dj_App_Util::getCoreTempDir();
        $cache_dir = Dj_App_Util::getCoreCacheDir();
        
        $this->assertStringContainsString('/tmp', $temp_dir);
        $this->assertStringContainsString('/cache', $cache_dir);
        
        // Both should have the same base path structure
        $temp_base = dirname($temp_dir);
        $cache_base = dirname($cache_dir);
        $this->assertEquals($temp_base, $cache_base);
    }

    /**
     * Test getContentDirUrl method - basic functionality
     */
    public function testGetContentDirUrl() {
        // Test basic content directory URL
        $content_url = Dj_App_Util::getContentDirUrl();

        $this->assertNotEmpty($content_url);
        $this->assertStringContainsString('dj-content', $content_url);

        // Should not have trailing slash
        $this->assertStringEndsNotWith('/', $content_url);

        // Should be a valid URL format (carries a protocol, or is rooted at /)
        $is_absolute = (strpos($content_url, 'http') === 0) || (strpos($content_url, '/') === 0);

        $this->assertTrue($is_absolute, 'Content URL should be a valid URL format');
    }

    /**
     * Test getContentDirUrl method - URL structure
     */
    public function testGetContentDirUrlStructure() {
        $content_url = Dj_App_Util::getContentDirUrl();

        // Should contain the content directory name
        $content_dir_name = Dj_App_Util::getContentDirName();
        $this->assertStringContainsString($content_dir_name, $content_url);

        // Should end with content directory name (no trailing slash)
        $this->assertStringEndsWith($content_dir_name, $content_url);

        // Should not contain double slashes (except in protocol)
        $url_without_protocol = preg_replace('#^https?://#', '', $content_url);
        $this->assertStringNotContainsString('//', $url_without_protocol);
    }

    /**
     * Test getContentDirUrl method - consistency across calls (caching)
     */
    public function testGetContentDirUrlCaching() {
        // Multiple calls should return the same value (tests static caching)
        $url1 = Dj_App_Util::getContentDirUrl();
        $url2 = Dj_App_Util::getContentDirUrl();
        $url3 = Dj_App_Util::getContentDirUrl();

        $this->assertEquals($url1, $url2);
        $this->assertEquals($url2, $url3);
        $this->assertEquals($url1, $url3);
    }

    /**
     * Test getContentUrl method - no context is the content dir itself
     */
    public function testGetContentUrl() {
        $content_url = Dj_App_Util::getContentUrl();

        $this->assertNotEmpty($content_url);
        $this->assertStringEndsWith('/dj-content', $content_url);
        $this->assertStringEndsNotWith('/', $content_url);
    }

    /**
     * Test getContentUrl method - plugin context
     */
    public function testGetContentUrlWithPlugin() {
        $content_url = Dj_App_Util::getContentUrl([ 'plugin' => 'djebel-login', ]);

        $this->assertStringEndsWith('/dj-content/plugins/djebel-login', $content_url);
    }

    /**
     * Test getContentUrl method - theme context
     */
    public function testGetContentUrlWithTheme() {
        $content_url = Dj_App_Util::getContentUrl([ 'theme' => 'djebel-clear', ]);

        $this->assertStringEndsWith('/dj-content/themes/djebel-clear', $content_url);
    }

    /**
     * Test getContentUrl method - the slug is sanitized, so a traversal attempt
     * can never climb out of the plugins/themes dir.
     */
    public function testGetContentUrlSanitizesSlug() {
        $content_url = Dj_App_Util::getContentUrl([ 'plugin' => '../../etc', ]);

        $this->assertStringNotContainsString('..', $content_url);
        $this->assertStringEndsWith('/dj-content/plugins/etc', $content_url);

        $content_url = Dj_App_Util::getContentUrl([ 'theme' => 'My Theme', ]);
        $this->assertStringEndsWith('/dj-content/themes/my_theme', $content_url);
    }

    /**
     * Test getContentUrl method - getContentDirUrl forwards to it, so the two agree
     */
    public function testGetContentDirUrlForwardsToGetContentUrl() {
        $content_dir_url = Dj_App_Util::getContentDirUrl();
        $content_url = Dj_App_Util::getContentUrl();

        $this->assertEquals($content_dir_url, $content_url);
    }

    /**
     * Test formatSlug method - basic functionality
     */
    public function testFormatSlug() {
        // Test basic slug formatting
        $this->assertEquals('my-awesome-plugin', Dj_App_String_Util::formatSlug('My Awesome Plugin!'));
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('test_plugin'));
        $this->assertEquals('uppercase-plugin', Dj_App_String_Util::formatSlug('UPPERCASE_PLUGIN'));
        $this->assertEquals('plugin123', Dj_App_String_Util::formatSlug('plugin123'));
        
        // Test with special characters
        $this->assertEquals('my-awesome-plugin', Dj_App_String_Util::formatSlug('My Awesome Plugin!'));
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('test-plugin'));
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('test_plugin'));
        
        // Test with spaces
        $this->assertEquals('my-awesome-plugin', Dj_App_String_Util::formatSlug('My Awesome Plugin'));
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('Test Plugin'));
        
        // Test with numbers
        $this->assertEquals('plugin-123', Dj_App_String_Util::formatSlug('Plugin 123'));
        $this->assertEquals('plugin123', Dj_App_String_Util::formatSlug('Plugin123'));
    }

    /**
     * Test formatSlug method - comparison with formatStringId
     */
    public function testFormatSlugVsFormatStringId() {
        $input = 'My Awesome Plugin!';
        
        // formatSlug should use dashes
        $slug = Dj_App_String_Util::formatSlug($input);
        $this->assertEquals('my-awesome-plugin', $slug);
        
        // formatStringId should use underscores by default
        $id = Dj_App_String_Util::formatStringId($input);
        $this->assertEquals('my_awesome_plugin', $id);
        
        // formatStringId with FORMAT_CONVERT_TO_DASHES should match formatSlug
        $id_with_dashes = Dj_App_String_Util::formatStringId($input, Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES);
        $this->assertEquals($slug, $id_with_dashes);
    }

    /**
     * Test formatSlug method - edge cases
     */
    public function testFormatSlugEdgeCases() {
        // Test empty input
        $this->assertEmpty(Dj_App_String_Util::formatSlug(''));
        $this->assertEmpty(Dj_App_String_Util::formatSlug(null));

        // Test with only special characters
        $this->assertEmpty(Dj_App_String_Util::formatSlug('!!!'));
        $this->assertEmpty(Dj_App_String_Util::formatSlug('   '));
        
        // Test with mixed dashes and underscores
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('test_plugin'));
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('test-plugin'));
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('test_-plugin'));
        
        // Test with multiple consecutive special characters
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('test___plugin'));
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('test---plugin'));
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('test_-_plugin'));
    }

    /**
     * Test formatSlug method - with custom flags
     */
    public function testFormatSlugWithFlags() {
        $input = 'My Awesome Plugin!';
        
        // Test with KEEP_CASE flag
        $slug_keep_case = Dj_App_String_Util::formatSlug($input, Dj_App_String_Util::KEEP_CASE);
        $this->assertEquals('My-Awesome-Plugin', $slug_keep_case);
        
        // Test with UPPERCASE flag
        $slug_upper = Dj_App_String_Util::formatSlug($input, Dj_App_String_Util::UPPERCASE);
        $this->assertEquals('MY-AWESOME-PLUGIN', $slug_upper);
        
        // Test with ALLOW_DOT flag
        $slug_with_dots = Dj_App_String_Util::formatSlug('My.Awesome.Plugin', Dj_App_String_Util::ALLOW_DOT);
        $this->assertEquals('my-awesome-plugin', $slug_with_dots);
    }

    /**
     * Test formatSlug method - dots should always be converted to dashes
     */
    public function testFormatSlugConvertsDotsToDashes() {
        // Test basic dot conversion
        $this->assertEquals('my-awesome-plugin', Dj_App_String_Util::formatSlug('My.Awesome.Plugin'));
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('test.plugin'));
        $this->assertEquals('my-awesome-plugin', Dj_App_String_Util::formatSlug('my.awesome.plugin'));

        // Test with mixed separators
        $this->assertEquals('my-awesome-plugin', Dj_App_String_Util::formatSlug('my.awesome_plugin'));
        $this->assertEquals('my-awesome-plugin', Dj_App_String_Util::formatSlug('my_awesome.plugin'));
        $this->assertEquals('my-awesome-plugin', Dj_App_String_Util::formatSlug('my.awesome-plugin'));

        // Test with multiple consecutive dots
        $this->assertEquals('my-awesome-plugin', Dj_App_String_Util::formatSlug('my..awesome...plugin'));
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('test....plugin'));

        // Test with dots and other special characters
        $this->assertEquals('my-awesome-plugin', Dj_App_String_Util::formatSlug('My.Awesome.Plugin!'));
        $this->assertEquals('test-plugin', Dj_App_String_Util::formatSlug('Test.Plugin@#$'));
    }

    /**
     * Test trim method with extra characters - string parameter
     */
    public function testTrimWithExtraCharsString() {
        // Test trimming brackets with string parameter
        $this->assertEquals('value', Dj_App_String_Util::trim('[value]', '[]'));
        $this->assertEquals('value', Dj_App_String_Util::trim(' [value] ', '[]'));
        $this->assertEquals('value', Dj_App_String_Util::trim('[[value]]', '[]'));

        // Test trimming custom characters
        $this->assertEquals('hello', Dj_App_String_Util::trim('***hello***', '*'));
        $this->assertEquals('test', Dj_App_String_Util::trim('##test##', '#'));
        $this->assertEquals('data', Dj_App_String_Util::trim(' ___data___ ', '_'));

        // Test trimming multiple custom characters
        $this->assertEquals('value', Dj_App_String_Util::trim('<>value<>', '<>'));
        $this->assertEquals('text', Dj_App_String_Util::trim('{}text{}', '{}'));
    }

    /**
     * Test trim method with extra characters - array parameter
     */
    public function testTrimWithExtraCharsArray() {
        // Test trimming with array of characters
        $this->assertEquals('value', Dj_App_String_Util::trim('[value]', ['[', ']']));
        $this->assertEquals('value', Dj_App_String_Util::trim(' <value> ', ['<', '>']));
        $this->assertEquals('test', Dj_App_String_Util::trim('***test***', ['*']));

        // Test with multiple characters in array
        $this->assertEquals('data', Dj_App_String_Util::trim('{[data]}', ['{', '}', '[', ']']));
        $this->assertEquals('hello', Dj_App_String_Util::trim('##__hello__##', ['#', '_']));
    }

    /**
     * Test trim method with extra characters - array of strings
     */
    public function testTrimWithExtraCharsArrayOfStrings() {
        // Test trimming array of strings with extra chars
        $input = ['[value1]', ' [value2] ', '[[value3]]'];
        $expected = ['value1', 'value2', 'value3'];
        $this->assertEquals($expected, Dj_App_String_Util::trim($input, '[]'));

        // Test with different extra chars
        $input2 = ['***item1***', '##item2##', ' ___item3___ '];
        $result = Dj_App_String_Util::trim($input2, '*#_');
        $this->assertEquals(['item1', 'item2', 'item3'], $result);
    }

    /**
     * Test trim method with extra characters - edge cases
     */
    public function testTrimWithExtraCharsEdgeCases() {
        // Test with empty extra chars
        $this->assertEquals('value', Dj_App_String_Util::trim(' value ', ''));
        $this->assertEquals('value', Dj_App_String_Util::trim(' value ', []));

        // Test with empty string
        $this->assertEmpty(Dj_App_String_Util::trim('', '[]'));
        $this->assertEmpty(Dj_App_String_Util::trim('   ', '[]'));

        // Test when no extra chars to trim
        $this->assertEquals('value', Dj_App_String_Util::trim('value', '[]'));
        $this->assertEquals('value', Dj_App_String_Util::trim(' value ', '*'));

        // Test with only extra chars
        $this->assertEmpty(Dj_App_String_Util::trim('[[[', '[]'));
        $this->assertEmpty(Dj_App_String_Util::trim('***', '*'));
    }

    /**
     * Pins that the parsed header comes back under its own key. The data bag also carries this
     * method's own timing, so a caller taking the whole bag gets an internal mixed into the meta.
     */
    public function testExtractMetaInfoCarriesMetaUnderItsOwnKey() {
        $meta_text = "dj_plugin_name: Demo\ndj_version: 1.0.0";
        $res_obj = Dj_App_Util::extractMetaInfo($meta_text);

        $meta_info = $res_obj->meta_info;

        $this->assertEquals('Demo', $meta_info['dj_plugin_name'], 'the header fields are under the key');
        $this->assertEquals('1.0.0', $meta_info['dj_version']);
        $this->assertArrayNotHasKey('exec_time', $meta_info, 'the timing stays out of the meta');

        $whole_bag = $res_obj->data();

        $this->assertArrayHasKey('exec_time', $whole_bag, 'the bag still carries it, which is why the key exists');
    }

    /**
     * Test extractMetaInfo method - parsing array notation
     */
    public function testExtractMetaInfoArrayNotation() {
        // Test basic array notation with brackets
        $meta_text = "tags: [php, web, development]\ncategory: general";
        $result = Dj_App_Util::extractMetaInfo($meta_text);

        $this->assertTrue($result->status());
        $meta = $result->data();
        $this->assertIsArray($meta['tags']);
        $this->assertEquals(['php', 'web', 'development'], $meta['tags']);
        $this->assertEquals('general', $meta['category']);
    }

    /**
     * Test extractMetaInfo method - array with spaces
     */
    public function testExtractMetaInfoArrayWithSpaces() {
        $meta_text = "tags: [framework, web development, testing]\nauthor: system";
        $result = Dj_App_Util::extractMetaInfo($meta_text);

        $this->assertTrue($result->status());
        $meta = $result->data();
        $this->assertIsArray($meta['tags']);
        $this->assertEquals(['framework', 'web development', 'testing'], $meta['tags']);
    }

    /**
     * Test extractMetaInfo method - multiple arrays
     */
    public function testExtractMetaInfoMultipleArrays() {
        $meta_text = "tags: [php, javascript]\nrelated_faqs: [faq-001, faq-002, faq-003]\nstatus: active";
        $result = Dj_App_Util::extractMetaInfo($meta_text);

        $this->assertTrue($result->status());
        $meta = $result->data();
        $this->assertIsArray($meta['tags']);
        $this->assertEquals(['php', 'javascript'], $meta['tags']);
        $this->assertIsArray($meta['related_faqs']);
        $this->assertEquals(['faq-001', 'faq-002', 'faq-003'], $meta['related_faqs']);
        $this->assertEquals('active', $meta['status']);
    }

    /**
     * Test extractMetaInfo method - empty array
     */
    public function testExtractMetaInfoEmptyArray() {
        $meta_text = "tags: []\nstatus: active";
        $result = Dj_App_Util::extractMetaInfo($meta_text);

        $this->assertTrue($result->status());
        $meta = $result->data();
        $this->assertIsArray($meta['tags']);
        $this->assertEmpty($meta['tags']);
        $this->assertEquals('active', $meta['status']);
    }

    /**
     * Test extractMetaInfo method - single item array
     */
    public function testExtractMetaInfoSingleItemArray() {
        $meta_text = "tags: [single-tag]\ncategory: test";
        $result = Dj_App_Util::extractMetaInfo($meta_text);

        $this->assertTrue($result->status());
        $meta = $result->data();
        $this->assertIsArray($meta['tags']);
        $this->assertEquals(['single-tag'], $meta['tags']);
    }

    /**
     * Test extractMetaInfo method - array with extra whitespace
     */
    public function testExtractMetaInfoArrayExtraWhitespace() {
        $meta_text = "tags: [  php  ,   web   ,  development  ]\nstatus: active";
        $result = Dj_App_Util::extractMetaInfo($meta_text);

        $this->assertTrue($result->status());
        $meta = $result->data();
        $this->assertIsArray($meta['tags']);
        $this->assertEquals(['php', 'web', 'development'], $meta['tags']);
    }

    /**
     * Test extractMetaInfo method - array with quotes
     */
    public function testExtractMetaInfoArrayWithQuotes() {
        $meta_text = "tags: ['php', \"web\", 'development']\nstatus: active";
        $result = Dj_App_Util::extractMetaInfo($meta_text);

        $this->assertTrue($result->status());
        $meta = $result->data();
        $this->assertIsArray($meta['tags']);
        $this->assertEquals(['php', 'web', 'development'], $meta['tags']);
        $this->assertEquals('active', $meta['status']);
    }

    /**
     * Test extractMetaInfo method - mixed array and scalar values
     */
    public function testExtractMetaInfoMixedArrayAndScalar() {
        $meta_text = <<<META
title: My Plugin
version: 1.0.0
tags: [plugin, utility, helper]
author: John Doe
keywords: [php, framework]
status: active
META;
        $result = Dj_App_Util::extractMetaInfo($meta_text);

        $this->assertTrue($result->status());
        $meta = $result->data();

        // Scalar values
        $this->assertEquals('My Plugin', $meta['title']);
        $this->assertEquals('1.0.0', $meta['version']);
        $this->assertEquals('John Doe', $meta['author']);
        $this->assertEquals('active', $meta['status']);

        // Array values
        $this->assertIsArray($meta['tags']);
        $this->assertEquals(['plugin', 'utility', 'helper'], $meta['tags']);
        $this->assertIsArray($meta['keywords']);
        $this->assertEquals(['php', 'framework'], $meta['keywords']);
    }

    /**
     * Pins that dj_plugin_name and dj_theme_name decide the type and keep their names in the result,
     * and that the same field without the prefix decides nothing.
     */
    public function testExtractMetaInfoTypeComesFromPrefixedNames() {
        $type_cases = [
            'dj_plugin_name: Djebel Example' => 'plugin',
            'dj_theme_name: Djebel Example' => 'theme',
            'plugin_name: Djebel Example' => '',
            'theme_name: Djebel Example' => '',
        ];

        foreach ($type_cases as $meta_text => $expected_type) {
            $res_obj = Dj_App_Util::extractMetaInfo($meta_text);

            $this->assertEquals($expected_type, $res_obj->meta_info['type'], $meta_text);
        }

        $res_obj = Dj_App_Util::extractMetaInfo('dj_requires_php: 7.4');
        $this->assertEquals('7.4', $res_obj->dj_requires_php, 'a field keeps its dj_ name');
    }

    /**
     * Pins that only a whole value in brackets is a list. A bracket anywhere else is part of the
     * text, so a title such as "[200~ when I paste?" stays the title instead of turning into an
     * array, and a closing bracket at the end of text is kept rather than cut off.
     */
    public function testExtractMetaInfoBracketInsideTextStaysText() {
        $meta_text = <<<META
title: Why do I see 00~ or [200~ when I paste?
summary: See note [1]
heading: [Guide] How to paste
label: Close the tag]
unclosed_list: [a, b
tags: [paste, ssh]
META;
        $res_obj = Dj_App_Util::extractMetaInfo($meta_text);

        $this->assertTrue($res_obj->isSuccess(), 'the header parses');

        $meta_info = $res_obj->meta_info;

        $this->assertSame('Why do I see 00~ or [200~ when I paste?', $meta_info['title'], 'a [ inside a title stays text');
        $this->assertSame('See note [1]', $meta_info['summary'], 'text that ends in ] keeps its bracket');
        $this->assertSame('[Guide] How to paste', $meta_info['heading'], 'a value that only opens with [ is text');
        $this->assertSame('Close the tag]', $meta_info['label'], 'a lone ] at the end is not cut off');
        $this->assertSame('[a, b', $meta_info['unclosed_list'], 'a list with no closing ] is text');
        $this->assertSame(['paste', 'ssh'], $meta_info['tags'], 'a whole value in brackets is still a list');
    }

    public function testSerializeScalar()
    {
        $data = 'test string';
        $serialized = Dj_App_Util::serialize($data);
        $this->assertNotFalse($serialized);
        $this->assertStringContainsString('test string', $serialized);
    }

    public function testSerializeArray()
    {
        $data = ['key1' => 'value1', 'key2' => 'value2'];
        $serialized = Dj_App_Util::serialize($data);
        $this->assertNotFalse($serialized);
        $unserialized = @unserialize($serialized);
        $this->assertEquals($data, $unserialized);
    }

    public function testSerializeObject()
    {
        $obj = new stdClass();
        $obj->name = 'test';
        $obj->value = 123;

        $serialized = Dj_App_Util::serialize($obj);
        $this->assertNotFalse($serialized);

        // Should be converted to array
        $unserialized = @unserialize($serialized);
        $this->assertIsArray($unserialized);
        $this->assertEquals('test', $unserialized['name']);
        $this->assertEquals(123, $unserialized['value']);
    }

    public function testSerializeNestedObject()
    {
        $inner = new stdClass();
        $inner->value = 'inner';

        $outer = new stdClass();
        $outer->inner = $inner;
        $outer->name = 'outer';

        $serialized = Dj_App_Util::serialize($outer);
        $this->assertNotFalse($serialized);

        $unserialized = @unserialize($serialized);
        $this->assertIsArray($unserialized);
        $this->assertIsArray($unserialized['inner']);
        $this->assertEquals('inner', $unserialized['inner']['value']);
    }

    public function testUnserializeValidData()
    {
        $data = ['test' => 'value', 'number' => 42];
        $serialized = serialize($data);

        $result = Dj_App_Util::unserialize($serialized);
        $this->assertEquals($data, $result);
    }

    public function testUnserializeInvalidData()
    {
        // Empty string
        $result = Dj_App_Util::unserialize('');
        $this->assertFalse($result);

        // Not a string
        $result = Dj_App_Util::unserialize([]);
        $this->assertFalse($result);

        // Invalid serialized data
        $result = Dj_App_Util::unserialize('invalid data');
        $this->assertFalse($result);
    }

    public function testUnserializeRejectsObject()
    {
        $obj = new stdClass();
        $obj->name = 'test';
        $serialized = serialize($obj);

        // Should reject serialized objects
        $result = Dj_App_Util::unserialize($serialized);
        $this->assertFalse($result);
    }

    public function testUnserializeRejectsCustomClass()
    {
        // Simulate serialized custom class (C: notation)
        $serialized = 'C:8:"stdClass":0:{}';

        $result = Dj_App_Util::unserialize($serialized);
        $this->assertFalse($result);
    }

    public function testUnserializeAcceptsArrays()
    {
        $data = ['a' => 1, 'b' => 2];
        $serialized = serialize($data);

        $result = Dj_App_Util::unserialize($serialized);
        $this->assertEquals($data, $result);
    }

    public function testUnserializeAcceptsScalars()
    {
        // String
        $result = Dj_App_Util::unserialize(serialize('test'));
        $this->assertEquals('test', $result);

        // Integer
        $result = Dj_App_Util::unserialize(serialize(42));
        $this->assertEquals(42, $result);

        // Boolean
        $result = Dj_App_Util::unserialize(serialize(true));
        $this->assertTrue($result);
    }

    /**
     * An object deep in the value still fails the whole value.
     */
    public function testUnserializeRejectsAnObjectDeepInTheValue()
    {
        $padding = str_repeat('x', 100);
        $serialized = 'a:2:{s:7:"padding";s:100:"' . $padding . '";s:4:"item";O:8:"stdClass":0:{}}';

        $result = Dj_App_Util::unserialize($serialized);

        $this->assertFalse($result);
    }

    /**
     * Pins that an object right at the start of an array fails the whole value, the same as one
     * further in.
     */
    public function testUnserializeRejectsAnObjectNearTheStart()
    {
        $result = Dj_App_Util::unserialize('a:1:{i:0;O:8:"stdClass":0:{}}');

        $this->assertFalse($result);
    }

    /**
     * Pins that plain text holding "o:" or "c:" decodes: those letters turn up in ordinary labels,
     * notes, Windows folder names and array keys.
     */
    public function testUnserializeKeepsTextThatLooksLikeAnObjectMarker()
    {
        $data_cases = [
            'Info: hello',
            [ 'note' => 'abc:def', ],
            [ 'dir' => 'C:\dir', ],
            [ 'topic: x' => 1, ],
        ];

        foreach ($data_cases as $data) {
            $serialized = serialize($data);
            $result = Dj_App_Util::unserialize($serialized);

            $this->assertSame($data, $result);
        }
    }

    /**
     * A value whose references loop back on themselves fails instead of being walked forever.
     */
    public function testUnserializeRejectsAReferenceLoop()
    {
        $result = Dj_App_Util::unserialize('a:1:{i:0;R:1;}');

        $this->assertFalse($result);
    }

    /**
     * A reference that repeats a value without looping still decodes, so the loop check costs
     * plain data nothing.
     */
    public function testUnserializeKeepsARepeatedReference()
    {
        $result = Dj_App_Util::unserialize('a:2:{i:0;a:1:{i:0;i:1;}i:1;R:2;}');

        $this->assertSame([ [ 1, ], [ 1, ], ], $result);
    }

    /**
     * Arrays nested several levels deep decode unchanged; looking for objects must not cost plain
     * data anything.
     */
    public function testUnserializeKeepsNestedArrays()
    {
        $data = [
            'level1' => [ 'level2' => [ 'level3' => [ 'value' => 'deep', ], ], ],
            'list' => [ 1, 2, 3, ],
        ];

        $serialized = serialize($data);
        $result = Dj_App_Util::unserialize($serialized);

        $this->assertSame($data, $result);
    }

    /**
     * Test data() method - basic set and get functionality
     */
    public function testDataBasicSetAndGet()
    {
        // Set and get a simple value
        Dj_App_Util::data('test_key', 'test_value');
        $this->assertEquals('test_value', Dj_App_Util::data('test_key'));

        // Set and get numeric value
        Dj_App_Util::data('number', 42);
        $this->assertEquals(42, Dj_App_Util::data('number'));

        // Set and get array
        $array_data = ['a' => 1, 'b' => 2];
        Dj_App_Util::data('array_key', $array_data);
        $this->assertEquals($array_data, Dj_App_Util::data('array_key'));

        // Get non-existent key
        $this->assertEquals('', Dj_App_Util::data('non_existent_key'));

        // Clean up
        Dj_App_Util::data('test_key', null);
        Dj_App_Util::data('number', null);
        Dj_App_Util::data('array_key', null);
    }

    /**
     * Test data() method - delete functionality
     */
    public function testDataDelete()
    {
        // Set a value
        Dj_App_Util::data('delete_test', 'value');
        $this->assertEquals('value', Dj_App_Util::data('delete_test'));

        // Delete the value by passing null
        Dj_App_Util::data('delete_test', null);
        $this->assertEquals('', Dj_App_Util::data('delete_test'));
    }

    /**
     * Test data() method - array merge behavior (NEW FUNCTIONALITY)
     */
    public function testDataArrayMerge()
    {
        // Set initial array
        Dj_App_Util::data('page_data', ['title' => 'Test Page', 'author' => 'John']);
        $result = Dj_App_Util::data('page_data');
        $this->assertEquals(['title' => 'Test Page', 'author' => 'John'], $result);

        // Add more data - should merge
        Dj_App_Util::data('page_data', ['meta_keywords' => 'seo, php']);
        $result = Dj_App_Util::data('page_data');
        $this->assertEquals([
            'title' => 'Test Page',
            'author' => 'John',
            'meta_keywords' => 'seo, php'
        ], $result);

        // Add even more data - should merge again
        Dj_App_Util::data('page_data', ['meta_description' => 'A test page']);
        $result = Dj_App_Util::data('page_data');
        $this->assertEquals([
            'title' => 'Test Page',
            'author' => 'John',
            'meta_keywords' => 'seo, php',
            'meta_description' => 'A test page'
        ], $result);

        // Clean up
        Dj_App_Util::data('page_data', null);
    }

    /**
     * Test data() method - array merge with overlapping keys
     */
    public function testDataArrayMergeOverlapping()
    {
        // Set initial array
        Dj_App_Util::data('config', ['db' => 'mysql', 'port' => 3306]);
        $result = Dj_App_Util::data('config');
        $this->assertEquals(['db' => 'mysql', 'port' => 3306], $result);

        // Update with overlapping key - should merge and override
        Dj_App_Util::data('config', ['port' => 5432, 'host' => 'localhost']);
        $result = Dj_App_Util::data('config');
        $this->assertEquals([
            'db' => 'mysql',
            'port' => 5432,       // Updated from 3306
            'host' => 'localhost'  // New key
        ], $result);

        // Clean up
        Dj_App_Util::data('config', null);
    }

    /**
     * Test data() method - non-array values don't merge, they replace
     */
    public function testDataNonArrayNoMerge()
    {
        // Set a string value
        Dj_App_Util::data('simple', 'first value');
        $this->assertEquals('first value', Dj_App_Util::data('simple'));

        // Set another string value - should replace, not merge
        Dj_App_Util::data('simple', 'second value');
        $this->assertEquals('second value', Dj_App_Util::data('simple'));

        // Set a number - should replace
        Dj_App_Util::data('simple', 123);
        $this->assertEquals(123, Dj_App_Util::data('simple'));

        // Clean up
        Dj_App_Util::data('simple', null);
    }

    /**
     * Test data() method - array value replacing non-array value
     */
    public function testDataArrayReplacingNonArray()
    {
        // Set a string value
        Dj_App_Util::data('mixed', 'string value');
        $this->assertEquals('string value', Dj_App_Util::data('mixed'));

        // Set an array - should replace the string
        Dj_App_Util::data('mixed', ['key' => 'value']);
        $this->assertEquals(['key' => 'value'], Dj_App_Util::data('mixed'));

        // Clean up
        Dj_App_Util::data('mixed', null);
    }

    /**
     * Test data() method - non-array value replacing array value
     */
    public function testDataNonArrayReplacingArray()
    {
        // Set an array
        Dj_App_Util::data('mixed', ['a' => 1, 'b' => 2]);
        $this->assertEquals(['a' => 1, 'b' => 2], Dj_App_Util::data('mixed'));

        // Set a string - should replace the array
        Dj_App_Util::data('mixed', 'simple string');
        $this->assertEquals('simple string', Dj_App_Util::data('mixed'));

        // Clean up
        Dj_App_Util::data('mixed', null);
    }

    /**
     * Test setData() method - basic set and get functionality
     */
    public function testSetDataBasic()
    {
        // Set and get a simple value
        Dj_App_Util::setData('test_key', 'test_value');
        $this->assertEquals('test_value', Dj_App_Util::data('test_key'));

        // Set and get array
        $array_data = ['x' => 10, 'y' => 20];
        Dj_App_Util::setData('coords', $array_data);
        $this->assertEquals($array_data, Dj_App_Util::data('coords'));

        // Clean up
        Dj_App_Util::data('test_key', null);
        Dj_App_Util::data('coords', null);
    }

    /**
     * Test setData() method - always replaces, never merges
     */
    public function testSetDataAlwaysReplaces()
    {
        // Set initial array
        Dj_App_Util::setData('data', ['title' => 'First', 'author' => 'John']);
        $this->assertEquals(['title' => 'First', 'author' => 'John'], Dj_App_Util::data('data'));

        // Use setData again - should REPLACE, not merge
        Dj_App_Util::setData('data', ['title' => 'Second']);
        $result = Dj_App_Util::data('data');
        $this->assertEquals(['title' => 'Second'], $result);
        $this->assertArrayNotHasKey('author', $result); // Previous key should be gone

        // Clean up
        Dj_App_Util::data('data', null);
    }

    /**
     * Test setData() method - contrast with data() merge behavior
     */
    public function testSetDataVsDataMerge()
    {
        // Start with data() - should merge
        Dj_App_Util::data('comparison', ['a' => 1, 'b' => 2]);
        Dj_App_Util::data('comparison', ['c' => 3]);
        $result = Dj_App_Util::data('comparison');
        $this->assertEquals(['a' => 1, 'b' => 2, 'c' => 3], $result);

        // Now use setData() - should replace everything
        Dj_App_Util::setData('comparison', ['x' => 100]);
        $result = Dj_App_Util::data('comparison');
        $this->assertEquals(['x' => 100], $result);
        $this->assertArrayNotHasKey('a', $result);
        $this->assertArrayNotHasKey('b', $result);
        $this->assertArrayNotHasKey('c', $result);

        // Clean up
        Dj_App_Util::data('comparison', null);
    }

    /**
     * Test data() and setData() - real world plugin scenario
     */
    public function testDataRealWorldPluginScenario()
    {
        // Plugin 1: djebel-static-content sets initial page data
        Dj_App_Util::data('djebel_page_data', [
            'meta_title' => 'My Page',
            'meta_description' => 'Page description',
            'meta_keywords' => 'php, web'
        ]);

        // Plugin 2: another plugin adds more metadata (should merge)
        Dj_App_Util::data('djebel_page_data', [
            'author' => 'John Doe',
            'publish_date' => '2025-01-01'
        ]);

        // Plugin 3: SEO plugin reads all merged data
        $page_data = Dj_App_Util::data('djebel_page_data');
        $this->assertEquals([
            'meta_title' => 'My Page',
            'meta_description' => 'Page description',
            'meta_keywords' => 'php, web',
            'author' => 'John Doe',
            'publish_date' => '2025-01-01'
        ], $page_data);

        // Clean up for next request using setData
        Dj_App_Util::setData('djebel_page_data', []);
        $this->assertEquals([], Dj_App_Util::data('djebel_page_data'));

        // Final clean up
        Dj_App_Util::data('djebel_page_data', null);
    }

    /**
     * Test data() method - empty array merge
     */
    public function testDataEmptyArrayMerge()
    {
        // Set initial array
        Dj_App_Util::data('test_empty', ['a' => 1]);

        // Merge with empty array
        Dj_App_Util::data('test_empty', []);
        $result = Dj_App_Util::data('test_empty');
        $this->assertEquals(['a' => 1], $result); // Should remain unchanged

        // Clean up
        Dj_App_Util::data('test_empty', null);
    }

    /**
     * Test setData() method - returns the value that was set
     */
    public function testSetDataReturnValue()
    {
        $data = ['key' => 'value'];
        $return_value = Dj_App_Util::setData('return_test', $data);
        $this->assertEquals($data, $return_value);
        $this->assertEquals($data, Dj_App_Util::data('return_test'));

        // Clean up
        Dj_App_Util::data('return_test', null);
    }

    /**
     * Test data() method - returns merged value when setting
     */
    public function testDataReturnsMergedValue()
    {
        // Set initial data
        Dj_App_Util::data('merge_return', ['a' => 1]);

        // Merge and check return value
        $return_value = Dj_App_Util::data('merge_return', ['b' => 2]);
        $this->assertEquals(['a' => 1, 'b' => 2], $return_value);

        // Clean up
        Dj_App_Util::data('merge_return', null);
    }

    public function testConvertArrayToDataAttrBasic() {
        $input = [ 'id' => '123', 'action' => 'delete', ];
        $result = Dj_App_Util::convertArrayToDataAttr($input);

        $this->assertStringContainsString("data-id='123'", $result);
        $this->assertStringContainsString("data-action='delete'", $result);
    }

    public function testConvertArrayToDataAttrWithUnderscores() {
        $input = [ 'user_id' => '456', 'post_type' => 'article', ];
        $result = Dj_App_Util::convertArrayToDataAttr($input);

        $this->assertStringContainsString("data-user-id='456'", $result);
        $this->assertStringContainsString("data-post-type='article'", $result);
    }

    public function testConvertArrayToDataAttrEmpty() {
        $result = Dj_App_Util::convertArrayToDataAttr([]);
        $this->assertEmpty($result);

        $result = Dj_App_Util::convertArrayToDataAttr(null);
        $this->assertEmpty($result);
    }

    public function testConvertArrayToDataAttrSpecialChars() {
        $input = [ 'message' => 'Hello "World" & <script>', ];
        $result = Dj_App_Util::convertArrayToDataAttr($input);

        $this->assertStringContainsString('data-message=', $result);
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('&quot;', $result);
    }

    /**
     * The attribute is wrapped in single quotes, so a single quote in the VALUE
     * must come back escaped — otherwise it would close the attribute early and
     * whatever followed would be read as markup.
     */
    public function testConvertArrayToDataAttrEscapesSingleQuote() {
        $input = [ 'title' => "it's onclick='alert(1)'", ];
        $result = Dj_App_Util::convertArrayToDataAttr($input);

        $this->assertStringContainsString('&#039;', $result);
        $this->assertStringNotContainsString("it's", $result);
        $this->assertStringNotContainsString("onclick='alert(1)'", $result);
    }

    public function testConvertArrayToDataAttrMultiple() {
        $input = [
            'id' => '789',
            'name' => 'test',
            'enabled' => '1',
        ];
        $result = Dj_App_Util::convertArrayToDataAttr($input);

        $this->assertStringContainsString("data-id='789'", $result);
        $this->assertStringContainsString("data-name='test'", $result);
        $this->assertStringContainsString("data-enabled='1'", $result);
    }

    public function testConvertArrayToDataAttrNonArray() {
        $result = Dj_App_Util::convertArrayToDataAttr('not an array');
        $this->assertEmpty($result);

        $result = Dj_App_Util::convertArrayToDataAttr(123);
        $this->assertEmpty($result);
    }

    public function testToArrayWithScalar()
    {
        $result = Dj_App_Util::toArray('abc');
        $this->assertEquals(['abc'], $result);
    }

    public function testToArrayWithEmpty()
    {
        $result = Dj_App_Util::toArray('');
        $this->assertEmpty($result);
    }

    public function testToArrayWithNestedArray()
    {
        $data = [
            'name' => 'slavi',
            'tags' => ['a', 'b'],
        ];

        $result = Dj_App_Util::toArray($data);

        $this->assertEquals(['slavi'], $result['name']);
        $this->assertEquals([['a'], ['b']], $result['tags']);
    }

    public function testToArrayWithObjectPublicProps()
    {
        $data = new stdClass();
        $data->name = 'slavi';
        $data->nested = new stdClass();
        $data->nested->id = 42;

        $result = Dj_App_Util::toArray($data);

        $this->assertEquals(['slavi'], $result['name']);
        $this->assertEquals([42], $result['nested']['id']);
    }

    public function testToArraySkipsCallableProps()
    {
        $data = new stdClass();
        $data->name = 'slavi';
        $data->cb = 'strlen';

        $result = Dj_App_Util::toArray($data);

        $this->assertArrayNotHasKey('cb', $result);
        $this->assertEquals(['slavi'], $result['name']);
    }

    public function testToArrayWithCircularObjectCompletes()
    {
        // A self-referencing object must bottom out via the depth cap, not hang.
        $data = new stdClass();
        $data->name = 'slavi';
        $data->self = $data;

        $result = Dj_App_Util::toArray($data);

        $this->assertEquals(['slavi'], $result['name']);
        $this->assertIsArray($result['self']);
    }

    public function testGetCorePrivateDirBaseUnchangedWithoutParams()
    {
        $base = Dj_App_Util::getCorePrivateDir();

        $this->assertNotEmpty($base);
        // Cached — a second no-param call returns the same base.
        $this->assertEquals($base, Dj_App_Util::getCorePrivateDir());
    }

    public function testGetCorePrivateDirAppSubAppendsUnderApp()
    {
        $base = Dj_App_Util::getCorePrivateDir();
        $lib_dir = Dj_App_Util::getCorePrivateDir(['app' => 'lib']);
        $plugins_dir = Dj_App_Util::getCorePrivateDir(['app' => 'plugins']);

        $this->assertEquals($base . '/app/lib', $lib_dir);
        $this->assertEquals($base . '/app/plugins', $plugins_dir);
    }

    public function testGetCorePrivateDirAppSubSanitizesTraversal()
    {
        $base = Dj_App_Util::getCorePrivateDir();
        $dir = Dj_App_Util::getCorePrivateDir(['app' => '../../etc']);

        // formatStringId strips traversal — the result can never escape base/app.
        $this->assertStringNotContainsString('..', $dir);
        $this->assertStringStartsWith($base . '/app/', $dir);
    }

    public static function interceptAppExit($ctx)
    {
        throw new Exception('dj_app_exit_intercepted');
    }

    /**
     * die() smart params: the 2nd arg may carry the args array instead of a title;
     * the error page still fully renders with the default title.
     */
    public function testDieAcceptsArgsArrayAsSecondParam()
    {
        Dj_App_Hooks::addAction('app.exit', ['Dj_App_Util_Test', 'interceptAppExit']);
        ob_start();

        $buff = '';
        $exit_msg = '';

        try {
            $die_args = [
                'code' => 404,
            ];

            Dj_App_Util::die('Smart param die test content', $die_args);
        } catch (Exception $e) {
            $exit_msg = $e->getMessage();
        } finally {
            $buff = ob_get_clean();
            Dj_App_Hooks::removeAction('app.exit', ['Dj_App_Util_Test', 'interceptAppExit']);

            $req_obj = Dj_App_Request::getInstance();
            $req_obj->resetContentOutput();
        }

        $this->assertEquals('dj_app_exit_intercepted', $exit_msg);
        $this->assertStringContainsString('Smart param die test content', $buff);
        $this->assertStringContainsString('Application Error', $buff);
        $this->assertStringContainsString('</html>', $buff);
    }

    public function testGetFieldExactHitAndDefault()
    {
        $params = [ 'name' => 'oterm', 'count' => '3', ];

        $this->assertEquals('oterm', Dj_App_Util::getField('name', $params));
        $this->assertEquals('missing', Dj_App_Util::getField('nope', $params, 'missing'));
        $this->assertEquals('', Dj_App_Util::getField('', $params));
        $this->assertEquals('', Dj_App_Util::getField('name', []));
    }

    public function testGetFieldAliases()
    {
        $params = [ 'out' => '/tmp/x', ];

        $this->assertEquals('/tmp/x', Dj_App_Util::getField('file|out', $params));
        $this->assertEquals('/tmp/x', Dj_App_Util::getField('file,out', $params));
        $this->assertEquals('/tmp/x', Dj_App_Util::getField([ 'file', 'out', ], $params));
    }

    public function testGetFieldDashUnderscoreBothDirections()
    {
        $underscored_params = [ 'verify_email' => 'yes', ];
        $dashed_params = [ 'verify-email' => 'yes', ];
        $collapsed_params = [ 'newline' => 'yes', ];

        $this->assertEquals('yes', Dj_App_Util::getField('verify-email', $underscored_params));
        $this->assertEquals('yes', Dj_App_Util::getField('verify_email', $dashed_params));
        $this->assertEquals('yes', Dj_App_Util::getField('new_line', $collapsed_params));
        $this->assertEquals('yes', Dj_App_Util::getField('new-line', $collapsed_params));
    }

    public function testGetFieldNestedData()
    {
        $params = [ 'data' => [ 'city' => 'Sofia', ], ];

        $this->assertEquals('Sofia', Dj_App_Util::getField('city', $params));
    }

    public function testGetFieldCasting()
    {
        $params = [ 'age' => '42', 'tags' => 'one', 'neg' => '-7', ];

        $this->assertSame(42, Dj_App_Util::getField('age', $params, 0));
        $this->assertSame([ 'one', ], Dj_App_Util::getField('tags', $params, []));
        $this->assertSame(-7, Dj_App_Util::getField('neg', $params, '', Dj_App_Util::CAST_INT));
        $this->assertSame(7, Dj_App_Util::getField('neg', $params, '', Dj_App_Util::CAST_ABS_INT));
    }

    /**
     * Pins that a true or false default reads the value as a yes or no, in one call, on the direct
     * key, another spelling, an alias list and a missing key alike, so no caller adds an
     * isEnabled() line.
     */
    public function testGetFieldBoolDefaultReadsAYesOrNo()
    {
        $params = [ 'plain' => 'yes', 'errors-only' => 'false', 'Include_Deleted' => 'TRUE', 'dry_run' => '0', ];

        $plain_val = Dj_App_Util::getField('plain', $params, false);

        $this->assertTrue($plain_val, 'a yes word on the direct key');

        $errors_only_val = Dj_App_Util::getField('errors_only', $params, true);

        $this->assertFalse($errors_only_val, 'a no word on a dashed key, beating a true default');

        $include_deleted_val = Dj_App_Util::getField('deleted|include_deleted', $params, false);

        $this->assertTrue($include_deleted_val, 'a yes word found in another letter case');

        $dry_run_val = Dj_App_Util::getField('dry_run', $params, true);

        $this->assertFalse($dry_run_val, 'a zero is a no, beating a true default');

        $missing_no_val = Dj_App_Util::getField('missing_flag', $params, false);

        $this->assertFalse($missing_no_val);

        $missing_yes_val = Dj_App_Util::getField('missing_flag', $params, true);

        $this->assertTrue($missing_yes_val);
    }

    /**
     * Pins that a float default gives a float on the direct key, another spelling and a missing
     * key alike, so a price never comes back as text from one of them.
     */
    public function testGetFieldFloatDefaultReturnsAFloat()
    {
        $params = [ 'price' => '19.99', 'unit-price' => '3', ];

        $price_val = Dj_App_Util::getField('price', $params, 1.5);

        $this->assertSame(19.99, $price_val);

        $unit_price_val = Dj_App_Util::getField('unit_price', $params, 1.5);

        $this->assertSame(3.0, $unit_price_val);

        $missing_val = Dj_App_Util::getField('missing_price', $params, 1.5);

        $this->assertSame(1.5, $missing_val);
    }

    /**
     * Pins the one place that turns a value into its default's type. Text and null leave the value
     * alone, a list included, and a flag asks for an int whatever the default is.
     */
    public function testCastFieldFollowsTheDefaultsType()
    {
        $list = [ 'a', 'b', ];
        $cast_int = Dj_App_Util::CAST_INT;
        $cast_abs_int = Dj_App_Util::CAST_ABS_INT;

        $cases = [
            'text' => [ 'val' => '42', 'default_val' => '', 'flags' => 0, 'expected' => '42', ],
            'null keeps a list' => [ 'val' => $list, 'default_val' => null, 'flags' => 0, 'expected' => $list, ],
            'int' => [ 'val' => '42', 'default_val' => 0, 'flags' => 0, 'expected' => 42, ],
            'float' => [ 'val' => '4.2', 'default_val' => 1.5, 'flags' => 0, 'expected' => 4.2, ],
            'list' => [ 'val' => '42', 'default_val' => [], 'flags' => 0, 'expected' => [ '42', ], ],
            'a no word' => [ 'val' => 'false', 'default_val' => true, 'flags' => 0, 'expected' => false, ],
            'CAST_INT' => [ 'val' => '-7', 'default_val' => '', 'flags' => $cast_int, 'expected' => -7, ],
            'CAST_ABS_INT' => [ 'val' => '-7', 'default_val' => '', 'flags' => $cast_abs_int, 'expected' => 7, ],
            'a flag beats a float' => [ 'val' => '4.2', 'default_val' => 1.5, 'flags' => $cast_int, 'expected' => 4, ],
        ];

        foreach ($cases as $label => $case) {
            $cast_val = Dj_App_Util::castField($case['val'], $case['default_val'], $case['flags']);

            $this->assertSame($case['expected'], $cast_val, $label);
        }
    }

    public function testGetFieldZeroValueSurvives()
    {
        $params = [ 'month' => '0', ];

        $this->assertEquals('0', Dj_App_Util::getField('month', $params));
    }

    public function testGetFieldWhitespaceFieldThrows()
    {
        $this->expectException(Dj_App_Exception::class);

        Dj_App_Util::getField('bad key|other', [ 'other' => 'x', ]);
    }

    public function testGetFieldRequestedSpellingWinsOverVariants()
    {
        $params = [ 'newline' => 1, 'new-line' => 0, ];

        $this->assertSame(0, Dj_App_Util::getField('new-line', $params, 0));
        $this->assertSame(1, Dj_App_Util::getField('newline', $params, 0));

        // Neither spelling is exact: the dashed form outranks the collapsed one.
        $this->assertSame(0, Dj_App_Util::getField('new_line', $params, 0));
    }

    public function testGetFieldFalsyValuesSurvive()
    {
        $params = [ 'flag' => false, 'count' => 0, 'label' => '0', ];

        $this->assertFalse(Dj_App_Util::getField('flag', $params));
        $this->assertSame(0, Dj_App_Util::getField('count', $params));
        $this->assertSame('0', Dj_App_Util::getField('label', $params));
    }

    public function testGetFieldFirstPresentAliasWins()
    {
        $params = [ 'out' => '/tmp/out', 'file' => '/tmp/file', ];

        $this->assertEquals('/tmp/file', Dj_App_Util::getField('file|out', $params));
        $this->assertEquals('/tmp/out', Dj_App_Util::getField('out|file', $params));
    }

    public function testGetFieldTopLevelBeatsNestedData()
    {
        $params = [ 'city' => 'Varna', 'data' => [ 'city' => 'Sofia', ], ];

        $this->assertEquals('Varna', Dj_App_Util::getField('city', $params));
    }

    public function testGetFieldPartialMatchFlag()
    {
        $params = [ 'user_email' => 'a@b.com', ];

        $this->assertEquals('a@b.com', Dj_App_Util::getField('email', $params, '', Dj_App_Util::PARTIAL_MATCH));
        $this->assertEquals('', Dj_App_Util::getField('email', $params));
    }

    /**
     * The parsed NAME is remembered; the resolved VALUE never is. The same field against two
     * different bags has to answer for the bag it was handed — a cache holding the value would
     * hand the first bag's answer to the second, and call sites share field names constantly.
     */
    public function testGetFieldRemembersTheParseNotTheValue()
    {
        $first_params = [ 'user_email' => 'a@b.com', ];
        $second_params = [ 'user_email' => 'c@d.com', ];

        $this->assertEquals('a@b.com', Dj_App_Util::getField('user_email', $first_params));
        $this->assertEquals('c@d.com', Dj_App_Util::getField('user_email', $second_params));
        $this->assertEquals('a@b.com', Dj_App_Util::getField('user_email', $first_params));

        // A MISS is what populates the variant and pattern caches, so the same absent name is
        // asked against a bag without it, then one WITH it, then without again.
        $present_params = [ 'later_key' => 'found', ];

        $this->assertEquals('', Dj_App_Util::getField('later_key', $first_params));
        $this->assertEquals('found', Dj_App_Util::getField('later_key', $present_params));
        $this->assertEquals('', Dj_App_Util::getField('later_key', $first_params));
    }

    /**
     * An alias list is parsed once per NAME, so two different lists must not blur together and
     * each must keep resolving against the bag it is given.
     */
    public function testGetFieldAliasParseStaysPerName()
    {
        $params = [ 'script' => 'a.js', 'buffer' => 'raw', ];

        $this->assertEquals('a.js', Dj_App_Util::getField('js|script', $params));
        $this->assertEquals('raw', Dj_App_Util::getField('content|buffer|data', $params));
        $this->assertEquals('a.js', Dj_App_Util::getField('js|script', $params));
        $this->assertEquals('', Dj_App_Util::getField('nope|nada', $params));
    }

    /**
     * A bad name is refused on EVERY call. The whitespace guard sits beside the variant build,
     * so a cache that answered before reaching it would wave the second call through.
     */
    public function testGetFieldWhitespaceFieldThrowsOnEveryCall()
    {
        $params = [ 'x' => 1, ];
        $throw_count = 0;

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $field_val = Dj_App_Util::getField('bad name', $params);
                $this->fail('a bad field name must throw, got ' . var_export($field_val, true));
            } catch (Dj_App_Exception $e) {
                $throw_count++;
            }
        }

        $this->assertEquals(3, $throw_count, 'a bad field name is refused every time, not just once');
    }

    public function testGetFieldBadFieldTypeThrows()
    {
        $this->expectException(Dj_App_Exception::class);

        $field_obj = new stdClass();

        Dj_App_Util::getField($field_obj, [ 'x' => 1, ]);
    }

    /**
     * Timezone-aware strtotime(): an ABSOLUTE date lands on midnight in the configured
     * zone, exactly as strtotime() does — it must not inherit the current clock time.
     *
     * Regression pin. The method used to build a 'now' DateTime and modify() it, and
     * modify() sets only the fields the string names, so '2026-08-01' came back as
     * TODAY's time on that date. Every period boundary computed through it was wrong
     * the moment a site configured a timezone.
     *
     * Runs in a SEPARATE PROCESS by necessity, not preference: getTimezone() memoizes
     * into a function-local static, and Dj_App_Util::time() reaches it from inside
     * Dj_App_Hooks, so by the time this class runs the zone is already frozen to null.
     * A fresh process is the only way to observe the configured-zone branch at all.
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function testStrtotimeUsesConfiguredTimezone()
    {
        $options_obj = Dj_App_Options::getInstance();
        $saved_data = $options_obj->toArray();

        try {
            $tz_data = $saved_data;
            $tz_data['site']['timezone'] = 'Europe/Sofia';
            $options_obj->setData($tz_data);

            $tz_obj = new DateTimeZone('Europe/Sofia');

            // Absolute date, no time part -> midnight, NOT the current clock time.
            $midnight_ts = Dj_App_Util::strtotime('2026-08-01');
            $midnight_obj = new DateTime('@' . $midnight_ts);
            $midnight_obj->setTimezone($tz_obj);
            $midnight_fmt = $midnight_obj->format('Y-m-d H:i:s');

            $this->assertEquals('2026-08-01 00:00:00', $midnight_fmt);

            // An explicit time is preserved as given.
            $explicit_ts = Dj_App_Util::strtotime('2026-08-01 14:20:00');
            $explicit_obj = new DateTime('@' . $explicit_ts);
            $explicit_obj->setTimezone($tz_obj);
            $explicit_fmt = $explicit_obj->format('Y-m-d H:i:s');

            $this->assertEquals('2026-08-01 14:20:00', $explicit_fmt);

            // A base timestamp anchors a RELATIVE string.
            $base_ts = Dj_App_Util::strtotime('2026-03-15 10:30:00');
            $prev_month_ts = Dj_App_Util::strtotime('-1 month', $base_ts);
            $prev_month_obj = new DateTime('@' . $prev_month_ts);
            $prev_month_obj->setTimezone($tz_obj);
            $prev_month_fmt = $prev_month_obj->format('Y-m-d H:i:s');

            $this->assertEquals('2026-02-15 10:30:00', $prev_month_fmt);
        } finally {
            $options_obj->setData($saved_data);
        }
    }

    /**
     * Unparsable input yields false, matching strtotime(). assertFalse and not
     * assertEmpty: a valid timestamp of 0 is the epoch, not a failure.
     */
    public function testStrtotimeRejectsUnparsableInput()
    {
        $empty_res = Dj_App_Util::strtotime('');

        $this->assertFalse($empty_res);

        $garbage_res = Dj_App_Util::strtotime('!!not a date!!');

        $this->assertFalse($garbage_res);
    }

    /**
     * date() renders the instant against the configured zone, and — the part that
     * matters — ROUND-TRIPS with strtotime(). Parsing in the configured zone and then
     * formatting with PHP's date() in the server zone moves 2026-08-01 back into July,
     * so the two halves are only ever correct as a pair.
     *
     * Separate process for the same reason strtotime()'s test needs one: getTimezone()
     * memoizes into a static that is already frozen by the time this class runs.
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function testDateUsesConfiguredTimezoneAndRoundTrips()
    {
        $options_obj = Dj_App_Options::getInstance();
        $saved_data = $options_obj->toArray();

        try {
            $tz_data = $saved_data;
            $tz_data['site']['timezone'] = 'Europe/Sofia';
            $options_obj->setData($tz_data);

            // A fixed instant, derived rather than hardcoded so it cannot drift.
            $utc_obj = new DateTime('2026-08-01 00:00:00', new DateTimeZone('UTC'));
            $utc_ts = $utc_obj->getTimestamp();

            // Sofia is UTC+03:00 in August, so the same instant reads as 03:00 there.
            $formatted = Dj_App_Util::date('Y-m-d H:i', $utc_ts);

            $this->assertEquals('2026-08-01 03:00', $formatted);

            // The pair round-trips: what strtotime() parsed, date() renders back.
            $parsed_ts = Dj_App_Util::strtotime('2026-08-01');
            $round_trip = Dj_App_Util::date('Y-m-01', $parsed_ts);

            $this->assertEquals('2026-08-01', $round_trip);

            $month_end = Dj_App_Util::date('Y-m-t', $parsed_ts);

            $this->assertEquals('2026-08-31', $month_end);
        } finally {
            $options_obj->setData($saved_data);
        }
    }

    /**
     * With no zone configured the output is PHP's date(), unchanged — that is what
     * makes adopting it a no-op on sites that never set site.timezone.
     */
    public function testDateFallsBackToServerTimezone()
    {
        $utc_obj = new DateTime('2026-08-01 00:00:00', new DateTimeZone('UTC'));
        $utc_ts = $utc_obj->getTimestamp();

        $expected = date('Y-m-d H:i', $utc_ts);
        $formatted = Dj_App_Util::date('Y-m-d H:i', $utc_ts);

        $this->assertEquals($expected, $formatted);
    }

    public function testDateRejectsEmptyFormat()
    {
        $formatted = Dj_App_Util::date('');

        $this->assertEmpty($formatted);
    }

    /**
     * Throws put their code in the data bag, so that is where the accessor has to read it —
     * otherwise it answers '' for an exception that plainly carries one.
     */
    public function testExceptionLiftsCodeFromData()
    {
        $exc_data = [
            'code' => 'app.access_denied',
            'endpoint' => '/stats/daily_users',
        ];

        $exc_obj = new Dj_App_Exception('Access denied', $exc_data);

        $this->assertEquals('app.access_denied', $exc_obj->getErrorCode());
    }

    public function testExceptionWithoutCodeHasEmptyErrorCode()
    {
        $exc_obj = new Dj_App_Exception('Invalid lib id', [ 'id' => 'bad id', ]);

        $this->assertEmpty($exc_obj->getErrorCode());
    }

    /**
     * getMsg() answers the message the exception was built with, so a caller reaching for it
     * cannot be told there is none.
     */
    public function testExceptionKeepsMessage()
    {
        $exc_obj = new Dj_App_Exception('Stats API key is not configured');

        $this->assertEquals('Stats API key is not configured', $exc_obj->getMsg());
    }

    /**
     * A Result may stand in for the data bag. Indexing one would fatal, so the code is left
     * empty and the bag is handed back exactly as it arrived.
     */
    public function testExceptionWithObjectDataHasNoCode()
    {
        $res_obj = new Dj_App_Result();
        $exc_obj = new Dj_App_Exception('Denied', $res_obj);

        $this->assertEmpty($exc_obj->getErrorCode());
        $this->assertSame($res_obj, $exc_obj->getData());
    }

    /**
     * Every buffer level counts, not just the topmost one. ob_get_length() reports only
     * the top buffer, so a nested buffer under-reported the body and the response was
     * truncated mid-byte by whatever consumed the Content-Length.
     *
     * The runner may hold a buffer of its own, so each case asserts on the DELTA it adds.
     * Assertions run AFTER the buffers are closed — inside them a failure message would
     * be swallowed by the very buffer under test.
     */
    public function testGetBufferedContentLengthSumsEveryLevel()
    {
        $baseline = Dj_App_Util::getBufferedContentLength();

        try {
            $buffer_level = ob_get_level();

            ob_start();
            echo str_repeat('a', 10);

            ob_start();
            echo str_repeat('b', 3);

            $nested_total = Dj_App_Util::getBufferedContentLength();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
        }

        $nested_bytes = $nested_total - $baseline;

        $this->assertSame(13, $nested_bytes, 'both levels counted (10 + 3), not just the topmost 3');
    }

    /**
     * An open but EMPTY buffer contributes nothing, so the caller skips the header.
     * Emitting Content-Length: 0 there tells the client the body ended before it began.
     */
    public function testGetBufferedContentLengthIgnoresAnEmptyBuffer()
    {
        $baseline = Dj_App_Util::getBufferedContentLength();

        try {
            $buffer_level = ob_get_level();

            ob_start();

            $empty_total = Dj_App_Util::getBufferedContentLength();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
        }

        $empty_bytes = $empty_total - $baseline;

        $this->assertEmpty($empty_bytes, 'an open but empty buffer adds no bytes');
    }

    /**
     * The wire needs BYTES. Cyrillic is 2 bytes per character in UTF-8, so a character
     * count would under-report and cut the body mid-character — invalid UTF-8 the browser
     * renders as U+FFFD.
     */
    public function testGetBufferedContentLengthCountsBytesNotCharacters()
    {
        $baseline = Dj_App_Util::getBufferedContentLength();
        $cyrillic_body = 'Използвания';

        try {
            $buffer_level = ob_get_level();

            ob_start();
            echo $cyrillic_body;

            $cyrillic_total = Dj_App_Util::getBufferedContentLength();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
        }

        $cyrillic_bytes = $cyrillic_total - $baseline;
        $expected_bytes = strlen($cyrillic_body);
        $character_count = mb_strlen($cyrillic_body, 'UTF-8');

        $this->assertGreaterThan($character_count, $expected_bytes, 'the fixture is genuinely multibyte');
        $this->assertSame($expected_bytes, $cyrillic_bytes, 'byte count, never the character count');
    }

    /**
     * The reason detection matters, demonstrated rather than asserted in the abstract: what the
     * length would have been measured as, against what the callback actually emits.
     */
    public function testACallbackBufferChangesTheBodyLengthAfterItIsMeasured()
    {
        $asset_html = '<link href="a.css?v=1">';

        try {
            $buffer_level = ob_get_level();

            // A capture buffer of this test's OWN, so flushing the callback below lands here
            // instead of in the runner's buffer — closing that one is what makes a test risky.
            ob_start();
            ob_start(['Dj_App_Util_Test', 'rewriteAssetUrls']);
            $baseline = Dj_App_Util::getBufferedContentLength();

            echo $asset_html;
            $measured_total = Dj_App_Util::getBufferedContentLength();

            ob_end_flush();
            $sent_html = ob_get_clean();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
        }

        $measured_bytes = $measured_total - $baseline;
        $sent_bytes = strlen($sent_html);

        $this->assertSame(23, $measured_bytes, 'what a length header would have announced');
        $this->assertNotSame($measured_bytes, $sent_bytes, 'the callback made the body a different size');
    }

    /**
     * The point of each(): the caller does not have to know which shape it is holding.
     */
    public function testEachRunsTheCallbackOnAScalar()
    {
        $trimmed = Dj_App_Util::each('  x  ', 'trim');

        $this->assertSame('x', $trimmed);
    }

    public function testEachRunsTheCallbackOnEveryValueAndKeepsKeys()
    {
        $values = [ 'first' => '  a  ', 'second' => "\tb\n", ];

        $trimmed_values = Dj_App_Util::each($values, 'trim');

        $this->assertSame('a', $trimmed_values['first']);
        $this->assertSame('b', $trimmed_values['second']);
    }

    /**
     * An empty list comes back a LIST. Returning a scalar here would fatal any caller that
     * goes on to join the result — on the one input hardest to notice while testing.
     */
    public function testEachReturnsAnArrayForAnEmptyArray()
    {
        $mapped_values = Dj_App_Util::each([], 'trim');

        $this->assertIsArray($mapped_values);
        $this->assertEmpty($mapped_values);
    }

    /**
     * The security case for refusing instead of guessing: the likeliest caller is an escaper,
     * and a mapper that hands input BACK when it cannot map it returns raw values to code that
     * asked for them to be made safe. A mistyped callback name would then read as working while
     * putting unescaped text on the page.
     */
    public function testEachRefusesACallbackThatIsNotCallable()
    {
        $this->expectException(Dj_App_Validation_Exception::class);

        $mapped_value = Dj_App_Util::each('<b>', 'dj_no_such_escaper_fn');

        $this->assertEmpty($mapped_value);
    }

    /**
     * An object can carry a __toString that returns markup, so passing one through untouched
     * would put attacker-shaped text on the page.
     */
    public function testEachRefusesAValueItCannotMap()
    {
        $this->expectException(Dj_App_Validation_Exception::class);

        $mapped_value = Dj_App_Util::each(new stdClass(), 'trim');

        $this->assertEmpty($mapped_value);
    }

    /**
     * Null is NOTHING TO PROCESS, not a caller mistake — so it is not refused the way an object
     * is. There is no value here to leak, only the absence of one. The callback is skipped as
     * well: a string function handed a null is a deprecation on PHP 8.1+.
     */
    public function testEachPassesNullStraightBack()
    {
        $mapped_value = Dj_App_Util::each(null, 'trim');

        $this->assertNull($mapped_value);
    }

    /**
     * The rules hold at EVERY depth, not just the top. Handing each element straight to the
     * callback would put a null in front of a string function — the same deprecation the
     * top-level check avoids — and a nested list in front of one that expects a string.
     */
    public function testEachAppliesTheSameRulesInsideAnArray()
    {
        $values = [
            'text' => '  a  ',
            'nothing' => null,
            'nested' => [ '  b  ', ],
        ];

        $mapped_values = Dj_App_Util::each($values, 'trim');

        $this->assertSame('a', $mapped_values['text']);
        $this->assertNull($mapped_values['nothing']);
        $this->assertSame('b', $mapped_values['nested'][0]);
    }

    /**
     * A PHP array can hold a REFERENCE to itself, and walking one never ends. Without a depth
     * guard the stack blows and the process dies with no error page and nothing in the log —
     * on a host with Xdebug it aborts at 512 frames, and on one without it segfaults.
     */
    public function testEachRefusesAnArrayThatContainsItself()
    {
        $cyclic_values = [ 'x' => 'v', ];
        $cyclic_values['self'] = &$cyclic_values;

        $error_code = '';

        try {
            $mapped_values = Dj_App_Util::each($cyclic_values, 'trim');
        } catch (Dj_App_Validation_Exception $e) {
            $error_code = $e->getErrorCode();
        }

        $this->assertSame('app.core.util.each.max_depth_reached', $error_code);
    }

    /**
     * The guard must sit far above anything real. Records decoded from JSON cannot contain a
     * cycle at all, and genuine data is two or three levels deep.
     */
    public function testEachStillWalksRealisticNesting()
    {
        $deep_values = [ 'a' => [ 'b' => [ 'c' => [ 'd' => '  x  ', ], ], ], ];

        $mapped_values = Dj_App_Util::each($deep_values, 'trim');

        $this->assertSame('x', $mapped_values['a']['b']['c']['d']);
    }

    /**
     * Booleans ARE scalars, and a callback may legitimately want one — so they go through
     * rather than being refused alongside objects.
     */
    public function testEachRunsTheCallbackOnBooleans()
    {
        $true_result = Dj_App_Util::each(true, 'intval');

        $this->assertSame(1, $true_result);

        $false_result = Dj_App_Util::each(false, 'intval');

        $this->assertSame(0, $false_result);
    }

    /**
     * The refusal must carry a checkable code — branching on the MESSAGE is what this codebase
     * bans, so the code is the part a caller is allowed to read.
     */
    public function testEachRefusalCarriesACheckableCode()
    {
        $error_code = '';

        try {
            $mapped_value = Dj_App_Util::each('<b>', 'dj_no_such_escaper_fn');
        } catch (Dj_App_Validation_Exception $e) {
            $error_code = $e->getErrorCode();
        }

        $this->assertSame('app.core.util.each.callback_not_callable', $error_code);
    }

    /**
     * Plain buffers hand bytes along untouched — including the one php.ini's output_buffering
     * opens — so what is measured across the stack is what the client receives, and a response
     * can safely be framed with a length.
     */
    public function testPlainBuffersAreNotSeenAsForeign()
    {
        try {
            $buffer_level = ob_get_level();

            ob_start();
            ob_start();

            $has_foreign = Dj_App_Util::hasForeignOutputHandler();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
        }

        $this->assertFalse($has_foreign, 'a stack of plain buffers changes nothing on the way out');
    }

    /**
     * The live failure this exists for: an asset optimizer installed through auto_prepend_file
     * opens ob_start() with a CALLBACK, so the body is rewritten when that buffer closes — after
     * the response has already been measured and framed. The declared count then does not match
     * the bytes sent, and whatever honors it cuts the response mid-character.
     */
    public function testACallbackBufferIsSeenAsForeign()
    {
        try {
            $buffer_level = ob_get_level();

            ob_start(['Dj_App_Util_Test', 'rewriteAssetUrls']);
            ob_start();

            $has_foreign = Dj_App_Util::hasForeignOutputHandler();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
        }

        $this->assertTrue($has_foreign, 'a handler that can rewrite the body must be detected');
    }

    /**
     * Pins that the box shows its text as text, so a caller can hand it an exception's message as
     * it is: markup and quotes in the text come out escaped, while the box and its icon stay
     * markup, and a Cyrillic text stays whole.
     */
    public function testMsgEscapesItsText()
    {
        $msg_box = Dj_App_Util::msg('<script>alert("x")</script> & Грешка');

        $this->assertStringContainsString('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; &amp; Грешка', $msg_box, 'the text is escaped');
        $this->assertStringNotContainsString('<script>', $msg_box, 'no markup from the text reaches the page');
        $this->assertStringContainsString("<div id='dj-app-notice' class='dj-app-error alert alert-danger'", $msg_box, 'the box is markup');
        $this->assertStringContainsString("<span class='glyphicon glyphicon-remove' aria-hidden='true'></span>", $msg_box, 'the icon is markup');
        $this->assertTrue(mb_check_encoding($msg_box, 'UTF-8'), 'the box is valid UTF-8');
    }

    /**
     * Pins that each line of a list is escaped on its own before the lines are joined, so the
     * break between two lines stays a real line break on the page.
     */
    public function testMsgEscapesEachLineOfAList()
    {
        $msg_lines = [
            '<b>first</b>',
            'second & third',
        ];

        $msg_box = Dj_App_Util::msg($msg_lines, Dj_App_Util::MSG_SUCCESS);

        $this->assertStringContainsString("&lt;b&gt;first&lt;/b&gt;\n<br/>second &amp; third", $msg_box, 'each line is escaped, the break between them is not');
        $this->assertStringContainsString('dj-app-success', $msg_box, 'the status picks the box');
    }

    /**
     * Pins that a zero is shown and that no text at all, null included, gives an empty box:
     * the text goes through the escaper, which turns a value it cannot show into nothing.
     */
    public function testMsgShowsZeroAndAcceptsNoText()
    {
        $zero_box = Dj_App_Util::msg(0);
        $null_box = Dj_App_Util::msg(null);

        $this->assertStringContainsString("aria-hidden='true'></span> 0 </div>", $zero_box, 'a zero is shown');
        $this->assertStringContainsString("aria-hidden='true'></span>  </div>", $null_box, 'null gives an empty box');
    }

    /**
     * Pins that markup a caller built and escaped itself reaches the box as it is when it says
     * is_html, a list included, so its own escaping is not done a second time.
     */
    public function testMsgShowsMarkupItIsToldIsHtml()
    {
        $msg_params = [
            'is_html' => 1,
        ];

        $text_box = Dj_App_Util::msg('<span>a &amp; b</span>', Dj_App_Util::MSG_NOTICE, 0, $msg_params);

        $this->assertStringContainsString("aria-hidden='true'></span> <span>a &amp; b</span> </div>", $text_box, 'the markup is shown as it is, escaped once');

        $msg_lines = [
            '<b>first</b>',
            '<i>second</i>',
        ];

        $list_box = Dj_App_Util::msg($msg_lines, Dj_App_Util::MSG_NOTICE, 0, $msg_params);

        $this->assertStringContainsString("<b>first</b>\n<br/><i>second</i>", $list_box, 'each line of a list is shown as it is');
    }

    /**
     * Stands in for the auto-prepended asset optimizer: rewrites a versioned asset URL into the
     * longer rewritten form, which is what moves the byte count.
     *
     * @param string $buff
     * @return string
     */
    public static function rewriteAssetUrls($buff)
    {
        $buff_rewritten = str_replace('.css?v=1', '.statopt_ver.1.css', $buff);

        return $buff_rewritten;
    }

}
