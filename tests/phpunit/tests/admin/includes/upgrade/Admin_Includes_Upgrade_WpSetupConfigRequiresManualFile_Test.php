<?php

require_once ABSPATH . 'wp-admin/includes/upgrade.php';

/**
 * Tests for _wp_setup_config_requires_manual_file().
 *
 * @group admin
 * @group upgrade
 *
 * @covers ::_wp_setup_config_requires_manual_file
 */
class Admin_Includes_Upgrade_WpSetupConfigRequiresManualFile_Test extends WP_UnitTestCase {

	/**
	 * Temporary directory for the sites.
	 *
	 * @var string
	 */
	private $temp_dir;

	public function set_up() {
		parent::set_up();

		$this->temp_dir = get_temp_dir() . 'setup-config-' . wp_generate_password( 12, false );
	}

	public function tear_down() {
		putenv( 'WP_SETUP_CONFIG_ALWAYS_WRITE' );
		$this->rmdir( $this->temp_dir );
		$this->delete_folders( $this->temp_dir );

		parent::tear_down();
	}

	/**
	 * @ticket 56141
	 *
	 * @dataProvider data_sites
	 *
	 * @param string   $root     Root directory of the site.
	 * @param string[] $dirs     Directories in the content directory of the site.
	 * @param bool     $expected Whether the visitor has to place the file.
	 */
	public function test_only_new_sites_get_the_file_written( $root, $dirs, $expected ) {
		$root = $this->temp_dir . $root;
		wp_mkdir_p( $root . '/wp-content' );
		touch( $root . '/wp-content/index.php' );

		foreach ( $dirs as $dir ) {
			wp_mkdir_p( $root . '/wp-content/' . $dir );
		}

		$this->assertSame( $expected, _wp_setup_config_requires_manual_file( $root . '/', $root . '/wp-content' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: string, 1: string[], 2: bool }>
	 */
	public function data_sites() {
		return array(
			'new site'                  => array( '/site', array( 'plugins/akismet', 'themes/twentytwenty' ), false ),
			'new site, language chosen' => array( '/site', array( 'plugins', 'languages/plugins', 'upgrade/nl_NL' ), false ),
			'new site in Docker'        => array( '/site', array( 'plugins', 'cache' ), false ),
			'new site in "upgrade"'     => array( '/upgrade/site', array( 'plugins' ), false ),
			'site with uploads'         => array( '/site', array( 'plugins', 'uploads' ), true ),
			'site with a plugin'        => array( '/site', array( 'plugins/example' ), true ),
			'site without plugins'      => array( '/site', array( 'themes' ), true ),
			'copy in wp-content'        => array( '/site/wp-content/backup', array( 'plugins' ), true ),
			'copy, other letter case'   => array( '/site/WP-Content/backup', array( 'plugins' ), true ),
			'unpacked update'           => array( '/content/upgrade/wordpress-7.3/wordpress', array( 'plugins' ), true ),
		);
	}

	/**
	 * @ticket 56141
	 */
	public function test_environment_variable_turns_the_check_off() {
		wp_mkdir_p( $this->temp_dir . '/wp-content/uploads' );
		putenv( 'WP_SETUP_CONFIG_ALWAYS_WRITE=1' );

		$this->assertFalse( _wp_setup_config_requires_manual_file( $this->temp_dir, $this->temp_dir . '/wp-content' ) );
	}
}
