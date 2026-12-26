<?php

/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
require_once ABSPATH . 'wp-admin/includes/dashboard-on-this-day.php';

/**
 * Tests the On This Day dashboard widget's Ajax handlers.
 *
 * @group ajax
 * @group dashboard
 *
 * @covers ::wp_ajax_dashboard_on_this_day_hide
 * @covers ::wp_ajax_dashboard_on_this_day_restore
 * @covers ::wp_ajax_dashboard_widgets
 */
class Tests_Ajax_wpAjaxDashboardOnThisDay extends WP_Ajax_UnitTestCase {

	/**
	 * A post published on this day last year.
	 *
	 * @var int
	 */
	protected static $post_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		$post_date = current_datetime()->modify( '-1 year' )->format( 'Y-m-d' ) . ' 12:00:00';

		self::$post_id = $factory->post->create(
			array(
				'post_date'     => $post_date,
				'post_date_gmt' => get_gmt_from_date( $post_date ),
			)
		);
	}

	/**
	 * Sends a request and returns the decoded response.
	 *
	 * @param string $action  Ajax action.
	 * @param mixed  $post_id Post ID to send.
	 * @param string $nonce   Optional. Nonce to send. Default a valid nonce.
	 * @return array Decoded response.
	 */
	private function make_request( $action, $post_id, $nonce = null ) {
		$_POST['post_id']     = $post_id;
		$_POST['_ajax_nonce'] = null === $nonce ? wp_create_nonce( 'dashboard-on-this-day' ) : $nonce;

		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$response             = json_decode( $this->_last_response, true );
		$this->_last_response = '';

		return $response;
	}

	public function test_hide_and_restore() {
		$this->_setRole( 'author' );

		$response = $this->make_request( 'dashboard-on-this-day-hide', self::$post_id );

		$this->assertTrue( $response['success'] );
		$this->assertSame( array( self::$post_id ), wp_dashboard_on_this_day_get_hidden_posts() );

		$response = $this->make_request( 'dashboard-on-this-day-restore', self::$post_id );

		$this->assertTrue( $response['success'] );
		$this->assertSame( array(), wp_dashboard_on_this_day_get_hidden_posts() );
	}

	public function test_hide_rejects_invalid_ids() {
		$this->_setRole( 'author' );

		foreach ( array( 0, -self::$post_id, 'abc', PHP_INT_MAX ) as $post_id ) {
			$response = $this->make_request( 'dashboard-on-this-day-hide', $post_id );

			$this->assertFalse( $response['success'], sprintf( 'Post ID %s should be rejected.', $post_id ) );
		}

		$this->assertSame( array(), wp_dashboard_on_this_day_get_hidden_posts() );
	}

	public function test_subscribers_can_hide_posts() {
		$this->_setRole( 'subscriber' );

		$response = $this->make_request( 'dashboard-on-this-day-hide', self::$post_id );

		$this->assertTrue( $response['success'] );
		$this->assertSame( array( self::$post_id ), wp_dashboard_on_this_day_get_hidden_posts() );
	}

	public function test_hide_is_refused_when_the_widget_is_disabled() {
		$this->_setRole( 'author' );
		add_filter( 'wp_dashboard_on_this_day_enabled', '__return_false' );

		$response = $this->make_request( 'dashboard-on-this-day-hide', self::$post_id );

		$this->assertFalse( $response['success'] );
		$this->assertSame( array(), wp_dashboard_on_this_day_get_hidden_posts() );
	}

	public function test_hide_requires_a_valid_nonce() {
		$this->_setRole( 'author' );

		$this->expectException( 'WPAjaxDieStopException' );
		$this->expectExceptionMessage( '-1' );

		$_POST['post_id']     = self::$post_id;
		$_POST['_ajax_nonce'] = 'invalid';

		$this->_handleAjax( 'dashboard-on-this-day-hide' );
	}

	/**
	 * The widget's content is loaded over Ajax after it was turned off or collapsed.
	 */
	public function test_dashboard_widgets_loads_on_this_day() {
		$this->_setRole( 'author' );

		$_GET['pagenow'] = 'dashboard';
		$_GET['widget']  = 'dashboard_on_this_day';

		try {
			$this->_handleAjax( 'dashboard-widgets' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$this->assertStringContainsString( 'class="on-this-day"', $this->_last_response );
		$this->assertStringNotContainsString( 'widget-loading', $this->_last_response );
	}

	public function test_dashboard_widgets_loads_on_this_day_for_subscribers() {
		$this->_setRole( 'subscriber' );

		$_GET['pagenow'] = 'dashboard';
		$_GET['widget']  = 'dashboard_on_this_day';

		try {
			$this->_handleAjax( 'dashboard-widgets' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$this->assertStringContainsString( 'class="on-this-day"', $this->_last_response );
	}
}
