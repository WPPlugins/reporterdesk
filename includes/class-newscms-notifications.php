<?php
/**
 * Email notifications using wp_mail().
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends workflow emails. Delivery is never assumed: failures are recorded
 * and surfaced on the News Submissions screen.
 */
class NewsCMS_Notifications {

	const FAILURE_OPTION = 'newscms_mail_failure';

	/**
	 * Hook workflow events.
	 */
	public static function init() {
		add_action( 'newscms_state_changed', array( __CLASS__, 'on_state_changed' ), 10, 5 );
		add_action( 'newscms_reporter_created', array( __CLASS__, 'on_reporter_created' ) );
	}

	/**
	 * Send emails for a state change.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $from    Previous state.
	 * @param string $to      New state.
	 * @param string $note    Feedback.
	 * @param string $action  Audit action.
	 */
	public static function on_state_changed( $post_id, $from, $to, $note, $action ) {
		$post = get_post( $post_id );
		if ( ! $post || $from === $to ) {
			return;
		}
		// Guard against duplicate sends from repeated or concurrent requests.
		$lock = 'newscms_mail_' . $post_id . '_' . $to;
		if ( get_transient( $lock ) ) {
			return;
		}
		set_transient( $lock, 1, MINUTE_IN_SECONDS );

		$author  = get_userdata( (int) $post->post_author );
		$title   = wp_strip_all_tags( get_the_title( $post ) );
		$dash    = NewsCMS_Settings::dashboard_url( array( 'nc_view' => 'article', 'nc_id' => $post_id ) );
		$is_rep  = $author && NewsCMS_Reporters::is_reporter_account( $author->ID );

		switch ( $to ) {
			case 'pending':
				if ( ! NewsCMS_Settings::get( 'notify_editors_on_submit' ) ) {
					return;
				}
				$review = admin_url( 'admin.php?page=newscms&action=review&post=' . $post_id );
				$body   = sprintf(
					/* translators: 1: reporter name, 2: headline, 3: review URL. */
					__( "%1\$s submitted an article for review:\n\n%2\$s\n\nReview it here:\n%3\$s", 'reporterdesk' ),
					$author ? $author->display_name : __( 'A reporter', 'reporterdesk' ),
					$title,
					$review
				);
				/* translators: %s: headline. */
				self::send( self::editor_recipients(), sprintf( __( 'New submission: %s', 'reporterdesk' ), $title ), $body );
				return;

			case 'rejected':
				if ( ! $is_rep || ! NewsCMS_Settings::get( 'notify_reporter_on_reject' ) ) {
					return;
				}
				$body = sprintf(
					/* translators: 1: name, 2: headline, 3: feedback, 4: URL. */
					__( "Hello %1\$s,\n\nYour article \"%2\$s\" needs changes before it can be published.\n\nEditor feedback:\n%3\$s\n\nEdit and resubmit it here:\n%4\$s", 'reporterdesk' ),
					$author->display_name,
					$title,
					$note,
					$dash
				);
				/* translators: %s: headline. */
				self::send( $author->user_email, sprintf( __( 'Changes requested: %s', 'reporterdesk' ), $title ), $body );
				return;

			case 'published':
				// Published by the reporter themselves: only possible with direct publishing.
				if ( $is_rep && (int) $author->ID === get_current_user_id() && NewsCMS_Settings::get( 'notify_editors_on_direct' ) ) {
					$body = sprintf(
						/* translators: 1: reporter name, 2: headline, 3: article URL, 4: edit URL. */
						__( "%1\$s published an article directly, without review:\n\n%2\$s\n%3\$s\n\nReview it here:\n%4\$s", 'reporterdesk' ),
						$author->display_name,
						$title,
						get_permalink( $post_id ),
						admin_url( 'admin.php?page=newscms&action=review&post=' . $post_id )
					);
					/* translators: %s: headline. */
					self::send( self::editor_recipients(), sprintf( __( 'Published without review: %s', 'reporterdesk' ), $title ), $body );
				}
				if ( ! $is_rep || ! NewsCMS_Settings::get( 'notify_reporter_on_publish' ) ) {
					return;
				}
				$body = sprintf(
					/* translators: 1: name, 2: headline, 3: URL. */
					__( "Hello %1\$s,\n\nYour article \"%2\$s\" is now live:\n%3\$s", 'reporterdesk' ),
					$author->display_name,
					$title,
					get_permalink( $post_id )
				);
				/* translators: %s: headline. */
				self::send( $author->user_email, sprintf( __( 'Article published: %s', 'reporterdesk' ), $title ), $body );
				return;
		}
	}

