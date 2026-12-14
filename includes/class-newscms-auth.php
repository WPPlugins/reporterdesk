<?php
/**
 * Frontend authentication built on WordPress core authentication.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Login, logout, password reset requests and account status enforcement.
 */
class NewsCMS_Auth {

	const MAX_FAILURES = 5;
	const LOCK_WINDOW  = 15 * MINUTE_IN_SECONDS;

	/**
	 * Errors from the current request.
	 *
	 * @var WP_Error|null
	 */
	public static $errors = null;

	/**
	 * Success / info message for the current request.
	 *
	 * @var string
	 */
	public static $message = '';

	/**
	 * Form that was posted in this request ('login' or 'lost'), '' if none.
	 *
	 * @var string
	 */
	public static $mode = '';

	/**
	 * Sanitized username from a nonce-verified login attempt, to re-fill the form.
	 *
	 * @var string
	 */
	public static $login_value = '';

	/**
	 * Sanitized redirect target from a nonce-verified login attempt.
	 *
	 * @var string
	 */
	public static $redirect_to = '';

	/**
	 * Hook WordPress.
	 */
	public static function init() {
		add_filter( 'authenticate', array( __CLASS__, 'block_inactive' ), 100 );
		add_action( 'init', array( __CLASS__, 'end_inactive_session' ), 1 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_post' ), 5 );
	}

	/**
	 * Refuse authentication for deactivated reporters (runs after the password check).
	 *
	 * @param WP_User|WP_Error|null $user Result so far.
	 * @return WP_User|WP_Error|null
	 */
	public static function block_inactive( $user ) {
		if ( $user instanceof WP_User && NewsCMS_Reporters::is_reporter_account( $user->ID ) && ! NewsCMS_Reporters::is_active( $user->ID ) ) {
			return new WP_Error( 'newscms_inactive', __( 'Your reporter account has been deactivated. Please contact the editorial team.', 'reporterdesk' ) );
		}
		return $user;
	}

	/**
	 * If a deactivated reporter still has a valid cookie, end the session.
	 */
	public static function end_inactive_session() {
		$user_id = get_current_user_id();
		if ( $user_id && NewsCMS_Reporters::is_reporter_account( $user_id ) && ! NewsCMS_Reporters::is_active( $user_id ) ) {
			WP_Session_Tokens::get_instance( $user_id )->destroy_all();
			wp_clear_auth_cookie();
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Send reporters to their dashboard after logging in through wp-login.php.
	 *
	 * @param string           $redirect_to Target.
	 * @param string           $requested   Requested target.
	 * @param WP_User|WP_Error $user        User.
	 * @return string
	 */
	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof WP_User && NewsCMS_Roles::is_reporter( $user->ID ) ) {
			return self::safe_reporter_redirect( $requested );
		}
		return $redirect_to;
	}

	/**
	 * A safe post-login destination for a reporter: same-site only and never wp-admin.
	 *
	 * @param string $requested Requested URL.
	 * @return string
	 */
	public static function safe_reporter_redirect( $requested ) {
		$default = NewsCMS_Settings::dashboard_url();
		$target  = $requested ? wp_validate_redirect( wp_sanitize_redirect( $requested ), $default ) : $default;
		if ( 0 === strpos( $target, admin_url() ) || false !== strpos( $target, 'wp-login.php' ) ) {
			return $default;
		}
		return $target;
	}

	/**
	 * Client IP used for login throttling.
	 *
	 * @return string
	 */
	private static function client_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return 'newscms_lf_' . md5( $ip );
	}

	/**
	 * Whether this client is temporarily locked out.
	 *
	 * @return bool
	 */
	public static function is_locked() {
		return (int) get_transient( self::client_key() ) >= self::MAX_FAILURES;
	}

