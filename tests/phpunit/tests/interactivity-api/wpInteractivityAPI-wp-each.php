<?php
/**
 * Unit tests covering the data_wp_each_processor functionality of the
 * WP_Interactivity_API class.
 *
 * @package WordPress
 * @subpackage Interactivity API
 *
 * @coversDefaultClass WP_Interactivity_API
 *
 * @group interactivity-api
 */
class Tests_WP_Interactivity_API_WP_Each extends WP_UnitTestCase {
	/**
	 * Instance of WP_Interactivity_API.
	 *
	 * @var WP_Interactivity_API
	 */
	protected $interactivity;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		$this->interactivity = new WP_Interactivity_API();
		$this->interactivity->state( 'myPlugin', array( 'list' => array( 1, 2 ) ) );
		$this->interactivity->state( 'myPlugin', array( 'after' => 'after-wp-each' ) );
	}

	/**
	 * Tests that the `data-wp-each` directive doesn't do anything if it's not on
	 * a template tag.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_doesnt_do_anything_on_non_template_tags() {
		$original = '
			<div data-wp-each="myPlugin::state.list">
				<span data-wp-text="myPlugin::context.item"></span>
			</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $original, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive doesn't do anything if the array
	 * is associative instead of indexed.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_doesnt_do_anything_on_associative_arrays() {
		$this->interactivity->state(
			'myPlugin',
			array(
				'assoc' => array(
					'one' => 1,
					'two' => 2,
				),
			)
		);
		$original = '
			<template data-wp-each="myPlugin::state.assoc">
				<span data-wp-text="myPlugin::context.item"></span>
			</template>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $original, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive works with simple tags.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_simple_tags() {
		$original = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item">1</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item">2</span>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive doesn't do anything if the array is
	 * empty.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_empty_array() {
		$this->interactivity->state( 'myPlugin', array( 'empty' => array() ) );
		$original = '' .
			'<template data-wp-each="myPlugin::state.empty">' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each="myPlugin::state.empty">' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
			'</template>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive merges the item with the previous
	 * context correctly.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_merges_context_correctly() {
		$original = '' .
			'<div data-wp-context=\'myPlugin::{ "item": "New text", "id": "some-id", "after": "after-wp-each" }\'>' .
				'<template data-wp-each="myPlugin::state.list">' .
					'<span data-wp-bind--id="myPlugin::context.id" data-wp-text="myPlugin::context.item"></span>' .
				'</template>' .
				'<div data-wp-bind--id="myPlugin::context.after" data-wp-text="myPlugin::context.item">Text</div>' .
			'</div>';
		$expected = '' .
			'<div data-wp-context=\'myPlugin::{ "item": "New text", "id": "some-id", "after": "after-wp-each" }\'>' .
				'<template data-wp-each="myPlugin::state.list">' .
					'<span data-wp-bind--id="myPlugin::context.id" data-wp-text="myPlugin::context.item"></span>' .
				'</template>' .
				'<span data-wp-each-child="myPlugin::state.list" id="some-id" data-wp-bind--id="myPlugin::context.id" data-wp-text="myPlugin::context.item">1</span>' .
				'<span data-wp-each-child="myPlugin::state.list" id="some-id" data-wp-bind--id="myPlugin::context.id" data-wp-text="myPlugin::context.item">2</span>' .
				'<div id="after-wp-each" data-wp-bind--id="myPlugin::context.after" data-wp-text="myPlugin::context.item">New text</div>' .
			'</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive works with arrays from the context.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_gets_arrays_from_context() {
		$original = '' .
			'<div data-wp-context=\'myPlugin::{ "list": [ 1, 2 ] }\'>' .
				'<template data-wp-each="myPlugin::context.list">' .
					'<span data-wp-text="myPlugin::context.item"></span>' .
				'</template>' .
				'<div data-wp-bind--id="myPlugin::state.after">Text</div>' .
			'</div>';
		$expected = '' .
			'<div data-wp-context=\'myPlugin::{ "list": [ 1, 2 ] }\'>' .
				'<template data-wp-each="myPlugin::context.list">' .
					'<span data-wp-text="myPlugin::context.item"></span>' .
				'</template>' .
				'<span data-wp-each-child="myPlugin::context.list" data-wp-text="myPlugin::context.item">1</span>' .
				'<span data-wp-each-child="myPlugin::context.list" data-wp-text="myPlugin::context.item">2</span>' .
				'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>' .
			'</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive works with the default namespace.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_default_namespace() {
		$original = '' .
			'<div data-wp-interactive=\'{ "namespace": "myPlugin" }\'>' .
				'<template data-wp-each="state.list">' .
					'<span data-wp-text="context.item"></span>' .
				'</template>' .
				'<div data-wp-bind--id="state.after">Text</div>' .
			'</div>';
		$expected = '' .
			'<div data-wp-interactive=\'{ "namespace": "myPlugin" }\'>' .
				'<template data-wp-each="state.list">' .
					'<span data-wp-text="context.item"></span>' .
				'</template>' .
				'<span data-wp-each-child="myPlugin::state.list" data-wp-text="context.item">1</span>' .
				'<span data-wp-each-child="myPlugin::state.list" data-wp-text="context.item">2</span>' .
				'<div id="after-wp-each" data-wp-bind--id="state.after">Text</div>' .
			'</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive works with multiple tags per item.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_multiple_tags_per_item() {
		$original = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item">1</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item">1</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item">2</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item">2</span>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive works with void tags.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_void_tags() {
		$original = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<img data-wp-bind--id="myPlugin::context.item">' .
				'<img data-wp-bind--id="myPlugin::context.item">' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<img data-wp-bind--id="myPlugin::context.item">' .
				'<img data-wp-bind--id="myPlugin::context.item">' .
			'</template>' .
			'<img data-wp-each-child="myPlugin::state.list" id="1" data-wp-bind--id="myPlugin::context.item">' .
			'<img data-wp-each-child="myPlugin::state.list" id="1" data-wp-bind--id="myPlugin::context.item">' .
			'<img data-wp-each-child="myPlugin::state.list" id="2" data-wp-bind--id="myPlugin::context.item">' .
			'<img data-wp-each-child="myPlugin::state.list" id="2" data-wp-bind--id="myPlugin::context.item">' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive works with combinations of void and
	 * non-void tags.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_void_and_non_void_tags() {
		$original = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<img data-wp-bind--id="myPlugin::context.item">' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<img data-wp-bind--id="myPlugin::context.item">' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
			'</template>' .
			'<img data-wp-each-child="myPlugin::state.list" id="1" data-wp-bind--id="myPlugin::context.item">' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item">1</span>' .
			'<img data-wp-each-child="myPlugin::state.list" id="2" data-wp-bind--id="myPlugin::context.item">' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item">2</span>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive works with nested tags.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_nested_tags() {
		$original = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<div data-wp-bind--id="myPlugin::context.item">' .
					'id: <span data-wp-text="myPlugin::context.item"></span>' .
				'</div>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<div data-wp-bind--id="myPlugin::context.item">' .
					'id: <span data-wp-text="myPlugin::context.item"></span>' .
				'</div>' .
			'</template>' .
			'<div data-wp-each-child="myPlugin::state.list" id="1" data-wp-bind--id="myPlugin::context.item">' .
				'id: <span data-wp-text="myPlugin::context.item">1</span>' .
			'</div>' .
			'<div data-wp-each-child="myPlugin::state.list" id="2" data-wp-bind--id="myPlugin::context.item">' .
				'id: <span data-wp-text="myPlugin::context.item">2</span>' .
			'</div>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive works with nested item properties.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_nested_item_properties() {
		$this->interactivity->state(
			'myPlugin',
			array(
				'list' => array(
					array(
						'id'   => 1,
						'name' => 'one',
					),
					array(
						'id'   => 2,
						'name' => 'two',
					),
				),
			)
		);
		$original = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item.id"></span>' .
				'<span data-wp-text="myPlugin::context.item.name"></span>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item.id"></span>' .
				'<span data-wp-text="myPlugin::context.item.name"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item.id">1</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item.name">one</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item.id">2</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item.name">two</span>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive works with different item names.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_different_item_names() {
		$original = '' .
			'<template data-wp-each--myitem="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.myitem"></span>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each--myitem="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.myitem"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.myitem">1</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.myitem">2</span>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive transforms kebab-case into
	 * camelCase.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_different_item_names_transforms_camelcase() {
		$original = '' .
			'<template data-wp-each--my-item="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.myItem"></span>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each--my-item="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.myItem"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.myItem">1</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.myItem">2</span>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive doesn't work with top-level texts.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_doesnt_work_with_top_level_text() {
		$original = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'id: <span data-wp-text="myPlugin::context.item"></span>' .
			'</template>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $original, $new );

		$original = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item"></span>!' .
			'</template>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $original, $new );

		// But it should work fine with spaces and linebreaks.
		$original = '
			<template data-wp-each="myPlugin::state.list">
				<span class="test" data-wp-bind--id="myPlugin::context.item"></span>
			</template>';
		$new      = $this->interactivity->process_directives( $original );
		$p        = new WP_HTML_Tag_Processor( $new );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertSame( '1', $p->get_attribute( 'id' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertSame( '2', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-each` directive works with nested template tags.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_nested_template_tags() {
		$this->interactivity->state( 'myPlugin', array( 'list2' => array( 3, 4 ) ) );
		$original = '' .
			'<template data-wp-each--item1="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item1"></span>' .
				'<template data-wp-each--item2="myPlugin::state.list2">' .
					'<span data-wp-text="myPlugin::context.item2"></span>' .
				'</template>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each--item1="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item1"></span>' .
				'<template data-wp-each--item2="myPlugin::state.list2">' .
					'<span data-wp-text="myPlugin::context.item2"></span>' .
				'</template>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item1">1</span>' .
			'<template data-wp-each-child="myPlugin::state.list" data-wp-each--item2="myPlugin::state.list2">' .
				'<span data-wp-text="myPlugin::context.item2"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item2">3</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item2">4</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item1">2</span>' .
			'<template data-wp-each-child="myPlugin::state.list" data-wp-each--item2="myPlugin::state.list2">' .
				'<span data-wp-text="myPlugin::context.item2"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item2">3</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item2">4</span>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive works with directly nested template
	 * tags.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_directly_nested_template_tags() {
		$this->interactivity->state( 'myPlugin', array( 'list2' => array( 3, 4 ) ) );
		$original = '' .
			'<template data-wp-each--item1="myPlugin::state.list">' .
				'<template data-wp-each--item2="myPlugin::state.list2">' .
					'<span data-wp-text="myPlugin::context.item1"></span>' .
					'<span data-wp-text="myPlugin::context.item2"></span>' .
				'</template>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each--item1="myPlugin::state.list">' .
				'<template data-wp-each--item2="myPlugin::state.list2">' .
					'<span data-wp-text="myPlugin::context.item1"></span>' .
					'<span data-wp-text="myPlugin::context.item2"></span>' .
				'</template>' .
			'</template>' .
			'<template data-wp-each-child="myPlugin::state.list" data-wp-each--item2="myPlugin::state.list2">' .
				'<span data-wp-text="myPlugin::context.item1"></span>' .
				'<span data-wp-text="myPlugin::context.item2"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item1">1</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item2">3</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item1">1</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item2">4</span>' .
			'<template data-wp-each-child="myPlugin::state.list" data-wp-each--item2="myPlugin::state.list2">' .
				'<span data-wp-text="myPlugin::context.item1"></span>' .
				'<span data-wp-text="myPlugin::context.item2"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item1">2</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item2">3</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item1">2</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item2">4</span>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive works with nestded template tags
	 * that use a previous item as a list.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_nested_template_tags_using_previous_item_as_list() {
		$this->interactivity->state( 'myPlugin', array( 'list2' => array( array( 1, 2 ), array( 3, 4 ) ) ) );
		$original = '' .
			'<template data-wp-each--list="myPlugin::state.list2">' .
				'<template data-wp-each--number="myPlugin::context.list">' .
					'<span data-wp-text="myPlugin::context.number"></span>' .
				'</template>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each--list="myPlugin::state.list2">' .
				'<template data-wp-each--number="myPlugin::context.list">' .
					'<span data-wp-text="myPlugin::context.number"></span>' .
				'</template>' .
			'</template>' .
			'<template data-wp-each-child="myPlugin::state.list2" data-wp-each--number="myPlugin::context.list">' .
				'<span data-wp-text="myPlugin::context.number"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list2" data-wp-text="myPlugin::context.number">1</span>' .
			'<span data-wp-each-child="myPlugin::state.list2" data-wp-text="myPlugin::context.number">2</span>' .
			'<template data-wp-each-child="myPlugin::state.list2" data-wp-each--number="myPlugin::context.list">' .
				'<span data-wp-text="myPlugin::context.number"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list2" data-wp-text="myPlugin::context.number">3</span>' .
			'<span data-wp-each-child="myPlugin::state.list2" data-wp-text="myPlugin::context.number">4</span>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that an item of a nested `data-wp-each` directive replaces an
	 * inherited item with the same name instead of merging with it, as the
	 * client does.
	 *
	 * @ticket 67155
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_nested_items_with_the_same_name_replace_the_inherited_item() {
		$this->interactivity->state(
			'myPlugin',
			array(
				'outer' => array(
					array(
						'a' => 1,
						'b' => 2,
					),
				),
				'inner' => array( array( 'b' => 3 ) ),
			)
		);
		$original = '' .
			'<template data-wp-each="myPlugin::state.outer">' .
				'<div>' .
					'<template data-wp-each="myPlugin::state.inner">' .
						'<span class="test" data-wp-bind--data-a="myPlugin::context.item.a" data-wp-bind--data-b="myPlugin::context.item.b"></span>' .
					'</template>' .
				'</div>' .
			'</template>';
		$new      = $this->interactivity->process_directives( $original );
		$p        = new WP_HTML_Tag_Processor( $new );
		$p->next_tag(
			array(
				'tag_name'   => 'SPAN',
				'class_name' => 'test',
			)
		);
		// Skips the span inside the nested template that is kept for the client.
		while ( null === $p->get_attribute( 'data-wp-each-child' ) && $p->next_tag(
			array(
				'tag_name'   => 'SPAN',
				'class_name' => 'test',
			)
		) ) {
			continue;
		}
		$this->assertSame( 'myPlugin::state.inner', $p->get_attribute( 'data-wp-each-child' ) );
		$this->assertNull( $p->get_attribute( 'data-a' ), 'The inner item should not keep the "a" property of the outer item.' );
		$this->assertSame( '3', $p->get_attribute( 'data-b' ) );
	}

	/**
	 * Tests that the `data-wp-each` directive doesn't process unbalanced tags.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_unbalanced_tags() {
		$original = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item">' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $original, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive doesn't process unbalanced tags in
	 * nested templates.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_unbalanced_tags_in_nested_template_tags() {
		$this->interactivity->state( 'myPlugin', array( 'list2' => array( 3, 4 ) ) );
		$original = '' .
			'<template data-wp-each--item1="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item1"></span>' .
				'<template data-wp-each--item2="myPlugin::state.list2">' .
					'<span data-wp-text="myPlugin::context.item2">' .
				'</template>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $original, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive doesn't process if it doesn't get
	 * an array.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_doesnt_process_if_not_array() {
		$original = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
			'</template>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
			'</template>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';

		$this->interactivity->state( 'myPlugin', array( 'list' => null ) );
		$new = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );

		$this->interactivity->state( 'myPlugin', array( 'list' => 'Text' ) );
		$new = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );

		$this->interactivity->state( 'myPlugin', array( 'list' => 100 ) );
		$new = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );

		$this->interactivity->state( 'myPlugin', array( 'list' => false ) );
		$new = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );

		$this->interactivity->state( 'myPlugin', array( 'list' => true ) );
		$new = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests that the `data-wp-each` directive doesn't process anything if it
	 * detects manual server-side processing.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_doesnt_process_with_manual_server_directive_processing() {
		$original = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item">1</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item">2</span>' .
			'<div data-wp-bind--id="myPlugin::state.after">Text</div>';
		$expected = '' .
			'<template data-wp-each="myPlugin::state.list">' .
				'<span data-wp-text="myPlugin::context.item"></span>' .
			'</template>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item">1</span>' .
			'<span data-wp-each-child="myPlugin::state.list" data-wp-text="myPlugin::context.item">2</span>' .
			'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Tests it doesn't support multiple directives.
	 *
	 * @ticket 64106
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_doesnt_support_multiple_directives() {
		$original = '' .
			'<div data-wp-interactive="directive-each">' .
				'<template data-wp-each="myPlugin::state.list" data-wp-each--item="myPlugin::state.list">' .
					'<span data-wp-text="myPlugin::context.item"></span>' .
				'</template>' .
				'<template data-wp-each---unique-id="myPlugin::state.list">' .
					'<span data-wp-text="myPlugin::context.item"></span>' .
				'</template>' .
				'<div data-wp-bind--id="myPlugin::state.after">Text</div>' .
			'</div>';
		$expected = '' .
			'<div data-wp-interactive="directive-each">' .
				'<template data-wp-each="myPlugin::state.list" data-wp-each--item="myPlugin::state.list">' .
					'<span data-wp-text="myPlugin::context.item"></span>' .
				'</template>' .
				'<template data-wp-each---unique-id="myPlugin::state.list">' .
					'<span data-wp-text="myPlugin::context.item"></span>' .
				'</template>' .
				'<div id="after-wp-each" data-wp-bind--id="myPlugin::state.after">Text</div>' .
			'</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $expected, $new );
	}

	/**
	 * Returns the text of each `p.after` element in the processed HTML.
	 *
	 * @param string $html Processed HTML.
	 * @return string[] Text of each `p.after` element.
	 */
	private function get_after_texts( $html ) {
		preg_match_all( '#<p class="after"[^>]*>(.*?)</p>#s', $html, $matches );
		return $matches[1];
	}

	/**
	 * Tests that the context of a `data-wp-each` template doesn't reach the
	 * markup after the template, as on the client.
	 *
	 * @ticket 67187
	 *
	 * @covers ::process_directives
	 *
	 * @dataProvider data_wp_each_template_lists
	 *
	 * @param string   $items          JSON value of the list in the template's context.
	 * @param string[] $expected_items Text rendered for each item.
	 */
	public function test_wp_each_template_context_does_not_reach_the_markup_after_it( $items, $expected_items ) {
		$original = '' .
			'<div data-wp-interactive="myPlugin" data-wp-context=\'{ "text": "parent" }\'>' .
				'<template data-wp-each="context.list" data-wp-context=\'{ "list": ' . $items . ', "text": "template" }\'>' .
					'<i data-wp-text="context.text"></i>' .
				'</template>' .
				'<p class="after" data-wp-text="context.text"></p>' .
			'</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( array( 'parent' ), $this->get_after_texts( $new ), 'The markup after the template should get the parent context.' );

		// The items still get the context of the template.
		preg_match_all( '#<i data-wp-each-child[^>]*>(.*?)</i>#s', $new, $rendered_items );
		$this->assertSame( $expected_items, $rendered_items[1], 'The items should get the template context.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: string, 1: string[] }> Data provider.
	 */
	public static function data_wp_each_template_lists() {
		return array(
			'list with items'                => array( '[ 1, 2 ]', array( 'template', 'template' ) ),
			'empty list'                     => array( '[]', array() ),
			'object, which is not processed' => array( '{ "a": 1 }', array() ),
		);
	}

	/**
	 * Tests that the context of a `data-wp-each` template doesn't reach the
	 * markup after the items that were already rendered on the server.
	 *
	 * @ticket 67187
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_template_context_does_not_reach_the_markup_after_rendered_items() {
		$original = '' .
			'<div data-wp-interactive="myPlugin" data-wp-context=\'{ "text": "parent" }\'>' .
				'<template data-wp-each="context.list" data-wp-context=\'{ "list": [ 1, 2 ], "text": "template" }\'>' .
					'<i data-wp-text="context.text"></i>' .
				'</template>' .
				'<i data-wp-each-child="myPlugin::context.list" data-wp-text="context.text">template</i>' .
				'<i data-wp-each-child="myPlugin::context.list" data-wp-text="context.text">template</i>' .
				'<p class="after" data-wp-text="context.text"></p>' .
			'</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( array( 'parent' ), $this->get_after_texts( $new ), 'The markup after the rendered items should get the parent context.' );
		$this->assertSame( 2, substr_count( $new, 'data-wp-each-child' ), 'The rendered items should not be rendered again.' );
	}

	/**
	 * Tests that the HTML is still returned unchanged when the content of a
	 * `data-wp-each` template with a context is unbalanced.
	 *
	 * @ticket 67187
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_unbalanced_template_with_context_is_not_processed() {
		$original = '' .
			'<div data-wp-interactive="myPlugin" data-wp-context=\'{ "text": "parent" }\'>' .
				'<template data-wp-each="context.list" data-wp-context=\'{ "list": [ 1 ], "text": "template" }\'>' .
					'<span data-wp-text="context.text">' .
				'</template>' .
				'<p class="after" data-wp-text="context.text"></p>' .
			'</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( $original, $new );
	}

	/**
	 * Tests that the namespace of a `data-wp-each` template doesn't reach the
	 * markup after the template, as on the client.
	 *
	 * @ticket 67187
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_template_namespace_does_not_reach_the_markup_after_it() {
		$this->interactivity->state( 'otherPlugin', array( 'list' => array( 1 ) ) );
		$original = '' .
			'<div data-wp-interactive="myPlugin">' .
				'<template data-wp-each="state.list" data-wp-interactive="otherPlugin">' .
					'<i></i>' .
				'</template>' .
				'<p class="after" data-wp-text="state.after"></p>' .
			'</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( array( 'after-wp-each' ), $this->get_after_texts( $new ) );
	}

	/**
	 * Tests that the context of an element with a `data-wp-each` template
	 * doesn't reach later interactive regions in the same HTML.
	 *
	 * @ticket 67187
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_template_context_does_not_reach_later_interactive_regions() {
		$original = '' .
			'<div data-wp-interactive="myPlugin" data-wp-context=\'{ "text": "first" }\'>' .
				'<template data-wp-each="context.list" data-wp-context=\'{ "list": [ 1 ], "text": "template" }\'>' .
					'<i></i>' .
				'</template>' .
			'</div>' .
			'<div data-wp-interactive="myPlugin">' .
				'<p class="after" data-wp-text="context.text"></p>' .
			'</div>';
		$new      = $this->interactivity->process_directives( $original );
		$this->assertSame( array( '' ), $this->get_after_texts( $new ) );
	}

	/**
	 * Tests that the context of a nested `data-wp-each` template doesn't reach
	 * the markup after it or the next item of the outer `data-wp-each`.
	 *
	 * @ticket 67187
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_each_nested_template_context_does_not_reach_the_next_outer_item() {
		$original = '' .
			'<div data-wp-interactive="myPlugin" data-wp-context=\'{ "text": "parent" }\'>' .
				'<template data-wp-each="state.list">' .
					'<div>' .
						'<template data-wp-each--inner="context.inner" data-wp-context=\'{ "inner": [ 1 ], "text": "inner" }\'>' .
							'<i></i>' .
						'</template>' .
						'<p class="after" data-wp-text="context.text"></p>' .
					'</div>' .
				'</template>' .
			'</div>';
		$new      = $this->interactivity->process_directives( $original );
		// The first paragraph is the unprocessed one inside the outer template, which is kept for the client.
		$this->assertSame( array( '', 'parent', 'parent' ), $this->get_after_texts( $new ) );
	}
}
