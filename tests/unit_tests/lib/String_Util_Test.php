<?php

use PHPUnit\Framework\TestCase;

class Dj_App_String_Util_Test extends TestCase {

    public function testContainsCaseInsensitive()
    {
        $this->assertTrue(Dj_App_String_Util::contains('Hello World', 'hello'));
        $this->assertTrue(Dj_App_String_Util::contains('Hello World', 'WORLD'));
        $this->assertTrue(Dj_App_String_Util::contains('Hello World', 'lo Wo'));
        $this->assertTrue(Dj_App_String_Util::contains('Hello World', 'Hello'));
        $this->assertFalse(Dj_App_String_Util::contains('Hello World', 'xyz'));
    }

    public function testContainsEmptyValues()
    {
        $this->assertFalse(Dj_App_String_Util::contains('', 'test'));
        $this->assertFalse(Dj_App_String_Util::contains('test', ''));
        $this->assertFalse(Dj_App_String_Util::contains('', ''));
        $this->assertFalse(Dj_App_String_Util::contains(null, 'test'));
    }

    public function testContainsRealWorldPatterns()
    {
        // HTML attribute checking
        $attr = "class='btn' id='submit_btn' checked";
        $this->assertTrue(Dj_App_String_Util::contains($attr, 'id='));
        $this->assertTrue(Dj_App_String_Util::contains($attr, 'checked'));
        $this->assertFalse(Dj_App_String_Util::contains($attr, 'disabled'));

        // Hook name checking
        $this->assertTrue(Dj_App_String_Util::contains('app/plugins/test', 's/'));
        $this->assertFalse(Dj_App_String_Util::contains('app/plugin/test', 's/'));
    }

    public function testGetFirstCharWithNormalString()
    {
        $result = Dj_App_String_Util::getFirstChar('hello');
        $this->assertEquals('h', $result);
    }

    public function testGetFirstCharWithSingleChar()
    {
        $result = Dj_App_String_Util::getFirstChar('x');
        $this->assertEquals('x', $result);
    }

    public function testGetFirstCharWithEmptyString()
    {
        $result = Dj_App_String_Util::getFirstChar('');
        $this->assertEmpty($result);
    }

    public function testGetFirstCharWithNull()
    {
        $result = Dj_App_String_Util::getFirstChar(null);
        $this->assertEmpty($result);
    }

    public function testGetFirstCharWithNumber()
    {
        $result = Dj_App_String_Util::getFirstChar('123abc');
        $this->assertEquals('1', $result);
    }

    public function testGetFirstCharWithSpecialChar()
    {
        $result = Dj_App_String_Util::getFirstChar('!@#test');
        $this->assertEquals('!', $result);
    }

    public function testGetFirstCharWithWhitespace()
    {
        $result = Dj_App_String_Util::getFirstChar(' hello');
        $this->assertEquals(' ', $result);
    }

    public function testGetLastCharWithNormalString()
    {
        $result = Dj_App_String_Util::getLastChar('hello');
        $this->assertEquals('o', $result);
    }

    public function testGetLastCharWithSingleChar()
    {
        $result = Dj_App_String_Util::getLastChar('x');
        $this->assertEquals('x', $result);
    }

    public function testGetLastCharWithEmptyString()
    {
        $result = Dj_App_String_Util::getLastChar('');
        $this->assertEmpty($result);
    }

    public function testGetLastCharWithNull()
    {
        $result = Dj_App_String_Util::getLastChar(null);
        $this->assertEmpty($result);
    }

    public function testGetLastCharWithNumber()
    {
        $result = Dj_App_String_Util::getLastChar('abc123');
        $this->assertEquals('3', $result);
    }

    public function testGetLastCharWithSpecialChar()
    {
        $result = Dj_App_String_Util::getLastChar('test!@#');
        $this->assertEquals('#', $result);
    }

    public function testGetLastCharWithWhitespace()
    {
        $result = Dj_App_String_Util::getLastChar('hello ');
        $this->assertEquals(' ', $result);
    }

    public function testTrimWithString()
    {
        $result = Dj_App_String_Util::trim('  hello  ');
        $this->assertEquals('hello', $result);
    }

    public function testTrimWithExtraChars()
    {
        $result = Dj_App_String_Util::trim('---hello---', '-');
        $this->assertEquals('hello', $result);
    }

    public function testTrimWithArray()
    {
        $result = Dj_App_String_Util::trim(['  hello  ', '  world  ']);
        $this->assertEquals(['hello', 'world'], $result);
    }

    public function testTrimWithArrayAndExtraChars()
    {
        $result = Dj_App_String_Util::trim(['--test--', '++data++'], ['-', '+']);
        $this->assertEquals(['test', 'data'], $result);
    }

    public function testToCamelCase()
    {
        $result = Dj_App_String_Util::toCamelCase('hello_world');
        $this->assertEquals('helloWorld', $result);
    }

    public function testToCamelCaseWithSpaces()
    {
        $result = Dj_App_String_Util::toCamelCase('hello world test');
        $this->assertEquals('helloWorldTest', $result);
    }

    public function testToCamelCaseWithEmpty()
    {
        $result = Dj_App_String_Util::toCamelCase('');
        $this->assertEmpty($result);
    }

    public function testFormatKey()
    {
        $result = Dj_App_String_Util::formatKey('Hello World');
        $this->assertEquals('hello_world', $result);
    }

    public function testFormatKeyWithSpecialChars()
    {
        $result = Dj_App_String_Util::formatKey('test@value');
        $this->assertEquals('test_value', $result);
    }

    public function testFormatKeyWithDashes()
    {
        $result = Dj_App_String_Util::formatKey('hello-world-test');
        $this->assertEquals('hello_world_test', $result);
    }

    public function testFormatKeyWithEmpty()
    {
        $result = Dj_App_String_Util::formatKey('');
        $this->assertEmpty($result);
    }

    public function testFormatKeyWithCodeLikeJunk()
    {
        // Regression: extractMetaInfo can feed a CODE line here; the char loop skips
        // chars, so $chars is shorter than $i — the old $chars[$i - 1] read past the end.
        $result = Dj_App_String_Util::formatKey('if (empty(self');
        $this->assertEquals('if_empty_self', $result);
    }

    public function testFormatKeyCollapsesConsecutiveJunkChars()
    {
        $result = Dj_App_String_Util::formatKey('a!! b');
        $this->assertEquals('a_b', $result);
    }

    /**
     * Pins the key made from a value that is not a string, and the cut at 64 chars, since both
     * hang on the one line that decides whether the value is cut.
     */
    public function testFormatKeyNonStringAndLongValues()
    {
        $float_key = Dj_App_String_Util::formatKey(4.5);

        $this->assertSame('4_5', $float_key);

        $negative_key = Dj_App_String_Util::formatKey(-5);

        $this->assertSame('5', $negative_key);

        $int_key = Dj_App_String_Util::formatKey(42);

        $this->assertSame('42', $int_key);

        $bool_key = Dj_App_String_Util::formatKey(true);

        $this->assertSame('1', $bool_key);

        $nul_key = Dj_App_String_Util::formatKey("nul\0key");

        $this->assertSame('nul_key', $nul_key);

        $path_key = Dj_App_String_Util::formatKey('a:b/c');

        $this->assertSame('a_b_c', $path_key);

        $long_value = str_repeat('k', 80);
        $long_key = Dj_App_String_Util::formatKey($long_value);
        $expected_long_key = str_repeat('k', 64);

        $this->assertSame($expected_long_key, $long_key);

        $max_value = str_repeat('k', 64);
        $max_key = Dj_App_String_Util::formatKey($max_value);

        $this->assertSame($max_value, $max_key);
    }

    public function testSplitOnSeparatorsCsv()
    {
        $result = Dj_App_String_Util::splitOnSeparators('a,b,c');
        $this->assertEquals(['a', 'b', 'c'], $result);
    }

    public function testSplitOnSeparatorsMixedSeparatorsTrimsAndDedupes()
    {
        $result = Dj_App_String_Util::splitOnSeparators(" a | b;c\n a ");
        $this->assertEquals(['a', 'b', 'c'], $result);
    }

    /**
     * '0' is a name like any other, but it is empty() and falsy in PHP — so both the entry
     * guard and the list filter used to discard it, and a caller naming it got back a list
     * that silently did not contain it.
     */
    public function testSplitOnSeparatorsKeepsZero()
    {
        // assertSame throughout: a list of NAMES is a list of strings, and assertEquals would
        // sit green on [0] for an int that never went through the splitter's trim.
        $this->assertSame([ '0', ], Dj_App_String_Util::splitOnSeparators('0'));
        $this->assertSame([ '0', ], Dj_App_String_Util::splitOnSeparators(0));

        // Mid-list is the case that lost it quietly, since the list came back non-empty.
        $this->assertSame([ 'a', '0', 'b', ], Dj_App_String_Util::splitOnSeparators('a, 0, b'));
        $this->assertSame([ 'a', '0', ], Dj_App_String_Util::splitOnSeparators([ 'a', '0', ]));
        $this->assertSame([ 'a', '0', 'b', ], Dj_App_String_Util::splitOnSeparators([ 'a', [ '0', 'b', ], ]));

        // Blanks are still dropped — only truthiness was the wrong test, not the filtering.
        $this->assertSame([ 'a', 'b', ], Dj_App_String_Util::splitOnSeparators('a,,b'));
    }

    /**
     * Nothing to split still answers with an empty ARRAY, whichever shape it arrives in.
     *
     * Two assertions per input on purpose. assertEmpty says what the answer means — nothing
     * came back — while the type check holds the method to the list it promises on EVERY path,
     * which assertEmpty alone would let slip if a branch ever returned '' or null instead.
     */
    public function testSplitOnSeparatorsEmptyShapes()
    {
        $empty_inputs = [ null, false, [], '   ', ];

        foreach ($empty_inputs as $empty_input) {
            $label = var_export($empty_input, true);
            $result = Dj_App_String_Util::splitOnSeparators($empty_input);

            $this->assertIsArray($result, 'Not a list for ' . $label);
            $this->assertEmpty($result, 'Not empty for ' . $label);
        }
    }

    public function testSplitOnSeparatorsEmpty()
    {
        $result = Dj_App_String_Util::splitOnSeparators('');
        $this->assertEmpty($result);
    }

    public function testIsAlphaNumericExtWithValid()
    {
        $result = Dj_App_String_Util::isAlphaNumericExt('hello123');
        $this->assertTrue($result);
    }

    public function testIsAlphaNumericExtWithUnderscore()
    {
        $result = Dj_App_String_Util::isAlphaNumericExt('hello_world');
        $this->assertTrue($result);
    }

    public function testIsAlphaNumericExtWithDash()
    {
        $result = Dj_App_String_Util::isAlphaNumericExt('hello-world');
        $this->assertTrue($result);
    }

    public function testIsAlphaNumericExtWithInvalidChars()
    {
        $result = Dj_App_String_Util::isAlphaNumericExt('hello@world');
        $this->assertFalse($result);
    }

    public function testIsAlphaNumericExtWithEmpty()
    {
        $result = Dj_App_String_Util::isAlphaNumericExt('');
        $this->assertFalse($result);
    }

    public function testIsAlphaNumericExtWithIntegerIsAccepted()
    {
        // is_scalar accepts int — gets coerced to string and validated
        $result_int = Dj_App_String_Util::isAlphaNumericExt(123);
        $this->assertTrue($result_int);
    }

    public function testIsAlphaNumericExtWithNonScalarReturnsFalse()
    {
        $result_null = Dj_App_String_Util::isAlphaNumericExt(null);
        $this->assertFalse($result_null);

        $result_array = Dj_App_String_Util::isAlphaNumericExt([ 'a', 'b', ]);
        $this->assertFalse($result_array);

        $result_obj = Dj_App_String_Util::isAlphaNumericExt(new stdClass());
        $this->assertFalse($result_obj);
    }

    public function testIsAlphaNumericExtWithCustomExtraCharsArray()
    {
        // Allow only / as extra char — no _, no -
        $extra_chars = [ '/', ];

        $result_slash = Dj_App_String_Util::isAlphaNumericExt('app/page/content', $extra_chars);
        $this->assertTrue($result_slash);

        // Underscore is NOT in extra_chars, so this should fail
        $result_underscore = Dj_App_String_Util::isAlphaNumericExt('app_page', $extra_chars);
        $this->assertFalse($result_underscore);
    }

