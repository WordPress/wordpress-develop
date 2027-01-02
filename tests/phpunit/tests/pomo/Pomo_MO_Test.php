<?php

require_once DIR_TESTROOT . '/includes/class-wp-test-stream.php';

/**
 * @group pomo
 */
class Pomo_MO_Test extends WP_UnitTestCase {

	public function test_mo_simple() {
		$mo = new MO();
		$mo->import_from_file( DIR_TESTDATA . '/pomo/simple.mo' );
		$this->assertSame(
			array(
				'Project-Id-Version'   => 'WordPress 2.6-bleeding',
				'Report-Msgid-Bugs-To' => 'wp-polyglots@lists.automattic.com',
			),
			$mo->headers
		);
		$this->assertCount( 2, $mo->entries );
		$this->assertSame( array( 'dyado' ), $mo->entries['baba']->translations );
		$this->assertSame( array( 'yes' ), $mo->entries["kuku\nruku"]->translations );
	}

	public function test_mo_plural() {
		$mo = new MO();
		$mo->import_from_file( DIR_TESTDATA . '/pomo/plural.mo' );
		$this->assertCount( 1, $mo->entries );
		$this->assertSame( array( 'oney dragoney', 'twoey dragoney', 'manyey dragoney', 'manyeyey dragoney', 'manyeyeyey dragoney' ), $mo->entries['one dragon']->translations );

		$this->assertSame( 'oney dragoney', $mo->translate_plural( 'one dragon', '%d dragons', 1 ) );
		$this->assertSame( 'twoey dragoney', $mo->translate_plural( 'one dragon', '%d dragons', 2 ) );
		$this->assertSame( 'twoey dragoney', $mo->translate_plural( 'one dragon', '%d dragons', -8 ) );

		$mo->set_header( 'Plural-Forms', 'nplurals=5; plural=0' );
		$this->assertSame( 'oney dragoney', $mo->translate_plural( 'one dragon', '%d dragons', 1 ) );
		$this->assertSame( 'oney dragoney', $mo->translate_plural( 'one dragon', '%d dragons', 2 ) );
		$this->assertSame( 'oney dragoney', $mo->translate_plural( 'one dragon', '%d dragons', -8 ) );

		$mo->set_header( 'Plural-Forms', 'nplurals=5; plural=n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2;' );
		$this->assertSame( 'oney dragoney', $mo->translate_plural( 'one dragon', '%d dragons', 1 ) );
		$this->assertSame( 'manyey dragoney', $mo->translate_plural( 'one dragon', '%d dragons', 11 ) );
		$this->assertSame( 'twoey dragoney', $mo->translate_plural( 'one dragon', '%d dragons', 3 ) );

		$mo->set_header( 'Plural-Forms', 'nplurals=2; plural=n !=1;' );
		$this->assertSame( 'oney dragoney', $mo->translate_plural( 'one dragon', '%d dragons', 1 ) );
		$this->assertSame( 'twoey dragoney', $mo->translate_plural( 'one dragon', '%d dragons', 2 ) );
		$this->assertSame( 'twoey dragoney', $mo->translate_plural( 'one dragon', '%d dragons', -8 ) );
	}

	public function test_mo_context() {
		$mo = new MO();
		$mo->import_from_file( DIR_TESTDATA . '/pomo/context.mo' );
		$this->assertCount( 2, $mo->entries );
		$plural_entry = new Translation_Entry(
			array(
				'singular'     => 'one dragon',
				'plural'       => '%d dragons',
				'translations' => array( 'oney dragoney', 'twoey dragoney', 'manyey dragoney' ),
				'context'      => 'dragonland',
			)
		);
		// Keep assertEquals() because the objects are intentionally compared by value.
		$this->assertEquals( $plural_entry, $mo->entries[ $plural_entry->key() ] );
		$this->assertSame( 'dragonland', $mo->entries[ $plural_entry->key() ]->context );

		$single_entry = new Translation_Entry(
			array(
				'singular'     => 'one dragon',
				'translations' => array( 'oney dragoney' ),
				'context'      => 'not so dragon',
			)
		);

		// Keep assertEquals() because the objects are intentionally compared by value.
		$this->assertEquals( $single_entry, $mo->entries[ $single_entry->key() ] );
		$this->assertSame( 'not so dragon', $mo->entries[ $single_entry->key() ]->context );
	}

