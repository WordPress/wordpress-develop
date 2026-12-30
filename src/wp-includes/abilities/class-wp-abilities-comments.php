<?php
/**
 * Abilities API: WP_Abilities_Comments class.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Core class used to register comment-related abilities.
 *
 * Registers the `core/comment-create`, `core/comment-update`, and `core/comment-delete` abilities,
 * which write reader comments, and the read-only `core/comments-query` ability, which lists the reader comments on
 * the content items of the post types exposed to abilities via `show_in_abilities`, filtered
 * by any of comment IDs, content item, parent comment, and status. Editorial notes,
 * reactions, pingbacks, and trackbacks are left out, and so are the comments on attachments,
 * which the content abilities leave out too.
 *
 * Every returned comment is readable by the current user, and the totals only count the
 * comments the current user can read. A comment is readable when its content item is
 * readable, see {@see self::can_read_post()}, and it is approved, it is the current user's
 * own comment, the current user can moderate comments, or the current user can edit it.
 *
 * Only register() is public. The ability callbacks are closures that call private
 * methods, so callers go through the Abilities API, such as
 * `wp_get_ability( 'core/comments-query' )->execute()`, which validates the input and
 * checks permissions before running them.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Comments {

	/**
	 * The ability category used for comment abilities.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private const CATEGORY = 'content';

	/**
	 * Default number of comments returned per page, unless `where` lists comments by ID.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const DEFAULT_PER_PAGE = 10;

	/**
	 * Maximum number of comments returned per page.
	 *
	 * The `ids` list in `where` holds at most this many values, so the comments it lists
	 * fit on one page.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const MAX_PER_PAGE = 100;

	/**
	 * Default field paths returned when the caller does not request a field subset.
	 *
	 * @since 7.3.0
	 * @var list<string>
	 */
	private const DEFAULT_FIELDS = array( 'id', 'type', 'post', 'parent', 'author.name', 'date', 'content.rendered', 'status' );

	/**
	 * The statuses a comment can be queried in, mapped to their stored `comment_approved` values.
	 *
	 * @since 7.3.0
	 * @var array<string, string>
	 */
	private const STATUSES = array(
		'approved' => '1',
		'hold'     => '0',
		'spam'     => 'spam',
		'trash'    => 'trash',
	);

	/**
	 * The statuses `core/comment-update` can set.
	 *
	 * `unspam` and `untrash` put a comment in spam or in the trash back to the status it had
	 * before. Moving a comment to the trash is the job of `core/comment-delete`.
	 *
	 * @since 7.3.0
	 * @var list<string>
	 */
	private const SETTABLE_STATUSES = array( 'approved', 'hold', 'spam', 'unspam', 'untrash' );

	/**
	 * Registers the comment abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		/*
		 * Comments are read on the content items of the post types exposed to abilities. Without
		 * such a post type, there is no comment to read, so no comment ability is registered.
		 */
		if ( empty( $this->get_exposed_post_types() ) ) {
			return;
		}

		$this->register_comments_query();
		$this->register_comment_write_abilities();
	}

	/**
	 * Registers the read-only `core/comments-query` ability.
	 *
	 * @since 7.3.0
	 */
	private function register_comments_query(): void {
		wp_register_ability(
			'core/comments-query',
			array(
				'label'               => __( 'Query Comments' ),
				'description'         => __( 'Retrieves a paginated list of the reader comments that the current user can read on the content items that `core/content-query` supports. Comments can be filtered by IDs, content item, parent comment, and status. By default only approved comments are returned, unless the comments are selected by ID. Requires an authenticated user. Filtering by a status other than `approved` requires the capability to moderate comments, or a content item the current user can edit.' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $this->get_comments_query_input_schema(),
				'output_schema'       => $this->get_comments_query_output_schema(),
				'execute_callback'    => function ( $input = array() ) {
					return $this->execute_comments_query( rest_sanitize_object( $input ) );
				},
				'permission_callback' => function ( $input = array() ) {
					return $this->check_query_permission( $input );
				},
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
				),
			)
		);
	}

	/**
	 * Registers the `core/comment-create`, `core/comment-update`, and `core/comment-delete` abilities.
	 *
	 * @since 7.3.0
	 */
	private function register_comment_write_abilities(): void {
		wp_register_ability(
			'core/comment-create',
			array(
				'label'               => __( 'Create Comment' ),
				'description'         => __( 'Adds a reader comment, or a reply to one, on a content item that `core/content-query` supports. The comment is added as the current user, who must be logged in and able to read the item. WordPress sets the author and the moderation status, and applies its usual checks for duplicate comments and comments that come too fast. A comment that needs moderation is returned with the `hold` status.' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $this->get_comment_create_input_schema(),
				'output_schema'       => $this->get_comment_output_schema(),
				'execute_callback'    => function ( $input ) {
					return $this->execute_comment_create( rest_sanitize_object( $input ) );
				},
				'permission_callback' => function ( $input ) {
					return $this->check_comment_create_permission( $input );
				},
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
						'open_world'  => true,
					),
					'public'      => true,
				),
			)
		);

		wp_register_ability(
			'core/comment-update',
			array(
				'label'               => __( 'Update Comment' ),
				'description'         => __( 'Changes the text of a reader comment, or moderates it with `status`: `approved`, `hold` or `spam`. The statuses `unspam` and `untrash` put a comment in spam or in the Trash back to the status it had before, as Not Spam and Restore do on the Comments screen. To move a comment to the Trash, use `core/comment-delete`. Changing the text requires the capability to edit the comment. Changing the status requires that capability or the capability to moderate comments. The comment must be on a content item the current user can read.' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $this->get_comment_update_input_schema(),
				'output_schema'       => $this->get_comment_output_schema(),
				'execute_callback'    => function ( $input ) {
					return $this->execute_comment_update( rest_sanitize_object( $input ) );
				},
				'permission_callback' => function ( $input ) {
					return $this->check_comment_write_permission( $input, true );
				},
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
						'open_world'  => true,
					),
					'public'      => true,
				),
			)
		);

		wp_register_ability(
			'core/comment-delete',
			array(
				'label'               => __( 'Delete Comment' ),
				'description'         => __( 'Moves a reader comment to the Trash, where it keeps the status it had, so `core/comment-update` can restore it with `untrash`. Set `permanent` to true to delete the comment for good instead, which cannot be undone and also works on a comment in the Trash or in spam. When the Trash is turned off, a comment can only be deleted permanently. Requires the capability to edit the comment or to moderate comments.' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $this->get_comment_delete_input_schema(),
				'output_schema'       => $this->get_comment_delete_output_schema(),
				'execute_callback'    => function ( $input ) {
					return $this->execute_comment_delete( rest_sanitize_object( $input ) );
				},
				'permission_callback' => function ( $input ) {
					return $this->check_comment_write_permission( $input, false );
				},
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
						'open_world'  => false,
					),
					'public'      => true,
				),
			)
		);
	}

	/**
	 * Permission callback for the `core/comment-create` ability.
	 *
	 * Requires a logged-in user who can read the content item that `data.post` names. Whether
	 * the item accepts comments is left to {@see wp_handle_comment_submission()}.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input The ability input, which is not prepared when
	 *                     WP_Ability::check_permissions() is called directly.
	 * @return bool Whether the request may proceed.
	 */
	private function check_comment_create_permission( $input ): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$data    = WP_Abilities_Utils::get_input_object( rest_sanitize_object( $input ), 'data' ) ?? array();
		$post_id = WP_Abilities_Utils::parse_filter_int( $data['post'] ?? null, 1 );
		$post    = null !== $post_id ? get_post( $post_id ) : null;

		return $post instanceof WP_Post && $this->can_read_post( $post );
	}

	/**
	 * Permission callback for the `core/comment-update` and `core/comment-delete` abilities.
	 *
	 * Requires a logged-in user and a readable comment. Changing the text needs `edit_comment`.
	 * Changing the status, or deleting, needs `edit_comment` or `moderate_comments`, as in the
	 * REST comments controller. When `where` names no readable comment, callers who can edit
	 * posts or moderate comments get the not found error, and everyone else gets false.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input     The ability input, which is not prepared when
	 *                         WP_Ability::check_permissions() is called directly.
	 * @param bool  $is_update Whether the ability is `core/comment-update`, which sends `data`,
	 *                         rather than `core/comment-delete`.
	 * @return bool|WP_Error True if the request may proceed, false or the not found error otherwise.
	 */
	private function check_comment_write_permission( $input, bool $is_update ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$input   = rest_sanitize_object( $input );
		$comment = $this->get_requested_comment( WP_Abilities_Utils::get_input_object( $input, 'where' ) ?? array() );
		if ( ! $comment ) {
			return current_user_can( 'moderate_comments' ) || current_user_can( 'edit_posts' ) ? $this->get_comment_not_found_error() : false;
		}

		$can_edit = current_user_can( 'edit_comment', (int) $comment->comment_ID );
		$data     = $is_update ? WP_Abilities_Utils::get_input_object( $input, 'data' ) ?? array() : array();

		if ( isset( $data['content'] ) && ! $can_edit ) {
			return false;
		}

		if ( ! $is_update || isset( $data['status'] ) ) {
			return $can_edit || current_user_can( 'moderate_comments' );
		}

		return true;
	}

	/**
	 * Executes the `core/comment-create` ability.
	 *
	 * The comment is added with wp_handle_comment_submission(), as when a comment is posted
	 * from the front end, so the usual checks apply: comments open, duplicate and flood checks,
	 * the author and the moderation status. The errors it returns get an HTTP status.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $input The ability input, as prepared by WP_Ability::execute().
	 * @return array<string, mixed>|WP_Error The created comment, or a WP_Error on failure.
	 */
	private function execute_comment_create( array $input ) {
		$data    = WP_Abilities_Utils::get_input_object( $input, 'data' ) ?? array();
		$post_id = WP_Abilities_Utils::parse_filter_int( $data['post'] ?? null, 1 );
		$post    = null !== $post_id ? get_post( $post_id ) : null;
		if ( ! $post instanceof WP_Post || ! $this->can_read_post( $post ) ) {
			return new WP_Error(
				'comment_post_not_found',
				__( 'The requested content item was not found.' ),
				array( 'status' => 404 )
			);
		}

		$parent_id = WP_Abilities_Utils::parse_filter_int( $data['parent'] ?? 0, 0 ) ?? 0;
		if ( $parent_id > 0 ) {
			$parent = get_comment( $parent_id );
			if ( ! $parent instanceof WP_Comment || (int) $parent->comment_post_ID !== $post->ID || ! $this->can_read_comment( $parent ) ) {
				return new WP_Error(
					'comment_invalid_parent',
					__( 'The parent comment must be a readable comment on the same content item.' ),
					array( 'status' => 400 )
				);
			}
		}

		$comment = wp_handle_comment_submission(
			array(
				'comment_post_ID' => $post->ID,
				'comment'         => is_string( $data['content'] ?? null ) ? $data['content'] : '',
				'comment_parent'  => $parent_id,
			)
		);
		if ( is_wp_error( $comment ) ) {
			return $this->get_submission_error( $comment );
		}

		return $this->format_comment( $comment, $this->normalize_fields( $input ) );
	}

	/**
	 * Executes the `core/comment-update` ability.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $input The ability input, as prepared by WP_Ability::execute().
	 * @return array<string, mixed>|WP_Error The updated comment, or a WP_Error on failure.
	 */
	private function execute_comment_update( array $input ) {
		$comment = $this->get_requested_comment( WP_Abilities_Utils::get_input_object( $input, 'where' ) ?? array() );
		if ( ! $comment ) {
			return $this->get_comment_not_found_error();
		}

		$comment_id = (int) $comment->comment_ID;
		$data       = WP_Abilities_Utils::get_input_object( $input, 'data' ) ?? array();

		if ( is_string( $data['content'] ?? null ) ) {
			$updated = wp_update_comment(
				array(
					'comment_ID'      => $comment_id,
					'comment_content' => wp_slash( $data['content'] ),
				),
				true
			);
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}

		if ( is_string( $data['status'] ?? null ) ) {
			$result = $this->set_comment_status( $comment, $data['status'] );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		$comment = get_comment( $comment_id );

		return $comment instanceof WP_Comment
			? $this->format_comment( $comment, $this->normalize_fields( $input ) )
			: $this->get_comment_write_failed_error( __( 'The comment could not be updated.' ) );
	}

	/**
	 * Executes the `core/comment-delete` ability.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $input The ability input, as prepared by WP_Ability::execute().
	 * @return array{ outcome: string }|WP_Error The outcome, or a WP_Error on failure.
	 */
	private function execute_comment_delete( array $input ) {
		$comment = $this->get_requested_comment( WP_Abilities_Utils::get_input_object( $input, 'where' ) ?? array() );
		if ( ! $comment ) {
			return $this->get_comment_not_found_error();
		}

		$comment_id = (int) $comment->comment_ID;

		if ( ! empty( $input['permanent'] ) ) {
			return wp_delete_comment( $comment_id, true ) && null === get_comment( $comment_id )
				? array( 'outcome' => 'deleted' )
				: $this->get_comment_write_failed_error( __( 'The comment could not be deleted.' ) );
		}

		/*
		 * Checked before wp_trash_comment() is called: without a Trash, it deletes the comment
		 * permanently instead.
		 */
		if ( EMPTY_TRASH_DAYS <= 0 ) {
			return new WP_Error(
				'comment_trash_not_supported',
				__( 'The Trash is disabled on this site. Set `permanent` to true to delete the comment.' ),
				array( 'status' => 501 )
			);
		}

		if ( 'trash' === $this->get_comment_status( $comment ) ) {
			return new WP_Error(
				'comment_already_trashed',
				__( 'The comment is already in the Trash. Set `permanent` to true to delete it.' ),
				array( 'status' => 410 )
			);
		}

		$fresh = wp_trash_comment( $comment_id ) ? get_comment( $comment_id ) : null;

		return $fresh instanceof WP_Comment && 'trash' === $this->get_comment_status( $fresh )
			? array( 'outcome' => 'trashed' )
			: $this->get_comment_write_failed_error( __( 'The comment could not be moved to the Trash.' ) );
	}

	/**
	 * Returns the comment that `where` names, when the current user can read it.
	 *
	 * The comment must be a reader comment in one of the supported statuses, on a content item
	 * the current user can read that is not in the Trash. The permission callback and the
	 * execute callback each call this method, and both read the ID with
	 * {@see WP_Abilities_Utils::parse_filter_int()}, so they resolve the same comment.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $where The `where` input.
	 * @return WP_Comment|null The comment, or null when `where` names no readable comment.
	 */
	private function get_requested_comment( array $where ): ?WP_Comment {
		$comment_id = WP_Abilities_Utils::parse_filter_int( $where['id'] ?? null, 1 );
		if ( 'comment' !== ( $where['type'] ?? 'comment' ) || null === $comment_id ) {
			return null;
		}

		$comment = get_comment( $comment_id );
		if ( ! $comment instanceof WP_Comment || ! $this->can_read_comment( $comment ) ) {
			return null;
		}

		return 'trash' === get_post_status( (int) $comment->comment_post_ID ) ? null : $comment;
	}

	/**
	 * Gives a comment a status.
	 *
	 * `unspam` and `untrash` only change a comment in spam or in the Trash, which goes back to
	 * the status it had. `approved` and `hold` take a comment in spam or in the Trash straight to
	 * that status, through the restore hooks, so no notification is sent for a status the comment
	 * does not end up in. `spam` marks the comment as spam, with the spam hooks, from any status.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Comment $comment The comment.
	 * @param string     $status  One of {@see self::SETTABLE_STATUSES}.
	 * @return true|WP_Error True on success, or a WP_Error on failure.
	 */
	private function set_comment_status( WP_Comment $comment, string $status ) {
		$comment_id = (int) $comment->comment_ID;
		$current    = $this->get_comment_status( $comment );

		if ( 'spam' === $status ) {
			if ( 'spam' === $current || wp_spam_comment( $comment_id ) ) {
				return true;
			}
			return $this->get_comment_write_failed_error( __( 'The comment could not be marked as spam.' ) );
		}

		$restore_error = null;
		if ( 'trash' === $current && 'unspam' !== $status ) {
			$restore_error = __( 'The comment could not be restored from the Trash.' );
			$restore       = 'wp_untrash_comment';
		} elseif ( 'spam' === $current && 'untrash' !== $status ) {
			$restore_error = __( 'The comment could not be restored from spam.' );
			$restore       = 'wp_unspam_comment';
		}

		if ( null !== $restore_error ) {
			// The restore sets the status the comment had, so give it the requested one.
			if ( 'approved' === $status || 'hold' === $status ) {
				update_comment_meta( $comment_id, '_wp_trash_meta_status', 'approved' === $status ? '1' : '0' );
			}

			return $restore( $comment_id ) ? true : $this->get_comment_write_failed_error( $restore_error );
		}

		if ( 'unspam' === $status || 'untrash' === $status || $status === $current ) {
			return true;
		}

		$set = wp_set_comment_status( $comment_id, 'approved' === $status ? 'approve' : $status, true );

		return true === $set ? true : ( is_wp_error( $set ) ? $set : $this->get_comment_write_failed_error( __( 'The comment status could not be changed.' ) ) );
	}

	/**
	 * Gives an error from wp_handle_comment_submission() an HTTP status.
	 *
	 * Some of its errors carry the status as their data, and some carry none or a status that
	 * is not an error, such as 200 for a missing comment text.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Error $error The error.
	 * @return WP_Error The error with a `status`.
	 */
	private function get_submission_error( WP_Error $error ): WP_Error {
		$code    = $error->get_error_code();
		$data    = $error->get_error_data( $code );
		$default = array(
			'comment_id_not_found'          => 404,
			'comment_on_trash'              => 404,
			'comment_on_draft'              => 403,
			'comment_on_password_protected' => 403,
		);
		$status  = is_int( $data ) && $data >= 400 ? $data : ( $default[ $code ] ?? 400 );
		$message = $error->get_error_message();

		return new WP_Error(
			$code,
			'' !== $message ? $message : __( 'The comment could not be added.' ),
			array( 'status' => $status )
		);
	}

	/**
	 * Builds the error for a comment that does not exist, or that the caller cannot read.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_Error The not found error.
	 */
	private function get_comment_not_found_error(): WP_Error {
		return new WP_Error(
			'comment_not_found',
			__( 'The requested comment was not found.' ),
			array( 'status' => 404 )
		);
	}

	/**
	 * Builds the error for a write that WordPress did not complete.
	 *
	 * @since 7.3.0
	 *
	 * @param string $message The error message.
	 * @return WP_Error The error.
	 */
	private function get_comment_write_failed_error( string $message ): WP_Error {
		return new WP_Error( 'comment_write_failed', $message, array( 'status' => 500 ) );
	}

	/**
	 * Permission callback for the `core/comments-query` ability.
	 *
	 * The request is only gated as a whole here: it needs a logged-in user, and a `status`
	 * filter that lists a status other than `approved` needs the capability to moderate
	 * comments, or a `post` filter that names a content item the current user can edit.
	 * {@see self::execute_comments_query()} only returns, and only counts, the comments the
	 * current user can read.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Optional. The ability input, which is not prepared when
	 *                     WP_Ability::check_permissions() is called directly. Default empty array.
	 * @return bool|WP_Error True if the request may proceed, false or an error otherwise.
	 */
	private function check_query_permission( $input = array() ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		/*
		 * A `where` that is not an object is let through, so that the execute callback can
		 * report it as an invalid filter.
		 */
		$where = WP_Abilities_Utils::get_input_object( rest_sanitize_object( $input ), 'where' );
		if ( null === $where ) {
			return true;
		}

		$statuses = $this->get_requested_statuses( $where );
		if ( empty( array_diff( $statuses, array( 'approved' ) ) ) || current_user_can( 'moderate_comments' ) ) {
			return true;
		}

		$post_id = WP_Abilities_Utils::parse_filter_int( $where['post'] ?? null, 1 );
		$post    = null !== $post_id ? get_post( $post_id ) : null;
		if ( $post instanceof WP_Post && $this->get_exposed_post_type( $post->post_type ) && current_user_can( 'edit_post', $post->ID ) ) {
			return true;
		}

		return new WP_Error(
			'comments_cannot_filter_by_status',
			__( 'Sorry, you are not allowed to filter comments by this status.' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Executes the `core/comments-query` ability.
	 *
	 * A query that lists comments by ID reads at most {@see self::MAX_PER_PAGE} comments, so
	 * each is checked, and the page and the totals are taken from the readable ones. Any other
	 * query covers statuses that every comment on a readable content item can be read in, as
	 * {@see self::check_query_permission()} ensures, so the query leaves out the comments on
	 * the content items the current user cannot read, see {@see self::get_unreadable_post_ids()},
	 * and the database counts only readable comments.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $input The ability input, as prepared by WP_Ability::execute().
	 * @return array<string, mixed>|WP_Error A page of comments, or a WP_Error on failure.
	 */
	private function execute_comments_query( array $input ) {
		$where = WP_Abilities_Utils::get_input_object( $input, 'where' );
		if ( null === $where ) {
			return WP_Abilities_Utils::get_invalid_param_error( 'comments_invalid_filter', 'where', __( 'The where filter must be an object.' ) );
		}

		if ( 'comment' !== ( $where['type'] ?? 'comment' ) ) {
			return WP_Abilities_Utils::get_invalid_param_error(
				'comments_invalid_filter',
				'where[type]',
				/* translators: %s: Comment type. */
				sprintf( __( 'The type filter only supports %s.' ), '`comment`' )
			);
		}

		/*
		 * A filter that was given but cannot be honored is an error rather than no filter, which
		 * would widen the query: WP_Comment_Query ignores an empty `comment__in` and a `post_id`
		 * of 0, and queries any status it is given, such as `post-trashed`.
		 */
		$ids = null;
		if ( isset( $where['ids'] ) ) {
			$ids = $this->normalize_ids( $where['ids'] );
			if ( empty( $ids ) ) {
				return WP_Abilities_Utils::get_invalid_param_error(
					'comments_invalid_filter',
					'where[ids]',
					/* translators: %s: Parameter. */
					sprintf( __( 'The %s filter must list one or more valid comment IDs.' ), 'ids' )
				);
			}
		}

		$statuses = $this->get_requested_statuses( $where );
		if ( isset( $where['status'] ) && ( empty( $statuses ) || ! empty( array_diff( $statuses, array_keys( self::STATUSES ) ) ) ) ) {
			return WP_Abilities_Utils::get_invalid_param_error(
				'comments_invalid_filter',
				'where[status]',
				/* translators: %s: Parameter. */
				sprintf( __( 'The %s filter must list valid comment statuses.' ), 'status' )
			);
		}

		// A list covers approved comments by default, and a lookup by ID every status.
		if ( empty( $statuses ) ) {
			$statuses = null !== $ids ? array_keys( self::STATUSES ) : array( 'approved' );
		}

		/*
		 * A content item that is missing, of a type that is not exposed, or that cannot be read
		 * gives the same error, so the filter never tells whether a content item ID exists.
		 */
		$post = null;
		if ( array_key_exists( 'post', $where ) ) {
			$post_id = WP_Abilities_Utils::parse_filter_int( $where['post'], 1 );
			$post    = null !== $post_id ? get_post( $post_id ) : null;
			if ( ! $post instanceof WP_Post || ! $this->can_read_post( $post ) ) {
				return WP_Abilities_Utils::get_invalid_param_error( 'comments_invalid_filter', 'where[post]', __( 'Invalid content item ID.' ) );
			}
		}

		$parent = null;
		if ( array_key_exists( 'parent', $where ) ) {
			$parent = WP_Abilities_Utils::parse_filter_int( $where['parent'], 0 );
			if ( null === $parent ) {
				return WP_Abilities_Utils::get_invalid_param_error( 'comments_invalid_filter', 'where[parent]', __( 'The parent filter must be a non-negative integer.' ) );
			}
		}

		$pagination = WP_Abilities_Utils::get_input_object( $input, 'pagination' ) ?? array();
		$page       = WP_Abilities_Utils::parse_filter_int( $pagination['page'] ?? 1, 1 ) ?? 1;
		$per_page   = WP_Abilities_Utils::parse_filter_int( $pagination['per_page'] ?? null, 1 ) ?? ( null !== $ids ? self::MAX_PER_PAGE : self::DEFAULT_PER_PAGE );
		$per_page   = min( self::MAX_PER_PAGE, $per_page );

		/*
		 * Comments are ordered by date, newest first, as in the REST comments controller, and
		 * WP_Comment_Query adds the comment ID to keep the order of comments of the same date.
		 * The `comment` type also matches the comments stored with an empty type, and leaves out
		 * notes, reactions, pingbacks, and trackbacks.
		 */
		$query_args = array(
			'type'                      => 'comment',
			'status'                    => array_map( array( $this, 'get_query_status' ), $statuses ),
			'post_type'                 => $this->get_exposed_post_types(),
			'orderby'                   => 'comment_date_gmt',
			'order'                     => 'DESC',
			'update_comment_meta_cache' => false,
			'update_comment_post_cache' => true,
		);
		if ( $post ) {
			$query_args['post_id'] = $post->ID;
		}
		if ( null !== $parent ) {
			$query_args['parent'] = $parent;
		}

		$fields = $this->normalize_fields( $input );

		if ( null !== $ids ) {
			return $this->query_listed_comments( $query_args, $ids, $fields, $page, $per_page );
		}

		/*
		 * Without a `post` filter, the comments on the content items the current user cannot
		 * read are left out in the query, so the totals do not count them. A `post` filter names
		 * a content item that was checked above.
		 */
		if ( ! $post ) {
			$unreadable_post_ids = $this->get_unreadable_post_ids( $statuses, $parent );
			if ( ! empty( $unreadable_post_ids ) ) {
				$query_args['post__not_in'] = $unreadable_post_ids;
			}
		}

		$query    = new WP_Comment_Query();
		$comments = $query->query(
			array_merge(
				$query_args,
				array(
					'number'        => $per_page,
					'paged'         => $page,
					'no_found_rows' => false,
				)
			)
		);

		$total = (int) $query->found_comments;

		// WP_Comment_Query leaves the total at 0 for a page that has no comments, so it is counted again.
		if ( 0 === $total && $page > 1 ) {
			$total = (int) ( new WP_Comment_Query() )->query(
				array_merge(
					$query_args,
					array(
						'count'   => true,
						'orderby' => 'none',
					)
				)
			);
		}

		$total_pages = (int) ceil( $total / $per_page );
		if ( $total > 0 && $page > $total_pages ) {
			return $this->get_invalid_page_number_error();
		}

		$items = array();
		foreach ( is_array( $comments ) ? $comments : array() as $comment ) {
			/*
			 * Every comment the query returns should be readable. Each is checked anyway, since
			 * query filters, such as a `comments_clauses` callback, can change the query.
			 */
			if ( $comment instanceof WP_Comment && $this->can_read_comment( $comment ) ) {
				$items[] = $this->format_comment( $comment, $fields );
			}
		}

		return $this->prepare_output( $items, $total, $total_pages );
	}

	/**
	 * Returns a page of the readable comments that `where.ids` lists.
	 *
	 * Every listed comment is read, at most {@see self::MAX_PER_PAGE} of them, so that the
	 * totals only count the readable ones, whatever their status.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $query_args The WP_Comment_Query arguments, without paging.
	 * @param list<int>            $ids        The comment IDs that `where.ids` lists.
	 * @param list<string>         $fields     The requested field paths.
	 * @param int                  $page       The requested page.
	 * @param int                  $per_page   The number of comments per page.
	 * @return array<string, mixed>|WP_Error A page of comments, or a WP_Error on failure.
	 */
	private function query_listed_comments( array $query_args, array $ids, array $fields, int $page, int $per_page ) {
		$comments = ( new WP_Comment_Query() )->query(
			array_merge(
				$query_args,
				array(
					'comment__in'   => $ids,
					'number'        => count( $ids ),
					'no_found_rows' => true,
				)
			)
		);

		$readable = array();
		foreach ( is_array( $comments ) ? $comments : array() as $comment ) {
			if ( $comment instanceof WP_Comment && $this->can_read_comment( $comment ) ) {
				$readable[] = $comment;
			}
		}

		$total       = count( $readable );
		$total_pages = (int) ceil( $total / $per_page );
		if ( $total > 0 && $page > $total_pages ) {
			return $this->get_invalid_page_number_error();
		}

		$items = array();
		foreach ( array_slice( $readable, ( $page - 1 ) * $per_page, $per_page ) as $comment ) {
			$items[] = $this->format_comment( $comment, $fields );
		}

		return $this->prepare_output( $items, $total, $total_pages );
	}

	/**
	 * Returns the IDs of the content items with matching comments that the current user cannot read.
	 *
	 * The content items of a publicly viewable type and status that have no password are
	 * readable by every user, so only the comments on other content items, such as private
	 * posts and drafts, need the per-item check of {@see self::can_read_post()}. Only the
	 * content items that have a comment matching the query are checked.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param list<string> $statuses  The statuses the query covers, such as `approved`.
	 * @param int|null     $parent_id The ID of the parent comment, or null for any parent.
	 * @return list<int> The IDs of the content items the current user cannot read.
	 */
	private function get_unreadable_post_ids( array $statuses, ?int $parent_id ): array {
		global $wpdb;

		$post_types = $this->get_exposed_post_types();
		$approved   = array_values( array_intersect_key( self::STATUSES, array_flip( $statuses ) ) );

		$sql = "SELECT DISTINCT c.comment_post_ID FROM {$wpdb->comments} AS c INNER JOIN {$wpdb->posts} AS p ON p.ID = c.comment_post_ID WHERE c.comment_type IN ( 'comment', '' )";

		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The placeholders match the values.
		$sql .= $wpdb->prepare( ' AND c.comment_approved IN ( ' . implode( ', ', array_fill( 0, count( $approved ), '%s' ) ) . ' )', $approved );
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The placeholders match the values.
		$sql .= $wpdb->prepare( ' AND p.post_type IN ( ' . implode( ', ', array_fill( 0, count( $post_types ), '%s' ) ) . ' )', $post_types );

		if ( null !== $parent_id ) {
			$sql .= $wpdb->prepare( ' AND c.comment_parent = %d', $parent_id );
		}

		$viewable_types    = array_values( array_filter( $post_types, 'is_post_type_viewable' ) );
		$viewable_statuses = array_values( array_filter( get_post_stati(), 'is_post_status_viewable' ) );
		if ( ! empty( $viewable_types ) && ! empty( $viewable_statuses ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The placeholders match the values.
			$sql .= $wpdb->prepare(
				' AND NOT ( p.post_type IN ( ' . implode( ', ', array_fill( 0, count( $viewable_types ), '%s' ) ) . ' )'
				. ' AND p.post_status IN ( ' . implode( ', ', array_fill( 0, count( $viewable_statuses ), '%s' ) ) . ' )'
				. " AND p.post_password = '' )",
				array_merge( $viewable_types, $viewable_statuses )
			);
		}

		$post_ids = array_map( 'intval', $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- It is prepared above.
		if ( empty( $post_ids ) ) {
			return array();
		}

		_prime_post_caches( $post_ids, false, false );

		$unreadable = array();
		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post instanceof WP_Post || ! $this->can_read_post( $post ) ) {
				$unreadable[] = $post_id;
			}
		}

		return $unreadable;
	}

	/**
	 * Checks whether the current user can read a comment.
	 *
	 * A comment is readable when it is a reader comment in one of the statuses the ability
	 * supports, its content item is readable, and either it is approved, it is the current
	 * user's own comment, the current user can moderate comments, or the current user can edit
	 * it, which requires the capability to edit its content item.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Comment $comment The comment.
	 * @return bool Whether the comment can be read.
	 */
	private function can_read_comment( WP_Comment $comment ): bool {
		if ( ! in_array( $comment->comment_type, array( 'comment', '' ), true ) ) {
			return false;
		}

		$status = $this->get_comment_status( $comment );
		if ( null === $status ) {
			return false;
		}

		$post = get_post( (int) $comment->comment_post_ID );
		if ( ! $post instanceof WP_Post || ! $this->can_read_post( $post ) ) {
			return false;
		}

		if ( 'approved' === $status ) {
			return true;
		}

		$user_id = (int) $comment->user_id;
		if ( $user_id > 0 && get_current_user_id() === $user_id ) {
			return true;
		}

		return current_user_can( 'moderate_comments' ) || current_user_can( 'edit_comment', (int) $comment->comment_ID );
	}

	/**
	 * Checks whether the current user can read the comments on a content item.
	 *
	 * The content item must be of a post type exposed to abilities, and readable by the
	 * current user as in `core/content-query`. The comments on a password-protected content
	 * item are only readable by users who can edit it, as in the REST comments controller,
	 * since the ability takes no password.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post The content item.
	 * @return bool Whether the comments on the content item can be read.
	 */
	private function can_read_post( WP_Post $post ): bool {
		if ( ! $this->get_exposed_post_type( $post->post_type ) ) {
			return false;
		}

		if ( '' !== $post->post_password ) {
			return current_user_can( 'edit_post', $post->ID );
		}

		if ( is_post_publicly_viewable( $post ) ) {
			return true;
		}

		/*
		 * A content item with a public status that is not publicly viewable, such as a published
		 * item of a post type that is not public, needs `edit_post`: `read_post` maps it to the
		 * plain `read` capability, which every default role has.
		 */
		$status = get_post_status_object( $post->post_status );
		if ( $status instanceof stdClass && $status->public ) {
			return current_user_can( 'edit_post', $post->ID );
		}

		return current_user_can( 'read_post', $post->ID );
	}

	/**
	 * Returns a post type exposed to the comment abilities.
	 *
	 * Deliberately resolved on every call rather than cached: post types can be
	 * unregistered or re-registered with different arguments between the ability
	 * being registered and the ability being used.
	 *
	 * @since 7.3.0
	 *
	 * @param string $post_type The post type name.
	 * @return WP_Post_Type|null The post type object, or null when the post type is not exposed.
	 */
	private function get_exposed_post_type( string $post_type ): ?WP_Post_Type {
		$post_type_object = 'attachment' !== $post_type ? get_post_type_object( $post_type ) : null;

		return empty( $post_type_object->show_in_abilities ) ? null : $post_type_object;
	}

	/**
	 * Returns the names of the post types exposed to the comment abilities.
	 *
	 * These are the post types of `core/content-query`. Attachments are left out, as the media
	 * abilities handle them.
	 *
	 * @since 7.3.0
	 *
	 * @return list<string> The post type names.
	 */
	private function get_exposed_post_types(): array {
		return array_values( array_diff( get_post_types( array( 'show_in_abilities' => true ) ), array( 'attachment' ) ) );
	}

	/**
	 * Returns the statuses the `status` filter explicitly requests.
	 *
	 * Like schema validation, it also accepts a single status or a comma-separated string.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $where The `where` filters.
	 * @return list<string> The requested statuses; empty when none is requested.
	 */
	private function get_requested_statuses( array $where ): array {
		$statuses = $where['status'] ?? null;
		if ( is_string( $statuses ) ) {
			$statuses = wp_parse_list( $statuses );
		} elseif ( ! is_array( $statuses ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( $statuses, 'is_string' ) ) );
	}

	/**
	 * Returns the WP_Comment_Query status of a status the ability supports.
	 *
	 * @since 7.3.0
	 *
	 * @param string $status The status, such as `approved`.
	 * @return string The WP_Comment_Query status, such as `approve`.
	 */
	private function get_query_status( string $status ): string {
		return 'approved' === $status ? 'approve' : $status;
	}

	/**
	 * Returns the status of a comment, as the ability names it.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Comment $comment The comment.
	 * @return string|null The status, such as `approved`, or null when the ability does not
	 *                     support the status, such as `post-trashed`.
	 */
	private function get_comment_status( WP_Comment $comment ): ?string {
		$status = array_search( (string) $comment->comment_approved, self::STATUSES, true );

		return is_string( $status ) ? $status : null;
	}

	/**
	 * Normalizes the comment IDs the `ids` filter lists.
	 *
	 * Like schema validation, it also accepts a single ID or a comma-separated string. An ID
	 * that is not a whole number of at least 1 is dropped rather than coerced, so it can never
	 * select another comment.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $ids The `ids` filter.
	 * @return list<int> Unique comment IDs; empty when none is valid.
	 */
	private function normalize_ids( $ids ): array {
		if ( is_string( $ids ) ) {
			$ids = wp_parse_list( $ids );
		} elseif ( is_int( $ids ) || is_float( $ids ) ) {
			$ids = array( $ids );
		} elseif ( ! is_array( $ids ) ) {
			return array();
		}

		$comment_ids = array();
		foreach ( $ids as $id ) {
			$comment_id = WP_Abilities_Utils::parse_filter_int( $id, 1 );
			if ( null !== $comment_id ) {
				$comment_ids[] = $comment_id;
			}
		}

		return array_values( array_unique( $comment_ids ) );
	}

	/**
	 * Returns the requested field paths, or the default fields when none are given.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $input The ability input.
	 * @return list<string> The requested field paths.
	 */
	private function normalize_fields( array $input ): array {
		$fields = $input['fields'] ?? array();
		$fields = is_array( $fields ) ? array_values( array_filter( $fields, 'is_string' ) ) : array();

		return empty( $fields ) ? self::DEFAULT_FIELDS : $fields;
	}

	/**
	 * Formats a comment into the ability output shape.
	 *
	 * The `id` is always included, and the other fields follow in a fixed order. Paths are
	 * matched as the REST API's `_fields` parameter matches them, with rest_is_field_included():
	 * a field such as `content` includes all of its sub-fields, while a path such as
	 * `content.rendered` includes only that sub-field. The raw content is only returned for
	 * comments the current user can edit.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Comment   $comment The comment.
	 * @param list<string> $fields  The requested field paths.
	 * @return array<string, mixed> The formatted comment.
	 */
	private function format_comment( WP_Comment $comment, array $fields ): array {
		$data = array( 'id' => (int) $comment->comment_ID );

		if ( rest_is_field_included( 'type', $fields ) ) {
			$data['type'] = 'comment';
		}
		if ( rest_is_field_included( 'post', $fields ) ) {
			$data['post'] = (int) $comment->comment_post_ID;
		}
		if ( rest_is_field_included( 'parent', $fields ) ) {
			$data['parent'] = (int) $comment->comment_parent;
		}

		$author = array();
		if ( rest_is_field_included( 'author.id', $fields ) ) {
			$author['id'] = (int) $comment->user_id;
		}
		if ( rest_is_field_included( 'author.name', $fields ) ) {
			$author['name'] = (string) $comment->comment_author;
		}
		if ( ! empty( $author ) ) {
			$data['author'] = $author;
		}

		$date = array();
		if ( rest_is_field_included( 'date.site', $fields ) ) {
			$local        = date_create_immutable_from_format( 'Y-m-d H:i:s', $comment->comment_date, wp_timezone() );
			$date['site'] = WP_Abilities_Utils::format_site_date( $local );
		}
		if ( rest_is_field_included( 'date.gmt', $fields ) ) {
			$date['gmt'] = WP_Abilities_Utils::format_gmt_date( $comment->comment_date_gmt );
		}
		if ( ! empty( $date ) ) {
			$data['date'] = $date;
		}

		$content = array();
		if ( rest_is_field_included( 'content.raw', $fields ) && current_user_can( 'edit_comment', (int) $comment->comment_ID ) ) {
			$content['raw'] = $comment->comment_content;
		}
		if ( rest_is_field_included( 'content.rendered', $fields ) ) {
			/** This filter is documented in wp-includes/comment-template.php */
			$content['rendered'] = (string) apply_filters( 'comment_text', $comment->comment_content, $comment, array() );
		}
		if ( ! empty( $content ) ) {
			$data['content'] = $content;
		}

		if ( rest_is_field_included( 'status', $fields ) ) {
			$data['status'] = $this->get_comment_status( $comment );
		}
		if ( rest_is_field_included( 'link', $fields ) ) {
			$data['link'] = get_comment_link( $comment );
		}

		return $data;
	}

	/**
	 * Returns the comment field definitions, keyed by field name in output order.
	 *
	 * The output schema uses the definitions directly, and the `fields` input lists each
	 * field, followed by the path of each of its sub-fields, such as `content.rendered`.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, array<string, mixed>> Comment field definitions.
	 */
	private function get_comment_properties(): array {
		return array(
			'id'      => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => __( 'The comment ID.' ),
			),
			'type'    => array(
				'type'        => 'string',
				'description' => __( 'The type of the comment: `comment` for a reader comment.' ),
			),
			'post'    => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => __( 'The ID of the content item the comment is on.' ),
			),
			'parent'  => array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => __( 'The ID of the comment this comment replies to, or 0 for a top-level comment.' ),
			),
			'author'  => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'id'   => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'description' => __( 'The user ID of the comment author, or 0 for a guest.' ),
					),
					'name' => array(
						'type'        => 'string',
						'description' => __( 'The name stored with the comment, which may be empty for a guest.' ),
					),
				),
				'description'          => __( 'The comment author. The email address and the IP address of the author are not returned.' ),
			),
			'date'    => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'site' => array(
						'type'        => array( 'string', 'null' ),
						'format'      => 'date-time',
						'description' => __( "The date the comment was published, in the site's timezone." ),
					),
					'gmt'  => array(
						'type'        => array( 'string', 'null' ),
						'format'      => 'date-time',
						'description' => __( 'The date the comment was published, in GMT.' ),
					),
				),
				'description'          => __( 'The date the comment was published. A date that is not valid is returned as null.' ),
			),
			'content' => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'raw'      => array(
						'type'        => 'string',
						'description' => __( 'The comment content, as stored. Only returned for comments the current user can edit.' ),
					),
					'rendered' => array(
						'type'        => 'string',
						'description' => __( 'The comment content, rendered for display.' ),
					),
				),
				'description'          => __( 'The comment content.' ),
			),
			'status'  => array(
				'type'        => 'string',
				'enum'        => array_keys( self::STATUSES ),
				'description' => __( 'The status of the comment.' ),
			),
			'link'    => array(
				'type'        => 'string',
				'format'      => 'uri',
				'description' => __( 'The URL of the comment.' ),
			),
		);
	}

	/**
	 * Builds the input schema for the `core/comments-query` ability.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The input JSON Schema.
	 */
	private function get_comments_query_input_schema(): array {
		return array(
			'type'                 => 'object',
			'default'              => array(),
			'additionalProperties' => false,
			'properties'           => array(
				'where'      => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'type'   => array(
							'type'        => 'string',
							'enum'        => array( 'comment' ),
							'description' => __( 'The type of the comments to query. Defaults to `comment`, the reader comments, which leaves out notes, reactions, pingbacks, and trackbacks.' ),
						),
						'ids'    => array(
							'type'        => 'array',
							'uniqueItems' => true,
							'minItems'    => 1,
							'maxItems'    => self::MAX_PER_PAGE,
							'items'       => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'description' => __( 'Limit the query to these comment IDs. The order of the IDs does not affect the order of the results. If `pagination.per_page` is omitted, every matching comment is returned on the first page.' ),
						),
						'post'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'Limit the query to the comments on the content item with this ID. The item must be readable, and its type must be one that `core/content-query` supports.' ),
						),
						'parent' => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => __( 'Filter by the ID of the comment the comments reply to. Use 0 for top-level comments.' ),
						),
						'status' => array(
							'type'        => 'array',
							'uniqueItems' => true,
							'minItems'    => 1,
							'items'       => array(
								'type' => 'string',
								'enum' => array_keys( self::STATUSES ),
							),
							'description' => __( 'Filter by one or more statuses. Defaults to `approved`, or, when `ids` is given, to every status. A status other than `approved` requires the capability to moderate comments, or a `post` the current user can edit.' ),
						),
					),
					'description'          => __( 'Selects the comments to return, filtered by any of `ids`, `post`, `parent`, and `status`. A comment must match every given filter. Only the comments the current user can read are returned: approved comments on readable content items, and the current user\'s own comments, the comments they can edit, and, with the capability to moderate comments, every comment on readable content items.' ),
				),
				'fields'     => WP_Abilities_Utils::get_fields_input_schema(
					$this->get_comment_properties(),
					self::DEFAULT_FIELDS,
					/* translators: %s: Comma-separated list of field paths. */
					__( 'Limit each returned comment to these fields. A field such as `content` returns all of its sub-fields the current user can see, while a path such as `content.rendered` returns only that sub-field. The `id` is always included. If omitted or empty, the default fields are returned: %s. `content.raw` is left out for comments the current user cannot edit.' )
				),
				'pagination' => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'page'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'Page of results to return. Defaults to 1. Requesting a page beyond the last one is an error, unless no comment matches the query: then any page returns empty `items` and zero totals. Check `pagination.total_pages` in the result before requesting later pages.' ),
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => self::MAX_PER_PAGE,
							'description' => sprintf(
								/* translators: 1: Default number of comments per page, 2: Maximum number of comments per page. */
								__( 'Maximum number of comments to return per page. Defaults to %1$d, or to %2$d when `where.ids` is given.' ),
								self::DEFAULT_PER_PAGE,
								self::MAX_PER_PAGE
							),
						),
					),
					'description'          => __( 'Selects the page of results to return.' ),
				),
			),
		);
	}

	/**
	 * Builds the output schema for the `core/comments-query` ability.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The output JSON Schema.
	 */
	private function get_comments_query_output_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'items', 'pagination' ),
			'properties'           => array(
				'items'      => array(
					'type'        => 'array',
					'description' => __( 'The readable comments on the requested page, ordered by date, newest first.' ),
					'items'       => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'id' ),
						'properties'           => $this->get_comment_properties(),
					),
				),
				'pagination' => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'total', 'total_pages' ),
					'properties'           => array(
						'total'       => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => __( 'Total number of readable comments matching the query, across all pages.' ),
						),
						'total_pages' => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => __( 'Total number of result pages.' ),
						),
					),
					'description'          => __( 'The totals of the request, across all pages.' ),
				),
			),
		);
	}

	/**
	 * Builds the output schema of the abilities that return one comment.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The output JSON Schema.
	 */
	private function get_comment_output_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'id' ),
			'properties'           => $this->get_comment_properties(),
		);
	}

	/**
	 * Builds the `fields` input schema of the abilities that return one comment.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The `fields` JSON Schema.
	 */
	private function get_comment_fields_input_schema(): array {
		return WP_Abilities_Utils::get_fields_input_schema(
			$this->get_comment_properties(),
			self::DEFAULT_FIELDS,
			/* translators: %s: Comma-separated list of field paths. */
			__( 'Limit the returned comment to these fields. A field such as `content` returns all of its sub-fields the current user can see, while a path such as `content.rendered` returns only that sub-field. The `id` is always included. If omitted or empty, the default fields are returned: %s. `content.raw` is left out for comments the current user cannot edit.' )
		);
	}

	/**
	 * Builds the `where` input schema of the abilities that act on one comment.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The `where` JSON Schema.
	 */
	private function get_comment_where_input_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'id' ),
			'properties'           => array(
				'type' => array(
					'type'        => 'string',
					'enum'        => array( 'comment' ),
					'description' => __( 'The type of the comment. Defaults to `comment`, the reader comments, which leaves out notes, reactions, pingbacks, and trackbacks.' ),
				),
				'id'   => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => __( 'The ID of the comment.' ),
				),
			),
			'description'          => __( 'Selects the comment. It must be a comment the current user can read, on a content item that is not in the Trash.' ),
		);
	}

	/**
	 * Builds the input schema for the `core/comment-create` ability.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The input JSON Schema.
	 */
	private function get_comment_create_input_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'data' ),
			'properties'           => array(
				'data'   => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'post', 'content' ),
					'properties'           => array(
						'type'    => array(
							'type'        => 'string',
							'enum'        => array( 'comment' ),
							'description' => __( 'The type of the comment. Defaults to `comment`, the only type that can be created.' ),
						),
						'post'    => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'The ID of the content item to comment on. It must be readable, accept comments, and be of a type that `core/content-query` supports.' ),
						),
						'parent'  => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => __( 'The ID of the comment to reply to. It must be a readable comment on the same content item. Omit it, or use 0, for a top-level comment.' ),
						),
						'content' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'description' => __( 'The text of the comment. WordPress filters it as it does for any comment, and rejects an empty comment.' ),
						),
					),
					'description'          => __( 'The comment to add.' ),
				),
				'fields' => $this->get_comment_fields_input_schema(),
			),
		);
	}

	/**
	 * Builds the input schema for the `core/comment-update` ability.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The input JSON Schema.
	 */
	private function get_comment_update_input_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'where', 'data' ),
			'properties'           => array(
				'where'  => $this->get_comment_where_input_schema(),
				'data'   => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'minProperties'        => 1,
					'properties'           => array(
						'content' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'description' => __( 'The new text of the comment. Requires the capability to edit the comment.' ),
						),
						'status'  => array(
							'type'        => 'string',
							'enum'        => self::SETTABLE_STATUSES,
							'description' => __( 'The status to give the comment. `unspam` and `untrash` put a comment in spam or in the Trash back to the status it had before, and leave any other comment as it is. `approved` and `hold` take a comment in spam or in the Trash straight to that status, and `spam` marks it as spam. Requires the capability to edit the comment or to moderate comments.' ),
						),
					),
					'description'          => __( 'The attributes to change. The author, content item, and parent of the comment cannot change.' ),
				),
				'fields' => $this->get_comment_fields_input_schema(),
			),
		);
	}

	/**
	 * Builds the input schema for the `core/comment-delete` ability.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The input JSON Schema.
	 */
	private function get_comment_delete_input_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'where' ),
			'properties'           => array(
				'where'     => $this->get_comment_where_input_schema(),
				'permanent' => array(
					'type'        => 'boolean',
					'description' => __( 'Whether to delete the comment permanently instead of moving it to the Trash. Defaults to false. Its direct replies then move up to its parent comment.' ),
				),
			),
		);
	}

	/**
	 * Builds the output schema for the `core/comment-delete` ability.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The output JSON Schema.
	 */
	private function get_comment_delete_output_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'outcome' ),
			'properties'           => array(
				'outcome' => array(
					'type'        => 'string',
					'enum'        => array( 'trashed', 'deleted' ),
					'description' => __( 'Whether the comment was moved to the Trash or deleted permanently.' ),
				),
			),
		);
	}

	/**
	 * Builds the ability output.
	 *
	 * @since 7.3.0
	 *
	 * @param list<array<string, mixed>> $items       The formatted comments on the page.
	 * @param int                        $total       Total number of comments across all pages.
	 * @param int                        $total_pages Total number of pages.
	 * @return array<string, mixed> The ability output.
	 */
	private function prepare_output( array $items, int $total, int $total_pages ): array {
		return array(
			'items'      => $items,
			'pagination' => array(
				'total'       => $total,
				'total_pages' => $total_pages,
			),
		);
	}

	/**
	 * Builds the error for a page past the last page of results.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_Error The invalid page number error.
	 */
	private function get_invalid_page_number_error(): WP_Error {
		return new WP_Error(
			'comments_invalid_page_number',
			__( 'The page number requested is larger than the number of pages available.' ),
			array( 'status' => 404 )
		);
	}
}
