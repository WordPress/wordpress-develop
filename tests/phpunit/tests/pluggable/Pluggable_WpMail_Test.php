<?php
/**
 * @group pluggable
 * @group mail
 *
 * @covers ::wp_mail
 */
class Pluggable_WpMail_Test extends WP_UnitTestCase {
	public function set_up() {
		parent::set_up();
		reset_phpmailer_instance();
	}

	public function tear_down() {
		reset_phpmailer_instance();
		parent::tear_down();
	}

	/**
	 * Send a mail with a 1000 char long line.
	 *
	 * `PHPMailer::createBody()` will set `$this->Encoding = 'quoted-printable'` (away from its default of 8bit)
	 * when it encounters a line longer than 999 characters. But PHPMailer doesn't clean up after itself / presets
	 * all variables, which means that following tests would fail. To solve this issue we set `$this->Encoding`
	 * back to 8bit in `MockPHPMailer::preSend`.
	 */
	public function test_wp_mail_break_it() {
		$content = str_repeat( 'A', 1000 );
		$this->assertTrue( wp_mail( WP_TESTS_EMAIL, 'Looong line testing', $content ) );
	}

	public function test_wp_mail_custom_boundaries() {
		$to       = 'user@example.com';
		$subject  = 'Test email with custom boundaries';
		$headers  = '' . "\n";
		$headers .= 'MIME-Version: 1.0' . "\n";
		$headers .= 'Content-Type: multipart/mixed; boundary="----=_Part_4892_25692638.1192452070893"' . "\n";
		$headers .= "\n";
		$body     = "\n";
		$body    .= '------=_Part_4892_25692638.1192452070893' . "\n";
		$body    .= 'Content-Type: text/plain; charset=ISO-8859-1' . "\n";
		$body    .= 'Content-Transfer-Encoding: 7bit' . "\n";
		$body    .= 'Content-Disposition: inline' . "\n";
		$body    .= "\n";
		$body    .= 'Here is a message with an attachment of a binary file.' . "\n";
		$body    .= "\n";
		$body    .= '------=_Part_4892_25692638.1192452070893' . "\n";
		$body    .= 'Content-Type: image/x-icon; name=favicon.ico' . "\n";
		$body    .= 'Content-Transfer-Encoding: base64' . "\n";
		$body    .= 'Content-Disposition: attachment; filename=favicon.ico' . "\n";
		$body    .= "\n";
		$body    .= 'AAABAAEAEBAAAAAAAABoBQAAFgAAACgAAAAQAAAAIAAAAAEACAAAAAAAAAAAAAAAAAAAAAAAAAAA' . "\n";
		$body    .= 'AAAAAAAAAAAAAACAAACAAAAAgIAAgAAAAIAAgACAgAAAwMDAAICAgAAAAP8AAP8AAAD//wD/AAAA' . "\n";
		$body    .= '/wD/AP//AAD///8A//3/AP39/wD6/f8A+P3/AP/8/wD9/P8A+vz/AP/7/wD/+v8A/vr/APz6/wD4' . "\n";
		$body    .= '+v8A+/n/APP5/wD/+P8A+vj/AO/4/wDm+P8A2fj/AP/3/wD/9v8A9vb/AP/1/wD69f8A9PT/AO30' . "\n";
		$body    .= '/wD/8/8A//L/APnx/wD28P8A///+APj//gD2//4A9P/+AOP//gD//f4A6f/9AP///AD2//wA8//8' . "\n";
		$body    .= 'APf9/AD///sA/v/7AOD/+wD/+vsA9/X7APr/+gDv/voA///5AP/9+QD/+/kA+e35AP//+ADm//gA' . "\n";
		$body    .= '4f/4AP/9+AD0+/gA///3APv/9wDz//cA8f/3AO3/9wD/8fcA//32AP369gDr+vYA8f/1AOv/9QD/' . "\n";
		$body    .= '+/UA///0APP/9ADq//QA///zAP/18wD///IA/fzyAP//8QD///AA9//wAPjw8AD//+8A8//vAP//' . "\n";
		$body    .= '7gD9/+4A9v/uAP/u7gD//+0A9v/tAP7/6wD/+eoA///pAP//6AD2/+gA//nnAP/45wD38eYA/fbl' . "\n";
		$body    .= 'AP/25AD29uQA7N/hAPzm4AD/690AEhjdAAAa3AAaJdsA//LXAC8g1gANH9YA+dnTAP/n0gDh5dIA' . "\n";
		$body    .= 'DyjSABkk0gAdH9EABxDRAP/l0AAAJs4AGRTOAPPczQAAKs0AIi7MAA4UywD56soA8tPKANTSygD/' . "\n";
		$body    .= '18kA6NLHAAAjxwDj28QA/s7CAP/1wQDw3r8A/9e8APrSrwDCtqoAzamjANmPiQDQj4YA35mBAOme' . "\n";
		$body    .= 'fgDHj3wA1qR6AO+sbwDpmm8A2IVlAKmEYgCvaFoAvHNXAEq2VgA5s1UAPbhQAFWtTwBStU0ARbNN' . "\n";
		$body    .= 'AEGxTQA7tEwAObZIAEq5RwDKdEYAULhDANtuQgBEtTwA1ls3ALhgMQCxNzEA2FsvAEC3LQB0MCkA' . "\n";
		$body    .= 'iyYoANZTJwDLWyYAtjMlALE6JACZNSMAuW4iANlgIgDoWCEAylwgAMUuIAD3Vh8A52gdALRCHQCx' . "\n";
		$body    .= 'WhwAsEkcALU4HACMOBwA0V4bAMYyGgCPJRoA218ZAJM7FwC/PxYA0msVAM9jFQD2XBUAqioVAIAf' . "\n";
		$body    .= 'FQDhYRQAujMTAMUxEwCgLBMAnxIPAMsqDgCkFgsA6GMHALE2BAC9JQAAliIAAFYTAAAAAAAAAAAA' . "\n";
		$body    .= 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA' . "\n";
		$body    .= 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAD/' . "\n";
		$body    .= '//8AsbGxsbGxsbGxsbGxsbGxd7IrMg8PDw8PDw8PUBQeJXjQYE9PcKPM2NfP2sWhcg+BzTE7dLjb' . "\n";
		$body    .= 'mG03YWaV4JYye8MPbsLZlEouKRRCg9SXMoW/U53enGRAFzCRtNO7mTiAyliw30gRTg9VbJCKfYs0' . "\n";
		$body    .= 'j9VmuscfLTFbIy8SOhA0Inq5Y77GNBMYIxQUJzM2Vxx2wEmfyCYWMRldXCg5MU0aicRUms58SUVe' . "\n";
		$body    .= 'RkwjPBRSNIfBMkSgvWkyPxVHFIaMSx1/0S9nkq7WdWo1a43Jt2UqgtJERGJ5m6K8y92znpNWIYS1' . "\n";
		$body    .= 'UQ89Mmg5cXNaX0EkGyyI3KSsp6mvpaqosaatq7axsQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA' . "\n";
		$body    .= 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=' . "\n";
		$body    .= '------=_Part_4892_25692638.1192452070893--' . "\n";
		$body    .= "\n";

		wp_mail( $to, $subject, $body, $headers );

		$mailer = tests_retrieve_phpmailer_instance();

		// We need some better assertions here but these catch the failure for now.
		$this->assertSameIgnoreEOL( $body, $mailer->get_sent()->body );
		$headers = iconv_mime_decode_headers( $mailer->get_sent()->header );
		$this->assertArrayHasKey( 'Content-Type', $headers, 'Expected Content-Type header to be sent.' );
		$content_type_headers = (array) $headers['Content-Type'];
		$this->assertCount( 1, $content_type_headers, "Expected only one Content-Type header to be sent. Saw:\n" . implode( "\n", $content_type_headers ) );
		$this->assertSame( 'multipart/mixed; boundary="----=_Part_4892_25692638.1192452070893"; charset=', $content_type_headers[0], 'Expected Content-Type to match.' );
	}

