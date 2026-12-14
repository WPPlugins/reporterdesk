<?php
/**
 * Reporter's own news as a list of cards, with status chips, search and pagination.
 *
 * @package NewsCMS
 *
 * @var WP_User $user   Current user.
 * @var array   $counts Counts.
 * @var string  $state  Active state filter.
 * @var bool    $active Account active.
 */

defined( 'ABSPATH' ) || exit;

$newscms_search = sanitize_text_field( NewsCMS_Frontend::query_arg( 'nc_q' ) );
$newscms_page   = max( 1, absint( NewsCMS_Frontend::query_arg( 'nc_pg' ) ) );

$newscms_query = NewsCMS_Submissions::query(
	$user->ID,
	array(
		'state'    => $state,
		'search'   => $newscms_search,
		'paged'    => $newscms_page,
		'per_page' => 15,
	)
);

// "Pending" covers approved-but-unpublished too; rarely used states only show when they have articles.
$newscms_chips = array(
	''          => array( __( 'All', 'reporterdesk' ), $counts['total'] ),
	'draft'     => array( __( 'Drafts', 'reporterdesk' ), $counts['draft'] ),
	'pending'   => array( __( 'In review', 'reporterdesk' ), $counts['pending'] + $counts['approved'] ),
	'published' => array( __( 'Published', 'reporterdesk' ), $counts['published'] ),
	'rejected'  => array( __( 'Needs changes', 'reporterdesk' ), $counts['rejected'] ),
);
if ( $counts['unpublished'] || 'unpublished' === $state ) {
	$newscms_chips['unpublished'] = array( __( 'Unpublished', 'reporterdesk' ), $counts['unpublished'] );
}
$newscms_base = array_filter(
	array(
		'nc_state' => $state,
		'nc_q'     => $newscms_search,
	)
);
?>
<div class="newscms-page-head">
	<h2 class="newscms-page-title"><?php esc_html_e( 'My News', 'reporterdesk' ); ?></h2>
	<?php if ( $active ) : ?>
		<a class="newscms-btn newscms-btn--primary newscms-page-head__btn" href="<?php echo esc_url( NewsCMS_Frontend::url( 'add' ) ); ?>"><?php echo wp_kses( NewsCMS_Frontend::icon( 'plus' ), NewsCMS_Frontend::icon_allowed_html() ); ?> <?php esc_html_e( 'Add News', 'reporterdesk' ); ?></a>
	<?php endif; ?>
</div>

<nav class="newscms-chips" aria-label="<?php esc_attr_e( 'Filter by status', 'reporterdesk' ); ?>">
	<?php foreach ( $newscms_chips as $newscms_key => $newscms_chip ) : ?>
		<a class="newscms-chip<?php echo $state === $newscms_key ? ' is-current' : ''; ?>" href="<?php echo esc_url( NewsCMS_Frontend::url( 'news', array_filter( array( 'nc_state' => $newscms_key, 'nc_q' => $newscms_search ) ) ) ); ?>"<?php echo $state === $newscms_key ? ' aria-current="page"' : ''; ?>>
			<?php echo esc_html( $newscms_chip[0] ); ?> <span><?php echo esc_html( number_format_i18n( $newscms_chip[1] ) ); ?></span>
		</a>
	<?php endforeach; ?>
</nav>

<?php if ( $counts['total'] ) : ?>
	<form method="get" class="newscms-search" action="<?php echo esc_url( NewsCMS_Settings::dashboard_url() ); ?>" role="search">
		<?php
		// Keep plain-permalink query args (e.g. ?page_id=) when the form submits.
		$newscms_action_query = wp_parse_url( NewsCMS_Settings::dashboard_url(), PHP_URL_QUERY );
		if ( $newscms_action_query ) {
			parse_str( $newscms_action_query, $newscms_hidden );
			foreach ( $newscms_hidden as $newscms_hk => $newscms_hv ) {
				printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $newscms_hk ), esc_attr( $newscms_hv ) );
			}
		}
		?>
		<input type="hidden" name="nc_view" value="news">
		<?php if ( $state ) : ?>
			<input type="hidden" name="nc_state" value="<?php echo esc_attr( $state ); ?>">
		<?php endif; ?>
		<label for="newscms-q" class="newscms-sr"><?php esc_html_e( 'Search headlines', 'reporterdesk' ); ?></label>
		<?php echo wp_kses( NewsCMS_Frontend::icon( 'search' ), NewsCMS_Frontend::icon_allowed_html() ); ?>
		<input type="search" id="newscms-q" name="nc_q" value="<?php echo esc_attr( $newscms_search ); ?>" placeholder="<?php esc_attr_e( 'Search your news…', 'reporterdesk' ); ?>" enterkeyhint="search">
	</form>
