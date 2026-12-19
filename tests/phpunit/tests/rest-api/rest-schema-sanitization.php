<?php
/**
 * Unit tests covering schema validation and sanitization functionality.
 *
 * @package WordPress
 * @subpackage REST API
 *
 * @group restapi
 */
class WP_Test_REST_Schema_Sanitization extends WP_UnitTestCase {

	public function test_type_number() {
		$schema = array(
			'type' => 'number',
		);
		$this->assertSame( 1.0, rest_sanitize_value_from_schema( 1, $schema ) );
		$this->assertSame( 1.10, rest_sanitize_value_from_schema( '1.10', $schema ) );
		$this->assertSame( 1.0, rest_sanitize_value_from_schema( '1abc', $schema ) );
		$this->assertSame( 0.0, rest_sanitize_value_from_schema( 'abc', $schema ) );
		$this->assertSame( 0.0, rest_sanitize_value_from_schema( array(), $schema ) );
	}

	public function test_type_integer() {
		$schema = array(
			'type' => 'integer',
		);
		$this->assertSame( 1, rest_sanitize_value_from_schema( 1, $schema ) );
		$this->assertSame( 1, rest_sanitize_value_from_schema( '1.10', $schema ) );
		$this->assertSame( 1, rest_sanitize_value_from_schema( '1abc', $schema ) );
		$this->assertSame( 0, rest_sanitize_value_from_schema( 'abc', $schema ) );
		$this->assertSame( 0, rest_sanitize_value_from_schema( array(), $schema ) );
	}

	public function test_type_string() {
		$schema = array(
			'type' => 'string',
		);
		$this->assertSame( 'Hello', rest_sanitize_value_from_schema( 'Hello', $schema ) );
		$this->assertSame( '1.10', rest_sanitize_value_from_schema( '1.10', $schema ) );
		$this->assertSame( '1.1', rest_sanitize_value_from_schema( 1.1, $schema ) );
		$this->assertSame( '1', rest_sanitize_value_from_schema( 1, $schema ) );
	}

	public function test_type_boolean() {
		$schema = array(
			'type' => 'boolean',
		);
		$this->assertTrue( rest_sanitize_value_from_schema( '1', $schema ) );
		$this->assertTrue( rest_sanitize_value_from_schema( 'true', $schema ) );
		$this->assertTrue( rest_sanitize_value_from_schema( '100', $schema ) );
		$this->assertTrue( rest_sanitize_value_from_schema( 1, $schema ) );
		$this->assertFalse( rest_sanitize_value_from_schema( '0', $schema ) );
		$this->assertFalse( rest_sanitize_value_from_schema( 'false', $schema ) );
		$this->assertFalse( rest_sanitize_value_from_schema( 0, $schema ) );
	}

	public function test_format_email() {
		$schema = array(
			'type'   => 'string',
			'format' => 'email',
		);
		$this->assertSame( 'email@example.com', rest_sanitize_value_from_schema( 'email@example.com', $schema ) );
		$this->assertSame( 'a@b.c', rest_sanitize_value_from_schema( 'a@b.c', $schema ) );
		$this->assertSame( 'invalid', rest_sanitize_value_from_schema( 'invalid', $schema ) );
	}

	public function test_format_ip() {
		$schema = array(
			'type'   => 'string',
			'format' => 'ip',
		);

		$this->assertSame( '127.0.0.1', rest_sanitize_value_from_schema( '127.0.0.1', $schema ) );
		$this->assertSame( 'hello', rest_sanitize_value_from_schema( 'hello', $schema ) );
		$this->assertSame( '2001:DB8:0:0:8:800:200C:417A', rest_sanitize_value_from_schema( '2001:DB8:0:0:8:800:200C:417A', $schema ) );
	}

	/**
	 * @ticket 49270
	 */
	public function test_format_hex_color() {
		$schema = array(
			'type'   => 'string',
			'format' => 'hex-color',
		);
		$this->assertSame( '#000000', rest_sanitize_value_from_schema( '#000000', $schema ) );
		$this->assertSame( '#FFF', rest_sanitize_value_from_schema( '#FFF', $schema ) );
		$this->assertSame( '', rest_sanitize_value_from_schema( 'WordPress', $schema ) );
	}

