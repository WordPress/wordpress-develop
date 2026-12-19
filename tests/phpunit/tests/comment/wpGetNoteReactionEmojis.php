<?php

/**
 * Tests for the filterable list of note reaction emoji.
 *
 * @group comment
 * @group notes
 *
 * @covers ::wp_get_note_reaction_emojis
 * @covers ::wp_get_note_reaction_keys
 * @covers ::wp_get_note_reaction_key
 */
class Tests_Comment_WpGetNoteReactionEmojis extends WP_UnitTestCase {

	/**
	 * @ticket 66276
	 */
	public function test_defaults_to_the_seven_quick_reactions(): void {
		$this->assertSame(
			array( '1f44d', '2795', '2764', '1f389', '1f604', '1f440', '1f680' ),
			wp_get_note_reaction_keys()
		);
	}

	/**
	 * @ticket 66276
	 */
	public function test_filter_can_add_and_remove_emoji(): void {
		add_filter(
			'wp_note_reaction_emojis',
			static function ( array $emojis ): array {
				$emojis[] = array(
					'emoji' => "\u{1F984}",
					'label' => 'unicorn',
				);
				return array_slice( $emojis, 1 );
			}
		);

		$this->assertSame(
			array( '2795', '2764', '1f389', '1f604', '1f440', '1f680', '1f984' ),
			wp_get_note_reaction_keys()
		);
	}

	/**
	 * @ticket 66276
	 */
	public function test_filter_can_remove_every_emoji(): void {
		add_filter( 'wp_note_reaction_emojis', '__return_empty_array' );

		$this->assertSame( array(), wp_get_note_reaction_emojis() );
	}

	/**
	 * @ticket 66276
	 */
	public function test_falls_back_to_the_defaults_when_the_filter_returns_no_list(): void {
		add_filter( 'wp_note_reaction_emojis', '__return_null' );

		$this->assertCount( 7, wp_get_note_reaction_keys() );
	}

	/**
	 * @ticket 66276
	 */
	public function test_drops_malformed_and_duplicate_entries(): void {
		add_filter(
			'wp_note_reaction_emojis',
			static function () {
				return array(
					// U+FE0F stays in the emoji and is dropped from the key.
					array(
						'emoji' => "\u{2764}\u{FE0F}",
						'label' => 'heart',
					),
					// The same key again.
					array(
						'emoji' => "\u{2764}",
						'label' => 'red heart',
					),
					array(
						'emoji' => " \u{1F468}\u{200D}\u{1F4BB} ",
						'label' => '<b>technologist</b>',
					),
					array(
						'emoji' => "\xF0\x9F",
						'label' => 'invalid UTF-8',
					),
					array(
						'emoji' => '',
						'label' => 'empty',
					),
					array(
						'emoji' => 0x1f984,
						'label' => 'not a string',
					),
					array(
						'emoji' => "\u{1F984}",
						'label' => '',
					),
					array( 'emoji' => "\u{1F680}" ),
					"\u{1F389}",
				);
			}
		);

		$this->assertSame(
			array(
				array(
					'emoji'   => "\u{2764}\u{FE0F}",
					'hex_key' => '2764',
					'label'   => 'heart',
				),
				array(
					'emoji'   => "\u{1F468}\u{200D}\u{1F4BB}",
					'hex_key' => '1f468-200d-1f4bb',
					'label'   => 'technologist',
				),
			),
			wp_get_note_reaction_emojis()
		);
	}

	/**
	 * Reactions are already stored under these keys, so the key derived from
	 * an emoji must never change.
	 *
	 * @ticket 66276
	 *
	 * @dataProvider data_get_note_reaction_key
	 *
	 * @param string $emoji    The emoji.
	 * @param string $expected The key its reactions are stored under.
	 */
	public function test_get_note_reaction_key( string $emoji, string $expected ): void {
		$this->assertSame( $expected, wp_get_note_reaction_key( $emoji ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ string, string }>
	 */
	public static function data_get_note_reaction_key(): array {
		return array(
			'single code point' => array( "\u{1F44D}", '1f44d' ),
			'three bytes'       => array( "\u{2795}", '2795' ),
			'U+FE0F dropped'    => array( "\u{2764}\u{FE0F}", '2764' ),
			'keycap, padded'    => array( "#\u{FE0F}\u{20E3}", '0023-20e3' ),
			'ZWJ sequence'      => array( "\u{1F468}\u{200D}\u{1F4BB}", '1f468-200d-1f4bb' ),
			'skin tone'         => array( "\u{261D}\u{1F3FD}", '261d-1f3fd' ),
			'invalid UTF-8'     => array( "\xF0\x9F", '' ),
			'empty'             => array( '', '' ),
		);
	}
}
