<?php
/**
 * News submissions: the main ReporterDesk screen.
 *
 * @package NewsCMS
 *
 * @var NewsCMS_Submissions_Table $table List table.
 */

defined( 'ABSPATH' ) || exit;

$newscms_state    = NewsCMS_Submissions_Table::filter( 'state' );
$newscms_search   = NewsCMS_Submissions_Table::filter( 's' );
$newscms_reporter = absint( NewsCMS_Submissions_Table::filter( 'reporter' ) );
$newscms_cat      = absint( NewsCMS_Submissions_Table::filter( 'cat' ) );
$newscms_from     = NewsCMS_Submissions_Table::valid_date( NewsCMS_Submissions_Table::filter( 'from' ) );
$newscms_to       = NewsCMS_Submissions_Table::valid_date( NewsCMS_Submissions_Table::filter( 'to' ) );
$newscms_base     = admin_url( 'admin.php?page=newscms' );
$newscms_filtered = $newscms_search || $newscms_reporter || $newscms_cat || $newscms_from || $newscms_to;
$newscms_failure  = get_option( NewsCMS_Notifications::FAILURE_OPTION );
$newscms_people   = get_users(
	array(
		'role'    => NewsCMS_Roles::ROLE,
		'orderby' => 'display_name',
		'number'  => 500,
		'fields'  => array( 'ID', 'display_name' ),
	)
);
?>
<div class="newscms-page-head">
	<div>
		<h1 class="newscms-page-title"><?php esc_html_e( 'News Submissions', 'reporterdesk' ); ?></h1>
		<p class="newscms-page-sub"><?php esc_html_e( 'Check the news your reporters send and publish it.', 'reporterdesk' ); ?></p>
	</div>
	<?php if ( current_user_can( 'edit_posts' ) ) : ?>
		<a class="button button-primary button-hero newscms-head-btn" href="<?php echo esc_url( NewsCMS_Admin::add_news_url() ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Add News', 'reporterdesk' ); ?></a>
	<?php endif; ?>
</div>
<hr class="wp-header-end">

<?php if ( is_array( $newscms_failure ) && ! empty( $newscms_failure['time'] ) && $newscms_failure['time'] > time() - WEEK_IN_SECONDS ) : ?>
	<div class="notice notice-warning inline">
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: date, 2: email subject. */
					__( 'An email notification could not be sent on %1$s ("%2$s"). Check that this site can send email (an SMTP plugin is recommended).', 'reporterdesk' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $newscms_failure['time'] ),
					$newscms_failure['subject']
				)
			);
			?>
		</p>
	</div>
<?php endif; ?>

<nav class="newscms-filter-cards newscms-filter-cards--auto" aria-label="<?php esc_attr_e( 'Filter by status', 'reporterdesk' ); ?>">
	<?php foreach ( NewsCMS_Submissions_Table::state_filters() as $newscms_key => $newscms_filter ) : ?>
		<?php $newscms_current = $newscms_state === $newscms_key; ?>
		<a class="newscms-filter-card newscms-filter-card--<?php echo esc_attr( $newscms_key ? $newscms_key : 'all' ); ?><?php echo $newscms_current ? ' is-current' : ''; ?>" href="<?php echo esc_url( $newscms_key ? add_query_arg( 'state', $newscms_key, $newscms_base ) : $newscms_base ); ?>"<?php echo $newscms_current ? ' aria-current="page"' : ''; ?>>
			<span class="newscms-filter-card__icon dashicons dashicons-<?php echo esc_attr( $newscms_filter[2] ); ?>" aria-hidden="true"></span>
			<span class="newscms-filter-card__value"><?php echo esc_html( number_format_i18n( $newscms_filter[1] ) ); ?></span>
			<span class="newscms-filter-card__label"><?php echo esc_html( $newscms_filter[0] ); ?></span>
		</a>
	<?php endforeach; ?>
</nav>

<form method="get" class="newscms-card newscms-submissions-list">
	<input type="hidden" name="page" value="newscms">
	<?php if ( $newscms_state ) : ?>
		<input type="hidden" name="state" value="<?php echo esc_attr( $newscms_state ); ?>">
	<?php endif; ?>
	<div class="newscms-toolbar">
		<label class="newscms-search">
			<span class="screen-reader-text"><?php esc_html_e( 'Search headlines', 'reporterdesk' ); ?></span>
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
			<input type="search" name="s" value="<?php echo esc_attr( $newscms_search ); ?>" placeholder="<?php esc_attr_e( 'Search headlines…', 'reporterdesk' ); ?>">
		</label>
		<label class="screen-reader-text" for="newscms-filter-reporter"><?php esc_html_e( 'Reporter', 'reporterdesk' ); ?></label>
		<select name="reporter" id="newscms-filter-reporter" class="newscms-toolbar__select">
			<option value=""><?php esc_html_e( 'All reporters', 'reporterdesk' ); ?></option>
			<?php foreach ( $newscms_people as $newscms_person ) : ?>
				<option value="<?php echo esc_attr( $newscms_person->ID ); ?>" <?php selected( $newscms_reporter, (int) $newscms_person->ID ); ?>><?php echo esc_html( $newscms_person->display_name ); ?></option>
			<?php endforeach; ?>
		</select>
		<label class="screen-reader-text" for="newscms-filter-cat"><?php esc_html_e( 'Category', 'reporterdesk' ); ?></label>
		<?php
		wp_dropdown_categories(
			array(
				'show_option_all' => __( 'All categories', 'reporterdesk' ),
				'hide_empty'      => false,
				'name'            => 'cat',
				'id'              => 'newscms-filter-cat',
				'class'           => 'newscms-toolbar__select',
				'selected'        => $newscms_cat,
				'hierarchical'    => true,
				'orderby'         => 'name',
			)
		);
		?>
		<span class="newscms-toolbar__dates">
			<label class="screen-reader-text" for="newscms-from"><?php esc_html_e( 'Updated from', 'reporterdesk' ); ?></label>
			<input type="date" id="newscms-from" name="from" value="<?php echo esc_attr( $newscms_from ); ?>" title="<?php esc_attr_e( 'Updated from', 'reporterdesk' ); ?>">
			<span aria-hidden="true">–</span>
			<label class="screen-reader-text" for="newscms-to"><?php esc_html_e( 'Updated to', 'reporterdesk' ); ?></label>
			<input type="date" id="newscms-to" name="to" value="<?php echo esc_attr( $newscms_to ); ?>" title="<?php esc_attr_e( 'Updated to', 'reporterdesk' ); ?>">
		</span>
		<button type="submit" class="button"><?php esc_html_e( 'Apply', 'reporterdesk' ); ?></button>
		<?php if ( $newscms_filtered ) : ?>
			<a class="newscms-link-muted" href="<?php echo esc_url( $newscms_state ? add_query_arg( 'state', $newscms_state, $newscms_base ) : $newscms_base ); ?>"><?php esc_html_e( 'Clear filters', 'reporterdesk' ); ?></a>
		<?php endif; ?>
	</div>
	<?php $table->display(); ?>
</form>
