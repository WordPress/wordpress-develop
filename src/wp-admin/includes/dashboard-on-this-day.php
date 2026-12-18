<?php
/**
 * WordPress Dashboard "On This Day" widget.
 *
 * Lists the posts published on today's month and day in previous years,
 * grouped by year, with a per-user switch between the current user's posts
 * and everyone's, and a per-user way to hide individual posts.
 *
 * @package WordPress
 * @subpackage Administration
 * @since 7.3.0
 */

/**
 * Determines whether the On This Day dashboard widget is enabled.
 *
 * The widget is turned off by default on sites with more than 100,000
 * published posts, where listing a day's posts could be slow and long.
 *
 * @since 7.3.0
 *
 * @return bool Whether the widget is enabled.
 */
function wp_dashboard_on_this_day_is_enabled() {
	$counts  = wp_count_posts( 'post' );
	$enabled = ! isset( $counts->publish ) || (int) $counts->publish <= 100000;

	/**
	 * Filters whether the On This Day dashboard widget is registered.
	 *
	 * Returning false removes the widget entirely, including from Screen Options.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $enabled Whether the On This Day widget is enabled. Default true,
	 *                      or false if the site has more than 100,000 published posts.
	 */
	return (bool) apply_filters( 'wp_dashboard_on_this_day_enabled', $enabled );
}

/**
 * Determines whether the current user can use the On This Day dashboard widget.
 *
 * @since 7.3.0
 *
 * @return bool Whether the widget is enabled and available to the current user.
 */
function wp_dashboard_on_this_day_user_can_view() {
	return current_user_can( 'read' ) && wp_dashboard_on_this_day_is_enabled();
}

/**
 * Registers the On This Day dashboard widget.
 *
 * The widget is registered even on days with nothing to show, so it keeps its
 * Screen Options checkbox and its position in the dashboard layout. On those
 * days it is collapsed by default instead.
 *
 * When the widget is turned off in Screen Options, or the user has collapsed
 * it, no posts are queried. Its content is loaded over Ajax if it is shown or
 * expanded, the same way as the WordPress Events and News widget.
 *
 * Because postbox.js saves the collapsed state of every widget whenever any
 * widget is toggled, an automatic collapse could otherwise be saved as the
 * user's own choice. It is recorded in a user option, and undone on the next
 * day with posts, along with any collapsed state postbox.js saved for it.
 *
 * @since 7.3.0
 */
function wp_dashboard_on_this_day_setup() {
	if ( ! is_blog_admin() || ! wp_dashboard_on_this_day_user_can_view() ) {
		return;
	}

	wp_dashboard_on_this_day_handle_request();

	$user_id     = get_current_user_id();
	$screen      = get_current_screen();
	$hidden      = $screen && in_array( 'dashboard_on_this_day', get_hidden_meta_boxes( $screen ), true );
	$closed      = get_user_option( 'closedpostboxes_dashboard' );
	$closed      = is_array( $closed ) ? $closed : array();
	$is_closed   = in_array( 'dashboard_on_this_day', $closed, true );
	$auto_closed = (bool) get_user_option( 'dashboard_on_this_day_auto_closed' );
	$deferred    = $hidden || ( $is_closed && ! $auto_closed );

	if ( ! $deferred ) {
		if ( wp_dashboard_on_this_day_has_content() ) {
			if ( $auto_closed ) {
				delete_user_option( $user_id, 'dashboard_on_this_day_auto_closed' );

				/*
				 * Remove the saved collapse too, or from the next load on it
				 * would be indistinguishable from one the user chose.
				 */
				if ( $is_closed ) {
					update_user_meta( $user_id, 'closedpostboxes_dashboard', array_values( array_diff( $closed, array( 'dashboard_on_this_day' ) ) ) );
				}
			}
		} else {
			add_filter( 'postbox_classes_dashboard_dashboard_on_this_day', 'wp_dashboard_on_this_day_postbox_closed' );

			if ( ! $auto_closed ) {
				update_user_option( $user_id, 'dashboard_on_this_day_auto_closed', 1 );
			}
		}
	}

	wp_add_dashboard_widget(
		'dashboard_on_this_day',
		__( 'On This Day' ),
		'wp_dashboard_on_this_day',
		null,
		array( 'deferred' => $deferred )
	);
}

