<?php
/**
 * @group block-supports
 *
 * @ticket 66468
 *
 * @covers ::wp_apply_transform_support
 * @covers ::wp_get_transform_classes_and_styles
 */
class Tests_Block_Supports_WpApplyTransformSupport extends WP_UnitTestCase {
	/**
	 * @var string|null
	 */
	private $test_block_name;

	public function set_up() {
		parent::set_up();
		$this->test_block_name = null;
	}

	public function tear_down() {
		if ( $this->test_block_name ) {
			unregister_block_type( $this->test_block_name );
		}
		$this->test_block_name = null;
		parent::tear_down();
	}

	/**
	 * Registers a block for testing transform support.
	 *
	 * @param array $supports Transform block support configuration.
	 * @return WP_Block_Type The registered block type.
	 */
	private function register_transform_block( $supports ) {
		$this->test_block_name = 'test/transform-block';
		return register_block_type(
			$this->test_block_name,
			array(
				'api_version' => 3,
				'attributes'  => array(
					'style' => array(
						'type' => 'object',
					),
				),
				'supports'    => array( 'transform' => $supports ),
			)
		);
	}

	/**
	 * @ticket XXXXX
	 */
	public function test_rotation_is_returned_as_a_wrapper_class_and_inline_style() {
		$block_type = $this->register_transform_block(
			array(
				'rotate'     => true,
				'fitContent' => true,
			)
		);

		$this->assertSame(
			array(
				'style' => 'rotate:15deg;',
				'class' => 'has-rotation',
			),
			wp_apply_transform_support(
				$block_type,
				array( 'style' => array( 'transform' => array( 'rotate' => '15deg' ) ) )
			)
		);
	}

