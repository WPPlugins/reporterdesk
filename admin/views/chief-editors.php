<?php
/**
 * Chief Editors: who they are, and giving or taking away the role. Administrators only.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

$newscms_chiefs     = get_users( array( 'role' => NewsCMS_Roles::CHIEF, 'orderby' => 'display_name' ) );
$newscms_candidates = get_users(
	array(
		'role__not_in' => array( 'administrator', NewsCMS_Roles::ROLE, NewsCMS_Roles::CHIEF ),
		'orderby'      => 'display_name',
		'number'       => 500,
		'fields'       => array( 'ID', 'display_name', 'user_email' ),
	)
);
$newscms_chief_ids  = wp_list_pluck( $newscms_chiefs, 'ID' );
// Their own news that is live (by author), and reporters' news they published (from the history).
$newscms_written    = $newscms_chief_ids ? array_map( 'intval', count_many_users_posts( $newscms_chief_ids, 'post', true ) ) : array();
$newscms_published  = NewsCMS_Audit_Log::count_by_actor( $newscms_chief_ids, 'published', true );
$newscms_counts     = NewsCMS_Workflow::global_counts();
$newscms_reporters  = NewsCMS_Reporters::totals();
$newscms_cards      = array(
	array( 'all', 'businessperson', count( $newscms_chiefs ), __( 'Chief editors', 'reporterdesk' ), '#newscms-chiefs' ),
	array( 'pending', 'clock', $newscms_counts['pending'], __( 'News waiting to be published', 'reporterdesk' ), add_query_arg( 'state', 'pending', admin_url( 'admin.php?page=newscms' ) ) ),
	array( 'active', 'groups', $newscms_reporters['active'], __( 'Active reporters', 'reporterdesk' ), admin_url( 'admin.php?page=newscms-reporters&status=active' ) ),
);
?>
<div class="newscms-page-head">
	<div>
		<h1 class="newscms-page-title"><?php esc_html_e( 'Chief Editors', 'reporterdesk' ); ?></h1>
		<p class="newscms-page-sub"><?php esc_html_e( 'Chief editors publish news and manage reporters. In wp-admin they see only ReporterDesk; they cannot change settings or other users.', 'reporterdesk' ); ?></p>
	</div>
	<a class="button button-primary button-hero newscms-head-btn" href="#newscms-add-chief"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Add Chief Editor', 'reporterdesk' ); ?></a>
</div>
<hr class="wp-header-end">

<nav class="newscms-filter-cards newscms-filter-cards--auto" aria-label="<?php esc_attr_e( 'Summary', 'reporterdesk' ); ?>">
	<?php foreach ( $newscms_cards as $newscms_card ) : ?>
		<a class="newscms-filter-card newscms-filter-card--<?php echo esc_attr( $newscms_card[0] ); ?>" href="<?php echo esc_url( $newscms_card[4] ); ?>">
			<span class="newscms-filter-card__icon dashicons dashicons-<?php echo esc_attr( $newscms_card[1] ); ?>" aria-hidden="true"></span>
			<span class="newscms-filter-card__value"><?php echo esc_html( number_format_i18n( $newscms_card[2] ) ); ?></span>
			<span class="newscms-filter-card__label"><?php echo esc_html( $newscms_card[3] ); ?></span>
		</a>
	<?php endforeach; ?>
</nav>

<div class="newscms-card newscms-chiefs" id="newscms-chiefs">
	<?php if ( $newscms_chiefs ) : ?>
		<table class="widefat newscms-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Chief editor', 'reporterdesk' ); ?></th>
					<th scope="col" class="column-published"><?php esc_html_e( 'News', 'reporterdesk' ); ?></th>
					<th scope="col" class="column-since"><?php esc_html_e( 'Member since', 'reporterdesk' ); ?></th>
					<th scope="col" class="column-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'reporterdesk' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $newscms_chiefs as $newscms_chief ) : ?>
					<?php $newscms_ts = strtotime( $newscms_chief->user_registered . ' UTC' ); ?>
					<tr>
						<td class="column-name">
							<div class="newscms-person">
								<span class="newscms-person__photo"><img class="newscms-avatar" src="<?php echo esc_url( NewsCMS_Reporters::photo_url( $newscms_chief->ID, 88 ) ); ?>" alt="" width="44" height="44"></span>
								<div class="newscms-person__text">
									<a class="newscms-person__name" href="<?php echo esc_url( NewsCMS_Admin::chief_edit_url( $newscms_chief->ID ) ); ?>"><?php echo esc_html( $newscms_chief->display_name ); ?></a>
									<span class="newscms-label-tag"><?php echo esc_html( NewsCMS_Reporter_Box::label_of( $newscms_chief->ID ) ); ?></span>
									<span class="newscms-person__meta"><?php echo esc_html( $newscms_chief->user_email ); ?></span>
								</div>
							</div>
						</td>
						<td class="column-published" data-label="<?php esc_attr_e( 'News', 'reporterdesk' ); ?>">
							<span>
								<?php $newscms_own = $newscms_written[ $newscms_chief->ID ] ?? 0; ?>
								<?php if ( $newscms_own ) : ?>
									<span class="newscms-pill newscms-status--published"><?php echo esc_html( sprintf( /* translators: %s: number of news. */ _n( '%s live news', '%s live news', $newscms_own, 'reporterdesk' ), number_format_i18n( $newscms_own ) ) ); ?></span>
								<?php else : ?>
									<span class="newscms-muted"><?php esc_html_e( 'No news yet', 'reporterdesk' ); ?></span>
								<?php endif; ?>
								<?php if ( $newscms_published[ $newscms_chief->ID ] ) : ?>
									<span class="newscms-muted newscms-block">
										<?php
										/* translators: %s: number of news. */
										echo esc_html( sprintf( _n( 'Published %s reporter news', 'Published %s reporter news', $newscms_published[ $newscms_chief->ID ], 'reporterdesk' ), number_format_i18n( $newscms_published[ $newscms_chief->ID ] ) ) );
										?>
									</span>
								<?php endif; ?>
							</span>
						</td>
						<td class="column-since" data-label="<?php esc_attr_e( 'Member since', 'reporterdesk' ); ?>">
							<span><?php echo esc_html( wp_date( get_option( 'date_format' ), $newscms_ts ) ); ?>
							<span class="newscms-muted newscms-block"><?php echo esc_html( sprintf( /* translators: %s: human time difference. */ __( '%s ago', 'reporterdesk' ), human_time_diff( $newscms_ts ) ) ); ?></span></span>
						</td>
						<td class="column-actions">
							<div class="newscms-row-buttons">
								<a class="button" href="<?php echo esc_url( NewsCMS_Admin::chief_edit_url( $newscms_chief->ID ) ); ?>"><?php esc_html_e( 'Edit', 'reporterdesk' ); ?></a>
								<details class="newscms-menu">
									<summary class="button"><?php esc_html_e( 'More', 'reporterdesk' ); ?> <span aria-hidden="true">▾</span></summary>
									<div class="newscms-menu__panel">
										<a class="is-danger" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=newscms_chief_editor&mode=remove&user=' . $newscms_chief->ID ), 'newscms_chief_editor' ) ); ?>" data-newscms-confirm="<?php esc_attr_e( 'Remove the Chief Editor role? This person becomes a Subscriber and can no longer open ReporterDesk.', 'reporterdesk' ); ?>"><?php esc_html_e( 'Remove role', 'reporterdesk' ); ?></a>
									</div>
								</details>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php else : ?>
		<div class="newscms-empty-state">
			<span class="dashicons dashicons-businessperson" aria-hidden="true"></span>
			<p><strong><?php esc_html_e( 'No chief editors yet', 'reporterdesk' ); ?></strong><?php esc_html_e( 'Add one below to let someone publish news without giving them full admin access.', 'reporterdesk' ); ?></p>
		</div>
	<?php endif; ?>
