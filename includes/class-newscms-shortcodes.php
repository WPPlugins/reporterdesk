<?php
/**
 * Shortcodes.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * [newscms_login] and [newscms_dashboard].
 */
class NewsCMS_Shortcodes {

	/**
	 * Register shortcodes.
	 */
	public static function init() {
		add_shortcode( 'newscms_login', array( __CLASS__, 'login' ) );
		add_shortcode( 'newscms_dashboard', array( __CLASS__, 'dashboard' ) );
	}

	/**
	 * Login shortcode.
	 *
	 * @return string
	 */
	public static function login() {
		if ( is_admin() || wp_is_json_request() ) {
			return '';
		}
		return NewsCMS_Frontend::render_login();
	}

	/**
	 * Dashboard shortcode.
	 *
	 * @return string
	 */
	public static function dashboard() {
		if ( is_admin() || wp_is_json_request() ) {
			return '';
		}
		return NewsCMS_Frontend::render_dashboard();
	}
}
