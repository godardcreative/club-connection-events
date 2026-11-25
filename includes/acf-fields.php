<?php
/**
 * ACF field groups for Events, Event Dates, and venues.
 *
 * Shipped as ACF Local JSON in the plugin's acf-json/ folder, so the groups
 * show and edit in ACF > Field Groups and still travel with the plugin in
 * git. ACF free covers every field here.
 *
 * Editing a group on the live site writes the change into the plugin folder
 * on the server. Copy that JSON back into the repo before the next upload,
 * or the upload replaces it.
 *
 * Meta keys are prefixed cce_series_, cce_occ_, cce_host_. Do not rename them
 * once real data exists.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tell an admin when ACF is missing: the new screens need it to edit.
 */
function cce_events_acf_missing_notice() {
	if ( function_exists( 'acf_add_local_field_group' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Club Connection Events:', 'club-connection-events' ) . '</strong> ' .
		esc_html__( 'Advanced Custom Fields is inactive. Event dates and venues still display, but they cannot be edited until ACF is active.', 'club-connection-events' ) .
		'</p></div>';
}
add_action( 'admin_notices', 'cce_events_acf_missing_notice' );

/**
 * The plugin's own ACF JSON folder.
 *
 * @return string Absolute path, no trailing slash.
 */
function cce_events_acf_json_dir() {
	return untrailingslashit( CCE_EVENTS_PATH . 'acf-json' );
}

/**
 * Load the plugin's field groups from acf-json/. They appear in
 * ACF > Field Groups and can be edited there.
 *
 * @param array $paths Load paths.
 * @return array
 */
function cce_events_acf_load_json( $paths ) {
	$paths[] = cce_events_acf_json_dir();
	return $paths;
}
add_filter( 'acf/settings/load_json', 'cce_events_acf_load_json' );

/**
 * Save edits to the plugin's groups (keys starting group_cce_) back into
 * acf-json/, so they travel with the plugin in git. Every other field
 * group keeps saving exactly where it does today.
 *
 * @param array $paths Save paths.
 * @param array $post  Field group being saved.
 * @return array
 */
function cce_events_acf_save_json( $paths, $post ) {
	if ( isset( $post['key'] ) && 0 === strpos( (string) $post['key'], 'group_cce_' ) ) {
		return array( cce_events_acf_json_dir() );
	}
	return $paths;
}
add_filter( 'acf/json/save_paths', 'cce_events_acf_save_json', 10, 2 );

/**
 * Events use the classic edit screen, like Event Dates and Venues, so their
 * fields sit full width under the description instead of in the block
 * editor's narrow side panel.
 *
 * @param bool   $use       Whether to use the block editor.
 * @param string $post_type Post type.
 * @return bool
 */
function cce_events_classic_editor_for_events( $use, $post_type ) {
	return 'cce_event' === $post_type ? false : $use;
}
add_filter( 'use_block_editor_for_post_type', 'cce_events_classic_editor_for_events', 10, 2 );

/**
 * How many Events are published.
 *
 * @return int
 */
function cce_events_published_event_count() {
	$counts = wp_count_posts( 'cce_event' );
	return isset( $counts->publish ) ? (int) $counts->publish : 0;
}

/**
 * On the Event Date and Event Dates screens, say so when there is no
 * published Event to attach a date to. The Event dropdown only lists
 * published Events, so it reads "No results found" until one exists.
 */
function cce_events_no_event_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'cce_event_date' !== $screen->post_type || cce_events_published_event_count() > 0 ) {
		return;
	}
	echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Add an Event first.', 'club-connection-events' ) . '</strong> ' .
		esc_html__( 'Each date belongs to an Event, like "Harvest Party". Publish the Event, then come back here to give it a date.', 'club-connection-events' ) .
		' <a href="' . esc_url( admin_url( 'post-new.php?post_type=cce_event' ) ) . '">' . esc_html__( 'Add an Event', 'club-connection-events' ) . '</a></p></div>';
}
add_action( 'admin_notices', 'cce_events_no_event_notice' );
