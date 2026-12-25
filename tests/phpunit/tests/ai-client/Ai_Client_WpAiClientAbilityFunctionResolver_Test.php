<?php
/**
 * Tests for WP_AI_Client_Ability_Function_Resolver.
 *
 * @group ai-client
 * @covers WP_AI_Client_Ability_Function_Resolver
 */

use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WordPress\AiClient\Tools\Contracts\FunctionCallResolverInterface;
use WordPress\AiClient\Tools\DTO\FunctionCall;
use WordPress\AiClient\Tools\DTO\FunctionResponse;

require_once dirname( __DIR__, 2 ) . '/includes/wp-ai-client-test-abilities-trait.php';

class Ai_Client_WpAiClientAbilityFunctionResolver_Test extends WP_UnitTestCase {
	use WP_AI_Client_Test_Abilities_Trait;

	/**
	 * Set up before class.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		self::register_test_abilities();
	}

	/**
	 * Tear down after class.
	 */
	public static function tear_down_after_class() {
		self::unregister_test_abilities();

		parent::tear_down_after_class();
	}

	/**
	 * Test that is_ability_call returns true for a valid ability call.
	 *
	 * @ticket 64591
	 */
	public function test_is_ability_call_returns_true_for_valid_ability() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'tec/create_event' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__tec__create_event',
			array()
		);

		$result = $resolver->is_ability_call( $call );

		$this->assertTrue( $result );
	}

	/**
	 * Test that is_ability_call returns true for a nested namespace.
	 *
	 * @ticket 64591
	 */
	public function test_is_ability_call_returns_true_for_nested_namespace() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'tec/v1/create_event' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__tec__v1__create_event',
			array()
		);

		$result = $resolver->is_ability_call( $call );

		$this->assertTrue( $result );
	}

	/**
	 * Test that is_ability_call returns false for a non-ability call.
	 *
	 * @ticket 64591
	 */
	public function test_is_ability_call_returns_false_for_non_ability() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver();
		$call     = new FunctionCall(
			'test-id',
			'regular_function',
			array()
		);

		$result = $resolver->is_ability_call( $call );

		$this->assertFalse( $result );
	}

	/**
	 * Test that is_ability_call returns false when name is null.
	 *
	 * @ticket 64591
	 */
	public function test_is_ability_call_returns_false_when_name_is_null() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver();
		$call     = new FunctionCall(
			'test-id',
			null,
			array()
		);

		$result = $resolver->is_ability_call( $call );

		$this->assertFalse( $result );
	}

	/**
	 * Test that is_ability_call returns false for partial prefix.
	 *
	 * @ticket 64591
	 */
	public function test_is_ability_call_returns_false_for_partial_prefix() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver();
		$call     = new FunctionCall(
			'test-id',
			'wpab_single_underscore',
			array()
		);

		$result = $resolver->is_ability_call( $call );

		$this->assertFalse( $result );
	}

	/**
	 * Test that execute_ability returns error for non-ability call.
	 *
	 * @ticket 64591
	 */
	public function test_execute_ability_returns_error_for_non_ability_call() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver();
		$call     = new FunctionCall(
			'test-id',
			'regular_function',
			array()
		);

		$response = $resolver->execute_ability( $call );

		$this->assertInstanceOf( FunctionResponse::class, $response );
		$this->assertSame( 'test-id', $response->getId() );
		$this->assertSame( 'regular_function', $response->getName() );
		$data = $response->getResponse();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'error', $data );
		$this->assertSame( 'Not an ability function call', $data['error'] );
		$this->assertArrayHasKey( 'code', $data );
		$this->assertSame( 'invalid_ability_call', $data['code'] );
	}

	/**
	 * Test that execute_ability returns error when ability not found.
	 *
	 * @ticket 64591
	 */
	public function test_execute_ability_returns_error_when_ability_not_found() {
		$this->setExpectedIncorrectUsage( 'WP_Abilities_Registry::get_registered' );

		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'nonexistent/ability' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__nonexistent__ability',
			array()
		);

		$response = $resolver->execute_ability( $call );

		$this->assertInstanceOf( FunctionResponse::class, $response );
		$this->assertSame( 'test-id', $response->getId() );
		$this->assertSame( 'wpab__nonexistent__ability', $response->getName() );
		$data = $response->getResponse();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'error', $data );
		$this->assertStringContainsString( 'not found', $data['error'] );
		$this->assertArrayHasKey( 'code', $data );
		$this->assertSame( 'ability_not_found', $data['code'] );
	}

	/**
	 * Test that execute_ability handles missing id.
	 *
	 * @ticket 64591
	 */
	public function test_execute_ability_handles_missing_id() {
		$this->setExpectedIncorrectUsage( 'WP_Abilities_Registry::get_registered' );

		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'nonexistent/ability' );
		$call     = new FunctionCall(
			null,
			'wpab__nonexistent__ability',
			array()
		);

		$response = $resolver->execute_ability( $call );

		$this->assertInstanceOf( FunctionResponse::class, $response );
		$this->assertSame( 'unknown', $response->getId() );
	}

	/**
	 * Test that has_ability_calls returns true when ability call is present.
	 *
	 * @ticket 64591
	 */
	public function test_has_ability_calls_returns_true_when_present() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'tec/create_event' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__tec__create_event',
			array()
		);

		$message = new ModelMessage(
			array(
				new MessagePart( 'Here is the result:' ),
				new MessagePart( $call ),
			)
		);

		$result = $resolver->has_ability_calls( $message );

		$this->assertTrue( $result );
	}

	/**
	 * Test that has_ability_calls returns false when ability call is not present.
	 *
	 * @ticket 64591
	 */
	public function test_has_ability_calls_returns_false_when_not_present() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver();
		$call     = new FunctionCall(
			'test-id',
			'regular_function',
			array()
		);

		$message = new ModelMessage(
			array(
				new MessagePart( 'Here is the result:' ),
				new MessagePart( $call ),
			)
		);

		$result = $resolver->has_ability_calls( $message );

		$this->assertFalse( $result );
	}

	/**
	 * Test that has_ability_calls returns false for text-only message.
	 *
	 * @ticket 64591
	 */
	public function test_has_ability_calls_returns_false_for_text_only() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver();
		$message  = new UserMessage(
			array(
				new MessagePart( 'Just some text' ),
			)
		);

		$result = $resolver->has_ability_calls( $message );

		$this->assertFalse( $result );
	}

	/**
	 * Test that has_ability_calls returns true with mixed content.
	 *
	 * @ticket 64591
	 */
	public function test_has_ability_calls_returns_true_with_mixed_content() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'tec/create_event' );

		$regular_call = new FunctionCall(
			'regular-id',
			'regular_function',
			array()
		);

		$ability_call = new FunctionCall(
			'ability-id',
			'wpab__tec__create_event',
			array()
		);

		$message = new ModelMessage(
			array(
				new MessagePart( 'Some text' ),
				new MessagePart( $regular_call ),
				new MessagePart( $ability_call ),
			)
		);

		$result = $resolver->has_ability_calls( $message );

		$this->assertTrue( $result );
	}

	/**
	 * Test that has_ability_calls handles empty message.
	 *
	 * @ticket 64591
	 */
	public function test_has_ability_calls_with_empty_message() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver();
		$message  = new ModelMessage( array() );

		$result = $resolver->has_ability_calls( $message );

		$this->assertFalse( $result );
	}

	/**
	 * Test that execute_abilities handles empty message.
	 *
	 * @ticket 64591
	 */
	public function test_execute_abilities_with_empty_message() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver();
		$message  = new ModelMessage( array() );

		$result = $resolver->execute_abilities( $message );

		$this->assertInstanceOf( UserMessage::class, $result );
		$this->assertCount( 0, $result->getParts() );
	}

	/**
	 * Test that execute_abilities handles errors gracefully.
	 *
	 * @ticket 64591
	 */
	public function test_execute_abilities_handles_errors_gracefully() {
		$this->setExpectedIncorrectUsage( 'WP_Abilities_Registry::get_registered' );

		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'nonexistent/ability' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__nonexistent__ability',
			array()
		);

		$message = new ModelMessage(
			array(
				new MessagePart( $call ),
			)
		);

		$result = $resolver->execute_abilities( $message );

		$this->assertInstanceOf( UserMessage::class, $result );
		$parts = $result->getParts();
		$this->assertCount( 1, $parts );

		$response = $parts[0]->getFunctionResponse();
		$this->assertInstanceOf( FunctionResponse::class, $response );
		$data = $response->getResponse();
		$this->assertArrayHasKey( 'error', $data );
	}

	/**
	 * Test that execute_abilities returns a UserMessage.
	 *
	 * @ticket 64591
	 */
	public function test_execute_abilities_returns_user_message() {
		$this->setExpectedIncorrectUsage( 'WP_Abilities_Registry::get_registered' );

		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'nonexistent/ability' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__nonexistent__ability',
			array()
		);

		$message = new ModelMessage(
			array(
				new MessagePart( $call ),
			)
		);

		$result = $resolver->execute_abilities( $message );

		$this->assertInstanceOf( UserMessage::class, $result );
	}

	/**
	 * Test that execute_abilities processes multiple calls.
	 *
	 * @ticket 64591
	 */
	public function test_execute_abilities_processes_multiple_calls() {
		$this->setExpectedIncorrectUsage( 'WP_Abilities_Registry::get_registered' );

		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'nonexistent/ability1', 'nonexistent/ability2' );

		$call1 = new FunctionCall(
			'call-1',
			'wpab__nonexistent__ability1',
			array()
		);

		$call2 = new FunctionCall(
			'call-2',
			'wpab__nonexistent__ability2',
			array()
		);

		$message = new ModelMessage(
			array(
				new MessagePart( $call1 ),
				new MessagePart( $call2 ),
			)
		);

		$result = $resolver->execute_abilities( $message );

		$this->assertInstanceOf( UserMessage::class, $result );
		$parts = $result->getParts();
		$this->assertCount( 2, $parts );
	}

	/**
	 * Test that execute_abilities only processes function calls.
	 *
	 * @ticket 64591
	 */
	public function test_execute_abilities_only_processes_function_calls() {
		$this->setExpectedIncorrectUsage( 'WP_Abilities_Registry::get_registered' );

		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'nonexistent/ability' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__nonexistent__ability',
			array()
		);

		$message = new ModelMessage(
			array(
				new MessagePart( 'Some text' ),
				new MessagePart( $call ),
				new MessagePart( 'More text' ),
			)
		);

		$result = $resolver->execute_abilities( $message );

		$this->assertInstanceOf( UserMessage::class, $result );
		$parts = $result->getParts();
		// Only the function call should be processed.
		$this->assertCount( 1, $parts );
	}

	/**
	 * Test ability_name_to_function_name with simple name.
	 *
	 * @ticket 64591
	 */
	public function test_ability_name_to_function_name_simple() {
		$result = WP_AI_Client_Ability_Function_Resolver::ability_name_to_function_name( 'tec/create_event' );

		$this->assertSame( 'wpab__tec__create_event', $result );
	}

	/**
	 * Test ability_name_to_function_name with nested namespace.
	 *
	 * @ticket 64591
	 */
	public function test_ability_name_to_function_name_nested() {
		$result = WP_AI_Client_Ability_Function_Resolver::ability_name_to_function_name( 'tec/v1/create_event' );

		$this->assertSame( 'wpab__tec__v1__create_event', $result );
	}

	/**
	 * Test execute_ability with successful execution.
	 *
	 * @ticket 64591
	 */
	public function test_execute_ability_success() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/simple' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__wpaiclienttests__simple',
			array()
		);

		$response = $resolver->execute_ability( $call );

		$this->assertInstanceOf( FunctionResponse::class, $response );
		$this->assertSame( 'test-id', $response->getId() );
		$this->assertSame( 'wpab__wpaiclienttests__simple', $response->getName() );
		$data = $response->getResponse();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'success', $data );
		$this->assertTrue( $data['success'] );
	}

	/**
	 * Tests that an empty object result is prepared for the AI client.
	 *
	 * @ticket 66267
	 */
	public function test_execute_ability_prepares_empty_object_result() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/empty-object' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__wpaiclienttests__empty-object',
			array()
		);

		$response = $resolver->execute_ability( $call );

		$this->assertSame( '{}', wp_json_encode( $response->getResponse() ) );
		$this->assertSame( array(), wp_get_ability( 'wpaiclienttests/empty-object' )->execute() );
	}

	/**
	 * Test execute_ability with parameters.
	 *
	 * @ticket 64591
	 */
	public function test_execute_ability_with_parameters() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/with-params' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__wpaiclienttests__with-params',
			array( 'title' => 'Test Title' )
		);

		$response = $resolver->execute_ability( $call );

		$this->assertInstanceOf( FunctionResponse::class, $response );
		$this->assertSame( 'test-id', $response->getId() );
		$this->assertSame( 'wpab__wpaiclienttests__with-params', $response->getName() );
		$data = $response->getResponse();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'success', $data );
		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'title', $data );
		$this->assertSame( 'Test Title', $data['title'] );
	}

	/**
	 * Test execute_ability handles WP_Error.
	 *
	 * @ticket 64591
	 */
	public function test_execute_ability_handles_wp_error() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/returns-error' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__wpaiclienttests__returns-error',
			array()
		);

		$response = $resolver->execute_ability( $call );

		$this->assertInstanceOf( FunctionResponse::class, $response );
		$this->assertSame( 'test-id', $response->getId() );
		$this->assertSame( 'wpab__wpaiclienttests__returns-error', $response->getName() );
		$data = $response->getResponse();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'error', $data );
		$this->assertSame( 'This is a test error message.', $data['error'] );
		$this->assertArrayHasKey( 'code', $data );
		$this->assertSame( 'test_error', $data['code'] );
	}

	/**
	 * Test execute_abilities with successful execution.
	 *
	 * @ticket 64591
	 */
	public function test_execute_abilities_success() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/simple' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__wpaiclienttests__simple',
			array()
		);

		$message = new ModelMessage(
			array(
				new MessagePart( $call ),
			)
		);

		$result = $resolver->execute_abilities( $message );

		$this->assertInstanceOf( UserMessage::class, $result );
		$parts = $result->getParts();
		$this->assertCount( 1, $parts );

		$response = $parts[0]->getFunctionResponse();
		$this->assertInstanceOf( FunctionResponse::class, $response );
		$data = $response->getResponse();
		$this->assertArrayHasKey( 'success', $data );
		$this->assertTrue( $data['success'] );
	}

	/**
	 * Test execute_abilities with multiple successful executions.
	 *
	 * @ticket 64591
	 */
	public function test_execute_abilities_multiple_success() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/simple', 'wpaiclienttests/hyphen-test' );

		$call1 = new FunctionCall(
			'call-1',
			'wpab__wpaiclienttests__simple',
			array()
		);

		$call2 = new FunctionCall(
			'call-2',
			'wpab__wpaiclienttests__hyphen-test',
			array()
		);

		$message = new ModelMessage(
			array(
				new MessagePart( $call1 ),
				new MessagePart( $call2 ),
			)
		);

		$result = $resolver->execute_abilities( $message );

		$this->assertInstanceOf( UserMessage::class, $result );
		$parts = $result->getParts();
		$this->assertCount( 2, $parts );

		// Check first response.
		$response1 = $parts[0]->getFunctionResponse();
		$this->assertInstanceOf( FunctionResponse::class, $response1 );
		$data1 = $response1->getResponse();
		$this->assertArrayHasKey( 'success', $data1 );
		$this->assertTrue( $data1['success'] );

		// Check second response.
		$response2 = $parts[1]->getFunctionResponse();
		$this->assertInstanceOf( FunctionResponse::class, $response2 );
		$data2 = $response2->getResponse();
		$this->assertArrayHasKey( 'hyphenated', $data2 );
		$this->assertTrue( $data2['hyphenated'] );
	}

	/**
	 * Test execute_abilities with mixed text and ability calls.
	 *
	 * @ticket 64591
	 */
	public function test_execute_abilities_with_mixed_content() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/simple' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__wpaiclienttests__simple',
			array()
		);

		$message = new ModelMessage(
			array(
				new MessagePart( 'Starting execution' ),
				new MessagePart( $call ),
				new MessagePart( 'Execution complete' ),
			)
		);

		$result = $resolver->execute_abilities( $message );

		$this->assertInstanceOf( UserMessage::class, $result );
		$parts = $result->getParts();
		// Only function calls should be processed.
		$this->assertCount( 1, $parts );

		$response = $parts[0]->getFunctionResponse();
		$this->assertInstanceOf( FunctionResponse::class, $response );
	}

	/**
	 * Test execute_abilities ignores non-ability function calls.
	 *
	 * A message may contain function calls for tools handled elsewhere (not
	 * prefixed with `wpab__`). Those must be left untouched rather than answered
	 * with a spurious `invalid_ability_call` error response, matching the parts
	 * that has_ability_calls() reports.
	 *
	 * @ticket 65504
	 */
	public function test_execute_abilities_ignores_non_ability_function_calls() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/simple' );

		$ability_call = new FunctionCall(
			'call-ability',
			'wpab__wpaiclienttests__simple',
			array()
		);

		$other_call = new FunctionCall(
			'call-other',
			'some_other_tool',
			array()
		);

		$message = new ModelMessage(
			array(
				new MessagePart( $ability_call ),
				new MessagePart( $other_call ),
			)
		);

		$result = $resolver->execute_abilities( $message );

		$this->assertInstanceOf( UserMessage::class, $result );
		$parts = $result->getParts();
		// Only the ability call should produce a response; the other tool is left alone.
		$this->assertCount( 1, $parts );

		$response = $parts[0]->getFunctionResponse();
		$this->assertInstanceOf( FunctionResponse::class, $response );
		$this->assertSame( 'wpab__wpaiclienttests__simple', $response->getName() );
		$data = $response->getResponse();
		$this->assertArrayNotHasKey( 'code', $data );
		$this->assertArrayHasKey( 'success', $data );
		$this->assertTrue( $data['success'] );
	}

	/**
	 * Test execute_abilities with ability that has parameters.
	 *
	 * @ticket 64591
	 */
	public function test_execute_abilities_with_parameters() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/with-params' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__wpaiclienttests__with-params',
			array( 'title' => 'Integration Test' )
		);

		$message = new ModelMessage(
			array(
				new MessagePart( $call ),
			)
		);

		$result = $resolver->execute_abilities( $message );

		$this->assertInstanceOf( UserMessage::class, $result );
		$parts = $result->getParts();
		$this->assertCount( 1, $parts );

		$response = $parts[0]->getFunctionResponse();
		$this->assertInstanceOf( FunctionResponse::class, $response );
		$data = $response->getResponse();
		$this->assertArrayHasKey( 'success', $data );
		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'title', $data );
		$this->assertSame( 'Integration Test', $data['title'] );
	}

	/**
	 * Test execute_ability rejects ability not in allowed list.
	 *
	 * @ticket 64769
	 */
	public function test_execute_ability_rejects_ability_not_in_allowed_list() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/simple' );
		$call     = new FunctionCall(
			'test-id',
			'wpab__wpaiclienttests__with-params',
			array( 'title' => 'Test' )
		);

		$response = $resolver->execute_ability( $call );

		$this->assertInstanceOf( FunctionResponse::class, $response );
		$data = $response->getResponse();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'error', $data );
		$this->assertStringContainsString( 'not specified in the allowed abilities list', $data['error'] );
		$this->assertArrayHasKey( 'code', $data );
		$this->assertSame( 'ability_not_allowed', $data['code'] );
	}

	/**
	 * Test execute_ability rejects all abilities when constructed with no abilities.
	 *
	 * @ticket 64769
	 */
	public function test_execute_ability_rejects_all_when_no_abilities_specified() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver();
		$call     = new FunctionCall(
			'test-id',
			'wpab__wpaiclienttests__simple',
			array()
		);

		$response = $resolver->execute_ability( $call );

		$this->assertInstanceOf( FunctionResponse::class, $response );
		$data = $response->getResponse();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'code', $data );
		$this->assertSame( 'ability_not_allowed', $data['code'] );
	}

	/**
	 * Test execute_abilities filters by allowed list.
	 *
	 * @ticket 64769
	 */
	public function test_execute_abilities_filters_by_allowed_list() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/simple' );

		$call1 = new FunctionCall(
			'call-1',
			'wpab__wpaiclienttests__simple',
			array()
		);

		$call2 = new FunctionCall(
			'call-2',
			'wpab__wpaiclienttests__with-params',
			array( 'title' => 'Test' )
		);

		$message = new ModelMessage(
			array(
				new MessagePart( $call1 ),
				new MessagePart( $call2 ),
			)
		);

		$result = $resolver->execute_abilities( $message );

		$parts = $result->getParts();
		$this->assertCount( 2, $parts );

		$response1_data = $parts[0]->getFunctionResponse()->getResponse();
		$this->assertArrayHasKey( 'success', $response1_data );
		$this->assertTrue( $response1_data['success'] );

		$response2_data = $parts[1]->getFunctionResponse()->getResponse();
		$this->assertSame( 'ability_not_allowed', $response2_data['code'] );
	}

	/**
	 * Test constructor accepts WP_Ability objects.
	 *
	 * @ticket 64769
	 */
	public function test_constructor_accepts_wp_ability_objects() {
		$ability  = wp_get_ability( 'wpaiclienttests/simple' );
		$resolver = new WP_AI_Client_Ability_Function_Resolver( $ability );
		$call     = new FunctionCall(
			'test-id',
			'wpab__wpaiclienttests__simple',
			array()
		);

		$response = $resolver->execute_ability( $call );

		$data = $response->getResponse();
		$this->assertArrayHasKey( 'success', $data );
		$this->assertTrue( $data['success'] );
	}

	/**
	 * Test constructor accepts mixed WP_Ability objects and strings.
	 *
	 * @ticket 64769
	 */
	public function test_constructor_accepts_mixed_ability_types() {
		$ability  = wp_get_ability( 'wpaiclienttests/simple' );
		$resolver = new WP_AI_Client_Ability_Function_Resolver( $ability, 'wpaiclienttests/with-params' );

		$call1     = new FunctionCall(
			'call-1',
			'wpab__wpaiclienttests__simple',
			array()
		);
		$response1 = $resolver->execute_ability( $call1 );
		$this->assertArrayHasKey( 'success', $response1->getResponse() );

		$call2     = new FunctionCall(
			'call-2',
			'wpab__wpaiclienttests__with-params',
			array( 'title' => 'Test' )
		);
		$response2 = $resolver->execute_ability( $call2 );
		$this->assertArrayHasKey( 'success', $response2->getResponse() );
	}

	/**
	 * Test that a call without arguments reaches an ability whose input schema is an object with only optional properties.
	 *
	 * @ticket 67010
	 */
	public function test_execute_ability_without_arguments_for_object_schema() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/optional-params' );
		$response = $resolver->execute_ability( new FunctionCall( 'test-id', 'wpab__wpaiclienttests__optional-params', array() ) );

		$this->assertSame(
			array(
				'success' => true,
				'input'   => array(),
			),
			$response->getResponse()
		);
	}

	/**
	 * Test that a call without arguments uses the default of the input schema.
	 *
	 * @ticket 67010
	 */
	public function test_execute_ability_without_arguments_uses_schema_default() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/default-params' );
		$response = $resolver->execute_ability( new FunctionCall( 'test-id', 'wpab__wpaiclienttests__default-params', array() ) );

		$this->assertSame(
			array(
				'success' => true,
				'input'   => array( 'limit' => 5 ),
			),
			$response->getResponse()
		);
	}

	/**
	 * Test that falsy scalar arguments are passed to the ability instead of being treated as missing.
	 *
	 * @ticket 67015
	 */
	public function test_execute_ability_passes_falsy_scalar_arguments() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/scalar-input' );
		$response = $resolver->execute_ability( new FunctionCall( 'test-id', 'wpab__wpaiclienttests__scalar-input', 0 ) );

		$this->assertSame( array( 'received' => 0 ), $response->getResponse() );
	}

	/**
	 * Tests that the resolver implements the function call resolver interface of the PHP AI Client.
	 *
	 * @ticket 64865
	 */
	public function test_implements_function_call_resolver_interface() {
		$this->assertInstanceOf( FunctionCallResolverInterface::class, new WP_AI_Client_Ability_Function_Resolver() );
	}

	/**
	 * Tests that canResolve() accepts an ability call.
	 *
	 * @ticket 64865
	 */
	public function test_can_resolve_returns_true_for_ability_call() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/simple' );

		$this->assertTrue( $resolver->canResolve( new FunctionCall( 'test-id', 'wpab__wpaiclienttests__simple', array() ) ) );
	}

	/**
	 * Tests that canResolve() accepts a call to an ability outside the allowed list.
	 *
	 * The call is answered with an error response instead of running the ability.
	 *
	 * @ticket 64865
	 */
	public function test_can_resolve_returns_true_for_ability_not_in_allowed_list() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/simple' );

		$this->assertTrue( $resolver->canResolve( new FunctionCall( 'test-id', 'wpab__wpaiclienttests__with-params', array() ) ) );
	}

	/**
	 * Tests that canResolve() rejects a call to a function that is not an ability.
	 *
	 * @ticket 64865
	 */
	public function test_can_resolve_returns_false_for_non_ability_call() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/simple' );

		$this->assertFalse( $resolver->canResolve( new FunctionCall( 'test-id', 'get_weather', array() ) ) );
	}

	/**
	 * Tests that resolve() executes the ability.
	 *
	 * @ticket 64865
	 */
	public function test_resolve_executes_ability() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/simple' );

		$response = $resolver->resolve( new FunctionCall( 'test-id', 'wpab__wpaiclienttests__simple', array() ) );

		$this->assertSame( 'test-id', $response->getId() );
		$this->assertSame( 'wpab__wpaiclienttests__simple', $response->getName() );
		$this->assertSame( array( 'success' => true ), $response->getResponse() );
	}

	/**
	 * Tests that resolve() returns an error response for an ability outside the allowed list.
	 *
	 * @ticket 64865
	 */
	public function test_resolve_returns_error_for_ability_not_in_allowed_list() {
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'wpaiclienttests/simple' );

		$response = $resolver->resolve( new FunctionCall( 'test-id', 'wpab__wpaiclienttests__with-params', array() ) );

		$this->assertSame( 'ability_not_allowed', $response->getResponse()['code'] );
	}
}
