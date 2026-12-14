<?php
/**
 * One news item for its reporter: status, editor feedback, the content and its history.
 *
 * @package NewsCMS
 *
 * @var WP_User $user Current user.
 */

defined( 'ABSPATH' ) || exit;

$newscms_post_id = absint( NewsCMS_Frontend::query_arg( 'nc_id' ) );

if ( ! $newscms_post_id || ! NewsCMS_Submissions::owns( $newscms_post_id, $user->ID ) ) {
	echo '<div class="newscms-empty"><h3>' . esc_html__( 'News not found', 'reporterdesk' ) . '</h3><p class="newscms-muted">' . esc_html__( 'It does not exist or you do not have access to it.', 'reporterdesk' ) . '</p><a class="newscms-btn newscms-btn--primary" href="' . esc_url( NewsCMS_Frontend::url( 'news' ) ) . '">' . esc_html__( 'Back to My News', 'reporterdesk' ) . '</a></div>';
	return;
}

$newscms_post     = get_post( $newscms_post_id );
$newscms_state    = NewsCMS_Workflow::get_state( $newscms_post_id );
$newscms_feedback = (string) get_post_meta( $newscms_post_id, NewsCMS_Workflow::META_FEEDBACK, true );
$newscms_history  = NewsCMS_Audit_Log::for_object( $newscms_post_id, 'post', 30 );
$newscms_tags     = wp_get_post_tags( $newscms_post_id, array( 'fields' => 'names' ) );
$newscms_can_edit = NewsCMS_Submissions::can_edit( $newscms_post_id, $user->ID );
$newscms_is_live  = 'publish' === $newscms_post->post_status;
?>
<?php if ( 'rejected' === $newscms_state && $newscms_feedback ) : ?>
	<div class="newscms-alert newscms-alert--warning">
		<p><strong><?php esc_html_e( 'The editor asked for changes', 'reporterdesk' ); ?></strong></p>
		<p><?php echo nl2br( esc_html( $newscms_feedback ) ); ?></p>
	</div>
<?php elseif ( 'approved' === $newscms_state ) : ?>
	<div class="newscms-alert newscms-alert--success"><p><?php esc_html_e( 'Approved. It will appear on the website once it is published.', 'reporterdesk' ); ?></p></div>
<?php endif; ?>

<?php if ( $newscms_can_edit || $newscms_is_live ) : ?>
	<div class="newscms-article-actions">
		<?php if ( $newscms_can_edit ) : ?>
			<a class="newscms-btn newscms-btn--primary" href="<?php echo esc_url( NewsCMS_Frontend::url( 'edit', array( 'nc_id' => $newscms_post_id ) ) ); ?>">
				<?php echo wp_kses( NewsCMS_Frontend::icon( 'edit' ), NewsCMS_Frontend::icon_allowed_html() ); ?>
				<?php echo 'rejected' === $newscms_state ? esc_html__( 'Edit & resend', 'reporterdesk' ) : esc_html__( 'Edit', 'reporterdesk' ); ?>
			</a>
		<?php endif; ?>
		<?php if ( $newscms_is_live ) : ?>
			<a class="newscms-btn newscms-btn--secondary" href="<?php echo esc_url( get_permalink( $newscms_post ) ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( NewsCMS_Frontend::icon( 'external' ), NewsCMS_Frontend::icon_allowed_html() ); ?> <?php esc_html_e( 'View on website', 'reporterdesk' ); ?></a>
		<?php endif; ?>
	</div>
<?php endif; ?>

<article class="newscms-article">
	<div class="newscms-article__meta">
		<?php echo wp_kses_post( NewsCMS_Frontend::badge( $newscms_state ) ); ?>
		<span><?php echo esc_html( NewsCMS_Frontend::category_name( $newscms_post_id ) ); ?></span>
		<span><?php echo esc_html( NewsCMS_Frontend::date( $newscms_post->post_modified_gmt, true ) ); ?></span>
	</div>
	<h2 class="newscms-article__title"><?php echo esc_html( get_the_title( $newscms_post ) ? get_the_title( $newscms_post ) : __( '(no headline)', 'reporterdesk' ) ); ?></h2>
	<?php if ( has_post_thumbnail( $newscms_post ) ) : ?>
		<figure class="newscms-article__image"><?php echo wp_kses_post( get_the_post_thumbnail( $newscms_post, 'large' ) ); ?></figure>
	<?php endif; ?>
	<?php if ( $newscms_post->post_excerpt ) : ?>
		<p class="newscms-article__excerpt"><?php echo esc_html( $newscms_post->post_excerpt ); ?></p>
	<?php endif; ?>
	<div class="newscms-article__body">
		<?php echo wp_kses_post( wpautop( $newscms_post->post_content ) ); ?>
	</div>
	<?php if ( $newscms_tags ) : ?>
		<p class="newscms-article__tags">
			<?php foreach ( $newscms_tags as $newscms_tag ) : ?>
				<span>#<?php echo esc_html( $newscms_tag ); ?></span>
			<?php endforeach; ?>
		</p>
	<?php endif; ?>
</article>

<details class="newscms-more newscms-more--card">
	<summary><?php echo wp_kses( NewsCMS_Frontend::icon( 'chevron' ), NewsCMS_Frontend::icon_allowed_html() ); ?> <?php esc_html_e( 'History', 'reporterdesk' ); ?></summary>
	<dl class="newscms-dl">
		<dt><?php esc_html_e( 'First sent', 'reporterdesk' ); ?></dt>
		<dd><?php echo esc_html( NewsCMS_Frontend::date( (string) get_post_meta( $newscms_post_id, NewsCMS_Workflow::META_SUBMITTED_AT, true ) ) ); ?></dd>
		<?php if ( $newscms_is_live ) : ?>
			<dt><?php esc_html_e( 'Published', 'reporterdesk' ); ?></dt>
			<dd><?php echo esc_html( NewsCMS_Frontend::date( $newscms_post->post_date_gmt ) ); ?></dd>
		<?php endif; ?>
	</dl>
	<?php if ( $newscms_history ) : ?>
		<ol class="newscms-timeline">
			<?php foreach ( $newscms_history as $newscms_row ) : ?>
				<li>
					<strong><?php echo esc_html( NewsCMS_Audit_Log::action_label( $newscms_row->action ) ); ?></strong>
					<span class="newscms-muted">
						<?php
						$newscms_actor = (int) $newscms_row->actor_id === (int) $user->ID ? __( 'You', 'reporterdesk' ) : NewsCMS_Reporters::public_name( $newscms_row->actor_id );
						echo esc_html( $newscms_actor . ' · ' . NewsCMS_Frontend::date( $newscms_row->created_at ) );
						?>
					</span>
					<?php if ( $newscms_row->note ) : ?>
						<blockquote><?php echo nl2br( esc_html( $newscms_row->note ) ); ?></blockquote>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>
</details>
