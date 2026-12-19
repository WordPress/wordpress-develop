<?php

/**
 * @group menu
 * @group walker
 */
class Tests_Menu_Walker_Nav_Menu_Edit extends WP_UnitTestCase {

	/**
	 * @var \Walker_Nav_Menu_Edit
	 */
	private $walker;

	protected $_wp_nav_menu_max_depth;

	public function set_up() {
		global $_wp_nav_menu_max_depth;

		parent::set_up();

		/** Walker_Nav_Menu_Edit class */
		require_once ABSPATH . 'wp-admin/includes/class-walker-nav-menu-edit.php';

		$this->walker = new Walker_Nav_Menu_Edit();

		$this->_wp_nav_menu_max_depth = $_wp_nav_menu_max_depth;
	}

	public function tear_down() {
		global $_wp_nav_menu_max_depth;

		$_wp_nav_menu_max_depth = $this->_wp_nav_menu_max_depth;

		parent::tear_down();
	}

	/**
	 * @ticket 36729
	 */
	public function test_original_title_prefix_should_not_be_shown_if_empty() {
		$expected = '';

		$post_id = self::factory()->post->create();

		$item = array(
			'classes'          => array(),
			'description'      => '',
			'ID'               => $post_id,
			'menu_item_parent' => 0,
			'menu_order'       => 0,
			'object_id'        => $post_id,
			'object'           => 'post',
			'post_content'     => '',
			'post_excerpt'     => get_the_excerpt( $post_id ),
			'title'            => get_the_title( $post_id ),
			'type'             => 'foobar',
			'type_label'       => 'Foo Bar',
			'target'           => '_blank',
			'url'              => '',
			'xfn'              => '',
		);

		$this->walker->start_el( $expected, (object) $item );

		$this->assertDoesNotMatchRegularExpression( '#<p class="link-to-original">\s*Original: <a href=""></a>#', $expected );
	}

	/**
	 * @ticket 67103
	 */
	public function test_description_field_should_contain_the_stored_description() {
		$description = trim( str_repeat( 'word ', 250 ) );

		$menu_item_id = wp_update_nav_menu_item(
			wp_create_nav_menu( 'Menu' ),
			0,
			array(
				'menu-item-title'       => 'Link',
				'menu-item-url'         => 'https://example.org/',
				'menu-item-description' => $description,
				'menu-item-status'      => 'publish',
			)
		);

		$output = '';
		$this->walker->start_el( $output, wp_setup_nav_menu_item( get_post( $menu_item_id ) ) );

		$this->assertStringContainsString( '>' . $description . '</textarea>', $output );
	}

	/**
	 * A linked menu item with no label or description is stored with a single space as its content.
	 *
	 * @ticket 67103
	 */
	public function test_description_field_should_be_empty_for_the_placeholder_content() {
		$menu_item_id = wp_update_nav_menu_item(
			wp_create_nav_menu( 'Menu' ),
			0,
			array(
				'menu-item-type'      => 'taxonomy',
				'menu-item-object'    => 'category',
				'menu-item-object-id' => self::factory()->category->create(),
				'menu-item-status'    => 'publish',
			)
		);

		$this->assertSame( ' ', get_post( $menu_item_id )->post_content );

		$output = '';
		$this->walker->start_el( $output, wp_setup_nav_menu_item( get_post( $menu_item_id ) ) );

		$this->assertStringContainsString( '></textarea>', $output );
	}
}
