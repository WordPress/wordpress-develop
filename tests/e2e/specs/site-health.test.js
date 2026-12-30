/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Site Health', () => {
	test( 'lists the results of direct and asynchronous tests', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		// The core tests make network requests, and their results depend on the environment.
		await muPlugin.write(
			'site-health-tests.php',
			`<?php
			add_filter(
				'site_status_tests',
				static function () {
					return array(
						'direct' => array(
							'e2e_direct' => array(
								'test' => static function () {
									return array(
										'test'        => 'e2e_direct',
										'label'       => 'Direct result',
										'description' => '',
										'status'      => 'critical',
									);
								},
							),
						),
						'async'  => array(
							'e2e_async' => array( 'test' => 'e2e-async' ),
						),
					);
				}
			);
			add_action(
				'wp_ajax_health-check-e2e-async',
				static function () {
					check_ajax_referer( 'health-check-site-status' );
					wp_send_json_success(
						array(
							'test'        => 'e2e_async',
							'label'       => 'Asynchronous result',
							'description' => '',
							'status'      => 'recommended',
						)
					);
				}
			);`
		);

		await admin.visitAdminPage( 'site-health.php' );

		await expect(
			page.getByRole( 'button', { name: 'Direct result' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Asynchronous result' } )
		).toBeVisible();
	} );
} );
