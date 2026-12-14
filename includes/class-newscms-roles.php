<?php
/**
 * Roles, capabilities and admin-area access control.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Reporter role and ReporterDesk capabilities.
 *
 * Reporters deliberately do NOT receive edit_posts / publish_posts. All of
 * their article operations go through ReporterDesk controllers, which perform
 * their own ownership and workflow checks. This keeps the REST API, XML-RPC
 * and wp-admin from offering a side door around the editorial workflow.
 */
class NewsCMS_Roles {

	const ROLE  = 'newscms_reporter';
	const CHIEF = 'newscms_chief_editor';

	const CAP_SUBMIT           = 'newscms_submit_news';
	const CAP_REVIEW           = 'newscms_review_news';
	const CAP_MANAGE_REPORTERS = 'newscms_manage_reporters';
	const CAP_MANAGE_SETTINGS  = 'newscms_manage_settings';

	/**
	 * Hook runtime filters.
	 */
	public static function init() {
		add_filter( 'map_meta_cap', array( __CLASS__, 'map_meta_cap' ), 10, 4 );
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'restrict_media_library' ) );
		add_action( 'admin_init', array( __CLASS__, 'block_admin_access' ), 1 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'hide_admin_bar' ) );
		add_action( 'admin_menu', array( __CLASS__, 'chief_editor_menu' ), 999 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'chief_editor_admin_bar' ), 999 );
		add_filter( 'login_redirect', array( __CLASS__, 'chief_editor_login_redirect' ), 10, 3 );
	}

	/**
	 * Core capabilities of the Chief Editor role: enough to review, edit and
	 * publish news and to pick reporter photos. No user, theme, plugin or
	 * settings capabilities; reporter accounts are managed through ReporterDesk only.
	 *
	 * @return array
	 */
	public static function chief_editor_caps() {
		return array(
			'read'                   => true,
			'upload_files'           => true,
			'edit_posts'             => true,
			'edit_others_posts'      => true,
			'edit_published_posts'   => true,
			'edit_private_posts'     => true,
			'read_private_posts'     => true,
			'publish_posts'          => true,
			'delete_posts'           => true,
			'delete_others_posts'    => true,
			'delete_published_posts' => true,
			'delete_private_posts'   => true,
			self::CAP_REVIEW           => true,
			self::CAP_MANAGE_REPORTERS => true,
		);
	}

	/**
	 * Capabilities granted to each role.
	 *
	 * @return array
	 */
	public static function role_caps() {
		return array(
			'administrator' => array( self::CAP_REVIEW, self::CAP_MANAGE_REPORTERS, self::CAP_MANAGE_SETTINGS ),
			'editor'        => array( self::CAP_REVIEW ),
		);
	}

	/**
	 * Create the reporter role and grant capabilities. Safe to run repeatedly.
	 */
	public static function install() {
		$reporter_caps = array(
			'read'           => true,
			'upload_files'   => true,
			self::CAP_SUBMIT => true,
		);

		foreach ( array( self::ROLE => array( __( 'Reporter', 'reporterdesk' ), $reporter_caps ), self::CHIEF => array( __( 'Chief Editor', 'reporterdesk' ), self::chief_editor_caps() ) ) as $role_name => $def ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				add_role( $role_name, $def[0], $def[1] );
				continue;
			}
			foreach ( $def[1] as $cap => $grant ) {
				if ( ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap, $grant );
				}
			}
		}

		foreach ( self::role_caps() as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				if ( ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	/**
	 * Whether a user is a reporter (can submit, cannot review).
	 *
	 * @param int|null $user_id User ID, defaults to the current user.
	 * @return bool
	 */
	public static function is_reporter( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		if ( ! $user_id ) {
			return false;
		}
		return user_can( $user_id, self::CAP_SUBMIT ) && ! user_can( $user_id, self::CAP_REVIEW );
	}

	/**
	 * Whether a user has the Chief Editor role (and is not also an administrator).
	 *
	 * @param int|null $user_id User ID, defaults to the current user.
	 * @return bool
	 */
	public static function is_chief_editor( $user_id = null ) {
		$user = null === $user_id ? wp_get_current_user() : get_userdata( (int) $user_id );
		if ( ! $user || ! $user->exists() ) {
			return false;
		}
		return in_array( self::CHIEF, (array) $user->roles, true ) && ! in_array( 'administrator', (array) $user->roles, true );
	}

	/**
	 * Authors whose news a user may see and work on in ReporterDesk. Chief editors
	 * sit above all reporters: they get their own news and every reporter's.
	 *
	 * @param int|null $user_id User ID, defaults to the current user.
	 * @return int[]|null Author IDs, or null for no limit (administrators, editors).
	 */
	public static function visible_authors( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		if ( ! self::is_chief_editor( $user_id ) ) {
			return null;
		}
		$reporters = array_map( 'intval', get_users( array( 'role' => self::ROLE, 'fields' => 'ID' ) ) );
		return array_values( array_unique( array_merge( array( $user_id ), $reporters ) ) );
	}

	/**
	 * Whether a chief editor may work on a post: their own or a reporter's.
	 *
	 * @param int     $user_id User ID.
	 * @param WP_Post $post    Post.
	 * @return bool
	 */
	public static function chief_editor_owns( $user_id, $post ) {
		$author = (int) $post->post_author;
		return $author === (int) $user_id || NewsCMS_Reporters::is_reporter_account( $author );
	}

	/**
	 * Whether a Chief Editor may open a wp-admin screen. Only ReporterDesk screens,
	 * their own profile, the editor for ReporterDesk news and the technical endpoints.
	 *
	 * @param string $pagenow Admin file, e.g. admin.php.
	 * @param string $page    The ?page= argument.
	 * @param int    $post_id The ?post= argument (for post.php).
	 * @return bool
	 */
	public static function chief_editor_can_open( $pagenow, $page = '', $post_id = 0 ) {
		if ( in_array( $pagenow, array( 'admin-post.php', 'admin-ajax.php', 'async-upload.php', 'profile.php' ), true ) ) {
			return true;
		}
		if ( 'admin.php' === $pagenow ) {
			return 0 === strpos( (string) $page, 'newscms' );
		}
		if ( 'post.php' === $pagenow ) {
			return $post_id && NewsCMS_Workflow::is_managed( $post_id ) && current_user_can( 'edit_post', $post_id );
		}
		return false;
	}

	/**
	 * Let reporters edit metadata (alt text etc.) of attachments they uploaded
	 * themselves, which the media modal requires. Nothing else is granted.
	 *
	 * @param string[] $caps    Required primitive caps.
	 * @param string   $cap     Requested cap.
	 * @param int      $user_id User ID.
	 * @param array    $args    Extra args.
	 * @return string[]
	 */
	public static function map_meta_cap( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'edit_post', 'delete_post', 'publish_post' ), true ) || empty( $args[0] ) ) {
			return $caps;
		}
		$post = get_post( (int) $args[0] );
		// Chief editors cannot touch news by administrators, editors or other chief editors.
		if ( $post && 'post' === $post->post_type && self::is_chief_editor( $user_id ) && ! self::chief_editor_owns( $user_id, $post ) ) {
			return array( 'do_not_allow' );
		}
		if ( 'edit_post' !== $cap || ! $post || 'attachment' !== $post->post_type || (int) $post->post_author !== (int) $user_id ) {
			return $caps;
		}
		if ( self::is_reporter( $user_id ) && ! user_can( $user_id, 'edit_posts' ) ) {
			return array( 'upload_files' );
		}
		return $caps;
	}

	/**
	 * Restrict the media library modal to the reporter's own images.
	 *
	 * @param array $query WP_Query args.
	 * @return array
	 */
	public static function restrict_media_library( $query ) {
		if ( self::is_reporter() ) {
			$query['author']         = get_current_user_id();
			$query['post_mime_type'] = 'image';
		}
		return $query;
	}

	/**
	 * Keep reporters out of wp-admin, except the technical endpoints the
	 * frontend relies on (admin-ajax.php for the media modal, async-upload.php
	 * for uploads and admin-post.php).
	 */
	public static function block_admin_access() {
		if ( wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return;
		}
		global $pagenow;
		if ( self::is_chief_editor() ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- routing only.
			$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : ( isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			// phpcs:enable
			if ( ! self::chief_editor_can_open( $pagenow, $page, $post_id ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=newscms' ) );
				exit;
			}
			return;
		}
		if ( ! self::is_reporter() ) {
			return;
		}
		$allowed = array( 'async-upload.php', 'admin-post.php', 'admin-ajax.php' );
		if ( in_array( $pagenow, $allowed, true ) ) {
			return;
		}
		wp_safe_redirect( NewsCMS_Settings::dashboard_url() );
		exit;
	}

	/**
	 * Hide the admin toolbar for reporters.
	 *
	 * @param bool $show Whether to show.
	 * @return bool
	 */
	public static function hide_admin_bar( $show ) {
		return self::is_reporter() ? false : $show;
	}

	/**
	 * Chief Editors see only the ReporterDesk menu in wp-admin.
	 */
	public static function chief_editor_menu() {
		if ( ! self::is_chief_editor() ) {
			return;
		}
		global $menu;
		foreach ( (array) $menu as $item ) {
			if ( ! empty( $item[2] ) && 'newscms' !== $item[2] ) {
				remove_menu_page( $item[2] );
			}
		}
	}

	/**
	 * Trim the toolbar for Chief Editors to the site link and their account menu.
	 *
	 * @param WP_Admin_Bar $bar Toolbar.
	 */
	public static function chief_editor_admin_bar( $bar ) {
		if ( ! self::is_chief_editor() ) {
			return;
		}
		foreach ( array( 'wp-logo', 'comments', 'new-content', 'updates', 'customize', 'edit', 'dashboard', 'appearance', 'themes', 'widgets', 'menus', 'search' ) as $node ) {
			$bar->remove_node( $node );
		}
		if ( ! is_admin() ) {
			$bar->add_node(
				array(
					'parent' => 'site-name',
					'id'     => 'newscms-admin',
					'title'  => __( 'ReporterDesk', 'reporterdesk' ),
					'href'   => admin_url( 'admin.php?page=newscms' ),
				)
			);
		}
	}

	/**
	 * Send Chief Editors straight to ReporterDesk after signing in.
	 *
	 * @param string           $redirect  Destination.
	 * @param string           $requested Requested destination.
	 * @param WP_User|WP_Error $user      User.
	 * @return string
	 */
	public static function chief_editor_login_redirect( $redirect, $requested, $user ) {
		if ( $user instanceof WP_User && self::is_chief_editor( $user->ID ) && ( '' === $requested || admin_url() === $requested ) ) {
			return admin_url( 'admin.php?page=newscms' );
		}
		return $redirect;
	}
}