    public function testIsAlphaNumericExtWithCustomExtraCharsString()
    {
        // Pass a single char as a string — should be coerced to array
        $result = Dj_App_String_Util::isAlphaNumericExt('hello_world', '_');
        $this->assertTrue($result);
    }

    public function testIsAlphaNumericExtWithEmptyExtraCharsIsStrict()
    {
        // No extra chars allowed → strictly alphanumeric
        $extra_chars = [];

        $result_alnum = Dj_App_String_Util::isAlphaNumericExt('hello123', $extra_chars);
        $this->assertTrue($result_alnum);

        $result_underscore = Dj_App_String_Util::isAlphaNumericExt('hello_world', $extra_chars);
        $this->assertFalse($result_underscore);
    }

    /**
     * Pins the answers that hang on what is left once the extra chars are taken out: nothing, or a
     * lone 0, is refused; two zeros or any other alphanumeric char passes, with the default extras
     * and with others. Also pins that a byte outside ASCII is refused.
     */
    public function testIsAlphaNumericExtWithOnlyExtrasOrZeros()
    {
        $refused_inputs = [ '__', '-', '_-_', '_0', '0-', '-0-', "\xC3\xA9", 'a b', ];

        foreach ($refused_inputs as $refused_input) {
            $is_valid = Dj_App_String_Util::isAlphaNumericExt($refused_input);

            $this->assertFalse($is_valid, 'refused: ' . bin2hex($refused_input));
        }

        $passed_inputs = [ '00', '_00', 'a_0', '0a', 'A-1', 'b', ];

        foreach ($passed_inputs as $passed_input) {
            $is_valid = Dj_App_String_Util::isAlphaNumericExt($passed_input);

            $this->assertTrue($is_valid, 'passed: ' . $passed_input);
        }

        $option_chars = [ '_', '.', '-', ];
        $dotted_key = Dj_App_String_Util::isAlphaNumericExt('app.site_url', $option_chars);

        $this->assertTrue($dotted_key);

        $dots_only = Dj_App_String_Util::isAlphaNumericExt('..', $option_chars);

        $this->assertFalse($dots_only);

        $dot_zero = Dj_App_String_Util::isAlphaNumericExt('.0', $option_chars);

        $this->assertFalse($dot_zero);

        $strict_zeros = Dj_App_String_Util::isAlphaNumericExt('00', []);

        $this->assertTrue($strict_zeros);
    }

    /**
     * Pins that the default extras in the other order give the default's answers, and that a list
     * which only compares loosely equal to the default, [ true, true ], is not read as it: its
     * chars are the text '1', as they always were.
     */
    public function testIsAlphaNumericExtWithDefaultExtrasSpelledOtherwise()
    {
        $reversed_chars = [ '-', '_', ];
        $inputs = [ 'a-b_c', '__', '_0', '00', '0-', 'a b', ];

        foreach ($inputs as $input) {
            $expected = Dj_App_String_Util::isAlphaNumericExt($input);
            $is_valid = Dj_App_String_Util::isAlphaNumericExt($input, $reversed_chars);

            $this->assertSame($expected, $is_valid, 'input: ' . $input);
        }

        $bool_chars = [ true, true, ];
        $underscored = Dj_App_String_Util::isAlphaNumericExt('a_b', $bool_chars);

        $this->assertFalse($underscored);

        $ones_only = Dj_App_String_Util::isAlphaNumericExt('11', $bool_chars);

        $this->assertFalse($ones_only);
    }

    public function testIsAlphaNumericWithValid()
    {
        $result = Dj_App_String_Util::isAlphaNumeric('hello123');
        $this->assertTrue($result);
    }

    public function testIsAlphaNumericWithUnderscoreReturnsFalse()
    {
        // isAlphaNumeric is strict — underscores are NOT allowed (unlike isAlphaNumericExt)
        $result = Dj_App_String_Util::isAlphaNumeric('hello_world');
        $this->assertFalse($result);
    }

    public function testIsAlphaNumericWithDashReturnsFalse()
    {
        $result = Dj_App_String_Util::isAlphaNumeric('hello-world');
        $this->assertFalse($result);
    }

    public function testIsAlphaNumericWithEmptyReturnsFalse()
    {
        $result = Dj_App_String_Util::isAlphaNumeric('');
        $this->assertFalse($result);
    }

    public function testIsAlphaNumericWithIntegerIsAccepted()
    {
        // is_scalar accepts int — gets coerced to string and validated
        $result_int = Dj_App_String_Util::isAlphaNumeric(123);
        $this->assertTrue($result_int);
    }

    public function testIsAlphaNumericWithNonScalarReturnsFalse()
    {
        $result_null = Dj_App_String_Util::isAlphaNumeric(null);
        $this->assertFalse($result_null);

        $result_array = Dj_App_String_Util::isAlphaNumeric([ 'a', 'b', ]);
        $this->assertFalse($result_array);

        // An object is the only non-scalar empty() calls truthy, so it is the case that
        // actually reaches the is_scalar() half of the guard.
        $result_obj = Dj_App_String_Util::isAlphaNumeric(new stdClass());
        $this->assertFalse($result_obj);
    }

    // ============================================================
    // sanitizeAlphaNumericExt tests
    // ============================================================

    public function testSanitizeAlphaNumericExtFastPathCleanInput()
    {
        // Already alphanumeric + default extras (_, -) → returned as-is, no regex
        $result = Dj_App_String_Util::sanitizeAlphaNumericExt('hello_world-2024');
        $this->assertEquals('hello_world-2024', $result);
    }

    public function testSanitizeAlphaNumericExtSlowPathDirtyInput()
    {
        $result = Dj_App_String_Util::sanitizeAlphaNumericExt('hello@world!2024');
        $this->assertEquals('hello_world_2024', $result);
    }

    public function testSanitizeAlphaNumericExtCollapsesRunsOfBadChars()
    {
        // Multiple consecutive bad chars collapse into ONE replacement (the + quantifier)
        $result = Dj_App_String_Util::sanitizeAlphaNumericExt('hello@@@world');
        $this->assertEquals('hello_world', $result);
    }

    public function testSanitizeAlphaNumericExtCustomExtras()
    {
        // Allow only / as extra char
        $extras = [ '/', ];
        $result = Dj_App_String_Util::sanitizeAlphaNumericExt('app/page/content', $extras);
        $this->assertEquals('app/page/content', $result);

        // Underscore is NOT in extras, so it gets replaced
        $extras_only_slash = [ '/', ];
        $result_underscore = Dj_App_String_Util::sanitizeAlphaNumericExt('app_page', $extras_only_slash);
        $this->assertEquals('app_page', $result_underscore); // _ becomes _ (same char)
    }

    public function testSanitizeAlphaNumericExtCustomReplacement()
    {
        // Use - as replacement instead of _
        $result = Dj_App_String_Util::sanitizeAlphaNumericExt('hello@world', [ '-', ], '-');
        $this->assertEquals('hello-world', $result);
    }

    public function testSanitizeAlphaNumericExtEmptyReplacement()
    {
        // Empty replacement → bad chars are stripped, not replaced
        $result = Dj_App_String_Util::sanitizeAlphaNumericExt('hello@world!', [ '_', ], '');
        $this->assertEquals('helloworld', $result);
    }

    public function testSanitizeAlphaNumericExtWithNonScalarReturnsEmpty()
    {
        $result_null = Dj_App_String_Util::sanitizeAlphaNumericExt(null);
        $this->assertEmpty($result_null);

        $result_array = Dj_App_String_Util::sanitizeAlphaNumericExt([ 'a', ]);
        $this->assertEmpty($result_array);

        // An object is the only non-scalar empty() calls truthy, so it is the case that
        // actually reaches the is_scalar() half of the guard.
        $result_obj = Dj_App_String_Util::sanitizeAlphaNumericExt(new stdClass());
        $this->assertEmpty($result_obj);
    }

    public function testSanitizeAlphaNumericExtWithIntegerCoerced()
    {
        // is_scalar accepts int → coerced to string and returned as-is (digits are alnum)
        $result = Dj_App_String_Util::sanitizeAlphaNumericExt(404);
        $this->assertEquals('404', $result);
    }

    public function testSanitizeAlphaNumericExtPatternCacheUsed()
    {
        // Multiple calls with the same extras+replacement should produce identical
        // output without breaking — verifies the static pattern cache works.
        $result_1 = Dj_App_String_Util::sanitizeAlphaNumericExt('a@b@c', [ '_', ]);
        $result_2 = Dj_App_String_Util::sanitizeAlphaNumericExt('x#y#z', [ '_', ]);
        $result_3 = Dj_App_String_Util::sanitizeAlphaNumericExt('1!2!3', [ '_', ]);

        $this->assertEquals('a_b_c', $result_1);
        $this->assertEquals('x_y_z', $result_2);
        $this->assertEquals('1_2_3', $result_3);
    }

    public function testSanitizeAlphaNumericExtSpecialRegexCharsInExtras()
    {
        // preg_quote inside the helper must escape regex meta-chars in $extra_chars.
        // Without escaping, '.', '+', '*' would be interpreted as regex specials and
        // the resulting pattern would be wrong (or worse, throw a fatal error).
        $extra_chars = [ '.', '+', '*', ];

        $result_dot = Dj_App_String_Util::sanitizeAlphaNumericExt('site.com', $extra_chars);
        $this->assertEquals('site.com', $result_dot);

        $result_plus = Dj_App_String_Util::sanitizeAlphaNumericExt('a+b', $extra_chars);
        $this->assertEquals('a+b', $result_plus);

        $result_mixed = Dj_App_String_Util::sanitizeAlphaNumericExt('a@b.c+d', $extra_chars);
        $this->assertEquals('a_b.c+d', $result_mixed);
    }

    public function testSanitizeAlphaNumericExtAcceptsStringFormExtras()
    {
        // Pass extras as a single string instead of an array — coerced via (array) cast.
        $result = Dj_App_String_Util::sanitizeAlphaNumericExt('hello_world', '_');
        $this->assertEquals('hello_world', $result);

        $result_dirty = Dj_App_String_Util::sanitizeAlphaNumericExt('hello@world', '_');
        $this->assertEquals('hello_world', $result_dirty);
    }

    public function testSanitizeAlphaNumericExtEmptyExtrasIsStrict()
    {
        // No extras allowed → only alphanumeric chars survive, everything else
        // gets replaced (or stripped if replacement is '').
        $extra_chars = [];

        $result_clean = Dj_App_String_Util::sanitizeAlphaNumericExt('hello123', $extra_chars);
        $this->assertEquals('hello123', $result_clean);

        // Underscore is NOT in extras now, so it gets replaced (with the default _ replacement,
        // which means underscores stay underscores — runs collapse to single _).
        $result_with_underscore = Dj_App_String_Util::sanitizeAlphaNumericExt('hello_world', $extra_chars);
        $this->assertEquals('hello_world', $result_with_underscore);

        // Strip mode: empty extras + empty replacement → only alnum survives
        $result_stripped = Dj_App_String_Util::sanitizeAlphaNumericExt('hello_world-2024!', $extra_chars, '');
        $this->assertEquals('helloworld2024', $result_stripped);
    }

    public function testFormatSlug()
    {
        $result = Dj_App_String_Util::formatSlug('Hello World');
        $this->assertEquals('hello-world', $result);
    }

    public function testFormatSlugWithUnderscores()
    {
        $result = Dj_App_String_Util::formatSlug('hello_world_test');
        $this->assertEquals('hello-world-test', $result);
    }

    public function testFormatSlugWithSpecialChars()
    {
        $result = Dj_App_String_Util::formatSlug('test@#$value');
        $this->assertEquals('test-value', $result);
    }

    public function testFormatStringIdBasic()
    {
        $result = Dj_App_String_Util::formatStringId('Hello World');
        $this->assertEquals('hello_world', $result);
    }

    public function testFormatStringIdWithEmpty()
    {
        $result = Dj_App_String_Util::formatStringId('');
        $this->assertEmpty($result);
    }

