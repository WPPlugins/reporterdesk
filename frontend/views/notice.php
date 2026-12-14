<?php
/**
 * Simple full-page notice.
 *
 * @package NewsCMS
 *
 * @var string $title     Title.
 * @var string $text      Text.
 * @var string $link      Link URL.
 * @var string $link_text Link label.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="newscms-app newscms-auth">
	<div class="newscms-auth__card">
		<h1 class="newscms-auth__title"><?php echo esc_html( $title ); ?></h1>
		<p class="newscms-muted"><?php echo esc_html( $text ); ?></p>
		<?php if ( ! empty( $link ) ) : ?>
			<p><a class="newscms-btn newscms-btn--primary newscms-btn--block" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $link_text ); ?></a></p>
		<?php endif; ?>
		<?php if ( is_user_logged_in() ) : ?>
			<p class="newscms-auth__footer"><a href="<?php echo esc_url( NewsCMS_Auth::logout_url() ); ?>"><?php esc_html_e( 'Sign out', 'reporterdesk' ); ?></a></p>
		<?php endif; ?>
	</div>
</div>
