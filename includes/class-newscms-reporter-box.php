<?php
/**
 * Reporter box: the photo, name and label of the reporter (or chief editor)
 * at the end of their news.
 *
 * It is appended through the_content, which classic and block themes both run
 * for the post body, so it appears in every theme without template changes.
 * The [newscms_reporter_box] shortcode places it manually instead.
 *
 * @package NewsCMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reporter box rendering.
 */
class NewsCMS_Reporter_Box {

	const SHORTCODE = 'newscms_reporter_box';

	/**
	 * Photo sizes in pixels.
	 *
	 * @var array
	 */
	const SIZES = array(
		'small'  => 48,
		'medium' => 72,
		'large'  => 96,
	);

	/**
	 * Hook WordPress.
	 */
	public static function init() {
		// After wpautop / shortcodes (priority 10-11) so the markup is left alone.
		add_filter( 'the_content', array( __CLASS__, 'append' ), 99 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Reporter or chief editor who wrote a post, or 0 for anyone else.
	 *
	 * @param int|WP_Post $post Post.
	 * @return int
	 */
	public static function reporter_of( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'post' !== $post->post_type ) {
			return 0;
		}
		$author = (int) $post->post_author;
		return NewsCMS_Reporters::is_reporter_account( $author ) || NewsCMS_Roles::is_chief_editor( $author ) ? $author : 0;
	}

	/**
	 * Label shown under the name: the label an administrator set, or
	 * "Chief Editor" for chief editors who have none.
	 *
	 * @param int $user_id User.
	 * @return string
	 */
	public static function label_of( $user_id ) {
		$label = NewsCMS_Reporters::label( $user_id );
		if ( '' === $label && NewsCMS_Roles::is_chief_editor( $user_id ) ) {
			$label = __( 'Chief Editor', 'reporterdesk' );
		}
		return $label;
	}

	/**
	 * Whether the current request is the single view of a reporter's published news.
	 *
	 * @return bool
	 */
	private static function is_reporter_news_page() {
		return is_singular( 'post' ) && self::reporter_of( get_queried_object_id() ) > 0;
	}

	/**
	 * Load the stylesheet only where a box can appear.
	 */
	public static function enqueue() {
		if ( NewsCMS_Settings::get( 'rbox_enabled' ) && self::is_reporter_news_page() ) {
			self::enqueue_style();
		}
	}

	/**
	 * Enqueue the box stylesheet (also used by the settings preview).
	 */
	public static function enqueue_style() {
		wp_enqueue_style( 'newscms-reporter-box', NEWSCMS_URL . 'frontend/assets/css/reporter-box.css', array(), newscms_asset_version( 'frontend/assets/css/reporter-box.css' ) );
	}

	/**
	 * Append the box to the main post's content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function append( $content ) {
		if ( ! NewsCMS_Settings::get( 'rbox_enabled' ) || is_admin() || is_feed() || doing_action( 'wp_head' ) || ! is_main_query() ) {
			return $content;
		}
		// Only the post the page is about, not related posts, widgets or excerpts.
		$post_id = get_the_ID();
		if ( ! is_singular( 'post' ) || ! $post_id || (int) $post_id !== (int) get_queried_object_id() ) {
			return $content;
		}
		// Placed manually with the shortcode: do not add it twice.
		if ( false !== strpos( $content, 'newscms-rbox' ) ) {
			return $content;
		}
		return $content . wp_kses( self::render( $post_id ), self::allowed_html() );
	}

	/**
	 * Shortcode handler: [newscms_reporter_box] (current post) or [newscms_reporter_box post="123"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'post' => 0 ), $atts, self::SHORTCODE );
		$id   = absint( $atts['post'] ) ? absint( $atts['post'] ) : get_the_ID();
		if ( ! $id ) {
			return '';
		}
		self::enqueue_style();
		return wp_kses( self::render( $id ), self::allowed_html() );
	}

	/**
	 * Box markup for a post's reporter.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function render( $post_id ) {
		$reporter = self::reporter_of( $post_id );
		if ( ! $reporter ) {
			return '';
		}
		$user = get_userdata( $reporter );
		return self::markup(
			array(
				'name'  => NewsCMS_Reporters::public_name( $reporter ),
				'label' => self::label_of( $reporter ),
				'photo' => NewsCMS_Reporters::photo_url( $reporter, 192 ),
				'url'   => get_author_posts_url( $reporter ),
			),
			NewsCMS_Settings::all()
		);
	}

	/**
	 * CSS classes for the box from settings.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function classes( array $s ) {
		$classes = array(
			'newscms-rbox',
			'newscms-rbox--' . $s['rbox_layout'],
			'newscms-rbox--' . $s['rbox_photo_shape'],
			'newscms-rbox--' . $s['rbox_photo_size'],
		);
		if ( $s['rbox_border'] ) {
			$classes[] = 'newscms-rbox--border';
		}
		if ( $s['rbox_background'] ) {
			$classes[] = 'newscms-rbox--bg';
		}
		if ( ! $s['rbox_show_label'] ) {
			$classes[] = 'newscms-rbox--no-label';
		}
		return implode( ' ', $classes );
	}

	/**
	 * Build the box HTML.
	 *
	 * @param array $person name, label, photo, url.
	 * @param array $s      Settings.
	 * @return string
	 */
	public static function markup( array $person, array $s ) {
		$size = self::SIZES[ $s['rbox_photo_size'] ] ?? self::SIZES['medium'];
		$name = esc_html( $person['name'] );
		if ( $s['rbox_link_name'] && ! empty( $person['url'] ) ) {
			$name = '<a href="' . esc_url( $person['url'] ) . '">' . $name . '</a>';
		}
		$html = sprintf(
			'<aside class="%1$s" aria-label="%2$s"><img class="newscms-rbox__photo" src="%3$s" alt="" width="%4$d" height="%4$d" loading="lazy" decoding="async"><span class="newscms-rbox__text"><span class="newscms-rbox__heading"%5$s>%6$s</span><span class="newscms-rbox__name">%7$s</span><span class="newscms-rbox__label"%8$s>%9$s</span></span></aside>',
			esc_attr( self::classes( $s ) ),
			esc_attr__( 'Reporter', 'reporterdesk' ),
			esc_url( $person['photo'] ),
			(int) $size,
			'' === $s['rbox_heading'] ? ' hidden' : '',
			esc_html( $s['rbox_heading'] ),
			$name,
			'' === $person['label'] ? ' hidden' : '',
			esc_html( $person['label'] )
		);

		/**
		 * Filter the reporter box HTML. The result is passed through wp_kses()
		 * with self::allowed_html() before it is returned, so filters can only
		 * produce the elements and attributes the box itself uses.
		 *
		 * @param string $html   Markup.
		 * @param array  $person name, label, photo, url.
		 */
		$html = apply_filters( 'newscms_reporter_box_html', $html, $person );

		return wp_kses( (string) $html, self::allowed_html() );
	}

	/**
	 * Allowed HTML for the box, for wp_kses() when printing it.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		return array(
			'aside' => array(
				'class'      => true,
				'aria-label' => true,
			),
			'img'   => array(
				'class'    => true,
				'src'      => true,
				'alt'      => true,
				'width'    => true,
				'height'   => true,
				'loading'  => true,
				'decoding' => true,
			),
			'span'  => array(
				'class'  => true,
				'hidden' => true,
			),
			'a'     => array( 'href' => true ),
		);
	}
}
