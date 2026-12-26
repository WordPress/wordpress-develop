<?php
/**
 * Unit tests covering WP_Icons_Registry functionality.
 *
 * @package WordPress
 * @since 7.1.0
 *
 * @group icons
 *
 * @coversDefaultClass WP_Icons_Registry
 */
class Icons_WpIconsRegistry_Test extends WP_UnitTestCase {

	/**
	 * @var WP_Icons_Registry
	 */
	protected $registry;

	/**
	 * Path to a temporary icon file created during a test, removed in tear_down.
	 *
	 * @var string|null
	 */
	private $temp_file = null;

	/**
	 * Registry instance in place before the test, restored in tear_down.
	 *
	 * @var WP_Icons_Registry|null
	 */
	private $original_registry = null;

	public function set_up() {
		parent::set_up();

		$this->original_registry = WP_Icons_Registry::get_instance();
		$this->set_registry_instance( null );
		$this->registry = WP_Icons_Registry::get_instance();

		$collections = WP_Icon_Collections_Registry::get_instance();
		if ( ! $collections->is_registered( 'test-collection' ) ) {
			$collections->register( 'test-collection', array( 'label' => 'Test Plugin' ) );
		}
	}

	public function tear_down() {
		$this->set_registry_instance( null );

		$collections = WP_Icon_Collections_Registry::get_instance();
		if ( $collections->is_registered( 'test-collection' ) ) {
			$collections->unregister( 'test-collection' );
		}
		if ( $collections->is_registered( 'other-collection' ) ) {
			$collections->unregister( 'other-collection' );
		}

		if ( $this->temp_file && file_exists( $this->temp_file ) ) {
			unlink( $this->temp_file );
		}
		$this->temp_file = null;

		$this->set_registry_instance( $this->original_registry );
		$this->original_registry = null;
		$this->registry          = null;
		parent::tear_down();
	}

	/**
	 * Replaces the WP_Icons_Registry singleton instance.
	 *
	 * @param WP_Icons_Registry|null $instance The instance to use.
	 */
	private function set_registry_instance( $instance ) {
		$instance_property = new ReflectionProperty( WP_Icons_Registry::class, 'instance' );
		if ( PHP_VERSION_ID < 80100 ) {
			$instance_property->setAccessible( true );
		}
		$instance_property->setValue( null, $instance );
	}

	/**
	 * Builds a unique temporary icon file path with the given extension.
	 *
	 * @param string|null $contents  File contents, or null to leave the file uncreated.
	 * @param string      $extension File extension, without the leading dot.
	 * @return string Absolute path to the temporary file.
	 */
	private function create_temp_icon_file( $contents, $extension = 'svg' ) {
		$dir             = get_temp_dir();
		$this->temp_file = trailingslashit( $dir ) . wp_unique_filename( $dir, uniqid() . '.' . $extension );
		if ( null !== $contents ) {
			file_put_contents( $this->temp_file, $contents );
		}
		return $this->temp_file;
	}

