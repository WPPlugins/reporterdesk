<?php
/**
 * Reporter accounts: creation, status, category permissions and statistics.
 *
 * Reporters are ordinary WordPress users with the Reporter role. Plugin
 * specific data lives in user meta; no custom account tables are used.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reporter domain logic.
 */
class NewsCMS_Reporters {

	const META_STATUS     = 'newscms_status';
	const META_CATEGORIES = 'newscms_categories';
	const META_ALL_CATS   = 'newscms_all_categories';
	const META_PHONE      = 'newscms_phone';
	const META_PHOTO      = 'newscms_photo_id';
	const META_NOTIF_SEEN = 'newscms_notifications_seen';
	const META_PUBLISH    = 'newscms_publish_mode';
	const META_LABEL      = 'newscms_label';

	const LABEL_MAX = 60;

	const STATUS_ACTIVE   = 'active';
	const STATUS_INACTIVE = 'inactive';

	const PUBLISH_REVIEW = 'review';
	const PUBLISH_DIRECT = 'publish';

	/**
	 * Whether the user is an active reporter.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_active( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! $user_id ) {
			return false;
		}
		return self::STATUS_INACTIVE !== get_user_meta( $user_id, self::META_STATUS, true );
	}

	/**
	 * Whether the user may currently use the reporter workspace
	 * (has the capability AND the account is active).
	 *
	 * @param int|null $user_id User ID, defaults to current user.
	 * @return bool
	 */
	public static function can_work( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		return $user_id && user_can( $user_id, NewsCMS_Roles::CAP_SUBMIT ) && self::is_active( $user_id );
	}