	/**
	 * @ticket 17305
	 */
	public function test_wp_mail_rfc2822_addresses() {
		$to        = 'Name <address@tld.com>';
		$from      = 'Another Name <another_address@different-tld.com>';
		$cc        = 'The Carbon Guy <cc@cc.com>';
		$bcc       = 'The Blind Carbon Guy <bcc@bcc.com>';
		$subject   = 'RFC2822 Testing';
		$message   = 'My RFC822 Test Message';
		$headers[] = "From: {$from}";
		$headers[] = "CC: {$cc}";
		$headers[] = "BCC: {$bcc}";

		wp_mail( $to, $subject, $message, $headers );

		// WordPress 3.2 and later correctly split the address into the two parts and send them separately to PHPMailer.
		// Earlier versions of PHPMailer were not touchy about the formatting of these arguments.

		// Retrieve the mailer instance.
		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertSame( 'address@tld.com', $mailer->get_recipient( 'to' )->address );
		$this->assertSame( 'Name', $mailer->get_recipient( 'to' )->name );
		$this->assertSame( 'cc@cc.com', $mailer->get_recipient( 'cc' )->address );
		$this->assertSame( 'The Carbon Guy', $mailer->get_recipient( 'cc' )->name );
		$this->assertSame( 'bcc@bcc.com', $mailer->get_recipient( 'bcc' )->address );
		$this->assertSame( 'The Blind Carbon Guy', $mailer->get_recipient( 'bcc' )->name );
		$this->assertSameIgnoreEOL( $message . "\n", $mailer->get_sent()->body );
	}

	/**
	 * @ticket 17305
	 */
	public function test_wp_mail_multiple_rfc2822_to_addresses() {
		$to      = 'Name <address@tld.com>, Another Name <another_address@different-tld.com>';
		$subject = 'RFC2822 Testing';
		$message = 'My RFC822 Test Message';

		wp_mail( $to, $subject, $message );

		// WordPress 3.2 and later correctly split the address into the two parts and send them separately to PHPMailer.
		// Earlier versions of PHPMailer were not touchy about the formatting of these arguments.
		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertSame( 'address@tld.com', $mailer->get_recipient( 'to' )->address );
		$this->assertSame( 'Name', $mailer->get_recipient( 'to' )->name );
		$this->assertSame( 'another_address@different-tld.com', $mailer->get_recipient( 'to', 0, 1 )->address );
		$this->assertSame( 'Another Name', $mailer->get_recipient( 'to', 0, 1 )->name );
		$this->assertSameIgnoreEOL( $message . "\n", $mailer->get_sent()->body );
	}

