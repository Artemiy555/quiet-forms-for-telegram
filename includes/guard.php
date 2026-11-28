<?php
/**
 * Spam and flood protection shared by every form. No captcha and no third-party services:
 * a signed one-time token, a minimum fill-in time, a honeypot, rate limits, a strict link filter
 * and (optionally) an alphabet check. Bots get a fake "sent" answer.
 *
 * @package QuietForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const QFT_MIN_SECONDS = 3;    // From the moment the form was touched to sending it.
const QFT_TOKEN_TTL   = 7200; // A form token lives two hours and works once.
const QFT_MAX_BODY    = 6000; // Bytes of a request.

/**
 * Visitor address. Behind a proxy or Cloudflare, return the real address with the qft_client_ip filter
 * (only from a header your proxy sets, otherwise anyone can fake it).
 */
function qft_ip(): string {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
	return (string) apply_filters( 'qft_client_ip', $ip );
}

/** Counts a hit in a fixed window. Returns false once the limit is exceeded. */
function qft_hit( string $key, int $limit, int $window ): bool {
	$name = 'qft_rl_' . md5( $key );
	$now  = time();
	$data = get_transient( $name );
	if ( ! is_array( $data ) || $data['until'] <= $now ) {
		$data = array(
			'n'     => 0,
			'until' => $now + $window,
		);
	}
	++$data['n'];
	set_transient( $name, $data, max( 1, $data['until'] - $now ) );
	return $data['n'] <= $limit;
}

function qft_sign( string $payload ): string {
	return hash_hmac( 'sha256', $payload, wp_salt( 'nonce' ) . '|quiet-forms' );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			QFT_NS,
			'/token',
			array(
				'methods'             => 'GET',
				'callback'            => 'qft_rest_token',
				'permission_callback' => '__return_true',
			)
		);
	}
);

function qft_rest_token(): WP_REST_Response {
	$limits = qft_limits( 'token' );
	if ( ! qft_hit( 'tok|' . qft_ip(), $limits['per10'], 600 ) ) {
		return qft_error( 'busy', __( 'Too many attempts. Please try again later.', 'quiet-forms-for-telegram' ), 429 );
	}
	$payload = time() . '.' . wp_generate_password( 16, false );
	$res     = new WP_REST_Response( array( 'token' => $payload . '.' . qft_sign( $payload ) ), 200 );
	$res->header( 'Cache-Control', 'no-store' );
	return $res;
}

/**
 * Rate limits per form. Real people send one request; anything above these numbers is a bot or a flood.
 * Change them with the qft_limits filter.
 *
 * @param string $kind lead, review or token.
 */
function qft_limits( string $kind ): array {
	$all = array(
		'lead'   => array(
			'per10'  => 3,  // Per address in 10 minutes.
			'perday' => 8,  // Per address in a day.
			'hour'   => 30, // All visitors together in an hour; protects the Telegram chat from a flood.
		),
		'review' => array(
			'per10'  => 2,
			'perday' => 3,
			'hour'   => 15,
		),
		'token'  => array(
			'per10' => 30,
		),
	);
	$limits = apply_filters( 'qft_limits', $all );
	return isset( $limits[ $kind ] ) ? $limits[ $kind ] : $all[ $kind ];
}

/**
 * Checks shared by every form: request size, the signed one-time token, the honeypot and flood limits.
 * Returns the key that marks the token as used, or a response that stops the request.
 *
 * @param WP_REST_Request $req  The request.
 * @param string          $kind lead or review.
 * @param string          $busy Message for a visitor over the per-address limit.
 * @param string          $ok   Thank-you text (also what bots see).
 * @return string|WP_REST_Response
 */