/**
 * Collapses the On This Day widget.
 *
 * @since 7.3.0
 *
 * @param string[] $classes Postbox classes.
 * @return string[] Postbox classes.
 */
function wp_dashboard_on_this_day_postbox_closed( $classes ) {
	if ( ! in_array( 'closed', $classes, true ) ) {
		$classes[] = 'closed';
	}

	return $classes;
}

/**
 * Returns the month and day to look up, in the site's timezone.
 *
 * @since 7.3.0
 *
 * @return int[] {
 *     The date being looked up.
 *
 *     @type int $month Month number, 1-12.
 *     @type int $day   Day of the month.
 *     @type int $year  The current year. Matching posts predate it.
 * }
 */
function wp_dashboard_on_this_day_get_date() {
	$now = current_datetime();

	return array(
		'month' => (int) $now->format( 'n' ),
		'day'   => (int) $now->format( 'j' ),
		'year'  => (int) $now->format( 'Y' ),
	);
}

/**
 * Returns the current user's viewing scope.
 *
 * @since 7.3.0
 *
 * @return string Either 'mine' or 'all'. Default 'mine', or 'all' for users who cannot edit posts.
 */
function wp_dashboard_on_this_day_get_scope() {
	// Users who cannot write posts have none of their own, so they always see everyone's.
	if ( ! current_user_can( 'edit_posts' ) ) {
		return 'all';
	}

	return 'all' === get_user_option( 'dashboard_on_this_day_scope' ) ? 'all' : 'mine';
}

/**
 * Stores the current user's viewing scope.
 *
 * @since 7.3.0
 *
 * @param string $scope Either 'mine' or 'all'.
 * @return bool True if the scope was valid and stored, false otherwise.
 */
function wp_dashboard_on_this_day_set_scope( $scope ) {
	if ( ! in_array( $scope, array( 'mine', 'all' ), true ) ) {
		return false;
	}

	update_user_option( get_current_user_id(), 'dashboard_on_this_day_scope', $scope );

	return true;
}

/**
 * Returns the IDs of the posts the current user has hidden from On This Day.
 *
 * Hidden posts are stored per user and per site, so hiding a post never
 * changes what anyone else sees.
 *
 * @since 7.3.0
 *
 * @return int[] Post IDs.
 */
function wp_dashboard_on_this_day_get_hidden_posts() {
	$hidden = get_user_option( 'dashboard_on_this_day_hidden_posts' );

	if ( ! is_array( $hidden ) ) {
		return array();
	}

	return array_values( array_filter( array_unique( array_map( 'intval', $hidden ) ) ) );
}

/**
 * Determines whether a post is one On This Day could list for the current user.
 *
 * @since 7.3.0
 *
 * @param int|WP_Post $post Post ID or object.
 * @return bool Whether the post can be listed.
 */
function wp_dashboard_on_this_day_is_listable_post( $post ) {
	$post = get_post( $post );

	if ( ! $post || 'publish' !== $post->post_status ) {
		return false;
	}

	$args = wp_dashboard_on_this_day_get_query_args( 'all' );

	return in_array( $post->post_type, (array) $args['post_type'], true )
		&& current_user_can( 'read_post', $post->ID );
}

/**
 * Hides a post from the current user's On This Day widget.
 *
 * @since 7.3.0
 *
 * @param int $post_id Post ID.
 * @return bool True if the post is now hidden, false if it could not be hidden.
 */