</div>

<div class="newscms-card newscms-add-chief" id="newscms-add-chief">
	<div class="newscms-add-chief__head">
		<span class="newscms-filter-card__icon dashicons dashicons-plus-alt2" aria-hidden="true"></span>
		<div>
			<h2><?php esc_html_e( 'Add a Chief Editor', 'reporterdesk' ); ?></h2>
			<p class="newscms-muted"><?php esc_html_e( 'Choose an existing user. Their current role is replaced by Chief Editor. Administrators and reporters are not listed.', 'reporterdesk' ); ?></p>
		</div>
	</div>
	<?php if ( $newscms_candidates ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="newscms-chief-form">
			<input type="hidden" name="action" value="newscms_chief_editor">
			<input type="hidden" name="mode" value="add">
			<?php wp_nonce_field( 'newscms_chief_editor' ); ?>
			<label for="newscms-chief-user" class="screen-reader-text"><?php esc_html_e( 'User', 'reporterdesk' ); ?></label>
			<select id="newscms-chief-user" name="user" class="newscms-toolbar__select" required>
				<option value=""><?php esc_html_e( 'Choose a user…', 'reporterdesk' ); ?></option>
				<?php foreach ( $newscms_candidates as $newscms_candidate ) : ?>
					<option value="<?php echo esc_attr( $newscms_candidate->ID ); ?>"><?php echo esc_html( $newscms_candidate->display_name . ' (' . $newscms_candidate->user_email . ')' ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Make Chief Editor', 'reporterdesk' ); ?></button>
		</form>
	<?php else : ?>
		<p class="newscms-add-chief__empty"><?php esc_html_e( 'There are no other users to choose from.', 'reporterdesk' ); ?></p>
	<?php endif; ?>
	<?php if ( current_user_can( 'create_users' ) ) : ?>
		<p class="newscms-add-chief__new">
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: link to the Add New User screen. */
					__( 'Someone new? <a href="%s">Create a user account</a> with the role "Chief Editor".', 'reporterdesk' ),
					esc_url( admin_url( 'user-new.php' ) )
				),
				array( 'a' => array( 'href' => array() ) )
			);
			?>
		</p>
	<?php endif; ?>
</div>
