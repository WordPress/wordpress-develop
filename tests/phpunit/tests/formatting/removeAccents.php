<?php

/**
 * @group formatting
 *
 * @covers ::remove_accents
 */
class Tests_Formatting_RemoveAccents extends WP_UnitTestCase {

	public function test_remove_accents_simple() {
		$this->assertSame( 'abcdefghijkl', remove_accents( 'abcdefghijkl' ) );
	}

	/**
	 * @ticket 24661
	 *
	 * Tests Unicode sequence normalization from NFD (Normalization Form Decomposed)
	 * to NFC (Normalization Form [Pre]Composed), the encoding used in `remove_accents()`.
	 *
	 * For more information on Unicode normalization, see
	 * https://unicode.org/faq/normalization.html.
	 *
	 * @requires extension intl
	 */
	public function test_remove_accents_latin1_supplement_nfd_encoding() {
		$input  = 'ªºÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖØÙÚÛÜÝÞßàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ';
		$output = 'aoAAAAAAAECEEEEIIIIDNOOOOOOUUUUYTHsaaaaaaaeceeeeiiiidnoooooouuuuythy';

		$this->assertSame( $output, remove_accents( $input ), 'remove_accents replaces Latin-1 Supplement with NFD encoding' );
	}

	/**
	 * @ticket 9591
	 */
	public function test_remove_accents_latin1_supplement() {
		$input  = 'ªºÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖØÙÚÛÜÝÞßàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ';
		$output = 'aoAAAAAAAECEEEEIIIIDNOOOOOOUUUUYTHsaaaaaaaeceeeeiiiidnoooooouuuuythy';

		$this->assertSame( $output, remove_accents( $input ), 'remove_accents replaces Latin-1 Supplement' );
	}

	public function test_remove_accents_latin_extended_a() {
		$input  = 'ĀāĂăĄąĆćĈĉĊċČčĎďĐđĒēĔĕĖėĘęĚěĜĝĞğĠġĢģĤĥĦħĨĩĪīĬĭĮįİıĲĳĴĵĶķĸĹĺĻļĽľĿŀŁłŃńŅņŇňŉŊŋŌōŎŏŐőŒœŔŕŖŗŘřŚśŜŝŞşŠšŢţŤťŦŧŨũŪūŬŭŮůŰűŲųŴŵŶŷŸŹźŻżŽžſ';
		$output = 'AaAaAaCcCcCcCcDdDdEeEeEeEeEeGgGgGgGgHhHhIiIiIiIiIiIJijJjKkkLlLlLlLlLlNnNnNnnNnOoOoOoOEoeRrRrRrSsSsSsSsTtTtTtUuUuUuUuUuUuWwYyYZzZzZzs';

		$this->assertSame( $output, remove_accents( $input ), 'remove_accents replaces Latin Extended A' );
	}

	public function test_remove_accents_latin_extended_b() {
		$this->assertSame( 'SsTt', remove_accents( 'ȘșȚț' ), 'remove_accents replaces Latin Extended B' );
	}

	public function test_remove_accents_euro_pound_signs() {
		$this->assertSame( 'E', remove_accents( '€' ), 'remove_accents replaces euro sign' );
		$this->assertSame( '', remove_accents( '£' ), 'remove_accents replaces pound sign' );
	}

	public function test_remove_accents_iso8859() {
		// File is Latin1-encoded.
		$file   = DIR_TESTDATA . '/formatting/remove_accents.01.input.txt';
		$input  = file_get_contents( $file );
		$input  = trim( $input );
		$output = 'EfSZszYcYuAAAAAACEEEEIIIINOOOOOOUUUUYaaaaaaceeeeiiiinoooooouuuuyyOEoeAEDHTHssaedhth';

		$this->assertSame( $output, remove_accents( $input ), 'remove_accents from ISO-8859-1 text' );
	}

