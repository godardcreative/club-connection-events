<?php
/**
 * Hosts — the businesses that open their doors for a TLC gathering.
 *
 * Entered once, picked from a dropdown on every occurrence after. Each host
 * has a public venue page at /venues/{slug}/ (includes/venue-page.php) and
 * also appears on Event Date pages, cards, and the calendar feed.
 *
 * @package TLC_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the tlc_host post type, filed under the Events menu.
 */
function tlc_events_register_host_cpt() {
	$labels = array(
		'name'               => __( 'Hosts', 'tlc-events' ),
		'singular_name'      => __( 'Host', 'tlc-events' ),
		'menu_name'          => __( 'Hosts', 'tlc-events' ),
		'all_items'          => __( 'Hosts', 'tlc-events' ),
		'add_new_item'       => __( 'Add New Host', 'tlc-events' ),
		'edit_item'          => __( 'Edit Host', 'tlc-events' ),
		'new_item'           => __( 'New Host', 'tlc-events' ),
		'search_items'       => __( 'Search Hosts', 'tlc-events' ),
		'not_found'          => __( 'No hosts yet', 'tlc-events' ),
		'not_found_in_trash' => __( 'No hosts in the trash', 'tlc-events' ),
	);

	register_post_type(
		'tlc_host',
		array(
			'labels'              => $labels,
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => true,
			'has_archive'         => false,
			'show_ui'             => true,
			'show_in_menu'        => 'edit.php?post_type=event',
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
add_action( 'init', 'tlc_events_register_host_cpt' );

/**
 * Title placeholder that tells the editor what goes there.
 *
 * @param string  $text Default placeholder.
 * @param WP_Post $post Post being edited.
 * @return string
 */
function tlc_events_host_title_placeholder( $text, $post ) {
	if ( 'tlc_host' === $post->post_type ) {
		return __( 'Business name, e.g. Rena Charles Gallery', 'tlc-events' );
	}
	return $text;
}
add_filter( 'enter_title_here', 'tlc_events_host_title_placeholder', 10, 2 );

/**
 * Admin list columns: city and how many upcoming occurrences use this host.
 *
 * @param array $columns Columns.
 * @return array
 */
function tlc_events_host_columns( $columns ) {
	return array(
		'cb'           => $columns['cb'],
		'title'        => __( 'Host', 'tlc-events' ),
		'tlc_city'     => __( 'City', 'tlc-events' ),
		'tlc_upcoming' => __( 'Upcoming dates', 'tlc-events' ),
	);
}
add_filter( 'manage_tlc_host_posts_columns', 'tlc_events_host_columns' );

/**
 * Render the host columns.
 *
 * @param string $column  Column key.
 * @param int    $post_id Host ID.
 */
function tlc_events_host_column_content( $column, $post_id ) {
	if ( 'tlc_city' === $column ) {
		echo esc_html( (string) get_post_meta( $post_id, 'tlc_host_city', true ) );
	}
	if ( 'tlc_upcoming' === $column ) {
		$count = count(
			get_posts(
				array(
					'post_type'          => 'tlc_occurrence',
					'post_status'        => 'publish',
					'posts_per_page'     => -1,
					'fields'             => 'ids',
					'ignore_custom_sort' => true,
					'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => 'tlc_occ_host',
							'value' => (string) absint( $post_id ),
						),
						array(
							'key'     => 'tlc_occ_date',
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
add_action( 'manage_tlc_host_posts_custom_column', 'tlc_events_host_column_content', 10, 2 );
