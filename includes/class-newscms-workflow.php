<?php
/**
 * Editorial workflow: states, transitions and synchronisation with core post statuses.
 *
 * Workflow state (post meta) => WordPress post status:
 *   draft       => draft
 *   pending     => pending
 *   approved    => pending   (legacy: approved before the approval step was removed; can still be published)
 *   rejected    => draft     (feedback stored in meta + audit log)
 *   published   => publish
 *   unpublished => draft     (taken offline by an editor)
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Workflow engine.
 */
class NewsCMS_Workflow {

	const META_STATE        = '_newscms_state';
	const META_FEEDBACK     = '_newscms_feedback';
	const META_SUBMITTED_AT = '_newscms_submitted_at';
	const META_REVIEWED_BY  = '_newscms_reviewed_by';
	const META_REVIEWED_AT  = '_newscms_reviewed_at';

	/**
	 * True while ReporterDesk itself changes a post status, so the core
	 * transition listener does not process the same change twice.
	 *
	 * @var bool
	 */
	public static $applying = false;

	/**
	 * True while ReporterDesk saves the submission of a reporter who is set to
	 * publish directly, so the publication guard lets that one save through.
	 *
	 * @var bool
	 */
	public static $allow_publish = false;

	/**
	 * Hook WordPress events.
	 */
	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'sync_from_core' ), 10, 3 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'guard_publication' ), 99, 2 );
		add_filter( 'wp_untrash_post_status', array( __CLASS__, 'untrash_status' ), 10, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ) );
		add_action( 'set_user_role', array( __CLASS__, 'on_role_change' ) );
		add_action( 'add_user_role', array( __CLASS__, 'on_role_change' ) );
	}

	/**
	 * A user who becomes a reporter or chief editor keeps the news they wrote before.
	 *
	 * @param int $user_id User ID.
	 */
	public static function on_role_change( $user_id ) {
		if ( NewsCMS_Reporters::is_reporter_account( $user_id ) || NewsCMS_Roles::is_chief_editor( $user_id ) ) {
			self::adopt_posts( $user_id );
		}
	}

	/**
	 * Bring a user's posts written outside ReporterDesk into the workflow, in the
	 * state that matches their current status, so they show in ReporterDesk lists.
	 * Private posts are left alone. No notifications are sent.
	 *
	 * @param int $user_id Author.
	 * @return int Number of posts added.
	 */
	public static function adopt_posts( $user_id ) {
		$map = array(
			'draft'   => 'draft',
			'pending' => 'pending',
			'future'  => 'approved',
			'publish' => 'published',
		);
		$ids = get_posts(
			array(
				'post_type'        => 'post',
				'author'           => (int) $user_id,
				'post_status'      => array_keys( $map ),
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => self::META_STATE,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		foreach ( $ids as $post_id ) {
			$state = $map[ get_post_status( $post_id ) ];
			update_post_meta( $post_id, self::META_STATE, $state );
			NewsCMS_Audit_Log::log(
				array(
					'object_id' => $post_id,
					'owner_id'  => (int) $user_id,
					'action'    => 'adopted',
					'to_state'  => $state,
				)
			);
		}
		return count( $ids );
	}

	/**
	 * State labels.
	 *
	 * @return array
	 */
	public static function states() {
		return array(
			'draft'       => __( 'Draft', 'reporterdesk' ),
			'pending'     => __( 'Pending Review', 'reporterdesk' ),
			'approved'    => __( 'Approved', 'reporterdesk' ),
			'rejected'    => __( 'Rejected', 'reporterdesk' ),
			'published'   => __( 'Published', 'reporterdesk' ),
			'unpublished' => __( 'Unpublished', 'reporterdesk' ),
		);
	}

	/**
	 * Label for a state.
	 *
	 * @param string $state State key.
	 * @return string
	 */
	public static function label( $state ) {
		$states = self::states();
		return $states[ $state ] ?? __( 'Unknown', 'reporterdesk' );
	}

	/**
	 * Current workflow state of a post ('' if not managed by ReporterDesk).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_state( $post_id ) {
		$state = (string) get_post_meta( (int) $post_id, self::META_STATE, true );
		return isset( self::states()[ $state ] ) ? $state : '';
	}

	/**
	 * Whether a post participates in the ReporterDesk workflow.
	 *
	 * @param int|WP_Post $post Post.
	 * @return bool
	 */
	public static function is_managed( $post ) {
		$post = get_post( $post );
		return $post && 'post' === $post->post_type && '' !== self::get_state( $post->ID );
	}

	/**
	 * Editorial actions and the states they may start from.
	 *
	 * @return array action => [from states]
	 */
	public static function editor_transitions() {
		return array(
			'reject'    => array( 'pending', 'approved' ),
			'publish'   => array( 'pending', 'approved', 'unpublished' ),
			'unpublish' => array( 'published' ),
		);
	}

	/**
	 * Editor actions available for a post given its state and the current user.
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	public static function available_actions( $post_id ) {
		$state   = self::get_state( $post_id );
		$actions = array();
		if ( 'trash' === get_post_status( $post_id ) ) {
			return $actions;
		}
		foreach ( self::editor_transitions() as $action => $from ) {
			if ( in_array( $state, $from, true ) && ! is_wp_error( self::check_permission( $post_id, $action ) ) ) {
				$actions[] = $action;
			}
		}
		return $actions;
	}

	/**
	 * Verify the current user may perform an editorial action on a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $action  Action key.
	 * @return true|WP_Error
	 */
	public static function check_permission( $post_id, $action ) {
		if ( ! current_user_can( NewsCMS_Roles::CAP_REVIEW ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to review news.', 'reporterdesk' ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to edit this article.', 'reporterdesk' ) );
		}
		if ( in_array( $action, array( 'publish', 'unpublish' ), true ) && ! current_user_can( 'publish_posts' ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to publish articles.', 'reporterdesk' ) );
		}
		if ( 'trash' === $action && ! current_user_can( 'delete_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to delete this article.', 'reporterdesk' ) );
		}
		return true;
	}

	/**
	 * Perform an editorial action (reject, publish, unpublish, trash).
	 * Capabilities and the transition table are re-checked on every call.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $action  Action.
	 * @param array  $args    Optional: 'note' (feedback, required for reject).
	 * @return true|WP_Error
	 */
	public static function apply( $post_id, $action, array $args = array() ) {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );
		if ( ! $post || ! self::is_managed( $post ) ) {
			return new WP_Error( 'not_found', __( 'Article not found.', 'reporterdesk' ) );
		}

		$allowed = self::check_permission( $post_id, $action );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		if ( 'trash' === $action ) {
			if ( 'trash' === $post->post_status ) {
				return new WP_Error( 'invalid_transition', __( 'The article is already in the trash.', 'reporterdesk' ) );
			}
			self::$applying = true;
			$trashed        = wp_trash_post( $post_id );
			self::$applying = false;
			if ( ! $trashed ) {
				return new WP_Error( 'failed', __( 'The article could not be moved to the trash.', 'reporterdesk' ) );
			}
			self::record( $post_id, 'trashed', self::get_state( $post_id ), self::get_state( $post_id ) );
			return true;
		}

		$transitions = self::editor_transitions();
		$from        = self::get_state( $post_id );
		if ( ! isset( $transitions[ $action ] ) || 'trash' === $post->post_status || ! in_array( $from, $transitions[ $action ], true ) ) {
			return new WP_Error(
				'invalid_transition',
				sprintf(
					/* translators: 1: action, 2: state label. */
					__( 'Cannot %1$s an article that is %2$s.', 'reporterdesk' ),
					$action,
					self::label( $from )
				)
			);
		}

		$note = isset( $args['note'] ) ? sanitize_textarea_field( $args['note'] ) : '';

		switch ( $action ) {
			case 'reject':
				if ( '' === trim( $note ) ) {
					return new WP_Error( 'feedback_required', __( 'Please provide feedback for the reporter.', 'reporterdesk' ) );
				}
				update_post_meta( $post_id, self::META_FEEDBACK, $note );
				return self::set_state( $post_id, 'rejected', 'draft', 'rejected', $note );

			case 'publish':
				return self::set_state( $post_id, 'published', 'publish', 'published', $note );

			case 'unpublish':
				return self::set_state( $post_id, 'unpublished', 'draft', 'unpublished', $note );
		}

		return new WP_Error( 'invalid_action', __( 'Unknown action.', 'reporterdesk' ) );
	}

	/**
	 * Change state + post status atomically from ReporterDesk's point of view.
	 *
	 * @param int    $post_id    Post ID.
	 * @param string $to_state   New state.
	 * @param string $status     New post status.
	 * @param string $log_action Audit action.
	 * @param string $note       Note.
	 * @return true|WP_Error
	 */
	public static function set_state( $post_id, $to_state, $status, $log_action, $note = '' ) {
		$from_state = self::get_state( $post_id );
		$post       = get_post( $post_id );

		if ( $post->post_status !== $status ) {
			$update = array(
				'ID'          => $post_id,
				'post_status' => $status,
			);
			// Let WordPress assign the publication date when a never-published article goes live.
			if ( 'publish' === $status && '0000-00-00 00:00:00' === $post->post_date_gmt ) {
				$update['post_date']     = current_time( 'mysql' );
				$update['post_date_gmt'] = current_time( 'mysql', true );
			}
			self::$applying = true;
			$result         = wp_update_post( wp_slash( $update ), true );
			self::$applying = false;
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		update_post_meta( $post_id, self::META_STATE, $to_state );
		if ( in_array( $log_action, array( 'approved', 'rejected', 'published', 'unpublished' ), true ) ) {
			update_post_meta( $post_id, self::META_REVIEWED_BY, get_current_user_id() );
			update_post_meta( $post_id, self::META_REVIEWED_AT, current_time( 'mysql', true ) );
		}

		self::record( $post_id, $log_action, $from_state, $to_state, $note );
		return true;
	}

	/**
	 * Log a transition and fire the state change action (only when the state really changed).
	 *
	 * @param int    $post_id    Post ID.
	 * @param string $action     Audit action.
	 * @param string $from_state From.
	 * @param string $to_state   To.
	 * @param string $note       Note.
	 */
	public static function record( $post_id, $action, $from_state, $to_state, $note = '' ) {
		$post = get_post( $post_id );
		NewsCMS_Audit_Log::log(
			array(
				'object_id'  => $post_id,
				'owner_id'   => $post ? (int) $post->post_author : 0,
				'action'     => $action,
				'from_state' => $from_state,
				'to_state'   => $to_state,
				'note'       => $note,
			)
		);

		if ( $from_state !== $to_state ) {
			/**
			 * Fires after a ReporterDesk article changes workflow state.
			 *
			 * @param int    $post_id    Post ID.
			 * @param string $from_state Previous state.
			 * @param string $to_state   New state.
			 * @param string $note       Feedback / note.
			 * @param string $action     Audit action.
			 */
			do_action( 'newscms_state_changed', $post_id, $from_state, $to_state, $note, $action );
		}
	}

	/**
	 * Keep the workflow state in sync when posts change status outside
	 * ReporterDesk (block editor, quick edit, scheduled publishing, REST).
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function sync_from_core( $new_status, $old_status, $post ) {
		if ( self::$applying || $new_status === $old_status || 'post' !== $post->post_type || ! self::is_managed( $post ) ) {
			return;
		}
		if ( in_array( $new_status, array( 'trash', 'inherit', 'auto-draft' ), true ) || 'trash' === $old_status ) {
			return;
		}

		$from = self::get_state( $post->ID );
		$to   = $from;

		if ( 'publish' === $new_status ) {
			$to = 'published';
		} elseif ( 'future' === $new_status ) {
			$to = 'approved';
		} elseif ( in_array( $old_status, array( 'publish', 'future' ), true ) ) {
			$to = 'unpublished';
		} elseif ( 'pending' === $new_status && in_array( $from, array( 'draft', 'rejected', 'unpublished' ), true ) ) {
			$to = 'pending';
		} elseif ( 'draft' === $new_status && in_array( $from, array( 'pending', 'approved' ), true ) ) {
			$to = 'draft';
		}

		if ( $to === $from ) {
			return;
		}

		update_post_meta( $post->ID, self::META_STATE, $to );
		if ( in_array( $to, array( 'published', 'unpublished', 'approved' ), true ) && get_current_user_id() ) {
			update_post_meta( $post->ID, self::META_REVIEWED_BY, get_current_user_id() );
			update_post_meta( $post->ID, self::META_REVIEWED_AT, current_time( 'mysql', true ) );
		}

		$actions = array(
			'published'   => 'published',
			'approved'    => 'approved',
			'unpublished' => 'unpublished',
			'pending'     => 'submitted',
			'draft'       => 'withdrawn',
		);
		self::record( $post->ID, $actions[ $to ] ?? 'edited', $from, $to, 'future' === $new_status ? __( 'Scheduled for publication', 'reporterdesk' ) : '' );
	}

	/**
	 * Defence in depth: a reporter can never move an article to a public status,
	 * whatever code path calls wp_insert_post().
	 *
	 * @param array $data    Sanitized post data.
	 * @param array $postarr Raw post array.
	 * @return array
	 */
	public static function guard_publication( $data, $postarr ) {
		if ( 'post' !== ( $data['post_type'] ?? '' ) ) {
			return $data;
		}
		if ( in_array( $data['post_status'] ?? '', array( 'publish', 'future', 'private' ), true )
			&& ! self::$allow_publish
			&& NewsCMS_Roles::is_reporter()
			&& ! current_user_can( 'publish_posts' ) ) {
			$data['post_status'] = 'pending';
		}
		return $data;
	}

	/**
	 * Restore ReporterDesk articles to their pre-trash status (core defaults to draft).
	 *
	 * @param string $new_status      Status to restore to.
	 * @param int    $post_id         Post ID.
	 * @param string $previous_status Status before trashing.
	 * @return string
	 */
	public static function untrash_status( $new_status, $post_id, $previous_status ) {
		if ( self::is_managed( $post_id ) && $previous_status ) {
			if ( 'publish' === $previous_status && ! current_user_can( 'publish_post', $post_id ) ) {
				return $new_status;
			}
			return $previous_status;
		}
		return $new_status;
	}

	/**
	 * Clean up audit rows when an article is permanently deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_delete( $post_id ) {
		if ( self::is_managed( $post_id ) ) {
			NewsCMS_Audit_Log::delete_for_object( $post_id );
		}
	}

	/**
	 * Workflow counts across the news the current user may see (for the News Submissions screen).
	 *
	 * @return array state => count, plus 'total'.
	 */
	public static function global_counts() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one grouped count instead of a query per status; it must be live, so it is not cached.
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_value AS state, p.post_author AS author, COUNT(*) AS total
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
				WHERE p.post_type = 'post' AND p.post_status NOT IN ('trash','auto-draft','inherit')
				GROUP BY pm.meta_value, p.post_author",
				self::META_STATE
			)
		);
		$authors = NewsCMS_Roles::visible_authors();
		$counts  = array_fill_keys( array_keys( self::states() ), 0 );
		foreach ( $rows as $row ) {
			if ( isset( $counts[ $row->state ] ) && ( null === $authors || in_array( (int) $row->author, $authors, true ) ) ) {
				$counts[ $row->state ] += (int) $row->total;
			}
		}
		$counts['total'] = array_sum( $counts );
		return $counts;
	}
}
