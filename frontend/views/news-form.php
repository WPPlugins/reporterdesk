<?php
/**
 * Add / edit news form. One column, built for phones; the action buttons stick to the bottom.
 *
 * @package NewsCMS
 *
 * @var WP_User $user   Current user.
 * @var bool    $active Account active.
 */

defined( 'ABSPATH' ) || exit;

$newscms_post_id = absint( NewsCMS_Frontend::query_arg( 'nc_id' ) );
if ( 'add' === NewsCMS_Frontend::current_view() ) {
	$newscms_post_id = 0;
}

if ( ! $active ) {
	echo '<div class="newscms-empty"><h3>' . esc_html__( 'Editing is disabled', 'reporterdesk' ) . '</h3><p class="newscms-muted">' . esc_html__( 'Your account is inactive. Please contact the editorial team.', 'reporterdesk' ) . '</p></div>';
	return;
}

$newscms_post  = null;
$newscms_state = '';
if ( $newscms_post_id ) {
	if ( ! NewsCMS_Submissions::owns( $newscms_post_id, $user->ID ) ) {
		echo '<div class="newscms-empty"><h3>' . esc_html__( 'News not found', 'reporterdesk' ) . '</h3><p class="newscms-muted">' . esc_html__( 'It does not exist or you do not have access to it.', 'reporterdesk' ) . '</p></div>';
		return;
	}
	if ( ! NewsCMS_Submissions::can_edit( $newscms_post_id, $user->ID ) ) {
		echo '<div class="newscms-empty"><h3>' . esc_html__( 'This news is locked', 'reporterdesk' ) . '</h3><p class="newscms-muted">' . esc_html__( 'It cannot be edited at this stage.', 'reporterdesk' ) . '</p><a class="newscms-btn newscms-btn--primary" href="' . esc_url( NewsCMS_Frontend::url( 'article', array( 'nc_id' => $newscms_post_id ) ) ) . '">' . esc_html__( 'View news', 'reporterdesk' ) . '</a></div>';
		return;
	}
	$newscms_post  = get_post( $newscms_post_id );
	$newscms_state = NewsCMS_Workflow::get_state( $newscms_post_id );
}

$newscms_errors = NewsCMS_Frontend::$form_errors;
$newscms_data   = NewsCMS_Frontend::$form_data;
if ( ! $newscms_data && $newscms_post ) {
	$newscms_cats = wp_get_post_categories( $newscms_post_id );
	$newscms_data = array(
		'title'       => $newscms_post->post_title,
		'content'     => $newscms_post->post_content,
		'excerpt'     => $newscms_post->post_excerpt,
		'category'    => $newscms_cats ? (int) $newscms_cats[0] : 0,
		'tags'        => implode( ', ', wp_get_post_tags( $newscms_post_id, array( 'fields' => 'names' ) ) ),
		'featured_id' => (int) get_post_thumbnail_id( $newscms_post_id ),
	);
}
$newscms_data = wp_parse_args(
	$newscms_data,
	array(
		'title'       => '',
		'content'     => '',
		'excerpt'     => '',
		'category'    => 0,
		'tags'        => '',
		'featured_id' => 0,
	)
);

$newscms_categories = NewsCMS_Reporters::allowed_categories( $user->ID );
$newscms_require    = (bool) NewsCMS_Settings::get( 'require_featured_image' );
$newscms_library    = NewsCMS_Settings::get( 'allow_media_library' ) && current_user_can( 'upload_files' );
$newscms_max_len    = (int) NewsCMS_Settings::get( 'headline_max_length' );
$newscms_image_url  = $newscms_data['featured_id'] ? wp_get_attachment_image_url( (int) $newscms_data['featured_id'], 'medium_large' ) : '';
$newscms_feedback   = $newscms_post ? (string) get_post_meta( $newscms_post_id, NewsCMS_Workflow::META_FEEDBACK, true ) : '';
$newscms_direct     = NewsCMS_Reporters::publishes_directly( $user->ID );
$newscms_has_extra  = '' !== $newscms_data['excerpt'] || '' !== $newscms_data['tags'];

/**
 * Field error helper.
 *
 * @param WP_Error|null $errors Errors.
 * @param string        $field  Field.
 */
