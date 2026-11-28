<?php
/**
 * Contact form [quiet_form] and the floating "Message us" button. Requests go to Telegram,
 * a copy is kept in the admin (Requests), e-mail is the fallback when Telegram is unreachable.
 *
 * @package QuietForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function qft_lead_thanks(): string {
	return __( 'Thank you! Your request has been sent, we will contact you soon.', 'quiet-forms-for-telegram' );
}

/* ---------- Requests in the admin ---------- */

add_action(
	'init',
	function () {
		register_post_type(
			'qft_lead',
			array(
				'labels'          => array(
					'name'          => __( 'Requests', 'quiet-forms-for-telegram' ),
					'singular_name' => __( 'Request', 'quiet-forms-for-telegram' ),
					'menu_name'     => __( 'Requests', 'quiet-forms-for-telegram' ),
					'all_items'     => __( 'All requests', 'quiet-forms-for-telegram' ),
					'edit_item'     => __( 'Request', 'quiet-forms-for-telegram' ),
					'search_items'  => __( 'Search requests', 'quiet-forms-for-telegram' ),
					'not_found'     => __( 'No requests yet.', 'quiet-forms-for-telegram' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_rest'    => false,
				'menu_icon'       => 'dashicons-email-alt',
				'menu_position'   => 25,
				'supports'        => array( 'title', 'editor' ),
				'capability_type' => 'post',
				'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
				'map_meta_cap'    => true,
			)
		);
	}
);

add_filter(
	'manage_qft_lead_posts_columns',
	function ( $cols ) {
		$cols['qft_delivered'] = __( 'Delivered', 'quiet-forms-for-telegram' );
		return $cols;
	}
);

add_action(
	'manage_qft_lead_posts_custom_column',
	function ( $col, $post_id ) {
		if ( 'qft_delivered' === $col ) {
			echo esc_html( 'yes' === get_post_meta( $post_id, '_qft_delivered', true ) ? '✓' : '✗ ' . __( 'not delivered', 'quiet-forms-for-telegram' ) );
		}
	},
	10,
	2
);

/* ---------- REST: a request from the form ---------- */

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			QFT_NS,
			'/lead',
			array(
				'methods'             => 'POST',
				'callback'            => 'qft_rest_lead',
				'permission_callback' => '__return_true',
			)
		);
	}
);

function qft_rest_lead( WP_REST_Request $req ): WP_REST_Response {
	$thanks = qft_lead_thanks();
	$used   = qft_guard( $req, 'lead', __( 'You have already sent several requests. We will contact you soon.', 'quiet-forms-for-telegram' ), $thanks );
	if ( $used instanceof WP_REST_Response ) {
		return $used;
	}
	$name  = qft_clean( $req->get_param( 'name' ), 60 );
	$phone = qft_clean( $req->get_param( 'phone' ), 25 );
	$extra = qft_clean( $req->get_param( 'extra' ), 200 );
	$msg   = qft_clean( $req->get_param( 'msg' ), 1000 );
	$page  = qft_clean( $req->get_param( 'page' ), 200 );
	$page  = preg_match( '#^/[A-Za-z0-9%._~/-]*$#', $page ) ? $page : ''; // Only a path of this site, like /contact/.

	if ( mb_strlen( $name ) < 2 ) {
		return qft_error( 'name', __( 'Please enter your name.', 'quiet-forms-for-telegram' ) );
	}
	$digits = (string) preg_replace( '/\D+/', '', $phone );
	if ( ! preg_match( '/^[0-9 +()\-.]+$/', $phone ) || strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
		return qft_error( 'phone', __( 'Please check the phone number.', 'quiet-forms-for-telegram' ) );
	}

	$sign = qft_spam_sign( $req, array( 'name', 'extra', 'msg' ) );
	if ( 'links' === $sign ) {
		return qft_error( 'msg', __( 'Please do not include links in the message.', 'quiet-forms-for-telegram' ) );
	}
	set_transient( $used, 1, QFT_TOKEN_TTL );
	if ( '' !== $sign ) {
		return qft_ok( $thanks );
	}

	// The same phone twice in 30 minutes is one request.
	$dup = 'qft_dup_' . md5( $digits );
	if ( get_transient( $dup ) ) {
		return qft_ok( $thanks );
	}
	set_transient( $dup, 1, 30 * MINUTE_IN_SECONDS );

	qft_deliver(
		array(
			'name'   => $name,
			'phone'  => $phone,
			'extra'  => $extra,
			'msg'    => $msg,
			'page'   => $page,
			'widget' => 'widget' === $req->get_param( 'via' ),
		)
	);
	return qft_ok( $thanks );
}

/* ---------- Delivery: copy in the admin, Telegram, e-mail as a fallback ---------- */

