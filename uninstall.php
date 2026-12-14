<?php
/**
 * Uninstall routine.
 *
 * By default nothing is removed: articles, reporter accounts, settings and
 * history are preserved. Data is removed only when the administrator enabled
 * Settings → Uninstall → "Remove ReporterDesk settings…". Even then, posts and
 * user accounts are never deleted.
 *
 * @package NewsCMS
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$newscms_settings = get_option( 'newscms_settings', array() );
if ( empty( $newscms_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

// Move reporters to Subscriber, then remove the role and custom capabilities.
$newscms_reporters = get_users( array( 'role' => 'newscms_reporter', 'fields' => 'ID' ) );
foreach ( $newscms_reporters as $newscms_user_id ) {
	$newscms_user = new WP_User( $newscms_user_id );
	$newscms_user->set_role( 'subscriber' );
}
remove_role( 'newscms_reporter' );
// Chief Editors keep reviewing access as WordPress Editors.
foreach ( get_users( array( 'role' => 'newscms_chief_editor', 'fields' => 'ID' ) ) as $newscms_chief_id ) {
	$newscms_chief = new WP_User( (int) $newscms_chief_id );
	$newscms_chief->set_role( 'editor' );
}
remove_role( 'newscms_chief_editor' );
foreach ( array( 'administrator', 'editor' ) as $newscms_role_name ) {
	$newscms_role = get_role( $newscms_role_name );
	if ( $newscms_role ) {
		foreach ( array( 'newscms_review_news', 'newscms_manage_reporters', 'newscms_manage_settings' ) as $newscms_cap ) {
			$newscms_role->remove_cap( $newscms_cap );
		}
	}
}

// Plugin metadata (posts themselves are kept).
foreach ( array( '_newscms_state', '_newscms_feedback', '_newscms_submitted_at', '_newscms_last_submitted_at', '_newscms_reviewed_by', '_newscms_reviewed_at', '_newscms_original_reporter' ) as $newscms_key ) {
	delete_metadata( 'post', 0, $newscms_key, '', true );
}
foreach ( array( 'newscms_status', 'newscms_categories', 'newscms_all_categories', 'newscms_phone', 'newscms_photo_id', 'newscms_notifications_seen', 'newscms_publish_mode', 'newscms_label' ) as $newscms_key ) {
	delete_metadata( 'user', 0, $newscms_key, '', true );
}

// Pages created by the plugin (only if still unchanged shortcode pages).
foreach ( (array) get_option( 'newscms_created_pages', array() ) as $newscms_page_id ) {
	$newscms_page = get_post( (int) $newscms_page_id );
	if ( $newscms_page && 'page' === $newscms_page->post_type && preg_match( '/^(<!-- wp:shortcode -->)?\[newscms_(login|dashboard)\](<!-- \/wp:shortcode -->)?$/', trim( $newscms_page->post_content ) ) ) {
		wp_delete_post( $newscms_page->ID, true );
	}
}

// Audit table and options.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}newscms_audit_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
delete_option( 'newscms_settings' );
delete_option( 'newscms_version' );
delete_option( 'newscms_created_pages' );
delete_option( 'newscms_mail_failure' );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_newscms\\_%' OR option_name LIKE '\\_transient\\_timeout\\_newscms\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
