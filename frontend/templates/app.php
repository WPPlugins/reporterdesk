<?php
/**
 * Standalone application template for the reporter login and dashboard pages.
 *
 * Used only when Settings → Page layout is "Standalone app". The theme's
 * header and footer are not rendered; wp_head()/wp_footer() still run so
 * WordPress and other plugins keep working.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="theme-color" content="#ffffff">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php
wp_body_open();
if ( NewsCMS_Frontend::is_login_page() ) {
	NewsCMS_Frontend::print_login();
} else {
	NewsCMS_Frontend::print_dashboard();
}
wp_footer();
?>
</body>
</html>
