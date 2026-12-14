<?php
/**
 * Reporter deletion confirmation.
 *
 * @package NewsCMS
 *
 * @var int $user_id Reporter.
 */

defined( 'ABSPATH' ) || exit;

$newscms_user   = get_userdata( $user_id );
$newscms_counts = NewsCMS_Reporters::article_counts( $user_id );
$newscms_others = get_users(
	array(
		'exclude' => array( $user_id ),
		'orderby' => 'display_name',
		'number'  => 500,
		'fields'  => array( 'ID', 'display_name', 'user_login' ),
	)
);
?>
<h1><?php esc_html_e( 'Delete Reporter', 'reporterdesk' ); ?></h1>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="newscms-box newscms-form-box">
	<input type="hidden" name="action" value="newscms_delete_reporter">
	<input type="hidden" name="user_id" value="<?php echo esc_attr( $user_id ); ?>">
	<?php wp_nonce_field( 'newscms_delete_reporter_' . $user_id ); ?>

	<p>
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: name, 2: username, 3: article count. */
				__( 'You are about to delete %1$s (%2$s), who has %3$d ReporterDesk article(s).', 'reporterdesk' ),
				$newscms_user->display_name,
				$newscms_user->user_login,
				$newscms_counts['total']
			)
		);
		?>
	</p>
	<div class="notice notice-info inline"><p>
		<?php esc_html_e( 'Tip: deactivating the reporter instead keeps their name on published articles and preserves the full history.', 'reporterdesk' ); ?>
		<a href="<?php echo esc_url( NewsCMS_Admin::reporter_url( 'status', $user_id, 'inactive' ) ); ?>"><?php esc_html_e( 'Deactivate instead', 'reporterdesk' ); ?></a>
	</p></div>

	<fieldset>
		<legend><strong><?php esc_html_e( 'What should happen to the reporter\'s content?', 'reporterdesk' ); ?></strong></legend>
		<p>
			<label><input type="radio" name="content_mode" value="reassign" checked> <?php esc_html_e( 'Keep all articles and attribute them to:', 'reporterdesk' ); ?></label>
			<select name="reassign_to" aria-label="<?php esc_attr_e( 'Reassign articles to', 'reporterdesk' ); ?>">
				<?php foreach ( $newscms_others as $newscms_other ) : ?>
					<option value="<?php echo esc_attr( $newscms_other->ID ); ?>" <?php selected( get_current_user_id(), (int) $newscms_other->ID ); ?>><?php echo esc_html( $newscms_other->display_name . ' (' . $newscms_other->user_login . ')' ); ?></option>
				<?php endforeach; ?>
			</select>
			<br><span class="description"><?php esc_html_e( 'The original reporter name is stored on each article for reference.', 'reporterdesk' ); ?></span>
		</p>
		<?php if ( current_user_can( 'delete_others_posts' ) ) : ?>
			<p>
				<label><input type="radio" name="content_mode" value="delete"> <?php esc_html_e( 'Permanently delete all of the reporter\'s content (cannot be undone)', 'reporterdesk' ); ?></label>
			</p>
			<p>
				<label for="newscms-confirm-delete"><?php esc_html_e( 'To permanently delete content, type DELETE:', 'reporterdesk' ); ?></label>
				<input type="text" id="newscms-confirm-delete" name="confirm_delete" class="regular-text" autocomplete="off">
			</p>
		<?php endif; ?>
	</fieldset>

	<p>
		<button type="submit" class="button button-primary newscms-button-danger" data-newscms-confirm="<?php esc_attr_e( 'Delete this reporter account?', 'reporterdesk' ); ?>"><?php esc_html_e( 'Delete reporter', 'reporterdesk' ); ?></button>
		<a class="button" href="<?php echo esc_url( NewsCMS_Admin::reporter_url( 'view', $user_id ) ); ?>"><?php esc_html_e( 'Cancel', 'reporterdesk' ); ?></a>
	</p>
</form>
