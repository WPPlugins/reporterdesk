<?php
/**
 * Settings screen.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

$newscms_s    = NewsCMS_Settings::all();
$newscms_name = NewsCMS_Settings::OPTION;
$newscms_max  = NewsCMS_Settings::server_max_upload_bytes() / MB_IN_BYTES;

/**
 * Checkbox row helper.
 *
 * @param string $key   Setting key.
 * @param string $label Label.
 * @param string $help  Description.
 */
$newscms_checkbox = static function ( $key, $label, $help = '' ) use ( $newscms_s, $newscms_name ) {
	printf(
		'<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> %4$s</label>%5$s<br>',
		esc_attr( $newscms_name ),
		esc_attr( $key ),
		checked( 1, (int) $newscms_s[ $key ], false ),
		esc_html( $label ),
		$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
	);
};
?>
<h1><?php esc_html_e( 'ReporterDesk Settings', 'reporterdesk' ); ?></h1>

<form method="post" action="options.php" class="newscms-box newscms-form-box">
	<?php settings_fields( 'newscms_settings_group' ); ?>

	<h2><?php esc_html_e( 'Pages', 'reporterdesk' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="newscms-login-page"><?php esc_html_e( 'Login page', 'reporterdesk' ); ?></label></th>
			<td>
				<?php
				wp_dropdown_pages(
					array(
						'name'              => esc_attr( $newscms_name ) . '[login_page_id]',
						'id'                => 'newscms-login-page',
						'selected'          => (int) $newscms_s['login_page_id'],
						'show_option_none'  => esc_html__( '— Select —', 'reporterdesk' ),
						'option_none_value' => '0',
					)
				);
				?>
				<p class="description"><?php esc_html_e( 'The page must contain the [newscms_login] shortcode.', 'reporterdesk' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="newscms-dashboard-page"><?php esc_html_e( 'Reporter dashboard page', 'reporterdesk' ); ?></label></th>
			<td>
				<?php
				wp_dropdown_pages(
					array(
						'name'              => esc_attr( $newscms_name ) . '[dashboard_page_id]',
						'id'                => 'newscms-dashboard-page',
						'selected'          => (int) $newscms_s['dashboard_page_id'],
						'show_option_none'  => esc_html__( '— Select —', 'reporterdesk' ),
						'option_none_value' => '0',
					)
				);
				?>
				<p class="description"><?php esc_html_e( 'The page must contain the [newscms_dashboard] shortcode.', 'reporterdesk' ); ?>
				<?php if ( ! $newscms_s['login_page_id'] || ! $newscms_s['dashboard_page_id'] ) : ?>
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=newscms_create_pages' ), 'newscms_create_pages' ) ); ?>"><?php esc_html_e( 'Create missing pages automatically', 'reporterdesk' ); ?></a>
				<?php endif; ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Page layout', 'reporterdesk' ); ?></th>
			<td>
				<fieldset>
					<label><input type="radio" name="<?php echo esc_attr( $newscms_name ); ?>[page_layout]" value="app" <?php checked( 'app', $newscms_s['page_layout'] ); ?>> <?php esc_html_e( 'Standalone app (full screen, without the theme header and footer) — recommended', 'reporterdesk' ); ?></label><br>
					<label><input type="radio" name="<?php echo esc_attr( $newscms_name ); ?>[page_layout]" value="theme" <?php checked( 'theme', $newscms_s['page_layout'] ); ?>> <?php esc_html_e( 'Inside the active theme\'s page template', 'reporterdesk' ); ?></label>
				</fieldset>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Submissions', 'reporterdesk' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Default category access', 'reporterdesk' ); ?></th>
			<td>
				<fieldset>
					<label><input type="radio" name="<?php echo esc_attr( $newscms_name ); ?>[default_category_access]" value="all" <?php checked( 'all', $newscms_s['default_category_access'] ); ?>> <?php esc_html_e( 'All categories unless specific ones are assigned', 'reporterdesk' ); ?></label><br>
					<label><input type="radio" name="<?php echo esc_attr( $newscms_name ); ?>[default_category_access]" value="assigned" <?php checked( 'assigned', $newscms_s['default_category_access'] ); ?>> <?php esc_html_e( 'Only categories explicitly assigned to the reporter', 'reporterdesk' ); ?></label>
				</fieldset>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Article form', 'reporterdesk' ); ?></th>
			<td>
				<?php
				$newscms_checkbox( 'require_featured_image', __( 'Featured image is required to submit', 'reporterdesk' ) );
				$newscms_checkbox( 'enable_tags', __( 'Allow reporters to add tags', 'reporterdesk' ) );
				$newscms_checkbox( 'allow_media_library', __( 'Allow reporters to pick from the media library (only their own uploads are shown)', 'reporterdesk' ) );
				$newscms_checkbox( 'allow_content_images', __( 'Allow inserting images into the article body (requires the media library option)', 'reporterdesk' ) );
				?>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="newscms-headline"><?php esc_html_e( 'Headline maximum length', 'reporterdesk' ); ?></label></th>
			<td><input type="number" id="newscms-headline" name="<?php echo esc_attr( $newscms_name ); ?>[headline_max_length]" value="<?php echo esc_attr( $newscms_s['headline_max_length'] ); ?>" min="20" max="500" class="small-text"> <?php esc_html_e( 'characters', 'reporterdesk' ); ?></td>
		</tr>
		<tr>
			<th scope="row"><label for="newscms-max-upload"><?php esc_html_e( 'Maximum image size', 'reporterdesk' ); ?></label></th>
			<td>
				<input type="number" id="newscms-max-upload" name="<?php echo esc_attr( $newscms_name ); ?>[max_upload_mb]" value="<?php echo esc_attr( $newscms_s['max_upload_mb'] ); ?>" min="0.1" step="0.1" max="<?php echo esc_attr( $newscms_max ); ?>" class="small-text"> MB
				<p class="description">
					<?php
					/* translators: %s: server max upload size. */
					echo esc_html( sprintf( __( 'Cannot exceed the server limit of %s.', 'reporterdesk' ), size_format( NewsCMS_Settings::server_max_upload_bytes() ) ) );
					?>
				</p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Editorial workflow', 'reporterdesk' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Reporter editing', 'reporterdesk' ); ?></th>
			<td>
				<?php
				$newscms_checkbox( 'reporter_edit_pending', __( 'Reporters can edit articles that are pending review', 'reporterdesk' ) );
				$newscms_checkbox( 'reporter_edit_published', __( 'Reporters can edit published articles', 'reporterdesk' ), __( 'Submitting changes to a published article takes it offline and returns it to Pending Review.', 'reporterdesk' ) );
				?>
			</td>
		</tr>
	</table>

	<h2 id="newscms-reporter-box"><?php esc_html_e( 'Reporter box', 'reporterdesk' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Shows the photo, name and label of the reporter or chief editor at the end of every news they wrote. It works with any theme.', 'reporterdesk' ); ?></p>
	<?php
	// Preview with a real reporter when there is one.
	$newscms_sample = get_users( array( 'role' => NewsCMS_Roles::ROLE, 'number' => 1, 'orderby' => 'registered', 'order' => 'DESC' ) );
	$newscms_person = $newscms_sample
		? array(
			'name'  => $newscms_sample[0]->display_name,
			'label' => NewsCMS_Reporters::label( $newscms_sample[0]->ID ) ? NewsCMS_Reporters::label( $newscms_sample[0]->ID ) : __( 'Field Reporter', 'reporterdesk' ),
			'photo' => NewsCMS_Reporters::photo_url( $newscms_sample[0]->ID, 192 ),
			'url'   => '#',
		)
		: array(
			'name'  => __( 'Reporter Name', 'reporterdesk' ),
			'label' => __( 'Field Reporter', 'reporterdesk' ),
			'photo' => get_avatar_url( 0, array( 'size' => 192, 'default' => 'mystery', 'force_default' => true ) ),
			'url'   => '#',
		);
	?>
	<div class="newscms-rbox-settings" data-newscms-rbox-settings>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Show the box', 'reporterdesk' ); ?></th>
				<td><?php $newscms_checkbox( 'rbox_enabled', __( 'Add the box at the end of news by reporters and chief editors', 'reporterdesk' ) ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="newscms-rbox-heading"><?php esc_html_e( 'Heading', 'reporterdesk' ); ?></label></th>
				<td>
					<input type="text" id="newscms-rbox-heading" name="<?php echo esc_attr( $newscms_name ); ?>[rbox_heading]" value="<?php echo esc_attr( $newscms_s['rbox_heading'] ); ?>" maxlength="60" class="regular-text" placeholder="<?php esc_attr_e( 'Reported by', 'reporterdesk' ); ?>" data-newscms-rbox="heading">
					<p class="description"><?php esc_html_e( 'Small text above the name. Leave empty to hide it.', 'reporterdesk' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Photo position', 'reporterdesk' ); ?></th>
				<td>
					<fieldset class="newscms-choice">
						<label><input type="radio" name="<?php echo esc_attr( $newscms_name ); ?>[rbox_layout]" value="left" <?php checked( 'left', $newscms_s['rbox_layout'] ); ?> data-newscms-rbox="layout"> <?php esc_html_e( 'Left of the name', 'reporterdesk' ); ?></label>
						<label><input type="radio" name="<?php echo esc_attr( $newscms_name ); ?>[rbox_layout]" value="top" <?php checked( 'top', $newscms_s['rbox_layout'] ); ?> data-newscms-rbox="layout"> <?php esc_html_e( 'Above the name (centered)', 'reporterdesk' ); ?></label>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Photo shape', 'reporterdesk' ); ?></th>
				<td>
					<fieldset class="newscms-choice">
						<label><input type="radio" name="<?php echo esc_attr( $newscms_name ); ?>[rbox_photo_shape]" value="circle" <?php checked( 'circle', $newscms_s['rbox_photo_shape'] ); ?> data-newscms-rbox="shape"> <?php esc_html_e( 'Circle', 'reporterdesk' ); ?></label>
						<label><input type="radio" name="<?php echo esc_attr( $newscms_name ); ?>[rbox_photo_shape]" value="rounded" <?php checked( 'rounded', $newscms_s['rbox_photo_shape'] ); ?> data-newscms-rbox="shape"> <?php esc_html_e( 'Rounded', 'reporterdesk' ); ?></label>
						<label><input type="radio" name="<?php echo esc_attr( $newscms_name ); ?>[rbox_photo_shape]" value="square" <?php checked( 'square', $newscms_s['rbox_photo_shape'] ); ?> data-newscms-rbox="shape"> <?php esc_html_e( 'Square', 'reporterdesk' ); ?></label>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="newscms-rbox-size"><?php esc_html_e( 'Photo size', 'reporterdesk' ); ?></label></th>
				<td>
					<select id="newscms-rbox-size" name="<?php echo esc_attr( $newscms_name ); ?>[rbox_photo_size]" data-newscms-rbox="size">
						<option value="small" <?php selected( 'small', $newscms_s['rbox_photo_size'] ); ?>><?php esc_html_e( 'Small', 'reporterdesk' ); ?></option>
						<option value="medium" <?php selected( 'medium', $newscms_s['rbox_photo_size'] ); ?>><?php esc_html_e( 'Medium', 'reporterdesk' ); ?></option>
						<option value="large" <?php selected( 'large', $newscms_s['rbox_photo_size'] ); ?>><?php esc_html_e( 'Large', 'reporterdesk' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Style', 'reporterdesk' ); ?></th>
				<td>
					<?php
					$newscms_checkbox( 'rbox_border', __( 'Border around the box', 'reporterdesk' ) );
					$newscms_checkbox( 'rbox_background', __( 'Light background', 'reporterdesk' ) );
					$newscms_checkbox( 'rbox_show_label', __( 'Show the reporter\'s label (e.g. Field Reporter)', 'reporterdesk' ) );
					$newscms_checkbox( 'rbox_link_name', __( 'Link the name to all news by this reporter', 'reporterdesk' ) );
					?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Preview', 'reporterdesk' ); ?></th>
				<td>
					<div class="newscms-rbox-preview" data-newscms-rbox-preview>
						<?php echo wp_kses( NewsCMS_Reporter_Box::markup( $newscms_person, array_merge( $newscms_s, array( 'rbox_link_name' => 0 ) ) ), NewsCMS_Reporter_Box::allowed_html() ); ?>
					</div>
					<p class="description">
						<?php
						/* translators: %s: shortcode. */
						echo wp_kses( sprintf( __( 'To place it somewhere else inside a news, add %s there; it then will not be added at the end again.', 'reporterdesk' ), '<code>[newscms_reporter_box]</code>' ), array( 'code' => array() ) );
						?>
					</p>
				</td>
			</tr>
		</table>
	</div>

	<h2><?php esc_html_e( 'Notifications', 'reporterdesk' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Send emails when', 'reporterdesk' ); ?></th>
			<td>
				<?php
				$newscms_checkbox( 'notify_editors_on_submit', __( 'A reporter submits an article (to editors)', 'reporterdesk' ) );
				$newscms_checkbox( 'notify_editors_on_direct', __( 'A reporter who publishes directly publishes an article (to editors)', 'reporterdesk' ) );
				$newscms_checkbox( 'notify_reporter_on_reject', __( 'An article is rejected, including feedback (to the reporter)', 'reporterdesk' ) );
				$newscms_checkbox( 'notify_reporter_on_publish', __( 'An article is published (to the reporter)', 'reporterdesk' ) );
				$newscms_checkbox( 'notify_new_reporter', __( 'A reporter account is created (secure password setup link)', 'reporterdesk' ) );
				?>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="newscms-editorial-emails"><?php esc_html_e( 'Editorial team emails', 'reporterdesk' ); ?></label></th>
			<td>
				<input type="text" id="newscms-editorial-emails" name="<?php echo esc_attr( $newscms_name ); ?>[editorial_emails]" value="<?php echo esc_attr( $newscms_s['editorial_emails'] ); ?>" class="large-text">
				<p class="description"><?php esc_html_e( 'Comma separated. Leave empty to notify all users who can review news.', 'reporterdesk' ); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Uninstall', 'reporterdesk' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Data cleanup', 'reporterdesk' ); ?></th>
			<td>
				<?php $newscms_checkbox( 'delete_data_on_uninstall', __( 'Remove ReporterDesk settings, audit history, workflow metadata and the Reporter role when the plugin is deleted', 'reporterdesk' ), __( 'Articles and user accounts are never deleted. Reporters are moved to the Subscriber role.', 'reporterdesk' ) ); ?>
			</td>
		</tr>
	</table>

	<?php submit_button(); ?>
</form>

<div class="newscms-box">
	<h2><?php esc_html_e( 'Shortcodes', 'reporterdesk' ); ?></h2>
	<p><code>[newscms_login]</code> — <?php esc_html_e( 'Reporter sign-in, remember me and password reset.', 'reporterdesk' ); ?></p>
	<p><code>[newscms_dashboard]</code> — <?php esc_html_e( 'The reporter workspace (dashboard, articles, form, profile). Visitors who are not signed in are redirected to the login page.', 'reporterdesk' ); ?></p>
</div>
