<?php
/**
 * Single article review screen.
 *
 * @package NewsCMS
 *
 * @var WP_Post $post Article.
 */

defined( 'ABSPATH' ) || exit;

$newscms_id       = (int) $post->ID;
$newscms_state    = NewsCMS_Workflow::get_state( $newscms_id );
$newscms_actions  = NewsCMS_Workflow::available_actions( $newscms_id );
$newscms_history  = NewsCMS_Audit_Log::for_object( $newscms_id, 'post', 50 );
$newscms_feedback = (string) get_post_meta( $newscms_id, NewsCMS_Workflow::META_FEEDBACK, true );
$newscms_author   = get_userdata( (int) $post->post_author );
$newscms_original = (string) get_post_meta( $newscms_id, '_newscms_original_reporter', true );
$newscms_return   = NewsCMS_Admin::review_url( $newscms_id );
$newscms_trashed  = 'trash' === $post->post_status;
?>
<h1 class="wp-heading-inline"><?php esc_html_e( 'Review Article', 'reporterdesk' ); ?></h1>
<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=newscms' ) ); ?>"><?php esc_html_e( '← Back to submissions', 'reporterdesk' ); ?></a>
<hr class="wp-header-end">

<div class="newscms-review">
	<div class="newscms-review__main newscms-box">
		<p><?php echo wp_kses_post( NewsCMS_Admin::badge( $newscms_state ) ); ?>
			<?php if ( 'future' === $post->post_status ) : ?>
				<span class="newscms-muted"><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Scheduled for %s', 'reporterdesk' ), NewsCMS_Frontend::date( $post->post_date_gmt ) ) ); ?></span>
			<?php endif; ?>
		</p>
		<h2 class="newscms-review__title"><?php echo esc_html( get_the_title( $post ) ? get_the_title( $post ) : __( '(no headline)', 'reporterdesk' ) ); ?></h2>
		<?php if ( has_post_thumbnail( $post ) ) : ?>
			<figure class="newscms-review__image"><?php echo wp_kses_post( get_the_post_thumbnail( $post, 'large' ) ); ?></figure>
		<?php else : ?>
			<p class="newscms-muted"><em><?php esc_html_e( 'No featured image.', 'reporterdesk' ); ?></em></p>
		<?php endif; ?>
		<?php if ( $post->post_excerpt ) : ?>
			<p class="newscms-review__excerpt"><?php echo esc_html( $post->post_excerpt ); ?></p>
		<?php endif; ?>
		<div class="newscms-review__content">
			<?php echo wp_kses_post( wpautop( $post->post_content ) ); ?>
		</div>
	</div>

	<div class="newscms-review__side">
		<div class="newscms-box">
			<h2><?php esc_html_e( 'Editorial actions', 'reporterdesk' ); ?></h2>
			<?php if ( $newscms_trashed ) : ?>
				<p><?php esc_html_e( 'This article is in the trash. Restore it from the Posts trash to continue the workflow.', 'reporterdesk' ); ?></p>
			<?php else : ?>
				<div class="newscms-actions">
					<?php if ( in_array( 'publish', $newscms_actions, true ) ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( NewsCMS_Admin::article_action_url( 'publish', $newscms_id ) ); ?>" data-newscms-confirm="<?php esc_attr_e( 'Publish this article on the website now?', 'reporterdesk' ); ?>"><?php esc_html_e( 'Publish', 'reporterdesk' ); ?></a>
					<?php endif; ?>
					<?php if ( in_array( 'unpublish', $newscms_actions, true ) ) : ?>
						<a class="button" href="<?php echo esc_url( NewsCMS_Admin::article_action_url( 'unpublish', $newscms_id ) ); ?>" data-newscms-confirm="<?php esc_attr_e( 'Take this article offline?', 'reporterdesk' ); ?>"><?php esc_html_e( 'Unpublish', 'reporterdesk' ); ?></a>
					<?php endif; ?>
					<?php if ( current_user_can( 'edit_post', $newscms_id ) ) : ?>
						<a class="button" href="<?php echo esc_url( NewsCMS_Admin::edit_url( $newscms_id ) ); ?>"><?php esc_html_e( 'Edit', 'reporterdesk' ); ?></a>
					<?php endif; ?>
					<a class="button" href="<?php echo esc_url( 'publish' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post ) ); ?>" target="_blank" rel="noopener"><?php echo 'publish' === $post->post_status ? esc_html__( 'View live', 'reporterdesk' ) : esc_html__( 'Preview', 'reporterdesk' ); ?></a>
				</div>
				<?php if ( ! $newscms_actions ) : ?>
					<p class="newscms-muted">
						<?php
						if ( in_array( $newscms_state, array( 'draft', 'rejected' ), true ) ) {
							esc_html_e( 'The reporter has not submitted this article for review yet.', 'reporterdesk' );
						} else {
							esc_html_e( 'No workflow actions are available for you on this article.', 'reporterdesk' );
						}
						?>
					</p>
				<?php endif; ?>

				<?php if ( in_array( 'reject', $newscms_actions, true ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="newscms-reject" class="newscms-reject" data-newscms-reject>
						<input type="hidden" name="action" value="newscms_article_action">
						<input type="hidden" name="do" value="reject">
						<input type="hidden" name="post" value="<?php echo esc_attr( $newscms_id ); ?>">
						<input type="hidden" name="_newscms_return" value="<?php echo esc_url( $newscms_return ); ?>">
						<?php wp_nonce_field( NewsCMS_Admin::article_nonce_action( 'reject', $newscms_id ) ); ?>
						<label for="newscms-note"><strong><?php esc_html_e( 'Reject with feedback', 'reporterdesk' ); ?></strong></label>
						<textarea id="newscms-note" name="note" rows="5" class="large-text" required placeholder="<?php esc_attr_e( 'Explain what the reporter should change…', 'reporterdesk' ); ?>"></textarea>
						<p><button type="submit" class="button button-secondary newscms-button-danger"><?php esc_html_e( 'Reject article', 'reporterdesk' ); ?></button></p>
					</form>
				<?php endif; ?>

				<?php if ( current_user_can( 'delete_post', $newscms_id ) ) : ?>
					<p><a class="submitdelete newscms-danger-link" href="<?php echo esc_url( NewsCMS_Admin::article_action_url( 'trash', $newscms_id ) ); ?>" data-newscms-confirm="<?php esc_attr_e( 'Move this article to the trash?', 'reporterdesk' ); ?>"><?php esc_html_e( 'Move to trash', 'reporterdesk' ); ?></a></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>

		<div class="newscms-box">
			<h2><?php esc_html_e( 'Details', 'reporterdesk' ); ?></h2>
			<table class="newscms-details">
				<tr><th><?php esc_html_e( 'Reporter', 'reporterdesk' ); ?></th><td>
					<?php if ( $newscms_author && NewsCMS_Reporters::is_reporter_account( $newscms_author->ID ) ) : ?>
						<a href="<?php echo esc_url( NewsCMS_Admin::reporter_url( 'view', $newscms_author->ID ) ); ?>"><?php echo esc_html( $newscms_author->display_name ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $newscms_author ? $newscms_author->display_name : __( 'Unknown', 'reporterdesk' ) ); ?>
					<?php endif; ?>
					<?php if ( $newscms_original ) : ?>
						<br><small><?php echo esc_html( sprintf( /* translators: %s: name */ __( 'Originally by %s', 'reporterdesk' ), $newscms_original ) ); ?></small>
					<?php endif; ?>
				</td></tr>
				<tr><th><?php esc_html_e( 'Category', 'reporterdesk' ); ?></th><td><?php echo esc_html( implode( ', ', wp_list_pluck( get_the_category( $newscms_id ), 'name' ) ) ); ?></td></tr>
				<?php $newscms_tags = wp_get_post_tags( $newscms_id, array( 'fields' => 'names' ) ); ?>
				<?php if ( $newscms_tags ) : ?>
					<tr><th><?php esc_html_e( 'Tags', 'reporterdesk' ); ?></th><td><?php echo esc_html( implode( ', ', $newscms_tags ) ); ?></td></tr>
				<?php endif; ?>
				<tr><th><?php esc_html_e( 'First submitted', 'reporterdesk' ); ?></th><td><?php echo esc_html( NewsCMS_Frontend::date( (string) get_post_meta( $newscms_id, NewsCMS_Workflow::META_SUBMITTED_AT, true ) ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Last modified', 'reporterdesk' ); ?></th><td><?php echo esc_html( NewsCMS_Frontend::date( $post->post_modified_gmt ) ); ?></td></tr>
				<?php $newscms_reviewer = (int) get_post_meta( $newscms_id, NewsCMS_Workflow::META_REVIEWED_BY, true ); ?>
				<?php if ( $newscms_reviewer ) : ?>
					<tr><th><?php esc_html_e( 'Last reviewed', 'reporterdesk' ); ?></th><td><?php echo esc_html( NewsCMS_Reporters::name( $newscms_reviewer ) . ' · ' . NewsCMS_Frontend::date( (string) get_post_meta( $newscms_id, NewsCMS_Workflow::META_REVIEWED_AT, true ) ) ); ?></td></tr>
				<?php endif; ?>
			</table>
			<?php if ( $newscms_feedback && 'rejected' === $newscms_state ) : ?>
				<p><strong><?php esc_html_e( 'Latest feedback', 'reporterdesk' ); ?></strong></p>
				<blockquote class="newscms-quote"><?php echo nl2br( esc_html( $newscms_feedback ) ); ?></blockquote>
			<?php endif; ?>
		</div>

		<div class="newscms-box">
			<h2><?php esc_html_e( 'History', 'reporterdesk' ); ?></h2>
			<?php if ( $newscms_history ) : ?>
				<ul class="newscms-activity">
					<?php foreach ( $newscms_history as $newscms_row ) : ?>
						<li>
							<strong><?php echo esc_html( NewsCMS_Audit_Log::action_label( $newscms_row->action ) ); ?></strong>
							<?php if ( $newscms_row->from_state !== $newscms_row->to_state && $newscms_row->to_state ) : ?>
								<span class="newscms-muted">(<?php echo esc_html( ( $newscms_row->from_state ? NewsCMS_Workflow::label( $newscms_row->from_state ) : '—' ) . ' → ' . NewsCMS_Workflow::label( $newscms_row->to_state ) ); ?>)</span>
							<?php endif; ?>
							<br><span class="newscms-muted"><?php echo esc_html( NewsCMS_Reporters::name( $newscms_row->actor_id ) . ' · ' . NewsCMS_Frontend::date( $newscms_row->created_at ) ); ?></span>
							<?php if ( $newscms_row->note ) : ?>
								<blockquote class="newscms-quote"><?php echo nl2br( esc_html( $newscms_row->note ) ); ?></blockquote>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="newscms-muted"><?php esc_html_e( 'No history recorded.', 'reporterdesk' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
</div>
