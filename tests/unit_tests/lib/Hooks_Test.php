<?php

use PHPUnit\Framework\TestCase;

class Dj_App_Hooks_Test extends TestCase {
    public function testAddFilter() {
        Dj_App_Hooks::addFilter( 'app.core.test.return_false', Dj_App_Hooks::RETURN_FALSE );
        $this->assertFalse(Dj_App_Hooks::hasRun('app.core.test.return_false'));
        $res = Dj_App_Hooks::applyFilter( 'app.core.test.return_false', true );
        $this->assertTrue(Dj_App_Hooks::hasRun('app.core.test.return_false'));
        $this->assertFalse($res);

        // now we remove the filter and the default value should be returned
        $is_quick_return_filter_removed = Dj_App_Hooks::removeFilter( 'app.core.test.return_false', Dj_App_Hooks::RETURN_FALSE );

        $this->assertTrue($is_quick_return_filter_removed, 'the quick-return filter was there to remove');
        $res = Dj_App_Hooks::applyFilter( 'app.core.test.return_false', true );
        $this->assertTrue($res);

        Dj_App_Hooks::addAction( 'app.core.test.just_run', [ $this, 'sampleAction' ] );
        $this->assertFalse(Dj_App_Hooks::hasRun('app.core.test.just_run'));
        Dj_App_Hooks::doAction( 'app.core.test.just_run' );
        $this->assertTrue(Dj_App_Hooks::hasRun('app.core.test.just_run'));

        Dj_App_Hooks::addFilter( 'app.core.test.return_true', Dj_App_Hooks::RETURN_TRUE );
        $res = Dj_App_Hooks::applyFilter( 'app.core.test.return_true', true );
        $this->assertTrue(Dj_App_Hooks::hasRun('app.core.test.return_true'));
    }

    public function testAddFilterWithStaticMethodCallbacks() {
        // Test string format static method callback
        Dj_App_Hooks::addFilter( 'app.core.test.static_string', ['Dj_App_Hooks_Test', 'staticStringMethod'] );
        $res = Dj_App_Hooks::applyFilter( 'app.core.test.static_string', 'test' );
        $this->assertTrue(Dj_App_Hooks::hasRun('app.core.test.static_string'));
        $this->assertEquals(4, $res);

        // Test array format static method callback
        Dj_App_Hooks::addFilter( 'app.core.test.static_array', ['Dj_App_Hooks_Test', 'staticTestMethod'] );
        $res = Dj_App_Hooks::applyFilter( 'app.core.test.static_array', 'test' );
        $this->assertTrue(Dj_App_Hooks::hasRun('app.core.test.static_array'));
        $this->assertEquals('test_processed', $res);

        // Clean up
        $is_string_callback_filter_removed = Dj_App_Hooks::removeFilter( 'app.core.test.static_string', ['Dj_App_Hooks_Test', 'staticStringMethod'] );
        $is_array_callback_filter_removed = Dj_App_Hooks::removeFilter( 'app.core.test.static_array', ['Dj_App_Hooks_Test', 'staticTestMethod'] );

        $this->assertTrue($is_string_callback_filter_removed, 'the string-callback filter was removed');
        $this->assertTrue($is_array_callback_filter_removed, 'the array-callback filter was removed');
    }

    public function testCheckAllowedEmptyHookName() {
        $ctx = [
            'hook_name' => '',
            'callback' => 'test_callback'
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isError());
        $this->assertEquals('Empty hook name', $result->msg());
    }

    public function testCheckAllowedInvalidHookNameType() {
        $ctx = [
            'hook_name' => new stdClass(),
            'callback' => 'test_callback'
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isError());
        $this->assertEquals('Invalid filter name. We\'re expecting a scalar or an array, something else was given.', $result->msg());
    }

