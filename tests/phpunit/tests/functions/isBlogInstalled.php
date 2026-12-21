<?php

/**
 * @since 6.1.0
 *
 * @group functions.php
 * @covers ::is_blog_installed
 */
class Tests_Functions_IsBlogInstalled extends WP_UnitTestCase {

	/**
	 * Tests the default return value of is_blog_installed().
	 *
	 * @ticket 54754
	 */
	public function test_is_blog_installed_should_return_true_by_default() {
		$this->assertTrue( is_blog_installed() );
	}

	/**
	 * Tests whether if is_blog_installed is set true in the cache.
	 *
	 * @ticket 54754
	 */
	public function test_is_blog_installed_cache() {
		/*
		 * Prime the cache with false.
		 * `is_blog_installed()` should still return true as it then looks at the value in the options table.
		 */
		wp_cache_set( 'is_blog_installed', false );
		$this->assertTrue( is_blog_installed(), 'A cached false should fall through to checking the installation state' );

		// Check the database fallback when siteurl is absent from alloptions.
		$options = wp_cache_get( 'alloptions', 'options' );
		unset( $options['siteurl'] );
		wp_cache_set( 'alloptions', $options, 'options' );
		wp_cache_set( 'is_blog_installed', false );
		$this->assertTrue( is_blog_installed() );
	}

	/**
	 * Tests that an existing table triggers an exception when the options lookup fails.
	 *
	 * @ticket 54754
	 */
	public function test_is_blog_installed_should_throw_when_a_table_exists_but_options_are_missing() {
		// Set cache.
		wp_cache_set( 'is_blog_installed', false );
		// Set siteurl to empty.
		$options            = wp_cache_get( 'alloptions', 'options' );
		$options['siteurl'] = '';
		wp_cache_set( 'alloptions', $options, 'options' );

		/**
		 * Now we have a broken blog set the cache to true
		 * And check the function shortcut works.
		 */
		wp_cache_set( 'is_blog_installed', true );
		$this->assertTrue( is_blog_installed(), 'Did not respect the cached value of true' );
		wp_cache_set( 'is_blog_installed', '' );

		// An existing table triggers an exception after the options lookup fails.
		global $wpdb;

		$original_suppress_errors = $wpdb->suppress_errors;
		$original_error           = $wpdb->error;

		$this->expectException( 'WPDieException' );
		try {
			is_blog_installed();
		} finally {
			$wpdb->suppress_errors( $original_suppress_errors );
			$wpdb->error = $original_error;
		}
	}
}
