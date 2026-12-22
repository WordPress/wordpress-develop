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
	 * Only the comments the list table shows for the same status and type are emptied.
	 *
	 * @ticket 67133
	 *
	 * @dataProvider data_listed_types
	 *
	 * @param string $status       Comment status being emptied.
	 * @param string $comment_type Requested comment type.
	 * @param string $expected     Type of the only comment that should be emptied.
	 */
	public function test_empties_only_the_listed_comments( string $status, string $comment_type, string $expected ): void {
		$comment_ids = array(
			'comment'         => $this->make_comment( $status ),
			'note'            => $this->make_comment( $status, 'note' ),
			'my_private_type' => $this->make_comment( $status, 'my_private_type' ),
		);

		$this->assertSame( array( $comment_ids[ $expected ] ), wp_get_comment_ids_to_empty( $status, '2021-01-01 00:00:00', $comment_type ) );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public function data_listed_types(): array {
		return array(
			'trash, no type'          => array( 'trash', '', 'comment' ),
			'spam, no type'           => array( 'spam', '', 'comment' ),
			'all types'               => array( 'trash', 'all', 'comment' ),
			'excluded type requested' => array( 'trash', 'my_private_type', 'my_private_type' ),
			'note request is dropped' => array( 'trash', 'note', 'comment' ),
		);
	}

	/**
	 * With a post filter, comments on other posts are kept.
	 *
	 * @ticket 67133
	 */
	public function test_empties_only_comments_on_the_listed_post(): void {
		$listed = $this->make_comment( 'trash' );
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::factory()->post->create(),
				'comment_approved' => 'trash',
				'comment_date_gmt' => '2020-01-01 00:00:00',
			)
		);

		$this->assertSame( array( $listed ), wp_get_comment_ids_to_empty( 'trash', '2021-01-01 00:00:00', '', $this->post_id ) );
	}

	/**
	 * With a search term, comments that do not match it are kept.
	 *
	 * @ticket 67133
	 */
	public function test_empties_only_comments_matching_the_search(): void {
		$matching = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_approved' => 'spam',
				'comment_content'  => 'Buy cheap widgets now',
				'comment_date_gmt' => '2020-01-01 00:00:00',
			)
		);
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_approved' => 'spam',
				'comment_content'  => 'Unrelated spam',
				'comment_date_gmt' => '2020-01-01 00:00:00',
			)
		);

		$this->assertSame( array( $matching ), wp_get_comment_ids_to_empty( 'spam', '2021-01-01 00:00:00', '', 0, 'widgets' ) );
	}

	/**
	 * With an author filter, comments by other users are kept.
	 *
	 * @ticket 67133
	 */
	public function test_empties_only_comments_by_the_listed_user(): void {
		$user_id = self::factory()->user->create();
		$listed  = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_approved' => 'trash',
				'comment_date_gmt' => '2020-01-01 00:00:00',
				'user_id'          => $user_id,
			)
		);
		$this->make_comment( 'trash' );

		$this->assertSame( array( $listed ), wp_get_comment_ids_to_empty( 'trash', '2021-01-01 00:00:00', '', 0, '', (string) $user_id ) );
	}

	/**
	 * With several listed authors, comments by other users are kept.
	 *
	 * @ticket 67133
	 */
	public function test_empties_only_comments_by_the_listed_users(): void {
		$user_ids = self::factory()->user->create_many( 3 );
		$comments = array();

		foreach ( $user_ids as $user_id ) {
			$comments[] = self::factory()->comment->create(
				array(
					'comment_post_ID'  => $this->post_id,
					'comment_approved' => 'trash',
					'comment_date_gmt' => '2020-01-01 00:00:00',
					'user_id'          => $user_id,
				)
			);
		}

		$listed_users = array( (string) $user_ids[0], (string) $user_ids[1] );

		$this->assertSame( array( $comments[0], $comments[1] ), wp_get_comment_ids_to_empty( 'trash', '2021-01-01 00:00:00', '', 0, '', $listed_users ) );
	}

	/**
	 * Without an author filter, logged-out comments are emptied too.
	 *
	 * @ticket 67133
	 */
	public function test_empties_logged_out_comments_without_user_filter(): void {
		$comment_id = $this->make_comment( 'trash' );

		$this->assertSame( array( $comment_id ), wp_get_comment_ids_to_empty( 'trash', '2021-01-01 00:00:00', '', 0, '', '' ) );
	}

	/**
	 * With a post type filter, comments on other post types are kept.
	 *
	 * @ticket 67133
	 */
	public function test_empties_only_comments_on_the_listed_post_type(): void {
		$listed = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::factory()->post->create( array( 'post_type' => 'page' ) ),
				'comment_approved' => 'trash',
				'comment_date_gmt' => '2020-01-01 00:00:00',
			)
		);
		$this->make_comment( 'trash' );

		$this->assertSame( array( $listed ), wp_get_comment_ids_to_empty( 'trash', '2021-01-01 00:00:00', '', 0, '', '', 'page' ) );
	}

	/**
	 * @ticket 67133
	 */
	public function test_skips_comments_newer_than_page(): void {
		$older = $this->make_comment( 'trash' );
		$this->make_comment( 'trash', 'comment', '2022-01-01 00:00:00' );

		$this->assertSame( array( $older ), wp_get_comment_ids_to_empty( 'trash', '2021-01-01 00:00:00' ) );
	}

	/**
	 * The cutoff is GMT, so a time in the site's DST gap must not shift.
	 *
	 * @ticket 67133
	 */
	public function test_cutoff_is_not_shifted_by_site_timezone(): void {
		update_option( 'timezone_string', 'America/New_York' );

		$older = $this->make_comment( 'trash', 'comment', '2027-03-14 02:29:59' );
		$this->make_comment( 'trash', 'comment', '2027-03-14 02:30:01' );

		$this->assertSame( array( $older ), wp_get_comment_ids_to_empty( 'trash', '2027-03-14 02:30:00' ) );
	}

	/**
	 * @ticket 67133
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
			'invalid date'  => array( '2099-02-30 00:00:00' ),
			'invalid time'  => array( '2099-01-01 24:00:00' ),
			'out of range'  => array( '9999-99-99 99:99:99' ),
		);
	}

	/**
	 * @ticket 67133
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