	/**
	 * Send the account setup email for new reporters.
	 *
	 * @param int $user_id User ID.
	 */
	public static function on_reporter_created( $user_id ) {
		if ( NewsCMS_Settings::get( 'notify_new_reporter' ) ) {
			NewsCMS_Reporters::send_password_link( $user_id, true );
		}
	}

	/**
	 * Password setup / reset email.
	 *
	 * @param WP_User $user   User.
	 * @param string  $url    Reset URL.
	 * @param bool    $is_new New account.
	 * @return bool
	 */
	public static function send_password_setup( WP_User $user, $url, $is_new ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( $is_new ) {
			/* translators: %s: site name. */
			$subject = sprintf( __( 'Your reporter account on %s', 'reporterdesk' ), $site );
			$body    = sprintf(
				/* translators: 1: name, 2: site, 3: username, 4: set password URL, 5: login URL. */
				__( "Hello %1\$s,\n\nA reporter account has been created for you on %2\$s.\n\nUsername: %3\$s\n\nSet your password using this secure link:\n%4\$s\n\nAfterwards, sign in to your newsroom dashboard here:\n%5\$s", 'reporterdesk' ),
				$user->display_name,
				$site,
				$user->user_login,
				$url,
				NewsCMS_Settings::login_url()
			);
		} else {
			/* translators: %s: site name. */
			$subject = sprintf( __( 'Reset your password on %s', 'reporterdesk' ), $site );
			$body    = sprintf(
				/* translators: 1: name, 2: reset URL, 3: login URL. */
				__( "Hello %1\$s,\n\nAn administrator requested a password reset for your reporter account.\n\nChoose a new password using this secure link:\n%2\$s\n\nThen sign in here:\n%3\$s", 'reporterdesk' ),
				$user->display_name,
				$url,
				NewsCMS_Settings::login_url()
			);
		}
		return self::send( $user->user_email, $subject, $body );
	}

	/**
	 * Recipients for editorial notifications.
	 *
	 * @return string[]
	 */
	public static function editor_recipients() {
		$configured = array_filter( array_map( 'trim', explode( ',', (string) NewsCMS_Settings::get( 'editorial_emails' ) ) ) );
		if ( $configured ) {
			return $configured;
		}
		$emails = get_users(
			array(
				'capability' => NewsCMS_Roles::CAP_REVIEW,
				'number'     => 50,
				'fields'     => array( 'user_email' ),
			)
		);
		$emails = wp_list_pluck( $emails, 'user_email' );
		return $emails ? array_values( array_unique( $emails ) ) : array( get_option( 'admin_email' ) );
	}

	/**
	 * Send an email and record failures.
	 *
	 * @param string|string[] $to      Recipients.
	 * @param string          $subject Subject.
	 * @param string          $body    Plain text body.
	 * @return bool
	 */
	public static function send( $to, $subject, $body ) {
		$to = array_filter( (array) $to, 'is_email' );
		if ( ! $to ) {
			return false;
		}
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = '[' . $site . '] ' . $subject;

		/**
		 * Filter a ReporterDesk email before sending.
		 *
		 * @param array $mail to, subject, body.
		 */
		$mail = apply_filters( 'newscms_email', array( 'to' => $to, 'subject' => $subject, 'body' => $body ) );
		$sent = (bool) wp_mail( $mail['to'], $mail['subject'], $mail['body'] );

		if ( ! $sent ) {
			update_option(
				self::FAILURE_OPTION,
				array(
					'time'    => time(),
					'subject' => $mail['subject'],
				),
				false
			);
		}
		return $sent;
	}
}
