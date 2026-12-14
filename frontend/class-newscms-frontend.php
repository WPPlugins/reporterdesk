<?php
/**
 * Reporter frontend: routing, request handling, assets and rendering.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Frontend controller.
 */
class NewsCMS_Frontend {

	/**
	 * Dashboard views.
	 *
	 * @var string[]
	 */
	const VIEWS = array( 'home', 'news', 'add', 'edit', 'article', 'profile' );

	/**
	 * Article form errors from the current request.
	 *
	 * @var WP_Error|null
	 */
	public static $form_errors = null;

	/**
	 * Submitted article data to re-populate the form after a validation error.
	 *
	 * @var array
	 */
	public static $form_data = array();

	/**
	 * Profile form errors.
	 *
	 * @var WP_Error|null
	 */
	public static $profile_errors = null;

	/**
	 * Sanitized profile fields from a failed submission, to re-populate the form.
	 *
	 * @var array
	 */
	public static $profile_data = array();

	/**
	 * Read-only navigation parameters of the plugin pages (which view, which
	 * item, list filters, notice codes). They are registered as public query
	 * vars and read with get_query_var(); none of them changes any data.
	 *
	 * @var string[]
	 */
	const QUERY_VARS = array( 'nc_view', 'nc_id', 'nc_state', 'nc_q', 'nc_pg', 'nc_msg', 'nc_lost', 'nc_loggedout', 'nc_redirect' );

