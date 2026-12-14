<?php
/**
 * WordPress admin integration: menus, screens and action handlers.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin controller.
 */
class NewsCMS_Admin {

	/**
	 * Screen hook suffixes.
	 *
	 * @var array
	 */
	private static $hooks = array();

	/**
	 * Hook WordPress.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'option_page_capability_newscms_settings_group', array( __CLASS__, 'settings_capability' ) );
		add_filter( 'plugin_action_links_' . NEWSCMS_BASENAME, array( __CLASS__, 'action_links' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'post_states' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );

		add_action( 'admin_post_newscms_article_action', array( __CLASS__, 'handle_article_action' ) );
		add_action( 'admin_post_newscms_save_reporter', array( __CLASS__, 'handle_save_reporter' ) );
		add_action( 'admin_post_newscms_reporter_status', array( __CLASS__, 'handle_reporter_status' ) );
		add_action( 'admin_post_newscms_reporter_publish', array( __CLASS__, 'handle_reporter_publish' ) );
		add_action( 'admin_post_newscms_chief_editor', array( __CLASS__, 'handle_chief_editor' ) );
		add_action( 'admin_post_newscms_save_chief', array( __CLASS__, 'handle_save_chief' ) );
		add_action( 'admin_post_newscms_save_news', array( __CLASS__, 'handle_save_news' ) );
		add_action( 'admin_post_newscms_reporter_reset', array( __CLASS__, 'handle_reporter_reset' ) );
		add_action( 'admin_post_newscms_delete_reporter', array( __CLASS__, 'handle_delete_reporter' ) );
		add_action( 'admin_post_newscms_create_pages', array( __CLASS__, 'handle_create_pages' ) );
	}

	/* ---------------------------------------------------------------------
	 * Menus and assets
	 * ------------------------------------------------------------------- */

	/**
	 * Register the ReporterDesk admin menu.
	 */
	public static function menu() {
		$pending = 0;
		if ( current_user_can( NewsCMS_Roles::CAP_REVIEW ) ) {
			$counts  = NewsCMS_Workflow::global_counts();
			$pending = $counts['pending'];
		}
		$bubble = $pending ? sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>', $pending, number_format_i18n( $pending ) ) : '';

		self::$hooks['main'] = add_menu_page(
			__( 'ReporterDesk', 'reporterdesk' ),
			__( 'ReporterDesk', 'reporterdesk' ) . $bubble,
			NewsCMS_Roles::CAP_REVIEW,
			'newscms',
			array( __CLASS__, 'page_submissions' ),
			'dashicons-media-document',
			26
		);
		// The main ReporterDesk page is the submissions queue.
		self::$hooks['submissions'] = add_submenu_page( 'newscms', __( 'News Submissions', 'reporterdesk' ), __( 'News Submissions', 'reporterdesk' ) . $bubble, NewsCMS_Roles::CAP_REVIEW, 'newscms', array( __CLASS__, 'page_submissions' ) );
		// Old address of the queue (links in earlier emails): hidden, redirects to the main page.
		$legacy = add_submenu_page( '', __( 'News Submissions', 'reporterdesk' ), '', NewsCMS_Roles::CAP_REVIEW, 'newscms-submissions', '__return_null' );
		if ( $legacy ) {
			add_action( 'load-' . $legacy, array( __CLASS__, 'redirect_legacy_submissions' ) );
		}
		self::$hooks['add']         = add_submenu_page( 'newscms', __( 'Add News', 'reporterdesk' ), __( 'Add News', 'reporterdesk' ), 'edit_posts', 'newscms-add', array( __CLASS__, 'page_add_news' ) );
		self::$hooks['reporters']   = add_submenu_page( 'newscms', __( 'Reporters', 'reporterdesk' ), __( 'Reporters', 'reporterdesk' ), NewsCMS_Roles::CAP_REVIEW, 'newscms-reporters', array( __CLASS__, 'page_reporters' ) );
		self::$hooks['chiefs']      = add_submenu_page( 'newscms', __( 'Chief Editors', 'reporterdesk' ), __( 'Chief Editors', 'reporterdesk' ), 'promote_users', 'newscms-chief-editors', array( __CLASS__, 'page_chief_editors' ) );
		self::$hooks['settings']    = add_submenu_page( 'newscms', __( 'Settings', 'reporterdesk' ), __( 'Settings', 'reporterdesk' ), NewsCMS_Roles::CAP_MANAGE_SETTINGS, 'newscms-settings', array( __CLASS__, 'page_settings' ) );

		if ( ! empty( self::$hooks['submissions'] ) ) {
			add_action( 'load-' . self::$hooks['submissions'], array( __CLASS__, 'load_submissions' ) );
		}
		if ( ! empty( self::$hooks['reporters'] ) ) {
			add_action( 'load-' . self::$hooks['reporters'], array( __CLASS__, 'load_reporters' ) );
		}
	}

