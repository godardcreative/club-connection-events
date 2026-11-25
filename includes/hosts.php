<?php
/**
 * Venues: the places events happen. The tasting room, the vineyard, a
 * restaurant partner. Stored as the cce_host post type.
 *
 * Entered once, picked from a dropdown on every Event Date after. Each venue
 * has a public venue page at /venues/{slug}/ (includes/venue-page.php) and
 * also appears on Event Date pages, cards, and the calendar feed.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the cce_host post type, filed under the Events menu.
 */
function cce_events_register_host_cpt() {
	$labels = array(
		'name'               => __( 'Venues', 'club-connection-events' ),
		'singular_name'      => __( 'Venue', 'club-connection-events' ),
		'menu_name'          => __( 'Venues', 'club-connection-events' ),
		'all_items'          => __( 'Venues', 'club-connection-events' ),
		'add_new_item'       => __( 'Add New Venue', 'club-connection-events' ),
		'edit_item'          => __( 'Edit Venue', 'club-connection-events' ),
		'new_item'           => __( 'New Venue', 'club-connection-events' ),
		'search_items'       => __( 'Search Venues', 'club-connection-events' ),
		'not_found'          => __( 'No venues yet', 'club-connection-events' ),
		'not_found_in_trash' => __( 'No venues in the trash', 'club-connection-events' ),
	);

	register_post_type(
		'cce_host',
		array(
			'labels'              => $labels,
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => true,
			'has_archive'         => false,
			'show_ui'             => true,
			'show_in_menu'        => 'edit.php?post_type=cce_event',
			'show_in_rest'        => false,
			'supports'            => array( 'title' ),
			'capability_type'     => 'post',
			'rewrite'             => array(
				'slug'       => 'venues',
				'with_front' => false,
			),
		)
	);
}
add_action( 'init', 'cce_events_register_host_cpt' );

/**
 * Title placeholder that tells the editor what goes there.
 *
 * @param string  $text Default placeholder.
 * @param WP_Post $post Post being edited.
 * @return string
 */
function cce_events_host_title_placeholder( $text, $post ) {
	if ( 'cce_host' === $post->post_type ) {
		return __( 'Venue name, e.g. The Tasting Room', 'club-connection-events' );
	}
	return $text;
}
add_filter( 'enter_title_here', 'cce_events_host_title_placeholder', 10, 2 );

/**
 * Admin list columns: city and how many upcoming occurrences use this host.
 *
 * @param array $columns Columns.
 * @return array
 */
function cce_events_host_columns( $columns ) {
	return array(
		'cb'           => $columns['cb'],
		'title'        => __( 'Venue', 'club-connection-events' ),
		'cce_city'     => __( 'City', 'club-connection-events' ),
		'cce_upcoming' => __( 'Upcoming dates', 'club-connection-events' ),
	);
}
add_filter( 'manage_cce_host_posts_columns', 'cce_events_host_columns' );

/**
 * Render the host columns.
 *
 * @param string $column  Column key.
 * @param int    $post_id Host ID.
 */
function cce_events_host_column_content( $column, $post_id ) {
	if ( 'cce_city' === $column ) {
		echo esc_html( (string) get_post_meta( $post_id, 'cce_host_city', true ) );
	}
	if ( 'cce_upcoming' === $column ) {
		$count = count(
			get_posts(
				array(
					'post_type'          => 'cce_event_date',
					'post_status'        => 'publish',
					'posts_per_page'     => -1,
					'fields'             => 'ids',
					'ignore_custom_sort' => true,
					'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => 'cce_occ_host',
							'value' => (string) absint( $post_id ),
						),
						array(
							'key'     => 'cce_occ_date',
							'value'   => current_time( 'Ymd' ),
							'compare' => '>=',
						),
					),
				)
			)
		);
		echo esc_html( (string) $count );
	}
}
add_action( 'manage_cce_host_posts_custom_column', 'cce_events_host_column_content', 10, 2 );