	public function test_wp_mail_multiple_to_addresses() {
		$to      = 'address@tld.com, another_address@different-tld.com';
		$subject = 'RFC2822 Testing';
		$message = 'My RFC822 Test Message';

		wp_mail( $to, $subject, $message );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertSame( 'address@tld.com', $mailer->get_recipient( 'to' )->address );
		$this->assertSame( 'another_address@different-tld.com', $mailer->get_recipient( 'to', 0, 1 )->address );
		$this->assertSameIgnoreEOL( $message . "\n", $mailer->get_sent()->body );
	}

	/**
	 * @ticket 18463
	 */
	public function test_wp_mail_to_address_no_name() {
		$to      = '<address@tld.com>';
		$subject = 'RFC2822 Testing';
		$message = 'My RFC822 Test Message';

		wp_mail( $to, $subject, $message );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertSame( 'address@tld.com', $mailer->get_recipient( 'to' )->address );
		$this->assertSameIgnoreEOL( $message . "\n", $mailer->get_sent()->body );
	}

	/**
	 * @ticket 23642
	 */
	public function test_wp_mail_return_value() {
		// No errors.
		$this->assertTrue( wp_mail( 'valid@address.com', 'subject', 'body' ) );

		// Non-fatal errors.
		$this->assertTrue( wp_mail( 'valid@address.com', 'subject', 'body', "Cc: invalid-address\nBcc: @invalid.address", ABSPATH . 'non-existent-file.html' ) );

		// Fatal errors.
		$this->assertFalse( wp_mail( 'invalid.address', 'subject', 'body', '', array() ) );
	}

	/**
	 * @ticket 30266
	 */
	public function test_wp_mail_with_valid_from_header() {
		$to       = 'address@tld.com';
		$subject  = 'Testing';
		$message  = 'Test Message';
		$headers  = 'From: Foo <bar@example.com>';
		$expected = 'From: Foo <bar@example.com>';

		wp_mail( $to, $subject, $message, $headers );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertStringContainsString( $expected, $mailer->get_sent()->header );
	}

	/**
	 * @ticket 19847
	 */
	public function test_wp_mail_with_from_header_missing_space() {
		$to        = 'address@tld.com';
		$subject   = 'Testing';
		$message   = 'Test Message';
		$from      = 'bar@example.com';
		$from_name = 'Foo';
		$headers   = "From: {$from_name}<{$from}>";
		$corrected = "From: {$from_name} <{$from}>";

		wp_mail( $to, $subject, $message, $headers );

		$mailer = tests_retrieve_phpmailer_instance();
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->assertSame( $from, $mailer->From );
		$this->assertSame( $from_name, $mailer->FromName );
		// phpcs:enable
		$this->assertStringContainsString( $corrected, $mailer->get_sent()->header );
	}

	/**
	 * @ticket 30266
	 */
	public function test_wp_mail_with_empty_from_header() {
		// Make sure that we don't add any ports to the from header.
		$url_parts = parse_url( 'http://' . WP_TESTS_DOMAIN );

		$to       = 'address@tld.com';
		$subject  = 'Testing';
		$message  = 'Test Message';
		$headers  = 'From: ';
		$expected = 'From: WordPress <wordpress@' . $url_parts['host'] . '>';

		wp_mail( $to, $subject, $message, $headers );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertStringContainsString( $expected, $mailer->get_sent()->header );
	}

	/**
	 * @ticket 30266
	 */
	public function test_wp_mail_with_empty_from_name_for_the_from_header() {
		$to       = 'address@tld.com';
		$subject  = 'Testing';
		$message  = 'Test Message';
		$headers  = 'From: <wordpress@example.com>';
		$expected = 'From: WordPress <wordpress@example.com>';

		wp_mail( $to, $subject, $message, $headers );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertStringContainsString( $expected, $mailer->get_sent()->header );
	}

	/**
	 * Tests that wp_mail() returns false with an empty home URL and does not error out on PHP 8.1.
	 *
	 * @ticket 54730
	 */
	public function test_wp_mail_with_empty_home_url() {
		$to      = 'address@tld.com';
		$subject = 'Testing';
		$message = 'Test Message';

		// Multisite test runs.
		add_filter( 'network_home_url', '__return_empty_string' );

		// Single site test runs.
		add_filter( 'home_url', '__return_empty_string' );

		$result = wp_mail( $to, $subject, $message );

		$this->assertFalse( $result, 'wp_mail() should have returned false' );
		$this->assertGreaterThan( 0, did_action( 'wp_mail_failed' ), 'wp_mail_failed action was not called' );
	}

	/**
	 * @ticket 30266
	 */
	public function test_wp_mail_with_valid_content_type_header() {
		$to       = 'address@tld.com';
		$subject  = 'Testing';
		$message  = 'Test Message';
		$headers  = 'Content-Type: text/html; charset=iso-8859-1';
		$expected = 'Content-Type: text/html; charset=iso-8859-1';

		wp_mail( $to, $subject, $message, $headers );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertStringContainsString( $expected, $mailer->get_sent()->header );
	}

	/**
	 * @ticket 30266
	 */
	public function test_wp_mail_with_empty_content_type_header() {
		$to       = 'address@tld.com';
		$subject  = 'Testing';
		$message  = 'Test Message';
		$headers  = 'Content-Type: ';
		$expected = 'Content-Type: text/plain; charset=UTF-8';

		wp_mail( $to, $subject, $message, $headers );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertStringContainsString( $expected, $mailer->get_sent()->header );
	}

