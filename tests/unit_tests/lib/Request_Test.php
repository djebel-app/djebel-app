<?php
/**
 * Request class tests
 * Tests web path detection logic for various server configurations
 * 
 * This test suite validates the core web path detection functionality
 * that millions of users depend on for proper URL routing.
 */

use PHPUnit\Framework\TestCase;

class Dj_App_Request_Test extends TestCase
{
    protected $original_server;

    protected function setUp(): void
    {
        // Backup original $_SERVER for cleanup
        $this->original_server = $_SERVER;
    }

    protected function tearDown(): void
    {
        // Restore original $_SERVER
        $_SERVER = $this->original_server;
        
        // Ensure no prefix header
        unset($_SERVER['HTTP_X_FORWARDED_PREFIX']);
    }

    /**
     * Test web path detection with HTTP_X_FORWARDED_PREFIX header
     * This is the primary method for modern proxy setups
     */
    public function testAddUrlParamAliasMatchesAddQueryParam()
    {
        $req_obj = Dj_App_Request::getInstance();

        // The alias must answer byte-identical URLs to the method it proxies.
        $expected_url = Dj_App_Request::addQueryParam('page', 2, '/products');
        $alias_url = $req_obj->addUrlParam('page', 2, '/products');

        $this->assertSame($expected_url, $alias_url);
        $this->assertStringContainsString('page=2', $alias_url);

        $pairs = [ 'fmt' => 'zip', 'arch' => 'x64', ];

        $expected_url = Dj_App_Request::addQueryParam($pairs, '/dl/oterm');
        $alias_url = $req_obj->addUrlParam($pairs, '/dl/oterm');

        $this->assertSame($expected_url, $alias_url);
        $this->assertStringContainsString('fmt=zip', $alias_url);
        $this->assertStringContainsString('arch=x64', $alias_url);
    }

    /**
     * Pins REMOTE_ADDR as the address, IPv4 and IPv6 alike, and a forwarded header never
     * replacing it: the header comes from the client and could name any address.
     */
    public function testGetUserIPReadsRemoteAddr()
    {
        $req_obj = Dj_App_Request::getInstance();

        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $this->assertSame('203.0.113.9', $req_obj->getUserIP());

        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.77';
        $_SERVER['HTTP_X_REAL_IP'] = '198.51.100.78';
        $this->assertSame('203.0.113.9', $req_obj->getUserIP());

        $_SERVER['REMOTE_ADDR'] = '2001:db8::7';
        $this->assertSame('2001:db8::7', $req_obj->getUserIP());
    }

    /**
     * Pins '' for a missing, empty or malformed REMOTE_ADDR, so a caller never counts or matches
     * on something that is not an address.
     */
    public function testGetUserIPIsEmptyWithoutAValidAddress()
    {
        $req_obj = Dj_App_Request::getInstance();

        unset($_SERVER['REMOTE_ADDR']);
        $this->assertEmpty($req_obj->getUserIP());

        $_SERVER['REMOTE_ADDR'] = '';
        $this->assertEmpty($req_obj->getUserIP());

        $_SERVER['REMOTE_ADDR'] = '203.0.113.9<script>';
        $this->assertEmpty($req_obj->getUserIP());

        $_SERVER['REMOTE_ADDR'] = '999.0.0.1';
        $this->assertEmpty($req_obj->getUserIP());
    }

    /**
     * Pins the filter's answer replacing REMOTE_ADDR, for a site whose proxy leaves its own
     * address there, and that answer being validated too.
     */
    public function testGetUserIPTakesTheFilteredAddress()
    {
        $req_obj = Dj_App_Request::getInstance();
        $_SERVER['REMOTE_ADDR'] = '10.0.0.5';

        Dj_App_Hooks::addFilter('app.core.request.user_ip', ['Dj_App_Request_Test', 'filterUserIpFromProxy']);

        try {
            $proxy_ip = $req_obj->getUserIP();
        } finally {
            $is_proxy_filter_removed = Dj_App_Hooks::removeFilter('app.core.request.user_ip', ['Dj_App_Request_Test', 'filterUserIpFromProxy']);
        }

        $this->assertSame('198.51.100.20', $proxy_ip);
        $this->assertTrue($is_proxy_filter_removed);

        Dj_App_Hooks::addFilter('app.core.request.user_ip', ['Dj_App_Request_Test', 'filterUserIpMalformed']);

        try {
            $malformed_ip = $req_obj->getUserIP();
        } finally {
            $is_malformed_filter_removed = Dj_App_Hooks::removeFilter('app.core.request.user_ip', ['Dj_App_Request_Test', 'filterUserIpMalformed']);
        }

        $this->assertEmpty($malformed_ip);
        $this->assertTrue($is_malformed_filter_removed);

        $this->assertSame('10.0.0.5', $req_obj->getUserIP());
    }

    public static function filterUserIpFromProxy($user_ip, $ctx = [])
    {
        return '198.51.100.20';
    }

    public static function filterUserIpMalformed($user_ip, $ctx = [])
    {
        return 'not-an-address';
    }

    public function testRequestMethodChecks()
    {
        $req_obj = Dj_App_Request::getInstance();

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->assertTrue($req_obj->isPost());
        $this->assertFalse($req_obj->isGet());

        // Same first letter as POST — must not pass isPost().
        $_SERVER['REQUEST_METHOD'] = 'PUT';
        $this->assertFalse($req_obj->isPost());

        // Method checks are case-insensitive.
        $_SERVER['REQUEST_METHOD'] = 'get';
        $this->assertTrue($req_obj->isGet());

        $_SERVER['REQUEST_METHOD'] = 'HEAD';
        $this->assertTrue($req_obj->isHead());

        $_SERVER['REQUEST_METHOD'] = 'OPTIONS';
        $this->assertTrue($req_obj->isOptions());
    }

    /**
     * Pins that a tag the browser sent decides alone: a wrong one with the right date still gets
     * the full answer, so a changed page saved within the same second is never missed. The marks a
     * compressing web server leaves on the tag are not a difference.
     */
    public function testIsClientCopyCurrentByTag()
    {
        $req_obj = Dj_App_Request::getInstance();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_IF_MODIFIED_SINCE'] = 'Thu, 17 Dec 2026 10:00:00 GMT';

        $last_modified = gmmktime(10, 0, 0, 12, 17, 2026);

        $copy_params = [
            'etag' => '"5f3a"',
            'last_modified' => $last_modified,
        ];

        $current_headers = [
            '"5f3a"',
            'W/"5f3a"',
            '"5f3a-gzip"',
            'W/"5f3a-gzip"',
            '"5f3a-br"',
            '"0b1c", "5f3a"',
            ' "0b1c" ,W/"5f3a-gzip" ',
            '*',
        ];

        foreach ($current_headers as $if_none_match) {
            $_SERVER['HTTP_IF_NONE_MATCH'] = $if_none_match;
            $is_current = $req_obj->isClientCopyCurrent($copy_params);

            $this->assertTrue($is_current, "{$if_none_match} names the current version");
        }

        $old_headers = [
            '"0b1c"',
            '"5f3"',
            '"5f3a2"',
            '5f3a',
            '"0b1c", "9d4e"',
            '"5f3a-old"',
        ];

        foreach ($old_headers as $if_none_match) {
            $_SERVER['HTTP_IF_NONE_MATCH'] = $if_none_match;
            $is_current = $req_obj->isClientCopyCurrent($copy_params);

            $this->assertFalse($is_current, "{$if_none_match} is not the current version, whatever the date says");
        }

        // An answer with a weak tag of its own, and one with no tag at all
        $_SERVER['HTTP_IF_NONE_MATCH'] = '"5f3a-gzip"';
        $copy_params['etag'] = 'W/"5f3a"';
        $is_current = $req_obj->isClientCopyCurrent($copy_params);

        $this->assertTrue($is_current);

        unset($copy_params['etag']);
        $is_current = $req_obj->isClientCopyCurrent($copy_params);

        $this->assertFalse($is_current, 'a tag that cannot be compared gets the full answer');
    }

    /**
     * Pins that the date decides only when the browser sent no tag, and that anything unclear gets
     * the full answer.
     */
    public function testIsClientCopyCurrentByDate()
    {
        $req_obj = Dj_App_Request::getInstance();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['HTTP_IF_NONE_MATCH'], $_SERVER['HTTP_IF_MODIFIED_SINCE']);

        $last_modified = gmmktime(10, 0, 0, 12, 17, 2026);

        $copy_params = [
            'etag' => '"5f3a"',
            'last_modified' => $last_modified,
        ];

        $is_current = $req_obj->isClientCopyCurrent($copy_params);

        $this->assertFalse($is_current, 'a first visit sends neither');

        $date_cases = [
            'Thu, 17 Dec 2026 10:00:00 GMT' => true,
            'Thu, 17 Dec 2026 10:00:01 GMT' => true,
            'Thu, 17 Dec 2026 09:59:59 GMT' => false,
            'not a date' => false,
        ];

        foreach ($date_cases as $if_modified_since => $expected) {
            $_SERVER['HTTP_IF_MODIFIED_SINCE'] = $if_modified_since;
            $is_current = $req_obj->isClientCopyCurrent($copy_params);

            $this->assertSame($expected, $is_current, $if_modified_since);
        }

        $_SERVER['HTTP_IF_MODIFIED_SINCE'] = 'Thu, 17 Dec 2026 10:00:00 GMT';

        $_SERVER['REQUEST_METHOD'] = 'HEAD';
        $is_current = $req_obj->isClientCopyCurrent($copy_params);

        $this->assertTrue($is_current);

        // The answer to a submitted form is never "you already have it"
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $is_current = $req_obj->isClientCopyCurrent($copy_params);

        $this->assertFalse($is_current);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($copy_params['last_modified']);
        $is_current = $req_obj->isClientCopyCurrent($copy_params);

