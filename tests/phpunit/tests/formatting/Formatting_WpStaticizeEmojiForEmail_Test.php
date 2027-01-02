<?php

/**
 * Tests for the wp_staticize_emoji_for_email function.
 *
 * @group formatting
 *
 * @covers ::wp_staticize_emoji_for_email
 */
class Formatting_WpStaticizeEmojiForEmail_Test extends WP_UnitTestCase {

	/**
	 * @ticket 60300
	 *
	 * @dataProvider data_wp_staticize_emoji_for_email
	 */
	public function test_wp_staticize_emoji_for_email( $email, $expected, $filtered_content_type = null ) {
		add_filter(
			'emoji_url',
			static function () {
				return 'https://example.org/emoji/';
			}
		);

		if ( null !== $filtered_content_type ) {
			add_filter(
				'wp_mail_content_type',
				static function () use ( $filtered_content_type ) {
					return $filtered_content_type;
				}
			);
		}

		$this->assertSame( $expected, wp_staticize_emoji_for_email( $email ) );
	}

	public static function data_wp_staticize_emoji_for_email() {
		$png_cdn = 'https://example.org/emoji/';

		return array(
			'emoji with default plain text'   => array(
				'email'    => array( 'message' => 'message 🙂' ),
				'expected' => array( 'message' => 'message 🙂' ),
			),
			'simply with emoji as plain text' => array(
				'email'    => array(
					'message' => 'message 🙂',
					'headers' => 'content-type:text/plain',
				),
				'expected' => array(
					'message' => 'message 🙂',
					'headers' => 'content-type:text/plain',
				),
			),
			'simply with emoji with html'     => array(
				'email'    => array(
					'message' => 'message 🙂',
					'headers' => 'content-type:text/html',
				),
				'expected' => array(
					'message' => 'message <img src="' . $png_cdn . '1f642.png" alt="🙂" class="wp-smiley" style="height: 1em; max-height: 1em;" />',
					'headers' => 'content-type:text/html',
				),
			),
			'simply with emoji with headers array with charset' => array(
				'email'    => array(
					'message' => 'message 🙂',
					'headers' => array(
						'content-type:text/html; charset=utf-8',
						'header:value',
					),
				),
				'expected' => array(
					'message' => 'message <img src="' . $png_cdn . '1f642.png" alt="🙂" class="wp-smiley" style="height: 1em; max-height: 1em;" />',
					'headers' => array(
						'content-type:text/html; charset=utf-8',
						'header:value',
					),
				),
			),
			'filtered to html'                => array(
				'email'                 => array( 'message' => 'message 🙂' ),
				'expected'              => array( 'message' => 'message <img src="' . $png_cdn . '1f642.png" alt="🙂" class="wp-smiley" style="height: 1em; max-height: 1em;" />' ),
				'filtered_content_type' => 'text/html',
			),
			'filtered to plain text'          => array(
				'email'                 => array(
					'message' => 'message 🙂',
					'headers' => 'content-type:text/html',
				),
				'expected'              => array(
					'message' => 'message 🙂',
					'headers' => 'content-type:text/html',
				),
				'filtered_content_type' => 'text/plain',
			),
		);
	}

	/**
	 * Tests Content-Type detection across header formats while preserving original headers array.
	 *
	 * @ticket 30128
	 * @dataProvider data_header_formats_for_content_type
	 *
	 * @param string|string[]|array<string, string|string[]> $headers          Input headers.
	 * @param bool                                             $expected_html   Whether message should become HTML emoji.
	 */
	public function test_wp_staticize_emoji_for_email_header_formats( $headers, $expected_html ) {
		add_filter(
			'emoji_url',
			static function () {
				return 'https://example.org/emoji/';
			}
		);

		$input  = array(
			'message' => 'message 🙂',
			'headers' => $headers,
		);
		$output = wp_staticize_emoji_for_email( $input );

		$this->assertSame( $headers, $output['headers'], 'Original headers must be returned unchanged.' );

		if ( $expected_html ) {
			$this->assertStringContainsString( '1f642.png', $output['message'] );
		} else {
			$this->assertSame( 'message 🙂', $output['message'] );
		}
	}

	/**
	 * Data provider for test_wp_staticize_emoji_for_email_header_formats().
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function data_header_formats_for_content_type() {
		return array(
			'associative string content type'         => array( array( 'Content-Type' => 'text/html' ), true ),
			'associative array content type'          => array( array( 'Content-Type' => array( 'text/html; charset=utf-8' ) ), true ),
			'lowercase assoc array plain text'        => array( array( 'content-type' => array( 'text/plain' ) ), false ),
			'mixed string and assoc headers'          => array(
				array(
					'From: test@example.org',
					'Content-Type' => array( 'text/html' ),
				),
				true,
			),
			'empty array content type defaults plain' => array( array( 'Content-Type' => array() ), false ),
			'indexed string content type'             => array( array( 'Content-Type: text/html; charset=utf-8' ), true ),
		);
	}
}
