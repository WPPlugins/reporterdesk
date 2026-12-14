<?php
/**
 * Login / lost password view.
 *
 * @package NewsCMS
 *
 * @var string        $redirect_to Validated redirect target.
 * @var WP_Error|null $errors      Errors.
 * @var string        $message     Info message.
 * @var string        $mode        login|lost.
 */

defined( 'ABSPATH' ) || exit;

$newscms_login_value = NewsCMS_Auth::$login_value;
$newscms_logged_out  = '' !== NewsCMS_Frontend::query_arg( 'nc_loggedout' );
$newscms_lost_url    = add_query_arg( 'nc_lost', '1', NewsCMS_Settings::login_url() );
?>
<div class="newscms-app newscms-auth">
	<div class="newscms-auth__card">
		<a class="newscms-auth__brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
			<?php echo wp_kses_post( NewsCMS_Frontend::brand_html() ); ?>
		</a>

		<?php if ( 'lost' === $mode ) : ?>
			<h1 class="newscms-auth__title"><?php esc_html_e( 'Reset your password', 'reporterdesk' ); ?></h1>
			<p class="newscms-muted"><?php esc_html_e( 'Enter your username or email address and we will send you a secure link to choose a new password.', 'reporterdesk' ); ?></p>
		<?php else : ?>
			<h1 class="newscms-auth__title"><?php esc_html_e( 'Reporter sign in', 'reporterdesk' ); ?></h1>
			<p class="newscms-muted"><?php esc_html_e( 'Sign in to write and submit news.', 'reporterdesk' ); ?></p>
		<?php endif; ?>

		<?php if ( $errors && $errors->has_errors() ) : ?>
			<div class="newscms-alert newscms-alert--error" role="alert">
				<?php foreach ( $errors->get_error_messages() as $newscms_msg ) : ?>
					<p><?php echo esc_html( $newscms_msg ); ?></p>
				<?php endforeach; ?>
			</div>
		<?php elseif ( $message ) : ?>
			<div class="newscms-alert newscms-alert--success" role="status"><p><?php echo esc_html( $message ); ?></p></div>
		<?php elseif ( $newscms_logged_out ) : ?>
			<div class="newscms-alert newscms-alert--info" role="status"><p><?php esc_html_e( 'You have been signed out.', 'reporterdesk' ); ?></p></div>
		<?php endif; ?>

		<?php if ( 'lost' === $mode ) : ?>
			<form method="post" class="newscms-form" action="<?php echo esc_url( $newscms_lost_url ); ?>" data-newscms-submit-once>
				<input type="hidden" name="newscms_action" value="lostpassword">
				<?php wp_nonce_field( 'newscms_lostpassword', 'newscms_lost_nonce' ); ?>
				<div class="newscms-field">
					<label for="newscms-user-login"><?php esc_html_e( 'Username or email', 'reporterdesk' ); ?></label>
					<input type="text" id="newscms-user-login" name="user_login" autocomplete="username" required>
				</div>
				<button type="submit" class="newscms-btn newscms-btn--primary newscms-btn--block"><?php esc_html_e( 'Send reset link', 'reporterdesk' ); ?></button>
				<p class="newscms-auth__footer"><a href="<?php echo esc_url( NewsCMS_Settings::login_url() ); ?>"><?php esc_html_e( '← Back to sign in', 'reporterdesk' ); ?></a></p>
			</form>
		<?php else : ?>
			<form method="post" class="newscms-form" action="<?php echo esc_url( NewsCMS_Settings::login_url() ); ?>" data-newscms-submit-once>
				<input type="hidden" name="newscms_action" value="login">
				<?php wp_nonce_field( 'newscms_login', 'newscms_login_nonce' ); ?>
				<?php if ( $redirect_to ) : ?>
					<input type="hidden" name="redirect_to" value="<?php echo esc_url( $redirect_to ); ?>">
				<?php endif; ?>

				<div class="newscms-field">
					<label for="newscms-log"><?php esc_html_e( 'Username or email', 'reporterdesk' ); ?></label>
					<input type="text" id="newscms-log" name="log" value="<?php echo esc_attr( $newscms_login_value ); ?>" autocomplete="username" autocapitalize="off" required>
				</div>

				<div class="newscms-field">
					<label for="newscms-pwd"><?php esc_html_e( 'Password', 'reporterdesk' ); ?></label>
					<div class="newscms-password">
						<input type="password" id="newscms-pwd" name="pwd" autocomplete="current-password" required>
						<button type="button" class="newscms-password__toggle" data-newscms-toggle-password="newscms-pwd" aria-controls="newscms-pwd" aria-label="<?php esc_attr_e( 'Show password', 'reporterdesk' ); ?>">
							<?php echo wp_kses( NewsCMS_Frontend::icon( 'eye' ), NewsCMS_Frontend::icon_allowed_html() ); ?>
						</button>
					</div>
				</div>

				<div class="newscms-auth__row">
					<label class="newscms-check"><input type="checkbox" name="rememberme" value="1"> <?php esc_html_e( 'Remember me', 'reporterdesk' ); ?></label>
					<a href="<?php echo esc_url( $newscms_lost_url ); ?>"><?php esc_html_e( 'Forgot password?', 'reporterdesk' ); ?></a>
				</div>

				<button type="submit" class="newscms-btn newscms-btn--primary newscms-btn--block"><?php esc_html_e( 'Sign in', 'reporterdesk' ); ?></button>
			</form>
		<?php endif; ?>
	</div>
	<p class="newscms-auth__site"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( '← Back to the website', 'reporterdesk' ); ?></a></p>
</div>