<?php endif; ?>

<?php if ( $newscms_query->have_posts() ) : ?>
	<ul class="newscms-list">
		<?php foreach ( $newscms_query->posts as $newscms_post ) : ?>
			<?php
			$newscms_item_state = NewsCMS_Workflow::get_state( $newscms_post->ID );
			$newscms_thumb      = get_the_post_thumbnail_url( $newscms_post, 'thumbnail' );
			$newscms_title      = get_the_title( $newscms_post );
			?>
			<li>
				<a class="newscms-item" href="<?php echo esc_url( NewsCMS_Frontend::url( 'article', array( 'nc_id' => $newscms_post->ID ) ) ); ?>">
					<span class="newscms-item__thumb">
						<?php if ( $newscms_thumb ) : ?>
							<img src="<?php echo esc_url( $newscms_thumb ); ?>" alt="" width="64" height="64" loading="lazy">
						<?php else : ?>
							<?php echo wp_kses( NewsCMS_Frontend::icon( 'news' ), NewsCMS_Frontend::icon_allowed_html() ); ?>
						<?php endif; ?>
					</span>
					<span class="newscms-item__body">
						<span class="newscms-item__title"><?php echo esc_html( $newscms_title ? $newscms_title : __( '(no headline)', 'reporterdesk' ) ); ?></span>
						<span class="newscms-item__meta">
							<?php echo wp_kses_post( NewsCMS_Frontend::badge( $newscms_item_state ) ); ?>
							<span><?php echo esc_html( NewsCMS_Frontend::date( $newscms_post->post_modified_gmt, true ) ); ?></span>
						</span>
					</span>
					<span class="newscms-item__chevron"><?php echo wp_kses( NewsCMS_Frontend::icon( 'chevron' ), NewsCMS_Frontend::icon_allowed_html() ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>

	<?php if ( $newscms_query->max_num_pages > 1 ) : ?>
		<nav class="newscms-pagination" aria-label="<?php esc_attr_e( 'Pagination', 'reporterdesk' ); ?>">
			<?php
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg( 'nc_pg', '%#%', NewsCMS_Frontend::url( 'news', $newscms_base ) ),
						'format'    => '',
						'current'   => $newscms_page,
						'total'     => (int) $newscms_query->max_num_pages,
						'mid_size'  => 1,
						'prev_text' => __( '‹ Prev', 'reporterdesk' ),
						'next_text' => __( 'Next ›', 'reporterdesk' ),
					)
				)
			);
			?>
		</nav>
	<?php endif; ?>
<?php else : ?>
	<div class="newscms-empty">
		<?php echo wp_kses( NewsCMS_Frontend::icon( 'news' ), NewsCMS_Frontend::icon_allowed_html() ); ?>
		<?php if ( '' !== $newscms_search ) : ?>
			<h3><?php esc_html_e( 'No matching news', 'reporterdesk' ); ?></h3>
			<p class="newscms-muted"><?php esc_html_e( 'Try a different word.', 'reporterdesk' ); ?></p>
		<?php elseif ( $counts['total'] ) : ?>
			<h3><?php esc_html_e( 'Nothing here', 'reporterdesk' ); ?></h3>
			<p class="newscms-muted"><?php esc_html_e( 'You have no news with this status.', 'reporterdesk' ); ?></p>
		<?php else : ?>
			<h3><?php esc_html_e( 'No news yet', 'reporterdesk' ); ?></h3>
			<p class="newscms-muted"><?php esc_html_e( 'Your news will show up here.', 'reporterdesk' ); ?></p>
			<?php if ( $active ) : ?>
				<a class="newscms-btn newscms-btn--primary" href="<?php echo esc_url( NewsCMS_Frontend::url( 'add' ) ); ?>"><?php esc_html_e( 'Add your first news', 'reporterdesk' ); ?></a>
			<?php endif; ?>
		<?php endif; ?>
	</div>
<?php endif; ?>