function wp_dashboard_on_this_day_hide_post( $post_id ) {
	$post_id = (int) $post_id;

	if ( $post_id <= 0 || ! wp_dashboard_on_this_day_is_listable_post( $post_id ) ) {
		return false;
	}

	$hidden = wp_dashboard_on_this_day_get_hidden_posts();

	if ( ! in_array( $post_id, $hidden, true ) ) {
		$hidden[] = $post_id;
		update_user_option( get_current_user_id(), 'dashboard_on_this_day_hidden_posts', $hidden );
	}

	return true;
}

/**
 * Restores one hidden post, or the hidden posts from this day, for the current user.
 *
 * Posts hidden from other days stay hidden.
 *
 * @since 7.3.0
 *
 * @param int $post_id Optional. Post ID to restore. Default 0, which restores
 *                     the hidden posts from this day.
 * @return bool True on success, false if the post ID is invalid.
 */
function wp_dashboard_on_this_day_restore_posts( $post_id = 0 ) {
	$post_id = (int) $post_id;

	if ( $post_id < 0 ) {
		return false;
	}

	$restore = 0 === $post_id ? wp_dashboard_on_this_day_get_hidden_posts_today() : array( $post_id );
	$hidden  = array_values( array_diff( wp_dashboard_on_this_day_get_hidden_posts(), $restore ) );

	if ( $hidden ) {
		update_user_option( get_current_user_id(), 'dashboard_on_this_day_hidden_posts', $hidden );
	} else {
		delete_user_option( get_current_user_id(), 'dashboard_on_this_day_hidden_posts' );
	}

	return true;
}

/**
 * Returns the query arguments for posts published on this day in previous years.
 *
 * @since 7.3.0
 *
 * @param string $scope Either 'mine' or 'all'.
 * @return array Query arguments for WP_Query.
 */
function wp_dashboard_on_this_day_get_query_args( $scope ) {
	$date = wp_dashboard_on_this_day_get_date();

	/**
	 * Filters the number of posts shown in the On This Day dashboard widget.
	 *
	 * @since 7.3.0
	 *
	 * @param int $number Number of posts to show. Default -1, which shows all matching posts.
	 */
	$number = (int) apply_filters( 'wp_dashboard_on_this_day_number_of_posts', -1 );

	$args = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => $number,
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
		'orderby'             => 'date',
		'order'               => 'DESC',
		'date_query'          => array(
			'relation' => 'AND',
			array(
				'month' => $date['month'],
				'day'   => $date['day'],
			),
			array(
				'before' => array(
					'year'  => $date['year'],
					'month' => 1,
					'day'   => 1,
				),
			),
		),
	);

	if ( 'mine' === $scope ) {
		$args['author'] = get_current_user_id();
	}

	/**
	 * Filters the query arguments used to find On This Day posts.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $args  Query arguments for WP_Query.
	 * @param string $scope The viewing scope, either 'mine' or 'all'.
	 */
	return apply_filters( 'wp_dashboard_on_this_day_query_args', $args, $scope );
}

/**
 * Returns posts published on this month and day in previous years.
 *
 * @since 7.3.0
 *
 * @param string|null $scope          Optional. Either 'mine' or 'all'. Default null, the stored scope.
 * @param bool        $include_hidden Optional. Whether to include posts the current user has hidden.
 *                                    Default false.
 * @return WP_Post[] Posts, newest first.
 */
function wp_dashboard_on_this_day_get_posts( $scope = null, $include_hidden = false ) {
	if ( null === $scope ) {
		$scope = wp_dashboard_on_this_day_get_scope();
	}

	$args = wp_dashboard_on_this_day_get_query_args( $scope );

	if ( ! $include_hidden ) {
		$args = wp_dashboard_on_this_day_exclude_hidden_posts( $args );
	}

	/*
	 * Only titles and permalinks are shown, so post meta is not needed. Terms
	 * are only needed when they are part of the permalink.
	 */
	$args['update_post_meta_cache'] = false;
	$args['update_post_term_cache'] = str_contains( (string) get_option( 'permalink_structure' ), '%category%' );

	$query = new WP_Query( $args );

	return $query->posts;
}

