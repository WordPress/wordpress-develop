<?php
/**
 * Tests for saveDomDocument() and the IIS rewrite rule functions which call it.
 *
 * @package WordPress
 */

require_once DIR_TESTROOT . '/includes/class-wp-test-stream.php';

/**
 * @group admin
 * @group misc
 *
 * @covers ::saveDomDocument
 * @covers ::iis7_add_rewrite_rule
 * @covers ::iis7_delete_rewrite_rule
 */
class Admin_Includes_Misc_SaveDomDocument_Test extends WP_UnitTestCase {

	const PROTOCOL = 'wptestwebconfig';

	const FILENAME = 'wptestwebconfig://iis7/web.config';

	const RULE = '<rule name="WordPress: https://example.org" patternSyntax="Wildcard"><match url="*" /><action type="Rewrite" url="index.php" /></rule>';

	const CONFIG_WITH_RULE = '<configuration><system.webServer><rewrite><rules><rule name="WordPress: https://example.org" patternSyntax="Wildcard"><match url="*" /></rule></rules></rewrite></system.webServer></configuration>';

	public function set_up() {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/misc.php';
	}

	public function tear_down() {
		if ( in_array( self::PROTOCOL, stream_get_wrappers(), true ) ) {
			stream_wrapper_unregister( self::PROTOCOL );
		}

		WP_Test_Stream::$data = array();

		parent::tear_down();
	}

	/**
	 * Tests that a document which is written in full is reported as saved.
	 *
	 * @ticket 66976
	 */
	public function test_should_return_true_when_document_is_written() {
		$this->register_stream( 'WP_Test_Stream', '<configuration/>' );

		$doc = new DOMDocument();
		$doc->loadXML( '<configuration><system.webServer/></configuration>' );

		$this->assertTrue( saveDomDocument( $doc, self::FILENAME ) );
		$this->assertStringContainsString( '<system.webServer/>', WP_Test_Stream::$data['iis7']['/web.config'] );
	}

	/**
	 * Tests that a document which is only partly written is not reported as saved.
	 *
	 * @ticket 66976
	 */
	public function test_should_return_false_when_write_is_incomplete() {
		$this->register_stream( 'WP_Test_Stream_Web_Config_Short_Write', '<configuration/>' );

		$doc = new DOMDocument();
		$doc->loadXML( '<configuration><system.webServer/></configuration>' );

		$this->assertFalse( saveDomDocument( $doc, self::FILENAME ) );
	}

	/**
	 * Tests that a document which cannot be flushed is not reported as saved.
	 *
	 * PHP 8.6 is the first version where fclose() reports flush and close failures.
	 *
	 * @ticket 66976
	 *
	 * @requires PHP >= 8.6
	 */
	public function test_should_return_false_when_flush_fails() {
		$this->register_stream( 'WP_Test_Stream_Web_Config_Flush_Failure', '<configuration/>' );

		$doc = new DOMDocument();
		$doc->loadXML( '<configuration><system.webServer/></configuration>' );

		$this->assertFalse( saveDomDocument( $doc, self::FILENAME ) );
	}

	/**
	 * Tests that iis7_add_rewrite_rule() reports a rule which was written in full.
	 *
	 * @ticket 66976
	 */
	public function test_add_rewrite_rule_should_return_true_when_rule_is_written() {
		$this->register_stream( 'WP_Test_Stream', '<configuration/>' );

		$this->assertTrue( iis7_add_rewrite_rule( self::FILENAME, self::RULE ) );
		$this->assertStringContainsString( 'WordPress: https://example.org', WP_Test_Stream::$data['iis7']['/web.config'] );
	}

	/**
	 * Tests that iis7_add_rewrite_rule() does not report success for a partly written file.
	 *
	 * @ticket 66976
	 */
	public function test_add_rewrite_rule_should_return_false_when_write_is_incomplete() {
		$this->register_stream( 'WP_Test_Stream_Web_Config_Short_Write', '<configuration/>' );

		$this->assertFalse( iis7_add_rewrite_rule( self::FILENAME, self::RULE ) );
	}

	/**
	 * Tests that iis7_delete_rewrite_rule() does not report success for a partly written file.
	 *
	 * @ticket 66976
	 */
	public function test_delete_rewrite_rule_should_return_false_when_write_is_incomplete() {
		$this->register_stream( 'WP_Test_Stream_Web_Config_Short_Write', self::CONFIG_WITH_RULE );

		$this->assertFalse( iis7_delete_rewrite_rule( self::FILENAME ) );
	}

	/**
	 * Registers a stream wrapper holding a configuration file.
	 *
	 * @param string $wrapper_class The stream wrapper class.
	 * @param string $contents      The initial contents of the configuration file.
	 */
	private function register_stream( $wrapper_class, $contents ) {
		stream_wrapper_register( self::PROTOCOL, $wrapper_class );

		WP_Test_Stream::$data = array(
			'iis7' => array(
				'/web.config' => $contents,
			),
		);
	}
}

/**
 * Stream wrapper which stores the first ten bytes it is given, then accepts no more.
 */
class WP_Test_Stream_Web_Config_Short_Write extends WP_Test_Stream {

	private $is_full = false;

	public function stream_write( $data ) {
		if ( $this->is_full ) {
			return 0;
		}

		$this->is_full = true;

		return parent::stream_write( substr( $data, 0, 10 ) );
	}
}

/**
 * Stream wrapper which accepts every write, then fails to flush.
 */
class WP_Test_Stream_Web_Config_Flush_Failure extends WP_Test_Stream {

	public function stream_flush() {
		return false;
	}
}
