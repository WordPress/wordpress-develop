<?php

/**
 * @group formatting
 *
 * @covers ::wp_trim_words
 */
class Tests_Formatting_wpTrimWords extends WP_UnitTestCase {

	/**
	 * Long Dummy Text.
	 *
	 * @since 5.0.0
	 *
	 * @var string $long_text
	 */
	private $long_text = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Fusce varius lacinia vehicula. Etiam sapien risus, ultricies ac posuere eu, convallis sit amet augue. Pellentesque urna massa, lacinia vel iaculis eget, bibendum in mauris. Aenean eleifend pulvinar ligula, a convallis eros gravida non. Suspendisse potenti. Pellentesque et odio tortor. In vulputate pellentesque libero, sed dapibus velit mollis viverra. Pellentesque id urna euismod dolor cursus sagittis.';

	public function test_trims_to_55_by_default() {
		$trimmed = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Fusce varius lacinia vehicula. Etiam sapien risus, ultricies ac posuere eu, convallis sit amet augue. Pellentesque urna massa, lacinia vel iaculis eget, bibendum in mauris. Aenean eleifend pulvinar ligula, a convallis eros gravida non. Suspendisse potenti. Pellentesque et odio tortor. In vulputate pellentesque libero, sed dapibus velit&hellip;';
		$this->assertSame( $trimmed, wp_trim_words( $this->long_text ) );
	}

	public function test_trims_to_10() {
		$trimmed = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Fusce varius&hellip;';
		$this->assertSame( $trimmed, wp_trim_words( $this->long_text, 10 ) );
	}

	public function test_trims_to_5_and_uses_custom_more() {
		$trimmed = 'Lorem ipsum dolor sit amet,[...] Read on!';
		$this->assertSame( $trimmed, wp_trim_words( $this->long_text, 5, '[...] Read on!' ) );
	}

	public function test_strips_tags_before_trimming() {
		$text    = 'This text contains a <a href="http://wordpress.org"> link </a> to WordPress.org!';
		$trimmed = 'This text contains a link&hellip;';
		$this->assertSame( $trimmed, wp_trim_words( $text, 5 ) );
	}

	/**
	 * @ticket 18726
	 */
	public function test_strips_script_and_style_content() {
		$trimmed = 'This text contains. It should go.';

		$text = 'This text contains<script>alert(" JavaScript");</script>. It should go.';
		$this->assertSame( $trimmed, wp_trim_words( $text ) );

		$text = 'This text contains<style>#css { width:expression(alert("css")) }</style>. It should go.';
		$this->assertSame( $trimmed, wp_trim_words( $text ) );
	}

	public function test_doesnt_trim_short_text() {
		$text = 'This is some short text.';
		$this->assertSame( $text, wp_trim_words( $text ) );
	}

	/**
	 * @ticket 44541
	 */
	public function test_trims_to_20_counted_by_chars() {
		switch_to_locale( 'ja_JP' );
		$expected = substr( $this->long_text, 0, 20 ) . '&hellip;';
		$actual   = wp_trim_words( $this->long_text, 20 );
		restore_previous_locale();
		$this->assertSame( $expected, $actual );
	}

	/**
	 * @ticket 44541
	 */
	public function test_trims_to_20_counted_by_chars_with_double_width_chars() {
		switch_to_locale( 'ja_JP' );
		$text     = str_repeat( 'あ', 100 );
		$expected = str_repeat( 'あ', 19 ) . '&hellip;';
		$actual   = wp_trim_words( $text, 19 );
		restore_previous_locale();
		$this->assertSame( $expected, $actual );
	}

	/**
	 * @ticket 47867
	 */
	public function test_works_with_non_numeric_num_words() {
		$this->assertSame( '', wp_trim_words( $this->long_text, '', '' ) );
		$this->assertSame( '', wp_trim_words( $this->long_text, 'abc', '' ) );
		$this->assertSame( '', wp_trim_words( $this->long_text, null, '' ) );
		$this->assertSame( 'Lorem ipsum dolor', wp_trim_words( $this->long_text, '3', '' ) );
	}

	/**
	 * Tests that the largest integer word count returns the whole text.
	 *
	 * @ticket 67129
	 */
	public function test_works_with_php_int_max_num_words() {
		$this->assertSame(
			'Lorem ipsum dolor',
			wp_trim_words( 'Lorem ipsum dolor', PHP_INT_MAX ),
			'The whole text should be returned when counting words.'
		);
	}

	/**
	 * Tests that the largest integer character count returns the whole text.
	 *
	 * @ticket 67129
	 */
	public function test_works_with_php_int_max_num_words_counted_by_chars() {
		switch_to_locale( 'ja_JP' );
		try {
			$actual = wp_trim_words( 'あいう', PHP_INT_MAX );
		} finally {
			restore_previous_locale();
		}

		$this->assertSame( 'あいう', $actual, 'The whole text should be returned when counting characters.' );
	}

	/**
	 * Ensures `<br>` is treated as a word boundary before tags are stripped, including with attributes.
	 *
	 * @ticket 64944
	 */
	public function test_line_break_tags_become_word_separators_before_stripping_tags() {
		$text = 'one<br>two<br/>three<br />four<BR>five<br class="a">six<br style="clear: both" data-x="y" />seven';
		$this->assertSame(
			'one two three four five six seven',
			wp_trim_words( $text, 99, '' )
		);
	}

	/**
	 * Tests that a line break element is replaced as a whole when an attribute contains a `>`.
	 *
	 * @ticket 64944
	 */
	public function test_line_break_with_greater_than_sign_in_attribute() {
		$this->assertSame( 'one two', wp_trim_words( 'one<br data-x="a>b">two', 99, '' ) );
	}

	/**
	 * Tests that a line break is treated like a newline when counting characters.
	 *
	 * @ticket 64944
	 */
	public function test_line_break_is_treated_like_newline_when_counting_by_chars() {
		switch_to_locale( 'ja_JP' );
		try {
			$newline    = wp_trim_words( "あい\nうえ", 4, '' );
			$line_break = wp_trim_words( 'あい<br>うえ', 4, '' );
		} finally {
			restore_previous_locale();
		}

		$this->assertSame( 'あい う', $newline, 'A newline should be counted as one character.' );
		$this->assertSame( $newline, $line_break, 'A line break should be treated like a newline.' );
	}
}
