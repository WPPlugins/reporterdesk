<?php
/**
 * Reporter-side article operations: validation, saving, uploads and queries.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Submission controller (UI independent, so it can be tested directly).
 */
class NewsCMS_Submissions {

	const EXCERPT_MAX = 500;
	const TAGS_MAX    = 10;

	/**
	 * Allowed image types (extension regex => MIME).
	 *
	 * @var array
	 */
	const IMAGE_MIMES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
	);

	/**
	 * Hook runtime filters.
	 */
	public static function init() {
		add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'upload_prefilter' ) );
		add_filter( 'upload_mimes', array( __CLASS__, 'reporter_upload_mimes' ), 99, 2 );
	}

	/**
	 * Restrict reporters to image MIME types on every upload path.
	 *
	 * @param array            $mimes MIME map.
	 * @param int|WP_User|null $user  User.
	 * @return array
	 */
	public static function reporter_upload_mimes( $mimes, $user = null ) {
		$user_id = $user instanceof WP_User ? $user->ID : ( $user ? (int) $user : get_current_user_id() );
		return NewsCMS_Roles::is_reporter( $user_id ) ? self::IMAGE_MIMES : $mimes;
	}

	/**
	 * Apply ReporterDesk image rules to every reporter upload (media modal, REST, our form).
	 *
	 * @param array $file $_FILES entry.
	 * @return array
	 */
	public static function upload_prefilter( $file ) {
		if ( ! NewsCMS_Roles::is_reporter() ) {
			return $file;
		}
		if ( ! NewsCMS_Reporters::is_active( get_current_user_id() ) ) {
			$file['error'] = __( 'Your reporter account is inactive.', 'reporterdesk' );
			return $file;
		}
		$valid = self::validate_image_file( $file );
		if ( is_wp_error( $valid ) ) {
			$file['error'] = $valid->get_error_message();
		}
		return $file;
	}

	/**
	 * Validate an uploaded image using the file contents, not the client supplied type or name.
	 *
	 * @param array $file Array with tmp_name, name, size, error.
	 * @return true|WP_Error
	 */
	public static function validate_image_file( array $file ) {
		if ( ! empty( $file['error'] ) && UPLOAD_ERR_OK !== $file['error'] ) {
			if ( in_array( $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
				return new WP_Error( 'upload_size', self::size_error_message() );
			}
			return new WP_Error( 'upload_error', __( 'The image could not be uploaded. Please try again.', 'reporterdesk' ) );
		}
		$tmp = $file['tmp_name'] ?? '';
		if ( ! $tmp || ! file_exists( $tmp ) ) {
			return new WP_Error( 'upload_missing', __( 'No image file was received.', 'reporterdesk' ) );
		}

		$size = (int) filesize( $tmp );
		if ( $size <= 0 ) {
			return new WP_Error( 'upload_empty', __( 'The uploaded image is empty.', 'reporterdesk' ) );
		}
		if ( $size > NewsCMS_Settings::max_upload_bytes() ) {
			return new WP_Error( 'upload_size', self::size_error_message() );
		}

		$check = wp_check_filetype_and_ext( $tmp, (string) ( $file['name'] ?? '' ), self::IMAGE_MIMES );
		if ( empty( $check['type'] ) || ! in_array( $check['type'], self::IMAGE_MIMES, true ) ) {
			return new WP_Error( 'upload_type', __( 'Only JPG, PNG, GIF and WebP images are allowed.', 'reporterdesk' ) );
		}

		$info = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $tmp ) : @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $info || empty( $info['mime'] ) || ! in_array( $info['mime'], self::IMAGE_MIMES, true ) || empty( $info[0] ) || empty( $info[1] ) ) {
			return new WP_Error( 'upload_type', __( 'The file is not a valid image.', 'reporterdesk' ) );
		}

		// Reject polyglots: a valid-looking image header followed by script code.
		$contents = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $contents || preg_match( '/<\?(php|=)|<script/i', $contents ) ) {
			return new WP_Error( 'upload_type', __( 'The file is not a valid image.', 'reporterdesk' ) );
		}
		unset( $contents );

		// The image must actually decode (WordPress decodes it anyway to create thumbnails).
		$editor = wp_get_image_editor( $tmp );
		if ( is_wp_error( $editor ) ) {
			return new WP_Error( 'upload_type', __( 'The file is not a valid image.', 'reporterdesk' ) );
		}
		return true;
	}

	/**
	 * Message for oversized uploads.
	 *
	 * @return string
	 */
	private static function size_error_message() {
		return sprintf(
			/* translators: %s: maximum size. */
			__( 'The image is too large. Maximum size is %s.', 'reporterdesk' ),
			size_format( NewsCMS_Settings::max_upload_bytes() )
		);
	}

	/**
	 * Handle an image upload from a $_FILES field for the current reporter.
	 *
	 * @param string $field   $_FILES key.
	 * @param int    $post_id Parent post (0 = unattached).
	 * @return int|WP_Error Attachment ID.
	 */
	public static function handle_upload( $field, $post_id = 0 ) {
		if ( ! NewsCMS_Reporters::can_work() || ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to upload images.', 'reporterdesk' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by the caller.
		if ( empty( $_FILES[ $field ] ) || ! is_array( $_FILES[ $field ] ) ) {
			return new WP_Error( 'upload_missing', __( 'No image file was received.', 'reporterdesk' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified by the caller.
		$file = array(
			'name'     => isset( $_FILES[ $field ]['name'] ) ? sanitize_file_name( wp_unslash( $_FILES[ $field ]['name'] ) ) : '',
			'type'     => '',
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PHP's own temporary upload path; media_handle_upload() moves it with move_uploaded_file().
			'tmp_name' => isset( $_FILES[ $field ]['tmp_name'] ) ? (string) $_FILES[ $field ]['tmp_name'] : '',
			'error'    => isset( $_FILES[ $field ]['error'] ) ? absint( $_FILES[ $field ]['error'] ) : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $_FILES[ $field ]['size'] ) ? absint( $_FILES[ $field ]['size'] ) : 0,
		);
		// phpcs:enable
		$valid = self::validate_image_file( $file );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$_FILES[ $field ] = $file;
		$id               = media_handle_upload(
			$field,
			(int) $post_id,
			array(),
			array(
				'test_form' => false,
				'mimes'     => self::IMAGE_MIMES,
			)
		);
		return is_wp_error( $id ) ? $id : (int) $id;
	}

	/**
	 * Whether an attachment may be used as the featured image by a reporter.
	 *
	 * @param int $attachment_id Attachment.
	 * @param int $user_id       Reporter.
	 * @param int $post_id       Article being edited.
	 * @return bool
	 */
	public static function can_use_attachment( $attachment_id, $user_id, $post_id = 0 ) {
		$attachment_id = (int) $attachment_id;
		$att           = get_post( $attachment_id );
		if ( ! $att || 'attachment' !== $att->post_type || ! wp_attachment_is_image( $attachment_id ) ) {
			return false;
		}
		if ( (int) $att->post_author === (int) $user_id ) {
			return true;
		}
		// The image an editor already set on this article stays usable.
		return $post_id && (int) get_post_thumbnail_id( $post_id ) === $attachment_id;
	}

	/**
	 * Allowed HTML for article content.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$tags = array(
			'p'          => array( 'style' => true ),
			'br'         => array(),
			'h2'         => array( 'style' => true ),
			'h3'         => array( 'style' => true ),
			'h4'         => array( 'style' => true ),
			'strong'     => array(),
			'b'          => array(),
			'em'         => array(),
			'i'          => array(),
			'ul'         => array(),
			'ol'         => array(),
			'li'         => array(),
			'blockquote' => array( 'cite' => true ),
			'a'          => array(
				'href'   => true,
				'title'  => true,
				'target' => true,
				'rel'    => true,
			),
		);
		if ( NewsCMS_Settings::get( 'allow_content_images' ) ) {
			$tags['img']        = array(
				'src'    => true,
				'alt'    => true,
				'width'  => true,
				'height' => true,
				'class'  => true,
			);
			$tags['figure']     = array( 'class' => true );
			$tags['figcaption'] = array();
		}
		/**
		 * Filter the HTML reporters may use in article content.
		 *
		 * @param array $tags wp_kses allowed tags.
		 */
		return apply_filters( 'newscms_allowed_content_html', $tags );
	}

	/**
	 * Sanitize article content.
	 *
	 * @param string $content Raw HTML.
	 * @return string
	 */
	public static function sanitize_content( $content ) {
		// Browsers treat target="_blank" links as rel="noopener", so wp_targeted_link_rel()
		// is no longer needed (it is deprecated since WordPress 6.7).
		return wp_kses( (string) $content, self::allowed_html() );
	}

	/**
	 * States from which a reporter may edit their own article.
	 *
	 * @return string[]
	 */
	public static function reporter_editable_states() {
		$states = array( 'draft', 'rejected' );
		if ( NewsCMS_Settings::get( 'reporter_edit_pending' ) ) {
			$states[] = 'pending';
		}
		if ( NewsCMS_Settings::get( 'reporter_edit_published' ) ) {
			$states[] = 'published';
		}
		return $states;
	}

	/**
	 * Whether the reporter owns a ReporterDesk article.
	 *
	 * @param int $post_id Post ID.
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function owns( $post_id, $user_id ) {
		$post = get_post( (int) $post_id );
		return $post && 'post' === $post->post_type && 'trash' !== $post->post_status
			&& (int) $post->post_author === (int) $user_id && NewsCMS_Workflow::is_managed( $post );
	}

	/**
	 * Whether the reporter may edit the article now.
	 *
	 * @param int $post_id Post ID.
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function can_edit( $post_id, $user_id ) {
		return NewsCMS_Reporters::can_work( $user_id )
			&& self::owns( $post_id, $user_id )
			&& in_array( NewsCMS_Workflow::get_state( $post_id ), self::reporter_editable_states(), true );
	}

	/**
	 * Validate submitted form data.
	 *
	 * @param int    $user_id Reporter.
	 * @param array  $data    Raw (unslashed) data.
	 * @param int    $post_id Existing article or 0.
	 * @param string $intent  'draft' or 'submit'.
	 * @return array|WP_Error Clean data or errors keyed by field.
	 */
	public static function validate( $user_id, array $data, $post_id, $intent ) {
		$errors  = new WP_Error();
		$submit  = 'submit' === $intent;
		$max_len = (int) NewsCMS_Settings::get( 'headline_max_length' );

		$clean = array(
			'title'       => trim( sanitize_text_field( $data['title'] ?? '' ) ),
			'content'     => self::sanitize_content( $data['content'] ?? '' ),
			'excerpt'     => sanitize_textarea_field( $data['excerpt'] ?? '' ),
			'category'    => absint( $data['category'] ?? 0 ),
			'tags'        => array(),
			'featured_id' => absint( $data['featured_id'] ?? 0 ),
		);

		if ( '' === $clean['title'] ) {
			$errors->add( 'title', __( 'Headline is required.', 'reporterdesk' ) );
		} elseif ( mb_strlen( $clean['title'] ) > $max_len ) {
			/* translators: %d: max characters. */
			$errors->add( 'title', sprintf( __( 'Headline must be %d characters or fewer.', 'reporterdesk' ), $max_len ) );
		}

		if ( $submit && '' === trim( wp_strip_all_tags( $clean['content'] ) ) ) {
			$errors->add( 'content', __( 'News content is required.', 'reporterdesk' ) );
		}

		if ( mb_strlen( $clean['excerpt'] ) > self::EXCERPT_MAX ) {
			/* translators: %d: max characters. */
			$errors->add( 'excerpt', sprintf( __( 'Summary must be %d characters or fewer.', 'reporterdesk' ), self::EXCERPT_MAX ) );
		}

		// The category is optional: without one the article goes to the WordPress default category.
		if ( $clean['category'] && ! NewsCMS_Reporters::can_use_category( $user_id, $clean['category'] ) ) {
			$errors->add( 'category', __( 'You are not allowed to use the selected category.', 'reporterdesk' ) );
		}

		if ( NewsCMS_Settings::get( 'enable_tags' ) && ! empty( $data['tags'] ) ) {
			$tags = array_filter( array_map( 'trim', explode( ',', sanitize_text_field( $data['tags'] ) ) ) );
			$tags = array_values( array_unique( $tags ) );
			if ( count( $tags ) > self::TAGS_MAX ) {
				/* translators: %d: max tags. */
				$errors->add( 'tags', sprintf( __( 'Use at most %d tags.', 'reporterdesk' ), self::TAGS_MAX ) );
			}
			foreach ( $tags as $tag ) {
				if ( mb_strlen( $tag ) > 40 ) {
					$errors->add( 'tags', __( 'Each tag must be 40 characters or fewer.', 'reporterdesk' ) );
					break;
				}
			}
			$clean['tags'] = array_slice( $tags, 0, self::TAGS_MAX );
		}

		if ( $clean['featured_id'] && ! self::can_use_attachment( $clean['featured_id'], $user_id, $post_id ) ) {
			$errors->add( 'featured_image', __( 'The selected image cannot be used.', 'reporterdesk' ) );
			$clean['featured_id'] = 0;
		}
		if ( $submit && ! $clean['featured_id'] && NewsCMS_Settings::get( 'require_featured_image' ) ) {
			$errors->add( 'featured_image', __( 'A featured image is required.', 'reporterdesk' ) );
		}

		return $errors->has_errors() ? $errors : $clean;
	}

	/**
	 * Create or update a reporter's article. The reporter produces a draft or
	 * a pending submission, or a published article when an editor has set the
	 * reporter to publish directly; author and status are decided here on the
	 * server, never taken from the request.
	 *
	 * @param int    $user_id Reporter.
	 * @param array  $data    Raw (unslashed) form data.
	 * @param int    $post_id Existing article or 0.
	 * @param string $intent  'draft' or 'submit'.
	 * @return int|WP_Error Post ID.
	 */
	public static function save( $user_id, array $data, $post_id = 0, $intent = 'draft' ) {
		$user_id = (int) $user_id;
		$post_id = (int) $post_id;
		$intent  = 'submit' === $intent ? 'submit' : 'draft';

		if ( ! NewsCMS_Reporters::can_work( $user_id ) ) {
			return new WP_Error( 'forbidden', __( 'Your account is not allowed to submit news.', 'reporterdesk' ) );
		}

		$from = '';
		if ( $post_id ) {
			if ( ! self::owns( $post_id, $user_id ) ) {
				return new WP_Error( 'forbidden', __( 'You cannot edit this article.', 'reporterdesk' ) );
			}
			if ( ! self::can_edit( $post_id, $user_id ) ) {
				return new WP_Error( 'locked', __( 'This article can no longer be edited.', 'reporterdesk' ) );
			}
			$from = NewsCMS_Workflow::get_state( $post_id );
			if ( 'published' === $from && 'draft' === $intent ) {
				return new WP_Error( 'locked', __( 'Published articles can only be resubmitted for review.', 'reporterdesk' ) );
			}
		}

		$clean = self::validate( $user_id, $data, $post_id, $intent );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$direct = 'submit' === $intent && NewsCMS_Reporters::publishes_directly( $user_id );
		if ( $direct ) {
			$to_state = 'published';
			$status   = 'publish';
		} elseif ( 'submit' === $intent ) {
			$to_state = 'pending';
			$status   = 'pending';
		} else {
			$to_state = 'rejected' === $from ? 'rejected' : 'draft';
			$status   = 'draft';
		}

		$postarr = array(
			'post_type'    => 'post',
			'post_title'   => $clean['title'],
			'post_content' => $clean['content'],
			'post_excerpt' => $clean['excerpt'],
			'post_status'  => $status,
		);

		NewsCMS_Workflow::$applying      = true;
		NewsCMS_Workflow::$allow_publish = $direct;
		if ( $post_id ) {
			$postarr['ID'] = $post_id;
			// Let WordPress assign the publication date when a never-published article goes live.
			if ( $direct && '0000-00-00 00:00:00' === get_post( $post_id )->post_date_gmt ) {
				$postarr['post_date']     = current_time( 'mysql' );
				$postarr['post_date_gmt'] = current_time( 'mysql', true );
			}
			$result = wp_update_post( wp_slash( $postarr ), true );
		} else {
			$postarr['post_author']    = $user_id;
			$postarr['comment_status'] = get_default_comment_status( 'post' );
			$result                    = wp_insert_post( wp_slash( $postarr ), true );
		}
		NewsCMS_Workflow::$applying      = false;
		NewsCMS_Workflow::$allow_publish = false;

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$post_id = (int) $result;

		wp_set_post_categories( $post_id, array( $clean['category'] ? $clean['category'] : (int) get_option( 'default_category' ) ) );
		if ( NewsCMS_Settings::get( 'enable_tags' ) ) {
			wp_set_post_tags( $post_id, $clean['tags'] );
		}

		if ( $clean['featured_id'] ) {
			set_post_thumbnail( $post_id, $clean['featured_id'] );
			$att = get_post( $clean['featured_id'] );
			if ( $att && ! $att->post_parent && (int) $att->post_author === $user_id ) {
				wp_update_post( array( 'ID' => $att->ID, 'post_parent' => $post_id ) );
			}
		} else {
			delete_post_thumbnail( $post_id );
		}

		update_post_meta( $post_id, NewsCMS_Workflow::META_STATE, $to_state );

		if ( 'submit' === $intent ) {
			if ( ! get_post_meta( $post_id, NewsCMS_Workflow::META_SUBMITTED_AT, true ) ) {
				update_post_meta( $post_id, NewsCMS_Workflow::META_SUBMITTED_AT, current_time( 'mysql', true ) );
			}
			update_post_meta( $post_id, '_newscms_last_submitted_at', current_time( 'mysql', true ) );
			if ( $direct ) {
				$action = 'published';
			} else {
				$action = in_array( $from, array( 'rejected', 'published' ), true ) ? 'resubmitted' : 'submitted';
			}
		} elseif ( '' === $from ) {
			$action = 'created';
		} elseif ( 'pending' === $from ) {
			$action = 'withdrawn';
		} else {
			$action = 'saved';
		}

		// Avoid flooding the log with identical "saved" rows.
		if ( 'saved' !== $action || self::last_action( $post_id ) !== 'saved' ) {
			NewsCMS_Workflow::record( $post_id, $action, $from, $to_state );
		}

		return $post_id;
	}

	/**
	 * Validate the ReporterDesk edit form (used by editors and chief editors).
	 *
	 * @param array $data Raw (unslashed) data: title, content, excerpt, category, tags, featured_id.
	 * @return array|WP_Error Clean data.
	 */
	private static function editor_clean( array $data ) {
		$errors  = new WP_Error();
		$max_len = (int) NewsCMS_Settings::get( 'headline_max_length' );
		$clean   = array(
			'title'   => trim( sanitize_text_field( $data['title'] ?? '' ) ),
			'content' => wp_kses_post( (string) ( $data['content'] ?? '' ) ),
			'excerpt' => sanitize_textarea_field( $data['excerpt'] ?? '' ),
			'cat'     => absint( $data['category'] ?? 0 ),
			'photo'   => absint( $data['featured_id'] ?? 0 ),
			'tags'    => array(),
		);

		if ( '' === $clean['title'] ) {
			$errors->add( 'title', __( 'Headline is required.', 'reporterdesk' ) );
		} elseif ( mb_strlen( $clean['title'] ) > $max_len ) {
			/* translators: %d: max characters. */
			$errors->add( 'title', sprintf( __( 'Headline must be %d characters or fewer.', 'reporterdesk' ), $max_len ) );
		}
		if ( mb_strlen( $clean['excerpt'] ) > self::EXCERPT_MAX ) {
			/* translators: %d: max characters. */
			$errors->add( 'excerpt', sprintf( __( 'Summary must be %d characters or fewer.', 'reporterdesk' ), self::EXCERPT_MAX ) );
		}
		if ( $clean['cat'] && ! term_exists( $clean['cat'], 'category' ) ) {
			$errors->add( 'category', __( 'That category does not exist.', 'reporterdesk' ) );
		}
		if ( $clean['photo'] && ! wp_attachment_is_image( $clean['photo'] ) ) {
			$errors->add( 'featured_image', __( 'The selected photo cannot be used.', 'reporterdesk' ) );
		}
		if ( ! empty( $data['tags'] ) ) {
			$clean['tags'] = array_slice( array_values( array_unique( array_filter( array_map( 'trim', explode( ',', sanitize_text_field( $data['tags'] ) ) ) ) ) ), 0, self::TAGS_MAX );
		}
		return $errors->has_errors() ? $errors : $clean;
	}

	/**
	 * Apply category, tags and photo from clean editor data.
	 *
	 * @param int   $post_id Post.
	 * @param array $clean   Output of editor_clean().
	 */
	private static function editor_apply_terms( $post_id, array $clean ) {
		wp_set_post_categories( $post_id, array( $clean['cat'] ? $clean['cat'] : (int) get_option( 'default_category' ) ) );
		wp_set_post_tags( $post_id, $clean['tags'] );
		if ( $clean['photo'] ) {
			set_post_thumbnail( $post_id, $clean['photo'] );
		} else {
			delete_post_thumbnail( $post_id );
		}
	}

	/**
	 * Save an editor's changes to a news item from the ReporterDesk edit screen.
	 * The workflow status is left as it is; only the content changes.
	 *
	 * @param int   $post_id News item.
	 * @param array $data    Raw (unslashed) data: title, content, excerpt, category, tags, featured_id.
	 * @return true|WP_Error
	 */
	public static function editor_update( $post_id, array $data ) {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );
		if ( ! $post || ! NewsCMS_Workflow::is_managed( $post ) || 'trash' === $post->post_status ) {
			return new WP_Error( 'not_found', __( 'News not found.', 'reporterdesk' ) );
		}
		if ( ! current_user_can( NewsCMS_Roles::CAP_REVIEW ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to edit this news.', 'reporterdesk' ) );
		}
		$clean = self::editor_clean( $data );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$result = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_title'   => $clean['title'],
					'post_content' => $clean['content'],
					'post_excerpt' => $clean['excerpt'],
				)
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::editor_apply_terms( $post_id, $clean );

		$state = NewsCMS_Workflow::get_state( $post_id );
		NewsCMS_Workflow::record( $post_id, 'edited', $state, $state );
		return true;
	}

	/**
	 * A chief editor or editor writes news themselves from ReporterDesk.
	 *
	 * @param array $data    Raw (unslashed) form data, as for editor_update().
	 * @param bool  $publish Publish straight away (true) or keep it as a draft.
	 * @return int|WP_Error New post ID.
	 */
	public static function editor_create( array $data, $publish ) {
		if ( ! current_user_can( NewsCMS_Roles::CAP_REVIEW ) || ! current_user_can( 'edit_posts' ) || ( $publish && ! current_user_can( 'publish_posts' ) ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to add news.', 'reporterdesk' ) );
		}
		$clean = self::editor_clean( $data );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => 'post',
					'post_status'    => 'draft',
					'post_author'    => get_current_user_id(),
					'post_title'     => $clean['title'],
					'post_content'   => $clean['content'],
					'post_excerpt'   => $clean['excerpt'],
					'comment_status' => get_default_comment_status( 'post' ),
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		self::editor_apply_terms( $post_id, $clean );
		update_post_meta( $post_id, NewsCMS_Workflow::META_STATE, 'draft' );
		NewsCMS_Workflow::record( $post_id, 'created', '', 'draft' );

		if ( $publish ) {
			$published = self::editor_publish( $post_id );
			if ( is_wp_error( $published ) ) {
				return $published;
			}
		}
		return (int) $post_id;
	}

	/**
	 * Publish a news item from the ReporterDesk edit screen: the editor's own draft,
	 * or any news the workflow allows to be published.
	 *
	 * @param int $post_id Post.
	 * @return true|WP_Error
	 */
	public static function editor_publish( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( $post && 'draft' === NewsCMS_Workflow::get_state( $post->ID ) && (int) $post->post_author === get_current_user_id() ) {
			if ( ! current_user_can( NewsCMS_Roles::CAP_REVIEW ) || ! current_user_can( 'publish_post', $post->ID ) ) {
				return new WP_Error( 'forbidden', __( 'You are not allowed to publish this news.', 'reporterdesk' ) );
			}
			return NewsCMS_Workflow::set_state( $post->ID, 'published', 'publish', 'published' );
		}
		return NewsCMS_Workflow::apply( (int) $post_id, 'publish' );
	}

	/**
	 * Most recent audit action for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function last_action( $post_id ) {
		$rows = NewsCMS_Audit_Log::for_object( $post_id, 'post', 1 );
		return $rows ? $rows[0]->action : '';
	}

	/**
	 * Query the reporter's own articles.
	 *
	 * @param int   $user_id Reporter.
	 * @param array $args    state, search, paged, per_page.
	 * @return WP_Query
	 */
	public static function query( $user_id, array $args = array() ) {
		$args  = wp_parse_args(
			$args,
			array(
				'state'    => '',
				'search'   => '',
				'paged'    => 1,
				'per_page' => 10,
			)
		);
		$query = array(
			'post_type'           => 'post',
			'author'              => (int) $user_id,
			'post_status'         => array( 'draft', 'pending', 'publish', 'future', 'private' ),
			'posts_per_page'      => max( 1, min( 50, (int) $args['per_page'] ) ),
			'paged'               => max( 1, (int) $args['paged'] ),
			'orderby'             => 'modified',
			'order'               => 'DESC',
			'ignore_sticky_posts' => true,
			'suppress_filters'    => false,
			'meta_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => NewsCMS_Workflow::META_STATE,
					'compare' => 'EXISTS',
				),
			),
		);
		if ( $args['state'] && isset( NewsCMS_Workflow::states()[ $args['state'] ] ) ) {
			// For reporters "Pending Review" covers everything awaiting the editors, including approved-but-unpublished.
			$states              = 'pending' === $args['state'] ? array( 'pending', 'approved' ) : array( $args['state'] );
			$query['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => NewsCMS_Workflow::META_STATE,
					'value'   => $states,
					'compare' => 'IN',
				),
			);
		}
		if ( '' !== $args['search'] ) {
			$query['s']              = $args['search'];
			$query['search_columns'] = array( 'post_title' );
		}
		return new WP_Query( $query );
	}

	/**
	 * Issue a single-use token that prevents duplicate form submissions.
	 *
	 * @param int $user_id User.
	 * @return string
	 */
	public static function issue_form_token( $user_id ) {
		$token = wp_generate_password( 20, false );
		set_transient( 'newscms_ft_' . md5( $user_id . '|' . $token ), 1, 6 * HOUR_IN_SECONDS );
		return $token;
	}

	/**
	 * Consume a form token. Returns false if it was already used or is unknown.
	 *
	 * @param int    $user_id User.
	 * @param string $token   Token.
	 * @return bool
	 */
	public static function consume_form_token( $user_id, $token ) {
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
		if ( '' === $token ) {
			return false;
		}
		$key = 'newscms_ft_' . md5( $user_id . '|' . $token );
		if ( ! get_transient( $key ) ) {
			return false;
		}
		delete_transient( $key );
		return true;
	}
}