function qft_deliver( array $lead ): void {
	$lines = array(
		__( 'Name', 'quiet-forms-for-telegram' ) . ': ' . $lead['name'],
		__( 'Phone', 'quiet-forms-for-telegram' ) . ': ' . $lead['phone'],
	);
	if ( '' !== $lead['extra'] ) {
		$lines[] = qft_text( 'extra_label', __( 'Details', 'quiet-forms-for-telegram' ) ) . ': ' . $lead['extra'];
	}
	if ( '' !== $lead['msg'] ) {
		$lines[] = __( 'Message', 'quiet-forms-for-telegram' ) . ":\n" . $lead['msg'];
	}
	if ( '' !== $lead['page'] || $lead['widget'] ) {
		$lines[] = __( 'Page', 'quiet-forms-for-telegram' ) . ': ' . home_url( '' !== $lead['page'] ? $lead['page'] : '/' ) . ( $lead['widget'] ? ' (' . __( 'floating button', 'quiet-forms-for-telegram' ) . ')' : '' );
	}
	$text = implode( "\n", $lines );

	$post_id = wp_insert_post(
		array(
			'post_type'    => 'qft_lead',
			'post_status'  => 'private',
			'post_title'   => $lead['name'] . ' — ' . $lead['phone'],
			'post_content' => $text,
		)
	);

	$sent = qft_telegram( '📩 ' . __( 'New request from the site', 'quiet-forms-for-telegram' ) . "\n\n" . $text );
	if ( ! $sent ) {
		$to   = is_email( qft_get( 'email' ) ) ? qft_get( 'email' ) : get_option( 'admin_email' );
		/* translators: %s: visitor's name. */
		$sent = wp_mail( $to, sprintf( __( 'Request from the site: %s', 'quiet-forms-for-telegram' ), $lead['name'] ), $text );
	}
	if ( $post_id && ! is_wp_error( $post_id ) ) {
		update_post_meta( $post_id, '_qft_delivered', $sent ? 'yes' : 'no' );
	}
	do_action( 'qft_lead_sent', $lead, $post_id, $sent );
}

/* ---------- The form: [quiet_form] ---------- */

function qft_phone_field( string $id ): string {
	$placeholder = qft_get( 'phone_placeholder' );
	return '<p class="qft-form__field"><label for="' . esc_attr( $id ) . '-phone">' . esc_html__( 'Phone', 'quiet-forms-for-telegram' ) . '</label>'
		. '<input id="' . esc_attr( $id ) . '-phone" name="phone" type="tel" required maxlength="25" autocomplete="tel" inputmode="tel"'
		. ( '' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '' )
		. ' data-msg="' . esc_attr__( 'Please check the phone number.', 'quiet-forms-for-telegram' ) . '"></p>';
}

function qft_name_field( string $id, string $label ): string {
	return '<p class="qft-form__field"><label for="' . esc_attr( $id ) . '-name">' . esc_html( $label ) . '</label>'
		. '<input id="' . esc_attr( $id ) . '-name" name="name" type="text" required minlength="2" maxlength="60" autocomplete="name" data-msg="' . esc_attr__( 'Please enter your name.', 'quiet-forms-for-telegram' ) . '"></p>';
}

function qft_optional(): string {
	return '<span>' . esc_html__( 'optional', 'quiet-forms-for-telegram' ) . '</span>';
}

add_shortcode(
	'quiet_form',
	function () {
		qft_enqueue();
		static $n = 0;
		++$n;
		$id    = 'qft-form-' . $n;
		$label = trim( qft_get( 'extra_label' ) );
		$hint  = trim( qft_get( 'extra_hint' ) );
		$html  = '<form ' . qft_form_attrs( 'lead', 'qft-form--lead' ) . '>'
			. '<div class="qft-form__row">' . qft_name_field( $id, __( 'Name', 'quiet-forms-for-telegram' ) ) . qft_phone_field( $id ) . '</div>';
		if ( '' !== $label ) {
			$html .= '<p class="qft-form__field"><label for="' . esc_attr( $id ) . '-extra">' . esc_html( $label ) . ' <span>' . esc_html( '' !== $hint ? $hint : __( 'optional', 'quiet-forms-for-telegram' ) ) . '</span></label>'
				. '<input id="' . esc_attr( $id ) . '-extra" name="extra" type="text" maxlength="200"></p>';
		}
		$html .= '<p class="qft-form__field"><label for="' . esc_attr( $id ) . '-msg">' . esc_html__( 'Question or comment', 'quiet-forms-for-telegram' ) . ' ' . qft_optional() . '</label>'
			. '<textarea id="' . esc_attr( $id ) . '-msg" name="msg" rows="3" maxlength="1000"></textarea></p>'
			. qft_honeypot( $id )
			. '<div class="qft-form__foot"><button type="submit" class="wp-element-button qft-form__submit">' . esc_html__( 'Send request', 'quiet-forms-for-telegram' ) . '</button>'
			. '<p class="qft-form__note">' . esc_html( qft_text( 'note', __( 'We will call you back or reply in a messenger. Your number is used only to contact you.', 'quiet-forms-for-telegram' ) ) ) . '</p></div>'
			. '<p class="qft-form__status" role="status" aria-live="polite"></p>'
			. '<noscript><p class="qft-form__status is-error">' . esc_html__( 'Please turn on JavaScript to send the form.', 'quiet-forms-for-telegram' ) . '</p></noscript>'
			. '</form>';
		return qft_compact( $html );
	}
);