	/**
	 * Enqueue admin assets on ReporterDesk screens only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function enqueue( $hook ) {
		if ( ! in_array( $hook, self::$hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'newscms-admin', NEWSCMS_URL . 'admin/assets/css/admin.css', array(), newscms_asset_version( 'admin/assets/css/admin.css' ) );
		wp_enqueue_script( 'newscms-admin', NEWSCMS_URL . 'admin/assets/js/admin.js', array(), newscms_asset_version( 'admin/assets/js/admin.js' ), true );
		wp_localize_script(
			'newscms-admin',
			'newscmsAdmin',
			array(
				'confirm'       => __( 'Are you sure?', 'reporterdesk' ),
				'feedbackError' => __( 'Please write feedback for the reporter before rejecting.', 'reporterdesk' ),
				'choosePhoto'   => __( 'Choose profile photo', 'reporterdesk' ),
				'usePhoto'      => __( 'Use this photo', 'reporterdesk' ),
			)
		);
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::$hooks['reporters'] === $hook && in_array( $action, array( 'add', 'edit' ), true ) && current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}
		if ( ( ( self::$hooks['submissions'] === $hook && 'edit' === $action ) || self::$hooks['add'] === $hook ) && current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}
		if ( self::$hooks['chiefs'] === $hook && 'edit' === $action && current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}
		if ( self::$hooks['settings'] === $hook || ( self::$hooks['chiefs'] === $hook && 'edit' === $action ) ) {
			NewsCMS_Reporter_Box::enqueue_style();
		}
	}

	/**
	 * Settings page capability for options.php.
	 *
	 * @return string
	 */
	public static function settings_capability() {
		return NewsCMS_Roles::CAP_MANAGE_SETTINGS;
	}

	/**
	 * Plugin list "Settings" link.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		if ( current_user_can( NewsCMS_Roles::CAP_MANAGE_SETTINGS ) ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=newscms-settings' ) ) . '">' . esc_html__( 'Settings', 'reporterdesk' ) . '</a>' );
		}
		return $links;
	}

	/**
	 * Show the ReporterDesk state in the core Posts list.
	 *
	 * @param array   $states States.
	 * @param WP_Post $post   Post.
	 * @return array
	 */
	public static function post_states( $states, $post ) {
		$state = NewsCMS_Workflow::get_state( $post->ID );
		if ( 'post' === $post->post_type && in_array( $state, array( 'approved', 'rejected', 'unpublished' ), true ) ) {
			/* translators: %s: workflow state. */
			$states['newscms'] = sprintf( __( 'ReporterDesk: %s', 'reporterdesk' ), NewsCMS_Workflow::label( $state ) );
		}
		$settings = NewsCMS_Settings::all();
		if ( 'page' === $post->post_type ) {
			if ( (int) $settings['login_page_id'] === $post->ID ) {
				$states['newscms_login'] = __( 'Reporter Login', 'reporterdesk' );
			} elseif ( (int) $settings['dashboard_page_id'] === $post->ID ) {
				$states['newscms_dashboard'] = __( 'Reporter Dashboard', 'reporterdesk' );
			}
		}
		return $states;
	}

