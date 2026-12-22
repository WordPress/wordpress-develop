<?php

/**
 * @group admin
 * @group comment
 *
 * @covers ::wp_get_comments_list_table_type
 */
class Admin_Includes_Comment_WpGetCommentsListTableType_Test extends WP_UnitTestCase {

	/**
	 * @ticket 67133
	 *
	 * @dataProvider data_requested_types
	 *
	 * @param mixed  $requested Requested comment type.
	 * @param string $expected  Comment type to list.
	 */
	public function test_normalizes_the_requested_type( $requested, string $expected ): void {
		$this->assertSame( $expected, wp_get_comments_list_table_type( $requested ) );
	}

	/**
	 * @return array<string, array{mixed, string}>
	 */
	public function data_requested_types(): array {
		return array(
			'custom type'              => array( 'private', 'private' ),
			'type with a capital'      => array( 'Review', 'Review' ),
			'type with a dot'          => array( 'acme.review', 'acme.review' ),
			'type with a colon'        => array( 'acme:review', 'acme:review' ),
			'type with a space inside' => array( 'acme review', 'acme review' ),
			'surrounding spaces'       => array( ' private ', 'private' ),
			'query alias'              => array( 'pings', 'pings' ),
			'no type'                  => array( '', '' ),
			'non-string'               => array( array( 'private' ), '' ),
			'note'                     => array( 'note', '' ),
			'reaction'                 => array( 'reaction', '' ),
			// The database matches a type in any case and accent, and ignores trailing spaces.
			'note in another case'     => array( 'Note', '' ),
			'note with a space'        => array( 'note ', '' ),
			'note with an accent'      => array( 'nóte', '' ),
			// The database ignores control characters when comparing.
			'note with a control byte' => array( "no\x01te", '' ),
			'reaction in another case' => array( 'REACTION', '' ),
		);
	}
}
