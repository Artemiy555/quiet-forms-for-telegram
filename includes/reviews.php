<?php
/**
 * Review form [quiet_review_form] and the list of approved reviews [quiet_reviews].
 * Reviews from the form wait in the admin (Reviews) and appear only after you publish them.
 *
 * @package QuietForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function qft_review_thanks(): string {
	return __( 'Thank you for your review! It will appear on the site after moderation.', 'quiet-forms-for-telegram' );
}

/**
 * Choices of the optional drop-down (a course, a service, a product…), one per line in the settings.
 * A multilingual site may translate them with the qft_setting filter, keeping the same order:
 * visitors see the translated list, reviews always store the choice as written in the settings ($raw).
 *
 * @param bool $raw The list as saved in the settings, without the qft_setting filter.
 */
function qft_review_options( bool $raw = false ): array {
	$lines = preg_split( '/\r\n|\r|\n/', $raw ? (string) qft_settings()['review_options'] : qft_get( 'review_options' ) );
	$lines = array_filter( array_map( 'trim', is_array( $lines ) ? $lines : array() ), 'strlen' );
	return array_slice( array_values( array_unique( $lines ) ), 0, 30 );
}

/** The saved choice in the visitor's language (same position in the translated list). */
function qft_review_choice_label( string $saved ): string {
	$i    = array_search( $saved, qft_review_options( true ), true );
	$shown = qft_review_options();
	return ( false !== $i && isset( $shown[ $i ] ) ) ? $shown[ $i ] : $saved;
}

/* ---------- Reviews in the admin ---------- */

add_action(
	'init',
	function () {
		register_post_type(
			'qft_review',
			array(
				'labels'        => array(
					'name'               => __( 'Reviews', 'quiet-forms-for-telegram' ),
					'singular_name'      => __( 'Review', 'quiet-forms-for-telegram' ),
					'menu_name'          => __( 'Reviews', 'quiet-forms-for-telegram' ),
					'all_items'          => __( 'All reviews', 'quiet-forms-for-telegram' ),
					'add_new'            => __( 'Add review', 'quiet-forms-for-telegram' ),
					'add_new_item'       => __( 'New review', 'quiet-forms-for-telegram' ),
					'edit_item'          => __( 'Review', 'quiet-forms-for-telegram' ),
					'search_items'       => __( 'Search reviews', 'quiet-forms-for-telegram' ),
					'not_found'          => __( 'No reviews yet.', 'quiet-forms-for-telegram' ),
					'not_found_in_trash' => __( 'Trash is empty.', 'quiet-forms-for-telegram' ),
				),
				'public'        => false,
				'show_ui'       => true,
				'show_in_rest'  => false,
				'menu_icon'     => 'dashicons-format-quote',
				'menu_position' => 26,
				'supports'      => array( 'title', 'editor' ),
			)
		);
	}
);

// Number of reviews waiting for moderation next to the menu item.
add_action(
	'admin_menu',
	function () {
		global $menu;
		$count = (int) wp_count_posts( 'qft_review' )->pending;
		if ( ! $count || ! is_array( $menu ) ) {
			return;
		}
		foreach ( $menu as $i => $item ) {
			if ( isset( $item[2] ) && 'edit.php?post_type=qft_review' === $item[2] ) {
				$menu[ $i ][0] .= ' <span class="awaiting-mod">' . $count . '</span>'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the standard way to add a menu counter.
			}
		}
	},
	99
);

add_filter(
	'enter_title_here',
	function ( $text, $post ) {
		return ( $post && 'qft_review' === $post->post_type ) ? __( 'Author name', 'quiet-forms-for-telegram' ) : $text;
	},
	10,
	2
);

add_action(
	'add_meta_boxes_qft_review',
	function () {
		add_meta_box( 'qft-review-help', __( 'How to publish', 'quiet-forms-for-telegram' ), 'qft_review_help_box', 'qft_review', 'side', 'high' );
		if ( '' !== trim( qft_get( 'review_extra_label' ) ) || qft_review_options() ) {
			add_meta_box( 'qft-review-meta', __( 'Details', 'quiet-forms-for-telegram' ), 'qft_review_meta_box', 'qft_review', 'side' );
		}
	}
);