	/**
	 * @ticket 50053
	 */
	public function test_format_uuid() {
		$schema = array(
			'type'   => 'string',
			'format' => 'uuid',
		);
		$this->assertSame( '44', rest_sanitize_value_from_schema( 44, $schema ) );
		$this->assertSame( 'hello', rest_sanitize_value_from_schema( 'hello', $schema ) );
		$this->assertSame(
			'123e4567-e89b-12d3-a456-426655440000',
			rest_sanitize_value_from_schema( '123e4567-e89b-12d3-a456-426655440000', $schema )
		);
	}

	/**
	 * @ticket 66858
	 */
	public function test_custom_format_sanitization_with_enum() {
		$schema = array(
			'type'   => 'string',
			'format' => 'test-slug',
			'enum'   => array( 'hello-world' ),
		);
		add_filter( 'rest_sanitize_format_test-slug', 'sanitize_title' );
		$this->assertTrue( rest_validate_value_from_schema( 'Hello World!', $schema, 'slug' ) );
		$this->assertSame( 'hello-world', rest_sanitize_value_from_schema( 'Hello World!', $schema, 'slug' ) );
		$this->assertSame( 'hello-world', rest_sanitize_value_from_schema( 'hello-world', $schema, 'slug' ) );
	}

	/**
	 * @ticket 66858
	 */
	public function test_custom_format_sanitization_detects_duplicate_items() {
		add_filter( 'rest_sanitize_format_test-slug', 'sanitize_title' );
		$schema = array(
			'type'        => 'array',
			'items'       => array(
				'type'   => 'string',
				'format' => 'test-slug',
			),
			'uniqueItems' => true,
		);
		$this->assertWPError( rest_sanitize_value_from_schema( array( 'Hello World!', 'hello-world' ), $schema ) );
	}

	/**
	 * @ticket 66858
	 * @dataProvider data_custom_format_sanitized_inputs
	 *
	 * @param mixed        $input    Input value.
	 * @param string|array $type     Declared schema type.
	 * @param mixed        $expected Expected sanitized value passed to the filter.
	 */
	public function test_custom_format_sanitization_sanitizes_base_type_first( $input, $type, $expected ) {
		$schema = array(
			'type'   => $type,
			'format' => 'test-sanitized-input',
		);
		add_filter(
			'rest_sanitize_format_test-sanitized-input',
			function ( $actual, $args, $param ) use ( $expected, $type ) {
				$this->assertSame( $expected, $actual );
				$this->assertSame( is_array( $type ) ? 'integer' : $type, $args['type'] );
				$this->assertSame( 'field', $param );
				return $actual;
			},
			10,
			3
		);
		$this->assertSame( $expected, rest_sanitize_value_from_schema( $input, $schema, 'field' ) );
	}

	/**
	 * @return array
	 */
	public static function data_custom_format_sanitized_inputs() {
		return array(
			'string'         => array( 5, 'string', '5' ),
			'integer'        => array( '05', 'integer', 5 ),
			'number'         => array( '1.50', 'number', 1.5 ),
			'boolean'        => array( 'false', 'boolean', false ),
			'null'           => array( 'ignored', 'null', null ),
			'array'          => array( 'a,b', 'array', array( 'a', 'b' ) ),
			'object'         => array( (object) array( 'id' => 'actor' ), 'object', array( 'id' => 'actor' ) ),
			'multiple types' => array( '05', array( 'integer', 'string' ), 5 ),
		);
	}

	/**
	 * @ticket 66858
	 */
	public function test_custom_format_sanitization_sanitizes_object_properties_first() {
		add_filter(
			'rest_sanitize_format_test-normalized-actor',
			function ( $value ) {
				$this->assertSame( array( 'id' => 'https://example.org/a%20b' ), $value );
				return $value['id'];
			}
		);
		$schema = array(
			'type'                 => 'object',
			'format'               => 'test-normalized-actor',
			'additionalProperties' => false,
			'properties'           => array(
				'id' => array(
					'type'   => 'string',
					'format' => 'uri',
				),
			),
		);
		$this->assertSame(
			'https://example.org/a%20b',
			rest_sanitize_value_from_schema(
				(object) array(
					'id'    => 'https://example.org/a b',
					'extra' => 'drop',
				),
				$schema
			)
		);
	}

	/**
	 * @ticket 66858
	 * @dataProvider data_custom_format_return_values
	 *
	 * @param mixed $expected Callback result.
	 */
	public function test_custom_format_sanitization_preserves_callback_result( $expected ) {
		add_filter(
			'rest_sanitize_format_test-result',
			static function () use ( $expected ) {
				return $expected;
			}
		);
		$this->assertSame(
			$expected,
			rest_sanitize_value_from_schema(
				'input',
				array(
					'type'   => 'string',
					'format' => 'test-result',
				)
			)
		);
	}

