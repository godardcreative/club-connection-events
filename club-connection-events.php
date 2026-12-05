<?php
/**
 * Plugin Name:       Club Connection Events
 * Plugin URI:        https://wpclubconnect.com
 * Description:       Events and tastings for Club Connection Pro: dated events with venues, an events listing and calendar feed, free RSVPs, paid tickets with club pricing, and a door list for check-in.
 * Version:           0.2.3
 * Author:            Andrea Godard
 * Author URI:        https://limantourdesign.com
 * Text Domain:       club-connection-events
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 *
 * Forked from tlc-events 1.10.2 (commit 7f56a1e). FluentCommunity, Fluent
 * Forms, member event submission, profile check-in and "Who you met" are gone.
 * Club membership is read from Club Connection Pro and never written.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CCE_EVENTS_VERSION', '0.2.3' );
define( 'CCE_EVENTS_FILE', __FILE__ );
define( 'CCE_EVENTS_PATH', plugin_dir_path( __FILE__ ) );
define( 'CCE_EVENTS_URL', plugin_dir_url( __FILE__ ) );

require_once CCE_EVENTS_PATH . 'includes/cpt.php';
require_once CCE_EVENTS_PATH . 'includes/helpers.php';
require_once CCE_EVENTS_PATH . 'includes/club.php';
require_once CCE_EVENTS_PATH . 'includes/settings.php';
require_once CCE_EVENTS_PATH . 'includes/hosts.php';
require_once CCE_EVENTS_PATH . 'includes/occurrences.php';
require_once CCE_EVENTS_PATH . 'includes/acf-fields.php';
require_once CCE_EVENTS_PATH . 'includes/event-dates-box.php';
require_once CCE_EVENTS_PATH . 'includes/listing.php';
require_once CCE_EVENTS_PATH . 'includes/hub.php';
require_once CCE_EVENTS_PATH . 'includes/venue-page.php';
require_once CCE_EVENTS_PATH . 'includes/attendance.php';
require_once CCE_EVENTS_PATH . 'includes/rsvp-email.php';
require_once CCE_EVENTS_PATH . 'includes/rsvp-form.php';
require_once CCE_EVENTS_PATH . 'includes/rsvp-roster.php';
require_once CCE_EVENTS_PATH . 'includes/cancel.php';
require_once CCE_EVENTS_PATH . 'includes/ics-feed.php';
require_once CCE_EVENTS_PATH . 'includes/occurrence-page.php';
require_once CCE_EVENTS_PATH . 'includes/tickets.php';
require_once CCE_EVENTS_PATH . 'includes/door-list.php';
require_once CCE_EVENTS_PATH . 'includes/my-events.php';

/**
 * Load the plugin text domain.
 */
function cce_events_load_textdomain() {
	load_plugin_textdomain( 'club-connection-events', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'cce_events_load_textdomain' );

/**
 * Activation: register the post types and routes, create the attendance
 * table, then flush rewrites once so the new URLs resolve immediately.
 */
function cce_events_activate() {
	cce_register_event_cpt();
	cce_events_register_host_cpt();
	cce_events_register_occurrence_cpt();
	cce_events_ics_rewrite();
	cce_events_my_account_endpoint();
	cce_events_attendance_install();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'cce_events_activate' );

/**
 * Deactivation: tidy the rewrite table and stop the RSVP list task.
 */
function cce_events_deactivate() {
	wp_clear_scheduled_hook( 'cce_events_roster_tick' );
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'cce_events_deactivate' );

/**
 * Flush rewrites once after an update that adds routes. Replacing plugin
 * files does not run the activation hook, and an endpoint that is registered
 * but never flushed is a 404.
 */
function cce_events_maybe_flush_rewrites() {
	if ( get_option( 'cce_events_rewrite_version' ) === CCE_EVENTS_VERSION ) {
		return;
	}
	flush_rewrite_rules();
	update_option( 'cce_events_rewrite_version', CCE_EVENTS_VERSION );
}
add_action( 'init', 'cce_events_maybe_flush_rewrites', 99 );
