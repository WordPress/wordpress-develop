<?php

/**
 * Tests for how wp-login.php chooses the screen to show.
 *
 * Each test runs in a separate process, because wp-login.php declares functions
 * and can only be loaded once per process.
 *
 * @group general
 * @group auth
 *
 * @coversNothing
 */
class General_WpLoginAction_Test extends WP_UnitTestCase {

	/**
	 * Tests that the login form is shown when the request has nothing else to show.
	 *
	 * @ticket 53348
	 *
	 * @dataProvider data_should_show_login_form
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param array $query_args Query string arguments.
	 */
	public function test_should_show_login_form( $query_args ) {
		$result = $this->load_login_page( $query_args );

		$this->assertNull( $result['redirect'], 'The user should not be redirected.' );
		$this->assertStringContainsString( 'id="loginform"', $result['output'], 'The login form should be shown.' );
		$this->assertSame( 1, did_action( 'login_form_login' ), 'The hook for the login action should fire.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_should_show_login_form() {
		return array(
			'checkemail action without a value' => array( array( 'action' => 'checkemail' ) ),
			'unknown checkemail value'          => array( array( 'checkemail' => 'foo' ) ),
			'empty checkemail value'            => array( array( 'checkemail' => '' ) ),
			'array as the checkemail value'     => array( array( 'checkemail' => array( 'confirm' ) ) ),
			'postpass action without a referer' => array( array( 'action' => 'postpass' ) ),
		);
	}

	/**
	 * Tests that a known 'checkemail' value shows its message and not the login form.
	 *
	 * @ticket 53348
	 *
	 * @dataProvider data_should_show_checkemail_message
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $checkemail The 'checkemail' value.
	 * @param string $message    The expected message.
	 */
	public function test_should_show_checkemail_message( $checkemail, $message ) {
		$result = $this->load_login_page( array( 'checkemail' => $checkemail ) );

		$this->assertNull( $result['redirect'], 'The user should not be redirected.' );
		$this->assertStringContainsString( $message, $result['output'], 'The message should be shown.' );
		$this->assertStringNotContainsString( 'id="loginform"', $result['output'], 'The login form should not be shown.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_should_show_checkemail_message() {
		return array(
			'confirm'    => array( 'confirm', 'Check your email for the confirmation link' ),
			'registered' => array( 'registered', 'Registration complete. Please check your email' ),
		);
	}

	/**
	 * Tests that the 'postpass' action still redirects when there is a page to return to.
	 *
	 * @ticket 53348
	 *
	 * @dataProvider data_postpass_should_redirect
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param array  $post_args POST arguments.
	 * @param string $referer   The referer path, or an empty string for no referer.
	 */
	public function test_postpass_should_redirect( $post_args, $referer ) {
		if ( isset( $post_args['redirect_to'] ) ) {
			$post_args['redirect_to'] = home_url( $post_args['redirect_to'] );
		}

		if ( $referer ) {
			$_SERVER['HTTP_REFERER'] = home_url( $referer );
		}

		$result = $this->load_login_page( array( 'action' => 'postpass' ), $post_args );

		$this->assertSame( home_url( '/protected/' ), $result['redirect'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_postpass_should_redirect() {
		return array(
			'password and redirect_to'       => array(
				array(
					'post_password' => 'password',
					'redirect_to'   => '/protected/',
				),
				'',
			),
			'password and referer'           => array( array( 'post_password' => 'password' ), '/protected/' ),
			'redirect_to without a password' => array( array( 'redirect_to' => '/protected/' ), '' ),
			'referer without a password'     => array( array(), '/protected/' ),
		);
	}

	/**
	 * Loads wp-login.php with the given request arguments.
	 *
	 * @param array $query_args Query string arguments.
	 * @param array $post_args  Optional. POST arguments. Default empty array.
	 * @return array {
	 *     The result of the request.
	 *
	 *     @type string|null $redirect The redirect URL, or null if there was no redirect.
	 *     @type string      $output   The printed HTML.
	 * }
	 */
	private function load_login_page( $query_args, $post_args = array() ) {
		// These are globals when wp-login.php is requested directly.
		global $error, $interim_login, $action, $user_login;

		if ( ! file_exists( ABSPATH . 'wp-config.php' ) && ! file_exists( dirname( ABSPATH ) . '/wp-config.php' ) ) {
			$this->markTestSkipped( 'wp-login.php cannot be loaded without a wp-config.php file.' );
		}

		/*
		 * wp-login.php loads wp-config.php, which defines constants that the test suite has already defined.
		 * Load wp-config.php here first, so that only these warnings are ignored. It is not loaded again later.
		 */
		set_error_handler( '__return_true' );
		require_once ABSPATH . 'wp-load.php';
		restore_error_handler();

		$_GET     = $query_args;
		$_POST    = $post_args;
		$_REQUEST = array_merge( $query_args, $post_args );
		$redirect = null;

		$_SERVER['REQUEST_METHOD'] = $post_args ? 'POST' : 'GET';

		// The language dropdown requests the list of translations from WordPress.org.
		add_filter( 'login_display_language_dropdown', '__return_false' );

		// Throw an exception to stop wp-login.php before it calls `exit`.
		add_filter(
			'wp_redirect',
			static function ( $location ) use ( &$redirect ) {
				$redirect = $location;
				throw new Exception( 'Redirected.' );
			}
		);

		ob_start();

		try {
			require ABSPATH . 'wp-login.php';
		} catch ( Exception $e ) {
			// Let PHP warnings and other unexpected errors fail the test.
			if ( null === $redirect ) {
				throw $e;
			}
		} finally {
			$output = ob_get_clean();
		}

		return array(
			'redirect' => $redirect,
			'output'   => $output,
		);
	}
}