/**
 * Determines whether any post matches, without loading the posts.
 *
 * @since 7.3.0
 *
 * @param string $scope          Either 'mine' or 'all'.
 * @param bool   $include_hidden Optional. Whether to count posts the current user has hidden.
 *                               Default false.
 * @param bool   $others_only    Optional. Whether to only count posts by other authors than
 *                               the current user. Default false.
 * @return bool Whether a matching post exists.
 */
function wp_dashboard_on_this_day_has_posts( $scope, $include_hidden = false, $others_only = false ) {
	$args = wp_dashboard_on_this_day_get_query_args( $scope );

	if ( ! $include_hidden ) {
		$args = wp_dashboard_on_this_day_exclude_hidden_posts( $args );
	}

	if ( $others_only ) {
		$args['author__not_in'] = array( get_current_user_id() );
	}

	$args['posts_per_page'] = 1;
	$args['fields']         = 'ids';

	$query = new WP_Query( $args );

	return ! empty( $query->posts );
}

/**
 * Excludes the posts the current user has hidden from query arguments.
 *
 * @since 7.3.0
 *
 * @param array $args Query arguments for WP_Query.
 * @return array Query arguments for WP_Query.
 */
function wp_dashboard_on_this_day_exclude_hidden_posts( $args ) {
	$hidden = wp_dashboard_on_this_day_get_hidden_posts();

	if ( $hidden ) {
		$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $hidden );
	}

	return $args;
}

/**
 * Returns the IDs of the posts from this day the current user has hidden.
 *
 * @since 7.3.0
 *
 * @return int[] Post IDs.
 */
function wp_dashboard_on_this_day_get_hidden_posts_today() {
	$hidden = wp_dashboard_on_this_day_get_hidden_posts();

	if ( ! $hidden ) {
		return array();
	}

	$args                   = wp_dashboard_on_this_day_get_query_args( 'all' );
	$args['post__in']       = $hidden;
	$args['posts_per_page'] = -1;
	$args['fields']         = 'ids';

	$query = new WP_Query( $args );

	return array_map( 'intval', $query->posts );
}

/**
 * Determines whether the current user has hidden any of today's posts.
 *
 * @since 7.3.0
 *
 * @return bool Whether any post from this day, by anyone, is hidden.
 */
function wp_dashboard_on_this_day_has_hidden_posts_today() {
	$hidden = wp_dashboard_on_this_day_get_hidden_posts();

	if ( ! $hidden ) {
		return false;
	}

	$args                   = wp_dashboard_on_this_day_get_query_args( 'all' );
	$args['post__in']       = $hidden;
	$args['posts_per_page'] = 1;
	$args['fields']         = 'ids';

	$query = new WP_Query( $args );

	return ! empty( $query->posts );
}

/**
 * Determines whether the widget has anything to show today.
 *
 * The widget is expanded by default when anyone published on this day in
 * previous years, including posts the current user has hidden, so the
 * restore link stays reachable after the last visible post is hidden.
 *
 * @since 7.3.0
 *
 * @return bool Whether the widget has content.
 */
function wp_dashboard_on_this_day_has_content() {
	return wp_dashboard_on_this_day_has_posts( 'all', true );
}

/**
 * Determines whether everyone's posts are shown because the current user has none.
 *
 * When a user who can write posts published nothing on this day in previous
 * years, but others did, "My posts" would always be empty. Everyone's posts
 * are shown instead, with a note, and the switch is left out.
 *
 * @since 7.3.0
 *
 * @return bool Whether others' posts are shown in place of the current user's.
 */
function wp_dashboard_on_this_day_shows_others_instead() {
	return current_user_can( 'edit_posts' )
		&& ! wp_dashboard_on_this_day_has_posts( 'mine', true )
		&& wp_dashboard_on_this_day_has_posts( 'all', true, true );
}

