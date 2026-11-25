<?php
/**
 * Plugin Name:       TLC Events
 * Plugin URI:        https://tlcsoco.com
 * Description:       Community events for The Launch Collective SoCo: recurring series with dated events and hosts, the events listing and rotator, a subscribable calendar feed, member-submitted events, paid tickets, RSVP and check-in attendance, and FluentCommunity profile sync.
 * Version:           1.10.2
 * Author:            Andrea Godard
 * Author URI:        https://limantourdesign.com
 * Text Domain:       cce-events
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CCE_EVENTS_VERSION', '1.10.2' );
define( 'CCE_EVENTS_PATH', plugin_dir_path( __FILE__ ) );
define( 'CCE_EVENTS_URL', plugin_dir_url( __FILE__ ) );

/*
 * Cloudflare Turnstile.
 *
 * The SITE key is public — it ships in the rendered form markup, so a default
 * in code is fine and it stays overridable from wp-config.php.
 *
 * The SECRET key is a credential and is never defined here. It comes from
 * Events > Settings (stored in the database), or from wp-config.php, which
 * wins when both are set:
 *
 *     define( 'CCE_TURNSTILE_SECRET_KEY', 'your-secret-here' );
 *
 * With no secret, Turnstile verification fails closed and an admin notice
 * links to the settings screen, rather than quietly accepting unverified
 * submissions.
 */
if ( ! defined( 'CCE_TURNSTILE_SITE_KEY' ) ) {
	define( 'CCE_TURNSTILE_SITE_KEY', '0x4AAAAAADp2W-7g3rsPMZAO' );
}

require_once CCE_EVENTS_PATH . 'includes/cpt.php';
require_once CCE_EVENTS_PATH . 'includes/submission.php';
require_once CCE_EVENTS_PATH . 'includes/shortcodes.php';
require_once CCE_EVENTS_PATH . 'includes/my-events.php';
require_once CCE_EVENTS_PATH . 'includes/class-cce-fluent-adapter.php';

// Series, occurrences, hosts, listing, and calendar feed (1.1.0).
require_once CCE_EVENTS_PATH . 'includes/helpers.php';
require_once CCE_EVENTS_PATH . 'includes/settings.php';
require_once CCE_EVENTS_PATH . 'includes/hosts.php';
require_once CCE_EVENTS_PATH . 'includes/occurrences.php';
require_once CCE_EVENTS_PATH . 'includes/acf-fields.php';
require_once CCE_EVENTS_PATH . 'includes/listing.php';
require_once CCE_EVENTS_PATH . 'includes/hub.php';
require_once CCE_EVENTS_PATH . 'includes/venue-page.php';
require_once CCE_EVENTS_PATH . 'includes/rsvp-email.php';
require_once CCE_EVENTS_PATH . 'includes/rsvp-roster.php';
require_once CCE_EVENTS_PATH . 'includes/ics-feed.php';

// Attendance and community-profile check-in (1.6.0).
require_once CCE_EVENTS_PATH . 'includes/attendance.php';
require_once CCE_EVENTS_PATH . 'includes/checkin.php';
require_once CCE_EVENTS_PATH . 'includes/cancel.php';

// Post-event "Who you met" attendee list (1.10.0).
require_once CCE_EVENTS_PATH . 'includes/who-you-met.php';

// Paid tickets through one hidden WooCommerce product (1.8.0).
require_once CCE_EVENTS_PATH . 'includes/tickets.php';

// Wire the FluentCommunity integration (safe no-op if Fluent is inactive).
CCE_Events_Fluent_Adapter::register();

/**
 * Warn an administrator when the Turnstile secret is missing.
 *
 * Without it the submission form renders but every submission is rejected, so
 * the failure needs to be visible in the dashboard rather than only in the log.
 */
function cce_events_turnstile_admin_notice() {
	if ( '' !== cce_events_turnstile_secret() ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p><strong>' .
		esc_html__( 'TLC Events:', 'club-connection-events' ) . '</strong> ' .
		esc_html__( 'No Turnstile secret key is set, so event submissions are being rejected.', 'club-connection-events' ) .
		' <a href="' . esc_url( cce_events_settings_url() ) . '">' . esc_html__( 'Add it in Events > Settings', 'club-connection-events' ) . '</a></p></div>';
}
add_action( 'admin_notices', 'cce_events_turnstile_admin_notice' );

/**
 * Load the plugin text domain.
 */
function cce_events_load_textdomain() {
	load_plugin_textdomain( 'club-connection-events', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'cce_events_load_textdomain' );

/**
 * Activation: register the CPT, then flush rewrites once so /event/ permalinks
 * resolve immediately. Deactivation flushes again to keep the rewrite table tidy.
 */
function cce_events_activate() {
	cce_register_event_cpt();
	cce_events_register_host_cpt();
	cce_events_register_occurrence_cpt();
	cce_events_ics_rewrite();
	cce_events_attendance_install();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'cce_events_activate' );

function cce_events_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'cce_events_deactivate' );

/**
 * Flush rewrites once after an update that adds routes (/event/{series}/{date}/
 * and /calendar-feed/). Replacing plugin files does not run the activation hook.
 */
function cce_events_maybe_flush_rewrites() {
	if ( get_option( 'cce_events_rewrite_version' ) === CCE_EVENTS_VERSION ) {
		return;
	}
	flush_rewrite_rules();
	update_option( 'cce_events_rewrite_version', CCE_EVENTS_VERSION );
}
add_action( 'init', 'cce_events_maybe_flush_rewrites', 99 );