	/**
	 * Hook WordPress.
	 */
	public static function init() {
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'request', array( __CLASS__, 'keep_front_page' ) );
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 10 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'isolate_app_styles' ), 999 );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ), 99 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_filter( 'get_the_author_display_name', array( __CLASS__, 'author_name' ), 10, 2 );
		add_filter( 'the_author', array( __CLASS__, 'the_author' ) );
	}

	/* ---------------------------------------------------------------------
	 * Query vars
	 * ------------------------------------------------------------------- */

	/**
	 * Register the plugin's navigation query vars.
	 *
	 * @param string[] $vars Public query vars.
	 * @return string[]
	 */
	public static function query_vars( $vars ) {
		return array_merge( $vars, self::QUERY_VARS );
	}

	/**
	 * When a plugin page is the static front page, a request that carries only
	 * plugin query vars (e.g. /?nc_view=news) must still load that page.
	 *
	 * @param array $vars Parsed query vars.
	 * @return array
	 */
	public static function keep_front_page( $vars ) {
		$front = (int) get_option( 'page_on_front' );
		if ( ! $front || 'page' !== get_option( 'show_on_front' ) ) {
			return $vars;
		}
		$ours = array_intersect_key( $vars, array_flip( self::QUERY_VARS ) );
		if ( $ours && ! array_diff_key( $vars, $ours ) ) {
			$vars['page_id'] = $front;
		}
		return $vars;
	}

	/**
	 * A navigation query var, unslashed and as a string.
	 *
	 * @param string $key One of self::QUERY_VARS.
	 * @return string
	 */
	public static function query_arg( $key ) {
		$value = get_query_var( $key, '' );
		return is_scalar( $value ) ? (string) wp_unslash( $value ) : '';
	}

	/* ---------------------------------------------------------------------
	 * Page detection
	 * ------------------------------------------------------------------- */

	/**
	 * Whether the current request is for a page containing a given shortcode / configured page.
	 *
	 * @param string $setting   Settings key for the page ID.
	 * @param string $shortcode Shortcode tag.
	 * @return bool
	 */
	private static function is_plugin_page( $setting, $shortcode ) {
		if ( is_admin() || ! is_singular() ) {
			return false;
		}
		$id = (int) NewsCMS_Settings::get( $setting );
		if ( $id && is_page( $id ) ) {
			return true;
		}
		$post = get_queried_object();
		return $post instanceof WP_Post && has_shortcode( $post->post_content, $shortcode );
	}

	/**
	 * Is this the dashboard page?
	 *
	 * @return bool
	 */
	public static function is_dashboard_page() {
		return self::is_plugin_page( 'dashboard_page_id', 'newscms_dashboard' );
	}

	/**
	 * Is this the login page?
	 *
	 * @return bool
	 */
	public static function is_login_page() {
		return self::is_plugin_page( 'login_page_id', 'newscms_login' );
	}

	/**
	 * Requested dashboard view.
	 *
	 * @return string
	 */
	public static function current_view() {
		$view = sanitize_key( self::query_arg( 'nc_view' ) );
		return in_array( $view, self::VIEWS, true ) ? $view : 'home';
	}

	/**
	 * Dashboard URL for a view.
	 *
	 * @param string $view View.
	 * @param array  $args Extra args.
	 * @return string
	 */
	public static function url( $view = 'home', array $args = array() ) {
		if ( 'home' !== $view ) {
			$args = array_merge( array( 'nc_view' => $view ), $args );
		}
		return NewsCMS_Settings::dashboard_url( $args );
	}

	/* ---------------------------------------------------------------------
	 * Routing and request handling
	 * ------------------------------------------------------------------- */

	/**
	 * Access control and POST handling for plugin pages (runs before output).
	 */
	public static function route() {
		// The login page used to live at /reporter-login/: keep old links and bookmarks working.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( is_404() && 'reporter-login' === trim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' ) && NewsCMS_Settings::get( 'login_page_id' ) ) {
			wp_safe_redirect( NewsCMS_Settings::login_url(), 301 );
			exit;
		}
		if ( self::is_login_page() ) {
			nocache_headers();
			if ( is_user_logged_in() && NewsCMS_Roles::is_reporter() && ! self::is_post_request() ) {
				wp_safe_redirect( NewsCMS_Settings::dashboard_url() );
				exit;
			}
			return;
		}

		if ( ! self::is_dashboard_page() ) {
			return;
		}
		nocache_headers();

		if ( ! is_user_logged_in() ) {
			$current = get_permalink( get_queried_object_id() );
			$keep    = array();
			foreach ( array( 'nc_view', 'nc_id', 'nc_state' ) as $arg ) {
				$value = sanitize_key( self::query_arg( $arg ) );
				if ( '' !== $value ) {
					$keep[ $arg ] = $value;
				}
			}
			$login = add_query_arg( 'nc_redirect', rawurlencode( add_query_arg( $keep, $current ) ), NewsCMS_Settings::login_url() );
			wp_safe_redirect( $login );
			exit;
		}

		if ( ! self::is_post_request() ) {
			return;
		}
		// Each handler verifies its own nonce (and the user's permissions) before reading any other field.
		if ( isset( $_POST['newscms_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- presence check only; verified in the handler.
			self::handle_save_article();
		} elseif ( isset( $_POST['newscms_profile_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- presence check only; verified in the handler.
			self::handle_save_profile();
		}
	}

	/**
	 * Whether the current request is a form POST.
	 *
	 * @return bool
	 */
	public static function is_post_request() {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
	}

	/**
	 * Verify a nonce from the current POST request.
	 *
	 * @param string $field  Field name.
	 * @param string $action Nonce action.
	 * @return bool
	 */
	public static function verify_nonce( $field, $action ) {
		return isset( $_POST[ $field ] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $field ] ) ), $action );
	}

	/**
	 * Save / submit an article posted from the frontend form.
	 */
	private static function handle_save_article() {
		$user_id           = get_current_user_id();
		self::$form_errors = new WP_Error();

		if ( ! isset( $_POST['newscms_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['newscms_nonce'] ) ), 'newscms_save_article' ) ) {
			// Nothing from an unverified request is read back into the form.
			self::$form_errors->add( 'general', __( 'Your session expired. Please submit the form again.', 'reporterdesk' ) );
			return;
		}
		if ( ! NewsCMS_Reporters::can_work( $user_id ) ) {
			self::$form_errors->add( 'general', __( 'Your account is not allowed to submit news.', 'reporterdesk' ) );
			return;
		}

		$token = isset( $_POST['newscms_form_token'] ) ? sanitize_text_field( wp_unslash( $_POST['newscms_form_token'] ) ) : '';
		if ( ! NewsCMS_Submissions::consume_form_token( $user_id, $token ) ) {
			// The same form was submitted twice (double click / refresh): do not save again.
			wp_safe_redirect( self::url( 'news', array( 'nc_msg' => 'duplicate' ) ) );
			exit;
		}

		$data    = self::collect_form_data();
		$post_id = absint( $_POST['post_id'] ?? 0 );
		$intent  = ( isset( $_POST['intent'] ) && 'submit' === sanitize_key( wp_unslash( $_POST['intent'] ) ) ) ? 'submit' : 'draft';

		$upload_error = null;
		if ( ! empty( $_FILES['newscms_featured_file']['name'] ) ) {
			$attachment = NewsCMS_Submissions::handle_upload( 'newscms_featured_file' );
			if ( is_wp_error( $attachment ) ) {
				$upload_error = $attachment;
			} else {
				$data['featured_id']                  = $attachment;
				self::$form_data['featured_id']       = $attachment;
			}
		}

		if ( $upload_error ) {
			$validation = NewsCMS_Submissions::validate( $user_id, $data, $post_id, 'draft' );
			if ( is_wp_error( $validation ) ) {
				self::$form_errors = $validation;
			}
			self::$form_errors->add( 'featured_image', $upload_error->get_error_message() );
			return;
		}

		$result = NewsCMS_Submissions::save( $user_id, $data, $post_id, $intent );
		if ( is_wp_error( $result ) ) {
			self::$form_errors = $result;
			return;
		}

		if ( 'submit' !== $intent ) {
			$msg = 'saved';
		} else {
			$msg = 'published' === NewsCMS_Workflow::get_state( $result ) ? 'published' : 'submitted';
		}
		wp_safe_redirect( self::url( 'article', array( 'nc_id' => $result, 'nc_msg' => $msg ) ) );
		exit;
	}

	/**
	 * Read and sanitize the article fields from the request.
	 *
	 * @return array
	 */
	private static function collect_form_data() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified by the caller.
		self::$form_data = array(
			'title'       => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
			'content'     => isset( $_POST['newscms_content'] ) ? NewsCMS_Submissions::sanitize_content( wp_unslash( $_POST['newscms_content'] ) ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized with wp_kses() in sanitize_content().
			'excerpt'     => isset( $_POST['excerpt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['excerpt'] ) ) : '',
			'category'    => isset( $_POST['category'] ) ? absint( $_POST['category'] ) : 0,
			'tags'        => isset( $_POST['tags'] ) ? sanitize_text_field( wp_unslash( $_POST['tags'] ) ) : '',
			'featured_id' => isset( $_POST['featured_id'] ) ? absint( $_POST['featured_id'] ) : 0,
		);
		// phpcs:enable
		return self::$form_data;
	}

	/**
	 * Save the reporter's own profile.
	 */
	private static function handle_save_profile() {
		$user_id              = get_current_user_id();
		self::$profile_errors = new WP_Error();

		if ( ! isset( $_POST['newscms_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['newscms_profile_nonce'] ) ), 'newscms_profile' ) ) {
			self::$profile_errors->add( 'general', __( 'Your session expired. Please try again.', 'reporterdesk' ) );
			return;
		}
		if ( ! NewsCMS_Reporters::can_work( $user_id ) ) {
			self::$profile_errors->add( 'general', __( 'Your account is not allowed to make changes.', 'reporterdesk' ) );
			return;
		}

		$name  = isset( $_POST['display_name'] ) ? sanitize_text_field( wp_unslash( $_POST['display_name'] ) ) : '';
		$phone = isset( $_POST['phone'] ) ? NewsCMS_Reporters::sanitize_phone( sanitize_text_field( wp_unslash( $_POST['phone'] ) ) ) : '';
		// Shown again in the form if this verified submission fails validation.
		self::$profile_data = array(
			'display_name' => $name,
			'phone'        => $phone,
		);
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- passwords are never altered.
		$current = isset( $_POST['current_password'] ) ? (string) wp_unslash( $_POST['current_password'] ) : '';
		$new     = isset( $_POST['new_password'] ) ? (string) wp_unslash( $_POST['new_password'] ) : '';
		$confirm = isset( $_POST['confirm_password'] ) ? (string) wp_unslash( $_POST['confirm_password'] ) : '';
		// phpcs:enable

		if ( '' === $name || mb_strlen( $name ) > 100 ) {
			self::$profile_errors->add( 'display_name', __( 'Please enter your full name (up to 100 characters).', 'reporterdesk' ) );
		}

		$user = get_userdata( $user_id );
		if ( '' !== $new || '' !== $current ) {
			if ( ! wp_check_password( $current, $user->user_pass, $user_id ) ) {
				self::$profile_errors->add( 'current_password', __( 'Your current password is incorrect.', 'reporterdesk' ) );
			} elseif ( strlen( $new ) < 8 ) {
				self::$profile_errors->add( 'new_password', __( 'The new password must be at least 8 characters long.', 'reporterdesk' ) );
			} elseif ( $new !== $confirm ) {
				self::$profile_errors->add( 'confirm_password', __( 'The new passwords do not match.', 'reporterdesk' ) );
			}
		}

		$photo_id = 0;
		if ( ! self::$profile_errors->has_errors() && ! empty( $_FILES['newscms_photo_file']['name'] ) ) {
			$photo_id = NewsCMS_Submissions::handle_upload( 'newscms_photo_file' );
			if ( is_wp_error( $photo_id ) ) {
				self::$profile_errors->add( 'photo', $photo_id->get_error_message() );
			}
		}

		if ( self::$profile_errors->has_errors() ) {
			return;
		}

		$parts  = preg_split( '/\s+/', $name, 2 );
		$update = array(
			'ID'           => $user_id,
			'display_name' => $name,
			'nickname'     => $name,
			'first_name'   => $parts[0] ?? '',
			'last_name'    => $parts[1] ?? '',
		);
		if ( '' !== $new ) {
			$update['user_pass'] = $new;
		}
		$result = wp_update_user( $update );
		if ( is_wp_error( $result ) ) {
			self::$profile_errors->add( 'general', $result->get_error_message() );
			return;
		}
		if ( '' !== $new ) {
			// Keep this session, end every other one.
			WP_Session_Tokens::get_instance( $user_id )->destroy_others( wp_get_session_token() );
		}

		update_user_meta( $user_id, NewsCMS_Reporters::META_PHONE, $phone );
		if ( $photo_id ) {
			update_user_meta( $user_id, NewsCMS_Reporters::META_PHOTO, $photo_id );
		} elseif ( ! empty( $_POST['remove_photo'] ) ) {
			delete_user_meta( $user_id, NewsCMS_Reporters::META_PHOTO );
		}

		wp_safe_redirect( self::url( 'profile', array( 'nc_msg' => 'profile' ) ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Assets and templates
	 * ------------------------------------------------------------------- */

	/**
	 * Enqueue assets only on plugin pages.
	 */
	public static function enqueue() {
		$is_dash  = self::is_dashboard_page();
		$is_login = self::is_login_page();
		if ( ! $is_dash && ! $is_login ) {
			return;
		}

		wp_enqueue_style( 'newscms-frontend', NEWSCMS_URL . 'frontend/assets/css/frontend.css', array(), newscms_asset_version( 'frontend/assets/css/frontend.css' ) );
		wp_enqueue_script( 'newscms-frontend', NEWSCMS_URL . 'frontend/assets/js/frontend.js', array(), newscms_asset_version( 'frontend/assets/js/frontend.js' ), true );

		$view = self::current_view();
		if ( $is_dash && in_array( $view, array( 'add', 'edit', 'profile' ), true ) && NewsCMS_Reporters::can_work() ) {
			if ( NewsCMS_Settings::get( 'allow_media_library' ) && current_user_can( 'upload_files' ) ) {
				wp_enqueue_media();
			}
		}

		wp_localize_script(
			'newscms-frontend',
			'newscmsData',
			array(
				'maxUpload'    => NewsCMS_Settings::max_upload_bytes(),
				'allowedTypes' => array_values( NewsCMS_Submissions::IMAGE_MIMES ),
				'i18n'         => array(
					'tooLarge'     => sprintf(
						/* translators: %s: max size. */
						__( 'The image is too large. Maximum size is %s.', 'reporterdesk' ),
						size_format( NewsCMS_Settings::max_upload_bytes() )
					),
					'badType'      => __( 'Only JPG, PNG, GIF and WebP images are allowed.', 'reporterdesk' ),
					'unsaved'      => __( 'You have unsaved changes. Leave without saving?', 'reporterdesk' ),
					'chooseImage'  => __( 'Choose featured image', 'reporterdesk' ),
					'useImage'     => __( 'Use this image', 'reporterdesk' ),
					'saving'       => __( 'Saving…', 'reporterdesk' ),
					'show'         => __( 'Show password', 'reporterdesk' ),
					'hide'         => __( 'Hide password', 'reporterdesk' ),
					'confirm'      => __( 'Are you sure?', 'reporterdesk' ),
				),
			)
		);
	}

	/**
	 * In the standalone app layout, drop theme stylesheets so the dashboard
	 * renders consistently regardless of the active theme.
	 */
	public static function isolate_app_styles() {
		if ( 'app' !== NewsCMS_Settings::get( 'page_layout' ) || ( ! self::is_dashboard_page() && ! self::is_login_page() ) ) {
			return;
		}
		$styles     = wp_styles();
		$theme_root = get_theme_root_uri();
		foreach ( (array) $styles->queue as $handle ) {
			$src = isset( $styles->registered[ $handle ] ) ? (string) $styles->registered[ $handle ]->src : '';
			if ( $src && 0 === strpos( $src, $theme_root ) ) {
				wp_dequeue_style( $handle );
			}
		}
	}

	/**
	 * Use the standalone app template for plugin pages when configured.
	 *
	 * @param string $template Template path.
	 * @return string
	 */
	public static function template_include( $template ) {
		if ( 'app' === NewsCMS_Settings::get( 'page_layout' ) && ( self::is_dashboard_page() || self::is_login_page() ) ) {
			return NEWSCMS_PATH . 'frontend/templates/app.php';
		}
		return $template;
	}

	/**
	 * Body classes.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		if ( self::is_dashboard_page() || self::is_login_page() ) {
			$classes[] = 'newscms-page';
			if ( 'app' === NewsCMS_Settings::get( 'page_layout' ) ) {
				$classes[] = 'newscms-standalone';
			}
		}
		return $classes;
	}

	/**
	 * Theme bylines on the website show reporters' and chief editors' names in title case.
	 *
	 * @param string $name    Display name.
	 * @param int    $user_id Author.
	 * @return string
	 */
	public static function author_name( $name, $user_id = 0 ) {
		if ( is_admin() || ! $user_id || ! ( NewsCMS_Reporters::is_reporter_account( $user_id ) || NewsCMS_Roles::is_chief_editor( $user_id ) ) ) {
			return $name;
		}
		return NewsCMS_Reporters::title_case( $name );
	}

	/**
	 * Same for the_author(), which does not pass the user ID.
	 *
	 * @param string $name Display name.
	 * @return string
	 */
	public static function the_author( $name ) {
		global $authordata;
		return $authordata instanceof WP_User ? self::author_name( $name, $authordata->ID ) : $name;
	}

	/**
	 * Keep private workspace pages out of search engines.
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		if ( self::is_dashboard_page() || self::is_login_page() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/* ---------------------------------------------------------------------
	 * Rendering
	 * ------------------------------------------------------------------- */

	/**
	 * Render a view file with variables.
	 *
	 * @param string $file View file (relative to frontend/views).
	 * @param array  $vars Variables.
	 * @return string
	 */
	public static function view( $file, array $vars = array() ) {
		ob_start();
		self::print_view( $file, $vars );
		return (string) ob_get_clean();
	}

	/**
	 * Print a view file with variables. Every value is escaped inside the view.
	 *
	 * @param string $file View file (relative to frontend/views).
	 * @param array  $vars Variables.
	 */
	public static function print_view( $file, array $vars = array() ) {
		$path = NEWSCMS_PATH . 'frontend/views/' . $file;
		if ( ! is_readable( $path ) ) {
			return;
		}
		extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract
		include $path;
	}

	/**
	 * Login screen.
	 *
	 * @return string
	 */
	public static function render_login() {
		return self::view( ...self::login_view() );
	}

	/**
	 * Print the login screen (standalone app template).
	 */
	public static function print_login() {
		self::print_view( ...self::login_view() );
	}

	/**
	 * View file and variables for the login screen.
	 *
	 * @return array{0: string, 1: array}
	 */
	private static function login_view() {
		if ( is_user_logged_in() && ! ( NewsCMS_Auth::$errors && NewsCMS_Auth::$errors->has_errors() ) ) {
			return array( 'logged-in.php', array() );
		}
		// After a (nonce-verified) form post, NewsCMS_Auth holds the values; otherwise use the navigation query vars.
		$redirect = '' !== NewsCMS_Auth::$redirect_to ? NewsCMS_Auth::$redirect_to : esc_url_raw( self::query_arg( 'nc_redirect' ) );
		$lost     = 'lost' === NewsCMS_Auth::$mode || ( '' === NewsCMS_Auth::$mode && '' !== self::query_arg( 'nc_lost' ) );
		return array(
			'login.php',
			array(
				'redirect_to' => $redirect ? wp_validate_redirect( $redirect, '' ) : '',
				'errors'      => NewsCMS_Auth::$errors,
				'message'     => NewsCMS_Auth::$message,
				'mode'        => $lost ? 'lost' : 'login',
			),
		);
	}

	/**
	 * Reporter dashboard.
	 *
	 * @return string
	 */
	public static function render_dashboard() {
		return self::view( ...self::dashboard_view() );
	}

	/**
	 * Print the reporter dashboard (standalone app template).
	 */
	public static function print_dashboard() {
		self::print_view( ...self::dashboard_view() );
	}

	/**
	 * View file and variables for the reporter dashboard.
	 *
	 * @return array{0: string, 1: array}
	 */
	private static function dashboard_view() {
		if ( ! is_user_logged_in() ) {
			return array( 'notice.php', array( 'title' => __( 'Please sign in', 'reporterdesk' ), 'text' => __( 'You need to sign in to access the reporter dashboard.', 'reporterdesk' ), 'link' => NewsCMS_Settings::login_url(), 'link_text' => __( 'Sign in', 'reporterdesk' ) ) );
		}
		if ( ! current_user_can( NewsCMS_Roles::CAP_SUBMIT ) ) {
			if ( current_user_can( NewsCMS_Roles::CAP_REVIEW ) ) {
				return array( 'notice.php', array( 'title' => __( 'Reporter workspace', 'reporterdesk' ), 'text' => __( 'This dashboard is for reporters. Editors and administrators review submissions in the ReporterDesk admin area.', 'reporterdesk' ), 'link' => admin_url( 'admin.php?page=newscms' ), 'link_text' => __( 'Open ReporterDesk admin', 'reporterdesk' ) ) );
			}
			return array( 'notice.php', array( 'title' => __( 'Access denied', 'reporterdesk' ), 'text' => __( 'Your account does not have access to the reporter dashboard.', 'reporterdesk' ), 'link' => home_url( '/' ), 'link_text' => __( 'Back to the website', 'reporterdesk' ) ) );
		}

		$user_id = get_current_user_id();

		return array(
			'layout.php',
			array(
				'user'   => wp_get_current_user(),
				'view'   => self::current_view(),
				'counts' => NewsCMS_Reporters::article_counts( $user_id ),
				'active' => NewsCMS_Reporters::is_active( $user_id ),
			),
		);
	}

	/**
	 * Notice message for a redirect code.
	 *
	 * @return string
	 */
	public static function flash_message() {
		$code     = sanitize_key( self::query_arg( 'nc_msg' ) );
		$messages = array(
			'saved'     => __( 'Draft saved.', 'reporterdesk' ),
			'submitted' => __( 'Sent for review. You will see the result here.', 'reporterdesk' ),
			'published' => __( 'Published! Your news is live.', 'reporterdesk' ),
			'profile'   => __( 'Profile updated.', 'reporterdesk' ),
			'duplicate' => __( 'That form was already submitted, so it was not saved twice.', 'reporterdesk' ),
		);
		return $messages[ $code ] ?? '';
	}

	/**
	 * Status badge HTML.
	 *
	 * @param string $state State key.
	 * @return string
	 */
	public static function badge( $state ) {
		return sprintf( '<span class="newscms-badge newscms-badge--%1$s">%2$s</span>', esc_attr( $state ? $state : 'unknown' ), esc_html( NewsCMS_Workflow::label( $state ) ) );
	}

	/**
	 * Format a GMT MySQL datetime for display in the site timezone.
	 *
	 * @param string $gmt   GMT datetime.
	 * @param bool   $short Compact form for lists: "2 hours ago" for the last day, otherwise the date only.
	 * @return string
	 */
	public static function date( $gmt, $short = false ) {
		if ( ! $gmt || '0000-00-00 00:00:00' === $gmt ) {
			return '—';
		}
		$ts = strtotime( $gmt . ' UTC' );
		if ( ! $ts ) {
			return '—';
		}
		if ( $short ) {
			/* translators: %s: human time difference. */
			return time() - $ts < DAY_IN_SECONDS ? sprintf( __( '%s ago', 'reporterdesk' ), human_time_diff( $ts ) ) : wp_date( get_option( 'date_format' ), $ts );
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts );
	}

	/**
	 * Inline SVG icon (no external icon library required).
	 *
	 * @param string $name Icon.
	 * @return string
	 */
	public static function icon( $name ) {
		$paths = array(
			'home'     => '<path d="M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
			'news'     => '<path d="M4 4h13v16H6a2 2 0 0 1-2-2zM17 8h3v10a2 2 0 0 1-2 2"/><path d="M8 8h5M8 12h5M8 16h5"/>',
			'add'      => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
			'draft'    => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>',
			'pending'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'approved' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
			'published' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
			'rejected' => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
			'profile'  => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
			'logout'   => '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 17l5-5-5-5M15 12H3"/>',
			'bell'     => '<path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21a2 2 0 0 0 4 0"/>',
			'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
			'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
			'image'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
			'eye'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12"/><circle cx="12" cy="12" r="3"/>',
			'edit'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
			'external' => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
			'close'    => '<path d="m6 6 12 12M18 6 6 18"/>',
			'all'      => '<path d="M4 6h16M4 12h16M4 18h10"/>',
			'unpublished' => '<circle cx="12" cy="12" r="9"/><path d="M8 12h8"/>',
			'back'     => '<path d="M15 5l-7 7 7 7"/>',
			'plus'     => '<path d="M12 5v14M5 12h14"/>',
			'chevron'  => '<path d="m9 6 6 6-6 6"/>',
			'camera'   => '<path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1"/><circle cx="12" cy="13.5" r="3.5"/>',
		);
		$path = $paths[ $name ] ?? $paths['news'];
		return '<svg class="newscms-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
	}

	/**
	 * Allowed HTML for the inline SVG icons, for wp_kses() when printing them.
	 *
	 * @return array
	 */
	public static function icon_allowed_html() {
		$shape = array(
			'd'  => true,
			'cx' => true,
			'cy' => true,
			'r'  => true,
			'x'  => true,
			'y'  => true,
			'rx' => true,
		);
		return array(
			'svg'    => array(
				'class'           => true,
				'viewbox'         => true,
				'width'           => true,
				'height'          => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'focusable'       => true,
			),
			'path'   => $shape,
			'circle' => $shape,
			'rect'   => array_merge( $shape, array( 'width' => true, 'height' => true ) ),
		);
	}

	/**
	 * The site's own branding for the login screen: the custom logo, else the
	 * site icon with the site name, else a letter badge with the site name.
	 *
	 * @return string
	 */
	public static function brand_html() {
		$name = get_bloginfo( 'name' );
		$logo = (int) get_theme_mod( 'custom_logo' );
		$src  = $logo ? wp_get_attachment_image_url( $logo, 'medium' ) : '';
		if ( $src ) {
			return sprintf( '<img class="newscms-brand-logo" src="%1$s" alt="%2$s">', esc_url( $src ), esc_attr( $name ) );
		}
		$icon = get_site_icon_url( 96 );
		if ( $icon ) {
			return sprintf( '<img class="newscms-brand-icon" src="%1$s" alt="" width="40" height="40"><span>%2$s</span>', esc_url( $icon ), esc_html( $name ) );
		}
		$letter = $name ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : 'N';
		return sprintf( '<span class="newscms-logo" aria-hidden="true">%1$s</span><span>%2$s</span>', esc_html( $letter ), esc_html( $name ) );
	}

	/**
	 * Primary category name of an article.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function category_name( $post_id ) {
		$cats = get_the_category( $post_id );
		return $cats ? $cats[0]->name : '—';
	}
}