/**
 * Determines whether the switch between "My posts" and "Everyone" is shown.
 *
 * The switch is only shown to users who can edit posts, when both they and
 * someone else published on this day. On a single-author site it never appears.
 *
 * @since 7.3.0
 *
 * @return bool Whether to show the switch.
 */
function wp_dashboard_on_this_day_should_show_scope_switch() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return false;
	}

	return wp_dashboard_on_this_day_has_posts( 'mine', true )
		&& wp_dashboard_on_this_day_has_posts( 'all', true, true );
}

/**
 * Applies a scope change or restore request made from the widget.
 *
 * Runs before any output, so it can redirect back to a clean dashboard URL.
 *
 * @since 7.3.0
 */
function wp_dashboard_on_this_day_handle_request() {
	if ( isset( $_GET['on_this_day_scope'] ) ) {
		check_admin_referer( 'dashboard-on-this-day-scope' );
		wp_dashboard_on_this_day_set_scope( sanitize_key( wp_unslash( $_GET['on_this_day_scope'] ) ) );
	} elseif ( isset( $_GET['on_this_day_restore'] ) ) {
		check_admin_referer( 'dashboard-on-this-day-restore' );
		wp_dashboard_on_this_day_restore_posts();
	} else {
		return;
	}

	wp_safe_redirect( admin_url( 'index.php' ) );
	exit;
}

/**
 * Returns a relative label for a year, such as "10 years ago".
 *
 * @since 7.3.0
 *
 * @param int $year The year posts were published in.
 * @return string The label.
 */
function wp_dashboard_on_this_day_years_ago_label( $year ) {
	$date     = wp_dashboard_on_this_day_get_date();
	$distance = max( 1, $date['year'] - (int) $year );

	return sprintf(
		/* translators: %s: Number of years. */
		_n( '%s year ago', '%s years ago', $distance ),
		number_format_i18n( $distance )
	);
}

/**
 * Renders the On This Day dashboard widget.
 *
 * @since 7.3.0
 *
 * @param mixed $data_object Unused. Passed by do_meta_boxes().
 * @param array $box {
 *     Optional. Widget data passed by do_meta_boxes().
 *
 *     @type array $args {
 *         @type bool $deferred Whether to print a placeholder and load the posts over Ajax.
 *     }
 * }
 */
function wp_dashboard_on_this_day( $data_object = '', $box = array() ) {
	if ( ! empty( $box['args']['deferred'] ) ) {
		echo '<p class="widget-loading hide-if-no-js">' . esc_html__( 'Loading&hellip;' ) . '</p>';
		return;
	}

	$others_instead = wp_dashboard_on_this_day_shows_others_instead();
	$scope          = $others_instead ? 'all' : wp_dashboard_on_this_day_get_scope();
	$posts          = wp_dashboard_on_this_day_get_posts( $scope );

	echo '<div class="on-this-day" data-nonce="' . esc_attr( wp_create_nonce( 'dashboard-on-this-day' ) ) . '">';

	if ( ! $others_instead ) {
		wp_dashboard_on_this_day_render_scope_switch( $scope );
	} elseif ( $posts ) {
		printf(
			'<p class="on-this-day-note">%s</p>',
			esc_html__( 'You did not publish anything on this day in previous years, so here are posts by others.' )
		);
	}

	if ( $posts ) {
		// Author names are only useful under "Everyone", and only when someone else published.
		$show_authors  = 'all' === $scope && wp_dashboard_on_this_day_has_posts( 'all', true, true );
		$posts_by_year = array();

		foreach ( $posts as $post ) {
			$posts_by_year[ (int) get_the_date( 'Y', $post ) ][] = $post;
		}

		krsort( $posts_by_year, SORT_NUMERIC );

		foreach ( $posts_by_year as $year => $year_posts ) {
			echo '<div class="on-this-day-year activity-block">';

			printf(
				'<h3>%1$s <span class="on-this-day-year-number">%2$s</span></h3>',
				esc_html( wp_dashboard_on_this_day_years_ago_label( $year ) ),
				esc_html( $year )
			);

			echo '<ul>';

			foreach ( $year_posts as $year_post ) {
				wp_dashboard_on_this_day_render_post( $year_post, $show_authors );
			}

			echo '</ul>';
			echo '</div>';
		}
	} else {
		wp_dashboard_on_this_day_render_empty_state( $scope );
	}

	if ( wp_dashboard_on_this_day_has_hidden_posts_today() ) {
		$restore_url = wp_nonce_url( add_query_arg( 'on_this_day_restore', '1', admin_url( 'index.php' ) ), 'dashboard-on-this-day-restore' );

		printf(
			'<p class="on-this-day-restore"><a href="%1$s">%2$s</a></p>',
			esc_url( $restore_url ),
			esc_html__( 'Restore hidden posts' )
		);
	}

	echo '</div>';
}

