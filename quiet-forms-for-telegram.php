<?php
/**
 * Plugin Name:       Quiet Forms for Telegram
 * Plugin URI:        https://github.com/Artemiy555/quiet-forms-for-telegram
 * Description:       A contact form, a floating "Message us" button and a review form. Requests arrive in Telegram; reviews wait for your approval. Spam protection without captcha or third-party services.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Quiet Forms contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       quiet-forms-for-telegram
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const QFT_VERSION = '1.0.0';
const QFT_FILE    = __FILE__;
const QFT_DIR     = __DIR__ . '/';
const QFT_OPTION  = 'qft_settings';
const QFT_NS      = 'quiet-forms/v1';

require QFT_DIR . 'includes/core.php';
require QFT_DIR . 'includes/guard.php';
require QFT_DIR . 'includes/telegram.php';
require QFT_DIR . 'includes/lead.php';
require QFT_DIR . 'includes/reviews.php';

if ( is_admin() ) {
	require QFT_DIR . 'includes/admin.php';
}
