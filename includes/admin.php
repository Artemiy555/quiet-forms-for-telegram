<?php
/**
 * Settings page: Settings → Quiet Forms. Bot key, recipients (found automatically), test message,
 * form texts, the floating button and colours.
 *
 * @package QuietForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		add_options_page( 'Quiet Forms for Telegram', 'Quiet Forms', 'manage_options', 'quiet-forms', 'qft_settings_page' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( QFT_FILE ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=quiet-forms' ) ) . '">' . esc_html__( 'Settings', 'quiet-forms-for-telegram' ) . '</a>' );
		return $links;
	}
);

/** A text input row of the settings table. */
function qft_field( string $key, string $label, string $help = '', string $type = 'text' ): void {
	$id = 'qft-' . str_replace( '_', '-', $key );
	echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
	if ( 'textarea' === $type ) {
		echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '" rows="5" class="large-text">' . esc_textarea( qft_settings()[ $key ] ) . '</textarea>';
	} else {
		echo '<input id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '" type="' . esc_attr( $type ) . '" class="' . ( 'color' === $type ? '' : 'regular-text' ) . '" value="' . esc_attr( qft_settings()[ $key ] ) . '">';
	}
	if ( '' !== $help ) {
		echo '<p class="description">' . esc_html( $help ) . '</p>';
	}
	echo '</td></tr>';
}

function qft_checkbox( string $key, string $label ): void {
	echo '<label style="display:block;margin:4px 0"><input type="checkbox" name="' . esc_attr( $key ) . '" value="1"' . checked( '1', qft_settings()[ $key ], false ) . '> ' . esc_html( $label ) . '</label>';
}

