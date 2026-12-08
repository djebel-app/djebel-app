<?php

use PHPUnit\Framework\TestCase;

class Dj_App_Result_Test extends TestCase {

    public function setUp(): void {
    }

    public function tearDown(): void {
    }

    public function testCodeWithEmptyDoesNotChangeStoredCode()
    {
        $result_obj = new Dj_App_Result();

        // Set an initial code
        $result_obj->code('initial_code');

        // Call code() with empty string — should return existing code unchanged
        $returned = $result_obj->code('');

        $this->assertEquals('initial_code', $returned);
    }

    public function testCodeFastPathCleanInputPassesThrough()
    {
        // Already alphanumeric + underscore — fast path skips the regex.
        // Behavior: trim leading/trailing separators and lowercase.
        $result_obj = new Dj_App_Result();
        $result_obj->code('user_not_found');

        $this->assertEquals('user_not_found', $result_obj->code());
    }

    public function testCodeFastPathPureAlphanumericPassesThrough()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->code('error404');

        $this->assertEquals('error404', $result_obj->code());
    }

    public function testCodeSlowPathDirtyInputGetsSanitized()
    {
        // Special chars trigger the regex — non-word chars become _
        $result_obj = new Dj_App_Result();
        $result_obj->code('user@not#found');

        $this->assertEquals('user_not_found', $result_obj->code());
    }

    public function testCodeSlowPathSpacesGetReplaced()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->code('user not found');

        $this->assertEquals('user_not_found', $result_obj->code());
    }

    public function testCodeTrimsLeadingAndTrailingUnderscoresDashesSpaces()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->code('___error_code___');

        $this->assertEquals('error_code', $result_obj->code());
    }

    public function testCodeReturnsLowercaseRegardlessOfInputCase()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->code('MixedCase_Code');

        $this->assertEquals('mixedcase_code', $result_obj->code());
    }

    public function testCodeFastAndSlowPathsProduceSameResultForEquivalentInputs()
    {
        // Both should produce the same output — fast path (clean) and slow path (dirty)
        // are behaviorally identical.
        $result_obj_fast = new Dj_App_Result();
        $result_obj_fast->code('error_code');

        $result_obj_slow = new Dj_App_Result();
        $result_obj_slow->code('error@code');

        $this->assertEquals($result_obj_fast->code(), $result_obj_slow->code());
        $this->assertEquals('error_code', $result_obj_fast->code());
    }

    public function testCodeWithIntegerInput()
    {
        // is_scalar accepts int — isAlphaNumericExt fast path returns true,
        // skipping the regex; the int gets implicitly stringified by trim/strtolower.
        $result_obj = new Dj_App_Result();
        $result_obj->code('404');

        $this->assertEquals('404', $result_obj->code());
    }

    public function testJsonSerializeReturnsOnlyTheSystemKeys()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->status(true);
        $result_obj->data(['x' => 1]);

        $struct = $result_obj->jsonSerialize();
        $expected_keys = ['status', 'msg', 'code', 'data'];

        $this->assertSame($expected_keys, array_keys($struct));
    }

    public function testJsonSerializeDoesNotExposePrivateMembers()
    {
        $result_obj = new Dj_App_Result();

        $struct = $result_obj->jsonSerialize();

        $this->assertArrayNotHasKey('expected_system_keys_regex', $struct);
    }

    public function testJsonEncodeDoesNotLeakPrivateFields()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->status(true);
        $result_obj->data(['versions' => ['1.2.0' => ['channel' => 'stable']]]);

        $json = json_encode($result_obj);

        // The system-key list used to be a private property, and a raw (array)
        // cast emitted it mangled as "\0Dj_App_Result\0expected_system_keys_regex".
        // It is a const now, so nothing internal is left to serialize — this
        // stays as the guard against a member being added back.
        $this->assertStringNotContainsString('expected_system_keys_regex', $json);
        $this->assertStringNotContainsString("\0", $json);
    }

    public function testJsonEncodePayloadLandsUnderTheDataKey()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->status(true);
        $result_obj->data(['versions' => ['1.2.0' => ['channel' => 'stable']]]);

        $decoded = json_decode(json_encode($result_obj), true);

        $this->assertTrue($decoded['status']);
        $this->assertArrayHasKey('data', $decoded);
        $this->assertSame(['1.2.0' => ['channel' => 'stable']], $decoded['data']['versions']);
    }

    public function testCodeKeepsTheDotsThatSeparateTheNamespace()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->code('app.oterm.dl.unknown_endpoint');

        // The dots survive as SEPARATORS. Collapsing them to underscores would give
        // app_oterm_dl_unknown_endpoint, where nothing distinguishes a namespace
        // boundary from an underscore inside the name itself.
        $this->assertSame('app.oterm.dl.unknown_endpoint', $result_obj->code());
    }

    public function testCodeTrimsStrayEdgeDots()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->code('.app.oterm.dl.saved.');

        $this->assertSame('app.oterm.dl.saved', $result_obj->code());
    }

    public function testCodeStillReplacesCharsThatAreNotSeparators()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->code('app.oterm/dl:saved');

        // Allowing the dot widened the set by exactly one character — a slash or a
        // colon is still not part of a code and is still replaced.
        $this->assertSame('app.oterm_dl_saved', $result_obj->code());
    }

    // NOTE — these decode with the RAW json_decode(), not Dj_App_String_Util::jsonDecode(),
    // and that is deliberate on two counts. A serializer must not be verified with its own
    // deserializer: symmetric bugs in the pair cancel out and the test still passes. And
    // jsonDecode() returns [] for input it cannot parse where the raw function returns
    // NULL, so assertIsArray() against it would hold even if toJson() emitted garbage —
    // it would make testToJsonRecoversFromNonUtf8Payload below assert nothing at all.
    // (The pre-existing tests above already decode the same way.)

    public function testToJsonMatchesJsonEncodeWithTheAppDefaultFlags()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->status(true);
        $result_obj->data(['versions' => ['1.2.0' => ['channel' => 'stable']]]);

        $expected_json = json_encode($result_obj, Dj_App_String_Util::APP_DEFAULT_JSON_ENCODE_FLAGS);

        // toJson() is shorthand, NOT a second serialization path — if these ever
        // diverge, a Result means one thing in a log and another on the wire.
        $this->assertSame($expected_json, $result_obj->toJson());
    }

    public function testToJsonEmitsOnlyTheSystemKeysInOrder()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->status(true);
        $result_obj->msg('ok');
        $result_obj->code('app.oterm.dl.published');
        $result_obj->data(['file' => 'oterm-1.2.0-linux-x64.zip']);

        $result_struct = json_decode($result_obj->toJson(), true);
        $expected_keys = ['status', 'msg', 'code', 'data'];

        $this->assertSame($expected_keys, array_keys($result_struct));
    }

    public function testToJsonDoesNotLeakPrivateFields()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->status(true);
        $result_obj->data(['x' => 1]);

        $json = $result_obj->toJson();

        $this->assertStringNotContainsString('expected_system_keys_regex', $json);
        $this->assertStringNotContainsString("\0", $json);
    }

    public function testToJsonAcceptsCompactFlags()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->status(true);
        $result_obj->data(['x' => 1]);

        $compact_json = $result_obj->toJson(0);

        // A wire body wants no pretty-print padding; the DEFAULT is pretty, so this
        // pins that the flags argument is actually honoured rather than ignored.
        $this->assertStringNotContainsString("\n", $compact_json);
        $this->assertSame(json_encode($result_obj, 0), $compact_json);
    }

    public function testToJsonRoundTripsThroughJsonDecode()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->status(false);
        $result_obj->msg('Unknown step: bogus');
        $result_obj->code('app.oterm.dl.unknown_step');
        $result_obj->data(['valid_steps' => ['build', 'deb']]);

        $result_struct = json_decode($result_obj->toJson(), true);

        $this->assertFalse($result_struct['status']);
        $this->assertSame('Unknown step: bogus', $result_struct['msg']);
        $this->assertSame(['build', 'deb'], $result_struct['data']['valid_steps']);

        // The code went through the setter, so it carries its NORMALIZED form — the
        // uppercase/underscore shape code() guarantees, not the string passed in.
        $this->assertSame($result_obj->code(), $result_struct['code']);
    }

    public function testToJsonOnAnEmptyResultStillEmitsTheStruct()
    {
        $result_obj = new Dj_App_Result();

        $result_struct = json_decode($result_obj->toJson(), true);
        $expected_keys = ['status', 'msg', 'code', 'data'];

        // An empty Result must still be valid JSON with the full shape: a caller
        // reading data['x'] on a fresh result should find a missing key, not a parse
        // error or a bare "null" body.
        $this->assertIsArray($result_struct);
        $this->assertSame($expected_keys, array_keys($result_struct));
    }

    public function testToJsonRecoversFromNonUtf8Payload()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->status(true);

        // A raw byte that is not valid UTF-8 — a filename off a foreign filesystem, a
        // stderr chunk from a tool. Plain json_encode() returns FALSE here and a caller
        // echoing it would send an EMPTY body; jsonEncode() re-encodes instead, which
        // is the reason toJson() delegates rather than calling json_encode directly.
        $result_obj->data(['name' => "bad\xB1byte"]);

        $json = $result_obj->toJson();

        $this->assertNotEmpty($json);
        $this->assertIsArray(json_decode($json, true));
    }

    /**
     * The dump helpers must not expose class internals. They read the object's
     * raw members, so JsonSerializable does not apply to them — and var_export
     * has no hook at all that could hide a member. That is why the system-key
     * list is a const and not a property: an error log that dumps a Result
     * shows the envelope and nothing else.
     */
    public function testDumpFunctionsDoNotExposeInternals()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->status(true);
        $result_obj->data([ 'user_id' => 42, ]);

        ob_start();
        var_dump($result_obj);
        $dumped = ob_get_clean();

        $exported = var_export($result_obj, 1);
        $printed = print_r($result_obj, 1);

        $this->assertStringNotContainsString('expected_system_keys_regex', $dumped);
        $this->assertStringNotContainsString('expected_system_keys_regex', $exported);
        $this->assertStringNotContainsString('expected_system_keys_regex', $printed);

        // The two ways a dump marks a private member, plain PHP and Xdebug. Xdebug opens the dump
        // with the file name, so the bare word would also match a checkout under a "private" dir.
        $this->assertStringNotContainsString(':private]', $dumped);
        $this->assertStringNotContainsString('private $', $dumped);
    }

    /**
     * An (array) cast exposes ONLY the envelope keys — a private member would
     * ride along as a mangled "\0Dj_App_Result\0field" entry.
     */
    public function testArrayCastExposesOnlyTheEnvelopeKeys()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->status(true);

        $cast_arr = (array) $result_obj;
        $cast_keys = array_keys($cast_arr);

        $this->assertSame([ 'msg', 'code', 'status', 'data', ], $cast_keys);
    }

    /**
     * The system-field gate is case-sensitive, so an off-case key rides in data.
     * That is where the old case-insensitive regex left it too: STATUS passed
     * that gate and then assigned to an undefined property, and __set() puts
     * those in data.
     */
    public function testOffCaseSystemFieldLandsInData()
    {
        $result_obj = new Dj_App_Result([ 'status' => 1, 'STATUS' => 'upper', ]);

        $this->assertTrue((bool) $result_obj->status);
        $this->assertEquals('upper', $result_obj->data('STATUS'));
    }

    /**
     * Pins that a caught Dj_App_Exception lands in one call: the Result fails, even one that
     * was marked a success, and carries the exception's message and its code.
     */
    public function testPopulateWithExceptionTakesTheMessageAndCode()
    {
        $result_obj = new Dj_App_Result();
        $result_obj->status(true);

        $exception_data = [ 'code' => 'app.core.lib.csv.read.open_failed', 'file' => '/tmp/x.csv', ];
        $exception_obj = new Dj_App_Exception('Failed to open file', $exception_data);

        $populate_res = $result_obj->populate($exception_obj);

        $this->assertFalse($populate_res);
        $this->assertTrue($result_obj->isError());
        $this->assertSame('Failed to open file', $result_obj->msg());
        $this->assertSame('app.core.lib.csv.read.open_failed', $result_obj->code());
    }

    /**
     * Pins that an exception from outside djebel, which carries no code, still fails the
     * Result and carries its message, with the code left empty.
     */
    public function testPopulateWithExceptionWithoutCodeKeepsTheMessage()
    {
        $result_obj = new Dj_App_Result();
        $exception_obj = new RuntimeException('Disk full');

        $result_obj->populate($exception_obj);

        $this->assertTrue($result_obj->isError());
        $this->assertSame('Disk full', $result_obj->msg());
        $this->assertEmpty($result_obj->code());
    }

    /**
     * Pins that a subclass of Dj_App_Exception keeps its code, the shape each djebel area
     * throws (a file, a hook), so its catch block loses nothing.
     */
    public function testPopulateWithExceptionKeepsASubclassCode()
    {
        $result_obj = new Dj_App_Result();
        $exception_data = [ 'code' => 'app.core.file_util.mkdir.blocked_by_file', 'dir' => '/tmp/x/y', ];
        $exception_obj = new Dj_App_File_Util_Exception('A file is in the way of the dir', $exception_data);

        $result_obj->populate($exception_obj);

        $this->assertTrue($result_obj->isError());
        $this->assertSame('app.core.file_util.mkdir.blocked_by_file', $result_obj->code());
    }

    /**
     * Pins that populate() handed data, not an exception, fills it the way populateData()
     * does: a system field lands on its property, anything else in data.
     */
    public function testPopulateWithDataFillsFieldsAndData()
    {
        $result_obj = new Dj_App_Result();
        $inp_data = [ 'status' => 1, 'user_id' => 42, ];

        $populate_res = $result_obj->populate($inp_data);

        $this->assertTrue($populate_res);
        $this->assertSame(42, $result_obj->data('user_id'));
    }
}