	/**
	 * What happens when the reporter submits an article: 'review' (editors
	 * review it first, the default) or 'publish' (it goes live directly).
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function publish_mode( $user_id ) {
		return self::PUBLISH_DIRECT === get_user_meta( (int) $user_id, self::META_PUBLISH, true ) ? self::PUBLISH_DIRECT : self::PUBLISH_REVIEW;
	}

	/**
	 * Whether the reporter's submissions are published without review.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function publishes_directly( $user_id ) {
		return self::PUBLISH_DIRECT === self::publish_mode( $user_id );
	}

	/**
	 * Store the reporter's publish mode.
	 *
	 * @param int    $user_id User ID.
	 * @param string $mode    review|publish.
	 * @return true|WP_Error
	 */
	public static function set_publish_mode( $user_id, $mode ) {
		$user_id = (int) $user_id;
		if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to change this reporter.', 'reporterdesk' ) );
		}
		if ( ! self::is_reporter_account( $user_id ) ) {
			return new WP_Error( 'not_reporter', __( 'This user is not a reporter.', 'reporterdesk' ) );
		}
		$mode     = self::PUBLISH_DIRECT === $mode ? self::PUBLISH_DIRECT : self::PUBLISH_REVIEW;
		$previous = self::publish_mode( $user_id );
		update_user_meta( $user_id, self::META_PUBLISH, $mode );
		if ( $previous !== $mode ) {
			NewsCMS_Audit_Log::log(
				array(
					'object_type' => 'user',
					'object_id'   => $user_id,
					'owner_id'    => $user_id,
					'action'      => 'user_updated',
					'note'        => self::PUBLISH_DIRECT === $mode ? __( 'Submissions are published directly', 'reporterdesk' ) : __( 'Submissions go to review', 'reporterdesk' ),
				)
			);
		}
		return true;
	}

	/**
	 * The reporter's label (designation) set by an administrator, e.g. "Chief Reporter".
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function label( $user_id ) {
		return (string) get_user_meta( (int) $user_id, self::META_LABEL, true );
	}

	/**
	 * Labels to suggest in the reporter form: common designations plus every label already in use.
	 *
	 * @return string[]
	 */
	public static function label_suggestions() {
		global $wpdb;
		$defaults = array(
			__( 'Field Reporter', 'reporterdesk' ),
			__( 'Chief Reporter', 'reporterdesk' ),
			__( 'Senior Reporter', 'reporterdesk' ),
			__( 'Correspondent', 'reporterdesk' ),
			__( 'Photojournalist', 'reporterdesk' ),
			__( 'Editor', 'reporterdesk' ),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- distinct labels in use; there is no WordPress API for distinct meta values.
		$used = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> '' LIMIT 50", self::META_LABEL ) );
		return array_values( array_unique( array_merge( $defaults, $used ) ) );
	}

	/**
	 * Title case for names shown on the website: "chif editor" => "Chif Editor",
	 * "LALIT" => "Lalit". Words that already mix cases ("McDonald") and
	 * scripts without letter case are left as they are.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function title_case( $name ) {
		return (string) preg_replace_callback(
			'/[^\s\-]+/u',
			static function ( $m ) {
				$word  = $m[0];
				$lower = mb_strtolower( $word );
				if ( $word !== $lower && mb_strtoupper( $word ) !== $word ) {
					return mb_strtoupper( mb_substr( $word, 0, 1 ) ) . mb_substr( $word, 1 );
				}
				return mb_strtoupper( mb_substr( $lower, 0, 1 ) ) . mb_substr( $lower, 1 );
			},
			(string) $name
		);
	}

	/**
	 * A ReporterDesk user's name as shown on the website (title case).
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function public_name( $user_id ) {
		return self::title_case( self::name( $user_id ) );
	}

	/**
	 * Display name helper.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function name( $user_id ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user ) {
			return __( 'Unknown user', 'reporterdesk' );
		}
		return $user->display_name ? $user->display_name : $user->user_login;
	}

	/**
	 * Sanitize a phone number.
	 *
	 * @param string $phone Raw value.
	 * @return string
	 */
	public static function sanitize_phone( $phone ) {
		$phone = preg_replace( '/[^0-9+\-\s().]/', '', (string) $phone );
		return substr( trim( $phone ), 0, 30 );
	}

	/**
	 * Sanitize a list of category IDs, dropping anything that is not an existing category.
	 *
	 * @param mixed $ids Raw IDs.
	 * @return int[]
	 */
	public static function sanitize_category_ids( $ids ) {
		$ids   = array_filter( array_map( 'absint', (array) $ids ) );
		$clean = array();
		foreach ( array_unique( $ids ) as $id ) {
			$term = get_term( $id, 'category' );
			if ( $term && ! is_wp_error( $term ) ) {
				$clean[] = (int) $id;
			}
		}
		return $clean;
	}

	/**
	 * Categories explicitly assigned to a reporter.
	 *
	 * @param int $user_id User ID.
	 * @return int[]
	 */
	public static function assigned_categories( $user_id ) {
		$ids = get_user_meta( (int) $user_id, self::META_CATEGORIES, true );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : array();
	}

	/**
	 * Whether the reporter may use every category (explicit "All categories"
	 * choice, or no assignment while the default policy is "all").
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function has_all_categories( $user_id ) {
		$flag = get_user_meta( (int) $user_id, self::META_ALL_CATS, true );
		if ( '' !== $flag ) {
			return (bool) $flag;
		}
		return ! self::assigned_categories( $user_id ) && 'all' === NewsCMS_Settings::get( 'default_category_access' );
	}

	/**
	 * Store a reporter's category access.
	 *
	 * @param int   $user_id User ID.
	 * @param bool  $all     All categories (including ones created later).
	 * @param int[] $ids     Specific categories when $all is false.
	 */
	public static function set_category_access( $user_id, $all, array $ids = array() ) {
		update_user_meta( (int) $user_id, self::META_ALL_CATS, $all ? 1 : 0 );
		update_user_meta( (int) $user_id, self::META_CATEGORIES, $all ? array() : array_values( array_unique( array_map( 'intval', $ids ) ) ) );
	}

	/**
	 * Category IDs a reporter may use, according to assignments and the default policy.
	 *
	 * @param int $user_id User ID.
	 * @return int[]
	 */
	public static function allowed_category_ids( $user_id ) {
		if ( '1' === (string) get_user_meta( (int) $user_id, self::META_ALL_CATS, true ) ) {
			return array_map( 'intval', get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'fields' => 'ids' ) ) );
		}
		$assigned = self::assigned_categories( $user_id );
		if ( $assigned ) {
			return self::sanitize_category_ids( $assigned );
		}
		// "All categories" explicitly switched off and nothing assigned: no access.
		if ( '0' === (string) get_user_meta( (int) $user_id, self::META_ALL_CATS, true ) ) {
			return array();
		}
		if ( 'all' === NewsCMS_Settings::get( 'default_category_access' ) ) {
			return array_map( 'intval', get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'fields' => 'ids' ) ) );
		}
		return array();
	}

	/**
	 * Category term objects a reporter may use.
	 *
	 * @param int $user_id User ID.
	 * @return WP_Term[]
	 */
	public static function allowed_categories( $user_id ) {
		$ids = self::allowed_category_ids( $user_id );
		if ( ! $ids ) {
			return array();
		}
		$terms = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'include' => $ids, 'orderby' => 'name' ) );
		return is_wp_error( $terms ) ? array() : $terms;
	}

	/**
	 * Whether the reporter may use a category.
	 *
	 * @param int $user_id User ID.
	 * @param int $term_id Category ID.
	 * @return bool
	 */
	public static function can_use_category( $user_id, $term_id ) {
		return in_array( (int) $term_id, self::allowed_category_ids( $user_id ), true );
	}

	/**
	 * Validate and normalise reporter form data.
	 *
	 * @param array $data    Raw data.
	 * @param int   $user_id Existing user being edited, 0 for new.
	 * @return array|WP_Error
	 */
	public static function validate( array $data, $user_id = 0 ) {
		$errors = new WP_Error();
		$clean  = array(
			'full_name'  => sanitize_text_field( $data['full_name'] ?? '' ),
			'email'      => sanitize_email( $data['email'] ?? '' ),
			'phone'      => self::sanitize_phone( $data['phone'] ?? '' ),
			'label'      => sanitize_text_field( $data['label'] ?? '' ),
			'status'     => ( ( $data['status'] ?? self::STATUS_ACTIVE ) === self::STATUS_INACTIVE ) ? self::STATUS_INACTIVE : self::STATUS_ACTIVE,
			'publish'    => ( ( $data['publish_mode'] ?? self::PUBLISH_REVIEW ) === self::PUBLISH_DIRECT ) ? self::PUBLISH_DIRECT : self::PUBLISH_REVIEW,
			'categories' => self::sanitize_category_ids( $data['categories'] ?? array() ),
			// "All categories" is the default when the caller does not say otherwise.
			'all_cats'   => array_key_exists( 'all_categories', $data ) ? ! empty( $data['all_categories'] ) : true,
			'photo_id'   => absint( $data['photo_id'] ?? 0 ),
		);
		if ( $clean['all_cats'] ) {
			$clean['categories'] = array();
		}

		if ( ! $clean['all_cats'] && ! $clean['categories'] ) {
			$errors->add( 'categories', __( 'Select at least one category, or choose "All categories".', 'reporterdesk' ) );
		}

		if ( mb_strlen( $clean['label'] ) > self::LABEL_MAX ) {
			/* translators: %d: max characters. */
			$errors->add( 'label', sprintf( __( 'The label must be %d characters or fewer.', 'reporterdesk' ), self::LABEL_MAX ) );
		}

		if ( '' === $clean['full_name'] ) {
			$errors->add( 'full_name', __( 'Full name is required.', 'reporterdesk' ) );
		} elseif ( mb_strlen( $clean['full_name'] ) > 100 ) {
			$errors->add( 'full_name', __( 'Full name must be 100 characters or fewer.', 'reporterdesk' ) );
		}

		if ( ! $clean['email'] || ! is_email( $clean['email'] ) ) {
			$errors->add( 'email', __( 'A valid email address is required.', 'reporterdesk' ) );
		} else {
			$owner = email_exists( $clean['email'] );
			if ( $owner && (int) $owner !== (int) $user_id ) {
				$errors->add( 'email', __( 'This email address is already registered.', 'reporterdesk' ) );
			}
		}

		// The email address is the username. Characters WordPress does not allow
		// in usernames (e.g. "+") are dropped; reporters can sign in with either.
		if ( ! $user_id && ! $errors->get_error_message( 'email' ) ) {
			$clean['username'] = sanitize_user( $clean['email'], true );
			if ( mb_strlen( $clean['username'] ) > 60 ) {
				$errors->add( 'email', __( 'The email address is too long to be used as a username (max 60 characters).', 'reporterdesk' ) );
			} elseif ( '' === $clean['username'] || ! validate_username( $clean['username'] ) ) {
				$errors->add( 'email', __( 'This email address cannot be used as a username.', 'reporterdesk' ) );
			} elseif ( username_exists( $clean['username'] ) ) {
				$errors->add( 'email', __( 'An account with this email address as username already exists.', 'reporterdesk' ) );
			}
		}

		if ( $clean['photo_id'] && ! wp_attachment_is_image( $clean['photo_id'] ) ) {
			$clean['photo_id'] = 0;
		}

		return $errors->has_errors() ? $errors : $clean;
	}

	/**
	 * Whether the current user may create reporter accounts: the plugin
	 * capability plus core's create_users (administrators by default).
	 *
	 * @return bool
	 */
	public static function can_create() {
		return current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) && current_user_can( 'create_users' );
	}

	/**
	 * Whether the current user may delete a reporter account: the plugin
	 * capability plus core's delete_user for that account.
	 *
	 * @param int $user_id Reporter.
	 * @return bool
	 */
	public static function can_delete( $user_id ) {
		return current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) && current_user_can( 'delete_user', (int) $user_id );
	}

	/**
	 * Create a reporter account. A random password is generated; the reporter
	 * sets their own password through the secure WordPress reset-key flow.
	 *
	 * @param array $data Raw data.
	 * @return int|WP_Error User ID.
	 */
	public static function create( array $data ) {
		// Accounts are only created by users who may create users in WordPress core.
		if ( ! self::can_create() ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to create reporters.', 'reporterdesk' ) );
		}
		$clean = self::validate( $data );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$parts   = preg_split( '/\s+/', $clean['full_name'], 2 );
		$user_id = wp_insert_user(
			array(
				'user_login'   => $clean['username'],
				'user_email'   => $clean['email'],
				'user_pass'    => wp_generate_password( 32, true, true ),
				'display_name' => $clean['full_name'],
				'nickname'     => $clean['full_name'],
				'first_name'   => $parts[0] ?? '',
				'last_name'    => $parts[1] ?? '',
				'role'         => NewsCMS_Roles::ROLE,
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		update_user_meta( $user_id, self::META_STATUS, $clean['status'] );
		update_user_meta( $user_id, self::META_PUBLISH, $clean['publish'] );
		update_user_meta( $user_id, self::META_LABEL, $clean['label'] );
		self::set_category_access( $user_id, $clean['all_cats'], $clean['categories'] );
		update_user_meta( $user_id, self::META_PHONE, $clean['phone'] );
		if ( $clean['photo_id'] ) {
			update_user_meta( $user_id, self::META_PHOTO, $clean['photo_id'] );
		}
		update_user_meta( $user_id, 'show_admin_bar_front', 'false' );

		NewsCMS_Audit_Log::log( array( 'object_type' => 'user', 'object_id' => $user_id, 'owner_id' => $user_id, 'action' => 'user_created' ) );

		/**
		 * Fires after a reporter account is created.
		 *
		 * @param int $user_id New user ID.
		 */
		do_action( 'newscms_reporter_created', $user_id );

		return $user_id;
	}

	/**
	 * Update a reporter's details.
	 *
	 * @param int   $user_id User ID.
	 * @param array $data    Raw data.
	 * @return true|WP_Error
	 */
	public static function update( $user_id, array $data ) {
		$user_id = (int) $user_id;
		if ( ! self::is_reporter_account( $user_id ) ) {
			return new WP_Error( 'not_reporter', __( 'This user is not a reporter.', 'reporterdesk' ) );
		}
		if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) || ! ( current_user_can( 'edit_user', $user_id ) || NewsCMS_Roles::is_chief_editor() ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to edit this reporter.', 'reporterdesk' ) );
		}
		$clean = self::validate( $data, $user_id );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$parts  = preg_split( '/\s+/', $clean['full_name'], 2 );
		$result = wp_update_user(
			array(
				'ID'           => $user_id,
				'user_email'   => $clean['email'],
				'display_name' => $clean['full_name'],
				'nickname'     => $clean['full_name'],
				'first_name'   => $parts[0] ?? '',
				'last_name'    => $parts[1] ?? '',
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		self::set_category_access( $user_id, $clean['all_cats'], $clean['categories'] );
		update_user_meta( $user_id, self::META_PHONE, $clean['phone'] );
		update_user_meta( $user_id, self::META_LABEL, $clean['label'] );
		if ( $clean['photo_id'] ) {
			update_user_meta( $user_id, self::META_PHOTO, $clean['photo_id'] );
		} else {
			delete_user_meta( $user_id, self::META_PHOTO );
		}
		self::set_status( $user_id, $clean['status'] );
		self::set_publish_mode( $user_id, $clean['publish'] );

		NewsCMS_Audit_Log::log( array( 'object_type' => 'user', 'object_id' => $user_id, 'owner_id' => $user_id, 'action' => 'user_updated' ) );
		return true;
	}

	/**
	 * Update a chief editor's public profile (name, label, photo). Administrators only.
	 *
	 * @param int   $user_id Chief editor.
	 * @param array $data    Raw data: full_name, label, photo_id.
	 * @return true|WP_Error
	 */
	public static function update_chief_editor( $user_id, array $data ) {
		$user_id = (int) $user_id;
		if ( ! current_user_can( 'promote_users' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to edit chief editors.', 'reporterdesk' ) );
		}
		if ( ! NewsCMS_Roles::is_chief_editor( $user_id ) ) {
			return new WP_Error( 'not_chief', __( 'This user is not a chief editor.', 'reporterdesk' ) );
		}
		$name  = sanitize_text_field( $data['full_name'] ?? '' );
		$label = sanitize_text_field( $data['label'] ?? '' );
		$photo = absint( $data['photo_id'] ?? 0 );

		$errors = new WP_Error();
		if ( '' === $name || mb_strlen( $name ) > 100 ) {
			$errors->add( 'full_name', __( 'Full name is required (up to 100 characters).', 'reporterdesk' ) );
		}
		if ( mb_strlen( $label ) > self::LABEL_MAX ) {
			/* translators: %d: max characters. */
			$errors->add( 'label', sprintf( __( 'The label must be %d characters or fewer.', 'reporterdesk' ), self::LABEL_MAX ) );
		}
		if ( $errors->has_errors() ) {
			return $errors;
		}

		$parts  = preg_split( '/\s+/', $name, 2 );
		$result = wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => $name,
				'nickname'     => $name,
				'first_name'   => $parts[0] ?? '',
				'last_name'    => $parts[1] ?? '',
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		update_user_meta( $user_id, self::META_LABEL, $label );
		if ( $photo && wp_attachment_is_image( $photo ) ) {
			update_user_meta( $user_id, self::META_PHOTO, $photo );
		} else {
			delete_user_meta( $user_id, self::META_PHOTO );
		}
		NewsCMS_Audit_Log::log( array( 'object_type' => 'user', 'object_id' => $user_id, 'owner_id' => $user_id, 'action' => 'user_updated', 'note' => __( 'Chief editor profile updated', 'reporterdesk' ) ) );
		return true;
	}

	/**
	 * Whether a user ID belongs to a reporter account (role based, regardless of status).
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_reporter_account( $user_id ) {
		$user = get_userdata( (int) $user_id );
		return $user && in_array( NewsCMS_Roles::ROLE, (array) $user->roles, true );
	}

	/**
	 * Activate or deactivate a reporter. Deactivation destroys all sessions.
	 *
	 * @param int    $user_id User ID.
	 * @param string $status  active|inactive.
	 * @return true|WP_Error
	 */
	public static function set_status( $user_id, $status ) {
		$user_id = (int) $user_id;
		if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to change reporter status.', 'reporterdesk' ) );
		}
		if ( ! self::is_reporter_account( $user_id ) ) {
			return new WP_Error( 'not_reporter', __( 'This user is not a reporter.', 'reporterdesk' ) );
		}
		$status   = self::STATUS_INACTIVE === $status ? self::STATUS_INACTIVE : self::STATUS_ACTIVE;
		$previous = self::is_active( $user_id ) ? self::STATUS_ACTIVE : self::STATUS_INACTIVE;

		update_user_meta( $user_id, self::META_STATUS, $status );

		if ( self::STATUS_INACTIVE === $status ) {
			WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		}
		if ( $previous !== $status ) {
			NewsCMS_Audit_Log::log(
				array(
					'object_type' => 'user',
					'object_id'   => $user_id,
					'owner_id'    => $user_id,
					'action'      => self::STATUS_INACTIVE === $status ? 'deactivated' : 'activated',
				)
			);
		}
		return true;
	}

	/**
	 * Email a secure password reset / setup link to a reporter.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $is_new  Whether this is the initial account setup email.
	 * @return true|WP_Error
	 */
	public static function send_password_link( $user_id, $is_new = false ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user ) {
			return new WP_Error( 'invalid_user', __( 'User not found.', 'reporterdesk' ) );
		}
		$key = get_password_reset_key( $user );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$url = network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $user->user_login ), 'login' );

		$sent = NewsCMS_Notifications::send_password_setup( $user, $url, $is_new );
		if ( ! $sent ) {
			return new WP_Error( 'mail_failed', __( 'The email could not be sent. Check the site\'s mail configuration.', 'reporterdesk' ) );
		}
		NewsCMS_Audit_Log::log( array( 'object_type' => 'user', 'object_id' => $user->ID, 'owner_id' => $user->ID, 'action' => 'reset_sent' ) );
		return true;
	}

	/**
	 * Delete a reporter account.
	 *
	 * @param int    $user_id     User ID.
	 * @param string $mode        'reassign' (keep articles under another user) or 'delete' (delete articles).
	 * @param int    $reassign_to Target user for reassignment.
	 * @return true|WP_Error
	 */
	public static function delete( $user_id, $mode, $reassign_to = 0 ) {
		$user_id     = (int) $user_id;
		$reassign_to = (int) $reassign_to;

		if ( ! self::can_delete( $user_id ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to delete this reporter.', 'reporterdesk' ) );
		}
		if ( ! self::is_reporter_account( $user_id ) ) {
			return new WP_Error( 'not_reporter', __( 'This user is not a reporter.', 'reporterdesk' ) );
		}
		if ( get_current_user_id() === $user_id ) {
			return new WP_Error( 'self', __( 'You cannot delete your own account here.', 'reporterdesk' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';
		$name = self::name( $user_id );

		if ( 'reassign' === $mode ) {
			if ( ! $reassign_to || $reassign_to === $user_id || ! get_userdata( $reassign_to ) ) {
				return new WP_Error( 'reassign', __( 'Choose a valid user to receive the articles.', 'reporterdesk' ) );
			}
			$posts = get_posts(
				array(
					'author'         => $user_id,
					'post_type'      => 'any',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			foreach ( $posts as $post_id ) {
				if ( 'post' === get_post_type( $post_id ) ) {
					update_post_meta( $post_id, '_newscms_original_reporter', $name );
					NewsCMS_Audit_Log::log(
						array(
							'object_id' => $post_id,
							'owner_id'  => $reassign_to,
							'action'    => 'reassigned',
							/* translators: 1: old author name, 2: new author name. */
							'note'      => sprintf( __( 'From %1$s to %2$s', 'reporterdesk' ), $name, self::name( $reassign_to ) ),
						)
					);
				}
			}
			$ok = wp_delete_user( $user_id, $reassign_to );
		} elseif ( 'delete' === $mode ) {
			if ( ! current_user_can( 'delete_others_posts' ) ) {
				return new WP_Error( 'forbidden', __( 'You are not allowed to delete other users\' articles.', 'reporterdesk' ) );
			}
			$ok = wp_delete_user( $user_id );
		} else {
			return new WP_Error( 'mode', __( 'Choose what should happen to the reporter\'s articles.', 'reporterdesk' ) );
		}

		if ( ! $ok ) {
			return new WP_Error( 'delete_failed', __( 'The reporter could not be deleted.', 'reporterdesk' ) );
		}
		NewsCMS_Audit_Log::log( array( 'object_type' => 'user', 'object_id' => $user_id, 'action' => 'user_deleted', 'note' => $name ) );
		return true;
	}

	/**
	 * Article counts per workflow state for one reporter (one query).
	 *
	 * @param int $user_id User ID.
	 * @return array state => count, plus 'total'.
	 */
	public static function article_counts( $user_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one grouped count per reporter instead of a query per status; it must be live, so it is not cached.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_value AS state, COUNT(*) AS total
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
				WHERE p.post_type = 'post' AND p.post_author = %d AND p.post_status NOT IN ('trash','auto-draft','inherit')
				GROUP BY pm.meta_value",
				NewsCMS_Workflow::META_STATE,
				$user_id
			)
		);
		$counts = array_fill_keys( array_keys( NewsCMS_Workflow::states() ), 0 );
		foreach ( $rows as $row ) {
			if ( isset( $counts[ $row->state ] ) ) {
				$counts[ $row->state ] = (int) $row->total;
			}
		}
		$counts['total'] = array_sum( $counts );
		return $counts;
	}

	/**
	 * Reporter totals for the Reporters screen.
	 *
	 * @return array total, active, inactive, direct (publish without review).
	 */
	public static function totals() {
		$ids      = get_users( array( 'role' => NewsCMS_Roles::ROLE, 'fields' => 'ID' ) );
		$total    = count( $ids );
		$inactive = $total ? self::count_with_meta( self::META_STATUS, self::STATUS_INACTIVE ) : 0;
		return array(
			'total'    => $total,
			'active'   => $total - $inactive,
			'inactive' => $inactive,
			'direct'   => $total ? self::count_with_meta( self::META_PUBLISH, self::PUBLISH_DIRECT ) : 0,
		);
	}

	/**
	 * Number of reporters with a given user meta value.
	 *
	 * @param string $key   Meta key.
	 * @param string $value Meta value.
	 * @return int
	 */
	private static function count_with_meta( $key, $value ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a single COUNT; WP_User_Query would load every matching user.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT um.user_id) FROM {$wpdb->usermeta} um
				INNER JOIN {$wpdb->usermeta} cap ON cap.user_id = um.user_id AND cap.meta_key = %s AND cap.meta_value LIKE %s
				WHERE um.meta_key = %s AND um.meta_value = %s",
				$wpdb->get_blog_prefix() . 'capabilities',
				'%' . $wpdb->esc_like( '"' . NewsCMS_Roles::ROLE . '"' ) . '%',
				$key,
				$value
			)
		);
	}

	/**
	 * Profile photo URL, falling back to the Gravatar.
	 *
	 * @param int $user_id User ID.
	 * @param int $size    Pixel size.
	 * @return string
	 */
	public static function photo_url( $user_id, $size = 64 ) {
		$photo = (int) get_user_meta( (int) $user_id, self::META_PHOTO, true );
		if ( $photo ) {
			$src = wp_get_attachment_image_url( $photo, 'thumbnail' );
			if ( $src ) {
				return $src;
			}
		}
		return (string) get_avatar_url( (int) $user_id, array( 'size' => $size ) );
	}
}