	/**
	 * @ticket 30266
	 */
	public function test_wp_mail_with_empty_charset_for_the_content_type_header() {
		$to       = 'address@tld.com';
		$subject  = 'Testing';
		$message  = 'Test Message';
		$headers  = 'Content-Type: text/plain;';
		$expected = 'Content-Type: text/plain; charset=UTF-8';

		wp_mail( $to, $subject, $message, $headers );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertStringContainsString( $expected, $mailer->get_sent()->header );
	}

	/**
	 * @ticket 43542
	 */
	public function test_wp_mail_does_not_duplicate_mime_version_header() {
		$to       = 'user@example.com';
		$subject  = 'Test email with a MIME-Version header';
		$message  = 'The MIME-Version header should not be duplicated.';
		$headers  = 'MIME-Version: 1.0';
		$expected = 'MIME-Version: 1.0';

		wp_mail( $to, $subject, $message, $headers );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertSame( 1, substr_count( $mailer->get_sent()->header, $expected ) );
	}

	public function wp_mail_quoted_printable( $mailer ) {
		$mailer->Encoding = 'quoted-printable';
	}

	public function wp_mail_set_text_message( $mailer ) {
		$mailer->AltBody = 'Wörld';
	}

	/**
	 * > If an entity is of type "multipart" the Content-Transfer-Encoding is
	 * > not permitted to have any value other than "7bit", "8bit" or
	 * > "binary".
	 * https://tools.ietf.org/html/rfc2045#section-6.4
	 *
	 * > "Content-Transfer-Encoding: 7BIT" is assumed if the
	 * > Content-Transfer-Encoding header field is not present.
	 * https://tools.ietf.org/html/rfc2045#section-6.1
	 *
	 * @ticket 28039
	 */
	public function test_wp_mail_content_transfer_encoding_in_quoted_printable_multipart() {
		add_action( 'phpmailer_init', array( $this, 'wp_mail_quoted_printable' ) );
		add_action( 'phpmailer_init', array( $this, 'wp_mail_set_text_message' ) );

		wp_mail(
			'user@example.com',
			'Hello',
			'<p><strong>Wörld</strong></p>',
			'Content-Type: text/html'
		);

		$this->assertStringNotContainsString( 'quoted-printable', $GLOBALS['phpmailer']->mock_sent[0]['header'] );
	}

	/**
	 * @ticket 21659
	 */
	public function test_wp_mail_addresses_arent_encoded() {
		$to      = 'Lukáš To <to@example.org>';
		$subject = 'Testing #21659';
		$message = 'Only the name should be encoded, not the address.';

		$headers = array(
			'From'     => 'From: Lukáš From <from@example.org>',
			'Cc'       => 'Cc: Lukáš CC <cc@example.org>',
			'Bcc'      => 'Bcc: Lukáš BCC <bcc@example.org>',
			'Reply-To' => 'Reply-To: Lukáš Reply-To <reply_to@example.org>',
		);

		$expected = array(
			'To'       => 'To: =?UTF-8?B?THVrw6HFoSBUbw==?= <to@example.org>',
			'From'     => 'From: =?UTF-8?Q?Luk=C3=A1=C5=A1_From?= <from@example.org>',
			'Cc'       => 'Cc: =?UTF-8?B?THVrw6HFoSBDQw==?= <cc@example.org>',
			'Bcc'      => 'Bcc: =?UTF-8?B?THVrw6HFoSBCQ0M=?= <bcc@example.org>',
			'Reply-To' => 'Reply-To: =?UTF-8?Q?Luk=C3=A1=C5=A1_Reply-To?= <reply_to@example.org>',
		);

		wp_mail( $to, $subject, $message, array_values( $headers ) );

		$mailer        = tests_retrieve_phpmailer_instance();
		$sent_headers  = preg_split( "/\r\n|\n|\r/", $mailer->get_sent()->header );
		$headers['To'] = "To: $to";

		foreach ( $headers as $header => $value ) {
			$target_headers = preg_grep( "/^$header:/", $sent_headers );
			$this->assertSame( $expected[ $header ], array_pop( $target_headers ) );
		}
	}

	/**
	 * Test that the Sender field in the SMTP envelope is not set by Core.
	 *
	 * Correctly setting the Sender requires knowledge that is not available
	 * to Core. An incorrect value will often lead to messages being rejected
	 * by the receiving MTA, so it's the admin's responsibility to
	 * set it correctly.
	 *
	 * @ticket 37736
	 */
	public function test_wp_mail_sender_not_set() {
		wp_mail( 'user@example.org', 'Testing the Sender field', 'The Sender field should not have been set.' );

		$mailer = tests_retrieve_phpmailer_instance();

		$this->assertSame( '', $mailer->Sender );
	}