function qft_guard( WP_REST_Request $req, string $kind, string $busy, string $ok ) {
	if ( strlen( (string) $req->get_body() ) > QFT_MAX_BODY ) {
		return qft_error( 'too_big', __( 'The message is too long.', 'quiet-forms-for-telegram' ), 413 );
	}
	$ip     = qft_ip();
	$limits = qft_limits( $kind );
	$stale  = __( 'The page is out of date. Please reload it and send again.', 'quiet-forms-for-telegram' );

	// 1. Signed one-time token from this site, not too fresh and not too old.
	$parts = explode( '.', (string) $req->get_param( 'token' ) );
	if ( 3 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! hash_equals( qft_sign( $parts[0] . '.' . $parts[1] ), $parts[2] ) ) {
		return qft_error( 'token', $stale, 403 );
	}
	$age = time() - (int) $parts[0];
	if ( $age > QFT_TOKEN_TTL ) {
		return qft_error( 'token', $stale, 403 );
	}
	if ( $age < QFT_MIN_SECONDS ) {
		return qft_error( 'wait', __( 'Just a second…', 'quiet-forms-for-telegram' ), 425 );
	}
	$used = 'qft_tok_' . md5( $parts[2] );
	if ( get_transient( $used ) ) {
		return qft_ok( $ok );
	}

	// 2. Honeypot.
	if ( '' !== trim( (string) $req->get_param( 'website' ) ) ) {
		set_transient( $used, 1, QFT_TOKEN_TTL );
		return qft_ok( $ok );
	}

	// 3. Flood limits: per address and for the whole site.
	if ( ! qft_hit( $kind . '10|' . $ip, (int) $limits['per10'], 600 ) || ! qft_hit( $kind . 'day|' . $ip, (int) $limits['perday'], DAY_IN_SECONDS ) ) {
		return qft_error( 'busy', $busy, 429 );
	}
	if ( ! qft_hit( $kind . 'all', (int) $limits['hour'], HOUR_IN_SECONDS ) ) {
		qft_alert_flood();
		return qft_error( 'busy', __( 'The form is overloaded right now. Please contact us another way.', 'quiet-forms-for-telegram' ), 429 );
	}
	return $used;
}

/**
 * True when the text contains anything that works as a link or a contact to go somewhere:
 * addresses with a scheme, domains (any zone, also written with spaces or "dot"), IP addresses,
 * e-mails, @usernames and HTML or BBCode links. Phone numbers are fine.
 * Strict on purpose: "word.word" counts as a domain, so the visitor is asked to add a space.
 */
function qft_has_link( string $text ): bool {
	$t        = mb_strtolower( $text );
	$patterns = array(
		'~\b(?:https?|ftp|tg|viber|whatsapp|mailto|javascript|data|file|sms|tel|intent)\s*:~u', // Schemes.
		'~(?:<\s*a\b|href\s*=|\[\s*url|\[\s*link|src\s*=)~u',                                    // HTML / BBCode.
		'~\bwww\s*\.~u',
		'~[a-z0-9][a-z0-9-]*\s*\.\s*[a-z][a-z0-9-]*(?:\s*\.\s*[a-z]{2,})*\s*/~u',                // Domain followed by a path.
		'~\b[a-z0-9][a-z0-9-]*(?:\.[a-z0-9-]+)*\.(?:[a-z]{2,24})\b~u',                          // Any domain: site.com, t.me, bit.ly.
		'~\b[a-z0-9-]{2,}\s*(?:\(|\[|\{)?\s*(?:dot|точка|крапка)\s*(?:\)|\]|\})?\s*[a-z]{2,24}\b~u', // "site dot com".
		'~[a-z0-9а-яіїєґ-]+\.(?:укр|рф|бел|срб|онлайн|сайт|қаз)\b~u',                            // Cyrillic zones.
		'~\b\d{1,3}(?:\.\d{1,3}){3}\b~u',                                                       // IP address.
		'~[^\s@]+@[^\s@]+\.[^\s@]+~u',                                                          // E-mail.
		'~(?:^|[\s(])@[a-z0-9_]{3,}~u',                                                         // @username.
	);
	foreach ( $patterns as $re ) {
		if ( preg_match( $re, $t ) ) {
			return true;
		}
	}
	return (bool) apply_filters( 'qft_has_link', false, $text );
}

/** Visitor fields exactly as sent, before cleaning: a link hidden in HTML is checked too. */
function qft_raw( WP_REST_Request $req, array $names ): string {
	$out = '';
	foreach ( $names as $name ) {
		$value = $req->get_param( $name );
		$out  .= ' ' . ( is_scalar( $value ) ? (string) $value : '' );
	}
	return $out;
}

/**
 * Spam signs: 'links', 'script' (the text is not in the site's alphabet) or '' when clean.
 *
 * @param WP_REST_Request $req    The request.
 * @param array           $fields Names of the visitor's text fields.
 */
function qft_spam_sign( WP_REST_Request $req, array $fields ): string {
	$raw = qft_raw( $req, $fields );
	if ( qft_has_link( $raw ) ) {
		return 'links';
	}
	// On a site in Cyrillic, long texts in Latin letters only are almost always spam.
	if ( 'cyrillic' === qft_get( 'script' ) ) {
		$latin    = preg_match_all( '/[a-z]/i', $raw );
		$cyrillic = preg_match_all( '/\p{Cyrillic}/u', $raw );
		if ( $latin > 15 && $latin > $cyrillic * 2 ) {
			return 'script';
		}
	}
	return '';
}