function qft_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s       = qft_settings();
	$notice  = isset( $_GET['qft'] ) ? sanitize_key( wp_unslash( $_GET['qft'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks a message to show.
	$chats   = get_transient( 'qft_found_chats' );
	$current = qft_chat_ids( $s['chat'] );
	$action  = admin_url( 'admin-post.php' );
	$texts   = array(
		'saved'     => array( 'success', __( 'Settings saved.', 'quiet-forms-for-telegram' ) ),
		'test_ok'   => array( 'success', __( 'Every recipient got the test message. Check Telegram.', 'quiet-forms-for-telegram' ) ),
		'test_part' => array( 'warning', __( 'The test did not reach everyone. Whoever did not get it should open the bot and press "Start".', 'quiet-forms-for-telegram' ) ),
		'test_bad'  => array( 'error', __( 'Could not send. Check the bot key, the recipients, and that each of them pressed "Start" in the bot.', 'quiet-forms-for-telegram' ) ),
		'found'     => array( 'success', __( 'Found who wrote to the bot. Tick the people below and press "Save settings".', 'quiet-forms-for-telegram' ) ),
		'none'      => array( 'warning', __( 'The bot does not see anyone yet. Each recipient should open the bot in Telegram and press "Start" (Telegram remembers it for 24 hours). Then try again.', 'quiet-forms-for-telegram' ) ),
		'no_token'  => array( 'error', __( 'Save the bot key first.', 'quiet-forms-for-telegram' ) ),
	);
	?>
	<div class="wrap">
		<h1>Quiet Forms for Telegram</h1>
		<?php if ( isset( $texts[ $notice ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $texts[ $notice ][0] ); ?>"><p><?php echo esc_html( $texts[ $notice ][1] ); ?></p></div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Shortcodes', 'quiet-forms-for-telegram' ); ?></h2>
		<p>
			<code>[quiet_form]</code> — <?php esc_html_e( 'contact form', 'quiet-forms-for-telegram' ); ?><br>
			<code>[quiet_review_form]</code> — <?php esc_html_e( 'review form', 'quiet-forms-for-telegram' ); ?><br>
			<code>[quiet_reviews count="6"]</code> — <?php esc_html_e( 'approved reviews', 'quiet-forms-for-telegram' ); ?>
		</p>

		<h2><?php esc_html_e( 'Connect Telegram', 'quiet-forms-for-telegram' ); ?></h2>
		<ol>
			<li><?php esc_html_e( 'In Telegram, open @BotFather, send /newbot and choose a name. BotFather sends you a key like 123456:ABC…', 'quiet-forms-for-telegram' ); ?></li>
			<li><?php esc_html_e( 'Paste the key below and save.', 'quiet-forms-for-telegram' ); ?></li>
			<li><?php esc_html_e( 'Everyone who should receive requests opens the bot in Telegram and presses "Start".', 'quiet-forms-for-telegram' ); ?></li>
			<li><?php esc_html_e( 'Press "Find who wrote to the bot", tick the people, save, then press "Send a test".', 'quiet-forms-for-telegram' ); ?></li>
		</ol>
		<p><?php esc_html_e( 'The bot writes only to the ticked recipients. It does not answer or show anything to other people who find it.', 'quiet-forms-for-telegram' ); ?></p>

		<form method="post" action="<?php echo esc_url( $action ); ?>">
			<?php wp_nonce_field( 'qft_save' ); ?>
			<input type="hidden" name="action" value="qft_save">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="qft-token"><?php esc_html_e( 'Bot key', 'quiet-forms-for-telegram' ); ?></label></th>
					<td>
						<input id="qft-token" name="token" type="password" class="regular-text" autocomplete="off" placeholder="<?php echo '' !== $s['token'] ? esc_attr( '…' . substr( $s['token'], -4 ) ) : ''; ?>">
						<p class="description"><?php esc_html_e( 'Leave empty to keep the saved key.', 'quiet-forms-for-telegram' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Recipients', 'quiet-forms-for-telegram' ); ?></th>
					<td>
						<?php if ( is_array( $chats ) && $chats ) : ?>
							<fieldset style="margin-bottom:12px">
								<legend class="screen-reader-text"><?php esc_html_e( 'Who wrote to the bot', 'quiet-forms-for-telegram' ); ?></legend>
								<?php foreach ( $chats as $id => $label ) : ?>
									<label style="display:block;margin:4px 0">
										<input type="checkbox" name="pick[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( (string) $id, $current, true ) ); ?>>
										<?php echo esc_html( $label ); ?> <code><?php echo esc_html( $id ); ?></code>
									</label>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Ticked people receive requests. Untick to remove someone.', 'quiet-forms-for-telegram' ); ?></p>
							</fieldset>
						<?php endif; ?>
						<label for="qft-chat"><?php esc_html_e( 'Chat IDs, comma separated', 'quiet-forms-for-telegram' ); ?></label><br>
						<input id="qft-chat" name="chat" type="text" class="regular-text" value="<?php echo esc_attr( implode( ', ', $current ) ); ?>">
						<p class="description"><?php esc_html_e( 'Up to 10 recipients. A Telegram group works too: add the bot to it and press "Find" within a day; a group ID starts with a minus. Afterwards send /setjoingroups → Disable to @BotFather, so nobody can add the bot to other groups.', 'quiet-forms-for-telegram' ); ?></p>
					</td>
				</tr>
				<?php qft_field( 'email', __( 'Fallback e-mail', 'quiet-forms-for-telegram' ), __( 'Requests go here when Telegram is unreachable. Empty: the site admin e-mail.', 'quiet-forms-for-telegram' ), 'email' ); ?>
			</table>

			<h2><?php esc_html_e( 'Contact form', 'quiet-forms-for-telegram' ); ?></h2>
			<p><?php esc_html_e( 'Name, phone and message are always there. You can add one more optional field.', 'quiet-forms-for-telegram' ); ?></p>
			<table class="form-table" role="presentation">
				<?php
				qft_field( 'extra_label', __( 'Extra field', 'quiet-forms-for-telegram' ), __( 'For example "Company" or "Order number". Empty: no extra field.', 'quiet-forms-for-telegram' ) );
				qft_field( 'extra_hint', __( 'Extra field hint', 'quiet-forms-for-telegram' ), __( 'Small grey text next to the label, for example "if you have one". Empty: "optional".', 'quiet-forms-for-telegram' ) );
				qft_field( 'phone_placeholder', __( 'Phone placeholder', 'quiet-forms-for-telegram' ), __( 'For example +380 or +1. Empty: none.', 'quiet-forms-for-telegram' ) );
				qft_field( 'note', __( 'Note under the button', 'quiet-forms-for-telegram' ), __( 'Empty: the default text about calling back.', 'quiet-forms-for-telegram' ) );
				?>
			</table>

			<h2><?php esc_html_e( 'Floating "Message us" button', 'quiet-forms-for-telegram' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Button', 'quiet-forms-for-telegram' ); ?></th>
					<td><?php qft_checkbox( 'widget', __( 'Show a button with a short form on every page', 'quiet-forms-for-telegram' ) ); ?></td>
				</tr>
				<?php
				qft_field( 'widget_title', __( 'Title', 'quiet-forms-for-telegram' ), __( 'Empty: "Message us".', 'quiet-forms-for-telegram' ) );
				qft_field( 'widget_intro', __( 'Text above the form', 'quiet-forms-for-telegram' ) );
				qft_field( 'widget_phone', __( 'Your phone number', 'quiet-forms-for-telegram' ), __( 'Shown under the form as "Or: call". Empty: no links.', 'quiet-forms-for-telegram' ), 'tel' );
				?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Messengers on this number', 'quiet-forms-for-telegram' ); ?></th>
					<td>
						<?php
						qft_checkbox( 'widget_viber', 'Viber' );
						qft_checkbox( 'widget_telegram', 'Telegram' );
						qft_checkbox( 'widget_whatsapp', 'WhatsApp' );
						?>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Review form', 'quiet-forms-for-telegram' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				qft_field( 'review_extra_label', __( 'Extra field', 'quiet-forms-for-telegram' ), __( 'For example "City" or "Company". Empty: no extra field.', 'quiet-forms-for-telegram' ) );
				qft_field( 'review_extra_hint', __( 'Extra field hint', 'quiet-forms-for-telegram' ) );
				qft_field( 'review_select_label', __( 'Drop-down label', 'quiet-forms-for-telegram' ), __( 'For example "Service" or "Product".', 'quiet-forms-for-telegram' ) );
				qft_field( 'review_options', __( 'Drop-down choices', 'quiet-forms-for-telegram' ), __( 'One per line. Empty: no drop-down.', 'quiet-forms-for-telegram' ), 'textarea' );
				?>
			</table>

			<h2><?php esc_html_e( 'Spam and look', 'quiet-forms-for-telegram' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Alphabet', 'quiet-forms-for-telegram' ); ?></th>
					<td>
						<label style="display:block;margin:4px 0"><input type="radio" name="script" value="any" <?php checked( 'any', $s['script'] ); ?>> <?php esc_html_e( 'Any language', 'quiet-forms-for-telegram' ); ?></label>
						<label style="display:block;margin:4px 0"><input type="radio" name="script" value="cyrillic" <?php checked( 'cyrillic', $s['script'] ); ?>> <?php esc_html_e( 'The site is in Cyrillic: treat long texts in Latin letters only as spam', 'quiet-forms-for-telegram' ); ?></label>
						<p class="description"><?php esc_html_e( 'Links of any kind are always refused: the visitor is asked to remove them.', 'quiet-forms-for-telegram' ); ?></p>
					</td>
				</tr>
				<?php
				qft_field( 'accent', __( 'Button colour', 'quiet-forms-for-telegram' ), '', 'color' );
				qft_field( 'accent_text', __( 'Button text colour', 'quiet-forms-for-telegram' ), '', 'color' );
				?>
			</table>
			<?php submit_button( __( 'Save settings', 'quiet-forms-for-telegram' ) ); ?>
		</form>

		<form method="post" action="<?php echo esc_url( $action ); ?>" style="display:inline-block;margin-right:8px">
			<?php wp_nonce_field( 'qft_find' ); ?>
			<input type="hidden" name="action" value="qft_find">
			<?php submit_button( __( 'Find who wrote to the bot', 'quiet-forms-for-telegram' ), 'secondary', 'submit', false ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( $action ); ?>" style="display:inline-block">
			<?php wp_nonce_field( 'qft_test' ); ?>
			<input type="hidden" name="action" value="qft_test">
			<?php submit_button( __( 'Send a test', 'quiet-forms-for-telegram' ), 'secondary', 'submit', false ); ?>
		</form>
		<p style="margin-top:24px">
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=qft_lead' ) ); ?>"><?php esc_html_e( 'All requests', 'quiet-forms-for-telegram' ); ?></a> ·
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=qft_review' ) ); ?>"><?php esc_html_e( 'All reviews', 'quiet-forms-for-telegram' ); ?></a>
		</p>
	</div>
	<?php
}

function qft_back( string $notice ): void {
	wp_safe_redirect( admin_url( 'options-general.php?page=quiet-forms&qft=' . $notice ) );
	exit;
}

function qft_check_admin( string $nonce ): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'quiet-forms-for-telegram' ) );
	}
	check_admin_referer( $nonce );
}

add_action(
	'admin_post_qft_save',
	function () {
		qft_check_admin( 'qft_save' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in qft_check_admin().
		$s    = qft_settings();
		$post = wp_unslash( $_POST );

		$token = isset( $post['token'] ) ? trim( sanitize_text_field( $post['token'] ) ) : '';
		if ( '' !== $token && preg_match( '/^\d{5,}:[A-Za-z0-9_-]{30,}$/', $token ) ) {
			$s['token'] = $token;
		}
		// Typed IDs, minus people from the found list who were unticked, plus the ticked ones.
		$typed     = qft_chat_ids( isset( $post['chat'] ) ? sanitize_text_field( $post['chat'] ) : '' );
		$found     = get_transient( 'qft_found_chats' );
		$found     = is_array( $found ) ? array_map( 'strval', array_keys( $found ) ) : array();
		$pick      = isset( $post['pick'] ) && is_array( $post['pick'] ) ? array_map( 'sanitize_text_field', $post['pick'] ) : array();
		$pick      = array_intersect( qft_chat_ids( implode( ',', $pick ) ), $found );
		$s['chat'] = implode( ',', qft_chat_ids( implode( ',', array_merge( array_diff( $typed, $found ), $pick ) ) ) );

		$email      = isset( $post['email'] ) ? sanitize_email( $post['email'] ) : '';
		$s['email'] = is_email( $email ) ? $email : '';

		foreach ( array( 'extra_label', 'extra_hint', 'phone_placeholder', 'note', 'widget_title', 'widget_intro', 'widget_phone', 'review_extra_label', 'review_extra_hint', 'review_select_label' ) as $key ) {
			$s[ $key ] = isset( $post[ $key ] ) ? mb_substr( sanitize_text_field( $post[ $key ] ), 0, 300 ) : '';
		}
		$s['review_options'] = isset( $post['review_options'] ) ? mb_substr( sanitize_textarea_field( $post['review_options'] ), 0, 3000 ) : '';
		foreach ( array( 'widget', 'widget_viber', 'widget_telegram', 'widget_whatsapp' ) as $key ) {
			$s[ $key ] = empty( $post[ $key ] ) ? '0' : '1';
		}
		$s['script'] = ( isset( $post['script'] ) && 'cyrillic' === $post['script'] ) ? 'cyrillic' : 'any';
		foreach ( array( 'accent', 'accent_text' ) as $key ) {
			$color     = isset( $post[ $key ] ) ? sanitize_hex_color( $post[ $key ] ) : '';
			$s[ $key ] = $color ? $color : qft_defaults()[ $key ];
		}
		// phpcs:enable
		update_option( QFT_OPTION, $s, false );
		qft_back( 'saved' );
	}
);

add_action(
	'admin_post_qft_find',
	function () {
		qft_check_admin( 'qft_find' );
		$s = qft_settings();
		if ( '' === $s['token'] ) {
			qft_back( 'no_token' );
		}
		$res   = wp_remote_get( 'https://api.telegram.org/bot' . $s['token'] . '/getUpdates', array( 'timeout' => 8 ) );
		$body  = is_wp_error( $res ) ? array() : json_decode( wp_remote_retrieve_body( $res ), true );
		$chats = array();
		// Telegram keeps updates for 24 hours: everyone who pressed Start or wrote to the bot, and groups it was added to.
		foreach ( ( isset( $body['result'] ) && is_array( $body['result'] ) ) ? $body['result'] : array() as $upd ) {
			foreach ( array( 'message', 'my_chat_member', 'edited_message' ) as $kind ) {
				$chat = isset( $upd[ $kind ]['chat'] ) ? $upd[ $kind ]['chat'] : null;
				if ( ! $chat || ! isset( $chat['id'] ) ) {
					continue;
				}
				$label = trim( ( $chat['first_name'] ?? '' ) . ' ' . ( $chat['last_name'] ?? '' ) . ' ' . ( $chat['title'] ?? '' ) );
				$label = ( '' !== $label ? $label : __( 'No name', 'quiet-forms-for-telegram' ) ) . ( isset( $chat['username'] ) ? ' (@' . $chat['username'] . ')' : '' );
				$label = $label . ( ( $chat['type'] ?? '' ) !== 'private' ? ' — ' . __( 'group', 'quiet-forms-for-telegram' ) : '' );
				$chats[ (string) $chat['id'] ] = $label;
			}
		}
		// People already receiving requests stay in the list so they can be unticked.
		$known = get_transient( 'qft_found_chats' );
		foreach ( qft_chat_ids( $s['chat'] ) as $id ) {
			if ( ! isset( $chats[ $id ] ) ) {
				$chats[ $id ] = ( is_array( $known ) && isset( $known[ $id ] ) ) ? $known[ $id ] : __( 'Recipient', 'quiet-forms-for-telegram' );
			}
		}
		if ( ! $chats ) {
			qft_back( 'none' );
		}
		set_transient( 'qft_found_chats', $chats, DAY_IN_SECONDS );
		qft_back( 'found' );
	}
);

add_action(
	'admin_post_qft_test',
	function () {
		qft_check_admin( 'qft_test' );
		$total = count( qft_chat_ids( qft_settings()['chat'] ) );
		/* translators: %s: site name. */
		$sent = qft_telegram_count( '✅ ' . sprintf( __( 'Test: requests from %s will arrive here.', 'quiet-forms-for-telegram' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) );
		qft_back( 0 === $sent ? 'test_bad' : ( $sent < $total ? 'test_part' : 'test_ok' ) );
	}
);
