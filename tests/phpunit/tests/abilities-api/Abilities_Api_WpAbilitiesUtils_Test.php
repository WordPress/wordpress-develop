<?php

declare( strict_types=1 );

/**
 * Tests for the helpers that the core abilities share.
 *
 * @covers WP_Abilities_Utils
 *
 * @group abilities-api
 */
class Abilities_Api_WpAbilitiesUtils_Test extends WP_UnitTestCase {

	/**
	 * Each field is listed in order, followed by the paths of its sub-fields.
	 *
	 * @ticket 67057
	 */
	public function test_get_field_paths(): void {
		$properties = array(
			'id'       => array( 'type' => 'integer' ),
			'title'    => array(
				'type'       => 'object',
				'properties' => array(
					'raw'      => array( 'type' => 'string' ),
					'rendered' => array( 'type' => 'string' ),
				),
			),
			// The list of sub-fields can also be an object instead of an array.
			'date'     => array(
				'type'       => 'object',
				'properties' => (object) array( 'gmt' => array( 'type' => 'string' ) ),
			),
			'meta'     => array(
				'type'       => 'object',
				'properties' => array(),
			),
			'modified' => array( 'type' => 'string' ),
		);

		$this->assertSame(
			array( 'id', 'title', 'title.raw', 'title.rendered', 'date', 'date.gmt', 'meta', 'modified' ),
			WP_Abilities_Utils::get_field_paths( $properties )
		);
		$this->assertSame( array(), WP_Abilities_Utils::get_field_paths( array() ) );
	}

	/**
	 * The schema of `fields` lists every field path, and names the default fields in its
	 * default and in its description.
	 *
	 * @ticket 67057
	 */
	public function test_get_fields_input_schema(): void {
		$properties = array(
			'id'    => array( 'type' => 'integer' ),
			'title' => array(
				'type'       => 'object',
				'properties' => array( 'raw' => array( 'type' => 'string' ) ),
			),
		);

		$this->assertSame(
			array(
				'type'        => 'array',
				'uniqueItems' => true,
				'items'       => array(
					'type' => 'string',
					'enum' => array( 'id', 'title', 'title.raw' ),
				),
				'default'     => array( 'id', 'title.raw' ),
				'description' => 'Returns `id`, `title.raw` by default.',
			),
			WP_Abilities_Utils::get_fields_input_schema( $properties, array( 'id', 'title.raw' ), 'Returns %s by default.' )
		);
	}

	/**
	 * A member of the input is read as an array when schema validation reads it as an object.
	 *
	 * @ticket 67057
	 *
	 * @dataProvider data_input_objects
	 *
	 * @param array<string, mixed>      $input    The ability input.
	 * @param array<string, mixed>|null $expected The expected member.
	 */
	public function test_get_input_object( array $input, ?array $expected ): void {
		$this->assertSame( $expected, WP_Abilities_Utils::get_input_object( $input, 'where' ) );
	}

	/**
	 * Data provider for the input members.
	 *
	 * @return array<string, array{array<string, mixed>, array<string, mixed>|null}>
	 */
	public static function data_input_objects(): array {
		return array(
			'left out'     => array( array( 'data' => array( 'id' => 1 ) ), array() ),
			'array'        => array( array( 'where' => array( 'id' => 1 ) ), array( 'id' => 1 ) ),
			'stdClass'     => array( array( 'where' => (object) array( 'id' => 1 ) ), array( 'id' => 1 ) ),
			'empty string' => array( array( 'where' => '' ), array() ),
			'null'         => array( array( 'where' => null ), null ),
			'string'       => array( array( 'where' => 'id' ), null ),
			'integer'      => array( array( 'where' => 1 ), null ),
			'boolean'      => array( array( 'where' => true ), null ),
		);
	}

