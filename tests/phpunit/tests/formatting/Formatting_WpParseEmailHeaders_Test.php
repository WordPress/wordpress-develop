<?php
/**
 * Tests for wp_parse_email_headers().
 *
 * @group formatting
 * @group mail
 *
 * @covers ::wp_parse_email_headers
 */
class Formatting_WpParseEmailHeaders_Test extends WP_UnitTestCase {

	/**
	 * Tests header normalization across supported input shapes.
	 *
	 * @ticket 30128
	 * @dataProvider data_email_headers
	 *
	 * @param string|string[]|array<string, string|string[]> $input    Raw headers input.
	 * @param array<int, array{0: string, 1: string}>          $expected Expected normalized pairs.
	 */
	public function test_wp_parse_email_headers( $input, $expected ) {
		$this->assertSame( $expected, wp_parse_email_headers( $input ) );
	}

	/**
	 * Data provider for test_wp_parse_email_headers().
	 *
	 * @return array<string, array{0: mixed, 1: array}>
	 */
	public static function data_email_headers() {
		return array(
			'empty string'                                => array(
				'',
				array(),
			),
			'empty array'                                 => array(
				array(),
				array(),
			),
			'newline string with CRLF'                    => array(
				"From: A <a@example.org>\r\nCc: B <b@example.org>\n",
				array(
					array( 'From', 'A <a@example.org>' ),
					array( 'Cc', 'B <b@example.org>' ),
				),
			),
			'indexed strings skip non-headers'            => array(
				array(
					'From: A <a@example.org>',
					'not a header line',
					'',
					'Content-Type: text/plain',
				),
				array(
					array( 'From', 'A <a@example.org>' ),
					array( 'Content-Type', 'text/plain' ),
				),
			),
			'associative string values'                   => array(
				array(
					'From'         => 'A <a@example.org>',
					'Content-Type' => 'text/html',
				),
				array(
					array( 'From', 'A <a@example.org>' ),
					array( 'Content-Type', 'text/html' ),
				),
			),
			'associative array values expand in order'    => array(
				array(
					'Cc'  => array( 'a@example.org', 'b@example.org' ),
					'Bcc' => array( 'c@example.org', 'd@example.org' ),
				),
				array(
					array( 'Cc', 'a@example.org' ),
					array( 'Cc', 'b@example.org' ),
					array( 'Bcc', 'c@example.org' ),
					array( 'Bcc', 'd@example.org' ),
				),
			),
			'Content-Type array value stays single value not comma joined' => array(
				array(
					'Content-Type' => array( 'text/html' ),
					'X-Multi'      => array( 'one', 'two' ),
				),
				array(
					array( 'Content-Type', 'text/html' ),
					array( 'X-Multi', 'one' ),
					array( 'X-Multi', 'two' ),
				),
			),
			'mixed indexed and associative keys keep order' => array(
				array(
					'From: A <a@example.org>',
					'X-Custom' => 'value',
					'Reply-To: reply@example.org',
				),
				array(
					array( 'From', 'A <a@example.org>' ),
					array( 'X-Custom', 'value' ),
					array( 'Reply-To', 'reply@example.org' ),
				),
			),
			'values containing colons keep header name and full value' => array(
				array(
					'X-Url'  => 'https://example.com/path',
					'X-Time' => '12:30',
				),
				array(
					array( 'X-Url', 'https://example.com/path' ),
					array( 'X-Time', '12:30' ),
				),
			),
			'CRLF in associative value or key is skipped' => array(
				array(
					'From'         => 'A <a@example.org>',
					'X-Inject'     => "value\r\nX-Bad: injected",
					"X-Key\r\nFoo" => 'value',
					'X-Good'       => 'ok',
				),
				array(
					array( 'From', 'A <a@example.org>' ),
					array( 'X-Good', 'ok' ),
				),
			),
			'non scalar or nested values are skipped'     => array(
				array(
					'X-List' => array( 'one', array( 'nested' ), null, true, 123 ),
					'X-Obj'  => new stdClass(),
				),
				array(
					array( 'X-List', 'one' ),
					array( 'X-List', '123' ),
				),
			),
			'legacy boundary line without colon preserved with empty name' => array(
				array(
					'boundary="abc123"',
					'X-After' => 'kept',
				),
				array(
					array( '', 'boundary="abc123"' ),
					array( 'X-After', 'kept' ),
				),
			),
			'whitespace trimmed from names and values'    => array(
				array(
					'  X-Pad  ' => '  padded value  ',
				),
				array(
					array( 'X-Pad', 'padded value' ),
				),
			),
		);
	}
}
