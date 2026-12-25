<?php
/**
 * Unit tests covering the data_wp_context_processor functionality of the
 * WP_Interactivity_API class.
 *
 * @package WordPress
 * @subpackage Interactivity API
 *
 * @since 6.5.0
 *
 * @coversDefaultClass WP_Interactivity_API
 *
 * @group interactivity-api
 */
class Tests_WP_Interactivity_API_WP_Context extends WP_UnitTestCase {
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
	}

	/**
	 * Invokes the `process_directives` method of WP_Interactivity_API class.
	 *
	 * @param string $html The HTML that needs to be processed.
	 * @return array An array containing an instance of the WP_HTML_Tag_Processor and the processed HTML.
	 */
	private function process_directives( $html ) {
		$new_html = $this->interactivity->process_directives( $html );
		$p        = new WP_HTML_Tag_Processor( $new_html );
		$p->next_tag( array( 'class_name' => 'test' ) );
		return array( $p, $new_html );
	}

	/**
	 * Tests that the `data-wp-context` directive can set a context in a custom
	 * namespace.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_sets_a_context_in_a_custom_namespace() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "id": "some-id" }\'>
				<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive can set a context in the same
	 * tag.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_can_set_a_context_in_the_same_tag() {
		$html    = '
			<div
				class="test"
				data-wp-context=\'myPlugin::{ "id": "some-id" }\'
				data-wp-bind--id="myPlugin::context.id"
			>
				Text
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive merges context in the same
	 * custom namespace.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_merges_context_in_the_same_custom_namespace() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "id1": "some-id-1" }\'>
				<div data-wp-context=\'myPlugin::{ "id2": "some-id-2" }\'>
					<div class="test" data-wp-bind--id="myPlugin::context.id1">Text</div>
					<div class="test" data-wp-bind--id="myPlugin::context.id2">Text</div>
				</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id-1', $p->get_attribute( 'id' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertSame( 'some-id-2', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive overwrites context in the same
	 * custom namespace.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_overwrites_context_in_the_same_custom_namespace() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "id": "some-id-1" }\'>
				<div data-wp-context=\'myPlugin::{ "id": "some-id-2" }\'>
					<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
				</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id-2', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive replaces the old context after a
	 * closing tag in the same custom namespace.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_replaces_old_context_after_closing_tag_in_the_same_custom_namespace() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "id": "some-id-1" }\'>
				<div data-wp-context=\'myPlugin::{ "id": "some-id-2" }\'>
					<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
				</div>
				<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id-2', $p->get_attribute( 'id' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertSame( 'some-id-1', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive merges context in different
	 * custom namespaces.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_merges_context_in_different_custom_namespaces() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "id": "some-id-1" }\'>
				<div data-wp-context=\'otherPlugin::{ "id": "some-id-2" }\'>
					<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
					<div class="test" data-wp-bind--id="otherPlugin::context.id">Text</div>
				</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id-1', $p->get_attribute( 'id' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertSame( 'some-id-2', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive doesn't throw on malformed
	 * context objects.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_doesnt_throw_on_malformed_context_objects() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ id: "some-id" }\'>
				<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertNull( $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive doesn't overwrite context on
	 * malformed context objects.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_doesnt_overwrite_context_on_malformed_context_objects() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "id": "some-id-1" }\'>
				<div data-wp-context=\'myPlugin::{ id: "some-id-2" }\'>
					<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
				</div>
				<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id-1', $p->get_attribute( 'id' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertSame( 'some-id-1', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive doesn't throw on an empty
	 * context object.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_doesnt_throw_on_empty_context() {
		$html    = '
			<div data-wp-context="">
				<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertNull( $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive doesn't overwrite the context on
	 * empty context directive.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_doesnt_overwrite_context_on_empty_context() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "id": "some-id-1" }\'>
				<div data-wp-context="">
					<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
				</div>
				<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id-1', $p->get_attribute( 'id' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertSame( 'some-id-1', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive doesn't throw on context without
	 * value.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_doesnt_throw_on_context_without_value() {
		$html    = '
			<div data-wp-context>
				<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertNull( $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive doesn't overwrite context on
	 * context without value.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_doesnt_overwrite_context_on_context_without_value() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "id": "some-id-1" }\'>
				<div data-wp-context>
					<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
				</div>
				<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id-1', $p->get_attribute( 'id' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertSame( 'some-id-1', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive works with multiple directives.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_works_with_multiple_directives() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "id": "some-id" }\' data-wp-context=\'myPlugin::{ "id": "some-id" }\'>
				<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive doesn't work without any
	 * namespace.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 * @expectedIncorrectUsage WP_Interactivity_API::evaluate
	 */
	public function test_wp_context_directive_doesnt_work_without_any_namespace() {
		$html    = '
			<div data-wp-context=\'{ "id": "some-id" }\'>
				<div class="test" data-wp-bind--id="context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertNull( $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive works with a default namespace.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_works_with_default_namespace() {
		$html    = '
			<div
			 data-wp-interactive=\'{ "namespace": "myPlugin" }\'
			 data-wp-context=\'{ "id": "some-id" }\'
			>
				<div class="test" data-wp-bind--id="context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive overrides a default namespace.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_overrides_default_namespace() {
		$html    = '
			<div
			 data-wp-interactive=\'{ "namespace": "myPlugin" }\'
			 data-wp-context=\'otherPlugin::{ "id": "some-id" }\'
			>
				<div data-wp-interactive=\'{ "namespace": "otherPlugin" }\'>
					<div class="test" data-wp-bind--id="context.id">Text</div>
				</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive overrides the default namespace
	 * with the same namespace.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_overrides_default_namespace_with_same_namespace() {
		$html    = '
			<div
			 data-wp-interactive=\'{ "namespace": "myPlugin" }\'
			 data-wp-context=\'myPlugin::{ "id": "some-id" }\'
			>
				<div class="test" data-wp-bind--id="context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive works with nested default
	 * namespaces.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_works_with_nested_default_namespaces() {
		$html    = '
			<div data-wp-interactive=\'{ "namespace": "myPlugin" }\'>
				<div data-wp-context=\'{ "id": "some-id" }\'>
					<div data-wp-interactive=\'{ "namespace": "otherPlugin" }\'>
						<div data-wp-context=\'{ "id": "other-id" }\'>
							<div class="test" data-wp-bind--id="context.id">Text</div>
							<div class="test" data-wp-bind--id="myPlugin::context.id">Text</div>
						</div>
					</div>
					<div class="test" data-wp-bind--id="context.id">Text</div>
				</div>
				<div class="test" data-wp-bind--id="context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'other-id', $p->get_attribute( 'id' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertSame( 'some-id', $p->get_attribute( 'id' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertSame( 'some-id', $p->get_attribute( 'id' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertNull( $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive works with a default namespace
	 * in the same tag.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_works_with_default_namespace_in_the_same_tag() {
		$html    = '
			<div
			 class="test"
			 data-wp-interactive=\'{ "namespace": "myPlugin" }\'
			 data-wp-context=\'{ "id": "some-id" }\'
			 data-wp-bind--id="context.id"
			>
				Text
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive merges the context in the same
	 * default namespace.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_merges_context_in_the_same_default_namespace() {
		$html    = '
			<div
				data-wp-interactive=\'{ "namespace": "myPlugin" }\'
				data-wp-context=\'{ "id1": "some-id-1" }\'
			>
				<div data-wp-context=\'{ "id2": "some-id-2" }\'>
					<div class="test" data-wp-bind--id="context.id1">Text</div>
					<div class="test" data-wp-bind--id="context.id2">Text</div>
				</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id-1', $p->get_attribute( 'id' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertSame( 'some-id-2', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive overwrites context in the same
	 * default namespace.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_overwrites_context_in_the_same_default_namespace() {
		$html    = '
			<div
				data-wp-interactive=\'{ "namespace": "myPlugin" }\'
				data-wp-context=\'{ "id": "some-id-1" }\'
			>
				<div data-wp-context=\'{ "id": "some-id-2" }\'>
					<div class="test" data-wp-bind--id="context.id">Text</div>
				</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id-2', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests that the `data-wp-context` directive replaces the old context after
	 * the closing tag in the same default namespace.
	 *
	 * @ticket 60356
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_replaces_old_context_after_closing_tag_in_the_same_default_namespace() {
		$html    = '
			<div
				data-wp-interactive=\'{ "namespace": "myPlugin" }\'
				data-wp-context=\'{ "id": "some-id-1" }\'
			>
				<div data-wp-context=\'{ "id": "some-id-2" }\'>
					<div class="test" data-wp-bind--id="context.id">Text</div>
				</div>
				<div class="test" data-wp-bind--id="context.id">Text</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'some-id-2', $p->get_attribute( 'id' ) );
		$p->next_tag( array( 'class_name' => 'test' ) );
		$this->assertSame( 'some-id-1', $p->get_attribute( 'id' ) );
	}

	/**
	 * Tests supports multiple context directives in the same element.
	 *
	 * @ticket 64106
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_supports_multiple_directives_in_the_same_element() {
		$html    = '
			<div
				data-wp-interactive="directive-context/multiple"
				data-wp-context=\'{ "prop": "parent", "parent": true }\'
			>
				<div
					data-wp-context---id2=\'other-namespace::{ "prop": true }\'
					data-wp-context=\'{ "prop": "default", "default": true }\'
					data-wp-context---id1=\'{ "prop": "id1", "id1": true }\'
				>
					<span
						class="test"
						data-wp-bind--data-test-prop="context.prop"
						data-wp-bind--data-test-parent="context.parent"
						data-wp-bind--data-test-default="context.default"
						data-wp-bind--data-test-id1="context.id1"
						data-wp-bind--data-test-other="other-namespace::context.prop"
					></span>
				</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'id1', $p->get_attribute( 'data-test-prop' ) );
		foreach ( array( 'parent', 'default', 'id1', 'other' ) as $attribute ) {
			$attr_name = "data-test-$attribute";
			$this->assertSame(
				'true',
				$p->get_attribute( $attr_name ),
				"Failed asserting that $attr_name equals 'true'"
			);
		}
	}

	/**
	 * Tests that a nested `data-wp-context` replaces an inherited array or
	 * object it redeclares instead of merging with it, as the client does.
	 *
	 * @ticket 67155
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_replaces_redeclared_arrays_and_objects() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "list": [ 1, 2, 3 ], "obj": { "a": 1, "b": 2 } }\'>
				<div data-wp-context=\'myPlugin::{ "list": [ 1, 2 ], "obj": { "b": 3 } }\'>
					<div
						class="test"
						data-wp-bind--data-list-1="myPlugin::context.list.1"
						data-wp-bind--data-list-2="myPlugin::context.list.2"
						data-wp-bind--data-obj-a="myPlugin::context.obj.a"
						data-wp-bind--data-obj-b="myPlugin::context.obj.b"
					>Text</div>
				</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( '2', $p->get_attribute( 'data-list-1' ) );
		$this->assertNull( $p->get_attribute( 'data-list-2' ), 'The redeclared list should not keep the third inherited item.' );
		$this->assertNull( $p->get_attribute( 'data-obj-a' ), 'The redeclared object should not keep the inherited "a" property.' );
		$this->assertSame( '3', $p->get_attribute( 'data-obj-b' ) );
	}

	/**
	 * Tests that a nested `data-wp-context` replaces an inherited array or
	 * object it redeclares as empty.
	 *
	 * @ticket 67155
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_replaces_arrays_and_objects_redeclared_as_empty() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "list": [ 1, 2 ], "obj": { "a": 1 } }\'>
				<div data-wp-context=\'myPlugin::{ "list": [], "obj": {} }\'>
					<div
						class="test"
						data-wp-bind--data-list-0="myPlugin::context.list.0"
						data-wp-bind--data-obj-a="myPlugin::context.obj.a"
					>Text</div>
				</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertNull( $p->get_attribute( 'data-list-0' ), 'The list redeclared as empty should not keep the inherited items.' );
		$this->assertNull( $p->get_attribute( 'data-obj-a' ), 'The object redeclared as empty should not keep the inherited "a" property.' );
	}

	/**
	 * Tests that several `data-wp-context` entries on the same element are
	 * merged with each other before they replace the inherited context, as the
	 * client does: objects are merged and arrays are replaced.
	 *
	 * @ticket 67155
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_merges_the_entries_of_the_same_element() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "user": { "name": "Parent", "role": "admin" } }\'>
				<div
					data-wp-context=\'myPlugin::{ "user": { "name": "Ana" }, "list": [ 1, 2, 3 ] }\'
					data-wp-context---extra=\'myPlugin::{ "user": { "city": "Vigo" }, "list": [ 4 ] }\'
				>
					<div
						class="test"
						data-wp-bind--data-name="myPlugin::context.user.name"
						data-wp-bind--data-city="myPlugin::context.user.city"
						data-wp-bind--data-role="myPlugin::context.user.role"
						data-wp-bind--data-list-0="myPlugin::context.list.0"
						data-wp-bind--data-list-1="myPlugin::context.list.1"
					>Text</div>
				</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'Ana', $p->get_attribute( 'data-name' ) );
		$this->assertSame( 'Vigo', $p->get_attribute( 'data-city' ) );
		$this->assertNull( $p->get_attribute( 'data-role' ), 'The merged object should replace the inherited one.' );
		$this->assertSame( '4', $p->get_attribute( 'data-list-0' ) );
		$this->assertNull( $p->get_attribute( 'data-list-1' ), 'The array of the entry with a unique ID should replace the other one.' );
	}

	/**
	 * Tests that several `data-wp-context` entries on the same element that
	 * declare the same object are merged with each other.
	 *
	 * @ticket 67155
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_merges_the_same_object_declared_by_entries_of_the_same_element() {
		$html     = '
			<div
				data-wp-interactive="myPlugin"
				data-wp-context=\'{ "user": { "name": "Ana" } }\'
				data-wp-context---extra=\'{ "user": { "city": "Vigo" } }\'
			>
				<span class="test" data-wp-text="context.user.name"></span>
			</div>
		';
		$new_html = $this->interactivity->process_directives( $html );
		$this->assertStringContainsString( '<span class="test" data-wp-text="context.user.name">Ana</span>', $new_html );
	}

	/**
	 * Tests that a nested `data-wp-context` keeps the inherited properties it
	 * doesn't redeclare, including objects and arrays.
	 *
	 * @ticket 67155
	 *
	 * @covers ::process_directives
	 */
	public function test_wp_context_directive_keeps_inherited_properties_that_are_not_redeclared() {
		$html    = '
			<div data-wp-context=\'myPlugin::{ "prop": "parent", "obj": { "a": 1 } }\'>
				<div data-wp-context=\'myPlugin::{ "other": "child" }\'>
					<div
						class="test"
						data-wp-bind--data-prop="myPlugin::context.prop"
						data-wp-bind--data-obj-a="myPlugin::context.obj.a"
						data-wp-bind--data-other="myPlugin::context.other"
					>Text</div>
				</div>
			</div>
		';
		list($p) = $this->process_directives( $html );
		$this->assertSame( 'parent', $p->get_attribute( 'data-prop' ) );
		$this->assertSame( '1', $p->get_attribute( 'data-obj-a' ) );
		$this->assertSame( 'child', $p->get_attribute( 'data-other' ) );
	}

	/**
	 * Tests that derived state reading the context with
	 * `wp_interactivity_get_context()` gets the redeclared array instead of a
	 * merge of the inherited and redeclared ones.
	 *
	 * @ticket 67155
	 *
	 * @covers ::process_directives
	 * @covers wp_interactivity_get_context
	 */
	public function test_wp_context_derived_state_gets_the_redeclared_array() {
		global $wp_interactivity;

		// wp_interactivity_get_context() reads the global instance, so it has to be the one processing the HTML.
		$original_wp_interactivity = $wp_interactivity;
		$wp_interactivity          = $this->interactivity;

		$this->interactivity->state(
			'myPlugin',
			array(
				'listJson' => function () {
					$context = wp_interactivity_get_context();
					return wp_json_encode( $context['list'] );
				},
			)
		);
		$html = '
			<div data-wp-interactive="myPlugin" data-wp-context=\'{ "list": [ 1, 2, 3 ] }\'>
				<div data-wp-context=\'{ "list": [ 1, 2 ] }\'>
					<div class="test" data-wp-bind--data-list="state.listJson">Text</div>
				</div>
			</div>
		';
		try {
			list($p) = $this->process_directives( $html );
		} finally {
			$wp_interactivity = $original_wp_interactivity;
		}
		$this->assertSame( '[1,2]', $p->get_attribute( 'data-list' ) );
	}
}