	/**
	 * Invokes the WP_Icons_Registry::sanitize_icon_content method on the registry instance.
	 *
	 * @param string $icon_content The icon SVG content to sanitize.
	 * @return string The sanitized icon SVG content.
	 */
	private function sanitize_icon_content( string $icon_content ): string {
		$method = new ReflectionMethod( $this->registry, 'sanitize_icon_content' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		return $method->invoke( $this->registry, $icon_content );
	}

	/**
	 * Provides valid namespaced icon names, including names that contain,
	 * start or end with digits, as well as underscores and hyphens.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function data_valid_icon_names() {
		return array(
			'single character'                => array( 'test-collection/a' ),
			'simple name'                     => array( 'test-collection/icon' ),
			'digit at the start'              => array( 'test-collection/1icon' ),
			'digit in the name'               => array( 'test-collection/my1icon' ),
			'digit at the end'                => array( 'test-collection/icon1' ),
			'underscore in the name'          => array( 'test-collection/my_icon' ),
			'hyphen in the name'              => array( 'test-collection/my-icon' ),
			'digit adjacent to a hyphen'      => array( 'test-collection/my-1-icon' ),
			'digit adjacent to an underscore' => array( 'test-collection/my_1_icon' ),
		);
	}

	/**
	 * @ticket 64651
	 *
	 * @dataProvider data_valid_icon_names
	 *
	 * @covers ::register
	 *
	 * @param string $name Valid icon name candidate.
	 */
	public function test_register_icon( $name ) {
		$result = $this->registry->register(
			$name,
			array(
				'label'   => 'My Icon',
				'content' => '<svg></svg>',
			)
		);

		$this->assertTrue( $result );
		$this->assertTrue( $this->registry->is_registered( $name ) );
	}

	public static function data_invalid_icon_names() {
		return array(
			'integer name'            => array( 1 ),
			'null name'               => array( null ),
			'boolean name'            => array( true ),
			'array name'              => array( array() ),
			'empty name'              => array( 'test-collection/' ),
			'uppercase at the start'  => array( 'test-collection/Icon' ),
			'uppercase in the name'   => array( 'test-collection/my-Icon' ),
			'uppercase at the end'    => array( 'test-collection/my-iconX' ),
			'underscore at the start' => array( 'test-collection/_my-icon' ),
			'underscore at the end'   => array( 'test-collection/my-icon_' ),
			'hyphen at the start'     => array( 'test-collection/-my-icon' ),
			'hyphen at the end'       => array( 'test-collection/my-icon-' ),
		);
	}

	/**
	 * @ticket 64651
	 *
	 * @covers ::register
	 *
	 * @expectedIncorrectUsage WP_Icons_Registry::register
	 */
	public function test_register_icon_twice() {
		$settings = array(
			'label'   => 'Icon',
			'content' => '<svg></svg>',
		);

		$this->assertTrue( $this->registry->register( 'test-collection/duplicate', $settings ) );
		$this->assertFalse( $this->registry->register( 'test-collection/duplicate', $settings ) );
	}

	/**
	 * @ticket 64651
	 *
	 * @dataProvider data_invalid_icon_names
	 *
	 * @covers ::register
	 *
	 * @expectedIncorrectUsage WP_Icons_Registry::register
	 *
	 * @param mixed $name Invalid icon name candidate.
	 */
	public function test_register_invalid_name( $name ) {
		$result = $this->registry->register(
			$name,
			array(
				'label'   => 'Icon',
				'content' => '<svg></svg>',
			)
		);
		$this->assertFalse( $result );
	}

	/**
	 * Should reject a non-namespaced name, since the collection is derived from
	 * the namespaced icon name in the form "collection/icon-name".
	 *
	 * @ticket 64651
	 *
	 * @covers ::register
	 *
	 * @expectedIncorrectUsage WP_Icons_Registry::register
	 */
	public function test_register_rejects_non_namespaced_name() {
		$result = $this->registry->register(
			'non-namespaced-icon',
			array(
				'label'   => 'Icon',
				'content' => '<svg></svg>',
			)
		);
		$this->assertFalse( $result );
		$this->assertFalse( $this->registry->is_registered( 'core/non-namespaced-icon' ) );
		$this->assertFalse( $this->registry->is_registered( 'non-namespaced-icon' ) );
	}

	/**
	 * Should reject `collection` passed as an icon property, since the collection
	 * is derived from the namespaced icon name instead.
	 *
	 * @ticket 64651
	 *
	 * @covers ::register
	 *
	 * @expectedIncorrectUsage WP_Icons_Registry::register
	 */
	public function test_register_rejects_collection_property() {
		$result = $this->registry->register(
			'test-collection/my-icon',
			array(
				'label'      => 'Icon',
				'content'    => '<svg></svg>',
				'collection' => 'test-collection',
			)
		);
		$this->assertFalse( $result );
	}

	/**
	 * Should fail when the name references a collection that is not registered.
	 *
	 * @ticket 64651
	 *
	 * @covers ::register
	 *
	 * @expectedIncorrectUsage WP_Icons_Registry::register
	 */
	public function test_register_rejects_unregistered_collection() {
		$result = $this->registry->register(
			'unregistered-collection/my-icon',
			array(
				'label'   => 'Icon',
				'content' => '<svg></svg>',
			)
		);
		$this->assertFalse( $result );
	}

	/**
	 * Should register an icon that provides its content through `file_path`.
	 *
	 * @ticket 64847
	 *
	 * @covers ::register
	 */
	public function test_register_icon_with_file_path() {
		$path = $this->create_temp_icon_file( '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"></svg>' );

		$result = $this->registry->register(
			'test-collection/file-path-icon',
			array(
				'label'     => 'Icon',
				'file_path' => $path,
			)
		);

		$this->assertTrue( $result );
		$this->assertTrue( $this->registry->is_registered( 'test-collection/file-path-icon' ) );

		$icon = $this->registry->get_registered_icon( 'test-collection/file-path-icon' );
		$this->assertStringContainsString( '<svg', $icon['content'] );
	}

	/**
	 * Should register an icon with its `content` sanitized.
	 *
	 * @ticket 64847
	 *
	 * @covers ::register
	 */
	public function test_register_icon_sanitizes_content() {
		$result = $this->registry->register(
			'test-collection/unsafe-content',
			array(
				'label'   => 'Icon',
				'content' => '<svg viewbox="0 0 24 24" onload="alert(1)"><path d="M0 0" /></svg>',
			)
		);

		$this->assertTrue( $result );

		$icon = $this->registry->get_registered_icon( 'test-collection/unsafe-content' );
		$this->assertEqualHTML( '<svg viewbox="0 0 24 24"><path d="M0 0" /></svg>', $icon['content'] );
	}

	/**
	 * @ticket 65795
	 *
	 * @covers ::sanitize_icon_content
	 *
	 * @dataProvider data_sanitize_icon_content
	 *
	 * @param non-falsy-string $input    The icon content to sanitize.
	 * @param non-falsy-string $expected The expected sanitized output.
	 */
	public function test_sanitize_icon_content( $input, $expected ) {
		$this->assertEqualHTML( $expected, $this->sanitize_icon_content( $input ) );
	}

	/**
	 * Provides data for {@see self::test_sanitize_icon_content()}.
	 *
	 * @return array<non-falsy-string, array{ input: non-falsy-string, expected: non-falsy-string }>
	 */
	public static function data_sanitize_icon_content(): array {
		return array(
			'allows fill and clip rules on svg'            => array(
				'input'    => '<svg fill="currentColor" fill-rule="evenodd" clip-rule="evenodd"><path d="M0 0" /></svg>',
				'expected' => '<svg fill="currentColor" fill-rule="evenodd" clip-rule="evenodd"><path d="M0 0" /></svg>',
			),
			'allows stroke attributes and style on svg'    => array(
				'input'    => '<svg style="fill: none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="10" vector-effect="non-scaling-stroke"><path d="M0 0" /></svg>',
				'expected' => '<svg style="fill: none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="10" vector-effect="non-scaling-stroke"><path d="M0 0" /></svg>',
			),
			'allows clip rule, opacity and stroke on path' => array(
				'input'    => '<svg><path d="M0 0" fill-rule="evenodd" clip-rule="evenodd" opacity="0.4" style="fill: none" stroke="currentColor" vector-effect="non-scaling-stroke" /></svg>',
				'expected' => '<svg><path d="M0 0" fill-rule="evenodd" clip-rule="evenodd" opacity="0.4" style="fill: none" stroke="currentColor" vector-effect="non-scaling-stroke" /></svg>',
			),
			'allows clip rule and stroke on polygon'       => array(
				'input'    => '<svg><polygon points="0,0 1,1" clip-rule="evenodd" stroke="currentColor" vector-effect="non-scaling-stroke" /></svg>',
				'expected' => '<svg><polygon points="0,0 1,1" clip-rule="evenodd" stroke="currentColor" vector-effect="non-scaling-stroke" /></svg>',
			),
			'allows rect'                                  => array(
				'input'    => '<svg><rect x="4" y="5" width="16" height="14" rx="2" ry="2" fill="currentColor" stroke="currentColor" transform="rotate(45)" vector-effect="non-scaling-stroke" /></svg>',
				'expected' => '<svg><rect x="4" y="5" width="16" height="14" rx="2" ry="2" fill="currentColor" stroke="currentColor" transform="rotate(45)" vector-effect="non-scaling-stroke" /></svg>',
			),
			'allows circle'                                => array(
				'input'    => '<svg><circle cx="12" cy="12" r="3" fill="currentColor" fill-rule="evenodd" clip-rule="evenodd" transform="rotate(45)" vector-effect="non-scaling-stroke" /></svg>',
				'expected' => '<svg><circle cx="12" cy="12" r="3" fill="currentColor" fill-rule="evenodd" clip-rule="evenodd" transform="rotate(45)" vector-effect="non-scaling-stroke" /></svg>',
			),
			'strips opacity on elements other than path'   => array(
				'input'    => '<svg opacity="0.4"><rect width="1" height="1" opacity="0.4" /></svg>',
				'expected' => '<svg><rect width="1" height="1" /></svg>',
			),
		);
	}

	/**
	 * Should fail to register an icon that provides both `content` and `file_path`.
	 *
	 * @ticket 64847
	 *
	 * @covers ::register
	 *
	 * @expectedIncorrectUsage WP_Icons_Registry::register
	 */
	public function test_register_icon_with_content_and_file_path() {
		$result = $this->registry->register(
			'test-collection/content-and-file-path',
			array(
				'label'     => 'Icon',
				'content'   => '<svg></svg>',
				'file_path' => '/path/to/icon.svg',
			)
		);
		$this->assertFalse( $result );
		$this->assertFalse( $this->registry->is_registered( 'test-collection/content-and-file-path' ) );
	}

	/**
	 * Should fail to register an icon that provides neither `content` nor `file_path`.
	 *
	 * @ticket 64847
	 *
	 * @covers ::register
	 *
	 * @expectedIncorrectUsage WP_Icons_Registry::register
	 */
	public function test_register_icon_without_content_or_file_path() {
		$result = $this->registry->register(
			'test-collection/no-content',
			array(
				'label' => 'Icon',
			)
		);
		$this->assertFalse( $result );
		$this->assertFalse( $this->registry->is_registered( 'test-collection/no-content' ) );
	}

	/**
	 * @ticket 64651
	 *
	 * @covers ::register
	 */
	public function test_same_name_across_collections_does_not_collide() {
		$collections = WP_Icon_Collections_Registry::get_instance();
		$collections->register( 'other-collection', array( 'label' => 'Other' ) );

		$this->assertTrue(
			$this->registry->register(
				'test-collection/shared',
				array(
					'label'   => 'Shared A',
					'content' => '<svg></svg>',
				)
			)
		);
		$this->assertTrue(
			$this->registry->register(
				'other-collection/shared',
				array(
					'label'   => 'Shared B',
					'content' => '<svg></svg>',
				)
			)
		);

		$this->assertTrue( $this->registry->is_registered( 'test-collection/shared' ) );
		$this->assertTrue( $this->registry->is_registered( 'other-collection/shared' ) );

		$icon_a = $this->registry->get_registered_icon( 'test-collection/shared' );
		$icon_b = $this->registry->get_registered_icon( 'other-collection/shared' );
		$this->assertSame( 'Shared A', $icon_a['label'] );
		$this->assertSame( 'Shared B', $icon_b['label'] );
	}

	/**
	 * @ticket 64651
	 *
	 * @covers ::unregister
	 */
	public function test_unregister_icon() {
		$this->registry->register(
			'test-collection/my-icon',
			array(
				'label'   => 'Icon',
				'content' => '<svg></svg>',
			)
		);

		$this->assertTrue( $this->registry->is_registered( 'test-collection/my-icon' ) );
		$this->assertTrue( $this->registry->unregister( 'test-collection/my-icon' ) );
		$this->assertFalse( $this->registry->is_registered( 'test-collection/my-icon' ) );
	}

	/**
	 * @ticket 64651
	 *
	 * @covers ::unregister
	 *
	 * @expectedIncorrectUsage WP_Icons_Registry::unregister
	 */
	public function test_unregister_unknown_icon() {
		$this->assertFalse( $this->registry->unregister( 'test-collection/ghost' ) );
	}

	/**
	 * @ticket 64651
	 *
	 * @covers ::get_content
	 */
	public function test_get_content_reads_from_valid_file_path() {
		$path = $this->create_temp_icon_file( '<svg><path d="M0 0"/></svg>' );

		$this->registry->register(
			'test-collection/from-file',
			array(
				'label'     => 'From File',
				'file_path' => $path,
			)
		);

		$icon = $this->registry->get_registered_icon( 'test-collection/from-file' );
		$this->assertStringContainsString( '<path', $icon['content'] );
	}

	/**
	 * @ticket 66338
	 *
	 * @covers ::get_content
	 */
	public function test_get_content_sanitizes_non_core_icon_file() {
		$path = $this->create_temp_icon_file( '<svg><script>alert( 1 )</script><path d="M0 0"/></svg>' );

		$this->registry->register(
			'test-collection/from-file',
			array(
				'label'     => 'From File',
				'file_path' => $path,
			)
		);

		$icon = $this->registry->get_registered_icon( 'test-collection/from-file' );
		$this->assertStringContainsString( '<path', $icon['content'] );
		$this->assertStringNotContainsString( '<script', $icon['content'] );
	}

	/**
	 * Should serve a core icon unsanitized (sanitizing would lowercase `viewBox`, which would fail this test).
	 *
	 * @ticket 66338
	 *
	 * @covers ::get_content
	 */
	public function test_get_content_does_not_sanitize_core_icon() {
		$icon = $this->original_registry->get_registered_icon( 'core/pencil' );
		$this->assertSame( file_get_contents( ABSPATH . WPINC . '/images/icon-library/pencil.svg' ), $icon['content'] );
	}

	/**
	 * Provides icon files that cannot yield valid content.
	 *
	 * @return array<string, array{0: string|null, 1: string}> Data sets of [ $contents, $extension ].
	 */
	public static function data_invalid_icon_files() {
		return array(
			'missing file'        => array( null, 'svg' ),
			'non-svg extension'   => array( '<svg><path d="M0 0"/></svg>', 'txt' ),
			'invalid svg content' => array( '', 'svg' ),
		);
	}

	/**
	 * @ticket 64651
	 *
	 * @dataProvider data_invalid_icon_files
	 *
	 * @covers ::get_content
	 *
	 * @param string|null $contents  File contents, or null to leave the file uncreated.
	 * @param string      $extension File extension, without the leading dot.
	 */
	public function test_get_content_returns_null_for_invalid_file( $contents, $extension ) {
		$path = $this->create_temp_icon_file( $contents, $extension );

		$this->registry->register(
			'test-collection/invalid-file',
			array(
				'label'     => 'Invalid File',
				'file_path' => $path,
			)
		);

		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
		$icon = $this->registry->get_registered_icon( 'test-collection/invalid-file' );
		remove_filter( 'wp_trigger_error_trigger_error', '__return_false' );

		$this->assertNull( $icon['content'] );
	}

	/**
	 * Should register an icon that provides a valid `keywords` array.
	 *
	 * @ticket 66158
	 */
	public function test_register_icon_with_keywords() {
		$name = 'test-collection/with-keywords';

		$result = $this->registry->register(
			$name,
			array(
				'label'    => 'Icon',
				'content'  => '<svg></svg>',
				'keywords' => array( 'alpha', 'beta' ),
			)
		);

		$this->assertTrue( $result );

		$icon = $this->registry->get_registered_icon( $name );
		$this->assertSame( array( 'alpha', 'beta' ), $icon['keywords'] );
	}

	/**
	 * Should register an icon that omits `keywords`, since the property is optional.
	 *
	 * @ticket 66158
	 */
	public function test_register_icon_without_keywords() {
		$name = 'test-collection/without-keywords';

		$result = $this->registry->register(
			$name,
			array(
				'label'   => 'Icon',
				'content' => '<svg></svg>',
			)
		);

		$this->assertTrue( $result );

		$icon = $this->registry->get_registered_icon( $name );
		$this->assertArrayNotHasKey( 'keywords', $icon );
	}

	/**
	 * Provides values that are not an array of strings.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function data_invalid_keywords() {
		return array(
			'null'                 => array( null ),
			'a string'             => array( 'alpha' ),
			'an integer'           => array( 5 ),
			'an array of integers' => array( array( 1, 2 ) ),
			'a mixed array'        => array( array( 'alpha', 5 ) ),
			'a nested array'       => array( array( array( 'alpha' ) ) ),
			'an array of null'     => array( array( null ) ),
		);
	}

	/**
	 * Should fail to register an icon whose `keywords` is not an array of strings.
	 *
	 * @ticket 66158
	 *
	 * @dataProvider data_invalid_keywords
	 * @expectedIncorrectUsage WP_Icons_Registry::register
	 *
	 * @param mixed $keywords Invalid keywords candidate.
	 */
	public function test_register_icon_with_invalid_keywords( $keywords ) {
		$name = 'test-collection/invalid-keywords';

		$result = $this->registry->register(
			$name,
			array(
				'label'    => 'Icon',
				'content'  => '<svg></svg>',
				'keywords' => $keywords,
			)
		);

		$this->assertFalse( $result );
		$this->assertFalse( $this->registry->is_registered( $name ) );
	}

	/**
	 * Should match an icon by keyword when neither its name nor its label match.
	 *
	 * @ticket 66158
	 */
	public function test_get_registered_icons_matches_keywords() {
		$this->registry->register(
			'test-collection/dove',
			array(
				'label'    => 'Dove',
				'content'  => '<svg></svg>',
				'keywords' => array( 'peace' ),
			)
		);
		$this->registry->register(
			'test-collection/anvil',
			array(
				'label'   => 'Anvil',
				'content' => '<svg></svg>',
			)
		);

		/*
		 * The search term is deliberately absent from both the name and the label,
		 * so a match can only come from the keywords.
		 */
		$icon = $this->registry->get_registered_icon( 'test-collection/dove' );
		$this->assertStringNotContainsStringIgnoringCase( 'peace', $icon['name'] );
		$this->assertStringNotContainsStringIgnoringCase( 'peace', $icon['label'] );

		$names = array_column( $this->registry->get_registered_icons( 'peace' ), 'name' );

		$this->assertContains(
			'test-collection/dove',
			$names,
			'Search results should include an icon matched only by its keyword'
		);
		$this->assertNotContains(
			'test-collection/anvil',
			$names,
			'Search results should exclude an icon that matches on no property'
		);
	}

	/**
	 * Should match keywords case-insensitively, as names and labels are.
	 *
	 * @ticket 66158
	 */
	public function test_get_registered_icons_matches_keywords_case_insensitively() {
		$this->registry->register(
			'test-collection/dove',
			array(
				'label'    => 'Dove',
				'content'  => '<svg></svg>',
				'keywords' => array( 'peace' ),
			)
		);

		$names = array_column( $this->registry->get_registered_icons( 'PEACE' ), 'name' );

		$this->assertContains( 'test-collection/dove', $names );
	}

	/**
	 * Should limit icons to one collection without loading the content of other collections.
	 *
	 * @ticket 67106
	 *
	 * @covers ::get_registered_icons_by_collection
	 */
	public function test_get_registered_icons_by_collection_skips_other_collections() {
		WP_Icon_Collections_Registry::get_instance()->register( 'other-collection', array( 'label' => 'Other' ) );

		$this->registry->register(
			'test-collection/dove',
			array(
				'label'   => 'Dove',
				'content' => '<svg></svg>',
			)
		);
		// A missing file raises an error as soon as its content is read.
		$this->registry->register(
			'other-collection/missing',
			array(
				'label'     => 'Missing',
				'file_path' => $this->create_temp_icon_file( null ),
			)
		);

		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
		$errors = did_action( 'wp_trigger_error_always_run' );
		$names  = array_column( $this->registry->get_registered_icons_by_collection( 'test-collection' ), 'name' );
		remove_filter( 'wp_trigger_error_trigger_error', '__return_false' );

		$this->assertSame( array( 'test-collection/dove' ), $names );
		$this->assertSame( $errors, did_action( 'wp_trigger_error_always_run' ), 'Content of other collections should not be loaded.' );
	}

	/**
	 * Should apply the search term and the collection together.
	 *
	 * @ticket 67106
	 *
	 * @covers ::get_registered_icons_by_collection
	 */
	public function test_get_registered_icons_by_collection_applies_search() {
		WP_Icon_Collections_Registry::get_instance()->register( 'other-collection', array( 'label' => 'Other' ) );
		$this->registry->register(
			'test-collection/dove',
			array(
				'label'   => 'Bird',
				'content' => '<svg></svg>',
			)
		);
		$this->registry->register(
			'test-collection/anvil',
			array(
				'label'   => 'Anvil',
				'content' => '<svg></svg>',
			)
		);
		$this->registry->register(
			'other-collection/dove',
			array(
				'label'   => 'Bird',
				'content' => '<svg></svg>',
			)
		);

		$names = array_column( $this->registry->get_registered_icons_by_collection( 'test-collection', 'Bird' ), 'name' );

		$this->assertSame( array( 'test-collection/dove' ), $names );
	}

	/**
	 * Should return the registered core-admin icon that replaces a Dashicon,
	 * including for Dashicons other than the first one listed for the icon.
	 *
	 * @ticket 65089
	 *
	 * @covers ::get_admin_icon_name_for_dashicon
	 */
	public function test_get_admin_icon_name_for_dashicon_returns_registered_icon() {
		$this->registry->register(
			'core-admin/envelope',
			array(
				'label'   => 'Envelope',
				'content' => '<svg></svg>',
			)
		);

		$this->assertSame(
			'core-admin/envelope',
			$this->registry->get_admin_icon_name_for_dashicon( 'dashicons-email' ),
			'First Dashicon in the mapping is replaced'
		);
		$this->assertSame(
			'core-admin/envelope',
			$this->registry->get_admin_icon_name_for_dashicon( 'dashicons-email-alt' ),
			'Alternative Dashicons are also replaced'
		);
	}

	/**
	 * Should return null when the replacement icon is not registered, so the
	 * Dashicon can still be rendered.
	 *
	 * @ticket 65089
	 *
	 * @covers ::get_admin_icon_name_for_dashicon
	 */
	public function test_get_admin_icon_name_for_dashicon_returns_null_for_unregistered_icon() {
		$this->assertNull( $this->registry->get_admin_icon_name_for_dashicon( 'dashicons-admin-post' ) );
	}

	/**
	 * Should return null for values without a replacement.
	 *
	 * @ticket 65089
	 *
	 * @covers ::get_admin_icon_name_for_dashicon
	 *
	 * @dataProvider data_get_admin_icon_name_for_dashicon_without_replacement
	 *
	 * @param mixed $value The value to look up.
	 */
	public function test_get_admin_icon_name_for_dashicon_returns_null_without_replacement( $value ) {
		$this->registry->register(
			'core-admin/pin',
			array(
				'label'   => 'Pin',
				'content' => '<svg></svg>',
			)
		);

		$this->assertNull( $this->registry->get_admin_icon_name_for_dashicon( $value ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function data_get_admin_icon_name_for_dashicon_without_replacement() {
		return array(
			'Dashicon without replacement' => array( 'dashicons-heart' ),
			'Dashicon name without prefix' => array( 'admin-post' ),
			'icon name'                    => array( 'core-admin/pin' ),
			'empty string'                 => array( '' ),
			'null'                         => array( null ),
			'array'                        => array( array( 'dashicons-admin-post' ) ),
		);
	}

	/**
	 * Should return the names of all registered icons without loading their content.
	 *
	 * @ticket 66710
	 *
	 * @covers ::get_registered_icon_names
	 */
	public function test_get_registered_icon_names_does_not_load_icon_content() {
		$this->registry->register(
			'test-collection/inline',
			array(
				'label'   => 'Inline',
				'content' => '<svg><path d="M0 0"/></svg>',
			)
		);
		$this->registry->register(
			'test-collection/missing-file',
			array(
				'label'     => 'Missing File',
				'file_path' => $this->create_temp_icon_file( null ),
			)
		);

		$error_action = new MockAction();
		add_action( 'wp_trigger_error_always_run', array( $error_action, 'action' ) );
		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );

		$this->assertSame(
			array( 'test-collection/inline', 'test-collection/missing-file' ),
			$this->registry->get_registered_icon_names(),
			'All registered icon names should be returned.'
		);
		$this->assertSame( 0, $error_action->get_call_count(), 'Icon content should not be loaded.' );
	}

	/**
	 * Should only return the names of icons matching the search term.
	 *
	 * @ticket 66710
	 *
	 * @covers ::get_registered_icon_names
	 */
	public function test_get_registered_icon_names_filters_by_search() {
		$this->registry->register(
			'test-collection/dove',
			array(
				'label'    => 'Dove',
				'content'  => '<svg><path d="M0 0"/></svg>',
				'keywords' => array( 'peace' ),
			)
		);
		$this->registry->register(
			'test-collection/arrow',
			array(
				'label'   => 'Pointer',
				'content' => '<svg><path d="M0 0"/></svg>',
			)
		);
		$this->registry->register(
			'test-collection/missing-file',
			array(
				'label'     => 'Missing File',
				'file_path' => $this->create_temp_icon_file( null ),
			)
		);

		$error_action = new MockAction();
		add_action( 'wp_trigger_error_always_run', array( $error_action, 'action' ) );
		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );

		$this->assertSame( array( 'test-collection/dove' ), $this->registry->get_registered_icon_names( 'PEACE' ), 'Keywords should match case-insensitively.' );
		$this->assertSame( array( 'test-collection/arrow' ), $this->registry->get_registered_icon_names( 'point' ), 'Labels should match.' );
		$this->assertSame( array( 'test-collection/missing-file' ), $this->registry->get_registered_icon_names( 'missing-file' ), 'Names should match.' );
		$this->assertSame( array(), $this->registry->get_registered_icon_names( 'nothing-matches' ), 'No names should be returned without a match.' );
		$this->assertSame( 0, $error_action->get_call_count(), 'Icon content should not be loaded.' );
	}
}