	/**
	 * @ticket 35598
	 */
	public function test_phpmailer_exception_thrown() {
		$to      = 'an_invalid_address';
		$subject = 'Testing';
		$message = 'Test Message';

		$ma = new MockAction();
		add_action( 'wp_mail_failed', array( &$ma, 'action' ) );

		wp_mail( $to, $subject, $message );

		$this->assertSame( 1, $ma->get_call_count() );

		$expected_error_data = array(
			'to'                       => array( 'an_invalid_address' ),
			'subject'                  => 'Testing',
			'message'                  => 'Test Message',
			'headers'                  => array(),
			'attachments'              => array(),
			'embeds'                   => array(),
			'phpmailer_exception_code' => 2,
		);

		// Retrieve the arguments passed to the 'wp_mail_failed' hook callbacks.
		$all_args  = $ma->get_args();
		$call_args = array_pop( $all_args );

		$this->assertSame( 'wp_mail_failed', $call_args[0]->get_error_code() );
		$this->assertSame( $expected_error_data, $call_args[0]->get_error_data() );
	}

	/**
	 * Test that attachment file names are derived from array values when their
	 * associative array keys are numeric.
	 *
	 * @ticket 28407
	 */
	public function test_wp_mail_sends_attachments_with_original_name() {
		wp_mail(
			'user@example.org',
			'Subject',
			'Hello World',
			'',
			array(
				DIR_TESTDATA . '/images/canola.jpg',
				DIR_TESTDATA . '/images/waffles.jpg',
			)
		);

		/** @var PHPMailer $mailer */
		$mailer = tests_retrieve_phpmailer_instance();

		$attachments = $mailer->getAttachments();

		$this->assertTrue( $mailer->attachmentExists(), 'There are no attachments.' );
		$this->assertSame( $attachments[0][1], $attachments[0][2], 'The first attachment name did not match.' );
		$this->assertSame( $attachments[1][1], $attachments[1][2], 'The second attachment name did not match.' );
	}

	/**
	 * Test that attachment file names are derived from array keys when they
	 * are non-empty strings.
	 *
	 * @ticket 28407
	 */
	public function test_wp_mail_sends_attachments_with_custom_name() {
		wp_mail(
			'user@example.org',
			'Subject',
			'Hello World',
			'',
			array(
				'alonac.jpg'  => DIR_TESTDATA . '/images/canola.jpg',
				'selffaw.jpg' => DIR_TESTDATA . '/images/waffles.jpg',
			)
		);

		/** @var PHPMailer $mailer */
		$mailer = tests_retrieve_phpmailer_instance();

		$attachments = $mailer->getAttachments();

		$this->assertTrue( $mailer->attachmentExists(), 'There are no attachments.' );
		$this->assertSame( 'alonac.jpg', $attachments[0][2], 'The first attachment name did not match.' );
		$this->assertSame( 'selffaw.jpg', $attachments[1][2], 'The second attachment name did not match.' );
	}

	/**
	 * @ticket 50720
	 */
	public function test_phpmailer_validator() {
		$phpmailer = $GLOBALS['phpmailer'];
		$this->assertTrue( $phpmailer->validateAddress( 'foo@192.168.1.1' ), 'Assert PHPMailer accepts IP address email addresses' );
	}

	/**
	 * Test for short-circuiting wp_mail().
	 *
	 * @ticket 35069
	 */
	public function test_wp_mail_can_be_shortcircuited() {
		$result1 = wp_mail( WP_TESTS_EMAIL, 'Foo', 'Bar' );

		add_filter( 'pre_wp_mail', '__return_false' );
		$result2 = wp_mail( WP_TESTS_EMAIL, 'Foo', 'Bar' );
		remove_filter( 'pre_wp_mail', '__return_false' );

		$this->assertTrue( $result1 );
		$this->assertFalse( $result2 );
	}

	/**
	 * Tests that AltBody is reset between each wp_mail call.
	 */
	public function test_wp_mail_resets_properties() {
		$wp_mail_set_text_message = static function ( $phpmailer ) {
			$phpmailer->AltBody = 'user1';
		};

		add_action( 'phpmailer_init', $wp_mail_set_text_message );
		wp_mail( 'user1@example.localhost', 'Test 1', '<p>demo</p>', 'Content-Type: text/html' );
		remove_action( 'phpmailer_init', $wp_mail_set_text_message );

		wp_mail( 'user2@example.localhost', 'Test 2', 'test2' );

		$phpmailer = $GLOBALS['phpmailer'];
		$this->assertNotSame( 'user1', $phpmailer->AltBody );
	}

	/**
	 * Tests that wp_mail() can send embedded images.
	 *
	 * @ticket 28059
	 *
	 * @dataProvider data_wp_mail_can_send_embedded_images
	 *
	 * @param string[] $embeds The embeds to send.
	 */
	public function test_wp_mail_can_send_embedded_images( $embeds ) {
		$message = '';
		foreach ( $embeds as $key => $path ) {
			$message .= '<p><img src="cid:' . $key . '" alt="" /></p>';
		}

		wp_mail(
			'user@example.org',
			'Embedded images test',
			$message,
			'Content-Type: text/html',
			array(),
			$embeds
		);

		$mailer      = tests_retrieve_phpmailer_instance();
		$attachments = $mailer->getAttachments();

		foreach ( $attachments as $attachment ) {
			$inline_embed_exists = in_array( $attachment[0], $embeds, true ) && 'inline' === $attachment[6];
			$this->assertTrue( $inline_embed_exists, 'The attachment ' . $attachment[2] . ' is not inline in the embeds array.' );
		}
		foreach ( $embeds as $key => $path ) {
			$this->assertStringContainsString( 'cid:' . $key, $mailer->get_sent()->body, 'The cid ' . $key . ' is not referenced in the mail body.' );
		}
	}