	/**
	 * @dataProvider data_no_wrapper_styles
	 *
	 * @param array $supports Transform block support configuration.
	 * @param mixed $rotate   Rotation value.
	 */
	public function test_no_wrapper_styles( $supports, $rotate ) {
		$block_type = $this->register_transform_block( $supports );

		$this->assertSame(
			array(),
			wp_apply_transform_support(
				$block_type,
				array( 'style' => array( 'transform' => array( 'rotate' => $rotate ) ) )
			)
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_no_wrapper_styles() {
		return array(
			'no rotate support'                  => array( array( 'scale' => true ), '15deg' ),
			'skip serialization'                 => array(
				array(
					'rotate'                          => true,
					'__experimentalSkipSerialization' => true,
				),
				'15deg',
			),
			'skip serialization of the rotation' => array(
				array(
					'rotate'                          => true,
					'__experimentalSkipSerialization' => array( 'rotate' ),
				),
				'15deg',
			),
			'no rotation'                        => array( array( 'rotate' => true ), null ),
			'invalid rotation'                   => array( array( 'rotate' => true ), 'calc(10deg + 5deg)' ),
		);
	}

	/**
	 * @ticket XXXXX
	 *
	 * @dataProvider data_translate_styles
	 *
	 * @param array $transform Transform styles.
	 * @param array $expected  Expected inline CSS and class.
	 */
	public function test_translation_is_returned_as_a_wrapper_inline_style( $transform, $expected ) {
		$block_type = $this->register_transform_block(
			array(
				'rotate'     => true,
				'translate'  => true,
				'fitContent' => true,
			)
		);

		$this->assertSame(
			$expected,
			wp_apply_transform_support( $block_type, array( 'style' => array( 'transform' => $transform ) ) )
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_translate_styles() {
		return array(
			'both axes'       => array(
				array(
					'translate' => array(
						'x' => '10px',
						'y' => '-50%',
					),
				),
				array( 'style' => '--wp--style--translate-x:10px;--wp--style--translate-y:-50%;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);' ),
			),
			'one axis'        => array( array( 'translate' => array( 'y' => '2rem' ) ), array( 'style' => '--wp--style--translate-y:2rem;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);' ) ),
			'unknown z axis'  => array(
				array(
					'translate' => array(
						'x' => '1px',
						'z' => '5px',
					),
				),
				array( 'style' => '--wp--style--translate-x:1px;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);' ),
			),
			'with a rotation' => array(
				array(
					'rotate'    => '15deg',
					'translate' => array( 'x' => '1em' ),
				),
				array(
					'style' => 'rotate:15deg;--wp--style--translate-x:1em;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);',
					'class' => 'has-rotation',
				),
			),
		);
	}

	/**
	 * @ticket XXXXX
	 */
	public function test_translation_skip_serialization_keeps_the_rotation() {
		$block_type = $this->register_transform_block(
			array(
				'rotate'                          => true,
				'translate'                       => true,
				'fitContent'                      => true,
				'__experimentalSkipSerialization' => array( 'translate' ),
			)
		);

		$this->assertSame(
			array(
				'style' => 'rotate:15deg;',
				'class' => 'has-rotation',
			),
			wp_apply_transform_support(
				$block_type,
				array(
					'style' => array(
						'transform' => array(
							'rotate'    => '15deg',
							'translate' => array( 'x' => '1em' ),
						),
					),
				)
			)
		);
	}

	/**
	 * @ticket XXXXX
	 *
	 * @dataProvider data_rotation_without_fit_class
	 *
	 * @covers ::_wp_is_zero_rotation
	 *
	 * @param array  $supports Transform block support configuration.
	 * @param string $rotate   Rotation value.
	 */
	public function test_rotation_without_fit_class( $supports, $rotate ) {
		$block_type = $this->register_transform_block( $supports );

		$this->assertSame(
			array( 'style' => "rotate:{$rotate};" ),
			wp_apply_transform_support(
				$block_type,
				array( 'style' => array( 'transform' => array( 'rotate' => $rotate ) ) )
			)
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_rotation_without_fit_class() {
		$fit_content = array(
			'rotate'     => true,
			'fitContent' => true,
		);

		return array(
			'fitContent left out' => array( array( 'rotate' => true ), '15deg' ),
			'fitContent off'      => array(
				array(
					'rotate'     => true,
					'fitContent' => false,
				),
				'15deg',
			),
			'unitless zero'       => array( $fit_content, '0' ),
			'zero degrees'        => array( $fit_content, '0deg' ),
			'negative zero'       => array( $fit_content, '-0deg' ),
			'signed zero radians' => array( $fit_content, '+0.0rad' ),
			'zero gradians'       => array( $fit_content, '.0grad' ),
			'zero turns'          => array( $fit_content, '0TURN' ),
		);
	}

	/**
	 * @ticket XXXXX
	 */
	public function test_classes_and_styles_ignore_block_support() {
		$this->assertSame(
			array(
				'style' => 'rotate:-0.25turn;',
				'class' => 'has-rotation',
			),
			wp_get_transform_classes_and_styles(
				array( 'style' => array( 'transform' => array( 'rotate' => '-0.25turn' ) ) )
			)
		);
	}

	/**
	 * @dataProvider data_no_classes_and_styles
	 *
	 * @param mixed $block_attributes Block attributes.
	 */
	public function test_no_classes_and_styles( $block_attributes ) {
		$this->assertSame( array(), wp_get_transform_classes_and_styles( $block_attributes ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_no_classes_and_styles() {
		return array(
			'non-array attributes' => array( null ),
			'no style'             => array( array() ),
			'non-array transform'  => array( array( 'style' => array( 'transform' => '15deg' ) ) ),
			'invalid rotation'     => array( array( 'style' => array( 'transform' => array( 'rotate' => '15' ) ) ) ),
		);
	}

	/**
	 * @ticket XXXXX
	 *
	 * @covers ::_wp_is_zero_rotation
	 */
	public function test_classes_and_styles_add_no_class_for_a_zero_rotation() {
		$this->assertSame(
			array( 'style' => 'rotate:-0turn;' ),
			wp_get_transform_classes_and_styles(
				array( 'style' => array( 'transform' => array( 'rotate' => '-0turn' ) ) )
			)
		);
	}

	/**
	 * @ticket XXXXX
	 *
	 * @dataProvider data_is_zero_rotation
	 *
	 * @covers ::_wp_is_zero_rotation
	 *
	 * @param mixed $rotate   Rotation value.
	 * @param bool  $expected Whether the rotation is a zero angle.
	 */
	public function test_is_zero_rotation( $rotate, $expected ) {
		$this->assertSame( $expected, _wp_is_zero_rotation( $rotate ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_is_zero_rotation() {
		return array(
			'unitless zero'       => array( '0', true ),
			'repeated zero'       => array( '00', true ),
			'zero degrees'        => array( '0deg', true ),
			'negative zero'       => array( '-0deg', true ),
			'signed zero radians' => array( '+0.0rad', true ),
			'zero gradians'       => array( '.0grad', true ),
			'uppercase unit'      => array( '0TURN', true ),
			'rotation'            => array( '15deg', false ),
			'small rotation'      => array( '0.5deg', false ),
			'negative turn'       => array( '-0.25turn', false ),
			'unitless number'     => array( '10', false ),
			'length unit'         => array( '0px', false ),
			'inner space'         => array( '0 deg', false ),
			'trailing newline'    => array( "0deg\n", false ),
			'calc'                => array( 'calc(0deg)', false ),
			'empty string'        => array( '', false ),
			'integer zero'        => array( 0, false ),
			'null'                => array( null, false ),
		);
	}
}
