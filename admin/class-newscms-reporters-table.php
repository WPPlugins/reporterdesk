<?php
/**
 * Reporter list table.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists users with the Reporter role.
 */
class NewsCMS_Reporters_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'newscms_reporter',
				'plural'   => 'newscms_reporters',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'name'       => __( 'Reporter', 'reporterdesk' ),
			'articles'   => __( 'Articles', 'reporterdesk' ),
			'categories' => __( 'Categories', 'reporterdesk' ),
			'publishing' => __( 'Submitted news', 'reporterdesk' ),
			'registered' => __( 'Joined', 'reporterdesk' ),
			'actions'    => '<span class="screen-reader-text">' . __( 'Actions', 'reporterdesk' ) . '</span>',
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'name'       => array( 'display_name', false ),
			'registered' => array( 'registered', true ),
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
	 * Filters shown as cards above the table.
	 *
	 * @return array key => [label, count, dashicon]
	 */
	public static function filters() {
		$totals = NewsCMS_Reporters::totals();
		return array(
			''         => array( __( 'All reporters', 'reporterdesk' ), $totals['total'], 'groups' ),
			'active'   => array( __( 'Active', 'reporterdesk' ), $totals['active'], 'yes-alt' ),
			'inactive' => array( __( 'Inactive', 'reporterdesk' ), $totals['inactive'], 'dismiss' ),
			'direct'   => array( __( 'Publish directly', 'reporterdesk' ), $totals['direct'], 'megaphone' ),
		);
	}

	/**
	 * Current filter.
	 *
	 * @return string
	 */
	public static function status_filter() {
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $status, array( 'active', 'inactive', 'direct' ), true ) ? $status : '';
	}

	/**
	 * Load items.
	 */
	public function prepare_items() {
		$per_page = $this->get_items_per_page( 'newscms_reporters_per_page', 20 );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$search  = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$orderby = isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : 'registered';
		$order   = ( isset( $_REQUEST['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_REQUEST['order'] ) ) ) ) ? 'ASC' : 'DESC';
		// phpcs:enable

		$args = array(
			'role'        => NewsCMS_Roles::ROLE,
			'number'      => $per_page,
			'offset'      => ( $this->get_pagenum() - 1 ) * $per_page,
			'orderby'     => in_array( $orderby, array( 'display_name', 'login', 'registered' ), true ) ? $orderby : 'registered',
			'order'       => $order,
			'count_total' => true,
		);
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}
		$status = self::status_filter();
		if ( 'inactive' === $status ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'   => NewsCMS_Reporters::META_STATUS,
					'value' => NewsCMS_Reporters::STATUS_INACTIVE,
				),
			);
		} elseif ( 'active' === $status ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'OR',
				array(
					'key'     => NewsCMS_Reporters::META_STATUS,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => NewsCMS_Reporters::META_STATUS,
					'value'   => NewsCMS_Reporters::STATUS_INACTIVE,
					'compare' => '!=',
				),
			);
		} elseif ( 'direct' === $status ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'   => NewsCMS_Reporters::META_PUBLISH,
					'value' => NewsCMS_Reporters::PUBLISH_DIRECT,
				),
			);
		}

		$query       = new WP_User_Query( $args );
		$this->items = $query->get_results();

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'name' );
		$this->set_pagination_args(
			array(
				'total_items' => (int) $query->get_total(),
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Empty state.
	 */
	public function no_items() {
		echo '<div class="newscms-empty-state"><span class="dashicons dashicons-groups" aria-hidden="true"></span><p>' . esc_html__( 'No reporters found.', 'reporterdesk' ) . '</p></div>';
	}

	/**
	 * Name column: photo with status dot, name, email and phone.
	 *
	 * @param WP_User $item User.
	 * @return string
	 */
	protected function column_name( $item ) {
		$active = NewsCMS_Reporters::is_active( $item->ID );
		$phone  = (string) get_user_meta( $item->ID, NewsCMS_Reporters::META_PHONE, true );
		$label  = NewsCMS_Reporters::label( $item->ID );
		return sprintf(
			'<div class="newscms-person"><span class="newscms-person__photo"><img class="newscms-avatar" src="%1$s" alt="" width="44" height="44"><span class="newscms-dot newscms-dot--%2$s" title="%3$s"></span></span><div class="newscms-person__text"><a class="newscms-person__name" href="%4$s">%5$s</a>%9$s%6$s<span class="newscms-person__meta">%7$s%8$s</span></div></div>',
			esc_url( NewsCMS_Reporters::photo_url( $item->ID, 88 ) ),
			$active ? 'active' : 'inactive',
			$active ? esc_attr__( 'Active', 'reporterdesk' ) : esc_attr__( 'Inactive', 'reporterdesk' ),
			esc_url( NewsCMS_Admin::reporter_url( 'view', $item->ID ) ),
			esc_html( $item->display_name ),
			$active ? '' : ' <span class="newscms-status newscms-status--rejected">' . esc_html__( 'Inactive', 'reporterdesk' ) . '</span>',
			esc_html( $item->user_email ),
			$phone ? ' <span aria-hidden="true">·</span> ' . esc_html( $phone ) : '',
			$label ? ' <span class="newscms-label-tag">' . esc_html( $label ) . '</span>' : ''
		);
	}

	/**
	 * Actions in plain words, like the News Submissions list: "Edit" as a
	 * button and everything else in a labelled "More" menu.
	 *
	 * @param WP_User $item User.
	 * @return string
	 */
	protected function column_actions( $item ) {
		$view = NewsCMS_Admin::reporter_url( 'view', $item->ID );
		if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) ) {
			return sprintf( '<div class="newscms-row-buttons"><a class="button" href="%1$s">%2$s</a></div>', esc_url( $view ), esc_html__( 'View', 'reporterdesk' ) );
		}

		// label, url, confirmation, danger.
		$more = array(
			array( __( 'View profile', 'reporterdesk' ), $view, '', false ),
		);
		if ( NewsCMS_Reporters::is_active( $item->ID ) ) {
			$more[] = array( __( 'Deactivate', 'reporterdesk' ), NewsCMS_Admin::reporter_url( 'status', $item->ID, 'inactive' ), __( 'Deactivate this reporter? They will be signed out immediately.', 'reporterdesk' ), false );
		} else {
			$more[] = array( __( 'Activate', 'reporterdesk' ), NewsCMS_Admin::reporter_url( 'status', $item->ID, 'active' ), '', false );
		}
		$more[] = array( __( 'Send password link', 'reporterdesk' ), NewsCMS_Admin::reporter_url( 'reset', $item->ID ), __( 'Email a password reset link to this reporter?', 'reporterdesk' ), false );
		if ( NewsCMS_Reporters::can_delete( $item->ID ) ) {
			$more[] = array( __( 'Delete', 'reporterdesk' ), NewsCMS_Admin::reporter_url( 'delete', $item->ID ), '', true );
		}

		$links = '';
		foreach ( $more as $link ) {
			$links .= sprintf(
				'<a href="%1$s"%2$s%3$s>%4$s</a>',
				esc_url( $link[1] ),
				$link[3] ? ' class="is-danger"' : '',
				$link[2] ? ' data-newscms-confirm="' . esc_attr( $link[2] ) . '"' : '',
				esc_html( $link[0] )
			);
		}
		return sprintf(
			'<div class="newscms-row-buttons"><a class="button" href="%1$s">%2$s</a><details class="newscms-menu"><summary class="button">%3$s <span aria-hidden="true">▾</span></summary><div class="newscms-menu__panel">%4$s</div></details></div>',
			esc_url( NewsCMS_Admin::reporter_url( 'edit', $item->ID ) ),
			esc_html__( 'Edit', 'reporterdesk' ),
			esc_html__( 'More', 'reporterdesk' ),
			$links
		);
	}

	/**
	 * Default columns.
	 *
	 * @param WP_User $item   User.
	 * @param string  $column Column.
	 * @return string
	 */
	protected function column_default( $item, $column ) {
		switch ( $column ) {
			case 'articles':
				$counts = NewsCMS_Reporters::article_counts( $item->ID );
				if ( ! $counts['total'] ) {
					return '<span class="newscms-muted">' . esc_html__( 'No articles yet', 'reporterdesk' ) . '</span>';
				}
				$base = add_query_arg( 'reporter', $item->ID, admin_url( 'admin.php?page=newscms' ) );
				$out  = sprintf(
					'<a class="newscms-pill newscms-pill--total" href="%1$s">%2$s</a>',
					esc_url( $base ),
					/* translators: %s: number of articles. */
					esc_html( sprintf( __( '%s total', 'reporterdesk' ), number_format_i18n( $counts['total'] ) ) )
				);
				foreach ( array( 'published', 'approved', 'pending', 'draft', 'rejected', 'unpublished' ) as $state ) {
					if ( $counts[ $state ] ) {
						$out .= sprintf(
							'<a class="newscms-pill newscms-status--%1$s" href="%2$s">%3$s <strong>%4$s</strong></a>',
							esc_attr( $state ),
							esc_url( add_query_arg( 'state', $state, $base ) ),
							esc_html( NewsCMS_Workflow::label( $state ) ),
							esc_html( number_format_i18n( $counts[ $state ] ) )
						);
					}
				}
				return '<div class="newscms-pills">' . $out . '</div>';

			case 'categories':
				if ( NewsCMS_Reporters::has_all_categories( $item->ID ) ) {
					return '<span class="newscms-tag newscms-tag--all">' . esc_html__( 'All categories', 'reporterdesk' ) . '</span>';
				}
				$terms = NewsCMS_Reporters::allowed_categories( $item->ID );
				if ( ! $terms ) {
					return '<span class="newscms-muted">' . esc_html__( 'Default only', 'reporterdesk' ) . '</span>';
				}
				$out = '';
				foreach ( array_slice( $terms, 0, 2 ) as $term ) {
					$out .= '<span class="newscms-tag">' . esc_html( $term->name ) . '</span>';
				}
				if ( count( $terms ) > 2 ) {
					$rest = wp_list_pluck( array_slice( $terms, 2 ), 'name' );
					$out .= sprintf(
						'<span class="newscms-tag newscms-tag--more" title="%1$s">%2$s</span>',
						esc_attr( implode( ', ', $rest ) ),
						/* translators: %d: number of further categories. */
						esc_html( sprintf( __( '+%d more', 'reporterdesk' ), count( $rest ) ) )
					);
				}
				return '<div class="newscms-tags">' . $out . '</div>';

			case 'publishing':
				$direct = NewsCMS_Reporters::publishes_directly( $item->ID );
				$switch = sprintf(
					'<span class="newscms-switch%1$s" aria-hidden="true"></span><span class="newscms-switch__label">%2$s</span>',
					$direct ? ' is-on' : '',
					$direct ? esc_html__( 'Publish directly', 'reporterdesk' ) : esc_html__( 'Under review', 'reporterdesk' )
				);
				if ( ! current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS ) ) {
					return '<span class="newscms-switch-wrap is-readonly">' . $switch . '</span>';
				}
				return sprintf(
					'<a class="newscms-switch-wrap" href="%1$s" data-newscms-confirm="%2$s" title="%3$s">%4$s</a>',
					esc_url( NewsCMS_Admin::reporter_url( 'publish', $item->ID, $direct ? NewsCMS_Reporters::PUBLISH_REVIEW : NewsCMS_Reporters::PUBLISH_DIRECT ) ),
					$direct ? esc_attr__( 'Send this reporter\'s news to review before publishing?', 'reporterdesk' ) : esc_attr__( 'Publish this reporter\'s news directly, without review?', 'reporterdesk' ),
					$direct ? esc_attr__( 'Switch to review', 'reporterdesk' ) : esc_attr__( 'Switch to publish directly', 'reporterdesk' ),
					$switch
				);

			case 'registered':
				$ts = strtotime( $item->user_registered . ' UTC' );
				return sprintf(
					'%1$s<span class="newscms-muted newscms-block">%2$s</span>',
					esc_html( wp_date( get_option( 'date_format' ), $ts ) ),
					/* translators: %s: human time difference. */
					esc_html( sprintf( __( '%s ago', 'reporterdesk' ), human_time_diff( $ts ) ) )
				);
		}
		return '';
	}
}