/**
 * Renders the switch between the current user's posts and everyone's.
 *
 * @since 7.3.0
 *
 * @param string $scope The current scope, either 'mine' or 'all'.
 */
function wp_dashboard_on_this_day_render_scope_switch( $scope ) {
	if ( ! wp_dashboard_on_this_day_should_show_scope_switch() ) {
		return;
	}

	$choices = array(
		'mine' => __( 'My posts' ),
		'all'  => __( 'Everyone' ),
	);

	echo '<div class="on-this-day-scope button-group button-small">';

	foreach ( $choices as $value => $label ) {
		$url = wp_nonce_url( add_query_arg( 'on_this_day_scope', $value, admin_url( 'index.php' ) ), 'dashboard-on-this-day-scope' );

		printf(
			'<a class="button%1$s" href="%2$s"%3$s>%4$s</a>',
			$value === $scope ? ' on-this-day-scope-current' : '',
			esc_url( $url ),
			$value === $scope ? ' aria-current="true"' : '',
			esc_html( $label )
		);
	}

	echo '</div>';
}

/**
 * Renders the message shown when the current scope has no visible posts.
 *
 * @since 7.3.0
 *
 * @param string $scope The current scope, either 'mine' or 'all'.
 */
function wp_dashboard_on_this_day_render_empty_state( $scope ) {
	if ( wp_dashboard_on_this_day_has_posts( $scope, true ) ) {
		$message = __( 'You have hidden all posts from this day.' );
	} else {
		$message = __( 'No posts were published on this day in previous years.' );
	}

	printf( '<p class="on-this-day-empty">%s</p>', esc_html( $message ) );
}

/**
 * Renders a single post row.
 *
 * Titles link to the post on the front end rather than the editor, so that
 * revisiting an old post cannot change it by accident.
 *
 * @since 7.3.0
 *
 * @param WP_Post $post        Post object.
 * @param bool    $show_author Whether to show the post author.
 */
function wp_dashboard_on_this_day_render_post( $post, $show_author ) {
	$title = get_the_title( $post );

	if ( '' === trim( $title ) ) {
		$title = __( '(no title)' );
	}

	echo '<li class="on-this-day-post">';
	echo '<span class="on-this-day-post-content">';

	printf(
		'<a href="%1$s">%2$s</a>',
		esc_url( get_permalink( $post ) ),
		esc_html( $title )
	);

	if ( $show_author ) {
		printf(
			' <span class="on-this-day-post-author">%s</span>',
			esc_html( get_the_author_meta( 'display_name', (int) $post->post_author ) )
		);
	}

	printf(
		' <button type="button" class="button-link on-this-day-hide" data-post-id="%1$d" aria-label="%2$s">%3$s</button>',
		$post->ID,
		esc_attr(
			sprintf(
				/* translators: %s: Post title. */
				__( 'Hide &#8220;%s&#8221; from On This Day' ),
				$title
			)
		),
		esc_html__( 'Hide' )
	);

	echo '</span>';
	echo '</li>';
}
