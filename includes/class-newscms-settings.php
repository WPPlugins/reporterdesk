<?php
/**
 * Plugin settings: defaults, retrieval and sanitization.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Central access to ReporterDesk settings stored in a single option.
 */
class NewsCMS_Settings {

	const OPTION = 'newscms_settings';

	/**
	 * Per-request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default values for every setting.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'dashboard_page_id'          => 0,
			'login_page_id'              => 0,
			'page_layout'                => 'app',
			'default_category_access'    => 'all',
			'require_featured_image'     => 1,
			'enable_tags'                => 1,
			'allow_media_library'        => 1,
			'allow_content_images'       => 0,
			'reporter_edit_pending'      => 1,
			'reporter_edit_published'    => 0,
			'max_upload_mb'              => 2,
			'headline_max_length'        => 200,
			'notify_editors_on_submit'   => 1,
			'notify_editors_on_direct'   => 0,
			'notify_reporter_on_reject'  => 1,
			'notify_reporter_on_publish' => 1,
			'notify_new_reporter'        => 1,
			'editorial_emails'           => '',
			'rbox_enabled'               => 1,
			'rbox_heading'               => 'Reported by',
			'rbox_layout'                => 'left',
			'rbox_photo_shape'           => 'circle',
			'rbox_photo_size'            => 'medium',
			'rbox_border'                => 1,
			'rbox_background'            => 0,
			'rbox_show_label'            => 1,
			'rbox_link_name'             => 0,
			'delete_data_on_uninstall'   => 0,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Update one or more settings (values are sanitized).
	 *
	 * @param array $values Key/value pairs.
	 */
	public static function update( array $values ) {
		$merged = array_merge( self::all(), $values );
		update_option( self::OPTION, self::sanitize( $merged ) );
		self::flush();
	}

	/**
	 * Reset the per-request cache.
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Largest upload size (bytes) the server allows.
	 *
	 * @return int
	 */
	public static function server_max_upload_bytes() {
		return (int) wp_max_upload_size();
	}

	/**
	 * Effective maximum image upload size in bytes (setting clamped to server limits).
	 *
	 * @return int
	 */
	public static function max_upload_bytes() {
		$configured = (float) self::get( 'max_upload_mb' ) * MB_IN_BYTES;
		$server     = self::server_max_upload_bytes();
		if ( $server > 0 ) {
			return (int) min( $configured, $server );
		}
		return (int) $configured;
	}

	/**
	 * Sanitize a full settings array.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : array();
		$out      = array();

		foreach ( array( 'dashboard_page_id', 'login_page_id' ) as $key ) {
			$id          = absint( $input[ $key ] ?? 0 );
			$out[ $key ] = ( $id && 'page' === get_post_type( $id ) ) ? $id : 0;
		}

		$out['page_layout']             = in_array( $input['page_layout'] ?? '', array( 'app', 'theme' ), true ) ? $input['page_layout'] : $defaults['page_layout'];
		$enums = array(
			'rbox_layout'      => array( 'left', 'top' ),
			'rbox_photo_shape' => array( 'circle', 'rounded', 'square' ),
			'rbox_photo_size'  => array( 'small', 'medium', 'large' ),
		);
		foreach ( $enums as $key => $allowed ) {
			$out[ $key ] = in_array( $input[ $key ] ?? '', $allowed, true ) ? $input[ $key ] : $defaults[ $key ];
		}
		$out['rbox_heading'] = isset( $input['rbox_heading'] ) ? mb_substr( sanitize_text_field( $input['rbox_heading'] ), 0, 60 ) : $defaults['rbox_heading'];

		$out['default_category_access'] = in_array( $input['default_category_access'] ?? '', array( 'all', 'assigned' ), true ) ? $input['default_category_access'] : $defaults['default_category_access'];

		$booleans = array(
			'require_featured_image',
			'enable_tags',
			'allow_media_library',
			'allow_content_images',
			'reporter_edit_pending',
			'reporter_edit_published',
			'notify_editors_on_submit',
			'notify_editors_on_direct',
			'notify_reporter_on_reject',
			'notify_reporter_on_publish',
			'notify_new_reporter',
			'delete_data_on_uninstall',
			'rbox_enabled',
			'rbox_border',
			'rbox_background',
			'rbox_show_label',
			'rbox_link_name',
		);
		foreach ( $booleans as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		$mb = isset( $input['max_upload_mb'] ) ? (float) $input['max_upload_mb'] : $defaults['max_upload_mb'];
		if ( $mb <= 0 ) {
			$mb = $defaults['max_upload_mb'];
		}
		$server_mb = self::server_max_upload_bytes() / MB_IN_BYTES;
		if ( $server_mb > 0 ) {
			$mb = min( $mb, $server_mb );
		}
		$out['max_upload_mb'] = round( max( 0.1, $mb ), 1 );

		$len                        = absint( $input['headline_max_length'] ?? $defaults['headline_max_length'] );
		$out['headline_max_length'] = max( 20, min( 500, $len ? $len : $defaults['headline_max_length'] ) );

		$emails = array();
		foreach ( preg_split( '/[\s,;]+/', (string) ( $input['editorial_emails'] ?? '' ) ) as $email ) {
			$email = sanitize_email( $email );
			if ( $email && is_email( $email ) ) {
				$emails[] = $email;
			}
		}
		$out['editorial_emails'] = implode( ', ', array_unique( $emails ) );

		return $out;
	}

	/**
	 * URL of the reporter dashboard page.
	 *
	 * @param array $args Optional query args.
	 * @return string
	 */
	public static function dashboard_url( array $args = array() ) {
		$id  = (int) self::get( 'dashboard_page_id' );
		$url = $id ? get_permalink( $id ) : '';
		if ( ! $url ) {
			$url = home_url( '/' );
		}
		return $args ? add_query_arg( array_map( 'rawurlencode', $args ), $url ) : $url;
	}

	/**
	 * URL of the reporter login page (falls back to wp-login.php).
	 *
	 * @return string
	 */
	public static function login_url() {
		$id  = (int) self::get( 'login_page_id' );
		$url = $id ? get_permalink( $id ) : '';
		return $url ? $url : wp_login_url();
	}
}