    public function testFormatStringIdWithNull()
    {
        $result = Dj_App_String_Util::formatStringId(null);
        $this->assertEmpty($result);
    }

    public function testFormatStringIdWithUppercaseFlag()
    {
        $result = Dj_App_String_Util::formatStringId('hello', Dj_App_String_Util::UPPERCASE);
        $this->assertEquals('HELLO', $result);
    }

    public function testFormatStringIdWithKeepCaseFlag()
    {
        $result = Dj_App_String_Util::formatStringId('HelloWorld', Dj_App_String_Util::KEEP_CASE);
        $this->assertEquals('HelloWorld', $result);
    }

    /**
     * Pins that an id or a slug holds only letters, digits and its separators: a bracket is
     * replaced like any other character, so a form field's name[] or a title with [ in it
     * can't put one into an HTML id, a cache key or a URL.
     */
    public function testFormatStringIdReplacesBrackets()
    {
        $bracket_id = Dj_App_String_Util::formatStringId('A[b]c');

        $this->assertEquals('a_b_c', $bracket_id);

        $kept_case_id = Dj_App_String_Util::formatStringId('A[b]c', Dj_App_String_Util::KEEP_CASE);

        $this->assertEquals('A_b_c', $kept_case_id);

        $field_id = Dj_App_String_Util::formatStringId('tags[]');

        $this->assertEquals('tags', $field_id);

        $dotted_id = Dj_App_String_Util::formatStringId('v1.2[x]', Dj_App_String_Util::ALLOW_DOT);

        $this->assertEquals('v1.2_x', $dotted_id);

        $bracket_slug = Dj_App_String_Util::formatSlug('A[b]c');

        $this->assertEquals('a-b-c', $bracket_slug);

        $mixed_id = Dj_App_String_Util::formatStringId('a[b]c{d}e(f)g/h\\i^j');

        $this->assertMatchesRegularExpression('/^[a-z\d_]+$/', $mixed_id, 'letters, digits and _ only');
    }

    /**
     * Pins one answer per id, with or without flags: a separator at either end is trimmed and a
     * doubled one collapsed. Without it, `-abc-` and `-abc- ` became two different keys, while the
     * same id passed with any flag came back as `abc`.
     */
    public function testFormatStringIdTrimsAndCollapsesSeparatorsWithOrWithoutFlags()
    {
        $edge_ids = [
            '-abc-' => 'abc',
            '_abc_' => 'abc',
            '_x' => 'x',
            'x_' => 'x',
            'foo--bar' => 'foo-bar',
            'a__b' => 'a_b',
        ];

        foreach ($edge_ids as $input => $expected) {
            $plain_id = Dj_App_String_Util::formatStringId($input);

            $this->assertEquals($expected, $plain_id, "no flags: $input");

            $spaced_input = $input . ' ';
            $spaced_id = Dj_App_String_Util::formatStringId($spaced_input);

            $this->assertEquals($plain_id, $spaced_id, "a trailing space changes nothing: $input");

            $upper_id = Dj_App_String_Util::formatStringId($input, Dj_App_String_Util::UPPERCASE);
            $upper_expected = strtoupper($expected);

            $this->assertEquals($upper_expected, $upper_id, "UPPERCASE: $input");
        }

        $clean_ids = [ 'djebel-seo', 'a-_b', 'v2', ];

        foreach ($clean_ids as $clean_id) {
            $formatted_id = Dj_App_String_Util::formatStringId($clean_id);

            $this->assertEquals($clean_id, $formatted_id, "already clean: $clean_id");
        }

        $kept_ends_flags = Dj_App_String_Util::KEEP_LEADING_DASH | Dj_App_String_Util::KEEP_TRAILING_DASH;
        $kept_ends_id = Dj_App_String_Util::formatStringId('-abc-', $kept_ends_flags);

        $this->assertEquals('-abc-', $kept_ends_id);

        $kept_case_id = Dj_App_String_Util::formatStringId('Djebel-Seo', Dj_App_String_Util::KEEP_CASE);

        $this->assertEquals('Djebel-Seo', $kept_case_id);

        $edge_slug = Dj_App_String_Util::formatSlug('-page--one-');

        $this->assertEquals('page-one', $edge_slug);

        $clean_slug = Dj_App_String_Util::formatSlug('dj-app-page-faq');

        $this->assertEquals('dj-app-page-faq', $clean_slug);

        // Cut to 63 chars, the id ends on its dash, which is trimmed
        $long_input = str_repeat('a', 62) . '-b';
        $short_id = Dj_App_String_Util::formatStringId($long_input, Dj_App_String_Util::SHORTEN_TO_MAX_SUBDOMAIN_LENGTH);
        $short_expected = str_repeat('a', 62);

        $this->assertEquals($short_expected, $short_id);

        $dotted_id = Dj_App_String_Util::formatStringId('a._b', Dj_App_String_Util::ALLOW_DOT);

        $this->assertEquals('a.b', $dotted_id);
    }

    /**
     * Pins what the docblock promises for three flags: KEEP_DASH and LOWERCASE name the default and
     * change nothing, so a caller passing them gets the same id, and FORMAT_ALLOW_DOT keeps a dot
     * as ALLOW_DOT does. Also pins that a number or a bool is formatted as its text.
     */
    public function testFormatStringIdKeepDashLowercaseAndFormatAllowDot()
    {
        $inputs = [ 'Djebel-Seo', 'My Asset ID', '-abc-', 'foo--bar', 'v1.2', ];

        foreach ($inputs as $input) {
            $plain_id = Dj_App_String_Util::formatStringId($input);
            $keep_dash_id = Dj_App_String_Util::formatStringId($input, Dj_App_String_Util::KEEP_DASH);

            $this->assertEquals($plain_id, $keep_dash_id, "KEEP_DASH changes nothing: $input");

            $lowercase_id = Dj_App_String_Util::formatStringId($input, Dj_App_String_Util::LOWERCASE);

            $this->assertEquals($plain_id, $lowercase_id, "LOWERCASE changes nothing: $input");

            $allow_dot_id = Dj_App_String_Util::formatStringId($input, Dj_App_String_Util::ALLOW_DOT);
            $format_allow_dot_id = Dj_App_String_Util::formatStringId($input, Dj_App_String_Util::FORMAT_ALLOW_DOT);

            $this->assertEquals($allow_dot_id, $format_allow_dot_id, "FORMAT_ALLOW_DOT is ALLOW_DOT: $input");
        }

        $version_id = Dj_App_String_Util::formatStringId('v1.2', Dj_App_String_Util::FORMAT_ALLOW_DOT);

        $this->assertEquals('v1.2', $version_id);

        $int_id = Dj_App_String_Util::formatStringId(42);

        $this->assertSame('42', $int_id);

        $float_id = Dj_App_String_Util::formatStringId(4.5);

        $this->assertSame('4_5', $float_id);

        $float_dot_id = Dj_App_String_Util::formatStringId(4.5, Dj_App_String_Util::ALLOW_DOT);

        $this->assertSame('4.5', $float_dot_id);

        $bool_id = Dj_App_String_Util::formatStringId(true);

        $this->assertSame('1', $bool_id);
    }

    /**
     * Pins what every id coming out holds, for every string of up to five chars from `a . _ -` and a
     * space (all of them, so every short run of separators is tried) plus real-world shapes, under
     * every flag combination callers use: only the chars its flags allow, in the case they ask for,
     * no separator doubled or at an end unless a KEEP_*_DASH flag keeps that end, no dot beside the
     * replacement char, within the length limit, and unchanged by a second call. The last is what
     * the clean-id shortcut relies on: whatever the cleaning produces must pass it unchanged.
     */
    public function testFormatStringIdOutputIsCleanAndStable()
    {
        $flag_sets = [
            0,
            Dj_App_String_Util::KEEP_DASH,
            Dj_App_String_Util::ALLOW_DOT,
            Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES,
            Dj_App_String_Util::KEEP_CASE,
            Dj_App_String_Util::UPPERCASE,
            Dj_App_String_Util::KEEP_LEADING_DASH,
            Dj_App_String_Util::KEEP_TRAILING_DASH,
            Dj_App_String_Util::KEEP_LEADING_DASH | Dj_App_String_Util::KEEP_TRAILING_DASH,
            Dj_App_String_Util::ALLOW_DOT | Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES,
            Dj_App_String_Util::ALLOW_DOT | Dj_App_String_Util::KEEP_CASE,
            Dj_App_String_Util::ALLOW_DOT | Dj_App_String_Util::KEEP_LEADING_DASH | Dj_App_String_Util::KEEP_TRAILING_DASH,
            Dj_App_String_Util::SHORTEN_TO_MAX_SUBDOMAIN_LENGTH,
            Dj_App_String_Util::SHORTEN_TO_MAX_SUBDOMAIN_LENGTH | Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES,
        ];

        $inputs = [
            'djebel-seo', 'DjebelSeo', 'Djebel-Seo', 'v2', 'My Asset ID', 'products/Shoe',
            'app.core.page.not_found', 'a._.b', 'a.-.b', 'A[b]c', 'items[]', "tab\tname", "line\nbreak",
            "nul\0byte", 'ünïcode', str_repeat('ab-', 100), str_repeat('-', 70) . 'x',
            str_repeat('a', 62) . '-b',
        ];

        $alphabet = [ 'a', '.', '_', '-', ' ', ];
        $level_inputs = [ '', ];

        for ($str_len = 1; $str_len <= 5; $str_len++) {
            $next_inputs = [];

            foreach ($level_inputs as $prefix) {
                foreach ($alphabet as $char) {
                    $next_inputs[] = $prefix . $char;
                }
            }

            $level_inputs = $next_inputs;
            $inputs = array_merge($inputs, $next_inputs);
        }

        $problems = [];

        foreach ($flag_sets as $flags) {
            $sep_chars = '-';

            if (($flags & Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES) == 0) {
                $sep_chars .= '_';
            }

            if ($flags & Dj_App_String_Util::ALLOW_DOT) {
                $sep_chars .= '.';
            }

            if ($flags & Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES) {
                $replace_char = '-';
            } else {
                $replace_char = '_';
            }

            if ($flags & Dj_App_String_Util::SHORTEN_TO_MAX_SUBDOMAIN_LENGTH) {
                $max_len = 63;
            } else {
                $max_len = 255;
            }

            $sep_chars_esc = preg_quote($sep_chars, '/');
            $charset_regex = '/^[a-z\d' . $sep_chars_esc . ']*$/i';
            $sep_count = strlen($sep_chars);

            foreach ($inputs as $input) {
                $id = Dj_App_String_Util::formatStringId($input, $flags);
                $id_len = strlen($id);
                $id_problems = [];

                if (!preg_match($charset_regex, $id)) {
                    $id_problems[] = 'a char its flags do not allow';
                }

                if ($flags & Dj_App_String_Util::UPPERCASE) {
                    $cased_id = strtoupper($id);
                } else {
                    $cased_id = strtolower($id);
                }

                if ((($flags & Dj_App_String_Util::KEEP_CASE) == 0) && ($cased_id !== $id)) {
                    $id_problems[] = 'the wrong case';
                }

                if ($id_len > $max_len) {
                    $id_problems[] = 'over the length limit';
                }

                if (($id_len > 0) && (($flags & Dj_App_String_Util::KEEP_LEADING_DASH) == 0) && (strpos('-_.', $id[0]) !== false)) {
                    $id_problems[] = 'a separator at the start';
                }

                if (($id_len > 0) && (($flags & Dj_App_String_Util::KEEP_TRAILING_DASH) == 0) && (strpos('-_.', $id[$id_len - 1]) !== false)) {
                    $id_problems[] = 'a separator at the end';
                }

                for ($i = 0; $i < $sep_count; $i++) {
                    $doubled_sep = $sep_chars[$i] . $sep_chars[$i];

                    if (strpos($id, $doubled_sep) !== false) {
                        $id_problems[] = "a doubled $sep_chars[$i]";
                    }
                }

                $dot_then_replace_char = '.' . $replace_char;
                $replace_char_then_dot = $replace_char . '.';

                if (($flags & Dj_App_String_Util::ALLOW_DOT) && ((strpos($id, $dot_then_replace_char) !== false) || (strpos($id, $replace_char_then_dot) !== false))) {
                    $id_problems[] = 'a dot beside the replacement char';
                }

                $again_id = Dj_App_String_Util::formatStringId($id, $flags);

                if ($again_id !== $id) {
                    $id_problems[] = "a second call changes it to '$again_id'";
                }

                foreach ($id_problems as $id_problem) {
                    $input_json = json_encode($input);
                    $problems[] = "$input_json with flags $flags gave '$id': $id_problem";
                }
            }
        }

        $first_problems = array_slice($problems, 0, 20);
        $first_problems_str = implode("\n", $first_problems);

        $this->assertEmpty($problems, $first_problems_str);
    }