function qft_review_help_box(): void {
	echo '<p>' . esc_html__( 'A review from the form arrives as "Pending" and is not shown on the site.', 'quiet-forms-for-telegram' ) . '</p>';
	echo '<p>' . esc_html__( 'Check the text (you may fix typos), then press "Publish".', 'quiet-forms-for-telegram' ) . '</p>';
	echo '<p>' . esc_html__( 'Spam: "Move to Trash".', 'quiet-forms-for-telegram' ) . '</p>';
}

function qft_review_meta_box( WP_Post $post ): void {
	wp_nonce_field( 'qft_review_meta', 'qft_review_meta_nonce' );
	$label = trim( qft_get( 'review_extra_label' ) );
	if ( '' !== $label ) {
		echo '<p><label for="qft-review-extra">' . esc_html( $label ) . '</label><br>';
		echo '<input id="qft-review-extra" name="qft_review_extra" type="text" class="widefat" value="' . esc_attr( (string) get_post_meta( $post->ID, '_qft_extra', true ) ) . '"></p>';
	}
	$options = qft_review_options( true );
	if ( $options ) {
		$choice = (string) get_post_meta( $post->ID, '_qft_choice', true );
		echo '<p><label for="qft-review-choice">' . esc_html( qft_text( 'review_select_label', __( 'Choice', 'quiet-forms-for-telegram' ) ) ) . '</label><br><select id="qft-review-choice" name="qft_review_choice" class="widefat"><option value="">—</option>';
		foreach ( $options as $option ) {
			echo '<option value="' . esc_attr( $option ) . '"' . selected( $choice, $option, false ) . '>' . esc_html( $option ) . '</option>';
		}
		echo '</select></p>';
	}
}

add_action(
	'save_post_qft_review',
	function ( $post_id ) {
		if ( ! isset( $_POST['qft_review_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['qft_review_meta_nonce'] ) ), 'qft_review_meta' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( isset( $_POST['qft_review_extra'] ) ) {
			update_post_meta( $post_id, '_qft_extra', mb_substr( sanitize_text_field( wp_unslash( $_POST['qft_review_extra'] ) ), 0, 100 ) );
		}
		if ( isset( $_POST['qft_review_choice'] ) ) {
			$choice = sanitize_text_field( wp_unslash( $_POST['qft_review_choice'] ) );
			update_post_meta( $post_id, '_qft_choice', in_array( $choice, qft_review_options( true ), true ) ? $choice : '' );
		}
	}
);

add_filter(
	'manage_qft_review_posts_columns',
	function ( $cols ) {
		$new = array();
		foreach ( $cols as $key => $label ) {
			$new[ $key ] = 'title' === $key ? __( 'Author', 'quiet-forms-for-telegram' ) : $label;
			if ( 'title' === $key ) {
				$new['qft_text']   = __( 'Review', 'quiet-forms-for-telegram' );
				$new['qft_status'] = __( 'On the site', 'quiet-forms-for-telegram' );
			}
		}
		return $new;
	}
);

add_action(
	'manage_qft_review_posts_custom_column',
	function ( $col, $post_id ) {
		if ( 'qft_text' === $col ) {
			echo esc_html( wp_trim_words( get_post_field( 'post_content', $post_id ), 30 ) );
		} elseif ( 'qft_status' === $col ) {
			echo esc_html( 'publish' === get_post_status( $post_id ) ? '✓ ' . __( 'published', 'quiet-forms-for-telegram' ) : '— ' . __( 'waiting for moderation', 'quiet-forms-for-telegram' ) );
		}
	},
	10,
	2
);

/* ---------- REST: a review from the form ---------- */

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			QFT_NS,
			'/review',
			array(
				'methods'             => 'POST',
				'callback'            => 'qft_rest_review',
				'permission_callback' => '__return_true',
			)
		);
	}
);