/* ---------- Floating "Message us" button on every public page ---------- */

/** Contact links under the short form: call and messengers on the same number. */
function qft_widget_links(): string {
	$digits = (string) preg_replace( '/\D+/', '', qft_get( 'widget_phone' ) );
	if ( strlen( $digits ) < 7 ) {
		return '';
	}
	$links = array( __( 'call', 'quiet-forms-for-telegram' ) => 'tel:+' . $digits );
	if ( '1' === qft_get( 'widget_viber' ) ) {
		$links['Viber'] = 'viber://chat?number=%2B' . $digits;
	}
	if ( '1' === qft_get( 'widget_telegram' ) ) {
		$links['Telegram'] = 'https://t.me/+' . $digits;
	}
	if ( '1' === qft_get( 'widget_whatsapp' ) ) {
		$links['WhatsApp'] = 'https://wa.me/' . $digits;
	}
	$out = array();
	foreach ( $links as $label => $href ) {
		$out[] = '<a href="' . esc_attr( $href ) . '"' . ( 0 === strpos( $href, 'http' ) ? ' target="_blank" rel="noreferrer noopener"' : '' ) . '>' . esc_html( $label ) . '</a>';
	}
	return '<p class="qft-fab__alt">' . esc_html__( 'Or:', 'quiet-forms-for-telegram' ) . ' ' . implode( ' · ', $out ) . '</p>';
}

// Printed before the footer scripts (priority 5), so form.js finds it.
add_action(
	'wp_footer',
	function () {
		if ( '1' !== qft_get( 'widget' ) || is_admin() || is_customize_preview() ) {
			return;
		}
		$title = qft_text( 'widget_title', __( 'Message us', 'quiet-forms-for-telegram' ) );
		$intro = qft_text( 'widget_intro', __( 'Leave your name and phone number, and we will call you back.', 'quiet-forms-for-telegram' ) );
		$html  = '<div class="qft-fab" data-qft-fab>'
			. '<button type="button" class="qft-fab__button" aria-expanded="false" aria-controls="qft-fab-panel">'
			. '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6.5A2.5 2.5 0 0 1 6.5 4h11A2.5 2.5 0 0 1 20 6.5v8a2.5 2.5 0 0 1-2.5 2.5H10l-4.5 3.5V17A2.5 2.5 0 0 1 4 14.5z"/></svg>'
			. '<span class="qft-fab__label">' . esc_html( $title ) . '</span></button>'
			. '<div class="qft-fab__panel" id="qft-fab-panel" role="dialog" aria-modal="false" aria-labelledby="qft-fab-title" hidden>'
			. '<div class="qft-fab__head"><p class="qft-fab__title" id="qft-fab-title">' . esc_html( $title ) . '</p>'
			. '<button type="button" class="qft-fab__close" aria-label="' . esc_attr__( 'Close', 'quiet-forms-for-telegram' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>'
			. '<p class="qft-fab__lead">' . esc_html( $intro ) . '</p>'
			. '<form ' . qft_form_attrs( 'lead', 'qft-form--short' ) . '>'
			. '<input type="hidden" name="via" value="widget">'
			. qft_name_field( 'qft-fab', __( 'Name', 'quiet-forms-for-telegram' ) )
			. qft_phone_field( 'qft-fab' )
			. '<p class="qft-form__field"><label for="qft-fab-msg">' . esc_html__( 'Question', 'quiet-forms-for-telegram' ) . ' ' . qft_optional() . '</label><textarea id="qft-fab-msg" name="msg" rows="2" maxlength="1000"></textarea></p>'
			. qft_honeypot( 'qft-fab' )
			. '<button type="submit" class="wp-element-button qft-form__submit">' . esc_html__( 'Send', 'quiet-forms-for-telegram' ) . '</button>'
			. '<p class="qft-form__status" role="status" aria-live="polite"></p>'
			. '</form>'
			. qft_widget_links()
			. '</div></div>';
		echo qft_compact( $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts.
	},
	5
);
