<?php

/**
 * Tests that wp_insert_post() resolves slug conflicts caused by concurrent requests.
 *
 * A concurrent request is simulated by writing directly to the database after
 * wp_unique_post_slug() has run, but before the post is saved.
 *
 * @group post
 *
 * @covers ::wp_insert_post
 * @covers ::_wp_resolve_post_slug_conflict
 * @covers ::_wp_get_post_slug_conflict
 */
class Tests_Post_wpInsertPostSlugConflict extends WP_UnitTestCase {

	/**
	 * Saves a competing post once, when the given action fires.
	 *
	 * @param string $hook_name Action that fires immediately before the post is saved.
	 * @param array  $data      Data of the competing post.
	 */
	private function add_competing_post_on( $hook_name, $data ) {
		$callback = static function () use ( &$callback, $hook_name, $data ) {
			global $wpdb;

			remove_action( $hook_name, $callback );
			$wpdb->insert(
				$wpdb->posts,
				array_merge(
					array(
						'post_title'  => 'Race',
						'post_name'   => 'race',
						'post_status' => 'publish',
						'post_type'   => 'post',
					),
					$data
				)
			);
		};

		add_action( $hook_name, $callback );
	}

	/**
	 * @ticket 47552
	 *
	 * @dataProvider data_conflicting_post_types
	 *
	 * @param string $post_type           Post type of the inserted post.
	 * @param string $competing_post_type Post type of the competing post.
	 */
	public function test_insert_should_change_slug_taken_by_concurrent_request( $post_type, $competing_post_type ) {
		$this->add_competing_post_on( 'pre_post_insert', array( 'post_type' => $competing_post_type ) );

		$post_id = wp_insert_post(
			array(
				'post_title'  => 'Race',
				'post_status' => 'publish',
				'post_type'   => $post_type,
			)
		);

		$this->assertSame( 'race-2', get_post( $post_id )->post_name );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, string[]>
	 */
	public function data_conflicting_post_types() {
		return array(
			'two posts'              => array( 'post', 'post' ),
			'two pages'              => array( 'page', 'page' ),
			'attachment and a post'  => array( 'attachment', 'post' ),
			'page and an attachment' => array( 'page', 'attachment' ),
		);
	}

	/**
	 * @ticket 47552
	 */
	public function test_publishing_draft_should_change_slug_taken_by_concurrent_request() {
		$post_id = self::factory()->post->create(
			array(
				'post_title'  => 'Race',
				'post_status' => 'draft',
			)
		);

		$this->add_competing_post_on( 'pre_post_update', array() );
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			)
		);

		$this->assertSame( 'race-2', get_post( $post_id )->post_name );
	}

	/**
	 * @ticket 47552
	 */
	public function test_final_slug_should_be_passed_to_save_hooks() {
		$slug = '';
		add_action(
			'save_post',
			static function ( $post_id, $post ) use ( &$slug ) {
				$slug = $post->post_name;
			},
			10,
			2
		);

		$this->add_competing_post_on( 'pre_post_insert', array() );
		self::factory()->post->create( array( 'post_title' => 'Race' ) );

		$this->assertSame( 'race-2', $slug );
	}

	/**
	 * @ticket 47552
	 */
	public function test_pages_with_different_parents_should_keep_same_slug() {
		$parent_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->add_competing_post_on(
			'pre_post_insert',
			array(
				'post_type'   => 'page',
				'post_parent' => $parent_id,
			)
		);
		$post_id = self::factory()->post->create(
			array(
				'post_title' => 'Race',
				'post_type'  => 'page',
			)
		);

		$this->assertSame( 'race', get_post( $post_id )->post_name );
	}

	/**
	 * @ticket 47552
	 */
	public function test_slug_shared_by_filter_should_not_change() {
		add_filter(
			'wp_unique_post_slug',
			static function ( $slug, $post_id, $post_status, $post_type, $post_parent, $original_slug ) {
				return $original_slug;
			},
			10,
			6
		);

		$this->add_competing_post_on( 'pre_post_insert', array() );
		$post_id = self::factory()->post->create( array( 'post_title' => 'Race' ) );

		$this->assertSame( 'race', get_post( $post_id )->post_name );
	}

	/**
	 * @ticket 47552
	 */
	public function test_slug_replaced_by_insert_data_filter_should_not_change() {
		self::factory()->post->create( array( 'post_name' => 'forced' ) );

		add_filter(
			'wp_insert_post_data',
			static function ( $data ) {
				$data['post_name'] = 'forced';
				return $data;
			}
		);
		$post_id = self::factory()->post->create( array( 'post_title' => 'Race' ) );

		$this->assertSame( 'forced', get_post( $post_id )->post_name );
	}
}
