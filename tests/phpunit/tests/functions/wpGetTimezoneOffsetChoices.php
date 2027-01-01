<?php

/**
 * Tests for the _wp_get_timezone_offset_choices() function.
 *
 * @group functions
 * @group date
 *
 * @covers ::_wp_get_timezone_offset_choices
 */
class Tests_Functions_WpGetTimezoneOffsetChoices extends WP_UnitTestCase {

	/**
	 * The manual UTC offsets run from UTC-12 to UTC+14.
	 *
	 * @ticket 66902
	 *
	 * @since 7.3.0
	 */
	public function test_returns_the_manual_utc_offsets(): void {
		$choices = _wp_get_timezone_offset_choices();

		$this->assertCount( 55, $choices, 'There should be 55 manual UTC offsets.' );
		$this->assertSame( 'UTC-12', reset( $choices ), 'The first offset should be UTC-12.' );
		$this->assertSame( 'UTC+14', end( $choices ), 'The last offset should be UTC+14.' );
		$this->assertContains( 'UTC+0', $choices, 'No offset should be UTC+0.' );
		$this->assertContains( 'UTC+5.75', $choices, 'An offset of 45 minutes should use a decimal.' );
	}

	/**
	 * Each manual UTC offset is offered by the timezone list.
	 *
	 * @ticket 66902
	 *
	 * @since 7.3.0
	 */
	public function test_each_offset_is_offered_by_the_timezone_list(): void {
		$list = wp_timezone_choice( '' );

		foreach ( _wp_get_timezone_offset_choices() as $choice ) {
			$this->assertStringContainsString( 'value="' . $choice . '"', $list, "The timezone list should offer {$choice}." );
		}
	}

	/**
	 * Each manual UTC offset is parsed into the offset that builds it again.
	 *
	 * @ticket 66902
	 *
	 * @since 7.3.0
	 */
	public function test_each_offset_is_parsed_into_the_offset_that_builds_it(): void {
		foreach ( _wp_get_timezone_offset_choices() as $choice ) {
			$this->assertSame( $choice, _wp_get_timezone_offset_choice( _wp_parse_timezone_offset_choice( $choice ) ), "{$choice} should be built again from its offset." );
		}
	}
}