	/**
	 * A whole number of at least the minimum is read as an integer, and anything else is
	 * rejected.
	 *
	 * @ticket 67057
	 *
	 * @dataProvider data_filter_ints
	 *
	 * @param mixed    $value    The raw input value.
	 * @param int      $min      The smallest acceptable value.
	 * @param int|null $expected The expected integer.
	 */
	public function test_parse_filter_int( $value, int $min, ?int $expected ): void {
		$this->assertSame( $expected, WP_Abilities_Utils::parse_filter_int( $value, $min ) );
	}

	/**
	 * Data provider for the integers.
	 *
	 * @return array<string, array{mixed, int, int|null}>
	 */
	public static function data_filter_ints(): array {
		return array(
			'integer'                  => array( 2, 1, 2 ),
			'integer below minimum'    => array( 0, 1, null ),
			'zero as minimum'          => array( 0, 0, 0 ),
			'digits'                   => array( '2', 1, 2 ),
			'digits below minimum'     => array( '0', 1, null ),
			'whole float'              => array( 2.0, 1, 2 ),
			'whole float as string'    => array( '2.0', 1, 2 ),
			'plus sign'                => array( '+2', 1, 2 ),
			'leading space'            => array( ' 2', 1, 2 ),
			'negative'                 => array( -2, 0, null ),
			'negative as string'       => array( '-2', 0, null ),
			'fraction'                 => array( 2.5, 1, null ),
			'fraction as string'       => array( '2.5', 1, null ),
			// On 32-bit PHP, 2 ** 53 - 1 is beyond the integer range.
			'largest exact float'      => array( 2.0 ** 53 - 1, 1, 2 ** 53 - 1 <= PHP_INT_MAX ? 2 ** 53 - 1 : null ),
			'float beyond exact range' => array( 2.0 ** 53, 1, null ),
			'rounded to a float'       => array( '+9007199254740993', 1, null ),
			'empty string'             => array( '', 0, null ),
			'text'                     => array( 'two', 0, null ),
			'digits and letters'       => array( '2abc', 0, null ),
			'true'                     => array( true, 0, null ),
			'false'                    => array( false, 0, null ),
			'null'                     => array( null, 0, null ),
			'array'                    => array( array( 2 ), 0, null ),
		);
	}

	/**
	 * The invalid parameter error has the 400 status and names the parameter in `params`.
	 *
	 * @ticket 67057
	 */
	public function test_get_invalid_param_error(): void {
		$error = WP_Abilities_Utils::get_invalid_param_error( 'acme_invalid_filter', 'where[parent]', 'The parent is not valid.' );

		$this->assertSame( 'acme_invalid_filter', $error->get_error_code(), 'The error should have the given code.' );
		$this->assertSame( 'The parent is not valid.', $error->get_error_message(), 'The error should have the given message.' );
		$this->assertSame(
			array(
				'status' => 400,
				'params' => array( 'where[parent]' => 'The parent is not valid.' ),
			),
			$error->get_error_data(),
			'The error data should hold the status and the parameter.'
		);
	}

	/**
	 * A date is formatted in the site's timezone and in GMT.
	 *
	 * @ticket 67057
	 *
	 * @dataProvider data_dates
	 *
	 * @param string                         $timezone The site's timezone.
	 * @param DateTimeImmutable|string|false $date     The date.
	 * @param string|null                    $site     The expected date in the site's timezone.
	 * @param string|null                    $gmt      The expected date in GMT.
	 */
	public function test_format_date( string $timezone, $date, ?string $site, ?string $gmt ): void {
		update_option( 'timezone_string', $timezone );

		$this->assertSame( $site, WP_Abilities_Utils::format_site_date( $date ), 'The date should be in the timezone of the site.' );
		$this->assertSame( $gmt, WP_Abilities_Utils::format_gmt_date( $date ), 'The date should be in GMT.' );
	}

