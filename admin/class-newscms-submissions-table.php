<?php
/**
 * Editorial queue list table.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists ReporterDesk-managed articles with workflow filters.
 */
class NewsCMS_Submissions_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'newscms_article',
				'plural'   => 'newscms_articles',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Read a sanitized filter value.
	 *
	 * @param string $key Query key.
	 * @return string
	 */
	public static function filter( $key ) {
		return isset( $_REQUEST[ $key ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Validate a Y-m-d date string.
	 *
	 * @param string $date Date.
	 * @return string
	 */
	public static function valid_date( $date ) {
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && strtotime( $date ) ? $date : '';
	}

	/**
	 * Status filters shown as cards above the table.
	 *
	 * @return array state => [label, count, dashicon]
	 */
	public static function state_filters() {
		$counts  = NewsCMS_Workflow::global_counts();
		$filters = array(
			''          => array( __( 'All news', 'reporterdesk' ), $counts['total'], 'media-document' ),
			'pending'   => array( __( 'Pending review', 'reporterdesk' ), $counts['pending'], 'clock' ),
			'published' => array( __( 'Published', 'reporterdesk' ), $counts['published'], 'admin-site-alt3' ),
			'rejected'  => array( __( 'Needs changes', 'reporterdesk' ), $counts['rejected'], 'undo' ),
			'draft'     => array( __( 'Drafts', 'reporterdesk' ), $counts['draft'], 'edit-page' ),
		);
		// Older news may still be "Approved" (from before publishing became one step).
		if ( $counts['approved'] || 'approved' === self::filter( 'state' ) ) {
			$filters['approved'] = array( __( 'Approved', 'reporterdesk' ), $counts['approved'], 'yes-alt' );
		}
		if ( $counts['unpublished'] || 'unpublished' === self::filter( 'state' ) ) {
			$filters['unpublished'] = array( __( 'Unpublished', 'reporterdesk' ), $counts['unpublished'], 'hidden' );
		}
		return $filters;
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'       => '<input type="checkbox" />',
			'title'    => __( 'News', 'reporterdesk' ),
			'reporter' => __( 'Reporter', 'reporterdesk' ),
			'status'   => __( 'Status', 'reporterdesk' ),
			'modified' => __( 'Updated', 'reporterdesk' ),
			'actions'  => '<span class="screen-reader-text">' . __( 'Actions', 'reporterdesk' ) . '</span>',
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'title'    => array( 'title', false ),
			'modified' => array( 'modified', true ),
		);
	}

	/**
	 * Table classes: no fixed layout or striping, the stylesheet handles rows.
	 *
	 * @return string[]
	 */
	protected function get_table_classes() {
		return array( 'widefat', 'newscms-table', $this->_args['plural'] );
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'publish'   => __( 'Publish', 'reporterdesk' ),
			'unpublish' => __( 'Unpublish', 'reporterdesk' ),
			'trash'     => __( 'Move to trash', 'reporterdesk' ),
		);
	}

	/**
	 * Load items.
	 */
	public function prepare_items() {
		$per_page = 20;
		$state    = self::filter( 'state' );
		$orderby  = self::filter( 'orderby' );
		$order    = 'asc' === strtolower( self::filter( 'order' ) ) ? 'ASC' : 'DESC';

		$args = array(
			'post_type'           => 'post',
			'post_status'         => array( 'draft', 'pending', 'publish', 'future', 'private' ),
			'posts_per_page'      => $per_page,
			'paged'               => $this->get_pagenum(),
			'orderby'             => in_array( $orderby, array( 'title', 'modified' ), true ) ? $orderby : 'modified',
			'order'               => $order,
			'ignore_sticky_posts' => true,
			'meta_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => NewsCMS_Workflow::META_STATE,
					'compare' => 'EXISTS',
				),
			),
		);
		if ( $state && isset( NewsCMS_Workflow::states()[ $state ] ) ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'   => NewsCMS_Workflow::META_STATE,
					'value' => $state,
				),
			);
		}
		$reporter = absint( self::filter( 'reporter' ) );
		$authors  = NewsCMS_Roles::visible_authors();
		if ( $reporter ) {
			$authors = null === $authors || in_array( $reporter, $authors, true ) ? array( $reporter ) : array( 0 );
		}
		if ( null !== $authors ) {
			$args['author__in'] = $authors;
		}
		$cat = absint( self::filter( 'cat' ) );
		if ( $cat ) {
			$args['cat'] = $cat;
		}
		$search = self::filter( 's' );
		if ( '' !== $search ) {
			$args['s']              = $search;
			$args['search_columns'] = array( 'post_title' );
		}
		$from = self::valid_date( self::filter( 'from' ) );
		$to   = self::valid_date( self::filter( 'to' ) );
		if ( $from || $to ) {
			$range = array(
				'column'    => 'post_modified',
				'inclusive' => true,
			);
			if ( $from ) {
				$range['after'] = $from;
			}
			if ( $to ) {
				$range['before'] = $to . ' 23:59:59';
			}
			$args['date_query'] = array( $range );
		}

		$query       = new WP_Query( $args );
		$this->items = $query->posts;

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );
		$this->set_pagination_args(
			array(
				'total_items' => (int) $query->found_posts,
				'per_page'    => $per_page,
				'total_pages' => (int) $query->max_num_pages,
			)
		);
	}

	/**
	 * Empty state.
	 */
	public function no_items() {
		$filtered = self::filter( 'state' ) || self::filter( 's' ) || self::filter( 'reporter' ) || self::filter( 'cat' ) || self::filter( 'from' ) || self::filter( 'to' );
		printf(
			'<div class="newscms-empty-state"><span class="dashicons dashicons-%1$s" aria-hidden="true"></span><p>%2$s</p></div>',
			'pending' === self::filter( 'state' ) ? 'yes-alt' : 'media-document',
			'pending' === self::filter( 'state' ) ? esc_html__( 'Nothing is waiting for review.', 'reporterdesk' ) : ( $filtered ? esc_html__( 'No news matches these filters.', 'reporterdesk' ) : esc_html__( 'No news yet. News your reporters write will appear here.', 'reporterdesk' ) )
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param WP_Post $item Post.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<label class="screen-reader-text" for="newscms-cb-%1$d">%2$s</label><input type="checkbox" id="newscms-cb-%1$d" name="post[]" value="%1$d" />', (int) $item->ID, esc_html__( 'Select', 'reporterdesk' ) );
	}

	/**
	 * News column: thumbnail, headline, category and submission time.
	 *
	 * @param WP_Post $item Post.
	 * @return string
	 */
	protected function column_title( $item ) {
		$thumb     = get_the_post_thumbnail_url( $item, 'thumbnail' );
		$title     = get_the_title( $item ) ? get_the_title( $item ) : __( '(no headline)', 'reporterdesk' );
		$submitted = (string) get_post_meta( $item->ID, '_newscms_last_submitted_at', true );
		$meta      = array( NewsCMS_Frontend::category_name( $item->ID ) );
		if ( $submitted ) {
			/* translators: %s: date or time ago. */
			$meta[] = sprintf( __( 'sent %s', 'reporterdesk' ), NewsCMS_Frontend::date( $submitted, true ) );
		}
		if ( 'future' === $item->post_status ) {
			$meta[] = __( 'Scheduled', 'reporterdesk' );
		}
		return sprintf(
			'<div class="newscms-news"><a class="newscms-news__thumb" href="%1$s" tabindex="-1" aria-hidden="true">%2$s</a><div class="newscms-news__text"><a class="newscms-news__title" href="%1$s">%3$s</a><span class="newscms-news__meta">%4$s</span></div></div>',
			esc_url( NewsCMS_Admin::review_url( $item->ID ) ),
			$thumb ? '<img src="' . esc_url( $thumb ) . '" alt="" width="56" height="56" loading="lazy">' : '<span class="dashicons dashicons-format-image"></span>',
			esc_html( $title ),
			esc_html( implode( ' · ', array_filter( $meta ) ) )
		);
	}

	/**
	 * Reporter column: photo, name (filters by reporter) and label.
	 *
	 * @param WP_Post $item Post.
	 * @return string
	 */
	protected function column_reporter( $item ) {
		$author = (int) $item->post_author;
		$label  = NewsCMS_Reporters::label( $author );
		return sprintf(
			'<div class="newscms-person newscms-person--sm"><img class="newscms-avatar" src="%1$s" alt="" width="32" height="32"><div class="newscms-person__text"><a class="newscms-person__name" href="%2$s" title="%3$s">%4$s</a>%5$s</div></div>',
			esc_url( NewsCMS_Reporters::photo_url( $author, 64 ) ),
			esc_url( add_query_arg( 'reporter', $author, admin_url( 'admin.php?page=newscms' ) ) ),
			esc_attr__( 'Show only this reporter\'s news', 'reporterdesk' ),
			esc_html( NewsCMS_Reporters::name( $author ) ),
			$label ? '<span class="newscms-person__meta">' . esc_html( $label ) . '</span>' : ''
		);
	}

	/**
	 * Status column.
	 *
	 * @param WP_Post $item Post.
	 * @return string
	 */
	protected function column_status( $item ) {
		return NewsCMS_Admin::badge( NewsCMS_Workflow::get_state( $item->ID ) );
	}

	/**
	 * Updated column.
	 *
	 * @param WP_Post $item Post.
	 * @return string
	 */
	protected function column_modified( $item ) {
		return sprintf(
			'<span title="%1$s">%2$s</span>',
			esc_attr( NewsCMS_Frontend::date( $item->post_modified_gmt ) ),
			esc_html( NewsCMS_Frontend::date( $item->post_modified_gmt, true ) )
		);
	}

	/**
	 * Actions in plain words: "Publish" as a blue button, "Edit" for the
	 * ReporterDesk edit screen, and everything else in a labelled "More" menu.
	 *
	 * @param WP_Post $item Post.
	 * @return string
	 */
	protected function column_actions( $item ) {
		$review    = NewsCMS_Admin::review_url( $item->ID );
		$available = NewsCMS_Workflow::available_actions( $item->ID );
		$out       = '';

		if ( in_array( 'publish', $available, true ) ) {
			$out .= sprintf( '<a class="button button-primary" href="%1$s">%2$s</a>', esc_url( NewsCMS_Admin::article_action_url( 'publish', $item->ID ) ), esc_html__( 'Publish', 'reporterdesk' ) );
		}
		// label, url, confirmation, extra attributes, danger.
		$more = array();
		$out .= sprintf( '<a class="button" href="%1$s">%2$s</a>', esc_url( NewsCMS_Admin::edit_url( $item->ID ) ), esc_html__( 'Edit', 'reporterdesk' ) );
		if ( 'publish' === $item->post_status ) {
			$more[] = array( __( 'View', 'reporterdesk' ), get_permalink( $item ), '', ' target="_blank" rel="noopener"', false );
		} else {
			$more[] = array( __( 'Preview', 'reporterdesk' ), get_preview_post_link( $item ), '', ' target="_blank" rel="noopener"', false );
		}
		if ( in_array( 'reject', $available, true ) ) {
			$more[] = array( __( 'Ask for changes', 'reporterdesk' ), $review . '#newscms-reject', '', '', false );
		}
		if ( in_array( 'unpublish', $available, true ) ) {
			$more[] = array( __( 'Unpublish', 'reporterdesk' ), NewsCMS_Admin::article_action_url( 'unpublish', $item->ID ), __( 'Take this news off the website?', 'reporterdesk' ), '', false );
		}
		if ( current_user_can( 'delete_post', $item->ID ) ) {
			$more[] = array( __( 'Delete', 'reporterdesk' ), NewsCMS_Admin::article_action_url( 'trash', $item->ID ), __( 'Delete this news? It is moved to the trash.', 'reporterdesk' ), '', true );
		}
		$links = '';
		foreach ( $more as $link ) {
			$links .= sprintf(
				'<a href="%1$s"%2$s%3$s%4$s>%5$s</a>',
				esc_url( $link[1] ),
				$link[4] ? ' class="is-danger"' : '',
				$link[2] ? ' data-newscms-confirm="' . esc_attr( $link[2] ) . '"' : '',
				$link[3],
				esc_html( $link[0] )
			);
		}
		$out .= sprintf(
			'<details class="newscms-menu"><summary class="button">%1$s <span aria-hidden="true">▾</span></summary><div class="newscms-menu__panel">%2$s</div></details>',
			esc_html__( 'More', 'reporterdesk' ),
			$links
		);
		return '<div class="newscms-row-buttons">' . $out . '</div>';
	}
}