    public function testCheckAllowedEmptyCallback() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => ''
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isError());
        $this->assertEquals('Empty callback', $result->msg());
    }

    public function testCheckAllowedInvalidScalarCallback() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => 'invalid_predefined_return'
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isError());
        $this->assertEquals('Invalid callback for filter: [test_hook]', $result->msg());
    }

    public function testCheckAllowedNonCallableCallback() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => 'non_existent_function'
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isError());
        $this->assertEquals('Invalid callback for filter: [test_hook]', $result->msg());
    }

    public function testCheckAllowedClosureCallback() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => function() { return true; }
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isError());
        $this->assertEquals('Invalid callback: callbacks cannot be a closure: [test_hook]', $result->msg());
    }

    public function testCheckAllowedValidPredefinedReturn() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => Dj_App_Hooks::RETURN_FALSE
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isSuccess());
        $this->assertEquals(1, $result->status());
    }

    public function testCheckAllowedValidFunctionCallback() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => 'strlen'
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isSuccess());
        $this->assertEquals(1, $result->status());
    }

    public function testCheckAllowedValidArrayCallback() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => [$this, 'sampleAction']
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isSuccess());
        $this->assertEquals(1, $result->status());
    }

    public function testCheckAllowedValidCallableFunction() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => 'strlen'
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isSuccess());
        $this->assertEquals(1, $result->status());
    }

    public function testCheckAllowedValidStringHookName() {
        $ctx = [
            'hook_name' => 'valid_hook_name',
            'callback' => Dj_App_Hooks::RETURN_TRUE
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isSuccess());
        $this->assertEquals(1, $result->status());
    }

    public function testCheckAllowedValidArrayHookName() {
        $ctx = [
            'hook_name' => ['hook1', 'hook2'],
            'callback' => Dj_App_Hooks::RETURN_TRUE
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isSuccess());
        $this->assertEquals(1, $result->status());
    }

    public function testCheckAllowedAllPredefinedReturns() {
        $predefined_returns = [
            Dj_App_Hooks::RETURN_ZERO,
            Dj_App_Hooks::RETURN_TRUE,
            Dj_App_Hooks::RETURN_FALSE,
            Dj_App_Hooks::RETURN_NULL,
            Dj_App_Hooks::RETURN_EMPTY_STRING,
            Dj_App_Hooks::RETURN_EMPTY_ARRAY
        ];
        
        foreach ($predefined_returns as $return) {
            $ctx = [
                'hook_name' => 'test_hook',
                'callback' => $return
            ];
            
            $result = Dj_App_Hooks::checkAllowed($ctx);
            
            $this->assertInstanceOf('Dj_App_Result', $result);
            $this->assertTrue($result->isSuccess(), "Failed for callback: $return");
            $this->assertEquals(1, $result->status());
        }
    }



    public function testCheckAllowedMissingContextKeys() {
        $ctx = [];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isError());
        $this->assertEquals('Empty hook name', $result->msg());
    }

    public function testCheckAllowedNullValues() {
        $ctx = [
            'hook_name' => null,
            'callback' => null
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isError());
        $this->assertEquals('Empty hook name', $result->msg());
    }

    public function testCheckAllowedValidStaticMethodCallback() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => 'Dj_App_Util::injectBodyClasses'
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isSuccess());
        $this->assertEquals(1, $result->status());
    }

    public function testCheckAllowedValidArrayStaticMethodCallback() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => ['Dj_App_Util', 'injectBodyClasses']
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isSuccess());
        $this->assertEquals(1, $result->status());
    }

    public function testCheckAllowedInvalidArrayCallbackTooManyElements() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => ['Class', 'method', 'extra']
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isError());
        $this->assertEquals('Invalid array callback format. Expected [class, method] or [object, method]: [test_hook]', $result->msg());
    }

    public function testCheckAllowedInvalidArrayCallbackTooFewElements() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => ['Class']
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isError());
        $this->assertEquals('Invalid array callback format. Expected [class, method] or [object, method]: [test_hook]', $result->msg());
    }

    public function testCheckAllowedInvalidArrayCallbackNotCallable() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => ['NonExistentClass', 'nonExistentMethod']
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isError());
        $this->assertEquals('Invalid array callback for hook: [test_hook]', $result->msg());
    }

    public function testCheckAllowedValidObjectMethodCallback() {
        $ctx = [
            'hook_name' => 'test_hook',
            'callback' => [$this, 'sampleAction']
        ];
        
        $result = Dj_App_Hooks::checkAllowed($ctx);
        
        $this->assertInstanceOf('Dj_App_Result', $result);
        $this->assertTrue($result->isSuccess());
        $this->assertEquals(1, $result->status());
    }

    public function testOriginalStaticMethodCallbackFormat() {
        // Test the exact format that was causing the original error
        Dj_App_Hooks::addFilter( 'app.page.full_content', 'Dj_App_Hooks_Test::staticTestMethod' );
        $res = Dj_App_Hooks::applyFilter( 'app.page.full_content', 'test' );
        $this->assertTrue(Dj_App_Hooks::hasRun('app.page.full_content'));
        $this->assertEquals('test_processed', $res);

        // Clean up
        $is_full_content_filter_removed = Dj_App_Hooks::removeFilter( 'app.page.full_content', 'Dj_App_Hooks_Test::staticTestMethod' );

        $this->assertTrue($is_full_content_filter_removed, 'the filter was removed');
    }

    public function testStaticMethodAsStringCallback() {
        // Test static method as string format (the original issue)
        Dj_App_Hooks::addFilter( 'app.core.test.static_string', 'Dj_App_Hooks_Test::staticTestMethod' );
        $res = Dj_App_Hooks::applyFilter( 'app.core.test.static_string', 'hello' );
        $this->assertTrue(Dj_App_Hooks::hasRun('app.core.test.static_string'));
        $this->assertEquals('hello_processed', $res);

        // Test with a different static method - use a unique hook name to avoid interference
        Dj_App_Hooks::addFilter( 'unique.test.static_string', 'Dj_App_Hooks_Test::staticStringMethod' );
        $res = Dj_App_Hooks::applyFilter( 'unique.test.static_string', 'abc' );
        $this->assertTrue(Dj_App_Hooks::hasRun('unique.test.static_string'));
        $this->assertEquals(3, $res, "Expected 3, got: " . var_export($res, true));

        // Test with the exact format from the original error
        Dj_App_Hooks::addFilter( 'app.page.full_content', 'Dj_App_Hooks_Test::staticTestMethod' );
        $res = Dj_App_Hooks::applyFilter( 'app.page.full_content', 'original_test' );
        $this->assertTrue(Dj_App_Hooks::hasRun('app.page.full_content'));
        $this->assertEquals('original_test_processed', $res);

        // Clean up
        $is_static_string_filter_removed = Dj_App_Hooks::removeFilter( 'app.core.test.static_string', 'Dj_App_Hooks_Test::staticTestMethod' );
        $is_unique_string_filter_removed = Dj_App_Hooks::removeFilter( 'unique.test.static_string', 'Dj_App_Hooks_Test::staticStringMethod' );
        $is_full_content_filter_removed = Dj_App_Hooks::removeFilter( 'app.page.full_content', 'Dj_App_Hooks_Test::staticTestMethod' );

        $this->assertTrue($is_static_string_filter_removed, 'the static_string filter was removed');
        $this->assertTrue($is_unique_string_filter_removed, 'the unique.test filter was removed');
        $this->assertTrue($is_full_content_filter_removed, 'the full_content filter was removed');
    }

    public function testSpecificStaticArrayFilter() {
        // Test the exact pattern requested
        Dj_App_Hooks::addFilter( 'app.core.test.static_array', 'Dj_App_Hooks_Test::staticTestMethod' );
        
        // Verify the filter was added and works
        $res = Dj_App_Hooks::applyFilter( 'app.core.test.static_array', 'test_value' );
        $this->assertTrue(Dj_App_Hooks::hasRun('app.core.test.static_array'));
        $this->assertEquals('test_value_processed', $res);
        
        // Test with different input
        $res2 = Dj_App_Hooks::applyFilter( 'app.core.test.static_array', 'another_value' );
        $this->assertEquals('another_value_processed', $res2);
        
        // Clean up
        $is_static_array_filter_removed = Dj_App_Hooks::removeFilter( 'app.core.test.static_array', 'Dj_App_Hooks_Test::staticTestMethod' );

        $this->assertTrue($is_static_array_filter_removed, 'the static_array filter was removed');

        // Verify cleanup worked
        $res3 = Dj_App_Hooks::applyFilter( 'app.core.test.static_array', 'test_value' );
        $this->assertEquals('test_value', $res3); // Should return original value without processing
    }

    public function testHasAction() {
        $this->assertFalse(Dj_App_Hooks::hasAction('non_existent_action'));

        // Add an action
        Dj_App_Hooks::addAction('test_has_action', [$this, 'sampleAction']);

        $this->assertTrue(Dj_App_Hooks::hasAction('test_has_action'));
        
        // Test with different hook name formats
        $this->assertTrue(Dj_App_Hooks::hasAction('TEST_HAS_ACTION'));
        $this->assertTrue(Dj_App_Hooks::hasAction('test-has-action'));
        // Note: test.has.action becomes test/has/action, but we need to add it with the correct format first
        Dj_App_Hooks::addAction('test/has/action', [$this, 'sampleAction']);
        $this->assertTrue(Dj_App_Hooks::hasAction('test/has/action'));
        $is_slash_spelled_action_removed = Dj_App_Hooks::removeAction('test/has/action', [$this, 'sampleAction']);

        $this->assertTrue($is_slash_spelled_action_removed, 'the slash-spelled action was removed');

        // Clean up
        $is_underscore_spelled_action_removed = Dj_App_Hooks::removeAction('test_has_action', [$this, 'sampleAction']);

        $this->assertTrue($is_underscore_spelled_action_removed, 'the underscore-spelled action was removed');
        
        // Verify cleanup worked
        $this->assertFalse(Dj_App_Hooks::hasAction('test_has_action'));
    }

    public function testHasFilter() {
        $this->assertFalse(Dj_App_Hooks::hasFilter('non_existent_filter'));

        // Add a filter
        Dj_App_Hooks::addFilter('test_has_filter', 'Dj_App_Hooks_Test::staticTestMethod');

        $this->assertTrue(Dj_App_Hooks::hasFilter('test_has_filter'));
        
        // Test with different hook name formats
        $this->assertTrue(Dj_App_Hooks::hasFilter('TEST_HAS_FILTER'));
        $this->assertTrue(Dj_App_Hooks::hasFilter('test-has-filter'));
        // Note: test.has.filter becomes test/has/filter, but we need to add it with the correct format first
        Dj_App_Hooks::addFilter('test/has/filter', 'Dj_App_Hooks_Test::staticTestMethod');
        $this->assertTrue(Dj_App_Hooks::hasFilter('test/has/filter'));
        $is_slash_spelled_filter_removed = Dj_App_Hooks::removeFilter('test/has/filter', 'Dj_App_Hooks_Test::staticTestMethod');

        $this->assertTrue($is_slash_spelled_filter_removed, 'the slash-spelled filter was removed');

        // Clean up
        $is_underscore_spelled_filter_removed = Dj_App_Hooks::removeFilter('test_has_filter', 'Dj_App_Hooks_Test::staticTestMethod');

        $this->assertTrue($is_underscore_spelled_filter_removed, 'the underscore-spelled filter was removed');
        
        // Verify cleanup worked
        $this->assertFalse(Dj_App_Hooks::hasFilter('test_has_filter'));
    }

    public function testHasActionWithMultipleCallbacks() {
        // Add multiple actions to the same hook
        Dj_App_Hooks::addAction('multi_action', [$this, 'sampleAction']);
        Dj_App_Hooks::addAction('multi_action', 'Dj_App_Hooks_Test::staticTestMethod');
        
        // Should return true even with multiple callbacks
        $this->assertTrue(Dj_App_Hooks::hasAction('multi_action'));
        
        // Remove one callback
        $is_first_action_removed = Dj_App_Hooks::removeAction('multi_action', [$this, 'sampleAction']);

        $this->assertTrue($is_first_action_removed, 'the first callback was there to remove');
        
        // Should still return true as there's another callback
        $this->assertTrue(Dj_App_Hooks::hasAction('multi_action'));
        
        // Remove the last callback
        $is_last_action_removed = Dj_App_Hooks::removeAction('multi_action', 'Dj_App_Hooks_Test::staticTestMethod');

        $this->assertTrue($is_last_action_removed, 'the last callback was there to remove');
        
        // Should now return false
        $this->assertFalse(Dj_App_Hooks::hasAction('multi_action'));
    }

    public function testHasFilterWithMultipleCallbacks() {
        // Add multiple filters to the same hook
        Dj_App_Hooks::addFilter('multi_filter', 'Dj_App_Hooks_Test::staticTestMethod');
        Dj_App_Hooks::addFilter('multi_filter', 'Dj_App_Hooks_Test::staticStringMethod');
        
        // Should return true even with multiple callbacks
        $this->assertTrue(Dj_App_Hooks::hasFilter('multi_filter'));
        
        // Remove one callback
        $is_first_filter_removed = Dj_App_Hooks::removeFilter('multi_filter', 'Dj_App_Hooks_Test::staticTestMethod');

        $this->assertTrue($is_first_filter_removed, 'the first callback was there to remove');
        
        // Should still return true as there's another callback
        $this->assertTrue(Dj_App_Hooks::hasFilter('multi_filter'));
        
        // Remove the last callback
        $is_last_filter_removed = Dj_App_Hooks::removeFilter('multi_filter', 'Dj_App_Hooks_Test::staticStringMethod');

        $this->assertTrue($is_last_filter_removed, 'the last callback was there to remove');
        
        // Should now return false
        $this->assertFalse(Dj_App_Hooks::hasFilter('multi_filter'));
    }

    public function testHasActionWithDifferentPriorities() {
        // Add actions with different priorities
        Dj_App_Hooks::addAction('priority_action', [$this, 'sampleAction'], 10);
        Dj_App_Hooks::addAction('priority_action', 'Dj_App_Hooks_Test::staticTestMethod', 20);
        
        // Should return true regardless of priority
        $this->assertTrue(Dj_App_Hooks::hasAction('priority_action'));
        
        // Clean up
        $is_priority_10_action_removed = Dj_App_Hooks::removeAction('priority_action', [$this, 'sampleAction'], 10);
        $is_priority_20_action_removed = Dj_App_Hooks::removeAction('priority_action', 'Dj_App_Hooks_Test::staticTestMethod', 20);

        $this->assertTrue($is_priority_10_action_removed, 'the priority 10 callback was removed');
        $this->assertTrue($is_priority_20_action_removed, 'the priority 20 callback was removed');
        
        // Should now return false
        $this->assertFalse(Dj_App_Hooks::hasAction('priority_action'));
    }

    public function testHasFilterWithDifferentPriorities() {
        // Add filters with different priorities
        Dj_App_Hooks::addFilter('priority_filter', 'Dj_App_Hooks_Test::staticTestMethod', 10);
        Dj_App_Hooks::addFilter('priority_filter', 'Dj_App_Hooks_Test::staticStringMethod', 20);
        
        // Should return true regardless of priority
        $this->assertTrue(Dj_App_Hooks::hasFilter('priority_filter'));
        
        // Clean up
        $is_priority_10_filter_removed = Dj_App_Hooks::removeFilter('priority_filter', 'Dj_App_Hooks_Test::staticTestMethod', 10);
        $is_priority_20_filter_removed = Dj_App_Hooks::removeFilter('priority_filter', 'Dj_App_Hooks_Test::staticStringMethod', 20);

        $this->assertTrue($is_priority_10_filter_removed, 'the priority 10 callback was removed');
        $this->assertTrue($is_priority_20_filter_removed, 'the priority 20 callback was removed');
        
        // Should now return false
        $this->assertFalse(Dj_App_Hooks::hasFilter('priority_filter'));
    }

    public function testHasActionEdgeCases() {
        // Test with empty string
        $this->assertFalse(Dj_App_Hooks::hasAction(''));
        
        // Test with null (should be converted to string)
        $this->assertFalse(Dj_App_Hooks::hasAction(null));
        
        // Test with numeric hook name
        Dj_App_Hooks::addAction('123', [$this, 'sampleAction']);
        $this->assertTrue(Dj_App_Hooks::hasAction('123'));
        
        // Clean up
        $is_numeric_named_action_removed = Dj_App_Hooks::removeAction('123', [$this, 'sampleAction']);

        $this->assertTrue($is_numeric_named_action_removed, 'the numeric-named action was removed');
    }

    public function testHasFilterEdgeCases() {
        // Test with empty string
        $this->assertFalse(Dj_App_Hooks::hasFilter(''));
        
        // Test with null (should be converted to string)
        $this->assertFalse(Dj_App_Hooks::hasFilter(null));
        
        // Test with numeric hook name
        Dj_App_Hooks::addFilter('456', 'Dj_App_Hooks_Test::staticTestMethod');
        $this->assertTrue(Dj_App_Hooks::hasFilter('456'));
        
        // Clean up
        $is_numeric_named_filter_removed = Dj_App_Hooks::removeFilter('456', 'Dj_App_Hooks_Test::staticTestMethod');

        $this->assertTrue($is_numeric_named_filter_removed, 'the numeric-named filter was removed');
    }

    public function testHasHook() {
        $this->assertFalse(Dj_App_Hooks::hasHook('non_existent_hook'));

        // Add an action
        Dj_App_Hooks::addAction('test_has_hook', [$this, 'sampleAction']);

        $this->assertTrue(Dj_App_Hooks::hasHook('test_has_hook'));
        
        // Clean up action
        $is_action_removed = Dj_App_Hooks::removeAction('test_has_hook', [$this, 'sampleAction']);

        $this->assertTrue($is_action_removed, 'the action was removed');
        
        // Add a filter
        Dj_App_Hooks::addFilter('test_has_hook', 'Dj_App_Hooks_Test::staticTestMethod');

        $this->assertTrue(Dj_App_Hooks::hasHook('test_has_hook'));
        
        // Clean up filter
        $is_filter_removed = Dj_App_Hooks::removeFilter('test_has_hook', 'Dj_App_Hooks_Test::staticTestMethod');

        $this->assertTrue($is_filter_removed, 'the filter was there to remove');
        
        // Verify cleanup worked
        $this->assertFalse(Dj_App_Hooks::hasHook('test_has_hook'));
    }

    public function testHasHookWithBothActionAndFilter() {
        // Add both action and filter to the same hook name
        Dj_App_Hooks::addAction('dual_hook', [$this, 'sampleAction']);
        Dj_App_Hooks::addFilter('dual_hook', 'Dj_App_Hooks_Test::staticTestMethod');
        
        // Should return true since both exist
        $this->assertTrue(Dj_App_Hooks::hasHook('dual_hook'));
        
        // Remove action, filter should still exist
        $is_action_side_removed = Dj_App_Hooks::removeAction('dual_hook', [$this, 'sampleAction']);

        $this->assertTrue($is_action_side_removed, 'the action side was removed');
        $this->assertTrue(Dj_App_Hooks::hasHook('dual_hook'));

        // Remove filter, nothing should exist
        $is_filter_side_removed = Dj_App_Hooks::removeFilter('dual_hook', 'Dj_App_Hooks_Test::staticTestMethod');

        $this->assertTrue($is_filter_side_removed, 'the filter side was removed');
        $this->assertFalse(Dj_App_Hooks::hasHook('dual_hook'));
    }

    public function testHasHookWithDifferentFormats() {
        // Add an action
        Dj_App_Hooks::addAction('format_test', [$this, 'sampleAction']);
        
        // Test with different hook name formats
        $this->assertTrue(Dj_App_Hooks::hasHook('FORMAT_TEST'));
        $this->assertTrue(Dj_App_Hooks::hasHook('format-test'));
        // Note: format.test becomes format/test, but we need to add it with the correct format first
        Dj_App_Hooks::addAction('format/test', [$this, 'sampleAction']);
        $this->assertTrue(Dj_App_Hooks::hasHook('format/test'));
        $is_slash_spelled_action_removed = Dj_App_Hooks::removeAction('format/test', [$this, 'sampleAction']);

        $this->assertTrue($is_slash_spelled_action_removed, 'the slash-spelled action was removed');

        // Clean up
        $is_underscore_spelled_action_removed = Dj_App_Hooks::removeAction('format_test', [$this, 'sampleAction']);

        $this->assertTrue($is_underscore_spelled_action_removed, 'the underscore-spelled action was removed');
    }

    public function testHasHookEdgeCases() {
        // Test with empty string
        $this->assertFalse(Dj_App_Hooks::hasHook(''));
        
        // Test with null
        $this->assertFalse(Dj_App_Hooks::hasHook(null));
        
        // Test with numeric hook name
        Dj_App_Hooks::addAction('789', [$this, 'sampleAction']);
        $this->assertTrue(Dj_App_Hooks::hasHook('789'));
        
        // Clean up
        $is_numeric_named_action_removed = Dj_App_Hooks::removeAction('789', [$this, 'sampleAction']);

        $this->assertTrue($is_numeric_named_action_removed, 'the numeric-named hook lost its action');
    }

    public function testHasHookPerformance() {
        // Test that hasHook is efficient and doesn't cause issues with many hooks
        for ($i = 0; $i < 10; $i++) {
            Dj_App_Hooks::addAction("perf_test_$i", [$this, 'sampleAction']);
        }
        
        // Check all hooks exist
        for ($i = 0; $i < 10; $i++) {
            $this->assertTrue(Dj_App_Hooks::hasHook("perf_test_$i"));
        }
        
        // Check non-existent hook
        $this->assertFalse(Dj_App_Hooks::hasHook('non_existent_perf_test'));
        
        // Clean up
        for ($i = 0; $i < 10; $i++) {
            $is_perf_test_action_removed = Dj_App_Hooks::removeAction("perf_test_$i", [$this, 'sampleAction']);

            $this->assertTrue($is_perf_test_action_removed, "perf_test_$i was removed");
        }
    }

    public function testFormatHookNameBasic()
    {
        // Test basic formatting - spaces are converted to /, case to lowercase
        $this->assertEquals('my/hook', Dj_App_Hooks::formatHookName('my hook'));
        $this->assertEquals('my/hook', Dj_App_Hooks::formatHookName('MY HOOK'));
        $this->assertEquals('my/hook', Dj_App_Hooks::formatHookName('My Hook'));
        $this->assertEquals('test/hook/name', Dj_App_Hooks::formatHookName('test hook name'));

        // Test with underscores (underscores are preserved)
        $this->assertEquals('my_hook', Dj_App_Hooks::formatHookName('my_hook'));
        $this->assertEquals('test_hook_name', Dj_App_Hooks::formatHookName('TEST_HOOK_NAME'));
    }

    public function testFormatHookNameLeadingTrailingJunk()
    {
        // Test leading junk removal (spaces, tabs, newlines, special chars)
        $this->assertEquals('my_hook', Dj_App_Hooks::formatHookName('   my_hook'));
        $this->assertEquals('123my_hook', Dj_App_Hooks::formatHookName('123my_hook'));
        $this->assertEquals('my_hook', Dj_App_Hooks::formatHookName('___my_hook'));
        $this->assertEquals('my_hook', Dj_App_Hooks::formatHookName('---my_hook'));
        $this->assertEquals('my_hook', Dj_App_Hooks::formatHookName(':::my_hook'));

        // Test trailing junk removal
        $this->assertEquals('my_hook', Dj_App_Hooks::formatHookName('my_hook   '));
        $this->assertEquals('my_hook123', Dj_App_Hooks::formatHookName('my_hook123'));
        $this->assertEquals('my_hook', Dj_App_Hooks::formatHookName('my_hook___'));
        $this->assertEquals('my_hook', Dj_App_Hooks::formatHookName('my_hook---'));

        // Test both leading and trailing (digits preserved)
        $this->assertEquals('123_my_hook_456', Dj_App_Hooks::formatHookName('123___my_hook___456'));
    }

    public function testFormatHookNameSeparatorNormalization()
    {
        // Spaces, colons, dots all normalize to /
        $this->assertEquals('app/core/hook', Dj_App_Hooks::formatHookName('app core hook'));
        $this->assertEquals('app/core/hook', Dj_App_Hooks::formatHookName('app:core:hook'));
        $this->assertEquals('app/core/hook', Dj_App_Hooks::formatHookName('app.core.hook'));
        $this->assertEquals('app/core/hook', Dj_App_Hooks::formatHookName('app : core . hook'));

        // Mixed separators
        $this->assertEquals('app/core/test/hook', Dj_App_Hooks::formatHookName('app.core:test hook'));
    }

    public function testFormatHookNameNonWordCharReplacement()
    {
        // Test non-word characters get replaced with underscore
        $this->assertEquals('my_hook_test', Dj_App_Hooks::formatHookName('my@hook#test'));
        $this->assertEquals('my_hook_test', Dj_App_Hooks::formatHookName('my!hook$test'));
        $this->assertEquals('my_hook_test', Dj_App_Hooks::formatHookName('my%hook^test'));
        $this->assertEquals('my_hook', Dj_App_Hooks::formatHookName('my&hook'));
    }

    public function testFormatHookNameDuplicateSeparatorCollapsing()
    {
        // Test duplicate underscores collapse
        $this->assertEquals('my_hook', Dj_App_Hooks::formatHookName('my___hook'));
        $this->assertEquals('my_hook_test', Dj_App_Hooks::formatHookName('my____hook____test'));

        // Test duplicate slashes collapse
        $this->assertEquals('app/core/hook', Dj_App_Hooks::formatHookName('app///core///hook'));

        // Test mixed duplicate separators
        $this->assertEquals('app/core_hook', Dj_App_Hooks::formatHookName('app///core___hook'));
    }

    public function testFormatHookNamePluralization()
    {
        // Pluralization now works: /plugins/ -> /plugin/, /themes/ -> /theme/, etc.
        // It runs after dots/dashes are converted to /

        // With dots (converted to slashes) - pluralization works
        $this->assertEquals('app/plugin/my_plugin/action', Dj_App_Hooks::formatHookName('app.plugins.my-plugin.action'));
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName('app.plugins.test'));
        $this->assertEquals('app/theme/my_theme/action', Dj_App_Hooks::formatHookName('app.themes.my-theme.action'));
        $this->assertEquals('app/theme/setup', Dj_App_Hooks::formatHookName('app.themes.setup'));

        // Test all plural forms
        $this->assertEquals('app/page/render', Dj_App_Hooks::formatHookName('app.pages.render'));
        $this->assertEquals('app/app/init', Dj_App_Hooks::formatHookName('app.apps.init'));

        // With dashes - converted to underscores, so no slashes for pluralization to match
        $this->assertEquals('app_plugins_my_plugin_action', Dj_App_Hooks::formatHookName('app-plugins-my-plugin-action'));
        $this->assertEquals('app_themes_test', Dj_App_Hooks::formatHookName('app-themes-test'));

        // Test that 's' is preserved when NOT in /word/ pattern
        $this->assertEquals('apps_test', Dj_App_Hooks::formatHookName('apps_test'));
        $this->assertEquals('test/apps', Dj_App_Hooks::formatHookName('test.apps'));
        $this->assertEquals('status_check', Dj_App_Hooks::formatHookName('status_check'));
    }

    public function testFormatHookNameEdgeCases()
    {
        // Test empty string
        $this->assertEquals('', Dj_App_Hooks::formatHookName(''));

        // Test only special characters
        $this->assertEquals('', Dj_App_Hooks::formatHookName('!!!@@@###'));
        $this->assertEquals('', Dj_App_Hooks::formatHookName('...:::///'));

        // Test only numbers (digits are preserved as valid hook content)
        $this->assertEquals('123456', Dj_App_Hooks::formatHookName('123456'));

        // Test single character
        $this->assertEquals('a', Dj_App_Hooks::formatHookName('a'));
        $this->assertEquals('z', Dj_App_Hooks::formatHookName('Z'));

        // Test very long hook name (100 char limit)
        $long_hook = str_repeat('test_hook_', 20); // 200 chars
        $result = Dj_App_Hooks::formatHookName($long_hook);
        $this->assertLessThanOrEqual(100, strlen($result));
    }

    public function testFormatHookNameRealWorldExamples()
    {
        // Test typical WordPress-style hooks with pluralization
        $this->assertEquals('app/core/init', Dj_App_Hooks::formatHookName('app.core.init'));
        $this->assertEquals('app/plugin/loaded', Dj_App_Hooks::formatHookName('app.plugins.loaded'));
        $this->assertEquals('app/theme/setup', Dj_App_Hooks::formatHookName('app.themes.setup'));

        // Test hooks with dashes (common in theme/plugin names)
        $this->assertEquals('app/plugin/my_plugin/action', Dj_App_Hooks::formatHookName('app.plugins.my-plugin.action'));
        $this->assertEquals('app/theme/my_theme/hook', Dj_App_Hooks::formatHookName('app.themes.my-theme.hook'));

        // Test mixed formats
        $this->assertEquals('app/page/content/render', Dj_App_Hooks::formatHookName('APP.PAGE.CONTENT.RENDER'));
        $this->assertEquals('app/core/theme/loaded', Dj_App_Hooks::formatHookName('app:core:theme:loaded'));
    }

    public function testFormatHookNamePreservesStructure()
    {
        // Test that valid hook names are properly formatted
        $this->assertEquals('app/plugin/test_action', Dj_App_Hooks::formatHookName('app.plugin.test_action'));
        $this->assertEquals('app/core/my_hook', Dj_App_Hooks::formatHookName('app.core.my_hook'));

        // Test underscores in hook names are preserved (not converted to slash)
        $this->assertEquals('my_custom_hook', Dj_App_Hooks::formatHookName('my_custom_hook'));
        $this->assertEquals('test_hook_name', Dj_App_Hooks::formatHookName('test_hook_name'));
    }

    public function testFormatHookNameComplexCases()
    {
        // Test complex real-world scenarios with pluralization
        $this->assertEquals('app/plugin/my_plugin/filter/pre_set_property',
            Dj_App_Hooks::formatHookName('app.plugins.my-plugin.filter.pre_set_property'));

        $this->assertEquals('123app/page/full_content',
            Dj_App_Hooks::formatHookName('  123app.page.full_content___  '));

        $this->assertEquals('app/theme/current_theme_dir',
            Dj_App_Hooks::formatHookName('APP.THEMES.CURRENT-THEME-DIR'));

        // Test with multiple consecutive special chars
        $this->assertEquals('my_hook_test',
            Dj_App_Hooks::formatHookName('my@@@hook###test'));
    }

    public function testIsHookBasicMatching() {
        // Test exact match
        $this->assertTrue(Dj_App_Hooks::isHook('app/core/init', 'app/core/init'));
        $this->assertTrue(Dj_App_Hooks::isHook('my_hook', 'my_hook'));

        // Test non-matching hooks
        $this->assertFalse(Dj_App_Hooks::isHook('app/core/init', 'app/core/shutdown'));
        $this->assertFalse(Dj_App_Hooks::isHook('my_hook', 'other_hook'));
    }

    public function testIsHookDifferentFormats() {
        // Test that different formats normalize to the same hook
        // Dots become slashes
        $this->assertTrue(Dj_App_Hooks::isHook('app/core/init', 'app.core.init'));
        $this->assertTrue(Dj_App_Hooks::isHook('app.core.init', 'app/core/init'));

        // Colons become slashes
        $this->assertTrue(Dj_App_Hooks::isHook('app/core/init', 'app:core:init'));
        $this->assertTrue(Dj_App_Hooks::isHook('app:core:init', 'app.core.init'));

        // Spaces become slashes
        $this->assertTrue(Dj_App_Hooks::isHook('app/core/init', 'app core init'));

        // Mixed formats
        $this->assertTrue(Dj_App_Hooks::isHook('app.core:init', 'app/core/init'));
    }

    public function testIsHookCaseInsensitive() {
        // Test case insensitivity
        $this->assertTrue(Dj_App_Hooks::isHook('APP/CORE/INIT', 'app/core/init'));
        $this->assertTrue(Dj_App_Hooks::isHook('app/core/init', 'APP/CORE/INIT'));
        $this->assertTrue(Dj_App_Hooks::isHook('App.Core.Init', 'app/core/init'));
        $this->assertTrue(Dj_App_Hooks::isHook('MY_HOOK', 'my_hook'));
    }

    public function testIsHookWithPluralization() {
        // Test pluralization normalization: plugins -> plugin, themes -> theme
        $this->assertTrue(Dj_App_Hooks::isHook('app/plugins/test', 'app.plugin.test'));
        $this->assertTrue(Dj_App_Hooks::isHook('app.plugin.test', 'app/plugins/test'));
        $this->assertTrue(Dj_App_Hooks::isHook('app/themes/setup', 'app.theme.setup'));
        $this->assertTrue(Dj_App_Hooks::isHook('app.pages.render', 'app/page/render'));
    }

    public function testIsHookEmptyValues() {
        // Test empty hook returns false
        $this->assertFalse(Dj_App_Hooks::isHook('', 'app/core/init'));
        $this->assertFalse(Dj_App_Hooks::isHook('app/core/init', ''));
        $this->assertFalse(Dj_App_Hooks::isHook('', ''));

        // Test null values return false
        $this->assertFalse(Dj_App_Hooks::isHook(null, 'app/core/init'));
        $this->assertFalse(Dj_App_Hooks::isHook('app/core/init', null));
        $this->assertFalse(Dj_App_Hooks::isHook(null, null));
    }

    public function testIsHookWithLeadingTrailingJunk() {
        // Test that leading/trailing junk is stripped before comparison
        $this->assertTrue(Dj_App_Hooks::isHook('  app/core/init  ', 'app/core/init'));
        $this->assertTrue(Dj_App_Hooks::isHook('app/core/init', '___app/core/init___'));
        $this->assertFalse(Dj_App_Hooks::isHook('123app/core/init456', 'app/core/init'));
        $this->assertTrue(Dj_App_Hooks::isHook('123app/core/init456', '123app/core/init456'));
        $this->assertTrue(Dj_App_Hooks::isHook('---app/core/init---', 'app/core/init'));
    }

    public function testIsHookWithSpecialCharacters() {
        // Test hooks with dashes (converted to underscores)
        $this->assertTrue(Dj_App_Hooks::isHook('my-hook-name', 'my_hook_name'));
        $this->assertTrue(Dj_App_Hooks::isHook('app.plugins.my-plugin.action', 'app/plugin/my_plugin/action'));
    }

    public function testIsHookRealWorldExamples() {
        // Test real-world hook comparison scenarios (like the original use case)
        $hook = 'qs_app/chats/messages/action/insert';
        $expected = 'qs_app/chats/messages/action/insert';

        $this->assertTrue(Dj_App_Hooks::isHook($hook, $expected));

        // Test with dot notation expected hook
        $this->assertTrue(Dj_App_Hooks::isHook($hook, 'qs_app.chats.messages.action.insert'));

        // Test with different hooks
        $this->assertFalse(Dj_App_Hooks::isHook($hook, 'qs_app/chats/messages/action/update'));
        $this->assertFalse(Dj_App_Hooks::isHook($hook, 'qs_app/chats/messages/action/delete'));

        // Test plugin hooks
        $this->assertTrue(Dj_App_Hooks::isHook(
            'app/plugin/static_content/post_loaded',
            'app.plugins.static-content.post-loaded'
        ));

        // Test theme hooks
        $this->assertTrue(Dj_App_Hooks::isHook(
            'app/theme/my_theme/setup',
            'app.themes.my-theme.setup'
        ));
    }

    public function testIsHookCallbackScenario() {
        // Simulate the callback scenario where $hook is passed as parameter
        $callback_hook = 'app/plugin/test/action';

        // Check if we're in the right hook
        $this->assertTrue(Dj_App_Hooks::isHook($callback_hook, 'app.plugin.test.action'));

        // Check we're not in a different hook
        $this->assertFalse(Dj_App_Hooks::isHook($callback_hook, 'app.plugin.other.action'));
    }

    public function testIsHookEdgeCases() {
        // Test hooks that are similar but different
        $this->assertFalse(Dj_App_Hooks::isHook('app/core', 'app/core/init'));
        $this->assertFalse(Dj_App_Hooks::isHook('app/core/init', 'app/core'));
        $this->assertFalse(Dj_App_Hooks::isHook('app/core/init/extra', 'app/core/init'));

        // Test single word hooks
        $this->assertTrue(Dj_App_Hooks::isHook('init', 'init'));
        $this->assertTrue(Dj_App_Hooks::isHook('INIT', 'init'));
        $this->assertFalse(Dj_App_Hooks::isHook('init', 'shutdown'));

        // Test numeric components
        $this->assertTrue(Dj_App_Hooks::isHook('app/v2/api', 'app.v2.api'));
    }

    public function testFormatHookNameSlashSeparator()
    {
        // Forward slash is a valid separator and passes through unchanged
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName('app/plugin/test'));
        $this->assertEquals('app/core/init', Dj_App_Hooks::formatHookName('app/core/init'));

        // Double slashes collapse to single
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName('app//plugin//test'));
        $this->assertEquals('app/core/hook', Dj_App_Hooks::formatHookName('app///core///hook'));

        // Leading and trailing slashes are trimmed
        $this->assertEquals('app/core/init', Dj_App_Hooks::formatHookName('/app/core/init'));
        $this->assertEquals('app/core/init', Dj_App_Hooks::formatHookName('app/core/init/'));
        $this->assertEquals('app/core/init', Dj_App_Hooks::formatHookName('/app/core/init/'));
        $this->assertEquals('app/core/init', Dj_App_Hooks::formatHookName('///app/core/init///'));
    }

    public function testFormatHookNameDotSeparator()
    {
        // Dots normalize to /
        $this->assertEquals('app/plugin/simple_newsletter/verify_form_end',
            Dj_App_Hooks::formatHookName('app.plugin.simple_newsletter.verify_form_end'));

        $this->assertEquals('app/plugin/simple_newsletter/verify_form_start',
            Dj_App_Hooks::formatHookName('app.plugin.simple_newsletter.verify_form_start'));

        $this->assertEquals('app/plugin/simple_newsletter/form_start',
            Dj_App_Hooks::formatHookName('app.plugin.simple_newsletter.form_start'));

        $this->assertEquals('app/plugin/simple_newsletter/form_end',
            Dj_App_Hooks::formatHookName('app.plugin.simple_newsletter.form_end'));

        $this->assertEquals('app/plugin/simple_newsletter/data',
            Dj_App_Hooks::formatHookName('app.plugin.simple_newsletter.data'));

        $this->assertEquals('app/plugin/simple_newsletter/verification_email',
            Dj_App_Hooks::formatHookName('app.plugin.simple_newsletter.verification_email'));
    }

    public function testFormatHookNameMixedSeparators()
    {
        // All separator styles produce the same canonical / output
        $this->assertEquals('app/plugin/test/action',
            Dj_App_Hooks::formatHookName('app.plugin.test.action'));

        $this->assertEquals('app/plugin/test/action',
            Dj_App_Hooks::formatHookName('app/plugin/test/action'));

        $this->assertEquals('app/plugin/test/action',
            Dj_App_Hooks::formatHookName('app.plugin/test.action'));

        $this->assertEquals('app/plugin/test/action',
            Dj_App_Hooks::formatHookName('app/plugin.test/action'));

        // Slash + dot adjacent normalizes properly
        $this->assertEquals('app/plugin/test',
            Dj_App_Hooks::formatHookName('app/.plugin./test'));
    }

    public function testFormatHookNameSpacesAroundSeparators()
    {
        // Spaces around slashes
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName('app / plugin / test'));
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName('app /plugin/ test'));

        // Spaces around dots
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName('app . plugin . test'));
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName('app .plugin. test'));

        // Leading and trailing spaces
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName('  app/plugin/test  '));
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName('  app.plugin.test  '));

        // Tabs and newlines around separators
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName("app\t.\tplugin\t.\ttest"));
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName("app\n.\nplugin\n.\ntest"));

        // Mixed spaces and separators
        $this->assertEquals('app/plugin/simple_newsletter/data',
            Dj_App_Hooks::formatHookName(' app . plugin . simple_newsletter . data '));
    }

    public function testHookRegistrationWithSlashNames()
    {
        // Register with / separator
        Dj_App_Hooks::addFilter('app/plugin/slash_test', 'Dj_App_Hooks_Test::staticTestMethod');
        $this->assertTrue(Dj_App_Hooks::hasFilter('app/plugin/slash_test'));

        // Same hook accessed via dot notation
        $this->assertTrue(Dj_App_Hooks::hasFilter('app.plugin.slash_test'));

        $res = Dj_App_Hooks::applyFilter('app.plugin.slash_test', 'hello');
        $this->assertEquals('hello_processed', $res);

        $is_slash_registered_filter_removed = Dj_App_Hooks::removeFilter('app/plugin/slash_test', 'Dj_App_Hooks_Test::staticTestMethod');

        $this->assertTrue($is_slash_registered_filter_removed, 'the slash spelling removed the dot-registered filter');
    }

    public function testHookRegistrationWithDotNames()
    {
        // Register with . separator
        Dj_App_Hooks::addFilter('app.plugin.dot_test', 'Dj_App_Hooks_Test::staticTestMethod');
        $this->assertTrue(Dj_App_Hooks::hasFilter('app.plugin.dot_test'));

        // Same hook accessed via slash notation
        $this->assertTrue(Dj_App_Hooks::hasFilter('app/plugin/dot_test'));

        $res = Dj_App_Hooks::applyFilter('app/plugin/dot_test', 'world');
        $this->assertEquals('world_processed', $res);

        $is_dot_registered_filter_removed = Dj_App_Hooks::removeFilter('app.plugin.dot_test', 'Dj_App_Hooks_Test::staticTestMethod');

        $this->assertTrue($is_dot_registered_filter_removed, 'the dot spelling removed the slash-registered filter');
    }

    public function testFormatHookNameMessyInput()
    {
        // Messy slashes
        $this->assertEquals('app/plugin/test',
            Dj_App_Hooks::formatHookName('/ // / app / plugin / test ///'));

        // Leading/trailing dots
        $this->assertEquals('app/plugin/test',
            Dj_App_Hooks::formatHookName('...app.plugin.test...'));

        // Double dots
        $this->assertEquals('app/plugin/test',
            Dj_App_Hooks::formatHookName('app..plugin..test'));

        // Mixed dots and slashes junk
        $this->assertEquals('app/plugin/test',
            Dj_App_Hooks::formatHookName('...///app...plugin///test...///'));

        // Spaces + slashes + dots mixed
        $this->assertEquals('app/plugin/test',
            Dj_App_Hooks::formatHookName('  / . app . / plugin / . test .  /  '));

        // Tabs and newlines with slashes
        $this->assertEquals('app/plugin/test',
            Dj_App_Hooks::formatHookName("\t/\tapp\t/\tplugin\t/\ttest\t/\t"));

        // Just dots and slashes = empty
        $this->assertEquals('',
            Dj_App_Hooks::formatHookName('...///...'));

        // Realistic messy newsletter hook
        $this->assertEquals('app/plugin/simple_newsletter/data',
            Dj_App_Hooks::formatHookName('  /app.plugin.simple_newsletter.data/  '));

        // Colons mixed with dots and slashes
        $this->assertEquals('app/plugin/test',
            Dj_App_Hooks::formatHookName('::.app::plugin..:test.::'));

        // Digits preserved with separators
        $this->assertEquals('123/app/plugin/test/456',
            Dj_App_Hooks::formatHookName('123/app.plugin.test/456'));

        // Dashes between segments become underscores
        $this->assertEquals('app/plugin/my_cool_plugin/action',
            Dj_App_Hooks::formatHookName('app.plugin.my-cool-plugin.action'));
    }

    public function testFormatHookNameDigitsPreserved()
    {
        // Digits at edges are preserved
        $this->assertEquals('123/app/plugin/test', Dj_App_Hooks::formatHookName('123.app.plugin.test'));
        $this->assertEquals('app/plugin/test/456', Dj_App_Hooks::formatHookName('app.plugin.test.456'));
        $this->assertEquals('app/v2/api', Dj_App_Hooks::formatHookName('app.v2.api'));
        $this->assertEquals('app/error/404', Dj_App_Hooks::formatHookName('app.error.404'));
        $this->assertEquals('app/plugin/test/2', Dj_App_Hooks::formatHookName('app/plugin/test/2'));

        // Pure numbers
        $this->assertEquals('123', Dj_App_Hooks::formatHookName('123'));
        $this->assertEquals('42', Dj_App_Hooks::formatHookName('  42  '));
    }

    public function testFormatHookNameColonHandling()
    {
        // Colons normalize to / and trim from edges
        $this->assertEquals('app/core/hook', Dj_App_Hooks::formatHookName(':::app:core:hook:::'));
        $this->assertEquals('app/core/hook', Dj_App_Hooks::formatHookName(':app:core:hook:'));

        // Colons mixed with dots and slashes
        $this->assertEquals('app/core/hook', Dj_App_Hooks::formatHookName('app:core.hook'));
        $this->assertEquals('app/core/hook', Dj_App_Hooks::formatHookName('app:core/hook'));
    }

    public function testFormatHookNameDashHandling()
    {
        // Dashes become underscores (non-word char)
        $this->assertEquals('my_cool_plugin', Dj_App_Hooks::formatHookName('my-cool-plugin'));
        $this->assertEquals('app/plugin/my_theme/setup', Dj_App_Hooks::formatHookName('app.plugin.my-theme.setup'));

        // Leading/trailing dashes trimmed
        $this->assertEquals('my_hook', Dj_App_Hooks::formatHookName('---my_hook---'));

        // Multiple dashes collapse
        $this->assertEquals('my_hook', Dj_App_Hooks::formatHookName('my---hook'));
    }

    public function testFormatHookNameSpecialCharCombinations()
    {
        // @ # $ % ^ & all become _ — '*' is kept, it is the wildcard token
        $this->assertEquals('app_hook', Dj_App_Hooks::formatHookName('app@hook'));
        $this->assertEquals('app_hook', Dj_App_Hooks::formatHookName('app#hook'));
        $this->assertEquals('app_hook', Dj_App_Hooks::formatHookName('app$hook'));
        $this->assertEquals('app_hook', Dj_App_Hooks::formatHookName('app%hook'));
        $this->assertEquals('app_hook', Dj_App_Hooks::formatHookName('app^hook'));
        $this->assertEquals('app_hook', Dj_App_Hooks::formatHookName('app&hook'));

        // Multiple special chars collapse to single _
        $this->assertEquals('app_hook', Dj_App_Hooks::formatHookName('app@#$%hook'));

        // Special chars at edges get trimmed
        $this->assertEquals('app_hook', Dj_App_Hooks::formatHookName('!!!app_hook!!!'));
    }

    public function testFormatHookNameWhitespaceVariations()
    {
        // Tabs
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName("\tapp\tplugin\ttest\t"));

        // Newlines
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName("\napp\nplugin\ntest\n"));

        // Carriage returns
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName("\rapp\rplugin\rtest\r"));

        // Mixed whitespace
        $this->assertEquals('app/plugin/test', Dj_App_Hooks::formatHookName(" \t\n app \t\n plugin \t\n test \t\n "));
    }

    public function sampleAction() {

    }

    public static function staticTestMethod($value, $params = [], $hook_name = '') {
        $filtered = $value . '_processed';

        return $filtered;
    }

    public static function staticStringMethod($value, $params = [], $hook_name = '') {
        return strlen($value);
    }

    // ============================================================
    // Deferred Action Tests
    // ============================================================

    public static $deferred_call_log = [];

    protected function tearDown(): void {
        // Full reset between deferred-action tests so static state from one test
        // doesn't leak into the next. The setters default to [] = clear/reset.
        self::$deferred_call_log = [];
        self::$order_call_log = [];
        self::$captured_warnings = [];
        self::$pattern_call_log = [];
        Dj_App_Hooks::setDeferredActionsData();
        Dj_App_Hooks::setDeferredActions();
        Dj_App_Hooks::setActions();
        Dj_App_Hooks::setNotices();
        Dj_App_Hooks::setDisabledFilters();
        Dj_App_Hooks::setDisabledActions();
        Dj_App_Hooks::setDisabledDeferredActions();
    }

    /**
     * Simulates what PHP's shutdown function does in the bootstrap (registered via
     * register_shutdown_function in index.php). Single entry point: runShutdownHooks()
     * fires 'app/shutdown' listeners, drains them, then drains the deferred queue.
     */
    private function simulateShutdown() {
        Dj_App_Hooks::runShutdownHooks();
    }

    public static $recursion_runs = 0;

    public static function reapplySameFilter($cur_val, $params = []) {
        self::$recursion_runs++;

        $filtered = Dj_App_Hooks::applyFilter('app/test/recursion/value', $cur_val);

        return $filtered;
    }

    public static function refireSameAction($params = []) {
        self::$recursion_runs++;

        Dj_App_Hooks::doAction('app/test/recursion/fire');
    }

    public static function reapplyBoundedFilter($cur_val, $params = []) {
        self::$recursion_runs++;

        if (self::$recursion_runs > 3) {
            return $cur_val;
        }

        $nested_val = $cur_val . '+';
        $filtered = Dj_App_Hooks::applyFilter('app/test/recursion/bounded', $nested_val);

        return $filtered;
    }

    public static function deferredCallback($params, $hook = '') {
        self::$deferred_call_log[] = [
            'params' => $params,
            'hook' => $hook,
        ];
    }

    public static function deferredCallbackB($params, $hook = '') {
        self::$deferred_call_log[] = [
            'params' => $params,
            'hook' => $hook,
            'tag' => 'B',
        ];
    }

    public function testAddDeferredActionDoesNotRunImmediately() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.no_run_yet', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        // Hook hasn't fired yet — nothing should have run
        $this->assertEmpty(self::$deferred_call_log);
    }

    public function testDeferredActionQueuesOnTriggerHook() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.trigger', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $params = [ 'msg' => 'hello', 'id' => 42, ];
        Dj_App_Hooks::doAction('app.test.deferred.trigger', $params);

        // Trigger fired but app/shutdown hasn't — callback should NOT have run yet
        $this->assertEmpty(self::$deferred_call_log);
    }

    public function testDeferredActionRunsOnShutdownHook() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.runs', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $trigger_params = [ 'msg' => 'hello', 'id' => 42, ];
        Dj_App_Hooks::doAction('app.test.deferred.runs', $trigger_params);

        // Simulate bootstrap firing app/shutdown + draining deferred queue
        $this->simulateShutdown();

        $this->assertCount(1, self::$deferred_call_log);
        $this->assertEquals($trigger_params, self::$deferred_call_log[0]['params']);
    }

    public function testDeferredActionPreservesOriginalParams() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.preserves_params', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $expected_params = [
            'chat_id' => 5,
            'sender' => 'alice',
            'message' => 'hi there',
        ];
        Dj_App_Hooks::doAction('app.test.deferred.preserves_params', $expected_params);
        $this->simulateShutdown();

        $this->assertCount(1, self::$deferred_call_log);
        $this->assertEquals($expected_params, self::$deferred_call_log[0]['params']);
    }

    public function testMultipleDeferredCallbacksOnSameTrigger() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.multi', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);
        Dj_App_Hooks::addDeferredAction('app.test.deferred.multi', ['Dj_App_Hooks_Test', 'deferredCallbackB'], 50);

        $params = [ 'data' => 'test', ];
        Dj_App_Hooks::doAction('app.test.deferred.multi', $params);
        $this->simulateShutdown();

        // Both callbacks should have run with the same params
        $this->assertCount(2, self::$deferred_call_log);
        $this->assertEquals($params, self::$deferred_call_log[0]['params']);
        $this->assertEquals($params, self::$deferred_call_log[1]['params']);
    }

    public function testMultipleTriggersInSameRequest() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.trig_a', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);
        Dj_App_Hooks::addDeferredAction('app.test.deferred.trig_b', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $params_a = [ 'from' => 'A', ];
        $params_b = [ 'from' => 'B', ];
        Dj_App_Hooks::doAction('app.test.deferred.trig_a', $params_a);
        Dj_App_Hooks::doAction('app.test.deferred.trig_b', $params_b);
        $this->simulateShutdown();

        // Each callback should have its own captured params
        $this->assertCount(2, self::$deferred_call_log);
        $this->assertEquals('A', self::$deferred_call_log[0]['params']['from']);
        $this->assertEquals('B', self::$deferred_call_log[1]['params']['from']);
    }

    public function testTriggerHookFiredMultipleTimes() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.repeat', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $params_first = [ 'n' => 1, ];
        $params_second = [ 'n' => 2, ];
        Dj_App_Hooks::doAction('app.test.deferred.repeat', $params_first);
        Dj_App_Hooks::doAction('app.test.deferred.repeat', $params_second);
        $this->simulateShutdown();

        // Each fire should queue a separate item
        $this->assertCount(2, self::$deferred_call_log);
        $this->assertEquals(1, self::$deferred_call_log[0]['params']['n']);
        $this->assertEquals(2, self::$deferred_call_log[1]['params']['n']);
    }

    public function testDeferredActionWithoutTriggerDoesNothing() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.never_fires', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        // Trigger hook never fires — only shutdown
        Dj_App_Hooks::doAction('app/shutdown');

        $this->assertEmpty(self::$deferred_call_log);
    }

    // ============================================================
    // Shutdown Action Tests (addShutdownAction)
    // ============================================================

    public function testShutdownActionDoesNotRunBeforeShutdown() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addShutdownAction(['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        // Registered, but shutdown hasn't fired — nothing should have run.
        $this->assertEmpty(self::$deferred_call_log);
    }

    public function testShutdownActionRunsOnShutdownWithoutAnyTrigger() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addShutdownAction(['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        // No doAction trigger at all — unlike a deferred action, a shutdown action runs
        // on shutdown by itself (the whole point: no synthetic firing hook needed).
        $this->simulateShutdown();

        $this->assertCount(1, self::$deferred_call_log);
    }

    public static $shutdown_ctx_log = [];

    public static function recordShutdownCtx($ctx = []) {
        self::$shutdown_ctx_log[] = $ctx;
    }

    /**
     * Pins what a shutdown listener learns about the request: the request's own Result, whatever
     * was marked on it, and the response code, with a code of 400 or more turning it false. The
     * Result and the code are put back afterwards, since the request object lives for the run.
     */
    public function testShutdownActionGetsTheRequestResult() {
        $req_obj = Dj_App_Request::getInstance();
        $response_res_obj = $req_obj->getResult();
        self::$shutdown_ctx_log = [];

        try {
            $response_res_obj->status(true);
            $req_obj->setResponseCode(204);
            Dj_App_Hooks::addShutdownAction(['Dj_App_Hooks_Test', 'recordShutdownCtx'], 50);
            $this->simulateShutdown();
            $success_ctx = self::$shutdown_ctx_log[0];
            $success_status = $success_ctx['res_obj']->status();

            $response_res_obj->status(false);
            Dj_App_Hooks::addShutdownAction(['Dj_App_Hooks_Test', 'recordShutdownCtx'], 50);
            $this->simulateShutdown();
            $marked_status = self::$shutdown_ctx_log[1]['res_obj']->status();

            $response_res_obj->status(true);
            $req_obj->setResponseCode(500);
            Dj_App_Hooks::addShutdownAction(['Dj_App_Hooks_Test', 'recordShutdownCtx'], 50);
            $this->simulateShutdown();
            $error_ctx = self::$shutdown_ctx_log[2];
            $error_status = $error_ctx['res_obj']->status();
        } finally {
            $response_res_obj->status(true);
            $req_obj->setResponseCode(204);
        }

        $this->assertSame($response_res_obj, $success_ctx['res_obj'], 'the request\'s own Result');
        $this->assertTrue($success_status);
        $this->assertSame(204, $success_ctx['http_code']);
        $this->assertFalse($marked_status, 'a failure marked on the Result reaches the listener');
        $this->assertFalse($error_status, 'an error code turns the Result false');
        $this->assertSame(500, $error_ctx['http_code']);
    }

    public function testMultipleShutdownActionsAllRun() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addShutdownAction(['Dj_App_Hooks_Test', 'deferredCallback'], 50);
        Dj_App_Hooks::addShutdownAction(['Dj_App_Hooks_Test', 'deferredCallbackB'], 50);

        $this->simulateShutdown();

        $this->assertCount(2, self::$deferred_call_log);
    }

    public function testRemoveShutdownActionPreventsExecution() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addShutdownAction(['Dj_App_Hooks_Test', 'deferredCallback'], 50);
        $is_shutdown_action_removed = Dj_App_Hooks::removeShutdownAction(['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $this->assertTrue($is_shutdown_action_removed, 'the shutdown action was there to remove');

        $this->simulateShutdown();

        $this->assertEmpty(self::$deferred_call_log);
    }

    public function testGenericRemoveActionAlsoRemovesShutdownAction() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addShutdownAction(['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        // A shutdown action is a plain 'app/shutdown' action, so the generic removeAction works too.
        $is_shutdown_action_removed = Dj_App_Hooks::removeAction('app/shutdown', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $this->assertTrue($is_shutdown_action_removed, 'the generic removal reached the shutdown action');

        $this->simulateShutdown();

        $this->assertEmpty(self::$deferred_call_log);
    }

    // ============================================================
    // addDeferredAction / removeDeferredAction storage tests
    // ============================================================

    public function testAddDeferredActionStoresInBothActionsAndDeferredActions() {
        Dj_App_Hooks::addDeferredAction('app.test.deferred.store_both', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $actions = Dj_App_Hooks::getActions();
        $deferred = Dj_App_Hooks::getDeferredActions();

        // Stored in $actions (so doAction can detect+skip during normal pass)
        $this->assertArrayHasKey('app/test/deferred/store_both', $actions);
        $this->assertArrayHasKey(50, $actions['app/test/deferred/store_both']);

        // Stored in $deferred_actions (so doAction in DEFERRED mode reads it directly)
        $this->assertArrayHasKey('app/test/deferred/store_both', $deferred);
        $this->assertArrayHasKey(50, $deferred['app/test/deferred/store_both']);
    }

    public function testAddDeferredActionWithMultipleHooks() {
        self::$deferred_call_log = [];

        $hooks = [
            'app.test.deferred.multi_a',
            'app.test.deferred.multi_b',
            'app.test.deferred.multi_c',
        ];

        Dj_App_Hooks::addDeferredAction($hooks, ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $deferred = Dj_App_Hooks::getDeferredActions();

        // All three hooks should have the deferred entry
        $this->assertArrayHasKey('app/test/deferred/multi_a', $deferred);
        $this->assertArrayHasKey('app/test/deferred/multi_b', $deferred);
        $this->assertArrayHasKey('app/test/deferred/multi_c', $deferred);

        // Fire each hook with distinct params, then drain
        Dj_App_Hooks::doAction('app.test.deferred.multi_a', [ 'h' => 'a', ]);
        Dj_App_Hooks::doAction('app.test.deferred.multi_b', [ 'h' => 'b', ]);
        Dj_App_Hooks::doAction('app.test.deferred.multi_c', [ 'h' => 'c', ]);
        $this->simulateShutdown();

        $this->assertCount(3, self::$deferred_call_log);
        $this->assertEquals('a', self::$deferred_call_log[0]['params']['h']);
        $this->assertEquals('b', self::$deferred_call_log[1]['params']['h']);
        $this->assertEquals('c', self::$deferred_call_log[2]['params']['h']);
    }

    public function testRemoveDeferredActionClearsBothRegistries() {
        Dj_App_Hooks::addDeferredAction('app.test.deferred.remove_both', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        // Sanity check — both stores have it
        $actions_before = Dj_App_Hooks::getActions();
        $deferred_before = Dj_App_Hooks::getDeferredActions();
        $this->assertArrayHasKey('app/test/deferred/remove_both', $actions_before);
        $this->assertArrayHasKey('app/test/deferred/remove_both', $deferred_before);

        // Remove
        $is_deferred_action_removed = Dj_App_Hooks::removeDeferredAction('app.test.deferred.remove_both', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $this->assertTrue($is_deferred_action_removed, 'the deferred action was there to remove');

        // Both stores should be cleaned up (empty inner arrays get unset by removeAction)
        $actions_after = Dj_App_Hooks::getActions();
        $deferred_after = Dj_App_Hooks::getDeferredActions();
        $this->assertArrayNotHasKey('app/test/deferred/remove_both', $actions_after);
        $this->assertArrayNotHasKey('app/test/deferred/remove_both', $deferred_after);
    }

    public function testRemoveDeferredActionPreventsExecution() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.remove_prevents', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        // Remove BEFORE the trigger fires
        $is_deferred_action_removed = Dj_App_Hooks::removeDeferredAction('app.test.deferred.remove_prevents', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $this->assertTrue($is_deferred_action_removed, 'the deferred action was there to remove');

        // Now fire and drain — callback should NOT run
        Dj_App_Hooks::doAction('app.test.deferred.remove_prevents', [ 'msg' => 'should not run', ]);
        $this->simulateShutdown();

        $this->assertEmpty(self::$deferred_call_log);
    }

    public function testRemoveDeferredActionDoesNotAffectOtherCallbacksAtSameHook() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.remove_one', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);
        Dj_App_Hooks::addDeferredAction('app.test.deferred.remove_one', ['Dj_App_Hooks_Test', 'deferredCallbackB'], 50);

        // Remove only the first callback
        $is_deferred_action_removed = Dj_App_Hooks::removeDeferredAction('app.test.deferred.remove_one', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $this->assertTrue($is_deferred_action_removed, 'the named deferred action was removed');

        // Fire and drain — only deferredCallbackB should run
        Dj_App_Hooks::doAction('app.test.deferred.remove_one', [ 'msg' => 'one left', ]);
        $this->simulateShutdown();

        $this->assertCount(1, self::$deferred_call_log);
        $this->assertEquals('B', self::$deferred_call_log[0]['tag']);
    }

    public function testRemoveDeferredActionDoesNotAffectOtherHooks() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.iso_a', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);
        Dj_App_Hooks::addDeferredAction('app.test.deferred.iso_b', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        // Remove ONLY from iso_a
        $is_deferred_action_removed = Dj_App_Hooks::removeDeferredAction('app.test.deferred.iso_a', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $this->assertTrue($is_deferred_action_removed, 'only the first hook lost its deferred action');

        // Fire both hooks; only iso_b's deferred callback should run
        Dj_App_Hooks::doAction('app.test.deferred.iso_a', [ 'h' => 'a', ]);
        Dj_App_Hooks::doAction('app.test.deferred.iso_b', [ 'h' => 'b', ]);
        $this->simulateShutdown();

        $this->assertCount(1, self::$deferred_call_log);
        $this->assertEquals('b', self::$deferred_call_log[0]['params']['h']);
    }

    public function testRemoveDeferredActionAfterCaptureStillSkipsExecution() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.remove_after_cap', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        // Fire trigger — params get captured into $deferred_actions_data
        Dj_App_Hooks::doAction('app.test.deferred.remove_after_cap', [ 'msg' => 'captured', ]);

        // Now remove the deferred entry from $deferred_actions
        $is_deferred_action_removed = Dj_App_Hooks::removeDeferredAction('app.test.deferred.remove_after_cap', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $this->assertTrue($is_deferred_action_removed, 'the deferred action was removed after the queue filled');

        // Drain — the captured (hook, params) replays via doAction(DEFERRED), but the
        // entry is gone from $deferred_actions, so the loop has nothing to run
        $this->simulateShutdown();

        $this->assertEmpty(self::$deferred_call_log);
    }

    public function testRemoveDeferredActionReturnsTrueWhenFound() {
        Dj_App_Hooks::addDeferredAction('app.test.deferred.return_true', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $is_deferred_action_removed = Dj_App_Hooks::removeDeferredAction('app.test.deferred.return_true', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $this->assertTrue($is_deferred_action_removed);
    }

    public function testRemoveDeferredActionReturnsFalseWhenNotFound() {
        // Never registered
        $is_deferred_action_removed = Dj_App_Hooks::removeDeferredAction('app.test.deferred.never_added', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $this->assertFalse($is_deferred_action_removed);
    }

    // ============================================================
    // Mixed sync + deferred behavior tests
    // ============================================================

    public static function syncCallback($params, $hook = '') {
        self::$deferred_call_log[] = [
            'params' => $params,
            'hook' => $hook,
            'tag' => 'sync',
        ];
    }

    public function testSyncCallbacksRunInlineWhileDeferredCallbacksWaitForShutdown() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addAction('app.test.deferred.mixed', ['Dj_App_Hooks_Test', 'syncCallback'], 10);
        Dj_App_Hooks::addDeferredAction('app.test.deferred.mixed', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        Dj_App_Hooks::doAction('app.test.deferred.mixed', [ 'msg' => 'mixed', ]);

        // Sync ran inline, deferred has NOT yet
        $this->assertCount(1, self::$deferred_call_log);
        $this->assertEquals('sync', self::$deferred_call_log[0]['tag']);

        // After shutdown, deferred runs too
        $this->simulateShutdown();

        $this->assertCount(2, self::$deferred_call_log);
        $this->assertEquals('sync', self::$deferred_call_log[0]['tag']);
        $this->assertArrayNotHasKey('tag', self::$deferred_call_log[1]);
    }

    public function testDeferredCallbacksRunInPriorityOrderDuringDrain() {
        self::$deferred_call_log = [];

        // Add B first at higher priority (20), A second at lower priority (10)
        Dj_App_Hooks::addDeferredAction('app.test.deferred.priority', ['Dj_App_Hooks_Test', 'deferredCallbackB'], 20);
        Dj_App_Hooks::addDeferredAction('app.test.deferred.priority', ['Dj_App_Hooks_Test', 'deferredCallback'], 10);

        Dj_App_Hooks::doAction('app.test.deferred.priority', [ 'msg' => 'order', ]);
        $this->simulateShutdown();

        // Priority 10 (deferredCallback) should run before priority 20 (deferredCallbackB)
        $this->assertCount(2, self::$deferred_call_log);
        $this->assertArrayNotHasKey('tag', self::$deferred_call_log[0]); // deferredCallback — no tag
        $this->assertEquals('B', self::$deferred_call_log[1]['tag']);    // deferredCallbackB — tag B
    }

    public function testDeferredCallbackReceivesHookNameAsSecondArg() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.hook_arg', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        Dj_App_Hooks::doAction('app.test.deferred.hook_arg', [ 'msg' => 'x', ]);
        $this->simulateShutdown();

        $this->assertCount(1, self::$deferred_call_log);
        // The 2nd arg is the hook name. simulateShutdown calls doAction with the
        // formatted hook name (since that's what's stored in $deferred_actions_data).
        $this->assertEquals('app/test/deferred/hook_arg', self::$deferred_call_log[0]['hook']);
    }

    public function testSameCallbackDeferredOnHookANormalOnHookBStaysIsolated() {
        self::$deferred_call_log = [];

        // Same callback: deferred on hook A, normal on hook B
        Dj_App_Hooks::addDeferredAction('app.test.deferred.iso_def', ['Dj_App_Hooks_Test', 'syncCallback'], 50);
        Dj_App_Hooks::addAction('app.test.deferred.iso_norm', ['Dj_App_Hooks_Test', 'syncCallback'], 50);

        // Fire hook B (normal) — callback should run inline
        Dj_App_Hooks::doAction('app.test.deferred.iso_norm', [ 'h' => 'normal', ]);
        $this->assertCount(1, self::$deferred_call_log);
        $this->assertEquals('normal', self::$deferred_call_log[0]['params']['h']);

        // Fire hook A (deferred) — callback should NOT run yet
        Dj_App_Hooks::doAction('app.test.deferred.iso_def', [ 'h' => 'deferred', ]);
        $this->assertCount(1, self::$deferred_call_log); // still just the normal one

        // After shutdown, the deferred one fires too
        $this->simulateShutdown();
        $this->assertCount(2, self::$deferred_call_log);
        $this->assertEquals('deferred', self::$deferred_call_log[1]['params']['h']);
    }

    public function testDoActionDeferredModeReadsFromDeferredActions() {
        self::$deferred_call_log = [];

        // Mixed callbacks at the same hook
        Dj_App_Hooks::addAction('app.test.deferred.read_def', ['Dj_App_Hooks_Test', 'syncCallback'], 10);
        Dj_App_Hooks::addDeferredAction('app.test.deferred.read_def', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        // Call doAction directly with type=DEFERRED — should run ONLY the deferred one,
        // skipping the sync callback even though both are registered for this hook.
        $opts = [ 'type' => Dj_App_Hooks::ACTION_TYPE_DEFERRED, ];
        Dj_App_Hooks::doAction('app.test.deferred.read_def', [ 'msg' => 'deferred only', ], $opts);

        $this->assertCount(1, self::$deferred_call_log);
        $this->assertArrayNotHasKey('tag', self::$deferred_call_log[0]); // deferredCallback has no tag
    }

    public function testDoActionDeferredModeDoesNotCaptureForLaterDrain() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.no_recap', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        // Call doAction in DEFERRED mode directly — fires the callback once,
        // but should NOT enqueue another capture (otherwise infinite loop).
        $opts = [ 'type' => Dj_App_Hooks::ACTION_TYPE_DEFERRED, ];
        Dj_App_Hooks::doAction('app.test.deferred.no_recap', [ 'msg' => 'once', ], $opts);

        $this->assertCount(1, self::$deferred_call_log);

        // The deferred queue should still be empty (no capture happened)
        $this->assertEmpty(Dj_App_Hooks::getDeferredActionsData());

        // simulateShutdown should not re-fire the callback
        $this->simulateShutdown();
        $this->assertCount(1, self::$deferred_call_log);
    }

    public function testMultipleDeferredCallbacksAtDifferentPrioritiesSameHook() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addDeferredAction('app.test.deferred.prio_mix', ['Dj_App_Hooks_Test', 'deferredCallback'], 50);
        Dj_App_Hooks::addDeferredAction('app.test.deferred.prio_mix', ['Dj_App_Hooks_Test', 'deferredCallbackB'], 30);
        Dj_App_Hooks::addDeferredAction('app.test.deferred.prio_mix', ['Dj_App_Hooks_Test', 'syncCallback'], 10);

        Dj_App_Hooks::doAction('app.test.deferred.prio_mix', [ 'fire' => 1, ]);
        $this->simulateShutdown();

        // Priority order: 10 (sync), 30 (B), 50 (deferredCallback)
        $this->assertCount(3, self::$deferred_call_log);
        $this->assertEquals('sync', self::$deferred_call_log[0]['tag']);
        $this->assertEquals('B',    self::$deferred_call_log[1]['tag']);
        $this->assertArrayNotHasKey('tag', self::$deferred_call_log[2]); // deferredCallback
    }

    // ============================================================
    // runShutdownHooks direct tests
    // ============================================================

    public function testRunShutdownHooksFiresAppShutdownListeners() {
        self::$deferred_call_log = [];

        // Register a regular (non-deferred) listener for app/shutdown
        Dj_App_Hooks::addAction('app/shutdown', ['Dj_App_Hooks_Test', 'syncCallback']);

        // Sanity: listener hasn't fired yet
        $this->assertEmpty(self::$deferred_call_log);

        // runShutdownHooks should fire app/shutdown listeners
        Dj_App_Hooks::runShutdownHooks();

        $this->assertCount(1, self::$deferred_call_log);
        $this->assertEquals('sync', self::$deferred_call_log[0]['tag']);
    }

    public function testRunShutdownHooksClearsAppShutdownListeners() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addAction('app/shutdown', ['Dj_App_Hooks_Test', 'syncCallback']);

        // Sanity: listener is registered
        $actions_before = Dj_App_Hooks::getActions();
        $this->assertArrayHasKey('app/shutdown', $actions_before);

        Dj_App_Hooks::runShutdownHooks();

        // After runShutdownHooks, the app/shutdown listeners should be unset.
        // This is the state-clearing idempotency mechanism — a second call has nothing to fire.
        $actions_after = Dj_App_Hooks::getActions();
        $this->assertArrayNotHasKey('app/shutdown', $actions_after);
    }

    public function testRunShutdownHooksIsIdempotent() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addAction('app/shutdown', ['Dj_App_Hooks_Test', 'syncCallback']);

        // First call: listener fires
        Dj_App_Hooks::runShutdownHooks();
        $this->assertCount(1, self::$deferred_call_log);

        // Second call: should be a no-op (listener was unset, queue is empty)
        Dj_App_Hooks::runShutdownHooks();
        $this->assertCount(1, self::$deferred_call_log);

        // Third call: still no-op
        Dj_App_Hooks::runShutdownHooks();
        $this->assertCount(1, self::$deferred_call_log);
    }

    // ============================================================
    // Sorted-at-Registration Invariant Tests
    // ============================================================

    public static $order_call_log = [];

    public static $captured_warnings = [];

    public static function orderFilterA($value, $params = [], $hook_name = '') {
        $filtered = $value . 'A';

        return $filtered;
    }

    public static function orderFilterB($value, $params = [], $hook_name = '') {
        $filtered = $value . 'B';

        return $filtered;
    }

    public static function orderFilterC($value, $params = [], $hook_name = '') {
        $filtered = $value . 'C';

        return $filtered;
    }

    public static function orderActionA($params = [], $hook_name = '') {
        self::$order_call_log[] = 'A';
    }

    public static function orderActionB($params = [], $hook_name = '') {
        self::$order_call_log[] = 'B';
    }

    public function captureHookWarning($errno, $errstr) {
        self::$captured_warnings[] = [
            'errno' => $errno,
            'errstr' => $errstr,
        ];

        // Suppress PHP's internal handler — the test inspects the capture log.
        return true;
    }

    public function testFormatHookNameRepeatedCallsReturnSameResult() {
        // First call computes + caches, second call returns from the memo cache —
        // both must produce the identical canonical form.
        $first = Dj_App_Hooks::formatHookName('App.Test.Cache.Plugins.Demo');
        $second = Dj_App_Hooks::formatHookName('App.Test.Cache.Plugins.Demo');

        $this->assertEquals('app/test/cache/plugin/demo', $first);
        $this->assertEquals($first, $second);
    }

    // ============================================================
    // Nested-Dispatch Current-Hook Tests
    // ============================================================

    public static $nested_action_seen = '';

    public static $nested_filter_seen = '';

    public static $nested_action_matched = null;

    public static function fireNestedAction($params = []) {
        Dj_App_Hooks::doAction('app.core.test.nested.inner_action');
    }

    public static function recordCurrentAction($params = []) {
        self::$nested_action_seen = Dj_App_Hooks::getCurrentAction();
    }

    public static function recordCurrentActionMatch($params = []) {
        self::$nested_action_matched = Dj_App_Hooks::isCurrentAction('app.core.test.nested.match_outer');
    }

    public static function fireNestedFilter($value, $params = []) {
        // The nested dispatch IS the scenario: it must not erase the outer filter name.
        $inner_val = Dj_App_Hooks::applyFilter('app.core.test.nested.inner_filter', 'inner');
        $value = $value . $inner_val;

        return $value;
    }

    public static function recordCurrentFilter($value, $params = []) {
        self::$nested_filter_seen = Dj_App_Hooks::getCurrentFilter();

        return $value;
    }

    public function testNestedActionRestoresTheOuterActionName() {
        self::$nested_action_seen = '';

        // Priority 10 fires an action of its own; priority 20 then asks which action it
        // is running under. Blanking instead of restoring left the second one with ''.
        Dj_App_Hooks::addAction('app.core.test.nested.outer_action', ['Dj_App_Hooks_Test', 'fireNestedAction'], 10);
        Dj_App_Hooks::addAction('app.core.test.nested.outer_action', ['Dj_App_Hooks_Test', 'recordCurrentAction'], 20);

        Dj_App_Hooks::doAction('app.core.test.nested.outer_action');

        $expected_hook = Dj_App_Hooks::formatHookName('app.core.test.nested.outer_action');

        $this->assertNotEmpty(self::$nested_action_seen, 'A nested doAction erased the outer action');
        $this->assertEquals($expected_hook, self::$nested_action_seen);
    }

    public function testNestedFilterRestoresTheOuterFilterName() {
        self::$nested_filter_seen = '';

        Dj_App_Hooks::addFilter('app.core.test.nested.outer_filter', ['Dj_App_Hooks_Test', 'fireNestedFilter'], 10);
        Dj_App_Hooks::addFilter('app.core.test.nested.outer_filter', ['Dj_App_Hooks_Test', 'recordCurrentFilter'], 20);

        $res = Dj_App_Hooks::applyFilter('app.core.test.nested.outer_filter', 'seed');

        $expected_hook = Dj_App_Hooks::formatHookName('app.core.test.nested.outer_filter');

        $this->assertNotEmpty(self::$nested_filter_seen, 'A nested applyFilter erased the outer filter');
        $this->assertEquals($expected_hook, self::$nested_filter_seen);
        $this->assertEquals('seedinner', $res);
    }

    public function testNestedActionKeepsIsCurrentActionAnswering() {
        self::$nested_action_matched = null;

        // The check method has to survive nesting too, not just the getter.
        Dj_App_Hooks::addAction('app.core.test.nested.match_outer', ['Dj_App_Hooks_Test', 'fireNestedAction'], 10);
        Dj_App_Hooks::addAction('app.core.test.nested.match_outer', ['Dj_App_Hooks_Test', 'recordCurrentActionMatch'], 20);

        Dj_App_Hooks::doAction('app.core.test.nested.match_outer');

        $this->assertTrue(self::$nested_action_matched);
    }

    public function testTopLevelDispatchLeavesNoCurrentHook() {
        // Restoring must not leak the name outward: once the outermost dispatch returns,
        // nothing is running, so both readers report empty again.
        Dj_App_Hooks::doAction('app.core.test.nested.standalone_action');

        $this->assertEmpty(Dj_App_Hooks::getCurrentAction());

        $res = Dj_App_Hooks::applyFilter('app.core.test.nested.standalone_filter', 'v');

        $this->assertEmpty(Dj_App_Hooks::getCurrentFilter());
        $this->assertEquals('v', $res);
    }

    public function testVariantSpellingsResolveToSameHook() {
        // Register with dotted CamelCase, fire with the canonical slash form —
        // each variant spelling gets its own memo-cache slot but they must all
        // resolve to the SAME registry entry.
        Dj_App_Hooks::addFilter('App.Test.Variant.Spelling', ['Dj_App_Hooks_Test', 'orderFilterA'], 10);

        $result = Dj_App_Hooks::applyFilter('app/test/variant/spelling', '');
        $this->assertEquals('A', $result);

        $result = Dj_App_Hooks::applyFilter('App.Test.Variant.Spelling', '');
        $this->assertEquals('A', $result);

        // Removal via a third spelling hits the same entry too.
        $is_variant_spelled_filter_removed = Dj_App_Hooks::removeFilter('app.test.variant.spelling', ['Dj_App_Hooks_Test', 'orderFilterA'], 10);
        $this->assertTrue($is_variant_spelled_filter_removed);
        $this->assertFalse(Dj_App_Hooks::hasFilter('app/test/variant/spelling'));
    }

    public function testApplyFilterRespectsLateLowPriorityAddFilter() {
        $hook = 'app/test/sort/late_low_filter';

        Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterB'], 20);

        $result = Dj_App_Hooks::applyFilter($hook, '');
        $this->assertEquals('B', $result);

        // Late registration at a LOWER priority must still run first on the next fire.
        Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterA'], 5);

        $result = Dj_App_Hooks::applyFilter($hook, '');
        $this->assertEquals('AB', $result);

        $is_filter_a_removed = Dj_App_Hooks::removeFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterA'], 5);
        $is_filter_b_removed = Dj_App_Hooks::removeFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterB'], 20);

        $this->assertTrue($is_filter_a_removed, 'the late low-priority filter was removed');
        $this->assertTrue($is_filter_b_removed, 'the other filter was removed');
    }

    public function testDoActionRespectsLateLowPriorityAddAction() {
        self::$order_call_log = [];

        $hook = 'app/test/sort/late_low_action';

        Dj_App_Hooks::addAction($hook, ['Dj_App_Hooks_Test', 'orderActionB'], 20);
        Dj_App_Hooks::doAction($hook);

        $expected_calls = [ 'B', ];
        $this->assertEquals($expected_calls, self::$order_call_log);

        self::$order_call_log = [];

        Dj_App_Hooks::addAction($hook, ['Dj_App_Hooks_Test', 'orderActionA'], 5);
        Dj_App_Hooks::doAction($hook);

        $expected_calls = [ 'A', 'B', ];
        $this->assertEquals($expected_calls, self::$order_call_log);

        $is_action_a_removed = Dj_App_Hooks::removeAction($hook, ['Dj_App_Hooks_Test', 'orderActionA'], 5);
        $is_action_b_removed = Dj_App_Hooks::removeAction($hook, ['Dj_App_Hooks_Test', 'orderActionB'], 20);

        $this->assertTrue($is_action_a_removed, 'action A was removed');
        $this->assertTrue($is_action_b_removed, 'action B was removed');
    }

    public function testAddFilterKeepsPrioritiesSorted() {
        $hook = 'app/test/sort/registration_order';

        Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterC'], 30);
        Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterA'], 10);
        Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterB'], 20);

        // The invariant holds at registration time — BEFORE any fire.
        $filters = Dj_App_Hooks::getFilters();
        $priorities = array_keys($filters[$hook]);

        $expected_priorities = [ 10, 20, 30, ];
        $this->assertEquals($expected_priorities, $priorities);

        $result = Dj_App_Hooks::applyFilter($hook, '');
        $this->assertEquals('ABC', $result);

        $is_filter_a_removed = Dj_App_Hooks::removeFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterA'], 10);
        $is_filter_b_removed = Dj_App_Hooks::removeFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterB'], 20);
        $is_filter_c_removed = Dj_App_Hooks::removeFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterC'], 30);

        $this->assertTrue($is_filter_a_removed, 'filter A was removed');
        $this->assertTrue($is_filter_b_removed, 'filter B was removed');
        $this->assertTrue($is_filter_c_removed, 'filter C was removed');
    }

    public function testRemoveFilterKeepsExecutionOrder() {
        $hook = 'app/test/sort/remove_keeps_order';

        Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterA'], 10);
        Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterB'], 20);
        Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterC'], 30);

        $result = Dj_App_Hooks::applyFilter($hook, '');
        $this->assertEquals('ABC', $result);

        // Removing a key from a sorted array keeps it sorted — no re-sort needed.
        $is_filter_b_removed = Dj_App_Hooks::removeFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterB'], 20);

        $this->assertTrue($is_filter_b_removed, 'the middle filter was removed');

        $result = Dj_App_Hooks::applyFilter($hook, '');
        $this->assertEquals('AC', $result);

        $is_filter_a_removed = Dj_App_Hooks::removeFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterA'], 10);
        $is_filter_c_removed = Dj_App_Hooks::removeFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterC'], 30);

        $this->assertTrue($is_filter_a_removed, 'filter A was removed');
        $this->assertTrue($is_filter_c_removed, 'filter C was removed');
    }

    public function testSetFiltersSortsPriorities() {
        $hook = 'app/test/sort/set_filters';

        try {
            // Bulk-replacing the GLOBAL filters table — save it and restore in finally,
            // otherwise listeners registered earlier in the process (e.g. by singletons
            // on first getInstance()) are lost for every later test.
            $saved_filters = Dj_App_Hooks::getFilters();

            // Deliberately unsorted priority keys — the bulk setter must establish
            // the sorted invariant because the fire path no longer sorts.
            $injected_filters = [
                $hook => [
                    30 => [ 'cb_c' => ['Dj_App_Hooks_Test', 'orderFilterC'], ],
                    10 => [ 'cb_a' => ['Dj_App_Hooks_Test', 'orderFilterA'], ],
                    20 => [ 'cb_b' => ['Dj_App_Hooks_Test', 'orderFilterB'], ],
                ],
            ];
            Dj_App_Hooks::setFilters($injected_filters);

            $result = Dj_App_Hooks::applyFilter($hook, '');
            $this->assertEquals('ABC', $result);
        } finally {
            Dj_App_Hooks::setFilters($saved_filters);
        }
    }

    // ============================================================
    // Notice API Tests
    // ============================================================

    public function testApplyFilterNonCallableAddsNoticeAndChainContinues() {
        $hook = 'app/test/notice/bad_callback';

        try {
            // Bulk-replacing the GLOBAL filters + notices tables — save and restore
            // in finally so earlier-registered listeners survive for later tests.
            $saved_filters = Dj_App_Hooks::getFilters();
            $saved_notices = Dj_App_Hooks::getNotices();

            // Injected straight into the registry: there is no other way to get a non-callable in.
            $injected_filters = [
                $hook => [
                    10 => [ 'cb_a' => ['Dj_App_Hooks_Test', 'orderFilterA'], ],
                    20 => [ 'cb_bad' => ['No_Such_Class_Xyz', 'nope'], ],
                    30 => [ 'cb_c' => ['Dj_App_Hooks_Test', 'orderFilterC'], ],
                ],
            ];
            Dj_App_Hooks::setFilters($injected_filters);
            Dj_App_Hooks::setNotices();

            $result = Dj_App_Hooks::applyFilter($hook, '');

            // Both valid callbacks ran and the value chained through them.
            $this->assertEquals('AC', $result);

            $notices = Dj_App_Hooks::getNotices();
            $this->assertCount(1, $notices);
            $this->assertStringContainsString($hook, $notices[0]['message']);
            // Lowercase because the notice names the registry's own id for the entry, and that
            // id is case-folded so one callable cannot hold two slots.
            $this->assertStringContainsString('no_such_class_xyz::nope', $notices[0]['message']);
            $this->assertEquals($hook, $notices[0]['ctx']['hook_name']);
            $this->assertEquals('no_such_class_xyz::nope', $notices[0]['ctx']['callback']);
        } finally {
            Dj_App_Hooks::setFilters($saved_filters);
            Dj_App_Hooks::setNotices($saved_notices);
        }
    }

    public function testApplyFilterQuickReturnStillWins() {
        $hook = 'app/test/notice/quick_return_precedence';

        Dj_App_Hooks::addFilter($hook, Dj_App_Hooks::RETURN_FALSE);

        $result = Dj_App_Hooks::applyFilter($hook, 'initial value');
        $this->assertFalse($result);

        $is_quick_return_filter_removed = Dj_App_Hooks::removeFilter($hook, Dj_App_Hooks::RETURN_FALSE);

        $this->assertTrue($is_quick_return_filter_removed, 'the quick-return sentinel was removed');
    }

    public function testApplyFilterDirectInvocationShapes() {
        $hook = 'app/test/notice/callable_shapes';

        // String static callable + instance-method array callable.
        Dj_App_Hooks::addFilter($hook, 'Dj_App_Hooks_Test::staticTestMethod', 10);
        Dj_App_Hooks::addFilter($hook, [$this, 'instanceFilterMethod'], 20);

        $result = Dj_App_Hooks::applyFilter($hook, 'val');
        $this->assertEquals('val_processed_instance', $result);

        $is_static_callable_filter_removed = Dj_App_Hooks::removeFilter($hook, 'Dj_App_Hooks_Test::staticTestMethod', 10);
        $is_instance_callable_filter_removed = Dj_App_Hooks::removeFilter($hook, [$this, 'instanceFilterMethod'], 20);

        $this->assertTrue($is_static_callable_filter_removed, 'the string static callable was removed');
        $this->assertTrue($is_instance_callable_filter_removed, 'the instance-method callable was removed');
    }

    public function instanceFilterMethod($value, $params = [], $hook_name = '') {
        $filtered = $value . '_instance';

        return $filtered;
    }

    public function testFlushNoticesEmitsWarningOnShutdown() {
        self::$captured_warnings = [];

        Dj_App_Hooks::setNotices();
        Dj_App_Hooks::addNotice('Test notice message for shutdown drain');

        set_error_handler([$this, 'captureHookWarning']);

        try {
            Dj_App_Hooks::runShutdownHooks();
        } finally {
            restore_error_handler();
        }

        $this->assertCount(1, self::$captured_warnings);
        $this->assertEquals(E_USER_WARNING, self::$captured_warnings[0]['errno']);
        $this->assertStringContainsString('Test notice message for shutdown drain', self::$captured_warnings[0]['errstr']);

        // The drain empties the queue — a second flush is a no-op.
        $this->assertEmpty(Dj_App_Hooks::getNotices());
        $this->assertFalse(Dj_App_Hooks::flushNotices());
    }

    public function testNoticesFilterCanSuppress() {
        self::$captured_warnings = [];

        Dj_App_Hooks::setNotices();
        Dj_App_Hooks::addNotice('This notice should be suppressed by the filter');

        // Suppress everything: the batch filter returns an empty array.
        Dj_App_Hooks::addFilter('app/core/notices', Dj_App_Hooks::RETURN_EMPTY_ARRAY);

        set_error_handler([$this, 'captureHookWarning']);

        try {
            $flush_res = Dj_App_Hooks::flushNotices();
        } finally {
            restore_error_handler();
        }

        $this->assertTrue($flush_res);
        $this->assertEmpty(self::$captured_warnings);
        $this->assertEmpty(Dj_App_Hooks::getNotices());

        $is_notices_filter_removed = Dj_App_Hooks::removeFilter('app/core/notices', Dj_App_Hooks::RETURN_EMPTY_ARRAY);

        $this->assertTrue($is_notices_filter_removed, 'the notices filter was removed');
    }

    // ============================================================
    // Disable/Enable (park/unpark) Tests
    // ============================================================

    public function testDisableFilterCallbackSkipsIt() {
        $hook = 'app/test/disable/filter_callback';

        Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterA'], 10);
        Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterB'], 20);

        $result = Dj_App_Hooks::applyFilter($hook, '');
        $this->assertEquals('AB', $result);

        $disable_res = Dj_App_Hooks::disableFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterA'], 10);
        $this->assertTrue($disable_res);

        $result = Dj_App_Hooks::applyFilter($hook, '');
        $this->assertEquals('B', $result);

        $enable_res = Dj_App_Hooks::enableFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterA'], 10);
        $this->assertTrue($enable_res);

        // Restored callback runs again, in ascending priority order.
        $result = Dj_App_Hooks::applyFilter($hook, '');
        $this->assertEquals('AB', $result);

        $is_filter_a_removed = Dj_App_Hooks::removeFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterA'], 10);
        $is_filter_b_removed = Dj_App_Hooks::removeFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterB'], 20);

        $this->assertTrue($is_filter_a_removed, 'filter A was removed');
        $this->assertTrue($is_filter_b_removed, 'the restored filter B was removed');
    }

    public function testDisableWholeFilterHook() {
        $hook = 'app/test/disable/whole_filter_hook';

        Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterA'], 10);
        $this->assertTrue(Dj_App_Hooks::hasFilter($hook));

        // Empty callback = park the WHOLE hook.
        $disable_res = Dj_App_Hooks::disableFilter($hook);
        $this->assertTrue($disable_res);

        // Fully parked hook is invisible: value passes through unchanged.
        $result = Dj_App_Hooks::applyFilter($hook, 'untouched');
        $this->assertEquals('untouched', $result);
        $this->assertFalse(Dj_App_Hooks::hasFilter($hook));

        $enable_res = Dj_App_Hooks::enableFilter($hook);
        $this->assertTrue($enable_res);

        $result = Dj_App_Hooks::applyFilter($hook, '');
        $this->assertEquals('A', $result);
        $this->assertTrue(Dj_App_Hooks::hasFilter($hook));

        $is_restored_filter_removed = Dj_App_Hooks::removeFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterA'], 10);

        $this->assertTrue($is_restored_filter_removed, 'the restored filter was removed');
    }

    public function testDisableActionParksDeferredMirror() {
        self::$deferred_call_log = [];

        $hook = 'app/test/disable/deferred_action';

        Dj_App_Hooks::addDeferredAction($hook, ['Dj_App_Hooks_Test', 'deferredCallback'], 50);

        $disable_res = Dj_App_Hooks::disableAction($hook, ['Dj_App_Hooks_Test', 'deferredCallback'], 50);
        $this->assertTrue($disable_res);

        // While parked: the callback neither runs nor queues params.
        $trigger_params = [ 'msg' => 'should not run', ];
        Dj_App_Hooks::doAction($hook, $trigger_params);

        $deferred_data = Dj_App_Hooks::getDeferredActionsData();
        $this->assertArrayNotHasKey($hook, $deferred_data);

        $this->simulateShutdown();
        $this->assertEmpty(self::$deferred_call_log);

        $enable_res = Dj_App_Hooks::enableAction($hook, ['Dj_App_Hooks_Test', 'deferredCallback'], 50);
        $this->assertTrue($enable_res);

        $trigger_params = [ 'msg' => 'runs again', ];
        Dj_App_Hooks::doAction($hook, $trigger_params);
        $this->simulateShutdown();

        $this->assertCount(1, self::$deferred_call_log);
        $this->assertEquals($trigger_params, self::$deferred_call_log[0]['params']);
    }

    /**
     * With nothing queued the shutdown phase has no work, so disconnecting the client early
     * buys no overlap — it only spends gzip and keep-alive on an idle gap that never happens.
     * tearDown() clears all three registries, so this starts genuinely empty.
     */
    public function testNoQueuedWorkMeansNothingRunsAfterTheResponse()
    {
        $has_work = Dj_App_Hooks::hasPostResponseWork();

        $this->assertFalse($has_work, 'an empty shutdown phase is not worth disconnecting early for');
    }

    public function testAnAppShutdownListenerCountsAsPostResponseWork()
    {
        Dj_App_Hooks::addAction('app/shutdown', ['Dj_App_Hooks_Test', 'deferredCallback']);

        $has_work = Dj_App_Hooks::hasPostResponseWork();

        $this->assertTrue($has_work, 'a shutdown listener runs after the response and must be seen');
    }

    public function testADeferredActionCountsAsPostResponseWork()
    {
        Dj_App_Hooks::addDeferredAction('app.some.hook', ['Dj_App_Hooks_Test', 'deferredCallback']);

        $has_work = Dj_App_Hooks::hasPostResponseWork();

        $this->assertTrue($has_work, 'a deferred action is exactly the work early-finish exists for');
    }

    /**
     * Notices drain LAST in the shutdown phase, so a queued one is post-response work even when
     * no listener and no deferred action is registered.
     */
    public function testAQueuedNoticeCountsAsPostResponseWork()
    {
        Dj_App_Hooks::addNotice('deferred notice');

        $has_work = Dj_App_Hooks::hasPostResponseWork();

        $this->assertTrue($has_work, 'a queued notice still has to be emitted after the response');
    }

    // ============================================================
    // Wildcard Pattern Tests
    // ============================================================

    public static $pattern_call_log = [];

    public static function recordPatternAction($params = []) {
        self::$pattern_call_log[] = Dj_App_Hooks::getCurrentAction();
    }

    /**
     * Fires each name as an action and returns the names the pattern listener saw, in order.
     * @param array $hook_names
     * @return array
     */
    private function collectMatchedHooks($hook_names) {
        self::$pattern_call_log = [];

        foreach ($hook_names as $hook_name) {
            Dj_App_Hooks::doAction($hook_name);
        }

        $matched_hooks = self::$pattern_call_log;

        return $matched_hooks;
    }

    /**
     * Registers an action and returns the error code and data it threw — both empty when the
     * registration went through.
     * @param array $params hook_name, opts
     * @return array code, data
     */
    private function captureRegistrationError($params) {
        $hook_name = $params['hook_name'];
        $opts = empty($params['opts']) ? [] : $params['opts'];

        $error = [
            'code' => '',
            'data' => [],
        ];

        try {
            Dj_App_Hooks::addAction($hook_name, ['Dj_App_Hooks_Test', 'recordPatternAction'], Dj_App_Hooks::DEFAULT_PRIORITY, $opts);
        } catch (Dj_App_Hooks_Exception $e) {
            $error['code'] = $e->getErrorCode();
            $error['data'] = $e->getData();
        }

        return $error;
    }

    public function testFormatHookNameKeepsWildcards() {
        $this->assertEquals('qs_app/*/action/post_save', Dj_App_Hooks::formatHookName('qs_app/*/action/post_save'));
        $this->assertEquals('qs_app/**/post_save', Dj_App_Hooks::formatHookName('qs_app.**.post_save'));
        $this->assertEquals('app/plugin/*', Dj_App_Hooks::formatHookName('app.plugins.*'));
        $this->assertEquals('app/foo*', Dj_App_Hooks::formatHookName('app/foo*'));
    }

    /**
     * Pins the syntax: '*' stays inside one segment except as a whole first or last segment,
     * where it spans any depth like '**'; '**' spans zero or more segments at the start, middle
     * or end; dots and plurals format the same on both sides.
     */
    public function testPatternMatching() {
        $cases = [
            'qs_app/*/action/post_save' => [
                'qs_app/vehicles/action/post_save' => true,
                'qs_app/vehicle_images/action/post_save' => true,
                'qs_app/vehicles/images/action/post_save' => false,
                'qs_app/vehicles/action/post_delete' => false,
            ],
            'qs_app/**/post_save' => [
                'qs_app/post_save' => true,
                'qs_app/a/b/post_save' => true,
                'qs_app/a/post_saved' => false,
            ],
            '**/post_save' => [
                'post_save' => true,
                'a/b/post_save' => true,
            ],
            'qs_app/**' => [
                'qs_app' => true,
                'qs_app/a/b' => true,
                'qs_apps/a' => false,
            ],
            'qs_app/vehicle*/action/post_save' => [
                'qs_app/vehicle/action/post_save' => true,
                'qs_app/vehicle_images/action/post_save' => true,
                'qs_app/users/action/post_save' => false,
            ],
            'app.plugins.*.action.*' => [
                'app/plugin/contact/action/saved' => true,
                'app/plugin/contact/action/saved/later' => true,
                'app.plugins.contact.extra.action.saved' => false,
            ],
            'qs_app/*' => [
                'qs_app' => true,
                'qs_app/a/b' => true,
                'qs_apps/a' => false,
            ],
            '*/post_save' => [
                'post_save' => true,
                'a/b/post_save' => true,
                'a/b/post_saved' => false,
            ],
            '*/qs_app/*' => [
                'qs_app' => true,
                'a/qs_app/b/c' => true,
                'a/qs_apps/b' => false,
            ],
        ];

        foreach ($cases as $pattern => $fired_hooks) {
            Dj_App_Hooks::setActions();
            Dj_App_Hooks::addAction($pattern, ['Dj_App_Hooks_Test', 'recordPatternAction']);

            foreach ($fired_hooks as $fired_hook => $should_match) {
                $single_hook = [ $fired_hook, ];
                $matched_hooks = $this->collectMatchedHooks($single_hook);
                $did_match = !empty($matched_hooks);

                $this->assertSame($should_match, $did_match, "$pattern vs $fired_hook");
            }
        }
    }

    public function testPatternListenerReceivesParamsAndFiredName() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addAction('app/test/pattern/*/saved', ['Dj_App_Hooks_Test', 'deferredCallback']);

        $save_ctx = [ 'table_name' => 'vendors', 'id' => 7, ];
        Dj_App_Hooks::doAction('app/test/pattern/vendors/saved', $save_ctx);

        $this->assertCount(1, self::$deferred_call_log);
        $this->assertEquals($save_ctx, self::$deferred_call_log[0]['params']);
        $this->assertEquals('app/test/pattern/vendors/saved', self::$deferred_call_log[0]['hook']);
    }

    public function testPatternFilterChainsWithExactFilterInPriorityOrder() {
        $hook = 'app/test/pattern/filter/item';

        try {
            $saved_filters = Dj_App_Hooks::getFilters();

            Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterB'], 20);
            Dj_App_Hooks::addFilter('app/test/pattern/**/item', ['Dj_App_Hooks_Test', 'orderFilterA'], 10);

            $result = Dj_App_Hooks::applyFilter($hook, '');

            $this->assertEquals('AB', $result, 'a lower-numbered pattern filter runs before the exact one');

            Dj_App_Hooks::addFilter('app/test/pattern/*/item', ['Dj_App_Hooks_Test', 'orderFilterC'], 30);

            $result = Dj_App_Hooks::applyFilter($hook, '');

            $this->assertEquals('ABC', $result, 'a higher-numbered pattern filter runs after it');
        } finally {
            Dj_App_Hooks::setFilters($saved_filters);
        }
    }

    public function testPatternFilterOnNameWithNoExactFilter() {
        try {
            $saved_filters = Dj_App_Hooks::getFilters();

            Dj_App_Hooks::addFilter('app/test/pattern/only/*', ['Dj_App_Hooks_Test', 'orderFilterA']);

            $matched_result = Dj_App_Hooks::applyFilter('app/test/pattern/only/item', '');

            $this->assertEquals('A', $matched_result);

            $unmatched_result = Dj_App_Hooks::applyFilter('app/test/pattern/other/item', 'untouched');

            $this->assertEquals('untouched', $unmatched_result);
        } finally {
            Dj_App_Hooks::setFilters($saved_filters);
        }
    }

    public function testPatternActionOrderFollowsPriorityAgainstExactActions() {
        self::$order_call_log = [];

        Dj_App_Hooks::addAction('app/test/pattern/prio/lower', ['Dj_App_Hooks_Test', 'orderActionB'], 20);
        Dj_App_Hooks::addAction('app/test/pattern/prio/*', ['Dj_App_Hooks_Test', 'orderActionA'], 10);

        Dj_App_Hooks::doAction('app/test/pattern/prio/lower');

        $expected_calls = [ 'A', 'B', ];

        $this->assertEquals($expected_calls, self::$order_call_log, 'pattern at 10 runs before exact at 20');

        self::$order_call_log = [];

        Dj_App_Hooks::addAction('app/test/pattern/prio_rev/name', ['Dj_App_Hooks_Test', 'orderActionA'], 5);
        Dj_App_Hooks::addAction('app/test/pattern/prio_rev/*', ['Dj_App_Hooks_Test', 'orderActionB'], 30);

        Dj_App_Hooks::doAction('app/test/pattern/prio_rev/name');

        $this->assertEquals($expected_calls, self::$order_call_log, 'exact at 5 runs before pattern at 30');
    }

    /**
     * At equal priority exact listeners run first, even when the pattern was registered earlier.
     */
    public function testEqualPriorityRunsExactBeforePattern() {
        self::$order_call_log = [];

        Dj_App_Hooks::addAction('app/test/pattern/tie/*', ['Dj_App_Hooks_Test', 'orderActionB'], 20);
        Dj_App_Hooks::addAction('app/test/pattern/tie/name', ['Dj_App_Hooks_Test', 'orderActionA'], 20);

        Dj_App_Hooks::doAction('app/test/pattern/tie/name');

        $expected_calls = [ 'A', 'B', ];

        $this->assertEquals($expected_calls, self::$order_call_log);
    }

    public function testPatternsAtEqualPriorityRunInRegistrationOrder() {
        self::$order_call_log = [];

        Dj_App_Hooks::addAction('app/test/pattern/reg/*', ['Dj_App_Hooks_Test', 'orderActionA'], 20);
        Dj_App_Hooks::addAction('app/test/pattern/**', ['Dj_App_Hooks_Test', 'orderActionB'], 20);

        Dj_App_Hooks::doAction('app/test/pattern/reg/name');

        $expected_calls = [ 'A', 'B', ];

        $this->assertEquals($expected_calls, self::$order_call_log);
    }

    public function testSameCallbackViaExactAndPatternRunsOncePerPriority() {
        Dj_App_Hooks::addAction('app/test/pattern/dup/name', ['Dj_App_Hooks_Test', 'recordPatternAction'], 20);
        Dj_App_Hooks::addAction('app/test/pattern/dup/*', ['Dj_App_Hooks_Test', 'recordPatternAction'], 20);

        $fired_hooks = [ 'app/test/pattern/dup/name', ];
        $matched_hooks = $this->collectMatchedHooks($fired_hooks);

        $this->assertCount(1, $matched_hooks, 'same callback, same priority: runs once');

        Dj_App_Hooks::addAction('app/test/pattern/dup/**', ['Dj_App_Hooks_Test', 'recordPatternAction'], 30);

        $matched_hooks = $this->collectMatchedHooks($fired_hooks);

        $this->assertCount(2, $matched_hooks, 'a second priority runs it a second time');
    }

    /**
     * Pins that a lone * or ** runs for every hook, one segment or many, actions and filters alike.
     */
    public function testCatchAllPatternRunsForEveryHook() {
        $fired_hooks = [ 'app', 'app/page/content', 'qs_app/vehicles/action/post_save', ];
        $catch_all_patterns = [ '*', '**', ];

        foreach ($catch_all_patterns as $catch_all_pattern) {
            Dj_App_Hooks::setActions();
            Dj_App_Hooks::addAction($catch_all_pattern, ['Dj_App_Hooks_Test', 'recordPatternAction']);
            $matched_hooks = $this->collectMatchedHooks($fired_hooks);

            $this->assertEquals($fired_hooks, $matched_hooks, "action $catch_all_pattern");

            try {
                $saved_filters = Dj_App_Hooks::getFilters();

                Dj_App_Hooks::addFilter($catch_all_pattern, ['Dj_App_Hooks_Test', 'orderFilterA']);

                foreach ($fired_hooks as $fired_hook) {
                    $filtered = Dj_App_Hooks::applyFilter($fired_hook, '');

                    $this->assertEquals('A', $filtered, "filter $catch_all_pattern on $fired_hook");
                }
            } finally {
                Dj_App_Hooks::setFilters($saved_filters);
            }
        }
    }

    /**
     * Pins the way to run a catch-all after everything else: at 10000, the highest priority the
     * framework accepts, the exact listeners on the fired hook have all run, and a filter sees the
     * value they finished with.
     */
    public function testCatchAllAtHighestPriorityRunsLast() {
        self::$order_call_log = [];

        Dj_App_Hooks::setActions();
        Dj_App_Hooks::addAction('*', ['Dj_App_Hooks_Test', 'orderActionB'], 10000);
        Dj_App_Hooks::addAction('app/test/catch_all/last', ['Dj_App_Hooks_Test', 'orderActionA'], 10000);
        Dj_App_Hooks::doAction('app/test/catch_all/last');

        $expected_calls = [ 'A', 'B', ];

        $this->assertEquals($expected_calls, self::$order_call_log);

        try {
            $saved_filters = Dj_App_Hooks::getFilters();

            Dj_App_Hooks::addFilter('*', ['Dj_App_Hooks_Test', 'orderFilterB'], 10000);
            Dj_App_Hooks::addFilter('app/test/catch_all/value', ['Dj_App_Hooks_Test', 'orderFilterA'], 20);

            $result = Dj_App_Hooks::applyFilter('app/test/catch_all/value', '');

            $this->assertEquals('AB', $result);
        } finally {
            Dj_App_Hooks::setFilters($saved_filters);
        }
    }

    /**
     * Pins that a slip of the finger on the star key changes nothing: a run of stars, and '**'
     * twice in a row, match what a single '**' matches. Left as typed, qs_app/*** would also run
     * for qs_app_other.
     */
    public function testStarRunsMatchTheSameNamesAsDoubleStar() {
        $cases = [
            'qs_app/***' => [
                'qs_app' => true,
                'qs_app/a/b' => true,
                'qs_app_other' => false,
            ],
            'qs_app/****/post_save' => [
                'qs_app/post_save' => true,
                'qs_app/a/b/post_save' => true,
                'qs_app_other/post_save' => false,
            ],
            '***/post_save' => [
                'post_save' => true,
                'a/b/post_save' => true,
                'a/b/post_saved' => false,
            ],
            'qs_app/**/**/post_save' => [
                'qs_app/post_save' => true,
                'qs_app/a/b/post_save' => true,
                'qs_app_other/post_save' => false,
            ],
            '***' => [
                'app' => true,
                'app/page/content' => true,
            ],
        ];

        foreach ($cases as $pattern => $fired_hooks) {
            Dj_App_Hooks::setActions();
            Dj_App_Hooks::addAction($pattern, ['Dj_App_Hooks_Test', 'recordPatternAction']);

            foreach ($fired_hooks as $fired_hook => $should_match) {
                $single_hook = [ $fired_hook, ];
                $matched_hooks = $this->collectMatchedHooks($single_hook);
                $did_match = !empty($matched_hooks);

                $this->assertSame($should_match, $did_match, "$pattern vs $fired_hook");
            }
        }
    }

    public function testDeferredPatternThrows() {
        $registration_params = [
            'hook_name' => 'app/test/pattern/deferred/*',
            'opts' => [ 'type' => Dj_App_Hooks::ACTION_TYPE_DEFERRED, ],
        ];

        $error = $this->captureRegistrationError($registration_params);

        $this->assertEquals('app.core.hooks.pattern.deferred_not_supported', $error['code']);
        $this->assertEmpty(Dj_App_Hooks::getDeferredActions());
    }

    /**
     * Pins that listener changes between two fires, on the exact name or on a pattern, take effect
     * on the next fire, and that parking a pattern name parks the pattern's own listeners.
     */
    public function testPatternFireFollowsRegistryChanges() {
        self::$order_call_log = [];

        $hook = 'app/test/pattern/change/name';
        $pattern = 'app/test/pattern/change/*';

        Dj_App_Hooks::addAction($pattern, ['Dj_App_Hooks_Test', 'orderActionB'], 20);
        Dj_App_Hooks::doAction($hook);

        Dj_App_Hooks::addAction($hook, ['Dj_App_Hooks_Test', 'orderActionA'], 10);
        Dj_App_Hooks::doAction($hook);

        $is_pattern_action_disabled = Dj_App_Hooks::disableAction($pattern);
        Dj_App_Hooks::doAction($hook);

        $is_pattern_action_enabled = Dj_App_Hooks::enableAction($pattern);
        $is_pattern_action_removed = Dj_App_Hooks::removeAction($pattern, ['Dj_App_Hooks_Test', 'orderActionB'], 20);
        Dj_App_Hooks::doAction($hook);

        $expected_calls = [ 'B', 'A', 'B', 'A', 'A', ];

        $this->assertTrue($is_pattern_action_disabled);
        $this->assertTrue($is_pattern_action_enabled);
        $this->assertTrue($is_pattern_action_removed);
        $this->assertEquals($expected_calls, self::$order_call_log);
    }

    /**
     * The shutdown replay re-fires a hook for its deferred listeners only. A pattern listener on
     * that hook already ran on the normal fire, and running it again would repeat its work.
     */
    public function testDeferredReplayDoesNotRerunPatternListeners() {
        self::$deferred_call_log = [];

        $hook = 'app/test/pattern/replay/insert';

        Dj_App_Hooks::addDeferredAction($hook, ['Dj_App_Hooks_Test', 'deferredCallback'], 50);
        Dj_App_Hooks::addAction('app/test/pattern/replay/*', ['Dj_App_Hooks_Test', 'recordPatternAction']);

        Dj_App_Hooks::doAction($hook);

        $this->assertCount(1, self::$pattern_call_log);
        $this->assertEmpty(self::$deferred_call_log);

        $this->simulateShutdown();

        $this->assertCount(1, self::$deferred_call_log, 'the deferred listener ran in the replay');
        $this->assertCount(1, self::$pattern_call_log, 'the pattern listener did not run again');
    }

    public function testHasActionDoesNotEvaluatePatterns() {
        Dj_App_Hooks::addAction('app/test/pattern/has/*', ['Dj_App_Hooks_Test', 'recordPatternAction']);

        $this->assertFalse(Dj_App_Hooks::hasAction('app/test/pattern/has/name'));
    }

    /**
     * Pins that a registry handed to setActions() runs its pattern keys even though they never
     * went through addAction().
     */
    public function testSetActionsRebuildsThePatternIndex() {
        $pattern_actions = [
            'app/test/pattern/set/*' => [
                20 => [ 'Dj_App_Hooks_Test::recordPatternAction' => ['Dj_App_Hooks_Test', 'recordPatternAction'], ],
            ],
        ];

        $fired_hooks = [ 'app/test/pattern/set/name', ];

        Dj_App_Hooks::setActions($pattern_actions);
        $matched_hooks = $this->collectMatchedHooks($fired_hooks);

        $this->assertEquals($fired_hooks, $matched_hooks);
    }

    public function testSetFiltersRebuildsThePatternIndex() {
        $pattern_filters = [
            'app/test/pattern/set_filter/*' => [
                20 => [ 'Dj_App_Hooks_Test::orderFilterA' => ['Dj_App_Hooks_Test', 'orderFilterA'], ],
            ],
        ];

        try {
            $saved_filters = Dj_App_Hooks::getFilters();

            Dj_App_Hooks::setFilters($pattern_filters);
            $filtered = Dj_App_Hooks::applyFilter('app/test/pattern/set_filter/name', '');

            $this->assertEquals('A', $filtered);
        } finally {
            Dj_App_Hooks::setFilters($saved_filters);
        }
    }

    public function testGetActionsWithHookNameReturnsTheRunOrder() {
        $hook = 'app/test/pattern/introspect/name';

        Dj_App_Hooks::addAction($hook, ['Dj_App_Hooks_Test', 'orderActionB'], 20);
        Dj_App_Hooks::addAction('app/test/pattern/introspect/*', ['Dj_App_Hooks_Test', 'orderActionA'], 10);

        $params = [ 'hook_name' => $hook, ];
        $run_list = Dj_App_Hooks::getActions($params);
        $run_priorities = array_keys($run_list);

        $expected_priorities = [ 10, 20, ];

        $this->assertEquals($expected_priorities, $run_priorities);
        $this->assertContains(['Dj_App_Hooks_Test', 'orderActionA'], $run_list[10]);
        $this->assertContains(['Dj_App_Hooks_Test', 'orderActionB'], $run_list[20]);

        $unmatched_params = [ 'hook_name' => 'app/test/pattern/nothing/here', ];
        $unmatched_list = Dj_App_Hooks::getActions($unmatched_params);

        $this->assertEmpty($unmatched_list);
    }

    public function testGetFiltersWithHookNameReturnsTheRunOrder() {
        $hook = 'app/test/pattern/introspect_filter/name';

        try {
            $saved_filters = Dj_App_Hooks::getFilters();

            Dj_App_Hooks::addFilter($hook, ['Dj_App_Hooks_Test', 'orderFilterB'], 20);
            Dj_App_Hooks::addFilter('app/test/pattern/introspect_filter/*', ['Dj_App_Hooks_Test', 'orderFilterA'], 10);

            $params = [ 'hook_name' => $hook, ];
            $run_list = Dj_App_Hooks::getFilters($params);
            $run_priorities = array_keys($run_list);

            $expected_priorities = [ 10, 20, ];

            $this->assertEquals($expected_priorities, $run_priorities);
        } finally {
            Dj_App_Hooks::setFilters($saved_filters);
        }
    }

    /**
     * Exact app/shutdown listeners stay one-shot across repeated shutdown runs, while a pattern
     * listener is a registration and runs on every call.
     */
    public function testExactShutdownListenersStillDrainWhenAPatternMatchesShutdown() {
        self::$deferred_call_log = [];

        Dj_App_Hooks::addAction('app/shutdown', ['Dj_App_Hooks_Test', 'syncCallback']);
        Dj_App_Hooks::addAction('**/shutdown', ['Dj_App_Hooks_Test', 'recordPatternAction']);

        $this->simulateShutdown();
        $this->simulateShutdown();

        $this->assertCount(1, self::$deferred_call_log, 'the exact listener ran once');
        $this->assertCount(2, self::$pattern_call_log, 'the pattern listener ran on each call');
    }

    /**
     * Lowering the PCRE match limits forces a runtime failure; a failed match must throw with the
     * fired name instead of silently skipping the pattern listeners.
     */
    public function testPatternMatchRuntimeFailureThrows() {
        Dj_App_Hooks::addAction('app/test/pattern/runtime/**/end', ['Dj_App_Hooks_Test', 'recordPatternAction']);

        $error = [
            'code' => '',
            'data' => [],
        ];

        try {
            $saved_jit = ini_get('pcre.jit');
            $saved_backtrack_limit = ini_get('pcre.backtrack_limit');

            $jit_res = ini_set('pcre.jit', '0');
            $limit_res = ini_set('pcre.backtrack_limit', '1');

            $this->assertNotFalse($jit_res, 'pcre.jit must be settable at runtime for this test');
            $this->assertNotFalse($limit_res, 'pcre.backtrack_limit must be settable at runtime for this test');

            Dj_App_Hooks::doAction('app/test/pattern/runtime/a/b/c/d/e/f/nope');
        } catch (Dj_App_Hooks_Exception $e) {
            $error['code'] = $e->getErrorCode();
            $error['data'] = $e->getData();
        } finally {
            ini_set('pcre.jit', $saved_jit);
            ini_set('pcre.backtrack_limit', $saved_backtrack_limit);
        }

        $this->assertEquals('app.core.hooks.pattern.match_failed', $error['code']);
        $this->assertEquals('app/test/pattern/runtime/a/b/c/d/e/f/nope', $error['data']['hook_name']);
    }

    public static $current_filter_answers = [];

    public static function recordCurrentFilterMatch($value, $params = []) {
        self::$current_filter_answers['running'] = Dj_App_Hooks::isCurrentFilter('app.test.current.filter');
        self::$current_filter_answers['other'] = Dj_App_Hooks::isCurrentFilter('app/test/other/filter');

        return $value;
    }

    /**
     * Pins that a hook name which is not a scalar is refused at the door by every entry point that
     * takes one, rather than reaching a registry keyed by whatever it casts to.
     */
    public function testNonScalarHookNameIsRefused() {
        $entry_points = [
            'doAction', 'applyFilter', 'formatHookName', 'removeAction', 'removeFilter',
            'disableFilter', 'enableFilter', 'disableAction', 'enableAction',
        ];

        $bad_hook_name = new stdClass();

        foreach ($entry_points as $entry_point) {
            $call_args = [ $bad_hook_name, ];

            if ($entry_point == 'removeAction' || $entry_point == 'removeFilter') {
                $call_args[] = ['Dj_App_Hooks_Test', 'recordPatternAction'];
            }

            $refused = false;

            try {
                call_user_func_array(['Dj_App_Hooks', $entry_point], $call_args);
            } catch (Dj_App_Exception $e) {
                $refused = true;
            }

            $this->assertTrue($refused, "$entry_point must refuse a hook name that is not a scalar");
        }
    }

    /**
     * Pins the difference between the two answers about running: getExecutedHooks() names only the
     * hooks that reached a listener, while hasRun() is true for one that fired with nothing
     * registered.
     */
    public function testExecutedHooksNameOnlyHooksThatReachedAListener() {
        Dj_App_Hooks::setActions();
        Dj_App_Hooks::addAction('app/test/executed/with_listener', ['Dj_App_Hooks_Test', 'recordPatternAction']);
        Dj_App_Hooks::doAction('app/test/executed/with_listener');
        Dj_App_Hooks::doAction('app/test/executed/no_listener');

        $executed_hooks = Dj_App_Hooks::getExecutedHooks();

        $this->assertContains('app/test/executed/with_listener', $executed_hooks);
        $this->assertNotContains('app/test/executed/no_listener', $executed_hooks);

        $fired_without_listeners = Dj_App_Hooks::hasRun('app/test/executed/no_listener');

        $this->assertTrue($fired_without_listeners);
    }

    /**
     * Pins isCurrentFilter(): a listener shared by several filters tells them
     * apart by name, in either spelling, and gets false for a filter that is not running.
     */
    public function testIsCurrentFilterAnswersWhichFilterIsRunning() {
        self::$current_filter_answers = [];

        try {
            $saved_filters = Dj_App_Hooks::getFilters();

            Dj_App_Hooks::addFilter('app/test/current/filter', ['Dj_App_Hooks_Test', 'recordCurrentFilterMatch']);
            $filtered = Dj_App_Hooks::applyFilter('app/test/current/filter', 'untouched');

            $this->assertEquals('untouched', $filtered);
            $this->assertTrue(self::$current_filter_answers['running']);
            $this->assertFalse(self::$current_filter_answers['other']);
        } finally {
            Dj_App_Hooks::setFilters($saved_filters);
        }
    }

    /**
     * Pins the priority ceiling: registering above it fails loudly instead of quietly ordering a
     * listener last.
     */
    public function testPriorityAboveTheCeilingIsRefused() {
        $refused = false;

        try {
            Dj_App_Hooks::addAction('app/test/priority/ceiling', ['Dj_App_Hooks_Test', 'recordPatternAction'], 10001);
        } catch (Dj_App_Exception $e) {
            $refused = true;
        }

        $this->assertTrue($refused);
    }

    /**
     * Pins that the plural spelling still applies the filter, and warns the caller off it.
     */
    public function testApplyFiltersAliasStillFiltersWithAWarning() {
        self::$captured_warnings = [];

        try {
            $saved_filters = Dj_App_Hooks::getFilters();

            Dj_App_Hooks::addFilter('app/test/alias/value', ['Dj_App_Hooks_Test', 'orderFilterA']);

            set_error_handler([$this, 'captureHookWarning']);

            try {
                $filtered = Dj_App_Hooks::applyFilters('app/test/alias/value', '');
            } finally {
                restore_error_handler();
            }

            $this->assertEquals('A', $filtered);
            $this->assertCount(1, self::$captured_warnings);
            $this->assertEquals(E_USER_WARNING, self::$captured_warnings[0]['errno']);
        } finally {
            Dj_App_Hooks::setFilters($saved_filters);
        }
    }

    /**
     * Pins that an entry which is not a priority map passes through a bulk restore untouched
     * instead of tripping it, and that a pattern restored beside it still runs.
     */
    public function testBulkSettersToleratePriorityMapsThatAreNotArrays() {
        try {
            $saved_actions = Dj_App_Hooks::getActions();
            $saved_filters = Dj_App_Hooks::getFilters();
            $saved_deferred_actions = Dj_App_Hooks::getDeferredActions();

            $pattern_callbacks = [
                20 => [ 'Dj_App_Hooks_Test::recordPatternAction' => ['Dj_App_Hooks_Test', 'recordPatternAction'], ],
            ];

            $restored_registry = [
                'app/test/bulk/bad' => 'not a priority map',
                'app/test/bulk/*' => $pattern_callbacks,
            ];

            Dj_App_Hooks::setActions($restored_registry);
            Dj_App_Hooks::setFilters($restored_registry);
            Dj_App_Hooks::setDeferredActions($restored_registry);

            $fired_hooks = [ 'app/test/bulk/name', ];
            $matched_hooks = $this->collectMatchedHooks($fired_hooks);

            $this->assertEquals($fired_hooks, $matched_hooks, 'the restored pattern still runs');

            $stored_actions = Dj_App_Hooks::getActions();

            $this->assertEquals('not a priority map', $stored_actions['app/test/bulk/bad']);
        } finally {
            Dj_App_Hooks::setActions($saved_actions);
            Dj_App_Hooks::setFilters($saved_filters);
            Dj_App_Hooks::setDeferredActions($saved_deferred_actions);
        }
    }

    /**
     * Pins that parking a whole hook parks its deferred mirror with it, so nothing replays after
     * the response, and that enabling the hook brings both back.
     */
    public function testDeferredMirrorFollowsTheHookParking() {
        try {
            $saved_actions = Dj_App_Hooks::getActions();
            $saved_deferred_actions = Dj_App_Hooks::getDeferredActions();

            Dj_App_Hooks::addDeferredAction('app/test/deferred/park', ['Dj_App_Hooks_Test', 'deferredCallback']);

            $is_parked_action_disabled = Dj_App_Hooks::disableAction('app/test/deferred/park');
            $parked_deferred_actions = Dj_App_Hooks::getDeferredActions();

            $this->assertTrue($is_parked_action_disabled);
            $this->assertArrayNotHasKey('app/test/deferred/park', $parked_deferred_actions);

            $is_parked_action_enabled = Dj_App_Hooks::enableAction('app/test/deferred/park');
            $restored_deferred_actions = Dj_App_Hooks::getDeferredActions();

            $this->assertTrue($is_parked_action_enabled);
            $this->assertArrayHasKey('app/test/deferred/park', $restored_deferred_actions);
        } finally {
            Dj_App_Hooks::setActions($saved_actions);
            Dj_App_Hooks::setDeferredActions($saved_deferred_actions);
        }
    }

    /**
     * Pins that a filter re-entering itself is refused at the cap rather than running until the
     * memory limit ends the request, and that the refusal leaves the next chain the same room.
     */
    public function testNestedFilterStopsAtTheNestingCap() {
        try {
            $saved_filters = Dj_App_Hooks::getFilters();
            $hook_name = 'app/test/recursion/value';

            Dj_App_Hooks::addFilter($hook_name, ['Dj_App_Hooks_Test', 'reapplySameFilter']);

            self::$recursion_runs = 0;
            $first_code = '';

            try {
                $filtered = Dj_App_Hooks::applyFilter($hook_name, 'seed');

                $this->fail('the runaway chain was not refused, it returned: ' . $filtered);
            } catch (Dj_App_Hooks_Exception $e) {
                $first_code = $e->getErrorCode();
            }

            $first_runs = self::$recursion_runs;

            $this->assertEquals('app.core.hooks.max_nested_depth', $first_code, 'the runaway chain was refused');

            // One more than the cap: the outermost call cannot be its own recursion, so it is
            // never counted, and the listener it ran is what opens the first nested level.
            $expected_runs = Dj_App_Hooks::MAX_NESTED_DEPTH + 1;

            $this->assertEquals($expected_runs, $first_runs, 'it ran to the cap, not past it');

            self::$recursion_runs = 0;
            $second_code = '';

            try {
                $filtered = Dj_App_Hooks::applyFilter($hook_name, 'seed');

                $this->fail('the second chain was not refused, it returned: ' . $filtered);
            } catch (Dj_App_Hooks_Exception $e) {
                $second_code = $e->getErrorCode();
            }

            $second_runs = self::$recursion_runs;

            $this->assertEquals($first_code, $second_code, 'the second chain is refused the same way');
            $this->assertEquals($first_runs, $second_runs, 'the count unwound, so the second chain got the same room');
        } finally {
            Dj_App_Hooks::setFilters($saved_filters);
        }
    }

    /**
     * Pins the same cap on the action side, where a runaway chain costs the request its memory
     * limit just as a filter's does.
     */
    public function testNestedActionStopsAtTheNestingCap() {
        try {
            $saved_actions = Dj_App_Hooks::getActions();
            $hook_name = 'app/test/recursion/fire';

            Dj_App_Hooks::addAction($hook_name, ['Dj_App_Hooks_Test', 'refireSameAction']);

            self::$recursion_runs = 0;
            $code = '';

            try {
                Dj_App_Hooks::doAction($hook_name);

                $this->fail('the runaway chain was not refused');
            } catch (Dj_App_Hooks_Exception $e) {
                $code = $e->getErrorCode();
            }

            $expected_runs = Dj_App_Hooks::MAX_NESTED_DEPTH + 1;

            $this->assertEquals('app.core.hooks.max_nested_depth', $code, 'the runaway chain was refused');
            $this->assertEquals($expected_runs, self::$recursion_runs, 'it ran to the cap, not past it');
        } finally {
            Dj_App_Hooks::setActions($saved_actions);
        }
    }

    /**
     * Pins that nesting below the cap is untouched — without this an over-eager cap would pass
     * the tests above while breaking every legitimate nested chain.
     */
    public function testNestedFilterBelowTheCapRunsThrough() {
        try {
            $saved_filters = Dj_App_Hooks::getFilters();

            Dj_App_Hooks::addFilter('app/test/recursion/bounded', ['Dj_App_Hooks_Test', 'reapplyBoundedFilter']);

            self::$recursion_runs = 0;
            $filtered = Dj_App_Hooks::applyFilter('app/test/recursion/bounded', 'seed');

            $this->assertEquals('seed+++', $filtered, 'every nested level applied');
            $this->assertEquals(4, self::$recursion_runs, 'the chain stopped itself, the cap never spoke');
        } finally {
            Dj_App_Hooks::setFilters($saved_filters);
        }
    }
}