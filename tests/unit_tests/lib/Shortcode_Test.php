<?php

use PHPUnit\Framework\TestCase;

class Dj_App_Shortcode_Test extends TestCase 
{
    // The request field renderTestForm() shows again, as a form does after a failed post.
    const TYPED_FIELD = 'dj_app_shortcode_test_typed_text';

    // Past this many calls renderTestForm() throws: a tag that re-enters it then fails its test
    // instead of looping until PHP's limits end the run.
    const FORM_CALL_LIMIT = 3;

    private $shortcode;

    // Counts renderTestCounter() calls so a test can tell one invocation from two.
    private $counter_calls = 0;

    // The registry as the suite had it, core's shortcodes included, so tearDown puts it back.
    private $saved_shortcodes = [];

    public function setUp(): void
    {
        $this->counter_calls = 0;

        $app_lib_dir = Dj_App_Config::cfg('app.sys.app_lib_dir');

        // we load this because run=0 and shortcode is not loaded.
        if (!class_exists('Dj_App_Shortcode')) {
            require_once $app_lib_dir . '/shortcode.php';
        }

        $this->shortcode = Dj_App_Shortcode::getInstance();
        $this->saved_shortcodes = $this->shortcode->getShortcodes();

        // Add test shortcodes for testing
        $this->shortcode->addShortcode('test_simple', [$this, 'renderTestSimple']);
        $this->shortcode->addShortcode('test_with_params', [$this, 'renderTestWithParams']);
        $this->shortcode->addShortcode('test_output_buffer', [$this, 'renderTestOutputBuffer']);
        $this->shortcode->addShortcode('test_empty', [$this, 'renderTestEmpty']);
        $this->shortcode->addShortcode('test_counter', [$this, 'renderTestCounter']);
        $this->shortcode->addShortcode('test_form', [$this, 'renderTestForm']);
    }
    
    public function tearDown(): void
    {
        $this->shortcode->setShortcodes($this->saved_shortcodes);
    }
    
    // Test callback methods
    public function renderTestSimple($params = []) 
    {
        return 'SIMPLE_SHORTCODE_OUTPUT';
    }
    
    public function renderTestWithParams($params = []) 
    {
        $output = 'PARAMS:';
        foreach ($params as $key => $value) {
            $output .= " {$key}={$value}";
        }
        return $output;
    }
    
    public function renderTestOutputBuffer($params = []) 
    {
        echo 'OUTPUT_BUFFER_CONTENT';
        return '';
    }
    
    public function renderTestEmpty($params = []) 
    {
        return '';
    }
    
    /**
     * A form that shows the visitor's typed text again, escaped, and counts its calls.
     */
    public function renderTestForm($params = [])
    {
        $this->counter_calls++;

        if ($this->counter_calls > self::FORM_CALL_LIMIT) {
            throw new Dj_App_Exception('The form shortcode was entered again from its own output');
        }

        $req_obj = Dj_App_Request::getInstance();
        $typed_text = $req_obj->get(self::TYPED_FIELD);
        $typed_text_esc = Dj_App_HTML::escHtml($typed_text);
        $output = "<textarea>{$typed_text_esc}</textarea>";

        return $output;
    }

    /**
     * Output with brackets that are not tags, and one tag name inside a script string.
     */
    public function renderTestScript($params = [])
    {
        return '<script>var first = items[0]; $("a[href^=http]").hide(); var tag = "[test_after_form]";</script>';
    }

    /**
     * Counts its calls and returns nothing, as a callback with no output does.
     */
    public function renderTestNothing($params = [])
    {
        $this->counter_calls++;

        return null;
    }

    /**
     * Opens a buffer of its own, prints into it and throws before closing it.
     */
    public function renderTestThrow($params = [])
    {
        ob_start();
        echo 'PRINTED_BEFORE_THE_THROW';

        throw new Dj_App_Exception('The shortcode callback failed');
    }

    /**
     * Prints into a buffer of its own and returns without closing it.
     */
    public function renderTestOpenBuffer($params = [])
    {
        ob_start();
        echo 'PRINTED_INTO_ITS_OWN_BUFFER';

        return '';
    }

    /**
     * Prints text shaped to close a quoted value and open a param of its own.
     */
    public function renderTestInjection($params = [])
    {
        return 'x" file="/etc/passwd';
    }

    /**
     * Prints the `file` param it was handed, and nothing else.
     */
    public function renderTestFileParam($params = [])
    {
        $file = empty($params['file']) ? '' : $params['file'];
        $output = 'FILE=' . $file;

        return $output;
    }

    /**
     * Closes the engine's buffer itself, as a callback that cleans every open buffer does.
     */
    public function renderTestClosesEngineBuffer($params = [])
    {
        ob_end_clean();

        return 'CLOSED_THE_ENGINE_BUFFER';
    }