	/**
	 * @return array
	 */
	public static function data_custom_format_return_values() {
		return array(
			'string'   => array( 'id' ),
			'integer'  => array( 7 ),
			'float'    => array( 1.5 ),
			'false'    => array( false ),
			'null'     => array( null ),
			'array'    => array( array( 'id' => 'actor' ) ),
			'object'   => array( (object) array( 'id' => 'actor' ) ),
			'WP_Error' => array( new WP_Error( 'test-error', 'Cannot sanitize.' ) ),
		);
	}

	/**
	 * @ticket 66858
	 * @dataProvider data_custom_format_combining_sanitization
	 *
	 * @param string $keyword   Combining keyword.
	 * @param bool   $on_branch Whether the format belongs to the branch.
	 */
	public function test_custom_format_sanitization_preserves_combining_result( $keyword, $on_branch ) {
		$object = array(
			'type'       => 'object',
			'required'   => array( 'id' ),
			'properties' => array(
				'id' => array(
					'type'   => 'string',
					'format' => 'uri',
				),
			),
		);
		if ( $on_branch ) {
			$object['format'] = 'test-actor';
		}

		$schema = array(
			$keyword => array(
				array(
					'type'   => 'string',
					'format' => 'uri',
				),
				$object,
			),
		);
		if ( ! $on_branch ) {
			$schema['format'] = 'test-actor';
		}

		add_filter(
			'rest_sanitize_format_test-actor',
			static function ( $value ) {
				return is_array( $value ) ? sanitize_url( $value['id'] ) : $value;
			}
		);
		$this->assertSame( 'https://example.org/actor%201', rest_sanitize_value_from_schema( array( 'id' => 'https://example.org/actor 1' ), $schema, 'actor' ) );
		$this->assertSame( 'https://example.org/actor%201', rest_sanitize_value_from_schema( 'https://example.org/actor 1', $schema, 'actor' ) );
	}

	/**
	 * @return array
	 */
	public static function data_custom_format_combining_sanitization() {
		return array(
			'anyOf parent' => array( 'anyOf', false ),
			'oneOf parent' => array( 'oneOf', false ),
			'anyOf branch' => array( 'anyOf', true ),
			'oneOf branch' => array( 'oneOf', true ),
		);
	}

	/**
	 * @ticket 66858
	 */
	public function test_custom_format_sanitization_preserves_nested_and_typed_combining_results() {
		add_filter(
			'rest_sanitize_format_test-id',
			static function ( $value ) {
				return $value['id'];
			}
		);

		$nested_schema = array(
			'anyOf' => array(
				array(
					'oneOf' => array(
						array(
							'type'   => 'object',
							'format' => 'test-id',
						),
					),
				),
			),
		);
		$this->assertSame( 'actor', rest_sanitize_value_from_schema( array( 'id' => 'actor' ), $nested_schema ) );

		$typed_schema = array(
			'type'  => 'object',
			'anyOf' => array(
				array(
					'type'   => 'object',
					'format' => 'test-id',
				),
			),
		);
		$this->assertSame( 'actor', rest_sanitize_value_from_schema( array( 'id' => 'actor' ), $typed_schema ) );

		$multitype_schema = array(
			'type'  => array( 'object', 'integer' ),
			'anyOf' => array(
				array(
					'type'   => 'object',
					'format' => 'test-id',
				),
			),
		);
		$this->assertSame( 'actor', rest_sanitize_value_from_schema( array( 'id' => 'actor' ), $multitype_schema ) );
	}

	/**
	 * @ticket 66858
	 */
	public function test_combining_schema_preserves_parent_sanitization_rules() {
		$this->assertSame(
			5.0,
			rest_sanitize_value_from_schema(
				'5',
				array(
					'type'  => 'number',
					'anyOf' => array( array( 'type' => 'integer' ) ),
				)
			)
		);
		$this->assertSame(
			array( 'a', 'b' ),
			rest_sanitize_value_from_schema(
				'a,b',
				array(
					'type'  => 'array',
					'anyOf' => array( array( 'type' => 'string' ) ),
				)
			)
		);
		$this->assertSame(
			array( 'label' => 'Text' ),
			rest_sanitize_value_from_schema(
				array(
					'label' => '<b>Text</b>',
					'drop'  => true,
				),
				array(
					'anyOf'                => array( array( 'type' => 'object' ) ),
					'properties'           => array(
						'label' => array(
							'type'   => 'string',
							'format' => 'text-field',
						),
					),
					'additionalProperties' => false,
				)
			)
		);
	}