	/**
	 * Process login and lost-password form posts on the login page.
	 */
	public static function handle_post() {
		if ( ! NewsCMS_Frontend::is_login_page() || ! NewsCMS_Frontend::is_post_request() ) {
			return;
		}
		// Each handler verifies its own nonce before reading any other field.
		if ( isset( $_POST['newscms_login_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- presence check only; verified in the handler.
			self::process_login();
		} elseif ( isset( $_POST['newscms_lost_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- presence check only; verified in the handler.
			self::process_lost_password();
		}
	}

	/**
	 * Handle the login form.
	 */
	private static function process_login() {
		self::$errors = new WP_Error();
		self::$mode   = 'login';

		if ( ! isset( $_POST['newscms_login_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['newscms_login_nonce'] ) ), 'newscms_login' ) ) {
			self::$errors->add( 'nonce', __( 'Your session expired. Please try again.', 'reporterdesk' ) );
			return;
		}
		if ( self::is_locked() ) {
			self::$errors->add( 'locked', __( 'Too many failed attempts. Please wait 15 minutes and try again.', 'reporterdesk' ) );
			return;
		}

		$login    = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '';
		$password = isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- passwords must not be altered.
		$remember = ! empty( $_POST['rememberme'] );
		$requested = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : '';

		self::$login_value = $login;
		self::$redirect_to = $requested;

		if ( '' === $login || '' === $password ) {
			self::$errors->add( 'empty', __( 'Please enter your username or email and your password.', 'reporterdesk' ) );
			return;
		}

		$user = wp_signon(
			array(
				'user_login'    => $login,
				'user_password' => $password,
				'remember'      => $remember,
			),
			is_ssl()
		);

		if ( is_wp_error( $user ) ) {
			$key = self::client_key();
			set_transient( $key, (int) get_transient( $key ) + 1, self::LOCK_WINDOW );
			if ( 'newscms_inactive' === $user->get_error_code() ) {
				self::$errors->add( 'inactive', $user->get_error_message() );
			} else {
				// Never reveal whether the username or the password was wrong.
				self::$errors->add( 'invalid', __( 'The username/email or password you entered is incorrect.', 'reporterdesk' ) );
			}
			return;
		}

		delete_transient( self::client_key() );
		wp_set_current_user( $user->ID );

		if ( NewsCMS_Roles::is_reporter( $user->ID ) ) {
			$target = self::safe_reporter_redirect( $requested );
		} else {
			$default = user_can( $user, NewsCMS_Roles::CAP_REVIEW ) ? admin_url( 'admin.php?page=newscms' ) : home_url( '/' );
			// wp_validate_redirect() returns '' for an empty location, which would leave a blank page.
			$target = $requested ? wp_validate_redirect( $requested, $default ) : $default;
			if ( ! $target ) {
				$target = $default;
			}
		}
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * Handle the lost password form via core's secure reset flow.
	 */
	private static function process_lost_password() {
		self::$errors = new WP_Error();
		self::$mode   = 'lost';
		if ( ! isset( $_POST['newscms_lost_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['newscms_lost_nonce'] ) ), 'newscms_lostpassword' ) ) {
			self::$errors->add( 'nonce', __( 'Your session expired. Please try again.', 'reporterdesk' ) );
			return;
		}
		if ( self::is_locked() ) {
			self::$errors->add( 'locked', __( 'Too many attempts. Please wait 15 minutes and try again.', 'reporterdesk' ) );
			return;
		}
		$login = isset( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) : '';
		if ( '' === $login ) {
			self::$errors->add( 'empty', __( 'Please enter your username or email address.', 'reporterdesk' ) );
			return;
		}

		$key = self::client_key();
		set_transient( $key, (int) get_transient( $key ) + 1, self::LOCK_WINDOW );

		$user = is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );
		if ( $user && ( ! NewsCMS_Reporters::is_reporter_account( $user->ID ) || NewsCMS_Reporters::is_active( $user->ID ) ) ) {
			retrieve_password( $user->user_login );
		}
		// Same response whether or not the account exists (prevents user enumeration).
		self::$message = __( 'If an account matches the details you entered, a password reset link has been sent to its email address.', 'reporterdesk' );
	}

	/**
	 * Logout URL that returns to the reporter login page.
	 *
	 * @return string
	 */
	public static function logout_url() {
		return wp_logout_url( add_query_arg( 'nc_loggedout', '1', NewsCMS_Settings::login_url() ) );
	}
}
