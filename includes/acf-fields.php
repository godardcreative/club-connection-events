<?php
/**
 * ACF field groups for series, occurrences, and hosts.
 *
 * Shipped as ACF Local JSON in the plugin's acf-json/ folder, so the groups
 * show and edit in ACF > Field Groups and still travel with the plugin in
 * git. ACF free covers every field here.
 *
 * Editing a group on the live site writes the change into the plugin folder
 * on the server. Copy that JSON back into the repo before the next upload,
 * or the upload replaces it. The existing `event` field group (event_date, event_time, ...)
 * is untouched; the series group below adds to it.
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
	echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'TLC Events:', 'club-connection-events' ) . '</strong> ' .
		esc_html__( 'Advanced Custom Fields is inactive. Event dates and hosts still display, but they cannot be edited until ACF is active.', 'club-connection-events' ) .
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
 * ACF > Field Groups beside "Event Details" and can be edited there.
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
 * group, "Event Details" included, keeps saving exactly where it does today.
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
 * The Series dropdown on an occurrence offers only events marked as a series.
 *
 * @param array $args Query args.
 * @return array
 */
function cce_events_series_field_query( $args ) {
	$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		array(
			'key'   => 'cce_is_series',
			'value' => '1',
		),
	);
	return $args;
}
add_filter( 'acf/fields/post_object/query/key=field_cce_occ_series', 'cce_events_series_field_query' );