$newscms_field_error = static function ( $errors, $field ) {
	if ( $errors instanceof WP_Error && $errors->get_error_message( $field ) ) {
		printf( '<p class="newscms-field__error" id="newscms-err-%1$s">%2$s</p>', esc_attr( $field ), esc_html( implode( ' ', $errors->get_error_messages( $field ) ) ) );
	}
};
$newscms_has_error = static function ( $errors, $field ) {
	return $errors instanceof WP_Error && $errors->get_error_message( $field );
};

if ( $newscms_direct ) {
	$newscms_submit = 'published' === $newscms_state ? __( 'Publish changes', 'reporterdesk' ) : __( 'Publish', 'reporterdesk' );
} else {
	$newscms_submit = 'published' === $newscms_state ? __( 'Send changes for review', 'reporterdesk' ) : __( 'Send for review', 'reporterdesk' );
}
?>

<?php if ( $newscms_errors instanceof WP_Error && $newscms_errors->has_errors() ) : ?>
	<div class="newscms-alert newscms-alert--error" role="alert" tabindex="-1" data-newscms-focus>
		<p><strong><?php esc_html_e( 'Please fix the following:', 'reporterdesk' ); ?></strong></p>
		<ul>
			<?php foreach ( $newscms_errors->get_error_messages() as $newscms_msg ) : ?>
				<li><?php echo esc_html( $newscms_msg ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
<?php endif; ?>

<?php if ( 'rejected' === $newscms_state && $newscms_feedback ) : ?>
	<div class="newscms-alert newscms-alert--warning">
		<p><strong><?php esc_html_e( 'Editor feedback', 'reporterdesk' ); ?></strong></p>
		<p><?php echo nl2br( esc_html( $newscms_feedback ) ); ?></p>
	</div>
<?php elseif ( 'published' === $newscms_state ) : ?>
	<div class="newscms-alert newscms-alert--info"><p><?php echo $newscms_direct ? esc_html__( 'This news is live. Changes you publish appear on the website straight away.', 'reporterdesk' ) : esc_html__( 'This news is live. Sending changes takes it offline until an editor reviews it again.', 'reporterdesk' ); ?></p></div>
<?php elseif ( 'pending' === $newscms_state ) : ?>
	<div class="newscms-alert newscms-alert--info"><p><?php esc_html_e( 'This news is waiting for review. Saving it as a draft takes it out of the review queue.', 'reporterdesk' ); ?></p></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="newscms-form newscms-article-form" data-newscms-article-form data-newscms-submit-once novalidate>
	<input type="hidden" name="newscms_action" value="save_article">
	<input type="hidden" name="post_id" value="<?php echo esc_attr( $newscms_post_id ); ?>">
	<input type="hidden" name="intent" value="draft" data-newscms-intent>
	<input type="hidden" name="newscms_form_token" value="<?php echo esc_attr( NewsCMS_Submissions::issue_form_token( $user->ID ) ); ?>">
	<?php wp_nonce_field( 'newscms_save_article', 'newscms_nonce' ); ?>

	<div class="newscms-field<?php echo $newscms_has_error( $newscms_errors, 'title' ) ? ' has-error' : ''; ?>">
		<label for="newscms-title"><?php esc_html_e( 'Headline', 'reporterdesk' ); ?> <span class="newscms-req" aria-hidden="true">*</span></label>
		<textarea id="newscms-title" name="title" rows="1" maxlength="<?php echo esc_attr( $newscms_max_len ); ?>" required aria-required="true" data-newscms-counter="newscms-title-count" data-newscms-single-line placeholder="<?php esc_attr_e( 'Write a clear headline', 'reporterdesk' ); ?>"<?php echo $newscms_has_error( $newscms_errors, 'title' ) ? ' aria-invalid="true" aria-describedby="newscms-err-title"' : ''; ?>><?php echo esc_textarea( $newscms_data['title'] ); ?></textarea>
		<p class="newscms-field__hint newscms-field__hint--right"><span id="newscms-title-count"><?php echo esc_html( mb_strlen( $newscms_data['title'] ) ); ?></span> / <?php echo esc_html( $newscms_max_len ); ?></p>
		<?php $newscms_field_error( $newscms_errors, 'title' ); ?>
	</div>

	<div class="newscms-field<?php echo $newscms_has_error( $newscms_errors, 'featured_image' ) ? ' has-error' : ''; ?>">
		<span class="newscms-label" id="newscms-image-label"><?php esc_html_e( 'Photo', 'reporterdesk' ); ?>
			<?php if ( $newscms_require ) : ?>
				<span class="newscms-req" aria-hidden="true">*</span>
			<?php else : ?>
				<span class="newscms-optional"><?php esc_html_e( '(optional)', 'reporterdesk' ); ?></span>
			<?php endif; ?>
		</span>
		<div class="newscms-image" data-newscms-image>
			<input type="hidden" name="featured_id" value="<?php echo esc_attr( (int) $newscms_data['featured_id'] ); ?>" data-newscms-image-id>
			<label class="newscms-image__preview<?php echo $newscms_image_url ? ' has-image' : ''; ?>" data-newscms-image-preview>
				<input type="file" class="newscms-sr" name="newscms_featured_file" accept="image/jpeg,image/png,image/gif,image/webp" data-newscms-image-file aria-labelledby="newscms-image-label">
				<img src="<?php echo esc_url( $newscms_image_url ? $newscms_image_url : '' ); ?>" alt=""<?php echo $newscms_image_url ? '' : ' hidden'; ?>>
				<span class="newscms-image__placeholder"<?php echo $newscms_image_url ? ' hidden' : ''; ?>>
					<?php echo wp_kses( NewsCMS_Frontend::icon( 'camera' ), NewsCMS_Frontend::icon_allowed_html() ); ?>
					<strong><?php esc_html_e( 'Tap to add a photo', 'reporterdesk' ); ?></strong>
					<span>
						<?php
						/* translators: %s: max upload size. */
						echo esc_html( sprintf( __( 'JPG, PNG, GIF or WebP, up to %s', 'reporterdesk' ), size_format( NewsCMS_Settings::max_upload_bytes() ) ) );
						?>
					</span>
				</span>
			</label>
			<div class="newscms-image__buttons">
				<?php if ( $newscms_library ) : ?>
					<button type="button" class="newscms-btn newscms-btn--secondary newscms-btn--sm" data-newscms-image-library><?php esc_html_e( 'Choose from library', 'reporterdesk' ); ?></button>
				<?php endif; ?>
				<button type="button" class="newscms-btn newscms-btn--ghost newscms-btn--sm newscms-btn--danger" data-newscms-image-remove<?php echo $newscms_image_url ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove photo', 'reporterdesk' ); ?></button>
			</div>
			<p class="newscms-field__error" data-newscms-image-error hidden></p>
		</div>
		<?php $newscms_field_error( $newscms_errors, 'featured_image' ); ?>
	</div>

	<div class="newscms-field<?php echo $newscms_has_error( $newscms_errors, 'content' ) ? ' has-error' : ''; ?>">
		<label for="newscms_content"><?php esc_html_e( 'News', 'reporterdesk' ); ?> <span class="newscms-req" aria-hidden="true">*</span></label>
		<div class="newscms-editor-wrap">
			<?php
			wp_editor(
				$newscms_data['content'],
				'newscms_content',
				array(
					'textarea_name' => 'newscms_content',
					'textarea_rows' => 12,
					'media_buttons' => NewsCMS_Settings::get( 'allow_content_images' ) && $newscms_library,
					'editor_class'  => 'newscms-editor',
					'quicktags'     => false,
					'tinymce'       => array(
						'toolbar1'      => 'bold,italic,bullist,numlist,blockquote,link,undo,redo',
						'toolbar2'      => '',
						'block_formats' => 'Paragraph=p;Heading 2=h2;Heading 3=h3;Heading 4=h4',
						'menubar'       => false,
						'statusbar'     => false,
					),
				)
			);
			?>
		</div>
		<?php $newscms_field_error( $newscms_errors, 'content' ); ?>
	</div>

	<div class="newscms-field<?php echo $newscms_has_error( $newscms_errors, 'category' ) ? ' has-error' : ''; ?>">
		<label for="newscms-category"><?php esc_html_e( 'Category', 'reporterdesk' ); ?> <span class="newscms-optional"><?php esc_html_e( '(optional)', 'reporterdesk' ); ?></span></label>
		<?php if ( $newscms_categories ) : ?>
			<select id="newscms-category" name="category">
				<option value=""><?php esc_html_e( 'Default category', 'reporterdesk' ); ?></option>
				<?php foreach ( $newscms_categories as $newscms_term ) : ?>
					<option value="<?php echo esc_attr( $newscms_term->term_id ); ?>" <?php selected( (int) $newscms_data['category'], (int) $newscms_term->term_id ); ?>><?php echo esc_html( $newscms_term->name ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php else : ?>
			<p class="newscms-field__hint"><?php esc_html_e( 'Your news will go into the default category.', 'reporterdesk' ); ?></p>
		<?php endif; ?>
		<?php $newscms_field_error( $newscms_errors, 'category' ); ?>
	</div>

	<details class="newscms-more"<?php echo ( $newscms_has_extra || $newscms_has_error( $newscms_errors, 'excerpt' ) || $newscms_has_error( $newscms_errors, 'tags' ) ) ? ' open' : ''; ?>>
		<summary><?php echo wp_kses( NewsCMS_Frontend::icon( 'chevron' ), NewsCMS_Frontend::icon_allowed_html() ); ?> <?php echo NewsCMS_Settings::get( 'enable_tags' ) ? esc_html__( 'Summary and tags', 'reporterdesk' ) : esc_html__( 'Summary', 'reporterdesk' ); ?> <span class="newscms-optional"><?php esc_html_e( '(optional)', 'reporterdesk' ); ?></span></summary>
		<div class="newscms-field<?php echo $newscms_has_error( $newscms_errors, 'excerpt' ) ? ' has-error' : ''; ?>">
			<label for="newscms-excerpt"><?php esc_html_e( 'Short summary', 'reporterdesk' ); ?></label>
			<textarea id="newscms-excerpt" name="excerpt" rows="3" maxlength="<?php echo esc_attr( NewsCMS_Submissions::EXCERPT_MAX ); ?>"><?php echo esc_textarea( $newscms_data['excerpt'] ); ?></textarea>
			<?php $newscms_field_error( $newscms_errors, 'excerpt' ); ?>
		</div>
		<?php if ( NewsCMS_Settings::get( 'enable_tags' ) ) : ?>
			<div class="newscms-field<?php echo $newscms_has_error( $newscms_errors, 'tags' ) ? ' has-error' : ''; ?>">
				<label for="newscms-tags"><?php esc_html_e( 'Tags', 'reporterdesk' ); ?></label>
				<input type="text" id="newscms-tags" name="tags" value="<?php echo esc_attr( $newscms_data['tags'] ); ?>" placeholder="<?php esc_attr_e( 'election, city council', 'reporterdesk' ); ?>" autocapitalize="off">
				<p class="newscms-field__hint">
					<?php
					/* translators: %d: max tags. */
					echo esc_html( sprintf( __( 'Separate with commas. Up to %d tags.', 'reporterdesk' ), NewsCMS_Submissions::TAGS_MAX ) );
					?>
				</p>
				<?php $newscms_field_error( $newscms_errors, 'tags' ); ?>
			</div>
		<?php endif; ?>
	</details>

	<div class="newscms-actionbar">
		<p class="newscms-actionbar__hint"><?php echo $newscms_direct ? esc_html__( 'Publishing puts it on the website straight away.', 'reporterdesk' ) : esc_html__( 'An editor reviews it before it goes live.', 'reporterdesk' ); ?></p>
		<div class="newscms-actionbar__buttons">
			<?php if ( 'published' !== $newscms_state ) : ?>
				<button type="submit" class="newscms-btn newscms-btn--secondary" data-newscms-intent-value="draft"><?php esc_html_e( 'Save draft', 'reporterdesk' ); ?></button>
			<?php endif; ?>
			<button type="submit" class="newscms-btn newscms-btn--primary" data-newscms-intent-value="submit"><?php echo esc_html( $newscms_submit ); ?></button>
		</div>
	</div>
</form>