	/**
	 * Data provider for test_wp_mail_can_send_embedded_images().
	 *
	 * @return array
	 */
	public static function data_wp_mail_can_send_embedded_images() {
		return array(
			'Mixed Array Embeds'       => array(
				'embeds' => array(
					'canola' => DIR_TESTDATA . '/images/canola.jpg',
					DIR_TESTDATA . '/images/test-image-2.gif',
					DIR_TESTDATA . '/images/avif-lossy.avif',
				),
			),
			'Associative Array Embeds' => array(
				'embeds' => array(
					'canola'       => DIR_TESTDATA . '/images/canola.jpg',
					'test-image-2' => DIR_TESTDATA . '/images/test-image-2.gif',
					'avif-lossy'   => DIR_TESTDATA . '/images/avif-lossy.avif',
				),
			),
			'Indexed Array Embeds'     => array(
				'embeds' => array(
					DIR_TESTDATA . '/images/canola.jpg',
					DIR_TESTDATA . '/images/test-image-2.gif',
					DIR_TESTDATA . '/images/avif-lossy.avif',
				),
			),
		);
	}

	/**
	 * Tests that wp_mail() can send embedded images as a multiple line string.
	 *
	 * @ticket 28059
	 */
	public function test_wp_mail_string_embeds() {
		$embeds  = DIR_TESTDATA . '/images/canola.jpg' . "\n";
		$embeds .= DIR_TESTDATA . '/images/test-image-2.gif';

		$message = '<p><img src="cid:0" alt="" /></p><p><img src="cid:1" alt="" /></p>';

		wp_mail(
			'user@example.org',
			'Embedded images test',
			$message,
			'Content-Type: text/html',
			array(),
			$embeds
		);

		$embeds_array = explode( "\n", $embeds );
		$mailer       = tests_retrieve_phpmailer_instance();
		$attachments  = $mailer->getAttachments();

		foreach ( $attachments as $attachment ) {
			$inline_embed_exists = in_array( $attachment[0], $embeds_array, true ) && 'inline' === $attachment[6];
			$this->assertTrue( $inline_embed_exists, 'The attachment ' . $attachment[2] . ' is not inline in the embeds array.' );
		}
		foreach ( $embeds_array as $key => $path ) {
			$this->assertStringContainsString( 'cid:' . $key, $mailer->get_sent()->body, 'The cid ' . $key . ' is not referenced in the mail body.' );
		}
	}

	/**
	 * Test that the encoding of the email does not bleed between long and short emails.
	 *
	 * @ticket 33972
	 */
	public function test_wp_mail_encoding_does_not_bleed() {
		$content = str_repeat( 'A', 1000 );
		wp_mail( WP_TESTS_EMAIL, 'Looong line testing', $content );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertSame( 'quoted-printable', $mailer->Encoding );

		wp_mail( WP_TESTS_EMAIL, 'A follow up short email', 'Short email' );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertSame( '7bit', $mailer->Encoding );
	}

	/**
	 * Test that wp_mail() can send a multipart/alternative email with plain text and html versions.
	 *
	 * @ticket 15448
	 */
	public function test_wp_mail_plain_and_html() {
		$headers = 'Content-Type: multipart/alternative; boundary="TestBoundary"';
		$to      = 'user@example.com';
		$subject = 'Test email with plain text and html versions';
		$message = <<<EOT
--TestBoundary
Content-Type: text/plain; charset=us-ascii

Here is some plain text.
--TestBoundary
Content-Type: text/html; charset=UTF-8
Content-Transfer-Encoding: 8bit

<html><head></head><body>Here is the HTML with UTF-8 γειά σου Κόσμε;-)<body></html>
--TestBoundary--
EOT;

		wp_mail( $to, $subject, $message, $headers );
		$mailer = tests_retrieve_phpmailer_instance();

		$this->assertSame( 1, preg_match( '/boundary="(.*)"/', $mailer->get_sent()->header, $matches ), 'Expected to match boundary directive in header.' );
		$boundary = $matches[1];
		$body     = '--' . $boundary . "\n";
		$body    .= 'Content-Type: text/plain; charset=us-ascii' . "\n";
		$body    .= "\n";
		$body    .= 'Here is some plain text.' . "\n";
		$body    .= '--' . $boundary . "\n";
		$body    .= 'Content-Type: text/html; charset=UTF-8' . "\n";
		$body    .= 'Content-Transfer-Encoding: 8bit' . "\n";
		$body    .= "\n";
		$body    .= '<html><head></head><body>Here is the HTML with UTF-8 γειά σου Κόσμε;-)<body></html>' . "\n";
		$body    .= '--' . $boundary . '--' . "\n";

