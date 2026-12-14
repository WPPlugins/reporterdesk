<?php
/**
 * Reporter profile: photo, name, phone and password, plus sign out.
 *
 * @package NewsCMS
 *
 * @var WP_User $user   Current user.
 * @var array   $counts Counts.
 * @var bool    $active Account active.
 */

defined( 'ABSPATH' ) || exit;

$newscms_errors = NewsCMS_Frontend::$profile_errors;
// Values from a failed (nonce-verified) submission, prepared by NewsCMS_Frontend::handle_save_profile().
$newscms_posted = NewsCMS_Frontend::$profile_data;
$newscms_name   = isset( $newscms_posted['display_name'] ) ? $newscms_posted['display_name'] : $user->display_name;
$newscms_phone  = isset( $newscms_posted['phone'] ) ? $newscms_posted['phone'] : (string) get_user_meta( $user->ID, NewsCMS_Reporters::META_PHONE, true );
$newscms_has_photo = (bool) get_user_meta( $user->ID, NewsCMS_Reporters::META_PHOTO, true );
$newscms_pw_error  = $newscms_errors instanceof WP_Error && ( $newscms_errors->get_error_message( 'current_password' ) || $newscms_errors->get_error_message( 'new_password' ) || $newscms_errors->get_error_message( 'confirm_password' ) );

$newscms_err = static function ( $field ) use ( $newscms_errors ) {
	if ( $newscms_errors instanceof WP_Error && $newscms_errors->get_error_message( $field ) ) {
		printf( '<p class="newscms-field__error">%s</p>', esc_html( $newscms_errors->get_error_message( $field ) ) );
	}
};
?>
<?php if ( $newscms_errors instanceof WP_Error && $newscms_errors->get_error_message( 'general' ) ) : ?>
	<div class="newscms-alert newscms-alert--error" role="alert"><p><?php echo esc_html( $newscms_errors->get_error_message( 'general' ) ); ?></p></div>
<?php endif; ?>

<div class="newscms-profile-card">
	<img src="<?php echo esc_url( NewsCMS_Reporters::photo_url( $user->ID, 192 ) ); ?>" alt="" width="88" height="88">
	<h2><?php echo esc_html( NewsCMS_Reporters::public_name( $user->ID ) ); ?></h2>
	<?php if ( NewsCMS_Reporters::label( $user->ID ) ) : ?>
		<span class="newscms-label-tag"><?php echo esc_html( NewsCMS_Reporters::label( $user->ID ) ); ?></span>
	<?php endif; ?>
	<p class="newscms-muted"><?php echo esc_html( $user->user_email ); ?></p>
	<p class="newscms-profile-card__stats">
		<?php
		/* translators: 1: total news, 2: published news. */
		echo esc_html( sprintf( __( '%1$s news · %2$s published', 'reporterdesk' ), number_format_i18n( $counts['total'] ), number_format_i18n( $counts['published'] ) ) );
		?>
	</p>
</div>