    /**
     * Pins the inputs at the edges of what callers pass: a zero in any form comes back as the text
     * '0', every other empty value as '', a list as its serialized text cleaned like any id, bytes
     * outside the id's chars (a multi-byte letter, a tab, a NUL) as the separator, the dot fix-ups
     * leaving one dot where they meet, and each flag's own job on an id the shortcut would pass.
     */
    public function testFormatStringIdEdgeInputs()
    {
        $int_zero_id = Dj_App_String_Util::formatStringId(0);

        $this->assertSame('0', $int_zero_id);

        $float_zero_id = Dj_App_String_Util::formatStringId(0.0);

        $this->assertSame('0', $float_zero_id);

        $text_zero_id = Dj_App_String_Util::formatStringId('0');

        $this->assertSame('0', $text_zero_id);

        $false_id = Dj_App_String_Util::formatStringId(false);

        $this->assertSame('', $false_id);

        $list_input = [ 'a', 'b', ];
        $list_id = Dj_App_String_Util::formatStringId($list_input);

        $this->assertSame('a_2_i_0_s_1_a_i_1_s_1_b', $list_id);

        $multi_byte_id = Dj_App_String_Util::formatStringId('ünïcode');

        $this->assertSame('n_code', $multi_byte_id);

        $tab_id = Dj_App_String_Util::formatStringId("tab\tname");

        $this->assertSame('tab_name', $tab_id);

        $nul_id = Dj_App_String_Util::formatStringId("nul\0byte");

        $this->assertSame('nul_byte', $nul_id);

        $dots_id = Dj_App_String_Util::formatStringId('a._.b', Dj_App_String_Util::ALLOW_DOT);

        $this->assertSame('a.b', $dots_id, 'two dots the fix-ups bring together become one');

        $slug_dots_flags = Dj_App_String_Util::ALLOW_DOT | Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES;
        $slug_dots_id = Dj_App_String_Util::formatStringId('a.-.b', $slug_dots_flags);

        $this->assertSame('a.b', $slug_dots_id);

        $underscores_dot_id = Dj_App_String_Util::formatStringId('a__.b', Dj_App_String_Util::ALLOW_DOT);

        $this->assertSame('a.b', $underscores_dot_id);

        $slug_case_id = Dj_App_String_Util::formatStringId('Dj-App', Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES);

        $this->assertSame('dj-app', $slug_case_id);

        $slug_underscore_id = Dj_App_String_Util::formatStringId('a_b', Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES);

        $this->assertSame('a-b', $slug_underscore_id);

        $kept_start_id = Dj_App_String_Util::formatStringId('-abc-', Dj_App_String_Util::KEEP_LEADING_DASH);

        $this->assertSame('-abc', $kept_start_id);

        $kept_end_id = Dj_App_String_Util::formatStringId('-abc-', Dj_App_String_Util::KEEP_TRAILING_DASH);

        $this->assertSame('abc-', $kept_end_id);

        $long_input = str_repeat('a', 256);
        $long_id = Dj_App_String_Util::formatStringId($long_input);
        $long_id_len = strlen($long_id);

        $this->assertSame(255, $long_id_len);

        $limit_input = str_repeat('a', 255);
        $limit_id = Dj_App_String_Util::formatStringId($limit_input);

        $this->assertSame($limit_input, $limit_id, 'an id at the limit is not cut');

        $subdomain_input = str_repeat('a', 64);
        $subdomain_id = Dj_App_String_Util::formatStringId($subdomain_input, Dj_App_String_Util::SHORTEN_TO_MAX_SUBDOMAIN_LENGTH);
        $subdomain_id_len = strlen($subdomain_id);

        $this->assertSame(63, $subdomain_id_len);
    }

    public function testJsonEncodeArray()
    {
        $data = ['name' => 'test', 'value' => 123];
        $result = Dj_App_String_Util::jsonEncode($data);

        $this->assertNotEmpty($result);
        $this->assertStringContainsString('name', $result);
        $this->assertStringContainsString('test', $result);
    }

    public function testJsonEncodeObject()
    {
        $obj = new stdClass();
        $obj->name = 'test';
        $obj->value = 456;

        $result = Dj_App_String_Util::jsonEncode($obj);

        $this->assertNotEmpty($result);
        $this->assertStringContainsString('name', $result);
        $this->assertStringContainsString('test', $result);
    }

    public function testJsonEncodeDefaultIsPrettyAndReadable()
    {
        // Default APP_DEFAULT_JSON_ENCODE_FLAGS: indented, literal Cyrillic
        // (no \u escaping) and unescaped slashes.
        $data = ['name' => 'Разбрах', 'url' => 'a/b'];
        $result = Dj_App_String_Util::jsonEncode($data);

        $this->assertStringContainsString("\n", $result);
        $this->assertStringContainsString('Разбрах', $result);
        $this->assertStringContainsString('a/b', $result);
        $this->assertStringNotContainsString('\u04', $result);
    }

    public function testJsonEncodeCompactWithZeroFlags()
    {
        // flags=0 — compact wire body: no newline.
        $data = ['name' => 'test', 'value' => 1];
        $result = Dj_App_String_Util::jsonEncode($data, 0);

        $this->assertStringNotContainsString("\n", $result);
        $this->assertEquals('{"name":"test","value":1}', $result);
    }

    public function testJsonEncodeDefaultRoundTripsThroughDecode()
    {
        // The default flag change must stay decode-identical — the storage
        // safety guarantee that let it become the default.
        $data = ['name' => 'Разбрах', 'url' => 'http://x/y'];
        $encoded = Dj_App_String_Util::jsonEncode($data);
        $decoded = Dj_App_String_Util::jsonDecode($encoded);

        $this->assertEquals($data, $decoded);
    }

    public function testJsonEncodeDefaultIsScriptInlineSafe()
    {
        // Injection-proof by construction: a value carrying </script> is
        // hex-escaped (<…), so the default output can be inlined into a
        // <script> block without a breakout — and still round-trips.
        $data = ['evil' => "</script><script>alert(1)</script>"];
        $encoded = Dj_App_String_Util::jsonEncode($data);

        // No literal '<' anywhere → no tag (or </script>) can form. The
        // round-trip proves the '<' was hex-escaped, not dropped.
        $this->assertStringNotContainsString('<', $encoded);
        $this->assertEquals($data, Dj_App_String_Util::jsonDecode($encoded));
    }

    public function testJsonDecodeValidArray()
    {
        $json = '["item1","item2","item3"]';
        $result = Dj_App_String_Util::jsonDecode($json);

        $this->assertIsArray($result);
        $this->assertCount(3, $result);
        $this->assertEquals('item1', $result[0]);
    }

    public function testJsonDecodeValidObject()
    {
        $json = '{"name":"test","value":123}';
        $result = Dj_App_String_Util::jsonDecode($json);

        $this->assertIsArray($result);
        $this->assertEquals('test', $result['name']);
        $this->assertEquals(123, $result['value']);
    }