		$this->assertSameIgnoreEOL( $body, $mailer->get_sent()->body, 'The body is not as expected.' );
		$this->assertStringContainsString(
			'Content-Type: multipart/alternative;',
			$mailer->get_sent()->header,
			'The multipart/alternative header is not present.'
		);
	}

	/**
	 * Check workarounds using phpmailer_init still work around.
	 *
	 * @ticket 15448
	 */
	public function test_wp_mail_plain_and_html_workaround() {
		$to      = 'user@example.com';
		$subject = 'Test email with plain text derived from html version';
		$message = '<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8" /></head><body><p>Hello World! γειά σου Κόσμε</p></body></html>';

		$set_alt_body = static function ( WP_PHPMailer $mailer ) {
			$mailer->AltBody = strip_tags( $mailer->Body );
		};
		add_action( 'phpmailer_init', $set_alt_body );
		wp_mail( $to, $subject, $message );
		remove_action( 'phpmailer_init', $set_alt_body );

		$mailer = tests_retrieve_phpmailer_instance();

		$this->assertStringContainsString(
			'Content-Type: multipart/alternative;',
			$mailer->get_sent()->header,
			'The multipart/alternative header is not present.'
		);
		$this->assertStringContainsString(
			'Content-Type: text/plain; charset=UTF-8',
			$mailer->get_sent()->body,
			'The text/plain Content-Type header is not present.'
		);
		$this->assertStringContainsString(
			'Content-Type: text/html; charset=UTF-8',
			$mailer->get_sent()->body,
			'The text/html Content-Type header is not present.'
		);
	}

	/**
	 * Test that multiple headers with the same name are sent correctly.
	 *
	 * @ticket 30128
	 * @ticket 56779
	 */
	public function test_wp_mail_with_multiple_same_name_headers() {
		$headers = array(
			'x-my-things: thing1',
			'x-my-things: thing2',
		);

		wp_mail( 'test@example.com', 'Testing multiple headers', 'This is a test message.', $headers );

		$mailer  = tests_retrieve_phpmailer_instance();
		$decoded = iconv_mime_decode_headers( $mailer->get_sent()->header );

		$this->assertArrayHasKey( 'x-my-things', $decoded );
		$this->assertSame( array( 'thing1', 'thing2' ), (array) $decoded['x-my-things'] );
	}

	/**
	 * Tests that headers are handled correctly in various formats.
	 *
	 * @dataProvider data_wp_mail_header_formats
	 *
	 * @ticket 30128
	 *
	 * @param string|string[]|array<string, string|string[]> $headers             Headers to pass to wp_mail().
	 * @param string[]                                        $expected_strings   Header strings expected in the sent message.
	 * @param string[]                                        $unexpected_strings Header strings that must not appear.
	 */
	public function test_wp_mail_header_formats( $headers, $expected_strings, $unexpected_strings = array() ) {
		$this->assertTrue( wp_mail( 'test@example.com', 'Test', 'Message', $headers ) );

		$mailer      = tests_retrieve_phpmailer_instance();
		$sent_header = $mailer->get_sent()->header;

		foreach ( $expected_strings as $expected_string ) {
			$this->assertStringContainsString( $expected_string, $sent_header );
		}

		foreach ( $unexpected_strings as $unexpected_string ) {
			$this->assertStringNotContainsString( $unexpected_string, $sent_header );
		}
	}

	/**
	 * Data provider for test_wp_mail_header_formats().
	 *
	 * @return array<string, array{0: array|string, 1: string[], 2?: string[]}>
	 */
	public static function data_wp_mail_header_formats() {
		return array(
			'associative array'                     => array(
				array(
					'From' => 'Me Myself <me@example.org>',
					'Cc'   => 'Isaaco Harrelson <iharrel@example.org>',
				),
				array(
					'From: Me Myself <me@example.org>',
					'Cc: Isaaco Harrelson',
				),
				array(),
			),
			'indexed array'                         => array(
				array(
					'From: Me Myself <me@example.org>',
					'Cc: Isaaco Harrelson <iharrel@example.org>',
				),
				array(
					'From: Me Myself <me@example.org>',
					'Cc: Isaaco Harrelson',
				),
				array(),
			),
			'mixed indexed and associative headers' => array(
				array(
					'From: Me Myself <me@example.org>',
					'X-Custom' => 'custom-value',
					'Reply-To: reply@example.org',
				),
				array(
					'From: Me Myself <me@example.org>',
					'X-Custom: custom-value',
					'Reply-To: reply@example.org',
				),
				array(),
			),
			'associative array with multiple CCs'   => array(
				array(
					'From' => 'Me Myself <me@example.org>',
					'Cc'   => array(
						'Isaaco Harrelson <iharrel@example.org>',
						'frederick@wordpress.org',
					),
				),
				array(
					'From: Me Myself <me@example.org>',
					'Cc: Isaaco Harrelson <iharrel@example.org>, frederick@wordpress.org',
				),
				array(),
			),
			'Content-Type string value as array'    => array(
				array(
					'Content-Type' => array( 'text/html; charset=utf-8' ),
				),
				array( 'Content-Type: text/html' ),
				array( 'Content-Type: Array' ),
			),
		);
	}

	/**
	 * Tests the scenario from PR #9971 review where all header values are arrays for consistency.
	 *
	 * @ticket 30128
	 */
	public function test_wp_mail_with_array_values_for_all_headers() {
		$headers = array(
			'Content-Type' => array( 'text/html' ),
			'Cc'           => array(
				'John Q Codex <jqc@wordpress.org>',
				'iluvwp@wordpress.org',
			),
		);

		$this->assertTrue( wp_mail( 'test@example.com', 'Array values', 'Body', $headers ) );

		$mailer  = tests_retrieve_phpmailer_instance();
		$decoded = iconv_mime_decode_headers( $mailer->get_sent()->header );

		$content_types = (array) $decoded['Content-Type'];
		$this->assertCount( 1, $content_types, 'Content-Type is a singleton header and must not be duplicated.' );
		$this->assertStringStartsWith( 'text/html', $content_types[0] );

		$cc = array_map(
			static function ( $recipient ) {
				return $recipient[0];
			},
			$mailer->get_sent()->cc
		);
		$this->assertSame( array( 'jqc@wordpress.org', 'iluvwp@wordpress.org' ), $cc );
	}

	/**
	 * Tests multi-value associative headers for Cc, Bcc, and Reply-To.
	 *
	 * @ticket 30128
	 */
	public function test_wp_mail_associative_recipient_arrays() {
		$headers = array(
			'Cc'       => array( 'isaaco@example.org', 'frederick@example.org' ),
			'Bcc'      => array( 'hidden1@example.org', 'hidden2@example.org' ),
			'Reply-To' => array( 'first-reply@example.org', 'second-reply@example.org' ),
		);

		$this->assertTrue( wp_mail( 'test@example.com', 'Recipients', 'Body', $headers ) );

		$mailer = tests_retrieve_phpmailer_instance();
		$sent   = $mailer->get_sent();

		$this->assertSame( array( 'isaaco@example.org', 'frederick@example.org' ), wp_list_pluck( $sent->cc, 0 ) );
		$this->assertSame( array( 'hidden1@example.org', 'hidden2@example.org' ), wp_list_pluck( $sent->bcc, 0 ) );
		$this->assertSame(
			array( 'first-reply@example.org', 'second-reply@example.org' ),
			wp_list_pluck( $mailer->getReplyToAddresses(), 0 )
		);
	}

	/**
	 * Tests custom header associative array values produce separate headers.
	 *
	 * @ticket 30128
	 * @ticket 56779
	 */
	public function test_wp_mail_custom_header_array_values() {
		$headers = array(
			'X-Tag' => array( 'first', 'second' ),
		);

		wp_mail( 'test@example.com', 'Custom arrays', 'Body', $headers );

		$decoded = iconv_mime_decode_headers( tests_retrieve_phpmailer_instance()->get_sent()->header );

		$this->assertArrayHasKey( 'X-Tag', $decoded );
		$this->assertSame( array( 'first', 'second' ), (array) $decoded['X-Tag'] );
	}

	/**
	 * Tests that values containing colons in associative headers are not misparsed as header names.
	 *
	 * @ticket 30128
	 */
	public function test_wp_mail_associative_values_containing_colons() {
		$headers = array(
			'X-Url'  => 'https://example.com/page',
			'X-Time' => '12:30',
		);

		wp_mail( 'test@example.com', 'Colons', 'Body', $headers );

		$decoded = iconv_mime_decode_headers( tests_retrieve_phpmailer_instance()->get_sent()->header );

		$this->assertSame( 'https://example.com/page', $decoded['X-Url'] );
		$this->assertSame( '12:30', $decoded['X-Time'] );
		$this->assertArrayNotHasKey( 'https', $decoded );
	}

	/**
	 * Tests that CRLF sequences in associative headers cannot inject extra headers.
	 *
	 * @ticket 30128
	 */
	public function test_wp_mail_associative_crlf_injection_is_rejected() {
		$headers = array(
			'From'             => 'sender@example.org',
			'X-Valid'          => 'kept',
			'X-Inject-Value'   => "ok\r\nX-Evil: injected",
			"X-Key\r\nX-Evil2" => 'injected',
		);

		$this->assertTrue( wp_mail( 'test@example.com', 'CRLF', 'Body', $headers ) );

		$raw     = tests_retrieve_phpmailer_instance()->get_sent()->header;
		$decoded = iconv_mime_decode_headers( $raw );

		$this->assertArrayHasKey( 'X-Valid', $decoded );
		$this->assertArrayNotHasKey( 'X-Evil', $decoded );
		$this->assertArrayNotHasKey( 'X-Evil2', $decoded );
		$this->assertArrayNotHasKey( 'X-Inject-Value', $decoded );
	}

	/**
	 * Tests that legacy boundary= lines without a colon still allow following headers to be processed.
	 *
	 * @ticket 30128
	 */
	public function test_wp_mail_legacy_bare_boundary_line() {
		$headers = array(
			'boundary="----=_BareBoundary123"',
			'X-After-Boundary' => 'still-processed',
		);

		wp_mail( 'test@example.com', 'Boundary', 'Body', $headers );

		$decoded = iconv_mime_decode_headers( tests_retrieve_phpmailer_instance()->get_sent()->header );

		$this->assertSame( 'still-processed', $decoded['X-After-Boundary'] );
	}

	/**
	 * Tests that multiple Content-Type values in an array do not emit duplicate Content-Type headers.
	 *
	 * @ticket 30128
	 */
	public function test_wp_mail_content_type_array_values_emit_single_header() {
		$headers = array(
			'Content-Type' => array( 'text/plain', 'text/html' ),
		);

		wp_mail( 'test@example.com', 'Singleton', 'Body', $headers );

		$decoded = iconv_mime_decode_headers( tests_retrieve_phpmailer_instance()->get_sent()->header );
		$types   = (array) $decoded['Content-Type'];

		$this->assertCount( 1, $types, 'wp_mail() must emit a single Content-Type header even for array input.' );
		$this->assertStringStartsWith( 'text/html', $types[0] );
	}
}
