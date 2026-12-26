<?php

require_once __DIR__ . '/base.php';

/**
 * @group file
 * @group filesystem
 */
class Filesystem_WpFilesystemBase_FindFolder_Test extends WP_Filesystem_UnitTestCase {

	public function test_ftp_has_root_access() {
		global $wp_filesystem;
		$fs = $wp_filesystem;
		$fs->init(
			'
			/var/www/wordpress/
			/var/www/wordpress/wp-includes/
			/var/www/wordpress/index.php
		'
		);

		$path = $fs->find_folder( '/var/www/wordpress/' );
		$this->assertSame( '/var/www/wordpress/', $path );

		$path = $fs->find_folder( '/this/directory/doesnt/exist/' );
		$this->assertFalse( $path );
	}

	public function test_sibling_wordpress_in_subdir() {
		global $wp_filesystem;
		$fs = $wp_filesystem;
		$fs->init(
			'
			/www/example.com/wordpress/
			/www/example.com/wordpress/wp-includes/
			/www/example.com/wordpress/index.php
			/www/wp.example.com/wordpress/
			/www/wp.example.com/wordpress/wp-includes/
			/www/wp.example.com/wordpress/wp-content/
			/www/wp.example.com/wordpress/index.php
			/www/index.php
		'
		);

		$path = $fs->find_folder( '/var/www/example.com/wordpress/' );
		$this->assertSame( '/www/example.com/wordpress/', $path );

		$path = $fs->find_folder( '/var/www/wp.example.com/wordpress/wp-content/' );
		$this->assertSame( '/www/wp.example.com/wordpress/wp-content/', $path );
	}

	/**
	 * Two WordPress installations, with one contained within the other
	 * FTP / = /var/www/example.com/ on Disk
	 * example.com at /
	 * wp.example.com at /wp.example.com/wordpress/
	 */
	public function test_subdir_of_another() {
		global $wp_filesystem;
		$fs = $wp_filesystem;
		$fs->init(
			'
			/wp.example.com/index.php
			/wp.example.com/wordpress/
			/wp.example.com/wordpress/wp-includes/
			/wp.example.com/wordpress/index.php
			/wp-includes/
			/index.php
		'
		);

		$path = $fs->abspath( '/var/www/example.com/wp.example.com/wordpress/' );
		$this->assertSame( '/wp.example.com/wordpress/', $path );

		$path = $fs->abspath( '/var/www/example.com/' );
		$this->assertSame( '/', $path );
	}

	/**
	 * Test the WordPress ABSPATH containing TWO tokens (www) of which exists in the current FTP home.
	 *
	 * @ticket 20934
	 */
	public function test_multiple_tokens_in_path1() {
		global $wp_filesystem;
		$fs = $wp_filesystem;
		$fs->init(
			'
			# www.example.com
			/example.com/www/index.php
			/example.com/www/wp-includes/
			/example.com/www/wp-content/plugins/

			# sub.example.com
			/example.com/sub/index.php
			/example.com/sub/wp-includes/
			/example.com/sub/wp-content/plugins/
		'
		);

		// www.example.com
		$path = $fs->abspath( '/var/www/example.com/www/' );
		$this->assertSame( '/example.com/www/', $path );

		// sub.example.com
		$path = $fs->abspath( '/var/www/example.com/sub/' );
		$this->assertSame( '/example.com/sub/', $path );

		// sub.example.com - Plugins.
		$path = $fs->find_folder( '/var/www/example.com/sub/wp-content/plugins/' );
		$this->assertSame( '/example.com/sub/wp-content/plugins/', $path );
	}

	/**
	 * Tests that a folder inside ABSPATH is mapped to the matching folder inside FTP_BASE.
	 *
	 * @ticket 28300
	 *
	 * @covers WP_Filesystem_Base::find_folder
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_find_folder_maps_subfolder_of_ftp_base() {
		global $wp_filesystem;

		define( 'FTP_BASE', '/htdocs/' );

		$fs         = $wp_filesystem;
		$fs->method = 'ftpext';
		$fs->init(
			'
			/htdocs/
			/htdocs/index.php
			/htdocs/wp-includes/
			/htdocs/wp-content/
			/htdocs/wp-content/plugins/
		'
		);

		$path = $fs->find_folder( ABSPATH . 'wp-content/plugins/' );
		$this->assertSame( '/htdocs/wp-content/plugins/', $path, 'The folder should be mapped to the same folder inside FTP_BASE.' );
	}

	/**
	 * Tests that FTP_CONTENT_DIR takes precedence over FTP_BASE for folders inside WP_CONTENT_DIR.
	 *
	 * @ticket 28300
	 *
	 * @covers WP_Filesystem_Base::find_folder
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_find_folder_prefers_ftp_content_dir_over_ftp_base() {
		global $wp_filesystem;

		define( 'FTP_BASE', '/htdocs/' );
		define( 'FTP_CONTENT_DIR', '/shared-content/' );

		$fs         = $wp_filesystem;
		$fs->method = 'ftpext';
		$fs->init(
			'
			/htdocs/
			/htdocs/index.php
			/htdocs/wp-includes/
			/htdocs/wp-content/
			/htdocs/wp-content/themes/
			/shared-content/
			/shared-content/themes/
		'
		);

		$path = $fs->find_folder( WP_CONTENT_DIR . '/themes/' );
		$this->assertSame( '/shared-content/themes/', $path, 'The folder should be mapped to the same folder inside FTP_CONTENT_DIR.' );
	}
}