	/**
	 * Data provider for the dates.
	 *
	 * @return array<string, array{string, DateTimeImmutable|string|false, string|null, string|null}>
	 */
	public static function data_dates(): array {
		return array(
			'stored date, behind GMT'     => array( 'America/New_York', '2024-07-04 03:30:00', '2024-07-03T23:30:00-04:00', '2024-07-04T03:30:00+00:00' ),
			'stored date, ahead of GMT'   => array( 'Asia/Kathmandu', '2024-01-15 12:00:00', '2024-01-15T17:45:00+05:45', '2024-01-15T12:00:00+00:00' ),
			'date object'                 => array( 'America/New_York', new DateTimeImmutable( '2024-01-15 12:00:00', new DateTimeZone( 'UTC' ) ), '2024-01-15T07:00:00-05:00', '2024-01-15T12:00:00+00:00' ),
			'date object, other timezone' => array( 'America/New_York', new DateTimeImmutable( '2024-01-15 13:00:00', new DateTimeZone( 'Europe/Warsaw' ) ), '2024-01-15T07:00:00-05:00', '2024-01-15T12:00:00+00:00' ),
			'start of the Unix epoch'     => array( 'America/New_York', '1970-01-01 00:00:00', '1969-12-31T19:00:00-05:00', '1970-01-01T00:00:00+00:00' ),
			'zero date'                   => array( 'America/New_York', '0000-00-00 00:00:00', null, null ),
			'year 10000 in site time'     => array( 'Pacific/Kiritimati', '9999-12-31 23:00:00', null, '9999-12-31T23:00:00+00:00' ),
			'not a date'                  => array( 'America/New_York', 'not a date', null, null ),
			'empty string'                => array( 'America/New_York', '', null, null ),
			'no date'                     => array( 'America/New_York', false, null, null ),
		);
	}

	/**
	 * The `show_in_abilities` and `allowed_abilities` values expose a post type or taxonomy only
	 * as the shared rule says.
	 *
	 * @ticket 66844
	 *
	 * @dataProvider data_is_exposed_to_abilities
	 *
	 * @param mixed       $show_in_abilities The `show_in_abilities` value.
	 * @param mixed       $allowed_abilities The `allowed_abilities` value.
	 * @param string|null $ability_name      The ability name, or null to check the gate only.
	 * @param bool        $expected          Whether the values should expose the object.
	 */
	public function test_is_exposed_to_abilities( $show_in_abilities, $allowed_abilities, ?string $ability_name, bool $expected ): void {
		$this->assertSame( $expected, WP_Abilities_Utils::is_exposed_to_abilities( $show_in_abilities, $allowed_abilities, $ability_name ) );
	}

	/**
	 * Data provider for the shared rule.
	 *
	 * @return array<string, array{mixed, mixed, string|null, bool}>
	 */
	public static function data_is_exposed_to_abilities(): array {
		return array(
			'gate only, shown'             => array( true, null, null, true ),
			'gate only, hidden'            => array( false, null, null, false ),
			'gate only, truthy non-bool'   => array( 1, null, null, false ),
			'gate only, array'             => array( array( 'readonly' => true ), null, null, false ),
			'gate only, empty list'        => array( true, array(), null, true ),
			'no list'                      => array( true, null, 'acme/query', true ),
			'listed'                       => array( true, array( 'acme/query' ), 'acme/query', true ),
			'not listed'                   => array( true, array( 'acme/query' ), 'acme/update', false ),
			'empty list'                   => array( true, array(), 'acme/query', false ),
			'listed, hidden'               => array( false, array( 'acme/query' ), 'acme/query', false ),
			'prefix'                       => array( true, array( 'acme/query' ), 'acme', false ),
			'longer name'                  => array( true, array( 'acme/query' ), 'acme/query-extra', false ),
			'wildcard as the name'         => array( true, array( 'acme/query' ), '*', false ),
			'other case'                   => array( true, array( 'acme/query' ), 'Acme/Query', false ),
			'wildcard in the list'         => array( true, array( '*' ), 'acme/query', false ),
			'list that is a string'        => array( true, 'acme/query', 'acme/query', false ),
			'list with a non-string entry' => array( true, array( 1 ), '1', false ),
		);
	}
}
