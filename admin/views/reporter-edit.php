<?php
/**
 * Add / edit reporter.
 *
 * @package NewsCMS
 *
 * @var int   $user_id User being edited (0 = new).
 * @var array $saved   Previously submitted values after a validation error.
 */

defined( 'ABSPATH' ) || exit;

$newscms_user = $user_id ? get_userdata( $user_id ) : null;
$newscms_vals = array(
	'full_name'  => $newscms_user ? $newscms_user->display_name : '',
	'username'   => $newscms_user ? $newscms_user->user_login : '',
	'email'      => $newscms_user ? $newscms_user->user_email : '',
	'phone'      => $newscms_user ? (string) get_user_meta( $user_id, NewsCMS_Reporters::META_PHONE, true ) : '',
	'label'      => $newscms_user ? NewsCMS_Reporters::label( $user_id ) : '',
	'status'     => ( ! $newscms_user || NewsCMS_Reporters::is_active( $user_id ) ) ? 'active' : 'inactive',
	'publish_mode'   => $newscms_user ? NewsCMS_Reporters::publish_mode( $user_id ) : NewsCMS_Reporters::PUBLISH_REVIEW,
	'categories'     => $newscms_user ? NewsCMS_Reporters::assigned_categories( $user_id ) : array(),
	'all_categories' => $newscms_user ? NewsCMS_Reporters::has_all_categories( $user_id ) : true,
	'photo_id'   => $newscms_user ? (int) get_user_meta( $user_id, NewsCMS_Reporters::META_PHOTO, true ) : 0,
);
if ( $saved ) {
	$newscms_vals = array_merge( $newscms_vals, array_intersect_key( $saved, $newscms_vals ) );
	if ( $newscms_user ) {
		$newscms_vals['username'] = $newscms_user->user_login;
	}
}
$newscms_terms = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'orderby' => 'name' ) );
$newscms_photo = $newscms_vals['photo_id'] ? wp_get_attachment_image_url( (int) $newscms_vals['photo_id'], 'thumbnail' ) : '';
?>
<h1 class="wp-heading-inline"><?php echo $newscms_user ? esc_html__( 'Edit Reporter', 'reporterdesk' ) : esc_html__( 'Add Reporter', 'reporterdesk' ); ?></h1>
<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=newscms-reporters' ) ); ?>"><?php esc_html_e( '← All reporters', 'reporterdesk' ); ?></a>
<hr class="wp-header-end">

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="newscms-box newscms-form-box">
	<input type="hidden" name="action" value="newscms_save_reporter">
	<input type="hidden" name="user_id" value="<?php echo esc_attr( $user_id ); ?>">
	<?php wp_nonce_field( 'newscms_save_reporter_' . $user_id ); ?>

	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="newscms-full-name"><?php esc_html_e( 'Full name', 'reporterdesk' ); ?> <span class="required">*</span></label></th>
			<td>
				<input type="text" id="newscms-full-name" name="full_name" class="regular-text" value="<?php echo esc_attr( $newscms_vals['full_name'] ); ?>" maxlength="100" required>
				<p class="description"><?php esc_html_e( 'Shown publicly as the article author (display name).', 'reporterdesk' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="newscms-label"><?php esc_html_e( 'Label', 'reporterdesk' ); ?></label></th>
			<td>
				<input type="text" id="newscms-label" name="label" class="regular-text" value="<?php echo esc_attr( $newscms_vals['label'] ); ?>" maxlength="<?php echo esc_attr( NewsCMS_Reporters::LABEL_MAX ); ?>" list="newscms-label-suggestions" placeholder="<?php esc_attr_e( 'e.g. Field Reporter', 'reporterdesk' ); ?>">
				<datalist id="newscms-label-suggestions">
					<?php foreach ( NewsCMS_Reporters::label_suggestions() as $newscms_suggestion ) : ?>
						<option value="<?php echo esc_attr( $newscms_suggestion ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
				<p class="description"><?php esc_html_e( 'Shown with the reporter\'s name, e.g. Field Reporter or Chief Reporter. Pick a suggestion or type your own. Only administrators can change it.', 'reporterdesk' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="newscms-email"><?php esc_html_e( 'Email', 'reporterdesk' ); ?> <span class="required">*</span></label></th>
			<td>
				<input type="email" id="newscms-email" name="email" class="regular-text" value="<?php echo esc_attr( $newscms_vals['email'] ); ?>" maxlength="60" required>
				<?php if ( $newscms_user ) : ?>
					<p class="description">
						<?php
						/* translators: %s: username. */
						echo esc_html( sprintf( __( 'Username: %s. The reporter can sign in with the username or the current email address.', 'reporterdesk' ), $newscms_vals['username'] ) );
						?>
					</p>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'The email address is also the reporter\'s username for signing in.', 'reporterdesk' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="newscms-phone"><?php esc_html_e( 'Phone', 'reporterdesk' ); ?></label></th>
			<td><input type="tel" id="newscms-phone" name="phone" class="regular-text" value="<?php echo esc_attr( $newscms_vals['phone'] ); ?>" maxlength="30"></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Profile photo', 'reporterdesk' ); ?></th>
			<td>
				<div class="newscms-photo-picker" data-newscms-photo>
					<input type="hidden" name="photo_id" value="<?php echo esc_attr( (int) $newscms_vals['photo_id'] ); ?>" data-newscms-photo-id>
					<img src="<?php echo esc_url( $newscms_photo ); ?>" alt="" width="64" height="64" data-newscms-photo-img<?php echo $newscms_photo ? '' : ' hidden'; ?>>
					<?php if ( current_user_can( 'upload_files' ) ) : ?>
						<button type="button" class="button" data-newscms-photo-choose><?php esc_html_e( 'Choose photo', 'reporterdesk' ); ?></button>
					<?php endif; ?>
					<button type="button" class="button-link" data-newscms-photo-remove<?php echo $newscms_photo ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'reporterdesk' ); ?></button>
				</div>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Account status', 'reporterdesk' ); ?></th>
			<td>
				<fieldset>
					<label><input type="radio" name="status" value="active" <?php checked( 'active', $newscms_vals['status'] ); ?>> <?php esc_html_e( 'Active', 'reporterdesk' ); ?></label><br>
					<label><input type="radio" name="status" value="inactive" <?php checked( 'inactive', $newscms_vals['status'] ); ?>> <?php esc_html_e( 'Inactive — cannot sign in or submit news', 'reporterdesk' ); ?></label>
				</fieldset>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Submitted news', 'reporterdesk' ); ?></th>
			<td>
				<fieldset>
					<label><input type="radio" name="publish_mode" value="review" <?php checked( NewsCMS_Reporters::PUBLISH_REVIEW, $newscms_vals['publish_mode'] ); ?>> <?php esc_html_e( 'Under review — an editor reviews it before it is published', 'reporterdesk' ); ?></label><br>
					<label><input type="radio" name="publish_mode" value="publish" <?php checked( NewsCMS_Reporters::PUBLISH_DIRECT, $newscms_vals['publish_mode'] ); ?>> <?php esc_html_e( 'Publish directly — it goes live as soon as the reporter submits it', 'reporterdesk' ); ?></label>
				</fieldset>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Permitted categories', 'reporterdesk' ); ?></th>
			<td>
				<p><label class="newscms-all-cats"><input type="checkbox" name="all_categories" value="1" data-newscms-all-cats <?php checked( (bool) $newscms_vals['all_categories'] ); ?>> <strong><?php esc_html_e( 'All categories', 'reporterdesk' ); ?></strong> <span class="description"><?php esc_html_e( '(including categories created later)', 'reporterdesk' ); ?></span></label></p>
				<fieldset class="newscms-checklist" data-newscms-cat-list<?php echo $newscms_vals['all_categories'] ? ' disabled' : ''; ?>>
					<?php if ( $newscms_terms && ! is_wp_error( $newscms_terms ) ) : ?>
						<?php foreach ( $newscms_terms as $newscms_term ) : ?>
							<label><input type="checkbox" name="categories[]" value="<?php echo esc_attr( $newscms_term->term_id ); ?>" <?php checked( in_array( (int) $newscms_term->term_id, array_map( 'intval', (array) $newscms_vals['categories'] ), true ) ); ?>> <?php echo esc_html( $newscms_term->name ); ?></label>
						<?php endforeach; ?>
					<?php else : ?>
						<p><?php esc_html_e( 'No categories exist yet.', 'reporterdesk' ); ?></p>
					<?php endif; ?>
				</fieldset>
				<p class="description"><?php esc_html_e( 'Untick "All categories" to choose specific categories.', 'reporterdesk' ); ?></p>
			</td>
		</tr>
		<?php if ( $newscms_user ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Account created', 'reporterdesk' ); ?></th>
				<td><?php echo esc_html( NewsCMS_Frontend::date( $newscms_user->user_registered ) ); ?></td>
			</tr>
		<?php else : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Password', 'reporterdesk' ); ?></th>
				<td><p class="description"><?php esc_html_e( 'No password is set here. The reporter receives a secure link to choose their own password (when the "new reporter" notification is enabled), or you can send one later.', 'reporterdesk' ); ?></p></td>
			</tr>
		<?php endif; ?>
	</table>
	<?php submit_button( $newscms_user ? __( 'Save reporter', 'reporterdesk' ) : __( 'Create reporter', 'reporterdesk' ) ); ?>
</form>
