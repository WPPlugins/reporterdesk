<?php
/**
 * Edit a chief editor's public profile: name, label and photo. Administrators only.
 *
 * @package NewsCMS
 *
 * @var int   $user_id Chief editor.
 * @var array $saved   Values submitted before a validation error.
 */

defined( 'ABSPATH' ) || exit;

$newscms_user = get_userdata( $user_id );
$newscms_vals = array(
	'full_name' => $newscms_user->display_name,
	'label'     => NewsCMS_Reporters::label( $user_id ),
	'photo_id'  => (int) get_user_meta( $user_id, NewsCMS_Reporters::META_PHOTO, true ),
);
if ( $saved ) {
	$newscms_vals = array_merge( $newscms_vals, array_intersect_key( $saved, $newscms_vals ) );
}
$newscms_photo = $newscms_vals['photo_id'] ? wp_get_attachment_image_url( (int) $newscms_vals['photo_id'], 'medium' ) : '';
?>
<div class="newscms-page-head">
	<div>
		<a class="newscms-back" href="<?php echo esc_url( admin_url( 'admin.php?page=newscms-chief-editors' ) ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Chief Editors', 'reporterdesk' ); ?></a>
		<h1 class="newscms-page-title"><?php esc_html_e( 'Edit Chief Editor', 'reporterdesk' ); ?></h1>
	</div>
</div>
<hr class="wp-header-end">

<div class="newscms-review newscms-edit">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="newscms-review__main newscms-box newscms-edit__form">
		<input type="hidden" name="action" value="newscms_save_chief">
		<input type="hidden" name="user_id" value="<?php echo esc_attr( $user_id ); ?>">
		<?php wp_nonce_field( 'newscms_save_chief_' . $user_id ); ?>

		<div class="newscms-edit__field">
			<span class="newscms-edit__label"><?php esc_html_e( 'Profile photo', 'reporterdesk' ); ?></span>
			<div class="newscms-profile-photo" data-newscms-photo data-newscms-photo-size="medium" data-newscms-photo-title="<?php esc_attr_e( 'Choose profile photo', 'reporterdesk' ); ?>">
				<input type="hidden" name="photo_id" value="<?php echo esc_attr( (int) $newscms_vals['photo_id'] ); ?>" data-newscms-photo-id>
				<img src="<?php echo esc_url( $newscms_photo ); ?>" alt="" width="96" height="96" data-newscms-photo-img<?php echo $newscms_photo ? '' : ' hidden'; ?>>
				<span class="newscms-profile-photo__empty" data-newscms-photo-empty<?php echo $newscms_photo ? ' hidden' : ''; ?>><span class="dashicons dashicons-businessperson" aria-hidden="true"></span></span>
				<span class="newscms-news-photo__buttons">
					<?php if ( current_user_can( 'upload_files' ) ) : ?>
						<button type="button" class="button" data-newscms-photo-choose><?php echo $newscms_photo ? esc_html__( 'Change photo', 'reporterdesk' ) : esc_html__( 'Choose photo', 'reporterdesk' ); ?></button>
					<?php endif; ?>
					<button type="button" class="button-link newscms-danger-link" data-newscms-photo-remove<?php echo $newscms_photo ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove photo', 'reporterdesk' ); ?></button>
				</span>
			</div>
			<p class="description"><?php esc_html_e( 'Shown in the reporter box at the end of their news. Without a photo their Gravatar is used.', 'reporterdesk' ); ?></p>
		</div>

		<p class="newscms-edit__field">
			<label for="newscms-chief-name"><?php esc_html_e( 'Full name', 'reporterdesk' ); ?> <span class="required">*</span></label>
			<input type="text" id="newscms-chief-name" name="full_name" class="large-text" value="<?php echo esc_attr( $newscms_vals['full_name'] ); ?>" maxlength="100" required>
		</p>

		<p class="newscms-edit__field">
			<label for="newscms-chief-label"><?php esc_html_e( 'Label', 'reporterdesk' ); ?></label>
			<input type="text" id="newscms-chief-label" name="label" class="large-text" value="<?php echo esc_attr( $newscms_vals['label'] ); ?>" maxlength="<?php echo esc_attr( NewsCMS_Reporters::LABEL_MAX ); ?>" placeholder="<?php esc_attr_e( 'Chief Editor', 'reporterdesk' ); ?>" list="newscms-chief-label-suggestions">
			<datalist id="newscms-chief-label-suggestions">
				<?php foreach ( array( __( 'Chief Editor', 'reporterdesk' ), __( 'Editor-in-Chief', 'reporterdesk' ), __( 'Senior Editor', 'reporterdesk' ), __( 'News Editor', 'reporterdesk' ) ) as $newscms_suggestion ) : ?>
					<option value="<?php echo esc_attr( $newscms_suggestion ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<span class="description"><?php esc_html_e( 'Shown under their name. Leave empty to show "Chief Editor".', 'reporterdesk' ); ?></span>
		</p>

		<p class="newscms-edit__field">
			<label for="newscms-chief-email"><?php esc_html_e( 'Email', 'reporterdesk' ); ?></label>
			<input type="email" id="newscms-chief-email" class="large-text" value="<?php echo esc_attr( $newscms_user->user_email ); ?>" readonly>
			<?php if ( current_user_can( 'edit_user', $user_id ) ) : ?>
				<span class="description">
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: link to the WordPress user profile. */
							__( 'Change the email or password in their <a href="%s">WordPress profile</a>.', 'reporterdesk' ),
							esc_url( get_edit_user_link( $user_id ) )
						),
						array( 'a' => array( 'href' => array() ) )
					);
					?>
				</span>
			<?php endif; ?>
		</p>

		<p class="newscms-edit__submit">
			<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Save changes', 'reporterdesk' ); ?></button>
			<a class="button button-large" href="<?php echo esc_url( admin_url( 'admin.php?page=newscms-chief-editors' ) ); ?>"><?php esc_html_e( 'Cancel', 'reporterdesk' ); ?></a>
		</p>
	</form>

	<div class="newscms-review__side">
		<div class="newscms-box">
			<h2><?php esc_html_e( 'How it looks on news', 'reporterdesk' ); ?></h2>
			<div class="newscms-rbox-preview newscms-rbox-preview--compact">
				<?php
				$newscms_preview = NewsCMS_Reporter_Box::markup(
					array(
						'name'  => NewsCMS_Reporters::title_case( $newscms_vals['full_name'] ),
						'label' => NewsCMS_Reporter_Box::label_of( $user_id ),
						'photo' => NewsCMS_Reporters::photo_url( $user_id, 192 ),
						'url'   => '',
					),
					array_merge( NewsCMS_Settings::all(), array( 'rbox_link_name' => 0 ) )
				);
				echo wp_kses( $newscms_preview, NewsCMS_Reporter_Box::allowed_html() );
				?>
			</div>
			<p class="newscms-muted newscms-edit__note"><?php esc_html_e( 'Save to update the preview.', 'reporterdesk' ); ?></p>
		</div>
	</div>
</div>