	/**
	 * @ticket 66858
	 */
	public function test_custom_format_sanitization_ignores_invalid_format_names() {
		add_filter( 'rest_sanitize_format_', '__return_false' );
		foreach ( array( '', array() ) as $format ) {
			$this->assertSame(
				'value',
				rest_sanitize_value_from_schema(
					'value',
					array(
						'type'   => 'string',
						'format' => $format,
					)
				)
			);
		}
	}

	/**
	 * @ticket 66858
	 * @dataProvider data_custom_format_nested_schemas
	 *
	 * @param array  $schema   Schema containing a custom format.
	 * @param mixed  $value    Value to sanitize.
	 * @param mixed  $expected Expected sanitized value.
	 * @param string $param    Expected nested parameter name.
	 */
	public function test_custom_format_sanitization_in_nested_schema( $schema, $value, $expected, $param ) {
		add_filter(
			'rest_sanitize_format_test-slug',
			function ( $value, $args, $name ) use ( $param ) {
				$this->assertSame( $param, $name );
				return sanitize_title( $value );
			},
			10,
			3
		);

		$this->assertSame( $expected, rest_sanitize_value_from_schema( $value, $schema, 'payload' ) );

		$error = new WP_Error( 'invalid_test_slug', 'The slug cannot be sanitized.' );
		add_filter(
			'rest_sanitize_format_test-slug',
			static function () use ( $error ) {
				return $error;
			},
			20
		);

		$this->assertSame( $error, rest_sanitize_value_from_schema( $value, $schema, 'payload' ) );
	}

	/**
	 * @return array
	 */
	public static function data_custom_format_nested_schemas() {
		$leaf = array(
			'type'   => 'string',
			'format' => 'test-slug',
		);
		return array(
			'property'            => array(
				array(
					'type'       => 'object',
					'properties' => array( 'slug' => $leaf ),
				),
				array( 'slug' => 'Hello World!' ),
				array( 'slug' => 'hello-world' ),
				'payload[slug]',
			),
			'items'               => array(
				array(
					'type'  => 'array',
					'items' => $leaf,
				),
				array( 'Hello World!' ),
				array( 'hello-world' ),
				'payload[0]',
			),
			'pattern property'    => array(
				array(
					'type'              => 'object',
					'patternProperties' => array( '^slug$' => $leaf ),
				),
				array( 'slug' => 'Hello World!' ),
				array( 'slug' => 'hello-world' ),
				'payload[slug]',
			),
			'additional property' => array(
				array(
					'type'                 => 'object',
					'additionalProperties' => $leaf,
				),
				array( 'slug' => 'Hello World!' ),
				array( 'slug' => 'hello-world' ),
				'payload[slug]',
			),
			'anyOf'               => array(
				array( 'anyOf' => array( $leaf, array( 'type' => 'object' ) ) ),
				'Hello World!',
				'hello-world',
				'payload',
			),
			'oneOf'               => array(
				array( 'oneOf' => array( $leaf, array( 'type' => 'object' ) ) ),
				'Hello World!',
				'hello-world',
				'payload',
			),
		);
	}

