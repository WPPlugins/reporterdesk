<?php
/**
 * Reporter list.
 *
 * @package NewsCMS
 *
 * @var NewsCMS_Reporters_Table $table List table.
 */

defined( 'ABSPATH' ) || exit;

$newscms_status = NewsCMS_Reporters_Table::status_filter();
$newscms_search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$newscms_base   = admin_url( 'admin.php?page=newscms-reporters' );
?>
<div class="newscms-page-head">
	<div>
		<h1 class="newscms-page-title"><?php esc_html_e( 'Reporters', 'reporterdesk' ); ?></h1>
		<p class="newscms-page-sub"><?php esc_html_e( 'Your reporting team, what they can write about and how their news is published.', 'reporterdesk' ); ?></p>
	</div>
	<?php if ( NewsCMS_Reporters::can_create() ) : ?>
		<a class="button button-primary button-hero newscms-head-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=newscms-reporters&action=add' ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Add Reporter', 'reporterdesk' ); ?></a>
	<?php endif; ?>
</div>
<hr class="wp-header-end">

<nav class="newscms-filter-cards" aria-label="<?php esc_attr_e( 'Filter reporters', 'reporterdesk' ); ?>">
	<?php foreach ( NewsCMS_Reporters_Table::filters() as $newscms_key => $newscms_filter ) : ?>
		<a class="newscms-filter-card newscms-filter-card--<?php echo esc_attr( $newscms_key ? $newscms_key : 'all' ); ?><?php echo $newscms_status === $newscms_key ? ' is-current' : ''; ?>" href="<?php echo esc_url( $newscms_key ? add_query_arg( 'status', $newscms_key, $newscms_base ) : $newscms_base ); ?>"<?php echo $newscms_status === $newscms_key ? ' aria-current="page"' : ''; ?>>
			<span class="newscms-filter-card__icon dashicons dashicons-<?php echo esc_attr( $newscms_filter[2] ); ?>" aria-hidden="true"></span>
			<span class="newscms-filter-card__value"><?php echo esc_html( number_format_i18n( $newscms_filter[1] ) ); ?></span>
			<span class="newscms-filter-card__label"><?php echo esc_html( $newscms_filter[0] ); ?></span>
		</a>
	<?php endforeach; ?>
</nav>

<form method="get" class="newscms-card newscms-reporters-list">
	<input type="hidden" name="page" value="newscms-reporters">
	<?php if ( $newscms_status ) : ?>
		<input type="hidden" name="status" value="<?php echo esc_attr( $newscms_status ); ?>">
	<?php endif; ?>
	<div class="newscms-toolbar">
		<label class="newscms-search">
			<span class="screen-reader-text"><?php esc_html_e( 'Search reporters', 'reporterdesk' ); ?></span>
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
			<input type="search" name="s" value="<?php echo esc_attr( $newscms_search ); ?>" placeholder="<?php esc_attr_e( 'Search by name or email…', 'reporterdesk' ); ?>">
		</label>
		<button type="submit" class="button"><?php esc_html_e( 'Search', 'reporterdesk' ); ?></button>
		<?php if ( '' !== $newscms_search ) : ?>
			<a class="newscms-link-muted" href="<?php echo esc_url( $newscms_status ? add_query_arg( 'status', $newscms_status, $newscms_base ) : $newscms_base ); ?>"><?php esc_html_e( 'Clear search', 'reporterdesk' ); ?></a>
		<?php endif; ?>
	</div>
	<?php $table->display(); ?>
</form>