<form method="post" enctype="multipart/form-data" class="newscms-form newscms-card-form" data-newscms-submit-once>
	<input type="hidden" name="newscms_action" value="save_profile">
	<?php wp_nonce_field( 'newscms_profile', 'newscms_profile_nonce' ); ?>

	<div class="newscms-field">
		<span class="newscms-label"><?php esc_html_e( 'Profile photo', 'reporterdesk' ); ?></span>
		<div class="newscms-photo-row">
			<label class="newscms-btn newscms-btn--secondary newscms-file">
				<input type="file" name="newscms_photo_file" accept="image/jpeg,image/png,image/gif,image/webp" <?php disabled( ! $active ); ?>>
				<?php echo wp_kses( NewsCMS_Frontend::icon( 'camera' ), NewsCMS_Frontend::icon_allowed_html() ); ?>
				<span><?php echo $newscms_has_photo ? esc_html__( 'Change photo', 'reporterdesk' ) : esc_html__( 'Upload photo', 'reporterdesk' ); ?></span>
			</label>
			<?php if ( $newscms_has_photo ) : ?>
				<label class="newscms-check"><input type="checkbox" name="remove_photo" value="1"> <?php esc_html_e( 'Remove', 'reporterdesk' ); ?></label>
			<?php endif; ?>
		</div>
		<?php $newscms_err( 'photo' ); ?>
	</div>

	<div class="newscms-field">
		<label for="newscms-display-name"><?php esc_html_e( 'Full name', 'reporterdesk' ); ?></label>
		<input type="text" id="newscms-display-name" name="display_name" value="<?php echo esc_attr( $newscms_name ); ?>" maxlength="100" required autocomplete="name">
		<?php $newscms_err( 'display_name' ); ?>
	</div>
	<div class="newscms-field">
		<label for="newscms-phone"><?php esc_html_e( 'Phone', 'reporterdesk' ); ?> <span class="newscms-optional"><?php esc_html_e( '(optional)', 'reporterdesk' ); ?></span></label>
		<input type="tel" id="newscms-phone" name="phone" value="<?php echo esc_attr( $newscms_phone ); ?>" maxlength="30" autocomplete="tel" inputmode="tel">
	</div>
	<div class="newscms-field">
		<label for="newscms-email"><?php esc_html_e( 'Email', 'reporterdesk' ); ?></label>
		<input type="email" id="newscms-email" value="<?php echo esc_attr( $user->user_email ); ?>" readonly aria-describedby="newscms-email-hint">
		<p class="newscms-field__hint" id="newscms-email-hint"><?php esc_html_e( 'Ask an administrator to change your email.', 'reporterdesk' ); ?></p>
	</div>

	<details class="newscms-more"<?php echo $newscms_pw_error ? ' open' : ''; ?>>
		<summary><?php echo wp_kses( NewsCMS_Frontend::icon( 'chevron' ), NewsCMS_Frontend::icon_allowed_html() ); ?> <?php esc_html_e( 'Change password', 'reporterdesk' ); ?></summary>
		<div class="newscms-field">
			<label for="newscms-current-password"><?php esc_html_e( 'Current password', 'reporterdesk' ); ?></label>
			<div class="newscms-password">
				<input type="password" id="newscms-current-password" name="current_password" autocomplete="current-password">
				<button type="button" class="newscms-password__toggle" data-newscms-toggle-password="newscms-current-password" aria-label="<?php esc_attr_e( 'Show password', 'reporterdesk' ); ?>"><?php echo wp_kses( NewsCMS_Frontend::icon( 'eye' ), NewsCMS_Frontend::icon_allowed_html() ); ?></button>
			</div>
			<?php $newscms_err( 'current_password' ); ?>
		</div>
		<div class="newscms-field">
			<label for="newscms-new-password"><?php esc_html_e( 'New password', 'reporterdesk' ); ?></label>
			<div class="newscms-password">
				<input type="password" id="newscms-new-password" name="new_password" autocomplete="new-password" minlength="8">
				<button type="button" class="newscms-password__toggle" data-newscms-toggle-password="newscms-new-password" aria-label="<?php esc_attr_e( 'Show password', 'reporterdesk' ); ?>"><?php echo wp_kses( NewsCMS_Frontend::icon( 'eye' ), NewsCMS_Frontend::icon_allowed_html() ); ?></button>
			</div>
			<p class="newscms-field__hint"><?php esc_html_e( 'At least 8 characters.', 'reporterdesk' ); ?></p>
			<?php $newscms_err( 'new_password' ); ?>
		</div>
		<div class="newscms-field">
			<label for="newscms-confirm-password"><?php esc_html_e( 'Confirm new password', 'reporterdesk' ); ?></label>
			<input type="password" id="newscms-confirm-password" name="confirm_password" autocomplete="new-password">
			<?php $newscms_err( 'confirm_password' ); ?>
		</div>
		<p class="newscms-field__hint"><?php esc_html_e( 'Leave these empty to keep your password. Changing it signs you out on your other devices.', 'reporterdesk' ); ?></p>
	</details>

	<?php if ( $active ) : ?>
		<button type="submit" class="newscms-btn newscms-btn--primary newscms-btn--block"><?php esc_html_e( 'Save profile', 'reporterdesk' ); ?></button>
	<?php endif; ?>
</form>

<a class="newscms-btn newscms-btn--secondary newscms-btn--block newscms-logout" href="<?php echo esc_url( NewsCMS_Auth::logout_url() ); ?>"><?php echo wp_kses( NewsCMS_Frontend::icon( 'logout' ), NewsCMS_Frontend::icon_allowed_html() ); ?> <?php esc_html_e( 'Sign out', 'reporterdesk' ); ?></a>
<p class="newscms-profile-site"><a class="newscms-link-muted" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Go to the website', 'reporterdesk' ); ?></a></p>
