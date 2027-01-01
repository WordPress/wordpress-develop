<?php

/**
 * Tests WP_Query::get_queried_object() and WP_Query::get_queried_object_id()
 * for singular queries before the posts are queried.
 *
 * @group query
 *
 * @covers WP_Query::get_queried_object
 * @covers WP_Query::get_queried_object_id
 */
class Tests_Query_GetQueriedObject extends WP_UnitTestCase {

	/**
	 * Post IDs, keyed by the name used in the data providers.
	 *
	 * @var int[]
	 */
	private static $ids = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::register_post_types();

		self::$ids['post']       = $factory->post->create( array( 'post_name' => 'post-27015' ) );
		self::$ids['other_post'] = $factory->post->create( array( 'post_name' => 'other-post-27015' ) );
		self::$ids['draft']      = $factory->post->create(
			array(
				'post_name'   => 'draft-27015',
				'post_status' => 'draft',
			)
		);
		self::$ids['page']       = $factory->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'page-27015',
			)
		);
		self::$ids['cpt']        = $factory->post->create(
			array(
				'post_type' => 'cpt_27015',
				'post_name' => 'cpt-27015',
			)
		);
		self::$ids['cpt_parent'] = $factory->post->create(
			array(
				'post_type' => 'cpt_tree_27015',
				'post_name' => 'parent-27015',
			)
		);
		self::$ids['cpt_child']  = $factory->post->create(
			array(
				'post_type'   => 'cpt_tree_27015',
				'post_name'   => 'child-27015',
				'post_parent' => self::$ids['cpt_parent'],
			)
		);
		self::$ids['attachment'] = $factory->attachment->create_object(
			'image-27015.jpg',
			0,
			array(
				'post_mime_type' => 'image/jpeg',
			)
		);
	}

	public function set_up() {
		parent::set_up();

		// Post types are reset before each test.
		self::register_post_types();
	}

	private static function register_post_types() {
		register_post_type( 'cpt_27015', array( 'public' => true ) );
		register_post_type(
			'cpt_tree_27015',
			array(
				'public'       => true,
				'hierarchical' => true,
			)
		);
	}

	/**
	 * Sets the permalink structure and adds the rewrite rules of the test post types.
	 *
	 * @param string $permalink_structure Permalink structure.
	 */
	private function set_up_permalinks( $permalink_structure ) {
		$this->set_permalink_structure( $permalink_structure );
		self::register_post_types();
		flush_rewrite_rules();
	}

	/**
	 * Visits a URL and returns what the main query reported during 'pre_get_posts'.
	 *
	 * @param string   $url      The URL to visit.
	 * @param callable $callback Receives the main WP_Query instance.
	 * @return mixed The return value of the callback.
	 */
	private function get_during_pre_get_posts( $url, $callback ) {
		$result = null;

		add_action(
			'pre_get_posts',
			static function ( $query ) use ( $callback, &$result ) {
				if ( $query->is_main_query() ) {
					$result = $callback( $query );
				}
			}
		);

		$this->go_to( $url );

		return $result;
	}

	/**
	 * @ticket 27015
	 *
	 * @dataProvider data_singular_requests
	 *
	 * @param string $permalink_structure Permalink structure.
	 * @param string $key                 Key of the requested post.
	 */
	public function test_singular_post_is_available_in_pre_get_posts( $permalink_structure, $key ) {
		$this->set_up_permalinks( $permalink_structure );

		$post_id = self::$ids[ $key ];
		$early   = $this->get_during_pre_get_posts(
			get_permalink( $post_id ),
			static function ( $query ) {
				return array( $query->get_queried_object_id(), $query->get_queried_object() );
			}
		);

		$this->assertSame( $post_id, $early[0], 'The queried object ID should be available before the posts are queried.' );
		$this->assertInstanceOf( 'WP_Post', $early[1], 'The queried object should be available before the posts are queried.' );
		$this->assertSame( $post_id, $early[1]->ID, 'The queried object should be the requested post.' );
		$this->assertSame( $post_id, get_queried_object_id(), 'The queried object should not change after the posts are queried.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_singular_requests() {
		$structures = array(
			'plain'          => '',
			'day and name'   => '/%year%/%monthnum%/%day%/%postname%/',
			'month and name' => '/%year%/%monthnum%/%postname%/',
			'numeric'        => '/archives/%post_id%',
			'post name'      => '/%postname%/',
		);

		$data = array();
		foreach ( $structures as $name => $structure ) {
			foreach ( array( 'post', 'page', 'cpt', 'cpt_child' ) as $key ) {
				$data[ "$key, $name" ] = array( $structure, $key );
			}
		}

		$data['attachment, plain'] = array( '', 'attachment' );

		return $data;
	}

	/**
	 * @ticket 27015
	 */
	public function test_static_front_page_is_available_in_pre_get_posts() {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::$ids['page'] );

		$early = $this->get_during_pre_get_posts(
			home_url( '/' ),
			static function ( $query ) {
				return array( $query->get_queried_object_id(), $query->is_front_page() );
			}
		);

		$this->assertSame( array( self::$ids['page'], true ), $early );
	}

	/**
	 * @ticket 27015
	 */
	public function test_conditionals_with_arguments_work_in_pre_get_posts() {
		$this->set_up_permalinks( '' );

		$early = $this->get_during_pre_get_posts(
			get_permalink( self::$ids['cpt'] ),
			static function ( $query ) {
				return array(
					$query->is_singular( 'cpt_27015' ),
					$query->is_singular( 'post' ),
					$query->is_single( 'cpt-27015' ),
					$query->is_single( 'post-27015' ),
				);
			}
		);

		$this->assertSame( array( true, false, true, false ), $early );
	}

	/**
	 * The early result must not outlive the query if the query does not return the post.
	 *
	 * @ticket 27015
	 */
	public function test_draft_is_not_the_queried_object_after_posts_are_queried() {
		add_action(
			'pre_get_posts',
			static function ( $query ) {
				$query->get_queried_object();
			}
		);

		$query = new WP_Query( array( 'p' => self::$ids['draft'] ) );

		$this->assertSame( array(), $query->posts, 'The draft should not be returned by the query.' );
		$this->assertNull( $query->get_queried_object(), 'The draft should not be the queried object.' );
		$this->assertSame( 0, $query->get_queried_object_id(), 'The draft ID should not be the queried object ID.' );
	}

	/**
	 * @ticket 27015
	 */
	public function test_queried_object_follows_changes_made_in_pre_get_posts() {
		$other_id = self::$ids['other_post'];
		$early    = array();

		add_action(
			'pre_get_posts',
			static function ( $query ) use ( $other_id, &$early ) {
				$early[] = $query->get_queried_object_id();
				$query->set( 'p', $other_id );
				$early[] = $query->get_queried_object_id();
			}
		);

		$query = new WP_Query( array( 'p' => self::$ids['post'] ) );

		$this->assertSame( array( self::$ids['post'], $other_id ), $early, 'The early result should follow the query variables.' );
		$this->assertSame( $other_id, $query->get_queried_object_id(), 'The queried object should be the post returned by the query.' );
	}

	/**
	 * @ticket 27015
	 *
	 * @dataProvider data_requests_without_a_match
	 *
	 * @param string      $query_var Query variable.
	 * @param string|null $key       Key of the post to request by ID, or null to use a missing slug.
	 */
	public function test_queried_object_is_null_in_pre_get_posts_without_a_match( $query_var, $key ) {
		$value = null === $key ? 'missing-27015' : self::$ids[ $key ];
		$early = $this->get_during_pre_get_posts(
			add_query_arg( $query_var, $value, home_url( '/' ) ),
			static function ( $query ) {
				return array( $query->is_singular(), $query->get_queried_object(), $query->get_queried_object_id() );
			}
		);

		$this->assertSame( array( true, null, 0 ), $early );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_requests_without_a_match() {
		return array(
			'missing post slug'  => array( 'name', null ),
			'missing page slug'  => array( 'pagename', null ),
			'page ID in p'       => array( 'p', 'page' ),
			'post ID in page_id' => array( 'page_id', 'post' ),
		);
	}
}
