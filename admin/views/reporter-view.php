<?php
/**
 * Reporter profile and article history.
 *
 * @package NewsCMS
 *
 * @var int $user_id Reporter.
 */

defined( 'ABSPATH' ) || exit;

$newscms_user     = get_userdata( $user_id );
$newscms_counts   = NewsCMS_Reporters::article_counts( $user_id );
$newscms_active   = NewsCMS_Reporters::is_active( $user_id );
$newscms_cats     = NewsCMS_Reporters::allowed_categories( $user_id );
$newscms_assigned = NewsCMS_Reporters::assigned_categories( $user_id );
$newscms_manage   = current_user_can( NewsCMS_Roles::CAP_MANAGE_REPORTERS );
$newscms_articles = new WP_Query(
	array(
		'post_type'           => 'post',
		'author'              => $user_id,
		'post_status'         => array( 'draft', 'pending', 'publish', 'future', 'private' ),
		'posts_per_page'      => 20,
		'orderby'             => 'modified',
		'order'               => 'DESC',
		'ignore_sticky_posts' => true,
		'meta_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array(
				'key'     => NewsCMS_Workflow::META_STATE,
				'compare' => 'EXISTS',
			),
		),
	)
);
$newscms_account_log = NewsCMS_Audit_Log::for_object( $user_id, 'user', 10 );
?>
<h1 class="wp-heading-inline"><?php echo esc_html( $newscms_user->display_name ); ?></h1>
<?php if ( $newscms_manage ) : ?>
	<a class="page-title-action" href="<?php echo esc_url( NewsCMS_Admin::reporter_url( 'edit', $user_id ) ); ?>"><?php esc_html_e( 'Edit', 'reporterdesk' ); ?></a>
<?php endif; ?>
<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=newscms-reporters' ) ); ?>"><?php esc_html_e( '← All reporters', 'reporterdesk' ); ?></a>
<hr class="wp-header-end">