	/**
	 * Warn administrators when the frontend pages are not configured. Shown
	 * only on the plugin's own screens, never elsewhere in wp-admin.
	 */
	public static function setup_notice() {
		if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_SETTINGS ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, self::$hooks, true ) ) {
			return;
		}
		if ( NewsCMS_Settings::get( 'dashboard_page_id' ) && NewsCMS_Settings::get( 'login_page_id' ) ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=newscms_create_pages' ), 'newscms_create_pages' );
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'ReporterDesk needs a Reporter Login page and a Reporter Dashboard page.', 'reporterdesk' ) . ' <a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'Create pages automatically', 'reporterdesk' ) . '</a> <a href="' . esc_url( admin_url( 'admin.php?page=newscms-settings' ) ) . '">' . esc_html__( 'or choose existing pages', 'reporterdesk' ) . '</a></p></div>';
	}

	/* ---------------------------------------------------------------------
	 * Flash messages
	 * ------------------------------------------------------------------- */

	/**
	 * Queue a message for the next admin page load.
	 *
	 * @param string $type    success|error|warning|info.
	 * @param string $message Text.
	 */
	public static function flash( $type, $message ) {
		$key      = 'newscms_flash_' . get_current_user_id();
		$messages = (array) get_transient( $key );
		$messages = array_filter( $messages );
		$messages[] = array(
			'type'    => $type,
			'message' => $message,
		);
		set_transient( $key, $messages, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Print and clear queued messages.
	 */
	public static function render_flash() {
		$key      = 'newscms_flash_' . get_current_user_id();
		$messages = get_transient( $key );
		if ( ! $messages ) {
			return;
		}
		delete_transient( $key );
		foreach ( (array) $messages as $msg ) {
			if ( empty( $msg['message'] ) ) {
				continue;
			}
			$type = in_array( $msg['type'], array( 'success', 'error', 'warning', 'info' ), true ) ? $msg['type'] : 'info';
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $msg['message'] ) );
		}
	}

	/**
	 * Safe redirect back to a ReporterDesk admin URL.
	 *
	 * @param string $fallback Fallback URL.
	 */
	private static function redirect_back( $fallback ) {
		$target = isset( $_REQUEST['_newscms_return'] ) ? esc_url_raw( wp_unslash( $_REQUEST['_newscms_return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $target ) {
			$target = wp_get_referer();
		}
		$target = $target ? wp_validate_redirect( $target, $fallback ) : $fallback;
		if ( 0 !== strpos( $target, admin_url() ) ) {
			$target = $fallback;
		}
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * Abort with a permission error.
	 *
	 * @param string $message Message.
	 */
	private static function deny( $message = '' ) {
		wp_die( esc_html( $message ? $message : __( 'Sorry, you are not allowed to do that.', 'reporterdesk' ) ), esc_html__( 'Forbidden', 'reporterdesk' ), array( 'response' => 403, 'back_link' => true ) );
	}

	/* ---------------------------------------------------------------------
	 * Article actions
	 * ------------------------------------------------------------------- */

	/**
	 * Nonce action for a single article action.
	 *
	 * @param string $action  Action.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function article_nonce_action( $action, $post_id ) {
		return 'newscms_article_' . $action . '_' . (int) $post_id;
	}

	/**
	 * URL that performs an article action (GET, nonce protected).
	 *
	 * @param string $action  Action.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function article_action_url( $action, $post_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'newscms_article_action',
					'do'     => $action,
					'post'   => (int) $post_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::article_nonce_action( $action, $post_id )
		);
	}

	/**
	 * Review screen URL.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function review_url( $post_id ) {
		return admin_url( 'admin.php?page=newscms&action=review&post=' . (int) $post_id );
	}

	/**
	 * ReporterDesk edit screen URL.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function edit_url( $post_id ) {
		return admin_url( 'admin.php?page=newscms&action=edit&post=' . (int) $post_id );
	}

	/**
	 * URL of the ReporterDesk "Add News" screen.
	 *
	 * @return string
	 */
	public static function add_news_url() {
		return admin_url( 'admin.php?page=newscms-add' );
	}

	/**
	 * Add News screen (editors and chief editors write news themselves).
	 */
	public static function page_add_news() {
		if ( ! current_user_can( NewsCMS_Roles::CAP_REVIEW ) || ! current_user_can( 'edit_posts' ) ) {
			self::deny();
		}
		$saved = get_transient( 'newscms_news_form_' . get_current_user_id() );
		delete_transient( 'newscms_news_form_' . get_current_user_id() );
		self::render( 'news-edit.php', array( 'post' => null, 'saved' => is_array( $saved ) ? $saved : array() ) );
	}

	/**
	 * Save the ReporterDesk edit / add form.
	 */
	public static function handle_save_news() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		check_admin_referer( 'newscms_save_news_' . $post_id );
		if ( ! current_user_can( NewsCMS_Roles::CAP_REVIEW ) || ! current_user_can( 'edit_posts' ) ) {
			self::deny();
		}
		$publish = isset( $_POST['intent'] ) && 'publish' === sanitize_key( wp_unslash( $_POST['intent'] ) );

		$data = array(
			'title'       => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
			'content'     => isset( $_POST['newscms_content'] ) ? wp_kses_post( wp_unslash( $_POST['newscms_content'] ) ) : '',
			'excerpt'     => isset( $_POST['excerpt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['excerpt'] ) ) : '',
			'category'    => isset( $_POST['category'] ) ? absint( $_POST['category'] ) : 0,
			'tags'        => isset( $_POST['tags'] ) ? sanitize_text_field( wp_unslash( $_POST['tags'] ) ) : '',
			'featured_id' => isset( $_POST['featured_id'] ) ? absint( $_POST['featured_id'] ) : 0,
		);

		if ( $post_id ) {
			$result = NewsCMS_Submissions::editor_update( $post_id, $data );
			if ( true === $result && $publish ) {
				$result = NewsCMS_Submissions::editor_publish( $post_id );
			}
		} else {
			$result = NewsCMS_Submissions::editor_create( $data, $publish );
		}

		if ( is_wp_error( $result ) ) {
			if ( in_array( $result->get_error_code(), array( 'not_found', 'forbidden' ), true ) ) {
				self::deny( $result->get_error_message() );
			}
			foreach ( $result->get_error_messages() as $message ) {
				self::flash( 'error', $message );
			}
			set_transient( 'newscms_news_form_' . get_current_user_id(), $data, 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( $post_id ? self::edit_url( $post_id ) : self::add_news_url() );
			exit;
		}

		if ( ! $post_id ) {
			$post_id = (int) $result;
			self::flash( 'success', $publish ? __( 'News published.', 'reporterdesk' ) : __( 'Draft saved.', 'reporterdesk' ) );
		} else {
			self::flash( 'success', $publish ? __( 'Changes saved and news published.', 'reporterdesk' ) : __( 'Changes saved.', 'reporterdesk' ) );
		}
		wp_safe_redirect( self::edit_url( $post_id ) );
		exit;
	}

	/**
	 * Success messages per action.
	 *
	 * @param string $action Action.
	 * @return string
	 */
	private static function action_message( $action ) {
		$messages = array(
			'reject'    => __( 'Article rejected and feedback sent to the reporter.', 'reporterdesk' ),
			'publish'   => __( 'Article published.', 'reporterdesk' ),
			'unpublish' => __( 'Article unpublished.', 'reporterdesk' ),
			'trash'     => __( 'Article moved to the trash.', 'reporterdesk' ),
		);
		return $messages[ $action ] ?? __( 'Done.', 'reporterdesk' );
	}

	/**
	 * Handle reject / publish / unpublish / trash.
	 */
	public static function handle_article_action() {
		$post_id = isset( $_REQUEST['post'] ) ? absint( $_REQUEST['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$action  = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! in_array( $action, array( 'reject', 'publish', 'unpublish', 'trash' ), true ) ) {
			self::deny( __( 'Unknown action.', 'reporterdesk' ) );
		}
		check_admin_referer( self::article_nonce_action( $action, $post_id ) );
		if ( ! current_user_can( NewsCMS_Roles::CAP_REVIEW ) ) {
			self::deny();
		}

		$note   = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$result = NewsCMS_Workflow::apply( $post_id, $action, array( 'note' => $note ) );

		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
			self::redirect_back( self::review_url( $post_id ) );
		}
		self::flash( 'success', self::action_message( $action ) );
		if ( 'trash' === $action ) {
			wp_safe_redirect( admin_url( 'admin.php?page=newscms' ) );
			exit;
		}
		self::redirect_back( self::review_url( $post_id ) );
	}

	/**
	 * Handle bulk actions on the submissions screen.
	 */
	public static function load_submissions() {
		$table  = self::submissions_table();
		$action = $table->current_action();
		if ( ! $action || ! in_array( $action, array( 'publish', 'unpublish', 'trash' ), true ) ) {
			return;
		}
		check_admin_referer( 'bulk-newscms_articles' );
		if ( ! current_user_can( NewsCMS_Roles::CAP_REVIEW ) ) {
			self::deny();
		}
		$ids = isset( $_REQUEST['post'] ) ? array_map( 'absint', (array) wp_unslash( $_REQUEST['post'] ) ) : array();
		$ok  = 0;
		$bad = 0;
		foreach ( array_filter( $ids ) as $id ) {
			$result = NewsCMS_Workflow::apply( $id, $action );
			is_wp_error( $result ) ? ++$bad : ++$ok;
		}
		if ( $ok ) {
			/* translators: %d: number of articles. */
			self::flash( 'success', sprintf( _n( '%d article updated.', '%d articles updated.', $ok, 'reporterdesk' ), $ok ) );
		}
		if ( $bad ) {
			/* translators: %d: number of articles. */
			self::flash( 'warning', sprintf( _n( '%d article was skipped because the action does not apply to its status or you lack permission.', '%d articles were skipped because the action does not apply to their status or you lack permission.', $bad, 'reporterdesk' ), $bad ) );
		}
		wp_safe_redirect( remove_query_arg( array( 'action', 'action2', 'post', '_wpnonce', '_wp_http_referer' ), wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=newscms' ) ) );
		exit;
	}

	/**
	 * Submissions list table instance.
	 *
	 * @return NewsCMS_Submissions_Table
	 */
	public static function submissions_table() {
		require_once NEWSCMS_PATH . 'admin/class-newscms-submissions-table.php';
		static $table = null;
		if ( null === $table ) {
			$table = new NewsCMS_Submissions_Table();
		}
		return $table;
	}

	/**
	 * Reporters list table instance.
	 *
	 * @return NewsCMS_Reporters_Table
	 */
	public static function reporters_table() {
		require_once NEWSCMS_PATH . 'admin/class-newscms-reporters-table.php';
		static $table = null;
		if ( null === $table ) {
			$table = new NewsCMS_Reporters_Table();
		}
		return $table;
	}

	/* ---------------------------------------------------------------------
	 * Reporter actions
	 * ------------------------------------------------------------------- */

	/**
	 * Reporter screen load hook (screen options etc.).
	 */
	public static function load_reporters() {
		add_screen_option( 'per_page', array( 'default' => 20, 'option' => 'newscms_reporters_per_page' ) );
	}

	/**
	 * Create or update a reporter.
	 */
	public static function handle_save_reporter() {
		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		check_admin_referer( 'newscms_save_reporter_' . $user_id );
		if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) ) {
			self::deny();
		}

		$data = array(
			'full_name'      => isset( $_POST['full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['full_name'] ) ) : '',
			'email'          => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
			'phone'          => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
			'label'          => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
			'status'         => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'active',
			'publish_mode'   => isset( $_POST['publish_mode'] ) ? sanitize_key( wp_unslash( $_POST['publish_mode'] ) ) : NewsCMS_Reporters::PUBLISH_REVIEW,
			'categories'     => isset( $_POST['categories'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['categories'] ) ) : array(),
			'all_categories' => ! empty( $_POST['all_categories'] ),
			'photo_id'       => isset( $_POST['photo_id'] ) ? absint( $_POST['photo_id'] ) : 0,
		);

		$result = $user_id ? NewsCMS_Reporters::update( $user_id, $data ) : NewsCMS_Reporters::create( $data );

		if ( is_wp_error( $result ) ) {
			foreach ( $result->get_error_messages() as $message ) {
				self::flash( 'error', $message );
			}
			set_transient( 'newscms_reporter_form_' . get_current_user_id(), $data, 5 * MINUTE_IN_SECONDS );
			$back = $user_id ? 'edit&user=' . $user_id : 'add';
			wp_safe_redirect( admin_url( 'admin.php?page=newscms-reporters&action=' . $back ) );
			exit;
		}

		$is_new = ! $user_id;
		if ( $user_id ) {
			self::flash( 'success', __( 'Reporter updated.', 'reporterdesk' ) );
		} else {
			$user_id = (int) $result;
			self::flash(
				'success',
				NewsCMS_Settings::get( 'notify_new_reporter' )
					? __( 'Reporter created. An email with a secure link to set a password was sent (if the site can send mail).', 'reporterdesk' )
					: __( 'Reporter created. Use "Send password link" so the reporter can set a password.', 'reporterdesk' )
			);
		}
		// After adding a reporter go back to the list; after editing show the profile.
		wp_safe_redirect( $is_new ? admin_url( 'admin.php?page=newscms-reporters' ) : admin_url( 'admin.php?page=newscms-reporters&action=view&user=' . $user_id ) );
		exit;
	}

	/**
	 * Activate / deactivate a reporter.
	 */
	public static function handle_reporter_status() {
		$user_id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
		check_admin_referer( 'newscms_reporter_status_' . $user_id );
		if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) ) {
			self::deny();
		}
		$status = ( isset( $_GET['status'] ) && 'inactive' === sanitize_key( wp_unslash( $_GET['status'] ) ) ) ? 'inactive' : 'active';

		$result = NewsCMS_Reporters::set_status( $user_id, $status );
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
		} else {
			self::flash( 'success', 'inactive' === $status ? __( 'Reporter deactivated and signed out of all sessions.', 'reporterdesk' ) : __( 'Reporter activated.', 'reporterdesk' ) );
		}
		self::redirect_back( admin_url( 'admin.php?page=newscms-reporters' ) );
	}

	/**
	 * Switch a reporter between direct publishing and editorial review.
	 */
	public static function handle_reporter_publish() {
		$user_id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
		check_admin_referer( 'newscms_reporter_publish_' . $user_id );
		if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) ) {
			self::deny();
		}
		$mode = ( isset( $_GET['mode'] ) && NewsCMS_Reporters::PUBLISH_DIRECT === sanitize_key( wp_unslash( $_GET['mode'] ) ) ) ? NewsCMS_Reporters::PUBLISH_DIRECT : NewsCMS_Reporters::PUBLISH_REVIEW;

		$result = NewsCMS_Reporters::set_publish_mode( $user_id, $mode );
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
		} else {
			self::flash( 'success', NewsCMS_Reporters::PUBLISH_DIRECT === $mode ? __( 'This reporter\'s news will now be published directly.', 'reporterdesk' ) : __( 'This reporter\'s news will now go to review first.', 'reporterdesk' ) );
		}
		self::redirect_back( admin_url( 'admin.php?page=newscms-reporters' ) );
	}

	/**
	 * Send a password reset link.
	 */
	public static function handle_reporter_reset() {
		$user_id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
		check_admin_referer( 'newscms_reporter_reset_' . $user_id );
		if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) || ! NewsCMS_Reporters::is_reporter_account( $user_id ) ) {
			self::deny();
		}
		$result = NewsCMS_Reporters::send_password_link( $user_id );
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
		} else {
			self::flash( 'success', __( 'A password reset link was emailed to the reporter.', 'reporterdesk' ) );
		}
		self::redirect_back( admin_url( 'admin.php?page=newscms-reporters' ) );
	}

	/**
	 * Delete a reporter.
	 */
	public static function handle_delete_reporter() {
		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		check_admin_referer( 'newscms_delete_reporter_' . $user_id );
		if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) ) {
			self::deny();
		}

		$mode     = isset( $_POST['content_mode'] ) ? sanitize_key( wp_unslash( $_POST['content_mode'] ) ) : '';
		$reassign = isset( $_POST['reassign_to'] ) ? absint( $_POST['reassign_to'] ) : 0;
		$confirm  = isset( $_POST['confirm_delete'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm_delete'] ) ) : '';

		if ( 'delete' === $mode && 'DELETE' !== $confirm ) {
			self::flash( 'error', __( 'Type DELETE to confirm that the reporter\'s articles should be permanently deleted.', 'reporterdesk' ) );
			wp_safe_redirect( admin_url( 'admin.php?page=newscms-reporters&action=delete&user=' . $user_id ) );
			exit;
		}

		$result = NewsCMS_Reporters::delete( $user_id, $mode, $reassign );
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
			wp_safe_redirect( admin_url( 'admin.php?page=newscms-reporters&action=delete&user=' . $user_id ) );
			exit;
		}
		self::flash( 'success', __( 'Reporter deleted.', 'reporterdesk' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=newscms-reporters' ) );
		exit;
	}

	/**
	 * Create the login / dashboard pages on demand.
	 */
	public static function handle_create_pages() {
		check_admin_referer( 'newscms_create_pages' );
		if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_SETTINGS ) || ! current_user_can( 'publish_pages' ) ) {
			self::deny();
		}
		NewsCMS_Installer::ensure_pages();
		self::flash( 'success', __( 'Reporter pages are configured.', 'reporterdesk' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=newscms-settings' ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------- */

	/**
	 * Register the settings option.
	 */
	public static function register_settings() {
		register_setting(
			'newscms_settings_group',
			NewsCMS_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'NewsCMS_Settings', 'sanitize' ),
				'default'           => NewsCMS_Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
		add_action( 'update_option_' . NewsCMS_Settings::OPTION, array( 'NewsCMS_Settings', 'flush' ) );
	}

	/* ---------------------------------------------------------------------
	 * Screens
	 * ------------------------------------------------------------------- */

	/**
	 * Include an admin view.
	 *
	 * @param string $file View file.
	 * @param array  $vars Variables.
	 */
	private static function render( $file, array $vars = array() ) {
		extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract
		echo '<div class="wrap newscms-wrap">';
		self::render_flash();
		include NEWSCMS_PATH . 'admin/views/' . $file;
		echo '</div>';
	}

	/**
	 * Send the old submissions address to the main ReporterDesk page, keeping its filters.
	 */
	public static function redirect_legacy_submissions() {
		$args = array();
		foreach ( array( 'state', 'reporter', 'cat', 'from', 'to', 's', 'orderby', 'order', 'paged' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect of list filters.
				$args[ $key ] = rawurlencode( sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
		}
		$args['page'] = 'newscms';
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Submissions screen (list or single review).
	 */
	public static function page_submissions() {
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $action, array( 'review', 'edit' ), true ) ) {
			$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$post    = get_post( $post_id );
			if ( ! $post || ! NewsCMS_Workflow::is_managed( $post ) || ! current_user_can( 'edit_post', $post_id ) ) {
				self::deny( __( 'Article not found or you are not allowed to review it.', 'reporterdesk' ) );
			}
			if ( 'edit' === $action ) {
				$saved = get_transient( 'newscms_news_form_' . get_current_user_id() );
				delete_transient( 'newscms_news_form_' . get_current_user_id() );
				self::render( 'news-edit.php', array( 'post' => $post, 'saved' => is_array( $saved ) ? $saved : array() ) );
				return;
			}
			self::render( 'review.php', array( 'post' => $post ) );
			return;
		}
		$table = self::submissions_table();
		$table->prepare_items();
		self::render( 'submissions.php', array( 'table' => $table ) );
	}

	/**
	 * Reporter screens.
	 */
	public static function page_reporters() {
		$action  = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user_id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( in_array( $action, array( 'edit', 'view', 'delete' ), true ) && ! NewsCMS_Reporters::is_reporter_account( $user_id ) ) {
			self::deny( __( 'Reporter not found.', 'reporterdesk' ) );
		}
		if ( in_array( $action, array( 'add', 'edit', 'delete' ), true ) && ! current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) ) {
			self::deny();
		}
		if ( ( 'add' === $action && ! NewsCMS_Reporters::can_create() ) || ( 'delete' === $action && ! NewsCMS_Reporters::can_delete( $user_id ) ) ) {
			self::deny();
		}

		switch ( $action ) {
			case 'add':
			case 'edit':
				$saved = get_transient( 'newscms_reporter_form_' . get_current_user_id() );
				delete_transient( 'newscms_reporter_form_' . get_current_user_id() );
				self::render( 'reporter-edit.php', array( 'user_id' => $user_id, 'saved' => is_array( $saved ) ? $saved : array() ) );
				return;
			case 'view':
				self::render( 'reporter-view.php', array( 'user_id' => $user_id ) );
				return;
			case 'delete':
				self::render( 'reporter-delete.php', array( 'user_id' => $user_id ) );
				return;
		}
		$table = self::reporters_table();
		$table->prepare_items();
		self::render( 'reporters.php', array( 'table' => $table ) );
	}

	/**
	 * Chief Editors screen (administrators only).
	 */
	public static function page_chief_editors() {
		if ( ! current_user_can( 'promote_users' ) ) {
			self::deny();
		}
		$action  = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user_id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'edit' === $action ) {
			if ( ! NewsCMS_Roles::is_chief_editor( $user_id ) ) {
				self::deny( __( 'Chief editor not found.', 'reporterdesk' ) );
			}
			$saved = get_transient( 'newscms_chief_form_' . get_current_user_id() );
			delete_transient( 'newscms_chief_form_' . get_current_user_id() );
			self::render( 'chief-editor-edit.php', array( 'user_id' => $user_id, 'saved' => is_array( $saved ) ? $saved : array() ) );
			return;
		}
		self::render( 'chief-editors.php' );
	}

	/**
	 * Edit screen URL for a chief editor.
	 *
	 * @param int $user_id User.
	 * @return string
	 */
	public static function chief_edit_url( $user_id ) {
		return admin_url( 'admin.php?page=newscms-chief-editors&action=edit&user=' . (int) $user_id );
	}

	/**
	 * Save a chief editor's name, label and photo (administrators only).
	 */
	public static function handle_save_chief() {
		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		check_admin_referer( 'newscms_save_chief_' . $user_id );
		if ( ! current_user_can( 'promote_users' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			self::deny();
		}
		$data = array(
			'full_name' => isset( $_POST['full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['full_name'] ) ) : '',
			'label'     => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
			'photo_id'  => isset( $_POST['photo_id'] ) ? absint( $_POST['photo_id'] ) : 0,
		);
		$result = NewsCMS_Reporters::update_chief_editor( $user_id, $data );
		if ( is_wp_error( $result ) ) {
			if ( in_array( $result->get_error_code(), array( 'forbidden', 'not_chief' ), true ) ) {
				self::deny( $result->get_error_message() );
			}
			foreach ( $result->get_error_messages() as $message ) {
				self::flash( 'error', $message );
			}
			set_transient( 'newscms_chief_form_' . get_current_user_id(), $data, 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( self::chief_edit_url( $user_id ) );
			exit;
		}
		self::flash( 'success', __( 'Chief editor updated.', 'reporterdesk' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=newscms-chief-editors' ) );
		exit;
	}

	/**
	 * Give or take away the Chief Editor role (administrators only).
	 */
	public static function handle_chief_editor() {
		check_admin_referer( 'newscms_chief_editor' );
		$user_id = isset( $_REQUEST['user'] ) ? absint( $_REQUEST['user'] ) : 0;
		$mode    = ( isset( $_REQUEST['mode'] ) && 'remove' === sanitize_key( wp_unslash( $_REQUEST['mode'] ) ) ) ? 'remove' : 'add';
		if ( ! current_user_can( 'promote_users' ) || ! current_user_can( 'promote_user', $user_id ) ) {
			self::deny();
		}
		$user = get_userdata( $user_id );
		$back = admin_url( 'admin.php?page=newscms-chief-editors' );
		if ( ! $user ) {
			self::flash( 'error', __( 'Choose a user.', 'reporterdesk' ) );
		} elseif ( in_array( 'administrator', (array) $user->roles, true ) || get_current_user_id() === $user_id ) {
			self::flash( 'error', __( 'Administrators already have full access and cannot be changed here.', 'reporterdesk' ) );
		} elseif ( 'add' === $mode ) {
			if ( NewsCMS_Reporters::is_reporter_account( $user_id ) ) {
				self::flash( 'error', __( 'This user is a reporter. Reporters cannot be chief editors.', 'reporterdesk' ) );
			} else {
				$user->set_role( NewsCMS_Roles::CHIEF );
				NewsCMS_Audit_Log::log( array( 'object_type' => 'user', 'object_id' => $user_id, 'owner_id' => $user_id, 'action' => 'user_updated', 'note' => __( 'Made chief editor', 'reporterdesk' ) ) );
				/* translators: %s: user name. */
				self::flash( 'success', sprintf( __( '%s is now a chief editor.', 'reporterdesk' ), $user->display_name ) );
			}
		} elseif ( NewsCMS_Roles::is_chief_editor( $user_id ) ) {
			$user->set_role( 'subscriber' );
			NewsCMS_Audit_Log::log( array( 'object_type' => 'user', 'object_id' => $user_id, 'owner_id' => $user_id, 'action' => 'user_updated', 'note' => __( 'Chief editor role removed', 'reporterdesk' ) ) );
			/* translators: %s: user name. */
			self::flash( 'success', sprintf( __( '%s is no longer a chief editor.', 'reporterdesk' ), $user->display_name ) );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Settings screen.
	 */
	public static function page_settings() {
		if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_SETTINGS ) ) {
			self::deny();
		}
		self::render( 'settings.php' );
	}

	/* ---------------------------------------------------------------------
	 * View helpers
	 * ------------------------------------------------------------------- */

	/**
	 * Status badge.
	 *
	 * @param string $state State.
	 * @return string
	 */
	public static function badge( $state ) {
		return sprintf( '<span class="newscms-status newscms-status--%1$s">%2$s</span>', esc_attr( $state ? $state : 'unknown' ), esc_html( NewsCMS_Workflow::label( $state ) ) );
	}

	/**
	 * URLs for reporter row actions.
	 *
	 * @param string $action  view|edit|delete|status|publish|reset.
	 * @param int    $user_id User.
	 * @param string $extra   Status for status action, mode for publish action.
	 * @return string
	 */
	public static function reporter_url( $action, $user_id, $extra = '' ) {
		switch ( $action ) {
			case 'status':
				return wp_nonce_url( admin_url( 'admin-post.php?action=newscms_reporter_status&user=' . (int) $user_id . '&status=' . rawurlencode( $extra ) ), 'newscms_reporter_status_' . (int) $user_id );
			case 'publish':
				return wp_nonce_url( admin_url( 'admin-post.php?action=newscms_reporter_publish&user=' . (int) $user_id . '&mode=' . rawurlencode( $extra ) ), 'newscms_reporter_publish_' . (int) $user_id );
			case 'reset':
				return wp_nonce_url( admin_url( 'admin-post.php?action=newscms_reporter_reset&user=' . (int) $user_id ), 'newscms_reporter_reset_' . (int) $user_id );
			default:
				return admin_url( 'admin.php?page=newscms-reporters&action=' . rawurlencode( $action ) . '&user=' . (int) $user_id );
		}
	}
}
