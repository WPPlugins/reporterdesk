<?php
/**
 * Shown on the login page to users who are already signed in.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

$newscms_user = wp_get_current_user();
if ( current_user_can( NewsCMS_Roles::CAP_SUBMIT ) ) {
	$newscms_link = NewsCMS_Settings::dashboard_url();
	$newscms_text = __( 'Go to your dashboard', 'reporterdesk' );
} elseif ( current_user_can( NewsCMS_Roles::CAP_REVIEW ) ) {
	$newscms_link = admin_url( 'admin.php?page=newscms' );
	$newscms_text = __( 'Open ReporterDesk admin', 'reporterdesk' );
} else {
	$newscms_link = home_url( '/' );
	$newscms_text = __( 'Back to the website', 'reporterdesk' );
}
?>
<div class="newscms-app newscms-auth">
	<div class="newscms-auth__card">
		<h1 class="newscms-auth__title">
			<?php
			/* translators: %s: display name. */
			echo esc_html( sprintf( __( 'Signed in as %s', 'reporterdesk' ), NewsCMS_Reporters::public_name( $newscms_user->ID ) ) );
			?>
		</h1>
		<p><a class="newscms-btn newscms-btn--primary newscms-btn--block" href="<?php echo esc_url( $newscms_link ); ?>"><?php echo esc_html( $newscms_text ); ?></a></p>
		<p class="newscms-auth__footer"><a href="<?php echo esc_url( NewsCMS_Auth::logout_url() ); ?>"><?php esc_html_e( 'Sign out', 'reporterdesk' ); ?></a></p>
	</div>
</div>
