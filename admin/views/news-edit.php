<?php
/**
 * ReporterDesk add / edit screen: editors and chief editors write or change news
 * without the WordPress post editor.
 *
 * @package NewsCMS
 *
 * @var WP_Post|null $post  News item, or null when adding news.
 * @var array        $saved Values submitted before a validation error.
 */

defined( 'ABSPATH' ) || exit;

$newscms_is_new  = ! $post;
$newscms_id      = $newscms_is_new ? 0 : (int) $post->ID;
$newscms_state   = $newscms_is_new ? '' : NewsCMS_Workflow::get_state( $newscms_id );
$newscms_actions = $newscms_is_new ? array() : NewsCMS_Workflow::available_actions( $newscms_id );
$newscms_author  = $newscms_is_new ? get_current_user_id() : (int) $post->post_author;
$newscms_cats    = $newscms_is_new ? array() : wp_get_post_categories( $newscms_id );
$newscms_vals    = array(
	'title'       => $newscms_is_new ? '' : $post->post_title,
	'content'     => $newscms_is_new ? '' : $post->post_content,
	'excerpt'     => $newscms_is_new ? '' : $post->post_excerpt,
	'category'    => $newscms_cats ? (int) $newscms_cats[0] : 0,
	'tags'        => $newscms_is_new ? '' : implode( ', ', wp_get_post_tags( $newscms_id, array( 'fields' => 'names' ) ) ),
	'featured_id' => $newscms_is_new ? 0 : (int) get_post_thumbnail_id( $newscms_id ),
);
if ( $saved ) {
	$newscms_vals = array_merge( $newscms_vals, array_intersect_key( $saved, $newscms_vals ) );
}
$newscms_photo = $newscms_vals['featured_id'] ? wp_get_attachment_image_url( (int) $newscms_vals['featured_id'], 'medium_large' ) : '';
$newscms_live  = ! $newscms_is_new && 'publish' === $post->post_status;
$newscms_label = NewsCMS_Reporters::label( $newscms_author );

// Can this screen publish? New news, the editor's own draft, or news waiting to be published.
$newscms_own_draft   = ! $newscms_is_new && 'draft' === $newscms_state && get_current_user_id() === $newscms_author;
$newscms_can_publish = current_user_can( 'publish_posts' ) && ( $newscms_is_new || $newscms_own_draft || in_array( 'publish', $newscms_actions, true ) );
$newscms_draftable   = $newscms_is_new || $newscms_own_draft;

/**
 * The form's submit buttons (also repeated in the side box).
 *
 * @param bool $block Full-width buttons.
 */
$newscms_buttons = static function ( $block ) use ( $newscms_can_publish, $newscms_draftable ) {
	$class = $block ? ' newscms-btn-block' : '';
	if ( $newscms_can_publish ) {
		printf( '<button type="submit" form="newscms-edit-form" name="intent" value="publish" class="button button-primary button-large%1$s">%2$s</button>', esc_attr( $class ), esc_html__( 'Publish', 'reporterdesk' ) );
	}
	printf(
		'<button type="submit" form="newscms-edit-form" name="intent" value="save" class="button button-large%1$s%2$s">%3$s</button>',
		esc_attr( $class ),
		$newscms_can_publish ? '' : ' button-primary',
		$newscms_draftable ? esc_html__( 'Save draft', 'reporterdesk' ) : esc_html__( 'Save changes', 'reporterdesk' )
	);
};
?>
<div class="newscms-page-head">
	<div>
		<a class="newscms-back" href="<?php echo esc_url( admin_url( 'admin.php?page=newscms' ) ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span> <?php esc_html_e( 'News Submissions', 'reporterdesk' ); ?></a>
		<h1 class="newscms-page-title"><?php echo $newscms_is_new ? esc_html__( 'Add News', 'reporterdesk' ) : esc_html__( 'Edit News', 'reporterdesk' ); ?></h1>
	</div>
</div>
<hr class="wp-header-end">