function qft_rest_review( WP_REST_Request $req ): WP_REST_Response {
	$thanks = qft_review_thanks();
	$used   = qft_guard( $req, 'review', __( 'You have already sent a review. Thank you!', 'quiet-forms-for-telegram' ), $thanks );
	if ( $used instanceof WP_REST_Response ) {
		return $used;
	}
	$name    = qft_clean( $req->get_param( 'name' ), 60 );
	$extra   = qft_clean( $req->get_param( 'extra' ), 100 );
	$choice  = qft_clean( $req->get_param( 'choice' ), 200 );
	$index   = array_search( $choice, qft_review_options(), true );
	$saved   = qft_review_options( true );
	$choice  = ( false !== $index && isset( $saved[ $index ] ) ) ? $saved[ $index ] : '';
	$text    = qft_clean( $req->get_param( 'text' ), 2000 );
	$consent = (string) $req->get_param( 'consent' );

	if ( mb_strlen( $name ) < 2 ) {
		return qft_error( 'name', __( 'Please enter your name.', 'quiet-forms-for-telegram' ) );
	}
	if ( mb_strlen( $text ) < 30 ) {
		return qft_error( 'text', __( 'Please write at least a few sentences.', 'quiet-forms-for-telegram' ) );
	}
	if ( '1' !== $consent ) {
		return qft_error( 'consent', __( 'Please agree to the publication of your review.', 'quiet-forms-for-telegram' ) );
	}

	$sign = qft_spam_sign( $req, array( 'name', 'extra', 'text' ) );
	if ( 'links' === $sign ) {
		return qft_error( 'text', __( 'Please do not include links in the review.', 'quiet-forms-for-telegram' ) );
	}
	set_transient( $used, 1, QFT_TOKEN_TTL );
	if ( '' !== $sign ) {
		return qft_ok( $thanks );
	}

	// The same text again within a week is the same review.
	$dup = 'qft_rdup_' . md5( mb_strtolower( (string) preg_replace( '/\s+/u', ' ', $text ) ) );
	if ( get_transient( $dup ) ) {
		return qft_ok( $thanks );
	}
	set_transient( $dup, 1, WEEK_IN_SECONDS );

	$post_id = wp_insert_post(
		array(
			'post_type'    => 'qft_review',
			'post_status'  => 'pending',
			'post_title'   => $name,
			'post_content' => $text,
		)
	);
	if ( ! $post_id || is_wp_error( $post_id ) ) {
		return qft_error( 'save', __( 'Could not save the review. Please try again later.', 'quiet-forms-for-telegram' ), 500 );
	}
	update_post_meta( $post_id, '_qft_extra', $extra );
	update_post_meta( $post_id, '_qft_choice', $choice );

	$details = array_filter( array( $extra, $choice ), 'strlen' );
	qft_telegram(
		'📝 ' . __( 'New review on the site, waiting for moderation', 'quiet-forms-for-telegram' ) . "\n\n"
		. $name . ( $details ? ' (' . implode( ', ', $details ) . ')' : '' ) . "\n\n"
		. wp_trim_words( $text, 60 ) . "\n\n"
		. __( 'Publish or delete:', 'quiet-forms-for-telegram' ) . ' ' . admin_url( 'post.php?post=' . $post_id . '&action=edit' )
	);
	do_action( 'qft_review_submitted', $post_id );
	return qft_ok( $thanks );
}

/* ---------- The form: [quiet_review_form] ---------- */

