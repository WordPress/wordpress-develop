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
	 * Only a registered taxonomy with `show_in_abilities` is exposed.
	 *
	 * @ticket 67057
	 */
	public function test_get_exposed_taxonomy(): void {
		$this->assertSame( get_taxonomy( 'category' ), WP_Abilities_Utils::get_exposed_taxonomy( 'category' ), 'A taxonomy with `show_in_abilities` should be exposed.' );
		$this->assertNull( WP_Abilities_Utils::get_exposed_taxonomy( 'post_format' ), 'A taxonomy without `show_in_abilities` should not be exposed.' );
		$this->assertNull( WP_Abilities_Utils::get_exposed_taxonomy( 'missing' ), 'An unregistered taxonomy should not be exposed.' );
		$this->assertNull( WP_Abilities_Utils::get_exposed_taxonomy( array( 'category' ) ), 'A name that is not a string should not be exposed.' );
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
}
