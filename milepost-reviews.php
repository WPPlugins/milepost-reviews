<?php
/**
 * Plugin Name:       Milepost – Guided Video Reviews & Testimonials
 * Plugin URI:        https://watchmanadvisors.com/milepost-reviews/
 * Description:       Collect video and written reviews with an on-screen question guide. Visitors record right on your page, and videos are saved to your site or your own Google Drive.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Trent Jessee
 * Author URI:        https://watchmanadvisors.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       milepost-reviews
 *
 * @package MilepostReviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MPVR_VERSION', '1.0.0' );
define( 'MPVR_FILE', __FILE__ );
define( 'MPVR_DIR', plugin_dir_path( __FILE__ ) );
define( 'MPVR_URL', plugin_dir_url( __FILE__ ) );

require_once MPVR_DIR . 'includes/class-mpvr-settings.php';
require_once MPVR_DIR . 'includes/class-mpvr-crypto.php';
require_once MPVR_DIR . 'includes/class-mpvr-storage.php';
require_once MPVR_DIR . 'includes/class-mpvr-media-check.php';
require_once MPVR_DIR . 'includes/class-mpvr-drive.php';
require_once MPVR_DIR . 'includes/class-mpvr-reviews.php';
require_once MPVR_DIR . 'includes/class-mpvr-notify.php';
require_once MPVR_DIR . 'includes/class-mpvr-rest.php';
require_once MPVR_DIR . 'includes/class-mpvr-shortcode.php';
require_once MPVR_DIR . 'includes/class-mpvr-admin.php';
require_once MPVR_DIR . 'includes/class-mpvr-privacy.php';

MPVR_Settings::init();
MPVR_Reviews::init();
MPVR_Rest::init();
MPVR_Shortcode::init();
MPVR_Admin::init();
MPVR_Privacy::init();

register_activation_hook( __FILE__, 'mpvr_activate' );
register_deactivation_hook( __FILE__, 'mpvr_deactivate' );

/**
 * Plugin activation: create the protected storage folder and schedule cleanup.
 */
function mpvr_activate() {
	mpvr_import_previous_settings();
	MPVR_Storage::ensure_dirs();
	MPVR_Settings::ensure_secret();
	if ( ! wp_next_scheduled( 'mpvr_daily_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mpvr_daily_cleanup' );
	}
	MPVR_Reviews::register_post_type();
	flush_rewrite_rules();
}

/**
 * One-time import of settings saved by the pre-release build of this plugin
 * (published briefly under an earlier name), so site owners keep their
 * questions, colors and Drive connection. Runs only when no settings exist yet.
 */
function mpvr_import_previous_settings() {
	if ( false !== get_option( 'mpvr_settings' ) ) {
		return;
	}
	$old = get_option( 'gvr_settings' );
	if ( is_array( $old ) ) {
		add_option( 'mpvr_settings', MPVR_Settings::sanitize_imported( $old ) );
	}
	$old_secret = get_option( 'gvr_drive_secret' );
	if ( false === get_option( 'mpvr_drive_secret' ) && is_string( $old_secret ) && preg_match( '/^[A-Za-z0-9]{20,64}$/', $old_secret ) ) {
		add_option( 'mpvr_drive_secret', $old_secret, '', false );
	}
}

/**
 * Plugin deactivation: stop the cleanup task.
 */
function mpvr_deactivate() {
	wp_clear_scheduled_hook( 'mpvr_daily_cleanup' );
}

add_action( 'mpvr_daily_cleanup', array( 'MPVR_Storage', 'cleanup_stale_uploads' ) );
