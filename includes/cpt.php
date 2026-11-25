<?php
/**
 * Community Calendar — the `event` custom post type.
 *
 * CRITICAL: the rewrite slug stays 'event' so existing permalinks remain
 * /event/{slug}/ exactly as on the live site. Rank Math sitemaps and the
 * Redirection plugin are keyed to these URLs — do not change the slug.
 *
 * Carried over verbatim from cce-child/functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function cce_register_event_cpt() {
	$labels = array(
		'name'          => 'Events',
		'singular_name' => 'Event',
		'menu_name'     => 'Events',
		'add_new_item'  => 'Add New Event',
		'edit_item'     => 'Edit Event',
		'new_item'      => 'New Event',
		'view_item'     => 'View Event',
		'search_items'  => 'Search Events',
		'not_found'     => 'No events found',
		'all_items'     => 'All Events',
	);

	$args = array(
		'labels'          => $labels,
		'public'          => true,
		'has_archive'     => false,
		'show_in_rest'    => true,
		'supports'        => array( 'title', 'editor', 'thumbnail' ),
		'menu_icon'       => 'dashicons-calendar-alt',
		'rewrite'         => array( 'slug' => 'event' ),
		'capability_type' => 'post',
	);

	register_post_type( 'cce_event', $args );
}
add_action( 'init', 'cce_register_event_cpt' );