<div class="newscms-review">
	<div class="newscms-review__main">
		<div class="newscms-stats newscms-stats--compact">
			<?php foreach ( array( 'total' => __( 'Total', 'reporterdesk' ), 'draft' => __( 'Drafts', 'reporterdesk' ), 'pending' => __( 'Pending', 'reporterdesk' ), 'published' => __( 'Published', 'reporterdesk' ), 'rejected' => __( 'Rejected', 'reporterdesk' ) ) as $newscms_key => $newscms_label ) : ?>
				<div class="newscms-stat newscms-stat--<?php echo esc_attr( $newscms_key ); ?>">
					<span class="newscms-stat__value"><?php echo esc_html( number_format_i18n( $newscms_counts[ $newscms_key ] ) ); ?></span>
					<span class="newscms-stat__label"><?php echo esc_html( $newscms_label ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="newscms-box">
			<h2><?php esc_html_e( 'Article history', 'reporterdesk' ); ?></h2>
			<?php if ( $newscms_articles->have_posts() ) : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Headline', 'reporterdesk' ); ?></th><th><?php esc_html_e( 'Category', 'reporterdesk' ); ?></th><th><?php esc_html_e( 'Last modified', 'reporterdesk' ); ?></th><th><?php esc_html_e( 'Status', 'reporterdesk' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $newscms_articles->posts as $newscms_post ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( NewsCMS_Admin::review_url( $newscms_post->ID ) ); ?>"><?php echo esc_html( get_the_title( $newscms_post ) ? get_the_title( $newscms_post ) : __( '(no headline)', 'reporterdesk' ) ); ?></a></td>
								<td><?php echo esc_html( NewsCMS_Frontend::category_name( $newscms_post->ID ) ); ?></td>
								<td><?php echo esc_html( NewsCMS_Frontend::date( $newscms_post->post_modified_gmt ) ); ?></td>
								<td><?php echo wp_kses_post( NewsCMS_Admin::badge( NewsCMS_Workflow::get_state( $newscms_post->ID ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $newscms_articles->found_posts > 20 ) : ?>
					<p><a href="<?php echo esc_url( add_query_arg( 'reporter', $user_id, admin_url( 'admin.php?page=newscms' ) ) ); ?>"><?php esc_html_e( 'See all articles →', 'reporterdesk' ); ?></a></p>
				<?php endif; ?>
			<?php else : ?>
				<p class="newscms-muted"><?php esc_html_e( 'This reporter has not written any articles yet.', 'reporterdesk' ); ?></p>
			<?php endif; ?>
		</div>
	</div>

	<div class="newscms-review__side">
		<div class="newscms-box">
			<p><img class="newscms-avatar newscms-avatar--lg" src="<?php echo esc_url( NewsCMS_Reporters::photo_url( $user_id, 128 ) ); ?>" alt="" width="64" height="64"></p>
			<table class="newscms-details">
				<?php $newscms_label = NewsCMS_Reporters::label( $user_id ); ?>
				<tr><th><?php esc_html_e( 'Label', 'reporterdesk' ); ?></th><td><?php echo $newscms_label ? '<span class="newscms-label-tag">' . esc_html( $newscms_label ) . '</span>' : '<span class="newscms-muted">' . esc_html__( 'Not set', 'reporterdesk' ) . '</span>'; ?></td></tr>
				<tr><th><?php esc_html_e( 'Status', 'reporterdesk' ); ?></th><td><?php echo $newscms_active ? '<span class="newscms-status newscms-status--published">' . esc_html__( 'Active', 'reporterdesk' ) . '</span>' : '<span class="newscms-status newscms-status--rejected">' . esc_html__( 'Inactive', 'reporterdesk' ) . '</span>'; ?></td></tr>
				<tr><th><?php esc_html_e( 'Username', 'reporterdesk' ); ?></th><td><?php echo esc_html( $newscms_user->user_login ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Email', 'reporterdesk' ); ?></th><td><a href="mailto:<?php echo esc_attr( $newscms_user->user_email ); ?>"><?php echo esc_html( $newscms_user->user_email ); ?></a></td></tr>
				<?php $newscms_phone = (string) get_user_meta( $user_id, NewsCMS_Reporters::META_PHONE, true ); ?>
				<?php if ( $newscms_phone ) : ?>
					<tr><th><?php esc_html_e( 'Phone', 'reporterdesk' ); ?></th><td><?php echo esc_html( $newscms_phone ); ?></td></tr>
				<?php endif; ?>
				<tr><th><?php esc_html_e( 'Categories', 'reporterdesk' ); ?></th><td>
					<?php
					if ( NewsCMS_Reporters::has_all_categories( $user_id ) ) {
						esc_html_e( 'All categories', 'reporterdesk' );
					} elseif ( ! $newscms_assigned ) {
						esc_html_e( 'None', 'reporterdesk' );
					} else {
						echo esc_html( implode( ', ', wp_list_pluck( $newscms_cats, 'name' ) ) );
					}
					?>
				</td></tr>
				<tr><th><?php esc_html_e( 'Created', 'reporterdesk' ); ?></th><td><?php echo esc_html( NewsCMS_Frontend::date( $newscms_user->user_registered ) ); ?></td></tr>
			</table>
		</div>

		<?php if ( $newscms_manage ) : ?>
			<div class="newscms-box">
				<h2><?php esc_html_e( 'Account actions', 'reporterdesk' ); ?></h2>
				<div class="newscms-actions">
					<?php if ( $newscms_active ) : ?>
						<a class="button" href="<?php echo esc_url( NewsCMS_Admin::reporter_url( 'status', $user_id, 'inactive' ) ); ?>" data-newscms-confirm="<?php esc_attr_e( 'Deactivate this reporter? They will be signed out immediately.', 'reporterdesk' ); ?>"><?php esc_html_e( 'Deactivate', 'reporterdesk' ); ?></a>
					<?php else : ?>
						<a class="button button-primary" href="<?php echo esc_url( NewsCMS_Admin::reporter_url( 'status', $user_id, 'active' ) ); ?>"><?php esc_html_e( 'Activate', 'reporterdesk' ); ?></a>
					<?php endif; ?>
					<a class="button" href="<?php echo esc_url( NewsCMS_Admin::reporter_url( 'reset', $user_id ) ); ?>" data-newscms-confirm="<?php esc_attr_e( 'Email a password reset link to this reporter?', 'reporterdesk' ); ?>"><?php esc_html_e( 'Send password link', 'reporterdesk' ); ?></a>
				</div>
				<?php if ( NewsCMS_Reporters::can_delete( $user_id ) ) : ?>
					<p><a class="submitdelete newscms-danger-link" href="<?php echo esc_url( NewsCMS_Admin::reporter_url( 'delete', $user_id ) ); ?>"><?php esc_html_e( 'Delete reporter…', 'reporterdesk' ); ?></a></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( $newscms_account_log ) : ?>
			<div class="newscms-box">
				<h2><?php esc_html_e( 'Account history', 'reporterdesk' ); ?></h2>
				<ul class="newscms-activity">
					<?php foreach ( $newscms_account_log as $newscms_row ) : ?>
						<li><strong><?php echo esc_html( NewsCMS_Audit_Log::action_label( $newscms_row->action ) ); ?></strong><br><span class="newscms-muted"><?php echo esc_html( NewsCMS_Reporters::name( $newscms_row->actor_id ) . ' · ' . NewsCMS_Frontend::date( $newscms_row->created_at ) ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
	</div>
</div>
