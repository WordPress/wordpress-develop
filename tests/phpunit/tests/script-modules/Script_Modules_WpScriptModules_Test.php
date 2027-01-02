<?php
/**
 * Unit tests covering WP_Script_Modules functionality.
 *
 * @package WordPress
 * @subpackage Script Modules
 *
 * @since 6.5.0
 *
 * @group script-modules
 */
class Script_Modules_WpScriptModules_Test extends WP_UnitTestCase {

	protected ?WP_Script_Modules $original_script_modules;

	protected string $original_wp_version;

	protected ?WP_Scripts $original_wp_scripts;

	protected WP_Script_Modules $script_modules;

	/**
	 * Set up.
	 */
	public function set_up() {
		global $wp_script_modules, $wp_scripts, $wp_version;
		parent::set_up();
		$this->original_script_modules = $wp_script_modules;
		$this->original_wp_version     = $wp_version;
		$this->original_wp_scripts     = $wp_scripts ?? null;
		$wp_script_modules             = null;
		$this->script_modules          = wp_script_modules();

		$wp_scripts                  = new WP_Scripts();
		$wp_scripts->default_version = get_bloginfo( 'version' );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		parent::tear_down();
		global $wp_script_modules, $wp_scripts, $wp_version;
		$wp_script_modules = $this->original_script_modules;
		$wp_version        = $this->original_wp_version;
		$wp_scripts        = $this->original_wp_scripts;
	}

	/**
	 * Gets a list of the enqueued script modules.
	 *
	 * @return array Enqueued script module URLs, keyed by script module identifier.
	 */
	public function get_enqueued_script_modules(): array {
		$get_modules = function ( string $html, bool $in_footer ): array {
			$modules = array();
			$p       = new WP_HTML_Tag_Processor( $html );
			while ( $p->next_tag( array( 'tag' => 'SCRIPT' ) ) ) {
				$this->assertSame( 'module', $p->get_attribute( 'type' ) );
				$this->assertIsString( $p->get_attribute( 'id' ) );
				$this->assertIsString( $p->get_attribute( 'src' ) );
				$this->assertStringEndsWith( '-js-module', $p->get_attribute( 'id' ) );

				$id             = preg_replace( '/-js-module$/', '', (string) $p->get_attribute( 'id' ) );
				$fetchpriority  = $p->get_attribute( 'fetchpriority' );
				$modules[ $id ] = array_merge(
					array(
						'url'           => $p->get_attribute( 'src' ),
						'fetchpriority' => is_string( $fetchpriority ) ? $fetchpriority : 'auto',
						'in_footer'     => $in_footer,
					),
					...array_map(
						static function ( $attribute_name ) use ( $p ) {
							return array( $attribute_name => $p->get_attribute( $attribute_name ) );
						},
						$p->get_attribute_names_with_prefix( 'data-' )
					)
				);
			}
			return $modules;
		};

		$modules = array_merge(
			$get_modules( get_echo( array( $this->script_modules, 'print_head_enqueued_script_modules' ) ), false ),
			$get_modules( get_echo( array( $this->script_modules, 'print_enqueued_script_modules' ) ), true )
		);

		return $modules;
	}

	/**
	 * Gets the script modules listed in the import map.
	 *
	 * @return array<string, string> Import map entry URLs, keyed by script module identifier.
	 */
	public function get_import_map(): array {
		$p = new WP_HTML_Tag_Processor( get_echo( array( $this->script_modules, 'print_import_map' ) ) );
		if ( $p->next_tag( array( 'tag' => 'SCRIPT' ) ) ) {
			$this->assertSame( 'importmap', $p->get_attribute( 'type' ) );
			$this->assertSame( 'wp-importmap', $p->get_attribute( 'id' ) );
			$data = json_decode( $p->get_modifiable_text(), true );
			$this->assertIsArray( $data );
			$this->assertArrayHasKey( 'imports', $data );
			return $data['imports'];
		} else {
			return array();
		}
	}

	/**
	 * Gets a list of preloaded script modules.
	 *
	 * @return array Preloaded script module URLs, keyed by script module identifier.
	 */
	public function get_preloaded_script_modules(): array {
		$preloads = array();

		$p = new WP_HTML_Tag_Processor( get_echo( array( $this->script_modules, 'print_script_module_preloads' ) ) );
		while ( $p->next_tag( array( 'tag' => 'LINK' ) ) ) {
			$this->assertSame( 'modulepreload', $p->get_attribute( 'rel' ) );
			$this->assertIsString( $p->get_attribute( 'id' ) );
			$this->assertIsString( $p->get_attribute( 'href' ) );
			$this->assertStringEndsWith( '-js-modulepreload', $p->get_attribute( 'id' ) );

			$id              = preg_replace( '/-js-modulepreload$/', '', $p->get_attribute( 'id' ) );
			$fetchpriority   = $p->get_attribute( 'fetchpriority' );
			$preloads[ $id ] = array_merge(
				array(
					'url'           => $p->get_attribute( 'href' ),
					'fetchpriority' => is_string( $fetchpriority ) ? $fetchpriority : 'auto',
				),
				...array_map(
					static function ( $attribute_name ) use ( $p ) {
						return array( $attribute_name => $p->get_attribute( $attribute_name ) );
					},
					$p->get_attribute_names_with_prefix( 'data-' )
				)
			);
		}

		return $preloads;
	}

	/**
	 * Test wp_script_modules().
	 *
	 * @covers ::wp_script_modules()
	 */
	public function test_wp_script_modules() {
		$this->assertSame( $this->script_modules, wp_script_modules() );
	}

	/**
	 * Test wp_register_script_module() with empty ID.
	 *
	 * @ticket 63486
	 *
	 * @expectedIncorrectUsage WP_Script_Modules::register
	 *
	 * @covers ::wp_register_script_module
	 * @covers WP_Script_Modules::register
	 */
	public function test_register_with_empty_id() {
		wp_register_script_module( '', '/null-and-void.js' );
		$this->assertArrayNotHasKey( '', $this->get_registered_script_modules( wp_script_modules() ) );
	}

	/**
	 * Test wp_enqueue_script_module() with empty ID.
	 *
	 * @ticket 63486
	 *
	 * @expectedIncorrectUsage WP_Script_Modules::enqueue
	 *
	 * @covers ::wp_enqueue_script_module
	 * @covers WP_Script_Modules::enqueue
	 */
	public function test_enqueue_with_empty_id() {
		wp_enqueue_script_module( '', '/null-and-void.js' );
		$this->assertArrayNotHasKey( '', $this->get_registered_script_modules( wp_script_modules() ) );
		$this->assertNotContains( '', wp_script_modules()->get_queue() );
	}

