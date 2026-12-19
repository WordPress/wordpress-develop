<?php
/**
 * Tests for the is_email() function.
 *
 * @group formatting
 *
 * @covers ::is_email
 */
class Tests_Formatting_IsEmail extends WP_UnitTestCase {
	/**
	 * Ensures that valid emails are returned unchanged.
	 *
	 * @ticket 31992
	 *
	 * @dataProvider data_valid_email_provider
	 *
	 * @param string $email Valid email address.
	 */
	public function test_returns_the_email_address_if_it_is_valid( $email ) {
		$this->assertSame(
			$email,
			is_email( $email ),
			'Should return the given email address unchanged when valid.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return Generator
	 */
	public static function data_valid_email_provider() {
		$valid_emails = array(
			'bob@example.com',
			'phil@example.info',
			'phil@TLA.example',
			'ace@204.32.222.14',
			'kevin@many.subdomains.make.a.happy.man.edu',
			'a@b.co',
			'bill+ted@example.com',
		);

		foreach ( $valid_emails as $email ) {
			yield $email => array( $email );
		}
	}

	/**
	 * Ensures that unrecognized email addresses are rejected.
	 *
	 * @ticket 31992
	 *
	 * @dataProvider data_invalid_email_provider
	 *
	 * @param string $email Invalid or unrecognized-to-WordPress email address.
	 */
	public function test_returns_false_if_given_an_invalid_email_address( $email ) {
		$this->assertFalse(
			is_email( $email ),
			'Should have rejected the email as invalid.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return Generator
	 */
	public static function data_invalid_email_provider() {
		$invalid_emails = array(
			'khaaaaaaaaaaaaaaan!',
			'http://bob.example.com/',
			"sif i'd give u it, spamer!1",
			'com.exampleNOSPAMbob',
			'bob@your mom',
			'a@b.c',
			'" "@b.c',
			'"@"@b.c',
			'a@route.org@b.c',
			'h(aj@couc.ou', // bad comment.
			'hi@',
			'hi@hi@couc.ou', // double @.

			/*
			 * The next address is not deliverable as described,
			 * SMTP servers should strip the (ab), so it is very
			 * likely a source of confusion or a typo.
			 * Best rejected.
			 */
			'(ab)cd@couc.ou',

			/*
			 * The next address is not globally deliverable,
			 * so it may work with PHPMailer and break with
			 * mail sending services. Best not allow users
			 * to paint themselves into that corner. This also
			 * avoids security problems like those that were
			 * used to probe the WordPress server's local
			 * network.
			*/
			'toto@to',

			/*
			 * Several addresses are best rejected because
			 * we don't want to allow sending to fe80::, 192.168
			 * and other special addresses; that too might
			 * be used to probe the WordPress server's local
			 * network.
			 */
			'to@[2001:db8::1]',
			'to@[IPv6:2001:db8::1]',
			'to@[192.168.1.1]',

			/*
			 * Ill-formed UTF-8 byte sequences must be rejected.
			 * A lone continuation byte (0x80) is not valid UTF-8
			 * whether it appears in the local part or the domain.
			 */
			"a\x80b@example.com",  // invalid UTF-8 in local part.
			"abc@\x80.org",        // invalid UTF-8 in domain subdomain.
		);

		foreach ( $invalid_emails as $email ) {
			yield self::invalid_utf8_as_ascii( $email ) => array( $email );
		}
	}

	/**
	 * Ensures that every local part RFC 5322 defines as a `dot-atom-text` is accepted.
	 *
	 *     dot-atom-text = 1*atext *("." 1*atext)
	 *
	 * @ticket 17491
	 *
	 * @dataProvider data_dot_atom_local_parts
	 *
	 * @param string $local_part Valid local part.
	 */
	public function test_accepts_dot_atom_local_part( $local_part ) {
		$email = "{$local_part}@example.com";

		$this->assertSame(
			$email,
			is_email( $email ),
			'Should have accepted an RFC 5322 dot-atom local part.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return Generator
	 */
	public static function data_dot_atom_local_parts() {
		yield 'single period'            => array( 'first.last' );
		yield 'several periods'          => array( 'a.b.c.d' );
		yield 'single-character atoms'   => array( 'a.b' );
		yield 'digits around period'     => array( '1.2' );
		yield 'hyphens next to period'   => array( 'first-.-last' );
		yield 'period after plus suffix' => array( 'first+tag.last' );

		// Every `atext` character that is neither a letter nor a digit.
		foreach ( str_split( '!#$%&\'*+-/=?^_`{|}~' ) as $character ) {
			yield "only {$character}"           => array( $character );
			yield "{$character} around periods" => array( "{$character}.{$character}" );
		}
	}

	/**
	 * Ensures that local parts with misplaced periods are rejected.
	 *
	 * RFC 5322 only allows a period between two atoms, so an unquoted local part
	 * can neither start nor end with one, nor contain two in a row.
	 *
	 * @ticket 17491
	 *
	 * @dataProvider data_misplaced_periods_in_local_part
	 *
	 * @param string $email Email address with misplaced periods in the local part.
	 */
	public function test_rejects_misplaced_periods_in_local_part( $email ) {
		$filter = new MockAction();
		add_filter( 'is_email', array( $filter, 'filter' ), 10, 3 );

		$this->assertFalse(
			is_email( $email ),
			'Should have rejected the misplaced period in the local part.'
		);
		$this->assertSame(
			array( array( false, $email, 'local_invalid_chars' ) ),
			$filter->get_args(),
			'Should have run the "is_email" filter once, with the "local_invalid_chars" context.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_misplaced_periods_in_local_part() {
		return array(
			'leading period'                  => array( '.toto@example.com' ),
			'trailing period'                 => array( 'toto.@example.com' ),
			'leading and trailing periods'    => array( '.toto.@example.com' ),
			'two periods in a row'            => array( 'to..to@example.com' ),
			'three periods in a row'          => array( 'to...to@example.com' ),
			'sequence after a valid period'   => array( 'a.b..c@example.com' ),
			'leading sequence'                => array( '..toto@example.com' ),
			'trailing sequence'               => array( 'toto..@example.com' ),
			'only a period'                   => array( '.@example.com' ),
			'only periods'                    => array( '..@example.com' ),
			'trailing period in a plus alias' => array( 'toto+tag.@example.com' ),
		);
	}

	/**
	 * Ensures that characters RFC 5322 does not allow in an unquoted local part are rejected.
	 *
	 * @ticket 17491
	 *
	 * @dataProvider data_non_atext_characters
	 *
	 * @param string $character Character which is not part of `atext`.
	 */
	public function test_rejects_non_atext_characters_in_local_part( $character ) {
		$this->assertFalse( is_email( "to{$character}to@example.com" ) );
	}

	/**
	 * Data provider.
	 *
	 * @return Generator
	 */
	public static function data_non_atext_characters() {
		foreach ( str_split( "()<>[]:;,\\\" \t\r\n\0\x7F" ) as $character ) {
			yield sprintf( '0x%02X', ord( $character ) ) => array( $character );
		}
	}

	/**
	 * Ensures that the RFC 5322 forms WordPress intentionally does not support stay rejected.
	 *
	 * These are all valid according to RFC 5322. WordPress only supports the
	 * `dot-atom` form for the local part, and does not support comments.
	 *
	 * @ticket 17491
	 *
	 * @dataProvider data_unsupported_rfc5322_addresses
	 *
	 * @param string $email Email address which is valid in RFC 5322, but unsupported.
	 */
	public function test_rejects_unsupported_rfc5322_addresses( $email ) {
		$this->assertFalse( is_email( $email ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_unsupported_rfc5322_addresses() {
		return array(
			'quoted string'                       => array( '"toto"@example.com' ),
			'quoted string with a space'          => array( '"to to"@example.com' ),
			'quoted string with misplaced period' => array( '"to..to."@example.com' ),
			'quoted string with a quoted pair'    => array( '"to\\"to"@example.com' ),
			'comment after the local part'        => array( 'toto(comment)@example.com' ),
			'comment after the domain'            => array( 'toto@example.com(comment)' ),
			'new line character'                  => array( "toto\n@example.com" ),
		);
	}

	/**
	 * Transforms invalid byte sequences in UTF-8 into representations of
	 * each byte value, according to the maximal subpart rule.
	 *
	 * Example:
	 *
	 *     // For valid UTF-8 the output is the input.
	 *     'test' === invalid_utf8_as_ascii( 'test' );
	 *
	 *     // Invalid bytes are represented with their hex value.
	 *     'a(0x80)b' === invalid_utf8_as_ascii( "a\x80b" );
	 *
	 *     // Invalid byte sequences form maximal subparts.
	 *     '(0xC2)(0xEF 0xBF)' === invalid_utf8_as_ascii( "\xC2\xEF\xBF" );
	 *
	 * @param string $text
	 * @return string
	 */
	private static function invalid_utf8_as_ascii( string $text ): string {
		$output        = '';
		$at            = 0;
		$was_at        = 0;
		$end           = strlen( $text );
		$invalid_bytes = 0;

		while ( $at < $end ) {
			if ( 0 === _wp_scan_utf8( $text, $at, $invalid_bytes ) && 0 === $invalid_bytes ) {
				break;
			}

			if ( $at > $was_at ) {
				$output .= substr( $text, $was_at, $at - $was_at );
			}

			if ( $invalid_bytes > 0 ) {
				$output .= '(';

				for ( $i = 0; $i < $invalid_bytes; $i++ ) {
					$space   = $i > 0 ? ' ' : '';
					$as_hex  = bin2hex( $text[ $at + $i ] );
					$output .= "{$space}0x{$as_hex}";
				}

				$output .= ')';
			}

			$at    += $invalid_bytes;
			$was_at = $at;
		}

		return $output;
	}
}