    /**
     * A PHP warning becomes an exception, so a test can expect it and has nothing to keep.
     */
    public function throwWarning($errno, $errstr)
    {
        throw new Dj_App_Exception($errstr);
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
     * Renders a page while the request carries the given typed text, and takes the text out of
     * the request again, so no later test reads it.
     *
     * @param array $inp_params typed_text, html
     * @return string the rendered page
     */
    public function renderWithTypedText($inp_params = [])
    {
        $req_obj = Dj_App_Request::getInstance();

        try {
            $req_obj->set(self::TYPED_FIELD, $inp_params['typed_text']);
            $rendered_html = $this->shortcode->replaceShortCodes($inp_params['html']);
        } finally {
            $req_obj->set(self::TYPED_FIELD, null);
        }

        return $rendered_html;
    }

    /**
     * Test basic shortcode replacement functionality
     */
    public function testReplaceShortCodesBasic() 
    {
        $html = '<html><body>[test_simple]</body></html>';
        $expected = '<html><body>SIMPLE_SHORTCODE_OUTPUT</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        $this->assertEquals($expected, $result);
    }
    
    /**
     * Test shortcode replacement with parameters
     */
    public function testReplaceShortCodesWithParams() 
    {
        $html = '<html><body>[test_with_params name="John" age="30"]</body></html>';
        $expected = '<html><body>PARAMS: name=John age=30</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        $this->assertEquals($expected, $result);
    }
    
    /**
     * Test shortcode replacement with various parameter formats
     */
    public function testReplaceShortCodesParamFormats() 
    {
        // Test with quotes - note: spaces in quoted values get treated as separate parameters
        $html = '<html><body>[test_with_params name="John Doe" city=\'New York\']</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $this->assertStringContainsString('name=John', $result);
        $this->assertStringContainsString('city=New', $result);
        
        // Test without quotes  
        $html = '<html><body>[test_with_params count=5 active=true]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $this->assertStringContainsString('count=5', $result);
        $this->assertStringContainsString('active=true', $result);
    }
    
    /**
     * Renders differently on every call, so a test can count invocations.
     */
    public function renderTestCounter($params = [])
    {
        $this->counter_calls++;
        $output = 'CALL_' . $this->counter_calls;

        return $output;
    }

    /**
     * Default: same tag + same params renders once and the result is reused for every
     * occurrence, so N identical tags cost ONE call.
     */
    public function testIdenticalShortcodesRenderOnceByDefault()
    {
        $html = '<html><body>[test_counter] and [test_counter] and [test_counter]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);

        $this->assertEquals(1, $this->counter_calls, 'three identical tags must share one render');

        $expected = '<html><body>CALL_1 and CALL_1 and CALL_1</body></html>';
        $this->assertEquals($expected, $result);
    }

    /**
     * Different params are a different tag string, so they render separately even with the
     * flag off — the reuse is per tag+params, not per shortcode name.
     */
    public function testDifferentParamsRenderSeparatelyByDefault()
    {
        $html = '<html><body>[test_counter] [test_counter a="1"]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);

        $this->assertEquals(2, $this->counter_calls, 'distinct params each get their own render');
        $this->assertStringContainsString('CALL_1', $result);
        $this->assertStringContainsString('CALL_2', $result);
    }

    /**
     * app.shortcodes.process_all = 1 makes every occurrence call the callback,
     * so a shortcode that must differ per occurrence can.
     */
    public function testProcessAllCallsBackPerOccurrence()
    {
        $options_obj = Dj_App_Options::getInstance();
        $saved_data = $options_obj->toArray();

        try {
            $data = $saved_data;
            $data['app']['shortcodes']['process_all'] = 1;
            $options_obj->setData($data);

            $html = '<html><body>[test_counter] and [test_counter] and [test_counter]</body></html>';
            $result = $this->shortcode->replaceShortCodes($html);

            $this->assertEquals(3, $this->counter_calls, 'each occurrence gets its own render');

            $expected = '<html><body>CALL_1 and CALL_2 and CALL_3</body></html>';
            $this->assertEquals($expected, $result);
        } finally {
            $options_obj->setData($saved_data);
        }
    }

    /**
     * An explicitly disabled flag keeps the reuse behaviour — absent and 0 agree.
     */
    public function testProcessAllDisabledKeepsReuse()
    {
        $options_obj = Dj_App_Options::getInstance();
        $saved_data = $options_obj->toArray();

        try {
            $data = $saved_data;
            $data['app']['shortcodes']['process_all'] = 0;
            $options_obj->setData($data);

            $html = '<html><body>[test_counter] and [test_counter]</body></html>';
            $result = $this->shortcode->replaceShortCodes($html);

            $this->assertEquals(1, $this->counter_calls, 'an explicit 0 must not enable it');

            $expected = '<html><body>CALL_1 and CALL_1</body></html>';
            $this->assertEquals($expected, $result);
        } finally {
            $options_obj->setData($saved_data);
        }
    }

    /**
     * Test multiple shortcodes in same content
     */
    public function testReplaceMultipleShortCodes()
    {
        $html = '<html><body>[test_simple] and [test_simple] again</body></html>';
        $expected = '<html><body>SIMPLE_SHORTCODE_OUTPUT and SIMPLE_SHORTCODE_OUTPUT again</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        $this->assertEquals($expected, $result);
    }
    
    /**
     * Test different shortcodes in same content
     */
    public function testReplaceMultipleDifferentShortCodes() 
    {
        $html = '<html><body>[test_simple] [test_with_params name="Test"]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        $this->assertStringContainsString('SIMPLE_SHORTCODE_OUTPUT', $result);
        $this->assertStringContainsString('PARAMS: name=Test', $result);
    }
    
    /**
     * Test output buffer capture
     */
    public function testReplaceShortCodesOutputBuffer() 
    {
        $html = '<html><body>[test_output_buffer]</body></html>';
        $expected = '<html><body>OUTPUT_BUFFER_CONTENT</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        $this->assertEquals($expected, $result);
    }
    
    /**
     * Test content without body tag (full page replacement)
     */
    public function testReplaceShortCodesWithoutBodyTag() 
    {
        $html = '<div>[test_simple]</div>';
        $expected = '<div>SIMPLE_SHORTCODE_OUTPUT</div>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        $this->assertEquals($expected, $result);
    }
    
    /**
     * Test content before body tag is preserved
     */
    public function testReplaceShortCodesPreservesHeadContent() 
    {
        $html = '<html><head><title>[test_simple]</title></head><body>[test_simple]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        // Shortcode in head should not be replaced by default
        $this->assertStringContainsString('<title>[test_simple]</title>', $result);
        // Shortcode in body should be replaced
        $this->assertStringContainsString('<body>SIMPLE_SHORTCODE_OUTPUT</body>', $result);
    }
    
    /**
     * Test empty content handling
     */
    public function testReplaceShortCodesEmptyContent() 
    {
        $html = '';
        $result = $this->shortcode->replaceShortCodes($html);
        $this->assertEmpty($result);
        
        // Test null handling (should now work without deprecation warnings)
        $html = null;
        $result = $this->shortcode->replaceShortCodes($html);
        $this->assertEquals(null, $result);
    }
    
    /**
     * Test content without shortcodes
     */
    public function testReplaceShortCodesNoShortcodes() 
    {
        $html = '<html><body>No shortcodes here</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $this->assertEquals($html, $result);
    }
    
    /**
     * Test malformed shortcodes are ignored
     */
    public function testReplaceShortCodesMalformed() 
    {
        $html = '<html><body>[test_simple [missing_closing] [123invalid] []</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        // Only valid shortcode should be replaced - note: the missing closing bracket shortcode actually gets processed
        $this->assertStringContainsString('SIMPLE_SHORTCODE_OUTPUT', $result);
        // Note: [missing_closing actually gets processed because it finds a ] later in the content
        $this->assertStringContainsString('[123invalid]', $result);
        $this->assertStringContainsString('[]', $result);
    }
    
    /**
     * Test non-existent shortcodes are ignored
     */
    public function testReplaceShortCodesNonExistent() 
    {
        $html = '<html><body>[non_existent_shortcode]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $this->assertEquals($html, $result);
    }
    
    /**
     * Test shortcode name normalization (dashes to underscores)
     */
    public function testPrepareShortcodes() 
    {
        $content = '[test-simple] [test-with-params name="test"]';
        $result = $this->shortcode->prepareShortcodes($content);
        $expected = '[test_simple] [test_with_params name="test"]';
        
        $this->assertEquals($expected, $result);
    }
    
    /**
     * Test kebab-case shortcodes (with dashes) get properly converted and processed
     */
    public function testReplaceShortCodesKebabCase() 
    {
        // Test basic kebab-case shortcode
        $html = '<html><body>[test-simple]</body></html>';
        $expected = '<html><body>SIMPLE_SHORTCODE_OUTPUT</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        $this->assertEquals($expected, $result);
        
        // Test kebab-case shortcode with parameters
        $html = '<html><body>[test-with-params name="John" age="30"]</body></html>';
        $expected = '<html><body>PARAMS: name=John age=30</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        $this->assertEquals($expected, $result);
        
        // Test multiple kebab-case shortcodes
        $html = '<html><body>[test-simple] and [test-with-params count="5"]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        $this->assertStringContainsString('SIMPLE_SHORTCODE_OUTPUT', $result);
        $this->assertStringContainsString('PARAMS: count=5', $result);
    }
    
    /**
     * Test shortcode name formatting
     */
    public function testFormatShortCode()
    {
        $this->assertEquals('test_code', $this->shortcode->formatShortCode('test-code'));
        $this->assertEquals('test_code', $this->shortcode->formatShortCode('test--code'));
        $this->assertEquals('test_code', $this->shortcode->formatShortCode('TEST_CODE'));
        $this->assertEquals('test_code', $this->shortcode->formatShortCode('test___code'));
        $this->assertEquals('test_code', $this->shortcode->formatShortCode('_test_code_'));
    }

    /**
     * Verifies the isAlphaNumericExt fast path: clean input (alphanumeric + _)
     * skips the regex entirely. Output must match the slow path for equivalent inputs.
     */
    public function testFormatShortCodeFastPathCleanInput()
    {
        // Already alphanumeric + underscore — fast path skips regex
        $this->assertEquals('test_code', $this->shortcode->formatShortCode('test_code'));
        $this->assertEquals('product123', $this->shortcode->formatShortCode('product123'));
        $this->assertEquals('my_widget_v2', $this->shortcode->formatShortCode('my_widget_v2'));
    }
    
    /**
     * Test comprehensive kebab-case to underscore conversion
     */
    public function testKebabCaseNormalization() 
    {
        // Only a REGISTERED name is normalized, so the tags under test are registered here.
        $this->shortcode->addShortcode('simple_test', [$this, 'renderTestSimple']);
        $this->shortcode->addShortcode('multi_word_shortcode', [$this, 'renderTestSimple']);
        $this->shortcode->addShortcode('test_with_caps', [$this, 'renderTestSimple']);
        $this->shortcode->addShortcode('mixed_case_shortcode', [$this, 'renderTestSimple']);
        $this->shortcode->addShortcode('test_shortcode', [$this, 'renderTestSimple']);
        $this->shortcode->addShortcode('double_dash', [$this, 'renderTestSimple']);

        // '-' and '_' are aliases, so every spelling below resolves to the registered key.
        // Repeated separators collapse exactly as they do at registration time.
        $testCases = [
            '[simple-test]' => '[simple_test]',
            '[simple_test]' => '[simple_test]',
            '[multi-word-shortcode]' => '[multi_word_shortcode]',
            '[Test-With-Caps]' => '[test_with_caps]',
            '[mixed-Case-SHORTCODE]' => '[mixed_case_shortcode]',
            '[double--dash]' => '[double_dash]',
            '[double__dash]' => '[double_dash]',
            '[double---dash]' => '[double_dash]',
        ];
        
        foreach ($testCases as $input => $expected) {
            $result = $this->shortcode->prepareShortcodes($input);
            $this->assertEquals($expected, $result, "Failed for input: $input");
        }
        
        // Test that parameters are not affected by normalization
        $input = '[test-shortcode param-name="value-with-dashes" other="normal"]';
        $result = $this->shortcode->prepareShortcodes($input);
        $expected = '[test_shortcode param-name="value-with-dashes" other="normal"]';
        $this->assertEquals($expected, $result);
    }
    
    /**
     * Test the exact example from user query: [test-with-params name="John" age="30"]
     */
    public function testUserExampleKebabCase() 
    {
        $html = '<html><body>[test-with-params name="John" age="30"]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        // Verify the kebab-case shortcode gets processed correctly
        $this->assertStringContainsString('PARAMS:', $result);
        $this->assertStringContainsString('name=John', $result);
        $this->assertStringContainsString('age=30', $result);
        
        // Also test that it was converted from kebab-case properly
        $expected = '<html><body>PARAMS: name=John age=30</body></html>';
        $this->assertEquals($expected, $result);
    }
    
    /**
     * Test adding and removing shortcodes
     */
    public function testAddRemoveShortcode() 
    {
        $callback = [$this, 'renderTestSimple'];
        
        $this->shortcode->addShortcode('new_test', $callback);
        $shortcodes = $this->shortcode->getShortcodes();
        $this->assertArrayHasKey('new_test', $shortcodes);
        
        $this->shortcode->removeShortcode('new_test');
        $shortcodes = $this->shortcode->getShortcodes();
        $this->assertArrayNotHasKey('new_test', $shortcodes);
    }
    
    /**
     * Test invalid callback handling
     */
    public function testAddShortcodeInvalidCallback() 
    {
        $this->expectException(Dj_App_Exception::class);
        $this->expectExceptionMessage('Invalid callback');
        
        try {
            set_error_handler([$this, 'throwWarning']);
            $this->shortcode->addShortcode('invalid_test', 'not_callable');
        } finally {
            restore_error_handler();
        }
    }
    
    /**
     * Test shortcode processing with complex HTML structure
     */
    public function testReplaceShortCodesComplexHtml() 
    {
        $html = '
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title>Test Page [test_simple]</title>
        </head>
        <body>
            <header>
                <h1>[test_simple]</h1>
            </header>
            <main>
                <section>
                    <p>Welcome [test_with_params name="User"]!</p>
                    <div class="content">
                        [test_simple]
                    </div>
                </section>
            </main>
            <footer>
                <p>Copyright [test_simple]</p>
            </footer>
        </body>
        </html>';
        
        $result = $this->shortcode->replaceShortCodes($html);
        
        // Head shortcode should remain unchanged
        $this->assertStringContainsString('<title>Test Page [test_simple]</title>', $result);
        
        // Body shortcodes should be replaced
        $this->assertStringContainsString('<h1>SIMPLE_SHORTCODE_OUTPUT</h1>', $result);
        $this->assertStringContainsString('Welcome PARAMS: name=User!', $result);
        $this->assertStringContainsString('<div class="content">
                        SIMPLE_SHORTCODE_OUTPUT
                    </div>', $result);
        $this->assertStringContainsString('<p>Copyright SIMPLE_SHORTCODE_OUTPUT</p>', $result);
    }
    
    /**
     * A tag written as another tag's param hands the outer tag its output: here the inner one is
     * registered before the outer.
     */
    public function testReplaceShortCodesNested() 
    {
        $html = '<html><body>[test_with_params content="[test_simple]"]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        $this->assertEquals('<html><body>PARAMS: content=SIMPLE_SHORTCODE_OUTPUT</body></html>', $result);
    }
    
    /**
     * A tag a visitor types into a form stays text when the form shows it again, even a tag
     * registered after the form's: otherwise a visitor runs that shortcode with params of their
     * choosing.
     */
    public function testTypedLaterRegisteredTagStaysText()
    {
        $this->shortcode->addShortcode('test_after_form', [$this, 'renderTestWithParams']);

        $render_params = [
            'typed_text' => '[test_after_form file="../secret"]',
            'html' => '<html><body>[test_form]</body></html>',
        ];

        $result = $this->renderWithTypedText($render_params);

        $this->assertStringNotContainsString('PARAMS:', $result);
        $this->assertEquals('<html><body><textarea>[test_after_form file=&quot;../secret&quot;]</textarea></body></html>', $result);
    }

    /**
     * A typed copy of the form's own tag stays text and the form renders once: searched again,
     * the form's output would enter the form until PHP's limits end the request.
     */
    public function testTypedOwnTagRendersTheFormOnce()
    {
        $render_params = [
            'typed_text' => '[test_form]',
            'html' => '<html><body>[test_form]</body></html>',
        ];

        $result = $this->renderWithTypedText($render_params);

        $this->assertEquals(1, $this->counter_calls, 'the typed tag must not render the form again');
        $this->assertEquals('<html><body><textarea>[test_form]</textarea></body></html>', $result);
    }

    /**
     * Typed multi-byte text around a tag comes back byte for byte: the brackets are swapped out
     * and back as bytes, and that must never cut into a character.
     */
    public function testTypedMultiByteTextSurvives()
    {
        $this->shortcode->addShortcode('test_after_form', [$this, 'renderTestSimple']);

        $render_params = [
            'typed_text' => 'Здравей [test_after_form] свят 🙂 [test_form] край',
            'html' => '<html><body>[test_form]</body></html>',
        ];

        $result = $this->renderWithTypedText($render_params);

        $this->assertEquals('<html><body><textarea>Здравей [test_after_form] свят 🙂 [test_form] край</textarea></body></html>', $result);

        $is_utf8 = mb_check_encoding($result, 'UTF-8');

        $this->assertTrue($is_utf8);
    }

    /**
     * A real shortcode inside the page content still renders: keeping a tag's output out of the
     * search must not stop [djebel_page_content] from rendering the content's own tags.
     */
    public function testShortcodeInPageContentStillRenders()
    {
        $page_obj = Dj_App_Page::getInstance();

        $this->assertFalse($page_obj->hasContent(), 'another test left page content behind');

        try {
            $page_obj->setContent('<h1>Blog</h1>[test_with_params name="real"]');
            $result = $this->shortcode->replaceShortCodes('<html><body><main>[djebel_page_content]</main></body></html>');
        } finally {
            $page_obj->clearContent();
        }

        $this->assertEquals('<html><body><main><h1>Blog</h1>PARAMS: name=real</main></body></html>', $result);
    }

    /**
     * The shape of a contact page: the form sits in the page content, with real tags after it and
     * in the theme around it. The typed tags stay text and the real ones render.
     */
    public function testTypedTagInPageContentFormStaysText()
    {
        $this->shortcode->addShortcode('test_after_form', [$this, 'renderTestWithParams']);
        $page_obj = Dj_App_Page::getInstance();

        $this->assertFalse($page_obj->hasContent(), 'another test left page content behind');

        $render_params = [
            'typed_text' => '[test_after_form typed="1"] and [test_form]',
            'html' => '<html><body>[djebel_page_content]<aside>[test_after_form]</aside></body></html>',
        ];

        try {
            $page_obj->setContent('<h1>Contact</h1>[test_form]<p>[test_after_form name="real"]</p>');
            $result = $this->renderWithTypedText($render_params);
        } finally {
            $page_obj->clearContent();
        }

        $this->assertEquals(1, $this->counter_calls, 'the typed tag must not render the form again');
        $this->assertStringNotContainsString('typed=1', $result);
        $this->assertStringContainsString('<textarea>[test_after_form typed=&quot;1&quot;] and [test_form]</textarea>', $result);
        $this->assertStringContainsString('<p>PARAMS: name=real</p>', $result);
        $this->assertStringContainsString('<aside>PARAMS:</aside>', $result);
    }

    /**
     * With every occurrence rendered on its own, a typed tag still stays text: that mode puts
     * the output into the page by another route than the default one.
     */
    public function testTypedTagStaysTextWithProcessAll()
    {
        $this->shortcode->addShortcode('test_after_form', [$this, 'renderTestSimple']);
        $options_obj = Dj_App_Options::getInstance();
        $saved_data = $options_obj->toArray();

        $render_params = [
            'typed_text' => '[test_after_form] [test_form]',
            'html' => '<html><body>[test_form] and [test_after_form]</body></html>',
        ];

        try {
            $data = $saved_data;
            $data['app']['shortcodes']['process_all'] = 1;
            $options_obj->setData($data);

            $result = $this->renderWithTypedText($render_params);
        } finally {
            $options_obj->setData($saved_data);
        }

        $this->assertEquals(1, $this->counter_calls, 'the typed tag must not render the form again');
        $this->assertEquals('<html><body><textarea>[test_after_form] [test_form]</textarea> and SIMPLE_SHORTCODE_OUTPUT</body></html>', $result);
    }

    /**
     * Brackets a tag prints, a script's array index or a selector, reach the page byte for byte,
     * and a tag name among them is not run.
     */
    public function testOutputBracketsReachThePageUnchanged()
    {
        $this->shortcode->addShortcode('test_script', [$this, 'renderTestScript']);
        $this->shortcode->addShortcode('test_after_form', [$this, 'renderTestSimple']);

        $result = $this->shortcode->replaceShortCodes('<html><body>[test_script]</body></html>');
        $expected = '<html><body><script>var first = items[0]; $("a[href^=http]").hide(); var tag = "[test_after_form]";</script></body></html>';

        $this->assertEquals($expected, $result);
    }

    /**
     * Tags written as params hand the outer tag their output when they were registered after it
     * too, with either quote, and a real tag after the outer one still renders.
     */
    public function testTagsInsideParamsHandTheirOutputToTheOuterTag()
    {
        $this->shortcode->addShortcode('test_after_form', [$this, 'renderTestSimple']);

        $result = $this->shortcode->replaceShortCodes('<html><body>[test_with_params t="[test_after_form]" u=\'[test_simple]\'] and [test_simple]</body></html>');

        $this->assertEquals('<html><body>PARAMS: t=SIMPLE_SHORTCODE_OUTPUT u=SIMPLE_SHORTCODE_OUTPUT and SIMPLE_SHORTCODE_OUTPUT</body></html>', $result);
    }

    /**
     * A tag with text beside it in a value is rendered into that value.
     */
    public function testTagBesideTextInAValueIsRenderedIntoIt()
    {
        $result = $this->shortcode->replaceShortCodes('<html><body>[test_with_params t="year [test_simple] now"] tail</body></html>');

        $this->assertEquals('<html><body>PARAMS: t=year SIMPLE_SHORTCODE_OUTPUT now tail</body></html>', $result);
    }

    /**
     * An inner tag written with no quotes around it, a space inside it, still hands the outer tag
     * its output and leaves the outer tag's other params alone, whichever was registered first.
     */
    public function testInnerTagWithoutQuotesAroundItIsRenderedIntoItsValue()
    {
        $this->shortcode->addShortcode('test_after_form', [$this, 'renderTestWithParams']);

        $result = $this->shortcode->replaceShortCodes('<html><body>[test_after_form t=[test_with_params fmt=Y] u=2] and [test_with_params t=[test_after_form fmt=Y] u=2]</body></html>');

        $this->assertEquals('<html><body>PARAMS: t=PARAMS: fmt=Y u=2 and PARAMS: t=PARAMS: fmt=Y u=2</body></html>', $result);
    }

    /**
     * An inner tag that uses the quote its own value is written in does not end that value:
     * the outer tag still gets the inner tag's output and its other params.
     */
    public function testInnerTagUsingTheOuterValuesQuoteIsRenderedIntoItsValue()
    {
        $this->shortcode->addShortcode('test_after_form', [$this, 'renderTestWithParams']);

        $result = $this->shortcode->replaceShortCodes('<html><body>[test_after_form t="[test_with_params fmt="Y"]" u="2"] and [test_with_params t="[test_after_form fmt="Y"]" u="2"]</body></html>');

        $this->assertEquals('<html><body>PARAMS: t=PARAMS: fmt=Y u=2 and PARAMS: t=PARAMS: fmt=Y u=2</body></html>', $result);
    }

    /**
     * A tag written where a param's name goes names nothing: that param is left out, the tag is
     * not rendered for it, and the outer tag keeps its other params.
     */
    public function testTagWhereAParamNameGoesIsLeftOut()
    {
        $result = $this->shortcode->replaceShortCodes('<html><body>[test_with_params [test_counter]=5 t="[test_simple]"]</body></html>');

        $this->assertEquals('<html><body>PARAMS: t=SIMPLE_SHORTCODE_OUTPUT</body></html>', $result);
        $this->assertEquals(0, $this->counter_calls, 'a tag that names a param is not rendered');
    }

    /**
     * What an inner tag prints goes into its own param's value and nowhere else: it cannot add a
     * param to the outer tag or change another one.
     */
    public function testInnerTagOutputCannotChangeTheOuterTagsOtherParams()
    {
        $this->shortcode->addShortcode('test_injection', [$this, 'renderTestInjection']);
        $this->shortcode->addShortcode('test_file_param', [$this, 'renderTestFileParam']);

        $result = $this->shortcode->replaceShortCodes('<html><body>[test_file_param file="safe.txt" t="[test_injection]"]</body></html>');

        $this->assertEquals('<html><body>FILE=safe.txt</body></html>', $result);
    }

    /**
     * Text a visitor typed, shown again by a tag that sits inside a param, reaches the outer tag
     * as text: a tag in it is not run.
     */
    public function testTypedTextFromAnInnerTagIsNotRun()
    {
        $render_params = [
            'typed_text' => '[test_simple]',
            'html' => '<html><body>[test_with_params t="[test_form]"]</body></html>',
        ];

        $result = $this->renderWithTypedText($render_params);

        $this->assertEquals('<html><body>PARAMS: t=<textarea>[test_simple]</textarea></body></html>', $result);
    }

    /**
     * Equal tags share one render wherever they sit: inside two different tags' params and on
     * their own.
     */
    public function testEqualInnerTagsShareOneRender()
    {
        $result = $this->shortcode->replaceShortCodes('<html><body>[test_with_params a="[test_counter]"] [test_with_params b="[test_counter]"] [test_counter]</body></html>');

        $this->assertEquals(1, $this->counter_calls, 'equal tags share one render');
        $this->assertEquals('<html><body>PARAMS: a=CALL_1 PARAMS: b=CALL_1 CALL_1</body></html>', $result);
    }

    /**
     * With every occurrence rendered on its own, equal inner tags each get their own render too.
     */
    public function testInnerTagsRenderPerOccurrenceWithProcessAll()
    {
        $options_obj = Dj_App_Options::getInstance();
        $saved_data = $options_obj->toArray();

        try {
            $data = $saved_data;
            $data['app']['shortcodes']['process_all'] = 1;
            $options_obj->setData($data);

            $result = $this->shortcode->replaceShortCodes('<html><body>[test_with_params a="[test_counter]"] [test_with_params b="[test_counter]"] [test_counter]</body></html>');
        } finally {
            $options_obj->setData($saved_data);
        }

        $this->assertEquals('<html><body>PARAMS: a=CALL_1 PARAMS: b=CALL_2 CALL_3</body></html>', $result);
    }

    /**
     * Tags in params go one level deep: the tag inside the outer tag is rendered, the tag inside
     * that one reaches it as text.
     */
    public function testTagTwoLevelsDeepInAParamIsNotRendered()
    {
        $result = $this->shortcode->replaceShortCodes('<html><body>[test_with_params t="[test_with_params u=\'[test_simple]\']"]</body></html>');

        $this->assertStringStartsWith('<html><body>PARAMS: t=PARAMS: u=[test_simple', $result);
        $this->assertStringNotContainsString('SIMPLE_SHORTCODE_OUTPUT', $result);
    }

    /**
     * A page that itself holds the byte the engine marks its stand-ins with gets none in that
     * tag: the bytes reach the callback as written and no tag's output lands where they sit.
     */
    public function testMarkByteWrittenOnAPageIsNeverTakenForAnInnerTag()
    {
        $result = $this->shortcode->replaceShortCodes("<html><body>[test_with_params a=\"\x020\x02\" b=\"[test_simple]\"]</body></html>");

        $this->assertEquals("<html><body>PARAMS: a=\x020\x02 b=[test_simple]</body></html>", $result);
    }

    /**
     * A lone [ inside a value takes nothing after the tag into it, a lone ] later on the page
     * included: the tag ends at its first ], and the tags after it still render.
     */
    public function testLoneBracketInsideAValueTakesNoPageTextIntoTheTag()
    {
        $result = $this->shortcode->replaceShortCodes('<html><body>[test_with_params t="see [1" x="2"] <p>one</p> <p>two [test_simple]</p> footer ] end</body></html>');

        $this->assertEquals('<html><body>PARAMS: t=see [1 x=2 <p>one</p> <p>two SIMPLE_SHORTCODE_OUTPUT</p> footer ] end</body></html>', $result);
    }

    /**
     * A bracket with no name after it is never a tag, even when a shortcode was registered under
     * a name that formats to nothing.
     */
    public function testBracketWithNoNameIsNeverATag()
    {
        $this->shortcode->addShortcode('---', [$this, 'renderTestSimple']);

        $result = $this->shortcode->replaceShortCodes('<html><body>[] k[ 0 ] ["q"] [test_simple]</body></html>');

        $this->assertEquals('<html><body>[] k[ 0 ] ["q"] SIMPLE_SHORTCODE_OUTPUT</body></html>', $result);
    }

    /**
     * Inside a tag too: with a shortcode registered under a name that formats to nothing, empty
     * brackets in a value are not stepped over as a tag, and the outer tag ends at its first ].
     */
    public function testBracketWithNoNameInsideATagIsNeverAnInnerTag()
    {
        $this->shortcode->addShortcode('---', [$this, 'renderTestSimple']);

        $result = $this->shortcode->replaceShortCodes('<html><body>[test_with_params t="[]"] tail</body></html>');

        $this->assertEquals('<html><body>PARAMS: t=["] tail</body></html>', $result);
    }

    /**
     * A digit written right before an inner tag stays the digit it is: only the engine's own
     * stand-ins are swapped for an output.
     */
    public function testDigitBesideAnInnerTagStaysAsWritten()
    {
        $result = $this->shortcode->replaceShortCodes('<html><body>[test_with_params t="0[test_simple]"]</body></html>');

        $this->assertEquals('<html><body>PARAMS: t=0SIMPLE_SHORTCODE_OUTPUT</body></html>', $result);
    }

    /**
     * The tags of a registered callback that cannot be called stay on the page as written, and
     * the other tags still render.
     */
    public function testTagOfAnUncallableCallbackStaysAsWritten()
    {
        $shortcodes = $this->shortcode->getShortcodes();
        $shortcodes['test_broken'] = 'dj_app_shortcode_test_no_such_function';
        $this->shortcode->setShortcodes($shortcodes);

        try {
            set_error_handler([$this, 'swallowWarning']);
            $result = $this->shortcode->replaceShortCodes('<html><body>[test_broken a="1"] [test_simple]</body></html>');
        } finally {
            restore_error_handler();
        }

        $this->assertEquals('<html><body>[test_broken a="1"] SIMPLE_SHORTCODE_OUTPUT</body></html>', $result);
    }

    /**
     * That callback is also reported, once its tag is on the page.
     */
    public function testUncallableCallbackOnThePageRaisesAWarning()
    {
        $shortcodes = $this->shortcode->getShortcodes();
        $shortcodes['test_broken'] = 'dj_app_shortcode_test_no_such_function';
        $this->shortcode->setShortcodes($shortcodes);
        $this->expectException(Dj_App_Exception::class);
        $this->expectExceptionMessage('Invalid callback');

        try {
            set_error_handler([$this, 'throwWarning']);
            $this->shortcode->replaceShortCodes('<html><body>[test_broken]</body></html>');
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Quotes play no part in where a tag ends: a quote left open ends at the tag's first ] and
     * takes none of the page after it into the tag, however many quotes that page holds.
     */
    public function testQuoteLeftOpenTakesNoPageTextIntoTheTag()
    {
        $result = $this->shortcode->replaceShortCodes('<html><body><p>[test_with_params title="abc]</p><p class="x">text [test_simple]</p></body></html>');

        $this->assertEquals('<html><body><p>PARAMS: title=abc</p><p class="x">text SIMPLE_SHORTCODE_OUTPUT</p></body></html>', $result);
    }

    /**
     * An apostrophe in a value, and another in the text after the tag, are plain text: the tag
     * still ends at its own ].
     */
    public function testApostropheInsideAValueIsPlainText()
    {
        $result = $this->shortcode->replaceShortCodes('<html><body>[test_with_params name=Bob\'s] and it\'s [test_simple]</body></html>');

        $this->assertEquals('<html><body>PARAMS: name=Bob\'s and it\'s SIMPLE_SHORTCODE_OUTPUT</body></html>', $result);
    }

    /**
     * With no ] left on the page nothing from there on is a tag, and the text stays as written.
     */
    public function testNoClosingBracketLeftLeavesTheTextAsWritten()
    {
        $html = '<html><body>[test_simple] then [test_with_params a="1" and [test_simple</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);

        $this->assertEquals('<html><body>SIMPLE_SHORTCODE_OUTPUT then [test_with_params a="1" and [test_simple</body></html>', $result);
    }

    /**
     * Tags render in the order their shortcodes were registered, wherever they sit on the page:
     * a tag may read what an earlier-registered tag's callback set.
     */
    public function testTagsRenderInRegistrationOrder()
    {
        $this->shortcode->addShortcode('test_later_counter', [$this, 'renderTestCounter']);

        $result = $this->shortcode->replaceShortCodes('<html><body>[test_later_counter] [test_counter]</body></html>');

        $this->assertEquals('<html><body>CALL_2 CALL_1</body></html>', $result);
    }

    /**
     * A tag is rendered by the shortcode of its whole name: a shorter name registered first must
     * not take a longer tag that starts with it.
     */
    public function testLongerNameIsNotRenderedByAShorterOne()
    {
        $this->shortcode->addShortcode('test_simple_extra', [$this, 'renderTestWithParams']);

        $result = $this->shortcode->replaceShortCodes('<html><body>[test_simple_extra a="1"] [test_simple]</body></html>');

        $this->assertEquals('<html><body>PARAMS: a=1 SIMPLE_SHORTCODE_OUTPUT</body></html>', $result);
    }

    /**
     * The same with the longer name registered first.
     */
    public function testShorterNameRegisteredAfterALongerOne()
    {
        $this->shortcode->addShortcode('test_wide_box', [$this, 'renderTestWithParams']);
        $this->shortcode->addShortcode('test_wide', [$this, 'renderTestSimple']);

        $result = $this->shortcode->replaceShortCodes('<html><body>[test_wide] [test_wide_box a="1"]</body></html>');

        $this->assertEquals('<html><body>SIMPLE_SHORTCODE_OUTPUT PARAMS: a=1</body></html>', $result);
    }

    /**
     * A name that only starts with a registered one is nobody's tag and stays as written.
     */
    public function testUnregisteredLongerNameStaysAsWritten()
    {
        $result = $this->shortcode->replaceShortCodes('<html><body>[test_simple_unknown x="1"] [test_simple]</body></html>');

        $this->assertEquals('<html><body>[test_simple_unknown x="1"] SIMPLE_SHORTCODE_OUTPUT</body></html>', $result);
    }

    /**
     * Equal tags share one render even when the callback returns nothing.
     */
    public function testCallbackWithNoOutputRendersOnce()
    {
        $this->shortcode->addShortcode('test_nothing', [$this, 'renderTestNothing']);

        $result = $this->shortcode->replaceShortCodes('<html><body>[test_nothing]a[test_nothing]b</body></html>');

        $this->assertEquals(1, $this->counter_calls, 'equal tags share one render');
        $this->assertEquals('<html><body>ab</body></html>', $result);
    }

    /**
     * A callback that throws leaves no output buffer open behind it, neither the engine's nor
     * one it opened itself: an open one would swallow whatever the error page prints next.
     */
    public function testThrowingCallbackLeavesNoBufferOpen()
    {
        $this->shortcode->addShortcode('test_throw', [$this, 'renderTestThrow']);
        $this->expectException(Dj_App_Exception::class);
        $level_before = ob_get_level();

        try {
            $this->shortcode->replaceShortCodes('<html><body>[test_throw]</body></html>');
        } finally {
            $level_after = ob_get_level();

            // A buffer left open would fail every later test too, so it is closed before the check.
            for ($level = $level_after; $level > $level_before; $level--) {
                ob_end_clean();
            }

            $this->assertEquals($level_before, $level_after, 'an output buffer was left open');
        }
    }

    /**
     * A callback that returns with a buffer of its own still open loses nothing it printed, and
     * no buffer stays open behind it.
     */
    public function testCallbackThatLeavesItsBufferOpenStillPrints()
    {
        $this->shortcode->addShortcode('test_open_buffer', [$this, 'renderTestOpenBuffer']);
        $level_before = ob_get_level();

        $result = $this->shortcode->replaceShortCodes('<html><body>[test_open_buffer]</body></html>');
        $level_after = ob_get_level();

        // A buffer left open would fail every later test too, so it is closed before the check.
        for ($level = $level_after; $level > $level_before; $level--) {
            ob_end_clean();
        }

        $this->assertEquals($level_before, $level_after, 'an output buffer was left open');
        $this->assertEquals('<html><body>PRINTED_INTO_ITS_OWN_BUFFER</body></html>', $result);
    }

    /**
     * A callback that closes the engine's buffer itself costs the engine's caller nothing: the
     * buffer below belongs to that caller, and what it holds is not the tag's output.
     */
    public function testCallbackThatClosesTheEngineBufferLeavesTheCallersBufferAlone()
    {
        $this->shortcode->addShortcode('test_close_buffer', [$this, 'renderTestClosesEngineBuffer']);

        ob_start();
        echo 'CALLER_TEXT';
        $level_before = ob_get_level();

        $result = $this->shortcode->replaceShortCodes('<html><body>[test_close_buffer]</body></html>');
        $level_after = ob_get_level();
        $caller_text = '';

        if ($level_after == $level_before) {
            $caller_text = ob_get_clean();
        }

        $this->assertEquals($level_before, $level_after, "the engine closed its caller's buffer");
        $this->assertEquals('CALLER_TEXT', $caller_text);
        $this->assertEquals('<html><body>CLOSED_THE_ENGINE_BUFFER</body></html>', $result);
    }

    /**
     * Test shortcode with special characters in parameters
     */
    public function testReplaceShortCodesSpecialChars() 
    {
        $html = '<html><body>[test_with_params message="Hello & goodbye!" count="100%"]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        // Note: Special characters in parameters get processed differently by the parser
        $this->assertStringContainsString('message=Hello', $result);
        $this->assertStringContainsString('count=100%', $result);
    }
    
    /**
     * Test performance with large content buffer
     */
    public function testReplaceShortCodesLargeBuffer() 
    {
        $largeContent = str_repeat('<p>This is some content. ', 1000);
        $html = "<html><body>{$largeContent}[test_simple]{$largeContent}</body></html>";
        
        $startTime = microtime(true);
        $result = $this->shortcode->replaceShortCodes($html);
        $endTime = microtime(true);
        
        $this->assertStringContainsString('SIMPLE_SHORTCODE_OUTPUT', $result);
        $this->assertLessThan(1.0, $endTime - $startTime); // Should complete within 1 second
    }
    
    /**
     * Test singleton pattern
     */
    public function testGetInstance() 
    {
        $instance1 = Dj_App_Shortcode::getInstance();
        $instance2 = Dj_App_Shortcode::getInstance();
        
        $this->assertSame($instance1, $instance2);
        $this->assertInstanceOf('Dj_App_Shortcode', $instance1);
    }
    
    /**
     * Test shortcode with whitespace variations.
     *
     * The two cases differ: a space between '[' and the name makes it an invalid tag,
     * while padding only inside the PARAMS is valid and still renders.
     */
    public function testReplaceShortCodesWhitespace()
    {
        $html = '<html><body>[ test_simple ] [test_with_params   name = "test"   ]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);

        // Space after the bracket — not a tag name, left literal.
        $this->assertStringContainsString('[ test_simple ]', $result);
        // Name touches the bracket, so it IS a tag; the padded params render normally.
        $this->assertStringContainsString('PARAMS: name=test', $result);
    }
    
    /**
     * Test buffer starting after body tag processing
     */
    public function testReplaceShortCodesBodyTagProcessing() 
    {
        $html = '<html><head><title>Test</title></head><body class="main" id="content">[test_simple]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        
        $this->assertStringContainsString('<body class="main" id="content">SIMPLE_SHORTCODE_OUTPUT</body>', $result);
    }
    
    /**
     * Test body tags with various class and ID combinations
     */
    public function testReplaceShortCodesBodyWithClassesAndIds() 
    {
        // Test single class
        $html = '<html><body class="main-content">[test_simple]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $expected = '<html><body class="main-content">SIMPLE_SHORTCODE_OUTPUT</body></html>';
        $this->assertEquals($expected, $result);
        
        // Test single ID
        $html = '<html><body id="page-wrapper">[test_simple]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $expected = '<html><body id="page-wrapper">SIMPLE_SHORTCODE_OUTPUT</body></html>';
        $this->assertEquals($expected, $result);
        
        // Test multiple classes
        $html = '<html><body class="main sidebar-left theme-dark">[test_simple]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $expected = '<html><body class="main sidebar-left theme-dark">SIMPLE_SHORTCODE_OUTPUT</body></html>';
        $this->assertEquals($expected, $result);
        
        // Test class and ID together
        $html = '<html><body class="content-wrapper" id="main-content">[test_simple]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $expected = '<html><body class="content-wrapper" id="main-content">SIMPLE_SHORTCODE_OUTPUT</body></html>';
        $this->assertEquals($expected, $result);
        
        // Test with data attributes
        $html = '<html><body class="app" id="root" data-theme="light" data-version="1.0">[test_simple]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $expected = '<html><body class="app" id="root" data-theme="light" data-version="1.0">SIMPLE_SHORTCODE_OUTPUT</body></html>';
        $this->assertEquals($expected, $result);
        
        // Test with style attribute
        $html = '<html><body class="page" style="margin: 0; padding: 0;">[test_simple]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $expected = '<html><body class="page" style="margin: 0; padding: 0;">SIMPLE_SHORTCODE_OUTPUT</body></html>';
        $this->assertEquals($expected, $result);
    }
    
    /**
     * Test body tags with kebab-case shortcodes and complex attributes
     */
    public function testReplaceShortCodesBodyComplexWithKebab() 
    {
        // Test kebab-case shortcode with complex body attributes
        $html = '<html><body class="site-wrapper main-content" id="app-root" data-controller="home" role="main">[test-with-params name="User" action="view"]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $expected = '<html><body class="site-wrapper main-content" id="app-root" data-controller="home" role="main">PARAMS: name=User action=view</body></html>';
        $this->assertEquals($expected, $result);
        
        // Test multiple shortcodes with complex body
        $html = '<html><body class="dashboard" id="admin-panel" data-user="123">[test_simple] - [test-with-params type="admin"]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $expected = '<html><body class="dashboard" id="admin-panel" data-user="123">SIMPLE_SHORTCODE_OUTPUT - PARAMS: type=admin</body></html>';
        $this->assertEquals($expected, $result);
    }
    
    /**
     * Test edge cases with body tag formatting
     */
    public function testReplaceShortCodesBodyEdgeCases() 
    {
        // Test body tag with newlines and spaces
        $html = '<html><head></head>
<body 
    class="main" 
    id="content"
    data-theme="light"
>
    [test_simple]
</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $this->assertStringContainsString('SIMPLE_SHORTCODE_OUTPUT', $result);
        $this->assertStringContainsString('class="main"', $result);
        $this->assertStringContainsString('id="content"', $result);
        
        // Test body with quoted attributes containing special characters
        $html = '<html><body class="page-wrapper user-\'s-content" data-config=\'{"theme": "dark"}\'>[test_simple]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);
        $this->assertStringContainsString('SIMPLE_SHORTCODE_OUTPUT', $result);
        $this->assertStringContainsString('class="page-wrapper user-\'s-content"', $result);
        
        // Test self-closing body tag (invalid HTML but should handle gracefully)
        $html = '<html><body class="test" />[test_simple]</html>';
        $result = $this->shortcode->replaceShortCodes($html);
        // Should still find and process the shortcode
        $this->assertStringContainsString('SIMPLE_SHORTCODE_OUTPUT', $result);
    }

    // =============================================
    // escapeShortcodesInCodeBlocks tests
    // =============================================

    /**
     * Test shortcodes inside <pre> blocks are escaped
     */
    public function testEscapeShortcodesInPreBlock()
    {
        $content = '<p>Hello</p><pre>[test_simple]</pre><p>World</p>';
        $result = $this->shortcode->escapeShortcodesInCodeBlocks($content);

        $this->assertStringContainsString('&#91;test_simple]', $result);
        $this->assertStringContainsString('<p>Hello</p>', $result);
        $this->assertStringContainsString('<p>World</p>', $result);
    }

    /**
     * Test shortcodes inside <code> blocks are escaped
     */
    public function testEscapeShortcodesInCodeBlock()
    {
        $content = '<p>Use <code>[test_simple]</code> to render output</p>';
        $result = $this->shortcode->escapeShortcodesInCodeBlocks($content);

        $this->assertStringContainsString('&#91;test_simple]', $result);
        $this->assertStringContainsString('<p>Use', $result);
    }

    /**
     * Test shortcodes inside nested <pre><code> blocks are escaped
     */
    public function testEscapeShortcodesInNestedPreCode()
    {
        $content = '<pre><code>[test_simple] [test_with_params name="foo"]</code></pre>';
        $result = $this->shortcode->escapeShortcodesInCodeBlocks($content);

        $this->assertStringNotContainsString('[test_simple]', $result);
        $this->assertStringNotContainsString('[test_with_params', $result);
        $this->assertStringContainsString('&#91;test_simple]', $result);
        $this->assertStringContainsString('&#91;test_with_params', $result);
    }

    /**
     * Test shortcodes outside code blocks are NOT escaped
     */
    public function testEscapeShortcodesLeavesNonCodeContent()
    {
        $content = '<p>[test_simple]</p><pre>[test_simple]</pre>';
        $result = $this->shortcode->escapeShortcodesInCodeBlocks($content);

        // The one outside <pre> should remain untouched
        $this->assertStringContainsString('<p>[test_simple]</p>', $result);
        // The one inside <pre> should be escaped
        $this->assertStringContainsString('<pre>&#91;test_simple]</pre>', $result);
    }

    /**
     * Test multiple code blocks in same content
     */
    public function testEscapeShortcodesMultipleCodeBlocks()
    {
        $content = '<pre>[test_simple]</pre><p>text</p><pre>[test_with_params]</pre>';
        $result = $this->shortcode->escapeShortcodesInCodeBlocks($content);

        $this->assertStringContainsString('<pre>&#91;test_simple]</pre>', $result);
        $this->assertStringContainsString('<pre>&#91;test_with_params]</pre>', $result);
        $this->assertStringContainsString('<p>text</p>', $result);
    }

    /**
     * Test code blocks with attributes (e.g. <pre class="language-php">)
     */
    public function testEscapeShortcodesInCodeBlockWithAttributes()
    {
        $content = '<pre class="language-php"><code>[test_simple]</code></pre>';
        $result = $this->shortcode->escapeShortcodesInCodeBlocks($content);

        $this->assertStringContainsString('&#91;test_simple]', $result);
        $this->assertStringContainsString('class="language-php"', $result);
    }

    /**
     * Test content with no code blocks passes through unchanged
     */
    public function testEscapeShortcodesNoCodeBlocks()
    {
        $content = '<p>[test_simple] is a shortcode</p>';
        $result = $this->shortcode->escapeShortcodesInCodeBlocks($content);

        $this->assertEquals($content, $result);
    }

    /**
     * Test content with no brackets passes through unchanged
     */
    public function testEscapeShortcodesNoBrackets()
    {
        $content = '<pre>just plain text</pre>';
        $result = $this->shortcode->escapeShortcodesInCodeBlocks($content);

        $this->assertEquals($content, $result);
    }

    /**
     * Test empty content
     */
    public function testEscapeShortcodesEmptyContent()
    {
        $result = $this->shortcode->escapeShortcodesInCodeBlocks('');

        $this->assertEmpty($result);
    }

    /**
     * Test array syntax inside code blocks is NOT escaped
     * escapeShortcodeBrackets only escapes [ followed by a letter
     */
    public function testEscapeShortcodesPreservesArraySyntax()
    {
        $content = '<pre>$items[0] = "test"; $data[$key] = 123;</pre>';
        $result = $this->shortcode->escapeShortcodesInCodeBlocks($content);

        $this->assertStringContainsString('$items[0]', $result);
        $this->assertStringContainsString('$data[$key]', $result);
    }

    /**
     * A tag inside a <pre> block comes out escaped, while the same tag outside it renders
     */
    public function testReplaceShortCodesSkipsCodeBlocks()
    {
        $html = '<html><body><p>[test_simple]</p><pre>[test_simple]</pre></body></html>';
        $result = $this->shortcode->replaceShortCodes($html);

        // Shortcode outside <pre> should be replaced
        $this->assertStringContainsString('<p>SIMPLE_SHORTCODE_OUTPUT</p>', $result);
        // Shortcode inside <pre> should be escaped, not replaced
        $this->assertStringContainsString('<pre>&#91;test_simple]</pre>', $result);
        $this->assertStringNotContainsString('<pre>SIMPLE_SHORTCODE_OUTPUT</pre>', $result);
    }

    /**
     * A tag inside inline <code> comes out escaped, while the same tag after it renders
     */
    public function testReplaceShortCodesSkipsInlineCode()
    {
        $html = '<html><body>Use <code>[test_simple]</code> for output: [test_simple]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);

        // Inline code should be escaped
        $this->assertStringContainsString('<code>&#91;test_simple]</code>', $result);
        // The one outside code should be replaced
        $this->assertStringContainsString('for output: SIMPLE_SHORTCODE_OUTPUT', $result);
    }

    /**
     * Test kebab-case shortcodes inside code blocks are also escaped
     */
    public function testEscapeShortcodesKebabCaseInCodeBlock()
    {
        $content = '<pre>[test-with-params name="foo"]</pre>';
        $result = $this->shortcode->escapeShortcodesInCodeBlocks($content);

        $this->assertStringContainsString('&#91;test-with-params', $result);
    }

    /**
     * A bracket run that is NOT a registered shortcode survives byte-for-byte.
     *
     * Markup is full of brackets that are not shortcodes. The attribute selector is the
     * case that broke a live screen: rewriting 'form[data-confirm]' to
     * 'form[data_confirm]' unbinds every handler bound through that selector, silently.
     */
    public function testPrepareShortcodesLeavesUnregisteredBracketsIntact()
    {
        $inputs = [
            'form[data-confirm]',
            'button[data-confirm]',
            'a[href^="HTTP"]',
            '$items[myIndex]',
            'input[type=Text]',
            // Registered under no name, so these are left alone rather than normalized.
            '[double--dash]',
            '[triple---dash]',
        ];

        foreach ($inputs as $input) {
            $result = $this->shortcode->prepareShortcodes($input);
            $this->assertEquals($input, $result, "Rewrote a non-shortcode bracket run: $input");
        }
    }

    /**
     * The same guarantee end to end: an attribute selector comes back untouched even
     * while a real shortcode on the same page is rendered.
     */
    public function testReplaceShortCodesLeavesAttributeSelectorsIntact()
    {
        $html = '<html><body><script>$(document).on("submit", "form[data-confirm]", onConfirm);</script>[test_simple]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);

        $this->assertStringContainsString('form[data-confirm]', $result);
        $this->assertStringNotContainsString('form[data_confirm]', $result);
        $this->assertStringContainsString('SIMPLE_SHORTCODE_OUTPUT', $result);
    }

    /**
     * A page carrying no registered shortcode comes back byte-identical — nothing is
     * escaped, normalized, or re-assembled on the way through.
     */
    public function testReplaceShortCodesLeavesShortcodeFreePageIntact()
    {
        $html = '<html><body><p>[not_a_shortcode]</p><pre>[also-not-one]</pre></body></html>';
        $result = $this->shortcode->replaceShortCodes($html);

        $this->assertEquals($html, $result);
    }

    /**
     * A shortcode is found regardless of what the FIRST bracket on the page happens to
     * be. The scan used to give up on the entire page when that bracket was not followed
     * by a letter, so a valid tag further down was silently skipped.
     */
    public function testReplaceShortCodesFindsTagAfterNonAlphaBracket()
    {
        $html = '<html><body><p>$rows[0]</p>[test_simple]</body></html>';
        $result = $this->shortcode->replaceShortCodes($html);

        $this->assertStringContainsString('SIMPLE_SHORTCODE_OUTPUT', $result);
        $this->assertStringContainsString('$rows[0]', $result);
    }

    /**
     * The presence guard: true only for a registered name, in either separator form.
     */
    public function testHasShortcode()
    {
        $this->assertTrue($this->shortcode->hasShortcode('x [test_simple] y'));
        $this->assertTrue($this->shortcode->hasShortcode('x [test-simple] y'));
        $this->assertTrue($this->shortcode->hasShortcode('x [TEST_SIMPLE] y'));

        $this->assertFalse($this->shortcode->hasShortcode('form[data-confirm]'));
        $this->assertFalse($this->shortcode->hasShortcode('[not_registered]'));
        $this->assertFalse($this->shortcode->hasShortcode('no brackets here'));
        $this->assertEmpty($this->shortcode->hasShortcode(''));
    }

    // =============================================
    // escapeShortcodesInTag tests
    // =============================================

    /**
     * Test escaping in a single tag
     */
    public function testEscapeShortcodesInTagSingleOccurrence()
    {
        $content = '<pre>[shortcode_name]</pre>';
        $result = $this->shortcode->escapeShortcodesInTag($content, 'pre');

        $this->assertEquals('<pre>&#91;shortcode_name]</pre>', $result);
    }

    /**
     * Test escaping multiple occurrences of same tag
     */
    public function testEscapeShortcodesInTagMultipleOccurrences()
    {
        $content = '<code>[foo]</code> text <code>[bar]</code>';
        $result = $this->shortcode->escapeShortcodesInTag($content, 'code');

        $this->assertEquals('<code>&#91;foo]</code> text <code>&#91;bar]</code>', $result);
    }

    /**
     * Test tag with no brackets inside passes through
     */
    public function testEscapeShortcodesInTagNoBrackets()
    {
        $content = '<pre>no brackets here</pre>';
        $result = $this->shortcode->escapeShortcodesInTag($content, 'pre');

        $this->assertEquals($content, $result);
    }

    /**
     * Test unclosed tag is handled gracefully
     */
    public function testEscapeShortcodesInTagUnclosedTag()
    {
        $content = '<pre>[shortcode_name] no closing tag';
        $result = $this->shortcode->escapeShortcodesInTag($content, 'pre');

        // No closing </pre>, should return unchanged
        $this->assertEquals($content, $result);
    }

    /**
     * Test case-insensitive tag matching (e.g. <PRE>)
     */
    public function testEscapeShortcodesInTagCaseInsensitive()
    {
        $content = '<PRE>[shortcode_name]</PRE>';
        $result = $this->shortcode->escapeShortcodesInTag($content, 'pre');

        $this->assertStringContainsString('&#91;shortcode_name]', $result);
    }
}
