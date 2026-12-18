<?php

/**
 * @group admin
 * @group comment
 *
 * @covers ::wp_get_comment_ids_to_empty
 */
class Admin_Includes_Comment_WpGetCommentIdsToEmpty_Test extends WP_UnitTestCase {

	private int $post_id;

	public function set_up(): void {
		parent::set_up();

		$this->post_id = self::factory()->post->create();

		add_filter( 'default_excluded_comment_types', array( $this, 'exclude_private_type' ) );
	}

	/**
	 * @param string[] $types Excluded comment types.
	 * @return string[]
	 */
	public function exclude_private_type( array $types ): array {
		$types[] = 'my_private_type';
		return $types;
	}

	/**
	 * Creates a comment with the given status and type.
	 *
	 * @param string $status       Value for `comment_approved`.
	 * @param string $comment_type Comment type.
	 * @param string $date_gmt     Optional. GMT date. Default '2020-01-01 00:00:00'.
	 * @return int Comment ID.
	 */
	private function make_comment( string $status, string $comment_type = 'comment', string $date_gmt = '2020-01-01 00:00:00' ): int {
		return self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_type'     => $comment_type,
				'comment_approved' => $status,
				'comment_date_gmt' => $date_gmt,
			)
		);
	}

	/**
	 * @ticket 65537
	 *
	 * @dataProvider data_status
	 *
	 * @param string $status Comment status being emptied.
	 */
	public function test_skips_excluded_types( string $status ): void {
		$regular = $this->make_comment( $status );
		$this->make_comment( $status, 'note' );
		$this->make_comment( $status, 'my_private_type' );

		$this->assertSame( array( $regular ), wp_get_comment_ids_to_empty( $status, '2021-01-01 00:00:00' ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function data_status(): array {
		return array(
			'trash' => array( 'trash' ),
			'spam'  => array( 'spam' ),
		);
	}

	/**
	 * @ticket 65537
	 */
	public function test_skips_excluded_types_for_all_types_request(): void {
		$regular = $this->make_comment( 'trash' );
		$this->make_comment( 'trash', 'my_private_type' );

		$this->assertSame( array( $regular ), wp_get_comment_ids_to_empty( 'trash', '2021-01-01 00:00:00', 'all' ) );
	}

	/**
	 * @ticket 65537
	 */
	public function test_empties_only_requested_excluded_type(): void {
		$this->make_comment( 'trash' );
		$private = $this->make_comment( 'trash', 'my_private_type' );

		$this->assertSame( array( $private ), wp_get_comment_ids_to_empty( 'trash', '2021-01-01 00:00:00', 'my_private_type' ) );
	}

	/**
	 * @ticket 65537
	 */
	public function test_empties_only_requested_capitalized_type(): void {
		$this->make_comment( 'trash' );
		$review = $this->make_comment( 'trash', 'Review' );

		$this->assertSame( array( $review ), wp_get_comment_ids_to_empty( 'trash', '2021-01-01 00:00:00', 'Review' ) );
	}

	/**
	 * @ticket 65537
	 *
	 * @dataProvider data_note_requests
	 *
	 * @param string $comment_type Requested comment type.
	 */
	public function test_note_request_is_treated_as_default_view( string $comment_type ): void {
		$regular = $this->make_comment( 'trash' );
		$this->make_comment( 'trash', 'note' );

		$this->assertSame( array( $regular ), wp_get_comment_ids_to_empty( 'trash', '2021-01-01 00:00:00', $comment_type ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function data_note_requests(): array {
		return array(
			'note'     => array( 'note' ),
			'Note'     => array( ' Note ' ),
			'nóte'     => array( 'nóte' ),
			'reaction' => array( 'reaction' ),
			'REACTION' => array( 'REACTION' ),
		);
	}

	/**
	 * @ticket 65537
	 */
	public function test_skips_comments_newer_than_page(): void {
		$older = $this->make_comment( 'trash' );
		$this->make_comment( 'trash', 'comment', '2022-01-01 00:00:00' );

		$this->assertSame( array( $older ), wp_get_comment_ids_to_empty( 'trash', '2021-01-01 00:00:00' ) );
	}

	/**
	 * The cutoff is GMT, so a time in the site's DST gap must not shift.
	 *
	 * @ticket 65537
	 */
	public function test_cutoff_is_not_shifted_by_site_timezone(): void {
		update_option( 'timezone_string', 'America/New_York' );

		$older = $this->make_comment( 'trash', 'comment', '2027-03-14 02:29:59' );
		$this->make_comment( 'trash', 'comment', '2027-03-14 02:30:01' );

		$this->assertSame( array( $older ), wp_get_comment_ids_to_empty( 'trash', '2027-03-14 02:30:00' ) );
	}

	/**
	 * @ticket 65537
	 *
	 * @dataProvider data_invalid_delete_time
	 *
	 * @param string $delete_time Cutoff that is not a MySQL GMT datetime.
	 */
	public function test_rejects_malformed_cutoff( string $delete_time ): void {
		$this->make_comment( 'trash' );

		$this->assertSame( array(), wp_get_comment_ids_to_empty( 'trash', $delete_time ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function data_invalid_delete_time(): array {
		return array(
			'relative'      => array( 'tomorrow' ),
			'date only'     => array( '2099-01-01' ),
			'no seconds'    => array( '2099-01-01 00:00' ),
			'trailing text' => array( '2099-01-01 00:00:00 +5 years' ),
			'newline'       => array( "2099-01-01 00:00:00\n" ),
		);
	}

	/**
	 * @ticket 65537
	 *
	 * @dataProvider data_invalid_status
	 *
	 * @param string $status Comment status being emptied.
	 */
	public function test_only_empties_trash_or_spam( string $status ): void {
		$this->make_comment( '1' );
		$this->make_comment( '0' );

		$this->assertSame( array(), wp_get_comment_ids_to_empty( $status, '2021-01-01 00:00:00' ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function data_invalid_status(): array {
		return array(
			'all'      => array( 'all' ),
			'approved' => array( '1' ),
			'pending'  => array( '0' ),
			'empty'    => array( '' ),
		);
	}
}
