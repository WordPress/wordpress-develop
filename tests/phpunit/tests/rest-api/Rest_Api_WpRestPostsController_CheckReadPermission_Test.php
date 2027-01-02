<?php
/**
 * Unit tests covering the read permission check for posts whose parents form a loop.
 *
 * These tests run in a separate process, so they live in a class without shared fixtures.
 * PHPUnit runs the class setup again in the separate process, and that setup deletes
 * all data, including the shared fixtures of the class.
 *
 * @package WordPress
 * @subpackage REST API
 *
 * @covers WP_REST_Posts_Controller::check_read_permission
 *
 * @group restapi
 */
class Rest_Api_WpRestPostsController_CheckReadPermission_Test extends WP_UnitTestCase {

	/**
	 * Tests that two attachments that are each other's parent can be read.
	 *
	 * The parent chain loops, so the request recurses until PHP runs out of memory.
	 * The test runs in a separate process so that this fatal error doesn't stop the other tests.
	 *
	 * @ticket 67161
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_get_item_attachment_with_parent_loop() {
		$first_id  = self::factory()->attachment->create_object(
			'first.jpg',
			0,
			array( 'post_mime_type' => 'image/jpeg' )
		);
		$second_id = self::factory()->attachment->create_object(
			'second.jpg',
			0,
			array( 'post_mime_type' => 'image/jpeg' )
		);

		// wp_insert_post() doesn't check attachments for parent loops, and imports and direct writes can create them.
		$this->set_parent_loop( $first_id, $second_id );

		$request  = new WP_REST_Request( 'GET', sprintf( '/wp/v2/media/%d', $first_id ) );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $first_id, $data['id'] );
	}

	/**
	 * Tests that two pages with the `inherit` status that are each other's parent can be read.
	 *
	 * Unlike attachments, get_post_status() doesn't follow the parent of a page, so this case
	 * only exercises the parent check in WP_REST_Posts_Controller::check_read_permission().
	 * The parent chain loops, so the request recurses until PHP runs out of memory.
	 * The test runs in a separate process so that this fatal error doesn't stop the other tests.
	 *
	 * @ticket 67161
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_get_item_page_with_parent_loop() {
		$first_id  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$second_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		// wp_insert_post() refuses to create a parent loop, but imports and direct writes can.
		$this->set_parent_loop( $first_id, $second_id, 'inherit' );

		$request  = new WP_REST_Request( 'GET', sprintf( '/wp/v2/pages/%d', $first_id ) );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $first_id, $data['id'] );
	}

	/**
	 * Makes two posts each other's parent, without the checks in wp_insert_post().
	 *
	 * @param int         $first_id  ID of the first post.
	 * @param int         $second_id ID of the second post.
	 * @param string|null $status    Optional. Post status to set on both posts. Default null.
	 */
	private function set_parent_loop( $first_id, $second_id, $status = null ) {
		global $wpdb;

		$parents = array(
			$first_id  => $second_id,
			$second_id => $first_id,
		);

		foreach ( $parents as $post_id => $parent_id ) {
			$data = array( 'post_parent' => $parent_id );
			if ( null !== $status ) {
				$data['post_status'] = $status;
			}

			$wpdb->update( $wpdb->posts, $data, array( 'ID' => $post_id ) );
			clean_post_cache( $post_id );
		}

		// Fail quickly if the request recurses.
		ini_set( 'memory_limit', '256M' );
	}
}