    public function testJsonDecodeNonJson()
    {
        $result = Dj_App_String_Util::jsonDecode('not json');
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testJsonDecodeEmpty()
    {
        $result = Dj_App_String_Util::jsonDecode('');
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testCutWithDefaults()
    {
        $string = str_repeat('abcdefghij', 100);
        $result = Dj_App_String_Util::cut($string);

        $this->assertEquals(512, strlen($result));
        $this->assertEquals(substr($string, 0, 512), $result);
    }

    public function testCutWithCustomLength()
    {
        $string = 'hello world test';
        $result = Dj_App_String_Util::cut($string, 5);

        $this->assertEquals('hello', $result);
    }

    public function testCutWithStartIndex()
    {
        $string = 'hello world test';
        $result = Dj_App_String_Util::cut($string, 5, 6);

        $this->assertEquals('world', $result);
    }

    public function testCutWithStartIndexAndLength()
    {
        $string = '0123456789ABCDEFGHIJ';
        $result = Dj_App_String_Util::cut($string, 10, 5);

        $this->assertEquals('56789ABCDE', $result);
    }

    public function testCutWithEmptyString()
    {
        $result = Dj_App_String_Util::cut('');
        $this->assertEmpty($result);
    }

    public function testCutWithNull()
    {
        $result = Dj_App_String_Util::cut(null);
        $this->assertEmpty($result);
    }

    public function testCutExceedsLength()
    {
        $string = 'short';
        $result = Dj_App_String_Util::cut($string, 100);

        $this->assertEquals('short', $result);
    }

    public function testCutFromBeginning()
    {
        $string = 'abcdefghijklmnop';
        $result = Dj_App_String_Util::cut($string, 5, 0);

        $this->assertEquals('abcde', $result);
    }

    public function testCutFromMiddle()
    {
        $string = 'The quick brown fox';
        $result = Dj_App_String_Util::cut($string, 5, 4);

        $this->assertEquals('quick', $result);
    }

    public function testCutSingleCharacter()
    {
        $string = 'hello';
        $result = Dj_App_String_Util::cut($string, 1, 0);

        $this->assertEquals('h', $result);
    }

    public function testCutLargeString()
    {
        $large_string = str_repeat('test', 1000);
        $result = Dj_App_String_Util::cut($large_string, 512);

        $this->assertEquals(512, strlen($result));
    }

    public function testCutWithZeroLength()
    {
        $string = 'hello world';
        $result = Dj_App_String_Util::cut($string, 0);

        $this->assertEmpty($result);
    }

    public function testCutWithNegativeLength()
    {
        $string = 'hello world';
        $result = Dj_App_String_Util::cut($string, -5);

        $this->assertEquals('hello ', $result);
    }

    public function testCutEntireString()
    {
        $string = 'complete';
        $result = Dj_App_String_Util::cut($string, 1000);

        $this->assertEquals('complete', $result);
    }

    public function testCutWithWhitespace()
    {
        $string = '   hello   ';
        $result = Dj_App_String_Util::cut($string, 5, 3);

        $this->assertEquals('hello', $result);
    }

    public function testCutWithSpecialChars()
    {
        $string = '!@#$%^&*()';
        $result = Dj_App_String_Util::cut($string, 3, 2);

        $this->assertEquals('#$%', $result);
    }

    public function testTruncateShorterThanMaxIsUntouched()
    {
        $string = 'hello';
        $result = Dj_App_String_Util::truncate($string, 100);

        $this->assertEquals('hello', $result);
    }

    public function testTruncateCutsAtMaxLength()
    {
        $string = 'hello world';
        $result = Dj_App_String_Util::truncate($string, 5);

        $this->assertEquals('hello', $result);
    }

    public function testTruncateEmptyString()
    {
        $result = Dj_App_String_Util::truncate('');

        $this->assertEmpty($result);
    }

    public function testTruncateAppendsSuffixOnlyWhenCut()
    {
        $result = Dj_App_String_Util::truncate('hello world', 5, '...');
        $this->assertEquals('hello...', $result);

        // Short enough to keep -> the suffix must NOT be appended.
        $result = Dj_App_String_Util::truncate('hi', 5, '...');
        $this->assertEquals('hi', $result);
    }

    /**
     * Cyrillic is 2 bytes per character in UTF-8. A byte-level substr($str, 0, 5)
     * would land mid-character and emit invalid UTF-8; truncate() counts characters.
     */
    public function testTruncateDoesNotSplitCyrillic()
    {
        $string = 'Светослав';
        $result = Dj_App_String_Util::truncate($string, 5);

        $this->assertEquals('Свето', $result);
        $this->assertEquals(5, mb_strlen($result, 'UTF-8'));
        $this->assertNotFalse(mb_check_encoding($result, 'UTF-8'));
    }

    public function testTruncateCountsCharactersNotBytes()
    {
        // 9 characters, 18 bytes — a max of 9 must keep the whole string.
        $string = 'Светослав';
        $result = Dj_App_String_Util::truncate($string, 9);

        $this->assertEquals($string, $result);
        $this->assertEquals(18, strlen($string));
    }

    public function testTruncateDoesNotSplitEmoji()
    {
        $string = 'ab🐘cd';
        $result = Dj_App_String_Util::truncate($string, 3);

        $this->assertEquals('ab🐘', $result);
        $this->assertNotFalse(mb_check_encoding($result, 'UTF-8'));
    }

    public function testNormalizeNewLinesWithWindowsLineEndings()
    {
        $text = "Line 1\r\nLine 2\r\nLine 3";
        $result = Dj_App_String_Util::normalizeNewLines($text);

        $this->assertEquals("Line 1\nLine 2\nLine 3", $result);
        $this->assertStringNotContainsString("\r", $result);
    }

    public function testNormalizeNewLinesWithOldMacLineEndings()
    {
        $text = "Line 1\rLine 2\rLine 3";
        $result = Dj_App_String_Util::normalizeNewLines($text);

        $this->assertEquals("Line 1\nLine 2\nLine 3", $result);
        $this->assertStringNotContainsString("\r", $result);
    }

    public function testNormalizeNewLinesWithUnixLineEndings()
    {
        $text = "Line 1\nLine 2\nLine 3";
        $result = Dj_App_String_Util::normalizeNewLines($text);

        $this->assertEquals("Line 1\nLine 2\nLine 3", $result);
    }

    public function testNormalizeNewLinesWithMixedLineEndings()
    {
        $text = "Line 1\r\nLine 2\rLine 3\nLine 4";
        $result = Dj_App_String_Util::normalizeNewLines($text);

        $this->assertEquals("Line 1\nLine 2\nLine 3\nLine 4", $result);
        $this->assertStringNotContainsString("\r", $result);
    }

    public function testNormalizeNewLinesWithNullBytes()
    {
        $text = "Text\0with\0nulls\r\nand\r\nlines";
        $result = Dj_App_String_Util::normalizeNewLines($text);

        $this->assertEquals("Textwithnulls\nand\nlines", $result);
        $this->assertStringNotContainsString("\0", $result);
        $this->assertStringNotContainsString("\r", $result);
    }

    public function testNormalizeNewLinesWithEmptyString()
    {
        $result = Dj_App_String_Util::normalizeNewLines('');
        $this->assertEmpty($result);
    }

    public function testNormalizeNewLinesWithNull()
    {
        $result = Dj_App_String_Util::normalizeNewLines(null);
        $this->assertEmpty($result);
    }

    public function testNormalizeNewLinesWithNoNewLines()
    {
        $text = "Just a simple text with no line endings";
        $result = Dj_App_String_Util::normalizeNewLines($text);

        $this->assertEquals($text, $result);
    }

    public function testNormalizeNewLinesWithMultipleConsecutiveNewLines()
    {
        $text = "Line 1\r\n\r\nLine 2\n\n\nLine 3";
        $result = Dj_App_String_Util::normalizeNewLines($text);

        $this->assertEquals("Line 1\n\nLine 2\n\n\nLine 3", $result);
    }

    public function testNormalizeNewLinesWithOnlyNewLines()
    {
        $text = "\r\n\r\n\r\n";
        $result = Dj_App_String_Util::normalizeNewLines($text);

        $this->assertEquals("\n\n\n", $result);
    }

    public function testNormalizeNewLinesWithTrailingAndLeadingNewLines()
    {
        $text = "\r\nStart\r\nMiddle\r\nEnd\r\n";
        $result = Dj_App_String_Util::normalizeNewLines($text);

        $this->assertEquals("\nStart\nMiddle\nEnd\n", $result);
    }

    public function testNormalizeNewLinesWithSpecialCharacters()
    {
        $text = "Special!@#$%\r\nChars&*()\rEverywhere\nTest";
        $result = Dj_App_String_Util::normalizeNewLines($text);

        $this->assertEquals("Special!@#$%\nChars&*()\nEverywhere\nTest", $result);
    }

    public function testNormalizeNewLinesRealWorldExample()
    {
        $text = "---\r\ntitle: Test\r\nauthor: John\r\n---\r\n# Heading\r\n\r\nContent here.";
        $result = Dj_App_String_Util::normalizeNewLines($text);

        $expected = "---\ntitle: Test\nauthor: John\n---\n# Heading\n\nContent here.";
        $this->assertEquals($expected, $result);
    }

    public function testSinglefyWithSingleCharString()
    {
        $result = Dj_App_String_Util::singlefy('app///core', '/');
        $this->assertEquals('app/core', $result);
    }

    public function testSinglefyWithSingleCharUnderscore()
    {
        $result = Dj_App_String_Util::singlefy('my___hook', '_');
        $this->assertEquals('my_hook', $result);
    }

    public function testSinglefyWithArrayOfChars()
    {
        $result = Dj_App_String_Util::singlefy('app///core___hook', ['/', '_']);
        $this->assertEquals('app/core_hook', $result);
    }

    public function testSinglefyWithNoDuplicates()
    {
        $result = Dj_App_String_Util::singlefy('test', '/');
        $this->assertEquals('test', $result);
    }

    public function testSinglefyWithEmptyString()
    {
        $result = Dj_App_String_Util::singlefy('', '/');
        $this->assertEquals('', $result);
    }

    public function testSinglefyWithEmptyChars()
    {
        $result = Dj_App_String_Util::singlefy('test//string', '');
        $this->assertEquals('test//string', $result);
    }

    public function testSinglefyWithMultipleConsecutiveDuplicates()
    {
        $result = Dj_App_String_Util::singlefy('test////value', '/');
        $this->assertEquals('test/value', $result);
    }

    public function testSinglefyWithMixedDuplicates()
    {
        $result = Dj_App_String_Util::singlefy('a//b___c--d', ['/', '_', '-']);
        $this->assertEquals('a/b_c-d', $result);
    }

    public function testSinglefyWithOnlyDuplicates()
    {
        $result = Dj_App_String_Util::singlefy('//////', '/');
        $this->assertEquals('/', $result);
    }

    public function testSinglefyWithDuplicatesAtStart()
    {
        $result = Dj_App_String_Util::singlefy('___test', '_');
        $this->assertEquals('_test', $result);
    }

    public function testSinglefyWithDuplicatesAtEnd()
    {
        $result = Dj_App_String_Util::singlefy('test___', '_');
        $this->assertEquals('test_', $result);
    }

    public function testSinglefyWithDash()
    {
        $result = Dj_App_String_Util::singlefy('test---value', '-');
        $this->assertEquals('test-value', $result);
    }

    public function testSinglefyWithDot()
    {
        $result = Dj_App_String_Util::singlefy('test...value', '.');
        $this->assertEquals('test.value', $result);
    }

    public function testSinglefyRealWorldHookExample()
    {
        $hook_name = 'app///plugin___test//hook';
        $result = Dj_App_String_Util::singlefy($hook_name, ['/', '_']);
        $this->assertEquals('app/plugin_test/hook', $result);
    }

    public function testSinglefyPreservesNonDuplicates()
    {
        $result = Dj_App_String_Util::singlefy('a/b_c/d_e', ['/', '_']);
        $this->assertEquals('a/b_c/d_e', $result);
    }

    public function testSinglefyWithScalarMultiCharString()
    {
        // Multi-char string gets str_split into individual chars
        $result = Dj_App_String_Util::singlefy('app///core___hook', '/_');
        $this->assertEquals('app/core_hook', $result);
    }

    public function testSinglefyScalarVsArraySameResult()
    {
        $input = 'test///value___name---end';

        // String arg
        $result_str = Dj_App_String_Util::singlefy($input, '/_-');

        // Array arg
        $result_arr = Dj_App_String_Util::singlefy($input, [ '/', '_', '-', ]);

        $this->assertEquals($result_arr, $result_str);
        $this->assertEquals('test/value_name-end', $result_str);
    }

    public function testSinglefyScalarTwoChars()
    {
        // Underscore + dash as string
        $result = Dj_App_String_Util::singlefy('my___cool---plugin', '_-');
        $this->assertEquals('my_cool-plugin', $result);
    }

    public function testSinglefyScalarPageSlugPattern()
    {
        // Real-world: page slug cleanup with underscore + dash
        $result = Dj_App_String_Util::singlefy('my___page---slug', '_-');
        $this->assertEquals('my_page-slug', $result);
    }

    public function testSinglefyScalarHookPattern()
    {
        // Real-world: hook name cleanup with slash + underscore
        $result = Dj_App_String_Util::singlefy('app///core___hook//test', '/_');
        $this->assertEquals('app/core_hook/test', $result);
    }

    // --- formatPageSlug Tests ---

    public function testFormatPageSlugBasic()
    {
        $result = Dj_App_String_Util::formatPageSlug('about');
        $this->assertEquals('about', $result);
    }

    public function testFormatPageSlugWithDashes()
    {
        $result = Dj_App_String_Util::formatPageSlug('my-page');
        $this->assertEquals('my-page', $result);
    }

    public function testFormatPageSlugWithUnderscores()
    {
        $result = Dj_App_String_Util::formatPageSlug('my_page');
        $this->assertEquals('my_page', $result);
    }

    public function testFormatPageSlugEmpty()
    {
        $this->assertEmpty(Dj_App_String_Util::formatPageSlug(''));
        $this->assertEmpty(Dj_App_String_Util::formatPageSlug('/'));
    }

    public function testFormatPageSlugSpecialChars()
    {
        $result = Dj_App_String_Util::formatPageSlug('my page!@#test');
        $this->assertEquals('my_page_test', $result);
    }

    public function testFormatPageSlugConsecutiveSeparators()
    {
        $result = Dj_App_String_Util::formatPageSlug('my___page---test');
        $this->assertEquals('my_page-test', $result);
    }

    public function testFormatPageSlugLeadingTrailingSeparators()
    {
        $result = Dj_App_String_Util::formatPageSlug('__my_page__');
        $this->assertEquals('my_page', $result);
    }

    public function testFormatPageSlugAlphaNumericFastPath()
    {
        // Already clean - isAlphaNumericExt fast-path
        $result = Dj_App_String_Util::formatPageSlug('contact-us');
        $this->assertEquals('contact-us', $result);
    }

    public function testFormatPageSlugMaxLength()
    {
        $long_page = str_repeat('a', 200);
        $result = Dj_App_String_Util::formatPageSlug($long_page);
        $this->assertEquals(100, strlen($result));
    }

    public function testFormatPageSlugWithNumbers()
    {
        $result = Dj_App_String_Util::formatPageSlug('page123');
        $this->assertEquals('page123', $result);
    }

    public function testFormatPageSlugWithDots()
    {
        $result = Dj_App_String_Util::formatPageSlug('my.page.test');
        $this->assertEquals('my_page_test', $result);
    }

    public function testFormatPageSlugWithSpaces()
    {
        $result = Dj_App_String_Util::formatPageSlug('my page test');
        $this->assertEquals('my_page_test', $result);
    }

    public function testFormatPageSlugMixedCase()
    {
        // preserves case
        $result = Dj_App_String_Util::formatPageSlug('MyPage');
        $this->assertEquals('MyPage', $result);
    }

    public function testFormatPageSlugWeirdInputs()
    {
        // slashes get converted to _ then trimmed/singified
        $this->assertEquals('page1_subpage1', Dj_App_String_Util::formatPageSlug('/page1/subpage1/'));
        $this->assertEquals('page1', Dj_App_String_Util::formatPageSlug('/page1/'));
        $this->assertEquals('page1_subpage1_deep', Dj_App_String_Util::formatPageSlug('/page1/subpage1/deep'));
        $this->assertEquals('page1', Dj_App_String_Util::formatPageSlug('///page1///'));

        // multiple slashes only
        $this->assertEmpty(Dj_App_String_Util::formatPageSlug('///'));

        // dots and mixed separators
        $this->assertEquals('page_v2_test', Dj_App_String_Util::formatPageSlug('page.v2.test'));
        $this->assertEquals('my_page_here', Dj_App_String_Util::formatPageSlug('my...page...here'));

        // spaces and tabs
        $this->assertEquals('hello_world', Dj_App_String_Util::formatPageSlug('  hello   world  '));
        $this->assertEquals('tab_separated', Dj_App_String_Util::formatPageSlug("\ttab\tseparated\t"));

        // special chars galore
        $this->assertEquals('page', Dj_App_String_Util::formatPageSlug('!!!page!!!'));
        $this->assertEquals('a_b_c', Dj_App_String_Util::formatPageSlug('@a#b$c%'));
        $this->assertEquals('test_page_1', Dj_App_String_Util::formatPageSlug('test&page=1'));

        $slug = Dj_App_String_Util::formatPageSlug('café');
        $this->assertSame('café', $slug);

        $slug = Dj_App_String_Util::formatPageSlug('über-uns');
        $this->assertSame('über-uns', $slug);

        // only special chars → empty after trim
        $this->assertEmpty(Dj_App_String_Util::formatPageSlug('!!!@@@###'));
        $this->assertEmpty(Dj_App_String_Util::formatPageSlug('...'));
        $this->assertEmpty(Dj_App_String_Util::formatPageSlug('   '));

        // dashes and underscores mixed
        $this->assertEquals('my-page_test', Dj_App_String_Util::formatPageSlug('--my-page__test--'));
        $this->assertEquals('a-b_c', Dj_App_String_Util::formatPageSlug('---a---b___c---'));

        // query string style
        $this->assertEquals('page_id_5_sort_name', Dj_App_String_Util::formatPageSlug('page?id=5&sort=name'));

        // null byte and control chars
        $this->assertEquals('page_test', Dj_App_String_Util::formatPageSlug("page\0test"));

        // single char
        $this->assertEquals('a', Dj_App_String_Util::formatPageSlug('a'));
        $this->assertEmpty(Dj_App_String_Util::formatPageSlug('.'));
        $this->assertEmpty(Dj_App_String_Util::formatPageSlug('_'));
        $this->assertEmpty(Dj_App_String_Util::formatPageSlug('-'));
    }

    /**
     * Losing a whole segment would move the next part of the address into its place.
     */
    public function testFormatPageSlugUnicode() {
        $segments = [ 'ТЕСТ', 'СВ9031ТХ', 'CВ9031TX', 'WÜ1234', "cafe\u{0301}", 'страница٣', ];

        foreach ($segments as $segment) {
            $slug = Dj_App_String_Util::formatPageSlug($segment);
            $this->assertSame($segment, $slug);
        }

        $slug = Dj_App_String_Util::formatPageSlug('за нас!');
        $this->assertSame('за_нас', $slug);

        $slug = Dj_App_String_Util::formatPageSlug("ab\x80cd");
        $this->assertSame('ab_cd', $slug);

        // ctype_alnum() on a Mac takes a lone \xFF for a letter
        $slug = Dj_App_String_Util::formatPageSlug("A\xFFB");
        $this->assertSame('A_B', $slug);

        $slug = Dj_App_String_Util::formatPageSlug("\xFF\xFE");
        $this->assertEmpty($slug);
    }

    /**
     * A two-byte letter starting at byte 100 must stay out of the slug altogether.
     */
    public function testFormatPageSlugUnicodeByteLimit() {
        $letters = str_repeat('Я', 50);
        $slug = Dj_App_String_Util::formatPageSlug($letters . 'Б');
        $this->assertSame($letters, $slug);

        $letters = str_repeat('Я', 49);
        $slug = Dj_App_String_Util::formatPageSlug('A' . $letters . 'Б');
        $this->assertSame('A' . $letters, $slug);
    }

    public function testFormatPageSlugDeepDirPaths()
    {
        // deep directory-style paths → flattened to one string
        $this->assertEquals('en_blog_my-post_comments', Dj_App_String_Util::formatPageSlug('/en/blog/my-post/comments'));
        $this->assertEquals('a_b_c_d_e_f', Dj_App_String_Util::formatPageSlug('/a/b/c/d/e/f'));
        $this->assertEquals('users_123_profile_settings', Dj_App_String_Util::formatPageSlug('/users/123/profile/settings'));
        $this->assertEquals('app_v2_api_endpoint', Dj_App_String_Util::formatPageSlug('/app/v2/api/endpoint/'));
        $this->assertEquals('2024_03_my-article', Dj_App_String_Util::formatPageSlug('/2024/03/my-article'));
        $this->assertEquals('en_products_shoes_nike-air', Dj_App_String_Util::formatPageSlug('en/products/shoes/nike-air/'));
        $this->assertEquals('blog_category_sub_cat_post-title', Dj_App_String_Util::formatPageSlug('blog/category/sub_cat/post-title'));

        // deep with trailing/leading slashes and doubles
        $this->assertEquals('a_b_c', Dj_App_String_Util::formatPageSlug('///a///b///c///'));
        $this->assertEquals('one_two_three', Dj_App_String_Util::formatPageSlug('//one//two//three//'));
    }

    public function testFormatPageSlugDotsInPaths()
    {
        // dots as separators (like file extensions or domain-style)
        $this->assertEquals('index_html', Dj_App_String_Util::formatPageSlug('index.html'));
        $this->assertEquals('page_php', Dj_App_String_Util::formatPageSlug('page.php'));
        $this->assertEquals('archive_tar_gz', Dj_App_String_Util::formatPageSlug('archive.tar.gz'));
        $this->assertEquals('my_site_com_about', Dj_App_String_Util::formatPageSlug('my.site.com/about'));
        $this->assertEquals('v1_2_3', Dj_App_String_Util::formatPageSlug('v1.2.3'));
        $this->assertEquals('config_backup_2024_01_15', Dj_App_String_Util::formatPageSlug('config.backup.2024.01.15'));

        // dots + slashes mixed
        $this->assertEquals('en_blog_post_v2_draft', Dj_App_String_Util::formatPageSlug('/en/blog/post.v2.draft'));
        $this->assertEquals('api_v1_users_list_json', Dj_App_String_Util::formatPageSlug('/api/v1/users/list.json'));
        $this->assertEquals('assets_css_main_min_css', Dj_App_String_Util::formatPageSlug('/assets/css/main.min.css'));

        // dots + dashes + slashes all together
        $this->assertEquals('my-app_v2_api_user-profile_settings', Dj_App_String_Util::formatPageSlug('/my-app/v2.api/user-profile/settings'));
        $this->assertEquals('blog_2024_my-post_final_v3', Dj_App_String_Util::formatPageSlug('blog/2024/my-post.final.v3'));

        // consecutive dots in paths
        $this->assertEquals('path_to_file', Dj_App_String_Util::formatPageSlug('/path/../to/./file'));
        $this->assertEquals('a_b_c', Dj_App_String_Util::formatPageSlug('a...b...c'));
    }

    public function testFormatPageSlugSpecialCharsAggressive()
    {
        // HTML tags
        $this->assertEquals('b_hello_b', Dj_App_String_Util::formatPageSlug('<b>hello</b>'));
        $this->assertEquals('script_alert_1_script', Dj_App_String_Util::formatPageSlug('<script>alert(1)</script>'));
        $this->assertEquals('a_href_x_click_a', Dj_App_String_Util::formatPageSlug('<a href="x">click</a>'));
        $this->assertEquals('img_src_x_onerror_alert_1', Dj_App_String_Util::formatPageSlug('<img src=x onerror=alert(1)>'));

        // URL-encoded strings
        $this->assertEquals('hello_20world', Dj_App_String_Util::formatPageSlug('hello%20world'));
        $this->assertEquals('path_2Fto_2Fpage', Dj_App_String_Util::formatPageSlug('path%2Fto%2Fpage'));
        $this->assertEquals('3Cscript_3E', Dj_App_String_Util::formatPageSlug('%3Cscript%3E'));

        // SQL injection style
        $this->assertEquals('1_OR_1_1', Dj_App_String_Util::formatPageSlug("1' OR '1'='1"));
        $this->assertEquals('DROP_TABLE_users', Dj_App_String_Util::formatPageSlug("'; DROP TABLE users; --"));
        $this->assertEquals('UNION_SELECT_FROM_users', Dj_App_String_Util::formatPageSlug("UNION SELECT * FROM users"));

        // backticks, quotes, brackets
        $this->assertEquals('page', Dj_App_String_Util::formatPageSlug('`page`'));
        $this->assertEquals('page', Dj_App_String_Util::formatPageSlug('"page"'));
        $this->assertEquals('page', Dj_App_String_Util::formatPageSlug("'page'"));
        $this->assertEquals('arr_0', Dj_App_String_Util::formatPageSlug('arr[0]'));
        $this->assertEquals('obj_key', Dj_App_String_Util::formatPageSlug('{obj}{key}'));

        // newlines, carriage returns in paths
        $this->assertEquals('line1_line2', Dj_App_String_Util::formatPageSlug("line1\nline2"));
        $this->assertEquals('line1_line2', Dj_App_String_Util::formatPageSlug("line1\r\nline2"));
        $this->assertEquals('a_b_c', Dj_App_String_Util::formatPageSlug("a\n\n\nb\r\r\rc"));

        // emoji and multibyte
        $this->assertNotEmpty(Dj_App_String_Util::formatPageSlug('page-👍-test'));
        $this->assertEquals('page-_-test', Dj_App_String_Util::formatPageSlug('page-★-test'));
        $this->assertEquals('page-_-test', Dj_App_String_Util::formatPageSlug('page-→-test'));

        // path traversal attempts — leading dots/underscores get trimmed
        $this->assertEquals('etc_passwd', Dj_App_String_Util::formatPageSlug('../../../../etc/passwd'));
        $this->assertEquals('windows_system32', Dj_App_String_Util::formatPageSlug('..\\..\\windows\\system32'));
        $this->assertEquals('etc_shadow', Dj_App_String_Util::formatPageSlug('/./../../etc/shadow'));

        // protocol/scheme attempts
        $this->assertEquals('javascript_alert_1', Dj_App_String_Util::formatPageSlug('javascript:alert(1)'));
        $this->assertEquals('data_text_html_b_xss_b', Dj_App_String_Util::formatPageSlug('data:text/html,<b>xss</b>'));
        $this->assertEquals('file_etc_passwd', Dj_App_String_Util::formatPageSlug('file:///etc/passwd'));

        // mixed chaos
        $slug = Dj_App_String_Util::formatPageSlug('<p@ge/wi%h/àll-sörts!>');
        $this->assertSame('p_ge_wi_h_àll-sörts', $slug);
        $this->assertEquals('x_y', Dj_App_String_Util::formatPageSlug('  ///x...///...y///  '));
    }

    // --- Auth Code Tests ---

    public function testGenerateAuthSalt()
    {
        $salt = Dj_App_String_Util::generateAuthSalt();
        $this->assertIsString($salt);
        $this->assertStringStartsWith('dj_auth_', $salt);
        $this->assertNotEmpty($salt);
    }

    public function testGenerateAuthSaltWithCustomPrefix()
    {
        $params = [ 'prefix' => 'my_plugin_', ];
        $salt = Dj_App_String_Util::generateAuthSalt($params);
        $this->assertStringStartsWith('my_plugin_', $salt);
    }

    public function testGenerateAuthSaltWithContext()
    {
        $salt_a = Dj_App_String_Util::generateAuthSalt([ 'context' => 'plugin_a', ]);
        $salt_b = Dj_App_String_Util::generateAuthSalt([ 'context' => 'plugin_b', ]);
        $this->assertNotEquals($salt_a, $salt_b);
    }

    public function testGenerateAuthCode()
    {
        $salt = Dj_App_String_Util::generateAuthSalt();

        $params = [
            'email' => 'test@example.com',
            'salt' => $salt,
        ];

        $code = Dj_App_String_Util::generateAuthCode($params);
        $this->assertIsString($code);
        $this->assertEquals(4, strlen($code));
        $this->assertMatchesRegularExpression('/^\d{4}$/', $code);
    }

    public function testGenerateAuthCodeDeterministic()
    {
        $salt = Dj_App_String_Util::generateAuthSalt();
        $fixed_ts = 1700000000;

        $params = [
            'email' => 'test@example.com',
            'salt' => $salt,
            'timestamp' => $fixed_ts,
        ];

        // Same inputs = same code
        $code_1 = Dj_App_String_Util::generateAuthCode($params);
        $code_2 = Dj_App_String_Util::generateAuthCode($params);
        $this->assertEquals($code_1, $code_2);
    }

    public function testGenerateAuthCodeDifferentEmails()
    {
        $salt = Dj_App_String_Util::generateAuthSalt();
        $fixed_ts = 1700000000;

        $code_a = Dj_App_String_Util::generateAuthCode([
            'email' => 'alice@example.com',
            'salt' => $salt,
            'timestamp' => $fixed_ts,
        ]);

        $code_b = Dj_App_String_Util::generateAuthCode([
            'email' => 'bob@example.com',
            'salt' => $salt,
            'timestamp' => $fixed_ts,
        ]);

        $this->assertNotEquals($code_a, $code_b);
    }

    public function testGenerateAuthCodeEmptyEmail()
    {
        $params = [
            'email' => '',
            'salt' => 'some_salt',
        ];

        $code = Dj_App_String_Util::generateAuthCode($params);
        $this->assertEmpty($code);
    }

    public function testGenerateAuthCodeEmptySalt()
    {
        $params = [
            'email' => 'test@example.com',
            'salt' => '',
        ];

        $code = Dj_App_String_Util::generateAuthCode($params);
        $this->assertEmpty($code);
    }

    public function testGenerateAuthCodeCustomLength()
    {
        $salt = Dj_App_String_Util::generateAuthSalt();

        $params = [
            'email' => 'test@example.com',
            'salt' => $salt,
            'length' => 6,
        ];

        $code = Dj_App_String_Util::generateAuthCode($params);
        $this->assertEquals(6, strlen($code));
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
    }

    public function testVerifyAuthCode()
    {
        $salt = Dj_App_String_Util::generateAuthSalt();

        $gen_params = [
            'email' => 'test@example.com',
            'salt' => $salt,
        ];

        $code = Dj_App_String_Util::generateAuthCode($gen_params);

        // Valid code should verify
        $verify_params = [
            'email' => 'test@example.com',
            'code' => $code,
            'salt' => $salt,
        ];

        $result = Dj_App_String_Util::verifyAuthCode($verify_params);
        $this->assertTrue($result);
    }

    public function testVerifyAuthCodeInvalid()
    {
        $salt = Dj_App_String_Util::generateAuthSalt();

        $verify_params = [
            'email' => 'test@example.com',
            'code' => '0000',
            'salt' => $salt,
        ];

        $result = Dj_App_String_Util::verifyAuthCode($verify_params);
        $this->assertFalse($result);
    }

    public function testVerifyAuthCodeMissing()
    {
        $this->assertFalse(Dj_App_String_Util::verifyAuthCode([]));

        $salt = Dj_App_String_Util::generateAuthSalt();

        // Missing code
        $this->assertFalse(Dj_App_String_Util::verifyAuthCode([
            'email' => 'test@example.com',
            'salt' => $salt,
        ]));

        // Missing email
        $this->assertFalse(Dj_App_String_Util::verifyAuthCode([
            'code' => '1234',
            'salt' => $salt,
        ]));
    }

    public function testVerifyAuthCodeStripsSpaces()
    {
        $salt = Dj_App_String_Util::generateAuthSalt();

        $gen_params = [
            'email' => 'test@example.com',
            'salt' => $salt,
        ];

        $code = Dj_App_String_Util::generateAuthCode($gen_params);

        // Format with spaces and verify it still works
        $format_params = [ 'code' => $code, ];
        $code_formatted = Dj_App_String_Util::formatAuthCode($format_params);

        $verify_params = [
            'email' => 'test@example.com',
            'code' => $code_formatted,
            'salt' => $salt,
        ];

        $result = Dj_App_String_Util::verifyAuthCode($verify_params);
        $this->assertTrue($result);
    }

    public function testFormatAuthCode()
    {
        $params = [ 'code' => '4829', ];
        $result = Dj_App_String_Util::formatAuthCode($params);
        $this->assertEquals('48 29', $result);
    }

    public function testFormatAuthCodeSixDigit()
    {
        $params = [
            'code' => '482913',
            'chunk_size' => 3,
        ];

        $result = Dj_App_String_Util::formatAuthCode($params);
        $this->assertEquals('482 913', $result);
    }

    public function testFormatAuthCodeEmpty()
    {
        $params = [ 'code' => '', ];
        $result = Dj_App_String_Util::formatAuthCode($params);
        $this->assertEmpty($result);
    }

    public function testCleanAuthCode()
    {
        $params = [ 'code' => '48 29', ];
        $result = Dj_App_String_Util::cleanAuthCode($params);
        $this->assertEquals('4829', $result);
    }

    public function testCleanAuthCodeWithDashes()
    {
        $params = [ 'code' => '48-29', ];
        $result = Dj_App_String_Util::cleanAuthCode($params);
        $this->assertEquals('4829', $result);
    }

    public function testCleanAuthCodeEmpty()
    {
        $params = [ 'code' => '', ];
        $result = Dj_App_String_Util::cleanAuthCode($params);
        $this->assertEmpty($result);
    }

    // --- escapeShortcodeBrackets Tests ---

    public function testEscapeShortcodeBracketsBasic()
    {
        $result = Dj_App_String_Util::escapeShortcodeBrackets('[shortcode_name]');

        $this->assertEquals('&#91;shortcode_name]', $result);
    }

    public function testEscapeShortcodeBracketsMultiple()
    {
        $result = Dj_App_String_Util::escapeShortcodeBrackets('[foo] and [bar]');

        $this->assertEquals('&#91;foo] and &#91;bar]', $result);
    }

    public function testEscapeShortcodeBracketsPreservesArraySyntax()
    {
        // [ followed by digit or $ should NOT be escaped
        $result = Dj_App_String_Util::escapeShortcodeBrackets('$items[0] = "test"');

        $this->assertEquals('$items[0] = "test"', $result);
    }

    public function testEscapeShortcodeBracketsPreservesDollarVar()
    {
        $result = Dj_App_String_Util::escapeShortcodeBrackets('$data[$key]');

        $this->assertEquals('$data[$key]', $result);
    }

    public function testEscapeShortcodeBracketsMixed()
    {
        // Mix of shortcode-like and array-like brackets
        $result = Dj_App_String_Util::escapeShortcodeBrackets('$arr[0] and [shortcode] and $x[$y]');

        $this->assertStringContainsString('$arr[0]', $result);
        $this->assertStringContainsString('&#91;shortcode]', $result);
        $this->assertStringContainsString('$x[$y]', $result);
    }

    public function testEscapeShortcodeBracketsNoBrackets()
    {
        $input = 'no brackets here';
        $result = Dj_App_String_Util::escapeShortcodeBrackets($input);

        $this->assertEquals($input, $result);
    }

    public function testEscapeShortcodeBracketsEmpty()
    {
        $result = Dj_App_String_Util::escapeShortcodeBrackets('');

        $this->assertEmpty($result);
    }

    public function testEscapeShortcodeBracketsEmptyBrackets()
    {
        // [] with nothing after [ — should NOT be escaped
        $result = Dj_App_String_Util::escapeShortcodeBrackets('items[] = 5');

        $this->assertEquals('items[] = 5', $result);
    }

    public function testEscapeShortcodeBracketsTrailingBracket()
    {
        // [ at end of string — no next char
        $result = Dj_App_String_Util::escapeShortcodeBrackets('test[');

        $this->assertEquals('test[', $result);
    }

    public function testEscapeShortcodeBracketsWithParams()
    {
        $result = Dj_App_String_Util::escapeShortcodeBrackets('[djebel_static_content content_id="blog" results_per_page="15"]');

        $this->assertStringStartsWith('&#91;', $result);
        $this->assertStringContainsString('djebel_static_content', $result);
    }

    public function testEscapeShortcodeBracketsIdempotent()
    {
        // Already escaped content should not be double-escaped
        $input = '&#91;shortcode_name]';
        $result = Dj_App_String_Util::escapeShortcodeBrackets($input);

        // &#91; starts with &, not a letter, so [ before & won't match
        // and there's no [ in the input at all
        $this->assertEquals($input, $result);
    }

    public function testIsEmailWithValid()
    {
        $result = Dj_App_String_Util::isEmail('user@example.com');
        $this->assertTrue($result);
    }

    public function testIsEmailWithPlusTag()
    {
        $result = Dj_App_String_Util::isEmail('user+tag@example.com');
        $this->assertTrue($result);
    }

    public function testIsEmailWithSubdomain()
    {
        $result = Dj_App_String_Util::isEmail('user@mail.example.com');
        $this->assertTrue($result);
    }

    public function testIsEmailWithDotsInLocalPart()
    {
        $result = Dj_App_String_Util::isEmail('first.last@example.com');
        $this->assertTrue($result);
    }

    public function testIsEmailWithMissingAtReturnsFalse()
    {
        $result = Dj_App_String_Util::isEmail('userexample.com');
        $this->assertFalse($result);
    }

    public function testIsEmailWithMissingDomainReturnsFalse()
    {
        $result = Dj_App_String_Util::isEmail('user@');
        $this->assertFalse($result);
    }

    public function testIsEmailWithMissingLocalPartReturnsFalse()
    {
        $result = Dj_App_String_Util::isEmail('@example.com');
        $this->assertFalse($result);
    }

    public function testIsEmailWithEmbeddedSpaceReturnsFalse()
    {
        $result = Dj_App_String_Util::isEmail('user name@example.com');
        $this->assertFalse($result);
    }

    public function testIsEmailWithLeadingTrailingWhitespaceReturnsFalse()
    {
        // isEmail does NOT trim — caller (e.g. Dj_App_Request::get) handles trim
        $result = Dj_App_String_Util::isEmail(' user@example.com ');
        $this->assertFalse($result);
    }

    public function testIsEmailWithEmptyReturnsFalse()
    {
        $result = Dj_App_String_Util::isEmail('');
        $this->assertFalse($result);
    }

    public function testIsEmailWithNonScalarReturnsFalse()
    {
        $result_null = Dj_App_String_Util::isEmail(null);
        $this->assertFalse($result_null);

        $result_array = Dj_App_String_Util::isEmail([ 'user@example.com', ]);
        $this->assertFalse($result_array);

        $result_obj = Dj_App_String_Util::isEmail(new stdClass());
        $this->assertFalse($result_obj);
    }

    public function testIsEmailWithIntegerReturnsFalse()
    {
        // is_scalar accepts int — 42 is not an email
        $result = Dj_App_String_Util::isEmail(42);
        $this->assertFalse($result);
    }

    public function testIsEmailWithBoolReturnsFalse()
    {
        // empty(false) short-circuits to false
        $result_false = Dj_App_String_Util::isEmail(false);
        $this->assertFalse($result_false);

        // true is scalar but "1" is not a valid email
        $result_true = Dj_App_String_Util::isEmail(true);
        $this->assertFalse($result_true);
    }

    /**
     * Pins that a byte raw json_encode() refuses still gets an answer, since a caller would echo
     * the false as an empty body.
     */
    public function testJsonEncodeSucceedsOnLatin1Input()
    {
        $latin1_data = ['name' => "caf\xE9"];

        $this->assertFalse(json_encode($latin1_data));

        $recovered_json = Dj_App_String_Util::jsonEncode($latin1_data);
        $recovered_data = json_decode($recovered_json, true);

        $this->assertNotEmpty($recovered_json);
        $this->assertSame("caf\u{FFFD}", $recovered_data['name']);
    }

    /**
     * Pins what one bad byte costs: that byte alone, while the valid text and the value types
     * around it come back as they went in.
     */
    public function testJsonEncodeReplacesOnlyTheBadByte()
    {
        $data = [
            'title' => 'Здравей',
            'count' => 5,
            'rating' => 1.5,
            'is_on' => true,
            'note' => "caf\xE9",
        ];

        $json = Dj_App_String_Util::jsonEncode($data);
        $decoded = json_decode($json, true);

        $this->assertSame('Здравей', $decoded['title']);
        $this->assertSame(5, $decoded['count']);
        $this->assertSame(1.5, $decoded['rating']);
        $this->assertTrue($decoded['is_on']);
        $this->assertSame("caf\u{FFFD}", $decoded['note']);
    }

    /**
     * Pins a bad byte in a key, the case a value-only clean-up would leave as an empty result.
     */
    public function testJsonEncodeKeepsAKeyHoldingABadByte()
    {
        $data = [ "caf\xE9" => 'Здравей', ];

        $json = Dj_App_String_Util::jsonEncode($data);
        $decoded = json_decode($json, true);

        $this->assertSame('Здравей', $decoded["caf\u{FFFD}"]);
    }

    /**
     * Pins that a zero is an answer: its encoded form reads as empty, and retrying it would turn
     * the number into a string.
     */
    public function testJsonEncodeKeepsAZero()
    {
        $json = Dj_App_String_Util::jsonEncode(0);

        $this->assertSame('0', $json);
    }

    /**
     * Pins that a caller asking for a refusal gets one, instead of a replaced byte.
     */
    public function testJsonEncodeThrowsWhenTheCallerAsksForIt()
    {
        $this->expectException(JsonException::class);

        $data = [ 'note' => "caf\xE9", ];
        Dj_App_String_Util::jsonEncode($data, JSON_THROW_ON_ERROR);
    }

    /**
     * Pins that a value JSON can't hold at all is reported as a failure, not turned into text.
     */
    public function testJsonEncodeReturnsFalseForAValueJsonCannotHold()
    {
        $data = [ 'rating' => INF, ];

        $json = Dj_App_String_Util::jsonEncode($data);

        $this->assertFalse($json);
    }

    public function testMatchesPattern()
    {
        // Exact.
        $this->assertTrue(Dj_App_String_Util::matchesPattern('dev', 'dev'));
        $this->assertFalse(Dj_App_String_Util::matchesPattern('development', 'dev'));
        $this->assertFalse(Dj_App_String_Util::matchesPattern('live', 'dev'));

        // Starts with ("val*").
        $this->assertTrue(Dj_App_String_Util::matchesPattern('development', 'dev*'));
        $this->assertTrue(Dj_App_String_Util::matchesPattern('dev', 'dev*'));
        $this->assertFalse(Dj_App_String_Util::matchesPattern('production', 'dev*'));

        // Ends with ("*val").
        $this->assertTrue(Dj_App_String_Util::matchesPattern('development', '*ment'));
        $this->assertTrue(Dj_App_String_Util::matchesPattern('deployment', '*ment'));
        $this->assertFalse(Dj_App_String_Util::matchesPattern('developer', '*ment'));

        // Contains ("*val*").
        $this->assertTrue(Dj_App_String_Util::matchesPattern('development', '*vel*'));
        $this->assertTrue(Dj_App_String_Util::matchesPattern('staging', '*stag*'));
        $this->assertFalse(Dj_App_String_Util::matchesPattern('production', '*stag*'));

        // Pipe = OR (plain, wildcarded, spaced, and a truthy list).
        $this->assertTrue(Dj_App_String_Util::matchesPattern('dev', 'dev|staging'));
        $this->assertTrue(Dj_App_String_Util::matchesPattern('staging', 'dev|staging'));
        $this->assertFalse(Dj_App_String_Util::matchesPattern('production', 'dev|staging'));
        $this->assertTrue(Dj_App_String_Util::matchesPattern('development', 'dev*|stag*'));
        $this->assertTrue(Dj_App_String_Util::matchesPattern('dev', ' dev | staging '));
        $this->assertTrue(Dj_App_String_Util::matchesPattern('on', '1|true|yes|on'));
        $this->assertFalse(Dj_App_String_Util::matchesPattern('0', '1|true|yes|on'));

        // "*" alone matches anything.
        $this->assertTrue(Dj_App_String_Util::matchesPattern('anything', '*'));
        $this->assertTrue(Dj_App_String_Util::matchesPattern('', '*'));

        // Lib-id style globs (the new caller).
        $this->assertTrue(Dj_App_String_Util::matchesPattern('orbisius-lib-http', 'orbisius*'));
        $this->assertFalse(Dj_App_String_Util::matchesPattern('djebel-core-lib-http', 'orbisius*'));

        // Non-string operands are cast, so int 0 vs "0" matches (no 0-!==-"0" trap); but a strict
        // string exact match still refuses numeric coercion ("01" is not "1").
        $this->assertTrue(Dj_App_String_Util::matchesPattern(0, '0'));
        $this->assertFalse(Dj_App_String_Util::matchesPattern('01', '1'));
    }

    public function testMatchesPatternThrowsOnNonScalarInput()
    {
        $this->expectException(Dj_App_Validation_Exception::class);

        $non_scalar = [ 'a', 'b', ];
        Dj_App_String_Util::matchesPattern($non_scalar, 'dev*');
    }

    public function testParseQueryStringBasic()
    {
        $result = Dj_App_String_Util::parseQueryString('rel=icon&type=image/png&sizes=32x32');

        $this->assertCount(3, $result);
        $this->assertEquals('icon', $result['rel']);
        $this->assertEquals('image/png', $result['type']);
        $this->assertEquals('32x32', $result['sizes']);
    }

    public function testParseQueryStringSinglePair()
    {
        $result = Dj_App_String_Util::parseQueryString('template_file=blog.php');

        $this->assertCount(1, $result);
        $this->assertEquals('blog.php', $result['template_file']);
    }

    public function testParseQueryStringUrlDecodesValues()
    {
        $result = Dj_App_String_Util::parseQueryString('color=%23000000&q=a%26b');

        $this->assertEquals('#000000', $result['color']);
        $this->assertEquals('a&b', $result['q']);
    }

    public function testParseQueryStringKeepsUrlValueIntact()
    {
        $result = Dj_App_String_Util::parseQueryString('rel=preload&href=https://cdn.example.com/f.woff2');

        $this->assertEquals('https://cdn.example.com/f.woff2', $result['href']);
    }

    public function testParseQueryStringEmptyInput()
    {
        $this->assertEmpty(Dj_App_String_Util::parseQueryString(''));
        $this->assertEmpty(Dj_App_String_Util::parseQueryString('   '));
        $this->assertEmpty(Dj_App_String_Util::parseQueryString(null));
        $this->assertEmpty(Dj_App_String_Util::parseQueryString(0));
    }

    public function testParseQueryStringNonScalarReturnsEmpty()
    {
        $non_scalar = [ 'a' => 'b', ];
        $this->assertEmpty(Dj_App_String_Util::parseQueryString($non_scalar));

        $obj = new stdClass();
        $this->assertEmpty(Dj_App_String_Util::parseQueryString($obj));
    }

    public function testParseQueryStringValueWithoutKeyIsIgnored()
    {
        $result = Dj_App_String_Util::parseQueryString('justtext');

        $this->assertArrayHasKey('justtext', $result);
        $this->assertEmpty($result['justtext']);
    }

    /**
     * php's parser turns a dot or a space in a KEY into an underscore. Documented in the
     * method; pinned here so the behaviour can't change unnoticed.
     */
    public function testParseQueryStringManglesDottedKeys()
    {
        $result = Dj_App_String_Util::parseQueryString('og.image=x.png&my key=1');

        $this->assertArrayHasKey('og_image', $result);
        $this->assertArrayHasKey('my_key', $result);
        $this->assertArrayNotHasKey('og.image', $result);
    }

    public function testSplitOnSeparatorsArrayInput()
    {
        // Each element splits, results merge, duplicates collapse across elements.
        $mixed_specs = [ 'a,b', 'c', 'b', ];

        $this->assertEquals([ 'a', 'b', 'c', ], Dj_App_String_Util::splitOnSeparators($mixed_specs));

        // Nested arrays ride the same recursion.
        $nested_specs = [ 'a|b', [ 'c;d', ], ];

        $this->assertEquals([ 'a', 'b', 'c', 'd', ], Dj_App_String_Util::splitOnSeparators($nested_specs));
    }

    public function testSplitOnSeparatorsNonScalarThrows()
    {
        $this->expectException(Dj_App_Validation_Exception::class);

        $buff_obj = new stdClass();

        Dj_App_String_Util::splitOnSeparators($buff_obj);
    }

    /**
     * A scalar is the value itself and passes through.
     */
    public function testExportLeavesScalarsAlone()
    {
        $exported_str = Dj_App_String_Util::export('plain message');
        $exported_int = Dj_App_String_Util::export(42);

        $this->assertEquals('plain message', $exported_str);
        $this->assertEquals(42, $exported_int);
    }

    /**
     * A flat record renders as ONE compact key=value line, so a caller never builds that
     * string itself.
     */
    public function testExportRendersFlatArrayAsOneLine()
    {
        $data = [
            'endpoint' => '/admin/vehicles/get',
            'code' => 'admin.vehicles.get.not_found',
            'msg' => 'Vehicle not found',
        ];

        $out = Dj_App_String_Util::export($data);
        $expected = 'endpoint=/admin/vehicles/get code=admin.vehicles.get.not_found msg=Vehicle not found';

        $this->assertEquals($expected, $out);
        $this->assertStringNotContainsString("\n", $out);
    }

    /**
     * NESTED data flattens to a[b]=c rather than being dumped, so a record keeps its one
     * compact line however deep it goes.
     */
    public function testExportFlattensNested()
    {
        $out = Dj_App_String_Util::export([ 'a' => [ 'b' => 1, ], ]);

        $this->assertEquals('a[b]=1', $out);
    }

    /**
     * Mixing scalars with a nested value stays on ONE line — the scalars render normally
     * and the nested part carries its own bracketed key.
     */
    public function testExportFlattensRecordMixingScalarAndNested()
    {
        $data = [
            'code' => 'x.not_found',
            'params' => [ 'id' => 5, ],
        ];

        $out = Dj_App_String_Util::export($data);

        $this->assertEquals('code=x.not_found params[id]=5', $out);
    }

    /**
     * Booleans render as 1 / 0, and a null is DROPPED — an absent field says the same as
     * an empty one, without the noise.
     */
    public function testExportRendersBooleansAsDigitsAndDropsNull()
    {
        $data = [
            'code' => null,
            'cached' => true,
            'stale' => false,
        ];

        $out = Dj_App_String_Util::export($data);

        $this->assertEquals('cached=1 stale=0', $out);
    }

    public function testExportRendersEmptyArrayAsEmptyString()
    {
        $out = Dj_App_String_Util::export([]);

        $this->assertEmpty($out);
    }

    /**
     * An OBJECT contributes only its PUBLIC properties. That is the whole reason it goes
     * through the query builder rather than an (array) cast: the cast exports private ones
     * under NUL-mangled keys, which would put internal state and raw NUL bytes into the
     * output while looking like clean data.
     */
    public function testExportRendersObjectPublicPropertiesOnly()
    {
        $res_obj = new Dj_App_Result();
        $res_obj->code = 'app.access_denied';

        $out = Dj_App_String_Util::export($res_obj);

        $this->assertStringContainsString('code=app.access_denied', $out);
        $this->assertStringNotContainsString('expected_system_keys_regex', $out);
        $this->assertStringNotContainsString("\0", $out);
        $this->assertStringNotContainsString("\n", $out);
    }

    /**
     * null and resources are neither array nor object, so the builder would reject them —
     * they keep the dump instead of throwing.
     */
    public function testExportDumpsValueTheBuilderCannotTake()
    {
        $out = Dj_App_String_Util::export(null);

        $this->assertNotEmpty($out);
    }

    /**
     * Returned READY TO USE: a dump's trailing newline and a padded scalar are both
     * trimmed here, so no caller has to do it.
     */
    public function testExportReturnsTrimmedOutput()
    {
        $padded = Dj_App_String_Util::export('  padded  ');

        $this->assertEquals('padded', $padded);

        $dumped = Dj_App_String_Util::export(null);
        $dumped_rtrimmed = rtrim($dumped);

        $this->assertEquals($dumped_rtrimmed, $dumped);
    }
}
