<?php
/**
 * Plugin Name:       ReporterDesk – News Management
 * Plugin URI:        https://wordpress.org/plugins/reporterdesk/
 * Description:       Run a newsroom on WordPress: reporters write news from a mobile-friendly dashboard, editors review and publish, and each news ends with the reporter's name, photo and label.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            Lalit Rastogi
 * Author URI:        https://profiles.wordpress.org/lalitr/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       reporterdesk
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

// Another copy of ReporterDesk is already loaded (e.g. two plugin folders): do nothing.
if ( defined( 'NEWSCMS_VERSION' ) ) {
	return;
}

define( 'NEWSCMS_VERSION', '1.0.0' );
define( 'NEWSCMS_DB_VERSION', '3' );
define( 'NEWSCMS_MIN_PHP', '8.0' );
define( 'NEWSCMS_MIN_WP', '6.5' );
define( 'NEWSCMS_FILE', __FILE__ );
define( 'NEWSCMS_PATH', plugin_dir_path( __FILE__ ) );
define( 'NEWSCMS_URL', plugin_dir_url( __FILE__ ) );
define( 'NEWSCMS_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Version string for a plugin CSS/JS file: the plugin version plus the file's
 * last-modified time, so browsers and caches fetch the new file after every
 * update (e.g. admin.css?ver=1.0.0.1760863245).
 *
 * @param string $relative_path Path inside the plugin folder.
 * @return string
 */
function newscms_asset_version( $relative_path ) {
	$mtime = @filemtime( NEWSCMS_PATH . $relative_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a missing file just falls back to the plugin version.
	return $mtime ? NEWSCMS_VERSION . '.' . $mtime : NEWSCMS_VERSION;
}

/**
 * Whether the running environment satisfies the plugin requirements.
 *
 * @return bool
 */
function newscms_requirements_met() {
	global $wp_version;
	return version_compare( PHP_VERSION, NEWSCMS_MIN_PHP, '>=' ) && version_compare( $wp_version, NEWSCMS_MIN_WP, '>=' );
}

if ( ! newscms_requirements_met() ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html(
				sprintf(
					/* translators: 1: PHP version, 2: WordPress version. */
					__( 'ReporterDesk requires PHP %1$s and WordPress %2$s or newer. The plugin is inactive.', 'reporterdesk' ),
					NEWSCMS_MIN_PHP,
					NEWSCMS_MIN_WP
				)
			);
			echo '</p></div>';
		}
	);
	return;
}

require_once NEWSCMS_PATH . 'includes/class-newscms-settings.php';
require_once NEWSCMS_PATH . 'includes/class-newscms-audit-log.php';
require_once NEWSCMS_PATH . 'includes/class-newscms-roles.php';
require_once NEWSCMS_PATH . 'includes/class-newscms-installer.php';
require_once NEWSCMS_PATH . 'includes/class-newscms-reporters.php';
require_once NEWSCMS_PATH . 'includes/class-newscms-workflow.php';
require_once NEWSCMS_PATH . 'includes/class-newscms-submissions.php';
require_once NEWSCMS_PATH . 'includes/class-newscms-notifications.php';
require_once NEWSCMS_PATH . 'includes/class-newscms-auth.php';
require_once NEWSCMS_PATH . 'includes/class-newscms-shortcodes.php';
require_once NEWSCMS_PATH . 'includes/class-newscms-reporter-box.php';
require_once NEWSCMS_PATH . 'frontend/class-newscms-frontend.php';

if ( is_admin() ) {
	require_once NEWSCMS_PATH . 'admin/class-newscms-admin.php';
}

register_activation_hook( __FILE__, array( 'NewsCMS_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'NewsCMS_Installer', 'deactivate' ) );

/**
 * Boot the plugin components.
 */
function newscms_boot() {
	// Translations are loaded by WordPress from translate.wordpress.org (no load_plugin_textdomain needed).
	NewsCMS_Installer::maybe_upgrade();
	NewsCMS_Roles::init();
	NewsCMS_Workflow::init();
	NewsCMS_Submissions::init();
	NewsCMS_Notifications::init();
	NewsCMS_Auth::init();
	NewsCMS_Shortcodes::init();
	NewsCMS_Reporter_Box::init();
	NewsCMS_Frontend::init();

	if ( is_admin() ) {
		NewsCMS_Admin::init();
	}
}
add_action( 'plugins_loaded', 'newscms_boot' );
