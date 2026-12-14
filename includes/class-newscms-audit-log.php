<?php
/**
 * Editorial audit log stored in a dedicated, indexed table.
 *
 * A table is used instead of post meta so the history stays queryable
 * (per news item and per user) and does not grow the postmeta table
 * without bounds.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Audit log storage and queries.
 */
class NewsCMS_Audit_Log {

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'newscms_audit_log';
	}

	/**
	 * Create or update the table schema.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			object_type varchar(20) NOT NULL DEFAULT 'post',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
			actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(40) NOT NULL DEFAULT '',
			from_state varchar(20) NOT NULL DEFAULT '',
			to_state varchar(20) NOT NULL DEFAULT '',
			note text NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY object_lookup (object_type,object_id),
			KEY owner_id (owner_id,created_at),
			KEY created_at (created_at)
		) {$charset};";

		dbDelta( $sql );
	}

	/**
	 * Record an entry.
	 *
	 * @param array $entry {object_type, object_id, owner_id, actor_id, action, from_state, to_state, note}.
	 * @return int Inserted ID or 0.
	 */
	public static function log( array $entry ) {
		global $wpdb;

		$data = array(
			'object_type' => sanitize_key( $entry['object_type'] ?? 'post' ),
			'object_id'   => absint( $entry['object_id'] ?? 0 ),
			'owner_id'    => absint( $entry['owner_id'] ?? 0 ),
			'actor_id'    => absint( $entry['actor_id'] ?? get_current_user_id() ),
			'action'      => sanitize_key( $entry['action'] ?? '' ),
			'from_state'  => sanitize_key( $entry['from_state'] ?? '' ),
			'to_state'    => sanitize_key( $entry['to_state'] ?? '' ),
			'note'        => isset( $entry['note'] ) ? sanitize_textarea_field( $entry['note'] ) : null,
			'created_at'  => current_time( 'mysql', true ),
		);

		// The audit log is ReporterDesk's own table; there is no WordPress API for it.
		$ok = $wpdb->insert( self::table(), $data, array( '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * History for one object, newest first.
	 *
	 * @param int    $object_id   Object ID.
	 * @param string $object_type Object type.
	 * @param int    $limit       Max rows.
	 * @return array
	 */
	public static function for_object( $object_id, $object_type = 'post', $limit = 50 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- ReporterDesk's own table; history changes on every action, so it is not cached.
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE object_type = %s AND object_id = %d ORDER BY created_at DESC, id DESC LIMIT %d',
				self::table(),
				$object_type,
				$object_id,
				$limit
			)
		);
	}

	/**
	 * How many times each user performed an action on news (one query).
	 *
	 * @param int[]  $actor_ids   Users.
	 * @param string $action      Audit action, e.g. 'published'.
	 * @param bool   $others_only Count only actions on news written by someone else.
	 * @return array user ID => count (0 for users with none).
	 */
	public static function count_by_actor( array $actor_ids, $action, $others_only = false ) {
		global $wpdb;
		$actor_ids = array_values( array_filter( array_map( 'absint', $actor_ids ) ) );
		$counts    = array_fill_keys( $actor_ids, 0 );
		if ( ! $actor_ids ) {
			return $counts;
		}
		// The IDs are absint()ed above, so they are safe to list inline.
		$ids = implode( ',', $actor_ids );
		if ( $others_only ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ReporterDesk's own table; $ids holds integers only.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT actor_id, COUNT(*) AS total FROM %i WHERE object_type = 'post' AND action = %s AND actor_id IN ({$ids}) AND owner_id <> actor_id GROUP BY actor_id", self::table(), $action ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ReporterDesk's own table; $ids holds integers only.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT actor_id, COUNT(*) AS total FROM %i WHERE object_type = 'post' AND action = %s AND actor_id IN ({$ids}) GROUP BY actor_id", self::table(), $action ) );
		}
		foreach ( $rows as $row ) {
			$counts[ (int) $row->actor_id ] = (int) $row->total;
		}
		return $counts;
	}

	/**
	 * Remove entries for an object (used when an article is permanently deleted).
	 *
	 * @param int    $object_id   Object ID.
	 * @param string $object_type Object type.
	 */
	public static function delete_for_object( $object_id, $object_type = 'post' ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'object_type' => $object_type, 'object_id' => $object_id ), array( '%s', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- ReporterDesk's own table.
	}

	/**
	 * Human readable label for a logged action.
	 *
	 * @param string $action Action key.
	 * @return string
	 */
	public static function action_label( $action ) {
		$labels = array(
			'created'      => __( 'Created article', 'reporterdesk' ),
			'saved'        => __( 'Saved draft', 'reporterdesk' ),
			'submitted'    => __( 'Submitted for review', 'reporterdesk' ),
			'resubmitted'  => __( 'Resubmitted for review', 'reporterdesk' ),
			'withdrawn'    => __( 'Withdrawn to draft', 'reporterdesk' ),
			'approved'     => __( 'Approved', 'reporterdesk' ),
			'rejected'     => __( 'Rejected', 'reporterdesk' ),
			'published'    => __( 'Published', 'reporterdesk' ),
			'unpublished'  => __( 'Unpublished', 'reporterdesk' ),
			'trashed'      => __( 'Moved to trash', 'reporterdesk' ),
			'restored'     => __( 'Restored from trash', 'reporterdesk' ),
			'edited'       => __( 'Edited by editor', 'reporterdesk' ),
			'reassigned'   => __( 'Author reassigned', 'reporterdesk' ),
			'adopted'      => __( 'Added to ReporterDesk', 'reporterdesk' ),
			'user_created' => __( 'Reporter account created', 'reporterdesk' ),
			'user_updated' => __( 'Reporter account updated', 'reporterdesk' ),
			'activated'    => __( 'Reporter activated', 'reporterdesk' ),
			'deactivated'  => __( 'Reporter deactivated', 'reporterdesk' ),
			'user_deleted' => __( 'Reporter deleted', 'reporterdesk' ),
			'reset_sent'   => __( 'Password reset link sent', 'reporterdesk' ),
		);
		return $labels[ $action ] ?? ucfirst( str_replace( '_', ' ', $action ) );
	}
}
