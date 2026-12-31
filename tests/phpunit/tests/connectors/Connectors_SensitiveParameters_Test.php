<?php
/**
 * Tests that connector credentials are redacted from stack traces.
 *
 * @group connectors
 */
class Connectors_SensitiveParameters_Test extends WP_UnitTestCase {

	/**
	 * Tests that parameters which receive credentials are marked as sensitive.
	 *
	 * @ticket 67240
	 *
	 * @requires PHP 8.2
	 *
	 * @dataProvider data_sensitive_parameters
	 *
	 * @covers ::_wp_connectors_mask_api_key
	 * @covers ::_wp_connectors_is_ai_api_key_valid
	 * @covers ::wp_connectors_parse_application_password_credentials
	 * @covers ::wp_connectors_sanitize_application_password_credentials
	 *
	 * @param string $callback  Function name.
	 * @param string $parameter Parameter name.
	 */
	public function test_credential_parameters_are_marked_as_sensitive( string $callback, string $parameter ) {
		$reflection = new ReflectionParameter( $callback, $parameter );

		$this->assertCount( 1, $reflection->getAttributes( 'SensitiveParameter' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: string, 1: string }>
	 */
	public static function data_sensitive_parameters(): array {
		return array(
			'masking an API key'              => array( '_wp_connectors_mask_api_key', 'key' ),
			'validating an API key'           => array( '_wp_connectors_is_ai_api_key_valid', 'key' ),
			'parsing application password'    => array( 'wp_connectors_parse_application_password_credentials', 'value' ),
			'sanitizing application password' => array( 'wp_connectors_sanitize_application_password_credentials', 'value' ),
		);
	}
}
