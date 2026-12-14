<?php
/**
 * Reporter dashboard shell: top bar, the current view and (on phones) a bottom tab bar.
 *
 * The workspace has three sections only: My News, Add News and Profile.
 *
 * @package NewsCMS
 *
 * @var WP_User $user   Current user.
 * @var string  $view   Current view.
 * @var array   $counts Article counts.
 * @var bool    $active Whether the account is active.
 */

defined( 'ABSPATH' ) || exit;

$newscms_state = sanitize_key( NewsCMS_Frontend::query_arg( 'nc_state' ) );
if ( ! isset( NewsCMS_Workflow::states()[ $newscms_state ] ) ) {
	$newscms_state = '';
}

// Sub-screens show a back arrow instead of the site name.
$newscms_titles = array(
	'add'     => __( 'Add News', 'reporterdesk' ),
	'edit'    => __( 'Edit News', 'reporterdesk' ),
	'article' => __( 'News', 'reporterdesk' ),
);
$newscms_is_sub = isset( $newscms_titles[ $view ] );
$newscms_back   = 'article' === $view ? NewsCMS_Frontend::url( 'news' ) : wp_get_referer();
if ( ! $newscms_back || false === strpos( $newscms_back, 'nc_view' ) ) {
	$newscms_back = NewsCMS_Frontend::url( 'news' );
}

// The form screens have their own sticky action bar, so the tab bar is hidden there.
$newscms_is_form = in_array( $view, array( 'add', 'edit' ), true );
$newscms_section = in_array( $view, array( 'add', 'edit' ), true ) ? 'add' : ( 'profile' === $view ? 'profile' : 'news' );

$newscms_tabs = array( array( 'news', __( 'My News', 'reporterdesk' ), 'news' ) );
if ( $active ) {
	$newscms_tabs[] = array( 'add', __( 'Add News', 'reporterdesk' ), 'plus' );
}
$newscms_tabs[] = array( 'profile', __( 'Profile', 'reporterdesk' ), 'profile' );

$newscms_flash = NewsCMS_Frontend::flash_message();
?>
<div class="newscms-app newscms-shell<?php echo $newscms_is_form ? ' is-form' : ''; ?>" id="newscms-app">
	<header class="newscms-topbar">
		<div class="newscms-topbar__inner">
			<?php if ( $newscms_is_sub ) : ?>
				<a class="newscms-icon-btn newscms-topbar__back" href="<?php echo esc_url( $newscms_back ); ?>" aria-label="<?php esc_attr_e( 'Back', 'reporterdesk' ); ?>"><?php echo wp_kses( NewsCMS_Frontend::icon( 'back' ), NewsCMS_Frontend::icon_allowed_html() ); ?></a>
				<h1 class="newscms-topbar__title"><?php echo esc_html( $newscms_titles[ $view ] ); ?></h1>
			<?php else : ?>
				<a class="newscms-brand" href="<?php echo esc_url( NewsCMS_Frontend::url( 'news' ) ); ?>">
					<span class="newscms-logo" aria-hidden="true"><?php echo esc_html( mb_strtoupper( mb_substr( get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : 'N', 0, 1 ) ) ); ?></span>
					<span class="newscms-brand__name"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
				</a>
			<?php endif; ?>

			<nav class="newscms-topnav" aria-label="<?php esc_attr_e( 'Reporter menu', 'reporterdesk' ); ?>">
				<?php foreach ( $newscms_tabs as $newscms_tab ) : ?>
					<a class="newscms-topnav__link<?php echo $newscms_section === $newscms_tab[0] ? ' is-current' : ''; ?>" href="<?php echo esc_url( NewsCMS_Frontend::url( $newscms_tab[0] ) ); ?>"<?php echo $newscms_section === $newscms_tab[0] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $newscms_tab[1] ); ?></a>
				<?php endforeach; ?>
			</nav>

			<a class="newscms-avatar-link" href="<?php echo esc_url( NewsCMS_Frontend::url( 'profile' ) ); ?>" aria-label="<?php esc_attr_e( 'Profile', 'reporterdesk' ); ?>">
				<img src="<?php echo esc_url( NewsCMS_Reporters::photo_url( $user->ID, 72 ) ); ?>" alt="" width="34" height="34">
			</a>
		</div>
	</header>

	<main class="newscms-content" id="newscms-content">
		<?php if ( $newscms_flash ) : ?>
			<div class="newscms-alert newscms-alert--success" role="status"><p><?php echo esc_html( $newscms_flash ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! $active ) : ?>
			<div class="newscms-alert newscms-alert--warning" role="alert"><p><?php esc_html_e( 'Your account is inactive. You can see your news but cannot add or edit it.', 'reporterdesk' ); ?></p></div>
		<?php endif; ?>

		<?php
		$newscms_vars = array(
			'user'   => $user,
			'counts' => $counts,
			'state'  => $newscms_state,
			'active' => $active,
		);
		switch ( $view ) {
			case 'add':
			case 'edit':
				NewsCMS_Frontend::print_view( 'news-form.php', $newscms_vars );
				break;
			case 'article':
				NewsCMS_Frontend::print_view( 'article.php', $newscms_vars );
				break;
			case 'profile':
				NewsCMS_Frontend::print_view( 'profile.php', $newscms_vars );
				break;
			default:
				NewsCMS_Frontend::print_view( 'news-list.php', $newscms_vars );
		}
		?>
	</main>

	<?php if ( ! $newscms_is_form ) : ?>
		<nav class="newscms-tabbar" aria-label="<?php esc_attr_e( 'Reporter menu', 'reporterdesk' ); ?>">
			<?php foreach ( $newscms_tabs as $newscms_tab ) : ?>
				<a class="newscms-tabbar__link newscms-tabbar__link--<?php echo esc_attr( $newscms_tab[0] ); ?><?php echo $newscms_section === $newscms_tab[0] ? ' is-current' : ''; ?>" href="<?php echo esc_url( NewsCMS_Frontend::url( $newscms_tab[0] ) ); ?>"<?php echo $newscms_section === $newscms_tab[0] ? ' aria-current="page"' : ''; ?>>
					<span class="newscms-tabbar__icon"><?php echo wp_kses( NewsCMS_Frontend::icon( $newscms_tab[2] ), NewsCMS_Frontend::icon_allowed_html() ); ?></span>
					<span class="newscms-tabbar__label"><?php echo esc_html( $newscms_tab[1] ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
</div>