	/**
	 * @ticket 66858
	 */
	public function test_custom_format_sanitization_does_not_override_builtin_formats() {
		$values = array(
			'hex-color'      => array( '#FFF', '#FFF' ),
			'date-time'      => array( '<b>2026-11-30T10:00:00Z</b>', '2026-11-30T10:00:00Z' ),
			'email'          => array( '<b>test@example.org</b>', 'test@example.org' ),
			'uri'            => array( 'https://example.org/a b', 'https://example.org/a%20b' ),
			'ip'             => array( '<b>127.0.0.1</b>', '127.0.0.1' ),
			'uuid'           => array( '<b>123e4567-e89b-12d3-a456-426655440000</b>', '123e4567-e89b-12d3-a456-426655440000' ),
			'text-field'     => array( '<b>text</b>', 'text' ),
			'textarea-field' => array( "<b>line one</b>\nline two", "line one\nline two" ),
		);
		foreach ( $values as $format => $values_for_format ) {
			add_filter( "rest_sanitize_format_{$format}", '__return_false' );
			$this->assertSame(
				$values_for_format[1],
				rest_sanitize_value_from_schema(
					$values_for_format[0],
					array(
						'type'   => 'string',
						'format' => $format,
					)
				),
				$format
			);
		}
		$this->assertSame(
			array( '<b>text</b>' ),
			rest_sanitize_value_from_schema(
				'<b>text</b>',
				array(
					'type'   => 'array',
					'format' => 'text-field',
				)
			)
		);
		$this->assertSame(
			'unchanged',
			rest_sanitize_value_from_schema(
				'unchanged',
				array(
					'type'   => 'string',
					'format' => 'unhandled-format',
				)
			)
		);
		$this->assertSame(
			'5',
			rest_sanitize_value_from_schema(
				5,
				array(
					'type'   => 'string',
					'format' => 'unhandled-format',
				)
			)
		);
	}

	public function test_type_array() {
		$schema = array(
			'type'  => 'array',
			'items' => array(
				'type' => 'number',
			),
		);
		$this->assertSame( array( 1.0 ), rest_sanitize_value_from_schema( array( 1 ), $schema ) );
		$this->assertSame( array( 1.0 ), rest_sanitize_value_from_schema( array( '1' ), $schema ) );
	}

	public function test_type_array_nested() {
		$schema = array(
			'type'  => 'array',
			'items' => array(
				'type'  => 'array',
				'items' => array(
					'type' => 'number',
				),
			),
		);
		$this->assertSame( array( array( 1.0 ), array( 2.0 ) ), rest_sanitize_value_from_schema( array( array( 1 ), array( 2 ) ), $schema ) );
		$this->assertSame( array( array( 1.0 ), array( 2.0 ) ), rest_sanitize_value_from_schema( array( array( '1' ), array( '2' ) ), $schema ) );
	}

	public function test_type_array_as_csv() {
		$schema = array(
			'type'  => 'array',
			'items' => array(
				'type' => 'number',
			),
		);
		$this->assertSame( array( 1.0, 2.0 ), rest_sanitize_value_from_schema( '1,2', $schema ) );
		$this->assertSame( array( 1.0, 2.0, 0.0 ), rest_sanitize_value_from_schema( '1,2,a', $schema ) );
		$this->assertSame( array( 1.0, 2.0 ), rest_sanitize_value_from_schema( '1,2,', $schema ) );
	}

	public function test_type_array_with_enum() {
		$schema = array(
			'type'  => 'array',
			'items' => array(
				'enum' => array( 'chicken', 'ribs', 'brisket' ),
				'type' => 'string',
			),
		);
		$this->assertSame( array( 'ribs', 'brisket' ), rest_sanitize_value_from_schema( array( 'ribs', 'brisket' ), $schema ) );
		$this->assertSame( array( 'coleslaw' ), rest_sanitize_value_from_schema( array( 'coleslaw' ), $schema ) );
	}

	public function test_type_array_with_enum_as_csv() {
		$schema = array(
			'type'  => 'array',
			'items' => array(
				'enum' => array( 'chicken', 'ribs', 'brisket' ),
				'type' => 'string',
			),
		);
		$this->assertSame( array( 'ribs', 'chicken' ), rest_sanitize_value_from_schema( 'ribs,chicken', $schema ) );
		$this->assertSame( array( 'chicken', 'coleslaw' ), rest_sanitize_value_from_schema( 'chicken,coleslaw', $schema ) );
		$this->assertSame( array( 'chicken', 'coleslaw' ), rest_sanitize_value_from_schema( 'chicken,coleslaw,', $schema ) );
	}

	public function test_type_array_is_associative() {
		$schema = array(
			'type'  => 'array',
			'items' => array(
				'type' => 'string',
			),
		);
		$this->assertSame(
			array( '1', '2' ),
			rest_sanitize_value_from_schema(
				array(
					'first'  => '1',
					'second' => '2',
				),
				$schema
			)
		);
	}

	public function test_type_object() {
		$schema = array(
			'type'       => 'object',
			'properties' => array(
				'a' => array(
					'type' => 'number',
				),
			),
		);
		$this->assertSame( array( 'a' => 1.0 ), rest_sanitize_value_from_schema( array( 'a' => 1 ), $schema ) );
		$this->assertSame( array( 'a' => 1.0 ), rest_sanitize_value_from_schema( array( 'a' => '1' ), $schema ) );
		$this->assertSame(
			array(
				'a' => 1.0,
				'b' => 1,
			),
			rest_sanitize_value_from_schema(
				array(
					'a' => '1',
					'b' => 1,
				),
				$schema
			)
		);
	}