	/**
	 * @ticket 17738
	 */
	public function test_remove_accents_vowels_diacritic() {
		// Vowels with diacritic.
		// Unmarked.
		$this->assertSame( 'OoUu', remove_accents( 'ƠơƯư' ) );
		// Grave accent.
		$this->assertSame( 'AaAaEeOoOoUuYy', remove_accents( 'ẦầẰằỀềỒồỜờỪừỲỳ' ) );
		// Hook.
		$this->assertSame( 'AaAaAaEeEeIiOoOoOoUuUuYy', remove_accents( 'ẢảẨẩẲẳẺẻỂểỈỉỎỏỔổỞởỦủỬửỶỷ' ) );
		// Tilde.
		$this->assertSame( 'AaAaEeEeOoOoUuYy', remove_accents( 'ẪẫẴẵẼẽỄễỖỗỠỡỮữỸỹ' ) );
		// Acute accent.
		$this->assertSame( 'AaAaEeOoOoUu', remove_accents( 'ẤấẮắẾếỐốỚớỨứ' ) );
		// Dot below.
		$this->assertSame( 'AaAaAaEeEeIiOoOoOoUuUuYy', remove_accents( 'ẠạẬậẶặẸẹỆệỊịỌọỘộỢợỤụỰựỴỵ' ) );
	}

	/**
	 * @ticket 20772
	 */
	public function test_remove_accents_hanyu_pinyin() {
		// Vowels with diacritic (Chinese, Hanyu Pinyin).
		// Macron.
		$this->assertSame( 'aeiouuAEIOUU', remove_accents( 'āēīōūǖĀĒĪŌŪǕ' ) );
		// Acute accent.
		$this->assertSame( 'aeiouuAEIOUU', remove_accents( 'áéíóúǘÁÉÍÓÚǗ' ) );
		// Caron.
		$this->assertSame( 'aeiouuAEIOUU', remove_accents( 'ǎěǐǒǔǚǍĚǏǑǓǙ' ) );
		// Grave accent.
		$this->assertSame( 'aeiouuAEIOUU', remove_accents( 'àèìòùǜÀÈÌÒÙǛ' ) );
		// Unmarked.
		$this->assertSame( 'aaeiouuAEIOUU', remove_accents( 'aɑeiouüAEIOUÜ' ) );
	}

	/**
	 * @ticket 3782
	 */
	public function test_remove_accents_germanic_umlauts() {
		$this->assertSame( 'AeOeUeaeoeuess', remove_accents( 'ÄÖÜäöüß', 'de_DE' ) );
	}

	/**
	 * @ticket 64821
	 */
	public function test_remove_accents_germanic_capital_eszett() {
		// U+1E9E LATIN CAPITAL LETTER SHARP S, standardized in German orthography in 2017 (DIN 5008).
		$this->assertSame( 'SS', remove_accents( 'ẞ', 'de_DE' ) );
		// Verify it works in context alongside the lowercase variant.
		$this->assertSame( 'SSstrasse', remove_accents( 'ẞstraße', 'de_DE' ) );
	}

	/**
	 * Capital Eszett is converted to S outside German locales, matching ß => s.
	 *
	 * @ticket 67235
	 */
	public function test_remove_accents_capital_eszett_non_german_locale() {
		$this->assertSame( 'S', remove_accents( 'ẞ', 'en_US' ) );
		$this->assertSame( 'GROSE grose', remove_accents( 'GROẞE große', 'en_US' ) );
	}

	/**
	 * @ticket 67235
	 */
	public function test_sanitize_title_converts_capital_eszett() {
		$this->assertSame( 'grose-strase', sanitize_title( 'GROẞE STRAẞE' ) );
	}

	/**
	 * @ticket 23907
	 */
	public function test_remove_danish_accents() {
		$this->assertSame( 'AeOeAaaeoeaa', remove_accents( 'ÆØÅæøå', 'da_DK' ) );
	}

	/**
	 * @ticket 37086
	 */
	public function test_remove_catalan_middot() {
		$this->assertSame( 'allallalla', remove_accents( 'al·lallaŀla', 'ca' ) );
		$this->assertSame( 'al·lallalla', remove_accents( 'al·lallaŀla' ) );
	}

	/**
	 * @ticket 38078
	 */
	public function test_transcribe_serbian_crossed_d() {
		$this->assertSame( 'DJdj', remove_accents( 'Đđ', 'sr_RS' ) );
		$this->assertSame( 'Dd', remove_accents( 'Đđ' ) );
	}
}
