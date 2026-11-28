<?php
/**
 * Sending messages to Telegram through the Bot API.
 *
 * @package QuietForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Chat IDs from a comma, space or line separated list. Groups have negative IDs. At most 10. */
function qft_chat_ids( string $list ): array {
	$ids = preg_split( '/[\s,;]+/', $list, -1, PREG_SPLIT_NO_EMPTY );
	$ids = array_filter(
		is_array( $ids ) ? $ids : array(),
		function ( $id ) {
			return (bool) preg_match( '/^-?\d{3,20}$/', $id );
		}
	);
	return array_slice( array_values( array_unique( $ids ) ), 0, 10 );
}

/** Sends to every recipient. Returns how many received the message. */
function qft_telegram_count( string $text ): int {
	$s    = qft_settings();
	$sent = 0;
	if ( '' === $s['token'] ) {
		return 0;
	}
	foreach ( qft_chat_ids( $s['chat'] ) as $chat ) {
		$res = wp_remote_post(
			'https://api.telegram.org/bot' . $s['token'] . '/sendMessage',
			array(
				'timeout' => 8,
				'body'    => array(
					'chat_id'                  => $chat,
					'text'                     => $text,
					'disable_web_page_preview' => 'true',
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			continue;
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! empty( $body['ok'] ) ) {
			++$sent;
		}
	}
	return $sent;
}

function qft_telegram( string $text ): bool {
	return qft_telegram_count( $text ) > 0;
}

/** One message per hour when the site-wide limit is hit. */
function qft_alert_flood(): void {
	if ( get_transient( 'qft_flood_alert' ) ) {
		return;
	}
	set_transient( 'qft_flood_alert', 1, HOUR_IN_SECONDS );
	qft_telegram( '⚠️ ' . __( 'The form on the site is being flooded with requests. It is paused for an hour; visitors are asked to contact you another way.', 'quiet-forms-for-telegram' ) );
}
