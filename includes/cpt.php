<?php
/**
 * The Event post type.
 *
 * An Event is the thing people come to: "Harvest Party", "Library Tasting",
 * "Spring Release Pickup Party". It holds the description, the usual time,
 * venue and price. Each time it happens is an Event Date (cce_event_date),
 * which is what people RSVP to or buy tickets for. A one-time event is an
 * Event with a single date.
 *
 * The public slug is "event" by default. Change it with the
 * cce_events_event_slug filter before the first flush, or re-save permalinks.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the Event post type. It also hosts the plugin's admin menu.
 */
function cce_register_event_cpt() {
	$labels = array(
		'name'          => __( 'Events', 'club-connection-events' ),
		'singular_name' => __( 'Event', 'club-connection-events' ),
		'menu_name'     => __( 'Events', 'club-connection-events' ),
		'add_new_item'  => __( 'Add New Event', 'club-connection-events' ),
		'edit_item'     => __( 'Edit Event', 'club-connection-events' ),
		'new_item'      => __( 'New Event', 'club-connection-events' ),
		'view_item'     => __( 'View Event', 'club-connection-events' ),
		'search_items'  => __( 'Search Events', 'club-connection-events' ),
		'not_found'     => __( 'No events found', 'club-connection-events' ),
		'all_items'     => __( 'All Events', 'club-connection-events' ),
	);

	$args = array(
		'labels'          => $labels,
		'public'          => true,
		'has_archive'     => false,
		'show_in_rest'    => true,
		'supports'        => array( 'title', 'editor', 'thumbnail' ),
		'menu_icon'       => 'dashicons-calendar-alt',
		'rewrite'         => array( 'slug' => (string) apply_filters( 'cce_events_event_slug', 'event' ) ),
		'capability_type' => 'post',
	);

	register_post_type( 'cce_event', $args );
}
add_action( 'init', 'cce_register_event_cpt' );
