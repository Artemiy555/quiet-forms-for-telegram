<?php
/**
 * Settings, language, assets and small helpers shared by all forms.
 *
 * @package QuietForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Every setting with its default. Empty texts fall back to the translated defaults. */
function qft_defaults(): array {
	return array(
		// Telegram.
		'token'               => '',
		'chat'                => '',
		'email'               => '',
		// Contact form.
		'extra_label'         => '',
		'extra_hint'          => '',
		'phone_placeholder'   => '',
		'note'                => '',
		// Floating button.
		'widget'              => '0',
		'widget_title'        => '',
		'widget_intro'        => '',
		'widget_phone'        => '',
		'widget_viber'        => '0',
		'widget_telegram'     => '0',
		'widget_whatsapp'     => '0',
		// Review form.
		'review_extra_label'  => '',
		'review_extra_hint'   => '',
		'review_select_label' => '',
		'review_options'      => '',
		// Spam.
		'script'              => 'any',
		// Look.
		'accent'              => '#2271b1',
		'accent_text'         => '#ffffff',
	);
}

function qft_settings(): array {
	$saved = get_option( QFT_OPTION, array() );
	return array_merge( qft_defaults(), is_array( $saved ) ? $saved : array() );
}

/**
 * One setting. Multilingual sites can translate texts with the qft_setting filter.
 *
 * @param string $key Setting name from qft_defaults().
 */
function qft_get( string $key ): string {
	$s = qft_settings();
	return (string) apply_filters( 'qft_setting', isset( $s[ $key ] ) ? (string) $s[ $key ] : '', $key );
}

/** Setting text, or the default when the field is empty. */
function qft_text( string $key, string $fallback ): string {
	$value = trim( qft_get( $key ) );
	return '' !== $value ? $value : $fallback;
}

/* ---------- Language ---------- */

/** Language of the visitor's page. A multilingual plugin can change it with the qft_locale filter. */
function qft_locale(): string {
	return (string) apply_filters( 'qft_locale', determine_locale() );
}

/** Loads the plugin's own translation for a locale (falls back to English when there is none). */
function qft_load_textdomain( string $locale ): void {
	$domain = 'quiet-forms-for-telegram';
	$file   = QFT_DIR . 'languages/' . $domain . '-' . $locale . '.mo';
	if ( ! file_exists( $file ) ) {
		$short = QFT_DIR . 'languages/' . $domain . '-' . substr( $locale, 0, 2 ) . '.mo';
		$file  = file_exists( $short ) ? $short : '';
	}
	unload_textdomain( $domain );
	// A translation from translate.wordpress.org wins when it is installed.
	$global = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale . '.mo';
	$file   = file_exists( $global ) ? $global : $file;
	if ( '' !== $file ) {
		// Registered under the locale WordPress is running in: __() looks translations up there,
		// even when the visitor's page is in another language than the site.
		load_textdomain( $domain, $file, determine_locale() );
	}
}

add_action(
	'init',
	function () {
		qft_load_textdomain( qft_locale() );
	},
	1
);

// Form requests say which language the visitor sees, so answers come back in that language.
add_filter(
	'rest_request_before_callbacks',
	function ( $response, $handler, $request ) {
		if ( $request instanceof WP_REST_Request && 0 === strpos( $request->get_route(), '/' . QFT_NS . '/' ) ) {
			$locale = (string) $request->get_param( 'locale' );
			if ( preg_match( '/^[a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z]+)?$/', $locale ) ) {
				qft_load_textdomain( $locale );
			}
		}
		return $response;
	},
	10,
	3
);

/* ---------- Assets ---------- */

add_action(
	'wp_enqueue_scripts',
	function () {
		$url = plugins_url( 'assets/', QFT_FILE );
		wp_register_style( 'qft-form', $url . 'form.css', array(), QFT_VERSION );
		wp_register_script( 'qft-form', $url . 'form.js', array(), QFT_VERSION, true );
		wp_localize_script(
			'qft-form',
			'QFT',
			array(
				'sending'  => __( 'Sending…', 'quiet-forms-for-telegram' ),
				'fail'     => __( 'Could not send. Please try again a bit later.', 'quiet-forms-for-telegram' ),
				'required' => __( 'Please fill in this field.', 'quiet-forms-for-telegram' ),
			)
		);
		$accent = sanitize_hex_color( qft_get( 'accent' ) );
		$text   = sanitize_hex_color( qft_get( 'accent_text' ) );
		wp_add_inline_style(
			'qft-form',
			':root{--qft-accent:' . ( $accent ? $accent : '#2271b1' ) . ';--qft-accent-text:' . ( $text ? $text : '#ffffff' ) . '}'
		);
		if ( '1' === qft_get( 'widget' ) ) {
			qft_enqueue();
		}
	}
);

function qft_enqueue(): void {
	wp_enqueue_style( 'qft-form' );
	wp_enqueue_script( 'qft-form' );
}

/* ---------- Helpers ---------- */

/** Markup without whitespace between tags: wpautop (shortcode block, classic content) would add <br> and empty <p>. */
function qft_compact( string $html ): string {
	return (string) preg_replace( '/>\s+</', '><', trim( $html ) );
}

function qft_clean( $value, int $max ): string {
	$value = is_string( $value ) ? $value : '';
	$value = wp_check_invalid_utf8( $value );
	$value = sanitize_textarea_field( $value );
	$value = (string) preg_replace( "/[ \t]+/u", ' ', $value );
	$value = (string) preg_replace( "/\n{3,}/u", "\n\n", $value );
	return trim( mb_substr( $value, 0, $max ) );
}

function qft_error( string $code, string $message, int $status = 400 ): WP_REST_Response {
	return new WP_REST_Response(
		array(
			'ok'      => false,
			'code'    => $code,
			'message' => $message,
		),
		$status
	);
}

/** "Sent" answer. Bots get the same one, so they do not learn what stopped them. */
function qft_ok( string $message ): WP_REST_Response {
	return new WP_REST_Response(
		array(
			'ok'      => true,
			'message' => $message,
		),
		200
	);
}

/** Common attributes of every form: where to send and in which language to answer. */
function qft_form_attrs( string $endpoint, string $class ): string {
	return 'class="qft-form ' . esc_attr( $class ) . '" data-api="' . esc_url( rest_url( QFT_NS . '/' ) ) . '" data-endpoint="' . esc_attr( $endpoint ) . '" data-locale="' . esc_attr( qft_locale() ) . '" novalidate';
}

/** Honeypot: a field people never see. Bots fill it in. */
function qft_honeypot( string $id ): string {
	return '<p class="qft-form__hp" aria-hidden="true"><label for="' . esc_attr( $id ) . '-website">Website</label><input id="' . esc_attr( $id ) . '-website" name="website" type="text" tabindex="-1" autocomplete="off"></p>';
}

/* ---------- Privacy policy text suggestion ---------- */

add_action(
	'admin_init',
	function () {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'Quiet Forms for Telegram',
			'<p>' . esc_html__( 'When you send a request through the contact form, we receive your name, phone number and message. They are stored on this site and sent to us in Telegram, only to contact you. When you send a review, we store your name and text; the review appears on the site only after we approve it.', 'quiet-forms-for-telegram' ) . '</p>'
		);
	}
);