	public function test_translations_merge() {
		$host = new Translations();
		$host->add_entry( new Translation_Entry( array( 'singular' => 'pink' ) ) );
		$host->add_entry( new Translation_Entry( array( 'singular' => 'green' ) ) );
		$guest = new Translations();
		$guest->add_entry( new Translation_Entry( array( 'singular' => 'green' ) ) );
		$guest->add_entry( new Translation_Entry( array( 'singular' => 'red' ) ) );
		$host->merge_with( $guest );
		$this->assertCount( 3, $host->entries );
		$this->assertSame( array(), array_diff( array( 'pink', 'green', 'red' ), array_keys( $host->entries ) ) );
	}

	public function test_export_mo_file() {
		$entries              = array();
		$entries[]            = new Translation_Entry(
			array(
				'singular'     => 'pink',
				'translations' => array( 'розов' ),
			)
		);
		$no_translation_entry = new Translation_Entry( array( 'singular' => 'grey' ) );
		$entries[]            = new Translation_Entry(
			array(
				'singular'     => 'green',
				'plural'       => 'greens',
				'translations' => array( 'зелен', 'зелени' ),
			)
		);
		$entries[]            = new Translation_Entry(
			array(
				'singular'     => 'red',
				'context'      => 'color',
				'translations' => array( 'червен' ),
			)
		);
		$entries[]            = new Translation_Entry(
			array(
				'singular'     => 'red',
				'context'      => 'bull',
				'translations' => array( 'бик' ),
			)
		);
		$entries[]            = new Translation_Entry(
			array(
				'singular'     => 'maroon',
				'plural'       => 'maroons',
				'context'      => 'context',
				'translations' => array( 'пурпурен', 'пурпурни' ),
			)
		);

		$mo = new MO();
		$mo->set_header( 'Project-Id-Version', 'Baba Project 1.0' );
		foreach ( $entries as $entry ) {
			$mo->add_entry( $entry );
		}
		$mo->add_entry( $no_translation_entry );

		$temp_fn = $this->temp_filename();
		$mo->export_to_file( $temp_fn );

		$again = new MO();
		$again->import_from_file( $temp_fn );
		unlink( $temp_fn );

		$this->assertSame( count( $entries ), count( $again->entries ) );
		foreach ( $entries as $entry ) {
			// Keep assertEquals() because the objects are intentionally compared by value.
			$this->assertEquals( $entry, $again->entries[ $entry->key() ] );
		}
	}

	public function test_export_should_not_include_empty_translations() {
		$entries = array();
		$mo      = new MO();
		$mo->add_entry(
			array(
				'singular'     => 'baba',
				'translations' => array( '', '' ),
			)
		);

		$temp_fn = $this->temp_filename();
		$mo->export_to_file( $temp_fn );

		$again = new MO();
		$again->import_from_file( $temp_fn );
		unlink( $temp_fn );

		$this->assertCount( 0, $again->entries );
	}

	public function test_nplurals_with_backslashn() {
		$mo = new MO();
		$mo->import_from_file( DIR_TESTDATA . '/pomo/bad_nplurals.mo' );
		$this->assertSame( '%d foro', $mo->translate_plural( '%d forum', '%d forums', 1 ) );
		$this->assertSame( '%d foros', $mo->translate_plural( '%d forum', '%d forums', 2 ) );
		$this->assertSame( '%d foros', $mo->translate_plural( '%d forum', '%d forums', -1 ) );
	}

	public function disabled_test_performance() {
		$start = microtime( true );
		$mo    = new MO();
		$mo->import_from_file( DIR_TESTDATA . '/pomo/de_DE-2.8.mo' );
		// echo "\nPerformance: ".(microtime(true) - $start)."\n";
	}

	public function test_overloaded_mb_functions() {
		if ( ( ini_get( 'mbstring.func_overload' ) & 2 ) === 0 ) {
			$this->markTestSkipped( 'This test requires mbstring.func_overload to be enabled.' );
		}

		$mo = new MO();
		$mo->import_from_file( DIR_TESTDATA . '/pomo/overload.mo' );
		$this->assertSame( array( 'Табло' ), $mo->entries['Dashboard']->translations );
	}

