<?php

if ( ! class_exists( '_WP_Editors', false ) ) {
	require_once ABSPATH . WPINC . '/class-wp-editor.php';
}

/**
 * @group editor
 *
 * @coversDefaultClass _WP_Editors
 */
class Tests_Editor_wpEditors extends WP_UnitTestCase {

	/**
	 * @covers ::wp_link_query
	 */
	public function test_wp_link_query_returns_false_when_nothing_found() {
		$actual = _WP_Editors::wp_link_query( array( 's' => 'foobarbaz' ) );

		$this->assertFalse( $actual );
	}

	/**
	 * @covers ::wp_link_query
	 */
	public function test_wp_link_query_returns_search_results() {
		$post   = self::factory()->post->create_and_get( array( 'post_status' => 'publish' ) );
		$actual = _WP_Editors::wp_link_query( array( 's' => $post->post_title ) );

		$this->assertSameSets(
			array(
				array(
					'ID'        => $post->ID,
					'title'     => $post->post_title,
					'permalink' => get_permalink( $post->ID ),
					'info'      => mysql2date( __( 'Y/m/d' ), $post->post_date ),
				),
			),
			$actual
		);
	}

	/**
	 * @ticket 41825
	 *
	 * @covers ::wp_link_query
	 */
	public function test_wp_link_query_returns_filtered_result_when_nothing_found() {
		add_filter( 'wp_link_query', array( $this, 'wp_link_query_callback' ) );
		$actual = _WP_Editors::wp_link_query( array( 's' => 'foobarbaz' ) );
		remove_filter( 'wp_link_query', array( $this, 'wp_link_query_callback' ) );

		$this->assertSameSets(
			array(
				array(
					'ID'        => 123,
					'title'     => 'foo',
					'permalink' => 'bar',
					'info'      => 'baz',
				),
			),
			$actual
		);
	}

	/**
	 * @covers ::wp_link_query
	 */
	public function test_wp_link_query_returns_filtered_search_results() {
		$post = self::factory()->post->create_and_get( array( 'post_status' => 'publish' ) );

		add_filter( 'wp_link_query', array( $this, 'wp_link_query_callback' ) );
		$actual = _WP_Editors::wp_link_query( array( 's' => $post->post_title ) );
		remove_filter( 'wp_link_query', array( $this, 'wp_link_query_callback' ) );

		$this->assertSameSets(
			array(
				array(
					'ID'        => $post->ID,
					'title'     => $post->post_title,
					'permalink' => get_permalink( $post->ID ),
					'info'      => mysql2date( __( 'Y/m/d' ), $post->post_date ),
				),
				array(
					'ID'        => 123,
					'title'     => 'foo',
					'permalink' => 'bar',
					'info'      => 'baz',
				),
			),
			$actual
		);
	}

	public function wp_link_query_callback( $results ) {
		return array_merge(
			$results,
			array(
				array(
					'ID'        => 123,
					'title'     => 'foo',
					'permalink' => 'bar',
					'info'      => 'baz',
				),
			)
		);
	}

	/**
	 * Tests that the editor height is kept between 50 and 5000 pixels.
	 *
	 * @ticket 64898
	 *
	 * @covers ::parse_settings
	 *
	 * @dataProvider data_parse_settings_editor_height
	 *
	 * @param int $editor_height The requested editor height.
	 * @param int $expected      The expected editor height.
	 */
	public function test_parse_settings_should_limit_the_editor_height( $editor_height, $expected ) {
		$settings = _WP_Editors::parse_settings( 'wptests_editor', array( 'editor_height' => $editor_height ) );

		$this->assertSame( $expected, $settings['editor_height'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ editor_height: int, expected: int }>
	 */
	public static function data_parse_settings_editor_height() {
		return array(
			'below the minimum' => array(
				'editor_height' => 10,
				'expected'      => 50,
			),
			'the minimum'       => array(
				'editor_height' => 50,
				'expected'      => 50,
			),
			'within the range'  => array(
				'editor_height' => 300,
				'expected'      => 300,
			),
			'the maximum'       => array(
				'editor_height' => 5000,
				'expected'      => 5000,
			),
			'above the maximum' => array(
				'editor_height' => 9000,
				'expected'      => 5000,
			),
		);
	}

	/**
	 * Tests that the editor height saved by the user for the content editor is kept between 50 and 5000 pixels.
	 *
	 * @ticket 64898
	 *
	 * @covers ::parse_settings
	 *
	 * @dataProvider data_parse_settings_saved_editor_height
	 *
	 * @param string $saved_height The editor height saved in the user settings.
	 * @param int    $expected     The expected editor height.
	 */
	public function test_parse_settings_should_limit_the_saved_editor_height( $saved_height, $expected ) {
		global $_updated_user_settings;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		// get_all_user_settings() reads this global before the cookie and the user option.
		$_updated_user_settings = array( 'ed_size' => $saved_height );

		$settings = _WP_Editors::parse_settings(
			'content',
			array(
				'editor_height' => 300,
				'tinymce'       => array( 'wp_autoresize_on' => false ),
			)
		);

		$_updated_user_settings = null;

		$this->assertSame( $expected, $settings['editor_height'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ saved_height: string, expected: int }>
	 */
	public static function data_parse_settings_saved_editor_height() {
		return array(
			'below the minimum' => array(
				'saved_height' => '10',
				'expected'     => 50,
			),
			'within the range'  => array(
				'saved_height' => '600',
				'expected'     => 600,
			),
			'above the maximum' => array(
				'saved_height' => '9000',
				'expected'     => 5000,
			),
		);
	}
}