	/**
	 * Tests various ways of registering, enqueueing, dequeuing, and deregistering a script module.
	 *
	 * This ensures that the global function aliases pass all the same parameters as the class methods.
	 *
	 * @ticket 56313
	 * @ticket 63486
	 *
	 * @dataProvider data_test_register_and_enqueue_script_module
	 *
	 * @covers ::wp_register_script_module()
	 * @covers WP_Script_Modules::register()
	 * @covers ::wp_enqueue_script_module()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers ::wp_dequeue_script_module()
	 * @covers WP_Script_Modules::dequeue()
	 * @covers ::wp_deregister_script_module()
	 * @covers WP_Script_Modules::deregister()
	 * @covers WP_Script_Modules::get_queue()
	 * @covers WP_Script_Modules::get_marked_for_enqueue()
	 * @covers WP_Script_Modules::set_fetchpriority()
	 * @covers WP_Script_Modules::print_head_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_import_map()
	 * @covers WP_Script_Modules::print_script_module_preloads()
	 */
	public function test_comprehensive_methods( bool $use_global_function, bool $only_enqueue ) {
		global $wp_version;
		$wp_version = '99.9.9';

		$register = static function ( ...$args ) use ( $use_global_function ) {
			if ( $use_global_function ) {
				wp_register_script_module( ...$args );
			} else {
				wp_script_modules()->register( ...$args );
			}
		};

		$reflection_class       = new ReflectionClass( wp_script_modules() );
		$get_marked_for_enqueue = $reflection_class->getMethod( 'get_marked_for_enqueue' );
		$get_dependencies       = $reflection_class->getMethod( 'get_dependencies' );
		if ( PHP_VERSION_ID < 80100 ) {
			$get_marked_for_enqueue->setAccessible( true );
			$get_dependencies->setAccessible( true );
		}

		$register_and_enqueue = static function ( ...$args ) use ( $use_global_function, $only_enqueue ) {
			if ( $use_global_function ) {
				if ( $only_enqueue ) {
					wp_enqueue_script_module( ...$args );
				} else {
					wp_register_script_module( ...$args );
					wp_enqueue_script_module( $args[0] );
				}
			} else {
				if ( $only_enqueue ) {
					wp_script_modules()->enqueue( ...$args );
				} else {
					wp_script_modules()->register( ...$args );
					wp_script_modules()->enqueue( $args[0] );
				}
			}
		};

		// Minimal args.
		$register_and_enqueue( 'a', '/a.js' );
		$this->assertSame( array( 'a' ), wp_script_modules()->get_queue(), 'Expected queue to match.' );
		$marked_for_enqueue = $get_marked_for_enqueue->invoke( wp_script_modules() );
		$this->assertSame( wp_script_modules()->get_queue(), array_keys( $marked_for_enqueue ), 'Expected get_queue() to match keys returned by get_marked_for_enqueue().' );
		$this->assertIsArray( $marked_for_enqueue['a'], 'Expected script module "a" to have an array entry.' );
		$this->assertSame( '/a.js', $marked_for_enqueue['a']['src'], 'Expected script module "a" to have the given src.' );
		$this->assertSame( array(), $get_dependencies->invoke( wp_script_modules(), array( 'a' ) ) );

		// One Dependency.
		$register( 'b-dep', '/b-dep.js' );
		$register_and_enqueue( 'b', '/b.js', array( 'b-dep' ) );
		$this->assertTrue( wp_script_modules()->set_fetchpriority( 'b', 'low' ) );
		$this->assertSame( array( 'a', 'b' ), wp_script_modules()->get_queue() );
		$this->assertSame(
			array(
				'b-dep' => array(
					'src'           => '/b-dep.js',
					'version'       => false,
					'dependencies'  => array(),
					'in_footer'     => false,
					'fetchpriority' => 'auto',
				),
			),
			$get_dependencies->invoke( wp_script_modules(), array( 'b' ) )
		);

		// Two dependencies with different formats and a false version.
		$register( 'c-dep', '/c-static.js', array(), false, array( 'fetchpriority' => 'low' ) );
		$register( 'c-static-dep', '/c-static-dep.js', array(), false, array( 'fetchpriority' => 'high' ) );
		$register_and_enqueue(
			'c',
			'/c.js',
			array(
				'c-dep',
				array(
					'id'     => 'c-static-dep',
					'import' => 'static',
				),
			),
			false
		);
		$this->assertSame( array( 'a', 'b', 'c' ), wp_script_modules()->get_queue() );

		// Two dependencies, one imported statically and the other dynamically, with a null version.
		$register( 'd-static-dep', '/d-static-dep.js', array(), false, array( 'fetchpriority' => 'auto' ) );
		$register( 'd-dynamic-dep', '/d-dynamic-dep.js', array(), false, array( 'fetchpriority' => 'high' ) ); // Because this is a dynamic import dependency, the fetchpriority will not be reflected in the markup since no SCRIPT tag and no preload LINK are printed, and the importmap SCRIPT does not support designating a priority.
		$register_and_enqueue(
			'd',
			'/d.js',
			array(
				array(
					'id'     => 'd-static-dep',
					'import' => 'static',
				),
				array(
					'id'     => 'd-dynamic-dep',
					'import' => 'dynamic',
				),
			),
			null
		);
		$this->assertSame( array( 'a', 'b', 'c', 'd' ), wp_script_modules()->get_queue() );

		// No dependencies, with a string version version.
		$register_and_enqueue(
			'e',
			'/e.js',
			array(),
			'1.0.0'
		);
		$this->assertSame( array( 'a', 'b', 'c', 'd', 'e' ), wp_script_modules()->get_queue() );

		// No dependencies, with a string version and fetch priority.
		$register_and_enqueue(
			'f',
			'/f.js',
			array(),
			'2.0.0',
			array( 'fetchpriority' => 'auto' )
		);
		$this->assertSame( array( 'a', 'b', 'c', 'd', 'e', 'f' ), wp_script_modules()->get_queue() );

		// No dependencies, with a string version and fetch priority of low.
		$register_and_enqueue(
			'g',
			'/g.js',
			array(),
			'2.0.0',
			array( 'fetchpriority' => 'low' )
		);
		$this->assertSame( array( 'a', 'b', 'c', 'd', 'e', 'f', 'g' ), wp_script_modules()->get_queue() );

		// No dependencies, with a string version and fetch priority of high.
		$register_and_enqueue(
			'h',
			'/h.js',
			array(),
			'3.0.0',
			array( 'fetchpriority' => 'high' )
		);
		$this->assertSame( array( 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h' ), wp_script_modules()->get_queue() );

		// Register and enqueue something which we'll dequeue right away.
		$register_and_enqueue(
			'i',
			'/i.js',
			array(),
			'3.0.0'
		);
		$this->assertSame( array( 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i' ), wp_script_modules()->get_queue() );

		// Register and enqueue something which we'll deregister right away.
		$register_and_enqueue(
			'j',
			'/j.js',
			array(),
			'3.0.0'
		);
		$this->assertSame( array( 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j' ), wp_script_modules()->get_queue() );

		// Make sure unregister functions work.
		$deregister_id = 'j';
		$this->assertArrayHasKey( 'j', $this->get_registered_script_modules( $this->script_modules ) );
		if ( $use_global_function ) {
			wp_deregister_script_module( $deregister_id );
		} else {
			wp_script_modules()->deregister( $deregister_id );
		}
		$this->assertArrayNotHasKey( 'j', $this->get_registered_script_modules( $this->script_modules ) );
		$this->assertSame( array( 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i' ), wp_script_modules()->get_queue() );

		// Make sure dequeue functions work.
		$dequeue_id = 'i';
		$this->assertArrayHasKey( 'i', $this->get_registered_script_modules( $this->script_modules ) );
		if ( $use_global_function ) {
			wp_dequeue_script_module( $dequeue_id );
		} else {
			wp_script_modules()->dequeue( $dequeue_id );
		}
		$this->assertArrayHasKey( 'i', $this->get_registered_script_modules( $this->script_modules ) );
		$this->assertSame( array( 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h' ), wp_script_modules()->get_queue() );

		$actual = array(
			'preload_links' => $this->get_preloaded_script_modules(),
			'script_tags'   => $this->get_enqueued_script_modules(),
			'import_map'    => $this->get_import_map(),
		);

		$this->assertSame(
			array(
				'preload_links' => array(
					'b-dep'        => array(
						'url'           => '/b-dep.js?ver=99.9.9',
						'fetchpriority' => 'low', // Propagates from 'b'.
					),
					'c-dep'        => array(
						'url'                   => '/c-static.js?ver=99.9.9',
						'fetchpriority'         => 'auto', // Not 'low' because the dependent script 'c' has a fetchpriority of 'auto'.
						'data-wp-fetchpriority' => 'low',
					),
					'c-static-dep' => array(
						'url'                   => '/c-static-dep.js?ver=99.9.9',
						'fetchpriority'         => 'auto', // Propagated from 'c'.
						'data-wp-fetchpriority' => 'high',
					),
					'd-static-dep' => array(
						'url'           => '/d-static-dep.js?ver=99.9.9',
						'fetchpriority' => 'auto',
					),
				),
				'script_tags'   => array(
					'a' => array(
						'url'           => '/a.js?ver=99.9.9',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
					'b' => array(
						'url'           => '/b.js?ver=99.9.9',
						'fetchpriority' => 'low',
						'in_footer'     => false,
					),
					'c' => array(
						'url'           => '/c.js?ver=99.9.9',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
					'd' => array(
						'url'           => '/d.js',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
					'e' => array(
						'url'           => '/e.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
					'f' => array(
						'url'           => '/f.js?ver=2.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
					'g' => array(
						'url'           => '/g.js?ver=2.0.0',
						'fetchpriority' => 'low',
						'in_footer'     => false,
					),
					'h' => array(
						'url'           => '/h.js?ver=3.0.0',
						'fetchpriority' => 'high',
						'in_footer'     => false,
					),
				),
				'import_map'    => array(
					'b-dep'         => '/b-dep.js?ver=99.9.9',
					'c-dep'         => '/c-static.js?ver=99.9.9',
					'c-static-dep'  => '/c-static-dep.js?ver=99.9.9',
					'd-static-dep'  => '/d-static-dep.js?ver=99.9.9',
					'd-dynamic-dep' => '/d-dynamic-dep.js?ver=99.9.9',
				),
			),
			$actual,
			"Snapshot:\n" . var_export( $actual, true )
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ use_global_function: bool, only_enqueue: bool }>
	 */
	public static function data_test_register_and_enqueue_script_module(): array {
		$data = array();

		foreach ( array( true, false ) as $use_global_function ) {
			foreach ( array( true, false ) as $only_enqueue ) {
				$test_case = compact( 'use_global_function', 'only_enqueue' );
				$key_parts = array();
				foreach ( $test_case as $param_name => $param_value ) {
					$key_parts[] = sprintf( '%s_%s', $param_name, json_encode( $param_value ) );
				}
				$data[ implode( '_', $key_parts ) ] = $test_case;
			}
		}

		return $data;
	}

	/**
	 * Tests that a script module gets enqueued correctly after being registered.
	 *
	 * @ticket 56313
	 * @ticket 63486
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_head_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_enqueued_script_modules()
	 * @covers WP_Script_Modules::set_fetchpriority()
	 * @covers WP_Script_Modules::set_in_footer()
	 */
	public function test_wp_enqueue_script_module() {
		$this->script_modules->register( 'foo', '/foo.js' );
		$this->script_modules->register(
			'bar',
			'/bar.js',
			array(),
			false,
			array(
				'fetchpriority' => 'high',
				'in_footer'     => true,
			)
		);
		$this->script_modules->register( 'baz', '/baz.js' );
		$this->assertTrue( $this->script_modules->set_fetchpriority( 'baz', 'low' ) );
		$this->assertTrue( $this->script_modules->set_in_footer( 'baz', true ) );
		$this->script_modules->enqueue( 'foo' );
		$this->script_modules->enqueue( 'bar' );
		$this->script_modules->enqueue( 'baz' );

		$enqueued_script_modules = $this->get_enqueued_script_modules();

		$this->assertCount( 3, $enqueued_script_modules );
		$this->assertStringStartsWith( '/foo.js', $enqueued_script_modules['foo']['url'] );
		$this->assertSame( 'auto', $enqueued_script_modules['foo']['fetchpriority'] );
		$this->assertFalse( $enqueued_script_modules['foo']['in_footer'] );
		$this->assertStringStartsWith( '/bar.js', $enqueued_script_modules['bar']['url'] );
		$this->assertSame( 'high', $enqueued_script_modules['bar']['fetchpriority'] );
		$this->assertTrue( $enqueued_script_modules['bar']['in_footer'] );
		$this->assertStringStartsWith( '/baz.js', $enqueued_script_modules['baz']['url'] );
		$this->assertSame( 'low', $enqueued_script_modules['baz']['fetchpriority'] );
		$this->assertTrue( $enqueued_script_modules['baz']['in_footer'] );
	}

	/**
	 * Tests that no script is printed for a script without a src.
	 *
	 * @ticket 63486
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_head_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_enqueued_script_modules()
	 * @covers WP_Script_Modules::get_src()
	 */
	public function test_wp_enqueue_script_module_with_empty_src() {
		wp_enqueue_script_module( 'with-src', '/src.js', array(), null );
		wp_register_script_module( 'without-src', '' );
		wp_register_script_module( 'without-src-but-filtered', '' );
		wp_enqueue_script_module( 'without-src' );
		wp_enqueue_script_module( 'without-src-but-filtered' );
		$this->assertSame( array( 'with-src', 'without-src', 'without-src-but-filtered' ), wp_script_modules()->get_queue() );
		add_filter(
			'script_module_loader_src',
			static function ( $src, $id ) {
				if ( 'without-src-but-filtered' === $id ) {
					$src = '/was-empty-but-added-via-filter.js';
				}
				return $src;
			},
			10,
			2
		);
		$actual   = get_echo( array( wp_script_modules(), 'print_enqueued_script_modules' ) );
		$expected = <<<'HTML'
<script type="module" src="/src.js" id="with-src-js-module"></script>
<script type="module" src="/was-empty-but-added-via-filter.js" id="without-src-but-filtered-js-module"></script>

HTML;
		$this->assertEqualHTML(
			$expected,
			$actual,
			'<body>',
			'Expected only one SCRIPT tag to be printed.'
		);
	}

	/**
	* Tests that a script module can be dequeued after being enqueued.
	*
	* @ticket 56313
	* @ticket 63486
	*
	* @covers WP_Script_Modules::register()
	* @covers WP_Script_Modules::enqueue()
	* @covers WP_Script_Modules::dequeue()
	* @covers WP_Script_Modules::print_head_enqueued_script_modules()
	* @covers WP_Script_Modules::print_enqueued_script_modules()
	*/
	public function test_wp_dequeue_script_module() {
		$this->script_modules->register( 'foo', '/foo.js' );
		$this->script_modules->register( 'bar', '/bar.js' );
		$this->script_modules->enqueue( 'foo' );
		$this->script_modules->enqueue( 'bar' );
		$this->script_modules->dequeue( 'foo' ); // Dequeued.

		$enqueued_script_modules = $this->get_enqueued_script_modules();

		$this->assertCount( 1, $enqueued_script_modules );
		$this->assertArrayNotHasKey( 'foo', $enqueued_script_modules );
		$this->assertArrayHasKey( 'bar', $enqueued_script_modules );
	}


	/**
	 * Tests that a script module can be deregistered
	 * after being enqueued, and that will be removed
	 * from the enqueue list too.
	 *
	 * @ticket 60463
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::deregister()
	 * @covers WP_Script_Modules::get_enqueued_script_modules()
	 */
	public function test_wp_deregister_script_module() {
		$this->script_modules->register( 'foo', '/foo.js' );
		$this->script_modules->register( 'bar', '/bar.js' );
		$this->script_modules->enqueue( 'foo' );
		$this->script_modules->enqueue( 'bar' );
		$this->script_modules->deregister( 'foo' ); // Dequeued.

		$enqueued_script_modules = $this->get_enqueued_script_modules();

		$this->assertCount( 1, $enqueued_script_modules );
		$this->assertArrayNotHasKey( 'foo', $enqueued_script_modules );
		$this->assertArrayHasKey( 'bar', $enqueued_script_modules );
	}

	/**
	 * Tests that a script module is not deregistered
	 * if it has not been registered before, causing
	 * no errors.
	 *
	 * @ticket 60463
	 *
	 * @covers WP_Script_Modules::deregister()
	 * @covers WP_Script_Modules::get_enqueued_script_modules()
	 */
	public function test_wp_deregister_unexistent_script_module() {
		$this->script_modules->deregister( 'unexistent' );
		$enqueued_script_modules = $this->get_enqueued_script_modules();

		$this->assertCount( 0, $enqueued_script_modules );
		$this->assertArrayNotHasKey( 'unexistent', $enqueued_script_modules );
	}

	/**
	 * Tests that a script module is not deregistered
	 * if it has been deregistered previously, causing
	 * no errors.
	 *
	 * @ticket 60463
	 *
	 * @covers WP_Script_Modules::get_enqueued_script_modules()
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::deregister()
	 * @covers WP_Script_Modules::enqueue()
	 */
	public function test_wp_deregister_already_deregistered_script_module() {
		$this->script_modules->register( 'foo', '/foo.js' );
		$this->script_modules->enqueue( 'foo' );
		$this->script_modules->deregister( 'foo' ); // Dequeued.
		$enqueued_script_modules = $this->get_enqueued_script_modules();

		$this->assertCount( 0, $enqueued_script_modules );
		$this->assertArrayNotHasKey( 'foo', $enqueued_script_modules );

		$this->script_modules->deregister( 'foo' ); // Dequeued.
		$enqueued_script_modules = $this->get_enqueued_script_modules();

		$this->assertCount( 0, $enqueued_script_modules );
		$this->assertArrayNotHasKey( 'foo', $enqueued_script_modules );
	}

	/**
	* Tests that a script module can be enqueued before it is registered, and will
	* be handled correctly once registered.
	*
	* @ticket 56313
	* @ticket 63486
	*
	* @covers WP_Script_Modules::register()
	* @covers WP_Script_Modules::enqueue()
	* @covers WP_Script_Modules::print_head_enqueued_script_modules()
	* @covers WP_Script_Modules::print_enqueued_script_modules()
	*/
	public function test_wp_enqueue_script_module_works_before_register() {
		$this->script_modules->enqueue( 'foo' );
		$this->script_modules->register( 'foo', '/foo.js' );
		$this->script_modules->enqueue( 'bar' ); // Not registered.

		$enqueued_script_modules = $this->get_enqueued_script_modules();

		$this->assertCount( 1, $enqueued_script_modules );
		$this->assertStringStartsWith( '/foo.js', $enqueued_script_modules['foo']['url'] );
		$this->assertSame( 'auto', $enqueued_script_modules['foo']['fetchpriority'] );
		$this->assertArrayNotHasKey( 'bar', $enqueued_script_modules );
	}

	/**
	 * Tests that a script module can be dequeued before it is registered and
	 * ensures that it is not enqueued after registration.
	 *
	 * @ticket 56313
	 * @ticket 63486
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::dequeue()
	 * @covers WP_Script_Modules::print_head_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_enqueued_script_modules()
	 */
	public function test_wp_dequeue_script_module_works_before_register() {
		$this->script_modules->enqueue( 'foo' );
		$this->script_modules->enqueue( 'bar' );
		$this->script_modules->dequeue( 'foo' );
		$this->script_modules->register( 'foo', '/foo.js' );
		$this->script_modules->register( 'bar', '/bar.js' );

		$enqueued_script_modules = $this->get_enqueued_script_modules();

		$this->assertCount( 1, $enqueued_script_modules );
		$this->assertArrayNotHasKey( 'foo', $enqueued_script_modules );
		$this->assertArrayHasKey( 'bar', $enqueued_script_modules );
	}

	/**
	 * Tests that dependencies for a registered module are added to the import map
	 * when the script module is enqueued.
	 *
	 * @ticket 56313
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_import_map()
	 */
	public function test_wp_import_map_dependencies() {
		$this->script_modules->register( 'foo', '/foo.js', array( 'dep' ) );
		$this->script_modules->register( 'dep', '/dep.js' );
		$this->script_modules->register( 'no-dep', '/no-dep.js' );
		$this->script_modules->enqueue( 'foo' );

		$import_map = $this->get_import_map();

		$this->assertCount( 1, $import_map );
		$this->assertStringStartsWith( '/dep.js', $import_map['dep'] );
		$this->assertArrayNotHasKey( 'no-dep', $import_map );
	}

	/**
	 * Tests that dependencies are not duplicated in the import map when multiple
	 * script modules require the same dependency.
	 *
	 * @ticket 56313
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_import_map()
	 */
	public function test_wp_import_map_no_duplicate_dependencies() {
		$this->script_modules->register( 'foo', '/foo.js', array( 'dep' ) );
		$this->script_modules->register( 'bar', '/bar.js', array( 'dep' ) );
		$this->script_modules->register( 'dep', '/dep.js' );
		$this->script_modules->enqueue( 'foo' );
		$this->script_modules->enqueue( 'bar' );

		$import_map = $this->get_import_map();

		$this->assertCount( 1, $import_map );
		$this->assertStringStartsWith( '/dep.js', $import_map['dep'] );
	}

	/**
	 * Tests that all recursive dependencies (both static and dynamic) are
	 * included in the import map.
	 *
	 * @ticket 56313
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_import_map()
	 */
	public function test_wp_import_map_recursive_dependencies() {
		$this->script_modules->register(
			'foo',
			'/foo.js',
			array(
				'static-dep',
				array(
					'id'     => 'dynamic-dep',
					'import' => 'dynamic',
				),
			)
		);
		$this->script_modules->register(
			'static-dep',
			'/static-dep.js',
			array(
				array(
					'id'     => 'nested-static-dep',
					'import' => 'static',
				),
				array(
					'id'     => 'nested-dynamic-dep',
					'import' => 'dynamic',
				),
			)
		);
		$this->script_modules->register( 'dynamic-dep', '/dynamic-dep.js' );
		$this->script_modules->register( 'nested-static-dep', '/nested-static-dep.js' );
		$this->script_modules->register( 'nested-dynamic-dep', '/nested-dynamic-dep.js' );
		$this->script_modules->register( 'no-dep', '/no-dep.js' );
		$this->script_modules->enqueue( 'foo' );

		$import_map = $this->get_import_map();

		$this->assertStringStartsWith( '/static-dep.js', $import_map['static-dep'] );
		$this->assertStringStartsWith( '/dynamic-dep.js', $import_map['dynamic-dep'] );
		$this->assertStringStartsWith( '/nested-static-dep.js', $import_map['nested-static-dep'] );
		$this->assertStringStartsWith( '/nested-dynamic-dep.js', $import_map['nested-dynamic-dep'] );
		$this->assertArrayNotHasKey( 'no-dep', $import_map );
	}

	/**
	 * Tests that the import map is not printed at all if there are no
	 * dependencies.
	 *
	 * @ticket 56313
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_import_map()
	 */
	public function test_wp_import_map_doesnt_print_if_no_dependencies() {
		$this->script_modules->register( 'foo', '/foo.js' ); // No deps.
		$this->script_modules->enqueue( 'foo' );

		$import_map_markup = get_echo( array( $this->script_modules, 'print_import_map' ) );

		$this->assertEmpty( $import_map_markup );
	}

	/**
	 * Tests that only static dependencies are preloaded and dynamic ones are
	 * excluded.
	 *
	 * @ticket 56313
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_script_module_preloads()
	 */
	public function test_wp_enqueue_preloaded_static_dependencies() {
		$this->script_modules->register(
			'foo',
			'/foo.js',
			array(
				'static-dep',
				array(
					'id'     => 'dynamic-dep',
					'import' => 'dynamic',
				),
			)
			// Note: The default fetchpriority=auto is upgraded to high because the dependent script module 'static-dep' has a high fetch priority.
		);
		$this->script_modules->register(
			'static-dep',
			'/static-dep.js',
			array(
				array(
					'id'     => 'nested-static-dep',
					'import' => 'static',
				),
				array(
					'id'     => 'nested-dynamic-dep',
					'import' => 'dynamic',
				),
			),
			false,
			array( 'fetchpriority' => 'high' )
		);
		$this->script_modules->register( 'dynamic-dep', '/dynamic-dep.js' );
		$this->script_modules->register( 'nested-static-dep', '/nested-static-dep.js' );
		$this->script_modules->register( 'nested-dynamic-dep', '/nested-dynamic-dep.js' );
		$this->script_modules->register( 'no-dep', '/no-dep.js' );
		$this->script_modules->enqueue( 'foo' );

		$preloaded_script_modules = $this->get_preloaded_script_modules();

		$this->assertCount( 2, $preloaded_script_modules );
		$this->assertStringStartsWith( '/static-dep.js', $preloaded_script_modules['static-dep']['url'] );
		$this->assertSame( 'auto', $preloaded_script_modules['static-dep']['fetchpriority'] ); // Not 'high'
		$this->assertStringStartsWith( '/nested-static-dep.js', $preloaded_script_modules['nested-static-dep']['url'] );
		$this->assertSame( 'auto', $preloaded_script_modules['nested-static-dep']['fetchpriority'] ); // Auto because the enqueued script foo has the fetchpriority of auto.
		$this->assertArrayNotHasKey( 'dynamic-dep', $preloaded_script_modules );
		$this->assertArrayNotHasKey( 'nested-dynamic-dep', $preloaded_script_modules );
		$this->assertArrayNotHasKey( 'no-dep', $preloaded_script_modules );
	}

	/**
	 * Tests that static dependencies of dynamic dependencies are not preloaded.
	 *
	 * @ticket 56313
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_script_module_preloads()
	 */
	public function test_wp_dont_preload_static_dependencies_of_dynamic_dependencies() {
		$this->script_modules->register(
			'foo',
			'/foo.js',
			array(
				'static-dep',
				array(
					'id'     => 'dynamic-dep',
					'import' => 'dynamic',
				),
			)
		);
		$this->script_modules->register( 'static-dep', '/static-dep.js' );
		$this->script_modules->register( 'dynamic-dep', '/dynamic-dep.js', array( 'nested-static-dep' ) );
		$this->script_modules->register( 'nested-static-dep', '/nested-static-dep.js' );
		$this->script_modules->register( 'no-dep', '/no-dep.js' );
		$this->script_modules->enqueue( 'foo' );

		$preloaded_script_modules = $this->get_preloaded_script_modules();

		$this->assertCount( 1, $preloaded_script_modules );
		$this->assertStringStartsWith( '/static-dep.js', $preloaded_script_modules['static-dep']['url'] );
		$this->assertSame( 'auto', $preloaded_script_modules['static-dep']['fetchpriority'] );
		$this->assertArrayNotHasKey( 'dynamic-dep', $preloaded_script_modules );
		$this->assertArrayNotHasKey( 'nested-dynamic-dep', $preloaded_script_modules );
		$this->assertArrayNotHasKey( 'no-dep', $preloaded_script_modules );
	}

	/**
	 * Tests that preloaded dependencies don't include enqueued script modules.
	 *
	 * @ticket 56313
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_script_module_preloads()
	 */
	public function test_wp_preloaded_dependencies_filter_enqueued_script_modules() {
		$this->script_modules->register(
			'foo',
			'/foo.js',
			array(
				'dep',
				'enqueued-dep',
			)
		);
		$this->script_modules->register( 'dep', '/dep.js' );
		$this->script_modules->register( 'enqueued-dep', '/enqueued-dep.js' );
		$this->script_modules->enqueue( 'foo' );
		$this->script_modules->enqueue( 'enqueued-dep' ); // Not preloaded.

		$preloaded_script_modules = $this->get_preloaded_script_modules();

		$this->assertCount( 1, $preloaded_script_modules );
		$this->assertArrayHasKey( 'dep', $preloaded_script_modules );
		$this->assertArrayNotHasKey( 'enqueued-dep', $preloaded_script_modules );
	}

	/**
	 * Tests that enqueued script modules with dependants correctly add both the
	 * script module and its dependencies to the import map.
	 *
	 * @ticket 56313
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_import_map()
	 */
	public function test_wp_enqueued_script_modules_with_dependants_add_import_map() {
		$this->script_modules->register(
			'foo',
			'/foo.js',
			array(
				'dep',
				'enqueued-dep',
			)
		);
		$this->script_modules->register( 'dep', '/dep.js' );
		$this->script_modules->register( 'enqueued-dep', '/enqueued-dep.js' );
		$this->script_modules->enqueue( 'foo' );
		$this->script_modules->enqueue( 'enqueued-dep' ); // Also in the import map.

		$import_map = $this->get_import_map();

		$this->assertCount( 2, $import_map );
		$this->assertArrayHasKey( 'dep', $import_map );
		$this->assertArrayHasKey( 'enqueued-dep', $import_map );
	}

	/**
	 * Tests the functionality of the `get_src` method to ensure
	 * proper URLs with version strings are returned.
	 *
	 * @ticket 56313
	 *
	 * @covers WP_Script_Modules::get_src()
	 */
	public function test_get_src() {
		$get_src = new ReflectionMethod( $this->script_modules, 'get_src' );
		if ( PHP_VERSION_ID < 80100 ) {
			$get_src->setAccessible( true );
		}

		$this->script_modules->register(
			'module_with_version',
			'http://example.com/module.js',
			array(),
			'1.0'
		);

		$result = $get_src->invoke( $this->script_modules, 'module_with_version' );
		$this->assertSame( 'http://example.com/module.js?ver=1.0', $result );

		$this->script_modules->register(
			'module_without_version',
			'http://example.com/module.js',
			array(),
			null
		);

		$result = $get_src->invoke( $this->script_modules, 'module_without_version' );
		$this->assertSame( 'http://example.com/module.js', $result );

		$this->script_modules->register(
			'module_with_wp_version',
			'http://example.com/module.js',
			array(),
			false
		);

		$result = $get_src->invoke( $this->script_modules, 'module_with_wp_version' );
		$this->assertSame( 'http://example.com/module.js?ver=' . get_bloginfo( 'version' ), $result );

		$this->script_modules->register(
			'module_with_existing_query_string',
			'http://example.com/module.js?foo=bar',
			array(),
			'1.0'
		);

		$result = $get_src->invoke( $this->script_modules, 'module_with_existing_query_string' );
		$this->assertSame( 'http://example.com/module.js?foo=bar&ver=1.0', $result );

		// Filter the version to include the ID in the final URL, to test the filter, this should affect the tests below.
		add_filter(
			'script_module_loader_src',
			function ( $src, $id ) {
				return add_query_arg( 'script_module_id', urlencode( $id ), $src );
			},
			10,
			2
		);

		$result = $get_src->invoke( $this->script_modules, 'module_without_version' );
		$this->assertSame( 'http://example.com/module.js?script_module_id=module_without_version', $result );

		$result = $get_src->invoke( $this->script_modules, 'module_with_existing_query_string' );
		$this->assertSame( 'http://example.com/module.js?foo=bar&ver=1.0&script_module_id=module_with_existing_query_string', $result );
	}

	/**
	 * Tests that the correct version is propagated to the import map, enqueued
	 * script modules and preloaded script modules.
	 *
	 * @ticket 56313
	 * @ticket 63486
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_head_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_import_map()
	 * @covers WP_Script_Modules::print_script_module_preloads()
	 * @covers WP_Script_Modules::get_version_query_string()
	 */
	public function test_version_is_propagated_correctly() {
		$this->script_modules->register(
			'foo',
			'/foo.js',
			array(
				'dep',
			),
			'1.0',
			array( 'fetchpriority' => 'auto' )
		);
		$this->script_modules->register( 'dep', '/dep.js', array(), '2.0', array( 'fetchpriority' => 'high' ) );
		$this->script_modules->enqueue( 'foo' );

		$enqueued_script_modules = $this->get_enqueued_script_modules();
		$this->assertSame( '/foo.js?ver=1.0', $enqueued_script_modules['foo']['url'] );
		$this->assertSame( 'auto', $enqueued_script_modules['foo']['fetchpriority'] );

		$import_map = $this->get_import_map();
		$this->assertSame( '/dep.js?ver=2.0', $import_map['dep'] );

		$preloaded_script_modules = $this->get_preloaded_script_modules();
		$this->assertSame( '/dep.js?ver=2.0', $preloaded_script_modules['dep']['url'] );
		$this->assertSame( 'auto', $preloaded_script_modules['dep']['fetchpriority'] ); // Because 'foo' has a priority of 'auto'.
	}

	/**
	 * Tests that a script module is not registered when calling enqueue without a
	 * valid src.
	 *
	 * @ticket 56313
	 * @ticket 63486
	 *
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_head_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_enqueued_script_modules()
	 */
	public function test_wp_enqueue_script_module_doesnt_register_without_a_valid_src() {
		$this->script_modules->enqueue( 'foo' );

		$enqueued_script_modules = $this->get_enqueued_script_modules();

		$this->assertCount( 0, $enqueued_script_modules );
		$this->assertArrayNotHasKey( 'foo', $enqueued_script_modules );
	}

	/**
	 * Tests that a script module is registered when calling enqueue with a valid
	 * src.
	 *
	 * @ticket 56313
	 * @ticket 63486
	 *
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_head_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_enqueued_script_modules()
	 */
	public function test_wp_enqueue_script_module_registers_with_valid_src() {
		$this->script_modules->enqueue( 'foo', '/foo.js' );

		$enqueued_script_modules = $this->get_enqueued_script_modules();

		$this->assertCount( 1, $enqueued_script_modules );
		$this->assertStringStartsWith( '/foo.js', $enqueued_script_modules['foo']['url'] );
		$this->assertSame( 'auto', $enqueued_script_modules['foo']['fetchpriority'] );
	}

	/**
	 * Tests that a script module is registered when calling enqueue with a valid
	 * src the second time.
	 *
	 * @ticket 56313
	 * @ticket 63486
	 *
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_head_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_enqueued_script_modules()
	 */
	public function test_wp_enqueue_script_module_registers_with_valid_src_the_second_time() {
		$this->script_modules->enqueue( 'foo' ); // Not valid src.

		$enqueued_script_modules = $this->get_enqueued_script_modules();

		$this->assertCount( 0, $enqueued_script_modules );
		$this->assertArrayNotHasKey( 'foo', $enqueued_script_modules );

		$this->script_modules->enqueue( 'foo', '/foo.js' ); // Valid src.

		$enqueued_script_modules = $this->get_enqueued_script_modules();

		$this->assertCount( 1, $enqueued_script_modules );
		$this->assertStringStartsWith( '/foo.js', $enqueued_script_modules['foo']['url'] );
		$this->assertSame( 'auto', $enqueued_script_modules['foo']['fetchpriority'] );
	}

	/**
	 * Tests that a script module is registered with all the params when calling
	 * enqueue.
	 *
	 * @ticket 56313
	 * @ticket 63486
	 *
	 * @covers WP_Script_Modules::register()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers WP_Script_Modules::print_head_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_import_map()
	 */
	public function test_wp_enqueue_script_module_registers_all_params() {
		$this->script_modules->enqueue( 'foo', '/foo.js', array( 'dep' ), '1.0', array( 'fetchpriority' => 'low' ) );
		$this->script_modules->register( 'dep', '/dep.js' );

		$enqueued_script_modules = $this->get_enqueued_script_modules();
		$import_map              = $this->get_import_map();

		$this->assertCount( 1, $enqueued_script_modules );
		$this->assertSame( '/foo.js?ver=1.0', $enqueued_script_modules['foo']['url'] );
		$this->assertSame( 'low', $enqueued_script_modules['foo']['fetchpriority'] );
		$this->assertCount( 1, $import_map );
		$this->assertStringStartsWith( '/dep.js', $import_map['dep'] );
	}

	/**
	 * @ticket 61510
	 */
	public function test_print_script_module_data_prints_enqueued_module_data() {
		$this->script_modules->enqueue( '@test/module', '/example.js' );
		add_action(
			'script_module_data_@test/module',
			function ( $data ) {
				$data['foo'] = 'bar';
				return $data;
			}
		);

		$actual = get_echo( array( $this->script_modules, 'print_script_module_data' ) );

		$expected = <<<HTML
<script type="application/json" id="wp-script-module-data-@test/module">
{"foo":"bar"}
</script>

HTML;
		$this->assertEqualHTML( $expected, $actual );
	}

	/**
	 * @ticket 61510
	 */
	public function test_print_script_module_data_prints_dependency_module_data() {
		$this->script_modules->register( '@test/dependency', '/dependency.js' );
		$this->script_modules->enqueue( '@test/module', '/example.js', array( '@test/dependency' ) );
		add_action(
			'script_module_data_@test/dependency',
			function ( $data ) {
				$data['foo'] = 'bar';
				return $data;
			}
		);

		$actual = get_echo( array( $this->script_modules, 'print_script_module_data' ) );

		$expected = <<<HTML
<script type="application/json" id="wp-script-module-data-@test/dependency">
{"foo":"bar"}
</script>

HTML;
		$this->assertEqualHTML( $expected, $actual );
	}

	/**
	 * @ticket 61510
	 */
	public function test_print_script_module_data_does_not_print_nondependency_module_data() {
		$this->script_modules->register( '@test/other', '/dependency.js' );
		$this->script_modules->enqueue( '@test/module', '/example.js' );
		add_action(
			'script_module_data_@test/other',
			function ( $data ) {
				$data['foo'] = 'bar';
				return $data;
			}
		);

		$actual = get_echo( array( $this->script_modules, 'print_script_module_data' ) );

		$this->assertSame( '', $actual );
	}

	/**
	 * @ticket 61510
	 */
	public function test_print_script_module_data_does_not_print_empty_data() {
		$this->script_modules->enqueue( '@test/module', '/example.js' );
		add_action(
			'script_module_data_@test/module',
			function ( $data ) {
				return $data;
			}
		);

		$actual = get_echo( array( $this->script_modules, 'print_script_module_data' ) );

		$this->assertSame( '', $actual );
	}

	/**
	 * @ticket 58873
	 *
	 * @covers WP_Script_Modules::print_script_module_data
	 * @expectedIncorrectUsage WP_Script_Modules::print_script_module_data
	 */
	public function test_print_script_module_data_encoding_failure_skips_only_failed_module(): void {
		$this->script_modules->enqueue( '@test/broken', '/broken.js' );
		$this->script_modules->enqueue( '@test/valid', '/valid.js' );
		add_filter(
			'script_module_data_@test/broken',
			static function (): array {
				return array( INF );
			}
		);
		add_filter(
			'script_module_data_@test/valid',
			static function (): array {
				return array( 'count' => 0 );
			}
		);

		$html = get_echo( array( $this->script_modules, 'print_script_module_data' ) );

		$this->assertStringNotContainsString( 'wp-script-module-data-@test/broken', $html );
		$this->assertStringContainsString( 'wp-script-module-data-@test/valid', $html );

		$message = $this->caught_doing_it_wrong['WP_Script_Modules::print_script_module_data'];
		$this->assertStringContainsString( 'script_module_data_@test/broken', $message );

		// Get the error message for the current PHP version.
		wp_json_encode( array( INF ) );
		$this->assertStringContainsString( json_last_error_msg(), $message );
	}

	/**
	 * @ticket 61510
	 *
	 * @dataProvider data_special_chars_script_encoding
	 * @param string $input    Raw input string.
	 * @param string $expected Expected output string.
	 * @param string $charset  Blog charset option.
	 */
	public function test_print_script_module_data_encoding( $input, $expected, $charset ) {
		add_filter(
			'pre_option_blog_charset',
			function () use ( $charset ) {
				return $charset;
			}
		);

		$this->script_modules->enqueue( '@test/module', '/example.js' );
		add_action(
			'script_module_data_@test/module',
			function ( $data ) use ( $input ) {
				$data[''] = $input;
				return $data;
			}
		);

		$actual = get_echo( array( $this->script_modules, 'print_script_module_data' ) );

		$expected = <<<HTML
<script type="application/json" id="wp-script-module-data-@test/module">
{"":"{$expected}"}
</script>

HTML;

		$this->assertEqualHTML( $expected, $actual );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_special_chars_script_encoding(): array {
		return array(
			// UTF-8
			'Solidus'                                => array( '/', '/', 'UTF-8' ),
			'Double quote'                           => array( '"', '\\"', 'UTF-8' ),
			'Single quote'                           => array( '\'', '\'', 'UTF-8' ),
			'Less than'                              => array( '<', '\u003C', 'UTF-8' ),
			'Greater than'                           => array( '>', '\u003E', 'UTF-8' ),
			'Ampersand'                              => array( '&', '&', 'UTF-8' ),
			'Newline'                                => array( "\n", "\\n", 'UTF-8' ),
			'Tab'                                    => array( "\t", "\\t", 'UTF-8' ),
			'Form feed'                              => array( "\f", "\\f", 'UTF-8' ),
			'Carriage return'                        => array( "\r", "\\r", 'UTF-8' ),
			'Line separator'                         => array( "\u{2028}", "\u{2028}", 'UTF-8' ),
			'Paragraph separator'                    => array( "\u{2029}", "\u{2029}", 'UTF-8' ),

			/*
			 * The following is the Flag of England emoji
			 * PHP: "\u{1F3F4}\u{E0067}\u{E0062}\u{E0065}\u{E006E}\u{E0067}\u{E007F}"
			 */
			'Flag of england'                        => array( '🏴󠁧󠁢󠁥󠁮󠁧󠁿', '🏴󠁧󠁢󠁥󠁮󠁧󠁿', 'UTF-8' ),
			'Malicious script closer'                => array( '</script>', '\u003C/script\u003E', 'UTF-8' ),
			'Entity-encoded malicious script closer' => array( '&lt;/script&gt;', '&lt;/script&gt;', 'UTF-8' ),

			// Non UTF-8
			'Solidus non-utf8'                       => array( '/', '/', 'iso-8859-1' ),
			'Less than non-utf8'                     => array( '<', '\u003C', 'iso-8859-1' ),
			'Greater than non-utf8'                  => array( '>', '\u003E', 'iso-8859-1' ),
			'Ampersand non-utf8'                     => array( '&', '&', 'iso-8859-1' ),
			'Newline non-utf8'                       => array( "\n", "\\n", 'iso-8859-1' ),
			'Tab non-utf8'                           => array( "\t", "\\t", 'iso-8859-1' ),
			'Form feed non-utf8'                     => array( "\f", "\\f", 'iso-8859-1' ),
			'Carriage return non-utf8'               => array( "\r", "\\r", 'iso-8859-1' ),
			'Line separator non-utf8'                => array( "\u{2028}", "\u2028", 'iso-8859-1' ),
			'Paragraph separator non-utf8'           => array( "\u{2029}", "\u2029", 'iso-8859-1' ),
			/*
			 * The following is the Flag of England emoji
			 * PHP: "\u{1F3F4}\u{E0067}\u{E0062}\u{E0065}\u{E006E}\u{E0067}\u{E007F}"
			 */
			'Flag of england non-utf8'               => array( '🏴󠁧󠁢󠁥󠁮󠁧󠁿', "\ud83c\udff4\udb40\udc67\udb40\udc62\udb40\udc65\udb40\udc6e\udb40\udc67\udb40\udc7f", 'iso-8859-1' ),
			'Malicious script closer non-utf8'       => array( '</script>', '\u003C/script\u003E', 'iso-8859-1' ),
			'Entity-encoded malicious script closer non-utf8' => array( '&lt;/script&gt;', '&lt;/script&gt;', 'iso-8859-1' ),

		);
	}

	/**
	 * @ticket 61510
	 *
	 * @dataProvider data_invalid_script_module_data
	 * @param mixed $data Data to return in filter.
	 */
	public function test_print_script_module_data_does_not_print_invalid_data( $data ) {
		$this->script_modules->enqueue( '@test/module', '/example.js' );
		add_action(
			'script_module_data_@test/module',
			function ( $_ ) use ( $data ) {
				return $data;
			}
		);

		$actual = get_echo( array( $this->script_modules, 'print_script_module_data' ) );

		$this->assertSame( '', $actual );
	}

	/**
	 * Data provider for test_fetchpriority_values.
	 *
	 * @return array<string, array{fetchpriority: string}>
	 */
	public static function data_provider_fetchpriority_values(): array {
		return array(
			'auto' => array( 'fetchpriority' => 'auto' ),
			'low'  => array( 'fetchpriority' => 'low' ),
			'high' => array( 'fetchpriority' => 'high' ),
		);
	}

	/**
	 * Tests that valid fetchpriority values are correctly added to the registered module.
	 *
	 * @ticket 61734
	 *
	 * @covers WP_Script_Modules::register
	 * @covers WP_Script_Modules::set_fetchpriority
	 *
	 * @dataProvider data_provider_fetchpriority_values
	 *
	 * @param string $fetchpriority The fetchpriority value to test.
	 */
	public function test_fetchpriority_values( string $fetchpriority ) {
		$this->script_modules->register( 'test-script', '/test-script.js', array(), null, array( 'fetchpriority' => $fetchpriority ) );
		$registered_modules = $this->get_registered_script_modules( $this->script_modules );
		$this->assertSame( $fetchpriority, $registered_modules['test-script']['fetchpriority'] );

		$this->script_modules->register( 'test-script-2', '/test-script-2.js' );
		$this->assertTrue( $this->script_modules->set_fetchpriority( 'test-script-2', $fetchpriority ) );
		$registered_modules = $this->get_registered_script_modules( $this->script_modules );
		$this->assertSame( $fetchpriority, $registered_modules['test-script-2']['fetchpriority'] );

		$this->assertTrue( $this->script_modules->set_fetchpriority( 'test-script-2', '' ) );
		$registered_modules = $this->get_registered_script_modules( $this->script_modules );
		$this->assertSame( 'auto', $registered_modules['test-script-2']['fetchpriority'] );
	}

	/**
	 * Tests ways of setting in_footer.
	 *
	 * @ticket 63486
	 * @ticket 63486
	 *
	 * @covers ::wp_register_script_module
	 * @covers ::wp_enqueue_script_module
	 * @covers WP_Script_Modules::set_in_footer
	 */
	public function test_in_footer_methods() {
		wp_register_script_module( 'default', '/default.js', array(), null );
		wp_enqueue_script_module( 'default' );

		wp_register_script_module( 'in-footer-via-register', '/in-footer-via-register.js', array(), null, array( 'in_footer' => true ) );
		wp_enqueue_script_module( 'in-footer-via-register' );

		wp_enqueue_script_module( 'in-footer-via-enqueue', '/in-footer-via-enqueue.js', array(), null, array( 'in_footer' => true ) );

		wp_enqueue_script_module( 'not-in-footer-via-enqueue', '/not-in-footer-via-enqueue.js', array(), null, array( 'in_footer' => false ) );

		wp_enqueue_script_module( 'in-footer-via-override', '/in-footer-via-override.js', array(), null );
		wp_script_modules()->set_in_footer( 'in-footer-via-override', true );

		wp_enqueue_script_module( 'not-in-footer-via-override', '/not-in-footer-via-override.js', array(), null, array( 'in_footer' => true ) );
		wp_script_modules()->set_in_footer( 'not-in-footer-via-override', false );

		$actual_head   = get_echo( array( wp_script_modules(), 'print_head_enqueued_script_modules' ) );
		$actual_footer = get_echo( array( wp_script_modules(), 'print_enqueued_script_modules' ) );

		$expected = <<<'HTML'
<script type="module" src="/default.js" id="default-js-module"></script>
<script type="module" src="/not-in-footer-via-enqueue.js" id="not-in-footer-via-enqueue-js-module"></script>
<script type="module" src="/not-in-footer-via-override.js" id="not-in-footer-via-override-js-module"></script>

HTML;

		$this->assertEqualHTML(
			$actual_head,
			$expected,
			'<body>',
			'Expected equal script modules in the HEAD.'
		);

		$expected = <<<'HTML'
<script type="module" src="/in-footer-via-register.js" id="in-footer-via-register-js-module"></script>
<script type="module" src="/in-footer-via-enqueue.js" id="in-footer-via-enqueue-js-module"></script>
<script type="module" src="/in-footer-via-override.js" id="in-footer-via-override-js-module"></script>

HTML;
		$this->assertEqualHTML(
			$actual_footer,
			$expected,
			'<body>',
			'Expected equal script modules in the footer.'
		);
	}

	/**
	 * Tests that a script module with an invalid fetchpriority value gets a value of auto.
	 *
	 * @ticket 61734
	 *
	 * @covers WP_Script_Modules::register
	 * @expectedIncorrectUsage WP_Script_Modules::register
	 */
	public function test_register_script_module_having_fetchpriority_with_invalid_value() {
		$this->script_modules->register( 'foo', '/foo.js', array(), false, array( 'fetchpriority' => 'silly' ) );
		$registered_modules = $this->get_registered_script_modules( $this->script_modules );
		$this->assertSame( 'auto', $registered_modules['foo']['fetchpriority'] );
		$this->assertArrayHasKey( 'WP_Script_Modules::register', $this->caught_doing_it_wrong );
		$this->assertStringContainsString( 'Invalid fetchpriority `silly`', $this->caught_doing_it_wrong['WP_Script_Modules::register'] );
	}

	/**
	 * Tests that a script module with an invalid fetchpriority value type gets a value of auto.
	 *
	 * @ticket 61734
	 *
	 * @covers WP_Script_Modules::register
	 * @expectedIncorrectUsage WP_Script_Modules::register
	 */
	public function test_register_script_module_having_fetchpriority_with_invalid_value_type() {
		$this->script_modules->register( 'foo', '/foo.js', array(), false, array( 'fetchpriority' => array( 'WHY AM I NOT A STRING???' ) ) );
		$registered_modules = $this->get_registered_script_modules( $this->script_modules );
		$this->assertSame( 'auto', $registered_modules['foo']['fetchpriority'] );
		$this->assertArrayHasKey( 'WP_Script_Modules::register', $this->caught_doing_it_wrong );
		$this->assertStringContainsString( 'Invalid fetchpriority `array`', $this->caught_doing_it_wrong['WP_Script_Modules::register'] );
	}

	/**
	 * Tests that a setting the fetchpriority for script module with an invalid value is ignored so that it remains auto.
	 *
	 * @ticket 61734
	 *
	 * @covers WP_Script_Modules::register
	 * @covers WP_Script_Modules::set_fetchpriority
	 * @expectedIncorrectUsage WP_Script_Modules::set_fetchpriority
	 */
	public function test_set_fetchpriority_with_invalid_value() {
		$this->script_modules->register( 'foo', '/foo.js' );
		$this->script_modules->set_fetchpriority( 'foo', 'silly' );
		$registered_modules = $this->get_registered_script_modules( $this->script_modules );
		$this->assertSame( 'auto', $registered_modules['foo']['fetchpriority'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{enqueues: string[], expected: array}>
	 */
	public static function data_provider_to_test_fetchpriority_bumping(): array {
		return array(
			'enqueue_bajo'          => array(
				'enqueues' => array( 'bajo' ),
				'expected' => array(
					'preload_links' => array(),
					'script_tags'   => array(
						'bajo' => array(
							'url'           => '/bajo.js',
							'fetchpriority' => 'low', // Priority of 'low' not 'high' because the 'auto' dependent was not enqueued.
							'in_footer'     => false,
						),
					),
					'import_map'    => array(
						'dyno' => '/dyno.js',
					),
				),
			),
			'enqueue_bajo_and_auto' => array(
				'enqueues' => array( 'bajo', 'auto' ),
				'expected' => array(
					'preload_links' => array(),
					'script_tags'   => array(
						'bajo' => array(
							'url'                   => '/bajo.js',
							'fetchpriority'         => 'auto',
							'in_footer'             => false,
							'data-wp-fetchpriority' => 'low',
						),
						'auto' => array(
							'url'           => '/auto.js',
							'fetchpriority' => 'auto',
							'in_footer'     => false,
						),
					),
					'import_map'    => array(
						'dyno' => '/dyno.js',
						'bajo' => '/bajo.js',
					),
				),
			),
			'enqueue_auto'          => array(
				'enqueues' => array( 'auto' ),
				'expected' => array(
					'preload_links' => array(
						'bajo' => array(
							'url'                   => '/bajo.js',
							'fetchpriority'         => 'auto',
							'data-wp-fetchpriority' => 'low',
						),
					),
					'script_tags'   => array(
						'auto' => array(
							'url'           => '/auto.js',
							'fetchpriority' => 'auto', // Priority of 'auto' not 'high' because the 'alto' dependent was not enqueued.
							'in_footer'     => false,
						),
					),
					'import_map'    => array(
						'bajo' => '/bajo.js',
						'dyno' => '/dyno.js',
					),
				),
			),
			'enqueue_alto'          => array(
				'enqueues' => array( 'alto' ),
				'expected' => array(
					'preload_links' => array(
						'bajo' => array(
							'url'                   => '/bajo.js',
							'fetchpriority'         => 'high',
							'data-wp-fetchpriority' => 'low',
						),
						'auto' => array(
							'url'           => '/auto.js',
							'fetchpriority' => 'high',
						),
					),
					'script_tags'   => array(
						'alto' => array(
							'url'           => '/alto.js',
							'fetchpriority' => 'high',
							'in_footer'     => false,
						),
					),
					'import_map'    => array(
						'auto' => '/auto.js',
						'bajo' => '/bajo.js',
						'dyno' => '/dyno.js',
					),
				),
			),
		);
	}

	/**
	 * Tests a higher fetchpriority on a dependent script module causes the fetchpriority of a dependency script module to be bumped.
	 *
	 * @ticket 61734
	 *
	 * @covers WP_Script_Modules::print_enqueued_script_modules
	 * @covers WP_Script_Modules::get_dependents
	 * @covers WP_Script_Modules::get_recursive_dependents
	 * @covers WP_Script_Modules::get_highest_fetchpriority
	 * @covers WP_Script_Modules::print_script_module_preloads
	 *
	 * @dataProvider data_provider_to_test_fetchpriority_bumping
	 */
	public function test_fetchpriority_bumping( array $enqueues, array $expected ) {
		$this->script_modules->register(
			'dyno',
			'/dyno.js',
			array(),
			null,
			array( 'fetchpriority' => 'low' ) // This won't show up anywhere since it is a dynamic import dependency.
		);

		$this->script_modules->register(
			'bajo',
			'/bajo.js',
			array(
				array(
					'id'     => 'dyno',
					'import' => 'dynamic',
				),
			),
			null,
			array( 'fetchpriority' => 'low' )
		);

		$this->script_modules->register(
			'auto',
			'/auto.js',
			array(
				array(
					'id'     => 'bajo',
					'import' => 'static',
				),
			),
			null,
			array( 'fetchpriority' => 'auto' )
		);
		$this->script_modules->register(
			'alto',
			'/alto.js',
			array( 'auto' ),
			null,
			array( 'fetchpriority' => 'high' )
		);

		foreach ( $enqueues as $enqueue ) {
			$this->script_modules->enqueue( $enqueue );
		}

		$actual = array(
			'preload_links' => $this->get_preloaded_script_modules(),
			'script_tags'   => $this->get_enqueued_script_modules(),
			'import_map'    => $this->get_import_map(),
		);
		$this->assertSame(
			$expected,
			$actual,
			"Snapshot:\n" . var_export( $actual, true )
		);
	}

	/**
	 * Tests bumping fetchpriority with complex dependency graph.
	 *
	 * @ticket 61734
	 * @link https://github.com/WordPress/wordpress-develop/pull/9770#issuecomment-3280065818
	 *
	 * @covers WP_Script_Modules::print_enqueued_script_modules
	 * @covers WP_Script_Modules::get_dependents
	 * @covers WP_Script_Modules::get_recursive_dependents
	 * @covers WP_Script_Modules::get_highest_fetchpriority
	 * @covers WP_Script_Modules::print_script_module_preloads
	 */
	public function test_fetchpriority_bumping_a_to_z() {
		wp_register_script_module( 'a', '/a.js', array( 'b' ), null, array( 'fetchpriority' => 'low' ) );
		wp_register_script_module( 'b', '/b.js', array( 'c' ), null, array( 'fetchpriority' => 'auto' ) );
		wp_register_script_module( 'c', '/c.js', array( 'd', 'e' ), null, array( 'fetchpriority' => 'auto' ) );
		wp_register_script_module( 'd', '/d.js', array( 'z' ), null, array( 'fetchpriority' => 'high' ) );
		wp_register_script_module( 'e', '/e.js', array(), null, array( 'fetchpriority' => 'auto' ) );

		wp_register_script_module( 'x', '/x.js', array( 'd', 'y' ), null, array( 'fetchpriority' => 'high' ) );
		wp_register_script_module( 'y', '/y.js', array( 'z' ), null, array( 'fetchpriority' => 'auto' ) );
		wp_register_script_module( 'z', '/z.js', array(), null, array( 'fetchpriority' => 'auto' ) );

		// The fetch priorities are derived from these enqueued dependents.
		wp_enqueue_script_module( 'a' );
		wp_enqueue_script_module( 'x' );

		$actual   = get_echo( array( wp_script_modules(), 'print_script_module_preloads' ) );
		$actual  .= get_echo( array( wp_script_modules(), 'print_enqueued_script_modules' ) );
		$expected = <<<'HTML'
<link rel="modulepreload" href="/z.js" id="z-js-modulepreload" fetchpriority="high">
<link rel="modulepreload" href="/d.js" id="d-js-modulepreload" fetchpriority="high">
<link rel="modulepreload" href="/e.js" id="e-js-modulepreload" fetchpriority="low">
<link rel="modulepreload" href="/c.js" id="c-js-modulepreload" fetchpriority="low">
<link rel="modulepreload" href="/b.js" id="b-js-modulepreload" fetchpriority="low">
<link rel="modulepreload" href="/y.js" id="y-js-modulepreload" fetchpriority="high">
<script type="module" src="/a.js" id="a-js-module" fetchpriority="low"></script>
<script type="module" src="/x.js" id="x-js-module" fetchpriority="high"></script>

HTML;
		$this->assertEqualHTML( $expected, $actual );
	}

	/**
	 * Tests bumping fetchpriority with complex dependency graph.
	 *
	 * @ticket 61734
	 * @link https://github.com/WordPress/wordpress-develop/pull/9770#issuecomment-3284266884
	 *
	 * @covers WP_Script_Modules::print_enqueued_script_modules
	 * @covers WP_Script_Modules::get_dependents
	 * @covers WP_Script_Modules::get_recursive_dependents
	 * @covers WP_Script_Modules::get_highest_fetchpriority
	 * @covers WP_Script_Modules::print_script_module_preloads
	 */
	public function test_fetchpriority_propagation() {
		// The high fetchpriority for this module will be disregarded because its enqueued dependent has a non-high priority.
		wp_register_script_module( 'a', '/a.js', array( 'd', 'e' ), null, array( 'fetchpriority' => 'high' ) );
		wp_register_script_module( 'b', '/b.js', array( 'e' ), null );
		wp_register_script_module( 'c', '/c.js', array( 'e', 'f' ), null );
		wp_register_script_module( 'd', '/d.js', array(), null );
		// The low fetchpriority for this module will be disregarded because its enqueued dependent has a non-low priority.
		wp_register_script_module( 'e', '/e.js', array(), null, array( 'fetchpriority' => 'low' ) );
		wp_register_script_module( 'f', '/f.js', array(), null );

		wp_register_script_module( 'x', '/x.js', array( 'a' ), null, array( 'fetchpriority' => 'low' ) );
		wp_register_script_module( 'y', '/y.js', array( 'b' ), null, array( 'fetchpriority' => 'auto' ) );
		wp_register_script_module( 'z', '/z.js', array( 'c' ), null, array( 'fetchpriority' => 'high' ) );

		wp_enqueue_script_module( 'x' );
		wp_enqueue_script_module( 'y' );
		wp_enqueue_script_module( 'z' );

		$actual   = get_echo( array( wp_script_modules(), 'print_script_module_preloads' ) );
		$actual  .= get_echo( array( wp_script_modules(), 'print_enqueued_script_modules' ) );
		$expected = <<<'HTML'
<link rel="modulepreload" href="/d.js" id="d-js-modulepreload" fetchpriority="low">
<link rel="modulepreload" href="/e.js" id="e-js-modulepreload" fetchpriority="high" data-wp-fetchpriority="low">
<link rel="modulepreload" href="/a.js" id="a-js-modulepreload" fetchpriority="low" data-wp-fetchpriority="high">
<link rel="modulepreload" href="/b.js" id="b-js-modulepreload">
<link rel="modulepreload" href="/f.js" id="f-js-modulepreload" fetchpriority="high">
<link rel="modulepreload" href="/c.js" id="c-js-modulepreload" fetchpriority="high">
<script type="module" src="/x.js" id="x-js-module" fetchpriority="low"></script>
<script type="module" src="/y.js" id="y-js-module"></script>
<script type="module" src="/z.js" id="z-js-module" fetchpriority="high"></script>

HTML;
		$this->assertEqualHTML( $expected, $actual );
	}

	/**
	 * Tests that default script modules are printed as expected.
	 *
	 * @ticket 63486
	 *
	 * @covers ::wp_default_script_modules
	 * @covers WP_Script_Modules::print_script_module_preloads
	 * @covers WP_Script_Modules::print_head_enqueued_script_modules
	 * @covers WP_Script_Modules::print_enqueued_script_modules
	 */
	public function test_default_script_modules() {
		wp_default_script_modules();
		wp_enqueue_script_module( '@wordpress/a11y' );
		wp_enqueue_script_module( '@wordpress/block-library/navigation/view' );

		$actual_preloads = $this->normalize_markup_for_snapshot( get_echo( array( wp_script_modules(), 'print_script_module_preloads' ) ) );
		$this->assertEqualHTML(
			"<link rel='modulepreload' href='/wp-includes/js/dist/script-modules/interactivity/index.min.js' id='@wordpress/interactivity-js-modulepreload' fetchpriority='low'>\n",
			$actual_preloads
		);

		$actual_head_script_modules = $this->normalize_markup_for_snapshot( get_echo( array( wp_script_modules(), 'print_head_enqueued_script_modules' ) ) );
		$this->assertEqualHTML(
			'',
			$actual_head_script_modules
		);

		$actual_footer_script_modules = $this->normalize_markup_for_snapshot( get_echo( array( wp_script_modules(), 'print_enqueued_script_modules' ) ) );
		$expected                     = <<<'HTML'
<script type="module" src="/wp-includes/js/dist/script-modules/a11y/index.min.js" id="@wordpress/a11y-js-module" fetchpriority="low"></script>
<script type="module" src="/wp-includes/js/dist/script-modules/block-library/navigation/view.min.js" id="@wordpress/block-library/navigation/view-js-module" fetchpriority="low" data-wp-router-options="{&quot;loadOnClientNavigation&quot;:true}"></script>

HTML;
		$this->assertEqualHTML(
			$expected,
			$actual_footer_script_modules
		);
	}

	/**
	 * Tests that every default script module points to a file that exists on
	 * disk, both with and without SCRIPT_DEBUG.
	 *
	 * Some files are only shipped minified (large inlined WASM or worker
	 * code with no debugging value). Those must be special-cased in
	 * wp_default_script_modules() so the non-minified URL is never used;
	 * otherwise the import map points to a non-existent file under
	 * SCRIPT_DEBUG. The exceptions below must mirror that special case.
	 *
	 * @group assets
	 *
	 * @ticket 65664
	 *
	 * @covers ::wp_default_script_modules
	 */
	public function test_default_script_module_files_exist() {
		$assets_file = ABSPATH . WPINC . '/assets/script-modules-packages.php';
		if ( ! file_exists( $assets_file ) ) {
			$this->markTestSkipped( 'The script modules packages asset file is not available.' );
		}

		$assets = include $assets_file;
		$this->assertNotEmpty( $assets, 'The script modules packages asset file should not be empty.' );

		foreach ( array_keys( $assets ) as $file_name ) {
			// Files only shipped minified; mirrors wp_default_script_modules().
			if ( str_starts_with( $file_name, 'vips/' ) || 'video-conversion/worker.js' === $file_name ) {
				$file_name = str_replace( '.js', '.min.js', $file_name );
			}

			$min_file_name = str_ends_with( $file_name, '.min.js' )
				? $file_name
				: substr( $file_name, 0, -3 ) . '.min.js';

			$this->assertFileExists(
				ABSPATH . WPINC . "/js/dist/script-modules/{$file_name}",
				"The script module file used with SCRIPT_DEBUG enabled should exist for '{$file_name}'."
			);
			$this->assertFileExists(
				ABSPATH . WPINC . "/js/dist/script-modules/{$min_file_name}",
				"The minified script module file should exist for '{$file_name}'."
			);
		}
	}

	/**
	 * Tests expected priority is used when a dependent is registered but not enqueued.
	 *
	 * @ticket 64429
	 *
	 * @covers ::wp_default_script_modules
	 * @covers WP_Script_Modules::print_enqueued_script_modules
	 * @covers WP_Script_Modules::get_highest_fetchpriority
	 */
	public function test_priority_of_dependency_for_non_enqueued_dependent() {
		wp_default_script_modules();
		wp_register_script_module( 'not-enqueued', 'https://example.com/not-enqueued.js', array( '@wordpress/a11y' ), null, array( 'priority' => 'high' ) );
		wp_enqueue_script_module( '@wordpress/a11y' );

		$actual = $this->normalize_markup_for_snapshot( get_echo( array( wp_script_modules(), 'print_enqueued_script_modules' ) ) );
		$this->assertEqualHTML(
			"<script type='module' src='/wp-includes/js/dist/script-modules/a11y/index.min.js' id='@wordpress/a11y-js-module' fetchpriority='low'></script>\n",
			$actual
		);
	}

	/**
	 * Tests that a dependent with high priority for default script modules with a low fetch priority are printed as expected.
	 *
	 * @covers ::wp_default_script_modules
	 * @covers WP_Script_Modules::print_script_module_preloads
	 * @covers WP_Script_Modules::print_enqueued_script_modules
	 */
	public function test_dependent_of_default_script_modules() {
		wp_default_script_modules();
		wp_enqueue_script_module(
			'super-important',
			'/super-important-module.js',
			array( '@wordpress/a11y', '@wordpress/block-library/navigation/view' ),
			null,
			array( 'fetchpriority' => 'high' )
		);

		$actual  = get_echo( array( wp_script_modules(), 'print_script_module_preloads' ) );
		$actual .= get_echo( array( wp_script_modules(), 'print_enqueued_script_modules' ) );

		$actual = $this->normalize_markup_for_snapshot( $actual );

		$expected = <<<'HTML'
<link rel="modulepreload" href="/wp-includes/js/dist/script-modules/a11y/index.min.js" id="@wordpress/a11y-js-modulepreload" fetchpriority="high" data-wp-fetchpriority="low">
<link rel="modulepreload" href="/wp-includes/js/dist/script-modules/interactivity/index.min.js" id="@wordpress/interactivity-js-modulepreload" fetchpriority="high" data-wp-fetchpriority="low">
<link rel="modulepreload" href="/wp-includes/js/dist/script-modules/block-library/navigation/view.min.js" id="@wordpress/block-library/navigation/view-js-modulepreload" fetchpriority="high" data-wp-fetchpriority="low">
<script type="module" src="/super-important-module.js" id="super-important-js-module" fetchpriority="high"></script>

HTML;
		$this->assertEqualHTML( $expected, $actual );
	}

	/**
	 * Tests that VIPS script modules always use minified file paths.
	 *
	 * Non-minified VIPS files are not shipped because they are ~10MB of
	 * inlined WASM with no debugging value, so the registration should
	 * always point to the .min.js variants.
	 *
	 * @ticket 64734
	 *
	 * @covers ::wp_default_script_modules
	 */
	public function test_vips_script_modules_always_use_minified_paths() {
		wp_default_script_modules();
		wp_enqueue_script_module( '@wordpress/vips/loader' );

		$actual = get_echo( array( wp_script_modules(), 'print_enqueued_script_modules' ) );

		$this->assertStringContainsString( 'vips/loader.min.js', $actual );
		$this->assertStringNotContainsString( 'vips/loader.js"', $actual );
	}

	/**
	 * Normalizes markup for snapshot.
	 *
	 * @param string $markup Markup.
	 * @return string Normalized markup.
	 */
	private function normalize_markup_for_snapshot( string $markup ): string {
		$processor = new WP_HTML_Tag_Processor( $markup );
		$clean_url = static function ( string $url ): string {
			$url = preg_replace( '#^https?://[^/]+#', '', $url );
			return remove_query_arg( 'ver', $url );
		};
		while ( $processor->next_tag() ) {
			if ( 'LINK' === $processor->get_tag() && is_string( $processor->get_attribute( 'href' ) ) ) {
				$processor->set_attribute( 'href', $clean_url( $processor->get_attribute( 'href' ) ) );
			} elseif ( 'SCRIPT' === $processor->get_tag() && is_string( $processor->get_attribute( 'src' ) ) ) {
				$processor->set_attribute( 'src', $clean_url( $processor->get_attribute( 'src' ) ) );
			}
		}
		return $processor->get_updated_html();
	}

	/**
	 * Tests that manipulating the queue works as expected.
	 *
	 * @ticket 63676
	 *
	 * @covers WP_Script_Modules::get_queue
	 * @covers WP_Script_Modules::queue
	 * @covers WP_Script_Modules::dequeue
	 */
	public function test_direct_queue_manipulation() {
		$this->script_modules->register( 'foo', '/foo.js' );
		$this->script_modules->register( 'bar', '/bar.js' );
		$this->script_modules->register( 'baz', '/baz.js' );
		$this->assertSame( array(), $this->script_modules->get_queue(), 'Expected queue to be empty.' );
		$this->script_modules->enqueue( 'foo' );
		$this->script_modules->enqueue( 'foo' );
		$this->script_modules->enqueue( 'bar' );
		$this->assertSame( array( 'foo', 'bar' ), $this->script_modules->get_queue(), 'Expected two deduplicated queued items.' );
		$this->script_modules->dequeue( 'foo' );
		$this->script_modules->dequeue( 'foo' );
		$this->script_modules->enqueue( 'baz' );
		$this->assertSame( array( 'bar', 'baz' ), $this->script_modules->get_queue(), 'Expected items tup be updated after dequeue and enqueue.' );
		$this->script_modules->dequeue( 'baz' );
		$this->script_modules->dequeue( 'bar' );
		$this->assertSame( array(), $this->script_modules->get_queue(), 'Expected queue to be empty after dequeueing both items.' );
	}

	/**
	 * Gets registered script modules.
	 *
	 * @param WP_Script_Modules $script_modules
	 * @return array<string, array> Registered modules.
	 */
	private function get_registered_script_modules( WP_Script_Modules $script_modules ): array {
		$reflection_class    = new ReflectionClass( $script_modules );
		$registered_property = $reflection_class->getProperty( 'registered' );
		if ( PHP_VERSION_ID < 80100 ) {
			$registered_property->setAccessible( true );
		}
		return $registered_property->getValue( $script_modules );
	}

	/**
	 * Returns the inline text of the first SCRIPT tag with the given id, or null if not found.
	 *
	 * @param string $markup The HTML markup to search.
	 * @param string $id     The id attribute to match.
	 * @return string|null The inline script text, or null if no matching tag was found.
	 */
	private function get_inline_script_text( string $markup, string $id ): ?string {
		$processor = new WP_HTML_Tag_Processor( $markup );
		while ( $processor->next_tag( 'SCRIPT' ) ) {
			if ( $id === $processor->get_attribute( 'id' ) ) {
				return $processor->get_modifiable_text();
			}
		}
		return null;
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_invalid_script_module_data(): array {
		return array(
			'null'     => array( null ),
			'stdClass' => array( new stdClass() ),
			'number 1' => array( 1 ),
			'string'   => array( 'string' ),
		);
	}

	/**
	 * Tests that script modules identified as dependencies of classic scripts are included in the import map.
	 *
	 * @ticket 61500
	 *
	 * @covers WP_Script_Modules::get_import_map
	 */
	public function test_included_module_appears_in_importmap() {
		$this->script_modules->register( 'dependency', '/dep.js' );
		$this->script_modules->register( 'example', '/example.js', array( 'dependency' ) );
		$this->script_modules->register( 'example2', '/example2.js' );

		// Nothing printed now.
		$this->assertSame( array(), $this->get_enqueued_script_modules(), 'Initial enqueued script modules was wrong.' );
		$this->assertSame( array(), $this->get_preloaded_script_modules(), 'Initial module preloads was wrong.' );
		$this->assertSame( array(), $this->get_import_map(), 'Initial import map was wrong.' );

		// Enqueuing a script with a module dependency should add it to the import map.
		wp_enqueue_script(
			'classic',
			'/classic.js',
			array( 'classic-dependency' ),
			false,
			array(
				'strategy'            => 'defer',
				'module_dependencies' => array(
					'example',
					array(
						'id' => 'example2',
					),
				),
			)
		);

		$this->assertSame( array(), $this->get_enqueued_script_modules(), 'Final enqueued script modules was wrong.' );
		$this->assertSame( array(), $this->get_preloaded_script_modules(), 'Final module preloads was wrong.' );
		$this->assertEqualSets(
			array( 'example', 'example2', 'dependency' ),
			array_keys( $this->get_import_map() ),
			'Import map keys were wrong.'
		);
	}

	/**
	 * Tests that dynamic dependencies of enqueued script modules are included in the import map.
	 *
	 * @ticket 61500
	 *
	 * @covers WP_Script_Modules::get_import_map
	 */
	public function test_import_map_includes_dynamic_dependencies_of_enqueued_modules() {
		$this->script_modules->register( 'dependency-of-enqueued', '/dependency-of-enqueued.js' );
		$this->script_modules->enqueue(
			'enqueued',
			'/enqueued.js',
			array(
				array(
					'id'     => 'dependency-of-enqueued',
					'import' => 'dynamic',
				),
			)
		);

		$enqueued = $this->get_enqueued_script_modules();
		$this->assertCount( 1, $enqueued, 'Enqueue count was wrong.' );
		$this->assertArrayHasKey( 'enqueued', $enqueued, 'Missing "enqueued" script module enqueue.' );
		$this->assertCount( 0, $this->get_preloaded_script_modules(), 'Module preload count was wrong.' );
		$this->assertEqualSets(
			array( 'dependency-of-enqueued' ),
			array_keys( $this->get_import_map() ),
			'Import map keys were wrong.'
		);
	}

	/**
	 * Tests that script module dependencies of enqueued classic scripts (including transitive ones) are included in the import map.
	 *
	 * @ticket 61500
	 *
	 * @covers WP_Script_Modules::get_import_map
	 */
	public function test_import_map_includes_dependencies_of_classic_scripts_recursive() {
		$this->script_modules->register( 'classic-transitive-dependency', '/classic-transitive-dependency.js' );
		$this->script_modules->register( 'dependency-of-not-enqueued', '/dependency-of-not-enqueued.js' );
		$this->script_modules->register( 'not-enqueued', '/not-enqueued.js', array( 'dependency-of-not-enqueued' ) );

		// Enqueuing a script with a module dependency should add it to the import map.
		wp_register_script(
			'classic-transitive-dep',
			'/classic-transitive-dep.js',
			array(),
			false,
			array(
				'in_footer'           => true,
				'module_dependencies' => array( 'classic-transitive-dependency' ),
			)
		);
		wp_enqueue_script(
			'classic',
			'/classic.js',
			array( 'classic-transitive-dep' ),
			false,
			array(
				'in_footer'           => true,
				'module_dependencies' => array( 'not-enqueued' ),
			)
		);

		$enqueued = $this->get_enqueued_script_modules();
		$this->assertCount( 0, $enqueued, 'Enqueue count was wrong.' );
		$this->assertCount( 0, $this->get_preloaded_script_modules(), 'Module preload count was wrong.' );
		$this->assertEqualSets(
			array(
				'classic-transitive-dependency',
				'not-enqueued',
				'dependency-of-not-enqueued',
			),
			array_keys( $this->get_import_map() ),
			'Import map keys were wrong.'
		);
	}

	/**
	 * Tests that WP_Scripts emits a _doing_it_wrong() notice for missing script module dependencies.
	 *
	 * @ticket 61500
	 * @ticket 64229
	 * @covers WP_Script_Modules::get_import_map
	 */
	public function test_wp_scripts_doing_it_wrong_for_missing_script_module_dependencies() {
		$expected_incorrect_usage = 'WP_Scripts::add_data';
		$this->setExpectedIncorrectUsage( $expected_incorrect_usage );

		wp_enqueue_script(
			'registered-dep',
			'/registered-dep.js',
			array(),
			null,
			array(
				'strategy'            => 'defer',
				'module_dependencies' => array( 'does-not-exist' ),
			)
		);

		$import_map = $this->get_import_map();
		$this->assertSame( array(), $import_map, 'Expected importmap to be empty.' );
		$markup = get_echo( 'wp_print_scripts' );

		/*
		 * In the future, we may want to have missing script module dependencies for classic scripts to cause the
		 * classic script to not be printed. This would align the behavior with script modules that have missing
		 * script module dependencies, and classic scripts that have missing classic script dependencies. Nevertheless,
		 * since script module dependencies rely on dynamic imports, the dependency may not be as strong. This means
		 * the classic script may still work or have a fallback in case the script module fails to dynamically import.
		 * This same change could be made for script modules as well, where if a script module has a missing dynamic
		 * script module dependency, this might similarly not be sufficient reason to omit printing the dependent script module.
		 */
		$this->assertStringContainsString( 'registered-dep.js', $markup, 'Expected script to be present, even though it has a missing script module dependency.' );

		$this->assertArrayHasKey(
			$expected_incorrect_usage,
			$this->caught_doing_it_wrong,
			"Expected $expected_incorrect_usage to trigger a _doing_it_wrong() notice for missing dependency."
		);

		$this->assertStringContainsString(
			'The script with the handle "registered-dep" was enqueued with script module dependencies ("module_dependencies") that are not registered: does-not-exist',
			$this->caught_doing_it_wrong[ $expected_incorrect_usage ],
			'Expected _doing_it_wrong() notice to indicate missing script module dependencies for enqueued script.'
		);
	}

	/**
	 * Tests various ways of printing and dependency ordering of script modules.
	 *
	 * This ensures that the global function aliases pass all the same parameters as the class methods.
	 *
	 * @ticket 63486
	 *
	 * @dataProvider data_test_register_and_enqueue_script_module
	 *
	 * @covers ::wp_register_script_module()
	 * @covers WP_Script_Modules::register()
	 * @covers ::wp_enqueue_script_module()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers ::wp_dequeue_script_module()
	 * @covers WP_Script_Modules::dequeue()
	 * @covers ::wp_deregister_script_module()
	 * @covers WP_Script_Modules::deregister()
	 * @covers WP_Script_Modules::set_fetchpriority()
	 * @covers WP_Script_Modules::print_head_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_import_map()
	 * @covers WP_Script_Modules::print_script_module_preloads()
	 */
	public function test_script_module_printing_and_dependency_ordering( bool $use_global_function, bool $only_enqueue ) {
		global $wp_version;
		$wp_version = '99.9.9';

		$register = static function ( ...$args ) use ( $use_global_function ) {
			if ( $use_global_function ) {
				wp_register_script_module( ...$args );
			} else {
				wp_script_modules()->register( ...$args );
			}
		};

		$register_and_enqueue = static function ( ...$args ) use ( $use_global_function, $only_enqueue ) {
			if ( $use_global_function ) {
				if ( $only_enqueue ) {
					wp_enqueue_script_module( ...$args );
				} else {
					wp_register_script_module( ...$args );
					wp_enqueue_script_module( $args[0] );
				}
			} else {
				if ( $only_enqueue ) {
					wp_script_modules()->enqueue( ...$args );
				} else {
					wp_script_modules()->register( ...$args );
					wp_script_modules()->enqueue( $args[0] );
				}
			}
		};

		$deregister = static function ( array $ids ) use ( $use_global_function ) {
			foreach ( $ids as $id ) {
				if ( $use_global_function ) {
					wp_deregister_script_module( $id );
				} else {
					wp_script_modules()->deregister( $id );
				}
			}
		};

		// Test script module is placed in footer when in_footer is true.
		$register_and_enqueue( 'a', '/a.js', array(), '1.0.0', array( 'in_footer' => true ) );

		$actual = array(
			'preload_links' => $this->get_preloaded_script_modules(),
			'script_tags'   => $this->get_enqueued_script_modules(),
			'import_map'    => $this->get_import_map(),
		);
		$this->assertSame(
			array(
				'preload_links' => array(),
				'script_tags'   => array(
					'a' => array(
						'url'           => '/a.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => true,
					),
				),
				'import_map'    => array(),
			),
			$actual,
			"Snapshot:\n" . var_export( $actual, true )
		);

		$deregister( array( 'a' ) );

		// Test that dependant also gets placed in footer when its dependency is in footer.
		$register_and_enqueue( 'b', '/b.js', array(), '1.0.0', array( 'in_footer' => true ) );
		$register_and_enqueue( 'c', '/c.js', array( 'b' ), '1.0.0' );

		$actual = array(
			'preload_links' => $this->get_preloaded_script_modules(),
			'script_tags'   => $this->get_enqueued_script_modules(),
			'import_map'    => $this->get_import_map(),
		);
		$this->assertSame(
			array(
				'preload_links' => array(),
				'script_tags'   => array(
					'b' => array(
						'url'           => '/b.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => true,
					),
					'c' => array(
						'url'           => '/c.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => true,
					),
				),
				'import_map'    => array(
					'b' => '/b.js?ver=1.0.0',
				),
			),
			$actual,
			"Snapshot:\n" . var_export( $actual, true )
		);

		$deregister( array( 'b', 'c' ) );

		// Test that registered dependency in footer doesn't place dependant in footer.
		$register( 'd', '/d.js', array(), '1.0.0', array( 'in_footer' => true ) );
		$register_and_enqueue( 'e', '/e.js', array( 'd' ), '1.0.0' );

		$actual = array(
			'preload_links' => $this->get_preloaded_script_modules(),
			'script_tags'   => $this->get_enqueued_script_modules(),
			'import_map'    => $this->get_import_map(),
		);
		$this->assertSame(
			array(
				'preload_links' => array(
					'd' => array(
						'url'           => '/d.js?ver=1.0.0',
						'fetchpriority' => 'auto',
					),
				),
				'script_tags'   => array(
					'e' => array(
						'url'           => '/e.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
				),
				'import_map'    => array(
					'd' => '/d.js?ver=1.0.0',
				),
			),
			$actual,
			"Snapshot:\n" . var_export( $actual, true )
		);

		$deregister( array( 'd', 'e' ) );

		// Test if one of the dependency is in footer, the dependant and other dependant dependencies are also placed in footer.
		$register_and_enqueue( 'f', '/f.js', array(), '1.0.0' );
		$register_and_enqueue( 'g', '/g.js', array( 'f' ), '1.0.0', array( 'in_footer' => true ) );
		$register_and_enqueue( 'h', '/h.js', array( 'g' ), '1.0.0' );
		$register_and_enqueue( 'i', '/i.js', array( 'h' ), '1.0.0' );

		$actual = array(
			'preload_links' => $this->get_preloaded_script_modules(),
			'script_tags'   => $this->get_enqueued_script_modules(),
			'import_map'    => $this->get_import_map(),
		);

		$this->assertSame(
			array(
				'preload_links' => array(),
				'script_tags'   => array(
					'f' => array(
						'url'           => '/f.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
					'g' => array(
						'url'           => '/g.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => true,
					),
					'h' => array(
						'url'           => '/h.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => true,
					),
					'i' => array(
						'url'           => '/i.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => true,
					),
				),
				'import_map'    => array(
					'f' => '/f.js?ver=1.0.0',
					'g' => '/g.js?ver=1.0.0',
					'h' => '/h.js?ver=1.0.0',
				),
			),
			$actual,
			"Snapshot:\n" . var_export( $actual, true )
		);

		$deregister( array( 'f', 'g', 'h', 'i' ) );

		// Test dependency ordering when all scripts modules are enqueued in head.
		// Expected order: j, k, l, m.
		$register_and_enqueue( 'm', '/m.js', array( 'j', 'l' ), '1.0.0' );
		$register_and_enqueue( 'k', '/k.js', array( 'j' ), '1.0.0' );
		$register_and_enqueue( 'l', '/l.js', array( 'k' ), '1.0.0' );
		$register_and_enqueue( 'j', '/j.js', array(), '1.0.0' );

		$actual = array(
			'preload_links' => $this->get_preloaded_script_modules(),
			'script_tags'   => $this->get_enqueued_script_modules(),
			'import_map'    => $this->get_import_map(),
		);

		$this->assertSame(
			array(
				'preload_links' => array(),
				'script_tags'   => array(
					'j' => array(
						'url'           => '/j.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
					'k' => array(
						'url'           => '/k.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
					'l' => array(
						'url'           => '/l.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
					'm' => array(
						'url'           => '/m.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
				),
				'import_map'    => array(
					'j' => '/j.js?ver=1.0.0',
					'l' => '/l.js?ver=1.0.0',
					'k' => '/k.js?ver=1.0.0',
				),
			),
			$actual,
			"Snapshot:\n" . var_export( $actual, true )
		);

		$deregister( array( 'j', 'k', 'l', 'm' ) );

		// Test dependency ordering when scripts modules are enqueued in both head and footer.
		// Expected order: q, n, o, p, r.
		$register_and_enqueue( 'n', '/n.js', array( 'q' ), '1.0.0' );
		$register_and_enqueue( 'q', '/q.js', array(), '1.0.0' );
		$register_and_enqueue( 'o', '/o.js', array( 'n' ), '1.0.0', array( 'in_footer' => true ) );
		$register_and_enqueue( 'r', '/r.js', array( 'q', 'o', 'p' ), '1.0.0' );
		$register_and_enqueue( 'p', '/p.js', array(), '1.0.0', array( 'in_footer' => true ) );

		$actual = array(
			'preload_links' => $this->get_preloaded_script_modules(),
			'script_tags'   => $this->get_enqueued_script_modules(),
			'import_map'    => $this->get_import_map(),
		);

		$this->assertSame(
			array(
				'preload_links' => array(),
				'script_tags'   => array(
					'q' => array(
						'url'           => '/q.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
					'n' => array(
						'url'           => '/n.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => false,
					),
					'o' => array(
						'url'           => '/o.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => true,
					),
					'p' => array(
						'url'           => '/p.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => true,
					),
					'r' => array(
						'url'           => '/r.js?ver=1.0.0',
						'fetchpriority' => 'auto',
						'in_footer'     => true,
					),
				),
				'import_map'    => array(
					'q' => '/q.js?ver=1.0.0',
					'n' => '/n.js?ver=1.0.0',
					'o' => '/o.js?ver=1.0.0',
					'p' => '/p.js?ver=1.0.0',
				),
			),
			$actual,
			"Snapshot:\n" . var_export( $actual, true )
		);
	}

	/**
	 * Tests various ways of printing and dependency ordering of script modules.
	 *
	 * @ticket 63486
	 *
	 * @dataProvider data_test_register_and_enqueue_script_module
	 *
	 * @covers ::wp_register_script_module()
	 * @covers WP_Script_Modules::register()
	 * @covers ::wp_enqueue_script_module()
	 * @covers WP_Script_Modules::enqueue()
	 * @covers ::wp_dequeue_script_module()
	 * @covers WP_Script_Modules::dequeue()
	 * @covers ::wp_deregister_script_module()
	 * @covers WP_Script_Modules::deregister()
	 * @covers WP_Script_Modules::set_fetchpriority()
	 * @covers WP_Script_Modules::print_head_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_enqueued_script_modules()
	 * @covers WP_Script_Modules::print_import_map()
	 * @covers WP_Script_Modules::print_script_module_preloads()
	 */
	public function test_static_import_dependency_with_dynamic_imports_depending_on_static_import_dependency() {
		$get_dependency = function ( string $id, string $import ): array {
			return compact( 'id', 'import' );
		};

		wp_register_script_module( 'enqueued', '/enqueued.js', array( $get_dependency( 'static1', 'static' ) ), null );
		wp_register_script_module( 'static1', '/static1.js', array( $get_dependency( 'dynamic1', 'dynamic' ) ), null );
		wp_register_script_module( 'dynamic1', '/dynamic1.js', array( $get_dependency( 'static2', 'static' ) ), null );
		wp_register_script_module( 'static2', '/static2.js', array(), null );

		wp_enqueue_script_module( 'enqueued' );
		$import_map     = $this->get_import_map();
		$preload_links  = get_echo( array( wp_script_modules(), 'print_script_module_preloads' ) );
		$script_modules = get_echo( array( wp_script_modules(), 'print_enqueued_script_modules' ) );

		$this->assertSame(
			array(
				'static1'  => '/static1.js',
				'dynamic1' => '/dynamic1.js',
				'static2'  => '/static2.js',
			),
			$import_map,
			"Expected import map to match snapshot:\n" . var_export( $import_map, true )
		);
		$this->assertEqualHTML(
			"<link rel='modulepreload' href='/static1.js' id='static1-js-modulepreload'>\n",
			$preload_links,
			'<body>',
			'Expected preload links to match.'
		);
		$this->assertEqualHTML(
			"<script type='module' src='/enqueued.js' id='enqueued-js-module'></script>\n",
			$script_modules,
			'<body>',
			'Expected script modules to match.'
		);
	}

	/**
	 * Tests that a missing script module dependency triggers a _doing_it_wrong() notice.
	 *
	 * @ticket 64229
	 * @covers WP_Script_Modules::sort_item_dependencies
	 */
	public function test_missing_script_module_dependency_triggers_incorrect_usage() {
		$expected_incorrect_usage = 'WP_Script_Modules::register';
		$this->setExpectedIncorrectUsage( $expected_incorrect_usage );

		$this->script_modules->enqueue( 'main-module', '/main-module.js', array( 'missing-mod-dep' ) );

		$markup = get_echo( array( $this->script_modules, 'print_enqueued_script_modules' ) );
		$this->assertStringNotContainsString( 'main-module.js', $markup, 'Expected script module to be absent.' );

		$this->assertArrayHasKey(
			$expected_incorrect_usage,
			$this->caught_doing_it_wrong,
			'Expected WP_Script_Modules::register to be reported via doing_it_wrong().'
		);

		// Assert the message mentions the missing dependency handle.
		$this->assertStringContainsString(
			'The script module with the ID "main-module" was enqueued with dependencies that are not registered: missing-mod-dep',
			$this->caught_doing_it_wrong[ $expected_incorrect_usage ]
		);
	}

	/**
	 * Tests that set_translations() returns false for unregistered module.
	 *
	 * @ticket 65015
	 *
	 * @covers WP_Script_Modules::set_translations
	 */
	public function test_set_translations_returns_false_for_unregistered_module() {
		$result = $this->script_modules->set_translations( 'unregistered-module', 'default' );
		$this->assertFalse( $result );
	}

	/**
	 * Tests that set_translations() returns true for registered module.
	 *
	 * @ticket 65015
	 *
	 * @covers WP_Script_Modules::set_translations
	 */
	public function test_set_translations_returns_true_for_registered_module() {
		$this->script_modules->register( 'test-module', '/test-module.js' );
		$result = $this->script_modules->set_translations( 'test-module', 'test-domain' );
		$this->assertTrue( $result );
	}

	/**
	 * Tests that wp_set_script_module_translations() wrapper works.
	 *
	 * @ticket 65015
	 *
	 * @covers ::wp_set_script_module_translations
	 * @covers WP_Script_Modules::set_translations
	 */
	public function test_wp_set_script_module_translations_wrapper() {
		wp_register_script_module( 'test-module', '/test-module.js' );
		$result = wp_set_script_module_translations( 'test-module', 'test-domain' );
		$this->assertTrue( $result );
	}

	/**
	 * Tests that wp_set_script_module_translations() returns false for unregistered module.
	 *
	 * @ticket 65015
	 *
	 * @covers ::wp_set_script_module_translations
	 * @covers WP_Script_Modules::set_translations
	 */
	public function test_wp_set_script_module_translations_returns_false_for_unregistered() {
		$result = wp_set_script_module_translations( 'unregistered-module', 'default' );
		$this->assertFalse( $result );
	}

	/**
	 * Tests that get_registered() returns null for unregistered module.
	 *
	 * @ticket 65015
	 *
	 * @covers WP_Script_Modules::get_registered
	 */
	public function test_get_registered_returns_null_for_unregistered_module() {
		$result = $this->script_modules->get_registered( 'unregistered-module' );
		$this->assertNull( $result );
	}

	/**
	 * Tests that get_registered() returns correct src for registered module.
	 *
	 * @ticket 65015
	 *
	 * @covers WP_Script_Modules::get_registered
	 */
	public function test_get_registered_returns_array_for_registered_module() {
		$this->script_modules->register( 'test-module', '/test-module.js' );
		$result = $this->script_modules->get_registered( 'test-module' );
		$this->assertIsArray( $result, 'get_registered() should return an array for a registered module.' );
		$this->assertSame( '/test-module.js', $result['src'], 'src should match the value passed to register().' );
		$this->assertFalse( $result['version'], 'version should default to false.' );
		$this->assertSame( array(), $result['dependencies'], 'dependencies should default to an empty array.' );
		$this->assertFalse( $result['in_footer'], 'in_footer should default to false.' );
		$this->assertSame( 'auto', $result['fetchpriority'], 'fetchpriority should default to auto.' );
	}

	/**
	 * Tests that print_script_module_translations() outputs nothing when no translations are set.
	 *
	 * @ticket 65015
	 *
	 * @covers WP_Script_Modules::print_script_module_translations
	 */
	public function test_print_script_module_translations_outputs_nothing_when_no_translations() {
		$this->script_modules->register( 'test-module', '/test-module.js' );
		$this->script_modules->enqueue( 'test-module' );

		$output = get_echo( array( $this->script_modules, 'print_script_module_translations' ) );

		$this->assertEmpty( $output );
	}

	/**
	 * Tests that print_script_module_translations() outputs nothing for non-enqueued modules.
	 *
	 * @ticket 65015
	 *
	 * @covers WP_Script_Modules::print_script_module_translations
	 */
	public function test_print_script_module_translations_outputs_nothing_for_non_enqueued() {
		$this->script_modules->register( 'test-module', '/test-module.js' );
		$this->script_modules->set_translations( 'test-module', 'default' );

		$output = get_echo( array( $this->script_modules, 'print_script_module_translations' ) );

		$this->assertEmpty( $output );
	}

	/**
	 * Tests that print_script_module_translations() auto-detects translations
	 * for enqueued modules without requiring an explicit set_translations() call.
	 *
	 * @ticket 65015
	 *
	 * @covers WP_Script_Modules::print_script_module_translations
	 * @covers ::load_script_module_textdomain
	 */
	public function test_print_script_module_translations_outputs_set_locale_data() {
		$this->script_modules->register( 'test-module', '/wp-includes/js/test-module.js' );
		$this->script_modules->enqueue( 'test-module' );

		// Provide test translations via the pre_load_script_translations filter
		// so no fixture files are needed.
		add_filter(
			'pre_load_script_translations',
			static function ( $translations, $file, $handle ) {
				if ( 'test-module' !== $handle ) {
					return $translations;
				}
				return wp_json_encode(
					array(
						'domain'      => 'messages',
						'locale_data' => array(
							'messages' => array(
								''      => array(
									'domain' => 'messages',
									'lang'   => 'es',
								),
								'Hello' => array( 'Hola' ),
							),
						),
					)
				);
			},
			10,
			3
		);

		$filtered = array();
		add_filter(
			'load_script_textdomain_relative_path',
			static function ( $relative, $src, $is_module ) use ( &$filtered ) {
				$filtered[] = compact( 'relative', 'src', 'is_module' );
				return $relative;
			},
			10,
			3
		);

		$output = get_echo( array( $this->script_modules, 'print_script_module_translations' ) );

		$this->assertCount( 1, $filtered, 'load_script_textdomain_relative_path filter should fire once for the enqueued module.' );
		foreach ( $filtered as $filter_args ) {
			$this->assertIsString( $filter_args['relative'], 'Filter should receive a string $relative argument.' );
			$this->assertIsString( $filter_args['src'], 'Filter should receive a string $src argument.' );
			$this->assertTrue( $filter_args['is_module'], 'Filter should receive $is_module=true for script modules.' );
		}

		$script_text = $this->get_inline_script_text( $output, 'wp-script-module-translation-data-test-module' );
		$this->assertNotNull( $script_text, 'Translation inline script should be printed with the expected ID.' );
		$this->assertStringContainsString( 'wp.i18n.setLocaleData', $script_text, 'Output should call wp.i18n.setLocaleData().' );
		$this->assertStringContainsString( 'Hola', $script_text, 'Output should contain the translated string.' );
	}

	/**
	 * Tests that print_script_module_translations() also outputs translations
	 * for dependencies of enqueued modules (not just directly enqueued ones).
	 *
	 * @ticket 65015
	 *
	 * @covers WP_Script_Modules::print_script_module_translations
	 * @covers ::load_script_module_textdomain
	 */
	public function test_print_script_module_translations_includes_dependencies() {
		$this->script_modules->register( 'dep-module', '/wp-includes/js/dep-module.js' );
		$this->script_modules->register( 'main-module', '/wp-includes/js/main-module.js', array( 'dep-module' ) );
		$this->script_modules->enqueue( 'main-module' );

		add_filter(
			'pre_load_script_translations',
			static function ( $translations, $file, $handle ) {
				if ( 'dep-module' !== $handle ) {
					return $translations;
				}
				return wp_json_encode(
					array(
						'locale_data' => array(
							'messages' => array(
								''      => array(
									'domain' => 'messages',
									'lang'   => 'es',
								),
								'World' => array( 'Mundo' ),
							),
						),
					)
				);
			},
			10,
			3
		);

		$filtered = array();
		add_filter(
			'load_script_textdomain_relative_path',
			static function ( $relative, $src, $is_module ) use ( &$filtered ) {
				$filtered[] = compact( 'relative', 'src', 'is_module' );
				return $relative;
			},
			10,
			3
		);

		$output = get_echo( array( $this->script_modules, 'print_script_module_translations' ) );

		// With auto-detection, the filter fires for every enqueued module and its dependencies.
		$this->assertCount( 2, $filtered, 'load_script_textdomain_relative_path filter should fire for the enqueued module and its dependency.' );
		foreach ( $filtered as $filter_args ) {
			$this->assertIsString( $filter_args['relative'], 'Filter should receive a string $relative argument.' );
			$this->assertIsString( $filter_args['src'], 'Filter should receive a string $src argument.' );
			$this->assertTrue( $filter_args['is_module'], 'Filter should receive $is_module=true for script modules.' );
		}

		$script_text = $this->get_inline_script_text( $output, 'wp-script-module-translation-data-dep-module' );
		$this->assertNotNull( $script_text, 'Dependency module translations should be printed.' );
		$this->assertStringContainsString( 'Mundo', $script_text, 'Output should contain the dependency translation.' );
	}

	/**
	 * Tests that set_translations() can override the auto-detected text domain.
	 *
	 * @ticket 65015
	 *
	 * @covers WP_Script_Modules::print_script_module_translations
	 * @covers WP_Script_Modules::set_translations
	 */
	public function test_print_script_module_translations_respects_set_translations_override() {
		$this->script_modules->register( 'test-module', '/wp-includes/js/test-module.js' );
		$this->script_modules->enqueue( 'test-module' );
		$this->script_modules->set_translations( 'test-module', 'my-plugin' );

		$seen_domain = null;
		add_filter(
			'pre_load_script_translations',
			static function ( $translations, $file, $handle, $domain ) use ( &$seen_domain ) {
				if ( 'test-module' !== $handle ) {
					return $translations;
				}
				$seen_domain = $domain;
				return wp_json_encode(
					array(
						'locale_data' => array(
							'messages' => array(
								''      => array(
									'domain' => 'my-plugin',
									'lang'   => 'es',
								),
								'Hello' => array( 'Hola' ),
							),
						),
					)
				);
			},
			10,
			4
		);

		$output = get_echo( array( $this->script_modules, 'print_script_module_translations' ) );

		$this->assertSame( 'my-plugin', $seen_domain, 'load_script_module_textdomain() should be called with the overridden domain.' );
		$this->assertStringContainsString( 'Hola', $output, 'Output should contain the translated string loaded under the overridden domain.' );
	}

	/**
	 * Provides translations for the given script modules through the `pre_load_script_translations` filter.
	 *
	 * @param string[] $ids Script module IDs.
	 */
	private function add_script_module_translations( array $ids ): void {
		add_filter(
			'pre_load_script_translations',
			static function ( $translations, $file, $handle ) use ( $ids ) {
				if ( ! in_array( $handle, $ids, true ) ) {
					return $translations;
				}
				return wp_json_encode(
					array(
						'locale_data' => array(
							'messages' => array(
								''                   => array(
									'domain' => 'messages',
									'lang'   => 'es',
								),
								"Hello from $handle" => array( "Hola desde $handle" ),
							),
						),
					)
				);
			},
			10,
			3
		);
	}

	/**
	 * Gets the IDs of the script modules that the given markup prints script tags for.
	 *
	 * @param string $markup Markup printed by print_script_module_translations() or print_script_module_data().
	 * @param string $prefix Prefix of the script tag IDs, which the script module ID follows.
	 * @return string[] Script module IDs, in the order their script tags are printed.
	 */
	private function get_printed_script_module_ids( string $markup, string $prefix ): array {
		$ids       = array();
		$processor = new WP_HTML_Tag_Processor( $markup );
		while ( $processor->next_tag( 'SCRIPT' ) ) {
			$id = $processor->get_attribute( 'id' );
			if ( is_string( $id ) && str_starts_with( $id, $prefix ) ) {
				$ids[] = substr( $id, strlen( $prefix ) );
			}
		}
		return $ids;
	}

	/**
	 * Registers a script that is printed in the footer and has the given script module dependencies.
	 *
	 * @param array<string|array<string, string>> $module_dependencies The 'module_dependencies' of the script.
	 */
	private function register_script_with_module_dependencies( array $module_dependencies ): void {
		wp_register_script(
			'script',
			'/script.js',
			array(),
			false,
			array(
				'in_footer'           => true,
				'module_dependencies' => $module_dependencies,
			)
		);
	}

	/**
	 * Tests that print_script_module_translations() outputs translations for a script module that only a script
	 * depends on, and for the static and dynamic dependencies of that script module.
	 *
	 * @ticket 66591
	 *
	 * @dataProvider data_module_dependencies_of_script
	 *
	 * @covers WP_Script_Modules::print_script_module_translations
	 * @covers WP_Script_Modules::get_loadable_script_module_ids
	 *
	 * @param array $module_dependencies The 'module_dependencies' of the script.
	 */
	public function test_print_script_module_translations_includes_module_dependencies_of_scripts( array $module_dependencies ) {
		$this->script_modules->register( 'static-dependency', '/wp-includes/js/static-dependency.js' );
		$this->script_modules->register( 'dynamic-dependency', '/wp-includes/js/dynamic-dependency.js' );
		$this->script_modules->register(
			'imported-module',
			'/wp-includes/js/imported-module.js',
			array(
				'static-dependency',
				array(
					'id'     => 'dynamic-dependency',
					'import' => 'dynamic',
				),
			)
		);
		$this->register_script_with_module_dependencies( $module_dependencies );
		wp_enqueue_script( 'script' );
		$this->add_script_module_translations( array( 'imported-module', 'static-dependency', 'dynamic-dependency' ) );

		$output = get_echo( array( $this->script_modules, 'print_script_module_translations' ) );

		$this->assertSameSets(
			array( 'imported-module', 'static-dependency', 'dynamic-dependency' ),
			$this->get_printed_script_module_ids( $output, 'wp-script-module-translation-data-' ),
			'Translations should be printed once for the imported script module and once for each of its dependencies.'
		);
		$this->assertStringContainsString( 'Hola desde imported-module', $output, 'Output should contain the translations of the imported script module.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: array<string|array<string, string>> }>
	 */
	public static function data_module_dependencies_of_script(): array {
		return array(
			'module ID'      => array( array( 'imported-module' ) ),
			'static import'  => array(
				array(
					array(
						'id'     => 'imported-module',
						'import' => 'static',
					),
				),
			),
			'dynamic import' => array(
				array(
					array(
						'id'     => 'imported-module',
						'import' => 'dynamic',
					),
				),
			),
		);
	}

	/**
	 * Tests that print_script_module_translations() outputs translations once for the script module dependency of a
	 * script, and only when that script is enqueued or is a dependency of an enqueued script.
	 *
	 * @ticket 66591
	 *
	 * @dataProvider data_enqueued_scripts_and_script_modules
	 *
	 * @covers WP_Script_Modules::print_script_module_translations
	 * @covers WP_Script_Modules::get_loadable_script_module_ids
	 *
	 * @param string[] $enqueued_scripts        Handles of the scripts to enqueue.
	 * @param string[] $enqueued_script_modules IDs of the script modules to enqueue.
	 * @param string[] $expected                IDs of the script modules that translations should be printed for.
	 */
	public function test_print_script_module_translations_includes_module_dependencies_of_enqueued_scripts_once( array $enqueued_scripts, array $enqueued_script_modules, array $expected ) {
		$this->script_modules->register( 'imported-module', '/wp-includes/js/imported-module.js' );
		$this->register_script_with_module_dependencies( array( 'imported-module' ) );
		wp_register_script( 'dependent-script', '/dependent-script.js', array( 'script' ), false, array( 'in_footer' => true ) );
		foreach ( $enqueued_scripts as $handle ) {
			wp_enqueue_script( $handle );
		}
		foreach ( $enqueued_script_modules as $id ) {
			$this->script_modules->enqueue( $id );
		}
		$this->add_script_module_translations( array( 'imported-module' ) );

		$output = get_echo( array( $this->script_modules, 'print_script_module_translations' ) );

		$this->assertSame( $expected, $this->get_printed_script_module_ids( $output, 'wp-script-module-translation-data-' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: string[], 1: string[], 2: string[] }>
	 */
	public static function data_enqueued_scripts_and_script_modules(): array {
		return array(
			'a dependency of the enqueued script'   => array( array( 'dependent-script' ), array(), array( 'imported-module' ) ),
			'a script that is not enqueued'         => array( array(), array(), array() ),
			'a script module that is also enqueued' => array( array( 'script' ), array( 'imported-module' ), array( 'imported-module' ) ),
		);
	}

	/**
	 * Tests that a missing script module dependency of a script triggers a single _doing_it_wrong() notice, even
	 * though the import map, the translations and the data all look the script module dependencies up.
	 *
	 * @ticket 66591
	 *
	 * @covers WP_Script_Modules::get_import_map
	 * @covers WP_Script_Modules::print_import_map
	 * @covers WP_Script_Modules::print_script_module_translations
	 * @covers WP_Script_Modules::print_script_module_data
	 */
	public function test_missing_module_dependency_of_script_triggers_doing_it_wrong_once() {
		$this->setExpectedIncorrectUsage( 'WP_Scripts::add_data' );

		$notices = 0;
		add_action(
			'doing_it_wrong_run',
			static function ( $function_name ) use ( &$notices ) {
				if ( 'WP_Scripts::add_data' === $function_name ) {
					++$notices;
				}
			}
		);
		$this->register_script_with_module_dependencies( array( 'does-not-exist' ) );
		wp_enqueue_script( 'script' );

		get_echo( array( $this->script_modules, 'print_import_map' ) );
		get_echo( array( $this->script_modules, 'print_script_module_translations' ) );
		get_echo( array( $this->script_modules, 'print_script_module_data' ) );

		$this->assertSame( 1, $notices, 'The missing script module dependency should trigger a single notice.' );
	}

	/**
	 * Tests that print_script_module_translations() and print_script_module_data() output for the same script
	 * modules, in the same order: the enqueued ones and the ones in the import map.
	 *
	 * @ticket 66591
	 *
	 * @covers WP_Script_Modules::print_script_module_translations
	 * @covers WP_Script_Modules::print_script_module_data
	 * @covers WP_Script_Modules::get_loadable_script_module_ids
	 */
	public function test_print_script_module_translations_and_data_output_for_the_same_script_modules() {
		$loadable_ids = array( 'enqueued-module', 'enqueued-dependency', 'imported-module', 'imported-dependency' );
		$all_ids      = array_merge( $loadable_ids, array( 'not-loadable' ) );

		$this->script_modules->register( 'enqueued-dependency', '/wp-includes/js/enqueued-dependency.js' );
		$this->script_modules->register( 'enqueued-module', '/wp-includes/js/enqueued-module.js', array( 'enqueued-dependency' ) );
		$this->script_modules->enqueue( 'enqueued-module' );
		$this->script_modules->register( 'imported-dependency', '/wp-includes/js/imported-dependency.js' );
		$this->script_modules->register( 'imported-module', '/wp-includes/js/imported-module.js', array( 'imported-dependency' ) );
		$this->script_modules->register( 'not-loadable', '/wp-includes/js/not-loadable.js' );
		$this->register_script_with_module_dependencies( array( 'imported-module' ) );
		wp_enqueue_script( 'script' );
		$this->add_script_module_translations( $all_ids );
		foreach ( $all_ids as $id ) {
			add_filter(
				"script_module_data_{$id}",
				static function ( $data ) {
					$data['foo'] = 'bar';
					return $data;
				}
			);
		}

		$translation_ids = $this->get_printed_script_module_ids(
			get_echo( array( $this->script_modules, 'print_script_module_translations' ) ),
			'wp-script-module-translation-data-'
		);
		$data_ids        = $this->get_printed_script_module_ids(
			get_echo( array( $this->script_modules, 'print_script_module_data' ) ),
			'wp-script-module-data-'
		);

		$this->assertSameSets(
			$loadable_ids,
			$translation_ids,
			'Translations should be printed for the enqueued script module, the script module that a script depends on, and their dependencies.'
		);
		$this->assertSame( $translation_ids, $data_ids, 'Data should be printed for the same script modules as translations, in the same order.' );
	}

	/**
	 * Tests that print_script_module_translations() and print_script_module_data() output for a script module that
	 * a script depends on when its dependencies include one that is not registered, or are circular.
	 *
	 * The script module is in the import map, so it can still load.
	 *
	 * @ticket 66591
	 *
	 * @dataProvider data_unregistered_or_circular_dependencies
	 *
	 * @covers WP_Script_Modules::print_script_module_translations
	 * @covers WP_Script_Modules::print_script_module_data
	 * @covers WP_Script_Modules::get_loadable_script_module_ids
	 *
	 * @param array<string, string[]> $dependencies The dependencies of each script module to register, keyed by
	 *                                              script module ID.
	 */
	public function test_print_script_module_translations_and_data_output_with_unregistered_or_circular_dependencies( array $dependencies ) {
		$ids = array_keys( $dependencies );

		foreach ( $dependencies as $id => $dependency_ids ) {
			$this->script_modules->register( $id, "/wp-includes/js/{$id}.js", $dependency_ids );
			add_filter(
				"script_module_data_{$id}",
				static function ( $data ) {
					$data['foo'] = 'bar';
					return $data;
				}
			);
		}
		$this->register_script_with_module_dependencies( array( 'imported-module' ) );
		wp_enqueue_script( 'script' );
		$this->add_script_module_translations( $ids );

		$translation_ids = $this->get_printed_script_module_ids(
			get_echo( array( $this->script_modules, 'print_script_module_translations' ) ),
			'wp-script-module-translation-data-'
		);
		$data_ids        = $this->get_printed_script_module_ids(
			get_echo( array( $this->script_modules, 'print_script_module_data' ) ),
			'wp-script-module-data-'
		);

		$this->assertSameSets( $ids, $translation_ids, 'Translations should be printed for the imported script module and its registered dependency.' );
		$this->assertSameSets( $ids, $data_ids, 'Data should be printed for the imported script module and its registered dependency.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: array<string, string[]> }>
	 */
	public static function data_unregistered_or_circular_dependencies(): array {
		return array(
			'a dependency that is not registered' => array(
				array(
					'imported-module' => array( 'dependency', 'not-registered' ),
					'dependency'      => array(),
				),
			),
			'a circular dependency'               => array(
				array(
					'imported-module' => array( 'dependency' ),
					'dependency'      => array( 'imported-module' ),
				),
			),
			'a dependency on itself'              => array(
				array(
					'imported-module' => array( 'imported-module', 'dependency' ),
					'dependency'      => array(),
				),
			),
		);
	}
}
