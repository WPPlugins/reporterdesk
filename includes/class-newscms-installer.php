<?php
/**
 * Activation, deactivation and upgrade routines.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin lifecycle.
 */
class NewsCMS_Installer {

	const VERSION_OPTION = 'newscms_version';
	const PAGES_OPTION   = 'newscms_created_pages';

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::install();
		self::ensure_pages();
	}

	/**
	 * Deactivation hook. Content, users, settings and history are kept.
	 */
	public static function deactivate() {
		// ReporterDesk registers no cron events or rewrite rules, so there is nothing
		// runtime-only to tear down. The Reporter role is kept so reporter
		// accounts remain valid if the plugin is re-activated.
		delete_transient( 'newscms_flash_' . get_current_user_id() );
	}

	/**
	 * Run install steps when the stored version differs (e.g. after an update
	 * that was not followed by re-activation).
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::VERSION_OPTION ) !== NEWSCMS_VERSION . ':' . NEWSCMS_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Idempotent install: roles, settings defaults and audit table.
	 */
	public static function install() {
		NewsCMS_Roles::install();
		NewsCMS_Audit_Log::install();

		if ( false === get_option( NewsCMS_Settings::OPTION ) ) {
			add_option( NewsCMS_Settings::OPTION, NewsCMS_Settings::defaults() );
		}
		NewsCMS_Settings::flush();

		// Reporters and chief editors who already wrote news before getting their role.
		foreach ( get_users( array( 'role__in' => array( NewsCMS_Roles::ROLE, NewsCMS_Roles::CHIEF ), 'fields' => 'ID' ) ) as $user_id ) {
			NewsCMS_Workflow::adopt_posts( (int) $user_id );
		}

		update_option( self::VERSION_OPTION, NEWSCMS_VERSION . ':' . NEWSCMS_DB_VERSION );
	}

	/**
	 * Create the Login and Dashboard pages if they are not configured yet.
	 * Existing pages that already contain the shortcode are reused, so
	 * repeated activation never creates duplicates.
	 */
	public static function ensure_pages() {
		$pages   = array(
			'login_page_id'     => array( 'shortcode' => 'newscms_login', 'title' => __( 'Reporter Login', 'reporterdesk' ), 'slug' => 'login' ),
			'dashboard_page_id' => array( 'shortcode' => 'newscms_dashboard', 'title' => __( 'Reporter Dashboard', 'reporterdesk' ), 'slug' => 'reporter-dashboard' ),
		);
		$created = (array) get_option( self::PAGES_OPTION, array() );
		$updates = array();

		foreach ( $pages as $key => $page ) {
			$current = (int) NewsCMS_Settings::get( $key );
			if ( $current && 'page' === get_post_type( $current ) && 'trash' !== get_post_status( $current ) ) {
				continue;
			}

			$existing = self::find_page_with_shortcode( $page['shortcode'] );
			if ( $existing ) {
				$updates[ $key ] = $existing;
				continue;
			}

			$id = wp_insert_post(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'post_title'     => $page['title'],
					'post_name'      => $page['slug'],
					'post_content'   => '<!-- wp:shortcode -->[' . $page['shortcode'] . ']<!-- /wp:shortcode -->',
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
				),
				true
			);
			if ( ! is_wp_error( $id ) ) {
				$updates[ $key ] = $id;
				$created[]       = $id;
			}
		}

		if ( $updates ) {
			NewsCMS_Settings::update( $updates );
		}
		update_option( self::PAGES_OPTION, array_values( array_unique( array_map( 'intval', $created ) ) ), false );
	}

	/**
	 * Find a published page containing a shortcode.
	 *
	 * @param string $shortcode Shortcode tag.
	 * @return int Page ID or 0.
	 */
	private static function find_page_with_shortcode( $shortcode ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( '[' . $shortcode ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- runs only on activation; WP_Query cannot search post content by LIKE on pages efficiently.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID ASC LIMIT 1",
				$like
			)
		);
	}
}
