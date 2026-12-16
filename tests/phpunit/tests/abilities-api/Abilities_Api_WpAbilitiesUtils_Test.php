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