        $this->assertFalse($is_current, 'an answer with no date has nothing to compare');
    }

    public function testWebPathDetectionWithForwardedPrefix()
    {
        // Test with single prefix
        $_SERVER['PHP_SELF'] = '/success.php';
        $_SERVER['SCRIPT_NAME'] = '/success.php';
        $_SERVER['HTTP_X_FORWARDED_PREFIX'] = '/some-cool-site';
        
        $req_obj = new Dj_App_Request();
        $web_path = $req_obj->detectWebPath();
        
        $this->assertEquals('/some-cool-site', $web_path, 
            'Web path should be /some-cool-site when HTTP_X_FORWARDED_PREFIX is set');
    }

    /**
     * Test web path detection with comma-separated HTTP_X_FORWARDED_PREFIX
     * Multiple proxies may append multiple values - takes the first one
     */
    public function testWebPathDetectionWithCommaSeparatedPrefix()
    {
        $_SERVER['PHP_SELF'] = '/success.php';
        $_SERVER['SCRIPT_NAME'] = '/success.php';
        $_SERVER['HTTP_X_FORWARDED_PREFIX'] = '/proxy1,/some-cool-site,/proxy2';
        
        $req_obj = new Dj_App_Request();
        $web_path = $req_obj->detectWebPath();
        
        $this->assertEquals('/proxy1', $web_path, 
            'Web path should be /proxy1 (first value) when HTTP_X_FORWARDED_PREFIX has comma-separated values');
    }

    /**
     * Test web path detection when SCRIPT_NAME is stripped by server
     * This tests the traditional detection method when SCRIPT_NAME is stripped
     */
    public function testWebPathDetectionWithStrippedScriptName()
    {
        // Simulate server environment where SCRIPT_NAME is stripped
        unset($_SERVER['HTTP_X_FORWARDED_PREFIX']); // Ensure no prefix header
        $_SERVER['PHP_SELF'] = '/success.php';
        $_SERVER['SCRIPT_NAME'] = '/success.php';
        
        // Create a fresh instance to avoid singleton caching
        $req_obj = new Dj_App_Request();
        $web_path = $req_obj->detectWebPath();
        
        // With traditional detection, dirname('/success.php') returns '/'
        $this->assertEquals('/', $web_path, 
            'Web path should be / when SCRIPT_NAME is /success.php (traditional detection)');
    }

    /**
     * Test web path detection with different site names
     * Ensures the logic works across various naming conventions
     */
    public function testWebPathDetectionWithDifferentSiteNames()
    {
        // Ensure no prefix header for traditional detection tests
        unset($_SERVER['HTTP_X_FORWARDED_PREFIX']);
        
        $test_cases = [
            ['/dayana/success.php', '/success.php', '/'],  // dirname('/success.php') = '/'
            ['/influencer-site/success.php', '/success.php', '/'],  // dirname('/success.php') = '/'
            ['/my-blog/admin.php', '/admin.php', '/'],  // dirname('/admin.php') = '/'
            ['/deep/nested/path/script.php', '/script.php', '/'],  // dirname('/script.php') = '/'
        ];

        foreach ($test_cases as [$request_uri, $script_name, $expected_path]) {
            $_SERVER['PHP_SELF'] = $script_name;
            $_SERVER['SCRIPT_NAME'] = $script_name;
            
            // Create a fresh instance to avoid singleton caching
            $req_obj = new Dj_App_Request();
            $web_path = $req_obj->detectWebPath();
            
            $this->assertEquals($expected_path, $web_path, 
                "Web path should be $expected_path for REQUEST_URI: $request_uri, SCRIPT_NAME: $script_name");
        }
    }

    /**
     * Test web path detection with traditional server configuration
     * Validates backward compatibility with standard server setups
     */
    public function testWebPathDetectionWithTraditionalConfig()
    {
        // Ensure no prefix header for traditional detection
        unset($_SERVER['HTTP_X_FORWARDED_PREFIX']);
        $_SERVER['PHP_SELF'] = '/site/admin/index.php';
        $_SERVER['SCRIPT_NAME'] = '/site/admin/index.php';
        
        // Create a fresh instance to avoid singleton caching
        $req_obj = new Dj_App_Request();
        $web_path = $req_obj->detectWebPath();
        
        $this->assertEquals('/site/admin', $web_path, 
            'Web path should be /site/admin for traditional server configuration');
    }

    /**
     * Test web path detection with empty server variables
     * Ensures graceful fallback when server data is missing
     */
    public function testWebPathDetectionWithEmptyVariables()
    {
        // Ensure no prefix header for traditional detection
        unset($_SERVER['HTTP_X_FORWARDED_PREFIX']);
        $_SERVER['PHP_SELF'] = '';
        $_SERVER['SCRIPT_NAME'] = '';

        // Create a fresh instance to avoid singleton caching
        $req_obj = new Dj_App_Request();
        $web_path = $req_obj->detectWebPath();
        
        $this->assertEquals('/', $web_path, 'Web path should be / when all server variables are empty');
    }

    /**
     * Test web path detection with complex nested paths
     * Validates handling of deeply nested directory structures
     */
    public function testWebPathDetectionWithComplexNestedPaths()
    {
        // Ensure no prefix header for traditional detection
        unset($_SERVER['HTTP_X_FORWARDED_PREFIX']);
        $_SERVER['PHP_SELF'] = '/dir1/success.php';
        $_SERVER['SCRIPT_NAME'] = '/dir1/success.php';

        // Create a fresh instance to avoid singleton caching
        $req_obj = new Dj_App_Request();
        $web_path = $req_obj->detectWebPath();
        
        // With traditional detection, dirname('/dir1/success.php') returns '/dir1'
        $this->assertEquals('/dir1', $web_path, 
            'Web path should be /dir1 when SCRIPT_NAME is /dir1/success.php (traditional detection)');
    }
    
    /**
     * Test web path detection where SCRIPT_NAME is stripped to subdirectory level
     * This tests the case where only the first segment differs
     */
    public function testWebPathDetectionWithStrippedSubdirectory()
    {
        // Ensure no prefix header for traditional detection
        unset($_SERVER['HTTP_X_FORWARDED_PREFIX']);
        $_SERVER['PHP_SELF'] = '/success.php';
        $_SERVER['SCRIPT_NAME'] = '/success.php';
        
        // Create a fresh instance to avoid singleton caching
        $req_obj = new Dj_App_Request();
        $web_path = $req_obj->detectWebPath();
        
        // With traditional detection, dirname('/success.php') returns '/'
        $this->assertEquals('/', $web_path, 
            'Web path should be / when SCRIPT_NAME is /success.php (traditional detection)');
    }

    /**
     * Test web path detection with query parameters
     * Ensures query strings don't interfere with path detection
     */
    public function testWebPathDetectionWithQueryParameters()
    {
        // Ensure no prefix header for traditional detection
        unset($_SERVER['HTTP_X_FORWARDED_PREFIX']);
        $_SERVER['PHP_SELF'] = '/page.php';
        $_SERVER['SCRIPT_NAME'] = '/page.php';
        
        // Create a fresh instance to avoid singleton caching
        $req_obj = new Dj_App_Request();
        $web_path = $req_obj->detectWebPath();
        
        // With traditional detection, dirname('/page.php') returns '/'
        $this->assertEquals('/', $web_path, 
            'Web path should be / when SCRIPT_NAME is /page.php (traditional detection)');
    }

    /**
     * Test web path detection with various REQUEST_URI formats
     * Validates our logic handles different input formats correctly
     */
    public function testWebPathDetectionWithVariousFormats()
    {
        $test_cases = [
            ['/site/success.php', '/success.php', '/'],  // dirname('/success.php') = '/'
            ['site/success.php', '/success.php', '/'],  // dirname('/success.php') = '/'
            ['/success.php', '/success.php', '/'],  // dirname('/success.php') = '/'
        ];

        foreach ($test_cases as [$request_uri, $script_name, $expected_path]) {
            $_SERVER['PHP_SELF'] = $script_name;
            $_SERVER['SCRIPT_NAME'] = $script_name;
            
            // Create a fresh instance to avoid singleton caching
            $req_obj = new Dj_App_Request();
            $web_path = $req_obj->detectWebPath();
            
            $this->assertEquals($expected_path, $web_path, 
                "Web path should be $expected_path for REQUEST_URI: $request_uri, SCRIPT_NAME: $script_name");
        }
    }

    /**
     * Test web path detection with HTTP_X_FORWARDED_PREFIX and traditional fallback
     * Ensures both methods work together correctly
     */
    public function testWebPathDetectionWithPrefixAndTraditionalFallback()
    {
        // Test with prefix that should be used
        $_SERVER['PHP_SELF'] = '/success.php';
        $_SERVER['SCRIPT_NAME'] = '/success.php';
        $_SERVER['HTTP_X_FORWARDED_PREFIX'] = '/proxy-prefix';
        
        $req_obj = new Dj_App_Request();
        $web_path = $req_obj->detectWebPath();
        
        $this->assertEquals('/proxy-prefix', $web_path, 
            'Web path should be /proxy-prefix when HTTP_X_FORWARDED_PREFIX is set');
    }

    /**
     * Test web path detection with invalid HTTP_X_FORWARDED_PREFIX
     * Ensures invalid prefix values are rejected and fallback is used
     */
    public function testWebPathDetectionWithInvalidPrefix()
    {
        // Test with invalid prefix (contains non-alphanumeric characters)
        $_SERVER['PHP_SELF'] = '/success.php';
        $_SERVER['SCRIPT_NAME'] = '/success.php';
        $_SERVER['HTTP_X_FORWARDED_PREFIX'] = '/invalid@prefix!';
        
        $req_obj = new Dj_App_Request();
        $web_path = $req_obj->detectWebPath();
        
        // Should fallback to traditional detection - dirname('/success.php') = '/'
        $this->assertEquals('/', $web_path, 
            'Web path should fallback to traditional detection when HTTP_X_FORWARDED_PREFIX is invalid');
    }

    /**
     * Test basic get() method functionality
     */
    public function testGetMethodBasic()
    {
        $req_obj = new Dj_App_Request();
        
        // Set some test data
        $req_obj->set('username', 'john_doe');
        $req_obj->set('email', 'john@example.com');
        $req_obj->set('age', '25');
        
        // Test basic get
        $this->assertEquals('john_doe', $req_obj->get('username'));
        $this->assertEquals('john@example.com', $req_obj->get('email'));
        $this->assertEquals('25', $req_obj->get('age'));
        
        // Test non-existent key
        $this->assertEmpty($req_obj->get('non_existent'));
        $this->assertEquals('default_value', $req_obj->get('non_existent', 'default_value'));
    }

    /**
     * Test get() method with type forcing
     */
    public function testGetMethodWithTypeForcing()
    {
        $req_obj = new Dj_App_Request();
        
        // Set test data
        $req_obj->set('count', '42');
        $req_obj->set('price', '19.99');
        $req_obj->set('message', 'Hello <b>World</b>!');
        
        // Test INT type forcing
        $this->assertSame(42, $req_obj->get('count', '', Dj_App_Request::INT));
        $this->assertSame(19, $req_obj->get('price', '', Dj_App_Request::INT)); // intval('19.99') = 19

        // Test FLOAT type forcing
        $this->assertSame(19.99, $req_obj->get('price', '', Dj_App_Request::FLOAT));
        $this->assertSame(42.0, $req_obj->get('count', '', Dj_App_Request::FLOAT));

        // Test STRIP_ALL_TAGS - skip this test as it requires WordPress functions
        // $this->assertEquals('Hello World!', $req_obj->get('message', '', Dj_App_Request::STRIP_ALL_TAGS));
    }

    /**
     * Test get() method with single separator (pipe)
     */
    public function testGetMethodWithPipeSeparator()
    {
        $req_obj = new Dj_App_Request();
        
        // Set test data
        $req_obj->set('msg', 'Hello World');
        $req_obj->set('message', 'Hi There');
        $req_obj->set('contact_form_msg', 'Form Message');
        
        // Test pipe separator - should return first found
        $this->assertEquals('Hello World', $req_obj->get('msg|message|contact_form_msg'));
        $this->assertEquals('Hi There', $req_obj->get('message|msg|contact_form_msg'));
        $this->assertEquals('Form Message', $req_obj->get('contact_form_msg|msg|message'));
        
        // Test with non-existent keys
        $this->assertEmpty($req_obj->get('nonexistent1|nonexistent2'));
        $this->assertEquals('default', $req_obj->get('nonexistent1|nonexistent2', 'default'));
    }

    /**
     * Test get() method with comma separator
     */
    public function testGetMethodWithCommaSeparator()
    {
        $req_obj = new Dj_App_Request();
        
        // Set test data
        $req_obj->set('title', 'Page Title');
        $req_obj->set('page_title', 'Page Title Alt');
        $req_obj->set('header', 'Header Text');
        
        // Test comma separator
        $this->assertEquals('Page Title', $req_obj->get('title,page_title,header'));
        $this->assertEquals('Page Title Alt', $req_obj->get('page_title,title,header'));
        $this->assertEquals('Header Text', $req_obj->get('header,title,page_title'));
    }

    /**
     * Test get() method with semicolon separator
     */
    public function testGetMethodWithSemicolonSeparator()
    {
        $req_obj = new Dj_App_Request();
        
        // Set test data
        $req_obj->set('name', 'John Doe');
        $req_obj->set('full_name', 'John Doe Full');
        $req_obj->set('user_name', 'johndoe');
        
        // Test semicolon separator
        $this->assertEquals('John Doe', $req_obj->get('name;full_name;user_name'));
        $this->assertEquals('John Doe Full', $req_obj->get('full_name;name;user_name'));
        $this->assertEquals('johndoe', $req_obj->get('user_name;name;full_name'));
    }

    /**
     * Test get() method with mixed separators
     */
    public function testGetMethodWithMixedSeparators()
    {
        $req_obj = new Dj_App_Request();
        
        // Set test data
        $req_obj->set('id', '123');
        $req_obj->set('user_id', '456');
        $req_obj->set('item_id', '789');
        $req_obj->set('product_id', '101');
        
        // Test mixed separators - should normalize all to comma and split
        $this->assertEquals('123', $req_obj->get('id|user_id,item_id;product_id'));
        $this->assertEquals('456', $req_obj->get('user_id,id|item_id;product_id'));
        $this->assertEquals('789', $req_obj->get('item_id;id,user_id|product_id'));
        $this->assertEquals('101', $req_obj->get('product_id|id;user_id,item_id'));
    }

    /**
     * Test get() method with whitespace handling
     */
    public function testGetMethodWithWhitespaceHandling()
    {
        $req_obj = new Dj_App_Request();
        
        // Set test data
        $req_obj->set('key1', 'value1');
        $req_obj->set('key2', 'value2');
        $req_obj->set('key3', 'value3');
        
        // Test with spaces around separators
        $this->assertEquals('value1', $req_obj->get(' key1 | key2 , key3 '));
        $this->assertEquals('value2', $req_obj->get('key2 , key1 | key3'));
        $this->assertEquals('value3', $req_obj->get('key3 ; key1 , key2'));
    }

    /**
     * Test get() method with duplicate keys
     */
    public function testGetMethodWithDuplicateKeys()
    {
        $req_obj = new Dj_App_Request();
        
        // Set test data
        $req_obj->set('duplicate', 'first_value');
        $req_obj->set('unique', 'unique_value');
        
        // Test with duplicate keys - should return first occurrence
        $this->assertEquals('first_value', $req_obj->get('duplicate|duplicate|unique'));
        $this->assertEquals('unique_value', $req_obj->get('unique|duplicate|duplicate'));
    }

    /**
     * Test get() method with empty key
     */
    public function testGetMethodWithEmptyKey()
    {
        $req_obj = new Dj_App_Request();
        
        // Set some test data
        $req_obj->set('key1', 'value1');
        $req_obj->set('key2', 'value2');
        
        // Test with empty key - should return all data
        $all_data = $req_obj->get('');
        $this->assertIsArray($all_data);
        $this->assertArrayHasKey('key1', $all_data);
        $this->assertArrayHasKey('key2', $all_data);
        $this->assertEquals('value1', $all_data['key1']);
        $this->assertEquals('value2', $all_data['key2']);
    }

    /**
     * Test get() method with email handling
     */
    public function testGetMethodWithEmailHandling()
    {
        $req_obj = new Dj_App_Request();

        // Set test data with email key
        $req_obj->set('email', 'test+user@example.com');
        $req_obj->set('user_email', 'user+test@domain.com');

        // Test email key handling - should replace spaces with +
        $this->assertEquals('test+user@example.com', $req_obj->get('email'));
        $this->assertEquals('user+test@domain.com', $req_obj->get('user_email'));
    }

    /**
     * Test addQueryParam() with simple key-value pairs
     */
    public function testAddQueryParamSimple()
    {
        // Test adding simple param to clean URL
        $url = Dj_App_Request::addQueryParam('page', 2, '/blog');
        $this->assertEquals('/blog?page=2', $url);

        // Test adding param to URL with existing params
        $url = Dj_App_Request::addQueryParam('page', 3, '/blog?category=news');
        $this->assertEquals('/blog?category=news&page=3', $url);

        // Test replacing existing param
        $url = Dj_App_Request::addQueryParam('page', 5, '/blog?page=2');
        $this->assertEquals('/blog?page=5', $url);
    }

    /**
     * Test addQueryParam() with array parameter (associative array format)
     */
    public function testAddQueryParamWithArrayKeys()
    {
        // Test adding array-style parameter xyz_data[key] with value
        $url = Dj_App_Request::addQueryParam('xyz_data[key]', 'value1', '/test');
        $this->assertStringContainsString('xyz_data%5Bkey%5D=value1', $url, 'Should contain URL-encoded xyz_data[key]=value1');

        // Test adding array-style parameter with multiple keys
        $url = Dj_App_Request::addQueryParam('plugin_data[page]', 2, '/blog');
        $this->assertStringContainsString('plugin_data%5Bpage%5D=2', $url, 'Should contain URL-encoded plugin_data[page]=2');

        // Test adding array-style parameter with hash_id
        $url = Dj_App_Request::addQueryParam('djebel_plugin_static_content_data[hash_id]', 'abc123def456', '/blog');
        $this->assertStringContainsString('djebel_plugin_static_content_data%5Bhash_id%5D=abc123def456', $url, 'Should contain URL-encoded brackets');
    }

    /**
     * Test addQueryParam() with array of key-value pairs
     */
    public function testAddQueryParamWithArrayOfPairs()
    {
        // Test passing array of key-value pairs
        $params = [
            'page' => 2,
            'category' => 'news',
            'tag' => 'php'
        ];
        $url = Dj_App_Request::addQueryParam($params, '/blog');

        $this->assertStringContainsString('page=2', $url);
        $this->assertStringContainsString('category=news', $url);
        $this->assertStringContainsString('tag=php', $url);
    }

    /**
     * Test addQueryParam() with nested array parameters
     */
    public function testAddQueryParamWithNestedArrays()
    {
        // Test adding nested array parameter
        $params = [
            'plugin_data' => [
                'page' => 2,
                'hash_id' => 'abc123'
            ]
        ];
        $url = Dj_App_Request::addQueryParam($params, '/blog');

        // http_build_query creates plugin_data[page]=2&plugin_data[hash_id]=abc123
        $this->assertStringContainsString('plugin_data', $url);
        $this->assertStringContainsString('page', $url);
        $this->assertStringContainsString('2', $url);
        $this->assertStringContainsString('hash_id', $url);
        $this->assertStringContainsString('abc123', $url);
    }

    /**
     * Test addQueryParam() replaces existing array-style params
     */
    public function testAddQueryParamReplacesArrayParams()
    {
        // Test replacing array-style parameter
        $url = '/blog?plugin_data[page]=1';
        $url = Dj_App_Request::addQueryParam('plugin_data[page]', 3, $url);

        // Check for URL-encoded brackets in the result
        $this->assertStringContainsString('plugin_data%5Bpage%5D=3', $url, 'Should contain plugin_data[page]=3 with URL-encoded brackets');
        // Should not contain old value
        $this->assertStringNotContainsString('=1', $url, 'Should not contain old value =1');
    }

    /**
     * Test addQueryParam() with special characters
     */
    public function testAddQueryParamWithSpecialCharacters()
    {
        // Test with special characters that need URL encoding
        $url = Dj_App_Request::addQueryParam('search', 'hello world', '/search');
        $this->assertStringContainsString('search=hello', $url);
        $this->assertStringContainsString('world', $url);

        // Test with array param containing special characters
        $url = Dj_App_Request::addQueryParam('data[name]', 'John Doe', '/profile');
        $this->assertStringContainsString('data', $url);
        $this->assertStringContainsString('name', $url);
        $this->assertStringContainsString('John', $url);
    }

    /**
     * Test addQueryParam() with empty values
     */
    public function testAddQueryParamWithEmptyValues()
    {
        // Test with empty value
        $url = Dj_App_Request::addQueryParam('debug', '', '/test');
        $this->assertStringContainsString('debug', $url);

        // Test with zero value
        $url = Dj_App_Request::addQueryParam('page', 0, '/blog');
        $this->assertStringContainsString('page=0', $url);
    }

    /**
     * Test addQueryParam() without URL parameter (uses current request URL)
     */
    public function testAddQueryParamWithoutUrl()
    {
        // Test with explicit URL since REQUEST_URI may not be set consistently in tests
        // The method should use getRequestUrl() internally which reads from $_SERVER
        $url1 = Dj_App_Request::addQueryParam('new', 'value', '/current/page?existing=param');
        $this->assertStringContainsString('new=value', $url1);
        $this->assertStringContainsString('existing=param', $url1);

        // Test that empty URL parameter defaults to current request
        // Since we can't reliably test singleton behavior, we test with explicit URL
        $url2 = Dj_App_Request::addQueryParam('page', 2, '');
        $this->assertStringContainsString('page=2', $url2);
    }

    /**
     * Test addQueryParam() with real-world blog plugin scenario
     */
    public function testAddQueryParamBlogPluginScenario()
    {
        // Simulate blog plugin pagination URL generation
        $base_url = '/blog';

        // Add page parameter using array notation
        $url = Dj_App_Request::addQueryParam('djebel_plugin_static_content_data[page]', 2, $base_url);

        $this->assertStringContainsString('djebel_plugin_static_content_data%5Bpage%5D=2', $url, 'Should contain URL-encoded djebel_plugin_static_content_data[page]=2');

        // Simulate adding hash_id parameter
        $url = Dj_App_Request::addQueryParam('djebel_plugin_static_content_data[hash_id]', 'abc123def456', $url);

        $this->assertStringContainsString('djebel_plugin_static_content_data%5Bhash_id%5D=abc123def456', $url, 'Should contain URL-encoded hash_id');
        $this->assertStringContainsString('page', $url, 'Should still have page param');
    }

    /**
     * Test addQueryParam() replacing existing params with mixed types
     */
    public function testAddQueryParamReplaceExistingMixed()
    {
        // Test replacing simple param when URL has both simple and array params
        $url = '/blog?page=1&category=news&plugin_data[key]=value';
        $url = Dj_App_Request::addQueryParam('page', 3, $url);

        $this->assertStringContainsString('page=3', $url, 'Should update page to 3');
        $this->assertStringContainsString('category=news', $url, 'Should keep category param');
        $this->assertStringContainsString('plugin_data', $url, 'Should keep plugin_data array param');
        $this->assertStringNotContainsString('page=1', $url, 'Should not contain old page value');

        // Test replacing array param when URL has multiple params
        $url = '/blog?page=2&plugin_data[page]=1&category=news';
        $url = Dj_App_Request::addQueryParam('plugin_data[page]', 5, $url);

        $this->assertStringContainsString('plugin_data%5Bpage%5D=5', $url, 'Should update plugin_data[page] to 5');
        $this->assertStringContainsString('page=2', $url, 'Should keep simple page param');
        $this->assertStringContainsString('category=news', $url, 'Should keep category param');
        $this->assertStringNotContainsString('plugin_data%5Bpage%5D=1', $url, 'Should not contain old plugin_data[page] value');

        // Test updating multiple array keys for same namespace
        $url = '/blog?djebel_plugin_static_content_data[page]=1&djebel_plugin_static_content_data[hash_id]=old123';
        $url = Dj_App_Request::addQueryParam('djebel_plugin_static_content_data[page]', 3, $url);

        $this->assertStringContainsString('djebel_plugin_static_content_data%5Bpage%5D=3', $url, 'Should update page to 3');
        $this->assertStringContainsString('hash_id', $url, 'Should keep hash_id param');
        $this->assertStringContainsString('old123', $url, 'Should keep old hash_id value since we only updated page');
        $this->assertStringNotContainsString('page%5D=1', $url, 'Should not contain old page value');
    }

    /**
     * Test get() method with empty array default value
     * Ensures that when passing [] as default, non-existent keys return an array
     */
    public function testGetMethodWithArrayDefault()
    {
        $req_obj = new Dj_App_Request();

        // Test that when passing empty array as default, non-existent key returns array
        $result = $req_obj->get('non_existent_key', []);
        $this->assertIsArray($result, 'Should return array when default is array');
        $this->assertEmpty($result, 'Returned array should be empty');

        // Test with existing string value - should be cast to array when default is array
        $req_obj->set('some_key', 'string_value');
        $result = $req_obj->get('some_key', []);
        $this->assertIsArray($result, 'Should cast string to array when default is array');
        $this->assertEquals(['string_value'], $result, 'Should wrap string value in array');

        // Test with existing array value - should remain array
        $req_obj->set('array_key', ['value1', 'value2']);
        $result = $req_obj->get('array_key', []);
        $this->assertIsArray($result, 'Should remain array');
        $this->assertEquals(['value1', 'value2'], $result, 'Should return original array');

        // Test with plugin params scenario - non-existent key returns empty array
        $plugin_params = $req_obj->get('djebel_plugin_static_content_data', []);
        $this->assertIsArray($plugin_params, 'Plugin params should be array when default is []');
        $this->assertEmpty($plugin_params, 'Non-existent plugin params should be empty array');

        // Test setting array and retrieving with array default - should match exactly
        $expected_data = [
            'page' => 2,
            'hash_id' => 'abc123def456',
            'category' => 'news'
        ];
        $req_obj->set('plugin_data', $expected_data);
        $retrieved_data = $req_obj->get('plugin_data', []);

        $this->assertIsArray($retrieved_data, 'Retrieved data should be array');
        $this->assertEquals($expected_data, $retrieved_data, 'Retrieved array should match exactly what was set');
        $this->assertArrayHasKey('page', $retrieved_data, 'Should have page key');
        $this->assertArrayHasKey('hash_id', $retrieved_data, 'Should have hash_id key');
        $this->assertArrayHasKey('category', $retrieved_data, 'Should have category key');
        $this->assertEquals(2, $retrieved_data['page'], 'Page value should be 2');
        $this->assertEquals('abc123def456', $retrieved_data['hash_id'], 'Hash ID should match');
        $this->assertEquals('news', $retrieved_data['category'], 'Category should be news');
    }

    /**
     * A zero is a value the visitor sent (?enabled=0 means off), so it must never turn into the
     * default. Only a missing or blank field does.
     */
    public function testGetKeepsZeroAndDefaultsMissingOrBlank()
    {
        $req_obj = new Dj_App_Request();
        $req_obj->set('zero', '0');
        $req_obj->set('blank', '');

        $zero_val = $req_obj->get('zero', 'fallback');

        $this->assertSame('0', $zero_val);

        $zero_no_default_val = $req_obj->get('zero');

        $this->assertSame('0', $zero_no_default_val);

        $blank_val = $req_obj->get('blank', 'fallback');

        $this->assertSame('fallback', $blank_val);

        $missing_val = $req_obj->get('missing', 'fallback');

        $this->assertSame('fallback', $missing_val);
    }

    /**
     * The first listed key with a value wins, a zero included; the default comes back only when
     * every key is missing or blank.
     */
    public function testGetMultipleKeysStopsAtZero()
    {
        $req_obj = new Dj_App_Request();
        $req_obj->set('blank', '');
        $req_obj->set('zero', '0');
        $req_obj->set('word', 'yes');

        $zero_val = $req_obj->get('missing|blank|zero|word', 'fallback');

        $this->assertSame('0', $zero_val);

        $nothing_val = $req_obj->get('missing|blank', 'fallback');

        $this->assertSame('fallback', $nothing_val);
    }

    /**
     * With an array default a zero comes back wrapped like any other value, while a blank field
     * still takes the default.
     */
    public function testGetArrayDefaultWrapsZero()
    {
        $req_obj = new Dj_App_Request();
        $req_obj->set('zero', '0');
        $req_obj->set('blank', '');

        $zero_val = $req_obj->get('zero', []);

        $this->assertSame([ '0', ], $zero_val);

        $blank_val = $req_obj->get('blank', []);

        $this->assertIsArray($blank_val);
        $this->assertEmpty($blank_val);
    }

    /**
     * Pins that an int default is enough to get an int back, so a read needs no type flag: a
     * number sent as text, a missing field, text that is not a number and a value with markup
     * after its digits all come back as ints. A text default and a named type keep deciding.
     */
    public function testGetIntDefaultReturnsAnInt()
    {
        $req_obj = new Dj_App_Request();
        $req_obj->set('count', '42');
        $req_obj->set('word', 'abc');
        $req_obj->set('quoted', '12" onclick="x');
        $req_obj->set('price', '19.99');

        $count_val = $req_obj->get('count', 0);

        $this->assertSame(42, $count_val);

        $missing_val = $req_obj->get('missing', 7);

        $this->assertSame(7, $missing_val);

        $word_val = $req_obj->get('word', 0);

        $this->assertSame(0, $word_val);

        $quoted_val = $req_obj->get('quoted', 0);

        $this->assertSame(12, $quoted_val);

        $text_default_val = $req_obj->get('count', '0');

        $this->assertSame('42', $text_default_val);

        $float_val = $req_obj->get('price', 0, Dj_App_Request::FLOAT);

        $this->assertSame(19.99, $float_val);
    }

    /**
     * Pins that a float default is enough to get a float back, a zero included.
     */
    public function testGetFloatDefaultReturnsAFloat()
    {
        $req_obj = Dj_App_Request::getInstance();

        try {
            $req_obj->set('price', '19.99');

            $price_val = $req_obj->get('price', 1.5);

            $this->assertSame(19.99, $price_val);

            $req_obj->set('price', '0');

            $zero_val = $req_obj->get('price', 1.5);

            $this->assertSame(0.0, $zero_val, 'a zero that was sent beats the default');
        } finally {
            $req_obj->set('price', null);
        }
    }

    /**
     * Pins that a true or false default reads the field as a yes or no. A plain cast would read the
     * words false, no and off as true. A ticked checkbox sends the word on.
     */
    public function testGetBoolDefaultReadsAYesOrNo()
    {
        $req_obj = Dj_App_Request::getInstance();

        $cases = [
            [ 'value' => '1', 'expected' => true, ],
            [ 'value' => 'true', 'expected' => true, ],
            [ 'value' => 'Yes', 'expected' => true, ],
            [ 'value' => 'on', 'expected' => true, ],
            [ 'value' => '0', 'expected' => false, ],
            [ 'value' => 'false', 'expected' => false, ],
            [ 'value' => 'No', 'expected' => false, ],
            [ 'value' => 'off', 'expected' => false, ],
            [ 'value' => 'maybe', 'expected' => false, ],
        ];

        try {
            foreach ($cases as $case) {
                $req_obj->set('agree', $case['value']);

                // The opposite default, so an answer that only echoes the default fails.
                $opposite_default = !$case['expected'];
                $agree_val = $req_obj->get('agree', $opposite_default);

                $this->assertSame($case['expected'], $agree_val, "sent: {$case['value']}");
            }
        } finally {
            $req_obj->set('agree', null);
        }
    }

    /**
     * Pins that a missing, blank or spaces-only field gives the default with its type intact: false
     * stays false and never becomes an empty text.
     */
    public function testGetDefaultKeepsItsTypeWhenNothingIsSent()
    {
        $req_obj = Dj_App_Request::getInstance();
        $defaults = [ 'word', 7, 1.5, true, false, null, [ 'd', ], ];
        $nothing_keys = [ 'missing_key', 'blank', 'spaces', 'missing_key|blank|spaces', ];

        try {
            $req_obj->set('blank', '');
            $req_obj->set('spaces', '   ');

            foreach ($defaults as $default) {
                foreach ($nothing_keys as $nothing_key) {
                    $nothing_val = $req_obj->get($nothing_key, $default);

                    $this->assertSame($default, $nothing_val, "key: {$nothing_key}");
                }
            }
        } finally {
            $req_obj->set('blank', null);
            $req_obj->set('spaces', null);
        }
    }

    /**
     * Pins that ?name[]=x never hands a list to a read that takes none: cast to a number it would
     * be 1, the id of a real record. Only an array or a null default gets the list.
     */
    public function testGetGivesAListOnlyToAReadThatTakesOne()
    {
        $req_obj = Dj_App_Request::getInstance();

        try {
            $req_obj->set('name', [ 'x', ]);
            $req_obj->set('nick', 'shorty');

            $text_val = $req_obj->get('name');

            $this->assertSame('', $text_val, 'text, not null and not a list');

            $id_val = $req_obj->get('name', 0);

            $this->assertSame(0, $id_val);

            $forced_id_val = $req_obj->get('name', '', Dj_App_Request::INT);

            $this->assertSame(0, $forced_id_val);

            $price_val = $req_obj->get('name', 1.5);

            $this->assertSame(1.5, $price_val);

            $agree_val = $req_obj->get('name', false);

            $this->assertFalse($agree_val);

            $next_key_val = $req_obj->get('name|nick');

            $this->assertSame('shorty', $next_key_val, 'the next name in the list answers');

            $list_val = $req_obj->get('name', []);

            $this->assertSame([ 'x', ], $list_val);

            $as_sent_val = $req_obj->get('name', null);

            $this->assertSame([ 'x', ], $as_sent_val);
        } finally {
            $req_obj->set('name', null);
            $req_obj->set('nick', null);
        }
    }

    /**
     * Pins that a doubled separator is skipped. An empty name asks get() for the whole request.
     */
    public function testGetSkipsAnEmptyNameInTheList()
    {
        $req_obj = Dj_App_Request::getInstance();

        try {
            $req_obj->set('word', 'yes');

            $word_val = $req_obj->get('missing_key||word');

            $this->assertSame('yes', $word_val);
        } finally {
            $req_obj->set('word', null);
        }
    }

    /**
     * Pins that a false in a JSON body is a value the client sent, so it beats a true default.
     */
    public function testSanitizeDataKeepsAJsonFalse()
    {
        $req_obj = Dj_App_Request::getInstance();

        try {
            $json_data = Dj_App_String_Util::jsonDecode('{"agree": false, "terms": true}');
            $clean_data = $req_obj->sanitizeData($json_data);

            $req_obj->set('agree', $clean_data['agree']);
            $agree_val = $req_obj->get('agree', true);

            $this->assertFalse($agree_val);

            $req_obj->set('terms', $clean_data['terms']);
            $terms_val = $req_obj->get('terms', false);

            $this->assertTrue($terms_val);
        } finally {
            $req_obj->set('agree', null);
            $req_obj->set('terms', null);
        }
    }

    /**
     * Pins that a visitor's text arrives whole when it holds a "<" that can't open a tag. A message cut
     * there reaches the site's owner as if it were complete.
     */
    public function testSanitizeDataKeepsALessThanSignInText()
    {
        $req_obj = Dj_App_Request::getInstance();

        $texts = [
            'I <3 you. My budget is <500 EUR, call me on 0888',
            'Обичам <3 сайта ви, бюджет <500 лв. 🎉',
            'a <= b <- c',
            'x < 5 and y > 3',
            'ends with <',
            '<<3',
            'Tom & Jerry > all',
        ];

        foreach ($texts as $text) {
            $clean_text = $req_obj->sanitizeData($text);

            $this->assertSame($text, $clean_text);
        }

        $nested_data = [ 'items' => [ 'I <3 you', ], ];
        $clean_nested_data = $req_obj->sanitizeData($nested_data);

        $this->assertSame($nested_data, $clean_nested_data);
    }

    /**
     * Pins what still goes: a real tag, and every trick that could turn a kept "<" back into one.
     */
    public function testSanitizeDataTakesTagsOut()
    {
        $req_obj = Dj_App_Request::getInstance();

        $expected_texts = [
            '<b>bold</b> <script>alert(1)</script>' => 'bold alert(1)',
            'I <3 you <script>alert(1)</script>' => 'I <3 you alert(1)',
            '<img src=x onerror=alert(1)>' => '',
            '<<x>img src=x onerror=alert(1)>' => 'img src=x onerror=alert(1)>',
            '<<<x>/script>' => '/script>',
            '<!-- note -->text' => 'text',
            "\x01script>alert(1)" => "\x01script>alert(1)",
            "<3 \x01script>alert(1)" => '<3 script>alert(1)',
            "<\x01script>alert(1)" => 'alert(1)',
            "<\0script>alert(1)" => 'alert(1)',
        ];

        foreach ($expected_texts as $text => $expected_text) {
            $clean_text = $req_obj->sanitizeData($text);

            $this->assertSame($expected_text, $clean_text);
        }
    }

    /**
     * Pins that no text can open a tag once it is cleaned, by trying every one of up to 5 of the
     * characters that decide it.
     */
    public function testSanitizeDataNeverLeavesAnOpenTag()
    {
        $req_obj = Dj_App_Request::getInstance();
        $chars = [ '<', '>', 'a', '3', '/', '"', "\x01", ];
        $max_len = 5;
        $texts = [ '', ];
        $open_tags = [];

        for ($len = 1; $len <= $max_len; $len++) {
            $longer_texts = [];

            foreach ($texts as $text) {
                foreach ($chars as $char) {
                    $longer_texts[] = $text . $char;
                }
            }

            $texts = $longer_texts;
            $clean_texts = $req_obj->sanitizeData($texts);
            $len_open_tags = preg_grep('#<[a-z/!?]#i', $clean_texts);
            $open_tags = array_merge($open_tags, $len_open_tags);
        }

        $this->assertCount(16807, $texts);
        $this->assertEmpty($open_tags);
    }

    /**
     * url() prepends the web path to a module path on a subdir mount.
     */
    public function testUrlPrependsWebPathForSubdir()
    {
        $_SERVER['PHP_SELF'] = '/success.php';
        $_SERVER['SCRIPT_NAME'] = '/success.php';
        $_SERVER['HTTP_X_FORWARDED_PREFIX'] = '/myapp';

        $req_obj = new Dj_App_Request();
        $url = $req_obj->url('/stats/daily');

        $this->assertEquals('/myapp/stats/daily', $url, 'web path is prepended to the module path');
    }

    /**
     * url() at the domain root (getWebPath() returns '/') must NOT double the slash.
     */
    public function testUrlAtDomainRootHasNoDoubleSlash()
    {
        $_SERVER['PHP_SELF'] = '/success.php';
        $_SERVER['SCRIPT_NAME'] = '/success.php';
        unset($_SERVER['HTTP_X_FORWARDED_PREFIX']);

        $req_obj = new Dj_App_Request();
        $url = $req_obj->url('/stats/daily');

        $this->assertEquals('/stats/daily', $url, 'root web path collapses to no prefix, no double slash');
    }

    /**
     * url() ensures the module path's leading slash even when the caller omits it.
     */
    public function testUrlAddsLeadingSlashToModulePath()
    {
        $_SERVER['PHP_SELF'] = '/success.php';
        $_SERVER['SCRIPT_NAME'] = '/success.php';
        $_SERVER['HTTP_X_FORWARDED_PREFIX'] = '/myapp';

        $req_obj = new Dj_App_Request();
        $url = $req_obj->url('stats/daily');

        $this->assertEquals('/myapp/stats/daily', $url, 'leading slash added to a bare module path');
    }

    /**
     * url() with no path is the site's own root on a subdir mount, so a caller never spells
     * out '/' to get it.
     */
    public function testUrlDefaultsToSiteRootForSubdir()
    {
        $_SERVER['PHP_SELF'] = '/success.php';
        $_SERVER['SCRIPT_NAME'] = '/success.php';
        $_SERVER['HTTP_X_FORWARDED_PREFIX'] = '/myapp';

        $req_obj = new Dj_App_Request();
        $url = $req_obj->url();

        $this->assertEquals('/myapp/', $url, 'no path means the site root, with its slash');
    }

    /**
     * url() with no path at the domain root is a single '/', never empty and never '//'.
     */
    public function testUrlDefaultsToSiteRootAtDomainRoot()
    {
        $_SERVER['PHP_SELF'] = '/success.php';
        $_SERVER['SCRIPT_NAME'] = '/success.php';
        unset($_SERVER['HTTP_X_FORWARDED_PREFIX']);

        $req_obj = new Dj_App_Request();
        $url = $req_obj->url();

        $this->assertEquals('/', $url, 'no path at the domain root is one slash');
    }

    /**
     * isHttps() is true when the HTTPS server var is a non-'off' value (e.g. 'on').
     */
    public function testIsHttpsTrueWhenHttpsServerVarOn()
    {
        unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
        $_SERVER['HTTPS'] = 'on';

        $req_obj = Dj_App_Request::getInstance();
        $is_https = $req_obj->isHttps();

        $this->assertTrue($is_https, "HTTPS='on' should be detected as HTTPS");
    }

    /**
     * isHttps() also treats other non-'off' HTTPS values (e.g. '1') as secure.
     */
    public function testIsHttpsTrueWhenHttpsServerVarOne()
    {
        unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
        $_SERVER['HTTPS'] = '1';

        $req_obj = Dj_App_Request::getInstance();
        $is_https = $req_obj->isHttps();

        $this->assertTrue($is_https, "HTTPS='1' should be detected as HTTPS");
    }

    /**
     * HTTPS='off', the IIS spelling, must read as not secure.
     */
    public function testIsHttpsFalseWhenHttpsServerVarOff()
    {
        unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
        $_SERVER['HTTPS'] = 'off';

        $req_obj = Dj_App_Request::getInstance();
        $is_https = $req_obj->isHttps();

        $this->assertFalse($is_https, "HTTPS='off' should NOT be detected as HTTPS");
    }

    /**
     * isHttps() is false with no HTTPS var and no forwarded-proto header (plain HTTP).
     */
    public function testIsHttpsFalseWhenNoHttpsSignals()
    {
        unset($_SERVER['HTTPS']);
        unset($_SERVER['HTTP_X_FORWARDED_PROTO']);

        $req_obj = Dj_App_Request::getInstance();
        $is_https = $req_obj->isHttps();

        $this->assertFalse($is_https, 'no HTTPS signals should be plain HTTP');
    }

    /**
     * isHttps() honors X-Forwarded-Proto=https set by a TLS-terminating proxy / load balancer.
     */
    public function testIsHttpsTrueWhenForwardedProtoHttps()
    {
        unset($_SERVER['HTTPS']);
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

        $req_obj = Dj_App_Request::getInstance();
        $is_https = $req_obj->isHttps();

        $this->assertTrue($is_https, 'X-Forwarded-Proto=https should be detected as HTTPS');
    }

    /**
     * isHttps() is false when the forwarded-proto header says http.
     */
    public function testIsHttpsFalseWhenForwardedProtoHttp()
    {
        unset($_SERVER['HTTPS']);
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';

        $req_obj = Dj_App_Request::getInstance();
        $is_https = $req_obj->isHttps();

        $this->assertFalse($is_https, 'X-Forwarded-Proto=http should be plain HTTP');
    }

    /**
     * Pins that the site's address names only the host the request was sent to. Another header may
     * add a port to that host but never name another one, and a value that is no host name is
     * passed over: the address goes into every link of the page, and a cache may give that page to
     * other visitors.
     */
    public function testGetSiteUrlKeepsTheRequestedHost()
    {
        $site_url_cases = [
            'a host' => [
                'headers' => [ 'HTTP_HOST' => 'example.com', ],
                'site_url' => 'http://example.com/',
            ],
            'a host with www' => [
                'headers' => [ 'HTTP_HOST' => 'www.example.com', ],
                'site_url' => 'http://example.com/',
            ],
            'a host with a port' => [
                'headers' => [ 'HTTP_HOST' => 'app_dev:8443', ],
                'site_url' => 'http://app_dev:8443/',
            ],
            'an IPv6 address with a port' => [
                'headers' => [ 'HTTP_HOST' => '[::1]:8080', ],
                'site_url' => 'http://[::1]:8080/',
            ],
            'a proxy that adds the port' => [
                'headers' => [ 'HTTP_HOST' => 'example.com', 'HTTP_X_FORWARDED_HOST' => 'example.com:3443', ],
                'site_url' => 'http://example.com:3443/',
            ],
            'a proxy that sends no Host' => [
                'headers' => [ 'HTTP_X_FORWARDED_HOST' => 'example.com:3443', 'SERVER_NAME' => 'internal', ],
                'site_url' => 'http://example.com:3443/',
            ],
            'the server name alone' => [
                'headers' => [ 'SERVER_NAME' => 'example.com', ],
                'site_url' => 'http://example.com/',
            ],
            'another host with a port' => [
                'headers' => [ 'HTTP_HOST' => 'example.com', 'HTTP_X_FORWARDED_HOST' => 'evil.example:443', ],
                'site_url' => 'http://example.com/',
            ],
            'another host that starts with the same name' => [
                'headers' => [ 'HTTP_HOST' => 'example.com', 'HTTP_X_FORWARDED_HOST' => 'example.com.evil.example:443', ],
                'site_url' => 'http://example.com/',
            ],
            'markup in the forwarded host' => [
                'headers' => [ 'HTTP_HOST' => 'example.com', 'HTTP_X_FORWARDED_HOST' => 'x"><b>y</b>:443', ],
                'site_url' => 'http://example.com/',
            ],
            'markup in the host' => [
                'headers' => [ 'HTTP_HOST' => 'x"onclick="y:443', 'SERVER_NAME' => 'example.com', ],
                'site_url' => 'http://example.com/',
            ],
            'a slash in the host' => [
                'headers' => [ 'HTTP_HOST' => 'evil.example/x', 'SERVER_NAME' => 'example.com', ],
                'site_url' => 'http://example.com/',
            ],
            'raw Cyrillic in the host' => [
                'headers' => [ 'HTTP_HOST' => 'пример.бг', 'SERVER_NAME' => 'example.com', ],
                'site_url' => 'http://example.com/',
            ],
            'nothing but markup' => [
                'headers' => [ 'HTTP_HOST' => 'x"onclick="y', ],
                'site_url' => '',
            ],
        ];

        $djebel_dir = dirname(__DIR__, 3);
        $request_data_dir = DJEBEL_APP_TEST_DATA_DIR . '/request';
        $report_cmd = [ PHP_BINARY, $request_data_dir . '/site_url_report.php', $djebel_dir, ];

        $child_streams = [
            1 => [ 'pipe', 'w', ],
            2 => [ 'redirect', 1, ],
        ];

        foreach ($site_url_cases as $case_name => $site_url_case) {
            // A private dir with no config in it, so a configured address never answers for the headers
            $child_env = [
                'DJEBEL_APP_CORE_RUN' => '0',
                'DJEBEL_APP_PRIVATE_DIR' => $request_data_dir,
            ];

            $child_env = array_replace($child_env, $site_url_case['headers']);
            $proc = proc_open($report_cmd, $child_streams, $pipes, null, $child_env);
            $this->assertIsResource($proc, "$case_name: the child process started");

            $site_url = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            $exit_code = proc_close($proc);

            $this->assertSame(0, $exit_code, "$case_name: the child process ended well");
            $this->assertSame($site_url_case['site_url'], $site_url, $case_name);
        }
    }

    /**
     * valueMatches() tests the request value against a SEPARATED list of accepted
     * values, trimming each candidate first — so ' live ' written with padding in the
     * list still matches a stored 'live'. The method had no coverage at all.
     */
    public function testValueMatchesSeparatedListIgnoringPadding()
    {
        $req_obj = new Dj_App_Request();
        $req_obj->set('mode', 'live');

        $exact_res = $req_obj->valueMatches('mode', 'live');

        $this->assertTrue($exact_res);

        $case_res = $req_obj->valueMatches('mode', 'LIVE');

        $this->assertTrue($case_res);

        // Each entry is padded; without the trim none of them would match.
        $padded_res = $req_obj->valueMatches('mode', ' draft , live , archived ');

        $this->assertTrue($padded_res);

        $pipe_res = $req_obj->valueMatches('mode', 'draft | live | archived');

        $this->assertTrue($pipe_res);

        $absent_res = $req_obj->valueMatches('mode', 'draft,archived');

        $this->assertFalse($absent_res);
    }

    /**
     * The candidates go through the project trim, which also removes INNER null bytes —
     * the one thing native trim does not do, since its charlist only strips them from
     * the ends. A value carrying an embedded null cannot slip past the comparison by
     * looking different from the entry it should have matched.
     */
    public function testValueMatchesStripsInnerNullBytes()
    {
        $req_obj = new Dj_App_Request();
        $req_obj->set('mode', 'live');

        $null_byte_res = $req_obj->valueMatches('mode', "draft,li\0ve");

        $this->assertTrue($null_byte_res);
    }

    public function testValueMatchesEmptyHandling()
    {
        $req_obj = new Dj_App_Request();

        // Nothing asked for, nothing stored — treated as a match.
        $both_empty_res = $req_obj->valueMatches('missing_key', '');

        $this->assertTrue($both_empty_res);

        // Something expected, nothing stored — not a match.
        $no_value_res = $req_obj->valueMatches('missing_key', 'live');

        $this->assertFalse($no_value_res);
    }

    /**
     * Pins a 0 as a value like any other: it matches in a list and alone, and a blank never
     * passes for it, in either direction.
     */
    public function testValueMatchesTreatsZeroAsAValue()
    {
        $req_obj = Dj_App_Request::getInstance();

        try {
            $req_obj->set('compare_zero', '0');

            $list_res = $req_obj->valueMatches('compare_zero', '0,1');

            $this->assertTrue($list_res);

            $single_res = $req_obj->valueMatches('compare_zero', '0');

            $this->assertTrue($single_res);

            $other_list_res = $req_obj->valueMatches('compare_zero', '1,2');

            $this->assertFalse($other_list_res);

            $nothing_asked_res = $req_obj->valueMatches('compare_zero', '');

            $this->assertFalse($nothing_asked_res);

            $nothing_sent_res = $req_obj->valueMatches('missing_key', '0');

            $this->assertFalse($nothing_sent_res);
        } finally {
            $req_obj->set('compare_zero', null);
        }
    }

    /**
     * Pins a plain no for a single accepted value that differs, the most ordinary way to call this.
     */
    public function testValueMatchesReturnsFalseForASingleValueThatDiffers()
    {
        $req_obj = Dj_App_Request::getInstance();

        try {
            $req_obj->set('compare_mode', 'live');

            $differs_res = $req_obj->valueMatches('compare_mode', 'draft');

            $this->assertFalse($differs_res);
        } finally {
            $req_obj->set('compare_mode', null);
        }
    }

    /**
     * Pins a plain no for a request value that isn't text: ?mode[]=live arrives as an array, and
     * a visitor must not be able to turn that into an error or a match. A list handed in as an
     * array gets the same answer. The word Array is what an array reads as once cast to text, so
     * a cast that ran before the check would match it.
     */
    public function testValueMatchesRefusesAnArrayValue()
    {
        $req_obj = Dj_App_Request::getInstance();

        try {
            $req_obj->set('compare_list_val', [ 'live', ]);

            $array_val_res = $req_obj->valueMatches('compare_list_val', 'Array');

            $this->assertFalse($array_val_res);

            $blank_res = $req_obj->valueMatches('compare_list_val', '');

            $this->assertFalse($blank_res, 'a list is not a blank field');

            $req_obj->set('compare_state', 'Array');

            $array_list_res = $req_obj->valueMatches('compare_state', [ 'live', ]);

            $this->assertFalse($array_list_res);
        } finally {
            $req_obj->set('compare_list_val', null);
            $req_obj->set('compare_state', null);
        }
    }

    /**
     * Pins the cast on a multi-key read, which takes its own route through get(): a number comes
     * back as a number whether a key held it or none did, the same as for a single key.
     */
    public function testGetCastsTheValueOfAMultiKeyRead()
    {
        $req_obj = Dj_App_Request::getInstance();

        try {
            $req_obj->set('multi_key_count', '42');

            $found_res = $req_obj->get('missing_key|multi_key_count', '', Dj_App_Request::INT);

            $this->assertSame(42, $found_res);

            $float_res = $req_obj->get('missing_key|multi_key_count', '', Dj_App_Request::FLOAT);

            $this->assertSame(42.0, $float_res);

            $nothing_found_res = $req_obj->get('missing_key|other_key', '', Dj_App_Request::INT);

            $this->assertSame(0, $nothing_found_res);
        } finally {
            $req_obj->set('multi_key_count', null);
        }
    }

    /**
     * Pins list entries compared the way a single value is: as text, without regard for case. As
     * numbers, 0e5 and 0 would be the same value.
     */
    public function testValueMatchesComparesListEntriesAsText()
    {
        $req_obj = Dj_App_Request::getInstance();

        try {
            $req_obj->set('compare_number_like', '0e5');

            $number_like_res = $req_obj->valueMatches('compare_number_like', '0,1');

            $this->assertFalse($number_like_res);

            $req_obj->set('compare_mode', 'live');

            $case_res = $req_obj->valueMatches('compare_mode', 'LIVE,draft');

            $this->assertTrue($case_res);
        } finally {
            $req_obj->set('compare_number_like', null);
            $req_obj->set('compare_mode', null);
        }
    }

    /**
     * Pins the contract every caller branches on: a case-insensitive substring test with
     * regex characters taken literally. assertFalse, not assertEmpty, so a 0 slipping out in
     * place of false fails here.
     */
    public function testRequestUrlMatchesIsACaseInsensitiveSubstringTest()
    {
        $req_obj = Dj_App_Request::getInstance();

        $mixed_case_res = $req_obj->requestUrlMatches('/Login', '/user/login/');

        $this->assertTrue($mixed_case_res);

        $other_page_res = $req_obj->requestUrlMatches('/login', '/blog');

        $this->assertFalse($other_page_res);

        // The dot must not stand for any character.
        $literal_miss_res = $req_obj->requestUrlMatches('/a.b', '/axb');

        $this->assertFalse($literal_miss_res);

        $literal_hit_res = $req_obj->requestUrlMatches('/a.b', '/a.b/c');

        $this->assertTrue($literal_hit_res);
    }

    public function testRequestUrlMatchesAnyOfThePipedAlternatives()
    {
        $req_obj = Dj_App_Request::getInstance();

        $second_res = $req_obj->requestUrlMatches('/shop|/cart', '/cart/');

        $this->assertTrue($second_res);

        $neither_res = $req_obj->requestUrlMatches('/shop|/cart', '/blog');

        $this->assertFalse($neither_res);

        // A hand-written list carries spaces around the bars.
        $padded_res = $req_obj->requestUrlMatches('/shop | /cart', '/cart');

        $this->assertTrue($padded_res);
    }

    /**
     * Nothing to look for is not a match — a trailing bar must not read as "everywhere".
     */
    public function testRequestUrlMatchesRefusesAnEmptyPage()
    {
        $req_obj = Dj_App_Request::getInstance();

        $empty_res = $req_obj->requestUrlMatches('', '/blog');

        $this->assertFalse($empty_res);

        $trailing_bar_miss_res = $req_obj->requestUrlMatches('/a|', '/blog');

        $this->assertFalse($trailing_bar_miss_res);

        $trailing_bar_hit_res = $req_obj->requestUrlMatches('/a|', '/a');

        $this->assertTrue($trailing_bar_hit_res);
    }

    public function testRequestUrlMatchesDefaultsToTheCurrentRequest()
    {
        $req_obj = Dj_App_Request::getInstance();

        // Under the suite the request is the site root.
        $root_res = $req_obj->requestUrlMatches('/');

        $this->assertTrue($root_res);
    }

    public function testRequestUrlMatchesThrowsOnANonScalarPage()
    {
        $req_obj = Dj_App_Request::getInstance();
        $code = '';

        try {
            $req_obj->requestUrlMatches([ '/login', ], '/login');
        } catch (Dj_App_Validation_Exception $e) {
            $code = $e->getErrorCode();
        }

        $this->assertEquals('app.core.request.request_url_matches.not_scalar', $code);
    }

    public static function interceptAppExit($ctx)
    {
        throw new Exception('dj_app_exit_intercepted');
    }

    /**
     * A callback param must never turn the answer into JavaScript that a page on another
     * site could load with a <script> tag.
     */
    public function testJsonIgnoresACallbackParam()
    {
        Dj_App_Hooks::addAction('app.exit', ['Dj_App_Request_Test', 'interceptAppExit']);
        ob_start();

        $buff = '';
        $exit_msg = '';

        try {
            $saved_request = $_REQUEST;
            $_REQUEST['callback'] = 'stealData';

            $answer = [
                'status' => true,
                'data' => [ 'secret' => 'value', ],
            ];

            $req_obj = Dj_App_Request::getInstance();
            $req_obj->json($answer);
        } catch (Exception $e) {
            $exit_msg = $e->getMessage();
        } finally {
            $buff = ob_get_clean();
            $_REQUEST = $saved_request;
            $exit_listener_removed = Dj_App_Hooks::removeAction('app.exit', ['Dj_App_Request_Test', 'interceptAppExit']);
        }

        $this->assertEquals('dj_app_exit_intercepted', $exit_msg);
        $this->assertNotEmpty($exit_listener_removed);

        $buff = Dj_App_String_Util::trim($buff);

        $this->assertStringNotContainsString('stealData', $buff);
        $this->assertStringStartsWith('{', $buff);

        $decoded = json_decode($buff, true);

        $this->assertEquals('value', $decoded['data']['secret']);
    }

    /**
     * Pins one Result per request, a success until something marks it, so every part of a request
     * marks the same object. It is put back afterwards, since the request object lives for the run.
     */
    public function testGetResultIsOnePerRequest()
    {
        $req_obj = Dj_App_Request::getInstance();
        $first_res_obj = $req_obj->getResult();
        $second_res_obj = $req_obj->getResult();

        $this->assertSame($first_res_obj, $second_res_obj);
        $this->assertTrue($first_res_obj->status());
    }

    /**
     * Pins json() copying its answer's status into the request's Result, so a JSON failure sent
     * with a 200 still reads as a failure at the end of the request.
     */
    public function testJsonCopiesItsStatusIntoTheResult()
    {
        $req_obj = Dj_App_Request::getInstance();
        $response_res_obj = $req_obj->getResult();

        Dj_App_Hooks::addAction('app.exit', ['Dj_App_Request_Test', 'interceptAppExit']);
        ob_start();

        $exit_msg = '';

        try {
            $answer_res_obj = new Dj_App_Result();
            $answer_res_obj->status(false);
            $req_obj->json($answer_res_obj);
        } catch (Exception $e) {
            $exit_msg = $e->getMessage();
        } finally {
            ob_end_clean();
            $json_status = $response_res_obj->status();
            $response_res_obj->status(true);
            $exit_listener_removed = Dj_App_Hooks::removeAction('app.exit', ['Dj_App_Request_Test', 'interceptAppExit']);
        }

        $this->assertEquals('dj_app_exit_intercepted', $exit_msg);
        $this->assertNotEmpty($exit_listener_removed);
        $this->assertFalse($json_status, 'the answer\'s status false reached the request\'s Result');
    }

    /**
     * data is always an object on the wire: a client that reads it as a map must not get []
     * just because there was nothing to put in it.
     */
    public function testJsonSendsEmptyDataAsAnObject()
    {
        Dj_App_Hooks::addAction('app.exit', ['Dj_App_Request_Test', 'interceptAppExit']);
        ob_start();

        $buff = '';
        $exit_msg = '';

        $req_obj = Dj_App_Request::getInstance();
        $response_res_obj = $req_obj->getResult();

        try {
            $res_obj = new Dj_App_Result();

            $req_obj->json($res_obj);
        } catch (Exception $e) {
            $exit_msg = $e->getMessage();
        } finally {
            $buff = ob_get_clean();
            $response_res_obj->status(true);
            $exit_listener_removed = Dj_App_Hooks::removeAction('app.exit', ['Dj_App_Request_Test', 'interceptAppExit']);
        }

        $this->assertEquals('dj_app_exit_intercepted', $exit_msg);
        $this->assertNotEmpty($exit_listener_removed);

        $decoded = json_decode($buff);

        $this->assertInstanceOf(stdClass::class, $decoded->data);
    }

    /**
     * Stops a redirect at its filter and carries out the address it was about to send. The CLI
     * keeps no headers, so the Location a redirect sets cannot be read back any other way.
     */
    public static function throwRedirectUrl($url, $ctx = [])
    {
        throw new Dj_App_Exception('dj_app_redirect_intercepted', [ 'url' => $url, ]);
    }

    /**
     * Pins redirect()'s params array: the query params join the address, and force decides
     * whether to redirect but never shows up in it.
     */
    public function testRedirectAddsItsParamsButNeverTheForceOption()
    {
        Dj_App_Hooks::addFilter('app.request.redirect_url', ['Dj_App_Request_Test', 'throwRedirectUrl']);

        $redirect_url = '';

        try {
            // redirect() skips a GET to the page it is already on, so the current page differs
            $_SERVER['REQUEST_URI'] = '/app';

            $redirect_params = [
                'next' => '/send/msg?c=CA1234AB',
                'force' => Dj_App_Request::REDIRECT_FORCE,
            ];

            $req_obj = Dj_App_Request::getInstance();
            $req_obj->redirect('/login', $redirect_params);
        } catch (Dj_App_Exception $e) {
            $exc_data = $e->getData();
            $redirect_url = $exc_data['url'];
        } finally {
            $filter_removed = Dj_App_Hooks::removeFilter('app.request.redirect_url', ['Dj_App_Request_Test', 'throwRedirectUrl']);
        }

        $this->assertNotEmpty($filter_removed);
        $this->assertEquals('/login?next=%2Fsend%2Fmsg%3Fc%3DCA1234AB', $redirect_url);
    }

    /**
     * Pins the older call shape: a force flag passed where the params array now goes still
     * redirects, and adds nothing to the address.
     */
    public function testRedirectStillTakesTheForceFlagInTheParamsSlot()
    {
        Dj_App_Hooks::addFilter('app.request.redirect_url', ['Dj_App_Request_Test', 'throwRedirectUrl']);

        $redirect_url = '';

        try {
            // redirect() skips a GET to the page it is already on, so the current page differs
            $_SERVER['REQUEST_URI'] = '/app';

            $req_obj = Dj_App_Request::getInstance();
            $req_obj->redirect('/login', Dj_App_Request::REDIRECT_FORCE);
        } catch (Dj_App_Exception $e) {
            $exc_data = $e->getData();
            $redirect_url = $exc_data['url'];
        } finally {
            $filter_removed = Dj_App_Hooks::removeFilter('app.request.redirect_url', ['Dj_App_Request_Test', 'throwRedirectUrl']);
        }

        $this->assertNotEmpty($filter_removed);
        $this->assertEquals('/login', $redirect_url);
    }

    public function testIsOriginAllowedAcceptsTheSiteHostAndItsSubdomains()
    {
        $req_obj = Dj_App_Request::getInstance();

        $allowed_origins = [
            'https://example.com',
            'https://www.example.com',
            'https://api.shop.example.com',
            'https://example.com:8443',
            'https://sub.example.com:8443',
            'https://EXAMPLE.com',
        ];

        foreach ($allowed_origins as $origin) {
            $origin_params = [ 'origin' => $origin, 'host' => 'example.com', ];
            $is_allowed = $req_obj->isOriginAllowed($origin_params);

            $this->assertTrue($is_allowed, "Origin should be allowed: $origin");
        }
    }

    /**
     * Each origin carries the site host somewhere in the string without BEING the site or one
     * of its subdomains, so only a check on the real host part can refuse all of them.
     */
    public function testIsOriginAllowedRefusesLookalikeOrigins()
    {
        $req_obj = Dj_App_Request::getInstance();

        $refused_origins = [
            'https://evilexample.com',
            'https://example.com.evil.net',
            'https://example.com@evil.com',
            'https://evil.com/.example.com',
            'https://evil.com?.example.com',
            'https://xample.com',
            'https://example.co',
            'null',
            '',
        ];

        foreach ($refused_origins as $origin) {
            $origin_params = [ 'origin' => $origin, 'host' => 'example.com', ];
            $is_allowed = $req_obj->isOriginAllowed($origin_params);

            $this->assertFalse($is_allowed, "Origin should be refused: $origin");
        }
    }

    /**
     * A page served over plain http can be rewritten in transit, so it must never read what an
     * https site answers.
     */
    public function testIsOriginAllowedRequiresTheSchemeOfTheRequest()
    {
        $req_obj = Dj_App_Request::getInstance();

        $http_origin_params = [ 'origin' => 'http://example.com', 'host' => 'example.com', ];
        $http_on_https = $req_obj->isOriginAllowed($http_origin_params);

        $this->assertFalse($http_on_https, 'an http origin is refused by an https site');

        $_SERVER['HTTPS'] = '';

        $https_origin_params = [ 'origin' => 'https://example.com', 'host' => 'example.com', ];
        $https_on_http = $req_obj->isOriginAllowed($https_origin_params);

        $this->assertFalse($https_on_http, 'an https origin is refused by an http site');

        $http_on_http = $req_obj->isOriginAllowed($http_origin_params);

        $this->assertTrue($http_on_http, 'an http origin is allowed by an http site');
    }

    public function testIsOriginAllowedRefusesWhenThereIsNoHost()
    {
        $req_obj = Dj_App_Request::getInstance();

        $origin_params = [ 'origin' => 'https://example.com', 'host' => '', ];
        $is_allowed = $req_obj->isOriginAllowed($origin_params);

        $this->assertFalse($is_allowed);
    }

    /**
     * Headers sendCORS() handed to its filter during the current test.
     * @var array
     */
    private static $captured_cors_headers = [];

    public static function captureCorsHeaders($headers)
    {
        Dj_App_Request_Test::$captured_cors_headers = $headers;

        return $headers;
    }

    /**
     * A refused origin must not be told anything a browser would act on, and every answer that
     * depends on the Origin says so, or a cache serves one origin's answer to another.
     */
    public function testSendCorsAnswersOnlyAnAllowedOrigin()
    {
        $req_obj = Dj_App_Request::getInstance();
        $site_host = $req_obj->getSiteHost();

        $this->assertNotEmpty($site_host, 'the suite request must have a site host');

        Dj_App_Hooks::addFilter('app.request.cors.headers', ['Dj_App_Request_Test', 'captureCorsHeaders']);

        try {
            $_SERVER['HTTPS'] = '';
            $_SERVER['REQUEST_METHOD'] = 'GET';

            $allowed_origin = 'http://' . $site_host;
            $_SERVER['HTTP_ORIGIN'] = $allowed_origin;
            Dj_App_Request_Test::$captured_cors_headers = [];
            $req_obj->sendCORS();
            $allowed_headers = Dj_App_Request_Test::$captured_cors_headers;

            $this->assertEquals($allowed_origin, $allowed_headers['Access-Control-Allow-Origin']);
            $this->assertEquals('true', $allowed_headers['Access-Control-Allow-Credentials']);
            $this->assertEquals('Origin', $allowed_headers['Vary']);

            $refused_origin = 'http://evil' . $site_host;
            $_SERVER['HTTP_ORIGIN'] = $refused_origin;
            Dj_App_Request_Test::$captured_cors_headers = [];
            $req_obj->sendCORS();
            $refused_headers = Dj_App_Request_Test::$captured_cors_headers;

            $this->assertArrayNotHasKey('Access-Control-Allow-Origin', $refused_headers);
            $this->assertArrayNotHasKey('Access-Control-Allow-Credentials', $refused_headers);
            $this->assertEquals('Origin', $refused_headers['Vary']);
        } finally {
            $filter_removed = Dj_App_Hooks::removeFilter('app.request.cors.headers', ['Dj_App_Request_Test', 'captureCorsHeaders']);
        }

        $this->assertTrue($filter_removed);
    }

    /**
     * A request that says it sent JSON still reads its query and form values, and an
     * empty body neither breaks that nor leaves anything behind. The CLI has no
     * request body, so the merge itself is proven against a served request.
     */
    public function testInitKeepsRequestValuesWhenAJsonBodyIsDeclared()
    {
        try {
            $request_was = $_REQUEST;

            $_REQUEST = [ 'seat_id' => 'seat_from_query', ];
            $_SERVER['CONTENT_TYPE'] = 'application/json; charset=utf-8';

            $req_obj = new Dj_App_Request();

            $this->assertEquals('seat_from_query', $req_obj->get('seat_id'));
            $this->assertEmpty($req_obj->get('site_url'), 'an empty body adds nothing');

            $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';

            $form_req_obj = new Dj_App_Request();

            $this->assertEquals('seat_from_query', $form_req_obj->get('seat_id'), 'a form post reads as before');
        } finally {
            $_REQUEST = $request_was;
        }
    }
}