add_shortcode(
	'quiet_review_form',
	function () {
		qft_enqueue();
		static $n = 0;
		++$n;
		$id      = 'qft-review-' . $n;
		$label   = trim( qft_get( 'review_extra_label' ) );
		$hint    = trim( qft_get( 'review_extra_hint' ) );
		$options = qft_review_options();
		$html    = '<form ' . qft_form_attrs( 'review', 'qft-form--review' ) . '><div class="qft-form__row">' . qft_name_field( $id, __( 'Your name', 'quiet-forms-for-telegram' ) );
		if ( '' !== $label ) {
			$html .= '<p class="qft-form__field"><label for="' . esc_attr( $id ) . '-extra">' . esc_html( $label ) . ( '' !== $hint ? ' <span>' . esc_html( $hint ) . '</span>' : '' ) . '</label>'
				. '<input id="' . esc_attr( $id ) . '-extra" name="extra" type="text" maxlength="100"></p>';
		}
		$html .= '</div>';
		if ( $options ) {
			$html .= '<p class="qft-form__field"><label for="' . esc_attr( $id ) . '-choice">' . esc_html( qft_text( 'review_select_label', __( 'Choice', 'quiet-forms-for-telegram' ) ) ) . ' ' . qft_optional() . '</label>'
				. '<select id="' . esc_attr( $id ) . '-choice" name="choice"><option value="">—</option>';
			foreach ( $options as $option ) {
				$html .= '<option value="' . esc_attr( $option ) . '">' . esc_html( $option ) . '</option>';
			}
			$html .= '</select></p>';
		}
		$html .= '<p class="qft-form__field"><label for="' . esc_attr( $id ) . '-text">' . esc_html__( 'Your review', 'quiet-forms-for-telegram' ) . '</label>'
			. '<textarea id="' . esc_attr( $id ) . '-text" name="text" rows="5" required minlength="30" maxlength="2000" data-msg="' . esc_attr__( 'Please write at least a few sentences.', 'quiet-forms-for-telegram' ) . '"></textarea></p>'
			. '<p class="qft-form__check"><input id="' . esc_attr( $id ) . '-consent" name="consent" type="checkbox" value="1" required data-msg="' . esc_attr__( 'Please agree to the publication of your review.', 'quiet-forms-for-telegram' ) . '">'
			. '<label for="' . esc_attr( $id ) . '-consent">' . esc_html__( 'I agree that my review will appear on the site with my name', 'quiet-forms-for-telegram' ) . '</label></p>'
			. qft_honeypot( $id )
			. '<div class="qft-form__foot"><button type="submit" class="wp-element-button qft-form__submit">' . esc_html__( 'Send review', 'quiet-forms-for-telegram' ) . '</button>'
			. '<p class="qft-form__note">' . esc_html__( 'The review will appear on the site after moderation.', 'quiet-forms-for-telegram' ) . '</p></div>'
			. '<p class="qft-form__status" role="status" aria-live="polite"></p>'
			. '<noscript><p class="qft-form__status is-error">' . esc_html__( 'Please turn on JavaScript to send the form.', 'quiet-forms-for-telegram' ) . '</p></noscript>'
			. '</form>';
		return qft_compact( $html );
	}
);

/* ---------- Approved reviews: [quiet_reviews count="6"] and qft_get_reviews() for themes ---------- */

/**
 * Published reviews, newest first: author, details line and safe HTML of the text.
 *
 * @param int $count How many.
 * @return array[] Items with keys id, author, details, html, date.
 */
function qft_get_reviews( int $count = 6 ): array {
	$posts = get_posts(
		array(
			'post_type'   => 'qft_review',
			'post_status' => 'publish',
			'numberposts' => max( 1, min( 50, $count ) ),
			'orderby'     => 'date',
			'order'       => 'DESC',
		)
	);
	$items = array();
	foreach ( $posts as $p ) {
		$details = array_filter( array( (string) get_post_meta( $p->ID, '_qft_extra', true ), qft_review_choice_label( (string) get_post_meta( $p->ID, '_qft_choice', true ) ) ), 'strlen' );
		$items[] = array(
			'id'      => $p->ID,
			'author'  => $p->post_title,
			'details' => implode( ', ', $details ),
			'html'    => wpautop( wp_kses( $p->post_content, array( 'strong' => array(), 'em' => array(), 'br' => array() ) ) ),
			'date'    => get_the_date( '', $p ),
		);
	}
	return apply_filters( 'qft_reviews', $items, $count );
}

add_shortcode(
	'quiet_reviews',
	function ( $atts ) {
		$atts  = shortcode_atts( array( 'count' => 6 ), $atts, 'quiet_reviews' );
		$items = qft_get_reviews( (int) $atts['count'] );
		if ( ! $items ) {
			return '';
		}
		wp_enqueue_style( 'qft-form' );
		$html = '<div class="qft-reviews">';
		foreach ( $items as $item ) {
			$html .= '<figure class="qft-review"><blockquote class="qft-review__text">' . wp_kses_post( $item['html'] ) . '</blockquote>'
				. '<figcaption class="qft-review__author"><strong>' . esc_html( $item['author'] ) . '</strong>'
				. ( '' !== $item['details'] ? '<span>' . esc_html( $item['details'] ) . '</span>' : '' ) . '</figcaption></figure>';
		}
		return qft_compact( $html . '</div>' );
	}
);