	public function test_load_pot_file() {
		$mo = new MO();
		$this->assertFalse( $mo->import_from_file( DIR_TESTDATA . '/pomo/mo.pot' ) );
	}

	/**
	 * Tests that exporting to a stream reports success when all data is written.
	 *
	 * @ticket 66974
	 *
	 * @covers MO::export_to_file
	 * @covers MO::export_to_file_handle
	 */
	public function test_export_to_file_should_return_true_when_stream_write_succeeds() {
		$mo     = $this->get_mo_for_export();
		$actual = $this->export_mo_to_stream( $mo, 'WP_Test_Stream' );

		$this->assertTrue( $actual['result'], 'The export should succeed.' );
		$this->assertSame( $mo->export(), $actual['contents'], 'The stream contents should match the exported MO data.' );
	}

	/**
	 * Tests that an incomplete stream write is reported as a failure.
	 *
	 * @ticket 66974
	 *
	 * @covers MO::export_to_file
	 * @covers MO::export_to_file_handle
	 */
	public function test_export_to_file_should_return_false_when_stream_write_is_short() {
		$mo     = $this->get_mo_for_export();
		$actual = $this->export_mo_to_stream( $mo, 'WP_Test_Stream_MO_Short_Write' );

		$this->assertFalse( $actual['result'], 'The export should fail.' );
		$this->assertNotSame( $mo->export(), $actual['contents'], 'The stream should not have accepted all of the MO data.' );
	}

	/**
	 * Tests that a stream flush failure is reported even when all bytes were written.
	 *
	 * PHP 8.6 is the first version where fclose() reports flush and close failures.
	 *
	 * @ticket 66974
	 *
	 * @requires PHP >= 8.6
	 *
	 * @covers MO::export_to_file
	 */
	public function test_export_to_file_should_return_false_when_stream_flush_fails() {
		$mo     = $this->get_mo_for_export();
		$actual = $this->export_mo_to_stream( $mo, 'WP_Test_Stream_MO_Flush_Failure' );

		$this->assertFalse( $actual['result'], 'The export should fail.' );
		$this->assertSame( $mo->export(), $actual['contents'], 'The failure should occur after all bytes were written.' );
	}

	/**
	 * Creates an MO object with entries to export.
	 *
	 * @return MO The MO object.
	 */
	private function get_mo_for_export() {
		$mo = new MO();
		$mo->set_header( 'Project-Id-Version', 'WordPress' );
		$mo->add_entry(
			array(
				'singular'     => 'baba',
				'translations' => array( 'dyado' ),
			)
		);
		$mo->add_entry(
			array(
				'singular'     => 'pink',
				'translations' => array( 'rozov' ),
			)
		);

		return $mo;
	}

	/**
	 * Exports an MO object to a file handled by a stream wrapper.
	 *
	 * @param MO     $mo            The MO object to export.
	 * @param string $wrapper_class The stream wrapper class.
	 * @return array The result and the contents accepted by the stream.
	 */
	private function export_mo_to_stream( $mo, $wrapper_class ) {
		$protocol = 'wptestmo';

		stream_wrapper_register( $protocol, $wrapper_class );
		WP_Test_Stream::$data = array();

		try {
			$result = $mo->export_to_file( $protocol . '://MO/export.mo' );

			return array(
				'result'   => $result,
				'contents' => WP_Test_Stream::$data['MO']['/export.mo'] ?? '',
			);
		} finally {
			stream_wrapper_unregister( $protocol );
			WP_Test_Stream::$data = array();
		}
	}
}

/**
 * A stream wrapper that stops accepting data after the MO file header.
 */
class WP_Test_Stream_MO_Short_Write extends WP_Test_Stream {
	public function stream_write( $data ) {
		$accepted = max( 0, 32 - $this->position );

		if ( 0 === $accepted ) {
			return 0;
		}

		return parent::stream_write( substr( $data, 0, $accepted ) );
	}
}

/**
 * A stream wrapper that accepts data but cannot flush it.
 */
class WP_Test_Stream_MO_Flush_Failure extends WP_Test_Stream {
	public function stream_flush() {
		return false;
	}
}