<div class="newscms-review newscms-edit">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="newscms-edit-form" class="newscms-review__main newscms-box newscms-edit__form">
		<input type="hidden" name="action" value="newscms_save_news">
		<input type="hidden" name="post_id" value="<?php echo esc_attr( $newscms_id ); ?>">
		<?php wp_nonce_field( 'newscms_save_news_' . $newscms_id ); ?>

		<p class="newscms-edit__field">
			<label for="newscms-edit-title"><?php esc_html_e( 'Headline', 'reporterdesk' ); ?> <span class="required">*</span></label>
			<input type="text" id="newscms-edit-title" name="title" class="large-text newscms-edit__title" value="<?php echo esc_attr( $newscms_vals['title'] ); ?>" maxlength="<?php echo esc_attr( (int) NewsCMS_Settings::get( 'headline_max_length' ) ); ?>" placeholder="<?php esc_attr_e( 'Write a clear headline', 'reporterdesk' ); ?>" required>
		</p>

		<div class="newscms-edit__field">
			<span class="newscms-edit__label"><?php esc_html_e( 'Photo', 'reporterdesk' ); ?></span>
			<div class="newscms-news-photo" data-newscms-photo data-newscms-photo-size="medium_large" data-newscms-photo-title="<?php esc_attr_e( 'Choose news photo', 'reporterdesk' ); ?>">
				<input type="hidden" name="featured_id" value="<?php echo esc_attr( (int) $newscms_vals['featured_id'] ); ?>" data-newscms-photo-id>
				<img src="<?php echo esc_url( $newscms_photo ); ?>" alt="" data-newscms-photo-img<?php echo $newscms_photo ? '' : ' hidden'; ?>>
				<span class="newscms-news-photo__empty" data-newscms-photo-empty<?php echo $newscms_photo ? ' hidden' : ''; ?>><span class="dashicons dashicons-format-image" aria-hidden="true"></span> <?php esc_html_e( 'No photo', 'reporterdesk' ); ?></span>
				<span class="newscms-news-photo__buttons">
					<?php if ( current_user_can( 'upload_files' ) ) : ?>
						<button type="button" class="button" data-newscms-photo-choose><?php echo $newscms_photo ? esc_html__( 'Change photo', 'reporterdesk' ) : esc_html__( 'Choose photo', 'reporterdesk' ); ?></button>
					<?php endif; ?>
					<button type="button" class="button-link newscms-danger-link" data-newscms-photo-remove<?php echo $newscms_photo ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove photo', 'reporterdesk' ); ?></button>
				</span>
			</div>
		</div>

		<div class="newscms-edit__field">
			<label for="newscms_content" class="newscms-edit__label"><?php esc_html_e( 'News', 'reporterdesk' ); ?></label>
			<?php
			wp_editor(
				$newscms_vals['content'],
				'newscms_content',
				array(
					'textarea_name' => 'newscms_content',
					'textarea_rows' => 16,
					'media_buttons' => current_user_can( 'upload_files' ),
					'quicktags'     => false,
				)
			);
			?>
		</div>

		<p class="newscms-edit__field">
			<label for="newscms-edit-excerpt"><?php esc_html_e( 'Short summary', 'reporterdesk' ); ?> <span class="newscms-muted"><?php esc_html_e( '(optional)', 'reporterdesk' ); ?></span></label>
			<textarea id="newscms-edit-excerpt" name="excerpt" rows="3" class="large-text" maxlength="<?php echo esc_attr( NewsCMS_Submissions::EXCERPT_MAX ); ?>"><?php echo esc_textarea( $newscms_vals['excerpt'] ); ?></textarea>
		</p>

		<div class="newscms-edit__row">
			<p class="newscms-edit__field">
				<label for="newscms-edit-category"><?php esc_html_e( 'Category', 'reporterdesk' ); ?></label>
				<?php
				wp_dropdown_categories(
					array(
						'show_option_none'  => __( 'Default category', 'reporterdesk' ),
						'option_none_value' => '0',
						'hide_empty'        => false,
						'name'              => 'category',
						'id'                => 'newscms-edit-category',
						'selected'          => (int) $newscms_vals['category'],
						'hierarchical'      => true,
						'orderby'           => 'name',
					)
				);
				?>
			</p>
			<p class="newscms-edit__field">
				<label for="newscms-edit-tags"><?php esc_html_e( 'Tags', 'reporterdesk' ); ?> <span class="newscms-muted"><?php esc_html_e( '(comma separated)', 'reporterdesk' ); ?></span></label>
				<input type="text" id="newscms-edit-tags" name="tags" class="large-text" value="<?php echo esc_attr( $newscms_vals['tags'] ); ?>">
			</p>
		</div>

		<p class="newscms-edit__submit">
			<?php $newscms_buttons( false ); ?>
			<a class="button button-large" href="<?php echo esc_url( admin_url( 'admin.php?page=newscms' ) ); ?>"><?php esc_html_e( 'Cancel', 'reporterdesk' ); ?></a>
		</p>
	</form>

	<div class="newscms-review__side">
		<div class="newscms-box">
			<h2><?php esc_html_e( 'Status', 'reporterdesk' ); ?></h2>
			<p>
				<?php if ( $newscms_is_new ) : ?>
					<span class="newscms-status"><?php esc_html_e( 'New', 'reporterdesk' ); ?></span>
				<?php else : ?>
					<?php echo wp_kses_post( NewsCMS_Admin::badge( $newscms_state ) ); ?>
				<?php endif; ?>
			</p>
			<div class="newscms-edit__side-buttons"><?php $newscms_buttons( true ); ?></div>
			<?php if ( $newscms_can_publish ) : ?>
				<p class="newscms-muted newscms-edit__note"><?php esc_html_e( 'Publish saves your changes and puts the news on the website.', 'reporterdesk' ); ?></p>
			<?php endif; ?>
			<?php if ( in_array( 'reject', $newscms_actions, true ) || in_array( 'unpublish', $newscms_actions, true ) ) : ?>
				<div class="newscms-actions">
					<?php if ( in_array( 'reject', $newscms_actions, true ) ) : ?>
						<a class="button" href="<?php echo esc_url( NewsCMS_Admin::review_url( $newscms_id ) . '#newscms-reject' ); ?>"><?php esc_html_e( 'Ask for changes', 'reporterdesk' ); ?></a>
					<?php endif; ?>
					<?php if ( in_array( 'unpublish', $newscms_actions, true ) ) : ?>
						<a class="button" href="<?php echo esc_url( NewsCMS_Admin::article_action_url( 'unpublish', $newscms_id ) ); ?>" data-newscms-confirm="<?php esc_attr_e( 'Take this news off the website?', 'reporterdesk' ); ?>"><?php esc_html_e( 'Unpublish', 'reporterdesk' ); ?></a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( ! $newscms_is_new ) : ?>
				<p><a href="<?php echo esc_url( $newscms_live ? get_permalink( $post ) : get_preview_post_link( $post ) ); ?>" target="_blank" rel="noopener"><?php echo $newscms_live ? esc_html__( 'View on website ↗', 'reporterdesk' ) : esc_html__( 'Preview ↗', 'reporterdesk' ); ?></a></p>
			<?php endif; ?>
		</div>

		<div class="newscms-box">
			<h2><?php echo NewsCMS_Reporters::is_reporter_account( $newscms_author ) ? esc_html__( 'Reporter', 'reporterdesk' ) : esc_html__( 'Written by', 'reporterdesk' ); ?></h2>
			<div class="newscms-person">
				<img class="newscms-avatar" src="<?php echo esc_url( NewsCMS_Reporters::photo_url( $newscms_author, 88 ) ); ?>" alt="" width="44" height="44">
				<div class="newscms-person__text">
					<span class="newscms-person__name"><?php echo esc_html( NewsCMS_Reporters::name( $newscms_author ) ); ?></span>
					<?php if ( $newscms_label ) : ?>
						<span class="newscms-person__meta"><?php echo esc_html( $newscms_label ); ?></span>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( ! $newscms_is_new ) : ?>
				<p class="newscms-muted newscms-edit__note">
					<?php
					/* translators: %s: date. */
					echo esc_html( sprintf( __( 'Last updated %s', 'reporterdesk' ), NewsCMS_Frontend::date( $post->post_modified_gmt ) ) );
					?>
				</p>
			<?php endif; ?>
		</div>
	</div>
</div>