	public function test_type_object_strips_additional_properties() {
		$schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'a' => array(
					'type' => 'number',
				),
			),
			'additionalProperties' => false,
		);
		$this->assertSame( array( 'a' => 1.0 ), rest_sanitize_value_from_schema( array( 'a' => 1 ), $schema ) );
		$this->assertSame( array( 'a' => 1.0 ), rest_sanitize_value_from_schema( array( 'a' => '1' ), $schema ) );
		$this->assertSame(
			array( 'a' => 1.0 ),
			rest_sanitize_value_from_schema(
				array(
					'a' => '1',
					'b' => 1,
				),
				$schema
			)
		);
	}

	/**
	 * @ticket 51024
	 *
	 * @dataProvider data_type_object_pattern_properties
	 *
	 * @param array $pattern_properties
	 * @param array $value
	 * @param array $expected
	 */
	public function test_type_object_pattern_properties( $pattern_properties, $value, $expected ) {
		$schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'propA' => array( 'type' => 'string' ),
			),
			'patternProperties'    => $pattern_properties,
			'additionalProperties' => false,
		);

		$this->assertSame( $expected, rest_sanitize_value_from_schema( $value, $schema ) );
	}

	/**
	 * @return array
	 */
	public static function data_type_object_pattern_properties() {
		return array(
			array( array(), array(), array() ),
			array( array(), array( 'propA' => 'a' ), array( 'propA' => 'a' ) ),
			array(
				array(),
				array(
					'propA' => 'a',
					'propB' => 'b',
				),
				array( 'propA' => 'a' ),
			),
			array(
				array(
					'propB' => array( 'type' => 'string' ),
				),
				array( 'propA' => 'a' ),
				array( 'propA' => 'a' ),
			),
			array(
				array(
					'propB' => array( 'type' => 'string' ),
				),
				array(
					'propA' => 'a',
					'propB' => 'b',
				),
				array(
					'propA' => 'a',
					'propB' => 'b',
				),
			),
			array(
				array(
					'.*C' => array( 'type' => 'string' ),
				),
				array(
					'propA' => 'a',
					'propC' => 'c',
				),
				array(
					'propA' => 'a',
					'propC' => 'c',
				),
			),
			array(
				array(
					'[0-9]' => array( 'type' => 'integer' ),
				),
				array(
					'propA' => 'a',
					'prop0' => '0',
				),
				array(
					'propA' => 'a',
					'prop0' => 0,
				),
			),
			array(
				array(
					'.+' => array( 'type' => 'string' ),
				),
				array(
					''      => '',
					'propA' => 'a',
				),
				array( 'propA' => 'a' ),
			),
		);
	}

	public function test_type_object_nested() {
		$schema = array(
			'type'       => 'object',
			'properties' => array(
				'a' => array(
					'type'       => 'object',
					'properties' => array(
						'b' => array( 'type' => 'number' ),
						'c' => array( 'type' => 'number' ),
					),
				),
			),
		);

		$this->assertSame(
			array(
				'a' => array(
					'b' => 1.0,
					'c' => 3.0,
				),
			),
			rest_sanitize_value_from_schema(
				array(
					'a' => array(
						'b' => '1',
						'c' => '3',
					),
				),
				$schema
			)
		);
		$this->assertSame(
			array(
				'a' => array(
					'b' => 1.0,
					'c' => 3.0,
					'd' => '1',
				),
				'b' => 1,
			),
			rest_sanitize_value_from_schema(
				array(
					'a' => array(
						'b' => '1',
						'c' => '3',
						'd' => '1',
					),
					'b' => 1,
				),
				$schema
			)
		);
		$this->assertSame( array( 'a' => array() ), rest_sanitize_value_from_schema( array( 'a' => null ), $schema ) );
	}

	public function test_type_object_stdclass() {
		$schema = array(
			'type'       => 'object',
			'properties' => array(
				'a' => array(
					'type' => 'number',
				),
			),
		);
		$this->assertSame( array( 'a' => 1.0 ), rest_sanitize_value_from_schema( (object) array( 'a' => '1' ), $schema ) );
	}

	/**
	 * @ticket 42961
	 */
	public function test_type_object_accepts_empty_string() {
		$this->assertSame( array(), rest_sanitize_value_from_schema( '', array( 'type' => 'object' ) ) );
	}

	public function test_type_unknown() {
		$this->setExpectedIncorrectUsage( 'rest_sanitize_value_from_schema' );

		$schema = array(
			'type' => 'lalala',
		);
		$this->assertSame( 'Best lyrics', rest_sanitize_value_from_schema( 'Best lyrics', $schema ) );
		$this->assertSame( 1.10, rest_sanitize_value_from_schema( 1.10, $schema ) );
		$this->assertSame( 1, rest_sanitize_value_from_schema( 1, $schema ) );
	}

	public function test_no_type() {
		$this->setExpectedIncorrectUsage( 'rest_sanitize_value_from_schema' );

		$schema = array(
			'type' => null,
		);
		$this->assertSame( 'Nothing', rest_sanitize_value_from_schema( 'Nothing', $schema ) );
		$this->assertSame( 1.10, rest_sanitize_value_from_schema( 1.10, $schema ) );
		$this->assertSame( 1, rest_sanitize_value_from_schema( 1, $schema ) );
	}

	public function test_nullable_date() {
		$schema = array(
			'type'   => array( 'string', 'null' ),
			'format' => 'date-time',
		);

		$this->assertNull( rest_sanitize_value_from_schema( null, $schema ) );
		$this->assertSame( '2019-09-19T18:00:00', rest_sanitize_value_from_schema( '2019-09-19T18:00:00', $schema ) );
		$this->assertSame( 'lalala', rest_sanitize_value_from_schema( 'lalala', $schema ) );
	}

	/**
	 * @ticket 50189
	 */
	public function test_format_validation_is_skipped_if_non_string_type() {
		$schema = array(
			'type'   => 'array',
			'format' => 'hex-color',
		);
		$this->assertSame( array( '#fff' ), rest_sanitize_value_from_schema( '#fff', $schema ) );
		$this->assertSame( array( '#qrst' ), rest_sanitize_value_from_schema( '#qrst', $schema ) );
	}

	/**
	 * @ticket 50189
	 */
	public function test_format_validation_is_applied_if_missing_type() {
		if ( PHP_VERSION_ID >= 80000 ) {
			$this->expectWarning(); // For the undefined index.
		} else {
			$this->expectNotice(); // For the undefined index.
		}

		$this->setExpectedIncorrectUsage( 'rest_sanitize_value_from_schema' );

		$schema = array( 'format' => 'hex-color' );
		$this->assertSame( '#abc', rest_sanitize_value_from_schema( '#abc', $schema ) );
		$this->assertSame( '', rest_sanitize_value_from_schema( '#jkl', $schema ) );
	}

	/**
	 * @ticket 50189
	 */
	public function test_format_validation_is_applied_if_unknown_type() {
		$this->setExpectedIncorrectUsage( 'rest_sanitize_value_from_schema' );

		$schema = array(
			'format' => 'hex-color',
			'type'   => 'str',
		);
		$this->assertSame( '#abc', rest_sanitize_value_from_schema( '#abc', $schema ) );
		$this->assertSame( '', rest_sanitize_value_from_schema( '#jkl', $schema ) );
	}

	public function test_object_or_string() {
		$schema = array(
			'type'       => array( 'object', 'string' ),
			'properties' => array(
				'raw' => array(
					'type' => 'string',
				),
			),
		);

		$this->assertSame( 'My Value', rest_sanitize_value_from_schema( 'My Value', $schema ) );
		$this->assertSame( array( 'raw' => 'My Value' ), rest_sanitize_value_from_schema( array( 'raw' => 'My Value' ), $schema ) );
		$this->assertSame( array( 'raw' => '1' ), rest_sanitize_value_from_schema( array( 'raw' => 1 ), $schema ) );
	}

	public function test_object_or_bool() {
		$schema = array(
			'type'       => array( 'object', 'boolean' ),
			'properties' => array(
				'raw' => array(
					'type' => 'boolean',
				),
			),
		);

		$this->assertTrue( rest_sanitize_value_from_schema( true, $schema ) );
		$this->assertTrue( rest_sanitize_value_from_schema( '1', $schema ) );
		$this->assertTrue( rest_sanitize_value_from_schema( 1, $schema ) );

		$this->assertFalse( rest_sanitize_value_from_schema( false, $schema ) );
		$this->assertFalse( rest_sanitize_value_from_schema( '0', $schema ) );
		$this->assertFalse( rest_sanitize_value_from_schema( 0, $schema ) );

		$this->assertSame( array( 'raw' => true ), rest_sanitize_value_from_schema( array( 'raw' => true ), $schema ) );
		$this->assertSame( array( 'raw' => true ), rest_sanitize_value_from_schema( array( 'raw' => '1' ), $schema ) );
		$this->assertSame( array( 'raw' => true ), rest_sanitize_value_from_schema( array( 'raw' => 1 ), $schema ) );

		$this->assertSame( array( 'raw' => false ), rest_sanitize_value_from_schema( array( 'raw' => false ), $schema ) );
		$this->assertSame( array( 'raw' => false ), rest_sanitize_value_from_schema( array( 'raw' => '0' ), $schema ) );
		$this->assertSame( array( 'raw' => false ), rest_sanitize_value_from_schema( array( 'raw' => 0 ), $schema ) );

		$this->assertSame( array( 'raw' => true ), rest_sanitize_value_from_schema( array( 'raw' => 'something non boolean' ), $schema ) );
	}

	/**
	 * @ticket 50300
	 */
	public function test_multi_type_with_no_known_types() {
		$this->setExpectedIncorrectUsage( 'rest_handle_multi_type_schema' );
		$this->setExpectedIncorrectUsage( 'rest_sanitize_value_from_schema' );

		$schema = array(
			'type' => array( 'invalid', 'type' ),
		);

		$this->assertSame( 'My Value', rest_sanitize_value_from_schema( 'My Value', $schema ) );
	}

	/**
	 * @ticket 50300
	 */
	public function test_multi_type_with_some_unknown_types() {
		$this->setExpectedIncorrectUsage( 'rest_handle_multi_type_schema' );
		$this->setExpectedIncorrectUsage( 'rest_sanitize_value_from_schema' );

		$schema = array(
			'type' => array( 'object', 'type' ),
		);

		$this->assertSame( 'My Value', rest_sanitize_value_from_schema( 'My Value', $schema ) );
	}

	/**
	 * @ticket 50300
	 */
	public function test_multi_type_returns_null_if_no_valid_type() {
		$schema = array(
			'type' => array( 'number', 'string' ),
		);

		$this->assertNull( rest_sanitize_value_from_schema( array( 'Hello!' ), $schema ) );
	}

	/**
	 * @ticket 48821
	 */
	public function test_unique_items_after_sanitization() {
		$schema = array(
			'type'        => 'array',
			'uniqueItems' => true,
			'items'       => array(
				'type'   => 'string',
				'format' => 'uri',
			),
		);

		$data = array(
			'https://example.org/hello%20world',
			'https://example.org/hello world',
		);

		$this->assertTrue( rest_validate_value_from_schema( $data, $schema ) );
		$this->assertWPError( rest_sanitize_value_from_schema( $data, $schema ) );
	}

	/**
	 * @ticket 51025
	 */
	public function test_any_of() {
		$schema = array(
			'anyOf' => array(
				array(
					'type'       => 'integer',
					'multipleOf' => 2,
				),
				array(
					'type'      => 'string',
					'maxLength' => 1,
				),
			),
		);

		$this->assertSame( 4, rest_sanitize_value_from_schema( '4', $schema ) );
		$this->assertSame( '5', rest_sanitize_value_from_schema( '5', $schema ) );
		$this->assertWPError( rest_sanitize_value_from_schema( true, $schema ) );
		$this->assertWPError( rest_sanitize_value_from_schema( '11', $schema ) );
	}

	/**
	 * @ticket 51025
	 */
	public function test_one_of() {
		$schema = array(
			'oneOf' => array(
				array(
					'type'       => 'integer',
					'multipleOf' => 2,
				),
				array(
					'type'      => 'string',
					'maxLength' => 1,
				),
			),
		);

		$this->assertSame( 10, rest_sanitize_value_from_schema( '10', $schema ) );
		$this->assertSame( '5', rest_sanitize_value_from_schema( '5', $schema ) );
		$this->assertWPError( rest_sanitize_value_from_schema( true, $schema ) );
		$this->assertWPError( rest_sanitize_value_from_schema( '11', $schema ) );
		$this->assertWPError( rest_sanitize_value_from_schema( '4', $schema ) );
	}
}
